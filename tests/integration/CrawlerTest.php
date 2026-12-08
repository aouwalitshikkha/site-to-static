<?php
/**
 * Crawler retries and redirect validation.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Crawler;
use WP_Error;

/**
 * Mocks the HTTP API with pre_http_request and checks the crawler decisions.
 */
class CrawlerTest extends IntegrationTestCase {

	/**
	 * Requested URLs, in order.
	 *
	 * @var string[]
	 */
	protected $requests = array();

	/**
	 * Last request args.
	 *
	 * @var array
	 */
	protected $last_args = array();

	/**
	 * Headers seen by the mock, in request order.
	 *
	 * @var array[]
	 */
	protected $seen_headers = array();

	/**
	 * Queued mock responses.
	 *
	 * @var array
	 */
	protected $queue = array();

	/**
	 * Register the HTTP mock.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		add_filter( 'pre_http_request', array( $this, 'mock_http' ), 10, 3 );
	}

	/**
	 * Remove the mock.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'mock_http' ), 10 );
		$this->queue    = array();
		$this->requests = array();
		parent::tear_down();
	}

	/**
	 * Return the next queued response.
	 *
	 * @param false|array|WP_Error $preempt Preempt value.
	 * @param array                $args    Request args.
	 * @param string               $url     URL.
	 * @return array|WP_Error
	 */
	public function mock_http( $preempt, $args, $url ) {
		$this->requests[]     = $url;
		$this->last_args      = $args;
		$this->seen_headers[] = isset( $args['headers'] ) ? (array) $args['headers'] : array();

		if ( empty( $this->queue ) ) {
			return new WP_Error( 'aouwal_test_no_response', 'No mock response queued for ' . $url );
		}

		$next = array_shift( $this->queue );
		if ( $next instanceof WP_Error ) {
			return $next;
		}

		return array(
			'headers'  => isset( $next['headers'] ) ? $next['headers'] : array(),
			'body'     => isset( $next['body'] ) ? $next['body'] : '',
			'response' => array(
				'code'    => isset( $next['status'] ) ? (int) $next['status'] : 200,
				'message' => 'Mock',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * A transient 503 is retried, then the success is returned.
	 *
	 * @return void
	 */
	public function test_retries_transient_status() {
		update_option( 'aouwal_settings', array( 'retry_count' => 1 ) );
		$this->queue = array(
			array( 'status' => 503 ),
			array( 'status' => 200, 'body' => 'ok' ),
		);

		$result = ( new AOUWAL_Crawler() )->fetch_with_retry( home_url( '/retry' ) );

		$this->assertSame( 200, $result['status'] );
		$this->assertSame( 'ok', $result['body'] );
		$this->assertSame( 2, $result['attempts'] );
		$this->assertCount( 1, $result['retries'] );
		$this->assertCount( 2, $this->requests );
	}

	/**
	 * A permanent 404 is not retried.
	 *
	 * @return void
	 */
	public function test_does_not_retry_404() {
		update_option( 'aouwal_settings', array( 'retry_count' => 2 ) );
		$this->queue = array( array( 'status' => 404 ) );

		$result = ( new AOUWAL_Crawler() )->fetch_with_retry( home_url( '/missing' ) );

		$this->assertSame( 404, $result['status'] );
		$this->assertSame( 1, $result['attempts'] );
		$this->assertCount( 1, $this->requests );
	}

	/**
	 * A transport error is retried.
	 *
	 * @return void
	 */
	public function test_retries_transport_error() {
		update_option( 'aouwal_settings', array( 'retry_count' => 1 ) );
		$this->queue = array(
			new WP_Error( 'http_request_failed', 'cURL error 28: timeout' ),
			array( 'status' => 200, 'body' => 'ok' ),
		);

		$result = ( new AOUWAL_Crawler() )->fetch_with_retry( home_url( '/slow' ) );

		$this->assertSame( 200, $result['status'] );
		$this->assertSame( 2, $result['attempts'] );
	}

	/**
	 * A redirect to a metadata address is refused before a second request.
	 *
	 * @return void
	 */
	public function test_redirect_to_metadata_is_blocked() {
		update_option( 'aouwal_settings', array( 'retry_count' => 2 ) );
		$this->queue = array(
			array(
				'status'  => 301,
				'headers' => array( 'location' => 'http://169.254.169.254/latest/meta-data/' ),
			),
		);

		$result = ( new AOUWAL_Crawler() )->fetch_with_retry( home_url( '/start' ) );

		$this->assertStringContainsString( 'blocked', strtolower( (string) $result['error'] ) );
		$this->assertSame( 1, $result['attempts'] );
		$this->assertCount( 1, $this->requests );
	}

	/**
	 * Assets above max_asset_mb are refused; pages are not capped.
	 *
	 * @return void
	 */
	public function test_asset_size_cap() {
		update_option( 'aouwal_settings', array( 'max_asset_mb' => 1, 'retry_count' => 0 ) );
		$big = str_repeat( 'x', MB_IN_BYTES + 10 );

		$this->queue = array( array( 'status' => 200, 'body' => $big ) );
		$asset       = ( new AOUWAL_Crawler() )->fetch_with_retry( home_url( '/big.png' ), true );

		$this->assertSame( '', $asset['body'] );
		$this->assertStringContainsString( 'MB', $asset['error'] );
		$this->assertSame( MB_IN_BYTES + 1, (int) $this->last_args['limit_response_size'] );

		$this->queue = array( array( 'status' => 200, 'body' => $big ) );
		$page        = ( new AOUWAL_Crawler() )->fetch_with_retry( home_url( '/big-page/' ), false );

		$this->assertSame( strlen( $big ), strlen( $page['body'] ) );
		$this->assertNull( $this->last_args['limit_response_size'] );
	}

	/**
	 * Conditional validators are sent and a 304 is reported.
	 *
	 * @return void
	 */
	public function test_conditional_get() {
		$this->queue = array( array( 'status' => 304 ) );

		$result = ( new AOUWAL_Crawler() )->fetch_with_retry(
			home_url( '/asset.css' ),
			true,
			array(
				'etag'          => '"abc"',
				'last_modified' => 'Mon, 07 Dec 2026 10:00:00 GMT',
			)
		);

		$this->assertTrue( $result['not_modified'] );
		$this->assertSame( 304, $result['status'] );
		$this->assertSame( '"abc"', $this->seen_headers[0]['If-None-Match'] );
		$this->assertSame( 'Mon, 07 Dec 2026 10:00:00 GMT', $this->seen_headers[0]['If-Modified-Since'] );
	}

	/**
	 * The attempt cap stops after retry_count retries.
	 *
	 * @return void
	 */
	public function test_attempt_cap() {
		update_option( 'aouwal_settings', array( 'retry_count' => 2 ) );
		$this->queue = array(
			array( 'status' => 503 ),
			array( 'status' => 503 ),
			array( 'status' => 503 ),
		);

		$result = ( new AOUWAL_Crawler() )->fetch_with_retry( home_url( '/down' ) );

		$this->assertSame( 503, $result['status'] );
		$this->assertSame( 3, $result['attempts'] );
		$this->assertCount( 2, $result['retries'] );
		$this->assertCount( 3, $this->requests );
	}

	/**
	 * Retry-After: 0 is honoured, so the retry has no delay.
	 *
	 * @return void
	 */
	public function test_retry_after_zero() {
		update_option( 'aouwal_settings', array( 'retry_count' => 1 ) );
		$this->queue = array(
			array( 'status' => 429, 'headers' => array( 'retry-after' => '0' ) ),
			array( 'status' => 200, 'body' => 'ok' ),
		);

		$result = ( new AOUWAL_Crawler() )->fetch_with_retry( home_url( '/limited' ) );

		$this->assertSame( 200, $result['status'] );
		$this->assertSame( 2, $result['attempts'] );
	}

	/**
	 * The guard refuses a metadata address directly.
	 *
	 * @return void
	 */
	public function test_metadata_url_is_never_allowed() {
		$crawler = new AOUWAL_Crawler();
		$result  = $crawler->is_url_allowed_for_fetch( 'http://169.254.169.254/' );

		$this->assertFalse( $result );
		$this->assertStringContainsString( 'private', strtolower( $crawler->last_error() ) );
	}
}
