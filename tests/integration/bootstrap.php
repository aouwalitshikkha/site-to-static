<?php
/**
 * Bootstrap for WordPress integration tests.
 *
 * Requires the official WordPress test library. Set WP_TESTS_DIR to its
 * location, or install it with bin/install-wp-tests.sh.
 *
 * @package Aouwal_Static_Export
 */

$tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $tests_dir ) {
	$tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}
$tests_dir = rtrim( $tests_dir, '/\\' );

if ( ! is_file( $tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "Could not find the WordPress test library in {$tests_dir}. Run bin/install-wp-tests.sh or set WP_TESTS_DIR.\n" );
	exit( 1 );
}

require_once $tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__, 2 ) . '/aouwal-static-site-export.php';
	}
);

require $tests_dir . '/includes/bootstrap.php';
