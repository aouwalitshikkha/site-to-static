<?php
/**
 * Deployment target registry, status, checks and auto targets.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Deploy;
use AOUWAL_Network;

/**
 * Covers the configuration surface shared by every target.
 */
class DeployConfigTest extends IntegrationTestCase {

	/**
	 * Configure GitHub.
	 *
	 * @param array $extra Extra values.
	 * @return void
	 */
	protected function github( array $extra = array() ) {
		$token = AOUWAL_Network::encrypt( 'token' );
		if ( is_wp_error( $token ) ) {
			$this->markTestSkipped( 'No crypto support.' );
		}

		update_option(
			'aouwal_deploy',
			array_merge(
				array(
					'github_owner'   => 'owner',
					'github_repo'    => 'repo',
					'github_branch'  => 'main',
					'github_token'   => (string) $token,
					'github_enabled' => 1,
				),
				$extra
			)
		);
	}

	/**
	 * Clear check results.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		delete_option( AOUWAL_Deploy::CHECK_OPTION );
	}

	/**
	 * The registry has the four targets and the planned list is separate.
	 *
	 * @return void
	 */
	public function test_registry() {
		$targets = AOUWAL_Deploy::targets();

		$this->assertSame( array( 'github', 'cloudflare', 'netlify', 'rest' ), array_keys( $targets ) );
		foreach ( $targets as $target ) {
			$this->assertArrayHasKey( 'label', $target );
			$this->assertArrayHasKey( 'configured', $target );
			$this->assertArrayHasKey( 'deploy', $target );
			$this->assertArrayHasKey( 'keys', $target );
		}

		$planned = AOUWAL_Deploy::planned_targets();
		$this->assertArrayHasKey( 's3', $planned );
		$this->assertArrayNotHasKey( 's3', $targets );

		$this->assertSame( 'GitHub', AOUWAL_Deploy::target_label( 'github' ) );
		$this->assertSame( 's3', AOUWAL_Deploy::target_label( 's3' ) );
	}

	/**
	 * Status moves through off, warn, ready, on and bad.
	 *
	 * @return void
	 */
	public function test_status() {
		update_option( 'aouwal_deploy', array() );
		$this->assertSame( 'off', AOUWAL_Deploy::status( 'github' )['state'] );
		$this->assertSame( 'off', AOUWAL_Deploy::status( 'missing' )['state'] );

		update_option( 'aouwal_deploy', array( 'github_enabled' => 1 ) );
		$this->assertSame( 'warn', AOUWAL_Deploy::status( 'github' )['state'] );

		$this->github( array( 'github_enabled' => 0 ) );
		$this->assertSame( 'ready', AOUWAL_Deploy::status( 'github' )['state'] );

		$this->github();
		$this->assertSame( 'on', AOUWAL_Deploy::status( 'github' )['state'] );

		AOUWAL_Deploy::record_check( 'github', false, 'Bad credentials' );
		$this->assertSame( 'bad', AOUWAL_Deploy::status( 'github' )['state'] );
	}

	/**
	 * Connection checks record, read and clear per target.
	 *
	 * @return void
	 */
	public function test_checks() {
		$this->assertNull( AOUWAL_Deploy::check( 'github' ) );

		AOUWAL_Deploy::record_check( 'github', true, 'ok', 'fp-1' );
		$check = AOUWAL_Deploy::check( 'github' );

		$this->assertTrue( $check['ok'] );
		$this->assertSame( 'ok', $check['message'] );
		$this->assertSame( 'fp-1', $check['fingerprint'] );
		$this->assertGreaterThan( 0, $check['time'] );

		AOUWAL_Deploy::record_check( 'netlify', false, 'bad' );
		$this->assertCount( 2, AOUWAL_Deploy::checks() );

		AOUWAL_Deploy::clear_check( 'github' );
		$this->assertNull( AOUWAL_Deploy::check( 'github' ) );
		$this->assertNotNull( AOUWAL_Deploy::check( 'netlify' ) );

		AOUWAL_Deploy::clear_check( 'missing' );
	}

	/**
	 * Only enabled and configured targets deploy; auto needs on_export.
	 *
	 * @return void
	 */
	public function test_enabled_and_auto_targets() {
		$this->github();
		$this->assertSame( array( 'github' ), AOUWAL_Deploy::enabled_targets() );
		$this->assertSame( array(), AOUWAL_Deploy::auto_targets() );
		$this->assertFalse( AOUWAL_Deploy::auto_enabled() );

		$this->github( array( 'github_on_export' => 1 ) );
		$this->assertSame( array( 'github' ), AOUWAL_Deploy::auto_targets() );
		$this->assertTrue( AOUWAL_Deploy::auto_enabled() );

		$this->github( array( 'github_enabled' => 0, 'github_on_export' => 1 ) );
		$this->assertSame( array(), AOUWAL_Deploy::enabled_targets() );
		$this->assertSame( array(), AOUWAL_Deploy::auto_targets() );
	}

	/**
	 * Summary lines show the destination.
	 *
	 * @return void
	 */
	public function test_summary() {
		$this->github( array( 'github_path' => 'site' ) );
		$this->assertSame( 'owner/repo/site', AOUWAL_Deploy::github_summary() );

		update_option( 'aouwal_deploy', array( 'cloudflare_project' => 'proj', 'netlify_site_id' => 'site1' ) );
		$this->assertSame( 'proj', AOUWAL_Deploy::cloudflare_summary() );
		$this->assertSame( 'site1', AOUWAL_Deploy::netlify_summary() );
	}
}
