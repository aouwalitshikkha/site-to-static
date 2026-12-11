<?php
/**
 * Generate docs/qa/function-inventory.md from the plugin source.
 *
 * Every PHP function and method owned by the plugin is listed with its file,
 * line, class, visibility, risk level and test status. Test statuses come from
 * tests/qa/coverage.json, keyed by "file:Class::method" or "file:function".
 *
 * Every declared test reference is resolved against the real test files:
 * the class must exist, a "Class::method" reference must name an existing
 * test method, that method must contain an assertion, and a critical entry
 * must name a specific method when its coverage is indirect. A coverage key
 * that no longer matches a source function is stale and fails the check too.
 * The script exits 1 when anything fails to resolve, so CI cannot report a
 * coverage figure that the test suite does not support.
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
			'key'        => $key,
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

/*
 * Resolve every declared reference against the real test files.
 */
$test_index = collect_test_index( $root );
$problems   = array();

$source_keys = array();
foreach ( $entries as $entry ) {
	$source_keys[ $entry['key'] ] = true;

	$status = (string) $entry['status'];
	$label  = $entry['file'] . ': ' . $entry['identifier'];

	if ( 0 === strpos( $status, 'manual' ) ) {
		if ( '' === trim( (string) $entry['tests'] ) ) {
			$problems[] = array(
				'entry'   => $label,
				'message' => 'manual coverage needs a reason naming the manual check',
			);
		}
		continue;
	}

	if ( 0 !== strpos( $status, 'covered' ) ) {
		continue;
	}

	$references = extract_references( (string) $entry['tests'] );
	$resolved   = array();
	$specific   = 0;

	foreach ( $references as $reference ) {
		$class  = $reference['class'];
		$method = $reference['method'];

		if ( ! isset( $test_index[ $class ] ) ) {
			$problems[] = array(
				'entry'   => $label,
				'message' => 'unknown test class "' . $class . '"',
			);
			continue;
		}

		$test = $test_index[ $class ];

		if ( '' !== $method ) {
			if ( ! isset( $test['methods'][ $method ] ) ) {
				$problems[] = array(
					'entry'   => $label,
					'message' => 'unknown test method "' . $class . '::' . $method . '"',
				);
				continue;
			}
			if ( empty( $test['methods'][ $method ]['asserts'] ) ) {
				$problems[] = array(
					'entry'   => $label,
					'message' => '"' . $class . '::' . $method . '" contains no assertion',
				);
				continue;
			}
			++$specific;
			$resolved[] = $class . '::' . $method;
			continue;
		}

		$asserting = 0;
		foreach ( $test['methods'] as $info ) {
			if ( ! empty( $info['asserts'] ) ) {
				++$asserting;
			}
		}
		if ( 0 === $asserting ) {
			$problems[] = array(
				'entry'   => $label,
				'message' => 'test class "' . $class . '" has no asserting test method',
			);
			continue;
		}
		$resolved[] = $class;
	}

	if ( empty( $resolved ) ) {
		$problems[] = array(
			'entry'   => $label,
			'message' => 'no test reference could be resolved from "' . $entry['tests'] . '"',
		);
		continue;
	}

	if ( 'critical' === $entry['risk'] && 0 === $specific ) {
		$problems[] = array(
			'entry'   => $label,
			'message' => 'critical entry must name a specific test method, not only a class',
		);
	}
}

foreach ( array_keys( $coverage ) as $key ) {
	if ( ! isset( $source_keys[ (string) $key ] ) ) {
		$problems[] = array(
			'entry'   => (string) $key,
			'message' => 'coverage entry no longer matches any function in the source',
		);
	}
}

