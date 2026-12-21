<?php
/**
 * Environments and settings accessors.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Deploy;
use AOUWAL_Environment;
use AOUWAL_Settings;

/**
 * Covers the staging/production switch and the small settings helpers.
 */
class EnvironmentSettingsTest extends IntegrationTestCase {

	/**
	 * Reset the environment option and any stored settings.
	 *
	 * @return void
	 */
	public function tear_down() {
		delete_option( AOUWAL_Environment::OPTION );
		AOUWAL_Settings::set_runtime( array() );
		parent::tear_down();
	}

	/**
	 * Store an environment option.
	 *
	 * @param array $values Values.
	 * @return void
	 */
	protected function environment( array $values ) {
		update_option( AOUWAL_Environment::OPTION, array_merge( AOUWAL_Environment::defaults(), $values ), false );
	}

	/**
	 * Defaults and get() fallbacks.
	 *
	 * @return void
	 */
	public function test_defaults() {
		$this->assertSame(
			array(
				'enabled'         => 0,
				'active'          => 'production',
				'staging_noindex' => 1,
				'staging'         => array(),
			),
			AOUWAL_Environment::defaults()
		);

		$this->assertSame( 0, AOUWAL_Environment::get( 'enabled' ) );
		$this->assertSame( 'fallback', AOUWAL_Environment::get( 'nope', 'fallback' ) );
		$this->assertFalse( AOUWAL_Environment::is_enabled() );
		$this->assertSame( 'production', AOUWAL_Environment::active() );
		$this->assertFalse( AOUWAL_Environment::is_staging() );
	}

	/**
	 * all() normalizes bad values and forces production while disabled.
	 *
	 * @return void
	 */
	public function test_all_normalizes() {
		update_option(
			AOUWAL_Environment::OPTION,
			array(
				'enabled' => 0,
				'active'  => 'staging',
				'staging' => 'not-an-array',
			),
			false
		);

		$all = AOUWAL_Environment::all();
		$this->assertSame( 'production', $all['active'] );
		$this->assertSame( array(), $all['staging'] );

		$this->environment(
			array(
				'enabled' => 1,
				'active'  => 'bogus',
			)
		);
		$this->assertSame( 'production', AOUWAL_Environment::all()['active'] );

		$this->environment(
			array(
				'enabled' => 1,
				'active'  => 'staging',
			)
		);
		$this->assertTrue( AOUWAL_Environment::is_enabled() );
		$this->assertTrue( AOUWAL_Environment::is_staging() );
		$this->assertSame( 'staging', AOUWAL_Environment::active() );
	}

	/**
	 * Staging overlays only the scoped keys.
	 *
	 * @return void
	 */
	public function test_apply() {
		$base = array(
			'public_url' => 'https://prod.test',
			'post_types' => array( 'post' ),
		);

		$this->assertSame( $base, AOUWAL_Environment::apply( $base ) );

		$this->environment(
			array(
				'enabled' => 1,
				'active'  => 'staging',
				'staging' => array(
					'public_url'     => 'https://staging.test',
					'post_types'     => array( 'page' ),
					'not_scoped_key' => 'ignored',
				),
			)
		);

		$applied = AOUWAL_Environment::apply( $base );
		$this->assertSame( 'https://staging.test', $applied['public_url'] );
		$this->assertSame( array( 'post' ), $applied['post_types'] );
		$this->assertArrayNotHasKey( 'not_scoped_key', $applied );

		$scoped = AOUWAL_Environment::scoped_keys();
		$this->assertContains( 'public_url', $scoped );
		$this->assertContains( 'serve_static_ttl', $scoped );
		$this->assertNotContains( 'post_types', $scoped );
	}

	/**
	 * base_settings() merges defaults without the staging overlay.
	 *
	 * @return void
	 */
	public function test_base_settings() {
		update_option( AOUWAL_Settings::OPTION, array( 'public_url' => 'https://base.test' ), false );
		$this->environment(
			array(
				'enabled' => 1,
				'active'  => 'staging',
				'staging' => array( 'public_url' => 'https://staging.test' ),
			)
		);

		$base = AOUWAL_Environment::base_settings();
		$this->assertSame( 'https://base.test', $base['public_url'] );
		$this->assertSame( array( 'post', 'page' ), $base['post_types'] );

		// The merged accessor does apply the overlay.
		$this->assertSame( 'https://staging.test', AOUWAL_Settings::get( 'public_url' ) );
	}

