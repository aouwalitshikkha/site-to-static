<?php
/**
 * Brand credit, WooCommerce preset and bootstrap helpers.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Brand;
use AOUWAL_WooCommerce;
use WPDieException;

/**
 * Covers the small utility classes and the schema helpers.
 */
class UtilitiesTest extends IntegrationTestCase {

	/**
	 * WooCommerce class name used by active().
	 */
	const WC_CLASS = 'WooCommerce';

	/**
	 * Remove the fake WooCommerce class and schema changes.
	 *
	 * @return void
	 */
	public function tear_down() {
		$_GET = array();
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Assets are versioned by plugin version and file mtime.
	 *
	 * @return void
	 */
	public function test_asset_version() {
		$version = aouwal_asset_version( 'admin/assets/admin.css' );
		$this->assertStringStartsWith( AOUWAL_VERSION, $version );
		$this->assertMatchesRegularExpression( '/^' . preg_quote( AOUWAL_VERSION, '/' ) . '\.\d+$/', $version );

		$this->assertSame( AOUWAL_VERSION, aouwal_asset_version( 'admin/assets/does-not-exist.css' ) );
	}

	/**
	 * Both schema strings name their table and key columns.
	 *
	 * @return void
	 */
	public function test_schemas() {
		global $wpdb;

		$items = aouwal_job_items_schema();
		$this->assertStringContainsString( $wpdb->prefix . 'aouwal_job_items', $items );
		foreach ( array( 'job_id', 'url_hash', 'origin_url', 'attempts', 'fingerprint', 'PRIMARY KEY  (id)' ) as $column ) {
			$this->assertStringContainsString( $column, $items, $column );
		}

		$state = aouwal_export_state_schema();
		$this->assertStringContainsString( $wpdb->prefix . 'aouwal_export_state', $state );
		foreach ( array( 'url_hash', 'etag', 'last_modified', 'bytes', 'UNIQUE KEY url_hash' ) as $column ) {
			$this->assertStringContainsString( $column, $state, $column );
		}
	}

	/**
	 * The legacy sts_ table is renamed once and the call is a no-op after.
	 *
	 * @return void
	 */
	public function test_migrate_job_table() {
		global $wpdb;

		$old = $wpdb->prefix . 'sts_job_items';
		$new = $wpdb->prefix . 'aouwal_job_items';

		// The real table exists in the test database, so drop it for the rename.
		$wpdb->query( "DROP TABLE IF EXISTS {$new}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery -- Test fixture on the plugin tables.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test fixture on the plugin tables.
		$wpdb->query( "CREATE TABLE {$old} ( id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, PRIMARY KEY (id) )" );

		aouwal_migrate_job_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Test assertion on the plugin tables.
		$this->assertSame( $new, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $new ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Test assertion on the plugin tables.
		$this->assertNull( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $old ) ) );

		// A second call finds no old table and does nothing.
		aouwal_migrate_job_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Test assertion on the plugin tables.
		$this->assertSame( $new, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $new ) ) );

		// Restore the real schema for the following tests.
		$wpdb->query( "DROP TABLE IF EXISTS {$new}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery -- Test fixture on the plugin tables.
		aouwal_install_schema();
	}

	/**
	 * The credit is opt-in and formatted per file type.
	 *
	 * @return void
	 */
	public function test_brand() {
		$this->assertFalse( AOUWAL_Brand::should_include() );
		update_option( 'aouwal_settings', array( 'show_credit' => 1 ) );
		$this->assertTrue( AOUWAL_Brand::should_include() );

		$lines = AOUWAL_Brand::lines();
		$this->assertCount( 2, $lines );
		$this->assertStringContainsString( AOUWAL_Brand::REPO, $lines[0] );
		$this->assertStringContainsString( AOUWAL_Brand::AUTHOR, $lines[1] );
		$this->assertStringContainsString( AOUWAL_Brand::SITE, $lines[1] );

		$html = AOUWAL_Brand::html_comment();
		$this->assertStringStartsWith( '<!--', $html );
		$this->assertStringEndsWith( '-->', $html );
		$this->assertStringContainsString( AOUWAL_Brand::REPO, $html );

		$this->assertStringContainsString( ' | ', AOUWAL_Brand::xml_comment() );
		$this->assertStringStartsWith( '# ', AOUWAL_Brand::text_comment() );
		$this->assertStringStartsWith( '/* ', AOUWAL_Brand::css_comment() );
		$this->assertStringStartsWith( '// ', AOUWAL_Brand::js_comment() );

		$id     = str_repeat( 'a', 20 );
		$footer = AOUWAL_Brand::footer_lines( $id );
		$this->assertCount( 3, $footer );
		$this->assertStringContainsString( 'Export: ' . substr( $id, 0, 12 ) . ' / ', $footer[2] );
		$this->assertStringContainsString( $footer[2], AOUWAL_Brand::html_footer_comment( $id ) );
	}

