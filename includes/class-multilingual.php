<?php
/**
 * Multilingual URL helpers for WPML, Polylang and TranslatePress.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AOUWAL_Multilingual
 *
 * Sites without a multilingual plugin return an empty language list, so every
 * caller keeps the single-language behaviour unchanged. When a plugin is
 * active, URLs are produced for each language with the same path prefix
 * structure the live site uses (for example /de/ and /fr/).
 */
class AOUWAL_Multilingual {

	/**
	 * Cached normalized language map, or null before detection.
	 *
	 * @var array<string,array{code:string,slug:string,locale:string,home:string,path:string,host:string,default:bool}>|null
	 */
	protected static $languages = null;

	/**
	 * Detected plugin key: polylang, wpml, translatepress, filter or empty.
	 *
	 * @var string
	 */
	protected static $plugin = '';

	/**
	 * Clear the language cache.
	 *
	 * @return void
	 */
	public static function flush() {
		self::$languages = null;
		self::$plugin    = '';
	}

	/**
	 * Whether a multilingual plugin (or filter) provides more than one language.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return ! empty( self::languages() );
	}

	/**
	 * Detected integration key.
	 *
	 * @return string
	 */
	public static function plugin() {
		self::languages();
		return self::$plugin;
	}

	/**
	 * Active languages keyed by language code.
	 *
	 * Each entry has code, slug, locale, home (trailing slash), path (home URL
	 * path without trailing slash), host and default.
	 *
	 * @return array<string,array{code:string,slug:string,locale:string,home:string,path:string,host:string,default:bool}>
	 */
	public static function languages() {
		if ( null !== self::$languages ) {
			return self::$languages;
		}

		$plugin = '';
		$raw    = array();

		if ( function_exists( 'pll_languages_list' ) ) {
			$plugin  = 'polylang';
			$slugs   = array_values( array_filter( array_map( 'strval', (array) pll_languages_list() ) ) );
			$default = function_exists( 'pll_default_language' ) ? (string) pll_default_language() : '';
			if ( '' === $default && ! empty( $slugs ) ) {
				$default = (string) $slugs[0];
			}
			foreach ( $slugs as $slug ) {
				$home         = function_exists( 'pll_home_url' ) ? (string) pll_home_url( $slug ) : home_url( '/' );
				$raw[ $slug ] = array(
					'code'    => $slug,
					'slug'    => $slug,
					'home'    => $home,
					'default' => $slug === $default,
				);
			}
		} elseif ( function_exists( 'icl_get_languages' ) ) {
			$plugin  = 'wpml';
			$entries = (array) icl_get_languages( 'skip_missing=0' );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party WPML hook.
			$default = (string) apply_filters( 'wpml_default_language', null );
			if ( '' === $default && function_exists( 'wpml_get_default_language' ) ) {
				$default = (string) wpml_get_default_language();
			}
			foreach ( $entries as $key => $data ) {
				if ( ! is_array( $data ) || empty( $data['url'] ) ) {
					continue;
				}
				$code         = isset( $data['language_code'] ) ? (string) $data['language_code'] : (string) $key;
				$raw[ $code ] = array(
					'code'    => $code,
					'slug'    => $code,
					'locale'  => isset( $data['default_locale'] ) ? (string) $data['default_locale'] : '',
					'home'    => (string) $data['url'],
					'default' => $code === $default,
				);
			}
		} else {
			$trp = get_option( 'trp_settings', false );
			if ( is_array( $trp ) && ! empty( $trp['url-slugs'] ) && is_array( $trp['url-slugs'] ) ) {
				$plugin     = 'translatepress';
				$default    = isset( $trp['default-language'] ) ? (string) $trp['default-language'] : '';
				$add_prefix = ! empty( $trp['add-subdirectory-for-default-language'] );
				$base       = untrailingslashit( home_url() );
				foreach ( $trp['url-slugs'] as $code => $slug ) {
					$code = (string) $code;
					$slug = (string) $slug;
					$home = $base . '/';
					if ( '' !== $slug && ( $code !== $default || $add_prefix ) ) {
						$home = $base . '/' . trim( $slug, '/' ) . '/';
					}
					$raw[ $code ] = array(
						'code'    => $code,
						'slug'    => $slug,
						'home'    => $home,
						'default' => $code === $default,
					);
				}
			}
		}

		if ( has_filter( 'aouwal_multilingual_languages' ) ) {
			$filtered = apply_filters( 'aouwal_multilingual_languages', $raw );
			if ( is_array( $filtered ) ) {
				$raw = $filtered;
				if ( '' === $plugin ) {
					$plugin = 'filter';
				}
			}
		}

		self::$plugin    = $plugin;
		self::$languages = self::normalize_languages( $raw );

		return self::$languages;
	}

