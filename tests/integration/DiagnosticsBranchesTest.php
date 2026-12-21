<?php
/**
 * Diagnostics branches not reached by run() alone.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Diagnostics;
use AOUWAL_Network;
use WP_Error;

/**
 * Exposes the protected check methods for direct assertions.
 */
class DiagnosticsProbe extends \AOUWAL_Diagnostics {

	/**
	 * Call a protected static method.
	 *
	 * @param string $method Method name.
	 * @param mixed  ...$args Arguments.
	 * @return mixed
	 */
	public static function probe( $method, ...$args ) {
		return self::$method( ...$args );
	}
}

/**
 * Covers the individual checks and the Site Health wrapper.
 */
class DiagnosticsBranchesTest extends IntegrationTestCase {

	/**
	 * Mocked loopback status or error.
	 *
	 * @var int|WP_Error
	 */
	protected $loopback = 200;

	/**
	 * Register the loopback mock.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		add_filter( 'pre_http_request', array( $this, 'mock_http' ), 10, 3 );
	}

	/**
	 * Whether the test created the export folder.
	 *
	 * @var bool
	 */
	protected $created_dir = false;

	/**
	 * Files created by the test.
	 *
	 * @var string[]
	 */
	protected $created_files = array();

	/**
	 * Remove the mock and any export folder leftovers.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'mock_http' ), 10 );
		$this->remove_export_folder();
		delete_transient( 'aouwal_diagnostics_' . get_current_user_id() );
		parent::tear_down();
	}

	/**
	 * Answer the loopback request.
	 *
	 * @param false|array|WP_Error $preempt Preempt.
	 * @param array                $args    Args.
	 * @param string               $url     URL.
	 * @return array|WP_Error
	 */
	public function mock_http( $preempt, $args, $url ) {
		if ( $this->loopback instanceof WP_Error ) {
			return $this->loopback;
		}

		return array(
			'headers'  => array(),
			'body'     => 'ok',
			'response' => array(
				'code'    => (int) $this->loopback,
				'message' => 'Mock',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * First storage dir.
	 *
	 * @return string
	 */
	protected function export_dir() {
		$dirs = \AOUWAL_Exporter::storage_dirs();
		return isset( $dirs[0] ) ? (string) $dirs[0] : '';
	}

	/**
	 * Remove the files and folder the test created.
	 *
	 * @return void
	 */
	protected function remove_export_folder() {
		foreach ( $this->created_files as $file ) {
			if ( file_exists( $file ) ) {
				unlink( $file );
			}
		}
		$this->created_files = array();

		$dir = $this->export_dir();
		if ( $this->created_dir && '' !== $dir && is_dir( $dir ) ) {
			@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Only removes the folder this test created, and only when empty.
		}
		$this->created_dir = false;
	}

	/**
	 * row() shapes a check and is_local_host matches dev hosts only.
	 *
	 * @return void
	 */
	public function test_row_and_local_host() {
		$row = DiagnosticsProbe::probe( 'row', 'id', 'Label', 'warn', 'Value', 'Hint' );
		$this->assertSame(
			array(
				'id'     => 'id',
				'label'  => 'Label',
				'status' => 'warn',
				'value'  => 'Value',
				'hint'   => 'Hint',
			),
			$row
		);

		foreach ( array( 'localhost', 'LOCALHOST', '127.0.0.1', '::1', 'site.local', 'site.localhost', 'site.test', 'site.invalid' ) as $host ) {
			$this->assertTrue( AOUWAL_Network::is_local_host( $host ), $host );
		}
		foreach ( array( 'example.com', 'local', 'test', 'mylocal', '.local' ) as $host ) {
			$this->assertFalse( AOUWAL_Network::is_local_host( $host ), $host );
		}
	}

	/**
	 * to_bytes understands the php.ini size units.
	 *
	 * @return void
	 */
	public function test_to_bytes() {
		$this->assertSame( -1, DiagnosticsProbe::probe( 'to_bytes', '-1' ) );
		$this->assertSame( 0, DiagnosticsProbe::probe( 'to_bytes', '' ) );
		$this->assertSame( 128, DiagnosticsProbe::probe( 'to_bytes', '128' ) );
		$this->assertSame( 256 * MB_IN_BYTES, DiagnosticsProbe::probe( 'to_bytes', '256M' ) );
		$this->assertSame( GB_IN_BYTES, DiagnosticsProbe::probe( 'to_bytes', '1G' ) );
		$this->assertSame( 512 * KB_IN_BYTES, DiagnosticsProbe::probe( 'to_bytes', '512K' ) );
		$this->assertSame( 256 * MB_IN_BYTES, DiagnosticsProbe::probe( 'to_bytes', ' 256m ' ) );
	}

	/**
	 * Plain permalinks fail the check, a structure passes.
	 *
	 * @return void
	 */
	public function test_permalinks() {
		update_option( 'permalink_structure', '' );
		$row = DiagnosticsProbe::probe( 'check_permalinks' );
		$this->assertSame( 'fail', $row['status'] );
		$this->assertStringContainsString( 'Plain permalinks', $row['value'] );
		$this->assertNotSame( '', $row['hint'] );

		update_option( 'permalink_structure', '/%postname%/' );
		$row = DiagnosticsProbe::probe( 'check_permalinks' );
		$this->assertSame( 'pass', $row['status'] );
		$this->assertSame( '/%postname%/', $row['value'] );
	}

	/**
	 * The export folder check warns before the first export and passes once
	 * the protection files exist.
	 *
	 * @return void
	 */
	public function test_uploads_folder() {
		$dir = $this->export_dir();
		$this->assertNotSame( '', $dir );

		if ( ! is_dir( $dir ) ) {
			$row = DiagnosticsProbe::probe( 'check_uploads' );
			$this->assertSame( 'warn', $row['status'] );
			$this->assertStringContainsString( 'Not created yet', $row['value'] );
			wp_mkdir_p( $dir );
			$this->created_dir = true;
		}

		foreach ( array( 'index.php' => '<?php', '.htaccess' => 'deny from all' ) as $name => $contents ) {
			$path = trailingslashit( $dir ) . $name;
			if ( ! file_exists( $path ) ) {
				file_put_contents( $path, $contents );
				$this->created_files[] = $path;
			}
		}

		$row = DiagnosticsProbe::probe( 'check_uploads' );
		$this->assertSame( 'pass', $row['status'] );
		$this->assertStringContainsString( 'index.php and .htaccess', $row['value'] );

		$index = trailingslashit( $dir ) . 'index.php';
		unlink( $index );
		$row = DiagnosticsProbe::probe( 'check_uploads' );
		$this->assertSame( 'warn', $row['status'] );
		$this->assertStringContainsString( 'index.php: missing', $row['value'] );
		$this->assertStringContainsString( '.htaccess: present', $row['value'] );

		$this->created_files = array_diff( $this->created_files, array( $index ) );
	}

	/**
	 * Active plugins are grouped and reported.
	 *
	 * @return void
	 */
	public function test_plugins() {
		update_option( 'active_plugins', array() );
		$this->assertSame( array(), DiagnosticsProbe::probe( 'check_plugins' ) );

		update_option(
			'active_plugins',
			array(
				'simply-static/simply-static.php',
				'w3-total-cache/w3-total-cache.php',
				'contact-form-7/wp-contact-form-7.php',
				'woocommerce/woocommerce.php',
				'paid-memberships-pro/paid-memberships-pro.php',
				'hello.php',
			)
		);

		$rows = DiagnosticsProbe::probe( 'check_plugins' );
		$ids  = array();
		foreach ( $rows as $row ) {
			$ids[ $row['id'] ] = $row;
		}

		$this->assertArrayHasKey( 'plugin-static', $ids );
		$this->assertSame( 'fail', $ids['plugin-static']['status'] );
		$this->assertSame( 'simply-static/simply-static.php', $ids['plugin-static']['value'] );

		foreach ( array( 'plugin-cache', 'plugin-forms', 'plugin-shop', 'plugin-membership' ) as $id ) {
			$this->assertArrayHasKey( $id, $ids );
			$this->assertSame( 'warn', $ids[ $id ]['status'] );
		}
	}

	/**
	 * A batch size above the suggestion warns.
	 *
	 * @return void
	 */
	public function test_batch() {
		update_option( 'aouwal_settings', array( 'batch_size' => 1 ) );
		$row = DiagnosticsProbe::probe( 'check_batch' );
		$this->assertSame( 'pass', $row['status'] );
		$this->assertStringContainsString( 'Currently 1', $row['value'] );

		update_option( 'aouwal_settings', array( 'batch_size' => 50 ) );
		$row = DiagnosticsProbe::probe( 'check_batch' );
		$this->assertSame( 'warn', $row['status'] );
		$this->assertNotSame( '', $row['hint'] );
	}

	/**
	 * 401/403 warn about a protected site and other errors fail.
	 *
	 * @return void
	 */
	public function test_loopback_statuses() {
		$this->loopback = 401;
		$row            = DiagnosticsProbe::probe( 'check_loopback' );
		$this->assertSame( 'warn', $row['status'] );
		$this->assertStringContainsString( 'protected', $row['value'] );
		$this->assertStringContainsString( 'Basic Auth', $row['hint'] );

		$this->loopback = 503;
		$row            = DiagnosticsProbe::probe( 'check_loopback' );
		$this->assertSame( 'fail', $row['status'] );
		$this->assertStringContainsString( 'HTTP 503', $row['value'] );

		$this->loopback = 200;
		$row            = DiagnosticsProbe::probe( 'check_loopback' );
		$this->assertSame( 'pass', $row['status'] );
		$this->assertSame( '', $row['hint'] );
	}

	/**
	 * Site Health registration and the summary result.
	 *
	 * @return void
	 */
	public function test_site_health() {
		AOUWAL_Diagnostics::init();
		$this->assertNotFalse( has_filter( 'site_status_tests', array( 'AOUWAL_Diagnostics', 'site_status_tests' ) ) );

		$tests = AOUWAL_Diagnostics::site_status_tests( array( 'direct' => array() ) );
		$this->assertArrayHasKey( 'aouwal_export_compatibility', $tests['direct'] );
		$this->assertSame(
			array( 'AOUWAL_Diagnostics', 'site_health_test' ),
			$tests['direct']['aouwal_export_compatibility']['test']
		);

		// A failing check makes the result critical.
		update_option( 'permalink_structure', '' );
		$result = AOUWAL_Diagnostics::site_health_test();
		$this->assertSame( 'critical', $result['status'] );
		$this->assertStringContainsString( 'checks passed', $result['description'] );
		$this->assertStringContainsString( 'Permalinks', $result['description'] );
		$this->assertArrayHasKey( 'badge', $result );
		$this->assertArrayHasKey( 'actions', $result );
		$this->assertArrayHasKey( 'test', $result );
	}
}
