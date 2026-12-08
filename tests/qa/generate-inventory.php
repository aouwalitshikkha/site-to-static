<?php
/**
 * Generate docs/qa/function-inventory.md from the plugin source.
 *
 * Every PHP function and method owned by the plugin is listed with its file,
 * line, class, visibility, risk level and test status. Test statuses come from
 * tests/qa/coverage.json, keyed by "file:Class::method" or "file:function".
 *
 * Usage: php tests/qa/generate-inventory.php
 *
 * @package Aouwal_Static_Export
 */

$root = dirname( __DIR__, 2 );

$directories = array( 'admin', 'cli', 'includes' );
$files       = array();

foreach ( $directories as $directory ) {
	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $root . '/' . $directory, FilesystemIterator::SKIP_DOTS )
	);
	foreach ( $iterator as $file ) {
		if ( $file->isFile() && 'php' === strtolower( $file->getExtension() ) ) {
			$files[] = wp_normalize( $file->getPathname() );
		}
	}
}

foreach ( array( 'aouwal-static-site-export.php', 'uninstall.php' ) as $file ) {
	if ( is_file( $root . '/' . $file ) ) {
		$files[] = wp_normalize( $root . '/' . $file );
	}
}

sort( $files );

$coverage = array();
$coverage_file = __DIR__ . '/coverage.json';
if ( is_file( $coverage_file ) ) {
	$decoded = json_decode( (string) file_get_contents( $coverage_file ), true );
	if ( is_array( $decoded ) ) {
		$coverage = $decoded;
	}
}

$critical_classes = array( 'AOUWAL_Network', 'AOUWAL_Crawler', 'AOUWAL_Static_Server', 'AOUWAL_Deploy', 'AOUWAL_REST_Target', 'AOUWAL_Webhooks', 'AOUWAL_Writer', 'AOUWAL_Export_State', 'AOUWAL_Zip', 'AOUWAL_Exporter' );
$high_classes     = array( 'AOUWAL_HTML_Processor', 'AOUWAL_Asset_Processor', 'AOUWAL_URL_Discovery', 'AOUWAL_URL_Rules', 'AOUWAL_Redirects', 'AOUWAL_Server_Rules', 'AOUWAL_Environment', 'AOUWAL_Settings', 'AOUWAL_CLI', 'AOUWAL_REST_API', 'AOUWAL_Admin', 'AOUWAL_Admin_Operations' );
$medium_classes   = array( 'AOUWAL_Pagefind', 'AOUWAL_Image_Optimizer', 'AOUWAL_External_Assets', 'AOUWAL_Minifier', 'AOUWAL_Comments', 'AOUWAL_Scheduler', 'AOUWAL_Diagnostics', 'AOUWAL_Export_Inspector' );

$entries = array();

