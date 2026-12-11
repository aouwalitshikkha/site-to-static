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
 * test method, and that method must contain an assertion. Every covered entry
 * must name a specific method, never only a class. A coverage key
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

$coverage      = array();
$coverage_raw  = '';
$coverage_file = __DIR__ . '/coverage.json';
if ( is_file( $coverage_file ) ) {
	$coverage_raw = (string) file_get_contents( $coverage_file );
	$decoded      = json_decode( $coverage_raw, true );
	if ( ! is_array( $decoded ) ) {
		fwrite( STDERR, 'coverage.json is not valid JSON: ' . json_last_error_msg() . "\n" );
		exit( 1 );
	}
	$coverage = $decoded;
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
$js_index   = collect_js_test_index( $root );
$js_entries = load_js_entries( $root, $coverage );
$problems   = array();

$js_coverage_path = '';
if ( isset( $argv ) && is_array( $argv ) ) {
	foreach ( $argv as $arg ) {
		if ( 0 === strpos( (string) $arg, '--js-coverage=' ) ) {
			$js_coverage_path = substr( (string) $arg, strlen( '--js-coverage=' ) );
		}
	}
}

$js_coverage = array();
if ( '' !== $js_coverage_path ) {
	$coverage_data = json_decode( (string) file_get_contents( $js_coverage_path ), true );
	if ( ! is_array( $coverage_data ) ) {
		fwrite( STDERR, 'JavaScript coverage file is not valid JSON: ' . $js_coverage_path . "\n" );
		exit( 1 );
	}

	foreach ( $coverage_data as $coverage_file => $coverage_row ) {
		if ( empty( $coverage_row['fnMap'] ) || ! is_array( $coverage_row['fnMap'] ) ) {
			continue;
		}

		$relative = str_replace( '\\', '/', (string) $coverage_file );
		$position = strpos( $relative, '/admin/assets/' );
		if ( false !== $position ) {
			$relative = 'admin/assets/' . basename( $relative );
		} else {
			$position = strpos( $relative, '/assets/' );
			if ( false !== $position ) {
				$relative = 'assets/' . basename( $relative );
			}
		}

		foreach ( $coverage_row['fnMap'] as $fn_id => $fn ) {
			if ( empty( $fn['loc']['start']['line'] ) ) {
				continue;
			}
			$line        = (int) $fn['loc']['start']['line'];
			$hits        = isset( $coverage_row['f'][ $fn_id ] ) ? (int) $coverage_row['f'][ $fn_id ] : 0;
			$js_coverage[ $relative ][ $line ] = max( isset( $js_coverage[ $relative ][ $line ] ) ? $js_coverage[ $relative ][ $line ] : 0, $hits );
		}
	}
}

if ( empty( $js_coverage ) ) {
	fwrite( STDERR, "NOTE: no --js-coverage=<coverage-final.json>; JavaScript execution is not verified\n" );
}

foreach ( find_duplicate_keys( $coverage_raw ) as $duplicate ) {
	$problems[] = array(
		'entry'   => $duplicate,
		'message' => 'duplicate coverage key: json_decode() keeps only the last declaration',
	);
}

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

	if ( 0 === $specific ) {
		$problems[] = array(
			'entry'   => $label,
			'message' => 'must name a specific test method, not only a class',
		);
	}
}

