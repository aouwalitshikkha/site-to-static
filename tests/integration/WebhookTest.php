<?php
/**
 * Signed webhook delivery.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Network;
use AOUWAL_Webhooks;
use WP_Error;

/**
 * Mocks the endpoint and checks the body, headers and signature.
 */
class WebhookTest extends IntegrationTestCase {

	/**
	 * Captured requests.
	 *
	 * @var array
	 */
	protected $requests = array();

	/**
	 * Responses to return, in order.
	 *
	 * @var array
	 */
	protected $responses = array();

	/**
	 * Register the mock.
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
		parent::tear_down();
	}

	/**
	 * Capture the request and return the next response.
	 *
	 * @param false|array|WP_Error $preempt Preempt.
	 * @param array                $args    Args.
	 * @param string               $url     URL.
	 * @return array
	 */
	public function mock_http( $preempt, $args, $url ) {
		$this->requests[] = array(
			'url'     => $url,
			'body'    => isset( $args['body'] ) ? (string) $args['body'] : '',
			'headers' => isset( $args['headers'] ) ? (array) $args['headers'] : array(),
		);

		$status = $this->responses ? (int) array_shift( $this->responses ) : 200;

		return array(
			'headers'  => array(),
			'body'     => '{"ok":true}',
			'response' => array(
				'code'    => $status,
				'message' => 'Mock',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Save one endpoint.
	 *
	 * @param array $extra Extra fields.
	 * @return void
	 */
	protected function endpoint( array $extra = array() ) {
		update_option(
			AOUWAL_Webhooks::OPTION,
			array(
				'ep1' => array_merge(
					array(
						'enabled'  => 1,
						'url'      => 'http://127.0.0.1/hook',
						'events'   => array( 'export.finished' ),
						'private'  => 0,
						'headers'  => 'X-Test: 1',
						'secret'   => '',
						'method'   => 'POST',
						'timeout'  => 5,
						'retries'  => 0,
					),
					$extra
				),
			),
			false
		);
	}

	/**
	 * The payload and a custom header are sent, and the result is recorded.
	 *
	 * @return void
	 */
	public function test_delivery() {
		$this->endpoint();

		AOUWAL_Webhooks::deliver( 'ep1', 'export.finished', array( 'event' => 'export.finished', 'job_id' => 'abc' ) );

		$this->assertCount( 1, $this->requests );
		$body = json_decode( $this->requests[0]['body'], true );
		$this->assertSame( 'export.finished', $body['event'] );
		$this->assertSame( 'abc', $body['job_id'] );
		$this->assertSame( '1', $this->requests[0]['headers']['X-Test'] );

		$all = AOUWAL_Webhooks::all();
		$this->assertSame( 200, $all['ep1']['last']['code'] );
		$this->assertTrue( $all['ep1']['last']['ok'] );
	}

	/**
	 * A secret adds an HMAC-SHA256 signature over the body.
	 *
	 * @return void
	 */
	public function test_signature() {
		$this->endpoint( array( 'secret' => (string) AOUWAL_Network::encrypt( 'shh' ) ) );

		AOUWAL_Webhooks::deliver( 'ep1', 'export.finished', array( 'event' => 'export.finished' ) );

		$expected = 'sha256=' . hash_hmac( 'sha256', $this->requests[0]['body'], 'shh' );
		$this->assertSame( $expected, $this->requests[0]['headers']['X-Aouwal-Signature'] );
	}

	/**
	 * A 500 is retried and the final status is recorded.
	 *
	 * @return void
	 */
	public function test_retry_and_record() {
		$this->endpoint( array( 'retries' => 1 ) );
		$this->responses = array( 500, 200 );

		AOUWAL_Webhooks::deliver( 'ep1', 'export.finished', array( 'event' => 'export.finished' ) );

		$this->assertCount( 2, $this->requests );
		$all = AOUWAL_Webhooks::all();
		$this->assertSame( 200, $all['ep1']['last']['code'] );
	}

	/**
	 * A disabled endpoint sends nothing.
	 *
	 * @return void
	 */
	public function test_disabled_endpoint() {
		$this->endpoint( array( 'enabled' => 0 ) );

		AOUWAL_Webhooks::deliver( 'ep1', 'export.finished', array( 'event' => 'export.finished' ) );

		$this->assertCount( 0, $this->requests );
	}
}
