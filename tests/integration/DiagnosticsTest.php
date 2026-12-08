<?php
/**
 * Diagnostics checks.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Diagnostics;
use WP_Error;

/**
 * Runs the diagnostics with a mocked loopback request.
 */
class DiagnosticsTest extends IntegrationTestCase {

	/**
	 * Mock response or error.
	 *
	 * @var array|WP_Error
	 */
	protected $loopback = array( 'status' => 200 );

	/**
	 * Register the loopback mock.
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
		delete_transient( 'aouwal_diagnostics_' . get_current_user_id() );
		parent::tear_down();
	}

	/**
	 * Return the configured loopback result.
	 *
	 * @param false|array|WP_Error $preempt Preempt.
	 * @param array                $args    Args.
	 * @param string               $url     URL.
	 * @return array|WP_Error
	 */
	public function mock_http( $preempt, $args, $url ) {
		if ( $this->loopback instanceof WP_Error ) {
			return $this->loopback;
		}

		return array(
			'headers'  => array(),
			'body'     => 'ok',
			'response' => array(
				'code'    => (int) $this->loopback['status'],
				'message' => 'Mock',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Find a check by id.
	 *
	 * @param array  $checks Checks.
	 * @param string $id     ID.
	 * @return array|null
	 */
	protected function find( array $checks, $id ) {
		foreach ( $checks as $check ) {
			if ( $id === $check['id'] ) {
				return $check;
			}
		}
		return null;
	}

	/**
	 * Every section is reported with a valid status.
	 *
	 * @return void
	 */
	public function test_run_reports_sections() {
		$checks = AOUWAL_Diagnostics::run();

		$this->assertNotEmpty( $checks );
		foreach ( $checks as $check ) {
			$this->assertArrayHasKey( 'id', $check );
			$this->assertArrayHasKey( 'label', $check );
			$this->assertContains( $check['status'], array( 'pass', 'warn', 'fail' ) );
		}

		$loopback = $this->find( $checks, 'loopback' );
		$this->assertNotNull( $loopback );
		$this->assertSame( 'pass', $loopback['status'] );

		foreach ( array( 'permalinks', 'uploads', 'memory', 'execution', 'batch' ) as $id ) {
			$this->assertNotNull( $this->find( $checks, $id ), $id );
		}
	}

	/**
	 * A loopback failure is reported with a hint.
	 *
	 * @return void
	 */
	public function test_loopback_failure() {
		$this->loopback = new WP_Error( 'http_request_failed', 'Connection refused' );

		$checks   = AOUWAL_Diagnostics::run();
		$loopback = $this->find( $checks, 'loopback' );

		$this->assertNotNull( $loopback );
		$this->assertSame( 'fail', $loopback['status'] );
		$this->assertStringContainsString( 'Connection refused', $loopback['value'] );
		$this->assertNotSame( '', $loopback['hint'] );
	}

	/**
	 * The cached result is stored and returned.
	 *
	 * @return void
	 */
	public function test_cache() {
		$result = AOUWAL_Diagnostics::run_and_cache();

		$this->assertArrayHasKey( 'time', $result );
		$this->assertNotEmpty( $result['checks'] );

		$cached = AOUWAL_Diagnostics::cached();
		$this->assertArrayHasKey( 'checks', $cached );
		$this->assertSame( count( $result['checks'] ), count( $cached['checks'] ) );
	}
}
