<?php
/**
 * Static mode headers, mime map and size stats.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Exporter;
use AOUWAL_Static_Server;

/**
 * Covers the helper functions behind static responses.
 */
class StaticServerHeadersTest extends IntegrationTestCase {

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
	 * enabled follows the setting.
	 *
	 * @return void
	 */
	public function test_enabled() {
		update_option( 'aouwal_settings', array( 'serve_static' => 0 ) );
		$this->assertFalse( AOUWAL_Static_Server::enabled() );

		update_option( 'aouwal_settings', array( 'serve_static' => 1 ) );
		$this->assertTrue( AOUWAL_Static_Server::enabled() );
	}

	/**
	 * The mime map keeps pages and assets from becoming octet-stream.
	 *
	 * @return void
	 */
	public function test_mime_types() {
		$map = $this->static_call( 'mime_types' );

		$this->assertSame( 'text/html', $map['html|htm'] );
		$this->assertSame( 'text/css', $map['css'] );
		$this->assertSame( 'text/javascript', $map['js|mjs'] );
		$this->assertSame( 'image/webp', $map['webp'] );
		$this->assertSame( 'font/woff2', $map['woff2'] );
	}

	/**
	 * Link headers split only before a new reference.
	 *
	 * @return void
	 */
	public function test_split_link_header() {
		$value = '<https://example.test/a>; rel="preload", <https://example.test/b>; rel="alternate"';
		$parts = $this->static_call( 'split_link_header', array( $value ) );

		$this->assertCount( 2, $parts );
		$this->assertSame( '<https://example.test/a>; rel="preload"', $parts[0] );

		$titled = '<https://example.test/a>; title="a, b", <https://example.test/b>; rel="next"';
		$this->assertCount( 2, $this->static_call( 'split_link_header', array( $titled ) ) );
	}

	/**
	 * API relations are removed; preload and canonical are kept.
	 *
	 * @return void
	 */
	public function test_is_api_link() {
		$this->assertTrue( $this->static_call( 'is_api_link', array( '<https://example.test/wp-json/>; rel="https://api.w.org/"' ) ) );
		$this->assertTrue( $this->static_call( 'is_api_link', array( '<https://example.test/?p=1>; rel="shortlink"' ) ) );
		$this->assertTrue( $this->static_call( 'is_api_link', array( '<https://example.test/wp-json/wp/v2/posts>; rel="alternate"; type="application/json"' ) ) );
		$this->assertTrue( $this->static_call( 'is_api_link', array( '<https://example.test/?rest_route=/wp/v2/posts>; rel="alternate"' ) ) );

		$this->assertFalse( $this->static_call( 'is_api_link', array( '<https://example.test/font.woff2>; rel="preload"; as="font"' ) ) );
		$this->assertFalse( $this->static_call( 'is_api_link', array( '<https://example.test/post/>; rel="canonical"' ) ) );
	}

	/**
	 * Size stats count the served export and are cached.
	 *
	 * @return void
	 */
	public function test_stats() {
		$id  = str_repeat( 'a', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );
		wp_mkdir_p( $job['output_dir'] . '/about' );
		file_put_contents( $job['output_dir'] . '/about/index.html', '<html>about</html>' );

		$stats = AOUWAL_Static_Server::stats();

		$this->assertIsArray( $stats );
		$this->assertGreaterThanOrEqual( 2, $stats['pages'] );
		$this->assertGreaterThanOrEqual( 2, $stats['files'] );
		$this->assertGreaterThan( 0, $stats['bytes'] );

		$this->assertSame( $stats, AOUWAL_Static_Server::stats() );
	}
}
