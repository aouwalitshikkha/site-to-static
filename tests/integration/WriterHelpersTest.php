<?php
/**
 * Writer helper methods.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Writer;

/**
 * Covers host checks, copying, existence and stats.
 */
class WriterHelpersTest extends IntegrationTestCase {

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
	 * Internal hosts and URLs are recognized.
	 *
	 * @return void
	 */
	public function test_internal_hosts() {
		$writer = $this->writer( 'hosts' );
		$host   = (string) wp_parse_url( home_url(), PHP_URL_HOST );

		$this->assertTrue( $writer->is_internal_host( home_url( '/page/' ) ) );
		$this->assertTrue( $writer->is_internal_host( 'https://' . $host . '/page/' ) );
		$this->assertTrue( $writer->is_internal_host( '/relative/path' ) );
		$this->assertFalse( $writer->is_internal_host( 'https://elsewhere.test/page/' ) );

		$this->assertTrue( $writer->is_internal_url( home_url( '/page/' ) ) );
		$this->assertFalse( $writer->is_internal_url( 'https://elsewhere.test/page/' ) );
	}

	/**
	 * strip_path_base removes a known base prefix.
	 *
	 * @return void
	 */
	public function test_strip_path_base() {
		$this->assertSame( '/page/', AOUWAL_Writer::strip_path_base( '/sub/page/', '/sub' ) );
		$this->assertSame( '/page/', AOUWAL_Writer::strip_path_base( '/page/', '/sub' ) );
		$this->assertSame( '/sub/page/', AOUWAL_Writer::strip_path_base( '/sub/page/', '' ) );
	}

	/**
	 * abs_path and exists follow set_output_dir.
	 *
	 * @return void
	 */
	public function test_paths_and_exists() {
		$writer = $this->writer( 'paths' );
		$writer->set_output_dir( $writer->abs_path( 'nested' ) );

		$this->assertStringEndsWith( 'nested/page.html', $writer->abs_path( 'page.html' ) );
		$this->assertFalse( $writer->exists( 'page.html' ) );

		$this->assertTrue( $writer->write( 'page.html', '<html>ok</html>' ) );
		$this->assertTrue( $writer->exists( 'page.html' ) );
	}

	/**
	 * copy_dir copies a nested tree only inside the output root.
	 *
	 * @return void
	 */
	public function test_copy_dir() {
		$writer = $this->writer( 'copy' );
		$source = get_temp_dir() . 'aouwal-copy-src-' . wp_generate_password( 6, false, false );
		$this->dirs[] = $source;
		wp_mkdir_p( $source . '/sub' );
		file_put_contents( $source . '/index.html', '<html>copy</html>' );
		file_put_contents( $source . '/sub/app.css', 'body{}' );

		$this->assertTrue( $writer->copy_dir( $source, $writer->abs_path( 'mirror' ) ) );
		$this->assertFileExists( $writer->abs_path( 'mirror/index.html' ) );
		$this->assertFileExists( $writer->abs_path( 'mirror/sub/app.css' ) );

		$outside = get_temp_dir() . 'aouwal-copy-out-' . wp_generate_password( 6, false, false );
		$this->dirs[] = $outside;
		$this->assertFalse( $writer->copy_dir( $source, $outside ) );
		$this->assertDirectoryDoesNotExist( $outside . '/index.html' );
	}

	/**
	 * Stats count HTML and gzip output, and the gzip filter is honored.
	 *
	 * @return void
	 */
	public function test_stats_and_gzip_filter() {
		$writer = $this->writer( 'stats' );
		$writer->reset_stats();

		update_option( 'aouwal_settings', array( 'gzip_static' => 1, 'minify_html' => 1 ) );

		$this->assertTrue( $writer->write( 'index.html', "<html>\n  <body>ok</body>\n</html>" ) );

		$stats = $writer->get_stats();
		$this->assertGreaterThan( 0, $stats['html_in'] );
		$this->assertGreaterThan( 0, $stats['html_out'] );
		$this->assertSame( 1, $stats['gzip_files'] );
		$this->assertGreaterThan( 0, $stats['gzip_bytes'] );

		add_filter( 'aouwal_gzip_available', '__return_false' );
		$this->assertFalse( AOUWAL_Writer::gzip_available() );
		remove_filter( 'aouwal_gzip_available', '__return_false' );
	}
}
