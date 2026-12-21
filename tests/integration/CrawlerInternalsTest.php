<?php
/**
 * Crawler internals: labels, redirects, IP policy and host sets.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Crawler;
use AOUWAL_Network;

/**
 * Covers the small helpers used by fetch().
 */
class CrawlerInternalsTest extends IntegrationTestCase {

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
	 * Failure labels prefer the HTTP status, then the error text.
	 *
	 * @return void
	 */
	public function test_failure_labels() {
		$this->assertSame( 'HTTP 404', AOUWAL_Crawler::failure_label( array( 'status' => 404, 'error' => '' ) ) );
		$this->assertSame( 'timeout', AOUWAL_Crawler::failure_label( array( 'status' => 0, 'error' => 'timeout' ) ) );
		$this->assertSame( 'network error', AOUWAL_Crawler::failure_label( array( 'status' => 0, 'error' => '' ) ) );
	}

	/**
	 * Redirect statuses and size-abort messages are recognized.
	 *
	 * @return void
	 */
	public function test_redirect_and_size_checks() {
		$crawler = new AOUWAL_Crawler();

		foreach ( array( 301, 302, 303, 307, 308 ) as $status ) {
			$this->assertTrue( $this->crawler_call( $crawler, 'is_redirect', array( $status ) ), (string) $status );
		}
		$this->assertFalse( $this->crawler_call( $crawler, 'is_redirect', array( 300 ) ) );
		$this->assertFalse( $this->crawler_call( $crawler, 'is_redirect', array( 200 ) ) );

		$this->assertTrue( $this->crawler_call( $crawler, 'is_size_abort', array( 'cURL error 23: Failed writing body' ) ) );
		$this->assertTrue( $this->crawler_call( $crawler, 'is_size_abort', array( 'Failed writing body' ) ) );
		$this->assertFalse( $this->crawler_call( $crawler, 'is_size_abort', array( 'cURL error 28: timeout' ) ) );
	}

	/**
	 * Public and link-local checks reject private and reserved addresses.
	 *
	 * @return void
	 */
	public function test_ip_policy() {
		$crawler = new AOUWAL_Crawler();

		$this->assertTrue( $this->crawler_call( $crawler, 'is_public_ip', array( '8.8.8.8' ) ) );
		$this->assertFalse( $this->crawler_call( $crawler, 'is_public_ip', array( '10.0.0.1' ) ) );
		$this->assertFalse( $this->crawler_call( $crawler, 'is_public_ip', array( '::ffff:192.168.1.1' ) ) );
		$this->assertFalse( $this->crawler_call( $crawler, 'is_public_ip', array( 'not-an-ip' ) ) );

		$this->assertTrue( $this->crawler_call( $crawler, 'is_link_local', array( '169.254.169.254' ) ) );
		$this->assertTrue( $this->crawler_call( $crawler, 'is_link_local', array( 'fe80::1' ) ) );
		$this->assertFalse( $this->crawler_call( $crawler, 'is_link_local', array( '8.8.8.8' ) ) );
	}

	/**
	 * A block records the reason for last_error().
	 *
	 * @return void
	 */
	public function test_block_and_last_error() {
		$crawler = new AOUWAL_Crawler();

		$this->assertFalse( $this->crawler_call( $crawler, 'block', array( 'Blocked by test.' ) ) );
		$this->assertSame( 'Blocked by test.', $crawler->last_error() );
	}

	/**
	 * Site hosts include home/site and local-host detection is exact.
	 *
	 * @return void
	 */
	public function test_hosts() {
		$crawler = new AOUWAL_Crawler();
		$hosts   = $this->crawler_call( $crawler, 'site_hosts', array() );

		$this->assertContains( strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ), $hosts );
		$this->assertTrue( AOUWAL_Network::is_local_host( 'http://localhost/' ) );
		$this->assertTrue( AOUWAL_Network::is_local_host( 'http://127.0.0.1/' ) );
		$this->assertTrue( AOUWAL_Network::is_local_host( 'https://site.localhost/' ) );
		$this->assertTrue( AOUWAL_Network::is_local_host( 'site.invalid' ) );
		$this->assertFalse( AOUWAL_Network::is_local_host( 'http://other.example/' ) );
		$this->assertFalse( AOUWAL_Network::is_local_host( '' ) );

		$this->assertSame( array( '127.0.0.1' ), $this->crawler_call( $crawler, 'resolve_host', array( '127.0.0.1' ) ) );
	}

	/**
	 * throttle() sleeps between requests for the configured delay only.
	 *
	 * @return void
	 */
	public function test_throttle_delays_requests() {
		$crawler = new AOUWAL_Crawler();

		update_option( 'aouwal_settings', array( 'request_delay' => 0 ) );
		$this->crawler_call( $crawler, 'throttle', array() );
		$start = microtime( true );
		$this->crawler_call( $crawler, 'throttle', array() );
		$this->assertLessThan( 0.2, microtime( true ) - $start, 'No delay means no sleep.' );

		update_option( 'aouwal_settings', array( 'request_delay' => 300 ) );
		$this->crawler_call( $crawler, 'throttle', array() );
		$start = microtime( true );
		$this->crawler_call( $crawler, 'throttle', array() );
		$this->assertGreaterThanOrEqual( 0.25, microtime( true ) - $start, 'A 300 ms delay is observed between requests.' );
	}
}
