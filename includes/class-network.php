<?php
/**
 * Crawl network settings and credential storage.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AOUWAL_Network
 *
 * One place for the network-related settings added in 1.5.0: request timeout,
 * delay between requests, a custom crawl origin, TLS verification and HTTP
 * Basic Auth credentials.
 *
 * Credentials are encrypted at rest with sodium_crypto_secretbox() when the
 * sodium extension is available and with openssl AES-256-GCM otherwise. The
 * key is derived from the site's authentication salts, so a database dump on
 * its own cannot be decrypted without wp-config.php. Passwords are never
 * returned to the settings page: the form only shows whether one is stored.
 */
class AOUWAL_Network {

	/**
	 * Runtime overrides, used by WP-CLI so a flag does not rewrite settings.
	 *
	 * @var array
	 */
	protected static $overrides = array();

	/**
	 * Decrypted passwords for this request, keyed by the stored value.
	 *
	 * @var array
	 */
	protected static $decrypted = array();

	/**
	 * Set runtime overrides.
	 *
	 * @param array $values Key => value. Recognized keys are request_timeout,
	 *                      request_delay, crawl_origin, auth_user, auth_pass.
	 * @return void
	 */
	public static function set_overrides( array $values ) {
		self::$overrides = $values;
	}

	/**
	 * Read a network setting, honoring runtime overrides.
	 *
	 * @param string $key      Setting key.
	 * @param mixed  $fallback Default value.
	 * @return mixed
	 */
	protected static function value( $key, $fallback ) {
		if ( array_key_exists( $key, self::$overrides ) ) {
			return self::$overrides[ $key ];
		}
		return AOUWAL_Settings::get( $key, $fallback );
	}

	/**
	 * Request timeout in seconds.
	 *
	 * The default matches the value that was hard-coded before 1.5.0, so an
	 * untouched install crawls exactly as it did before.
	 *
	 * @return int
	 */
	public static function timeout() {
		return min( 120, max( 1, (int) self::value( 'request_timeout', 60 ) ) );
	}

	/**
	 * Delay between two HTTP requests in milliseconds.
	 *
	 * @return int
	 */
	public static function delay_ms() {
		return min( 3000, max( 0, (int) self::value( 'request_delay', 0 ) ) );
	}

	/**
	 * Seconds to wait from a Retry-After value.
	 *
	 * RFC 9110 allows delta-seconds and an HTTP-date. A date in the past or an
	 * unparsable value returns 0, so the caller keeps its normal backoff.
	 *
	 * @param string $value Raw header value.
	 * @return int
	 */
	public static function retry_after_seconds( $value ) {
		$value = trim( (string) $value );

		if ( '' === $value ) {
			return 0;
		}
		if ( ctype_digit( $value ) ) {
			return max( 0, (int) $value );
		}

		$timestamp = self::retry_after_timestamp( $value );
		if ( false === $timestamp ) {
			return 0;
		}

		return max( 0, $timestamp - time() );
	}

	/**
	 * Whether a header value is a valid Retry-After, including a date in the
	 * past (which still signals a rate limit, just with no wait left).
	 *
	 * @param string $value Raw header value.
	 * @return bool
	 */
	public static function is_retry_after( $value ) {
		$value = trim( (string) $value );

		if ( '' === $value ) {
			return false;
		}

		return ctype_digit( $value ) || false !== self::retry_after_timestamp( $value );
	}

	/**
	 * Parse an HTTP-date Retry-After value.
	 *
	 * PHP's strtotime() accepts fragments such as "-5" and "1.5" as relative
	 * dates, which would turn a junk header into a multi-hour wait. HTTP-dates
	 * always contain a comma (IMF-fixdate, RFC 850) or a four-digit year
	 * (asctime), so require one of those before parsing.
	 *
	 * @param string $value Header value.
	 * @return int|false Timestamp, or false when it is not an HTTP-date.
	 */
	protected static function retry_after_timestamp( $value ) {
		if ( ! preg_match( '/,|\b\d{4}\b/', $value ) ) {
			return false;
		}

		return strtotime( $value );
	}

	/**
	 * Custom crawl origin, or an empty string when the site is crawled at its
	 * own URL.
	 *
	 * @return string
	 */
	public static function origin() {
		return self::sanitize_origin( (string) self::value( 'crawl_origin', '' ) );
	}

