<?php
/**
 * Deploy a finished export to a remote host.
 *
 * GitHub is the first target: a token, an owner/repository, a branch and an
 * optional path. The push uses the Git Data API, so only changed files are
 * uploaded and one commit lands per deployment.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AOUWAL_Deploy
 */
class AOUWAL_Deploy {

	/**
	 * Deployment settings option.
	 *
	 * Kept separate from aouwal_settings so saving the export settings cannot
	 * drop or rewrite deploy credentials.
	 *
	 * @var string
	 */
	const OPTION = 'aouwal_deploy';

	/**
	 * Publication history option.
	 *
	 * One durable row per successful deployment so a previous publication can
	 * be restored without re-crawling. Separate from the job rows because old
	 * jobs are pruned from aouwal_jobs.
	 *
	 * @var string
	 */
	const PUB_OPTION = 'aouwal_publications';

	/**
	 * Last connection test result per target.
	 *
	 * Kept out of the settings option so saving a target can drop a stale
	 * result without touching credentials, and so the state never becomes a
	 * deployment setting.
	 *
	 * @var string
	 */
	const CHECK_OPTION = 'aouwal_deploy_checks';

	/**
	 * Publication rows kept per target.
	 *
	 * @var int
	 */

	/**
	 * GitHub REST API base.
	 *
	 * @var string
	 */
	const API = 'https://api.github.com';

	/**
	 * Files per tree request. GitHub caps a tree at 100,000 entries and 7 MB,
	 * so a large site is committed in several tree chunks.
	 *
	 * @var int
	 */
	const TREE_CHUNK = 100;

	/**
	 * Extra attempts for a deployment request that failed for a reason that is
	 * likely transient. Network errors, 408, 425, 429 and 5xx responses are
	 * retried; every other 4xx is final.
	 *
	 * @var int
	 */
	const RETRY_LIMIT = 2;

	/**
	 * Seconds a deployment lock stays valid without a refresh.
	 *
	 * @var int
	 */
	const LOCK_TTL = 600;

	/**
	 * Seconds a deployment progress record stays readable.
	 *
	 * @var int
	 */
	const PROGRESS_TTL = 900;

	/**
	 * Settings used by one connection test instead of the stored option.
	 *
	 * A test has to check the values in the form, otherwise a new token can
	 * never be tested before it is saved. The override lives only for the
	 * duration of one call and is never written anywhere.
	 *
	 * @var array|null
	 */
	protected static $preview = null;

	/**
	 * Job ID of the deployment currently holding the lock, or empty.
	 *
	 * The lock is refreshed while a run is active, so a long deployment cannot
	 * lose exclusivity halfway through and let a second process start.
	 *
	 * @var string
	 */
	protected static $lock_job = '';

	/**
	 * Unix time of the last lock refresh.
	 *
	 * @var int
	 */
	protected static $lock_at = 0;

	/**
	 * Unix time of the last progress write, for throttling.
	 *
	 * @var float
	 */
	protected static $progress_at = 0.0;

	/**
	 * Zero-based index of the target being deployed, for the overall percent.
	 *
	 * @var int
	 */
	protected static $progress_index = 0;

	/**
	 * Number of targets in the current run.
	 *
	 * @var int
	 */
	protected static $progress_count = 1;

	/**
	 * Unix time the current deployment started, kept for the progress record.
	 *
	 * @var int
	 */
	protected static $progress_started = 0;

	/**
	 * Deployment settings option for the active environment.
	 *
	 * Production keeps the historical option name; staging has its own option
	 * so credentials and enabled targets never cross environments.
	 *
	 * @return string
	 */
	public static function option_name() {
		return class_exists( 'AOUWAL_Environment' ) ? AOUWAL_Environment::deploy_option_name() : self::OPTION;
	}

