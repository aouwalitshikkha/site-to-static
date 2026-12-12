<?php
/**
 * Secrets encryption and redaction.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Exporter;
use AOUWAL_Network;
use AOUWAL_REST_Target;
use AOUWAL_Webhooks;
use WP_Error;

/**
 * Covers encrypted storage and that tokens never leak into results.
 */
class SecuritySecretsTest extends IntegrationTestCase {

	/**
	 * Captured request.
	 *
	 * @var array
	 */
	protected $request = array();

	/**
	 * Response to return.
	 *
	 * @var array
	 */
	protected $response = array( 'status' => 200, 'body' => '{}' );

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
	 * Capture the request and answer.
	 *
	 * @param false|array|WP_Error $preempt Preempt.
	 * @param array                $args    Args.
	 * @param string               $url     URL.
	 * @return array
	 */
	public function mock_http( $preempt, $args, $url ) {
		$this->request = array(
			'body'    => isset( $args['body'] ) ? (string) $args['body'] : '',
			'headers' => isset( $args['headers'] ) ? (array) $args['headers'] : array(),
		);

		return array(
			'headers'  => array(),
			'body'     => (string) $this->response['body'],
			'response' => array(
				'code'    => (int) $this->response['status'],
				'message' => 'Mock',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Encryption round trips and the ciphertext does not contain the plaintext.
	 *
	 * @return void
	 */
	public function test_encryption() {
		$plain = 'super-secret-token';
		$blob  = AOUWAL_Network::encrypt( $plain );

		if ( is_wp_error( $blob ) ) {
			$this->markTestSkipped( 'No sodium or OpenSSL support.' );
		}

		$this->assertNotSame( $plain, $blob );
		$this->assertStringNotContainsString( $plain, $blob );
		$this->assertSame( $plain, AOUWAL_Network::decrypt( $blob ) );
		$this->assertSame( '', AOUWAL_Network::decrypt( 'not-a-blob' ) );
	}

	/**
	 * A REST failure message never includes the bearer token.
	 *
	 * @return void
	 */
	public function test_rest_failure_does_not_leak_token() {
		$token = 'rest-secret-token';

		update_option(
			'aouwal_deploy',
			array(
				'rest_enabled'         => 1,
				'rest_url'             => 'http://127.0.0.1/hook',
				'rest_payload'         => 'manifest',
				'rest_method'          => 'POST',
				'rest_auth'            => 'bearer',
				'rest_token'           => (string) AOUWAL_Network::encrypt( $token ),
				'rest_manifest_max_mb' => 50,
				'rest_timeout'         => 5,
				'rest_retries'         => 0,
			)
		);

		$this->response = array( 'status' => 401, 'body' => 'Unauthorized' );

		$id = str_repeat( '9', 20 );
		$this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );

		$result = AOUWAL_REST_Target::deploy( $id );

		$this->assertFalse( (bool) $result['ok'] );
		$this->assertStringNotContainsString( $token, (string) $result['message'] );
		$this->assertNotSame( '', (string) $this->request['headers']['Authorization'] );
	}

	/**
	 * Webhook secret storage does not leak the secret into the payload, the
	 * signature header or the recorded result.
	 *
	 * @return void
	 */
	public function test_webhook_does_not_leak_secret() {
		$secret = 'webhook-shh';

		update_option(
			AOUWAL_Webhooks::OPTION,
			array(
				'ep1' => array(
					'enabled' => 1,
					'url'     => 'http://127.0.0.1/hook',
					'events'  => array( 'export.finished' ),
					'private' => 0,
					'secret'  => (string) AOUWAL_Network::encrypt( $secret ),
					'method'  => 'POST',
					'timeout' => 5,
					'retries' => 0,
				),
			),
			false
		);

		AOUWAL_Webhooks::deliver( 'ep1', 'export.finished', array( 'event' => 'export.finished' ) );

		$this->assertStringNotContainsString( $secret, $this->request['body'] );
		foreach ( $this->request['headers'] as $value ) {
			$this->assertStringNotContainsString( $secret, (string) $value );
		}

		$all = AOUWAL_Webhooks::all();
		$this->assertStringNotContainsString( $secret, (string) $all['ep1']['secret'] );
		$this->assertStringNotContainsString( $secret, (string) $all['ep1']['last']['message'] );
	}
}
