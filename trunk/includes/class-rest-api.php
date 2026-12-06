<?php
/**
 * Public REST API for exports, history and deployments.
 *
 * Routes live under /wp-json/aouwal-static-export/v1/ and require
 * manage_options. Application passwords and cookie + nonce both work.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AOUWAL_REST_API
 */
class AOUWAL_REST_API {

	/**
	 * REST namespace.
	 */
	const NS = 'aouwal-static-export/v1';

	/**
	 * Register the REST routes.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Route table.
	 *
	 * @return void
	 */
	public static function register() {
		$auth = array( __CLASS__, 'can_manage' );
		$job  = array(
			'id' => array(
				'required'          => true,
				'validate_callback' => array( __CLASS__, 'validate_job_id' ),
				'sanitize_callback' => 'sanitize_text_field',
			),
		);

		register_rest_route(
			self::NS,
			'/export',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'start_export' ),
				'permission_callback' => $auth,
				'args'                => array(
					'mode'  => array(
						'type'    => 'string',
						'enum'    => array( '', 'full', 'changed' ),
						'default' => '',
					),
					'batch' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 50,
						'default' => 5,
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'status' ),
				'permission_callback' => $auth,
			)
		);

		register_rest_route(
			self::NS,
			'/export/(?P<id>[a-f0-9]{20})/batch',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'batch' ),
				'permission_callback' => $auth,
				'args'                => array_merge(
					$job,
					array(
						'batch' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 50,
							'default' => 5,
						),
					)
				),
			)
		);

		foreach ( array( 'pause', 'resume', 'cancel' ) as $action ) {
			register_rest_route(
				self::NS,
				'/export/(?P<id>[a-f0-9]{20})/' . $action,
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'export_action' ),
					'permission_callback' => $auth,
					'args'                => $job,
				)
			);
		}

		register_rest_route(
			self::NS,
			'/exports',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'exports' ),
				'permission_callback' => $auth,
				'args'                => array(
					'limit' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 50,
						'default' => 20,
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/exports/(?P<id>[a-f0-9]{20})/deploy',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'deploy' ),
				'permission_callback' => $auth,
				'args'                => array_merge(
					$job,
					array(
						'target' => array(
							'type'    => 'string',
							'default' => '',
						),
					)
				),
			)
		);

		register_rest_route(
			self::NS,
			'/exports/(?P<id>[a-f0-9]{20})/rollback',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rollback' ),
				'permission_callback' => $auth,
				'args'                => array_merge(
					$job,
					array(
						'target'      => array(
							'type'     => 'string',
							'required' => true,
						),
						'publication' => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_text_field',
						),
					)
				),
			)
		);

		register_rest_route(
			self::NS,
			'/verify/(?P<id>[a-f0-9]{20})',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'verify' ),
				'permission_callback' => $auth,
				'args'                => $job,
			)
		);
	}

	/**
	 * Only administrators can use the API.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Validate a 20-character job ID.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function validate_job_id( $value ) {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{20}$/', $value );
	}

	/**
	 * Start an export.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function start_export( WP_REST_Request $request ) {
		$mode = (string) $request->get_param( 'mode' );
		if ( in_array( $mode, array( 'full', 'changed' ), true ) ) {
			AOUWAL_Settings::set_runtime( array( 'export_mode' => $mode ) );
		}

		$exporter = new AOUWAL_Exporter();
		$result   = $exporter->start();
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$id = isset( $result['job_id'] ) ? (string) $result['job_id'] : '';

		return new WP_REST_Response(
			array(
				'job_id'     => $id,
				'phase'      => 'discover',
				'counts'     => isset( $result['counts'] ) ? $result['counts'] : array(),
				'status_url' => rest_url( self::NS . '/status' ),
				'batch_url'  => rest_url( self::NS . '/export/' . $id . '/batch' ),
			),
			202
		);
	}

	/**
	 * Current status.
	 *
	 * @return WP_REST_Response
	 */
	public static function status() {
		$exporter = new AOUWAL_Exporter();

		return new WP_REST_Response( $exporter->status(), 200 );
	}

	/**
	 * Advance a job by one batch and finalize when the queue is empty.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function batch( WP_REST_Request $request ) {
		$id       = (string) $request->get_param( 'id' );
		$limit    = max( 1, min( 50, (int) $request->get_param( 'batch' ) ) );
		$exporter = new AOUWAL_Exporter();
		$job      = $exporter->get_job( $id );

		if ( ! $job ) {
			return self::error( 'job_not_found', __( 'Export job not found.', 'aouwal-static-site-export' ), 404 );
		}

		$result = $exporter->process_batch( $id, $limit );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$final = null;
		$after = $exporter->get_job( $id );
		if ( ! empty( $result['done'] ) && $after && AOUWAL_Exporter::PHASE_DONE !== $after['phase'] ) {
			$final = $exporter->finalize( $id );
			if ( is_wp_error( $final ) ) {
				return $final;
			}
		}

		$summary = self::summary( $id, $exporter );
		$code    = AOUWAL_Exporter::PHASE_DONE === $summary['phase'] ? 200 : 202;

		return new WP_REST_Response(
			array(
				'job'   => $summary,
				'batch' => $result,
				'final' => $final,
			),
			$code
		);
	}

	/**
	 * Pause, resume or cancel a job.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function export_action( WP_REST_Request $request ) {
		$id       = (string) $request->get_param( 'id' );
		$route    = (string) $request->get_route();
		$action   = substr( $route, (int) strrpos( $route, '/' ) + 1 );
		$exporter = new AOUWAL_Exporter();

		if ( ! $exporter->get_job( $id ) ) {
			return self::error( 'job_not_found', __( 'Export job not found.', 'aouwal-static-site-export' ), 404 );
		}

		$result = null;
		if ( 'pause' === $action ) {
			$result = $exporter->pause( $id );
		} elseif ( 'resume' === $action ) {
			$result = $exporter->resume( $id );
		} elseif ( 'cancel' === $action ) {
			$result = $exporter->cancel( $id );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response(
			array(
				'job'    => self::summary( $id, $exporter ),
				'result' => $result,
			),
			200
		);
	}

	/**
	 * Recent exports.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function exports( WP_REST_Request $request ) {
		$limit    = max( 1, min( 50, (int) $request->get_param( 'limit' ) ) );
		$jobs     = get_option( AOUWAL_Exporter::JOBS_OPTION, array() );
		$jobs     = is_array( $jobs ) ? array_reverse( $jobs, true ) : array();
		$exporter = new AOUWAL_Exporter();
		$rows     = array();

		foreach ( $jobs as $id => $job ) {
			if ( count( $rows ) >= $limit ) {
				break;
			}
			if ( ! is_array( $job ) ) {
				continue;
			}
			$rows[] = self::summary( (string) $id, $exporter );
		}

		return new WP_REST_Response( array( 'exports' => $rows ), 200 );
	}

	/**
	 * Deploy a finished export.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function deploy( WP_REST_Request $request ) {
		$id       = (string) $request->get_param( 'id' );
		$target   = sanitize_key( (string) $request->get_param( 'target' ) );
		$exporter = new AOUWAL_Exporter();
		$job      = $exporter->get_job( $id );

		if ( ! $job ) {
			return self::error( 'job_not_found', __( 'Export job not found.', 'aouwal-static-site-export' ), 404 );
		}
		if ( AOUWAL_Exporter::PHASE_DONE !== $job['phase'] ) {
			return self::error( 'job_not_finished', __( 'Only a finished export can be deployed.', 'aouwal-static-site-export' ), 409 );
		}

		$enabled = AOUWAL_Deploy::enabled_targets();
		if ( '' !== $target && ! in_array( $target, $enabled, true ) ) {
			return self::error( 'target_not_enabled', __( 'That deployment target is not enabled.', 'aouwal-static-site-export' ), 400 );
		}
		if ( empty( $enabled ) ) {
			return self::error( 'no_target', __( 'No deployment target is enabled.', 'aouwal-static-site-export' ), 409 );
		}

		$results = AOUWAL_Deploy::deploy_job( $id, '' !== $target ? array( $target ) : null );
		$exporter->record_deploy( $id, $results );
		$ok = true;
		foreach ( (array) $results as $row ) {
			if ( empty( $row['ok'] ) ) {
				$ok = false;
			}
		}

		return new WP_REST_Response(
			array(
				'ok'      => $ok,
				'job_id'  => $id,
				'results' => $results,
			),
			200
		);
	}

	/**
	 * Roll a publication back.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rollback( WP_REST_Request $request ) {
		$target      = sanitize_key( (string) $request->get_param( 'target' ) );
		$publication = (string) $request->get_param( 'publication' );

		if ( 1 !== preg_match( '/^[a-f0-9]{20}$/', $publication ) ) {
			return self::error( 'invalid_publication', __( 'The publication ID is not valid.', 'aouwal-static-site-export' ), 400 );
		}

		$result = AOUWAL_Deploy::rollback( $target, $publication );

		return new WP_REST_Response( array( 'result' => $result ), 200 );
	}

	/**
	 * Integrity and crawl-health report for a finished export.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function verify( WP_REST_Request $request ) {
		$id       = (string) $request->get_param( 'id' );
		$exporter = new AOUWAL_Exporter();
		$job      = $exporter->get_job( $id );

		if ( ! $job ) {
			return self::error( 'job_not_found', __( 'Export job not found.', 'aouwal-static-site-export' ), 404 );
		}

		return new WP_REST_Response(
			array(
				'job_id'    => $id,
				'integrity' => AOUWAL_Export_Inspector::integrity( $id ),
				'health'    => $exporter->health( $id ),
			),
			200
		);
	}

	/**
	 * Safe job summary without filesystem paths.
	 *
	 * @param string          $id       Job ID.
	 * @param AOUWAL_Exporter $exporter Exporter.
	 * @return array
	 */
	protected static function summary( $id, $exporter ) {
		$job = $exporter->get_job( $id );
		if ( ! $job ) {
			return array(
				'job_id' => $id,
				'phase'  => '',
			);
		}

		return array(
			'job_id'   => $id,
			'phase'    => isset( $job['phase'] ) ? (string) $job['phase'] : '',
			'mode'     => isset( $job['mode'] ) ? (string) $job['mode'] : 'full',
			'started'  => isset( $job['started'] ) ? (string) $job['started'] : '',
			'finished' => isset( $job['finished'] ) ? (string) $job['finished'] : '',
			'counts'   => $exporter->counts( $id ),
			'bytes'    => isset( $job['bytes'] ) ? (int) $job['bytes'] : 0,
			'reused'   => ! empty( $job['reused'] ),
		);
	}

	/**
	 * Stable REST error.
	 *
	 * @param string $code    Short code.
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 * @return WP_Error
	 */
	protected static function error( $code, $message, $status ) {
		return new WP_Error(
			'aouwal_rest_' . $code,
			$message,
			array( 'status' => (int) $status )
		);
	}
}
