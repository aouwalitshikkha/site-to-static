<?php
/**
 * Generic REST deployment target.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Exporter;
use AOUWAL_Network;
use AOUWAL_REST_Target;
use WP_Error;

/**
 * Mocks the endpoint and exercises manifest and custom payloads.
 */
class RestDeployTest extends IntegrationTestCase {

	/**
	 * Captured request.
	 *
	 * @var array
	 */
	protected $request = array();

	/**
	 * Next mock response.
	 *
	 * @var array
	 */
	protected $response = array( 'status' => 200, 'body' => '{"ok":true}' );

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
	 * Capture the request and return the queued response.
	 *
	 * @param false|array|WP_Error $preempt Preempt.
	 * @param array                $args    Args.
	 * @param string               $url     URL.
	 * @return array
	 */
	public function mock_http( $preempt, $args, $url ) {
		$this->request = array(
			'url'     => $url,
			'args'    => $args,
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
	 * Configure the target.
	 *
	 * @param array $extra Extra settings.
	 * @return void
	 */
	protected function configure( array $extra = array() ) {
		update_option(
			'aouwal_deploy',
			array_merge(
				array(
					'rest_enabled'          => 1,
					'rest_url'              => 'http://127.0.0.1/hook',
					'rest_payload'          => 'manifest',
					'rest_method'           => 'POST',
					'rest_auth'             => 'none',
					'rest_success'          => '200',
					'rest_manifest_max_mb'  => 50,
					'rest_timeout'          => 5,
					'rest_retries'          => 0,
				),
				$extra
			)
		);
	}

	/**
	 * A manifest payload carries every exported file.
	 *
	 * @return void
	 */
	public function test_manifest_payload() {
		$this->configure();

		$id  = str_repeat( 'a', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );

		$result = AOUWAL_REST_Target::deploy( $id );

		$this->assertTrue( (bool) $result['ok'], wp_json_encode( $result ) );
		$this->assertSame( 1, (int) $result['files'] );

		$body = json_decode( $this->request['body'], true );
		$this->assertIsArray( $body );
		$this->assertSame( $id, $body['job_id'] );
		$this->assertSame( 'index.html', $body['files'][0]['path'] );
		$this->assertSame( filesize( $job['output_dir'] . '/index.html' ), $body['files'][0]['size'] );
	}

	/**
	 * A custom template is filled with the streamed files JSON.
	 *
	 * @return void
	 */
	public function test_custom_payload() {
		$this->configure(
			array(
				'rest_payload' => 'custom',
				'rest_body'    => '{"files":{files},"site":"{site_url}"}',
			)
		);

		$id = str_repeat( 'b', 20 );
		$this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );

		$result = AOUWAL_REST_Target::deploy( $id );

		$this->assertTrue( (bool) $result['ok'], wp_json_encode( $result ) );
		$body = json_decode( $this->request['body'], true );
		$this->assertSame( 'index.html', $body['files'][0]['path'] );
		$this->assertSame( home_url( '/' ), $body['site'] );
	}

	/**
	 * A bearer token becomes an Authorization header.
	 *
	 * @return void
	 */
	public function test_bearer_auth() {
		$this->configure(
			array(
				'rest_auth'  => 'bearer',
				'rest_token' => (string) AOUWAL_Network::encrypt( 'secret-token' ),
			)
		);

		$id = str_repeat( 'c', 20 );
		$this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );

		AOUWAL_REST_Target::deploy( $id );

		$this->assertSame( 'Bearer secret-token', $this->request['headers']['Authorization'] );
	}

	/**
	 * A 500 is reported and not retried when retries are zero.
	 *
	 * @return void
	 */
	public function test_failure_is_reported() {
		$this->configure();
		$this->response = array( 'status' => 500, 'body' => 'broken' );

		$id = str_repeat( 'd', 20 );
		$this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );

		$result = AOUWAL_REST_Target::deploy( $id );

		$this->assertFalse( (bool) $result['ok'] );
		$this->assertSame( 500, (int) $result['status'] );
		$this->assertStringContainsString( 'HTTP 500', $result['message'] );
	}
}
