<?php
/**
 * Scheduler cron entry points and their guards.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Exporter;
use AOUWAL_Scheduler;

/**
 * Covers the debounce queue and the locked/paused run guards.
 */
class SchedulerRunsTest extends IntegrationTestCase {

	/**
	 * Collected skip log lines.
	 *
	 * @var string[]
	 */
	protected $skipped = array();

	/**
	 * Register the skip logger and clear events.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		AOUWAL_Scheduler::clear_events();
		$this->skipped = array();
		add_action( 'aouwal_export_skipped', array( $this, 'collect' ) );
	}

	/**
	 * Remove the logger and events.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_action( 'aouwal_export_skipped', array( $this, 'collect' ) );
		AOUWAL_Scheduler::clear_events();
		delete_option( 'aouwal_export_lock' );
		parent::tear_down();
	}

	/**
	 * Record a skip line.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	public function collect( $message ) {
		$this->skipped[] = (string) $message;
	}

	/**
	 * queue_debounced() schedules once per burst.
	 *
	 * @return void
	 */
	public function test_queue_debounced() {
		$this->assertFalse( wp_next_scheduled( AOUWAL_Scheduler::DEBOUNCE_HOOK ) );

		$this->call( new AOUWAL_Scheduler(), 'queue_debounced' );
		$first = wp_next_scheduled( AOUWAL_Scheduler::DEBOUNCE_HOOK );
		$this->assertNotFalse( $first );
		$this->assertGreaterThan( time(), $first );

		$this->call( new AOUWAL_Scheduler(), 'queue_debounced' );
		$this->assertSame( $first, wp_next_scheduled( AOUWAL_Scheduler::DEBOUNCE_HOOK ) );
	}

	/**
	 * run_recurring() ignores every non-recurring mode.
	 *
	 * @return void
	 */
	public function test_run_recurring_mode_guard() {
		foreach ( array( 'off', 'publish' ) as $mode ) {
			update_option( 'aouwal_settings', array( 'schedule_mode' => $mode ) );
			AOUWAL_Scheduler::run_recurring();
			$this->assertSame( array(), get_option( 'aouwal_jobs', array() ), $mode );
		}
	}

	/**
	 * run_debounced() only runs in publish mode.
	 *
	 * @return void
	 */
	public function test_run_debounced_mode_guard() {
		update_option( 'aouwal_settings', array( 'schedule_mode' => 'hourly' ) );
		AOUWAL_Scheduler::run_debounced();
		$this->assertSame( array(), get_option( 'aouwal_jobs', array() ) );
	}

	/**
	 * A locked export is skipped and retried in five minutes.
	 *
	 * @return void
	 */
	public function test_run_export_locked() {
		update_option(
			'aouwal_export_lock',
			array(
				'job_id' => str_repeat( 'a', 20 ),
				'time'   => time(),
				'pid'    => 1,
			)
		);

		$result = AOUWAL_Scheduler::run_export( AOUWAL_Scheduler::RECURRING_HOOK );

		$this->assertSame( 'locked', $result );
		$this->assertSame( array(), get_option( 'aouwal_jobs', array() ) );
		$this->assertNotEmpty( $this->skipped );
		$this->assertStringContainsString( 'is locked by job', $this->skipped[0] );

		$next = wp_next_scheduled( AOUWAL_Scheduler::RECURRING_HOOK );
		$this->assertNotFalse( $next );
		$this->assertGreaterThanOrEqual( time() + 240, $next );
	}

	/**
	 * A paused export is skipped and retried in an hour.
	 *
	 * @return void
	 */
	public function test_run_export_paused() {
		$id = str_repeat( 'b', 20 );
		$this->make_job( $id, AOUWAL_Exporter::PHASE_PAUSED );

		$result = AOUWAL_Scheduler::run_export( AOUWAL_Scheduler::DEBOUNCE_HOOK );

		$this->assertSame( 'paused', $result );
		$this->assertNotEmpty( $this->skipped );
		$this->assertStringContainsString( 'is paused', $this->skipped[0] );

		$next = wp_next_scheduled( AOUWAL_Scheduler::DEBOUNCE_HOOK );
		$this->assertNotFalse( $next );
		$this->assertGreaterThanOrEqual( time() + HOUR_IN_SECONDS - 5, $next );
	}

	/**
	 * log() fires the skip action for integrations.
	 *
	 * @return void
	 */
	public function test_log() {
		$this->call( new AOUWAL_Scheduler(), 'log', array( 'hello' ) );
		$this->assertSame( array( 'hello' ), $this->skipped );
	}
}