	/**
	 * Default deployment settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'github_enabled'        => 0,
			'github_token'          => '',
			'github_owner'          => '',
			'github_repo'           => '',
			'github_branch'         => 'main',
			'github_path'           => '',
			'github_message'        => 'Static export {date}',
			'github_prune'          => 0,
			'github_on_export'      => 0,

			'cloudflare_enabled'    => 0,
			'cloudflare_token'      => '',
			'cloudflare_account_id' => '',
			'cloudflare_project'    => '',
			'cloudflare_branch'     => '',
			'cloudflare_message'    => 'Static export {date}',
			'cloudflare_on_export'  => 0,
			'cloudflare_zone_id'    => '',
			'cloudflare_purge'      => 0,

			'netlify_enabled'       => 0,
			'netlify_token'         => '',
			'netlify_site_id'       => '',
			'netlify_on_export'     => 0,

			'rest_enabled'          => 0,
			'rest_url'              => '',
			'rest_method'           => 'POST',
			'rest_auth'             => 'none',
			'rest_token'            => '',
			'rest_user'             => '',
			'rest_pass'             => '',
			'rest_headers'          => '',
			'rest_payload'          => 'manifest',
			'rest_body'             => '',
			'rest_success'          => '200,201,202,204',
			'rest_timeout'          => 60,
			'rest_retries'          => 2,
			'rest_private'          => 0,
			'rest_zip_max_mb'       => 25,
			'rest_manifest_max_mb'  => 50,
		);
	}

	/**
	 * All deployment settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( is_array( self::$preview ) ) {
			return self::$preview;
		}

		$saved = get_option( self::option_name(), array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::defaults() );
	}

	/**
	 * A single deployment setting.
	 *
	 * @param string $key      Setting key.
	 * @param mixed  $fallback Value when the setting is not stored.
	 * @return mixed
	 */
	public static function get( $key, $fallback = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Register a settings error when the admin UI is loaded.
	 *
	 * @param string $code    Error code.
	 * @param string $message Message.
	 * @return void
	 */
	protected static function notice( $code, $message ) {
		if ( function_exists( 'add_settings_error' ) ) {
			add_settings_error( self::OPTION, $code, $message );
		}
	}

	/**
	 * Sanitize deployment settings.
	 *
	 * The admin screen saves one target at a time, so a form may send only
	 * that target's fields. An optional `_scope` key limits sanitizing to one
	 * target and keeps every other stored value untouched; without it the
	 * whole array is processed, which is what tests and older callers expect.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize( array $input ) {
		$d      = self::defaults();
		$stored = self::all();
		$scope  = isset( $input['_scope'] ) ? sanitize_key( (string) $input['_scope'] ) : '';
		if ( '' !== $scope && ! array_key_exists( $scope, self::targets() ) ) {
			$scope = '';
		}

		$out = wp_parse_args( $stored, $d );

		if ( '' === $scope || 'github' === $scope ) {
			$out = self::sanitize_github( $input, $stored, $d, $out );
		}
		if ( '' === $scope || 'cloudflare' === $scope ) {
			$out = self::sanitize_cloudflare( $input, $stored, $d, $out );
		}
		if ( '' === $scope || 'netlify' === $scope ) {
			$out = self::sanitize_netlify( $input, $stored, $out );
		}
		if ( '' === $scope || 'rest' === $scope ) {
			$out = AOUWAL_REST_Target::sanitize( $input, $stored, $d, $out );
		}

		return wp_parse_args( $out, $d );
	}

	/**
	 * Sanitize the GitHub target.
	 *
	 * @param array $input  Raw input.
	 * @param array $stored Stored settings.
	 * @param array $d      Defaults.
	 * @param array $out    Settings collected so far.
	 * @return array
	 */
	protected static function sanitize_github( array $input, array $stored, array $d, array $out ) {
		foreach ( array( 'github_enabled', 'github_prune', 'github_on_export' ) as $key ) {
			$out[ $key ] = ! empty( $input[ $key ] ) ? 1 : 0;
		}

		$out['github_owner'] = isset( $input['github_owner'] ) ? self::sanitize_slug( (string) $input['github_owner'] ) : '';
		$out['github_repo']  = isset( $input['github_repo'] ) ? self::sanitize_slug( (string) $input['github_repo'] ) : '';
		$out['github_repo']  = preg_replace( '/\.git$/i', '', $out['github_repo'] );

		$branch = isset( $input['github_branch'] ) ? sanitize_text_field( (string) $input['github_branch'] ) : $d['github_branch'];
		$branch = preg_replace( '#[^A-Za-z0-9._/-]#', '', str_replace( '\\', '/', $branch ) );
		$branch = preg_replace( '#/{2,}#', '/', (string) $branch );
		$branch = trim( $branch, '/' );
		if ( '' === $branch ) {
			$branch = $d['github_branch'];
		}
		$out['github_branch'] = $branch;

		$out['github_path'] = isset( $input['github_path'] ) ? self::sanitize_path( (string) $input['github_path'] ) : '';

		// Pruning deletes every repository file the export does not contain. At the
		// repository root that means a README, workflows or source code, so it is
		// only allowed inside a dedicated folder.
		if ( ! empty( $out['github_prune'] ) && '' === $out['github_path'] ) {
			$out['github_prune'] = 0;
			self::notice(
				'aouwal_github_prune_root',
				__( 'Pruning was turned off: it needs a repository folder. The repository root always keeps files that are not in the export.', 'aouwal-static-site-export' )
			);
		}

		$message = isset( $input['github_message'] ) ? sanitize_text_field( (string) $input['github_message'] ) : $d['github_message'];
		if ( '' === $message ) {
			$message = $d['github_message'];
		}
		$out['github_message'] = $message;

		// A blank token field keeps the stored token, so saving an unrelated
		// deployment setting does not wipe it. Removal is explicit.
		$out['github_token'] = self::sanitize_secret( $input, $stored, 'github_token', 'github_clear', 'GitHub' );

		return $out;
	}

	/**
	 * Sanitize the Cloudflare Pages target.
	 *
	 * @param array $input  Raw input.
	 * @param array $stored Stored settings.
	 * @param array $d      Defaults.
	 * @param array $out    Settings collected so far.
	 * @return array
	 */
	protected static function sanitize_cloudflare( array $input, array $stored, array $d, array $out ) {
		foreach ( array( 'cloudflare_enabled', 'cloudflare_on_export', 'cloudflare_purge' ) as $key ) {
			$out[ $key ] = ! empty( $input[ $key ] ) ? 1 : 0;
		}

		$account = isset( $input['cloudflare_account_id'] ) ? strtolower( preg_replace( '/[^a-f0-9]/i', '', (string) $input['cloudflare_account_id'] ) ) : '';
		if ( '' !== trim( (string) ( isset( $input['cloudflare_account_id'] ) ? $input['cloudflare_account_id'] : '' ) ) && 32 !== strlen( (string) $account ) ) {
			self::notice(
				'aouwal_cloudflare_account',
				__( 'The Cloudflare account ID was ignored. It is the 32-character hexadecimal value from the dashboard URL or the overview page.', 'aouwal-static-site-export' )
			);
			$account = '';
		}
		$out['cloudflare_account_id'] = $account;

		$zone = isset( $input['cloudflare_zone_id'] ) ? strtolower( preg_replace( '/[^a-f0-9]/i', '', (string) $input['cloudflare_zone_id'] ) ) : '';
		if ( '' !== trim( (string) ( isset( $input['cloudflare_zone_id'] ) ? $input['cloudflare_zone_id'] : '' ) ) && 32 !== strlen( (string) $zone ) ) {
			self::notice(
				'aouwal_cloudflare_zone',
				__( 'The Cloudflare zone ID was ignored. It is the 32-character hexadecimal value on the zone overview page.', 'aouwal-static-site-export' )
			);
			$zone = '';
		}
		$out['cloudflare_zone_id'] = $zone;

		$out['cloudflare_project'] = isset( $input['cloudflare_project'] ) ? strtolower( preg_replace( '/[^a-z0-9-]/i', '', (string) $input['cloudflare_project'] ) ) : '';

		$cf_branch                = isset( $input['cloudflare_branch'] ) ? sanitize_text_field( (string) $input['cloudflare_branch'] ) : '';
		$cf_branch                = preg_replace( '#[^A-Za-z0-9._/-]#', '', str_replace( '\\', '/', $cf_branch ) );
		$cf_branch                = preg_replace( '#/{2,}#', '/', (string) $cf_branch );
		$out['cloudflare_branch'] = trim( (string) $cf_branch, '/' );

		$cf_message = isset( $input['cloudflare_message'] ) ? sanitize_text_field( (string) $input['cloudflare_message'] ) : $d['cloudflare_message'];
		if ( '' === $cf_message ) {
			$cf_message = $d['cloudflare_message'];
		}
		$out['cloudflare_message'] = $cf_message;

		$out['cloudflare_token'] = self::sanitize_secret( $input, $stored, 'cloudflare_token', 'cloudflare_clear', 'Cloudflare' );

		return $out;
	}

	/**
	 * Sanitize the Netlify target.
	 *
	 * @param array $input  Raw input.
	 * @param array $stored Stored settings.
	 * @param array $out    Settings collected so far.
	 * @return array
	 */
	protected static function sanitize_netlify( array $input, array $stored, array $out ) {
		foreach ( array( 'netlify_enabled', 'netlify_on_export' ) as $key ) {
			$out[ $key ] = ! empty( $input[ $key ] ) ? 1 : 0;
		}

		$site_id                = isset( $input['netlify_site_id'] ) ? sanitize_text_field( (string) $input['netlify_site_id'] ) : '';
		$site_id                = preg_replace( '/[^A-Za-z0-9.-]/', '', trim( $site_id ) );
		$out['netlify_site_id'] = is_string( $site_id ) ? $site_id : '';

		$out['netlify_token'] = self::sanitize_secret( $input, $stored, 'netlify_token', 'netlify_clear', 'Netlify' );

		return $out;
	}

	/**
	 * Sanitize an encrypted token field.
	 *
	 * A blank field keeps the stored value and an explicit clear checkbox
	 * removes it, matching the Basic Auth password behavior.
	 *
	 * @param array  $input     Raw input.
	 * @param array  $stored    Stored settings.
	 * @param string $key       Token key.
	 * @param string $clear_key Clear checkbox key.
	 * @param string $label     Target name for messages.
	 * @return string
	 */
	protected static function sanitize_secret( array $input, array $stored, $key, $clear_key, $label ) {
		$value = isset( $stored[ $key ] ) ? (string) $stored[ $key ] : '';

		if ( ! empty( $input[ $clear_key ] ) ) {
			return '';
		}

		if ( ! isset( $input[ $key ] ) || '' === trim( (string) $input[ $key ] ) ) {
			return $value;
		}

		$token = trim( (string) $input[ $key ] );
		if ( ! preg_match( '/^[A-Za-z0-9_.-]+$/', $token ) ) {
			self::notice(
				'aouwal_' . $key,
				sprintf(
					/* translators: %s: deployment target, such as GitHub or Cloudflare. */
					__( 'The %s token was not saved: it contains characters a token never contains, such as spaces or newlines.', 'aouwal-static-site-export' ),
					$label
				)
			);
			return $value;
		}

		$encrypted = AOUWAL_Network::encrypt( $token );
		if ( is_wp_error( $encrypted ) ) {
			self::notice(
				'aouwal_' . $key,
				sprintf(
					/* translators: %s: deployment target, such as GitHub or Cloudflare. */
					__( 'The %s token could not be stored securely because this server has neither the sodium extension nor OpenSSL support.', 'aouwal-static-site-export' ),
					$label
				)
			);
			return $value;
		}

		return (string) $encrypted;
	}

	/**
	 * Restrict an owner or repository name to GitHub-safe characters.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	protected static function sanitize_slug( $value ) {
		$value = preg_replace( '/[^A-Za-z0-9._-]/', '', trim( $value ) );
		return is_string( $value ) ? $value : '';
	}

	/**
	 * Sanitize an optional repository subfolder.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	protected static function sanitize_path( $value ) {
		$value = str_replace( '\\', '/', $value );
		$value = preg_replace( '#/{2,}#', '/', trim( $value, '/' ) );
		if ( ! is_string( $value ) || '' === $value ) {
			return '';
		}
		if ( preg_match( '#(^|/)\.\.(/|$)#', $value ) || preg_match( '#[^a-zA-Z0-9_./-]#', $value ) ) {
			self::notice(
				'aouwal_github_path',
				__( 'The repository path was ignored. Use a relative folder with letters, numbers, dashes, underscores and slashes only.', 'aouwal-static-site-export' )
			);
			return '';
		}
		return $value;
	}

	/**
	 * Whether a token is stored.
	 *
	 * @return bool
	 */
	public static function has_token() {
		return '' !== self::token();
	}

	/**
	 * Decrypted token, or an empty string.
	 *
	 * The plain token is only ever handed to the HTTP API request. It is never
	 * rendered, logged or stored in the job record.
	 *
	 * @return string
	 */
	public static function token() {
		$stored = (string) self::get( 'github_token', '' );
		if ( '' === $stored ) {
			return '';
		}
		return (string) AOUWAL_Network::decrypt( $stored );
	}

	/**
	 * Whether GitHub has every required value.
	 *
	 * @return bool
	 */
	public static function github_configured() {
		return '' !== (string) self::get( 'github_owner', '' )
			&& '' !== (string) self::get( 'github_repo', '' )
			&& self::has_token();
	}

	/**
	 * Whether a Cloudflare token is stored.
	 *
	 * @return bool
	 */
	public static function has_cloudflare_token() {
		return '' !== self::cloudflare_token();
	}

	/**
	 * Decrypted Cloudflare API token.
	 *
	 * @return string
	 */
	public static function cloudflare_token() {
		$stored = (string) self::get( 'cloudflare_token', '' );
		if ( '' === $stored ) {
			return '';
		}
		return (string) AOUWAL_Network::decrypt( $stored );
	}

	/**
	 * Whether Cloudflare Pages has every required value.
	 *
	 * @return bool
	 */
	public static function cloudflare_configured() {
		return '' !== (string) self::get( 'cloudflare_account_id', '' )
			&& '' !== (string) self::get( 'cloudflare_project', '' )
			&& self::has_cloudflare_token();
	}

	/**
	 * Whether a Netlify token is stored.
	 *
	 * @return bool
	 */
	public static function has_netlify_token() {
		return '' !== self::netlify_token();
	}

	/**
	 * Decrypted Netlify personal access token.
	 *
	 * @return string
	 */
	public static function netlify_token() {
		$stored = (string) self::get( 'netlify_token', '' );
		if ( '' === $stored ) {
			return '';
		}
		return (string) AOUWAL_Network::decrypt( $stored );
	}

	/**
	 * Whether Netlify has every required value.
	 *
	 * @return bool
	 */
	public static function netlify_configured() {
		return '' !== (string) self::get( 'netlify_site_id', '' ) && self::has_netlify_token();
	}

	/**
	 * Publication history, newest first.
	 *
	 * @param string $target Optional target filter.
	 * @return array[]
	 */
	public static function publications( $target = '' ) {
		$all = get_option( self::PUB_OPTION, array() );
		if ( ! is_array( $all ) ) {
			return array();
		}

		$rows = array();
		foreach ( $all as $id => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			if ( '' !== $target && ( ! isset( $row['target'] ) || $target !== $row['target'] ) ) {
				continue;
			}
			$row['id'] = (string) ( isset( $row['id'] ) ? $row['id'] : $id );
			$rows[]    = $row;
		}

		usort(
			$rows,
			function ( $a, $b ) {
				return strcmp( (string) ( isset( $b['time'] ) ? $b['time'] : '' ), (string) ( isset( $a['time'] ) ? $a['time'] : '' ) );
			}
		);
		return $rows;
	}

	/**
	 * One publication row.
	 *
	 * @param string $id Publication ID.
	 * @return array|null
	 */
	public static function publication( $id ) {
		$all = get_option( self::PUB_OPTION, array() );
		if ( ! is_array( $all ) || ! isset( $all[ (string) $id ] ) || ! is_array( $all[ (string) $id ] ) ) {
			return null;
		}
		$row       = $all[ (string) $id ];
		$row['id'] = (string) $id;
		return $row;
	}

	/**
	 * Job IDs referenced by the publication history.
	 *
	 * @return string[]
	 */
	public static function publication_job_ids() {
		$ids = array();
		foreach ( self::publications() as $row ) {
			if ( ! empty( $row['job_id'] ) ) {
				$ids[] = (string) $row['job_id'];
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Record successful deployments as publications.
	 *
	 * Marks the previous live publication for the same target as superseded,
	 * or rolled back when this run is a rollback. Returns the new publication
	 * ID per target so callers can link the job result row to it.
	 *
	 * @param string $job_id  Job ID.
	 * @param array  $results Result rows from a deploy method.
	 * @return array<string,string> Target => publication ID.
	 */
	public static function record_publications( $job_id, array $results ) {
		$all   = get_option( self::PUB_OPTION, array() );
		$all   = is_array( $all ) ? $all : array();
		$map   = array();
		$known = self::targets();

		$job         = ( new AOUWAL_Exporter() )->get_job( $job_id );
		$environment = ( is_array( $job ) && class_exists( 'AOUWAL_Environment' ) )
			? AOUWAL_Environment::job_environment( $job )
			: 'production';

		foreach ( $results as $row ) {
			if ( empty( $row['ok'] ) || empty( $row['target'] ) || ! isset( $known[ $row['target'] ] ) ) {
				continue;
			}

			$target = (string) $row['target'];
			$ref    = isset( $row['commit'] ) ? (string) $row['commit'] : '';
			$url    = isset( $row['url'] ) ? (string) $row['url'] : '';
			$dupe   = '';

			// A deploy the host has not finished processing is not a live copy
			// yet, so it must not supersede the publication that really is live.
			if ( ! empty( $row['pending'] ) ) {
				continue;
			}

			// A run that found the host already holding this export publishes
			// nothing: no commit, no deployment URL. Recording it would add a
			// row with an empty reference and mark the publication that really
			// describes the live copy as superseded.
			if ( '' === $ref && '' === $url ) {
				continue;
			}

			foreach ( $all as $id => $existing ) {
				if ( ! is_array( $existing ) || ! isset( $existing['target'] ) || $target !== $existing['target'] || ! isset( $existing['status'] ) || 'live' !== $existing['status'] ) {
					continue;
				}
				if ( (string) $existing['job_id'] === (string) $job_id && (string) ( isset( $existing['reference'] ) ? $existing['reference'] : '' ) === $ref ) {
					$dupe = (string) $id;
					continue;
				}
				$all[ $id ]['status'] = ! empty( $row['rollback_of'] ) ? 'rolled_back' : 'superseded';
			}

			if ( '' !== $dupe ) {
				$map[ $target ] = $dupe;
				continue;
			}

			$id = substr( md5( $target . '|' . $job_id . '|' . $ref . '|' . microtime( true ) ), 0, 20 );

			$all[ $id ]     = array(
				'id'          => $id,
				'target'      => $target,
				'job_id'      => (string) $job_id,
				'environment' => $environment,
				'time'        => current_time( 'mysql' ),
				'reference'   => $ref,
				'tree'        => isset( $row['tree'] ) ? (string) $row['tree'] : '',
				'path'        => isset( $row['path'] ) ? (string) $row['path'] : '',
				'url'         => isset( $row['url'] ) ? (string) $row['url'] : '',
				'files'       => isset( $row['files'] ) ? (int) $row['files'] : 0,
				'skipped'     => isset( $row['skipped'] ) ? (int) $row['skipped'] : 0,
				'deleted'     => isset( $row['deleted'] ) ? (int) $row['deleted'] : 0,
				'status'      => 'live',
				'rollback_of' => isset( $row['rollback_of'] ) ? (string) $row['rollback_of'] : '',
			);
			$map[ $target ] = $id;
		}

		update_option( self::PUB_OPTION, self::trim_publications( $all ), false );
		return $map;
	}

	/**
	 * Keep the newest rows per target.
	 *
	 * @param array $all Publication rows keyed by ID.
	 * @return array
	 */
	protected static function trim_publications( array $all ) {
		$limit  = (int) AOUWAL_Settings::get( 'publications_keep', 10 );
		$limit  = max( 1, min( 100, $limit ) );
		$counts = array();
		$keep   = array();
		$sorted = $all;
		uasort(
			$sorted,
			function ( $a, $b ) {
				return strcmp( (string) ( isset( $b['time'] ) ? $b['time'] : '' ), (string) ( isset( $a['time'] ) ? $a['time'] : '' ) );
			}
		);

		foreach ( $sorted as $id => $row ) {
			$target = isset( $row['target'] ) ? (string) $row['target'] : '';
			$count  = isset( $counts[ $target ] ) ? (int) $counts[ $target ] : 0;
			if ( $count >= $limit && ( ! isset( $row['status'] ) || 'live' !== $row['status'] ) ) {
				continue;
			}
			$keep[ $id ]       = $row;
			$counts[ $target ] = $count + 1;
		}

		return $keep;
	}

	/**
	 * Restore a previous publication on its target.
	 *
	 * @param string $target         Target key.
	 * @param string $publication_id Publication ID.
	 * @return array Result row.
	 */
	public static function rollback( $target, $publication_id ) {
		$known = self::targets();
		if ( ! isset( $known[ $target ] ) ) {
			return self::fail_result( 'deploy', __( 'Unknown deployment target.', 'aouwal-static-site-export' ) );
		}
		if ( ! in_array( $target, self::enabled_targets(), true ) ) {
			return self::fail_result( $target, __( 'That deployment target is not enabled.', 'aouwal-static-site-export' ) );
		}

		$pub = self::publication( $publication_id );
		if ( ! $pub || ! isset( $pub['target'] ) || $target !== $pub['target'] ) {
			return self::fail_result( $target, __( 'That publication was not found.', 'aouwal-static-site-export' ) );
		}

		$exporter = new AOUWAL_Exporter();
		$job      = $exporter->get_job( (string) $pub['job_id'] );
		if ( ! $job || AOUWAL_Exporter::PHASE_DONE !== $job['phase'] ) {
			return self::fail_result( $target, __( 'The export for that publication is no longer available.', 'aouwal-static-site-export' ) );
		}

		$callback = null;
		if ( isset( $known[ $target ]['rollback'] ) ) {
			$callback = self::callable_for( $known[ $target ]['rollback'] );
		} elseif ( method_exists( __CLASS__, 'rollback_' . $target ) ) {
			$callback = array( __CLASS__, 'rollback_' . $target );
		}

		if ( null === $callback ) {
			return self::fail_result( $target, __( 'Rollback is not available for this target.', 'aouwal-static-site-export' ) );
		}

		$result = call_user_func( $callback, $pub, $job );
		if ( ! empty( $result['ok'] ) ) {
			$result['rollback_of'] = (string) $publication_id;
			$exporter->record_deploy( (string) $pub['job_id'], array( $result ) );
		}

		do_action( 'aouwal_rollback_finished', $target, $publication_id, $result );

		return $result;
	}

	/**
	 * Roll GitHub back with a forward commit whose tree is the old export.
	 *
	 * @param array $pub Publication row.
	 * @param array $job Job data.
	 * @return array Result row.
	 */
	protected static function rollback_github( array $pub, array $job ) {
		$tree = isset( $pub['tree'] ) ? (string) $pub['tree'] : '';
		if ( '' === $tree ) {
			return self::repush_export( (string) $job['id'], __( 'GitHub had no stored tree for that publication, so the old export was pushed again. Files that are not in it are left in place. ', 'aouwal-static-site-export' ) );
		}

		$branch = (string) self::get( 'github_branch', 'main' );
		$ref    = self::request( 'GET', self::repo_path( '/git/ref/heads/' . self::encode_ref( $branch ) ) );
		if ( is_wp_error( $ref ) || empty( $ref['object']['sha'] ) ) {
			return self::repush_export( (string) $job['id'], __( 'The branch head could not be read, so the old export was pushed again. Files that are not in it are left in place. ', 'aouwal-static-site-export' ) );
		}

		$head = (string) $ref['object']['sha'];

		// Use the folder the publication was made with. Reading today's setting
		// instead would restore into a folder the export never deployed to, or
		// delete one that only exists now.
		$prefix = isset( $pub['path'] ) ? trim( (string) $pub['path'], '/' ) : trim( (string) self::get( 'github_path', '' ), '/' );

		$tree = self::rollback_tree( $tree, $head, $prefix );
		if ( is_wp_error( $tree ) ) {
			return self::fail_result(
				'github',
				sprintf(
					/* translators: %s: GitHub error text. */
					__( 'Preparing the rollback tree failed: %s', 'aouwal-static-site-export' ),
					self::error_message( $tree )
				)
			);
		}
		if ( '' === $tree ) {
			return self::fail_result( 'github', __( 'GitHub did not return a tree for the rollback.', 'aouwal-static-site-export' ) );
		}

		$commit = self::request(
			'POST',
			self::repo_path( '/git/commits' ),
			array(
				/* translators: %s: export job ID. */
				'message' => sprintf( __( 'Roll back to export %s', 'aouwal-static-site-export' ), (string) $job['id'] ),
				'tree'    => $tree,
				'parents' => array( $head ),
			)
		);
		if ( is_wp_error( $commit ) || empty( $commit['sha'] ) ) {
			return self::fail_result(
				'github',
				sprintf(
					/* translators: %s: GitHub error text. */
					__( 'Creating the rollback commit failed: %s', 'aouwal-static-site-export' ),
					is_wp_error( $commit ) ? self::error_message( $commit ) : __( 'GitHub did not return a commit SHA.', 'aouwal-static-site-export' )
				)
			);
		}

		$updated = self::request(
			'PATCH',
			self::repo_path( '/git/refs/heads/' . self::encode_ref( $branch ) ),
			array(
				'sha'   => (string) $commit['sha'],
				'force' => false,
			)
		);
		if ( is_wp_error( $updated ) ) {
			return self::fail_result(
				'github',
				sprintf(
					/* translators: %s: GitHub error text. */
					__( 'Updating the branch for the rollback failed: %s', 'aouwal-static-site-export' ),
					self::error_message( $updated )
				)
			);
		}

		$result            = self::result( 'github' );
		$result['ok']      = true;
		$result['commit']  = (string) $commit['sha'];
		$result['tree']    = $tree;
		$result['path']    = $prefix;
		$result['url']     = isset( $commit['html_url'] ) ? (string) $commit['html_url'] : '';
		$result['message'] = sprintf(
			/* translators: 1: repository name, 2: branch, 3: short commit SHA, 4: export job ID. */
			__( 'Rolled %1$s@%2$s back to export %4$s with commit %3$s.', 'aouwal-static-site-export' ),
			self::repo_slug(),
			$branch,
			substr( (string) $commit['sha'], 0, 7 ),
			(string) $job['id']
		);

		if ( '' !== $prefix ) {
			$result['message'] .= ' ' . sprintf(
				/* translators: %s: repository folder. */
				__( 'Only the %s folder was restored; the rest of the repository is unchanged.', 'aouwal-static-site-export' ),
				$prefix
			);
		}

		return $result;
	}

	/**
	 * Tree used for a rollback commit.
	 *
	 * With a repository folder the export owns only that folder, so a rollback
	 * must leave every other path as it is on the branch now. The stored tree
	 * is the whole repository as it looked after that publication, so the
	 * folder subtree is taken out of it and grafted onto the current root.
	 *
	 * @param string $tree   Stored root tree of the publication.
	 * @param string $head   Current branch head commit.
	 * @param string $prefix Repository folder the publication used.
	 * @return string|WP_Error
	 */
	protected static function rollback_tree( $tree, $head, $prefix ) {
		$prefix = trim( (string) $prefix, '/' );
		if ( '' === $prefix ) {
			return $tree;
		}

		$folder = self::folder_tree( $tree, $prefix );
		if ( is_wp_error( $folder ) ) {
			return $folder;
		}

		if ( '' === $folder ) {
			// The folder did not exist in that export, so rolling back means
			// removing it. An empty tree expresses that in one entry.
			$empty = self::request( 'POST', self::repo_path( '/git/trees' ), array( 'tree' => array() ) );
			if ( is_wp_error( $empty ) ) {
				return $empty;
			}
			$folder = isset( $empty['sha'] ) ? (string) $empty['sha'] : '';
			if ( '' === $folder ) {
				return new WP_Error( 'aouwal_github_tree', __( 'GitHub did not return a tree for the folder rollback.', 'aouwal-static-site-export' ) );
			}
		}

		$commit = self::request( 'GET', self::repo_path( '/git/commits/' . $head ) );
		if ( is_wp_error( $commit ) ) {
			return $commit;
		}

		$current = isset( $commit['tree']['sha'] ) ? (string) $commit['tree']['sha'] : '';
		if ( '' === $current ) {
			return new WP_Error( 'aouwal_github_tree', __( 'GitHub did not return the current tree of the branch.', 'aouwal-static-site-export' ) );
		}

		$rebuilt = self::request(
			'POST',
			self::repo_path( '/git/trees' ),
			array(
				'base_tree' => $current,
				'tree'      => array(
					array(
						'path' => $prefix,
						'mode' => '040000',
						'type' => 'tree',
						'sha'  => $folder,
					),
				),
			)
		);
		if ( is_wp_error( $rebuilt ) ) {
			return $rebuilt;
		}

		return isset( $rebuilt['sha'] ) ? (string) $rebuilt['sha'] : '';
	}

	/**
	 * Re-push an old export for a publication without a usable tree.
	 *
	 * Pruning is deliberately left alone here. Deleting every remote file that
	 * is not in the export would also remove files the repository owns, such as
	 * a README, so a fallback rollback keeps them and says so instead.
	 *
	 * @param string $job_id Job ID of the publication.
	 * @param string $prefix Message prepended to the push result.
	 * @return array Result row.
	 */
	protected static function repush_export( $job_id, $prefix ) {
		$result = self::deploy_github( $job_id );

		if ( ! empty( $result['ok'] ) ) {
			$result['message'] = $prefix . $result['message'];
		}

		return $result;
	}

	/**
	 * Roll Cloudflare Pages back to a previous deployment.
	 *
	 * @param array $pub Publication row.
	 * @param array $job Job data.
	 * @return array Result row.
	 */
	protected static function rollback_cloudflare( array $pub, array $job ) {
		$ref = isset( $pub['reference'] ) ? (string) $pub['reference'] : '';
		if ( '' !== $ref ) {
			$response = self::cloudflare_request(
				'POST',
				self::cloudflare_project_path( '/deployments/' . rawurlencode( $ref ) . '/rollback' )
			);
			if ( ! is_wp_error( $response ) ) {
				$deployed          = isset( $response['result'] ) && is_array( $response['result'] ) ? $response['result'] : array();
				$result            = self::result( 'cloudflare' );
				$result['ok']      = true;
				$result['commit']  = $ref;
				$result['url']     = isset( $deployed['url'] ) ? (string) $deployed['url'] : ( isset( $pub['url'] ) ? (string) $pub['url'] : '' );
				$result['message'] = sprintf(
					/* translators: 1: Pages project name, 2: deployment URL. */
					__( 'Rolled Cloudflare Pages project %1$s back to the previous deployment. %2$s', 'aouwal-static-site-export' ),
					(string) self::get( 'cloudflare_project', '' ),
					$result['url']
				);
				return $result;
			}
		}

		$result = self::deploy_cloudflare( (string) $job['id'] );
		if ( ! empty( $result['ok'] ) ) {
			$result['message'] = __( 'Cloudflare has no native rollback for that deployment, so the old export was uploaded again. ', 'aouwal-static-site-export' ) . $result['message'];
		}
		return $result;
	}

	/**
	 * Roll Netlify back to a previous deploy.
	 *
	 * @param array $pub Publication row.
	 * @param array $job Job data.
	 * @return array Result row.
	 */
	protected static function rollback_netlify( array $pub, array $job ) {
		$ref = isset( $pub['reference'] ) ? (string) $pub['reference'] : '';
		if ( '' !== $ref ) {
			$response = self::netlify_request(
				'POST',
				'/sites/' . rawurlencode( (string) self::get( 'netlify_site_id', '' ) ) . '/deploys/' . rawurlencode( $ref ) . '/restore'
			);
			if ( ! is_wp_error( $response ) ) {
				$result            = self::result( 'netlify' );
				$result['ok']      = true;
				$result['commit']  = $ref;
				$result['url']     = isset( $response['ssl_url'] ) ? (string) $response['ssl_url'] : ( isset( $pub['url'] ) ? (string) $pub['url'] : '' );
				$result['message'] = sprintf(
					/* translators: 1: Netlify site ID, 2: deploy URL. */
					__( 'Rolled Netlify site %1$s back to the previous deploy. %2$s', 'aouwal-static-site-export' ),
					(string) self::get( 'netlify_site_id', '' ),
					$result['url']
				);
				return $result;
			}
		}

		$result = self::deploy_netlify( (string) $job['id'] );
		if ( ! empty( $result['ok'] ) ) {
			$result['message'] = __( 'Netlify has no native rollback for that deploy, so the old export was uploaded again. ', 'aouwal-static-site-export' ) . $result['message'];
		}
		return $result;
	}

	/**
	 * Remove publication rows for a deleted export.
	 *
	 * @param string $job_id Job ID.
	 * @return int Number of rows removed.
	 */
	public static function forget_job( $job_id ) {
		$all = get_option( self::PUB_OPTION, array() );
		if ( ! is_array( $all ) ) {
			return 0;
		}

		$removed = 0;
		foreach ( $all as $id => $row ) {
			if ( is_array( $row ) && isset( $row['job_id'] ) && (string) $row['job_id'] === (string) $job_id ) {
				unset( $all[ $id ] );
				++$removed;
			}
		}

		if ( $removed ) {
			update_option( self::PUB_OPTION, $all, false );
		}
		return $removed;
	}

	/**
	 * Registered deployment targets.
	 *
	 * One place decides the order, label, configuration check, test method and
	 * deploy method for every target. Adding a target means one entry here plus
	 * its settings and methods.
	 *
	 * @return array<string,array{label:string,description:string,configured:string,summary:string,test:string,deploy:string,keys:string[]}>
	 */
	public static function targets() {
		$targets = array(
			'github'     => array(
				'label'       => __( 'GitHub', 'aouwal-static-site-export' ),
				'description' => __( 'Push the export to a GitHub repository with one commit per deployment.', 'aouwal-static-site-export' ),
				'configured'  => 'github_configured',
				'summary'     => 'github_summary',
				'test'        => 'test_github',
				'deploy'      => 'deploy_github',
				'keys'        => array( 'github_owner', 'github_repo', 'github_branch', 'github_token' ),
			),
			'cloudflare' => array(
				'label'       => __( 'Cloudflare Pages', 'aouwal-static-site-export' ),
				'description' => __( 'Upload the export to a Cloudflare Pages project with the direct upload API.', 'aouwal-static-site-export' ),
				'configured'  => 'cloudflare_configured',
				'summary'     => 'cloudflare_summary',
				'test'        => 'test_cloudflare',
				'deploy'      => 'deploy_cloudflare',
				'keys'        => array( 'cloudflare_account_id', 'cloudflare_project', 'cloudflare_token' ),
			),
			'netlify'    => array(
				'label'       => __( 'Netlify', 'aouwal-static-site-export' ),
				'description' => __( 'Upload only the files Netlify does not already have, then publish them atomically.', 'aouwal-static-site-export' ),
				'configured'  => 'netlify_configured',
				'summary'     => 'netlify_summary',
				'test'        => 'test_netlify',
				'deploy'      => 'deploy_netlify',
				'keys'        => array( 'netlify_site_id', 'netlify_token' ),
			),
			'rest'       => array(
				'label'       => __( 'Generic REST API', 'aouwal-static-site-export' ),
				'description' => __( 'Send a JSON manifest, the finished ZIP or a custom JSON body to your own endpoint.', 'aouwal-static-site-export' ),
				'configured'  => array( 'AOUWAL_REST_Target', 'configured' ),
				'summary'     => array( 'AOUWAL_REST_Target', 'summary' ),
				'test'        => array( 'AOUWAL_REST_Target', 'test' ),
				'deploy'      => array( 'AOUWAL_REST_Target', 'deploy' ),
				'keys'        => array( 'rest_url', 'rest_method', 'rest_auth', 'rest_token', 'rest_headers', 'rest_payload' ),
			),
		);

		return apply_filters( 'aouwal_deploy_targets', $targets );
	}

	/**
	 * Resolve a target callback.
	 *
	 * Built-in targets use a method name on this class. A target added through
	 * the aouwal_deploy_targets filter may use any callable, such as an array
	 * or a closure from another plugin.
	 *
	 * @param string|callable $value Callback.
	 * @return callable
	 */
	protected static function callable_for( $value ) {
		if ( is_string( $value ) ) {
			return array( __CLASS__, $value );
		}

		return $value;
	}

	/**
	 * Deployment targets that are planned but not available yet.
	 *
	 * Shown on the Deploy screen as disabled cards, so a visitor can see what is
	 * coming and follow the issue. They are not part of targets(), so no
	 * settings, connection test or deployment can reach them.
	 *
	 * @return array[]
	 */
	public static function planned_targets() {
		return array(
			's3'         => array(
				'label'       => __( 'Amazon S3', 'aouwal-static-site-export' ),
				'description' => __( 'Upload the export to an S3 bucket, comparing files so unchanged objects are not sent again.', 'aouwal-static-site-export' ),
			),
			'cloudfront' => array(
				'label'       => __( 'Amazon CloudFront', 'aouwal-static-site-export' ),
				'description' => __( 'Invalidate a CloudFront distribution in front of the bucket after each deployment.', 'aouwal-static-site-export' ),
			),
			'r2'         => array(
				'label'       => __( 'Cloudflare R2', 'aouwal-static-site-export' ),
				'description' => __( 'Store the export in an R2 bucket through the S3-compatible API and purge the connected cache.', 'aouwal-static-site-export' ),
			),
			'bunny'      => array(
				'label'       => __( 'Bunny Storage', 'aouwal-static-site-export' ),
				'description' => __( 'Upload to a Bunny storage zone and purge the pull zone after the upload.', 'aouwal-static-site-export' ),
			),
			'vercel'     => array(
				'label'       => __( 'Vercel', 'aouwal-static-site-export' ),
				'description' => __( 'Create a production or preview deployment and point an alias at it.', 'aouwal-static-site-export' ),
			),
			'sftp'       => array(
				'label'       => __( 'SFTP', 'aouwal-static-site-export' ),
				'description' => __( 'Send changed files to any SFTP server with key or password authentication.', 'aouwal-static-site-export' ),
			),
		);
	}

	/**
	 * Short destination line for a target card.
	 *
	 * @param string $target Target key.
	 * @return string
	 */
	public static function summary( $target ) {
		$targets = self::targets();
		if ( ! isset( $targets[ $target ]['summary'] ) ) {
			return '';
		}
		$summary = call_user_func( self::callable_for( $targets[ $target ]['summary'] ) );
		return is_string( $summary ) ? $summary : '';
	}

	/**
	 * Enabled and configured state for one target.
	 *
	 * @param string $target Target key.
	 * @return array{state:string,label:string}
	 */
	public static function status( $target ) {
		$targets = self::targets();
		if ( ! isset( $targets[ $target ] ) ) {
			return array(
				'state' => 'off',
				'label' => __( 'Off', 'aouwal-static-site-export' ),
			);
		}

		$check   = self::check( $target );
		$enabled = (bool) self::get( $target . '_enabled' );
		$ready   = (bool) call_user_func( self::callable_for( $targets[ $target ]['configured'] ) );

		// A failed connection test outranks every other state: the saved values
		// are known to be wrong, so the card must not look healthy.
		if ( $check && empty( $check['ok'] ) ) {
			return array(
				'state' => 'bad',
				'label' => __( 'Bad configuration', 'aouwal-static-site-export' ),
			);
		}

		if ( $enabled && $ready ) {
			return array(
				'state' => 'on',
				'label' => __( 'Enabled', 'aouwal-static-site-export' ),
			);
		}
		if ( $enabled ) {
			return array(
				'state' => 'warn',
				'label' => __( 'Not configured', 'aouwal-static-site-export' ),
			);
		}
		if ( $ready ) {
			return array(
				'state' => 'ready',
				'label' => __( 'Ready', 'aouwal-static-site-export' ),
			);
		}

		return array(
			'state' => 'off',
			'label' => __( 'Off', 'aouwal-static-site-export' ),
		);
	}

	/**
	 * Last connection test result per target.
	 *
	 * @return array<string,array{ok:bool,message:string,time:int,fingerprint:string}>
	 */
	public static function checks() {
		$stored = get_option( self::CHECK_OPTION, array() );
		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * Last connection test result for one target.
	 *
	 * @param string $target Target key.
	 * @return array{ok:bool,message:string,time:int,fingerprint:string}|null
	 */
	public static function check( $target ) {
		$checks = self::checks();
		if ( ! isset( $checks[ $target ] ) || ! is_array( $checks[ $target ] ) ) {
			return null;
		}

		return wp_parse_args(
			$checks[ $target ],
			array(
				'ok'          => false,
				'message'     => '',
				'time'        => 0,
				'fingerprint' => '',
			)
		);
	}

	/**
	 * Record the outcome of a connection test.
	 *
	 * The fingerprint binds the result to the exact values that were tested,
	 * so changing a credential invalidates it and forces another test.
	 *
	 * @param string $target      Target key.
	 * @param bool   $ok          Whether the test succeeded.
	 * @param string $message     Result message.
	 * @param string $fingerprint Hash of the tested values.
	 * @return void
	 */
	public static function record_check( $target, $ok, $message, $fingerprint = '' ) {
		$checks = self::checks();

		$checks[ $target ] = array(
			'ok'          => (bool) $ok,
			'message'     => (string) $message,
			'time'        => time(),
			'fingerprint' => (string) $fingerprint,
		);

		update_option( self::CHECK_OPTION, $checks, false );
	}

	/**
	 * Forget the stored test result for one target.
	 *
	 * @param string $target Target key.
	 * @return void
	 */
	public static function clear_check( $target ) {
		$checks = self::checks();
		if ( ! isset( $checks[ $target ] ) ) {
			return;
		}

		unset( $checks[ $target ] );
		update_option( self::CHECK_OPTION, $checks, false );
	}

	/**
	 * Hash of the connection values in one form submission.
	 *
	 * Only the fields a connection test actually reads are hashed, so toggling
	 * automatic deployment does not force another test. The same request data
	 * reaches both the test and the save, so the hash is stable between them.
	 *
	 * @param string $target Target key.
	 * @param array  $input  Raw submitted values, already unslashed.
	 * @return string
	 */
	public static function fingerprint( $target, array $input ) {
		$targets = self::targets();
		if ( ! isset( $targets[ $target ]['keys'] ) ) {
			return '';
		}

		$keys   = $targets[ $target ]['keys'];
		$keys[] = $target . '_clear';

		$row = array();
		foreach ( $keys as $key ) {
			$row[ $key ] = isset( $input[ $key ] ) ? trim( (string) $input[ $key ] ) : '';
		}
		ksort( $row );

		return md5( (string) wp_json_encode( $row ) );
	}

	/**
	 * Whether a submission leaves the connection values as they are stored.
	 *
	 * A blank token field keeps the saved token, so only a typed token or the
	 * clear checkbox counts as a change.
	 *
	 * @param string $target   Target key.
	 * @param array  $input    Raw submitted values.
	 * @param array  $stored   Stored values.
	 * @return bool
	 */
	protected static function connection_unchanged( $target, array $input, array $stored ) {
		$targets = self::targets();
		if ( ! isset( $targets[ $target ]['keys'] ) ) {
			return false;
		}

		if ( ! empty( $input[ $target . '_clear' ] ) ) {
			return false;
		}

		foreach ( $targets[ $target ]['keys'] as $key ) {
			if ( $target . '_token' === $key ) {
				if ( '' !== trim( (string) ( isset( $input[ $key ] ) ? $input[ $key ] : '' ) ) ) {
					return false;
				}
				continue;
			}

			$submitted = trim( (string) ( isset( $input[ $key ] ) ? $input[ $key ] : '' ) );
			$current   = trim( (string) ( isset( $stored[ $key ] ) ? $stored[ $key ] : '' ) );

			if ( $submitted !== $current ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Refuse a deployment save that no connection test verified.
	 *
	 * The browser disables Save until a test passes, but a form can still be
	 * submitted with Enter, so the same rule is enforced here. Returning the
	 * stored value leaves the option untouched and shows the reason.
	 *
	 * @param array $value     New settings.
	 * @param array $old_value Stored settings.
	 * @return array
	 */
	public static function guard_save( $value, $old_value ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- options.php verifies the settings nonce before this filter runs.
		$request = wp_unslash( $_POST );

		if ( ! isset( $request['option_page'], $request['aouwal_deploy'] ) ) {
			return $value;
		}
		if ( 'aouwal_deploy_group' !== sanitize_key( (string) $request['option_page'] ) ) {
			return $value;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by sanitize() before this filter runs.
		$input = $request['aouwal_deploy'];
		if ( ! is_array( $input ) ) {
			return $value;
		}

		$targets = self::targets();
		$scope   = isset( $input['_scope'] ) ? sanitize_key( (string) $input['_scope'] ) : '';
		if ( '' === $scope || ! isset( $targets[ $scope ] ) ) {
			return $value;
		}

		$check = self::check( $scope );
		if ( $check && ! empty( $check['ok'] ) ) {
			// The tested values, exactly as they were submitted for the test.
			if ( '' !== $check['fingerprint'] && hash_equals( $check['fingerprint'], self::fingerprint( $scope, $input ) ) ) {
				return $value;
			}

			// A later save usually leaves the token field blank (it keeps the
			// stored token), so its hash differs from the tested one. The
			// connection is still the one that was verified as long as the
			// submitted connection values match what is stored.
			if ( self::connection_unchanged( $scope, $input, $old_value ) ) {
				return $value;
			}
		}

		// Saving values that are already stored cannot break anything.
		if ( is_array( $old_value ) && is_array( $value ) ) {
			$new = $value;
			$old = $old_value;
			ksort( $new );
			ksort( $old );
			if ( $new === $old ) {
				return $value;
			}
		}

		self::notice(
			'aouwal_deploy_untested',
			sprintf(
				/* translators: %s: deployment target name, such as GitHub or Netlify. */
				__( 'The %s settings were not saved. Run Test connection first, then save the values it verified.', 'aouwal-static-site-export' ),
				self::target_label( $scope )
			)
		);

		return $old_value;
	}

	/**
	 * Configured destination for GitHub, as owner/repository.
	 *
	 * @return string
	 */
	public static function github_summary() {
		$owner = (string) self::get( 'github_owner' );
		$repo  = (string) self::get( 'github_repo' );
		if ( '' === $owner || '' === $repo ) {
			return '';
		}
		return $owner . '/' . $repo . ( self::get( 'github_path' ) ? '/' . self::get( 'github_path' ) : '' );
	}

	/**
	 * Configured destination for Cloudflare Pages.
	 *
	 * @return string
	 */
	public static function cloudflare_summary() {
		return (string) self::get( 'cloudflare_project' );
	}

	/**
	 * Configured destination for Netlify.
	 *
	 * @return string
	 */
	public static function netlify_summary() {
		return (string) self::get( 'netlify_site_id' );
	}

	/**
	 * Human label for a target key.
	 *
	 * @param string $target Target key.
	 * @return string
	 */
	public static function target_label( $target ) {
		$targets = self::targets();
		return isset( $targets[ $target ] ) ? (string) $targets[ $target ]['label'] : (string) $target;
	}

	/**
	 * Targets that are enabled and ready to receive a deployment.
	 *
	 * Nothing is returned for a target that is switched off, so an opt-in
	 * setting is the only way a remote request can happen.
	 *
	 * @return string[]
	 */
	public static function enabled_targets() {
		$targets = array();
		foreach ( self::targets() as $key => $target ) {
			if ( self::get( $key . '_enabled' ) && call_user_func( self::callable_for( $target['configured'] ) ) ) {
				$targets[] = $key;
			}
		}
		return $targets;
	}

	/**
	 * Enabled targets that should run after every successful export.
	 *
	 * @return string[]
	 */
	public static function auto_targets() {
		$targets = array();
		foreach ( self::enabled_targets() as $target ) {
			if ( self::get( $target . '_on_export' ) ) {
				$targets[] = $target;
			}
		}
		return $targets;
	}

	/**
	 * Whether any target deploys automatically.
	 *
	 * @return bool
	 */
	public static function auto_enabled() {
		return ! empty( self::auto_targets() );
	}

	/**
	 * Test one deployment target.
	 *
	 * When values are passed the test runs against those values instead of the
	 * saved ones, so a token can be checked before it is stored. Either way the
	 * result is recorded, which is what makes a failure visible as a bad
	 * configuration instead of a silent no-op.
	 *
	 * @param string     $target Target key.
	 * @param array|null $values Raw submitted values, or null for the stored settings.
	 * @return array Result row with target, ok and message.
	 */
	public static function test_target( $target, $values = null ) {
		$map = self::targets();
		if ( ! isset( $map[ $target ] ) ) {
			return array(
				'target'  => (string) $target,
				'ok'      => false,
				'message' => __( 'Unknown deployment target.', 'aouwal-static-site-export' ),
			);
		}

		$previous = self::$preview;
		$posted   = is_array( $values );
		if ( $posted ) {
			self::$preview = self::sanitize( array_merge( $values, array( '_scope' => $target ) ) );
		}

		$test       = call_user_func( self::callable_for( $map[ $target ]['test'] ) );
		$error_code = is_wp_error( $test ) ? $test->get_error_code() : '';

		$ok      = ! is_wp_error( $test );
		$message = $ok
			? ( isset( $test['message'] ) ? (string) $test['message'] : '' )
			: $test->get_error_message();

		// A rate limit says nothing about the saved configuration, so it must
		// not replace a passing check with "Bad configuration".
		if ( 'aouwal_github_rate_limit' !== $error_code ) {
			self::record_check( $target, $ok, $message, $posted ? self::fingerprint( $target, $values ) : '' );
		}

		// Read the pill while the tested values are still in effect, so a
		// verified form shows the state it will have once saved.
		$status        = self::status( $target );
		self::$preview = $previous;

		return array(
			'target'  => (string) $target,
			'ok'      => $ok,
			'message' => $message,
			'status'  => $status,
		);
	}

	/**
	 * Transient key of the deployment lock for one job.
	 *
	 * @param string $job_id Job ID.
	 * @return string
	 */
	protected static function lock_key( $job_id ) {
		return 'aouwal_deploy_' . preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $job_id ) );
	}

	/**
	 * Whether a deployment for this export is running right now.
	 *
	 * @param string $job_id Job ID.
	 * @return bool
	 */
	public static function is_deploying( $job_id ) {
		return (bool) get_transient( self::lock_key( $job_id ) );
	}

	/**
	 * Extend the deployment lock while the run is still active.
	 *
	 * Called between targets, after a file scan and on every outbound request.
	 * The throttle keeps an option write out of the hot path for a deployment
	 * with thousands of files.
	 *
	 * @param bool $force Refresh even when the last refresh is recent.
	 * @return void
	 */
	protected static function touch_lock( $force = false ) {
		if ( '' === self::$lock_job ) {
			return;
		}

		$now = time();
		if ( ! $force && $now - self::$lock_at < 60 ) {
			return;
		}

		set_transient( self::lock_key( self::$lock_job ), 1, self::LOCK_TTL );
		self::$lock_at = $now;
	}

	/**
	 * Transient key of the deployment progress record for one job.
	 *
	 * @param string $job_id Job ID.
	 * @return string
	 */
	protected static function progress_key( $job_id ) {
		return 'aouwal_deploy_progress_' . preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $job_id ) );
	}

	/**
	 * Record deployment progress for polling clients.
	 *
	 * Writes are throttled so a deployment with thousands of files does not
	 * turn every uploaded blob into an option write; stage changes pass
	 * $force = true. Percent is scaled across every target in the run so the
	 * progress bar covers the whole deployment, not just the current host.
	 *
	 * @param string $job_id  Job ID.
	 * @param int    $percent Percent of the current target (0-100).
	 * @param string $message Human readable status line.
	 * @param string $state   running, done or error.
	 * @param bool   $force   Write even when the throttle window has not passed.
	 * @return void
	 */
	public static function set_progress( $job_id, $percent, $message, $state = 'running', $force = false ) {
		$job_id = (string) $job_id;
		if ( '' === $job_id ) {
			return;
		}
		$now = microtime( true );
		if ( ! $force && 'running' === $state && $now - self::$progress_at < 0.4 ) {
			return;
		}
		self::$progress_at = $now;

		$percent = max( 0, min( 100, (int) $percent ) );
		$count   = max( 1, (int) self::$progress_count );
		$index   = max( 0, min( $count - 1, (int) self::$progress_index ) );
		$overall = (int) round( ( ( $index + ( $percent / 100 ) ) / $count ) * 100 );
		$key     = self::progress_key( $job_id );
		if ( self::$progress_started <= 0 ) {
			self::$progress_started = time();
		}
		$started = self::$progress_started;

		set_transient(
			$key,
			array(
				'job'     => $job_id,
				'percent' => $overall,
				'message' => (string) $message,
				'state'   => (string) $state,
				'started' => $started,
				'updated' => time(),
			),
			self::PROGRESS_TTL
		);
	}

	/**
	 * Latest deployment progress for a job.
	 *
	 * @param string $job_id Job ID.
	 * @return array
	 */
	public static function get_progress( $job_id ) {
		$stored = get_transient( self::progress_key( $job_id ) );

		return array_merge(
			array(
				'job'     => (string) $job_id,
				'percent' => 0,
				'message' => '',
				'state'   => 'idle',
				'started' => 0,
				'updated' => 0,
			),
			is_array( $stored ) ? $stored : array()
		);
	}

	/**
	 * Remove a stored progress record.
	 *
	 * @param string $job_id Job ID.
	 * @return void
	 */
	public static function clear_progress( $job_id ) {
		delete_transient( self::progress_key( $job_id ) );
	}

	/**
	 * Deploy a finished export to the requested targets.
	 *
	 * @param string     $job_id  Job ID.
	 * @param array|null $targets Target keys, or null for every enabled target.
	 * @return array[] One result row per target.
	 */
	public static function deploy_job( $job_id, $targets = null ) {
		$enabled = self::enabled_targets();
		if ( null === $targets ) {
			$targets = $enabled;
		}
		$targets = array_values( array_intersect( (array) $targets, $enabled ) );
		if ( empty( $targets ) ) {
			return array();
		}

		$exporter = new AOUWAL_Exporter();
		$job      = $exporter->get_job( $job_id );
		if ( ! $job ) {
			return array( self::fail_result( 'deploy', __( 'Export job not found.', 'aouwal-static-site-export' ) ) );
		}

		if ( class_exists( 'AOUWAL_Environment' ) ) {
			$job_env     = AOUWAL_Environment::job_environment( (array) $job );
			$current_env = AOUWAL_Environment::deploy_environment();
			if ( $job_env !== $current_env ) {
				return array(
					self::fail_result(
						'deploy',
						sprintf(
							/* translators: 1: build environment, 2: active environment. */
							__( 'This export was built for %1$s. Switch the active environment to %1$s, or promote the build to %2$s before deploying.', 'aouwal-static-site-export' ),
							AOUWAL_Environment::label( $job_env ),
							AOUWAL_Environment::label( $current_env )
						)
					),
				);
			}
		}

		$lock = self::lock_key( $job_id );
		if ( get_transient( $lock ) ) {
			return array(
				self::fail_result(
					'deploy',
					__( 'A deployment for this export is already running. It releases automatically when the run finishes; if the request timed out, retry in a few minutes.', 'aouwal-static-site-export' )
				),
			);
		}

		// A first deployment uploads one blob per file. That regularly runs
		// longer than the PHP execution limit on a large export, and a killed
		// request would leave the lock and an unrecorded result behind.
		if ( function_exists( 'set_time_limit' ) ) {
			// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged,WordPress.PHP.NoSilencedErrors.Discouraged -- Disabled on some hosts; the run still proceeds. A first deploy can outlast the default execution limit.
			@set_time_limit( 0 );
		}

		set_transient( $lock, 1, self::LOCK_TTL );

		self::$lock_job = (string) $job_id;
		self::$lock_at  = time();

		// A fatal error or a PHP timeout still runs shutdown functions. Without
		// this the lock would outlive the request and block the next deployment
		// for the full TTL, with no run behind it.
		$lock_job = (string) $job_id;
		register_shutdown_function(
			static function () use ( $lock, $lock_job ) {
				if ( self::$lock_job === $lock_job ) {
					delete_transient( $lock );
					$progress = self::get_progress( $lock_job );
					if ( 'running' === $progress['state'] ) {
						self::set_progress( $lock_job, 100, __( 'The deployment stopped before it finished. Check the PHP error log, then deploy again.', 'aouwal-static-site-export' ), 'error', true );
					}
					self::$lock_job = '';
					self::$lock_at  = 0;
				}
			}
		);

		$results                = array();
		$map                    = self::targets();
		self::$progress_count   = max( 1, count( $targets ) );
		self::$progress_index   = 0;
		self::$progress_at      = 0.0;
		self::$progress_started = time();
		self::clear_progress( $job_id );
		self::set_progress(
			$job_id,
			0,
			sprintf(
				/* translators: %s: deployment target name, such as GitHub. */
				__( 'Starting deployment to %s…', 'aouwal-static-site-export' ),
				self::target_label( (string) $targets[0] )
			),
			'running',
			true
		);
		foreach ( $targets as $target ) {
			if ( isset( $map[ $target ] ) ) {
				self::touch_lock( true );
				$results[] = call_user_func( self::callable_for( $map[ $target ]['deploy'] ), $job_id );
			}
			++self::$progress_index;
		}

		delete_transient( $lock );

		$all_ok  = true;
		$failure = '';
		foreach ( $results as $row ) {
			if ( empty( $row['ok'] ) ) {
				$all_ok = false;
				if ( '' === $failure && ! empty( $row['message'] ) ) {
					$failure = (string) $row['message'];
				}
			}
		}
		self::$progress_index = 0;
		self::$progress_count = 1;
		if ( $all_ok ) {
			self::set_progress( $job_id, 100, __( 'Deployment complete.', 'aouwal-static-site-export' ), 'done', true );
		} else {
			self::set_progress( $job_id, 100, '' !== $failure ? $failure : __( 'Deployment failed.', 'aouwal-static-site-export' ), 'error', true );
		}

		self::$lock_job = '';
		self::$lock_at  = 0;

		do_action( 'aouwal_deploy_finished', $job_id, $results );

		return $results;
	}

	/**
	 * Deployment targets reported by the last run of a job.
	 *
	 * @param array $job Job data.
	 * @return array[]
	 */
	public static function last_results( array $job ) {
		return ( ! empty( $job['deploy'] ) && is_array( $job['deploy'] ) ) ? $job['deploy'] : array();
	}

	/**
	 * Test every enabled target.
	 *
	 * @return array[] Result rows with target, ok and message.
	 */
	public static function test_targets() {
		$results = array();
		$map     = self::targets();
		foreach ( self::enabled_targets() as $target ) {
			if ( ! isset( $map[ $target ] ) ) {
				continue;
			}
			$test = call_user_func( self::callable_for( $map[ $target ]['test'] ) );

			if ( is_wp_error( $test ) ) {
				$message   = $test->get_error_message();
				$results[] = array(
					'target'  => $target,
					'ok'      => false,
					'message' => $message,
				);
			} else {
				$message   = isset( $test['message'] ) ? (string) $test['message'] : '';
				$results[] = array(
					'target'  => $target,
					'ok'      => true,
					'message' => $message,
				);
			}

			self::record_check( $target, ! is_wp_error( $test ), $message );
		}
		return $results;
	}

	/**
	 * Verify a GitHub account and list the repositories its token can use.
	 *
	 * The connection wizard asks for a username and a token before the
	 * repository is known, so this runs the account half of the check: who the
	 * token belongs to and which repositories it can reach. The chosen
	 * repository is verified later by test_github().
	 *
	 * @param array $values Raw form values.
	 * @return array|WP_Error Array with login and repos, or an error.
	 */
	public static function github_account( array $values ) {
		$previous      = self::$preview;
		self::$preview = self::sanitize( array_merge( $values, array( '_scope' => 'github' ) ) );

		$result        = self::github_repositories();
		self::$preview = $previous;

		return $result;
	}

	/**
	 * Repositories the stored token can see, cached for five minutes.
	 *
	 * @return array|WP_Error
	 */
	protected static function github_repositories() {
		$token = self::token();
		if ( '' === $token ) {
			return new WP_Error( 'aouwal_github_token', __( 'Add a GitHub access token first.', 'aouwal-static-site-export' ) );
		}

		$cache  = 'aouwal_github_repos_' . md5( $token );
		$cached = get_transient( $cache );
		if ( is_array( $cached ) && isset( $cached['repos'] ) ) {
			return $cached;
		}

		$user = self::request( 'GET', '/user' );
		if ( is_wp_error( $user ) ) {
			return $user;
		}

		$repos = array();
		for ( $page = 1; $page <= 5; $page++ ) {
			$batch = self::request(
				'GET',
				'/user/repos?per_page=100&sort=updated&affiliation=owner,collaborator,organization_member&page=' . $page
			);
			if ( is_wp_error( $batch ) ) {
				return $batch;
			}
			if ( ! is_array( $batch ) || empty( $batch ) ) {
				break;
			}

			foreach ( $batch as $row ) {
				if ( ! is_array( $row ) || empty( $row['full_name'] ) ) {
					continue;
				}

				$repos[] = array(
					'full_name'      => (string) $row['full_name'],
					'private'        => ! empty( $row['private'] ),
					'default_branch' => isset( $row['default_branch'] ) ? (string) $row['default_branch'] : 'main',
					'can_push'       => isset( $row['permissions']['push'] ) ? (bool) $row['permissions']['push'] : true,
				);
			}

			if ( count( $batch ) < 100 ) {
				break;
			}
		}

		usort(
			$repos,
			function ( $a, $b ) {
				return strcasecmp( (string) $a['full_name'], (string) $b['full_name'] );
			}
		);

		$result = array(
			'login' => isset( $user['login'] ) ? (string) $user['login'] : '',
			'repos' => $repos,
		);

		set_transient( $cache, $result, 5 * MINUTE_IN_SECONDS );

		return $result;
	}

	/**
	 * Verify the token can read the repository and the target branch.
	 *
	 * @return array|WP_Error
	 */
	public static function test_github() {
		if ( ! self::github_configured() ) {
			return new WP_Error(
				'aouwal_github_config',
				__( 'Add the repository owner, the repository name and a token first.', 'aouwal-static-site-export' )
			);
		}

		$repo = self::request( 'GET', self::repo_path() );
		if ( is_wp_error( $repo ) ) {
			return $repo;
		}

		$branch = (string) self::get( 'github_branch', 'main' );
		$ref    = self::request( 'GET', self::repo_path( '/git/ref/heads/' . self::encode_ref( $branch ) ) );
		$exists = ! is_wp_error( $ref );
		if ( ! $exists && 404 !== self::error_status( $ref ) ) {
			return $ref;
		}

		$head     = ( $exists && ! empty( $ref['object']['sha'] ) ) ? (string) $ref['object']['sha'] : '';
		$full     = isset( $repo['full_name'] ) ? (string) $repo['full_name'] : self::repo_slug();
		$default  = isset( $repo['default_branch'] ) ? (string) $repo['default_branch'] : '';
		$can_push = isset( $repo['permissions']['push'] ) ? (bool) $repo['permissions']['push'] : true;

		// permissions.push describes the account's role, not the scope of a
		// fine-grained token, so it cannot prove a deployment will be allowed.
		// One throwaway blob settles it. Writing it needs Contents: write, and
		// the content is fixed, so GitHub's content-addressed storage returns
		// the same SHA on every test instead of accumulating objects.
		$write = self::request(
			'POST',
			self::repo_path( '/git/blobs' ),
			array(
				'content'  => 'Aouwal Static Site Export write check',
				'encoding' => 'utf8',
			)
		);
		if ( is_wp_error( $write ) ) {
			return new WP_Error(
				'aouwal_github_write',
				sprintf(
					/* translators: 1: repository name, 2: GitHub error text. */
					__( 'This token can read %1$s but cannot write to it, so a deployment would fail at the first file. Grant Contents: read and write on the repository. GitHub said: %2$s', 'aouwal-static-site-export' ),
					$full,
					self::error_message( $write )
				)
			);
		}

		if ( $exists ) {
			/* translators: 1: repository name, 2: branch name. */
			$message = sprintf( __( 'Connected to %1$s. Branch %2$s exists.', 'aouwal-static-site-export' ), $full, $branch );
		} else {
			/* translators: 1: repository name, 2: branch name. */
			$message = sprintf( __( 'Connected to %1$s. Branch %2$s does not exist yet and will be created on the first deployment.', 'aouwal-static-site-export' ), $full, $branch );
		}
		$message .= ' ' . __( 'Read and write access verified.', 'aouwal-static-site-export' );

		return array(
			'repo'           => $full,
			'private'        => ! empty( $repo['private'] ),
			'default_branch' => $default,
			'branch'         => $branch,
			'branch_exists'  => $exists,
			'head'           => $head,
			'can_push'       => $can_push,
			'message'        => $message,
		);
	}

	/**
	 * Verify the Cloudflare token can read the Pages project.
	 *
	 * @return array|WP_Error
	 */
	public static function test_cloudflare() {
		if ( ! self::cloudflare_configured() ) {
			return new WP_Error(
				'aouwal_cloudflare_config',
				__( 'Add the Cloudflare account ID, the Pages project name and an API token first.', 'aouwal-static-site-export' )
			);
		}

		$response = self::cloudflare_request( 'GET', self::cloudflare_project_path() );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$project = isset( $response['result'] ) && is_array( $response['result'] ) ? $response['result'] : array();
		$name    = isset( $project['name'] ) ? (string) $project['name'] : (string) self::get( 'cloudflare_project', '' );
		$branch  = isset( $project['production_branch'] ) ? (string) $project['production_branch'] : '';
		$sub     = isset( $project['subdomain'] ) ? (string) $project['subdomain'] : '';

		/* translators: 1: Pages project name, 2: production branch. */
		$message = sprintf( __( 'Connected to Cloudflare Pages project %1$s (production branch %2$s).', 'aouwal-static-site-export' ), $name, $branch );
		$host    = (string) $sub;
		if ( '' !== $host && ! preg_match( '/\.pages\.dev$/i', $host ) ) {
			$host .= '.pages.dev';
		}
		if ( '' !== $host ) {
			/* translators: %s: pages.dev hostname. */
			$message .= ' ' . sprintf( __( 'Preview URL: https://%s.', 'aouwal-static-site-export' ), $host );
		}
		if ( ! empty( $project['source'] ) ) {
			$message .= ' ' . __( 'This project is connected to Git, so direct uploads are not supported. Use the GitHub target instead.', 'aouwal-static-site-export' );
		}

		return array(
			'project'           => $name,
			'production_branch' => $branch,
			'subdomain'         => $sub,
			'message'           => $message,
		);
	}

	/**
	 * Verify a Cloudflare account and list its Pages projects.
	 *
	 * The connection wizard asks for the account ID and token before a project
	 * is known, so this runs the account half of the check: whether the token
	 * works and which projects it can deploy.
	 *
	 * @param array $values Raw form values.
	 * @return array|WP_Error Array with account and projects, or an error.
	 */
	public static function cloudflare_account( array $values ) {
		$previous      = self::$preview;
		self::$preview = self::sanitize( array_merge( $values, array( '_scope' => 'cloudflare' ) ) );

		$result        = self::cloudflare_projects();
		self::$preview = $previous;

		return $result;
	}

	/**
	 * Pages projects the stored credentials can see, cached for five minutes.
	 *
	 * @return array|WP_Error
	 */
	protected static function cloudflare_projects() {
		$account = (string) self::get( 'cloudflare_account_id', '' );
		if ( '' === $account ) {
			return new WP_Error( 'aouwal_cloudflare_account', __( 'Add the Cloudflare account ID first.', 'aouwal-static-site-export' ) );
		}

		$token = self::cloudflare_token();
		if ( '' === $token ) {
			return new WP_Error( 'aouwal_cloudflare_token', __( 'Add a Cloudflare API token first.', 'aouwal-static-site-export' ) );
		}

		$cache  = 'aouwal_cloudflare_projects_' . md5( $token . '|' . $account );
		$cached = get_transient( $cache );
		if ( is_array( $cached ) && isset( $cached['projects'] ) ) {
			return $cached;
		}

		// A Pages-scoped token cannot read /accounts/{id} (that needs Account
		// read), so the project list itself is the proof that it works.
		$projects = array();
		$name     = $account;
		for ( $page = 1; $page <= 5; $page++ ) {
			// The Pages API rejects per_page above its own limit, so ask for a
			// plain page and stop when a page comes back short.
			$batch = self::cloudflare_request(
				'GET',
				'/accounts/' . rawurlencode( $account ) . '/pages/projects?page=' . $page
			);
			if ( is_wp_error( $batch ) ) {
				return $batch;
			}

			$rows = isset( $batch['result'] ) && is_array( $batch['result'] ) ? $batch['result'] : array();
			if ( empty( $rows ) ) {
				break;
			}

			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) || empty( $row['name'] ) ) {
					continue;
				}

				$projects[] = array(
					'name'              => (string) $row['name'],
					'production_branch' => isset( $row['production_branch'] ) ? (string) $row['production_branch'] : '',
					'subdomain'         => isset( $row['subdomain'] ) ? (string) $row['subdomain'] : '',
					'git'               => ! empty( $row['source'] ),
				);
			}

			if ( count( $rows ) < 20 ) {
				break;
			}
		}

		usort(
			$projects,
			function ( $a, $b ) {
				return strcasecmp( $a['name'], $b['name'] );
			}
		);

		$result = array(
			'account'  => $name,
			'projects' => $projects,
			'count'    => count( $projects ),
		);

		set_transient( $cache, $result, 5 * MINUTE_IN_SECONDS );

		return $result;
	}

	/**
	 * Verify the Netlify token can read the site.
	 *
	 * @return array|WP_Error
	 */
	public static function test_netlify() {
		if ( ! self::netlify_configured() ) {
			return new WP_Error(
				'aouwal_netlify_config',
				__( 'Add the Netlify site ID and a personal access token first.', 'aouwal-static-site-export' )
			);
		}

		$response = self::netlify_request( 'GET', '/sites/' . rawurlencode( (string) self::get( 'netlify_site_id', '' ) ) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$name = isset( $response['name'] ) ? (string) $response['name'] : (string) self::get( 'netlify_site_id', '' );
		$url  = isset( $response['ssl_url'] ) ? (string) $response['ssl_url'] : ( isset( $response['url'] ) ? (string) $response['url'] : '' );

		/* translators: 1: Netlify site name, 2: site URL. */
		$message = sprintf( __( 'Connected to Netlify site %1$s (%2$s).', 'aouwal-static-site-export' ), $name, $url );

		return array(
			'site'    => $name,
			'url'     => $url,
			'message' => $message,
		);
	}

	/**
	 * Verify a Netlify token and list the sites it can publish to.
	 *
	 * The wizard asks for the token before a site is known, so this runs the
	 * account half of the check.
	 *
	 * @param array $values Raw form values.
	 * @return array|WP_Error Array with sites, or an error.
	 */
	public static function netlify_account( array $values ) {
		$previous      = self::$preview;
		self::$preview = self::sanitize( array_merge( $values, array( '_scope' => 'netlify' ) ) );

		$result        = self::netlify_sites();
		self::$preview = $previous;

		return $result;
	}

	/**
	 * Sites the stored token can publish to, cached for five minutes.
	 *
	 * @return array|WP_Error
	 */
	protected static function netlify_sites() {
		$token = self::netlify_token();
		if ( '' === $token ) {
			return new WP_Error( 'aouwal_netlify_token', __( 'Add a Netlify personal access token first.', 'aouwal-static-site-export' ) );
		}

		$cache  = 'aouwal_netlify_sites_' . md5( $token );
		$cached = get_transient( $cache );
		if ( is_array( $cached ) && isset( $cached['sites'] ) ) {
			return $cached;
		}

		$response = self::netlify_request( 'GET', '/sites?per_page=100' );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$rows  = (array) $response;
		$sites = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || empty( $row['id'] ) ) {
				continue;
			}

			$sites[] = array(
				'id'   => (string) $row['id'],
				'name' => isset( $row['name'] ) ? (string) $row['name'] : (string) $row['id'],
				'url'  => isset( $row['ssl_url'] ) ? (string) $row['ssl_url'] : ( isset( $row['url'] ) ? (string) $row['url'] : '' ),
			);
		}

		usort(
			$sites,
			function ( $a, $b ) {
				return strcasecmp( $a['name'], $b['name'] );
			}
		);

		$result = array(
			'sites' => $sites,
			'count' => count( $sites ),
		);

		set_transient( $cache, $result, 5 * MINUTE_IN_SECONDS );

		return $result;
	}

	/**
	 * Upload the export folder to Netlify.
	 *
	 * Uses Netlify's file digest deploy: a SHA1 manifest, the missing hashes
	 * from the deploy response, one upload per missing hash, then a state poll.
	 *
	 * @param string $job_id Job ID.
	 * @return array Result row.
	 */
	public static function deploy_netlify( $job_id ) {
		if ( ! self::netlify_configured() ) {
			return self::fail_result( 'netlify', __( 'Netlify is not configured. Add a site ID and a personal access token.', 'aouwal-static-site-export' ) );
		}

		$exporter = new AOUWAL_Exporter();
		$job      = $exporter->get_job( $job_id );
		if ( ! $job || empty( $job['output_dir'] ) ) {
			return self::fail_result( 'netlify', __( 'Export job not found.', 'aouwal-static-site-export' ) );
		}
		if ( AOUWAL_Exporter::PHASE_DONE !== $job['phase'] ) {
			return self::fail_result( 'netlify', __( 'Only a finished export can be deployed.', 'aouwal-static-site-export' ) );
		}

		$root = untrailingslashit( wp_normalize_path( (string) $job['output_dir'] ) );
		$fs   = AOUWAL_Writer::filesystem_instance();
		if ( ! $fs || ! $fs->is_dir( $root ) ) {
			return self::fail_result( 'netlify', __( 'The export files are missing. Run the export again.', 'aouwal-static-site-export' ) );
		}

		self::set_progress(
			$job_id,
			4,
			sprintf(
				/* translators: %s: deployment target name, such as Netlify. */
				__( 'Scanning export files for %s…', 'aouwal-static-site-export' ),
				self::target_label( 'netlify' )
			),
			'running',
			true
		);

		$files = array();
		self::scan_netlify_files( $fs, $root, '', $files );
		self::touch_lock( true );
		if ( empty( $files ) ) {
			return self::fail_result( 'netlify', __( 'The export folder is empty.', 'aouwal-static-site-export' ) );
		}

		self::set_progress( $job_id, 8, __( 'Preparing the Netlify upload…', 'aouwal-static-site-export' ), 'running', true );

		$manifest = array();
		$by_hash  = array();
		foreach ( $files as $relative => $file ) {
			$manifest[ '/' . $relative ] = $file['sha1'];
			if ( ! isset( $by_hash[ $file['sha1'] ] ) ) {
				$by_hash[ $file['sha1'] ] = $relative;
			}
		}

		$site_id = rawurlencode( (string) self::get( 'netlify_site_id', '' ) );
		$deploy  = self::netlify_request( 'POST', '/sites/' . $site_id . '/deploys', array( 'files' => $manifest ) );
		if ( is_wp_error( $deploy ) ) {
			return self::fail_result( 'netlify', self::netlify_error( $deploy ) );
		}

		$deploy_id = isset( $deploy['id'] ) ? (string) $deploy['id'] : '';
		if ( '' === $deploy_id ) {
			return self::fail_result( 'netlify', __( 'Netlify did not return a deploy ID.', 'aouwal-static-site-export' ) );
		}

		$required = isset( $deploy['required'] ) && is_array( $deploy['required'] ) ? array_values( array_filter( array_map( 'strval', $deploy['required'] ) ) ) : array();
		$uploaded = 0;
		$p_total  = max( 1, count( $required ) );
		$p_done   = 0;

		foreach ( $required as $hash ) {
			if ( ! isset( $by_hash[ $hash ] ) ) {
				continue;
			}
			$relative = $by_hash[ $hash ];
			$content  = $fs->get_contents( trailingslashit( $root ) . $relative );
			if ( ! is_string( $content ) ) {
				return self::fail_result(
					'netlify',
					sprintf(
						/* translators: %s: file path inside the export. */
						__( 'Could not read %s from the export folder.', 'aouwal-static-site-export' ),
						$relative
					)
				);
			}

			$path  = implode( '/', array_map( 'rawurlencode', explode( '/', $relative ) ) );
			$write = self::netlify_request( 'PUT', '/deploys/' . rawurlencode( $deploy_id ) . '/files/' . $path, $content, true, 'application/octet-stream', 180 );
			if ( is_wp_error( $write ) ) {
				return self::fail_result(
					'netlify',
					sprintf(
						/* translators: 1: file path, 2: upload error text. */
						__( 'Uploading %1$s failed: %2$s', 'aouwal-static-site-export' ),
						$relative,
						self::netlify_error( $write )
					)
				);
			}

			// Every path sharing this hash is now covered; Netlify stores the
			// content once and the manifest points each path at it.
			foreach ( $files as $other => $other_file ) {
				if ( $other_file['sha1'] === $hash ) {
					++$uploaded;
				}
			}

			++$p_done;
			self::set_progress(
				$job_id,
				15 + (int) floor( 70 * $p_done / $p_total ),
				sprintf(
					/* translators: 1: uploaded file count, 2: total file count. */
					__( 'Uploading files to Netlify: %1$d of %2$d…', 'aouwal-static-site-export' ),
					$p_done,
					$p_total
				),
				'running'
			);
		}

		self::set_progress( $job_id, 88, __( 'Waiting for Netlify to finish processing…', 'aouwal-static-site-export' ), 'running', true );

		$state    = isset( $deploy['state'] ) ? (string) $deploy['state'] : '';
		$url      = isset( $deploy['deploy_ssl_url'] ) ? (string) $deploy['deploy_ssl_url'] : '';
		$site_url = isset( $deploy['ssl_url'] ) ? (string) $deploy['ssl_url'] : ( isset( $deploy['url'] ) ? (string) $deploy['url'] : '' );
		if ( '' === $url ) {
			$url = $site_url;
		}

		$settled = in_array( $state, array( 'ready', 'error', 'rejected' ), true );
		foreach ( array( 1, 2, 3, 4 ) as $delay ) {
			if ( $settled ) {
				break;
			}
			sleep( $delay );
			$status = self::netlify_request( 'GET', '/deploys/' . rawurlencode( $deploy_id ) );
			if ( is_wp_error( $status ) ) {
				break;
			}
			$state   = isset( $status['state'] ) ? (string) $status['state'] : $state;
			$settled = in_array( $state, array( 'ready', 'error', 'rejected' ), true );
			if ( ! empty( $status['deploy_ssl_url'] ) ) {
				$url = (string) $status['deploy_ssl_url'];
			}
			if ( ! empty( $status['ssl_url'] ) ) {
				$site_url = (string) $status['ssl_url'];
			}
			if ( ! empty( $status['error_message'] ) && in_array( $state, array( 'error', 'rejected' ), true ) ) {
				return self::fail_result( 'netlify', (string) $status['error_message'] );
			}
		}

		$result            = self::result( 'netlify' );
		$result['commit']  = $deploy_id;
		$result['url']     = ( '' !== $url ) ? $url : $site_url;
		$result['files']   = $uploaded;
		$result['skipped'] = count( $files ) - $uploaded;

		if ( in_array( $state, array( 'error', 'rejected' ), true ) ) {
			$result['message'] = sprintf(
				/* translators: 1: Netlify site ID, 2: deploy URL. */
				__( 'Netlify accepted the deploy for %1$s but processing failed. Check the Netlify deploy log: %2$s', 'aouwal-static-site-export' ),
				(string) self::get( 'netlify_site_id', '' ),
				$result['url']
			);
			return $result;
		}

		if ( 'ready' !== $state ) {
			// The deploy is accepted but Netlify has not finished building it.
			// Reporting "Deployed" here would claim a live copy that may still
			// fail, so the result stays honest and the publication is skipped.
			$result['ok']      = true;
			$result['pending'] = true;
			$result['message'] = sprintf(
				/* translators: 1: Netlify site ID, 2: number of uploaded files, 3: number of unchanged files, 4: deploy URL. */
				__( 'Netlify accepted the deployment for site %1$s and is still processing it. %2$d file(s) uploaded, %3$d unchanged. Follow the deploy here: %4$s', 'aouwal-static-site-export' ),
				(string) self::get( 'netlify_site_id', '' ),
				$uploaded,
				count( $files ) - $uploaded,
				$result['url']
			);
		} else {
			$result['ok']      = true;
			$result['message'] = sprintf(
				/* translators: 1: number of uploaded files, 2: Netlify site ID, 3: number of unchanged files, 4: deploy URL. */
				__( 'Deployed %1$d file(s) to Netlify site %2$s. %3$d unchanged. %4$s', 'aouwal-static-site-export' ),
				$uploaded,
				(string) self::get( 'netlify_site_id', '' ),
				count( $files ) - $uploaded,
				$result['url']
			);
		}

		// A deploy that worked proves the token works, so a rejection recorded
		// by an earlier run no longer describes this target.
		$check = self::check( 'netlify' );
		if ( $check && empty( $check['ok'] ) ) {
			self::record_check( 'netlify', true, $result['message'] );
		}

		return $result;
	}

	/**
	 * Upload the export folder to a Cloudflare Pages project.
	 *
	 * Uses the Pages asset protocol: manifest hashes, missing-hash check,
	 * base64 asset upload, then a multipart deployment with the manifest,
	 * branch and optional _headers/_redirects files.
	 *
	 * @param string $job_id Job ID.
	 * @return array Result row.
	 */
	public static function deploy_cloudflare( $job_id ) {
		if ( ! self::cloudflare_configured() ) {
			return self::fail_result( 'cloudflare', __( 'Cloudflare Pages is not configured. Add an account ID, a project name and a token.', 'aouwal-static-site-export' ) );
		}

		$exporter = new AOUWAL_Exporter();
		$job      = $exporter->get_job( $job_id );
		if ( ! $job || empty( $job['output_dir'] ) ) {
			return self::fail_result( 'cloudflare', __( 'Export job not found.', 'aouwal-static-site-export' ) );
		}
		if ( AOUWAL_Exporter::PHASE_DONE !== $job['phase'] ) {
			return self::fail_result( 'cloudflare', __( 'Only a finished export can be deployed.', 'aouwal-static-site-export' ) );
		}

		$root = untrailingslashit( wp_normalize_path( (string) $job['output_dir'] ) );
		$fs   = AOUWAL_Writer::filesystem_instance();
		if ( ! $fs || ! $fs->is_dir( $root ) ) {
			return self::fail_result( 'cloudflare', __( 'The export files are missing. Run the export again.', 'aouwal-static-site-export' ) );
		}

		self::set_progress(
			$job_id,
			4,
			sprintf(
				/* translators: %s: deployment target name, such as Cloudflare Pages. */
				__( 'Scanning export files for %s…', 'aouwal-static-site-export' ),
				self::target_label( 'cloudflare' )
			),
			'running',
			true
		);

		$files = array();
		self::scan_cloudflare_files( $fs, $root, '', $files );
		self::touch_lock( true );
		if ( empty( $files ) ) {
			return self::fail_result( 'cloudflare', __( 'The export folder is empty.', 'aouwal-static-site-export' ) );
		}
		if ( count( $files ) > 20000 ) {
			return self::fail_result( 'cloudflare', __( 'Cloudflare Pages accepts up to 20,000 files in a deployment. Exclude some content or use Git integration instead.', 'aouwal-static-site-export' ) );
		}

		self::set_progress( $job_id, 8, __( 'Checking the Cloudflare Pages project…', 'aouwal-static-site-export' ), 'running', true );

		$project_name = (string) self::get( 'cloudflare_project', '' );
		$project_path = self::cloudflare_project_path();

		// The project call both validates the target and supplies the
		// production branch for the success message.
		$project_response = self::cloudflare_request( 'GET', $project_path );
		if ( is_wp_error( $project_response ) ) {
			return self::fail_result( 'cloudflare', self::cloudflare_error( $project_response ) );
		}
		$project = isset( $project_response['result'] ) && is_array( $project_response['result'] ) ? $project_response['result'] : array();
		$prod    = isset( $project['production_branch'] ) ? (string) $project['production_branch'] : '';
		$sub     = isset( $project['subdomain'] ) ? (string) $project['subdomain'] : '';
		$branch  = (string) self::get( 'cloudflare_branch', '' );

		if ( ! empty( $project['source'] ) ) {
			return self::fail_result( 'cloudflare', __( 'This Pages project is connected to Git, so Cloudflare builds it from the repository and rejects direct uploads. Use the GitHub target, or create a Direct Upload project.', 'aouwal-static-site-export' ) );
		}

		self::set_progress( $job_id, 12, __( 'Comparing files with Cloudflare Pages…', 'aouwal-static-site-export' ), 'running', true );

		$manifest = array();
		$hashes   = array();

		foreach ( $files as $relative => $file ) {
			if ( $file['size'] > 25 * 1024 * 1024 ) {
				return self::fail_result(
					'cloudflare',
					sprintf(
						/* translators: %s: file path inside the export. */
						__( 'Cloudflare Pages accepts files up to 25 MB, and %s is larger. Lower the Maximum asset size setting or exclude the file.', 'aouwal-static-site-export' ),
						$relative
					)
				);
			}
			$manifest[ '/' . $relative ] = $file['hash'];
			$hashes[ $file['hash'] ]     = true;
		}

		$token = self::cloudflare_request( 'GET', $project_path . '/upload-token' );
		if ( is_wp_error( $token ) ) {
			return self::fail_result( 'cloudflare', self::cloudflare_error( $token ) );
		}
		$jwt = isset( $token['result']['jwt'] ) ? (string) $token['result']['jwt'] : '';
		if ( '' === $jwt ) {
			return self::fail_result( 'cloudflare', __( 'Cloudflare did not return an upload token for this project.', 'aouwal-static-site-export' ) );
		}

		$missing_response = self::cloudflare_request(
			'POST',
			'/pages/assets/check-missing',
			array( 'hashes' => array_keys( $hashes ) ),
			$jwt
		);
		if ( is_wp_error( $missing_response ) ) {
			return self::fail_result( 'cloudflare', self::cloudflare_error( $missing_response ) );
		}
		$missing = isset( $missing_response['result'] ) && is_array( $missing_response['result'] )
			? array_values( array_filter( array_map( 'strval', $missing_response['result'] ) ) )
			: array();

		$by_hash = array();
		foreach ( $files as $relative => $file ) {
			if ( ! isset( $by_hash[ $file['hash'] ] ) ) {
				$by_hash[ $file['hash'] ] = array(
					'path' => $relative,
					'type' => $file['type'],
					'size' => $file['size'],
				);
			}
		}

		$uploaded = 0;
		$buckets  = array();
		$current  = array();
		$size     = 0;

		foreach ( $missing as $hash ) {
			if ( ! isset( $by_hash[ $hash ] ) ) {
				continue;
			}
			$item = $by_hash[ $hash ];
			if ( ! empty( $current ) && ( $size + $item['size'] > 20 * 1024 * 1024 || count( $current ) >= 500 ) ) {
				$buckets[] = $current;
				$current   = array();
				$size      = 0;
			}
			$current[] = $hash;
			$size     += $item['size'];
		}
		if ( ! empty( $current ) ) {
			$buckets[] = $current;
		}

		self::set_progress( $job_id, 20, __( 'Uploading files to Cloudflare Pages…', 'aouwal-static-site-export' ), 'running', true );

		$bucket_total = max( 1, count( $buckets ) );
		$bucket_done  = 0;
		foreach ( $buckets as $bucket ) {
			$payload = array();
			foreach ( $bucket as $hash ) {
				$content = $fs->get_contents( trailingslashit( $root ) . $by_hash[ $hash ]['path'] );
				if ( ! is_string( $content ) ) {
					return self::fail_result(
						'cloudflare',
						sprintf(
							/* translators: %s: file path inside the export. */
							__( 'Could not read %s from the export folder.', 'aouwal-static-site-export' ),
							$by_hash[ $hash ]['path']
						)
					);
				}
				$payload[] = array(
					'key'      => $hash,
					'value'    => base64_encode( $content ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Cloudflare's asset API requires base64 file contents.
					'metadata' => array( 'contentType' => $by_hash[ $hash ]['type'] ),
					'base64'   => true,
				);
				++$uploaded;
			}

			$upload = self::cloudflare_request( 'POST', '/pages/assets/upload', $payload, $jwt, 180 );
			if ( is_wp_error( $upload ) ) {
				return self::fail_result(
					'cloudflare',
					sprintf(
						/* translators: %s: Cloudflare error text. */
						__( 'Uploading the assets failed: %s', 'aouwal-static-site-export' ),
						self::cloudflare_error( $upload )
					)
				);
			}

			++$bucket_done;
			self::set_progress(
				$job_id,
				20 + (int) floor( 65 * $bucket_done / $bucket_total ),
				sprintf(
					/* translators: 1: uploaded asset count, 2: total asset count. */
					__( 'Uploading files to Cloudflare Pages: %1$d of %2$d…', 'aouwal-static-site-export' ),
					$uploaded,
					max( 1, count( $missing ) )
				),
				'running'
			);
		}

		// Best effort: remembers the hashes so the next deployment can skip
		// unchanged files. A failure here only costs upload time next run.
		self::cloudflare_request(
			'POST',
			'/pages/assets/upsert-hashes',
			array( 'hashes' => array_keys( $hashes ) ),
			$jwt
		);

		$boundary = 'aouwal' . strtolower( wp_generate_password( 24, false, false ) );
		$fields   = array( 'manifest' => (string) wp_json_encode( $manifest ) );
		if ( '' !== $branch ) {
			$fields['branch'] = $branch;
		}
		$fields['commit_message'] = substr( self::commit_message( 'cloudflare_message' ), 0, 384 );

		$config_files = array();
		foreach ( array( '_headers', '_redirects', '_routes.json' ) as $config_name ) {
			if ( $fs->is_file( trailingslashit( $root ) . $config_name ) ) {
				$config_files[ $config_name ] = (string) $fs->get_contents( trailingslashit( $root ) . $config_name );
			}
		}

		self::set_progress( $job_id, 88, __( 'Creating the Cloudflare Pages deployment…', 'aouwal-static-site-export' ), 'running', true );

		$body       = self::multipart_body( $fields, $config_files, $boundary );
		$deployment = self::cloudflare_request(
			'POST',
			$project_path . '/deployments',
			$body,
			null,
			180,
			'multipart/form-data; boundary=' . $boundary
		);
		if ( is_wp_error( $deployment ) ) {
			return self::fail_result(
				'cloudflare',
				sprintf(
					/* translators: %s: Cloudflare error text. */
					__( 'Creating the Pages deployment failed: %s', 'aouwal-static-site-export' ),
					self::cloudflare_error( $deployment )
				)
			);
		}

		$deployed = isset( $deployment['result'] ) && is_array( $deployment['result'] ) ? $deployment['result'] : array();
		$url      = isset( $deployed['url'] ) ? (string) $deployed['url'] : '';
		$id       = isset( $deployed['id'] ) ? (string) $deployed['id'] : '';
		$stage    = isset( $deployed['latest_stage']['status'] ) ? (string) $deployed['latest_stage']['status'] : '';
		$result   = self::result( 'cloudflare' );

		$result['commit']  = $id;
		$result['url']     = $url;
		$result['files']   = $uploaded;
		$result['skipped'] = count( $files ) - $uploaded;

		if ( 'failure' === $stage ) {
			$result['message'] = sprintf(
				/* translators: 1: Pages project name, 2: deployment URL. */
				__( 'Cloudflare accepted the upload for %1$s but the deployment failed. Check the Pages dashboard: %2$s', 'aouwal-static-site-export' ),
				$project_name,
				$url
			);
			return $result;
		}

		$result['ok']      = true;
		$result['message'] = sprintf(
			/* translators: 1: number of uploaded files, 2: Pages project name, 3: number of unchanged files, 4: deployment URL. */
			__( 'Deployed %1$d file(s) to Cloudflare Pages project %2$s. %3$d unchanged. %4$s', 'aouwal-static-site-export' ),
			$uploaded,
			$project_name,
			count( $files ) - $uploaded,
			$url
		);

		if ( '' === $prod && '' !== $sub ) {
			$result['message'] .= ' https://' . preg_replace( '/\.pages\.dev$/i', '', (string) $sub ) . '.pages.dev';
		}

		$zone = (string) self::get( 'cloudflare_zone_id', '' );
		if ( self::get( 'cloudflare_purge' ) && '' !== $zone ) {
			$purge = self::cloudflare_request(
				'POST',
				'/zones/' . rawurlencode( $zone ) . '/purge_cache',
				array( 'purge_everything' => true )
			);
			if ( is_wp_error( $purge ) ) {
				$result['message'] .= ' ' . sprintf(
					/* translators: %s: Cloudflare error text. */
					__( 'Cache purge failed: %s', 'aouwal-static-site-export' ),
					self::cloudflare_error( $purge )
				);
			} else {
				$result['message'] .= ' ' . __( 'Cloudflare cache purged.', 'aouwal-static-site-export' );
			}
		}

		// A deployment that worked proves the token works, so a rejection
		// recorded by an earlier run no longer describes this target.
		$check = self::check( 'cloudflare' );
		if ( $check && empty( $check['ok'] ) ) {
			self::record_check( 'cloudflare', true, $result['message'] );
		}

		return $result;
	}

	/**
	 * Push the export folder to GitHub.
	 *
	 * @param string $job_id Job ID.
	 * @return array Result row.
	 */
	public static function deploy_github( $job_id ) {
		$result = self::result( 'github' );

		if ( ! self::github_configured() ) {
			return self::fail_result( 'github', __( 'GitHub is not configured. Add an owner, a repository and a token.', 'aouwal-static-site-export' ) );
		}

		$exporter = new AOUWAL_Exporter();
		$job      = $exporter->get_job( $job_id );
		if ( ! $job || empty( $job['output_dir'] ) ) {
			return self::fail_result( 'github', __( 'Export job not found.', 'aouwal-static-site-export' ) );
		}
		if ( AOUWAL_Exporter::PHASE_DONE !== $job['phase'] ) {
			return self::fail_result( 'github', __( 'Only a finished export can be deployed.', 'aouwal-static-site-export' ) );
		}

		$root = untrailingslashit( wp_normalize_path( (string) $job['output_dir'] ) );
		$fs   = AOUWAL_Writer::filesystem_instance();
		if ( ! $fs || ! $fs->is_dir( $root ) ) {
			return self::fail_result( 'github', __( 'The export files are missing. Run the export again.', 'aouwal-static-site-export' ) );
		}

		$branch = (string) self::get( 'github_branch', 'main' );
		$repo   = self::repo_slug();
		$prefix = trim( (string) self::get( 'github_path', '' ), '/' );

		self::set_progress(
			$job_id,
			4,
			sprintf(
				/* translators: %s: deployment target name, such as GitHub. */
				__( 'Scanning export files for %s…', 'aouwal-static-site-export' ),
				self::target_label( 'github' )
			),
			'running',
			true
		);

		$local = array();
		self::scan_files( $fs, $root, '', $local );
		self::touch_lock( true );
		if ( empty( $local ) ) {
			return self::fail_result( 'github', __( 'The export folder is empty.', 'aouwal-static-site-export' ) );
		}

		self::set_progress( $job_id, 8, __( 'Comparing the export with GitHub…', 'aouwal-static-site-export' ), 'running', true );

		// Resolve the branch head. A missing branch is created from the default
		// branch, so the first push to gh-pages does not start from nothing.
		$head          = '';
		$base_tree     = '';
		$branch_exists = false;
		$ref           = self::request( 'GET', self::repo_path( '/git/ref/heads/' . self::encode_ref( $branch ) ) );
		if ( ! is_wp_error( $ref ) && ! empty( $ref['object']['sha'] ) ) {
			$head          = (string) $ref['object']['sha'];
			$branch_exists = true;
		} elseif ( is_wp_error( $ref ) && 404 !== self::error_status( $ref ) ) {
			return self::fail_result( 'github', self::error_message( $ref ) );
		} else {
			$repo_info = self::request( 'GET', self::repo_path() );
			if ( is_wp_error( $repo_info ) ) {
				return self::fail_result( 'github', self::error_message( $repo_info ) );
			}
			$default = isset( $repo_info['default_branch'] ) ? (string) $repo_info['default_branch'] : '';
			if ( '' !== $default && $default !== $branch ) {
				$base_ref = self::request( 'GET', self::repo_path( '/git/ref/heads/' . self::encode_ref( $default ) ) );

				if ( is_wp_error( $base_ref ) ) {
					// A missing ref means an empty repository and allows the
					// initial commit. Any other error leaves the parent unknown,
					// so stop before creating an orphan branch.
					if ( 404 !== self::error_status( $base_ref ) ) {
						return self::fail_result(
							'github',
							sprintf(
								/* translators: 1: default branch name, 2: GitHub error text. */
								__( 'Could not read the repository default branch %1$s, so the new branch was not created: %2$s', 'aouwal-static-site-export' ),
								$default,
								self::error_message( $base_ref )
							)
						);
					}
				} elseif ( ! empty( $base_ref['object']['sha'] ) ) {
					$head = (string) $base_ref['object']['sha'];
				} else {
					return self::fail_result(
						'github',
						sprintf(
							/* translators: %s: default branch name. */
							__( 'GitHub did not return a commit for the repository default branch %s, so the new branch was not created.', 'aouwal-static-site-export' ),
							$default
						)
					);
				}
			}
		}

		$remote      = array();
		$compare     = false;
		$bulk_upload = false;
		if ( '' !== $head ) {
			$commit = self::request( 'GET', self::repo_path( '/git/commits/' . $head ) );
			if ( is_wp_error( $commit ) ) {
				return self::fail_result( 'github', self::error_message( $commit ) );
			}
			$base_tree = isset( $commit['tree']['sha'] ) ? (string) $commit['tree']['sha'] : '';
			if ( '' === $base_tree ) {
				return self::fail_result( 'github', __( 'GitHub did not return a tree for the branch head.', 'aouwal-static-site-export' ) );
			}

			$tree = self::request( 'GET', self::repo_path( '/git/trees/' . rawurlencode( $base_tree ) . '?recursive=1' ) );
			if ( is_wp_error( $tree ) ) {
				// Without the remote file list every file looks new, which would
				// upload the whole export again and commit an empty tree. Fail
				// with the GitHub error instead so a retry is obvious.
				return self::fail_result(
					'github',
					sprintf(
						/* translators: %s: GitHub error text. */
						__( 'Reading the repository file list failed: %s', 'aouwal-static-site-export' ),
						self::error_message( $tree )
					)
				);
			}

			if ( empty( $tree['truncated'] ) && ! empty( $tree['tree'] ) && is_array( $tree['tree'] ) ) {
				foreach ( $tree['tree'] as $entry ) {
					if ( isset( $entry['type'], $entry['path'], $entry['sha'] ) && 'blob' === $entry['type'] ) {
						$remote[ (string) $entry['path'] ] = (string) $entry['sha'];
					}
				}
				$compare = true;
			} elseif ( '' !== $prefix ) {
				// GitHub stops a recursive listing at around 100,000 entries.
				// The folder this target owns is far smaller, so compare that
				// subtree instead of giving up on change detection.
				$folder = self::folder_tree( $base_tree, $prefix );
				if ( ! is_wp_error( $folder ) && '' !== $folder ) {
					$subtree = self::request( 'GET', self::repo_path( '/git/trees/' . rawurlencode( $folder ) . '?recursive=1' ) );
					if ( ! is_wp_error( $subtree ) && empty( $subtree['truncated'] ) && ! empty( $subtree['tree'] ) && is_array( $subtree['tree'] ) ) {
						foreach ( $subtree['tree'] as $entry ) {
							if ( isset( $entry['type'], $entry['path'], $entry['sha'] ) && 'blob' === $entry['type'] ) {
								$remote[ $prefix . '/' . (string) $entry['path'] ] = (string) $entry['sha'];
							}
						}
						$compare = true;
					}
				}

				if ( ! $compare ) {
					$bulk_upload = true;
				}
			} else {
				// Nothing to compare against at the repository root.
				$bulk_upload = true;
			}
		}

		$entries = array();
		$files   = 0;
		$skipped = 0;
		$total   = max( 1, count( $local ) );
		$done    = 0;

		foreach ( $local as $relative => $sha ) {
			$path = self::remote_path( $relative );
			if ( $compare && isset( $remote[ $path ] ) && $remote[ $path ] === $sha ) {
				++$skipped;
				++$done;
				self::set_progress(
					$job_id,
					12 + (int) floor( 70 * $done / $total ),
					sprintf(
						/* translators: 1: processed file count, 2: total file count. */
						__( 'Uploading changes to GitHub: %1$d of %2$d files…', 'aouwal-static-site-export' ),
						$done,
						$total
					),
					'running'
				);
				continue;
			}

			$content = $fs->get_contents( trailingslashit( $root ) . $relative );
			if ( ! is_string( $content ) ) {
				return self::fail_result(
					'github',
					sprintf(
					/* translators: %s: file path inside the export. */
						__( 'Could not read %s from the export folder.', 'aouwal-static-site-export' ),
						$relative
					)
				);
			}

			$blob = self::request(
				'POST',
				self::repo_path( '/git/blobs' ),
				array(
					'content'  => base64_encode( $content ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- GitHub's blob API requires base64 for binary files.
					'encoding' => 'base64',
				)
			);
			if ( is_wp_error( $blob ) ) {
				return self::fail_result(
					'github',
					sprintf(
					/* translators: 1: file path, 2: upload error text. */
						__( 'Uploading %1$s failed: %2$s', 'aouwal-static-site-export' ),
						$relative,
						self::error_message( $blob )
					)
				);
			}
			if ( empty( $blob['sha'] ) ) {
				return self::fail_result(
					'github',
					sprintf(
					/* translators: %s: file path. */
						__( 'GitHub did not return a blob for %s.', 'aouwal-static-site-export' ),
						$relative
					)
				);
			}

			$entries[] = array(
				'path' => $path,
				'mode' => '100644',
				'type' => 'blob',
				'sha'  => (string) $blob['sha'],
			);
			++$files;
			++$done;
			self::set_progress(
				$job_id,
				12 + (int) floor( 70 * $done / $total ),
				sprintf(
					/* translators: 1: processed file count, 2: total file count. */
					__( 'Uploading changes to GitHub: %1$d of %2$d files…', 'aouwal-static-site-export' ),
					$done,
					$total
				),
				'running'
			);
		}

		$deleted       = 0;
		$prune_skipped = false;
		if ( $compare && $branch_exists && self::get( 'github_prune' ) ) {
			if ( '' === $prefix ) {
				// Older settings or a WP-CLI override can still reach this with an
				// empty folder; never delete repository files in that case.
				$prune_skipped = true;
			} else {
				$deployed = array();
				foreach ( $local as $relative => $unused ) {
					$deployed[ self::remote_path( $relative ) ] = true;
				}

				foreach ( $remote as $path => $unused ) {
					if ( 0 !== strpos( $path, $prefix . '/' ) ) {
						continue;
					}
					if ( isset( $deployed[ $path ] ) ) {
						continue;
					}
					$entries[] = array(
						'path' => $path,
						'mode' => '100644',
						'type' => 'blob',
						'sha'  => null,
					);
					++$deleted;
				}
			}
		}

		if ( empty( $entries ) ) {
			$result['ok']      = true;
			$result['skipped'] = $skipped;
			/* translators: 1: repository name, 2: branch name. */
			$result['message'] = sprintf( __( 'Already up to date on %1$s@%2$s. No commit was created.', 'aouwal-static-site-export' ), $repo, $branch );
			return $result;
		}

		self::set_progress( $job_id, 84, __( 'Creating the GitHub tree…', 'aouwal-static-site-export' ), 'running', true );

		$tree_sha = $base_tree;
		foreach ( array_chunk( $entries, self::TREE_CHUNK ) as $chunk ) {
			$body = array( 'tree' => $chunk );
			if ( '' !== $tree_sha ) {
				$body['base_tree'] = $tree_sha;
			}
			$tree = self::request( 'POST', self::repo_path( '/git/trees' ), $body );
			if ( is_wp_error( $tree ) ) {
				return self::fail_result(
					'github',
					sprintf(
					/* translators: %s: GitHub error text. */
						__( 'Building the commit tree failed: %s', 'aouwal-static-site-export' ),
						self::error_message( $tree )
					)
				);
			}
			$tree_sha = isset( $tree['sha'] ) ? (string) $tree['sha'] : '';
			if ( '' === $tree_sha ) {
				return self::fail_result( 'github', __( 'GitHub did not return a tree SHA.', 'aouwal-static-site-export' ) );
			}
		}

		self::set_progress( $job_id, 92, __( 'Creating the commit and updating the branch…', 'aouwal-static-site-export' ), 'running', true );

		$sha = '';
		for ( $attempt = 0; $attempt < 3; $attempt++ ) {
			$commit_body = array(
				'message' => self::commit_message(),
				'tree'    => $tree_sha,
			);
			if ( '' !== $head ) {
				$commit_body['parents'] = array( $head );
			}

			$commit = self::request( 'POST', self::repo_path( '/git/commits' ), $commit_body );
			if ( is_wp_error( $commit ) ) {
				return self::fail_result(
					'github',
					sprintf(
					/* translators: %s: GitHub error text. */
						__( 'Creating the commit failed: %s', 'aouwal-static-site-export' ),
						self::error_message( $commit )
					)
				);
			}
			if ( empty( $commit['sha'] ) ) {
				return self::fail_result( 'github', __( 'GitHub did not return a commit SHA.', 'aouwal-static-site-export' ) );
			}

			$sha = (string) $commit['sha'];
			if ( $branch_exists ) {
				$updated = self::request(
					'PATCH',
					self::repo_path( '/git/refs/heads/' . self::encode_ref( $branch ) ),
					array(
						'sha'   => $sha,
						'force' => false,
					)
				);
			} else {
				$updated = self::request(
					'POST',
					self::repo_path( '/git/refs' ),
					array(
						'ref' => 'refs/heads/' . $branch,
						'sha' => $sha,
					)
				);
			}

			if ( ! is_wp_error( $updated ) ) {
				break;
			}

			// The branch moved between the head read and the update (a rollback,
			// another deploy or a commit on GitHub). The tree already holds this
			// export, so parent it on the new head and try again instead of
			// failing the deployment.
			$moved = false !== stripos( self::error_message( $updated ), 'fast forward' ) || 409 === self::error_status( $updated );
			if ( ! $moved || $attempt >= 2 ) {
				return self::fail_result(
					'github',
					sprintf(
					/* translators: %s: GitHub error text. */
						__( 'Updating the branch failed: %s', 'aouwal-static-site-export' ),
						self::error_message( $updated )
					)
				);
			}

			$again = self::request( 'GET', self::repo_path( '/git/ref/heads/' . self::encode_ref( $branch ) ) );
			if ( is_wp_error( $again ) || empty( $again['object']['sha'] ) ) {
				return self::fail_result(
					'github',
					sprintf(
					/* translators: %s: GitHub error text. */
						__( 'Updating the branch failed: %s', 'aouwal-static-site-export' ),
						self::error_message( $updated )
					)
				);
			}
			$head          = (string) $again['object']['sha'];
			$branch_exists = true;
		}

		$result['ok']      = true;
		$result['commit']  = $sha;
		$result['tree']    = $tree_sha;
		$result['path']    = $prefix;
		$result['url']     = isset( $commit['html_url'] ) ? (string) $commit['html_url'] : '';
		$result['files']   = $files;
		$result['deleted'] = $deleted;
		$result['skipped'] = $skipped;
		$result['message'] = sprintf(
			/* translators: 1: number of uploaded files, 2: repository name, 3: branch, 4: short commit SHA, 5: number of unchanged files, 6: number of removed files. */
			__( 'Pushed %1$d file(s) to %2$s@%3$s in commit %4$s. %5$d unchanged, %6$d removed.', 'aouwal-static-site-export' ),
			$files,
			$repo,
			$branch,
			substr( $sha, 0, 7 ),
			$skipped,
			$deleted
		);

		if ( $prune_skipped ) {
			$result['message'] .= ' ' . __( 'Pruning was skipped: it only runs inside a repository folder, and the repository root is never pruned.', 'aouwal-static-site-export' );
		}

		if ( $bulk_upload ) {
			if ( '' === $prefix ) {
				$result['message'] .= ' ' . __( 'The repository holds more files than one listing returns, so every export file was uploaded and removal was skipped. Set a repository folder to keep change detection on a repository this size.', 'aouwal-static-site-export' );
			} else {
				$result['message'] .= ' ' . sprintf(
					/* translators: %s: repository folder. */
					__( 'The %s folder holds more files than one listing returns, so every export file was uploaded and removal was skipped.', 'aouwal-static-site-export' ),
					$prefix
				);
			}
		}

		self::set_progress( $job_id, 99, __( 'GitHub branch updated.', 'aouwal-static-site-export' ), 'running', true );

		// A push that worked proves the token works, so a rejection recorded by
		// an earlier run no longer describes this target.
		$check = self::check( 'github' );
		if ( $check && empty( $check['ok'] ) ) {
			self::record_check( 'github', true, $result['message'] );
		}

		return $result;
	}

	/**
	 * GitHub repository path for an API suffix.
	 *
	 * @param string $suffix Suffix beginning with a slash.
	 * @return string
	 */
	protected static function repo_path( $suffix = '' ) {
		return '/repos/' . rawurlencode( (string) self::get( 'github_owner', '' ) ) . '/' . rawurlencode( (string) self::get( 'github_repo', '' ) ) . $suffix;
	}

	/**
	 * Owner/repository for messages.
	 *
	 * @return string
	 */
	protected static function repo_slug() {
		return (string) self::get( 'github_owner', '' ) . '/' . (string) self::get( 'github_repo', '' );
	}

	/**
	 * Tree SHA of a repository folder.
	 *
	 * Walks one level per path segment so a nested folder such as "docs/site"
	 * resolves without the recursive listing that GitHub truncates on large
	 * repositories.
	 *
	 * @param string $root_tree Root tree SHA to start from.
	 * @param string $prefix    Folder path such as "public" or "docs/site".
	 * @return string|WP_Error Tree SHA, an empty string when the folder does
	 *                         not exist, or the GitHub error.
	 */
	protected static function folder_tree( $root_tree, $prefix ) {
		$prefix = trim( (string) $prefix, '/' );
		if ( '' === $prefix ) {
			return (string) $root_tree;
		}

		$sha = (string) $root_tree;
		foreach ( explode( '/', $prefix ) as $segment ) {
			if ( '' === $sha ) {
				return '';
			}

			$listing = self::request( 'GET', self::repo_path( '/git/trees/' . rawurlencode( $sha ) ) );
			if ( is_wp_error( $listing ) ) {
				return $listing;
			}

			$next = '';
			if ( ! empty( $listing['tree'] ) && is_array( $listing['tree'] ) ) {
				foreach ( $listing['tree'] as $entry ) {
					if ( isset( $entry['path'], $entry['sha'], $entry['type'] ) && $segment === (string) $entry['path'] && 'tree' === (string) $entry['type'] ) {
						$next = (string) $entry['sha'];
						break;
					}
				}
			}

			$sha = $next;
		}

		return $sha;
	}

	/**
	 * Cloudflare API path for the configured account and project.
	 *
	 * @param string $suffix Suffix beginning with a slash.
	 * @return string
	 */
	protected static function cloudflare_project_path( $suffix = '' ) {
		return '/accounts/' . rawurlencode( (string) self::get( 'cloudflare_account_id', '' ) )
			. '/pages/projects/' . rawurlencode( (string) self::get( 'cloudflare_project', '' ) )
			. $suffix;
	}

	/**
	 * Call the Cloudflare API through the WordPress HTTP API.
	 *
	 * @param string            $method       HTTP method.
	 * @param string            $path         API path beginning with a slash.
	 * @param array|string|null $body   JSON data, raw multipart body, or null.
	 * @param string|null       $bearer       Explicit bearer token (upload JWT), or null for the saved token.
	 * @param int               $timeout      Timeout in seconds.
	 * @param string            $content_type Content-Type header.
	 * @return array|WP_Error Decoded response or error.
	 */
	protected static function cloudflare_request( $method, $path, $body = null, $bearer = null, $timeout = 60, $content_type = '' ) {
		$token = ( null === $bearer ) ? self::cloudflare_token() : (string) $bearer;
		if ( '' === $token ) {
			return new WP_Error( 'aouwal_cloudflare_token', __( 'No Cloudflare token is saved.', 'aouwal-static-site-export' ) );
		}

		$headers = array(
			'Authorization' => 'Bearer ' . $token,
			'User-Agent'    => 'Aouwal-Static-Site-Export/' . AOUWAL_VERSION,
		);
		if ( '' !== $content_type ) {
			$headers['Content-Type'] = $content_type;
		} elseif ( null !== $body ) {
			$headers['Content-Type'] = 'application/json';
		}

		$args = array(
			'method'  => $method,
			'headers' => $headers,
			'timeout' => (int) $timeout,
		);
		if ( null !== $body ) {
			$args['body'] = is_string( $body ) ? $body : (string) wp_json_encode( $body );
		}

		$response = self::retry_request( 'https://api.cloudflare.com/client/v4' . $path, $args );
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'aouwal_cloudflare_network', $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = (string) wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );

		$success = is_array( $data ) && array_key_exists( 'success', $data ) ? (bool) $data['success'] : ( $code >= 200 && $code < 300 );
		if ( ! $success || $code < 200 || $code >= 300 ) {
			$messages = array();
			if ( is_array( $data ) && ! empty( $data['errors'] ) && is_array( $data['errors'] ) ) {
				foreach ( $data['errors'] as $error ) {
					if ( is_array( $error ) && ! empty( $error['message'] ) ) {
						$messages[] = (string) $error['message'];
					}
				}
			}
			if ( empty( $messages ) && is_array( $data ) && ! empty( $data['message'] ) ) {
				$messages[] = (string) $data['message'];
			}
			if ( empty( $messages ) ) {
				/* translators: %d: HTTP status code. */
				$messages[] = sprintf( __( 'Cloudflare returned HTTP %d.', 'aouwal-static-site-export' ), $code );
			}

			$text = implode( '; ', $messages );

			if ( 401 === $code || 403 === $code ) {
				// Cloudflare uses 401 for a bad token and 403 for one that
				// cannot reach this account, so name both causes.
				$auth = sprintf(
					/* translators: %s: message returned by Cloudflare. */
					__( 'Cloudflare rejected the API token: %s. A token can expire or be revoked, and it needs the Cloudflare Pages permission set to Edit for this account.', 'aouwal-static-site-export' ),
					$text
				);

				self::record_check( 'cloudflare', false, $auth );

				return new WP_Error( 'aouwal_cloudflare_auth', $auth, array( 'status' => $code ) );
			}

			return new WP_Error( 'aouwal_cloudflare_http', $text, array( 'status' => $code ) );
		}

		return is_array( $data ) ? $data : array();
	}

	/**
	 * Safe Cloudflare error text.
	 *
	 * @param WP_Error $error Error.
	 * @return string
	 */
	protected static function cloudflare_error( $error ) {
		return is_wp_error( $error ) ? (string) $error->get_error_message() : '';
	}

	/**
	 * Call the Netlify API through the WordPress HTTP API.
	 *
	 * @param string            $method       HTTP method.
	 * @param string            $path         API path beginning with a slash.
	 * @param array|string|null $body   JSON data, raw upload body, or null.
	 * @param bool              $raw          Whether body is a raw string.
	 * @param string            $content_type Content-Type header.
	 * @param int               $timeout      Timeout in seconds.
	 * @return array|WP_Error Decoded response or error.
	 */
	protected static function netlify_request( $method, $path, $body = null, $raw = false, $content_type = 'application/json', $timeout = 60 ) {
		$token = self::netlify_token();
		if ( '' === $token ) {
			return new WP_Error( 'aouwal_netlify_token', __( 'No Netlify token is saved.', 'aouwal-static-site-export' ) );
		}

		$headers = array(
			'Authorization' => 'Bearer ' . $token,
			'User-Agent'    => 'Aouwal-Static-Site-Export/' . AOUWAL_VERSION,
		);
		if ( null !== $body ) {
			$headers['Content-Type'] = $content_type;
		}

		$args = array(
			'method'  => $method,
			'headers' => $headers,
			'timeout' => (int) $timeout,
		);
		if ( null !== $body ) {
			$args['body'] = ( $raw || is_string( $body ) ) ? (string) $body : (string) wp_json_encode( $body );
		}

		$response = self::retry_request( 'https://api.netlify.com/api/v1' . $path, $args );
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'aouwal_netlify_network', $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$text = (string) wp_remote_retrieve_body( $response );
		$data = '' !== $text ? json_decode( $text, true ) : array();

		if ( $code < 200 || $code >= 300 ) {
			$message = '';
			if ( is_array( $data ) ) {
				if ( ! empty( $data['message'] ) ) {
					$message = (string) $data['message'];
				} elseif ( ! empty( $data['error'] ) ) {
					$message = (string) $data['error'];
				}
			}
			if ( '' === $message ) {
				/* translators: %d: HTTP status code. */
				$message = sprintf( __( 'Netlify returned HTTP %d.', 'aouwal-static-site-export' ), $code );
			}

			if ( 401 === $code || 403 === $code ) {
				// Netlify answers a revoked or mistyped token with the same
				// short text, so name the likely cause.
				$auth = sprintf(
					/* translators: %s: message returned by Netlify. */
					__( 'Netlify rejected the personal access token: %s. A token can expire or be revoked, so create a new one under Applications > Personal access tokens and check the connection again.', 'aouwal-static-site-export' ),
					$message
				);

				self::record_check( 'netlify', false, $auth );

				return new WP_Error( 'aouwal_netlify_auth', $auth, array( 'status' => $code ) );
			}

			return new WP_Error( 'aouwal_netlify_http', $message, array( 'status' => $code ) );
		}

		return is_array( $data ) ? $data : array();
	}

	/**
	 * Safe Netlify error text.
	 *
	 * @param WP_Error $error Error.
	 * @return string
	 */
	protected static function netlify_error( $error ) {
		return is_wp_error( $error ) ? (string) $error->get_error_message() : '';
	}

	/**
	 * Walk the export folder and record a SHA1 per file for a Netlify deploy.
	 *
	 * @param WP_Filesystem_Base $fs     Filesystem.
	 * @param string             $dir    Absolute directory.
	 * @param string             $prefix Relative prefix.
	 * @param array              $out    Relative path => metadata, by reference.
	 * @return void
	 */
	protected static function scan_netlify_files( $fs, $dir, $prefix, array &$out ) {
		$entries = $fs->dirlist( $dir );
		if ( ! is_array( $entries ) ) {
			return;
		}

		foreach ( $entries as $name => $info ) {
			if ( '.' === $name || '..' === $name ) {
				continue;
			}
			$path     = trailingslashit( $dir ) . $name;
			$relative = '' === $prefix ? (string) $name : $prefix . '/' . $name;

			if ( ! empty( $info['type'] ) && 'd' === $info['type'] ) {
				self::scan_netlify_files( $fs, $path, $relative, $out );
				continue;
			}

			$content = $fs->get_contents( $path );
			if ( ! is_string( $content ) ) {
				continue;
			}
			$out[ $relative ] = array(
				'sha1' => sha1( $content ),
				'size' => strlen( $content ),
			);
		}
	}

	/**
	 * Walk the export folder and record the Pages hash, size and type per file.
	 *
	 * Pages treats _headers, _redirects and _routes.json as configuration and
	 * expects them as separate parts of the deployment request, not as assets.
	 *
	 * @param WP_Filesystem_Base $fs     Filesystem.
	 * @param string             $dir    Absolute directory.
	 * @param string             $prefix Relative prefix.
	 * @param array              $out    Relative path => metadata, by reference.
	 * @return void
	 */
	protected static function scan_cloudflare_files( $fs, $dir, $prefix, array &$out ) {
		$entries = $fs->dirlist( $dir );
		if ( ! is_array( $entries ) ) {
			return;
		}

		foreach ( $entries as $name => $info ) {
			if ( '.' === $name || '..' === $name ) {
				continue;
			}
			$path     = trailingslashit( $dir ) . $name;
			$relative = '' === $prefix ? (string) $name : $prefix . '/' . $name;

			if ( '' === $prefix && in_array( $name, array( '_headers', '_redirects', '_routes.json', '_worker.js', 'functions' ), true ) ) {
				continue;
			}

			if ( ! empty( $info['type'] ) && 'd' === $info['type'] ) {
				self::scan_cloudflare_files( $fs, $path, $relative, $out );
				continue;
			}

			$content = $fs->get_contents( $path );
			if ( ! is_string( $content ) ) {
				continue;
			}

			$extension        = strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );
			$out[ $relative ] = array(
				'hash' => substr( hash( 'sha256', base64_encode( $content ) . $extension ), 0, 32 ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Cloudflare's asset hash is defined over base64 contents plus the extension.
				'size' => strlen( $content ),
				'type' => self::content_type( $name ),
			);
		}
	}

	/**
	 * Content type for a file path.
	 *
	 * @param string $path File path.
	 * @return string
	 */
	protected static function content_type( $path ) {
		$ext = strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) );
		$map = array(
			'html'  => 'text/html',
			'htm'   => 'text/html',
			'css'   => 'text/css',
			'js'    => 'application/javascript',
			'mjs'   => 'application/javascript',
			'json'  => 'application/json',
			'xml'   => 'application/xml',
			'txt'   => 'text/plain',
			'map'   => 'application/json',
			'svg'   => 'image/svg+xml',
			'png'   => 'image/png',
			'jpg'   => 'image/jpeg',
			'jpeg'  => 'image/jpeg',
			'gif'   => 'image/gif',
			'webp'  => 'image/webp',
			'avif'  => 'image/avif',
			'ico'   => 'image/x-icon',
			'woff'  => 'font/woff',
			'woff2' => 'font/woff2',
			'ttf'   => 'font/ttf',
			'otf'   => 'font/otf',
			'eot'   => 'application/vnd.ms-fontobject',
			'pdf'   => 'application/pdf',
			'mp4'   => 'video/mp4',
			'webm'  => 'video/webm',
			'mp3'   => 'audio/mpeg',
			'wasm'  => 'application/wasm',
		);
		return isset( $map[ $ext ] ) ? $map[ $ext ] : 'application/octet-stream';
	}

