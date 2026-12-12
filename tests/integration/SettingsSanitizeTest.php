<?php
/**
 * Settings sanitization.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Settings;

/**
 * Covers the sanitizer used by the Settings screen.
 */
class SettingsSanitizeTest extends IntegrationTestCase {

	/**
	 * Empty input keeps the non-checkbox defaults.
	 *
	 * @return void
	 */
	public function test_empty_input_defaults() {
		$defaults = AOUWAL_Settings::defaults();
		$out      = AOUWAL_Settings::sanitize( array() );

		$this->assertSame( $defaults['post_types'], $out['post_types'] );
		$this->assertSame( 'relative', $out['url_style'] );
		$this->assertSame( 'full', $out['export_mode'] );
		$this->assertSame( 'off', $out['schedule_mode'] );
		$this->assertSame( (int) $defaults['schedule_interval'], (int) $out['schedule_interval'] );
		$this->assertSame( $defaults['uploads_path'], $out['uploads_path'] );
	}

	/**
	 * Post types are sanitized and deduplicated.
	 *
	 * @return void
	 */
	public function test_post_types() {
		$out = AOUWAL_Settings::sanitize(
			array( 'post_types' => array( 'post', 'page', 'bad key!', 'post' ) )
		);

		$this->assertSame( array( 'post', 'page', 'badkey' ), $out['post_types'] );

		$defaults = AOUWAL_Settings::defaults();
		$empty    = AOUWAL_Settings::sanitize( array( 'post_types' => array() ) );
		$this->assertSame( $defaults['post_types'], $empty['post_types'] );
	}

	/**
	 * Checkboxes become 1/0.
	 *
	 * @return void
	 */
	public function test_booleans() {
		$out = AOUWAL_Settings::sanitize(
			array(
				'include_taxonomies' => '1',
				'include_feeds'      => '',
				'show_credit'        => 'on',
				'serve_static'       => 1,
			)
		);

		$this->assertSame( 1, $out['include_taxonomies'] );
		$this->assertSame( 0, $out['include_feeds'] );
		$this->assertSame( 1, $out['show_credit'] );
		$this->assertSame( 1, $out['serve_static'] );
		$this->assertSame( 0, $out['include_authors'] );
	}

	/**
	 * Enumerated values fall back to the safe option.
	 *
	 * @return void
	 */
	public function test_enums() {
		$out = AOUWAL_Settings::sanitize(
			array(
				'url_style'         => 'root',
				'export_mode'       => 'changed',
				'schedule_mode'     => 'daily',
				'page_404'          => 'builtin',
				'comments_provider' => 'giscus',
			)
		);

		$this->assertSame( 'root', $out['url_style'] );
		$this->assertSame( 'changed', $out['export_mode'] );
		$this->assertSame( 'daily', $out['schedule_mode'] );
		$this->assertSame( 'builtin', $out['page_404'] );
		$this->assertSame( 'giscus', $out['comments_provider'] );

		$bad = AOUWAL_Settings::sanitize(
			array(
				'url_style'         => 'weird',
				'export_mode'       => 'weird',
				'schedule_mode'     => 'weird',
				'page_404'          => 'weird',
				'comments_provider' => 'weird',
			)
		);

		$this->assertSame( 'relative', $bad['url_style'] );
		$this->assertSame( 'full', $bad['export_mode'] );
		$this->assertSame( 'off', $bad['schedule_mode'] );
		$this->assertSame( 'theme', $bad['page_404'] );
		$this->assertSame( 'none', $bad['comments_provider'] );
	}

	/**
	 * Numeric settings are clamped.
	 *
	 * @return void
	 */
	public function test_clamps() {
		$low = AOUWAL_Settings::sanitize(
			array(
				'schedule_interval' => 0,
				'batch_size'        => 0,
				'max_asset_mb'      => 0,
				'serve_static_ttl'  => 0,
			)
		);
		$this->assertSame( 1, (int) $low['schedule_interval'] );
		$this->assertSame( 1, (int) $low['batch_size'] );
		$this->assertSame( 1, (int) $low['max_asset_mb'] );
		$this->assertSame( 1, (int) $low['serve_static_ttl'] );

		$high = AOUWAL_Settings::sanitize(
			array(
				'schedule_interval' => 999,
				'batch_size'        => 999,
				'max_asset_mb'      => 99999,
				'serve_static_ttl'  => 99999,
			)
		);
		$this->assertSame( 168, (int) $high['schedule_interval'] );
		$this->assertSame( 50, (int) $high['batch_size'] );
		$this->assertSame( 1024, (int) $high['max_asset_mb'] );
		$this->assertSame( 720, (int) $high['serve_static_ttl'] );
	}

	/**
	 * The uploads path is normalized and traversal falls back to the default.
	 *
	 * @return void
	 */
	public function test_uploads_path() {
		$defaults = AOUWAL_Settings::defaults();

		$this->assertSame( 'media', AOUWAL_Settings::sanitize( array( 'uploads_path' => 'media' ) )['uploads_path'] );
		$this->assertSame( 'a/b', AOUWAL_Settings::sanitize( array( 'uploads_path' => '/a//b/' ) )['uploads_path'] );
		$this->assertSame( $defaults['uploads_path'], AOUWAL_Settings::sanitize( array( 'uploads_path' => '../evil' ) )['uploads_path'] );
		$this->assertSame( $defaults['uploads_path'], AOUWAL_Settings::sanitize( array( 'uploads_path' => 'bad space' ) )['uploads_path'] );
	}

	/**
	 * Invalid custom header lines are dropped.
	 *
	 * @return void
	 */
	public function test_custom_headers() {
		$valid = AOUWAL_Settings::sanitize(
			array( 'custom_headers' => "/assets/*\n  Cache-Control: public, max-age=31536000\n  X-Test: 1" )
		);
		$this->assertStringContainsString( 'Cache-Control: public, max-age=31536000', $valid['custom_headers'] );
		$this->assertStringContainsString( 'X-Test: 1', $valid['custom_headers'] );

		$invalid = AOUWAL_Settings::sanitize(
			array( 'custom_headers' => "X-Test: 1\nNot a header" )
		);
		$this->assertSame( '', $invalid['custom_headers'] );
	}

	/**
	 * The public URL is escaped; a javascript URL is dropped.
	 *
	 * @return void
	 */
	public function test_public_url() {
		$this->assertSame( '', AOUWAL_Settings::sanitize( array( 'public_url' => 'javascript:alert(1)' ) )['public_url'] );
		$this->assertSame( 'https://example.com/', AOUWAL_Settings::sanitize( array( 'public_url' => 'https://example.com/' ) )['public_url'] );
	}
}
