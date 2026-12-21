<?php
/**
 * Export operations: restore, verify, audit, compare, preview and rollback.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AOUWAL_Admin_Operations
 */
class AOUWAL_Admin_Operations {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_ajax_aouwal_restore', array( __CLASS__, 'ajax_restore' ) );
		add_action( 'wp_ajax_aouwal_verify', array( __CLASS__, 'ajax_verify' ) );
		add_action( 'wp_ajax_aouwal_audit', array( __CLASS__, 'ajax_audit' ) );
		add_action( 'wp_ajax_aouwal_compare', array( __CLASS__, 'ajax_compare' ) );
		add_action( 'wp_ajax_aouwal_pages', array( __CLASS__, 'ajax_pages' ) );
		add_action( 'wp_ajax_aouwal_deploy_rollback', array( __CLASS__, 'ajax_deploy_rollback' ) );
		add_action( 'wp_ajax_aouwal_delete_export', array( __CLASS__, 'ajax_delete_export' ) );
		add_action( 'wp_ajax_aouwal_delete_old', array( __CLASS__, 'ajax_delete_old' ) );
		add_action( 'admin_post_aouwal_preview', array( __CLASS__, 'preview_export' ) );
		add_action( 'admin_post_aouwal_report', array( __CLASS__, 'download_report' ) );
		add_action( 'admin_post_aouwal_compare_report', array( __CLASS__, 'download_compare_report' ) );
		add_action( 'admin_post_aouwal_audit_report', array( __CLASS__, 'download_audit_report' ) );
		add_action( 'admin_post_aouwal_diagnostics', array( __CLASS__, 'run_diagnostics' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Enqueue the operations script on the plugin screen.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public static function assets( $hook_suffix ) {
		if ( ! isset( $_GET['page'] ) || 'aouwal-static-site-export' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		unset( $hook_suffix );

		wp_enqueue_script( 'aouwal-operations', AOUWAL_PLUGIN_URL . 'admin/assets/operations.js', array( 'jquery' ), aouwal_asset_version( 'admin/assets/operations.js' ), true );
		wp_localize_script(
			'aouwal-operations',
			'AOUWAL_OPS',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'previewUrl'   => admin_url( 'admin-post.php' ),
				'nonce'        => wp_create_nonce( 'aouwal_ajax' ),
				'previewNonce' => wp_create_nonce( 'aouwal_preview' ),
				'compareNonce' => wp_create_nonce( 'aouwal_compare_report' ),
				'auditNonce'   => wp_create_nonce( 'aouwal_audit_report' ),
				'i18n'         => array(
					'restoring'          => __( 'Restoring export…', 'aouwal-static-site-export' ),
					'restored'           => __( 'Export restored.', 'aouwal-static-site-export' ),
					'restore_confirm'    => __( 'Make this export the active snapshot? Static mode will serve it and Deploy will publish it.', 'aouwal-static-site-export' ),
					'restore_latest'     => __( 'Use the newest export again?', 'aouwal-static-site-export' ),
					'verifying'          => __( 'Verifying export…', 'aouwal-static-site-export' ),
					'verify_ok'          => __( 'Integrity check passed.', 'aouwal-static-site-export' ),
					'verifying_fail'     => __( 'Integrity check found issues.', 'aouwal-static-site-export' ),
					'auditing'           => __( 'Auditing export…', 'aouwal-static-site-export' ),
					'audit_ok'           => __( 'No health or SEO issues found.', 'aouwal-static-site-export' ),
					'audit_fail'         => __( 'Audit found issues.', 'aouwal-static-site-export' ),
					/* translators: %s: number of compatibility findings. */
					'compat_count'       => __( '%s compatibility finding(s)', 'aouwal-static-site-export' ),
					'compatibility'      => __( 'Compatibility', 'aouwal-static-site-export' ),
					'page'               => __( 'Page', 'aouwal-static-site-export' ),
					'kind'               => __( 'Kind', 'aouwal-static-site-export' ),
					'certainty'          => __( 'Certainty', 'aouwal-static-site-export' ),
					'what_to_do'         => __( 'What to do', 'aouwal-static-site-export' ),
					'comparing'          => __( 'Comparing exports…', 'aouwal-static-site-export' ),
					'loading_pages'      => __( 'Loading pages…', 'aouwal-static-site-export' ),
					'rollback_confirm'   => __( 'Restore this publication on the live target?', 'aouwal-static-site-export' ),
					'rolling_back'       => __( 'Rolling back…', 'aouwal-static-site-export' ),
					'rollback_done'      => __( 'Rollback finished.', 'aouwal-static-site-export' ),
					'rollback_failed'    => __( 'Rollback failed.', 'aouwal-static-site-export' ),
					'delete_confirm'     => __( 'Delete this export? The output folder and ZIP are removed. This cannot be undone.', 'aouwal-static-site-export' ),
					'delete_old_confirm' => __( 'Delete every stored export except the active one? This frees disk space and cannot be undone.', 'aouwal-static-site-export' ),
					'deleting'           => __( 'Deleting…', 'aouwal-static-site-export' ),
					'deleted_export'     => __( 'Export deleted.', 'aouwal-static-site-export' ),
					'delete_force'       => __( 'This export is a rollback candidate. Delete it and its publication history anyway?', 'aouwal-static-site-export' ),
					'request_failed'     => __( 'The request did not reach the server. Try again.', 'aouwal-static-site-export' ),
					'no_pages'           => __( 'No HTML pages were found in this export.', 'aouwal-static-site-export' ),
					'preview_missing'    => __( 'Choose a page to preview.', 'aouwal-static-site-export' ),
					'added'              => __( 'Added', 'aouwal-static-site-export' ),
					'changed'            => __( 'Changed', 'aouwal-static-site-export' ),
					'deleted'            => __( 'Deleted', 'aouwal-static-site-export' ),
					'path'               => __( 'Path', 'aouwal-static-site-export' ),
					'size'               => __( 'Size', 'aouwal-static-site-export' ),
					'download_json'      => __( 'Download JSON', 'aouwal-static-site-export' ),
					'download_csv'       => __( 'Download CSV', 'aouwal-static-site-export' ),
					/* translators: %s: number of rows shown. */
					'showing'            => __( 'Showing the first %s rows. Download the report for the full list.', 'aouwal-static-site-export' ),
				),
			)
		);
	}

	/**
	 * AJAX: restore a finished export as the active snapshot.
	 *
	 * @return void
	 */
	public static function ajax_restore() {
		check_ajax_referer( 'aouwal_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aouwal-static-site-export' ) ), 403 );
		}

