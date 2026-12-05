<?php
/**
 * Ordered URL include and exclude rules.
 *
 * Rules are stored as one text line each, in priority order:
 *
 *     include exact https://example.com/about/
 *     exclude prefix /private/
 *     exclude glob /docs/draft-*
 *     exclude regex #^/tag/#i
 *     exclude query utm_*
 *     exclude ext .pdf
 *     exclude host cdn.example.com
 *     include contains /kept/
 *
 * The first matching rule decides. A URL that matches no rule is included.
 * Legacy exclude_urls and additional_urls keep working: when no rule text is
 * stored, they are converted on the fly, and the settings sanitizer writes
 * that conversion on the first save.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AOUWAL_URL_Rules
 */
class AOUWAL_URL_Rules {

	/**
	 * Rule types.
	 *
	 * @var string[]
	 */
	const TYPES = array( 'exact', 'prefix', 'glob', 'regex', 'query', 'host', 'ext', 'contains' );

	/**
	 * Maximum stored rules.
	 *
	 * @var int
	 */
	const MAX_RULES = 500;

	/**
	 * Parsed rules in order.
	 *
	 * @var array<int,array{action:string,type:string,value:string,line:string}>
	 */
	protected $rules = array();

	/**
	 * Evaluation counters for one run.
	 *
	 * @var array{evaluated:int,included:int,excluded:int,by_rule:array<string,int>}
	 */
	protected $stats = array();

	/**
	 * Constructor.
	 *
	 * @param string $text Rule text, or empty to read the stored rules.
	 */
	public function __construct( $text = null ) {
		if ( null === $text ) {
			$text = self::effective_text();
		}
		$this->rules = self::parse( $text );
		$this->reset_stats();
	}

	/**
	 * Stored rule text, or the legacy conversion when it is empty.
	 *
	 * @return string
	 */
	public static function effective_text() {
		$raw = (string) AOUWAL_Settings::get( 'url_rules', '' );
		return '' !== trim( $raw ) ? $raw : self::legacy_text();
	}

	/**
	 * Convert the legacy additional_urls and exclude_urls settings into rules.
	 *
	 * @param string|null $additional Additional URLs text.
	 * @param string|null $exclude    Exclude patterns text.
	 * @return string
	 */
	public static function legacy_text( $additional = null, $exclude = null ) {
		$additional = null === $additional ? (string) AOUWAL_Settings::get( 'additional_urls', '' ) : (string) $additional;
		$exclude    = null === $exclude ? (string) AOUWAL_Settings::get( 'exclude_urls', '' ) : (string) $exclude;

		$lines = array();
		$seen  = array();

		foreach ( preg_split( '/\R/', $additional ) as $url ) {
			$url = trim( (string) $url );
			if ( '' === $url ) {
				continue;
			}
			$line = 'include exact ' . $url;
			if ( ! isset( $seen[ $line ] ) ) {
				$lines[]       = $line;
				$seen[ $line ] = true;
			}
		}

		foreach ( preg_split( '/\R/', $exclude ) as $pattern ) {
			$pattern = trim( (string) $pattern );
			if ( '' === $pattern ) {
				continue;
			}
			$regex = strlen( $pattern ) > 2 && '/' === $pattern[0] && '/' === substr( $pattern, -1 );
			$line  = 'exclude ' . ( $regex ? 'regex ' : 'contains ' ) . $pattern;
			if ( ! isset( $seen[ $line ] ) ) {
				$lines[]       = $line;
				$seen[ $line ] = true;
			}
		}

		return implode( "\n", $lines );
	}

