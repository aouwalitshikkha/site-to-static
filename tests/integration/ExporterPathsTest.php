<?php
/**
 * Exporter paths, mode and latest job selection.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Exporter;
use AOUWAL_Settings;

/**
 * Covers the storage location and job lookup used by admin and CLI.
 */
class ExporterPathsTest extends IntegrationTestCase {

	/**
	 * Reset runtime settings.
	 *
	 * @return void
	 */
	public function tear_down() {
		AOUWAL_Settings::set_runtime( array() );
		parent::tear_down();
	}

	/**
	 * The base directory follows uploads and the export dir filter.
	 *
	 * @return void
	 */
	public function test_base_dir_and_storage() {
		global $wpdb;

		$uploads = wp_upload_dir();
		$default = trailingslashit( $uploads['basedir'] ) . 'aouwal-static-site-export';

		$this->assertSame( untrailingslashit( $default ), AOUWAL_Exporter::base_dir() );
		$this->assertContains( untrailingslashit( $default ), AOUWAL_Exporter::storage_dirs() );

		$custom = get_temp_dir() . 'aouwal-export-custom-' . wp_generate_password( 6, false, false );
		$filter = static function () use ( $custom ) {
			return $custom . '/';
		};
		add_filter( 'aouwal_export_dir', $filter );

		$this->assertSame( untrailingslashit( $custom ), AOUWAL_Exporter::base_dir() );
		$dirs = AOUWAL_Exporter::storage_dirs();
		$this->assertContains( untrailingslashit( $custom ), $dirs );
		$this->assertContains( untrailingslashit( $default ), $dirs );

		remove_filter( 'aouwal_export_dir', $filter );

		$exporter = new AOUWAL_Exporter();
		$this->assertSame( $wpdb->prefix . 'aouwal_job_items', $exporter->table() );
	}

	/**
	 * Mode defaults to full and honors settings and runtime overrides.
	 *
	 * @return void
	 */
	public function test_mode() {
		$exporter = new AOUWAL_Exporter();

		$this->assertSame( 'full', $exporter->mode() );

		update_option( 'aouwal_settings', array( 'export_mode' => 'changed' ) );
		$this->assertSame( 'changed', $exporter->mode() );

		AOUWAL_Settings::set_runtime( array( 'export_mode' => 'full' ) );
		$this->assertSame( 'full', $exporter->mode() );

		AOUWAL_Settings::set_runtime( array() );
		update_option( 'aouwal_settings', array( 'export_mode' => 'weird' ) );
		$this->assertSame( 'full', $exporter->mode() );
	}

	/**
	 * The newest finished job wins, and a restored job overrides it.
	 *
	 * @return void
	 */
	public function test_latest_done_job() {
		$old = str_repeat( 'a', 20 );
		$new = str_repeat( 'b', 20 );

		$this->make_job( $old, AOUWAL_Exporter::PHASE_DONE );
		$this->make_job( $new, AOUWAL_Exporter::PHASE_DONE );
		$this->make_job( str_repeat( 'c', 20 ), AOUWAL_Exporter::PHASE_CRAWL );

		$this->assertSame( $new, AOUWAL_Exporter::latest_done_job()['id'] );

		AOUWAL_Exporter::restore( $old );
		$this->assertSame( $old, AOUWAL_Exporter::latest_done_job()['id'] );

		AOUWAL_Exporter::clear_active();
		$this->assertSame( $new, AOUWAL_Exporter::latest_done_job()['id'] );
	}

	/**
	 * With no finished job, latest_done_job is null.
	 *
	 * @return void
	 */
	public function test_latest_without_done() {
		$this->make_job( str_repeat( 'd', 20 ), AOUWAL_Exporter::PHASE_CRAWL );

		$this->assertNull( AOUWAL_Exporter::latest_done_job() );
	}
}
