<?php
/**
 * Plugin Name:       Aouwal Static Site Export – Static Site Generator
 * Plugin URI:        https://github.com/aouwalitshikkha/site-to-static
 * Description:       Turn WordPress into a fast static HTML site. Export pages, CSS, JS, images, fonts and sitemap.xml for Cloudflare Pages, GitHub Pages or Netlify.
 * Version:           2.5.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Abdul Aouwal
 * Author URI:        https://abdulaouwal.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       aouwal-static-site-export
 * Domain Path:       /languages
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

define( 'AOUWAL_VERSION', '2.5.0' );
define( 'AOUWAL_DB_VERSION', '4' );
define( 'AOUWAL_PLUGIN_FILE', __FILE__ );
define( 'AOUWAL_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'AOUWAL_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'AOUWAL_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Cache-busting version for an admin asset.
 *
 * The plugin version only changes on release, so a development build would
 * otherwise keep serving the previous CSS or JS from the browser cache.
 *
 * @param string $relative Path relative to the plugin root.
 * @return string
 */
function aouwal_asset_version( $relative ) {
	$file = AOUWAL_PLUGIN_DIR . ltrim( (string) $relative, '/' );
	return AOUWAL_VERSION . ( file_exists( $file ) ? '.' . filemtime( $file ) : '' );
}

require_once AOUWAL_PLUGIN_DIR . 'includes/class-brand.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-settings.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-pagefind.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-environment.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-url-rules.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-external-assets.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-image-optimizer.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-network.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-rest-target.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-deploy.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-minifier.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-writer.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-server-rules.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-redirects.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-export-state.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-url-discovery.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-crawler.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-comments.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-woocommerce.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-html-processor.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-asset-processor.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-zip.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-exporter.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-diagnostics.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-export-inspector.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-rest-api.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-scheduler.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-static-server.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-webhooks.php';
require_once AOUWAL_PLUGIN_DIR . 'includes/class-multisite.php';

AOUWAL_Scheduler::init();
AOUWAL_Static_Server::init();
AOUWAL_REST_API::init();
AOUWAL_WooCommerce::init();
AOUWAL_Diagnostics::init();
AOUWAL_Webhooks::init();

if ( is_admin() ) {
	require_once AOUWAL_PLUGIN_DIR . 'admin/class-admin.php';
	require_once AOUWAL_PLUGIN_DIR . 'admin/class-admin-operations.php';
	AOUWAL_Admin_Operations::init();

	if ( is_multisite() ) {
		require_once AOUWAL_PLUGIN_DIR . 'admin/class-multisite-admin.php';
		new AOUWAL_Multisite_Admin();
	}
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once AOUWAL_PLUGIN_DIR . 'cli/class-cli.php';
}

/**
 * Schema for the job items table.
 *
 * The dbDelta function is picky about formatting (two spaces after PRIMARY
 * KEY, one field per line), so the statement lives in one place and both
 * activation and upgrades use it.
 *
 * @return string
 */
function aouwal_job_items_schema() {
	global $wpdb;
	$table_name      = $wpdb->prefix . 'aouwal_job_items';
	$charset_collate = $wpdb->get_charset_collate();

	return "CREATE TABLE {$table_name} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		job_id VARCHAR(32) NOT NULL,
		item_type VARCHAR(10) NOT NULL DEFAULT 'page',
		source_url TEXT NOT NULL,
		url_hash CHAR(32) NOT NULL,
		local_path TEXT NOT NULL,
		status VARCHAR(10) NOT NULL DEFAULT 'pending',
		http_status SMALLINT NOT NULL DEFAULT 0,
		message TEXT NULL,
		origin_url TEXT NULL,
		attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
		fingerprint VARCHAR(64) NOT NULL DEFAULT '',
		created_at DATETIME NOT NULL,
		PRIMARY KEY  (id),
		KEY job_status (job_id, status),
		UNIQUE KEY job_url (job_id, url_hash)
	) {$charset_collate};";
}

/**
 * Schema for the cross-run export state table.
 *
 * One row per page or asset URL, keyed by md5(type|url). The job_id column
 * records the last export that confirmed the row, which is what makes the
 * orphan cleanup in a changed-only run precise.
 *
 * @return string
 */
function aouwal_export_state_schema() {
	global $wpdb;
	$table_name      = $wpdb->prefix . 'aouwal_export_state';
	$charset_collate = $wpdb->get_charset_collate();

	return "CREATE TABLE {$table_name} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		url_hash CHAR(32) NOT NULL,
		job_id VARCHAR(32) NOT NULL DEFAULT '',
		item_type VARCHAR(10) NOT NULL DEFAULT 'page',
		source_url TEXT NOT NULL,
		local_path TEXT NOT NULL,
		fingerprint VARCHAR(64) NOT NULL DEFAULT '',
		etag VARCHAR(255) NOT NULL DEFAULT '',
		last_modified VARCHAR(64) NOT NULL DEFAULT '',
		bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
		updated_at DATETIME NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY url_hash (url_hash),
		KEY job_type (job_id, item_type)
	) {$charset_collate};";
}

