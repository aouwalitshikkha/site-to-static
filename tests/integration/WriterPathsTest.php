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
	 * A writer rooted in a temporary directory.
	 *
	 * @param string $name Test name.
	 * @return AOUWAL_Writer
	 */
	protected function writer( $name ) {
		$dir          = get_temp_dir() . 'aouwal-writer-' . $name . '-' . wp_generate_password( 6, false, false );
		$this->dirs[] = $dir;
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
