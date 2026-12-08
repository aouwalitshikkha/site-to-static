<?php
/**
 * Export state rows and baseline.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Export_State;

/**
 * Covers the changed-only state table.
 */
class ExportStateTest extends IntegrationTestCase {

	/**
	 * Save, read, list and delete one page row.
	 *
	 * @return void
	 */
	public function test_save_get_list_delete() {
		$job = str_repeat( 'e', 20 );
		$url = home_url( '/a/' );

		AOUWAL_Export_State::save(
			$job,
			'page',
			$url,
			'a/index.html',
			array(
				'fingerprint' => 'fp-1',
				'etag'        => 'etag-1',
				'bytes'       => 123,
			)
		);

		$row = AOUWAL_Export_State::get( 'page', $url );
		$this->assertNotNull( $row );
		$this->assertSame( 'a/index.html', $row->local_path );
		$this->assertSame( 'fp-1', $row->fingerprint );
		$this->assertSame( 'etag-1', $row->etag );
		$this->assertSame( 123, (int) $row->bytes );

		$many = AOUWAL_Export_State::get_many( 'page', array( $url, home_url( '/missing/' ) ) );
		$this->assertArrayHasKey( $url, $many );
		$this->assertCount( 1, $many );

		$rows = AOUWAL_Export_State::rows_for_job( $job );
		$this->assertCount( 1, $rows );

		AOUWAL_Export_State::delete( array( AOUWAL_Export_State::hash( 'page', $url ) ) );
		$this->assertNull( AOUWAL_Export_State::get( 'page', $url ) );
	}

	/**
	 * The baseline records the job, output directory and signature.
	 *
	 * @return void
	 */
	public function test_baseline_round_trip() {
		$job = str_repeat( 'f', 20 );
		$dir = get_temp_dir() . 'aouwal-baseline-' . $job;
		$this->dirs[] = $dir;
		wp_mkdir_p( $dir );

		AOUWAL_Export_State::set_baseline( $job, $dir, 'signature-1' );
		$baseline = AOUWAL_Export_State::baseline();

		$this->assertIsArray( $baseline );
		$this->assertSame( $job, $baseline['job_id'] );
		$this->assertSame( $dir, $baseline['output_dir'] );
		$this->assertSame( 'signature-1', $baseline['signature'] );

		AOUWAL_Export_State::clear_baseline();
		$this->assertNull( AOUWAL_Export_State::baseline() );
	}

	/**
	 * The signature is stable for an unchanged site.
	 *
	 * @return void
	 */
	public function test_signature_is_stable() {
		$this->assertSame( AOUWAL_Export_State::signature(), AOUWAL_Export_State::signature() );
	}

	/**
	 * An output-affecting setting changes the signature.
	 *
	 * @return void
	 */
	public function test_signature_changes_with_output_setting() {
		$before = AOUWAL_Export_State::signature();

		update_option( 'aouwal_settings', array( 'page_404' => 'builtin' ) );

		$this->assertNotSame( $before, AOUWAL_Export_State::signature() );
	}

	/**
	 * A permalink change invalidates the baseline.
	 *
	 * @return void
	 */
	public function test_signature_changes_with_permalink_structure() {
		$before = AOUWAL_Export_State::signature();

		update_option( 'permalink_structure', '/%postname%/' );

		$this->assertNotSame( $before, AOUWAL_Export_State::signature() );
	}

	/**
	 * A non-output setting does not invalidate the baseline.
	 *
	 * @return void
	 */
	public function test_signature_ignores_schedule_mode() {
		$before = AOUWAL_Export_State::signature();

		update_option( 'aouwal_settings', array( 'schedule_mode' => 'daily' ) );

		$this->assertSame( $before, AOUWAL_Export_State::signature() );
	}
}
