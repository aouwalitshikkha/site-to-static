<?php
/**
 * ZIP manifest, chunked packaging and verification.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Zip;
use ZipArchive;

/**
 * Covers the packaging primitives used by finalize.
 */
class ZipTest extends IntegrationTestCase {

	/**
	 * Build a small export tree and return its path.
	 *
	 * The whole parent folder is registered for cleanup, so archives and
	 * manifests written next to the tree are removed even when an assertion
	 * fails before the explicit unlink calls.
	 *
	 * @param string $name Test name.
	 * @return string
	 */
	protected function tree( $name ) {
		$root         = get_temp_dir() . 'aouwal-zip-' . $name . '-' . wp_generate_password( 6, false, false );
		$this->dirs[] = $root;
		wp_mkdir_p( $root . '/site/sub' );
		wp_mkdir_p( $root . '/site/empty' );
		file_put_contents( $root . '/site/index.html', '<html>home</html>' );
		file_put_contents( $root . '/site/sub/app.css', 'body{}' );
		file_put_contents( $root . '/site/sub/app.js', 'var a=1;' );

		return $root . '/site';
	}

	/**
	 * The manifest lists files and directories, and a chunked archive verifies.
	 *
	 * @return void
	 */
	public function test_manifest_chunks_and_verify() {
		$this->assertTrue( AOUWAL_Zip::available(), 'The zip extension is required for this test.' );

		$source   = $this->tree( 'chunk' );
		$zip_path = dirname( $source ) . '/chunk-' . wp_generate_password( 6, false, false ) . '.zip';
		$manifest = dirname( $source ) . '/chunk-manifest.txt';
		$zip      = new AOUWAL_Zip();

		$result = $zip->manifest( $source, $manifest );
		$this->assertIsArray( $result );
		$this->assertSame( 5, (int) $result['files'] );
		$this->assertFileExists( $manifest );

		$offset = 0;
		$guard  = 0;
		do {
			$chunk = $zip->zip_chunk( $source, $zip_path, $manifest, $offset, 2, 15 );
			$this->assertIsArray( $chunk, 'zip_chunk failed: ' . ( is_wp_error( $chunk ) ? $chunk->get_error_message() : '' ) );
			$offset = (int) $chunk['offset'];
			++$guard;
		} while ( empty( $chunk['done'] ) && $guard < 10 );

		$this->assertTrue( (bool) $chunk['done'] );
		$this->assertTrue( $zip->verify( $zip_path, (int) $result['files'] ) );

		$archive = new ZipArchive();
		$this->assertTrue( true === $archive->open( $zip_path ) );
		$this->assertSame( '<html>home</html>', $archive->getFromName( 'index.html' ) );
		$this->assertSame( 'body{}', $archive->getFromName( 'sub/app.css' ) );
		$this->assertNotFalse( $archive->locateName( 'empty/' ) );
		$archive->close();

		$zip->delete_manifest( $manifest );
		$this->assertFileDoesNotExist( $manifest );
	}

	/**
	 * A missing source directory is an error, not an empty archive.
	 *
	 * @return void
	 */
	public function test_manifest_requires_a_directory() {
		$zip    = new AOUWAL_Zip();
		$result = $zip->manifest( get_temp_dir() . 'missing-' . wp_generate_password( 6, false, false ), get_temp_dir() . 'm.txt' );

		$this->assertWPError( $result );
		$this->assertSame( 'aouwal_zip_nodir', $result->get_error_code() );
	}

	/**
	 * A missing manifest is reported by zip_chunk.
	 *
	 * @return void
	 */
	public function test_chunk_requires_a_manifest() {
		$source = $this->tree( 'nomanifest' );
		$zip    = new AOUWAL_Zip();
		$result = $zip->zip_chunk( $source, dirname( $source ) . '/x.zip', dirname( $source ) . '/missing.txt' );

		$this->assertWPError( $result );
		$this->assertSame( 'aouwal_zip_manifest', $result->get_error_code() );
	}

	/**
	 * Archive entry names stay relative, and a symlink to an outside file is
	 * left out of both the manifest and the archive.
	 *
	 * @return void
	 */
	public function test_entry_paths_stay_relative() {
		$this->assertTrue( AOUWAL_Zip::available() );

		$source   = $this->tree( 'entries' );
		$outside  = get_temp_dir() . 'aouwal-zip-outside-' . wp_generate_password( 8, false, false );
		$this->dirs[] = $outside;
		wp_mkdir_p( $outside );
		file_put_contents( $outside . '/secret.txt', 'secret' );

		if ( ! @symlink( $outside . '/secret.txt', $source . '/linked.txt' ) ) {
			$this->markTestSkipped( 'The host does not allow creating symlinks.' );
		}

		$zip_path = dirname( $source ) . '/entries-' . wp_generate_password( 6, false, false ) . '.zip';
		$manifest = dirname( $source ) . '/entries-manifest.txt';
		$zip      = new AOUWAL_Zip();

		$result = $zip->manifest( $source, $manifest );
		$this->assertIsArray( $result );

		$lines = array_filter( array_map( 'trim', (array) file( $manifest ) ) );
		foreach ( $lines as $line ) {
			$this->assertStringNotContainsString( '..', $line );
			$this->assertStringStartsNotWith( '/', $line );
			$this->assertDoesNotMatchRegularExpression( '/^[A-Za-z]:/', $line );
		}
		$this->assertNotContains( 'linked.txt', $lines, 'A symlink is left out of the manifest.' );

		$zip->zip_dir( $source, $zip_path );
		$archive = new ZipArchive();
		$this->assertTrue( true === $archive->open( $zip_path ) );
		for ( $i = 0; $i < $archive->numFiles; $i++ ) {
			$name = (string) $archive->getNameIndex( $i );
			$this->assertStringNotContainsString( '..', $name );
			$this->assertStringStartsNotWith( '/', $name );
			$this->assertDoesNotMatchRegularExpression( '/^[A-Za-z]:/', $name );
			$this->assertNotSame( 'secret', $archive->getFromName( $name ), 'The outside file content must not be packaged as ' . $name . '.' );
		}
		$this->assertFalse( $archive->locateName( 'linked.txt' ), 'The symlink entry is not packaged.' );
		$archive->close();

		// The link target is untouched, so nothing was copied or moved.
		$this->assertSame( 'secret', (string) file_get_contents( $outside . '/secret.txt' ) );

		$zip->delete_manifest( $manifest );
	}

	/**
	 * The one-shot packer produces a readable archive.
	 *
	 * @return void
	 */
	public function test_zip_dir() {
		$this->assertTrue( AOUWAL_Zip::available() );

		$source   = $this->tree( 'oneshot' );
		$zip_path = dirname( $source ) . '/oneshot.zip';
		$zip      = new AOUWAL_Zip();

		$added = $zip->zip_dir( $source, $zip_path );
		$this->assertIsInt( $added );
		$this->assertGreaterThan( 0, $added );
		$this->assertFileExists( $zip_path );

		$archive = new ZipArchive();
		$this->assertTrue( true === $archive->open( $zip_path ) );
		$this->assertSame( 'var a=1;', $archive->getFromName( 'sub/app.js' ) );
		$archive->close();
	}
}
