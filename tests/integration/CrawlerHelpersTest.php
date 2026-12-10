<?php
/**
 * Crawler header, retry and origin helpers.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Crawler;
use AOUWAL_Network;

/**
 * Covers the per-hop headers and the URL mapping.
 */
class CrawlerHelpersTest extends IntegrationTestCase {

	/**
	 * Reset overrides.
	 *
	 * @return void
	 */
	public function tear_down() {
		AOUWAL_Network::set_overrides( array() );
		parent::tear_down();
	}

	/**
	 * Call a protected method.
	 *
	 * @param object $object Crawler.
	 * @param string $method Method.
	 * @param array  $args   Args.
	 * @return mixed
	 */
	protected function crawler_call( $object, $method, array $args ) {
		return $this->call( $object, $method, $args );
	}

	/**
	 * Default headers mark the crawl and ask for HTML.
	 *
	 * @return void
	 */
	public function test_default_headers() {
		$crawler = new AOUWAL_Crawler();

		$page = $this->crawler_call( $crawler, 'request_headers', array( home_url( '/page/' ), false ) );
		$this->assertSame( '1', $page['X-Aouwal-Crawl'] );
		$this->assertSame( 'identity', $page['Accept-Encoding'] );
		$this->assertStringContainsString( 'text/html', $page['Accept'] );
		$this->assertArrayNotHasKey( 'Authorization', $page );

		$asset = $this->crawler_call( $crawler, 'request_headers', array( home_url( '/app.css' ), true ) );
		$this->assertSame( '*/*', $asset['Accept'] );
	}

	/**
	 * Credentials only go to the site and the configured origin.
	 *
	 * @return void
	 */
	public function test_auth_header_scope() {
		$pass = AOUWAL_Network::encrypt( 'secret' );
		if ( is_wp_error( $pass ) ) {
			$this->markTestSkipped( 'No crypto support.' );
		}

		update_option(
			'aouwal_settings',
			array(
				'auth_user'     => 'alice',
				'auth_pass'     => (string) $pass,
				'crawl_origin'  => 'https://origin.example',
			)
		);

		$crawler = new AOUWAL_Crawler();
		$expected = 'Basic ' . base64_encode( 'alice:secret' );

		$site = $this->crawler_call( $crawler, 'auth_header', array( home_url( '/page/' ) ) );
		$this->assertSame( $expected, $site );

		$origin = $this->crawler_call( $crawler, 'auth_header', array( 'https://origin.example/page/' ) );
		$this->assertSame( $expected, $origin );

		$external = $this->crawler_call( $crawler, 'auth_header', array( 'https://cdn.example.net/app.css' ) );
		$this->assertSame( '', $external );
	}

	/**
	 * Retry limits clamp and transient failures are classified.
	 *
	 * @return void
	 */
	public function test_retry_policy() {
		update_option( 'aouwal_settings', array( 'retry_count' => 9 ) );
		$this->assertSame( 5, AOUWAL_Crawler::retry_limit() );

		update_option( 'aouwal_settings', array( 'retry_count' => 0 ) );
		$this->assertSame( 0, AOUWAL_Crawler::retry_limit() );

		$this->assertTrue( AOUWAL_Crawler::is_transient_failure( array( 'status' => 500, 'error' => '' ) ) );
		$this->assertTrue( AOUWAL_Crawler::is_transient_failure( array( 'status' => 429, 'error' => '' ) ) );
		$this->assertTrue( AOUWAL_Crawler::is_transient_failure( array( 'status' => 0, 'error' => 'timeout' ) ) );
		$this->assertFalse( AOUWAL_Crawler::is_transient_failure( array( 'status' => 404, 'error' => '' ) ) );
		$this->assertFalse( AOUWAL_Crawler::is_transient_failure( array( 'status' => 0, 'error' => '', 'blocked' => true ) ) );
	}

	/**
	 * A configured origin only rewrites site URLs.
	 *
	 * @return void
	 */
	public function test_apply_origin() {
		update_option( 'aouwal_settings', array( 'crawl_origin' => 'https://origin.example' ) );
		$crawler = new AOUWAL_Crawler();

		$mapped = $this->crawler_call( $crawler, 'apply_origin', array( home_url( '/page/' ) ) );
		$this->assertStringStartsWith( 'https://origin.example/', $mapped );
		$this->assertStringContainsString( '/page/', $mapped );

		$external = 'https://cdn.example.net/app.css';
		$this->assertSame( $external, $this->crawler_call( $crawler, 'apply_origin', array( $external ) ) );

		update_option( 'aouwal_settings', array() );
		$this->assertSame( home_url( '/page/' ), $this->crawler_call( $crawler, 'apply_origin', array( home_url( '/page/' ) ) ) );
	}
}
