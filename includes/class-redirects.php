<?php
/**
 * Read enabled redirects from the Redirection plugin.
 *
 * Read-only: the table is queried, never written. Rules are normalised into the
 * shape the export needs for _redirects, .htaccess and nginx.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AOUWAL_Redirects
 */
class AOUWAL_Redirects {

	/**
	 * Upper bound on imported rules, so one huge table cannot bloat the export.
	 */
	const MAX_RULES = 1000;

	/**
	 * Rules skipped during the last items() lookup, grouped by reason.
	 *
	 * @var array<string,int>
	 */
	protected static $skipped = array();

	/**
	 * Whether the Redirection table exists.
	 *
	 * @return bool
	 */
	public static function available() {
		static $exists = null;

		if ( null !== $exists ) {
			return $exists;
		}

		global $wpdb;
		$table  = $wpdb->prefix . 'redirection_items';
		$exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only check of another plugin's own table.

		return $exists;
	}

	/**
	 * Normalised enabled redirects, in Redirection's display order.
	 *
	 * @return array[]
	 */
	public static function items() {
		static $items = null;

		if ( null !== $items ) {
			return $items;
		}

		$items = array();
		if ( ! self::available() ) {
			return $items;
		}

		self::$skipped = array();

		global $wpdb;
		$table = $wpdb->prefix . 'redirection_items';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Read-only query on another plugin's table; the table name is the WordPress prefix plus a fixed suffix.
		$rows = $wpdb->get_results( "SELECT url, action_data, action_code, regex, status, match_type, action_type FROM {$table} WHERE status = 'enabled' ORDER BY position ASC, id ASC", ARRAY_A );

		$seen = array();
		foreach ( (array) $rows as $row ) {
			$type = isset( $row['action_type'] ) ? strtolower( trim( (string) $row['action_type'] ) ) : '';

			// Only a plain URL redirect maps onto a static redirect format.
			// pass, error, random and nothing change behaviour if rewritten.
			if ( '' !== $type && 'url' !== $type ) {
				self::skip( $type );
				continue;
			}

			$reason = 'unsupported';
			$rule   = self::normalize( $row, $reason );
			if ( null === $rule ) {
				self::skip( $reason );
				continue;
			}
			if ( isset( $seen[ $rule['source'] ] ) ) {
				self::skip( 'duplicate' );
				continue;
			}

			$seen[ $rule['source'] ] = true;
			$items[]                 = $rule;

			if ( count( $items ) >= self::MAX_RULES ) {
				break;
			}
		}

		return $items;
	}

	/**
	 * Count one skipped rule.
	 *
	 * @param string $reason Short reason key.
	 * @return void
	 */
	protected static function skip( $reason ) {
		$key = '' !== (string) $reason ? (string) $reason : 'unsupported';

		if ( ! isset( self::$skipped[ $key ] ) ) {
			self::$skipped[ $key ] = 0;
		}

		++self::$skipped[ $key ];
	}

	/**
	 * Skipped rules grouped by reason, from the last items() lookup.
	 *
	 * @return array<string,int>
	 */
	public static function skipped() {
		self::items();

		return self::$skipped;
	}

	/**
	 * Import summary: how many rules are usable and how many are skipped.
	 *
	 * @return array{imported:int,skipped:array<string,int>,skipped_total:int}
	 */
	public static function summary() {
		$items   = self::items();
		$skipped = self::$skipped;

		return array(
			'imported'      => count( $items ),
			'skipped'       => $skipped,
			'skipped_total' => (int) array_sum( $skipped ),
		);
	}

	/**
	 * Number of rules that would be imported.
	 *
	 * @return int
	 */
	public static function count() {
		return count( self::items() );
	}

