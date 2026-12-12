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

if ( ! function_exists( __NAMESPACE__ . '\\format_items' ) ) {
	/**
	 * Print items as one pipe-separated line each.
	 *
	 * @param string $format Format name.
	 * @param array  $items  Items.
	 * @param array  $fields Field names.
	 * @return void
	 */
	function format_items( $format, $items, $fields ) {
		unset( $format );
		foreach ( (array) $items as $item ) {
			$row = array();
			foreach ( (array) $fields as $field ) {
				$row[] = isset( $item[ $field ] ) ? (string) $item[ $field ] : '';
			}
			\WP_CLI::log( implode( ' | ', $row ) );
		}
	}
}
