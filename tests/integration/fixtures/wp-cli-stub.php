<?php
/**
 * Minimal WP_CLI stub for CLI exit-code tests.
 *
 * @package Aouwal_Static_Export
 */

if ( ! defined( 'WP_CLI' ) ) {
	define( 'WP_CLI', true );
}

if ( ! class_exists( 'WP_CLI' ) ) {
	/**
	 * Records the exit code and stops the command under test.
	 */
	class WP_CLI {

		/**
		 * Stop the command.
		 *
		 * @param int $code Exit code.
		 * @return void
		 */
		public static function halt( $code = 0 ) {
			throw new RuntimeException( 'WP_CLI halted', (int) $code );
		}

		/**
		 * Report an error.
		 *
		 * @param string $message Message.
		 * @param bool   $exit    Whether to stop.
		 * @return void
		 */
		public static function error( $message, $exit = true ) {
			unset( $message );
			if ( $exit ) {
				self::halt( 1 );
			}
		}

		/**
		 * Report success.
		 *
		 * @param string $message Message.
		 * @return void
		 */
		public static function success( $message ) {
			unset( $message );
		}

		/**
		 * Log a line.
		 *
		 * @param string $message Message.
		 * @return void
		 */
		public static function log( $message ) {
			unset( $message );
		}

		/**
		 * Warn.
		 *
		 * @param string $message Message.
		 * @return void
		 */
		public static function warning( $message ) {
			unset( $message );
		}

		/**
		 * Register a command (no-op for tests).
		 *
		 * @param string   $name    Command name.
		 * @param callable $handler Handler.
		 * @return void
		 */
		public static function add_command( $name, $handler ) {
			unset( $name, $handler );
		}
	}
}