	/**
	 * WooCommerce is optional; the preset adds the exclusions and the type.
	 *
	 * @return void
	 */
	public function test_woocommerce() {
		$this->assertFalse( AOUWAL_WooCommerce::active() );
		$this->assertContains( '/checkout/', AOUWAL_WooCommerce::recommended() );
		$this->assertFalse( AOUWAL_WooCommerce::applied() );

		update_option(
			'aouwal_settings',
			array(
				'post_types'   => array( 'post' ),
				'exclude_urls' => "/private/\n",
			)
		);

		$this->assertSame( count( AOUWAL_WooCommerce::recommended() ), AOUWAL_WooCommerce::apply() );

		$settings = get_option( 'aouwal_settings' );
		$this->assertContains( 'product', $settings['post_types'] );
		$this->assertStringContainsString( '/private/', $settings['exclude_urls'] );
		$this->assertStringContainsString( '/cart/', $settings['exclude_urls'] );
		$this->assertTrue( AOUWAL_WooCommerce::applied() );

		// Applying again adds nothing and keeps one product entry.
		$this->assertSame( 0, AOUWAL_WooCommerce::apply() );
		$settings = get_option( 'aouwal_settings' );
		$this->assertSame( 1, count( array_keys( $settings['post_types'], 'product', true ) ) );
	}

	/**
	 * init() registers the notice and the preset action.
	 *
	 * @return void
	 */
	public function test_woocommerce_init() {
		AOUWAL_WooCommerce::init();

		$this->assertNotFalse( has_action( 'admin_notices', array( 'AOUWAL_WooCommerce', 'admin_notice' ) ) );
		$this->assertNotFalse( has_action( 'admin_post_aouwal_woocommerce_preset', array( 'AOUWAL_WooCommerce', 'handle_preset' ) ) );
	}

	/**
	 * The notice stays silent without WooCommerce or without the screen.
	 *
	 * @return void
	 */
	public function test_admin_notice_guards() {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		ob_start();
		AOUWAL_WooCommerce::admin_notice();
		$this->assertSame( '', (string) ob_get_clean(), 'No notice without WooCommerce.' );
	}

	/**
	 * A preset without the capability is refused.
	 *
	 * @return void
	 */
	public function test_preset_requires_capability() {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$this->expectException( WPDieException::class );
		AOUWAL_WooCommerce::handle_preset();
	}

	/**
	 * The notice links to the preset, and the result flag shows a success.
	 *
	 * Runs in its own process: the test defines a global WooCommerce class
	 * alias to make active() true, and a class definition cannot be undone, so
	 * it must not leak into the other tests.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_notice_output() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			class_alias( AOUWAL_WooCommerce::class, 'WooCommerce' );
		}
		if ( ! function_exists( 'set_current_screen' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
			require_once ABSPATH . 'wp-admin/includes/screen.php';
		}

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'toplevel_page_aouwal-static-site-export' );

		update_option( 'aouwal_settings', array( 'post_types' => array( 'post' ) ) );

		ob_start();
		AOUWAL_WooCommerce::admin_notice();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'notice-warning', $html );
		$this->assertStringContainsString( 'WooCommerce detected.', $html );
		$this->assertStringContainsString( 'aouwal_woocommerce_preset', $html );
		$this->assertTrue( AOUWAL_WooCommerce::active() );

		// Once the preset is applied only the result flag is shown.
		AOUWAL_WooCommerce::apply();
		$_GET = array( 'aouwal_wc_preset' => '9' );

		ob_start();
		AOUWAL_WooCommerce::admin_notice();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'notice-success', $html );
		$this->assertStringContainsString( '9 recommended WooCommerce exclusions were added.', $html );
		$this->assertStringNotContainsString( 'notice-warning', $html );
	}
}