	/**
	 * Deployment options follow the active or named environment.
	 *
	 * @return void
	 */
	public function test_deploy_environment() {
		$this->assertSame( AOUWAL_Deploy::OPTION, AOUWAL_Environment::deploy_option_name() );
		$this->assertSame( AOUWAL_Environment::STAGING_DEPLOY_OPTION, AOUWAL_Environment::deploy_option_name( 'staging' ) );
		$this->assertSame( AOUWAL_Deploy::OPTION, AOUWAL_Environment::deploy_option_name( 'production' ) );
		$this->assertSame( 'production', AOUWAL_Environment::deploy_environment() );

		$seen = AOUWAL_Environment::with_deploy_environment(
			'staging',
			static function () {
				return array( AOUWAL_Environment::deploy_environment(), AOUWAL_Environment::deploy_option_name() );
			}
		);
		$this->assertSame( array( 'staging', AOUWAL_Environment::STAGING_DEPLOY_OPTION ), $seen );

		// Restored afterwards, including when the callback throws.
		$this->assertSame( 'production', AOUWAL_Environment::deploy_environment() );
		try {
			AOUWAL_Environment::with_deploy_environment(
				'bogus',
				static function () {
					throw new \RuntimeException( 'boom' );
				}
			);
			$this->fail( 'Expected the exception to propagate.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'boom', $e->getMessage() );
		}
		$this->assertSame( 'production', AOUWAL_Environment::deploy_environment() );
	}

	/**
	 * Job environment, labels and the staging noindex flag.
	 *
	 * @return void
	 */
	public function test_job_and_noindex() {
		$this->assertSame( 'staging', AOUWAL_Environment::job_environment( array( 'environment' => 'staging' ) ) );
		$this->assertSame( 'production', AOUWAL_Environment::job_environment( array( 'environment' => 'bogus' ) ) );
		$this->assertSame( 'production', AOUWAL_Environment::job_environment( array() ) );

		$this->assertSame( 'Staging', AOUWAL_Environment::label( 'staging' ) );
		$this->assertSame( 'Production', AOUWAL_Environment::label( 'production' ) );

		$this->assertFalse( AOUWAL_Environment::should_noindex() );

		$this->environment(
			array(
				'enabled'         => 1,
				'active'          => 'staging',
				'staging_noindex' => 1,
			)
		);
		$this->assertTrue( AOUWAL_Environment::should_noindex() );

		$this->environment(
			array(
				'enabled'         => 1,
				'active'          => 'staging',
				'staging_noindex' => 0,
			)
		);
		$this->assertFalse( AOUWAL_Environment::should_noindex() );

		$this->environment(
			array(
				'enabled'         => 1,
				'active'          => 'production',
				'staging_noindex' => 1,
			)
		);
		$this->assertFalse( AOUWAL_Environment::should_noindex() );
	}

	/**
	 * store_staging writes scoped values only.
	 *
	 * @return void
	 */
	public function test_store_staging() {
		$this->environment(
			array(
				'enabled' => 1,
				'active'  => 'staging',
				'staging' => array( 'public_url' => 'https://old.test' ),
			)
		);

		AOUWAL_Environment::store_staging(
			array(
				'public_url' => 'https://new.test',
				'post_types' => array( 'page' ),
			)
		);

		$staging = AOUWAL_Environment::all()['staging'];
		$this->assertSame( 'https://new.test', $staging['public_url'] );
		$this->assertArrayNotHasKey( 'post_types', $staging );
		$this->assertSame( 1, AOUWAL_Environment::get( 'enabled' ) );
	}

	/**
	 * sanitize enforces the toggles and seeds an empty staging profile.
	 *
	 * @return void
	 */
	public function test_sanitize() {
		update_option( AOUWAL_Settings::OPTION, array( 'public_url' => 'https://prod.test' ), false );

		$out = AOUWAL_Environment::sanitize( 'nope' );
		$this->assertSame( AOUWAL_Environment::defaults(), $out );

		$out = AOUWAL_Environment::sanitize(
			array(
				'enabled'         => 1,
				'active'          => 'staging',
				'staging_noindex' => 1,
			)
		);
		$this->assertSame( 1, $out['enabled'] );
		$this->assertSame( 'staging', $out['active'] );
		$this->assertSame( 1, $out['staging_noindex'] );
		$this->assertSame( 'https://prod.test', $out['staging']['public_url'] );
		$this->assertArrayHasKey( 'serve_static', $out['staging'] );

		$out = AOUWAL_Environment::sanitize(
			array(
				'enabled' => 1,
				'active'  => 'STAGING',
				'staging' => array( 'public_url' => 'https://kept.test' ),
			)
		);
		$this->assertSame( 'staging', $out['active'] );
		$this->assertSame( array( 'public_url' => 'https://kept.test' ), $out['staging'] );
		$this->assertSame( 0, $out['staging_noindex'] );

		$out = AOUWAL_Environment::sanitize(
			array(
				'enabled' => 0,
				'active'  => 'staging',
			)
		);
		$this->assertSame( 0, $out['enabled'] );
		$this->assertSame( 'production', $out['active'] );

		$out = AOUWAL_Environment::sanitize( array( 'enabled' => 1, 'active' => 'nope' ) );
		$this->assertSame( 'production', $out['active'] );
	}

	/**
	 * Runtime overrides win over stored settings and are not persisted.
	 *
	 * @return void
	 */
	public function test_runtime_overrides() {
		update_option( AOUWAL_Settings::OPTION, array( 'export_mode' => 'full' ), false );

		AOUWAL_Settings::set_runtime( array( 'export_mode' => 'changed' ) );
		$this->assertSame( 'changed', AOUWAL_Settings::get( 'export_mode' ) );
		$this->assertSame( 'full', get_option( AOUWAL_Settings::OPTION )['export_mode'] );

		AOUWAL_Settings::set_runtime( array() );
		$this->assertSame( 'full', AOUWAL_Settings::get( 'export_mode' ) );
	}

	/**
	 * The Fuse.js engine is accepted by the accessor and sanitizer, and keeps
	 * the legacy static_search flag on for JSON-index engines only.
	 *
	 * @return void
	 */
	public function test_fuse_search_engine_setting() {
		update_option( AOUWAL_Settings::OPTION, array( 'search_engine' => 'fuse' ), false );
		$this->assertSame( 'fuse', AOUWAL_Settings::search_engine() );

		$sanitized = AOUWAL_Settings::sanitize( array( 'search_engine' => 'fuse' ) );
		$this->assertSame( 'fuse', $sanitized['search_engine'] );
		$this->assertSame( 1, $sanitized['static_search'] );

		$pagefind = AOUWAL_Settings::sanitize( array( 'search_engine' => 'pagefind' ) );
		$this->assertSame( 'pagefind', $pagefind['search_engine'] );
		$this->assertSame( 0, $pagefind['static_search'] );
	}

	/**
	 * all() merges defaults; search_engine and uploads_target normalize.
	 *
	 * @return void
	 */
	public function test_settings_accessors() {
		update_option( AOUWAL_Settings::OPTION, array(), false );

		$all = AOUWAL_Settings::all();
		$this->assertSame( array( 'post', 'page' ), $all['post_types'] );
		$this->assertSame( 'none', AOUWAL_Settings::search_engine() );

		update_option( AOUWAL_Settings::OPTION, array( 'static_search' => 1 ), false );
		$this->assertSame( 'builtin', AOUWAL_Settings::search_engine() );

		update_option( AOUWAL_Settings::OPTION, array( 'search_engine' => 'pagefind' ), false );
		$this->assertSame( 'pagefind', AOUWAL_Settings::search_engine() );

		update_option( AOUWAL_Settings::OPTION, array( 'search_engine' => 'bogus', 'static_search' => 0 ), false );
		$this->assertSame( 'none', AOUWAL_Settings::search_engine() );

		update_option( AOUWAL_Settings::OPTION, array( 'rewrite_uploads_path' => 0 ), false );
		$this->assertSame( '', AOUWAL_Settings::uploads_target() );

		update_option(
			AOUWAL_Settings::OPTION,
			array(
				'rewrite_uploads_path' => 1,
				'uploads_path'         => '/media/',
			),
			false
		);
		$this->assertSame( 'media', AOUWAL_Settings::uploads_target() );

		update_option(
			AOUWAL_Settings::OPTION,
			array(
				'rewrite_uploads_path' => 1,
				'uploads_path'         => 'wp-content/uploads',
			),
			false
		);
		$this->assertSame( '', AOUWAL_Settings::uploads_target() );

		update_option(
			AOUWAL_Settings::OPTION,
			array(
				'rewrite_uploads_path' => 1,
				'uploads_path'         => '   ',
			),
			false
		);
		$this->assertSame( '   ', AOUWAL_Settings::uploads_target() );

		// The sanitizer never stores whitespace: it falls back to the default.
		$sanitized = AOUWAL_Settings::sanitize(
			array(
				'rewrite_uploads_path' => 1,
				'uploads_path'         => '   ',
			)
		);
		$this->assertSame( 'uploads', $sanitized['uploads_path'] );
	}

	/**
	 * additional_urls/exclude_urls trim blank lines.
	 *
	 * @return void
	 */
	public function test_line_lists() {
		update_option(
			AOUWAL_Settings::OPTION,
			array(
				'additional_urls' => " https://example.test/one/ \r\n\r\nhttps://example.test/two/\n",
				'exclude_urls'    => "\n  /private/  \n/other/\n\n",
			),
			false
		);

		$this->assertSame(
			array( 'https://example.test/one/', 'https://example.test/two/' ),
			AOUWAL_Settings::additional_urls()
		);
		$this->assertSame( array( '/private/', '/other/' ), AOUWAL_Settings::exclude_urls() );

		update_option( AOUWAL_Settings::OPTION, array( 'additional_urls' => '', 'exclude_urls' => '' ), false );
		$this->assertSame( array(), AOUWAL_Settings::additional_urls() );
		$this->assertSame( array(), AOUWAL_Settings::exclude_urls() );
	}
}