$js_source_keys = array();
foreach ( $js_entries as $js ) {
	$js_source_keys[ $js['key'] ] = true;

	$label  = $js['file'] . ': ' . $js['name'];
	$status = (string) $js['status'];

	if ( 0 === strpos( $status, 'manual' ) ) {
		if ( '' === trim( (string) $js['tests'] ) ) {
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

	$references = extract_js_references( (string) $js['tests'] );
	if ( empty( $references ) ) {
		$problems[] = array(
			'entry'   => $label,
			'message' => 'JavaScript coverage needs a "file.test.js::test description" reference',
		);
		continue;
	}

	foreach ( $references as $reference ) {
		if ( ! isset( $js_index[ $reference['file'] ] ) ) {
			$problems[] = array(
				'entry'   => $label,
				'message' => 'unknown JavaScript test file "' . $reference['file'] . '"',
			);
			continue;
		}
		if ( ! isset( $js_index[ $reference['file'] ][ $reference['description'] ] ) ) {
			$problems[] = array(
				'entry'   => $label,
				'message' => 'unknown JavaScript test "' . $reference['file'] . '::' . $reference['description'] . '"',
			);
			continue;
		}
		if ( empty( $js_index[ $reference['file'] ][ $reference['description'] ]['asserts'] ) ) {
			$problems[] = array(
				'entry'   => $label,
				'message' => '"' . $reference['file'] . '::' . $reference['description'] . '" contains no expect()',
			);
		}
	}

	if ( ! empty( $js_coverage ) && 'anonymous callback' !== $js['kind'] ) {
		$coverage_file = str_replace( '\\', '/', $js['file'] );
		$hits          = isset( $js_coverage[ $coverage_file ][ $js['line'] ] ) ? (int) $js_coverage[ $coverage_file ][ $js['line'] ] : null;

		if ( null === $hits ) {
			$problems[] = array(
				'entry'   => $label,
				'message' => 'no instrumented function starts on line ' . $js['line'],
			);
		} elseif ( $hits < 1 ) {
			$problems[] = array(
				'entry'   => $label,
				'message' => 'the Jest suite never executes this function',
			);
		}
	}
}

foreach ( array_keys( $coverage ) as $key ) {
	if ( ! isset( $source_keys[ (string) $key ] ) && ! isset( $js_source_keys[ (string) $key ] ) ) {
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

$js_summary = array(
	'total'    => count( $js_entries ),
	'direct'   => 0,
	'indirect' => 0,
	'manual'   => 0,
	'none'     => 0,
);

foreach ( $js_entries as $js ) {
	if ( 'covered' === $js['status'] ) {
		++$js_summary['direct'];
	} elseif ( 0 === strpos( $js['status'], 'covered' ) ) {
		++$js_summary['indirect'];
	} elseif ( 0 === strpos( $js['status'], 'manual' ) ) {
		++$js_summary['manual'];
	} else {
		++$js_summary['none'];
	}
}

$lines   = array();
$lines[] = '# Function, method and handler inventory';
$lines[] = '';
$lines[] = 'Generated from the plugin PHP and JavaScript sources by `php tests/qa/generate-inventory.php`. Do not edit by hand. Regenerate after adding, removing or materially changing a function or handler, then update `tests/qa/coverage.json`.';
$lines[] = '';
$lines[] = 'Status values: `covered` (a named test method asserts the behavior directly), `covered (indirect)` (the behavior is executed by a named test method that asserts the surrounding flow), `partial` (some branches or failure paths are untested), `manual` (documented manual check only), `not tested`.';
$lines[] = '';
$lines[] = 'Every reference is resolved at generation time. PHP: the test class must exist, a `Class::method` reference must name an existing test method, and that method must contain an assertion. JavaScript: the inventory comes from an AST parse (`tests/qa/js-inventory.js`), the reference must name an existing `it()` in a `tests/js` file, that block must contain an `expect()`, and every named function or handler must also be executed in the Istanbul coverage run. Anonymous callbacks inherit their nearest named parent. Every covered entry must name a specific test; a class or file name alone is not enough. A failed resolution fails the inventory check, and duplicate coverage keys are rejected.';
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
$lines[] = '| JavaScript functions and handlers | ' . $js_summary['total'] . ' |';
$lines[] = '| JavaScript covered, direct | ' . $js_summary['direct'] . ' |';
$lines[] = '| JavaScript covered, indirect | ' . $js_summary['indirect'] . ' |';
$lines[] = '| JavaScript manual only | ' . $js_summary['manual'] . ' |';
$lines[] = '| JavaScript not tested | ' . $js_summary['none'] . ' |';
$lines[] = '';
$lines[] = '## Reference validation';
$lines[] = '';
$lines[] = '| Metric | Count |';
$lines[] = '|---|---|';
$lines[] = '| PHP test classes found | ' . count( $test_index ) . ' |';
$lines[] = '| JavaScript test files found | ' . count( $js_index ) . ' |';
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

$lines[] = '';
$lines[] = '## JavaScript functions and handlers';
$lines[] = '';
$lines[] = 'Parsed from `admin/assets` and `assets` with `@babel/parser`: every named function, function expression, arrow function, anonymous callback, event registration and ready callback is listed. Named functions and handlers must be executed by the Jest coverage run; a callback without its own entry inherits the nearest named parent.';
$lines[] = '';

$current = '';
foreach ( $js_entries as $js ) {
	if ( $js['file'] !== $current ) {
		if ( '' !== $current ) {
			$lines[] = '';
		}
		$current = $js['file'];
		$lines[] = '### ' . $current;
		$lines[] = '';
		$lines[] = '| Handler | Line | Kind | Risk | Status | Tests |';
		$lines[] = '|---|---:|---|---|---|---|';
	}
	$lines[] = '| `' . $js['name'] . '` | ' . $js['line'] . ' | ' . $js['kind'] . ' | ' . $js['risk'] . ' | ' . $js['status'] . ' | ' . ( '' !== $js['tests'] ? $js['tests'] : '' ) . ' |';
}

file_put_contents( dirname( __DIR__, 2 ) . '/docs/qa/function-inventory.md', implode( "\n", $lines ) . "\n" );

echo 'Wrote docs/qa/function-inventory.md: ' . $summary['total'] . " PHP entries, " . $js_summary['total'] . " JavaScript entries\n";
echo 'Coverage: ' . $summary['direct'] . ' direct, ' . $summary['indirect'] . ' indirect, ' . $summary['manual'] . ' manual, ' . $summary['none'] . " not tested\n";
echo 'JavaScript: ' . $js_summary['direct'] . ' direct, ' . $js_summary['indirect'] . ' indirect, ' . $js_summary['manual'] . ' manual, ' . $js_summary['none'] . " not tested\n";
echo 'References: ' . count( $test_index ) . ' test classes, ' . count( $js_index ) . ' JS test files, ' . count( $problems ) . " unresolved\n";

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

/**
 * Index every it() block in tests/js.
 *
 * The description is the stable identifier a coverage entry references, and
 * the block is scanned for expect() so an empty test cannot count.
 *
 * @param string $root Plugin root.
 * @return array<string,array<string,array{line:int,asserts:bool}>>
 */
function collect_js_test_index( $root ) {
	$index = array();
	$files = glob( $root . '/tests/js/*.test.js' );
	if ( ! is_array( $files ) ) {
		return $index;
	}
	sort( $files );

	foreach ( $files as $path ) {
		$file = basename( $path );
		$src  = (string) file_get_contents( $path );
		$rows = array();

		if ( preg_match_all( '/\bit\(\s*\'((?:[^\'\\\\]|\\\\.)*)\'\s*,/', $src, $matches, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $matches[0] as $i => $full ) {
				$rows[] = array(
					'description' => $matches[1][ $i ][0],
					'offset'      => (int) $full[1],
				);
			}
		}

		foreach ( $rows as $i => $row ) {
			$end  = isset( $rows[ $i + 1 ] ) ? $rows[ $i + 1 ]['offset'] : strlen( $src );
			$body = substr( $src, $row['offset'], $end - $row['offset'] );

			$index[ $file ][ $row['description'] ] = array(
				'line'    => line_at( $src, $row['offset'] ),
				'asserts' => false !== strpos( $body, 'expect(' ),
			);
		}
	}

	return $index;
}

/**
 * Load the AST inventory of JavaScript functions and handlers.
 *
 * tests/qa/js-inventory.json is generated by tests/qa/js-inventory.js with
 * @babel/parser, so arrow functions, anonymous callbacks, .on() handlers,
 * addEventListener handlers and ready callbacks are all listed with their
 * start line and nearest named parent.
 *
 * @param string $root     Plugin root.
 * @param array  $coverage Coverage map.
 * @return array[] Entries.
 */
function load_js_entries( $root, array $coverage ) {
	$path = $root . '/tests/qa/js-inventory.json';
	if ( ! is_file( $path ) ) {
		return array();
	}

	$rows = json_decode( (string) file_get_contents( $path ), true );
	if ( ! is_array( $rows ) ) {
		return array();
	}

	$entries = array();
	$by_name = array();

	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) || empty( $row['file'] ) || empty( $row['name'] ) ) {
			continue;
		}

		$key   = $row['file'] . ':' . $row['name'];
		$tests = isset( $coverage[ $key ]['tests'] ) ? (string) $coverage[ $key ]['tests'] : '';

		$entries[ $key ] = array(
			'key'    => $key,
			'file'   => (string) $row['file'],
			'name'   => (string) $row['name'],
			'line'   => (int) $row['line'],
			'kind'   => (string) ( isset( $row['kind'] ) ? $row['kind'] : 'function' ),
			'risk'   => 0 === strpos( (string) $row['file'], 'admin/assets/' ) ? 'high' : 'medium',
			'status' => isset( $coverage[ $key ]['status'] ) ? (string) $coverage[ $key ]['status'] : '',
			'tests'  => $tests,
			'parent' => isset( $row['parent'] ) ? (string) $row['parent'] : '',
		);

		$by_name[ $row['file'] . '|' . $row['name'] ] = $key;
	}

	// A callback that has no coverage entry of its own inherits the entry of
	// its nearest named ancestor: it runs only as part of that flow.
	foreach ( $entries as $key => $entry ) {
		if ( '' !== $entry['status'] ) {
			continue;
		}

		$parent = $entry['parent'];
		$guard  = 0;

		while ( '' !== $parent && $guard < 20 ) {
			++$guard;
			$parent_key = $entry['file'] . '|' . $parent;
			if ( ! isset( $by_name[ $parent_key ] ) ) {
				break;
			}

			$ancestor = $entries[ $by_name[ $parent_key ] ];
			if ( 0 === strpos( $ancestor['status'], 'covered' ) || 0 === strpos( $ancestor['status'], 'manual' ) ) {
				$entries[ $key ]['status'] = 0 === strpos( $ancestor['status'], 'manual' ) ? 'manual' : 'covered (indirect)';
				$entries[ $key ]['tests']  = $ancestor['tests'];
				break;
			}

			$parent = $ancestor['parent'];
		}

		if ( '' === $entries[ $key ]['status'] ) {
			$entries[ $key ]['status'] = 'not tested';
		}
	}

	return array_values( $entries );
}
/**
 * JavaScript references in a coverage note.
 *
 * @param string $text Note.
 * @return array<int,array{file:string,description:string}>
 */
function extract_js_references( $text ) {
	$references = array();
	if ( preg_match_all( '/\b([a-z0-9._-]+\.test\.js)::([^"\r\n]+)/i', (string) $text, $matches, PREG_SET_ORDER ) ) {
		foreach ( $matches as $match ) {
			$references[] = array(
				'file'        => $match[1],
				'description' => trim( $match[2] ),
			);
		}
	}

	return $references;
}

/**
 * Duplicate top-level keys in the raw coverage JSON.
 *
 * json_decode() silently keeps the last duplicate, so a contradictory earlier
 * declaration would disappear without this scan.
 *
 * @param string $json Raw JSON.
 * @return string[] Duplicate keys.
 */
function find_duplicate_keys( $json ) {
	$seen    = array();
	$dupes   = array();
	$depth   = 0;
	$in      = false;
	$escape  = false;
	$buffer  = '';
	$length  = strlen( $json );

	for ( $i = 0; $i < $length; $i++ ) {
		$char = $json[ $i ];

		if ( $in ) {
			if ( $escape ) {
				$escape = false;
				$buffer .= $char;
				continue;
			}
			if ( '\\' === $char ) {
				$escape = true;
				continue;
			}
			if ( '"' === $char ) {
				$in = false;
				$j  = $i + 1;
				while ( $j < $length && in_array( $json[ $j ], array( ' ', "\t", "\n", "\r" ), true ) ) {
					++$j;
				}
				if ( $j < $length && ':' === $json[ $j ] && 1 === $depth ) {
					if ( isset( $seen[ $buffer ] ) ) {
						$dupes[] = $buffer;
					} else {
						$seen[ $buffer ] = true;
					}
				}
				$buffer = '';
				continue;
			}
			$buffer .= $char;
			continue;
		}

		if ( '"' === $char ) {
			$in     = true;
			$buffer = '';
			continue;
		}
		if ( '{' === $char || '[' === $char ) {
			++$depth;
			continue;
		}
		if ( '}' === $char || ']' === $char ) {
			--$depth;
		}
	}

	return array_values( array_unique( $dupes ) );
}

/**
 * 1-based line number for a byte offset.
 *
 * @param string $source Source.
 * @param int    $offset Offset.
 * @return int
 */
function line_at( $source, $offset ) {
	return 1 + substr_count( substr( $source, 0, (int) $offset ), "\n" );
}

/**
 * Nearest jQuery receiver for an .on() without a delegated selector.
 *
 * @param string $source Source.
 * @param int    $offset Offset of the .on( call.
 * @return string Selector, document, window, this or element.
 */
function nearest_receiver( $source, $offset ) {
	$before = substr( $source, 0, max( 0, $offset ) );
	if ( preg_match_all( '/\$\s*\(\s*(?:\'([^\']*)\'|"([^"]*)"|\b(document|window|this)\b)/', $before, $matches, PREG_SET_ORDER ) ) {
		$last = end( $matches );
		if ( ! empty( $last[1] ) ) {
			return $last[1];
		}
		if ( ! empty( $last[2] ) ) {
			return $last[2];
		}
		if ( ! empty( $last[3] ) ) {
			return $last[3];
		}
	}
	return 'element';
}
