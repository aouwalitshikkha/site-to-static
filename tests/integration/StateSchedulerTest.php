<?php
/**
 * Export state identifiers and scheduler configuration.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Exporter;
use AOUWAL_Export_State;
use AOUWAL_Scheduler;

/**
 * Covers the state keys and the schedule/debounce helpers.
 */
class StateSchedulerTest extends IntegrationTestCase {

	/**
	 * Clear cron events.
	 *
	 * @return void
	 */
	public function tear_down() {
		AOUWAL_Scheduler::clear_events();
		parent::tear_down();
	}

	/**
	 * Exporter construction, state table and hash.
	 *
	 * @return void
	 */
	public function test_state_identifiers() {
		global $wpdb;

		$exporter = new AOUWAL_Exporter();
		$this->assertInstanceOf( AOUWAL_Exporter::class, $exporter );
		$this->assertSame( $wpdb->prefix . 'aouwal_export_state', AOUWAL_Export_State::table() );

		$hash = AOUWAL_Export_State::hash( 'page', 'https://example.test/a/' );
		$this->assertSame( md5( 'page|https://example.test/a/' ), $hash );
		$this->assertSame( $hash, AOUWAL_Export_State::hash( 'page', 'https://example.test/a/' ) );
		$this->assertNotSame( $hash, AOUWAL_Export_State::hash( 'asset', 'https://example.test/a/' ) );
	}

	/**
	 * Mode, interval and the custom schedule key.
	 *
	 * @return void
	 */
	public function test_schedule_settings() {
		$this->assertSame( 'off', AOUWAL_Scheduler::mode() );

		update_option( 'aouwal_settings', array( 'schedule_mode' => 'daily' ) );
		$this->assertSame( 'daily', AOUWAL_Scheduler::mode() );

		update_option( 'aouwal_settings', array( 'schedule_mode' => 'bogus' ) );
		$this->assertSame( 'off', AOUWAL_Scheduler::mode() );

		update_option( 'aouwal_settings', array( 'schedule_mode' => 'custom', 'schedule_interval' => 0 ) );
		$this->assertSame( HOUR_IN_SECONDS, AOUWAL_Scheduler::interval_seconds() );
		$this->assertSame( 'aouwal_custom_1h', AOUWAL_Scheduler::custom_schedule_key() );

		update_option( 'aouwal_settings', array( 'schedule_interval' => 999 ) );
		$this->assertSame( 168 * HOUR_IN_SECONDS, AOUWAL_Scheduler::interval_seconds() );
		$this->assertSame( 'aouwal_custom_168h', AOUWAL_Scheduler::custom_schedule_key() );

		$schedules = AOUWAL_Scheduler::cron_schedules( array() );
		$this->assertArrayHasKey( 'aouwal_custom_168h', $schedules );
		$this->assertSame( 168 * HOUR_IN_SECONDS, $schedules['aouwal_custom_168h']['interval'] );
	}

	/**
	 * init() registers the cron and post hooks.
	 *
	 * @return void
	 */
	public function test_init_registers_hooks() {
		AOUWAL_Scheduler::init();

		$this->assertNotFalse( has_action( 'init', array( 'AOUWAL_Scheduler', 'sync' ) ) );
		$this->assertNotFalse( has_action( 'transition_post_status', array( 'AOUWAL_Scheduler', 'on_post_change' ) ) );
		$this->assertNotFalse( has_action( 'before_delete_post', array( 'AOUWAL_Scheduler', 'on_delete' ) ) );
		$this->assertNotFalse( has_action( AOUWAL_Scheduler::RECURRING_HOOK, array( 'AOUWAL_Scheduler', 'run_recurring' ) ) );
		$this->assertNotFalse( has_action( AOUWAL_Scheduler::DEBOUNCE_HOOK, array( 'AOUWAL_Scheduler', 'run_debounced' ) ) );
	}

	/**
	 * sync creates the recurring event for fixed and custom modes.
	 *
	 * @return void
	 */
	public function test_sync() {
		update_option( 'aouwal_settings', array( 'schedule_mode' => 'hourly' ) );
		AOUWAL_Scheduler::sync();
		$this->assertSame( 'hourly', wp_get_schedule( AOUWAL_Scheduler::RECURRING_HOOK ) );

		update_option( 'aouwal_settings', array( 'schedule_mode' => 'custom', 'schedule_interval' => 3 ) );
		AOUWAL_Scheduler::sync();
		$this->assertSame( 'aouwal_custom_3h', wp_get_schedule( AOUWAL_Scheduler::RECURRING_HOOK ) );

		update_option( 'aouwal_settings', array( 'schedule_mode' => 'off' ) );
		AOUWAL_Scheduler::sync();
		$this->assertFalse( wp_next_scheduled( AOUWAL_Scheduler::RECURRING_HOOK ) );
	}

	/**
	 * Publish mode queues one debounced event for a matching post.
	 *
	 * @return void
	 */
	public function test_post_change() {
		update_option(
			'aouwal_settings',
			array(
				'schedule_mode' => 'publish',
				'post_types'    => array( 'post' ),
			)
		);

		$post = self::factory()->post->create_and_get(
			array(
				'post_title'  => 'Scheduled',
				'post_status' => 'publish',
			)
		);

		AOUWAL_Scheduler::on_post_change( 'publish', 'draft', $post );
		$this->assertNotFalse( wp_next_scheduled( AOUWAL_Scheduler::DEBOUNCE_HOOK ) );

		wp_clear_scheduled_hook( AOUWAL_Scheduler::DEBOUNCE_HOOK );
		update_option( 'aouwal_settings', array( 'schedule_mode' => 'off' ) );
		AOUWAL_Scheduler::on_post_change( 'publish', 'draft', $post );
		$this->assertFalse( wp_next_scheduled( AOUWAL_Scheduler::DEBOUNCE_HOOK ) );
	}

	/**
	 * Deleting a published post queues the same debounce; clear_events clears.
	 *
	 * @return void
	 */
	public function test_delete_and_clear() {
		update_option( 'aouwal_settings', array( 'schedule_mode' => 'publish' ) );
		$post_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );

		AOUWAL_Scheduler::on_delete( $post_id );
		$this->assertNotFalse( wp_next_scheduled( AOUWAL_Scheduler::DEBOUNCE_HOOK ) );

		AOUWAL_Scheduler::clear_events();
		$this->assertFalse( wp_next_scheduled( AOUWAL_Scheduler::DEBOUNCE_HOOK ) );
		$this->assertFalse( wp_next_scheduled( AOUWAL_Scheduler::RECURRING_HOOK ) );
	}
}
