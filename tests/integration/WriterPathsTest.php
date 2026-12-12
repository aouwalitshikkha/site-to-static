<?php
/**
 * Output path mapping and file writing.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Writer;

/**
 * Covers permalink mapping, relative links and gzip sidecars.
 */
class WriterPathsTest extends IntegrationTestCase {

	/**
	 * Directory of the last writer() call.
	 *
	 * @var string
	 */
	protected $writer_dir = '';

	/**
	 * A writer rooted in a temporary directory.
	 *
	 * @param string $name Test name.
	 * @return AOUWAL_Writer
	 */
	protected function writer( $name ) {
		$dir              = get_temp_dir() . 'aouwal-writer-' . $name . '-' . wp_generate_password( 6, false, false );
		$this->writer_dir = $dir;
		$this->dirs[]     = $dir;
		wp_mkdir_p( $dir );
		return new AOUWAL_Writer( $dir );
	}

	/**
	 * Home and permalink paths map to index files.
	 *
	 * @return void
	 */
	public function test_page_paths() {
		$writer = $this->writer( 'pages' );

		$this->assertSame( 'index.html', $writer->url_to_local_path( home_url( '/' ) ) );
		$this->assertSame( 'about/index.html', $writer->url_to_local_path( home_url( '/about/' ) ) );
		$this->assertSame( 'blog/post/index.html', $writer->url_to_local_path( home_url( '/blog/post/' ) ) );
	}

	/**
	 * Query-string pages get a stable hashed path.
	 *
	 * @return void
	 */
	public function test_query_path() {
		$writer = $this->writer( 'query' );
		$path   = $writer->url_to_local_path( home_url( '/?s=search' ) );

		$this->assertStringStartsWith( '_q/', $path );
		$this->assertStringEndsWith( '.html', $path );
	}

	/**
	 * Relative links from nested pages walk back to the root.
	 *
	 * @return void
	 */
	public function test_relative_href() {
		$writer = $this->writer( 'href' );

		$this->assertSame( '../../assets/app.css', $writer->href( 'blog/post/index.html', 'assets/app.css' ) );
		$this->assertSame( 'about/index.html', $writer->href( 'index.html', 'about/index.html' ) );
	}

	/**
	 * URLs under uploads follow the configured rewrite.
	 *
	 * @return void
	 */
	public function test_uploads_rewrite() {
		update_option(
			'aouwal_settings',
			array(
				'rewrite_uploads_path' => 1,
				'uploads_path'         => 'media',
			)
		);
		$writer = $this->writer( 'uploads' );

		$this->assertSame(
			'media/2026/01/a.jpg',
			$writer->url_to_local_path( home_url( '/wp-content/uploads/2026/01/a.jpg' ), 'asset' )
		);
	}

	/**
	 * write() and delete_local() refuse a path that escapes the output root.
	 *
	 * @return void
	 */
	public function test_refuses_traversal_and_control_characters() {
		// The writer lives in a subfolder so "../<name>" stays inside a folder
		// the test registers for cleanup; a failed assertion leaves nothing in
		// the shared temporary directory.
		$case         = get_temp_dir() . 'aouwal-writer-traversal-' . wp_generate_password( 6, false, false );
		$this->dirs[] = $case;
		wp_mkdir_p( $case . '/site' );

		$writer  = new AOUWAL_Writer( $case . '/site' );
		$outside = $case . '/escape-' . wp_generate_password( 8, false, false ) . '.html';

		$this->assertFalse( $writer->write( '../' . basename( $outside ), 'x' ) );
		$this->assertFileDoesNotExist( $outside );

		$this->assertFalse( $writer->write( 'sub/../inside.html', 'x' ) );
		$this->assertFalse( $writer->write( "bad\x00name.html", 'x' ) );

		file_put_contents( $outside, 'keep' );
		$this->assertFalse( $writer->delete_local( '../' . basename( $outside ) ) );
		$this->assertFileExists( $outside );
	}

	/**
	 * A symlink inside the output directory cannot redirect writes or deletes.
	 *
	 * @return void
	 */
	public function test_refuses_symlink_escape() {
		if ( 'Windows' === PHP_OS_FAMILY && ! function_exists( 'symlink' ) ) {
			$this->markTestSkipped( 'Symlinks are not available.' );
		}

		$writer  = $this->writer( 'symlink' );
		$outside = get_temp_dir() . 'aouwal-outside-' . wp_generate_password( 8, false, false );
		$this->dirs[] = $outside;
		wp_mkdir_p( $outside );
		file_put_contents( $outside . '/target.html', 'keep' );

		$link = $this->writer_dir . '/link';

		// Windows requires Developer Mode or elevation for symlinks; skip when
		// the host cannot create one instead of failing the suite.
		if ( ! @symlink( $outside, $link ) ) {
			$this->markTestSkipped( 'The host does not allow creating symlinks.' );
		}

		$this->assertFalse( $writer->write( 'link/evil.html', 'x' ) );
		$this->assertFileDoesNotExist( $outside . '/evil.html' );

		$file_link = $this->writer_dir . '/target.html';
		$this->assertTrue( @symlink( $outside . '/target.html', $file_link ) );
		$this->assertFalse( $writer->delete_local( 'target.html' ) );
		$this->assertFileExists( $outside . '/target.html' );

		@unlink( $file_link );
		@unlink( $link );
	}

	/**
	 * write() creates the file and its gzip sidecar when enabled.
	 *
	 * @return void
	 */
	public function test_write_and_gzip_sidecar() {
		if ( ! AOUWAL_Writer::gzip_available() ) {
			$this->markTestSkipped( 'zlib is not available.' );
		}

		update_option( 'aouwal_settings', array( 'gzip_static' => 1 ) );
		$writer = $this->writer( 'write' );

		$this->assertTrue( $writer->write( 'nested/page.html', '<html><body>ok</body></html>' ) );
		$file = $writer->abs_path( 'nested/page.html' );

		$this->assertFileExists( $file );
		$this->assertSame( '<html><body>ok</body></html>', file_get_contents( $file ) );
		$this->assertFileExists( $file . '.gz' );
		$this->assertSame( '<html><body>ok</body></html>', gzdecode( file_get_contents( $file . '.gz' ) ) );
	}
}
