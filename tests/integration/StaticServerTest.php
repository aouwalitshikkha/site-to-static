<?php
/**
 * Static mode validators and path policy.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Static_Server;

/**
 * Covers ETag derivation, conditional answers, gzip variants and TTL.
 */
class StaticServerTest extends IntegrationTestCase {

	/**
	 * Reset the fake request.
	 *
	 * @return void
	 */
	public function tear_down() {
		unset( $_SERVER['HTTP_IF_NONE_MATCH'], $_SERVER['HTTP_IF_MODIFIED_SINCE'], $_SERVER['HTTP_ACCEPT_ENCODING'] );
		parent::tear_down();
	}

	/**
	 * Call a protected static method.
	 *
	 * @param string $method Method.
	 * @param array  $args   Args.
	 * @return mixed
	 */
	protected function static_call( $method, array $args = array() ) {
		return $this->call( new AOUWAL_Static_Server(), $method, $args );
	}

	/**
	 * Same size and mtime with different bytes produce different ETags.
	 *
	 * @return void
	 */
	public function test_etag_tracks_bytes() {
		$dir = get_temp_dir() . 'aouwal-etag-' . wp_generate_password( 6, false, false );
		$this->dirs[] = $dir;
		wp_mkdir_p( $dir );

		$a = $dir . '/a.html';
		$b = $dir . '/b.html';
		file_put_contents( $a, 'AAAA' );
		file_put_contents( $b, 'BBBB' );
		$stamp = time() - 10;
		touch( $a, $stamp );
		touch( $b, $stamp );
		clearstatcache();

		$etag_a = $this->static_call( 'etag', array( $a, '' ) );
		$etag_b = $this->static_call( 'etag', array( $b, '' ) );

		$this->assertNotSame( $etag_a, $etag_b );
		$this->assertStringStartsWith( '"', $etag_a );

		$missing = $this->static_call( 'etag', array( $dir . '/missing.html', '' ) );
		$this->assertSame( '', $missing );
	}

	/**
	 * Conditional request matching.
	 *
	 * @return void
	 */
	public function test_request_not_modified() {
		$modified = time() - 60;
		$etag     = '"abc"';

		$_SERVER['HTTP_IF_NONE_MATCH'] = '"abc"';
		$this->assertTrue( $this->static_call( 'request_not_modified', array( $etag, $modified ) ) );

		$_SERVER['HTTP_IF_NONE_MATCH'] = 'W/"abc"';
		$this->assertTrue( $this->static_call( 'request_not_modified', array( $etag, $modified ) ) );

		$_SERVER['HTTP_IF_NONE_MATCH'] = '"other"';
		$this->assertFalse( $this->static_call( 'request_not_modified', array( $etag, $modified ) ) );

		$_SERVER['HTTP_IF_NONE_MATCH'] = '*';
		$this->assertTrue( $this->static_call( 'request_not_modified', array( $etag, $modified ) ) );

		unset( $_SERVER['HTTP_IF_NONE_MATCH'] );
		$_SERVER['HTTP_IF_MODIFIED_SINCE'] = gmdate( 'D, d M Y H:i:s', $modified ) . ' GMT';
		$this->assertTrue( $this->static_call( 'request_not_modified', array( $etag, $modified ) ) );

		$_SERVER['HTTP_IF_MODIFIED_SINCE'] = 'not a date';
		$this->assertFalse( $this->static_call( 'request_not_modified', array( $etag, $modified ) ) );

		// No validator means no 304, even with a matching date.
		$this->assertFalse( $this->static_call( 'request_not_modified', array( '', $modified ) ) );
	}

	/**
	 * Gzip variants follow the setting, the extension and Accept-Encoding.
	 *
	 * @return void
	 */
	public function test_compressed_variant() {
		$dir = get_temp_dir() . 'aouwal-gz-' . wp_generate_password( 6, false, false );
		$this->dirs[] = $dir;
		wp_mkdir_p( $dir );

		$css = $dir . '/style.css';
		file_put_contents( $css, 'body{}' );
		file_put_contents( $css . '.gz', gzencode( 'body{}' ) );

		$_SERVER['HTTP_ACCEPT_ENCODING'] = 'gzip';

		update_option( 'aouwal_settings', array( 'gzip_static' => 1 ) );
		$this->assertSame( $css . '.gz', $this->static_call( 'compressed_variant', array( $css ) ) );

		update_option( 'aouwal_settings', array( 'gzip_static' => 0 ) );
		$this->assertSame( '', $this->static_call( 'compressed_variant', array( $css ) ) );

		update_option( 'aouwal_settings', array( 'gzip_static' => 1 ) );
		unset( $_SERVER['HTTP_ACCEPT_ENCODING'] );
		$this->assertSame( '', $this->static_call( 'compressed_variant', array( $css ) ) );

		$_SERVER['HTTP_ACCEPT_ENCODING'] = 'br';
		$this->assertSame( '', $this->static_call( 'compressed_variant', array( $css ) ) );
	}

	/**
	 * Generated root files include child sitemaps.
	 *
	 * @return void
	 */
	public function test_generated_files() {
		$this->assertTrue( $this->static_call( 'is_generated_file', array( 'llms.txt' ) ) );
		$this->assertTrue( $this->static_call( 'is_generated_file', array( 'robots.txt' ) ) );
		$this->assertTrue( $this->static_call( 'is_generated_file', array( 'sitemap.xml' ) ) );
		$this->assertTrue( $this->static_call( 'is_generated_file', array( 'sitemap-12.xml' ) ) );
		$this->assertTrue( $this->static_call( 'is_generated_file', array( '404.html' ) ) );
		$this->assertFalse( $this->static_call( 'is_generated_file', array( 'random.txt' ) ) );
	}

	/**
	 * TTL is the configured hours in seconds, with a one-hour floor.
	 *
	 * @return void
	 */
	public function test_ttl() {
		$this->assertSame( 24 * HOUR_IN_SECONDS, AOUWAL_Static_Server::ttl() );

		update_option( 'aouwal_settings', array( 'serve_static_ttl' => 2 ) );
		$this->assertSame( 2 * HOUR_IN_SECONDS, AOUWAL_Static_Server::ttl() );
	}
}
