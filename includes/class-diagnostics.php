<?php
/**
 * Pre-flight compatibility checks and Site Health integration.
 *
 * Read-only checks that run before a first export, so a blocked loopback or a
 * missing PHP extension is reported with a fix hint instead of a failed crawl.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AOUWAL_Diagnostics
 */
class AOUWAL_Diagnostics {

	/**
	 * Transient prefix for the stored result of one run.
	 */
	const TRANSIENT_PREFIX = 'aouwal_diagnostics_';

	/**
	 * How long a stored result stays fresh, in seconds.
	 */
	const CACHE_SECONDS = 300;

	/**
	 * Register the Site Health test.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'site_status_tests', array( __CLASS__, 'site_status_tests' ) );
	}

	/**
	 * Add the compatibility test to Site Health.
	 *
	 * @param array $tests Existing tests.
	 * @return array
	 */
	public static function site_status_tests( $tests ) {
		$tests['direct']['aouwal_export_compatibility'] = array(
			'label' => __( 'Static export compatibility', 'aouwal-static-site-export' ),
			'test'  => array( __CLASS__, 'site_health_test' ),
		);

		return $tests;
	}

	/**
	 * Run every check.
	 *
	 * Read-only: no option, table or file is written.
	 *
	 * @return array[] Check rows.
	 */
	public static function run() {
		$checks   = array();
		$checks[] = self::check_loopback();
		$checks[] = self::check_permalinks();
		$checks[] = self::check_uploads();
		$checks   = array_merge( $checks, self::check_extensions() );
		$checks[] = self::check_memory();
		$checks[] = self::check_execution();
		$checks[] = self::check_batch();
		$checks   = array_merge( $checks, self::check_plugins() );

		return array_values( array_filter( $checks ) );
	}

	/**
	 * Stored result for one user, or an empty array.
	 *
	 * @return array
	 */
	public static function cached() {
		$stored = get_transient( self::TRANSIENT_PREFIX . get_current_user_id() );
		return is_array( $stored ) && isset( $stored['checks'] ) ? $stored : array();
	}

	/**
	 * Run the checks and store the result for the current user.
	 *
	 * @return array
	 */
	public static function run_and_cache() {
		$result = array(
			'time'   => time(),
			'checks' => self::run(),
		);

		set_transient( self::TRANSIENT_PREFIX . get_current_user_id(), $result, self::CACHE_SECONDS );

		return $result;
	}

	/**
	 * One check row.
	 *
	 * @param string $id     Stable identifier.
	 * @param string $label  Human label.
	 * @param string $status pass, warn or fail.
	 * @param string $value  Result text.
	 * @param string $hint   Fix hint, empty when passed.
	 * @return array
	 */
	protected static function row( $id, $label, $status, $value, $hint = '' ) {
		return array(
			'id'     => (string) $id,
			'label'  => (string) $label,
			'status' => (string) $status,
			'value'  => (string) $value,
			'hint'   => (string) $hint,
		);
	}