	/**
	 * Normalize a raw language list into the internal shape.
	 *
	 * Accepts code => home string, code => array, or a list of arrays/URLs.
	 *
	 * @param array $raw Raw language definitions.
	 * @return array<string,array{code:string,slug:string,locale:string,home:string,path:string,host:string,default:bool}>
	 */
	protected static function normalize_languages( array $raw ) {
		$languages = array();
		$order     = 0;

		foreach ( $raw as $key => $data ) {
			$code = '';
			if ( is_string( $data ) ) {
				$code = is_string( $key ) ? (string) $key : self::code_from_home( $data );
				$data = array( 'home' => $data );
			}
			if ( ! is_array( $data ) ) {
				continue;
			}
			if ( '' === $code ) {
				$code = isset( $data['code'] ) ? (string) $data['code'] : ( is_string( $key ) ? (string) $key : '' );
			}
			if ( '' === $code ) {
				$code = isset( $data['slug'] ) ? (string) $data['slug'] : '';
			}
			if ( '' === $code || isset( $languages[ $code ] ) ) {
				continue;
			}
			$home = isset( $data['home'] ) ? trim( (string) $data['home'] ) : '';
			if ( '' === $home ) {
				$home = home_url( '/' );
			}
			$home  = trailingslashit( $home );
			$parts = wp_parse_url( $home );
			$path  = isset( $parts['path'] ) ? untrailingslashit( (string) $parts['path'] ) : '';
			if ( '/' === $path ) {
				$path = '';
			}

			$languages[ $code ] = array(
				'code'    => $code,
				'slug'    => isset( $data['slug'] ) && '' !== (string) $data['slug'] ? (string) $data['slug'] : strtolower( $code ),
				'locale'  => isset( $data['locale'] ) ? (string) $data['locale'] : '',
				'home'    => $home,
				'path'    => $path,
				'host'    => isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '',
				'default' => ! empty( $data['default'] ),
				'_order'  => $order++,
			);
		}

		if ( empty( $languages ) ) {
			return array();
		}

		$has_default = false;
		foreach ( $languages as $language ) {
			if ( $language['default'] ) {
				$has_default = true;
				break;
			}
		}
		if ( ! $has_default ) {
			$first                          = array_key_first( $languages );
			$languages[ $first ]['default'] = true;
		}
		$seen_default = false;
		foreach ( $languages as $code => $language ) {
			if ( $language['default'] ) {
				if ( $seen_default ) {
					$languages[ $code ]['default'] = false;
				}
				$seen_default = true;
			}
			unset( $languages[ $code ]['_order'] );
		}

		return $languages;
	}

	/**
	 * Guess a language code from a language home URL path.
	 *
	 * @param string $home Home URL.
	 * @return string
	 */
	protected static function code_from_home( $home ) {
		$host = (string) wp_parse_url( (string) $home, PHP_URL_HOST );
		$path = trim( (string) wp_parse_url( (string) $home, PHP_URL_PATH ), '/' );
		if ( '' !== $path ) {
			$parts = explode( '/', $path );
			return strtolower( (string) end( $parts ) );
		}
		$parts = explode( '.', strtolower( $host ) );
		return (string) $parts[0];
	}

	/**
	 * Default language code, or an empty string when inactive.
	 *
	 * @return string
	 */
	public static function default_code() {
		$languages = self::languages();
		foreach ( $languages as $code => $language ) {
			if ( ! empty( $language['default'] ) ) {
				return (string) $code;
			}
		}
		$keys = array_keys( $languages );
		return empty( $keys ) ? '' : (string) $keys[0];
	}

