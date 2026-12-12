<?php
/**
 * Export lock ownership.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Exporter;

/**
 * Covers acquire, heartbeat, release and stale takeover.
 */
class LockTest extends IntegrationTestCase {

	/**
	 * Acquire a lock for one job.
	 *
	 * @return void
	 */
	public function test_acquire_and_release() {
		$job = str_repeat( 'a', 20 );
		$ex  = new AOUWAL_Exporter();

		$this->assertTrue( $this->call( $ex, 'acquire_lock', array( $job ) ) );

		$lock = $ex->lock_info();
		$this->assertIsArray( $lock );
		$this->assertSame( $job, $lock['job_id'] );

		$this->assertTrue( $ex->release_lock( $job ) );
		$this->assertNull( $ex->lock_info() );
	}

	/**
	 * A second job is refused while the lock is fresh.
	 *
	 * @return void
	 */
	public function test_second_job_is_refused() {
		$first  = str_repeat( 'a', 20 );
		$second = str_repeat( 'b', 20 );
		$ex     = new AOUWAL_Exporter();

		$this->assertTrue( $this->call( $ex, 'acquire_lock', array( $first ) ) );
		$blocked = $this->call( $ex, 'acquire_lock', array( $second ) );

		$this->assertWPError( $blocked );
		$this->assertSame( 'aouwal_export_locked', $blocked->get_error_code() );
		$this->assertSame( $first, $ex->lock_info()['job_id'] );
	}

	/**
	 * The same job may refresh its own lock.
	 *
	 * @return void
	 */
	public function test_same_job_reacquires() {
		$job = str_repeat( 'a', 20 );
		$ex  = new AOUWAL_Exporter();

		$this->assertTrue( $this->call( $ex, 'acquire_lock', array( $job ) ) );
		$this->assertTrue( $this->call( $ex, 'acquire_lock', array( $job ) ) );
		$this->assertSame( $job, $ex->lock_info()['job_id'] );
	}

	/**
	 * Heartbeat moves the timestamp forward.
	 *
	 * @return void
	 */
	public function test_heartbeat_refreshes_time() {
		$job = str_repeat( 'a', 20 );
		$ex  = new AOUWAL_Exporter();

		update_option(
			'aouwal_export_lock',
			array(
				'job_id' => $job,
				'time'   => time() - 300,
				'pid'    => 0,
			)
		);

		$this->assertTrue( $this->call( $ex, 'heartbeat_lock', array( $job ) ) );
		$this->assertGreaterThan( time() - 5, $ex->lock_info()['time'] );
	}

	/**
	 * The first guarded INSERT wins and a second job cannot overwrite it.
	 *
	 * @return void
	 */
	public function test_create_lock_is_first_writer_wins() {
		$ex    = new AOUWAL_Exporter();
		$first = array(
			'job_id' => str_repeat( 'a', 20 ),
			'time'   => time(),
			'pid'    => 0,
		);
		$second = array(
			'job_id' => str_repeat( 'b', 20 ),
			'time'   => time(),
			'pid'    => 0,
		);

		$this->assertTrue( $this->call( $ex, 'create_lock', array( $first ) ) );
		$this->assertFalse( $this->call( $ex, 'create_lock', array( $second ) ) );
		$this->assertSame( $first['job_id'], $ex->lock_info()['job_id'] );
	}

	/**
	 * One job cannot release another job's lock.
	 *
	 * @return void
	 */
	public function test_release_other_job_is_refused() {
		$owner = str_repeat( 'a', 20 );
		$other = str_repeat( 'b', 20 );
		$ex    = new AOUWAL_Exporter();

		update_option(
			'aouwal_export_lock',
			array(
				'job_id' => $owner,
				'time'   => time(),
				'pid'    => 0,
			)
		);

		$this->assertFalse( $ex->release_lock( $other ) );
		$this->assertSame( $owner, $ex->lock_info()['job_id'] );
	}

	/**
	 * A stale lock can be taken over by a new job.
	 *
	 * @return void
	 */
	public function test_stale_lock_is_taken_over() {
		$old = str_repeat( 'a', 20 );
		$new = str_repeat( 'b', 20 );
		$ex  = new AOUWAL_Exporter();

		update_option(
			'aouwal_export_lock',
			array(
				'job_id' => $old,
				'time'   => time() - 2000,
				'pid'    => 0,
			)
		);

		$this->assertTrue( $this->call( $ex, 'acquire_lock', array( $new ) ) );
		$this->assertSame( $new, $ex->lock_info()['job_id'] );
	}
}