	/**
	 * Build a multipart/form-data body for the Pages deployment request.
	 *
	 * @param array  $fields    Plain form fields.
	 * @param array  $files     File name => contents.
	 * @param string $boundary  Boundary.
	 * @return string
	 */
	protected static function multipart_body( array $fields, array $files, $boundary ) {
		$eol  = "\r\n";
		$body = '';

		foreach ( $fields as $name => $value ) {
			$body .= '--' . $boundary . $eol;
			$body .= 'Content-Disposition: form-data; name="' . $name . '"' . $eol . $eol;
			$body .= (string) $value . $eol;
		}
		foreach ( $files as $name => $content ) {
			$body .= '--' . $boundary . $eol;
			$body .= 'Content-Disposition: form-data; name="' . $name . '"; filename="' . $name . '"' . $eol;
			$body .= 'Content-Type: text/plain' . $eol . $eol;
			$body .= (string) $content . $eol;
		}
		$body .= '--' . $boundary . '--' . $eol;

		return $body;
	}

	/**
	 * Encode a branch name for a ref path, keeping its slashes.
	 *
	 * @param string $branch Branch name.
	 * @return string
	 */
	protected static function encode_ref( $branch ) {
		$parts = array_map( 'rawurlencode', explode( '/', (string) $branch ) );
		return implode( '/', $parts );
	}