	/**
	 * Sanitize rule text for storage.
	 *
	 * Invalid lines are dropped with a settings notice that names the line
	 * number, so a typo never silently removes content.
	 *
	 * @param string $text Rule text.
	 * @return string
	 */
	public static function sanitize_text( $text ) {
		$out    = array();
		$errors = array();
		$lines  = preg_split( '/\R/', (string) $text );
		$count  = 0;

		foreach ( (array) $lines as $index => $line ) {
			$line = trim( (string) $line );
			if ( '' === $line || '#' === substr( $line, 0, 1 ) ) {
				continue;
			}

			++$count;
			$number = (int) $index + 1;
			$rule   = self::parse_line( $line );

			if ( null === $rule ) {
				/* translators: %d: line number in the URL rules box. */
				$errors[] = sprintf( __( 'URL rules: line %d was skipped. Use include or exclude, then a type and a value.', 'aouwal-static-site-export' ), $number );
				continue;
			}

			if ( 'regex' === $rule['type'] && false === self::regex_valid( $rule['value'] ) ) {
				/* translators: %d: line number in the URL rules box. */
				$errors[] = sprintf( __( 'URL rules: line %d has an invalid regular expression and was skipped.', 'aouwal-static-site-export' ), $number );
				continue;
			}

			if ( $count > self::MAX_RULES ) {
				/* translators: %d: maximum number of URL rules. */
				$errors[] = sprintf( __( 'URL rules: only the first %d rules were saved.', 'aouwal-static-site-export' ), self::MAX_RULES );
				break;
			}

			$out[] = $rule['action'] . ' ' . $rule['type'] . ' ' . $rule['value'];
		}

		if ( ! empty( $errors ) ) {
			foreach ( $errors as $message ) {
				if ( function_exists( 'add_settings_error' ) ) {
					add_settings_error( AOUWAL_Settings::OPTION, 'aouwal_url_rules', $message );
				}
			}
		}

		return implode( "\n", $out );
	}

