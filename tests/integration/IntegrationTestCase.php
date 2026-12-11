<?php
/**
 * Base class for WordPress integration tests.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Exporter;
use ReflectionMethod;
use WP_UnitTestCase;

/**
 * Resets plugin state around each test and provides job helpers.
 */
abstract class IntegrationTestCase extends WP_UnitTestCase {

	/**
	 * Temporary output directories created by the test.
	 *
	 * @var string[]
	 */
	protected $dirs = array();

	/**
	 * Install the schema and reset plugin options.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		aouwal_install_schema();

		foreach ( array( 'aouwal_settings', 'aouwal_jobs', 'aouwal_deploy', 'aouwal_export_lock', 'aouwal_export_baseline', 'aouwal_active_job' ) as $option ) {
			delete_option( $option );
			// delete_option() returns early when the row is already gone (the
			// previous test's transaction rolled it back), which leaves the
			// alloptions cache holding the previous value. Clear both keys so a
			// random test order cannot leak settings between tests.
			wp_cache_delete( $option, 'options' );
		}
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test cleanup on the plugin tables.
		$wpdb->query( 'DELETE FROM ' . $wpdb->prefix . 'aouwal_job_items' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test cleanup on the plugin tables.
		$wpdb->query( 'DELETE FROM ' . $wpdb->prefix . 'aouwal_export_state' );
	}

	/**
	 * Remove options, rows and temporary directories.
	 *
	 * @return void
	 */
	public function tear_down() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test cleanup on the plugin tables.
		$wpdb->query( 'DELETE FROM ' . $wpdb->prefix . 'aouwal_job_items' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test cleanup on the plugin tables.
		$wpdb->query( 'DELETE FROM ' . $wpdb->prefix . 'aouwal_export_state' );

		foreach ( $this->dirs as $dir ) {
			$this->rm_tree( $dir );
		}
		$this->dirs = array();

		parent::tear_down();
	}

	/**
	 * Call a protected method.
	 *
	 * @param object $object Instance.
	 * @param string $method Method name.
	 * @param array  $args   Arguments.
	 * @return mixed
	 */
	protected function call( $object, $method, array $args = array() ) {
		$reflection = new ReflectionMethod( $object, $method );
		$reflection->setAccessible( true );
		return $reflection->invokeArgs( $object, $args );
	}

	/**
	 * Create a job row and its output directory.
	 *
	 * @param string $id    Job ID.
	 * @param string $phase Phase.
	 * @param array  $extra Extra job fields.
	 * @return array
	 */
	protected function make_job( $id, $phase = AOUWAL_Exporter::PHASE_CRAWL, array $extra = array() ) {
		$dir = untrailingslashit( AOUWAL_Exporter::base_dir() ) . '/' . $id;
		wp_mkdir_p( $dir . '/site' );
		file_put_contents( $dir . '/site/index.html', '<html><body>test</body></html>' );
		$this->dirs[] = $dir;

		$job = array_merge(
			array(
				'id'          => $id,
				'phase'       => $phase,
				'mode'        => 'full',
				'output_dir'  => $dir . '/site',
				'zip_path'    => $dir . '/export.zip',
				'environment' => 'production',
				'started'     => current_time( 'mysql' ),
				'heartbeat'   => time(),
				'notice'      => array(),
				'stats'       => array(),
			),
			$extra
		);

		$exporter = new AOUWAL_Exporter();
		$this->call( $exporter, 'save_job', array( $job ) );

		return $job;
	}

	/**
	 * Insert one queue row.
	 *
	 * @param string $job_id Job ID.
	 * @param string $url    Source URL.
	 * @param string $status Status.
	 * @param string $type   Item type.
	 * @return int
	 */
	protected function add_item( $job_id, $url, $status = 'pending', $type = 'page' ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test fixture on the plugin table.
		$wpdb->insert(
			$wpdb->prefix . 'aouwal_job_items',
			array(
				'job_id'     => $job_id,
				'item_type'  => $type,
				'source_url' => $url,
				'url_hash'   => md5( $type . '|' . $url ),
				'local_path' => '',
				'status'     => $status,
				'created_at' => current_time( 'mysql' ),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Remove a directory tree.
	 *
	 * @param string $dir Directory.
	 * @return void
	 */
	protected function rm_tree( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $iterator as $file ) {
			$file->isDir() ? rmdir( $file->getPathname() ) : unlink( $file->getPathname() );
		}
		rmdir( $dir );
	}
}
