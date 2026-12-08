<?php
/**
 * Schema upgrade and legacy cleanup.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

/**
 * Covers maybe_upgrade() and legacy option cleanup.
 *
 * The legacy table rename and drop are not exercised here: MySQL DDL commits
 * implicitly and breaks the test transaction, so those two one-time paths are
 * verified in the manual release smoke test instead.
 */
class UpgradeTest extends IntegrationTestCase {

	/**
	 * An old DB version receives the current schema and version.
	 *
	 * @return void
	 */
	public function test_maybe_upgrade_installs_current_schema() {
		update_option( 'aouwal_db_version', '1' );

		aouwal_maybe_upgrade();

		$this->assertSame( AOUWAL_DB_VERSION, get_option( 'aouwal_db_version' ) );

		global $wpdb;
		$items = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'aouwal_job_items' ) );
		$state = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'aouwal_export_state' ) );

		$this->assertSame( $wpdb->prefix . 'aouwal_job_items', $items );
		$this->assertSame( $wpdb->prefix . 'aouwal_export_state', $state );
	}

	/**
	 * A current version is left alone.
	 *
	 * @return void
	 */
	public function test_maybe_upgrade_is_idempotent() {
		update_option( 'aouwal_db_version', AOUWAL_DB_VERSION );

		aouwal_maybe_upgrade();

		$this->assertSame( AOUWAL_DB_VERSION, get_option( 'aouwal_db_version' ) );
	}

	/**
	 * Pre-release options are removed.
	 *
	 * @return void
	 */
	public function test_legacy_options_are_removed() {
		update_option( 'wse_settings', array( 'legacy' => 1 ) );
		update_option( 'wse_jobs', array( 'legacy' => 1 ) );
		update_option( 'sts_settings', array( 'legacy' => 1 ) );
		update_option( 'sts_jobs', array( 'legacy' => 1 ) );

		aouwal_remove_legacy_data();

		$this->assertFalse( get_option( 'wse_settings' ) );
		$this->assertFalse( get_option( 'wse_jobs' ) );
		$this->assertFalse( get_option( 'sts_settings' ) );
		$this->assertFalse( get_option( 'sts_jobs' ) );
	}
}
