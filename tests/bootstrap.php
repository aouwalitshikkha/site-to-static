<?php
/**
 * PHPUnit bootstrap for isolated unit tests.
 *
 * These tests do not load WordPress. Plugin class files are required directly
 * after defining ABSPATH, and WordPress functions used by the code under test
 * are stubbed with Brain Monkey. WordPress integration tests live in
 * tests/integration and need the official test library.
 *
 * @package Aouwal_Static_Export
 */

require dirname( __DIR__ ) . '/vendor/autoload.php';

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}

if ( ! defined( 'MB_IN_BYTES' ) ) {
	define( 'MB_IN_BYTES', 1024 * 1024 );
}

$plugin = dirname( __DIR__ );

require_once $plugin . '/includes/class-network.php';
require_once $plugin . '/includes/class-crawler.php';
require_once $plugin . '/includes/class-minifier.php';
require_once $plugin . '/includes/class-pagefind.php';
require_once $plugin . '/includes/class-rest-target.php';
