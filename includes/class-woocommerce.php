<?php
/**
 * WooCommerce compatibility helpers.
 *
 * WooCommerce is optional. When it is active, the plugin offers a one-click
 * set of exclusions for pages that cannot work on a static host.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AOUWAL_WooCommerce
 */
class AOUWAL_WooCommerce {

	/**
	 * Register the admin notice and the preset handler.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'admin_notice' ) );
		add_action( 'admin_post_aouwal_woocommerce_preset', array( __CLASS__, 'handle_preset' ) );
	}

	/**
	 * Whether WooCommerce is active.
	 *
	 * @return bool
	 */
	public static function active() {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * Recommended exclusions for a static export.
	 *
	 * @return string[]
	 */
	public static function recommended() {
		return array(
			'/cart/',
			'/checkout/',
			'/my-account/',
			'/order-received/',
			'/add-payment-method/',
			'/lost-password/',
			'?add-to-cart=',
			'?wc-ajax=',
			'?s=',
		);
	}

	/**
	 * Whether every recommended pattern is already present.
	 *
	 * @return bool
	 */
	public static function applied() {
		$current = AOUWAL_Settings::exclude_urls();
		$types   = (array) AOUWAL_Settings::get( 'post_types', array() );

		if ( ! in_array( 'product', $types, true ) ) {
			return false;
		}

		foreach ( self::recommended() as $pattern ) {
			if ( ! in_array( $pattern, $current, true ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Append the recommended exclusions.
	 *
	 * @return int Number of patterns added.
	 */
	public static function apply() {
		$current  = AOUWAL_Settings::exclude_urls();
		$add      = array_values( array_diff( self::recommended(), $current ) );
		$settings = get_option( 'aouwal_settings', array() );
		$settings = is_array( $settings ) ? $settings : array();
		$types    = isset( $settings['post_types'] ) && is_array( $settings['post_types'] ) ? $settings['post_types'] : array();

		if ( ! in_array( 'product', $types, true ) ) {
			$types[] = 'product';
		}
		$settings['post_types'] = array_values( array_unique( $types ) );

		if ( empty( $add ) ) {
			update_option( 'aouwal_settings', $settings );
			return 0;
		}

		$settings['exclude_urls'] = implode( "\n", array_merge( $current, $add ) );
		update_option( 'aouwal_settings', $settings );

		return count( $add );
	}

	/**
	 * Admin notice on the plugin screens.
	 *
	 * @return void
	 */
	public static function admin_notice() {
		if ( ! self::active() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || false === strpos( (string) $screen->id, 'aouwal-static-site-export' ) ) {
			return;
		}

		if ( isset( $_GET['aouwal_wc_preset'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only result flag from a nonce-protected admin-post action.
			$added = absint( wp_unslash( $_GET['aouwal_wc_preset'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>';
			echo esc_html(
				sprintf(
					/* translators: %d: number of exclusion patterns added. */
					_n( '%d recommended WooCommerce exclusion was added.', '%d recommended WooCommerce exclusions were added.', $added, 'aouwal-static-site-export' ),
					$added
				)
			);
			echo '</p></div>';
		}

		if ( self::applied() ) {
			return;
		}

		$url = wp_nonce_url( admin_url( 'admin-post.php?action=aouwal_woocommerce_preset' ), 'aouwal_woocommerce_preset' );

		echo '<div class="notice notice-warning"><p><strong>';
		esc_html_e( 'WooCommerce detected.', 'aouwal-static-site-export' );
		echo '</strong> ';
		esc_html_e( 'Cart, checkout, my account, order confirmation and product search cannot work on a static host. Apply the recommended exclusions and enable products before the first export.', 'aouwal-static-site-export' );
		echo '</p><p><a class="button button-secondary" href="' . esc_url( $url ) . '">';
		esc_html_e( 'Apply recommended exclusions', 'aouwal-static-site-export' );
		echo '</a> <a href="https://github.com/aouwalitshikkha/site-to-static/blob/main/docs/woocommerce.md" target="_blank" rel="noopener">';
		esc_html_e( 'Read the WooCommerce guide', 'aouwal-static-site-export' );
		echo '</a></p></div>';
	}

	/**
	 * Apply the preset from the admin notice.
	 *
	 * @return void
	 */
	public static function handle_preset() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'aouwal-static-site-export' ) );
		}

		check_admin_referer( 'aouwal_woocommerce_preset' );

		$added = self::apply();
		$back  = wp_get_referer();
		$back  = $back ? $back : admin_url( 'admin.php?page=aouwal-static-site-export' );

		wp_safe_redirect( add_query_arg( 'aouwal_wc_preset', $added, $back ) );
		exit;
	}
}