	/**
	 * Perform an outbound deployment request, retrying transient failures.
	 *
	 * A single lost response used to abort a deployment after some files were
	 * already uploaded. Retrying is safe: a duplicated blob, tree or commit is
	 * unreferenced, and the branch update always carries the same target SHA.
	 *
	 * @param string $url  Absolute API URL.
	 * @param array  $args Request arguments for wp_remote_request().
	 * @return array|WP_Error Raw response.
	 */
	protected static function retry_request( $url, array $args ) {
		self::touch_lock();

		$waited   = 0;
		$response = null;

		for ( $attempt = 0; $attempt <= self::RETRY_LIMIT; $attempt++ ) {
			$response  = wp_remote_request( $url, $args );
			$rate_wait = 0;

			if ( ! is_wp_error( $response ) ) {
				$code    = (int) wp_remote_retrieve_response_code( $response );
				$limited = ( 403 === $code && self::is_rate_limited( $response ) );

				if ( ! $limited && ! in_array( $code, array( 408, 425, 429 ), true ) && $code < 500 ) {
					return $response;
				}

				if ( $limited ) {
					$rate_wait = self::rate_limit_wait_ms( $response );

					// A reset further out than this request can wait is
					// reported as a rate limit instead of retried in a loop.
					if ( $rate_wait > max( 0, 5000 - $waited ) ) {
						return $response;
					}
				}
			}

			if ( $attempt >= self::RETRY_LIMIT ) {
				break;
			}

			$wait = 500 * (int) pow( 2, $attempt );
			if ( ! is_wp_error( $response ) ) {
				$seconds = AOUWAL_Network::retry_after_seconds( (string) wp_remote_retrieve_header( $response, 'retry-after' ) );
				if ( $seconds > 0 ) {
					$wait = max( $wait, $seconds * 1000 );
				}
			}
			if ( $rate_wait > 0 ) {
				$wait = max( $wait, $rate_wait );
			}

			$wait = min( $wait, max( 0, 5000 - $waited ) );
			if ( $wait > 0 ) {
				// Some hardened hosts disable usleep(); the retry still works,
				// it just happens without the pause.
				if ( function_exists( 'usleep' ) ) {
					usleep( $wait * 1000 );
				}
				$waited += $wait;
			}
		}

		return $response;
	}

