<?php
/**
 * Admin shell: hooks, menu, settings registration and rendering.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Admin;
use AOUWAL_Admin_Operations;
use ReflectionProperty;
use WPDieException;

/**
 * Covers the admin bootstrap and the page shell.
 */
class AdminShellTest extends IntegrationTestCase {

	/**
	 * Load the admin files and the wp-admin helpers they need.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		if ( ! function_exists( 'add_menu_page' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! class_exists( '\AOUWAL_Admin' ) ) {
			require_once AOUWAL_PLUGIN_DIR . 'admin/class-admin.php';
		}
		if ( ! class_exists( '\AOUWAL_Admin_Operations' ) ) {
			require_once AOUWAL_PLUGIN_DIR . 'admin/class-admin-operations.php';
		}
	}

	/**
	 * Reset request state.
	 *
	 * @return void
	 */
	public function tear_down() {
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Log in as an administrator.
	 *
	 * @return int
	 */
	protected function admin() {
		$user_id = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );
		return $user_id;
	}

	/**
	 * Read the protected hook property.
	 *
	 * @param AOUWAL_Admin $admin Admin instance.
	 * @return string
	 */
	protected function hook( AOUWAL_Admin $admin ) {
		$property = new ReflectionProperty( AOUWAL_Admin::class, 'hook' );
		$property->setAccessible( true );
		return (string) $property->getValue( $admin );
	}

	/**
	 * The constructor registers every screen and handler.
	 *
	 * @return void
	 */
	public function test_construct() {
		new AOUWAL_Admin();

		foreach ( array( 'admin_menu', 'admin_init', 'admin_enqueue_scripts' ) as $hook ) {
			$this->assertNotFalse( has_action( $hook ), $hook );
		}

		foreach ( array( 'start', 'batch', 'finalize', 'pause', 'resume', 'cancel', 'status', 'retry', 'test_url_rules', 'deploy_test', 'deploy_run' ) as $action ) {
			$this->assertNotFalse( has_action( 'wp_ajax_aouwal_' . $action ), $action );
		}

		foreach ( array( 'purge_static', 'download', 'environment_switch', 'promote', 'webhooks_save', 'webhook_test', 'webhook_delete' ) as $action ) {
			$this->assertNotFalse( has_action( 'admin_post_aouwal_' . $action ), $action );
		}

		$this->assertNotFalse( has_filter( 'pre_update_option_aouwal_deploy' ) );
		$this->assertNotFalse( has_filter( 'pre_update_option_aouwal_deploy_staging' ) );
	}

	/**
	 * menu() adds one top-level page and stores its hook.
	 *
	 * @return void
	 */
	public function test_menu() {
		$this->admin();

		$admin = new AOUWAL_Admin();
		$admin->menu();

		$this->assertSame( 'toplevel_page_aouwal-static-site-export', $this->hook( $admin ) );

		global $menu;
		$slugs = array();
		foreach ( (array) $menu as $entry ) {
			if ( isset( $entry[2] ) ) {
				$slugs[] = $entry[2];
			}
		}
		$this->assertContains( 'aouwal-static-site-export', $slugs );
	}

	/**
	 * register_settings() registers the three options with their sanitizers.
	 *
	 * @return void
	 */
	public function test_register_settings() {
		$this->admin();

		$admin = new AOUWAL_Admin();
		$admin->register_settings();

		$settings = get_registered_settings();
		foreach ( array( 'aouwal_settings', 'aouwal_deploy', 'aouwal_environments' ) as $option ) {
			$this->assertArrayHasKey( $option, $settings, $option );
			$this->assertSame( 'array', $settings[ $option ]['type'], $option );
			$this->assertIsCallable( $settings[ $option ]['sanitize_callback'], $option );
		}
	}

	/**
	 * assets() loads the plugin files only on the plugin screen.
	 *
	 * @return void
	 */
	public function test_assets() {
		$this->admin();

		$admin = new AOUWAL_Admin();
		$admin->menu();
		$hook = $this->hook( $admin );

		$admin->assets( 'index.php' );
		$this->assertFalse( wp_style_is( 'aouwal-admin', 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'aouwal-rules', 'enqueued' ) );

		$admin->assets( $hook );
		$this->assertTrue( wp_style_is( 'aouwal-admin', 'enqueued' ) );
		$this->assertTrue( wp_script_is( 'aouwal-rules', 'enqueued' ) );
		$this->assertTrue( wp_script_is( 'aouwal-admin', 'enqueued' ) );

		$localized = wp_scripts()->get_data( 'aouwal-rules', 'data' );
		$this->assertStringContainsString( 'AOUWAL_RULES', (string) $localized );
	}