	/**
	 * Parse rule text into ordered rules.
	 *
	 * @param string $text Rule text.
	 * @return array<int,array{action:string,type:string,value:string,line:string}>
	 */
	public static function parse( $text ) {
		$rules = array();
		foreach ( preg_split( '/\R/', (string) $text ) as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line || '#' === substr( $line, 0, 1 ) ) {
				continue;
			}
			$rule = self::parse_line( $line );
			if ( null !== $rule ) {
				$rules[] = $rule;
			}
		}
		return $rules;
	}

	/**
	 * Parse one rule line.
	 *
	 * @param string $line Line.
	 * @return array{action:string,type:string,value:string,line:string}|null
	 */
	protected static function parse_line( $line ) {
		$parts = preg_split( '/\s+/', trim( (string) $line ), 3 );
		if ( count( $parts ) < 3 ) {
			return null;
		}

		$action = strtolower( $parts[0] );
		$type   = strtolower( $parts[1] );
		$value  = trim( (string) $parts[2] );

		if ( ! in_array( $action, array( 'include', 'exclude' ), true ) ) {
			return null;
		}
		if ( ! in_array( $type, self::TYPES, true ) || '' === $value ) {
			return null;
		}

		return array(
			'action' => $action,
			'type'   => $type,
			'value'  => $value,
			'line'   => $action . ' ' . $type . ' ' . $value,
		);
	}

	/**
	 * Whether a regular expression (with delimiters) compiles.
	 *
	 * @param string $pattern Pattern.
	 * @return bool
	 */
	protected static function regex_valid( $pattern ) {
		if ( strlen( $pattern ) < 3 ) {
			return false;
		}
		$delimiter = $pattern[0];
		if ( ctype_alnum( $delimiter ) || '\\' === $delimiter ) {
			return false;
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A malformed pattern is reported, not fatal.
		return false !== @preg_match( $pattern, '' );
	}

	/**
	 * Clear the counters.
	 *
	 * @return void
	 */
	public function reset_stats() {
		$this->stats = array(
			'evaluated' => 0,
			'included'  => 0,
			'excluded'  => 0,
			'by_rule'   => array(),
		);
	}

	/**
	 * Current counters.
	 *
	 * @return array{evaluated:int,included:int,excluded:int,by_rule:array<string,int>}
	 */
	public function stats() {
		return $this->stats;
	}

	/**
	 * Evaluate one URL and count the result.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public function is_allowed( $url ) {
		$result = $this->evaluate( $url );

		++$this->stats['evaluated'];
		if ( $result['allowed'] ) {
			++$this->stats['included'];
		} else {
			++$this->stats['excluded'];
			$key                            = '' !== $result['line'] ? $result['line'] : __( 'no matching rule', 'aouwal-static-site-export' );
			$this->stats['by_rule'][ $key ] = isset( $this->stats['by_rule'][ $key ] ) ? $this->stats['by_rule'][ $key ] + 1 : 1;
		}

		return (bool) $result['allowed'];
	}

	/**
	 * Explain why a URL is included or excluded.
	 *
	 * @param string $url URL.
	 * @return array{allowed:bool,action:string,line:string,index:int,type:string,path:string}
	 */
	public function evaluate( $url ) {
		$url  = (string) $url;
		$path = self::relative_path( $url );

		foreach ( $this->rules as $index => $rule ) {
			if ( self::matches( $rule, $url, $path ) ) {
				return array(
					'allowed' => 'include' === $rule['action'],
					'action'  => $rule['action'],
					'line'    => $rule['line'],
					'index'   => (int) $index + 1,
					'type'    => $rule['type'],
					'path'    => $path,
				);
			}
		}

		return array(
			'allowed' => true,
			'action'  => 'default',
			'line'    => '',
			'index'   => 0,
			'type'    => '',
			'path'    => $path,
		);
	}

	/**
	 * Site-relative path and query for a URL.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function relative_path( $url ) {
		$url = (string) $url;
		if ( 0 === strpos( $url, '/' ) && ( 0 !== strpos( $url, '//' ) ) ) {
			$url = home_url( $url );
		}

		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) ) {
			return '';
		}

		$path = isset( $parts['path'] ) ? (string) $parts['path'] : '/';
		$home = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( is_string( $home ) && '' !== $home && '/' !== $home && 0 === strpos( $path, $home ) ) {
			$path = substr( $path, strlen( $home ) );
			$path = '/' . ltrim( $path, '/' );
		}

		if ( '' === $path ) {
			$path = '/';
		}
		if ( isset( $parts['query'] ) && '' !== $parts['query'] ) {
			$path .= '?' . $parts['query'];
		}

		return $path;
	}

	/**
	 * Whether one rule matches a URL.
	 *
	 * @param array  $rule Rule.
	 * @param string $url  Full URL.
	 * @param string $path Relative path and query.
	 * @return bool
	 */
	protected static function matches( array $rule, $url, $path ) {
		$value = (string) $rule['value'];
		$host  = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$full  = strtolower( (string) $url );

		switch ( $rule['type'] ) {
			case 'exact':
				$needle = self::normalize_exact( $value );
				return self::normalize_exact( $path ) === $needle
					|| self::normalize_exact( $url ) === $needle;

			case 'prefix':
				$needle = self::normalize_prefix( $value );
				return 0 === strpos( $path, $needle ) || 0 === strpos( $full, strtolower( $needle ) );

			case 'glob':
				$pattern = self::glob_to_regex( self::normalize_prefix( $value ) );
				return (bool) preg_match( $pattern, $path ) || (bool) preg_match( $pattern, $url );

			case 'regex':
				$pattern = $value;
				if ( false === self::regex_valid( $pattern ) ) {
					return false;
				}
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Validated above.
				return (bool) @preg_match( $pattern, $path ) || (bool) @preg_match( $pattern, $url );

			case 'query':
				return self::query_matches( $value, $path );

			case 'host':
				return self::host_matches( strtolower( $value ), $host );

			case 'ext':
				$ext = strtolower( ltrim( $value, '.' ) );
				return strtolower( (string) pathinfo( (string) wp_parse_url( $path, PHP_URL_PATH ), PATHINFO_EXTENSION ) ) === $ext;

			case 'contains':
				return false !== stripos( $path, $value ) || false !== stripos( $url, $value );
		}

		return false;
	}

	/**
	 * Normalize an exact-match value.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	protected static function normalize_exact( $value ) {
		$value = trim( (string) $value );
		if ( preg_match( '#^https?://#i', $value ) ) {
			return rtrim( strtolower( $value ), '/' ) . '/';
		}
		if ( '' !== $value && '/' !== $value[0] ) {
			$value = '/' . $value;
		}
		return rtrim( $value, '/' ) . '/';
	}

	/**
	 * Normalize a prefix or glob value to a leading slash.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	protected static function normalize_prefix( $value ) {
		$value = trim( (string) $value );
		if ( preg_match( '#^https?://#i', $value ) ) {
			return $value;
		}
		return ( '' !== $value && '/' !== $value[0] ) ? '/' . $value : $value;
	}

	/**
	 * Convert a glob to an anchored regular expression.
	 *
	 * The fnmatch() function is not available on every Windows build, so the
	 * conversion stays local: * matches any run, ? matches one character.
	 *
	 * @param string $glob Glob.
	 * @return string
	 */
	protected static function glob_to_regex( $glob ) {
		$regex = preg_quote( (string) $glob, '#' );
		$regex = str_replace( array( '\*', '\?' ), array( '.*', '.' ), $regex );
		return '#^' . $regex . '$#i';
	}

	/**
	 * Whether a URL query string satisfies a query rule.
	 *
	 * Values: `utm_*` matches a key glob, `key=value` matches exactly,
	 * `replytocom` matches a bare key.
	 *
	 * @param string $value Rule value.
	 * @param string $path  Relative path and query.
	 * @return bool
	 */
	protected static function query_matches( $value, $path ) {
		$query = (string) wp_parse_url( $path, PHP_URL_QUERY );
		if ( '' === $query ) {
			return false;
		}

		wp_parse_str( $query, $args );

		if ( false !== strpos( $value, '=' ) ) {
			list( $key, $expected ) = explode( '=', $value, 2 );
			$key                    = strtolower( trim( $key ) );
			foreach ( $args as $name => $actual ) {
				if ( strtolower( (string) $name ) !== $key ) {
					continue;
				}
				return is_array( $actual ) ? in_array( $expected, array_map( 'strval', $actual ), true ) : (string) $actual === $expected;
			}
			return false;
		}

		$pattern = '#^' . str_replace( array( '\*', '\?' ), array( '.*', '.' ), preg_quote( strtolower( $value ), '#' ) ) . '$#';
		foreach ( array_keys( $args ) as $name ) {
			if ( preg_match( $pattern, strtolower( (string) $name ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a host rule matches.
	 *
	 * @param string $pattern Rule value, exact or with a leading wildcard.
	 * @param string $host    Request host.
	 * @return bool
	 */
	protected static function host_matches( $pattern, $host ) {
		if ( '' === $host ) {
			return false;
		}
		if ( '' === $pattern ) {
			return false;
		}
		if ( 0 === strpos( $pattern, '*.' ) ) {
			$suffix = substr( $pattern, 1 );
			return substr( $host, -strlen( $suffix ) ) === $suffix;
		}
		return $host === $pattern;
	}

	/**
	 * Build the final notice text for one export.
	 *
	 * @param array $stats      Counters from the job.
	 * @param int   $duplicates Duplicate URLs skipped during discovery.
	 * @return string
	 */
	public static function summary_text( array $stats, $duplicates = 0 ) {
		$excluded = isset( $stats['excluded'] ) ? (int) $stats['excluded'] : 0;
		$included = isset( $stats['included'] ) ? (int) $stats['included'] : 0;

		$parts = array(
			sprintf(
				/* translators: 1: included URLs, 2: excluded URLs, 3: duplicate URLs. */
				__( 'URL rules: %1$d included, %2$d excluded, %3$d duplicate(s).', 'aouwal-static-site-export' ),
				$included,
				$excluded,
				max( 0, (int) $duplicates )
			),
		);

		if ( ! empty( $stats['by_rule'] ) ) {
			$by_rule = array();
			foreach ( (array) $stats['by_rule'] as $rule => $count ) {
				$by_rule[] = sprintf( '%s (%d)', $rule, (int) $count );
			}
			$parts[] = implode( ', ', $by_rule );
		}

		return implode( ' ', $parts );
	}
}
