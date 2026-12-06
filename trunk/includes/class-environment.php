<?php
/**
 * Staging and production environments.
 *
 * A site keeps one WordPress install and one settings page. When environments
 * are enabled, the environment-scoped settings (public URL, crawl origin,
 * network, auth and Static mode) come from the staging profile while staging
 * is active, and the base settings stay production. Deployment targets use a
 * separate option for staging, so credentials never cross environments.
 *
 * Environments are off by default. A site that never enables them keeps the
 * exact previous behavior, and every old job is treated as production.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AOUWAL_Environment
 */
class AOUWAL_Environment {

	/**
	 * Option name.
	 */
	const OPTION = 'aouwal_environments';

	/**
	 * Staging deployment option name.
	 */
	const STAGING_DEPLOY_OPTION = 'aouwal_deploy_staging';

	/**
	 * Active deployment environment for the current request.
	 *
	 * @var string|null
	 */
	protected static $deploy_env = null;

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'         => 0,
			'active'          => 'production',
			'staging_noindex' => 1,
			'staging'         => array(),
		);
	}

	/**
	 * Stored option.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$all = wp_parse_args( $saved, self::defaults() );

		if ( ! is_array( $all['staging'] ) ) {
			$all['staging'] = array();
		}
		if ( ! in_array( $all['active'], array( 'staging', 'production' ), true ) ) {
			$all['active'] = 'production';
		}
		if ( empty( $all['enabled'] ) ) {
			$all['active'] = 'production';
		}

		return $all;
	}

	/**
	 * One value.
	 *
	 * @param string $key      Key.
	 * @param mixed  $fallback Fallback.
	 * @return mixed
	 */
	public static function get( $key, $fallback = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Whether environments are enabled.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return ! empty( self::all()['enabled'] );
	}

	/**
	 * Active environment.
	 *
	 * @return string staging|production
	 */
	public static function active() {
		return self::is_enabled() ? (string) self::all()['active'] : 'production';
	}

	/**
	 * Whether staging is active.
	 *
	 * @return bool
	 */
	public static function is_staging() {
		return 'staging' === self::active();
	}

	/**
	 * Settings owned by one environment.
	 *
	 * @return string[]
	 */
	public static function scoped_keys() {
		return array(
			'public_url',
			'crawl_origin',
			'request_timeout',
			'request_delay',
			'retry_count',
			'tls_mode',
			'tls_ca_file',
			'auth_user',
			'auth_pass',
			'serve_static',
			'serve_static_ttl',
		);
	}

	/**
	 * Apply the active environment to a settings array.
	 *
	 * Production uses the base values. Staging overlays the stored staging
	 * profile, seeded from production when environments were first enabled, so
	 * switching never loses a value.
	 *
	 * @param array $settings Settings.
	 * @return array
	 */
	public static function apply( array $settings ) {
		if ( ! self::is_enabled() || ! self::is_staging() ) {
			return $settings;
		}

		$staging = self::all()['staging'];
		foreach ( self::scoped_keys() as $key ) {
			if ( array_key_exists( $key, $staging ) ) {
				$settings[ $key ] = $staging[ $key ];
			}
		}

		return $settings;
	}

	/**
	 * Base settings without the environment overlay.
	 *
	 * Used when staging values are saved so the production values are not
	 * overwritten, and when staging is seeded.
	 *
	 * @return array
	 */
	public static function base_settings() {
		$saved = get_option( AOUWAL_Settings::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, AOUWAL_Settings::defaults() );
	}

	/**
	 * Deployment option name for the active or a named environment.
	 *
	 * Production keeps the historical `aouwal_deploy` option so existing sites
	 * need no migration.
	 *
	 * @param string|null $environment Environment, or null for the active one.
	 * @return string
	 */
	public static function deploy_option_name( $environment = null ) {
		$environment = null === $environment ? self::deploy_environment() : $environment;
		return 'staging' === $environment ? self::STAGING_DEPLOY_OPTION : AOUWAL_Deploy::OPTION;
	}

	/**
	 * Environment whose deployment settings the current request reads.
	 *
	 * A promotion temporarily overrides the active environment.
	 *
	 * @return string
	 */
	public static function deploy_environment() {
		if ( null !== self::$deploy_env ) {
			return self::$deploy_env;
		}
		return self::active();
	}

	/**
	 * Run a callback against another environment's deployment settings.
	 *
	 * @param string   $environment staging|production.
	 * @param callable $callback    Callback.
	 * @return mixed
	 */
	public static function with_deploy_environment( $environment, $callback ) {
		$previous         = self::$deploy_env;
		self::$deploy_env = in_array( $environment, array( 'staging', 'production' ), true ) ? $environment : 'production';

		try {
			return call_user_func( $callback );
		} finally {
			self::$deploy_env = $previous;
		}
	}

	/**
	 * Environment recorded on a job. Old jobs have no key and are production.
	 *
	 * @param array $job Job.
	 * @return string
	 */
	public static function job_environment( array $job ) {
		$env = isset( $job['environment'] ) ? (string) $job['environment'] : '';
		return 'staging' === $env ? 'staging' : 'production';
	}

	/**
	 * Human label for an environment.
	 *
	 * @param string $environment Environment.
	 * @return string
	 */
	public static function label( $environment ) {
		return 'staging' === $environment
			? __( 'Staging', 'aouwal-static-site-export' )
			: __( 'Production', 'aouwal-static-site-export' );
	}

	/**
	 * Whether an export should carry noindex.
	 *
	 * @return bool
	 */
	public static function should_noindex() {
		$all = self::all();
		return self::is_enabled() && self::is_staging() && ! empty( $all['staging_noindex'] );
	}

	/**
	 * Store sanitized staging values without touching the other keys.
	 *
	 * @param array $values Scoped values.
	 * @return void
	 */
	public static function store_staging( array $values ) {
		$all = self::all();

		foreach ( self::scoped_keys() as $key ) {
			if ( array_key_exists( $key, $values ) ) {
				$all['staging'][ $key ] = $values[ $key ];
			}
		}

		update_option( self::OPTION, $all, false );
	}

	/**
	 * Sanitize the environment option.
	 *
	 * Only the toggles live here; the scoped values are saved through the
	 * settings form while the matching environment is active.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$stored = self::all();

		if ( ! is_array( $input ) ) {
			return $stored;
		}

		$enabled = ! empty( $input['enabled'] ) ? 1 : 0;
		$active  = isset( $input['active'] ) ? sanitize_key( (string) $input['active'] ) : 'production';
		if ( ! in_array( $active, array( 'staging', 'production' ), true ) ) {
			$active = 'production';
		}
		if ( ! $enabled ) {
			$active = 'production';
		}

		// update_option() sanitizes the same option again when this callback is
		// used by register_setting(), so this method must never call
		// update_option(). It returns the whole option and WordPress writes it.
		$staging = ( isset( $input['staging'] ) && is_array( $input['staging'] ) ) ? $input['staging'] : $stored['staging'];

		$out = array(
			'enabled'         => $enabled,
			'active'          => $active,
			'staging_noindex' => ! empty( $input['staging_noindex'] ) ? 1 : 0,
			'staging'         => $staging,
		);

		// Seed the staging profile from production when it has no values yet.
		if ( $enabled && empty( $out['staging'] ) ) {
			$base = self::base_settings();
			foreach ( self::scoped_keys() as $key ) {
				$out['staging'][ $key ] = array_key_exists( $key, $base ) ? $base[ $key ] : '';
			}
		}

		return $out;
	}
}