		if ( ! empty( $_POST['latest'] ) ) {
			AOUWAL_Exporter::clear_active();
			wp_send_json_success(
				array(
					'active_job' => '',
					'active_at'  => 0,
					'message'    => __( 'The newest export is active again.', 'aouwal-static-site-export' ),
				)
			);
		}

		$job_id = isset( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';
		if ( 1 !== preg_match( '/^[a-f0-9]{20}$/', $job_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Export job not found.', 'aouwal-static-site-export' ) ), 404 );
		}

		$result = AOUWAL_Exporter::restore( $job_id );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success(
			array(
				'active_job' => $job_id,
				'active_at'  => isset( $result['restored_at'] ) ? (int) $result['restored_at'] : 0,
				'message'    => __( 'Export restored. It is now the active snapshot.', 'aouwal-static-site-export' ),
			)
		);
	}

	/**
	 * AJAX: verify a finished export.
	 *
	 * @return void
	 */
	public static function ajax_verify() {
		check_ajax_referer( 'aouwal_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aouwal-static-site-export' ) ), 403 );
		}
		$job_id = isset( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';
		if ( 1 !== preg_match( '/^[a-f0-9]{20}$/', $job_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Export job not found.', 'aouwal-static-site-export' ) ), 404 );
		}

		$result = AOUWAL_Export_Inspector::integrity( $job_id );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		$exporter = new AOUWAL_Exporter();
		$exporter->record_verify( $job_id, $result );
		wp_send_json_success( $result );
	}

	/**
	 * AJAX: run the post-export health audit.
	 *
	 * @return void
	 */
	public static function ajax_audit() {
		check_ajax_referer( 'aouwal_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aouwal-static-site-export' ) ), 403 );
		}
		$job_id = isset( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';
		if ( 1 !== preg_match( '/^[a-f0-9]{20}$/', $job_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Export job not found.', 'aouwal-static-site-export' ) ), 404 );
		}

		$result = AOUWAL_Export_Inspector::health( $job_id );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		$exporter = new AOUWAL_Exporter();
		$exporter->record_audit( $job_id, $result );
		wp_send_json_success( $result );
	}

	/**
	 * AJAX: compare two finished exports.
	 *
	 * @return void
	 */
	public static function ajax_compare() {
		check_ajax_referer( 'aouwal_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aouwal-static-site-export' ) ), 403 );
		}
		$job_a = isset( $_POST['job_a'] ) ? sanitize_text_field( wp_unslash( $_POST['job_a'] ) ) : '';
		$job_b = isset( $_POST['job_b'] ) ? sanitize_text_field( wp_unslash( $_POST['job_b'] ) ) : '';
		if ( 1 !== preg_match( '/^[a-f0-9]{20}$/', $job_a ) || 1 !== preg_match( '/^[a-f0-9]{20}$/', $job_b ) ) {
			wp_send_json_error( array( 'message' => __( 'Choose two finished exports to compare.', 'aouwal-static-site-export' ) ), 400 );
		}
		if ( $job_a === $job_b ) {
			wp_send_json_error( array( 'message' => __( 'Choose two different exports.', 'aouwal-static-site-export' ) ), 400 );
		}

		$result = AOUWAL_Export_Inspector::compare( $job_a, $job_b );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( $result );
	}

	/**
	 * AJAX: list exported pages of a job.
	 *
	 * @return void
	 */
	public static function ajax_pages() {
		check_ajax_referer( 'aouwal_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aouwal-static-site-export' ) ), 403 );
		}
		$job_id = isset( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';
		if ( 1 !== preg_match( '/^[a-f0-9]{20}$/', $job_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Export job not found.', 'aouwal-static-site-export' ) ), 404 );
		}

		wp_send_json_success( array( 'pages' => AOUWAL_Export_Inspector::page_list( $job_id ) ) );
	}

	/**
	 * AJAX: roll a deployment target back to a previous publication.
	 *
	 * @return void
	 */
	public static function ajax_deploy_rollback() {
		check_ajax_referer( 'aouwal_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aouwal-static-site-export' ) ), 403 );
		}
		$target         = isset( $_POST['target'] ) ? sanitize_key( wp_unslash( $_POST['target'] ) ) : '';
		$publication_id = isset( $_POST['publication'] ) ? sanitize_text_field( wp_unslash( $_POST['publication'] ) ) : '';
		if ( 1 !== preg_match( '/^[a-f0-9]{20}$/', $publication_id ) ) {
			wp_send_json_error( array( 'message' => __( 'That publication was not found.', 'aouwal-static-site-export' ) ), 404 );
		}

		$result = AOUWAL_Deploy::rollback( $target, $publication_id );
		wp_send_json_success(
			array(
				'ok'      => ! empty( $result['ok'] ),
				'result'  => $result,
				'message' => isset( $result['message'] ) ? (string) $result['message'] : '',
			)
		);
	}

	/**
	 * AJAX: delete one stored export.
	 *
	 * @return void
	 */
	public static function ajax_delete_export() {
		check_ajax_referer( 'aouwal_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aouwal-static-site-export' ) ), 403 );
		}
		$job_id = isset( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';
		if ( 1 !== preg_match( '/^[a-f0-9]{20}$/', $job_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Export job not found.', 'aouwal-static-site-export' ) ), 404 );
		}

		$force    = ! empty( $_POST['force'] );
		$exporter = new AOUWAL_Exporter();
		$result   = $exporter->delete_job( $job_id, $force );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
					'code'    => $result->get_error_code(),
				)
			);
		}

		wp_send_json_success(
			array(
				'message' => __( 'Export deleted and disk space freed.', 'aouwal-static-site-export' ),
				'result'  => $result,
			)
		);
	}

	/**
	 * AJAX: delete every stored export except the active one.
	 *
	 * @return void
	 */
	public static function ajax_delete_old() {
		check_ajax_referer( 'aouwal_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aouwal-static-site-export' ) ), 403 );
		}

		$exporter = new AOUWAL_Exporter();
		$result   = $exporter->delete_all_except_active( true );
		wp_send_json_success(
			array(
				/* translators: %d: number of deleted exports. */
				'message' => sprintf( _n( '%d export deleted.', '%d exports deleted.', (int) $result['deleted'], 'aouwal-static-site-export' ), (int) $result['deleted'] ),
				'result'  => $result,
			)
		);
	}

	/**
	 * Admin-post: serve one file from a finished export for visual comparison.
	 *
	 * @return void
	 */
	public static function preview_export() {
		$job_id = isset( $_GET['job_id'] ) ? sanitize_text_field( wp_unslash( $_GET['job_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( 'aouwal_preview' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to preview this export.', 'aouwal-static-site-export' ), 403 );
		}
		if ( 1 !== preg_match( '/^[a-f0-9]{20}$/', $job_id ) ) {
			wp_die( esc_html__( 'Export job not found.', 'aouwal-static-site-export' ), 404 );
		}

		$path = isset( $_GET['path'] ) ? sanitize_text_field( wp_unslash( $_GET['path'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$file = AOUWAL_Export_Inspector::preview_file( $job_id, $path );
		if ( '' === $file ) {
			wp_die( esc_html__( 'That file is not part of this export.', 'aouwal-static-site-export' ), 404 );
		}

		$fs = AOUWAL_Writer::filesystem_instance();
		if ( ! $fs ) {
			wp_die( esc_html__( 'Could not read the export files.', 'aouwal-static-site-export' ), 500 );
		}
		if ( filesize( $file ) > 8 * MB_IN_BYTES ) {
			wp_die( esc_html__( 'This file is too large to preview.', 'aouwal-static-site-export' ), 413 );
		}

		$content = $fs->get_contents( $file );
		if ( false === $content ) {
			wp_die( esc_html__( 'Could not read the export file.', 'aouwal-static-site-export' ), 500 );
		}

		$ext = strtolower( (string) pathinfo( $file, PATHINFO_EXTENSION ) );
		if ( 'html' === $ext || 'htm' === $ext ) {
			$content = AOUWAL_Export_Inspector::rewrite_html( $job_id, $path, (string) $content );
		} elseif ( 'css' === $ext ) {
			$content = AOUWAL_Export_Inspector::rewrite_css( $job_id, $path, (string) $content );
		}

		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Content-Type: ' . AOUWAL_Export_Inspector::content_type( $file ) );
		echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Export file bytes served with the correct content type.
		exit;
	}

	/**
	 * Admin-post: run the compatibility checks and store the result.
	 *
	 * @return void
	 */
	public static function run_diagnostics() {
		check_admin_referer( 'aouwal_diagnostics' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to run these checks.', 'aouwal-static-site-export' ), 403 );
		}

		AOUWAL_Diagnostics::run_and_cache();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page' => 'aouwal-static-site-export',
					'tab'  => 'diagnostics',
					'ran'  => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Admin-post: download the per-URL build report of a job.
	 *
	 * @return void
	 */
	public static function download_report() {
		$job_id = isset( $_GET['job_id'] ) ? sanitize_text_field( wp_unslash( $_GET['job_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( 'aouwal_report_' . $job_id );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this report.', 'aouwal-static-site-export' ), 403 );
		}
		if ( 1 !== preg_match( '/^[a-f0-9]{20}$/', $job_id ) ) {
			wp_die( esc_html__( 'Export job not found.', 'aouwal-static-site-export' ), 404 );
		}

		$format = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : 'csv'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'json' === $format ) {
			self::send_download( 'export-report-' . $job_id . '.json', 'application/json; charset=UTF-8', AOUWAL_Export_Inspector::report_json( $job_id ) );
		}
		self::send_download( 'export-report-' . $job_id . '.csv', 'text/csv; charset=UTF-8', AOUWAL_Export_Inspector::report_csv( $job_id ) );
	}

	/**
	 * Admin-post: download a comparison report.
	 *
	 * @return void
	 */
	public static function download_compare_report() {
		$job_a = isset( $_GET['job_a'] ) ? sanitize_text_field( wp_unslash( $_GET['job_a'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$job_b = isset( $_GET['job_b'] ) ? sanitize_text_field( wp_unslash( $_GET['job_b'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( 'aouwal_compare_report' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this report.', 'aouwal-static-site-export' ), 403 );
		}
		if ( 1 !== preg_match( '/^[a-f0-9]{20}$/', $job_a ) || 1 !== preg_match( '/^[a-f0-9]{20}$/', $job_b ) ) {
			wp_die( esc_html__( 'Choose two finished exports to compare.', 'aouwal-static-site-export' ), 404 );
		}

		$result = AOUWAL_Export_Inspector::compare( $job_a, $job_b );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), 404 );
		}

		$format = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : 'json'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'csv' === $format ) {
			self::send_download( 'export-compare-' . $job_a . '-' . $job_b . '.csv', 'text/csv; charset=UTF-8', AOUWAL_Export_Inspector::compare_csv( $result ) );
		}
		self::send_download( 'export-compare-' . $job_a . '-' . $job_b . '.json', 'application/json; charset=UTF-8', AOUWAL_Export_Inspector::compare_json( $result ) );
	}

	/**
	 * Admin-post: download a health audit report.
	 *
	 * @return void
	 */
	public static function download_audit_report() {
		$job_id = isset( $_GET['job_id'] ) ? sanitize_text_field( wp_unslash( $_GET['job_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( 'aouwal_audit_report' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this report.', 'aouwal-static-site-export' ), 403 );
		}
		if ( 1 !== preg_match( '/^[a-f0-9]{20}$/', $job_id ) ) {
			wp_die( esc_html__( 'Export job not found.', 'aouwal-static-site-export' ), 404 );
		}

		$result = AOUWAL_Export_Inspector::health( $job_id );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), 404 );
		}

		$format = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : 'csv'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'json' === $format ) {
			self::send_download( 'export-audit-' . $job_id . '.json', 'application/json; charset=UTF-8', AOUWAL_Export_Inspector::audit_json( $result ) );
		}
		self::send_download( 'export-audit-' . $job_id . '.csv', 'text/csv; charset=UTF-8', AOUWAL_Export_Inspector::audit_csv( $result ) );
	}

	/**
	 * Send an in-memory report as a download.
	 *
	 * @param string $filename File name.
	 * @param string $type     Content type.
	 * @param string $body     Report body.
	 * @return void
	 */
	protected static function send_download( $filename, $type, $body ) {
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Content-Type: ' . $type );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Generated CSV/JSON report download.
		exit;
	}
}
