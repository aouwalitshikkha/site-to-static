<?php
/**
 * Deployment settings and publication history.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Deploy;
use AOUWAL_Exporter;
use AOUWAL_Network;

/**
 * Covers token keep/clear, sanitizing and publication bookkeeping.
 */
class DeployPublicationTest extends IntegrationTestCase {

	/**
	 * A blank token keeps the stored value; an explicit clear removes it.
	 *
	 * @return void
	 */
	public function test_token_keep_and_clear() {
		$stored = (string) AOUWAL_Network::encrypt( 'secret-token' );
		update_option( 'aouwal_deploy', array( 'github_token' => $stored ) );

		$kept = AOUWAL_Deploy::sanitize(
			array(
				'_scope'        => 'github',
				'github_owner'  => 'owner',
				'github_repo'   => 'repo',
				'github_token'  => '',
				'github_branch' => 'main',
			)
		);
		update_option( 'aouwal_deploy', $kept );

		$this->assertTrue( AOUWAL_Deploy::has_token() );
		$this->assertSame( 'secret-token', AOUWAL_Deploy::token() );

		$invalid = AOUWAL_Deploy::sanitize(
			array(
				'_scope'       => 'github',
				'github_token' => 'has a space',
			)
		);
		update_option( 'aouwal_deploy', $invalid );
		$this->assertSame( 'secret-token', AOUWAL_Deploy::token() );

		$cleared = AOUWAL_Deploy::sanitize(
			array(
				'_scope'       => 'github',
				'github_clear' => 1,
			)
		);
		update_option( 'aouwal_deploy', $cleared );
		$this->assertFalse( AOUWAL_Deploy::has_token() );
	}

	/**
	 * Owner, repository and branch input is normalized; pruning needs a folder.
	 *
	 * @return void
	 */
	public function test_github_sanitize() {
		update_option( 'aouwal_deploy', array() );

		$out = AOUWAL_Deploy::sanitize(
			array(
				'_scope'        => 'github',
				'github_owner'  => ' My-Owner ',
				'github_repo'   => 'repo.git',
				'github_branch' => ' feature//one ',
				'github_path'   => '',
				'github_prune'  => 1,
			)
		);

		$this->assertSame( 'My-Owner', $out['github_owner'] );
		$this->assertSame( 'repo', $out['github_repo'] );
		$this->assertSame( 'feature/one', $out['github_branch'] );
		$this->assertSame( 0, (int) $out['github_prune'] );

		$scoped = AOUWAL_Deploy::sanitize(
			array(
				'_scope'        => 'github',
				'github_owner'  => 'owner',
				'github_repo'   => 'repo',
				'github_path'   => '/site/',
				'github_prune'  => 1,
				'github_branch' => '',
			)
		);
		$this->assertSame( 'site', $scoped['github_path'] );
		$this->assertSame( 1, (int) $scoped['github_prune'] );
		$this->assertSame( 'main', $scoped['github_branch'] );
	}

	/**
	 * A deployment marks the previous live row superseded and returns its ID.
	 *
	 * @return void
	 */
	public function test_publication_history() {
		delete_option( AOUWAL_Deploy::PUB_OPTION );

		$one = $this->make_job( str_repeat( 'a', 20 ), AOUWAL_Exporter::PHASE_DONE );
		$two = $this->make_job( str_repeat( 'b', 20 ), AOUWAL_Exporter::PHASE_DONE );

		$first = AOUWAL_Deploy::record_publications(
			$one['id'],
			array(
				array(
					'ok'     => true,
					'target' => 'github',
					'commit' => 'commit-1',
					'url'    => 'https://example.test/1',
					'tree'   => 'tree-1',
				),
			)
		);

		$this->assertArrayHasKey( 'github', $first );
		$row = AOUWAL_Deploy::publication( $first['github'] );
		$this->assertSame( 'live', $row['status'] );
		$this->assertSame( $one['id'], $row['job_id'] );
		$this->assertSame( 'commit-1', $row['reference'] );

		// The same job and reference is a duplicate, not a new publication.
		$again = AOUWAL_Deploy::record_publications(
			$one['id'],
			array(
				array(
					'ok'     => true,
					'target' => 'github',
					'commit' => 'commit-1',
					'url'    => 'https://example.test/1',
				),
			)
		);
		$this->assertSame( $first['github'], $again['github'] );
		$this->assertCount( 1, AOUWAL_Deploy::publications( 'github' ) );

		$second = AOUWAL_Deploy::record_publications(
			$two['id'],
			array(
				array(
					'ok'     => true,
					'target' => 'github',
					'commit' => 'commit-2',
					'url'    => 'https://example.test/2',
				),
			)
		);

		$this->assertNotSame( $first['github'], $second['github'] );
		$this->assertSame( 'superseded', AOUWAL_Deploy::publication( $first['github'] )['status'] );
		$this->assertSame( 'live', AOUWAL_Deploy::publication( $second['github'] )['status'] );
		$this->assertCount( 2, AOUWAL_Deploy::publications( 'github' ) );

		// Pending and empty deployments are never recorded.
		$ignored = AOUWAL_Deploy::record_publications(
			$two['id'],
			array(
				array(
					'ok'      => true,
					'target'  => 'github',
					'pending' => true,
					'commit'  => 'commit-3',
				),
				array(
					'ok'     => true,
					'target' => 'github',
					'commit' => '',
					'url'    => '',
				),
			)
		);
		$this->assertSame( array(), $ignored );
		$this->assertCount( 2, AOUWAL_Deploy::publications( 'github' ) );

		$this->assertSame( 1, AOUWAL_Deploy::forget_job( $one['id'] ) );
		$this->assertCount( 1, AOUWAL_Deploy::publications( 'github' ) );
	}
}
