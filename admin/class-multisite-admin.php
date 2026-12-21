<?php
/**
 * Multisite network admin screen and AJAX handlers.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AOUWAL_Multisite_Admin
 *
 * Only loaded when WordPress Multisite is enabled, so single-site installs see
 * no new menu or endpoints.
 */
class AOUWAL_Multisite_Admin {

	/**
	 * Network admin page hook.
	 *
	 * @var string
	 */
	protected $hook = '';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'network_admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_ajax_aouwal_multisite_start', array( $this, 'ajax_site_start' ) );
		add_action( 'wp_ajax_aouwal_multisite_step', array( $this, 'ajax_site_step' ) );
		add_action( 'wp_ajax_aouwal_network_export_start', array( $this, 'ajax_network_start' ) );
		add_action( 'wp_ajax_aouwal_network_export_step', array( $this, 'ajax_network_step' ) );
		add_action( 'admin_post_aouwal_network_download', array( $this, 'download_network' ) );
	}

	/**
	 * Register the network admin menu.
	 *
	 * @return void
	 */
	public function menu() {
		$this->hook = add_menu_page(
			__( 'Static Export', 'aouwal-static-site-export' ),
			__( 'Static Export', 'aouwal-static-site-export' ),
			'manage_network',
			'aouwal-static-export-network',
			array( $this, 'render' ),
			'dashicons-download',
			81
		);
	}

	/**
	 * Enqueue assets on the network screen.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public function assets( $hook_suffix ) {
		if ( $hook_suffix !== $this->hook ) {
			return;
		}

		wp_enqueue_style( 'aouwal-admin', AOUWAL_PLUGIN_URL . 'admin/assets/admin.css', array(), aouwal_asset_version( 'admin/assets/admin.css' ) );
		wp_enqueue_script( 'aouwal-multisite', AOUWAL_PLUGIN_URL . 'admin/assets/multisite.js', array( 'jquery' ), aouwal_asset_version( 'admin/assets/multisite.js' ), true );
		wp_localize_script(
			'aouwal-multisite',
			'AOUWAL_MULTISITE',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'aouwal_ajax' ),
				'i18n'    => array(
					/* translators: %s: site name. */
					'startingSite'       => __( 'Starting export for %s…', 'aouwal-static-site-export' ),
					'discovering'        => __( 'Discovering URLs…', 'aouwal-static-site-export' ),
					/* translators: 1: processed items, 2: total items. */
					'processing'         => __( 'Exporting: %1$s of %2$s…', 'aouwal-static-site-export' ),
					'packaging'          => __( 'Packaging export…', 'aouwal-static-site-export' ),
					'complete'           => __( 'Export complete.', 'aouwal-static-site-export' ),
					'failed'             => __( 'Export failed.', 'aouwal-static-site-export' ),
					'cancelled'          => __( 'Export cancelled.', 'aouwal-static-site-export' ),
					'paused'             => __( 'Export paused. Resume or cancel it on the site Export screen first.', 'aouwal-static-site-export' ),
					/* translators: 1: exported items, 2: skipped items, 3: failed items. */
					'result'             => __( '%1$s exported, %2$s skipped, %3$s failed.', 'aouwal-static-site-export' ),
					'downloadZip'        => __( 'Download ZIP', 'aouwal-static-site-export' ),
					'openExport'         => __( 'Open the site Export screen', 'aouwal-static-site-export' ),
					'confirmSite'        => __( 'Export this site now?', 'aouwal-static-site-export' ),
					'confirmNetwork'     => __( 'Export every site in this network now?', 'aouwal-static-site-export' ),
					/* translators: 1: completed sites, 2: total sites. */
					'networkProgress'    => __( 'Network export: %1$s of %2$s sites done.', 'aouwal-static-site-export' ),
					/* translators: 1: site name, 2: current site number, 3: total sites. */
					'networkSite'        => __( 'Exporting %1$s (%2$s of %3$s)…', 'aouwal-static-site-export' ),
					'networkStarting'    => __( 'Starting network export…', 'aouwal-static-site-export' ),
					/* translators: %s: number of sites. */
					'networkComplete'    => __( 'Network export complete: %s site(s).', 'aouwal-static-site-export' ),
					'networkFailed'      => __( 'Network export failed.', 'aouwal-static-site-export' ),
					'downloadNetworkZip' => __( 'Download network ZIP', 'aouwal-static-site-export' ),
					'downloadLog'        => __( 'Download combined log', 'aouwal-static-site-export' ),
					'requestFailed'      => __( 'The request did not reach the server. Try again.', 'aouwal-static-site-export' ),
				),
			)
		);
	}

	/**
	 * Render the network admin page.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_network' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'aouwal-static-site-export' ) );
		}
		require AOUWAL_PLUGIN_DIR . 'admin/views/multisite.php';
	}

	/**
	 * AJAX: start an export for one site in the network.
	 *
	 * @return void
	 */
	public function ajax_site_start() {
		check_ajax_referer( 'aouwal_ajax', 'nonce' );
		if ( ! is_multisite() ) {
			wp_send_json_error( array( 'message' => __( 'Multisite is not enabled.', 'aouwal-static-site-export' ) ) );
		}
		$blog_id = isset( $_POST['blog_id'] ) ? absint( $_POST['blog_id'] ) : 0;
		$site    = $blog_id > 0 ? get_site( $blog_id ) : null;
		if ( ! $site ) {
			wp_send_json_error( array( 'message' => __( 'Site not found.', 'aouwal-static-site-export' ) ), 404 );
		}

		$original = get_current_blog_id();
		$switched = $original !== $blog_id;
		if ( $switched ) {
			switch_to_blog( $blog_id );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			if ( $switched ) {
				restore_current_blog();
			}
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aouwal-static-site-export' ) ), 403 );
		}

		$exporter = new AOUWAL_Exporter();
		$start    = $exporter->start();
		if ( $switched ) {
			restore_current_blog();
		}
		if ( is_wp_error( $start ) ) {
			wp_send_json_error( array( 'message' => $start->get_error_message() ) );
		}

		wp_send_json_success(
			array(
				'blog_id' => $blog_id,
				'job_id'  => (string) $start['job_id'],
				'total'   => isset( $start['total'] ) ? (int) $start['total'] : 0,
				'counts'  => isset( $start['counts'] ) ? $start['counts'] : array(),
			)
		);
	}

	/**
	 * AJAX: advance one bounded step of a site export.
	 *
	 * @return void
	 */
	public function ajax_site_step() {
		check_ajax_referer( 'aouwal_ajax', 'nonce' );
		if ( ! is_multisite() ) {
			wp_send_json_error( array( 'message' => __( 'Multisite is not enabled.', 'aouwal-static-site-export' ) ) );
		}
		$blog_id = isset( $_POST['blog_id'] ) ? absint( $_POST['blog_id'] ) : 0;
		$job_id  = isset( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';
		if ( 1 !== preg_match( '/^[a-f0-9]{20}$/', $job_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Export job not found.', 'aouwal-static-site-export' ) ), 404 );
		}
		if ( $blog_id <= 0 || ! get_site( $blog_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Site not found.', 'aouwal-static-site-export' ) ), 404 );
		}

		$original = get_current_blog_id();
		$switched = $original !== $blog_id;
		if ( $switched ) {
			switch_to_blog( $blog_id );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			if ( $switched ) {
				restore_current_blog();
			}
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aouwal-static-site-export' ) ), 403 );
		}

		$result = AOUWAL_Multisite::step_site_export( $job_id, 8 );
		if ( $switched ) {
			restore_current_blog();
		}
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( $result );
	}

	/**
	 * AJAX: start a network export (manage_network only).
	 *
	 * @return void
	 */
	public function ajax_network_start() {
		check_ajax_referer( 'aouwal_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_network' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aouwal-static-site-export' ) ), 403 );
		}
		if ( ! is_multisite() ) {
			wp_send_json_error( array( 'message' => __( 'Multisite is not enabled.', 'aouwal-static-site-export' ) ) );
		}
		$state = AOUWAL_Multisite::network_start();
		if ( is_wp_error( $state ) ) {
			wp_send_json_error( array( 'message' => $state->get_error_message() ) );
		}
		wp_send_json_success( array( 'state' => $state ) );
	}

	/**
	 * AJAX: advance the network export (manage_network only).
	 *
	 * @return void
	 */
	public function ajax_network_step() {
		check_ajax_referer( 'aouwal_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_network' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aouwal-static-site-export' ) ), 403 );
		}
		if ( ! is_multisite() ) {
			wp_send_json_error( array( 'message' => __( 'Multisite is not enabled.', 'aouwal-static-site-export' ) ) );
		}
		wp_send_json_success( array( 'state' => AOUWAL_Multisite::network_step( 8 ) ) );
	}

	/**
	 * Admin-post: download the network ZIP or combined log.
	 *
	 * @return void
	 */
	public function download_network() {
		check_admin_referer( 'aouwal_network_download' );
		if ( ! current_user_can( 'manage_network' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'aouwal-static-site-export' ), 403 );
		}
		$type = isset( $_GET['type'] ) && 'log' === sanitize_key( wp_unslash( $_GET['type'] ) ) ? 'log' : 'zip';
		$path = AOUWAL_Multisite::download_file( $type );
		if ( is_wp_error( $path ) ) {
			wp_die( esc_html( $path->get_error_message() ), 404 );
		}

		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		if ( 'log' === $type ) {
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="network-export-log.txt"' );
		} else {
			header( 'Content-Type: application/zip' );
			header( 'Content-Disposition: attachment; filename="network-export-' . basename( $path ) . '"' );
		}
		header( 'Content-Length: ' . filesize( $path ) );

		$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Local network export streaming; not a remote fetch.
		if ( ! $handle ) {
			wp_die( esc_html__( 'Could not read the export file.', 'aouwal-static-site-export' ), 500 );
		}
		while ( ! feof( $handle ) ) {
			echo fread( $handle, 262144 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread,WordPress.Security.EscapeOutput.OutputNotEscaped -- Chunked local file streaming; binary/plain output.
			if ( function_exists( 'flush' ) ) {
				flush();
			}
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Local stream close.
		exit;
	}
}
