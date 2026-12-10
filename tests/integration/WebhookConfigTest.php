<?php
/**
 * Webhook configuration and connection test.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Webhooks;
use WP_Error;

/**
 * Covers events, sanitizing and the test request.
 */
class WebhookConfigTest extends IntegrationTestCase {

	/**
	 * HTTP status for the mock.
	 *
	 * @var int
	 */
	protected $status = 200;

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
	 * Answer with the configured status.
	 *
	 * @param false|array|WP_Error $preempt Preempt.
	 * @param array                $args    Args.
	 * @param string               $url     URL.
	 * @return array
	 */
	public function mock_http( $preempt, $args, $url ) {
		return array(
			'headers'  => array(),
			'body'     => 'ok',
			'response' => array(
				'code'    => (int) $this->status,
				'message' => '',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Event keys and hints stay in sync.
	 *
	 * @return void
	 */
	public function test_events() {
		$events = AOUWAL_Webhooks::events();
		$hints  = AOUWAL_Webhooks::hints();

		$this->assertCount( 9, $events );
		$this->assertArrayHasKey( 'export.completed', $events );
		$this->assertArrayHasKey( 'deploy.rolled_back', $events );
		$this->assertSame( array_keys( $events ), array_keys( $hints ) );
		foreach ( $hints as $hint ) {
			$this->assertNotSame( '', $hint );
		}
	}

	/**
	 * init registers the delivery hooks.
	 *
	 * @return void
	 */
	public function test_init() {
		AOUWAL_Webhooks::init();

		$this->assertNotFalse( has_action( 'aouwal_export_started', array( 'AOUWAL_Webhooks', 'on_started' ) ) );
		$this->assertNotFalse( has_action( 'aouwal_export_finished', array( 'AOUWAL_Webhooks', 'on_finished' ) ) );
		$this->assertNotFalse( has_action( AOUWAL_Webhooks::CRON_HOOK, array( 'AOUWAL_Webhooks', 'deliver' ) ) );
	}

	/**
	 * Sanitize keeps subscribed events and a valid URL, encrypts the secret
	 * and drops an unsafe endpoint.
	 *
	 * @return void
	 */
	public function test_sanitize() {
		$out = AOUWAL_Webhooks::sanitize(
			array(
				'good' => array(
					'url'     => 'http://localhost/hook',
					'label'   => 'Local',
					'events'  => array( 'export.completed', 'bogus' ),
					'headers' => "X-Good: yes\nbad line",
					'secret'  => 'shh',
					'enabled' => 1,
					'timeout' => 999,
					'retries' => 9,
				),
				'bad'  => array(
					'url'    => 'http://example.com/hook',
					'events' => array( 'export.completed' ),
				),
			)
		);

		$this->assertCount( 1, $out );
		$row = reset( $out );

		$this->assertSame( 'Local', $row['label'] );
		$this->assertSame( array( 'export.completed' ), $row['events'] );
		$this->assertSame( 'X-Good: yes', $row['headers'] );
		$this->assertNotSame( 'shh', $row['secret'] );
		$this->assertNotSame( '', $row['secret'] );
		$this->assertSame( 60, $row['timeout'] );
		$this->assertSame( 5, $row['retries'] );
		$this->assertSame( 1, $row['enabled'] );
	}

	/**
	 * The test request succeeds on 2xx and reports a failure otherwise.
	 *
	 * @return void
	 */
	public function test_test_endpoint() {
		update_option(
			AOUWAL_Webhooks::OPTION,
			array(
				'ep1' => array(
					'enabled' => 1,
					'url'     => 'http://localhost/hook',
					'events'  => array( 'export.completed' ),
					'method'  => 'POST',
					'timeout' => 5,
					'retries' => 0,
				),
			),
			false
		);

		$ok = AOUWAL_Webhooks::test( 'ep1' );
		$this->assertTrue( $ok['ok'] );
		$this->assertStringContainsString( 'HTTP 200', $ok['message'] );

		$this->status = 500;
		$bad          = AOUWAL_Webhooks::test( 'ep1' );
		$this->assertFalse( $bad['ok'] );
		$this->assertStringContainsString( 'HTTP 500', $bad['message'] );
	}
}