	/**
	 * Whether a GitHub response is a rate-limit refusal rather than a permission one.
	 *
	 * GitHub reports primary and secondary limits as 403, so the body and the
	 * rate-limit headers are the only way to tell them from a scope error.
	 *
	 * @param array $response Raw HTTP response.
	 * @return bool
	 */
	protected static function is_rate_limited( $response ) {
		if ( is_wp_error( $response ) ) {
			return false;
		}

		$remaining = trim( (string) wp_remote_retrieve_header( $response, 'x-ratelimit-remaining' ) );
		if ( '0' === $remaining ) {
			return true;
		}

		$after = trim( (string) wp_remote_retrieve_header( $response, 'retry-after' ) );
		if ( AOUWAL_Network::is_retry_after( $after ) ) {
			return true;
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		return is_array( $body ) && ! empty( $body['message'] ) && false !== stripos( (string) $body['message'], 'rate limit' );
	}

	/**
	 * Milliseconds worth waiting for a rate-limited response.
	 *
	 * @param array $response Raw HTTP response.
	 * @return int
	 */
	protected static function rate_limit_wait_ms( $response ) {
		if ( is_wp_error( $response ) ) {
			return 500;
		}

		$wait    = 0;
		$seconds = AOUWAL_Network::retry_after_seconds( (string) wp_remote_retrieve_header( $response, 'retry-after' ) );
		if ( $seconds > 0 ) {
			$wait = $seconds * 1000;
		}

		$reset = trim( (string) wp_remote_retrieve_header( $response, 'x-ratelimit-reset' ) );
		if ( '' !== $reset && ctype_digit( $reset ) ) {
			$wait = max( $wait, max( 0, (int) $reset - time() ) * 1000 );
		}

		return 0 === $wait ? 500 : $wait;
	}

	/**
	 * Unix time when the rate limit resets, or 0 when GitHub did not say.
	 *
	 * @param array $response Raw HTTP response.
	 * @return int
	 */
	protected static function rate_limit_until( $response ) {
		$seconds = AOUWAL_Network::retry_after_seconds( (string) wp_remote_retrieve_header( $response, 'retry-after' ) );
		if ( $seconds > 0 ) {
			return time() + $seconds;
		}

		$reset = trim( (string) wp_remote_retrieve_header( $response, 'x-ratelimit-reset' ) );
		if ( '' !== $reset && ctype_digit( $reset ) ) {
			return (int) $reset;
		}

		return 0;
	}

	/**
	 * Perform a GitHub API request through the WordPress HTTP API.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   API path beginning with a slash.
	 * @param array|null $body   JSON body or null.
	 * @return array|WP_Error Decoded response or error.
	 */
	protected static function request( $method, $path, $body = null ) {
		$token = self::token();
		if ( '' === $token ) {
			return new WP_Error( 'aouwal_github_token', __( 'No GitHub token is saved.', 'aouwal-static-site-export' ) );
		}

		$args = array(
			'method'  => $method,
			'timeout' => (int) apply_filters( 'aouwal_deploy_timeout', 60 ),
			'headers' => array(
				'Authorization'        => 'Bearer ' . $token,
				'Accept'               => 'application/vnd.github+json',
				'X-GitHub-Api-Version' => '2022-11-28',
				'User-Agent'           => 'Aouwal-Static-Site-Export/' . AOUWAL_VERSION,
			),
		);

		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}

		$response = self::retry_request( self::API . $path, $args );
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'aouwal_github_network', $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = (string) wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );

