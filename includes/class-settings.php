<?php
/**
 * Settings storage and sanitization.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AOUWAL_Settings
 */
class AOUWAL_Settings {

	/**
	 * Option name.
	 *
	 * @var string
	 */
	const OPTION = 'aouwal_settings';

	/**
	 * Per-request setting overrides (WP-CLI flags).
	 *
	 * Nothing here is written to the database: it only changes what get()
	 * returns for the current request.
	 *
	 * @var array
	 */
	protected static $runtime = array();

	/**
	 * Override settings for the current request.
	 *
	 * @param array $overrides Key => value.
	 * @return void
	 */
	public static function set_runtime( array $overrides ) {
		self::$runtime = $overrides;
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'post_types'                => array( 'post', 'page' ),
			'include_taxonomies'        => 1,
			'include_authors'           => 1,
			'include_dates'             => 0,
			'include_feeds'             => 1,
			'include_attachments'       => 0,
			'download_assets'           => 1,
			'max_asset_mb'              => 25,
			'export_mode'               => 'full',
			'url_style'                 => 'relative',
			'rewrite_uploads_path'      => 0,
			'uploads_path'              => 'uploads',
			'strip_comments'            => 1,
			'strip_search'              => 1,
			'strip_wp_links'            => 1,
			'batch_size'                => 5,
			'public_url'                => '',
			'additional_urls'           => '',
			'exclude_urls'              => '',
			'url_rules'                 => '',
			'mirror_external_assets'    => 0,
			'external_asset_hosts'      => '',
			'image_optimization'        => 'off',
			'image_quality'             => 82,
			'image_max_mb'              => 10,
			'image_budget'              => 20,
			'static_search'             => 0,
			'search_engine'             => '',
			'search_index_max_mb'       => 5,
			'pagefind_binary'           => 'pagefind',
			'pagefind_max_seconds'      => 120,
			'request_timeout'           => 60,
			'request_delay'             => 0,
			'retry_count'               => 2,
			'crawl_origin'              => '',
			'tls_mode'                  => 'auto',
			'tls_ca_file'               => '',
			'auth_user'                 => '',
			'auth_pass'                 => '',
			'preserve_redirects'        => 1,
			'import_redirection'        => 0,
			'disable_builtin_redirects' => 0,
			'import_old_slugs'          => 0,
			'custom_redirects'          => '',
			'comments_provider'         => 'none',
			'comments_on_pages'         => 0,
			'comments_lazy'             => 1,
			'comments_shortname'        => '',
			'comments_repo'             => '',
			'comments_repo_id'          => '',
			'comments_category'         => '',
			'comments_category_id'      => '',
			'comments_mapping'          => 'pathname',
			'comments_theme'            => 'preferred_color_scheme',
			'comments_issue_term'       => 'pathname',
			'comments_isso_url'         => '',
			'comments_custom'           => '',
			'generate_sitemap'          => 1,
			'generate_robots'           => 1,
			'generate_llms'             => 1,
			'generate_headers'          => 1,
			'generate_htaccess'         => 0,
			'custom_headers'            => '',
			'minify_html'               => 0,
			'gzip_static'               => 0,
			'serve_static'              => 0,
			'serve_static_ttl'          => 24,
			'schedule_mode'             => 'off',
			'schedule_interval'         => 6,
			'keep_exports'              => 5,
			'history_show'              => 3,
			'publications_show'         => 3,
			'publications_keep'         => 10,
			'page_404'                  => 'theme',
			'show_credit'               => 0,
		);
	}

	/**
	 * Get all settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$all = wp_parse_args( $saved, self::defaults() );

		return class_exists( 'AOUWAL_Environment' ) ? AOUWAL_Environment::apply( $all ) : $all;
	}

	/**
	 * Get a single setting.
	 *
	 * @param string $key      Setting key.
	 * @param mixed  $fallback Value when the setting is not stored.
	 * @return mixed
	 */
	public static function get( $key, $fallback = null ) {
		if ( array_key_exists( $key, self::$runtime ) ) {
			return self::$runtime[ $key ];
		}
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Selected search engine: none, builtin, fuse or pagefind.
	 *
	 * Sites saved before the search engine setting existed have only the
	 * static_search flag, so it is treated as the built-in engine.
	 *
	 * @return string
	 */
	public static function search_engine() {
		$engine = (string) self::get( 'search_engine', '' );
		if ( in_array( $engine, array( 'none', 'builtin', 'fuse', 'pagefind' ), true ) ) {
			return $engine;
		}

		return self::get( 'static_search', 0 ) ? 'builtin' : 'none';
	}

	/**
	 * Uploads folder used by the export, or an empty string when the live path
	 * is kept.
	 *
	 * Shared by the writer, the redirects file and the server rules so the three
	 * always agree on the folder name.
	 *
	 * @return string
	 */
	public static function uploads_target() {
		if ( ! self::get( 'rewrite_uploads_path', 0 ) ) {
			return '';
		}

		$target = trim( str_replace( '\\', '/', (string) self::get( 'uploads_path', 'uploads' ) ), '/' );
		if ( '' === $target || 'wp-content/uploads' === $target ) {
			return '';
		}

		return $target;
	}

	/**
	 * Register a settings error when the admin UI is loaded.
	 *
	 * The function add_settings_error() lives in wp-admin, so it does not exist
	 * when the sanitizer runs from WP-CLI, cron or a REST request. The
	 * sanitized value is already the safe fallback in that case; only the
	 * admin notice is lost.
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
	 * Sanitize settings.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize( array $input ) {
		$d   = self::defaults();
		$out = array();

		$post_types = array();
		if ( isset( $input['post_types'] ) && is_array( $input['post_types'] ) ) {
			foreach ( $input['post_types'] as $pt ) {
				$pt = sanitize_key( $pt );
				if ( $pt ) {
					$post_types[] = $pt;
				}
			}
		}
		if ( empty( $post_types ) ) {
			$post_types = $d['post_types'];
		}
		$out['post_types'] = array_values( array_unique( $post_types ) );

		$booleans = array(
			'include_taxonomies',
			'include_authors',
			'include_dates',
			'include_feeds',
			'include_attachments',
			'download_assets',
			'strip_comments',
			'strip_search',
			'strip_wp_links',
			'preserve_redirects',
			'import_redirection',
			'disable_builtin_redirects',
			'import_old_slugs',
			'comments_on_pages',
			'comments_lazy',
			'generate_sitemap',
			'generate_robots',
			'generate_llms',
			'generate_headers',
			'generate_htaccess',
			'show_credit',
			'rewrite_uploads_path',
			'minify_html',
			'gzip_static',
			'serve_static',
		);
		foreach ( $booleans as $key ) {
			$out[ $key ] = ! empty( $input[ $key ] ) ? 1 : 0;
		}

		if ( $out['gzip_static'] && ! AOUWAL_Writer::gzip_available() ) {
			$out['gzip_static'] = 0;
			self::notice(
				'aouwal_gzip_unavailable',
				__( 'Pre-compressed .gz files need the PHP zlib extension, which is not available on this server.', 'aouwal-static-site-export' )
			);
		}

		$out['url_style'] = ( isset( $input['url_style'] ) && 'root' === $input['url_style'] ) ? 'root' : 'relative';

		$out['export_mode'] = ( isset( $input['export_mode'] ) && 'changed' === $input['export_mode'] ) ? 'changed' : 'full';

		$schedule_mode            = isset( $input['schedule_mode'] ) ? (string) $input['schedule_mode'] : $d['schedule_mode'];
		$out['schedule_mode']     = in_array( $schedule_mode, AOUWAL_Scheduler::MODES, true ) ? $schedule_mode : 'off';
		$out['schedule_interval'] = min( 168, max( 1, isset( $input['schedule_interval'] ) ? absint( $input['schedule_interval'] ) : (int) self::get( 'schedule_interval', 6 ) ) );

		$raw_headers           = isset( $input['custom_headers'] ) ? (string) $input['custom_headers'] : (string) self::get( 'custom_headers', '' );
		$out['custom_headers'] = self::sanitize_custom_headers( $raw_headers );

		$raw_redirects           = isset( $input['custom_redirects'] ) ? (string) $input['custom_redirects'] : (string) self::get( 'custom_redirects', '' );
		$redirect_errors         = array();
		$out['custom_redirects'] = class_exists( 'AOUWAL_Redirects' )
			? AOUWAL_Redirects::sanitize_text( $raw_redirects, $redirect_errors )
			: '';

		foreach ( $redirect_errors as $index => $message ) {
			self::notice( 'aouwal_custom_redirect_' . (int) $index, $message );
		}

		$provider                    = isset( $input['comments_provider'] ) ? sanitize_key( (string) $input['comments_provider'] ) : 'none';
		$out['comments_provider']    = in_array( $provider, array( 'none', 'disqus', 'giscus', 'utterances', 'isso', 'custom' ), true ) ? $provider : 'none';
		$out['comments_shortname']   = isset( $input['comments_shortname'] ) ? sanitize_key( (string) $input['comments_shortname'] ) : '';
		$out['comments_repo']        = isset( $input['comments_repo'] ) ? sanitize_text_field( (string) $input['comments_repo'] ) : '';
		$out['comments_repo_id']     = isset( $input['comments_repo_id'] ) ? sanitize_text_field( (string) $input['comments_repo_id'] ) : '';
		$out['comments_category']    = isset( $input['comments_category'] ) ? sanitize_text_field( (string) $input['comments_category'] ) : '';
		$out['comments_category_id'] = isset( $input['comments_category_id'] ) ? sanitize_text_field( (string) $input['comments_category_id'] ) : '';
		$out['comments_isso_url']    = isset( $input['comments_isso_url'] ) ? esc_url_raw( trim( (string) $input['comments_isso_url'] ) ) : '';
		$out['comments_custom']      = isset( $input['comments_custom'] ) ? wp_kses_post( (string) $input['comments_custom'] ) : '';

		$mapping                 = isset( $input['comments_mapping'] ) ? sanitize_key( (string) $input['comments_mapping'] ) : 'pathname';
		$out['comments_mapping'] = in_array( $mapping, array( 'pathname', 'url', 'title', 'og:title' ), true ) ? $mapping : 'pathname';

		$issue                      = isset( $input['comments_issue_term'] ) ? sanitize_key( (string) $input['comments_issue_term'] ) : 'pathname';
		$out['comments_issue_term'] = in_array( $issue, array( 'pathname', 'url', 'title', 'og:title' ), true ) ? $issue : 'pathname';

		$out['comments_theme'] = isset( $input['comments_theme'] ) ? sanitize_key( (string) $input['comments_theme'] ) : 'preferred_color_scheme';

		$out['page_404'] = ( isset( $input['page_404'] ) && 'builtin' === $input['page_404'] ) ? 'builtin' : 'theme';

		// Path rewrite (opt-in). Sanitize to a safe, relative, single-segment-or-
		// nested folder name with no traversal, backslashes or leading slash.
		$uploads_path = isset( $input['uploads_path'] ) ? (string) $input['uploads_path'] : $d['uploads_path'];
		$uploads_path = str_replace( '\\', '/', $uploads_path );
		$uploads_path = trim( $uploads_path, '/' );
		$uploads_path = preg_replace( '#/{2,}#', '/', $uploads_path );
		if ( '' === $uploads_path || preg_match( '#(^|/)\.\.(/|$)#', $uploads_path ) || preg_match( '#[^a-zA-Z0-9_./-]#', $uploads_path ) ) {
			$uploads_path = $d['uploads_path'];
		}
		$out['uploads_path'] = $uploads_path;

		$batch             = isset( $input['batch_size'] ) ? absint( $input['batch_size'] ) : $d['batch_size'];
		$out['batch_size'] = min( 50, max( 1, $batch ) );

		$max_asset_mb        = isset( $input['max_asset_mb'] ) ? absint( $input['max_asset_mb'] ) : $d['max_asset_mb'];
		$out['max_asset_mb'] = min( 1024, max( 1, $max_asset_mb ) );

		$out['serve_static_ttl']  = min( 720, max( 1, isset( $input['serve_static_ttl'] ) ? absint( $input['serve_static_ttl'] ) : $d['serve_static_ttl'] ) );
		$out['keep_exports']      = min( 50, max( 1, isset( $input['keep_exports'] ) ? absint( $input['keep_exports'] ) : $d['keep_exports'] ) );
		$out['history_show']      = min( 20, max( 1, isset( $input['history_show'] ) ? absint( $input['history_show'] ) : $d['history_show'] ) );
		$out['publications_show'] = min( 20, max( 1, isset( $input['publications_show'] ) ? absint( $input['publications_show'] ) : $d['publications_show'] ) );
		$out['publications_keep'] = min( 100, max( 1, isset( $input['publications_keep'] ) ? absint( $input['publications_keep'] ) : $d['publications_keep'] ) );

		$out['public_url']      = isset( $input['public_url'] ) ? esc_url_raw( trim( (string) $input['public_url'] ) ) : '';
		$out['additional_urls'] = isset( $input['additional_urls'] ) ? sanitize_textarea_field( (string) $input['additional_urls'] ) : '';
		$out['exclude_urls']    = isset( $input['exclude_urls'] ) ? sanitize_textarea_field( (string) $input['exclude_urls'] ) : '';

		$rules_input = isset( $input['url_rules'] ) ? (string) $input['url_rules'] : '';
		$rules_clean = AOUWAL_URL_Rules::sanitize_text( $rules_input );

		// Migrate the legacy lists the first time the new box is saved. An
		// explicit rule list always wins, and clearing it brings the legacy
		// lists back only while they still hold values.
		if ( '' === $rules_clean && '' === trim( (string) self::get( 'url_rules', '' ) ) ) {
			$legacy = AOUWAL_URL_Rules::legacy_text( $out['additional_urls'], $out['exclude_urls'] );
			if ( '' !== $legacy ) {
				$rules_clean = AOUWAL_URL_Rules::sanitize_text( $legacy );
			}
		}

		$out['url_rules'] = $rules_clean;

		$out['mirror_external_assets'] = ! empty( $input['mirror_external_assets'] ) ? 1 : 0;
		$hosts                         = array();
		$hosts_raw                     = isset( $input['external_asset_hosts'] ) ? (string) $input['external_asset_hosts'] : '';
		foreach ( preg_split( '/\R/', $hosts_raw ) as $host_line ) {
			$host = AOUWAL_External_Assets::normalize_host( $host_line );
			if ( '' !== $host ) {
				$hosts[] = $host;
			}
			if ( count( $hosts ) >= 50 ) {
				break;
			}
		}
		$out['external_asset_hosts'] = implode( "\n", array_values( array_unique( $hosts ) ) );

		$image_mode                = isset( $input['image_optimization'] ) ? sanitize_key( (string) $input['image_optimization'] ) : 'off';
		$out['image_optimization'] = in_array( $image_mode, AOUWAL_Image_Optimizer::MODES, true ) ? $image_mode : 'off';
		$out['image_quality']      = min( 100, max( 30, isset( $input['image_quality'] ) ? absint( $input['image_quality'] ) : 82 ) );
		$out['image_max_mb']       = min( 100, max( 1, isset( $input['image_max_mb'] ) ? absint( $input['image_max_mb'] ) : 10 ) );
		$out['image_budget']       = min( 120, max( 5, isset( $input['image_budget'] ) ? absint( $input['image_budget'] ) : 20 ) );

		$out['static_search']       = ! empty( $input['static_search'] ) ? 1 : 0;
		$out['search_index_max_mb'] = min( 50, max( 1, isset( $input['search_index_max_mb'] ) ? absint( $input['search_index_max_mb'] ) : 5 ) );

		$engine = isset( $input['search_engine'] ) ? sanitize_key( (string) $input['search_engine'] ) : '';
		if ( ! in_array( $engine, array( 'none', 'builtin', 'fuse', 'pagefind' ), true ) ) {
			$engine = $out['static_search'] ? 'builtin' : 'none';
		}
		$out['search_engine'] = $engine;
		// The engines are mutually exclusive; the built-in flag stays for code
		// paths and saved settings that predate the engine choice, so both JSON
		// index engines keep it on.
		$out['static_search'] = in_array( $engine, array( 'builtin', 'fuse' ), true ) ? 1 : 0;

		$out['pagefind_binary']      = isset( $input['pagefind_binary'] )
			? substr( sanitize_text_field( (string) $input['pagefind_binary'] ), 0, 500 )
			: (string) $d['pagefind_binary'];
		$out['pagefind_binary']      = '' === trim( $out['pagefind_binary'] ) ? 'pagefind' : $out['pagefind_binary'];
		$out['pagefind_max_seconds'] = min( 600, max( 10, isset( $input['pagefind_max_seconds'] ) ? absint( $input['pagefind_max_seconds'] ) : 120 ) );

		$out['request_timeout'] = min( 120, max( 1, isset( $input['request_timeout'] ) ? (int) $input['request_timeout'] : $d['request_timeout'] ) );
		$out['request_delay']   = min( 3000, max( 0, isset( $input['request_delay'] ) ? (int) $input['request_delay'] : $d['request_delay'] ) );
		$out['retry_count']     = min( 5, max( 0, isset( $input['retry_count'] ) ? (int) $input['retry_count'] : $d['retry_count'] ) );

		$origin_input        = isset( $input['crawl_origin'] ) ? trim( (string) $input['crawl_origin'] ) : '';
		$out['crawl_origin'] = AOUWAL_Network::sanitize_origin( $origin_input );
		if ( '' !== $origin_input && '' === $out['crawl_origin'] ) {
			self::notice(
				'aouwal_crawl_origin',
				__( 'The custom crawl origin was ignored. Use an http:// or https:// URL with a host, without credentials, a query string or a fragment.', 'aouwal-static-site-export' )
			);
		}

		$out['tls_mode'] = ( isset( $input['tls_mode'] ) && in_array( $input['tls_mode'], array( 'auto', 'strict', 'ca' ), true ) )
			? (string) $input['tls_mode']
			: 'auto';

		$out['tls_ca_file'] = isset( $input['tls_ca_file'] ) ? sanitize_text_field( (string) $input['tls_ca_file'] ) : '';
		if ( 'ca' === $out['tls_mode'] ) {
			if ( '' === $out['tls_ca_file'] || ! is_readable( $out['tls_ca_file'] ) ) {
				self::notice(
					'aouwal_tls_ca_file',
					__( 'The CA bundle path is empty or not readable, so certificates are verified against the system bundle instead.', 'aouwal-static-site-export' )
				);
			}
		}

		// HTTP Basic Auth. A blank password field keeps the stored password, so
		// saving an unrelated setting does not wipe it. Removal is explicit.
		$stored           = self::all();
		$out['auth_user'] = isset( $input['auth_user'] ) ? sanitize_text_field( (string) $input['auth_user'] ) : '';
		$out['auth_pass'] = isset( $stored['auth_pass'] ) ? (string) $stored['auth_pass'] : '';

		if ( ! empty( $input['auth_clear'] ) ) {
			$out['auth_user'] = '';
			$out['auth_pass'] = '';
		} elseif ( isset( $input['auth_pass'] ) && '' !== (string) $input['auth_pass'] ) {
			$encrypted = AOUWAL_Network::encrypt( (string) $input['auth_pass'] );
			if ( is_wp_error( $encrypted ) ) {
				self::notice( 'aouwal_auth_pass', $encrypted->get_error_message() );
			} else {
				$out['auth_pass'] = (string) $encrypted;
			}
		}

		// While staging is active the same fields edit the staging profile, so
		// the production values stay untouched. Shared settings still save to
		// the base option in both environments.
		if ( class_exists( 'AOUWAL_Environment' ) && AOUWAL_Environment::is_enabled() && AOUWAL_Environment::is_staging() ) {
			$base    = AOUWAL_Environment::base_settings();
			$staging = array();
			foreach ( AOUWAL_Environment::scoped_keys() as $key ) {
				if ( array_key_exists( $key, $out ) ) {
					$staging[ $key ] = $out[ $key ];
					$out[ $key ]     = array_key_exists( $key, $base ) ? $base[ $key ] : '';
				}
			}
			AOUWAL_Environment::store_staging( $staging );
		}

		return wp_parse_args( $out, $d );
	}

	/**
	 * Validate custom `_headers` content.
	 *
	 * A valid block is a path line starting with "/" followed by one or more
	 * indented "Name: value" lines. Comments start with "#". Invalid input is
	 * discarded and the previously saved value is kept.
	 *
	 * @param string $text Raw textarea.
	 * @return string
	 */
	protected static function sanitize_custom_headers( $text ) {
		$text = str_replace( array( "\r\n", "\r" ), "\n", (string) $text );
		$text = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text );
		$text = trim( $text );

		if ( '' === $text ) {
			return '';
		}

		$previous = (string) self::get( 'custom_headers', '' );
		if ( strlen( $text ) > 20000 ) {
			self::notice( 'aouwal_custom_headers_size', __( 'Custom headers were not saved: the block is larger than 20 KB.', 'aouwal-static-site-export' ) );
			return $previous;
		}

		$has_path     = false;
		$has_header   = false;
		$valid        = true;
		$current_path = false;

		foreach ( explode( "\n", $text ) as $line ) {
			if ( '' === trim( $line ) || 0 === strpos( ltrim( $line ), '#' ) ) {
				continue;
			}
			if ( 0 === strpos( $line, '/' ) && ltrim( $line ) === $line ) {
				$has_path     = true;
				$current_path = true;
				continue;
			}
			if ( $current_path && preg_match( '/^\s+[A-Za-z0-9-]+:\s*\S/', $line ) ) {
				$has_header = true;
				continue;
			}
			$valid = false;
			break;
		}

		if ( ! $valid || ! $has_path || ! $has_header ) {
			self::notice(
				'aouwal_custom_headers_invalid',
				__( 'Custom headers were not saved. Use a path such as /assets/* on its own line, then indented lines such as "  Cache-Control: public, max-age=31536000".', 'aouwal-static-site-export' )
			);
			return $previous;
		}

		return $text;
	}

	/**
	 * Return the parsed list of additional URLs.
	 *
	 * @return string[]
	 */
	public static function additional_urls() {
		return self::parse_lines( (string) self::get( 'additional_urls', '' ) );
	}

	/**
	 * Return the parsed list of excluded URL patterns.
	 *
	 * @return string[]
	 */
	public static function exclude_urls() {
		return self::parse_lines( (string) self::get( 'exclude_urls', '' ) );
	}

	/**
	 * Split a textarea into trimmed, non-empty lines.
	 *
	 * @param string $text Raw text.
	 * @return string[]
	 */
	private static function parse_lines( $text ) {
		$lines = preg_split( '/\r\n|\r|\n/', $text );
		$out   = array();
		foreach ( (array) $lines as $line ) {
			$line = trim( $line );
			if ( '' !== $line ) {
				$out[] = $line;
			}
		}
		return $out;
	}
}
