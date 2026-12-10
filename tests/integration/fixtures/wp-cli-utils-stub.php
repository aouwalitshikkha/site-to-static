<?php
/**
 * Minimal WP-CLI progress bar stub.
 *
 * @package Aouwal_Static_Export
 */

namespace WP_CLI\Utils;

if ( ! function_exists( __NAMESPACE__ . '\\make_progress_bar' ) ) {
	/**
	 * Return a no-op progress bar.
	 *
	 * @param string $message Label.
	 * @param int    $count   Total.
	 * @return object
	 */
	function make_progress_bar( $message, $count ) {
		unset( $message, $count );
		return new class() {
			/**
			 * Advance the bar.
			 *
			 * @return void
			 */
			public function tick() {}

			/**
			 * Finish the bar.
			 *
			 * @return void
			 */
			public function finish() {}
		};
	}
}