		if ( $code < 200 || $code >= 300 ) {
			$message = ( is_array( $data ) && ! empty( $data['message'] ) )
				? (string) $data['message']
				: sprintf(
					/* translators: %d: HTTP status code. */
					__( 'GitHub returned HTTP %d.', 'aouwal-static-site-export' ),
					$code
				);

			if ( is_array( $data ) && ! empty( $data['errors'] ) && is_array( $data['errors'] ) ) {
				$details = array();
				foreach ( $data['errors'] as $error ) {
					if ( is_array( $error ) && ! empty( $error['message'] ) ) {
						$details[] = (string) $error['message'];
					} elseif ( is_string( $error ) ) {
						$details[] = $error;
					}
				}
				if ( ! empty( $details ) ) {
					$message .= ' (' . implode( '; ', $details ) . ')';
				}
			}

			if ( 401 === $code ) {
				// GitHub answers an expired, revoked or mistyped token with the
				// same terse "Bad credentials", so name the likely cause. The
				// stored result is marked failed too, because a token that was
				// accepted at setup is now known to be useless.
				$auth = sprintf(
					/* translators: %s: message returned by GitHub. */
					__( 'GitHub rejected the access token: %s. A personal access token can expire or be revoked, so create a new token and check the connection again.', 'aouwal-static-site-export' ),
					$message
				);

				self::record_check( 'github', false, $auth );

				return new WP_Error( 'aouwal_github_auth', $auth, array( 'status' => $code ) );
			}

			if ( ( 403 === $code || 429 === $code ) && self::is_rate_limited( $response ) ) {
				$until = self::rate_limit_until( $response );

				if ( $until > time() ) {
					$rate_message = sprintf(
						/* translators: %s: date and time when the GitHub rate limit resets. */
						__( 'GitHub rate limit reached. Try again after %s.', 'aouwal-static-site-export' ),
						wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), $until )
					);
				} else {
					$rate_message = __( 'GitHub rate limit reached. Try again shortly.', 'aouwal-static-site-export' );
				}

