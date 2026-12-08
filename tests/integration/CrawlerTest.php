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
		$this->requests[] = $url;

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
