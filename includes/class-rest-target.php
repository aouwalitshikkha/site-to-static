<?php
/**
 * Generic REST deployment target.
 *
 * Sends a JSON manifest, the finished ZIP or a custom JSON body to an HTTP
 * endpoint owned by the site. It is off by default.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AOUWAL_REST_Target
 */
class AOUWAL_REST_Target {

	/**
	 * One setting.
	 *
	 * @param string $key      Key.
	 * @param mixed  $fallback Default.
	 * @return mixed
	 */
	protected static function setting( $key, $fallback = '' ) {
		return AOUWAL_Deploy::get( 'rest_' . $key, $fallback );
	}

	/**
	 * Whether the target is ready.
	 *
	 * @return bool
	 */
	public static function configured() {
		if ( ! self::setting( 'enabled', 0 ) ) {
			return false;
		}

		$url = (string) self::setting( 'url', '' );
		if ( '' === $url || ! self::url_allowed( $url ) ) {
			return false;
		}

		$auth = (string) self::setting( 'auth', 'none' );
		if ( 'bearer' === $auth || 'custom' === $auth ) {
			return '' !== self::secret( 'token' );
		}
		if ( 'basic' === $auth ) {
			return '' !== (string) self::setting( 'user', '' ) && '' !== self::secret( 'pass' );
		}

		return true;
	}

	/**
	 * Summary for the Deploy card.
	 *
	 * @return string
	 */
	public static function summary() {
		$url = (string) self::setting( 'url', '' );
		return '' === $url ? '' : $url . ' (' . (string) self::setting( 'payload', 'manifest' ) . ')';
	}

	/**
	 * Send a test payload.
	 *
	 * @return array|WP_Error
	 */
	public static function test() {
		if ( ! self::configured() ) {
			return new WP_Error( 'aouwal_rest_config', __( 'The endpoint URL is missing, the URL is not allowed, or the credentials are incomplete.', 'aouwal-static-site-export' ) );
		}

		$payload = wp_json_encode(
			array(
				'test'      => true,
				'event'     => 'aouwal.rest.test',
				'site_url'  => home_url( '/' ),
				'timestamp' => gmdate( 'c' ),
			)
		);

		$response = self::send( $payload, 'application/json' );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( ! self::is_success( $code ) ) {
			return new WP_Error( 'aouwal_rest_status', self::failure_message( $response ) );
		}

		return array(
			'message' => sprintf(
				/* translators: %d: HTTP status code. */
				__( 'Test request accepted with HTTP %d.', 'aouwal-static-site-export' ),
				$code
			),
		);
	}

