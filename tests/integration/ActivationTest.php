<?php
/**
 * Activation, schema and deactivation.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Scheduler;
use AOUWAL_Settings;

/**
 * WordPress lifecycle tests.
 */
class ActivationTest extends IntegrationTestCase {

	/**
	 * Both custom tables exist after the installer runs.
	 *
	 * @return void
	 */
	public function test_schema_tables_exist() {
		global $wpdb;

		$items = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'aouwal_job_items' ) );
		$state = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'aouwal_export_state' ) );

		$this->assertSame( $wpdb->prefix . 'aouwal_job_items', $items );
		$this->assertSame( $wpdb->prefix . 'aouwal_export_state', $state );
	}

	/**
	 * Activation records the current schema version.
	 *
	 * @return void
	 */
	public function test_activation_sets_db_version() {
		delete_option( 'aouwal_db_version' );
		aouwal_activate();

		$this->assertSame( AOUWAL_DB_VERSION, get_option( 'aouwal_db_version' ) );
	}

	/**
	 * Defaults are the documented safe values.
	 *
	 * @return void
	 */
	public function test_default_settings() {
		$this->assertSame( 'full', AOUWAL_Settings::get( 'export_mode' ) );
		$this->assertSame( 0, (int) AOUWAL_Settings::get( 'show_credit' ) );
		$this->assertSame( 'off', AOUWAL_Settings::get( 'schedule_mode' ) );
		$this->assertSame( 1, (int) AOUWAL_Settings::get( 'generate_sitemap' ) );
	}

	/**
	 * Deactivation removes the scheduled events.
	 *
	 * @return void
	 */
	public function test_deactivation_clears_scheduled_events() {
		update_option( 'aouwal_settings', array( 'schedule_mode' => 'hourly' ) );
		AOUWAL_Scheduler::sync();
		$this->assertNotFalse( wp_next_scheduled( 'aouwal_scheduled_export' ) );

		aouwal_deactivate();

		$this->assertFalse( wp_next_scheduled( 'aouwal_scheduled_export' ) );
		$this->assertFalse( wp_next_scheduled( 'aouwal_debounce_export' ) );
		$this->assertFalse( wp_next_scheduled( 'aouwal_refresh_static' ) );
	}
}
