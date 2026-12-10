<?php
/**
 * Generic REST target configuration.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Deploy;
use AOUWAL_Network;
use AOUWAL_REST_Target;

/**
 * Covers gating, sanitizing and the summary line.
 */
class RestTargetConfigTest extends IntegrationTestCase {

	/**
	 * Configure a localhost endpoint.
	 *
	 * @param array $extra Extra settings.
	 * @return void
	 */
	protected function target( array $extra = array() ) {
		update_option(
			'aouwal_deploy',
			array_merge(
				array(
					'rest_enabled' => 1,
					'rest_url'     => 'http://localhost/hook',
					'rest_auth'    => 'none',
					'rest_payload' => 'manifest',
				),
				$extra
			)
		);
	}

	/**
	 * Configured needs an enabled target, a valid URL and its credentials.
	 *
	 * @return void
	 */
	public function test_configured() {
		update_option( 'aouwal_deploy', array() );
		$this->assertFalse( AOUWAL_REST_Target::configured() );

		$this->target( array( 'rest_auth' => 'bearer' ) );
		$this->assertFalse( AOUWAL_REST_Target::configured() );

		$token = AOUWAL_Network::encrypt( 'token' );
		if ( is_wp_error( $token ) ) {
			$this->markTestSkipped( 'No crypto support.' );
		}

		$this->target(
			array(
				'rest_auth'  => 'bearer',
				'rest_token' => (string) $token,
			)
		);
		$this->assertTrue( AOUWAL_REST_Target::configured() );

		$this->target( array( 'rest_auth' => 'basic' ) );
		$this->assertFalse( AOUWAL_REST_Target::configured() );

		$this->target(
			array(
				'rest_auth' => 'basic',
				'rest_user' => 'alice',
				'rest_pass' => (string) AOUWAL_Network::encrypt( 'secret' ),
			)
		);
		$this->assertTrue( AOUWAL_REST_Target::configured() );

		$this->target( array( 'rest_url' => 'http://example.com/hook' ) );
		$this->assertFalse( AOUWAL_REST_Target::configured() );
	}

	/**
	 * Sanitize keeps the stored URL when the new one is unsafe, filters
	 * headers and success codes, and clamps the limits.
	 *
	 * @return void
	 */
	public function test_sanitize() {
		$this->target( array( 'rest_url' => 'http://localhost/old' ) );

		$out = AOUWAL_REST_Target::sanitize(
			array(
				'rest_enabled'     => 1,
				'rest_url'         => 'http://example.com/bad',
				'rest_method'      => 'delete',
				'rest_auth'        => 'weird',
				'rest_headers'     => "X-Good: yes\nbad header\nX-Bad: no\r\ninjected",
				'rest_payload'     => 'zip',
				'rest_success'     => '200, 299, 300, abc, 201',
				'rest_timeout'     => 999,
				'rest_retries'     => 9,
				'rest_private'     => 1,
				'rest_zip_max_mb'  => 0,
				'rest_manifest_max_mb' => 999,
			),
			AOUWAL_Deploy::all(),
			AOUWAL_Deploy::defaults(),
			array()
		);

		$this->assertSame( 'http://localhost/old', $out['rest_url'] );
		$this->assertSame( 'POST', $out['rest_method'] );
		$this->assertSame( 'none', $out['rest_auth'] );
		$this->assertSame( "X-Good: yes\nX-Bad: no", $out['rest_headers'] );
		$this->assertSame( 'zip', $out['rest_payload'] );
		$this->assertSame( '200,299,201', $out['rest_success'] );
		$this->assertSame( 300, $out['rest_timeout'] );
		$this->assertSame( 5, $out['rest_retries'] );
		$this->assertSame( 1, $out['rest_private'] );
		$this->assertSame( 1, $out['rest_zip_max_mb'] );
		$this->assertSame( 200, $out['rest_manifest_max_mb'] );
	}

	/**
	 * Token keep and clear follows the deploy secret rules.
	 *
	 * @return void
	 */
	public function test_token_keep_and_clear() {
		$token = AOUWAL_Network::encrypt( 'token' );
		if ( is_wp_error( $token ) ) {
			$this->markTestSkipped( 'No crypto support.' );
		}

		$this->target(
			array(
				'rest_auth'  => 'bearer',
				'rest_token' => (string) $token,
			)
		);

		$kept = AOUWAL_REST_Target::sanitize(
			array(
				'rest_enabled' => 1,
				'rest_url'     => 'http://localhost/hook',
				'rest_auth'    => 'bearer',
				'rest_token'   => '',
			),
			AOUWAL_Deploy::all(),
			AOUWAL_Deploy::defaults(),
			array()
		);
		update_option( 'aouwal_deploy', $kept );
		$this->assertTrue( AOUWAL_REST_Target::configured() );

		$cleared = AOUWAL_REST_Target::sanitize(
			array(
				'rest_enabled'    => 1,
				'rest_url'        => 'http://localhost/hook',
				'rest_auth'       => 'bearer',
				'rest_token_clear' => 1,
			),
			AOUWAL_Deploy::all(),
			AOUWAL_Deploy::defaults(),
			array()
		);
		update_option( 'aouwal_deploy', $cleared );
		$this->assertFalse( AOUWAL_REST_Target::configured() );
	}

	/**
	 * The summary shows the URL and payload mode.
	 *
	 * @return void
	 */
	public function test_summary() {
		$this->target( array( 'rest_payload' => 'custom' ) );
		$this->assertSame( 'http://localhost/hook (custom)', AOUWAL_REST_Target::summary() );

		update_option( 'aouwal_deploy', array() );
		$this->assertSame( '', AOUWAL_REST_Target::summary() );
	}
}