	/**
	 * Home URL for one language.
	 *
	 * @param string $code Language code.
	 * @return string URL with a trailing slash.
	 */
	public static function home( $code ) {
		$languages = self::languages();
		if ( isset( $languages[ $code ] ) ) {
			return $languages[ $code ]['home'];
		}
		return trailingslashit( home_url( '/' ) );
	}

	/**
	 * Site host plus every language host.
	 *
	 * @return string[]
	 */
	public static function hosts() {
		$hosts = array( strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		foreach ( self::languages() as $language ) {
			if ( '' !== $language['host'] ) {
				$hosts[] = $language['host'];
			}
		}
		return array_values( array_unique( array_filter( $hosts ) ) );
	}

	/**
	 * Rewrite a URL to the given language, keeping its path after the prefix.
	 *
	 * @param string $url     Absolute URL.
	 * @param string $code    Target language code.
	 * @param string $context Context name for the URL filter.
	 * @return string
	 */
	public static function localize_url( $url, $code, $context = 'archive' ) {
		$languages = self::languages();
		$url       = trim( (string) $url );
		if ( empty( $languages ) || ! isset( $languages[ $code ] ) || '' === $url ) {
			return $url;
		}

		if ( 'wpml' === self::$plugin && has_filter( 'wpml_permalink' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party WPML hook.
			$translated = apply_filters( 'wpml_permalink', $url, $code );
			if ( is_string( $translated ) && '' !== $translated ) {
				$url = $translated;
			}
		}

		$localized = self::switch_prefix( $url, $code );

		return (string) apply_filters( 'aouwal_multilingual_url', $localized, $url, $code, $context );
	}

	/**
	 * Replace the site/language path prefix on a same-host URL.
	 *
	 * @param string $url  Absolute URL.
	 * @param string $code Target language code.
	 * @return string
	 */
	protected static function switch_prefix( $url, $code ) {
		$languages = self::languages();
		if ( ! isset( $languages[ $code ] ) ) {
			return $url;
		}

		if ( 0 === strpos( $url, '/' ) && 0 !== strpos( $url, '//' ) ) {
			$url = home_url( $url );
		}
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return $url;
		}

		$host        = strtolower( (string) $parts['host'] );
		$site_host   = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$target      = $languages[ $code ];
		$target_host = '' !== $target['host'] ? $target['host'] : $site_host;
		if ( $host !== $site_host && $host !== $target_host ) {
			return $url;
		}

		$path   = isset( $parts['path'] ) ? (string) $parts['path'] : '/';
		$prefix = array();
		foreach ( $languages as $language ) {
			$lang_host = '' !== $language['host'] ? $language['host'] : $site_host;
			if ( $lang_host === $host ) {
				$prefix[] = $language['path'];
			}
		}
		$site_path = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		if ( '/' === $site_path ) {
			$site_path = '';
		}
		if ( $site_host === $host ) {
			$prefix[] = $site_path;
		}
		$prefix[] = '';
		$prefix   = array_values( array_unique( $prefix ) );
		usort(
			$prefix,
			static function ( $a, $b ) {
				return strlen( $b ) <=> strlen( $a );
			}
		);

		$remainder = $path;
		foreach ( $prefix as $base ) {
			if ( '' === $base ) {
				$remainder = $path;
				break;
			}
			if ( $path === $base ) {
				$remainder = '/';
				break;
			}
			if ( 0 === strpos( $path, $base . '/' ) ) {
				$remainder = substr( $path, strlen( $base ) );
				break;
			}
		}
		if ( '' === $remainder ) {
			$remainder = '/';
		}
		$remainder = '/' . ltrim( $remainder, '/' );

		$target_path = $target['path'];
		$new_path    = rtrim( $target_path, '/' ) . $remainder;
		if ( '' === $new_path || '/' !== $new_path[0] ) {
			$new_path = '/' . $new_path;
		}

		$origin = $parts['scheme'] . '://' . $host;
		if ( ! empty( $parts['port'] ) ) {
			$origin .= ':' . (int) $parts['port'];
		}
		if ( $target_host !== $host ) {
			$target_parts = wp_parse_url( $target['home'] );
			if ( ! empty( $target_parts['host'] ) ) {
				$origin = ( isset( $target_parts['scheme'] ) ? $target_parts['scheme'] : $parts['scheme'] ) . '://' . $target_parts['host'];
				if ( ! empty( $target_parts['port'] ) ) {
					$origin .= ':' . (int) $target_parts['port'];
				}
			}
		}

		$suffix = '';
		if ( ! empty( $parts['query'] ) ) {
			$suffix .= '?' . $parts['query'];
		}
		if ( ! empty( $parts['fragment'] ) ) {
			$suffix .= '#' . $parts['fragment'];
		}

		return $origin . $new_path . $suffix;
	}

	/**
	 * Translated URL and post ID for one post in a language.
	 *
	 * Returns an empty URL when the post has no translation in that language.
	 *
	 * @param int    $post_id   Post ID.
	 * @param string $post_type Post type.
	 * @param string $code      Target language code.
	 * @return array{url:string,id:int}
	 */
	public static function post_target( $post_id, $post_type, $code ) {
		$post_id   = (int) $post_id;
		$post_type = (string) $post_type;

		if ( ! self::is_active() || '' === (string) $code ) {
			$link = ( 'attachment' === $post_type ) ? get_attachment_link( $post_id ) : get_permalink( $post_id );
			return array(
				'url' => $link ? (string) $link : '',
				'id'  => $post_id,
			);
		}

		$languages = self::languages();
		if ( ! isset( $languages[ $code ] ) ) {
			return array(
				'url' => '',
				'id'  => 0,
			);
		}

		$target_id = $post_id;
		$link      = '';

		if ( 'polylang' === self::$plugin && function_exists( 'pll_get_post' ) ) {
			$translated = (int) pll_get_post( $post_id, $code );
			if ( $translated <= 0 && function_exists( 'pll_get_post_language' ) && (string) pll_get_post_language( $post_id ) === (string) $code ) {
				$translated = $post_id;
			}
			if ( $translated <= 0 ) {
				return array(
					'url' => '',
					'id'  => 0,
				);
			}
			$target_id = $translated;
			$link      = ( 'attachment' === $post_type ) ? get_attachment_link( $target_id ) : get_permalink( $target_id );
		} elseif ( 'wpml' === self::$plugin ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party WPML hook.
			$translated = (int) apply_filters( 'wpml_object_id', $post_id, $post_type, false, $code );
			if ( $translated <= 0 ) {
				$language_info = array(
					'element_id'   => $post_id,
					'element_type' => 'post_' . $post_type,
				);
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party WPML hook.
				$original_lang = (string) apply_filters( 'wpml_element_language_code', '', $language_info ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party WPML hook.
				if ( $original_lang === (string) $code ) {
					$translated = $post_id;
				}
			}
			if ( $translated <= 0 ) {
				return array(
					'url' => '',
					'id'  => 0,
				);
			}
			$target_id = $translated;
			$link      = ( 'attachment' === $post_type ) ? get_attachment_link( $target_id ) : get_permalink( $target_id );
		} else {
			$link = ( 'attachment' === $post_type ) ? get_attachment_link( $target_id ) : get_permalink( $target_id );
		}

		if ( ! $link ) {
			return array(
				'url' => '',
				'id'  => 0,
			);
		}

		$target = apply_filters(
			'aouwal_multilingual_post_target',
			array(
				'url' => self::localize_url( $link, $code, 'post' ),
				'id'  => $target_id,
			),
			$post_id,
			$post_type,
			$code
		);
		if ( ! is_array( $target ) || empty( $target['url'] ) ) {
			return array(
				'url' => '',
				'id'  => 0,
			);
		}
		$target['id']  = isset( $target['id'] ) ? (int) $target['id'] : $target_id;
		$target['url'] = (string) $target['url'];
		return $target;
	}

	/**
	 * Published post count for a language.
	 *
	 * @param string $post_type Post type.
	 * @param string $code      Language code.
	 * @return int
	 */
	public static function post_count( $post_type, $code ) {
		$plugin = self::plugin();
		$count  = null;
		if ( '' !== (string) $code && 'polylang' === $plugin && function_exists( 'pll_count_posts' ) ) {
			$count = pll_count_posts( $code, array( 'post_type' => (string) $post_type ) );
		}
		if ( null === $count ) {
			$counts = wp_count_posts( (string) $post_type );
			$count  = isset( $counts->publish ) ? (int) $counts->publish : 0;
		}
		return max( 0, (int) apply_filters( 'aouwal_multilingual_post_count', (int) $count, (string) $post_type, (string) $code ) );
	}

	/**
	 * Terms of a taxonomy for one language.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @param string $code     Language code.
	 * @return array Term objects.
	 */
	public static function terms_for_language( $taxonomy, $code ) {
		$plugin = self::plugin();
		$terms  = array();
		if ( 'polylang' === $plugin ) {
			$terms = get_terms(
				array(
					'taxonomy'   => (string) $taxonomy,
					'hide_empty' => true,
					'number'     => 0,
					'lang'       => (string) $code,
				)
			);
		} elseif ( 'wpml' === $plugin ) {
			$all = get_terms(
				array(
					'taxonomy'   => (string) $taxonomy,
					'hide_empty' => true,
					'number'     => 0,
				)
			);
			if ( ! is_wp_error( $all ) ) {
				foreach ( $all as $term ) {
					// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party WPML hook.
					$translated = (int) apply_filters( 'wpml_object_id', (int) $term->term_id, (string) $taxonomy, false, (string) $code );
					if ( $translated <= 0 ) {
						continue;
					}
					$object = ( $translated === (int) $term->term_id ) ? $term : get_term( $translated, (string) $taxonomy );
					if ( $object && ! is_wp_error( $object ) ) {
						$terms[ (int) $object->term_id ] = $object;
					}
				}
				$terms = array_values( $terms );
			}
		} else {
			$terms = get_terms(
				array(
					'taxonomy'   => (string) $taxonomy,
					'hide_empty' => true,
					'number'     => 0,
				)
			);
		}

		if ( is_wp_error( $terms ) ) {
			$terms = array();
		}
		$terms = apply_filters( 'aouwal_multilingual_terms', array_values( (array) $terms ), (string) $taxonomy, (string) $code );
		return is_array( $terms ) ? array_values( $terms ) : array();
	}

	/**
	 * Archive link for one term in a language.
	 *
	 * @param object|int $term     Term object or ID.
	 * @param string     $taxonomy Taxonomy name.
	 * @param string     $code     Language code.
	 * @return string
	 */
	public static function term_url( $term, $taxonomy, $code ) {
		$link = get_term_link( $term, (string) $taxonomy );
		if ( is_wp_error( $link ) || ! $link ) {
			return '';
		}
		$link = self::localize_url( (string) $link, $code, 'term' );
		return (string) apply_filters( 'aouwal_multilingual_term_url', $link, $term, (string) $taxonomy, $code );
	}

	/**
	 * Rewrite an hreflang alternate URL to the public site base when it points
	 * at the same blog in any language.
	 *
	 * @param string $href Absolute hreflang URL.
	 * @return string
	 */
	public static function localize_hreflang( $href ) {
		$href = trim( (string) $href );
		if ( '' === $href || ! self::is_active() ) {
			return $href;
		}
		if ( 0 === strpos( $href, '//' ) ) {
			$href = ( is_ssl() ? 'https:' : 'http:' ) . $href;
		}
		$parts = wp_parse_url( $href );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return $href;
		}

		$site_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( strtolower( (string) $parts['host'] ) !== $site_host ) {
			return $href;
		}

		$path      = isset( $parts['path'] ) ? rawurldecode( (string) $parts['path'] ) : '/';
		$site_path = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		if ( '/' === $site_path ) {
			$site_path = '';
		}
		if ( '' !== $site_path && 0 === strpos( $path, $site_path . '/' ) ) {
			$path = substr( $path, strlen( $site_path ) );
		} elseif ( '' !== $site_path && $path === $site_path ) {
			$path = '/';
		}
		$path = '/' . ltrim( $path, '/' );

		$public = trim( (string) AOUWAL_Settings::get( 'public_url', '' ) );
		$public = '' !== $public ? untrailingslashit( $public ) : untrailingslashit( home_url() );

		$suffix = '';
		if ( ! empty( $parts['query'] ) ) {
			$suffix .= '?' . $parts['query'];
		}
		if ( ! empty( $parts['fragment'] ) ) {
			$suffix .= '#' . $parts['fragment'];
		}

		return $public . $path . $suffix;
	}
}
