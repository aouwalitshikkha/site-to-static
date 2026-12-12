<?php
/**
 * Export state rows and baseline.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Exporter;
use AOUWAL_Export_State;

/**
 * Covers the changed-only state table.
 */
class ExportStateTest extends IntegrationTestCase {

	/**
	 * Rows for done and skipped items are adopted; an errored item is not.
	 *
	 * @return void
	 */
	public function test_adopt_only_done_and_skipped() {
		global $wpdb;

		$old = str_repeat( 'a', 20 );
		$new = str_repeat( 'b', 20 );

		$urls = array( home_url( '/done/' ), home_url( '/skipped/' ), home_url( '/error/' ) );
		foreach ( $urls as $url ) {
			AOUWAL_Export_State::save( $old, 'page', $url, 'x/index.html', array( 'fingerprint' => 'fp' ) );
		}

		$this->add_item( $new, $urls[0], 'done' );
		$this->add_item( $new, $urls[1], 'skipped' );
		$this->add_item( $new, $urls[2], 'error' );

		AOUWAL_Export_State::adopt( $new, $wpdb->prefix . 'aouwal_job_items' );

		$this->assertSame( $new, AOUWAL_Export_State::get( 'page', $urls[0] )->job_id );
		$this->assertSame( $new, AOUWAL_Export_State::get( 'page', $urls[1] )->job_id );
		$this->assertSame( $old, AOUWAL_Export_State::get( 'page', $urls[2] )->job_id );
	}

	/**
	 * The page fingerprint compares text, not markup.
	 *
	 * @return void
	 */
	public function test_page_fingerprint_ignores_markup() {
		$exporter = new AOUWAL_Exporter();

		$one = $this->call(
			$exporter,
			'page_fingerprint',
			array( '<html><head><script>var x=1;</script><style>p{}</style></head><body><p>Hello   world</p></body></html>' )
		);
		$two = $this->call(
			$exporter,
			'page_fingerprint',
			array( '<main><h1>Hello</h1> <span>world</span></main>' )
		);

		$this->assertSame( 'Hello world', $one );
		$this->assertSame( $one, $two );
	}

	/**
	 * Orphan state rows and files are removed only in a reused changed run.
	 *
	 * @return void
	 */
	public function test_cleanup_orphans() {
		$id  = str_repeat( 'c', 20 );
		$job = $this->make_job(
			$id,
			AOUWAL_Exporter::PHASE_DONE,
			array(
				'mode'   => 'changed',
				'reused' => 1,
			)
		);

		file_put_contents( $job['output_dir'] . '/orphan.html', 'orphan' );
		file_put_contents( $job['output_dir'] . '/kept.html', 'kept' );

		AOUWAL_Export_State::save( $id, 'page', home_url( '/orphan/' ), 'orphan.html' );
		AOUWAL_Export_State::save( $id, 'page', home_url( '/kept/' ), 'kept.html' );
		$this->add_item( $id, home_url( '/kept/' ), 'done' );

		$exporter = new AOUWAL_Exporter();
		$writer   = new \ReflectionProperty( 'AOUWAL_Exporter', 'writer' );
		$writer->setAccessible( true );
		$writer->getValue( $exporter )->set_output_dir( $job['output_dir'] );

		$this->assertSame( 1, $this->call( $exporter, 'cleanup_orphans', array( $id, $job ) ) );
		$this->assertFileDoesNotExist( $job['output_dir'] . '/orphan.html' );
		$this->assertFileExists( $job['output_dir'] . '/kept.html' );
		$this->assertNull( AOUWAL_Export_State::get( 'page', home_url( '/orphan/' ) ) );
		$this->assertNotNull( AOUWAL_Export_State::get( 'page', home_url( '/kept/' ) ) );

		// A full export starts from an empty directory and never deletes.
		$full = $job;
		$full['mode']   = 'full';
		$full['reused'] = 0;
		$this->assertSame( 0, $this->call( $exporter, 'cleanup_orphans', array( $id, $full ) ) );
	}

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