foreach ( $files as $file ) {
	$relative = wp_relative( $file, $root );
	$source   = (string) file_get_contents( $file );
	$tokens   = token_get_all( $source );
	$count    = count( $tokens );
	$class    = '';
	$depth    = 0;
	$awaiting_class = false;

	for ( $i = 0; $i < $count; $i++ ) {
		$token = $tokens[ $i ];

		if ( is_string( $token ) ) {
			if ( '{' === $token ) {
				++$depth;
				if ( $awaiting_class ) {
					$awaiting_class = false;
				}
			} elseif ( '}' === $token ) {
				--$depth;
				if ( 0 === $depth ) {
					$class = '';
				}
			}
			continue;
		}

		// Interpolated strings emit "{$" and "${" as tokens, and the closing
		// "}" as a plain string. Count the opening token, otherwise the depth
		// drifts down and the class context is lost for the rest of the file.
		if ( in_array( $token[0], array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true ) ) {
			++$depth;
			continue;
		}

		if ( in_array( $token[0], array( T_CLASS, T_INTERFACE, T_TRAIT ), true ) ) {
			$name = next_string( $tokens, $i );
			if ( '' !== $name && 'anonymous' !== strtolower( $name ) ) {
				$class          = $name;
				$awaiting_class = true;
			}
			continue;
		}

		if ( T_FUNCTION !== $token[0] ) {
			continue;
		}

		$j = $i + 1;
		while ( $j < $count && is_array( $tokens[ $j ] ) && in_array( $tokens[ $j ][0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
			++$j;
		}
		// A by-reference function has an ampersand before the name. The token
		// id differs between PHP versions, so compare the token text.
		while ( $j < $count && ( ( is_string( $tokens[ $j ] ) && '&' === $tokens[ $j ] ) || ( is_array( $tokens[ $j ] ) && '&' === $tokens[ $j ][1] ) ) ) {
			++$j;
			while ( $j < $count && is_array( $tokens[ $j ] ) && in_array( $tokens[ $j ][0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				++$j;
			}
		}
		if ( $j >= $count || ! is_array( $tokens[ $j ] ) || T_STRING !== $tokens[ $j ][0] ) {
			continue;
		}

		$name       = $tokens[ $j ][1];
		$visibility = 'public';
		$static     = false;

		for ( $k = $i - 1; $k >= 0; $k-- ) {
			if ( is_string( $tokens[ $k ] ) || in_array( $tokens[ $k ][0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				continue;
			}
			if ( T_PRIVATE === $tokens[ $k ][0] ) {
				$visibility = 'private';
				break;
			}
			if ( T_PROTECTED === $tokens[ $k ][0] ) {
				$visibility = 'protected';
				break;
			}
			if ( T_STATIC === $tokens[ $k ][0] ) {
				$static = true;
				continue;
			}
			if ( T_PUBLIC === $tokens[ $k ][0] ) {
				break;
			}
			break;
		}

		$identifier = ( '' !== $class ? $class . '::' : '' ) . $name;
		$key        = $relative . ':' . $identifier;
		$risk       = 'low';

		if ( '' !== $class && in_array( $class, $critical_classes, true ) ) {
			$risk = 'critical';
		} elseif ( '' !== $class && in_array( $class, $high_classes, true ) ) {
			$risk = 'high';
		} elseif ( '' !== $class && in_array( $class, $medium_classes, true ) ) {
			$risk = 'medium';
		}

		if ( preg_match( '~^(ajax_|register_routes|permission_)~', $name ) ) {
			$risk = 'critical';
		}

		$status = isset( $coverage[ $key ]['status'] ) ? (string) $coverage[ $key ]['status'] : 'not tested';
		$tests  = isset( $coverage[ $key ]['tests'] ) ? (string) $coverage[ $key ]['tests'] : '';

		$entries[] = array(
			'file'       => $relative,
			'identifier' => $identifier,
			'line'       => (int) $token[2],
			'visibility' => $visibility . ( $static ? ' static' : '' ),
			'risk'       => $risk,
			'status'     => $status,
			'tests'      => $tests,
		);
	}
}

usort(
	$entries,
	static function ( $a, $b ) {
		$file = strcmp( $a['file'], $b['file'] );
		if ( 0 !== $file ) {
			return $file;
		}
		return $a['line'] <=> $b['line'];
	}
);

$summary = array(
	'total'   => count( $entries ),
	'covered' => 0,
	'partial' => 0,
	'manual'  => 0,
	'none'    => 0,
);
$by_risk = array( 'critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0 );

foreach ( $entries as $entry ) {
	++$by_risk[ $entry['risk'] ];
	if ( 0 === strpos( $entry['status'], 'covered' ) ) {
		++$summary['covered'];
	} elseif ( 0 === strpos( $entry['status'], 'partial' ) ) {
		++$summary['partial'];
	} elseif ( 0 === strpos( $entry['status'], 'manual' ) ) {
		++$summary['manual'];
	} else {
		++$summary['none'];
	}
}

$lines   = array();
$lines[] = '# Function and method inventory';
$lines[] = '';
$lines[] = 'Generated from the plugin source by `php tests/qa/generate-inventory.php`. Do not edit by hand. Regenerate after adding, removing or materially changing a function, then update `tests/qa/coverage.json`.';
$lines[] = '';
$lines[] = 'Status values: `covered` (automated test asserts the behavior), `partial` (some branches or failure paths are untested), `manual` (documented manual check only), `not tested`.';
$lines[] = '';
$lines[] = '## Summary';
$lines[] = '';
$lines[] = '| Metric | Count |';
$lines[] = '|---|---|';
$lines[] = '| Functions and methods | ' . $summary['total'] . ' |';
$lines[] = '| Covered | ' . $summary['covered'] . ' |';
$lines[] = '| Partial | ' . $summary['partial'] . ' |';
$lines[] = '| Manual only | ' . $summary['manual'] . ' |';
$lines[] = '| Not tested | ' . $summary['none'] . ' |';
$lines[] = '| Critical | ' . $by_risk['critical'] . ' |';
$lines[] = '| High | ' . $by_risk['high'] . ' |';
$lines[] = '| Medium | ' . $by_risk['medium'] . ' |';
$lines[] = '| Low | ' . $by_risk['low'] . ' |';
$lines[] = '';
$lines[] = '## Entries';
$lines[] = '';

$current = '';
foreach ( $entries as $entry ) {
	if ( $entry['file'] !== $current ) {
		if ( '' !== $current ) {
			$lines[] = '';
		}
		$current = $entry['file'];
		$lines[] = '### ' . $current;
		$lines[] = '';
		$lines[] = '| Function | Line | Visibility | Risk | Status | Tests |';
		$lines[] = '|---|---:|---|---|---|---|';
	}
	$lines[] = '| `' . $entry['identifier'] . '` | ' . $entry['line'] . ' | ' . $entry['visibility'] . ' | ' . $entry['risk'] . ' | ' . $entry['status'] . ' | ' . ( '' !== $entry['tests'] ? $entry['tests'] : '' ) . ' |';
}

file_put_contents( dirname( __DIR__, 2 ) . '/docs/qa/function-inventory.md', implode( "\n", $lines ) . "\n" );

echo 'Wrote docs/qa/function-inventory.md: ' . $summary['total'] . " entries\n";

/**
 * Normalize a path to forward slashes.
 *
 * @param string $path Path.
 * @return string
 */
function wp_normalize( $path ) {
	return str_replace( '\\', '/', $path );
}

/**
 * Path relative to the plugin root.
 *
 * @param string $path Absolute path.
 * @param string $root Plugin root.
 * @return string
 */
function wp_relative( $path, $root ) {
	$path = wp_normalize( $path );
	$root = trailingslashit_string( wp_normalize( $root ) );
	return ltrim( substr( $path, strlen( $root ) ), '/' );
}

/**
 * Add a trailing slash without WordPress.
 *
 * @param string $path Path.
 * @return string
 */
function trailingslashit_string( $path ) {
	return rtrim( $path, '/' ) . '/';
}

/**
 * Next T_STRING token value after an index.
 *
 * @param array $tokens Tokens.
 * @param int   $index  Index.
 * @return string
 */
function next_string( array $tokens, $index ) {
	$count = count( $tokens );
	for ( $i = $index + 1; $i < $count; $i++ ) {
		if ( is_array( $tokens[ $i ] ) && T_STRING === $tokens[ $i ][0] ) {
			return $tokens[ $i ][1];
		}
	}
	return '';
}
