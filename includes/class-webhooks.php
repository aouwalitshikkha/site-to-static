<?php
/**
 * Signed webhooks for export and deployment events.
 *
 * Endpoints live in their own option. Delivery runs through WP-Cron so a slow
 * receiver never blocks an export or a deployment.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AOUWAL_Webhooks
 */
class AOUWAL_Webhooks {

	/**
	 * Option name.
	 */
	const OPTION = 'aouwal_webhooks';

	/**
	 * Cron hook.
	 */
	const CRON_HOOK = 'aouwal_webhook_deliver';

	/**
	 * Event keys and labels.
	 *
	 * @return array<string,string>
	 */
	public static function events() {
		return array(
			'export.started'     => __( 'Export started', 'aouwal-static-site-export' ),
			'export.completed'   => __( 'Export completed', 'aouwal-static-site-export' ),
			'export.failed'      => __( 'Export finished with errors', 'aouwal-static-site-export' ),
			'export.skipped'     => __( 'Export skipped (lock or paused)', 'aouwal-static-site-export' ),
			'export.paused'      => __( 'Export paused', 'aouwal-static-site-export' ),
			'export.cancelled'   => __( 'Export cancelled', 'aouwal-static-site-export' ),
			'deploy.succeeded'   => __( 'Deployment succeeded', 'aouwal-static-site-export' ),
			'deploy.failed'      => __( 'Deployment failed', 'aouwal-static-site-export' ),
			'deploy.rolled_back' => __( 'Publication rolled back', 'aouwal-static-site-export' ),
		);
	}