	/**
	 * Rules in the _redirects format used by Cloudflare Pages and Netlify.
	 *
	 * @return string[]
	 */
	public static function cloudflare_lines() {
		$lines = array();
		$seen  = array();

		foreach ( self::items() as $rule ) {
			$variants = array( $rule['source'] );
			if ( '/' === substr( $rule['source'], -1 ) ) {
				$variants[] = rtrim( $rule['source'], '/' );
			} else {
				$variants[] = $rule['source'] . '/';
			}

			foreach ( $variants as $source ) {
				if ( '' === $source || '/' === $source || isset( $seen[ $source ] ) ) {
					continue;
				}
				$seen[ $source ] = true;
				$lines[]         = $source . ' ' . $rule['target'] . ' ' . $rule['code'];
			}
		}

		return $lines;
	}

	/**
	 * Apache rules for the generated .htaccess file.
	 *
	 * @return string[]
	 */
	public static function apache_lines() {
		$rules = array();
		foreach ( self::items() as $rule ) {
			$pattern = preg_quote( ltrim( rtrim( $rule['source'], '/' ), '/' ), '#' );
			$rules[] = '  RewriteRule ^' . $pattern . '/?$ ' . $rule['target'] . ' [R=' . $rule['code'] . ',L]';
		}

		if ( empty( $rules ) ) {
			return array();
		}

		$lines   = array();
		$lines[] = '# Imported from Redirection';
		$lines[] = '<IfModule mod_rewrite.c>';
		$lines[] = '  RewriteEngine On';
		$lines   = array_merge( $lines, $rules );
		$lines[] = '</IfModule>';

		return $lines;
	}

	/**
	 * Nginx rules for the copyable server snippet.
	 *
	 * @return string[]
	 */
	public static function nginx_lines() {
		$rules = array();
		foreach ( self::items() as $rule ) {
			$pattern = preg_quote( rtrim( $rule['source'], '/' ), '#' );
			$rules[] = 'location ~ ^' . $pattern . '/?$ {';
			$rules[] = '    return ' . $rule['code'] . ' ' . $rule['target'] . ';';
			$rules[] = '}';
		}

		if ( empty( $rules ) ) {
			return array();
		}

		return array_merge( array( '# Imported from Redirection' ), $rules );
	}

	/**
	 * Validated rules from the custom redirects textarea.
	 *
	 * @return array[]
	 */
	public static function custom_rules() {
		static $cache = array();

		$text = (string) AOUWAL_Settings::get( 'custom_redirects', '' );
		if ( array_key_exists( $text, $cache ) ) {
			return $cache[ $text ];
		}

		$rules = array();

		foreach ( preg_split( '/\R/', $text ) as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line || '#' === $line[0] ) {
				continue;
			}
			$parts = preg_split( '/\s+/', $line );
			if ( count( $parts ) < 2 || count( $parts ) > 3 ) {
				continue;
			}
			$code = isset( $parts[2] ) ? (int) $parts[2] : 301;
			$rule = self::normalize_manual( $parts[0], $parts[1], $code );
			if ( null !== $rule ) {
				$rules[] = $rule;
			}
		}