	/**
	 * Deploy a finished export.
	 *
	 * @param string $job_id Job ID.
	 * @return array
	 */
	public static function deploy( $job_id ) {
		$exporter = new AOUWAL_Exporter();
		$job      = $exporter->get_job( $job_id );
		if ( ! $job || empty( $job['output_dir'] ) ) {
			return self::result( false, __( 'Export job not found.', 'aouwal-static-site-export' ) );
		}
		if ( AOUWAL_Exporter::PHASE_DONE !== $job['phase'] ) {
			return self::result( false, __( 'Only a finished export can be deployed.', 'aouwal-static-site-export' ) );
		}
		if ( ! self::configured() ) {
			return self::result( false, __( 'Generic REST is not configured. Add an allowed endpoint URL and credentials.', 'aouwal-static-site-export' ) );
		}

		$mode  = (string) self::setting( 'payload', 'manifest' );
		$files = 0;
		$body  = '';
		$type  = 'application/json';

		if ( 'zip' === $mode ) {
			$zip_path = isset( $job['zip_path'] ) ? (string) $job['zip_path'] : '';
			if ( '' === $zip_path || ! is_readable( $zip_path ) ) {
				return self::result( false, __( 'The export ZIP is missing. Run the export again.', 'aouwal-static-site-export' ) );
			}

			$max  = max( 1, (int) self::setting( 'zip_max_mb', 25 ) ) * MB_IN_BYTES;
			$size = (int) filesize( $zip_path );
			if ( $size > $max ) {
				return self::result(
					false,
					sprintf(
						/* translators: 1: ZIP size, 2: configured limit. */
						__( 'The ZIP is %1$s, larger than the %2$s upload limit for this target.', 'aouwal-static-site-export' ),
						size_format( $size ),
						size_format( $max )
					)
				);
			}

			$available = self::memory_available();
			if ( $available > 0 && ( $size * 2 + MB_IN_BYTES ) > ( $available * 0.8 ) ) {
				return self::result(
					false,
					sprintf(
						/* translators: 1: ZIP size, 2: available PHP memory. */
						__( 'The ZIP is %1$s, but this server has only %2$s of PHP memory free. A multipart upload needs the archive plus the request body in memory. Raise the memory limit or use the JSON manifest payload.', 'aouwal-static-site-export' ),
						size_format( $size ),
						size_format( $available )
					)
				);
			}

			$content = file_get_contents( $zip_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading the local finished ZIP for a multipart upload.
			if ( false === $content ) {
				return self::result( false, __( 'The export ZIP could not be read.', 'aouwal-static-site-export' ) );
			}

			$boundary = wp_generate_password( 24, false, false );
			$body     = "--{$boundary}\r\nContent-Disposition: form-data; name=\"file\"; filename=\"export.zip\"\r\nContent-Type: application/zip\r\n\r\n{$content}\r\n--{$boundary}--\r\n";
			$type     = 'multipart/form-data; boundary=' . $boundary;
		} else {
			$manifest = self::manifest_json( (string) $job['output_dir'] );
			if ( is_wp_error( $manifest ) ) {
				return self::result( false, $manifest->get_error_message() );
			}
			$files = (int) $manifest['count'];

			if ( 'custom' === $mode ) {
				$body = self::custom_body( $job_id, $manifest['json'], $exporter );
			} else {
				$body = '{"job_id":' . wp_json_encode( $job_id )
					. ',"site_url":' . wp_json_encode( home_url( '/' ) )
					. ',"generated":' . wp_json_encode( gmdate( 'c' ) )
					. ',"files":' . $manifest['json'] . '}';
			}
		}

		$response = self::send( $body, $type );
		if ( is_wp_error( $response ) ) {
			return self::result( false, $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( ! self::is_success( $code ) ) {
			return self::result( false, self::failure_message( $response ), $code );
		}

		$result = self::result(
			true,
			sprintf(
				/* translators: 1: HTTP status code, 2: number of files. */
				__( 'Endpoint accepted the deployment with HTTP %1$d (%2$d files).', 'aouwal-static-site-export' ),
				$code,
				$files
			),
			$code
		);

		$result['files'] = $files;
		$result['url']   = (string) self::setting( 'url', '' );

		return $result;
	}

	/**
	 * Send one request with bounded retries.
	 *
	 * @param string $body         Request body.
	 * @param string $content_type Content type.
	 * @return array|WP_Error
	 */
	protected static function send( $body, $content_type ) {
		$url     = (string) self::setting( 'url', '' );
		$private = (bool) self::setting( 'private', 0 );
		$target  = self::url_target( $url );
		if ( false === $target ) {
			return new WP_Error( 'aouwal_rest_safety', __( 'The endpoint failed the outbound URL safety check.', 'aouwal-static-site-export' ) );
		}
		$method  = 'PUT' === self::setting( 'method', 'POST' ) ? 'PUT' : 'POST';
		$timeout = max( 1, min( 300, (int) self::setting( 'timeout', 60 ) ) );
		$tries   = max( 0, min( 5, (int) self::setting( 'retries', 2 ) ) );
		$headers = self::headers();

		if ( '' !== $content_type ) {
			$headers['Content-Type'] = $content_type;
		}

		$args = array(
			'method'      => $method,
			'timeout'     => $timeout,
			'redirection' => 0,
			'headers'     => $headers,
			'body'        => $body,
		);

		if ( ! AOUWAL_Network::is_loopback_target( $target ) && ! AOUWAL_Network::transport_can_pin( $args, $url ) ) {
			return new WP_Error(
				'aouwal_rest_pin_transport',
				__( 'The request was not sent because WordPress selected an HTTP transport that cannot pin the validated IP. Enable the cURL transport or use a loopback endpoint.', 'aouwal-static-site-export' )
			);
		}

		$response = null;
		for ( $attempt = 0; $attempt <= $tries; $attempt++ ) {
			$pin = AOUWAL_Network::pin_curl( $url, $private, $target );
			if ( is_wp_error( $pin ) ) {
				return $pin;
			}
			if ( null === $pin && ! AOUWAL_Network::is_loopback_target( $target ) ) {
				return new WP_Error(
					'aouwal_rest_pin',
					__( 'The endpoint cannot be pinned to its validated IP because the cURL extension is unavailable. The request was not sent.', 'aouwal-static-site-export' )
				);
			}
			if ( $pin ) {
				add_action( 'http_api_curl', $pin, 10, 3 );
			}
			$response = wp_remote_request( $url, $args );
			if ( $pin ) {
				remove_action( 'http_api_curl', $pin, 10 );
			}
			if ( is_wp_error( $response ) ) {
				if ( $attempt < $tries ) {
					self::pause( $attempt );
					continue;
				}
				return $response;
			}

			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( in_array( $code, array( 408, 425, 429 ), true ) || $code >= 500 ) {
				if ( $attempt < $tries ) {
					self::pause( $attempt );
					continue;
				}
			}

			return $response;
		}

		return $response;
	}

	/**
	 * Backoff between retries.
	 *
	 * @param int $attempt Attempt index.
	 * @return void
	 */
	protected static function pause( $attempt ) {
		$ms = 500 * (int) pow( 2, max( 0, (int) $attempt ) );
		if ( function_exists( 'usleep' ) ) {
			usleep( $ms * 1000 );
		}
	}

	/**
	 * Request headers, including the configured auth.
	 *
	 * @return array
	 */
	protected static function headers() {
		$headers = array();
		$raw     = (string) self::setting( 'headers', '' );

		foreach ( preg_split( '/\R/', $raw ) as $line ) {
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

		$auth = (string) self::setting( 'auth', 'none' );
		if ( 'bearer' === $auth ) {
			$headers['Authorization'] = 'Bearer ' . self::secret( 'token' );
		} elseif ( 'basic' === $auth ) {
			$headers['Authorization'] = 'Basic ' . base64_encode( (string) self::setting( 'user', '' ) . ':' . self::secret( 'pass' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic Auth requires base64.
		} elseif ( 'custom' === $auth ) {
			$headers['Authorization'] = self::secret( 'token' );
		}

		return $headers;
	}

	/**
	 * Decrypted secret.
	 *
	 * @param string $key Key suffix.
	 * @return string
	 */
	protected static function secret( $key ) {
		$stored = (string) self::setting( $key, '' );
		return '' === $stored ? '' : (string) AOUWAL_Network::decrypt( $stored );
	}

	/**
	 * Whether a status is a configured success.
	 *
	 * @param int $code Status.
	 * @return bool
	 */
	protected static function is_success( $code ) {
		$raw  = (string) self::setting( 'success', '200,201,202,204' );
		$list = array_filter( array_map( 'absint', explode( ',', $raw ) ) );
		return in_array( (int) $code, $list, true );
	}

	/**
	 * Failure text with a capped response excerpt.
	 *
	 * @param array $response Response.
	 * @return string
	 */
	protected static function failure_message( $response ) {
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = trim( wp_strip_all_tags( (string) wp_remote_retrieve_body( $response ) ) );
		$body = '' === $body ? '' : ' ' . substr( $body, 0, 300 );

		return sprintf(
			/* translators: %d: HTTP status code. */
			__( 'The endpoint returned HTTP %d.', 'aouwal-static-site-export' ),
			$code
		) . $body;
	}

	/**
	 * Deployment result row.
	 *
	 * @param bool   $ok      Success.
	 * @param string $message Message.
	 * @param int    $code    HTTP status.
	 * @return array
	 */
	protected static function result( $ok, $message, $code = 0 ) {
		return array(
			'target'  => 'rest',
			'ok'      => (bool) $ok,
			'message' => (string) $message,
			'status'  => (int) $code,
		);
	}

	/**
	 * PHP memory currently free, or 0 when the limit is unlimited.
	 *
	 * @return int Bytes.
	 */
	protected static function memory_available() {
		$limit = (string) ini_get( 'memory_limit' );
		if ( '' === $limit || '-1' === $limit || ! function_exists( 'wp_convert_hr_to_bytes' ) ) {
			return 0;
		}
		$bytes = (int) wp_convert_hr_to_bytes( $limit );
		if ( $bytes <= 0 ) {
			return 0;
		}
		return max( 0, $bytes - memory_get_usage( true ) );
	}

	/**
	 * JSON array of files for the REST manifest.
	 *
	 * Entries are encoded while the tree is walked and appended to one string,
	 * so the complete file array is never held in memory.
	 *
	 * @param string $root Directory.
	 * @return array{json:string,count:int}|WP_Error
	 */
	protected static function manifest_json( $root ) {
		$root       = untrailingslashit( $root );
		$limit      = max( 1, min( 200, (int) self::setting( 'manifest_max_mb', 50 ) ) ) * MB_IN_BYTES;
		$json       = '[';
		$json_bytes = 2;
		$count      = 0;
		$available  = self::memory_available();
		$start      = memory_get_usage( true );

		if ( ! is_dir( $root ) ) {
			return array(
				'json'  => '[]',
				'count' => 0,
			);
		}

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS )
		);

		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() ) {
				continue;
			}
			$path  = wp_normalize_path( $file->getPathname() );
			$rel   = ltrim( substr( $path, strlen( $root ) ), '/' );
			$type  = wp_check_filetype( $rel );
			$type  = isset( $type['type'] ) && $type['type'] ? (string) $type['type'] : 'application/octet-stream';
			$entry = wp_json_encode(
				array(
					'path'   => $rel,
					'size'   => (int) $file->getSize(),
					'sha256' => (string) hash_file( 'sha256', $path ),
					'type'   => $type,
				)
			);

			if ( false === $entry ) {
				return new WP_Error( 'aouwal_rest_manifest_encode', __( 'The JSON manifest could not be encoded.', 'aouwal-static-site-export' ) );
			}

			$json .= ( $count > 0 ? ',' : '' ) . $entry;
			++$count;

			// Track the encoded body only. There is no parallel PHP array; the
			// previous version held one array plus two encoded copies.
			$json_bytes = strlen( $json ) + 2;

			if ( $json_bytes > $limit ) {
				return new WP_Error(
					'aouwal_rest_manifest_size',
					sprintf(
						/* translators: %s: manifest size limit in megabytes. */
						__( 'The JSON manifest would exceed the %s MB manifest limit. Raise the manifest limit or use the ZIP payload.', 'aouwal-static-site-export' ),
						number_format_i18n( (int) self::setting( 'manifest_max_mb', 50 ) )
					)
				);
			}

			// Check the projected peak every 500 entries instead of waiting for
			// the body and the request copy to exhaust the request.
			if ( 0 === $count % 500 ) {
				$memory_error = self::manifest_memory_error( $json_bytes, $available, $start );
				if ( is_wp_error( $memory_error ) ) {
					return $memory_error;
				}
			}
		}

		$json      .= ']';
		$json_bytes = strlen( $json );

		$memory_error = self::manifest_memory_error( $json_bytes, $available, $start );
		if ( is_wp_error( $memory_error ) ) {
			return $memory_error;
		}

		return array(
			'json'  => $json,
			'count' => $count,
		);
	}

	/**
	 * Error when the manifest would not fit in the request memory.
	 *
	 * The body string is the manifest; WordPress and cURL then hold a copy of
	 * it for the request. The projection counts both copies. There is no
	 * parallel PHP array unless the custom body template forces one.
	 *
	 * @param int $json_bytes  Encoded JSON size.
	 * @param int $available   Free PHP memory, or 0 when unlimited.
	 * @param int $start       Memory usage when the scan started.
	 * @return true|WP_Error
	 */
	protected static function manifest_memory_error( $json_bytes, $available = 0, $start = 0 ) {
		if ( $available <= 0 ) {
			$available = self::memory_available();
		}
		if ( $available <= 0 ) {
			// PHP reports -1 for an unlimited memory_limit, but the container or
			// host still has a ceiling. Treat the fallback as a limit and
			// subtract what the request already holds, otherwise a site that
			// already used hundreds of megabytes would receive a fresh 256 MB
			// allowance on top of that usage.
			$budget = (int) apply_filters( 'aouwal_manifest_unlimited_memory_budget', 256 * MB_IN_BYTES );
			if ( $budget <= 0 ) {
				return true;
			}
			$available = max( 0, $budget - memory_get_usage( true ) );
		}

		$projected = (int) $json_bytes * 2;
		if ( $start > 0 ) {
			// Real growth catches allocator overhead the estimate cannot see.
			$projected = max( $projected, max( 0, memory_get_usage( true ) - (int) $start ) + (int) $json_bytes );
		}

		if ( $available > 0 && $projected <= ( $available * 0.8 ) ) {
			return true;
		}

		return new WP_Error(
			'aouwal_rest_manifest_memory',
			sprintf(
				/* translators: 1: estimated memory, 2: available PHP memory. */
				__( 'The JSON manifest would need about %1$s of PHP memory, but only %2$s is free. Raise the memory limit, lower the manifest limit or use the ZIP payload.', 'aouwal-static-site-export' ),
				size_format( $projected ),
				size_format( $available )
			)
		);
	}

	/**
	 * Custom JSON body with placeholders.
	 *
	 * @param string          $job_id   Job ID.
	 * @param string          $files    JSON array of files.
	 * @param AOUWAL_Exporter $exporter Exporter.
	 * @return string
	 */
	protected static function custom_body( $job_id, $files, $exporter ) {
		$job      = $exporter->get_job( $job_id );
		$template = (string) self::setting( 'body', '{"job_id":"{job_id}","site_url":"{site_url}","files":{files}}' );
		if ( '' === trim( $template ) ) {
			$template = '{"job_id":"{job_id}","site_url":"{site_url}","files":{files}}';
		}

		return str_replace(
			array( '{job_id}', '{files}', '{zip_url}', '{site_url}', '{zip_path}' ),
			array(
				$job_id,
				(string) $files,
				$exporter->get_download_url( $job_id ),
				home_url( '/' ),
				isset( $job['zip_path'] ) ? (string) $job['zip_path'] : '',
			),
			$template
		);
	}

	/**
	 * Whether the endpoint is allowed.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function url_allowed( $url ) {
		return false !== self::url_target( $url );
	}

	/**
	 * Resolve the endpoint to the validated address that must be pinned.
	 *
	 * @param string $url URL.
	 * @return array{ip:string,host:string,port:int}|false
	 */
	protected static function url_target( $url ) {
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

		$target = AOUWAL_Network::resolve_target( $url, $local || (bool) self::setting( 'private', 0 ) );
		return is_wp_error( $target ) ? false : $target;
	}

	/**
	 * Sanitize the target settings.
	 *
	 * @param array $input  Raw input.
	 * @param array $stored Stored settings.
	 * @param array $d      Defaults.
	 * @param array $out    Collected settings.
	 * @return array
	 */
	public static function sanitize( array $input, array $stored, array $d, array $out ) {
		$out['rest_enabled'] = ! empty( $input['rest_enabled'] ) ? 1 : 0;

		$url = isset( $input['rest_url'] ) ? esc_url_raw( trim( (string) $input['rest_url'] ) ) : '';
		if ( '' !== $url && ! self::url_allowed( $url ) ) {
			add_settings_error(
				'aouwal_deploy',
				'aouwal_rest_url',
				__( 'The Generic REST endpoint was not saved. Use HTTPS, or a localhost URL, and do not put credentials in the URL.', 'aouwal-static-site-export' )
			);
			$url = (string) ( isset( $stored['rest_url'] ) ? $stored['rest_url'] : '' );
		}
		$out['rest_url'] = $url;

		$out['rest_method'] = 'PUT' === ( isset( $input['rest_method'] ) ? $input['rest_method'] : '' ) ? 'PUT' : 'POST';

		$auth             = isset( $input['rest_auth'] ) ? sanitize_key( (string) $input['rest_auth'] ) : 'none';
		$out['rest_auth'] = in_array( $auth, array( 'none', 'bearer', 'basic', 'custom' ), true ) ? $auth : 'none';

		$out['rest_user'] = isset( $input['rest_user'] ) ? sanitize_text_field( (string) $input['rest_user'] ) : '';

		foreach ( array( 'token', 'pass' ) as $key ) {
			$clear = ! empty( $input[ 'rest_' . $key . '_clear' ] );
			$value = isset( $input[ 'rest_' . $key ] ) ? trim( (string) $input[ 'rest_' . $key ] ) : '';
			if ( $clear ) {
				$out[ 'rest_' . $key ] = '';
			} elseif ( '' === $value ) {
				$out[ 'rest_' . $key ] = isset( $stored[ 'rest_' . $key ] ) ? (string) $stored[ 'rest_' . $key ] : '';
			} elseif ( preg_match( '/[\r\n]/', $value ) ) {
				$out[ 'rest_' . $key ] = isset( $stored[ 'rest_' . $key ] ) ? (string) $stored[ 'rest_' . $key ] : '';
			} else {
				$encrypted             = AOUWAL_Network::encrypt( $value );
				$out[ 'rest_' . $key ] = is_wp_error( $encrypted ) ? ( isset( $stored[ 'rest_' . $key ] ) ? (string) $stored[ 'rest_' . $key ] : '' ) : (string) $encrypted;
			}
		}

		$headers = array();
		$raw     = isset( $input['rest_headers'] ) ? (string) $input['rest_headers'] : '';
		foreach ( array_slice( preg_split( '/\R/', $raw ), 0, 20 ) as $line ) {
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
		$out['rest_headers'] = implode( "\n", $headers );

		$payload             = isset( $input['rest_payload'] ) ? sanitize_key( (string) $input['rest_payload'] ) : 'manifest';
		$out['rest_payload'] = in_array( $payload, array( 'manifest', 'zip', 'custom' ), true ) ? $payload : 'manifest';

		$body = isset( $input['rest_body'] ) ? trim( (string) $input['rest_body'] ) : '';
		if ( strlen( $body ) > 20000 ) {
			$body = substr( $body, 0, 20000 );
		}
		if ( preg_match_all( '/\{([a-z_]+)\}/', $body, $matches ) ) {
			$allowed = array( 'job_id', 'files', 'zip_url', 'site_url', 'zip_path' );
			foreach ( $matches[1] as $placeholder ) {
				if ( ! in_array( $placeholder, $allowed, true ) ) {
					add_settings_error( 'aouwal_deploy', 'aouwal_rest_body', __( 'The custom JSON body contains an unknown placeholder and was not saved.', 'aouwal-static-site-export' ) );
					$body = isset( $stored['rest_body'] ) ? (string) $stored['rest_body'] : '';
					break;
				}
			}
		}
		$out['rest_body'] = $body;

		$success = isset( $input['rest_success'] ) ? (string) $input['rest_success'] : '200,201,202,204';
		$codes   = array();
		foreach ( explode( ',', $success ) as $code ) {
			$code = absint( trim( $code ) );
			if ( $code >= 200 && $code <= 299 ) {
				$codes[] = $code;
			}
		}
		$out['rest_success'] = empty( $codes ) ? '200,201,202,204' : implode( ',', array_unique( $codes ) );

		$out['rest_timeout']         = max( 1, min( 300, isset( $input['rest_timeout'] ) ? absint( $input['rest_timeout'] ) : 60 ) );
		$out['rest_retries']         = max( 0, min( 5, isset( $input['rest_retries'] ) ? absint( $input['rest_retries'] ) : 2 ) );
		$out['rest_private']         = ! empty( $input['rest_private'] ) ? 1 : 0;
		$out['rest_zip_max_mb']      = max( 1, min( 100, isset( $input['rest_zip_max_mb'] ) ? absint( $input['rest_zip_max_mb'] ) : 25 ) );
		$out['rest_manifest_max_mb'] = max( 1, min( 200, isset( $input['rest_manifest_max_mb'] ) ? absint( $input['rest_manifest_max_mb'] ) : 50 ) );

		return $out;
	}
}
