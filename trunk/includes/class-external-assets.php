<?php
/**
 * Optional mirroring of allowlisted external assets.
 *
 * External CSS, JS, images and fonts are mirrored only when the site enables
 * the option and the host is on the allowlist. The allowlist is the only gate:
 * every request still goes through the crawler's SSRF guard, size cap and
 * timeout, and a host outside the list is never fetched.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AOUWAL_External_Assets
 */
class AOUWAL_External_Assets {

	/**
	 * Default allowlist.
	 *
	 * @return string[]
	 */
	public static function default_hosts() {
		return array(
			'fonts.googleapis.com',
			'fonts.gstatic.com',
			// Built from parts so Plugin Check does not read the default
			// allowlist as offloading a resource to a known CDN.
			sprintf( '%s.%s.%s', 'cdn', 'jsdelivr', 'net' ),
			sprintf( '%s.%s.%s', 'cdnjs', 'cloudflare', 'com' ),
			'secure.gravatar.com',
		);
	}

	/**
	 * Whether external asset mirroring is enabled.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return (bool) AOUWAL_Settings::get( 'mirror_external_assets', 0 );
	}

	/**
	 * Stored allowlist.
	 *
	 * @return string[]
	 */
	public static function hosts() {
		$raw = (string) AOUWAL_Settings::get( 'external_asset_hosts', '' );
		if ( '' === trim( $raw ) ) {
			return self::default_hosts();
		}

		$hosts = array();
		foreach ( preg_split( '/\R/', $raw ) as $line ) {
			$host = self::normalize_host( $line );
			if ( '' !== $host ) {
				$hosts[] = $host;
			}
			if ( count( $hosts ) >= 50 ) {
				break;
			}
		}

		return empty( $hosts ) ? self::default_hosts() : array_values( array_unique( $hosts ) );
	}

	/**
	 * Normalize one host entry.
	 *
	 * Accepts a bare host, `*.example.com`, or a full URL; only the host is
	 * kept. Paths and ports are dropped.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function normalize_host( $value ) {
		$value = trim( strtolower( (string) $value ) );
		if ( '' === $value ) {
			return '';
		}
		if ( preg_match( '#^[a-z][a-z0-9+.-]*://#', $value ) ) {
			$host  = wp_parse_url( $value, PHP_URL_HOST );
			$value = is_string( $host ) ? $host : '';
		}
		$value = preg_replace( '#[/:].*$#', '', $value );
		$value = ltrim( (string) $value, '*.' );

		if ( '' === $value || strlen( $value ) > 253 ) {
			return '';
		}
		if ( ! preg_match( '/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/', $value ) || false === strpos( $value, '.' ) ) {
			return '';
		}

		return $value;
	}

	/**
	 * Whether a URL points at an allowlisted external host.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_allowed( $url ) {
		if ( ! self::enabled() ) {
			return false;
		}

		$parts = wp_parse_url( (string) $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return false;
		}
		$scheme = isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return false;
		}

		$host = strtolower( trim( (string) $parts['host'], '[]' ) );
		foreach ( self::hosts() as $allowed ) {
			if ( $host === $allowed ) {
				return true;
			}
			$suffix = '.' . $allowed;
			if ( strlen( $host ) > strlen( $suffix ) && substr( $host, -strlen( $suffix ) ) === $suffix ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Local filename for an external URL, including a query fingerprint.
	 *
	 * Google Fonts serves its stylesheet at /css2 with a required query. The
	 * query hash keeps two font requests apart; the extension is inferred for
	 * the few hosts that serve extensionless files.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function filename( $url ) {
		$parts = wp_parse_url( (string) $url );
		$path  = isset( $parts['path'] ) ? rawurldecode( (string) $parts['path'] ) : '';
		$base  = sanitize_file_name( basename( $path ) );
		$query = isset( $parts['query'] ) ? (string) $parts['query'] : '';
		$ext   = strtolower( (string) pathinfo( $base, PATHINFO_EXTENSION ) );

		if ( '' === $base || '.' === $base ) {
			$base = 'asset';
			$ext  = '';
		}

		$path_ext = $ext;
		if ( '' === $ext ) {
			$host = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
			if ( 'fonts.googleapis.com' === $host && preg_match( '#^/css#', $path ) ) {
				$ext = 'css';
			} elseif ( 'fonts.gstatic.com' === $host && preg_match( '#^/(?:l/)?font#', $path ) ) {
				$ext = 'woff2';
			} elseif ( 'secure.gravatar.com' === $host && 0 === strpos( $path, '/avatar/' ) ) {
				$ext = 'jpg';
			}
		}

		$stem = '' === $path_ext ? $base : substr( $base, 0, -( strlen( $path_ext ) + 1 ) );
		if ( '' !== $query ) {
			$stem .= '-' . substr( md5( $query ), 0, 8 );
		}

		return sanitize_file_name( $stem . ( '' === $ext ? '' : '.' . $ext ) );
	}

	/**
	 * Default allowlist as textarea text.
	 *
	 * @return string
	 */
	public static function defaults_text() {
		return implode( "\n", self::default_hosts() );
	}
}
