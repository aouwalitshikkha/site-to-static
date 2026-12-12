<?php
/**
 * Writer path internals.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Writer;

/**
 * Covers the normalization helpers used by the URL mapper.
 */
class WriterInternalsTest extends IntegrationTestCase {

	/**
	 * A writer rooted in a temporary directory.
	 *
	 * @return AOUWAL_Writer
	 */
	protected function writer() {
		$dir          = get_temp_dir() . 'aouwal-writer-int-' . wp_generate_password( 6, false, false );
		$this->dirs[] = $dir;
		wp_mkdir_p( $dir );
		return new AOUWAL_Writer( $dir );
	}

	/**
	 * Call a protected method.
	 *
	 * @param object $object Writer.
	 * @param string $method Method.
	 * @param array  $args   Args.
	 * @return mixed
	 */
	protected function writer_call( $object, $method, array $args ) {
		return $this->call( $object, $method, $args );
	}

	/**
	 * Uploads are rewritten only when the setting is on.
	 *
	 * @return void
	 */
	public function test_rewrite_uploads_path() {
		$writer = $this->writer();

		update_option( 'aouwal_settings', array() );
		$this->assertSame(
			'wp-content/uploads/2026/a.jpg',
			$this->writer_call( $writer, 'rewrite_uploads_path', array( 'wp-content/uploads/2026/a.jpg' ) )
		);

		update_option( 'aouwal_settings', array( 'rewrite_uploads_path' => 1, 'uploads_path' => 'media' ) );
		$this->assertSame(
			'media/2026/a.jpg',
			$this->writer_call( $writer, 'rewrite_uploads_path', array( '/wp-content/uploads/2026/a.jpg' ) )
		);
	}

	/**
	 * Paths collapse slashes, dots and control characters.
	 *
	 * @return void
	 */
	public function test_clean_path() {
		$writer = $this->writer();

		$this->assertSame( 'a/b/d', $this->writer_call( $writer, 'clean_path', array( 'a//b/./c/../d' ) ) );
		$this->assertSame( 'a/b', $this->writer_call( $writer, 'clean_path', array( '/a/\\b/' ) ) );
		$this->assertSame( 'ab', $this->writer_call( $writer, 'clean_path', array( "a\x01b" ) ) );
	}

	/**
	 * Feed detection covers paths and the query flag.
	 *
	 * @return void
	 */
	public function test_feed_detection() {
		$writer = $this->writer();

		$this->assertTrue( $this->writer_call( $writer, 'looks_like_feed', array( '/feed/', '' ) ) );
		$this->assertTrue( $this->writer_call( $writer, 'looks_like_feed', array( '/blog/rss/', '' ) ) );
		$this->assertTrue( $this->writer_call( $writer, 'looks_like_feed', array( '/blog/', 'feed=rss2' ) ) );
		$this->assertFalse( $this->writer_call( $writer, 'looks_like_feed', array( '/post/', '' ) ) );
	}

	/**
	 * HTML and gzip extensions and the supported file list.
	 *
	 * @return void
	 */
	public function test_extensions() {
		$writer = $this->writer();

		$this->assertTrue( $this->writer_call( $writer, 'is_html_path', array( 'a.HTML' ) ) );
		$this->assertFalse( $this->writer_call( $writer, 'is_html_path', array( 'a.css' ) ) );

		$this->assertTrue( $this->writer_call( $writer, 'is_gzip_extension', array( 'a.css' ) ) );
		$this->assertTrue( $this->writer_call( $writer, 'is_gzip_extension', array( 'a.svg' ) ) );
		$this->assertFalse( $this->writer_call( $writer, 'is_gzip_extension', array( 'a.jpg' ) ) );

		$extensions = $this->writer_call( $writer, 'file_extensions', array() );
		$this->assertContains( 'css', $extensions );
		$this->assertContains( 'js', $extensions );
		$this->assertContains( 'pdf', $extensions );
		$this->assertNotContains( 'html', $extensions );
	}

	/**
	 * ensure_dir_for creates parents and the filesystem is available.
	 *
	 * @return void
	 */
	public function test_ensure_dir_and_filesystem() {
		$writer = $this->writer();

		$writer->ensure_dir_for( 'nested/deep/page.html' );
		$this->assertDirectoryExists( dirname( $writer->abs_path( 'nested/deep/page.html' ) ) );

		$this->assertInstanceOf( \WP_Filesystem_Base::class, AOUWAL_Writer::filesystem_instance() );
	}
}