$summary = array(
	'total'    => count( $entries ),
	'direct'   => 0,
	'indirect' => 0,
	'partial'  => 0,
	'manual'   => 0,
	'none'     => 0,
);
$by_risk = array( 'critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0 );

foreach ( $entries as $entry ) {
	++$by_risk[ $entry['risk'] ];
	if ( 'covered' === $entry['status'] ) {
		++$summary['direct'];
	} elseif ( 0 === strpos( $entry['status'], 'covered' ) ) {
		++$summary['indirect'];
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
$lines[] = 'Status values: `covered` (a named test method asserts the behavior directly), `covered (indirect)` (the behavior is executed by a named test method that asserts the surrounding flow), `partial` (some branches or failure paths are untested), `manual` (documented manual check only), `not tested`.';
$lines[] = '';
$lines[] = 'Every reference is resolved at generation time: the test class must exist, a `Class::method` reference must name an existing test method, and that method must contain an assertion. Critical entries must name a specific method; a class name alone is not enough. A failed resolution fails the inventory check.';
$lines[] = '';
$lines[] = '## Summary';
$lines[] = '';
$lines[] = '| Metric | Count |';
$lines[] = '|---|---|';
$lines[] = '| Functions and methods | ' . $summary['total'] . ' |';
$lines[] = '| Covered, direct | ' . $summary['direct'] . ' |';
$lines[] = '| Covered, indirect | ' . $summary['indirect'] . ' |';
$lines[] = '| Partial | ' . $summary['partial'] . ' |';
$lines[] = '| Manual only | ' . $summary['manual'] . ' |';
$lines[] = '| Not tested | ' . $summary['none'] . ' |';
$lines[] = '| Critical | ' . $by_risk['critical'] . ' |';
$lines[] = '| High | ' . $by_risk['high'] . ' |';
$lines[] = '| Medium | ' . $by_risk['medium'] . ' |';
$lines[] = '| Low | ' . $by_risk['low'] . ' |';
$lines[] = '';
$lines[] = '## Reference validation';
$lines[] = '';
$lines[] = '| Metric | Count |';
$lines[] = '|---|---|';
$lines[] = '| Test classes found | ' . count( $test_index ) . ' |';
$lines[] = '| Coverage entries declared | ' . count( $coverage ) . ' |';
$lines[] = '| Unresolved references | ' . count( $problems ) . ' |';
$lines[] = '| Result | ' . ( empty( $problems ) ? 'PASS' : 'FAIL' ) . ' |';
$lines[] = '';

if ( ! empty( $problems ) ) {
	$lines[] = 'The following references must be fixed before the inventory is accepted:';
	$lines[] = '';
	foreach ( $problems as $problem ) {
		$lines[] = '- `' . $problem['entry'] . '`: ' . $problem['message'];
	}
	$lines[] = '';
}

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
echo 'Coverage: ' . $summary['direct'] . ' direct, ' . $summary['indirect'] . ' indirect, ' . $summary['manual'] . ' manual, ' . $summary['none'] . " not tested\n";
echo 'References: ' . count( $test_index ) . ' test classes, ' . count( $problems ) . " unresolved\n";

if ( ! empty( $problems ) ) {
	foreach ( $problems as $problem ) {
		fwrite( STDERR, 'FAIL ' . $problem['entry'] . ': ' . $problem['message'] . "\n" );
	}
	exit( 1 );
}

exit( 0 );

/**
 * Index every test class and its test methods.
 *
 * A class is any "class X extends ..." in tests/integration or tests/unit.
 * A method is any function beginning with "test_"; its body is scanned for an
 * assertion call, so a class name alone cannot pass as coverage.
 *
 * @param string $root Plugin root.
 * @return array<string,array{file:string,methods:array<string,array{line:int,asserts:bool}>}>
 */
function collect_test_index( $root ) {
	$index = array();
	$dirs  = array( 'tests/integration', 'tests/unit' );

	foreach ( $dirs as $dir ) {
		$path = $root . '/' . $dir;
		if ( ! is_dir( $path ) ) {
			continue;
		}
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS )
		);
		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() || 'php' !== strtolower( $file->getExtension() ) ) {
				continue;
			}
			$relative = wp_relative( wp_normalize( $file->getPathname() ), $root );
			$source   = (string) file_get_contents( $file->getPathname() );

			$classes = array();
			if ( preg_match_all( '/^\s*(?:final\s+|abstract\s+)?class\s+([A-Za-z0-9_]+)\s+extends\b/m', $source, $matches, PREG_OFFSET_CAPTURE ) ) {
				foreach ( $matches[1] as $match ) {
					$classes[] = array(
						'name'   => $match[0],
						'offset' => $match[1],
					);
				}
			}
			if ( empty( $classes ) ) {
				continue;
			}

			$methods = array();
			if ( preg_match_all( '/^\s*(?:final\s+|abstract\s+)?(?:public\s+|protected\s+|private\s+)?(?:static\s+)?function\s+(test_[A-Za-z0-9_]+)\s*\(/m', $source, $matches, PREG_OFFSET_CAPTURE ) ) {
				foreach ( $matches[1] as $position => $match ) {
					$offset = (int) $match[1];
					$owner  = '';
					foreach ( $classes as $class ) {
						if ( $class['offset'] <= $offset ) {
							$owner = $class['name'];
						}
					}
					if ( '' === $owner ) {
						continue;
					}
					$body = method_body( $source, (int) $matches[0][ $position ][1] );
					$methods[ $owner ][ $match[0] ] = array(
						'line'    => 1 + substr_count( substr( $source, 0, $offset ), "\n" ),
						'asserts' => has_assertion( $body ),
					);
				}
			}

			foreach ( $classes as $class ) {
				$classes_index[ $class['name'] ] = array(
					'file'    => $relative,
					'methods' => isset( $methods[ $class['name'] ] ) ? $methods[ $class['name'] ] : array(),
				);
			}
		}
	}

	return $classes_index;
}

/**
 * Extract a function body by matching braces from the signature.
 *
 * @param string $source Source.
 * @param int    $offset Offset of the function keyword.
 * @return string
 */
function method_body( $source, $offset ) {
	$start = strpos( $source, '{', $offset );
	if ( false === $start ) {
		return '';
	}

	$depth = 0;
	$length = strlen( $source );
	for ( $i = $start; $i < $length; $i++ ) {
		if ( '{' === $source[ $i ] ) {
			++$depth;
			continue;
		}
		if ( '}' === $source[ $i ] ) {
			--$depth;
			if ( 0 === $depth ) {
				return substr( $source, $start, $i - $start + 1 );
			}
		}
	}

	return substr( $source, $start );
}

/**
 * Whether a test body contains an assertion.
 *
 * acceptHeader() and similar helpers are not assertions; the call must start
 * with "assert", "expectException" or be PHPUnit's "fail()".
 *
 * @param string $body Method body.
 * @return bool
 */
function has_assertion( $body ) {
	return (bool) preg_match( '/(?:->|::)?\b(assert[A-Za-z0-9_]*|expectException[A-Za-z]*|fail)\s*\(/', $body );
}

/**
 * Declared test references in a coverage note.
 *
 * Recognises "ClassTest" and "ClassTest::test_method". Any other prose is
 * ignored; the caller fails when nothing resolves.
 *
 * @param string $text Coverage note.
 * @return array<int,array{class:string,method:string}>
 */
function extract_references( $text ) {
	$references = array();
	if ( preg_match_all( '/\b([A-Z][A-Za-z0-9_]*Test)(?:::(test_[A-Za-z0-9_]+))?/', (string) $text, $matches, PREG_SET_ORDER ) ) {
		foreach ( $matches as $match ) {
			$references[] = array(
				'class'  => $match[1],
				'method' => isset( $match[2] ) ? $match[2] : '',
			);
		}
	}

	return $references;
}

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