	/**
	 * Normalize a crawl origin to scheme://host[:port][/path].
	 *
	 * @param string $value Raw value.
	 * @return string Empty string when the value is not a usable origin.
	 */
	public static function sanitize_origin( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}

		$parts = wp_parse_url( $value );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}

		$scheme = isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return '';
		}

		// An origin with credentials, a query or a fragment is almost always a
		// mistake: credentials belong in the Basic Auth fields, and the other
		// two would be dropped from every crawled URL.
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
			return '';
		}

		$out = $scheme . '://' . strtolower( (string) $parts['host'] );
		if ( ! empty( $parts['port'] ) ) {
			$out .= ':' . (int) $parts['port'];
		}

		$path = isset( $parts['path'] ) ? untrailingslashit( (string) $parts['path'] ) : '';
		if ( '' !== $path && '/' !== $path ) {
			$out .= $path;
		}

		return $out;
	}

	/**
	 * Host of the custom crawl origin, or an empty string.
	 *
	 * @return string
	 */
	public static function origin_host() {
		$host = wp_parse_url( self::origin(), PHP_URL_HOST );
		return $host ? strtolower( (string) $host ) : '';
	}

	/**
	 * TLS verification mode.
	 *
	 * Modes:
	 *
	 * - auto: verify, except for local development hosts (the pre-1.5.0 rule).
	 * - strict: always verify.
	 * - ca: verify against a custom CA bundle.
	 *
	 * @return string
	 */
	public static function tls_mode() {
		$mode = (string) self::value( 'tls_mode', 'auto' );
		return in_array( $mode, array( 'auto', 'strict', 'ca' ), true ) ? $mode : 'auto';
	}

	/**
	 * Absolute path to a custom CA bundle, or an empty string.
	 *
	 * @return string
	 */
	public static function ca_file() {
		if ( 'ca' !== self::tls_mode() ) {
			return '';
		}

		$file = (string) self::value( 'tls_ca_file', '' );
		$file = trim( $file );
		if ( '' === $file || ! is_readable( $file ) ) {
			return '';
		}

		return $file;
	}

	/**
	 * Whether a request to the given host should verify the TLS certificate.
	 *
	 * @param bool $is_local Whether the host is a local development host.
	 * @return bool
	 */
	public static function verify_tls( $is_local ) {
		$mode = self::tls_mode();
		if ( 'strict' === $mode || 'ca' === $mode ) {
			return true;
		}
		return ! $is_local;
	}

	/**
	 * Whether a URL or host is a local development host.
	 *
	 * Accepts a full URL or a bare host name so the crawler and diagnostics
	 * judge local hosts with the same rules: localhost, loopback literals and
	 * the .local, .localhost, .test and .invalid suffixes. TLS verification is
	 * only relaxed for these hosts in the automatic mode.
	 *
	 * @param string $value URL or host name.
	 * @return bool
	 */
	public static function is_local_host( $value ) {
		$value = trim( (string) $value );
		$host  = $value;
		if ( false !== strpos( $value, '://' ) ) {
			$host = (string) wp_parse_url( $value, PHP_URL_HOST );
		} elseif ( false !== strpos( $value, '/' ) ) {
			$host = trim( $value, '/' );
		}

		$host = strtolower( trim( $host, '[]' ) );
		if ( '' === $host ) {
			return false;
		}
		if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) ) {
			return true;
		}
		foreach ( array( '.local', '.localhost', '.test', '.invalid' ) as $suffix ) {
			if ( strlen( $host ) > strlen( $suffix ) && substr( $host, -strlen( $suffix ) ) === $suffix ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Stored username, or an empty string.
	 *
	 * @return string
	 */
	public static function username() {
		$user = (string) self::value( 'auth_user', '' );
		if ( '' === $user && isset( self::$overrides['auth_user'] ) ) {
			$user = (string) self::$overrides['auth_user'];
		}
		return $user;
	}

	/**
	 * Whether a password is stored.
	 *
	 * @return bool
	 */
	public static function has_password() {
		if ( isset( self::$overrides['auth_pass'] ) && '' !== (string) self::$overrides['auth_pass'] ) {
			return true;
		}
		return '' !== (string) self::value( 'auth_pass', '' );
	}

	/**
	 * Whether any credential is configured.
	 *
	 * @return bool
	 */
	public static function has_credentials() {
		return '' !== self::username() || self::has_password();
	}

	/**
	 * Decrypted credentials.
	 *
	 * @return array{user:string,pass:string}
	 */
	public static function credentials() {
		$user = self::username();

		if ( isset( self::$overrides['auth_pass'] ) ) {
			$pass = (string) self::$overrides['auth_pass'];
		} else {
			$pass = self::decrypt( (string) self::value( 'auth_pass', '' ) );
		}

		if ( '' === $user && '' === $pass ) {
			return array(
				'user' => '',
				'pass' => '',
			);
		}

		return array(
			'user' => $user,
			'pass' => $pass,
		);
	}

	/**
	 * Encrypt a secret for storage.
	 *
	 * @param string $plain Plain text.
	 * @return string|WP_Error Base64 payload with an algorithm prefix, empty
	 *                         string for an empty secret, or WP_Error when the
	 *                         server has no usable crypto extension.
	 */
	public static function encrypt( $plain ) {
		$plain = (string) $plain;
		if ( '' === $plain ) {
			return '';
		}

		$key = self::key();

		if ( function_exists( 'sodium_crypto_secretbox' ) && defined( 'SODIUM_CRYPTO_SECRETBOX_NONCEBYTES' ) ) {
			try {
				$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			} catch ( Exception $e ) {
				return new WP_Error( 'aouwal_auth_nonce', __( 'Could not generate a random value to encrypt the password.', 'aouwal-static-site-export' ) );
			}

			return 's1' . base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, $key ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding our own encrypted payload for storage, not obfuscating code.
		}

		if ( function_exists( 'openssl_encrypt' ) ) {
			try {
				$iv = random_bytes( 12 );
			} catch ( Exception $e ) {
				return new WP_Error( 'aouwal_auth_nonce', __( 'Could not generate a random value to encrypt the password.', 'aouwal-static-site-export' ) );
			}

			$tag = '';
			$out = openssl_encrypt( $plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
			if ( false !== $out && '' !== $tag ) {
				return 'o1' . base64_encode( $iv . $tag . $out ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding our own encrypted payload for storage, not obfuscating code.
			}
		}

		return new WP_Error(
			'aouwal_auth_crypto',
			__( 'The password cannot be stored securely because this server has neither the sodium extension nor OpenSSL support.', 'aouwal-static-site-export' )
		);
	}

	/**
	 * Decrypt a stored secret.
	 *
	 * @param string $blob Stored value.
	 * @return string Plain text, or an empty string when it cannot be read.
	 */
	public static function decrypt( $blob ) {
		$blob = (string) $blob;
		if ( '' === $blob ) {
			return '';
		}

		if ( isset( self::$decrypted[ $blob ] ) ) {
			return self::$decrypted[ $blob ];
		}

		$key  = self::key();
		$raw  = base64_decode( substr( $blob, 2 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding our own stored payload, not obfuscated code.
		$pass = '';

		if ( false === $raw ) {
			return '';
		}

		if ( 0 === strpos( $blob, 's1' ) && function_exists( 'sodium_crypto_secretbox_open' ) && defined( 'SODIUM_CRYPTO_SECRETBOX_NONCEBYTES' ) ) {
			$nonce = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$box   = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$plain = sodium_crypto_secretbox_open( $box, $nonce, $key );
			if ( is_string( $plain ) ) {
				$pass = $plain;
			}
		} elseif ( 0 === strpos( $blob, 'o1' ) && function_exists( 'openssl_decrypt' ) ) {
			$iv    = substr( $raw, 0, 12 );
			$tag   = substr( $raw, 12, 16 );
			$ct    = substr( $raw, 28 );
			$plain = openssl_decrypt( $ct, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
			if ( is_string( $plain ) ) {
				$pass = $plain;
			}
		}

		self::$decrypted[ $blob ] = $pass;

		return $pass;
	}

	/**
	 * Resolve a host to one address for a pinned request.
	 *
	 * @param string $url URL.
	 * @return string IP address, or empty when it cannot be resolved.
	 */
	public static function resolve_ip( $url ) {
		$ips = self::resolve_ips( $url );
		return empty( $ips ) ? '' : (string) reset( $ips );
	}

	/**
	 * Resolve a URL host to every address it currently answers with.
	 *
	 * @param string $url URL.
	 * @return string[]
	 */
	public static function resolve_ips( $url ) {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		$host = strtolower( trim( $host, '[]' ) );
		if ( '' === $host ) {
			return array();
		}
		if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) ) {
			return array( '127.0.0.1' );
		}
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return array( $host );
		}

		$ips = array();
		if ( function_exists( 'dns_get_record' ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A failed lookup is handled below.
			$records = @dns_get_record( $host, DNS_A | DNS_AAAA );
			foreach ( (array) $records as $record ) {
				if ( ! empty( $record['ip'] ) ) {
					$ips[] = (string) $record['ip'];
				}
				if ( ! empty( $record['ipv6'] ) ) {
					$ips[] = (string) $record['ipv6'];
				}
			}
		}
		if ( empty( $ips ) && function_exists( 'gethostbynamel' ) ) {
			$ips = (array) gethostbynamel( $host );
		}

		return array_values( array_unique( array_filter( $ips ) ) );
	}

	/**
	 * Whether an address may be used for an outbound request.
	 *
	 * Loopback is allowed because the callers already accept localhost URLs.
	 * Link-local and metadata addresses are never allowed. Private ranges are
	 * allowed only when the caller explicitly opted in.
	 *
	 * @param string $ip            Address.
	 * @param bool   $allow_private Private ranges allowed.
	 * @return bool
	 */
	public static function is_allowed_ip( $ip, $allow_private = false ) {
		$ip = self::normalize_ip( $ip );
		if ( '' === $ip ) {
			return false;
		}

		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return false;
		}

		if ( self::is_metadata_ip( $ip ) ) {
			return false;
		}

		if ( self::is_loopback_ip( $ip ) ) {
			return true;
		}

		if ( $allow_private ) {
			// Private ranges are allowed, but the reserved ranges (0.0.0.0/8,
			// 240.0.0.0/4 and the documentation blocks) still are not.
			return false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_RES_RANGE );
		}

		return false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	/**
	 * Rewrite an IPv4-mapped IPv6 address to dotted decimal.
	 *
	 * ::ffff:169.254.169.254 and ::ffff:a9fe:a9fe are the same address. Only
	 * the dotted form used to be recognised, so the compressed hexadecimal
	 * form slipped past the metadata check when private hosts were allowed.
	 *
	 * @param string $ip Address.
	 * @return string Normalised address, or an empty string when invalid.
	 */
	protected static function normalize_ip( $ip ) {
		$ip = trim( (string) $ip, '[]' );
		if ( '' === $ip || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return '';
		}

		$packed = inet_pton( $ip );
		if ( false === $packed ) {
			return '';
		}

		if ( 16 === strlen( $packed ) && "\0\0\0\0\0\0\0\0\0\0\xff\xff" === substr( $packed, 0, 12 ) ) {
			$ipv4 = inet_ntop( substr( $packed, 12, 4 ) );
			if ( false !== $ipv4 ) {
				return $ipv4;
			}
		}

		return $ip;
	}

	/**
	 * Whether an address is a loopback address.
	 *
	 * @param string $ip Address.
	 * @return bool
	 */
	protected static function is_loopback_ip( $ip ) {
		if ( '::1' === $ip ) {
			return true;
		}
		return 0 === strpos( $ip, '127.' );
	}

	/**
	 * Whether an address belongs to a link-local or instance metadata range.
	 *
	 * The AWS, Google, Azure, Oracle and OpenStack endpoints use
	 * 169.254.169.254, the ECS task endpoint uses 169.254.170.2, Alibaba Cloud
	 * documents 100.100.100.200, and AWS IPv6 uses fd00:ec2::254. None of
	 * these may be reached even when private ranges are allowed.
	 *
	 * @param string $ip Normalised address.
	 * @return bool
	 */
	protected static function is_metadata_ip( $ip ) {
		if ( false !== strpos( $ip, ':' ) ) {
			if ( preg_match( '/^fe[89ab][0-9a-f]:/i', $ip ) ) {
				return true;
			}

			$packed = inet_pton( $ip );
			$aws    = inet_pton( 'fd00:ec2::254' );
			return false !== $packed && false !== $aws && $packed === $aws;
		}

		if ( '100.100.100.200' === $ip ) {
			return true;
		}

		return 0 === strpos( $ip, '169.254.' );
	}

	/**
	 * The HTTP transport WordPress will use for a request.
	 *
	 * The IP pin is applied through the http_api_curl hook, which only runs on
	 * the cURL transport. Another plugin can reorder or disable transports, so
	 * the request must check the actual selection before sending.
	 *
	 * @param array  $args Request arguments.
	 * @param string $url  URL.
	 * @return string Transport class name, or an empty string.
	 */
	public static function selected_transport( array $args, $url ) {
		if ( class_exists( 'WP_Http' ) && method_exists( 'WP_Http', '_get_first_available_transport' ) ) {
			try {
				$method = new ReflectionMethod( 'WP_Http', '_get_first_available_transport' );
				$method->setAccessible( true );
				$transport = $method->invoke( new WP_Http(), $args, $url );
				if ( is_string( $transport ) ) {
					return $transport;
				}
			} catch ( ReflectionException $e ) {
				$transport = null;
			}
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter, used only to read the transport order.
		$transports = apply_filters( 'http_api_transports', array( 'curl', 'streams' ), $args, $url );
		foreach ( (array) $transports as $transport ) {
			$class = 'WP_Http_' . ucfirst( (string) $transport );
			if ( ! class_exists( $class ) ) {
				continue;
			}
			$object = new $class();
			if ( method_exists( $object, 'test' ) && $object->test( $args ) ) {
				return $class;
			}
		}

		return '';
	}

	/**
	 * Whether the selected transport can pin the validated address.
	 *
	 * @param array  $args Request arguments.
	 * @param string $url  URL.
	 * @return bool
	 */
	public static function transport_can_pin( array $args, $url ) {
		return 'WP_Http_Curl' === self::selected_transport( $args, $url );
	}

	/**
	 * Resolve and validate one address for an outbound request.
	 *
	 * The returned target is what the connection must use: callers pass it to
	 * pin_curl() so the validated address is the one pinned, instead of
	 * resolving the host a second time.
	 *
	 * @param string $url           URL.
	 * @param bool   $allow_private Private ranges allowed.
	 * @return array{ip:string,host:string,port:int}|WP_Error
	 */
	public static function resolve_target( $url, $allow_private = false ) {
		$host = strtolower( trim( (string) wp_parse_url( $url, PHP_URL_HOST ), '[]' ) );
		if ( '' === $host ) {
			return new WP_Error( 'aouwal_target_host', __( 'The URL has no host.', 'aouwal-static-site-export' ) );
		}

		$ips = self::resolve_ips( $url );
		if ( empty( $ips ) ) {
			return new WP_Error( 'aouwal_target_resolve', __( 'The host could not be resolved.', 'aouwal-static-site-export' ) );
		}

		$port = (int) wp_parse_url( $url, PHP_URL_PORT );
		if ( $port <= 0 ) {
			$port = 'https' === strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) ) ? 443 : 80;
		}

		foreach ( $ips as $ip ) {
			if ( self::is_allowed_ip( $ip, $allow_private ) ) {
				return array(
					'ip'   => (string) $ip,
					'host' => $host,
					'port' => $port,
				);
			}
		}

		return new WP_Error(
			'aouwal_pin_blocked',
			__( 'The endpoint resolved to an address that is not allowed. The request was not sent.', 'aouwal-static-site-export' )
		);
	}

	/**
	 * Validate an administrator-configured outbound URL and resolve its target.
	 *
	 * Shared by the REST deployment target and webhooks so both apply the same
	 * rules: HTTP or HTTPS only, no embedded credentials, HTTPS outside
	 * loopback, and the resolved address must pass is_allowed_ip(). Loopback
	 * hosts are allowed and private ranges only when the caller opted in.
	 *
	 * @param string        $url           URL.
	 * @param bool|callable $allow_private Private ranges allowed, or a callback
	 *                                     returning that flag. A callback is only
	 *                                     invoked for valid non-loopback URLs, so
	 *                                     callers can read a setting lazily.
	 * @return array{ip:string,host:string,port:int}|false
	 */
	public static function outbound_target( $url, $allow_private = false ) {
		$parts = wp_parse_url( (string) $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return false;
		}

		$scheme = strtolower( (string) $parts['scheme'] );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return false;
		}
		if ( ! empty( $parts['user'] ) || ! empty( $parts['pass'] ) ) {
			return false;
		}

		$host  = strtolower( trim( (string) $parts['host'], '[]' ) );
		$local = in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true );
		if ( 'http' === $scheme && ! $local ) {
			return false;
		}

		$private = (bool) $local;
		if ( ! $private ) {
			$private = is_callable( $allow_private ) ? (bool) call_user_func( $allow_private ) : (bool) $allow_private;
		}

		$target = self::resolve_target( $url, $private );
		return is_wp_error( $target ) ? false : $target;
	}

	/**
	 * Whether an administrator-configured outbound URL passes the safety check.
	 *
	 * @param string        $url           URL.
	 * @param bool|callable $allow_private Private ranges allowed, or a callback.
	 * @return bool
	 */
	public static function outbound_url_allowed( $url, $allow_private = false ) {
		return false !== self::outbound_target( $url, $allow_private );
	}

	/**
	 * Whether a resolved target is a loopback address.
	 *
	 * @param array $target Target from resolve_target().
	 * @return bool
	 */
	public static function is_loopback_target( array $target ) {
		return isset( $target['ip'] ) && self::is_loopback_ip( (string) $target['ip'] );
	}

	/**
	 * Pin a cURL request to an address validated at pin time.
	 *
	 * The WordPress HTTP API does not expose a resolver, so this uses the
	 * http_api_curl hook to set CURLOPT_RESOLVE. TLS still verifies the original
	 * hostname and SNI, but the connection cannot be redirected to another
	 * address by a second DNS answer. The streams transport has no equivalent;
	 * callers must refuse a request that cannot be pinned.
	 *
	 * Pass a target from resolve_target() to pin the exact address that was
	 * validated, so the check and the connection cannot see different DNS
	 * answers.
	 *
	 * @param string     $url           URL.
	 * @param bool       $allow_private Private ranges allowed.
	 * @param array|null $target        Validated target, or null to resolve now.
	 * @return callable|WP_Error|null Hook callback, an error when the address is
	 *                                refused, or null when pinning is not possible.
	 */
	public static function pin_curl( $url, $allow_private = false, $target = null ) {
		if ( ! defined( 'CURLOPT_RESOLVE' ) || ! function_exists( 'curl_setopt' ) ) {
			return null;
		}

		if ( ! is_array( $target ) || empty( $target['ip'] ) ) {
			$target = self::resolve_target( $url, $allow_private );
			if ( is_wp_error( $target ) ) {
				return $target;
			}
		}

		$host = (string) $target['host'];
		$ip   = (string) $target['ip'];
		$port = (int) $target['port'];
		if ( '' === $host || '' === $ip || $port <= 0 ) {
			return null;
		}

		$resolve = $host . ':' . $port . ':' . ( false !== strpos( $ip, ':' ) ? '[' . $ip . ']' : $ip );

		return static function ( $handle, $args, $request_url ) use ( $host, $resolve ) {
			if ( strtolower( (string) wp_parse_url( $request_url, PHP_URL_HOST ) ) !== $host ) {
				return;
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Pin the validated IP on the handle WordPress created for its own HTTP API request; TLS still verifies the hostname.
			curl_setopt( $handle, CURLOPT_RESOLVE, array( $resolve ) );
		};
	}

	/**
	 * Encryption key derived from the site salts.
	 *
	 * @return string 32 raw bytes.
	 */
	protected static function key() {
		$salt  = defined( 'AUTH_KEY' ) ? (string) AUTH_KEY : '';
		$salt .= defined( 'SECURE_AUTH_KEY' ) ? (string) SECURE_AUTH_KEY : '';
		if ( '' === $salt ) {
			$salt = wp_salt( 'auth' );
		}

		return hash( 'sha256', 'aouwal-static-site-export|' . $salt, true );
	}
}