	/**
	 * Whether a host is a local development host.
	 *
	 * @param string $host Host name.
	 * @return bool
	 */
	protected static function is_local_host( $host ) {
		$host = strtolower( (string) $host );
		if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) ) {
			return true;
		}
		if ( strlen( $host ) > 6 && '.local' === substr( $host, -6 ) ) {
			return true;
		}
		return strlen( $host ) > 5 && '.test' === substr( $host, -5 );
	}

	/**
	 * Loopback request to the site itself.
	 *
	 * @return array
	 */
	protected static function check_loopback() {
		$url  = home_url( '/' );
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );

		$args = array(
			'timeout'     => 5,
			'redirection' => 2,
			'sslverify'   => AOUWAL_Network::verify_tls( self::is_local_host( $host ) ),
			'headers'     => array( 'X-Aouwal-Crawl' => '1' ),
			'user-agent'  => 'aouwal-static-site-export/' . AOUWAL_VERSION . '; compatibility-check',
		);

		$ca = AOUWAL_Network::ca_file();
		if ( '' !== $ca ) {
			$args['sslcertificates'] = $ca;
		}

		$credentials = AOUWAL_Network::credentials();
		if ( '' !== $credentials['user'] ) {
			$args['headers']['Authorization'] = 'Basic ' . base64_encode( $credentials['user'] . ':' . $credentials['pass'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic Auth requires base64.
		}

		$start    = microtime( true );
		$response = wp_remote_get( $url, $args );
		$ms       = (int) round( ( microtime( true ) - $start ) * 1000 );

		if ( is_wp_error( $response ) ) {
			return self::row(
				'loopback',
				__( 'Loopback request', 'aouwal-static-site-export' ),
				'fail',
				$response->get_error_message(),
				__( 'The export crawls the site over HTTP. Allow loopback requests or WP-Cron in the host firewall, or set a custom crawl origin in Settings > Network.', 'aouwal-static-site-export' )
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( 401 === $code || 403 === $code ) {
			return self::row(
				'loopback',
				__( 'Loopback request', 'aouwal-static-site-export' ),
				'warn',
				/* translators: 1: HTTP status code, 2: milliseconds. */
				sprintf( __( 'HTTP %1$d in %2$d ms. The site is protected.', 'aouwal-static-site-export' ), $code, $ms ),
				__( 'Add HTTP Basic Auth credentials in Settings > Network so the crawl can reach the protected site.', 'aouwal-static-site-export' )
			);
		}

		if ( $code >= 400 || 0 === $code ) {
			return self::row(
				'loopback',
				__( 'Loopback request', 'aouwal-static-site-export' ),
				'fail',
				/* translators: 1: HTTP status code, 2: milliseconds. */
				sprintf( __( 'HTTP %1$d in %2$d ms.', 'aouwal-static-site-export' ), $code, $ms ),
				__( 'Loopback requests must return the site. Check the host firewall, a maintenance plugin or a security rule that blocks local requests.', 'aouwal-static-site-export' )
			);
		}

		return self::row(
			'loopback',
			__( 'Loopback request', 'aouwal-static-site-export' ),
			'pass',
			/* translators: 1: HTTP status code, 2: milliseconds. */
			sprintf( __( 'HTTP %1$d in %2$d ms.', 'aouwal-static-site-export' ), $code, $ms )
		);
	}

	/**
	 * Permalink structure.
	 *
	 * @return array
	 */
	protected static function check_permalinks() {
		$structure = (string) get_option( 'permalink_structure' );

		if ( '' === $structure ) {
			return self::row(
				'permalinks',
				__( 'Permalinks', 'aouwal-static-site-export' ),
				'fail',
				__( 'Plain permalinks are active.', 'aouwal-static-site-export' ),
				__( 'Choose any structure other than Plain in Settings > Permalinks. Plain URLs use query strings, which cannot be exported as folders.', 'aouwal-static-site-export' )
			);
		}

		return self::row(
			'permalinks',
			__( 'Permalinks', 'aouwal-static-site-export' ),
			'pass',
			$structure
		);
	}

	/**
	 * Uploads folder and export folder protection.
	 *
	 * @return array
	 */
	protected static function check_uploads() {
		$uploads = wp_upload_dir();

		if ( ! empty( $uploads['error'] ) ) {
			return self::row(
				'uploads',
				__( 'Uploads folder', 'aouwal-static-site-export' ),
				'fail',
				(string) $uploads['error'],
				__( 'Fix the uploads directory in wp-config.php or check disk permissions.', 'aouwal-static-site-export' )
			);
		}

		$base = isset( $uploads['basedir'] ) ? (string) $uploads['basedir'] : '';
		if ( '' === $base || ! wp_is_writable( $base ) ) {
			return self::row(
				'uploads',
				__( 'Uploads folder', 'aouwal-static-site-export' ),
				'fail',
				$base,
				__( 'The uploads folder must be writable. The export and the ZIP are written there.', 'aouwal-static-site-export' )
			);
		}

		$dirs = AOUWAL_Exporter::storage_dirs();
		$dir  = isset( $dirs[0] ) ? (string) $dirs[0] : '';

		if ( '' === $dir || ! is_dir( $dir ) ) {
			return self::row(
				'uploads',
				__( 'Export folder', 'aouwal-static-site-export' ),
				'warn',
				__( 'Not created yet. It appears with the first export.', 'aouwal-static-site-export' ),
				__( 'Nothing to do. The folder is created and protected automatically.', 'aouwal-static-site-export' )
			);
		}

		$index    = file_exists( trailingslashit( $dir ) . 'index.php' );
		$htaccess = file_exists( trailingslashit( $dir ) . '.htaccess' );

		if ( $index && $htaccess ) {
			return self::row(
				'uploads',
				__( 'Export folder', 'aouwal-static-site-export' ),
				'pass',
				__( 'Writable and protected with index.php and .htaccess.', 'aouwal-static-site-export' )
			);
		}

		return self::row(
			'uploads',
			__( 'Export folder', 'aouwal-static-site-export' ),
			'warn',
			sprintf(
				/* translators: 1: index.php state, 2: .htaccess state. */
				__( 'Writable. index.php: %1$s, .htaccess: %2$s.', 'aouwal-static-site-export' ),
				$index ? __( 'present', 'aouwal-static-site-export' ) : __( 'missing', 'aouwal-static-site-export' ),
				$htaccess ? __( 'present', 'aouwal-static-site-export' ) : __( 'missing', 'aouwal-static-site-export' )
			),
			__( 'On nginx add a deny rule for the export folder, or move exports outside the web root with the aouwal_export_dir filter.', 'aouwal-static-site-export' )
		);
	}

	/**
	 * Required PHP extensions.
	 *
	 * @return array[]
	 */
	protected static function check_extensions() {
		$checks = array();

		$checks[] = class_exists( 'ZipArchive' )
			? self::row( 'zip', __( 'PHP zip extension', 'aouwal-static-site-export' ), 'pass', __( 'Available.', 'aouwal-static-site-export' ) )
			: self::row( 'zip', __( 'PHP zip extension', 'aouwal-static-site-export' ), 'fail', __( 'Missing.', 'aouwal-static-site-export' ), __( 'Enable the php-zip extension. Without it the export cannot be packaged.', 'aouwal-static-site-export' ) );

		$checks[] = class_exists( 'DOMDocument' )
			? self::row( 'dom', __( 'PHP DOM extension', 'aouwal-static-site-export' ), 'pass', __( 'Available.', 'aouwal-static-site-export' ) )
			: self::row( 'dom', __( 'PHP DOM extension', 'aouwal-static-site-export' ), 'fail', __( 'Missing.', 'aouwal-static-site-export' ), __( 'Enable the php-xml extension. The HTML rewriter needs DOMDocument.', 'aouwal-static-site-export' ) );

		$checks[] = function_exists( 'mb_substr' )
			? self::row( 'mbstring', __( 'PHP mbstring extension', 'aouwal-static-site-export' ), 'pass', __( 'Available.', 'aouwal-static-site-export' ) )
			: self::row( 'mbstring', __( 'PHP mbstring extension', 'aouwal-static-site-export' ), 'fail', __( 'Missing.', 'aouwal-static-site-export' ), __( 'Enable the php-mbstring extension for multibyte-safe text handling.', 'aouwal-static-site-export' ) );

		return $checks;
	}

	/**
	 * PHP memory limit.
	 *
	 * @return array
	 */
	protected static function check_memory() {
		$raw   = (string) ini_get( 'memory_limit' );
		$bytes = self::to_bytes( $raw );

		if ( $bytes < 0 ) {
			return self::row( 'memory', __( 'PHP memory limit', 'aouwal-static-site-export' ), 'pass', __( 'Unlimited.', 'aouwal-static-site-export' ) );
		}

		$mb = (int) round( $bytes / MB_IN_BYTES );

		if ( $mb < 128 ) {
			return self::row(
				'memory',
				__( 'PHP memory limit', 'aouwal-static-site-export' ),
				'fail',
				/* translators: %s: memory limit such as 96M. */
				sprintf( __( '%s is too low.', 'aouwal-static-site-export' ), '' !== $raw ? $raw : $mb . 'M' ),
				__( 'Raise memory_limit to at least 256M. The crawler keeps one page in memory at a time and the ZIP step needs headroom.', 'aouwal-static-site-export' )
			);
		}

		if ( $mb < 256 ) {
			return self::row(
				'memory',
				__( 'PHP memory limit', 'aouwal-static-site-export' ),
				'warn',
				/* translators: %s: memory limit such as 128M. */
				sprintf( __( '%s is workable for small sites.', 'aouwal-static-site-export' ), '' !== $raw ? $raw : $mb . 'M' ),
				__( '256M or more is comfortable on large sites.', 'aouwal-static-site-export' )
			);
		}

		return self::row(
			'memory',
			__( 'PHP memory limit', 'aouwal-static-site-export' ),
			'pass',
			/* translators: %s: memory limit such as 256M. */
			sprintf( __( '%s.', 'aouwal-static-site-export' ), '' !== $raw ? $raw : $mb . 'M' )
		);
	}

	/**
	 * PHP max execution time.
	 *
	 * @return array
	 */
	protected static function check_execution() {
		$seconds = (int) ini_get( 'max_execution_time' );

		if ( 0 === $seconds ) {
			return self::row( 'execution', __( 'Max execution time', 'aouwal-static-site-export' ), 'pass', __( 'No limit.', 'aouwal-static-site-export' ) );
		}

		if ( $seconds < 30 ) {
			return self::row(
				'execution',
				__( 'Max execution time', 'aouwal-static-site-export' ),
				'warn',
				/* translators: %d: seconds. */
				sprintf( __( '%d seconds.', 'aouwal-static-site-export' ), $seconds ),
				__( 'Each request processes one batch. Use a small batch size below, or raise max_execution_time to 30 seconds or more.', 'aouwal-static-site-export' )
			);
		}

		return self::row(
			'execution',
			__( 'Max execution time', 'aouwal-static-site-export' ),
			'pass',
			/* translators: %d: seconds. */
			sprintf( __( '%d seconds.', 'aouwal-static-site-export' ), $seconds )
		);
	}

	/**
	 * Suggested batch size for this server.
	 *
	 * @return array
	 */
	protected static function check_batch() {
		$memory  = self::to_bytes( (string) ini_get( 'memory_limit' ) );
		$seconds = (int) ini_get( 'max_execution_time' );
		$current = (int) AOUWAL_Settings::get( 'batch_size', 10 );

		$suggested = 10;
		if ( ( $memory > 0 && $memory < 256 * MB_IN_BYTES ) || ( $seconds > 0 && $seconds < 30 ) ) {
			$suggested = 5;
		}

		$status = 'pass';
		$hint   = '';
		if ( $current > $suggested ) {
			$status = 'warn';
			$hint   = __( 'Lower the batch size in Settings > Network if exports time out or run out of memory.', 'aouwal-static-site-export' );
		}

		return self::row(
			'batch',
			__( 'Batch size', 'aouwal-static-site-export' ),
			$status,
			sprintf(
				/* translators: 1: current batch size, 2: suggested batch size. */
				__( 'Currently %1$d, %2$d suggested for this server.', 'aouwal-static-site-export' ),
				$current,
				$suggested
			),
			$hint
		);
	}

	/**
	 * Plugins that change how a static export behaves.
	 *
	 * @return array[]
	 */
	protected static function check_plugins() {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$network = (array) get_site_option( 'active_sitewide_plugins', array() );
			$active  = array_merge( $active, array_keys( $network ) );
		}

		$active = array_map( 'strtolower', array_map( 'strval', $active ) );

		$groups = array(
			'static'     => array(
				'label' => __( 'Conflicting static plugin', 'aouwal-static-site-export' ),
				'slugs' => array( 'simply-static', 'static-html-output-plugin', 'wp2static', 'staatic', 'static-porter' ),
				'state' => 'fail',
				'hint'  => __( 'Two static generators active at once write different output and can fight over the export. Keep one.', 'aouwal-static-site-export' ),
			),
			'cache'      => array(
				'label' => __( 'Page cache plugin', 'aouwal-static-site-export' ),
				'slugs' => array( 'wp-rocket', 'w3-total-cache', 'litespeed-cache', 'wp-super-cache', 'sg-cachepress', 'autoptimize' ),
				'state' => 'warn',
				'hint'  => __( 'Exclude the export folder from the cache and purge after an export, so the crawler reads live pages.', 'aouwal-static-site-export' ),
			),
			'forms'      => array(
				'label' => __( 'Forms plugin', 'aouwal-static-site-export' ),
				'slugs' => array( 'contact-form-7', 'wpforms-lite', 'wpforms', 'gravityforms', 'fluentform', 'forminator' ),
				'state' => 'warn',
				'hint'  => __( 'Form submissions need an endpoint. Use the form plugin export option or replace the form on the static site.', 'aouwal-static-site-export' ),
			),
			'shop'       => array(
				'label' => __( 'Shop plugin', 'aouwal-static-site-export' ),
				'slugs' => array( 'woocommerce', 'easy-digital-downloads' ),
				'state' => 'warn',
				'hint'  => __( 'Cart, checkout and account pages stay dynamic. Keep them on WordPress and link to them from the static site.', 'aouwal-static-site-export' ),
			),
			'membership' => array(
				'label' => __( 'Membership plugin', 'aouwal-static-site-export' ),
				'slugs' => array( 'memberpress', 'paid-memberships-pro', 'ultimate-member' ),
				'state' => 'warn',
				'hint'  => __( 'Gated content cannot be static. Exclude protected URLs in Settings > Content.', 'aouwal-static-site-export' ),
			),
		);

		$checks = array();
		foreach ( $groups as $id => $group ) {
			$found = array();
			foreach ( $active as $plugin ) {
				foreach ( $group['slugs'] as $slug ) {
					if ( 0 === strpos( $plugin, $slug . '/' ) || $slug . '.php' === $plugin ) {
						$found[] = $plugin;
						break;
					}
				}
			}

			if ( empty( $found ) ) {
				continue;
			}

			$checks[] = self::row(
				'plugin-' . $id,
				$group['label'],
				$group['state'],
				implode( ', ', array_unique( $found ) ),
				$group['hint']
			);
		}

		return $checks;
	}

	/**
	 * Convert a php.ini size to bytes.
	 *
	 * @param string $value Value such as 256M, 1G or -1.
	 * @return int Bytes, or -1 for unlimited.
	 */
	protected static function to_bytes( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return 0;
		}
		if ( '-1' === $value ) {
			return -1;
		}

		$unit  = strtolower( substr( $value, -1 ) );
		$bytes = (int) $value;

		switch ( $unit ) {
			case 'g':
				$bytes *= GB_IN_BYTES;
				break;
			case 'm':
				$bytes *= MB_IN_BYTES;
				break;
			case 'k':
				$bytes *= KB_IN_BYTES;
				break;
		}

		return $bytes;
	}

	/**
	 * Site Health result built from the same checks.
	 *
	 * @return array
	 */
	public static function site_health_test() {
		$checks = self::run();
		$fails  = array();
		$warns  = array();
		$passes = 0;

		foreach ( $checks as $check ) {
			if ( 'fail' === $check['status'] ) {
				$fails[] = $check;
			} elseif ( 'warn' === $check['status'] ) {
				$warns[] = $check;
			} else {
				++$passes;
			}
		}

		if ( $fails ) {
			$status = 'critical';
			$label  = __( 'The static export is blocked by at least one check', 'aouwal-static-site-export' );
		} elseif ( $warns ) {
			$status = 'recommended';
			$label  = __( 'The static export works, with items to review', 'aouwal-static-site-export' );
		} else {
			$status = 'good';
			$label  = __( 'The site is ready for a static export', 'aouwal-static-site-export' );
		}

		$description = '<p>' . sprintf(
			/* translators: 1: passed checks, 2: warnings, 3: failures. */
			esc_html__( '%1$d checks passed, %2$d need attention, %3$d failed.', 'aouwal-static-site-export' ),
			(int) $passes,
			count( $warns ),
			count( $fails )
		) . '</p>';

		$problems = array_merge( $fails, $warns );
		if ( $problems ) {
			$description .= '<ul>';
			foreach ( $problems as $check ) {
				$description .= '<li><strong>' . esc_html( $check['label'] ) . ':</strong> ' . esc_html( $check['value'] );
				if ( '' !== $check['hint'] ) {
					$description .= ' ' . esc_html( $check['hint'] );
				}
				$description .= '</li>';
			}
			$description .= '</ul>';
		}

		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array(
				'label' => __( 'Static export', 'aouwal-static-site-export' ),
				'color' => 'blue',
			),
			'description' => $description,
			'actions'     => sprintf(
				'<a href="%s">%s</a>',
				esc_url(
					add_query_arg(
						array(
							'page' => 'aouwal-static-site-export',
							'tab'  => 'diagnostics',
						),
						admin_url( 'admin.php' )
					)
				),
				esc_html__( 'Open Diagnostics', 'aouwal-static-site-export' )
			),
			'test'        => 'aouwal_export_compatibility',
		);
	}
}