/**
 * Create or upgrade both tables.
 *
 * @return void
 */
function aouwal_install_schema() {
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( aouwal_job_items_schema() );
	dbDelta( aouwal_export_state_schema() );
	aouwal_disable_option_autoload( array( 'aouwal_jobs', 'aouwal_publications', 'aouwal_deploy_checks', 'aouwal_export_baseline' ) );
	update_option( 'aouwal_db_version', AOUWAL_DB_VERSION );
}

/**
 * Store large plugin options with autoload off.
 *
 * Export history grows with audit reports, notices and deploy results and is
 * only read on plugin screens, WP-CLI and export requests. WordPress 6.6+
 * autoloads new "auto" options, so the options are switched off explicitly
 * to keep every front-end request from loading the whole history.
 *
 * @param string[] $options Option names.
 * @return void
 */
function aouwal_disable_option_autoload( array $options ) {
	global $wpdb;

	foreach ( $options as $option ) {
		if ( function_exists( 'wp_set_option_autoload' ) ) {
			wp_set_option_autoload( $option, false );
			continue;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- One-time upgrade step on the core options table; the option name is prepared.
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET autoload = 'off' WHERE option_name = %s AND autoload NOT IN ('off', 'no')", $option ) );
	}

	wp_cache_delete( 'alloptions', 'options' );
}

/**
 * Activation: create the job items table.
 *
 * @return void
 */
function aouwal_activate() {
	aouwal_install_schema();

	if ( false === get_option( 'aouwal_settings', false ) ) {
		$migrated = get_option( 'sts_settings', null );
		if ( ! is_array( $migrated ) ) {
			$migrated = get_option( 'wse_settings', null );
		}
		if ( is_array( $migrated ) ) {
			add_option( 'aouwal_settings', $migrated );
		} else {
			add_option( 'aouwal_settings', AOUWAL_Settings::defaults() );
		}
	}

	$migrated_jobs = get_option( 'sts_jobs', null );
	if ( is_array( $migrated_jobs ) && false === get_option( 'aouwal_jobs', false ) ) {
		add_option( 'aouwal_jobs', $migrated_jobs, '', 'no' );
	}

	aouwal_disable_option_autoload( array( 'aouwal_jobs' ) );

	aouwal_migrate_job_table();

	aouwal_remove_legacy_data();
}
register_activation_hook( __FILE__, 'aouwal_activate' );

/**
 * Apply schema upgrades after a plugin update.
 *
 * Activation hooks do not fire when plugin files are replaced, so a site
 * updating from an older version would keep the old columns. The version
 * check makes this a no-op on every normal request.
 *
 * @return void
 */
function aouwal_maybe_upgrade() {
	if ( AOUWAL_DB_VERSION === get_option( 'aouwal_db_version' ) ) {
		return;
	}

	aouwal_install_schema();
}
add_action( 'plugins_loaded', 'aouwal_maybe_upgrade' );

/**
 * Rename the job items table left by "Site to Static" (sts_) builds, if present.
 *
 * @return void
 */
function aouwal_migrate_job_table() {
	global $wpdb;

	$old = $wpdb->prefix . 'sts_job_items';
	$new = $wpdb->prefix . 'aouwal_job_items';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time rename check of this plugin's own tables; table names are $wpdb->prefix plus hardcoded strings.
	$old_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $old ) ) === $old;
	if ( ! $old_exists ) {
		return;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time rename check of this plugin's own tables; table names are $wpdb->prefix plus hardcoded strings.
	$new_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $new ) ) === $new;
	if ( $new_exists ) {
		return;
	}

	$wpdb->query( "RENAME TABLE {$old} TO {$new}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-time rename of this plugin's own table; identifiers cannot use placeholders.
}

/**
 * Remove data left by the pre-release "WP Static Export" (wse_) builds
 * and by the previous "Site to Static" (sts_) slug.
 *
 * @return void
 */
function aouwal_remove_legacy_data() {
	global $wpdb;

	delete_option( 'wse_settings' );
	delete_option( 'wse_jobs' );
	delete_option( 'sts_settings' );
	delete_option( 'sts_jobs' );

	$legacy = $wpdb->prefix . 'wpstatic_job_items';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time legacy cleanup of this plugin's own pre-release table; table name is $wpdb->prefix plus a hardcoded string.
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $legacy ) ) === $legacy ) {
		$wpdb->query( "DROP TABLE IF EXISTS {$legacy}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-time legacy cleanup; identifiers cannot use placeholders.
	}
}

/**
 * Deactivation: remove this plugin's cron events.
 *
 * Exports live under wp_upload_dir() and are pruned by prune_old_jobs() on the
 * next export. The events must go, because WP-Cron would otherwise keep firing
 * hooks whose callbacks are no longer loaded.
 *
 * @return void
 */
function aouwal_deactivate() {
	AOUWAL_Scheduler::clear_events();
}
register_deactivation_hook( __FILE__, 'aouwal_deactivate' );
