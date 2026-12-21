<?php
/**
 * Deploy option accessors, fingerprints and small state helpers.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Deploy;
use AOUWAL_Exporter;

/**
 * Covers the values shared by the Deploy screen and deployment runner.
 */
class DeployStateTest extends IntegrationTestCase {

	/**
	 * Options merge defaults and staging has its own name.
	 *
	 * @return void
	 */
	public function test_options() {
		update_option( 'aouwal_environments', array( 'enabled' => 0 ) );
		$this->assertSame( 'aouwal_deploy', AOUWAL_Deploy::option_name() );

		update_option(
			'aouwal_deploy',
			array(
				'github_owner'   => 'owner',
				'github_enabled' => 1,
			)
		);

		$all = AOUWAL_Deploy::all();
		$this->assertSame( 'owner', $all['github_owner'] );
		$this->assertSame( 1, (int) $all['github_enabled'] );
		$this->assertSame( 'main', $all['github_branch'] );
		$this->assertSame( 'owner', AOUWAL_Deploy::get( 'github_owner' ) );
		$this->assertSame( 'fallback', AOUWAL_Deploy::get( 'missing', 'fallback' ) );

		update_option(
			'aouwal_environments',
			array(
				'enabled' => 1,
				'active'  => 'staging',
			)
		);
		$this->assertSame( 'aouwal_deploy_staging', AOUWAL_Deploy::option_name() );
	}

	/**
	 * A fingerprint ignores non-connection toggles and changes with values.
	 *
	 * @return void
	 */
	public function test_fingerprint() {
		$input = array(
			'github_owner'     => 'owner',
			'github_repo'      => 'repo',
			'github_branch'    => 'main',
			'github_token'     => 'token',
			'github_on_export' => 0,
		);

		$one = AOUWAL_Deploy::fingerprint( 'github', $input );
		$this->assertSame( $one, AOUWAL_Deploy::fingerprint( 'github', $input ) );

		$input['github_on_export'] = 1;
		$this->assertSame( $one, AOUWAL_Deploy::fingerprint( 'github', $input ) );

		$input['github_owner'] = 'other';
		$this->assertNotSame( $one, AOUWAL_Deploy::fingerprint( 'github', $input ) );

		$input['github_clear'] = 1;
		$this->assertNotSame( $one, AOUWAL_Deploy::fingerprint( 'github', $input ) );

		$this->assertSame( '', AOUWAL_Deploy::fingerprint( 'missing', $input ) );
	}

	/**
	 * Publication IDs come from the stored history.
	 *
	 * @return void
	 */
	public function test_publication_job_ids() {
		$one = str_repeat( 'a', 20 );
		$two = str_repeat( 'b', 20 );
		$this->make_job( $one, AOUWAL_Exporter::PHASE_DONE );
		$this->make_job( $two, AOUWAL_Exporter::PHASE_DONE );

		AOUWAL_Deploy::record_publications(
			$one,
			array(
				array( 'ok' => true, 'target' => 'github', 'commit' => 'c1', 'url' => 'u1' ),
			)
		);
		AOUWAL_Deploy::record_publications(
			$two,
			array(
				array( 'ok' => true, 'target' => 'github', 'commit' => 'c2', 'url' => 'u2' ),
			)
		);

		$ids = AOUWAL_Deploy::publication_job_ids();
		$this->assertContains( $one, $ids );
		$this->assertContains( $two, $ids );
		$this->assertSame( 2, count( array_unique( $ids ) ) );
	}

	/**
	 * Summary dispatches to the target summary, and unknown targets are empty.
	 *
	 * @return void
	 */
	public function test_summary() {
		update_option(
			'aouwal_deploy',
			array(
				'github_owner' => 'owner',
				'github_repo'  => 'repo',
			)
		);
		$this->assertSame( 'owner/repo', AOUWAL_Deploy::summary( 'github' ) );
		$this->assertSame( '', AOUWAL_Deploy::summary( 'missing' ) );
	}

	/**
	 * Deploying state is the per-job transient; last_results reads the job.
	 *
	 * @return void
	 */
	public function test_deploying_state() {
		$id = str_repeat( 'c', 20 );
		$this->assertFalse( AOUWAL_Deploy::is_deploying( $id ) );

		set_transient( 'aouwal_deploy_' . $id, 1, 60 );
		$this->assertTrue( AOUWAL_Deploy::is_deploying( $id ) );
		delete_transient( 'aouwal_deploy_' . $id );

		$this->assertSame( array(), AOUWAL_Deploy::last_results( array() ) );
		$job = array(
			'deploy' => array( array( 'target' => 'github', 'ok' => true ) ),
		);
		$this->assertSame( $job['deploy'], AOUWAL_Deploy::last_results( $job ) );
	}

	/**
	 * Unknown target tests fail with a clear message.
	 *
	 * @return void
	 */
	public function test_unknown_target_test() {
		$result = AOUWAL_Deploy::test_target( 'missing' );

		$this->assertFalse( $result['ok'] );
		$this->assertSame( 'missing', $result['target'] );
		$this->assertStringContainsString( 'Unknown deployment target', $result['message'] );
	}

	/**
	 * deploy_job with no enabled targets is a no-op.
	 *
	 * @return void
	 */
	public function test_deploy_job_without_targets() {
		update_option( 'aouwal_deploy', array() );
		$id = str_repeat( 'd', 20 );
		$this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );

		$this->assertSame( array(), AOUWAL_Deploy::deploy_job( $id, array() ) );
		$this->assertFalse( AOUWAL_Deploy::is_deploying( $id ) );
	}

	/**
	 * Deployment progress is stored, read back and cleared per job.
	 *
	 * @return void
	 */
	public function test_progress_round_trip() {
		$id = str_repeat( 'e', 20 );

		$idle = AOUWAL_Deploy::get_progress( $id );
		$this->assertSame( 'idle', $idle['state'] );
		$this->assertSame( 0, $idle['percent'] );
		$this->assertSame( $id, $idle['job'] );

		AOUWAL_Deploy::set_progress( $id, 40, 'Uploading files', 'running', true );
		$running = AOUWAL_Deploy::get_progress( $id );
		$this->assertSame( 40, $running['percent'] );
		$this->assertSame( 'Uploading files', $running['message'] );
		$this->assertSame( 'running', $running['state'] );
		$this->assertGreaterThan( 0, $running['started'] );

		AOUWAL_Deploy::set_progress( $id, 100, 'Deployment complete.', 'done', true );
		$this->assertSame( 'done', AOUWAL_Deploy::get_progress( $id )['state'] );
		$this->assertSame( 100, AOUWAL_Deploy::get_progress( $id )['percent'] );

		AOUWAL_Deploy::clear_progress( $id );
		$this->assertSame( 'idle', AOUWAL_Deploy::get_progress( $id )['state'] );
	}
}
