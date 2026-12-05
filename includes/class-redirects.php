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
	 * Host of this site, lowercase.
	 *
	 * @return string
	 */
	protected static function site_host() {
		return strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
	}
}