		$cache[ $text ] = $rules;
		return $rules;
	}

	/**
	 * Old slugs from _wp_old_slug meta, as 301s to the current permalink.
	 *
	 * @return array[]
	 */
	public static function old_slug_rules() {
		static $rules = null;

		if ( null !== $rules ) {
			return $rules;
		}

		$rules = array();
		if ( ! AOUWAL_Settings::get( 'import_old_slugs', 0 ) ) {
			return $rules;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- One read of core post meta at export start; caching could hide a slug change.
		$rows = $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_old_slug' ORDER BY post_id, meta_id" );

		$seen = array();
		foreach ( (array) $rows as $row ) {
			$post = get_post( (int) $row->post_id );
			if ( ! $post || 'publish' !== $post->post_status ) {
				continue;
			}

			$permalink = get_permalink( $post );
			$slug      = (string) $post->post_name;
			$old       = sanitize_title( (string) $row->meta_value );
			if ( ! $permalink || '' === $slug || '' === $old || $old === $slug ) {
				continue;
			}

			$path = (string) wp_parse_url( $permalink, PHP_URL_PATH );
			$pos  = strrpos( $path, '/' . $slug );
			if ( false === $pos ) {
				continue;
			}

			$source = substr( $path, 0, $pos ) . '/' . $old . substr( $path, $pos + 1 + strlen( $slug ) );
			$source = self::strip_base( $source );
			$target = self::strip_base( $path );

			if ( $source === $target || isset( $seen[ $source ] ) ) {
				continue;
			}

			$seen[ $source ] = true;
			$rules[]         = array(
				'source' => $source,
				'target' => $target,
				'code'   => 301,
			);
		}

		return $rules;
	}

	/**
	 * Extra redirect groups in output order, deduplicated by source.
	 *
	 * @return array<string,array[]>
	 */
	public static function groups() {
		$groups = array();
		$seen   = array();

		$add = static function ( $label, array $rules ) use ( &$groups, &$seen ) {
			$kept = array();
			foreach ( $rules as $rule ) {
				if ( isset( $seen[ $rule['source'] ] ) ) {
					continue;
				}
				$seen[ $rule['source'] ] = true;
				$kept[]                  = $rule;
			}
			if ( ! empty( $kept ) ) {
				$groups[ $label ] = $kept;
			}
		};

		$add( __( 'Custom redirects', 'aouwal-static-site-export' ), self::custom_rules() );
		if ( AOUWAL_Settings::get( 'import_redirection', 0 ) ) {
			$add( __( 'Imported from Redirection', 'aouwal-static-site-export' ), self::items() );
		}
		$add( __( 'Old slugs', 'aouwal-static-site-export' ), self::old_slug_rules() );

		return $groups;
	}

	/**
	 * Extra rules in _redirects format, with comments and slash variants.
	 *
	 * @return string[]
	 */
	public static function cloudflare_extra_lines() {
		$lines = array();
		foreach ( self::groups() as $label => $rules ) {
			$lines[] = '';
			$lines[] = '# ' . $label;
			$seen    = array();
			foreach ( $rules as $rule ) {
				$variants = array( $rule['source'] );
				if ( '*' !== substr( $rule['source'], -1 ) ) {
					$variants[] = rtrim( $rule['source'], '/' );
					$variants[] = rtrim( $rule['source'], '/' ) . '/';
				}
				foreach ( $variants as $source ) {
					if ( '' === $source || '/' === $source || isset( $seen[ $source ] ) ) {
						continue;
					}
					$seen[ $source ] = true;
					$lines[]         = $source . ' ' . $rule['target'] . ' ' . $rule['code'];
				}
			}
		}

		return $lines;
	}

	/**
	 * Extra rules for the generated .htaccess file.
	 *
	 * @return string[]
	 */
	public static function apache_extra_lines() {
		$groups = self::groups();
		if ( empty( $groups ) ) {
			return array();
		}

		$lines   = array();
		$lines[] = '<IfModule mod_rewrite.c>';
		$lines[] = '  RewriteEngine On';

		foreach ( $groups as $label => $rules ) {
			$lines[] = '';
			$lines[] = '  # ' . $label;
			foreach ( $rules as $rule ) {
				$lines[] = '  ' . self::apache_rule( $rule );
			}
		}

		$lines[] = '</IfModule>';

		return $lines;
	}

	/**
	 * Extra rules for the nginx snippet.
	 *
	 * @return string[]
	 */
	public static function nginx_extra_lines() {
		$lines = array();

		foreach ( self::groups() as $label => $rules ) {
			$lines[] = '# ' . $label;
			foreach ( $rules as $rule ) {
				$pattern = str_replace( '\*', '(.*)', preg_quote( rtrim( $rule['source'], '/' ), '#' ) );
				$target  = str_replace( ':splat', '$1', $rule['target'] );
				$lines[] = 'location ~ ^' . $pattern . '/?$ {';
				$lines[] = '    return ' . $rule['code'] . ' ' . $target . ';';
				$lines[] = '}';
			}
			$lines[] = '';
		}

		return $lines;
	}

	/**
	 * One Apache RewriteRule, including wildcard sources.
	 *
	 * @param array $rule Redirect rule.
	 * @return string
	 */
	protected static function apache_rule( array $rule ) {
		$source  = ltrim( rtrim( $rule['source'], '/' ), '/' );
		$pattern = str_replace( '\*', '(.*)', preg_quote( $source, '#' ) );
		$target  = str_replace( ':splat', '$1', $rule['target'] );

		return 'RewriteRule ^' . $pattern . '/?$ ' . $target . ' [R=' . (int) $rule['code'] . ',L]';
	}

	/**
	 * Validate the custom redirects textarea.
	 *
	 * Valid lines are normalized and kept; comments and blank lines survive.
	 * Invalid and duplicate lines are removed and reported by line number.
	 *
	 * @param string   $text   Raw textarea value.
	 * @param string[] $errors Collected error messages.
	 * @return string
	 */
	public static function sanitize_text( $text, &$errors ) {
		$errors = array();
		$out    = array();
		$seen   = array();

		foreach ( preg_split( '/\R/', (string) $text ) as $index => $line ) {
			$number = $index + 1;
			$line   = trim( (string) $line );

			if ( '' === $line ) {
				continue;
			}
			if ( '#' === $line[0] ) {
				$out[] = $line;
				continue;
			}

			$parts = preg_split( '/\s+/', $line );
			if ( count( $parts ) < 2 || count( $parts ) > 3 ) {
				/* translators: %d: line number. */
				$errors[] = sprintf( __( 'Line %d: use "source destination [status]".', 'aouwal-static-site-export' ), $number );
				continue;
			}

			$code = isset( $parts[2] ) ? (int) $parts[2] : 301;
			if ( ! in_array( $code, array( 301, 302, 303, 307, 308 ), true ) ) {
				/* translators: %d: line number. */
				$errors[] = sprintf( __( 'Line %d: status must be 301, 302, 303, 307 or 308.', 'aouwal-static-site-export' ), $number );
				continue;
			}

			$rule = self::normalize_manual( $parts[0], $parts[1], $code );
			if ( null === $rule ) {
				/* translators: %d: line number. */
				$errors[] = sprintf( __( 'Line %d: the source must be a path on this site, and the target cannot be empty or identical to the source.', 'aouwal-static-site-export' ), $number );
				continue;
			}

			if ( isset( $seen[ $rule['source'] ] ) ) {
				/* translators: 1: line number, 2: source path. */
				$errors[] = sprintf( __( 'Line %1$d: duplicate source %2$s, skipped.', 'aouwal-static-site-export' ), $number, $rule['source'] );
				continue;
			}

			$seen[ $rule['source'] ] = true;
			$out[]                   = $rule['source'] . ' ' . $rule['target'] . ' ' . $rule['code'];
		}

		return implode( "\n", $out );
	}

	/**
	 * Validate one manual rule.
	 *
	 * @param string $source Source path or absolute URL.
	 * @param string $target Target path or absolute URL.
	 * @param int    $code   HTTP status.
	 * @return array|null
	 */
	protected static function normalize_manual( $source, $target, $code ) {
		$source = trim( (string) $source );
		$target = trim( (string) $target );

		if ( '' === $source || '' === $target || ! in_array( (int) $code, array( 301, 302, 303, 307, 308 ), true ) ) {
			return null;
		}
		if ( preg_match( '/[\r\n]/', $source . $target ) ) {
			return null;
		}

		if ( 0 === strpos( $source, 'http://' ) || 0 === strpos( $source, 'https://' ) ) {
			$host = strtolower( (string) wp_parse_url( $source, PHP_URL_HOST ) );
			if ( self::site_host() !== $host ) {
				return null;
			}
			$source = self::strip_base( (string) wp_parse_url( $source, PHP_URL_PATH ) );
		}

		$source = self::strip_base( $source );

		if ( '' === $source || '/' !== $source[0] || false !== strpos( $source, '?' ) || false !== strpos( $source, '#' ) ) {
			return null;
		}

		if ( '/' !== $target[0] && 0 !== strpos( $target, 'http://' ) && 0 !== strpos( $target, 'https://' ) ) {
			$target = '/' . $target;
		}
		if ( '/' === $target[0] ) {
			$target = self::strip_base( $target );
		}

		if ( $source === $target ) {
			return null;
		}

		return array(
			'source' => $source,
			'target' => $target,
			'code'   => (int) $code,
		);
	}

	/**
	 * Turn one Redirection row into a rule, or null when it cannot be exported.
	 *
	 * @param array       $row    Table row.
	 * @param string|null $reason Set to a short reason key when null is returned.
	 * @return array|null
	 */
	protected static function normalize( array $row, &$reason = null ) {
		$reason = 'unsupported';
		$source = isset( $row['url'] ) ? trim( (string) $row['url'] ) : '';
		$target = isset( $row['action_data'] ) ? trim( (string) $row['action_data'] ) : '';

		if ( '' === $source ) {
			$reason = 'missing_source';
			return null;
		}
		if ( '' === $target ) {
			$reason = 'missing_target';
			return null;
		}

		// Regex, wildcard and query-based sources cannot be expressed in
		// _redirects without changing their meaning.
		if ( ! empty( $row['regex'] ) || preg_match( '/[\s?#*]/', $source ) ) {
			$reason = 'pattern';
			return null;
		}

		$match_type = isset( $row['match_type'] ) ? strtolower( trim( (string) $row['match_type'] ) ) : '';
		if ( '' !== $match_type && 'url' !== $match_type ) {
			$reason = 'match_type';
			return null;
		}

		if ( 0 === strpos( $source, 'http://' ) || 0 === strpos( $source, 'https://' ) ) {
			$host = strtolower( (string) wp_parse_url( $source, PHP_URL_HOST ) );
			if ( self::site_host() !== $host ) {
				$reason = 'external_source';
				return null;
			}
			$source = (string) wp_parse_url( $source, PHP_URL_PATH );
		}

		if ( '' === $source || '/' === $source ) {
			$reason = 'root_source';
			return null;
		}
		if ( '/' !== $source[0] ) {
			$source = '/' . $source;
		}

		if ( preg_match( '/[\r\n]/', $target ) ) {
			$reason = 'invalid_target';
			return null;
		}
		if ( 0 !== strpos( $target, 'http://' ) && 0 !== strpos( $target, 'https://' ) && '/' !== $target[0] ) {
			$target = '/' . $target;
		}

		$code = isset( $row['action_code'] ) ? (int) $row['action_code'] : 301;
		if ( ! in_array( $code, array( 301, 302, 303, 307, 308 ), true ) ) {
			$code = 301;
		}

		if ( $source === $target ) {
			$reason = 'loop';
			return null;
		}

		$reason = '';

		return array(
			'source' => $source,
			'target' => $target,
			'code'   => $code,
		);
	}

	/**
	 * Remove the site's home path from an export-relative path.
	 *
	 * @param string $path Path or absolute URL path.
	 * @return string
	 */
	protected static function strip_base( $path ) {
		$base = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$base = untrailingslashit( $base );

		if ( '' === $base || '/' === $base ) {
			return $path;
		}
		if ( $path === $base ) {
			return '/';
		}
		if ( 0 === strpos( $path, $base . '/' ) ) {
			return substr( $path, strlen( $base ) );
		}

		return $path;
	}

	/**
	 * Host of this site, lowercase.
	 *
	 * @return string
	 */
	protected static function site_host() {
		return strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
	}
}