	/**
	 * One-line description for each event, shown under its checkbox.
	 *
	 * @return array<string,string>
	 */
	public static function hints() {
		return array(
			'export.started'     => __( 'Sent once a new export begins its first batch.', 'aouwal-static-site-export' ),
			'export.completed'   => __( 'Every URL was processed without a failed item.', 'aouwal-static-site-export' ),
			'export.failed'      => __( 'The export finished, but at least one item failed.', 'aouwal-static-site-export' ),
			'export.skipped'     => __( 'A scheduled run skipped because an export was running or paused.', 'aouwal-static-site-export' ),
			'export.paused'      => __( 'An operator paused the running export.', 'aouwal-static-site-export' ),
			'export.cancelled'   => __( 'An operator cancelled the running export.', 'aouwal-static-site-export' ),
			'deploy.succeeded'   => __( 'A deployment target accepted the finished export.', 'aouwal-static-site-export' ),
			'deploy.failed'      => __( 'A deployment target refused or failed the upload.', 'aouwal-static-site-export' ),
			'deploy.rolled_back' => __( 'A previous publication was restored on its target.', 'aouwal-static-site-export' ),
		);
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'aouwal_export_started', array( __CLASS__, 'on_started' ), 10, 1 );
		add_action( 'aouwal_export_finished', array( __CLASS__, 'on_finished' ), 10, 2 );
		add_action( 'aouwal_export_skipped', array( __CLASS__, 'on_skipped' ), 10, 1 );
		add_action( 'aouwal_export_paused', array( __CLASS__, 'on_paused' ), 10, 1 );
		add_action( 'aouwal_export_cancelled', array( __CLASS__, 'on_cancelled' ), 10, 1 );
		add_action( 'aouwal_deploy_finished', array( __CLASS__, 'on_deploy' ), 10, 2 );
		add_action( 'aouwal_rollback_finished', array( __CLASS__, 'on_rollback' ), 10, 3 );
		add_action( self::CRON_HOOK, array( __CLASS__, 'deliver' ), 10, 3 );
	}

	/**
	 * Stored endpoints.
	 *
	 * @return array
	 */
	public static function all() {
		$rows = get_option( self::OPTION, array() );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Enabled endpoints subscribed to an event.
	 *
	 * @param string $event Event key.
	 * @return array
	 */
	protected static function endpoints_for( $event ) {
		$out = array();
		foreach ( self::all() as $id => $row ) {
			if ( ! is_array( $row ) || empty( $row['enabled'] ) || empty( $row['url'] ) ) {
				continue;
			}
			$events = isset( $row['events'] ) && is_array( $row['events'] ) ? $row['events'] : array();
			if ( in_array( $event, $events, true ) ) {
				$row['id'] = (string) $id;
				$out[]     = $row;
			}
		}
		return $out;
	}

	/**
	 * Queue one event for every subscribed endpoint.
	 *
	 * @param string $event Event key.
	 * @param array  $data  Payload fields.
	 * @return void
	 */
	public static function queue( $event, array $data = array() ) {
		$payload = self::payload( $event, $data );
		foreach ( self::endpoints_for( $event ) as $row ) {
			wp_schedule_single_event( time(), self::CRON_HOOK, array( (string) $row['id'], $event, $payload ) );
		}
	}

	/**
	 * Stable payload.
	 *
	 * @param string $event Event.
	 * @param array  $data  Extra fields.
	 * @return array
	 */
	protected static function payload( $event, array $data = array() ) {
		$payload = array(
			'event'     => (string) $event,
			'id'        => md5( $event . '|' . microtime( true ) . '|' . wp_rand() ),
			'timestamp' => gmdate( 'c' ),
			'site'      => home_url( '/' ),
		);

		foreach ( array( 'job_id', 'mode', 'counts', 'bytes', 'target', 'deployment', 'notice' ) as $key ) {
			if ( isset( $data[ $key ] ) ) {
				$payload[ $key ] = $data[ $key ];
			}
		}

		return $payload;
	}

	/**
	 * Export started.
	 *
	 * @param string $job_id Job ID.
	 * @return void
	 */
	public static function on_started( $job_id ) {
		$job = ( new AOUWAL_Exporter() )->get_job( $job_id );
		self::queue(
			'export.started',
			array(
				'job_id' => $job_id,
				'mode'   => isset( $job['mode'] ) ? $job['mode'] : 'full',
			)
		);
	}

	/**
	 * Export finished.
	 *
	 * @param string $job_id Job ID.
	 * @param array  $job    Job row.
	 * @return void
	 */
	public static function on_finished( $job_id, $job ) {
		$exporter = new AOUWAL_Exporter();
		$counts   = $exporter->counts( $job_id );
		$event    = ! empty( $counts['error'] ) ? 'export.failed' : 'export.completed';

		self::queue(
			$event,
			array(
				'job_id' => $job_id,
				'mode'   => isset( $job['mode'] ) ? $job['mode'] : 'full',
				'counts' => $counts,
				'bytes'  => isset( $job['stats']['bytes'] ) ? (int) $job['stats']['bytes'] : 0,
			)
		);
	}

	/**
	 * Export skipped.
	 *
	 * @param string $message Reason.
	 * @return void
	 */
	public static function on_skipped( $message ) {
		self::queue( 'export.skipped', array( 'notice' => (string) $message ) );
	}

	/**
	 * Export paused.
	 *
	 * @param string $job_id Job ID.
	 * @return void
	 */
	public static function on_paused( $job_id ) {
		self::queue( 'export.paused', array( 'job_id' => $job_id ) );
	}

	/**
	 * Export cancelled.
	 *
	 * @param string $job_id Job ID.
	 * @return void
	 */
	public static function on_cancelled( $job_id ) {
		self::queue( 'export.cancelled', array( 'job_id' => $job_id ) );
	}

	/**
	 * Deployment result rows.
	 *
	 * @param string $job_id Job ID.
	 * @param array  $results Results.
	 * @return void
	 */
	public static function on_deploy( $job_id, $results ) {
		foreach ( (array) $results as $row ) {
			$event = ! empty( $row['ok'] ) ? 'deploy.succeeded' : 'deploy.failed';
			self::queue(
				$event,
				array(
					'job_id'     => $job_id,
					'target'     => isset( $row['target'] ) ? (string) $row['target'] : '',
					'deployment' => array(
						'ok'      => ! empty( $row['ok'] ),
						'message' => isset( $row['message'] ) ? (string) $row['message'] : '',
					),
				)
			);
		}
	}

	/**
	 * Rollback result.
	 *
	 * @param string $target         Target.
	 * @param string $publication_id Publication.
	 * @param array  $result         Result.
	 * @return void
	 */
	public static function on_rollback( $target, $publication_id, $result ) {
		self::queue(
			'deploy.rolled_back',
			array(
				'target'     => (string) $target,
				'deployment' => array(
					'ok'      => ! empty( $result['ok'] ),
					'message' => isset( $result['message'] ) ? (string) $result['message'] : '',
				),
			)
		);
	}

	/**
	 * Deliver one queued event.
	 *
	 * @param string $endpoint_id Endpoint ID.
	 * @param string $event       Event.
	 * @param array  $payload     Payload.
	 * @return void
	 */
	public static function deliver( $endpoint_id, $event, $payload ) {
		$all = self::all();
		if ( ! isset( $all[ $endpoint_id ] ) || ! is_array( $all[ $endpoint_id ] ) ) {
			return;
		}
		$endpoint = $all[ $endpoint_id ];
		if ( empty( $endpoint['enabled'] ) || empty( $endpoint['url'] ) ) {
			return;
		}

		$url     = (string) $endpoint['url'];
		$private = ! empty( $endpoint['private'] );
		$target  = self::url_target( $url, $private );
		if ( false === $target ) {
			self::record( $endpoint_id, $event, 0, __( 'The endpoint failed the outbound URL safety check.', 'aouwal-static-site-export' ) );
			return;
		}

		$body = wp_json_encode( $payload );
		if ( ! is_string( $body ) ) {
			return;
		}

		$headers = array( 'Content-Type' => 'application/json' );
		$custom  = isset( $endpoint['headers'] ) ? (string) $endpoint['headers'] : '';
		foreach ( preg_split( '/\R/', $custom ) as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line || false === strpos( $line, ':' ) ) {
				continue;
			}
			list( $name, $value ) = explode( ':', $line, 2 );
			$name                 = trim( $name );
			$value                = trim( $value );
			if ( '' !== $name && '' !== $value && preg_match( '/^[A-Za-z0-9-]+$/', $name ) ) {
				$headers[ $name ] = $value;
			}
		}

		$secret = isset( $endpoint['secret'] ) ? (string) AOUWAL_Network::decrypt( (string) $endpoint['secret'] ) : '';
		if ( '' !== $secret ) {
			$headers['X-Aouwal-Signature'] = 'sha256=' . hash_hmac( 'sha256', $body, $secret );
		}

		$method  = isset( $endpoint['method'] ) && 'PUT' === $endpoint['method'] ? 'PUT' : 'POST';
		$timeout = max( 1, min( 60, isset( $endpoint['timeout'] ) ? (int) $endpoint['timeout'] : 10 ) );
		$tries   = max( 0, min( 5, isset( $endpoint['retries'] ) ? (int) $endpoint['retries'] : 2 ) );

		$request_args = array(
			'method'      => $method,
			'timeout'     => $timeout,
			'redirection' => 0,
			'headers'     => $headers,
			'body'        => $body,
		);

		if ( ! AOUWAL_Network::is_loopback_target( $target ) && ! AOUWAL_Network::transport_can_pin( $request_args, $url ) ) {
			self::record( $endpoint_id, $event, 0, __( 'The request was not sent because WordPress selected an HTTP transport that cannot pin the validated IP. Enable the cURL transport or use a loopback endpoint.', 'aouwal-static-site-export' ) );
			return;
		}

		$response = null;
		for ( $attempt = 0; $attempt <= $tries; $attempt++ ) {
			$pin = AOUWAL_Network::pin_curl( $url, $private, $target );
			if ( is_wp_error( $pin ) ) {
				self::record( $endpoint_id, $event, 0, $pin->get_error_message() );
				return;
			}
			if ( null === $pin && ! AOUWAL_Network::is_loopback_target( $target ) ) {
				self::record( $endpoint_id, $event, 0, __( 'The endpoint cannot be pinned to its validated IP because the cURL extension is unavailable. The request was not sent.', 'aouwal-static-site-export' ) );
				return;
			}
			if ( $pin ) {
				add_action( 'http_api_curl', $pin, 10, 3 );
			}
			$response = wp_remote_request( $url, $request_args );
			if ( $pin ) {
				remove_action( 'http_api_curl', $pin, 10 );
			}

			if ( is_wp_error( $response ) ) {
				if ( $attempt < $tries ) {
					self::backoff( $attempt );
					continue;
				}
				self::record( $endpoint_id, $event, 0, $response->get_error_message() );
				return;
			}

			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( ( in_array( $code, array( 408, 425, 429 ), true ) || $code >= 500 ) && $attempt < $tries ) {
				self::backoff( $attempt );
				continue;
			}

			$ok = $code >= 200 && $code < 300;
			self::record( $endpoint_id, $event, $code, $ok ? '' : trim( wp_strip_all_tags( (string) wp_remote_retrieve_body( $response ) ) ) );
			return;
		}
	}

	/**
	 * Short bounded backoff between delivery attempts.
	 *
	 * @param int $attempt Attempt index.
	 * @return void
	 */
	protected static function backoff( $attempt ) {
		if ( ! function_exists( 'usleep' ) ) {
			return;
		}
		$ms = 500 * ( (int) $attempt + 1 );
		usleep( $ms * 1000 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.usleep -- Bounded webhook backoff, at most 2.5 seconds.
	}

	/**
	 * Store the last delivery state without the secret.
	 *
	 * @param string $id      Endpoint ID.
	 * @param string $event   Event.
	 * @param int    $code    Status.
	 * @param string $message Error excerpt.
	 * @return void
	 */
	protected static function record( $id, $event, $code, $message = '' ) {
		$all = self::all();
		if ( ! isset( $all[ $id ] ) ) {
			return;
		}
		$all[ $id ]['last'] = array(
			'event'   => (string) $event,
			'code'    => (int) $code,
			'ok'      => $code >= 200 && $code < 300,
			'time'    => gmdate( 'c' ),
			'message' => substr( (string) $message, 0, 300 ),
		);
		update_option( self::OPTION, $all, false );
	}

	/**
	 * Send a test event to a saved endpoint.
	 *
	 * @param string $id Endpoint ID.
	 * @return array
	 */
	public static function test( $id ) {
		$all = self::all();
		if ( ! isset( $all[ $id ] ) || empty( $all[ $id ]['url'] ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Webhook endpoint not found.', 'aouwal-static-site-export' ),
			);
		}

		$endpoint = $all[ $id ];
		$url      = (string) $endpoint['url'];
		$private  = ! empty( $endpoint['private'] );
		$target   = self::url_target( $url, $private );
		if ( false === $target ) {
			self::record( $id, 'webhook.test', 0, __( 'The endpoint failed the outbound URL safety check.', 'aouwal-static-site-export' ) );
			return array(
				'ok'      => false,
				'message' => __( 'The endpoint failed the outbound URL safety check.', 'aouwal-static-site-export' ),
			);
		}

		$payload = self::payload( 'webhook.test', array( 'notice' => __( 'Test event from the settings screen.', 'aouwal-static-site-export' ) ) );
		$body    = wp_json_encode( $payload );
		$headers = array( 'Content-Type' => 'application/json' );

		$secret = isset( $endpoint['secret'] ) ? (string) AOUWAL_Network::decrypt( (string) $endpoint['secret'] ) : '';
		if ( '' !== $secret ) {
			$headers['X-Aouwal-Signature'] = 'sha256=' . hash_hmac( 'sha256', (string) $body, $secret );
		}

		$pin = AOUWAL_Network::pin_curl( $url, $private, $target );
		if ( is_wp_error( $pin ) ) {
			self::record( $id, 'webhook.test', 0, $pin->get_error_message() );
			return array(
				'ok'      => false,
				'message' => $pin->get_error_message(),
			);
		}
		if ( null === $pin && ! AOUWAL_Network::is_loopback_target( $target ) ) {
			$message = __( 'The endpoint cannot be pinned to its validated IP because the cURL extension is unavailable. The request was not sent.', 'aouwal-static-site-export' );
			self::record( $id, 'webhook.test', 0, $message );
			return array(
				'ok'      => false,
				'message' => $message,
			);
		}
		$test_args = array(
			'method'      => 'POST',
			'timeout'     => 15,
			'redirection' => 0,
			'headers'     => $headers,
			'body'        => (string) $body,
		);
		if ( ! AOUWAL_Network::is_loopback_target( $target ) && ! AOUWAL_Network::transport_can_pin( $test_args, $url ) ) {
			$message = __( 'The request was not sent because WordPress selected an HTTP transport that cannot pin the validated IP. Enable the cURL transport or use a loopback endpoint.', 'aouwal-static-site-export' );
			self::record( $id, 'webhook.test', 0, $message );
			return array(
				'ok'      => false,
				'message' => $message,
			);
		}
		if ( $pin ) {
			add_action( 'http_api_curl', $pin, 10, 3 );
		}
		$response = wp_remote_request( $url, $test_args );
		if ( $pin ) {
			remove_action( 'http_api_curl', $pin, 10 );
		}

		if ( is_wp_error( $response ) ) {
			self::record( $id, 'webhook.test', 0, $response->get_error_message() );
			return array(
				'ok'      => false,
				'message' => $response->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$ok   = $code >= 200 && $code < 300;
		self::record( $id, 'webhook.test', $code, $ok ? '' : (string) wp_remote_retrieve_body( $response ) );

		return array(
			'ok'      => $ok,
			'message' => $ok
				? sprintf(
					/* translators: %d: HTTP status code. */
					__( 'Test event accepted with HTTP %d.', 'aouwal-static-site-export' ),
					$code
				)
				: sprintf(
					/* translators: %d: HTTP status code. */
					__( 'Test event failed with HTTP %d.', 'aouwal-static-site-export' ),
					$code
				),
		);
	}

	/**
	 * Sanitize the endpoint option.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$out = array();
		if ( ! is_array( $input ) ) {
			return $out;
		}

		foreach ( $input as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$url = isset( $row['url'] ) ? esc_url_raw( trim( (string) $row['url'] ) ) : '';
			if ( '' === $url ) {
				continue;
			}
			if ( ! self::url_allowed( $url, ! empty( $row['private'] ) ) ) {
				add_settings_error( self::OPTION, 'aouwal_webhook_url', __( 'A webhook URL was refused. Use HTTPS, or a localhost URL, and enable private hosts explicitly.', 'aouwal-static-site-export' ) );
				continue;
			}

			$events = array();
			foreach ( (array) ( isset( $row['events'] ) ? $row['events'] : array() ) as $event ) {
				$event = sanitize_text_field( (string) $event );
				if ( array_key_exists( $event, self::events() ) ) {
					$events[] = $event;
				}
			}

			$secret = isset( $row['secret'] ) ? trim( (string) $row['secret'] ) : '';
			if ( ! empty( $row['secret_clear'] ) ) {
				$secret = '';
			} elseif ( '' !== $secret ) {
				$encrypted = AOUWAL_Network::encrypt( $secret );
				$secret    = is_wp_error( $encrypted ) ? '' : (string) $encrypted;
			} elseif ( ! empty( $row['secret_stored'] ) ) {
				$secret = (string) $row['secret_stored'];
			}

			$headers = array();
			foreach ( array_slice( preg_split( '/\R/', isset( $row['headers'] ) ? (string) $row['headers'] : '' ), 0, 20 ) as $line ) {
				$line = trim( (string) $line );
				if ( '' === $line || false === strpos( $line, ':' ) ) {
					continue;
				}
				list( $name, $value ) = explode( ':', $line, 2 );
				$name                 = trim( $name );
				$value                = trim( $value );
				if ( '' !== $name && '' !== $value && preg_match( '/^[A-Za-z0-9-]+$/', $name ) && ! preg_match( '/[\r\n]/', $value ) ) {
					$headers[] = $name . ': ' . $value;
				}
			}

			$id         = isset( $row['id'] ) && preg_match( '/^[a-f0-9]{20}$/', (string) $row['id'] ) ? (string) $row['id'] : substr( md5( $url . microtime( true ) . wp_rand() ), 0, 20 );
			$out[ $id ] = array(
				'label'   => isset( $row['label'] ) ? sanitize_text_field( (string) $row['label'] ) : '',
				'url'     => $url,
				'method'  => isset( $row['method'] ) && 'PUT' === $row['method'] ? 'PUT' : 'POST',
				'events'  => array_values( array_unique( $events ) ),
				'headers' => implode( "\n", $headers ),
				'secret'  => $secret,
				'enabled' => ! empty( $row['enabled'] ) ? 1 : 0,
				'private' => ! empty( $row['private'] ) ? 1 : 0,
				'timeout' => max( 1, min( 60, isset( $row['timeout'] ) ? absint( $row['timeout'] ) : 10 ) ),
				'retries' => max( 0, min( 5, isset( $row['retries'] ) ? absint( $row['retries'] ) : 2 ) ),
				'last'    => array(),
			);
		}

		return $out;
	}

	/**
	 * Whether a webhook URL passes the outbound safety check.
	 *
	 * @param string $url           URL.
	 * @param bool   $allow_private Private hosts allowed.
	 * @return bool
	 */
	protected static function url_allowed( $url, $allow_private ) {
		return false !== self::url_target( $url, $allow_private );
	}

	/**
	 * Resolve a webhook URL to the validated address that must be pinned.
	 *
	 * @param string $url           URL.
	 * @param bool   $allow_private Private hosts allowed.
	 * @return array{ip:string,host:string,port:int}|false
	 */
	protected static function url_target( $url, $allow_private ) {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return false;
		}
		if ( ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
			return false;
		}
		if ( ! empty( $parts['user'] ) || ! empty( $parts['pass'] ) ) {
			return false;
		}

		$host  = strtolower( trim( $parts['host'], '[]' ) );
		$local = in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true );
		if ( 'http' === strtolower( $parts['scheme'] ) && ! $local ) {
			return false;
		}

		$target = AOUWAL_Network::resolve_target( $url, $local || $allow_private );
		return is_wp_error( $target ) ? false : $target;
	}
}
