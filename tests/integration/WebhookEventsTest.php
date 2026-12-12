<?php
/**
 * Webhook event mapping and queued payloads.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Exporter;
use AOUWAL_Webhooks;

/**
 * Covers the on_* handlers and the cron queue.
 */
class WebhookEventsTest extends IntegrationTestCase {

	/**
	 * Subscribe one endpoint to every event under test.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		update_option(
			AOUWAL_Webhooks::OPTION,
			array(
				'ep1' => array(
					'enabled' => 1,
					'url'     => 'http://localhost/hook',
					'events'  => array(
						'export.started',
						'export.completed',
						'export.failed',
						'export.skipped',
						'export.paused',
						'export.cancelled',
						'deploy.succeeded',
						'deploy.failed',
						'deploy.rolled_back',
					),
					'method'  => 'POST',
					'timeout' => 5,
					'retries' => 0,
				),
			),
			false
		);

		wp_clear_scheduled_hook( AOUWAL_Webhooks::CRON_HOOK );
	}

	/**
	 * Clear queued events.
	 *
	 * @return void
	 */
	public function tear_down() {
		wp_clear_scheduled_hook( AOUWAL_Webhooks::CRON_HOOK );
		parent::tear_down();
	}

	/**
	 * Queued event arguments.
	 *
	 * @return array[]
	 */
	protected function queued() {
		$out  = array();
		$cron = _get_cron_array();
		foreach ( (array) $cron as $hooks ) {
			if ( empty( $hooks[ AOUWAL_Webhooks::CRON_HOOK ] ) ) {
				continue;
			}
			foreach ( $hooks[ AOUWAL_Webhooks::CRON_HOOK ] as $event ) {
				$out[] = (array) $event['args'];
			}
		}
		return $out;
	}

	/**
	 * A clean export queues export.completed with its counts.
	 *
	 * @return void
	 */
	public function test_finished_completed() {
		$id  = str_repeat( 'a', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_DONE, array( 'mode' => 'changed' ) );
		$this->add_item( $id, home_url( '/' ), 'done' );

		AOUWAL_Webhooks::on_finished( $id, $job );

		$queued = $this->queued();
		$this->assertCount( 1, $queued );
		$this->assertSame( 'ep1', $queued[0][0] );
		$this->assertSame( 'export.completed', $queued[0][1] );
		$this->assertSame( $id, $queued[0][2]['job_id'] );
		$this->assertSame( 'changed', $queued[0][2]['mode'] );
		$this->assertSame( 1, (int) $queued[0][2]['counts']['done'] );
		$this->assertSame( home_url( '/' ), $queued[0][2]['site'] );
	}

	/**
	 * An error turns the finished event into export.failed.
	 *
	 * @return void
	 */
	public function test_finished_failed() {
		$id  = str_repeat( 'b', 20 );
		$job = $this->make_job( $id, AOUWAL_Exporter::PHASE_DONE );
		$this->add_item( $id, home_url( '/missing/' ), 'error' );

		AOUWAL_Webhooks::on_finished( $id, $job );

		$queued = $this->queued();
		$this->assertCount( 1, $queued );
		$this->assertSame( 'export.failed', $queued[0][1] );
		$this->assertSame( 1, (int) $queued[0][2]['counts']['error'] );
	}

	/**
	 * Deploy results queue one event each with the target and result.
	 *
	 * @return void
	 */
	public function test_deploy_results() {
		AOUWAL_Webhooks::on_deploy(
			str_repeat( 'c', 20 ),
			array(
				array(
					'ok'      => true,
					'target'  => 'github',
					'message' => 'pushed',
				),
				array(
					'ok'      => false,
					'target'  => 'netlify',
					'message' => 'failed',
				),
			)
		);

		$queued = $this->queued();
		$this->assertCount( 2, $queued );
		$this->assertSame( 'deploy.succeeded', $queued[0][1] );
		$this->assertSame( 'github', $queued[0][2]['target'] );
		$this->assertTrue( $queued[0][2]['deployment']['ok'] );
		$this->assertSame( 'deploy.failed', $queued[1][1] );
		$this->assertSame( 'netlify', $queued[1][2]['target'] );
		$this->assertFalse( $queued[1][2]['deployment']['ok'] );
	}

	/**
	 * Started, skipped, paused, cancelled and rollback payloads.
	 *
	 * @return void
	 */
	public function test_lifecycle_events() {
		$id = str_repeat( 'd', 20 );
		$this->make_job( $id, AOUWAL_Exporter::PHASE_CRAWL, array( 'mode' => 'full' ) );

		AOUWAL_Webhooks::on_started( $id );
		AOUWAL_Webhooks::on_skipped( 'lock held' );
		AOUWAL_Webhooks::on_paused( $id );
		AOUWAL_Webhooks::on_cancelled( $id );
		AOUWAL_Webhooks::on_rollback(
			'github',
			'pub1',
			array(
				'ok'      => true,
				'message' => 'rolled back',
			)
		);

		$by_event = array();
		foreach ( $this->queued() as $row ) {
			$by_event[ $row[1] ] = $row[2];
		}

		$this->assertSame( $id, $by_event['export.started']['job_id'] );
		$this->assertSame( 'full', $by_event['export.started']['mode'] );
		$this->assertSame( 'lock held', $by_event['export.skipped']['notice'] );
		$this->assertSame( $id, $by_event['export.paused']['job_id'] );
		$this->assertSame( $id, $by_event['export.cancelled']['job_id'] );
		$this->assertSame( 'github', $by_event['deploy.rolled_back']['target'] );
		$this->assertTrue( $by_event['deploy.rolled_back']['deployment']['ok'] );
	}

	/**
	 * An event the endpoint does not subscribe to is not queued.
	 *
	 * @return void
	 */
	public function test_unsubscribed_event() {
		$rows = AOUWAL_Webhooks::all();
		$rows['ep1']['events'] = array( 'export.completed' );
		update_option( AOUWAL_Webhooks::OPTION, $rows, false );

		AOUWAL_Webhooks::on_paused( str_repeat( 'e', 20 ) );

		$this->assertSame( array(), $this->queued() );
	}
}