				return new WP_Error(
					'aouwal_github_rate_limit',
					$rate_message,
					array(
						'status'      => $code,
						'retry_after' => $until,
					)
				);
			}

			if ( 403 === $code ) {
				return new WP_Error(
					'aouwal_github_scope',
					sprintf(
						/* translators: %s: message returned by GitHub. */
						__( 'GitHub refused the request: %s. The token may be missing a permission it needs, such as contents read and write, or it may not have access to this repository.', 'aouwal-static-site-export' ),
						$message
					),
					array( 'status' => $code )
				);
			}

			return new WP_Error( 'aouwal_github_http', $message, array( 'status' => $code ) );
		}

		return is_array( $data ) ? $data : array();
	}

	/**
	 * HTTP status stored on a request error.
	 *
	 * @param WP_Error $error Error.
	 * @return int
	 */
	protected static function error_status( $error ) {
		if ( ! is_wp_error( $error ) ) {
			return 0;
		}
		$data = $error->get_error_data();
		return ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : 0;
	}

	/**
	 * Safe error text. The token is never part of an API error message.
	 *
	 * @param WP_Error $error Error.
	 * @return string
	 */
	protected static function error_message( $error ) {
		return is_wp_error( $error ) ? (string) $error->get_error_message() : '';
	}

	/**
	 * Walk the export folder and record a git blob SHA per file.
	 *
	 * Reading each file twice (hash, then upload only if changed) keeps memory
	 * flat on a large media library.
	 *
	 * @param WP_Filesystem_Base $fs     Filesystem.
	 * @param string             $dir    Absolute directory.
	 * @param string             $prefix Relative prefix.
	 * @param array              $out    Relative path => blob SHA, by reference.
	 * @return void
	 */
	protected static function scan_files( $fs, $dir, $prefix, array &$out ) {
		$entries = $fs->dirlist( $dir );
		if ( ! is_array( $entries ) ) {
			return;
		}

		foreach ( $entries as $name => $info ) {
			if ( '.' === $name || '..' === $name ) {
				continue;
			}
			$path     = trailingslashit( $dir ) . $name;
			$relative = '' === $prefix ? (string) $name : $prefix . '/' . $name;

			if ( ! empty( $info['type'] ) && 'd' === $info['type'] ) {
				self::scan_files( $fs, $path, $relative, $out );
				continue;
			}

			$content = $fs->get_contents( $path );
			if ( ! is_string( $content ) ) {
				continue;
			}
			$out[ $relative ] = sha1( 'blob ' . strlen( $content ) . "\0" . $content );
		}
	}

	/**
	 * Repository path for an export file.
	 *
	 * @param string $relative Relative file path.
	 * @return string
	 */
	protected static function remote_path( $relative ) {
		$prefix = trim( (string) self::get( 'github_path', '' ), '/' );
		return ( '' === $prefix ) ? $relative : $prefix . '/' . $relative;
	}

	/**
	 * Commit message for the current deployment.
	 *
	 * @param string $key Setting key holding the template.
	 * @return string
	 */
	protected static function commit_message( $key = 'github_message' ) {
		$message = (string) self::get( $key, 'Static export {date}' );
		$message = str_replace( '{date}', current_time( 'Y-m-d H:i' ), $message );
		$message = trim( $message );
		if ( '' === $message ) {
			$message = 'Static export ' . current_time( 'Y-m-d H:i' );
		}
		return $message;
	}

	/**
	 * Empty result row.
	 *
	 * @param string $target Target key.
	 * @return array
	 */
	protected static function result( $target ) {
		return array(
			'target'  => $target,
			'ok'      => false,
			'message' => '',
			'commit'  => '',
			'url'     => '',
			'files'   => 0,
			'deleted' => 0,
			'skipped' => 0,
			'time'    => current_time( 'mysql' ),
		);
	}

	/**
	 * Failed result row with a message.
	 *
	 * @param string $target  Target key.
	 * @param string $message Failure text.
	 * @return array
	 */
	protected static function fail_result( $target, $message ) {
		$result            = self::result( $target );
		$result['message'] = (string) $message;
		return $result;
	}
}
