<?php
/**
 * Minimal WP_CLI stub for CLI tests.
 *
 * Records every message so a test can assert what the command printed.
 *
 * @package Aouwal_Static_Export
 */

if ( ! defined( 'WP_CLI' ) ) {
	define( 'WP_CLI', true );
}

if ( ! class_exists( 'WP_CLI' ) ) {
	/**
	 * Records output and the exit code, then stops the command under test.
	 */
	class WP_CLI {

		/**
		 * Logged lines.
		 *
		 * @var string[]
		 */
		public static $messages = array();

		/**
		 * Success lines.
		 *
		 * @var string[]
		 */
		public static $successes = array();

		/**
		 * Warning lines.
		 *
		 * @var string[]
		 */
		public static $warnings = array();

		/**
		 * Error lines.
		 *
		 * @var string[]
		 */
		public static $errors = array();

		/**
		 * Reset the recorded output.
		 *
		 * @return void
		 */
		public static function reset() {
			self::$messages  = array();
			self::$successes = array();
			self::$warnings  = array();
			self::$errors    = array();
		}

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
			self::$errors[] = (string) $message;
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
			self::$successes[] = (string) $message;
		}

		/**
		 * Log a line.
		 *
		 * @param string $message Message.
		 * @return void
		 */
		public static function log( $message ) {
			self::$messages[] = (string) $message;
		}

		/**
		 * Warn.
		 *
		 * @param string $message Message.
		 * @return void
		 */
		public static function warning( $message ) {
			self::$warnings[] = (string) $message;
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