	/**
	 * status_pill() maps the exporter state to a label and class.
	 *
	 * @return void
	 */
	public function test_status_pill() {
		$admin = new AOUWAL_Admin();
		$base  = array(
			'running'    => false,
			'paused'     => false,
			'active_job' => false,
			'job_id'     => '',
			'phase'      => '',
			'counts'     => array( 'error' => 0 ),
		);

		$cases = array(
			array( array( 'running' => true ), 'Exporting', 'is-running' ),
			array( array( 'paused' => true ), 'Paused', 'is-paused' ),
			array( array( 'active_job' => true ), 'Restored snapshot', 'is-info' ),
			array( array( 'job_id' => 'abc', 'phase' => 'crawl' ), 'Ready', 'is-idle' ),
			array(
				array(
					'job_id' => 'abc',
					'phase'  => 'done',
					'counts' => array( 'error' => 2 ),
				),
				'Needs attention',
				'is-warning',
			),
			array( array( 'job_id' => 'abc', 'phase' => 'cancelled' ), 'Cancelled', 'is-warning' ),
			array( array( 'job_id' => 'abc', 'phase' => 'done' ), 'Ready', 'is-ready' ),
		);

		foreach ( $cases as $case ) {
			$pill = $this->call( $admin, 'status_pill', array( array_merge( $base, $case[0] ) ) );
			$this->assertSame( $case[1], $pill['label'], $case[2] );
			$this->assertSame( $case[2], $pill['class'] );
		}

		$pill = $this->call( $admin, 'status_pill', array( $base ) );
		$this->assertSame( 'No export yet', $pill['label'] );
		$this->assertSame( 'is-idle', $pill['class'] );
	}

	/**
	 * posted_deploy_values() parses the serialized target form.
	 *
	 * @return void
	 */
	public function test_posted_deploy_values() {
		$admin = new AOUWAL_Admin();

		$_POST = array();
		$this->assertNull( $this->call( $admin, 'posted_deploy_values' ) );

		$_POST = array( 'form' => 'aouwal_deploy%5Bgithub_owner%5D=owner&aouwal_deploy%5Bgithub_repo%5D=repo&other=1' );
		$values = $this->call( $admin, 'posted_deploy_values' );
		$this->assertSame( array( 'github_owner' => 'owner', 'github_repo' => 'repo' ), $values );

		$_POST = array( 'form' => 'other=1' );
		$this->assertNull( $this->call( $admin, 'posted_deploy_values' ) );
	}

	/**
	 * render() prints the shell, the tab bar and the selected view.
	 *
	 * @return void
	 */
	public function test_render() {
		$this->admin();

		$admin = new AOUWAL_Admin();
		$_GET  = array( 'tab' => 'overview' );
		ob_start();
		$admin->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'aouwal-wrap', $html );
		$this->assertStringContainsString( 'aouwal-tabs', $html );
		$this->assertStringContainsString( 'Aouwal Static Site Export', $html );
		$this->assertStringContainsString( 'nav-tab-active', $html );
		$this->assertStringContainsString( 'aouwal-toasts', $html );
		$this->assertStringContainsString( 'href="https://abdulaouwal.com"', $html );

		// An unknown tab falls back to the overview.
		$_GET = array( 'tab' => 'nonsense' );
		ob_start();
		$admin->render();
		$fallback = (string) ob_get_clean();
		$this->assertStringContainsString( 'aouwal-wrap', $fallback );
	}

	/**
	 * render() refuses a subscriber.
	 *
	 * @return void
	 */
	public function test_render_requires_capability() {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$admin = new AOUWAL_Admin();
		$this->expectException( WPDieException::class );
		$admin->render();
	}

	/**
	 * Admin_Operations::init registers its actions and assets() enqueues.
	 *
	 * @return void
	 */
	public function test_operations() {
		$this->admin();
		AOUWAL_Admin_Operations::init();

		foreach ( array( 'pages', 'delete_old', 'delete_export' ) as $action ) {
			$this->assertNotFalse( has_action( 'wp_ajax_aouwal_' . $action ), $action );
		}
		foreach ( array( 'aouwal_preview', 'aouwal_diagnostics', 'aouwal_report', 'aouwal_compare_report', 'aouwal_audit_report' ) as $action ) {
			$this->assertNotFalse( has_action( 'admin_post_' . $action ), $action );
		}

		AOUWAL_Admin_Operations::assets( 'index.php' );
		$this->assertFalse( wp_script_is( 'aouwal-operations', 'enqueued' ) );

		$_GET = array( 'page' => 'aouwal-static-site-export' );
		AOUWAL_Admin_Operations::assets( 'index.php' );
		$this->assertTrue( wp_script_is( 'aouwal-operations', 'enqueued' ) );

		$localized = wp_scripts()->get_data( 'aouwal-operations', 'data' );
		$this->assertStringContainsString( 'AOUWAL_OPS', (string) $localized );
	}
}
