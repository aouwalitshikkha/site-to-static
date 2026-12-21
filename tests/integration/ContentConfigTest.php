<?php
/**
 * Redirects, server rules and URL rule text.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Redirects;
use AOUWAL_Server_Rules;
use AOUWAL_URL_Rules;

/**
 * Covers the content-policy helpers and generated server files.
 */
class ContentConfigTest extends IntegrationTestCase {

	/**
	 * With no Redirection table the import is empty.
	 *
	 * @return void
	 */
	public function test_redirect_import_empty() {
		$this->assertFalse( AOUWAL_Redirects::available() );
		$this->assertSame( array(), AOUWAL_Redirects::items() );
		$this->assertSame( array(), AOUWAL_Redirects::skipped() );
		$this->assertSame( 0, AOUWAL_Redirects::count() );

		$summary = AOUWAL_Redirects::summary();
		$this->assertSame( 0, $summary['imported'] );
		$this->assertSame( 0, $summary['skipped_total'] );

		$this->assertSame( array(), AOUWAL_Redirects::cloudflare_extra_lines() );
		$this->assertSame( array(), AOUWAL_Redirects::apache_extra_lines() );
		$this->assertSame( array(), AOUWAL_Redirects::nginx_extra_lines() );
	}

	/**
	 * Custom rules group and appear in every format.
	 *
	 * @return void
	 */
	public function test_custom_groups() {
		update_option(
			'aouwal_settings',
			array(
				'custom_redirects'   => "/old /new 301\n/old/ /other 301\n",
				'import_redirection' => 0,
				'import_old_slugs'   => 0,
			)
		);

		$rules = AOUWAL_Redirects::custom_rules();
		$this->assertCount( 2, $rules );

		$groups = AOUWAL_Redirects::groups();
		$this->assertArrayHasKey( 'Custom redirects', $groups );
		$this->assertCount( 2, $groups['Custom redirects'] );

		$cloudflare = AOUWAL_Redirects::cloudflare_extra_lines();
		$this->assertContains( '/old /new 301', $cloudflare );
	}

	/**
	 * Server rules follow the public path and upload rewrite.
	 *
	 * @return void
	 */
	public function test_server_rules() {
		update_option(
			'aouwal_settings',
			array(
				'public_url'            => 'https://example.test/site/',
				'rewrite_uploads_path'  => 1,
				'uploads_path'          => 'media',
				'disable_builtin_redirects' => 0,
			)
		);

		$this->assertSame( '/site', AOUWAL_Server_Rules::base_path() );
		$this->assertSame( '/site/404.html', AOUWAL_Server_Rules::error_document() );

		$apache = AOUWAL_Server_Rules::apache();
		$this->assertStringContainsString( 'DirectoryIndex index.html', $apache );
		$this->assertStringContainsString( 'ErrorDocument 404 /site/404.html', $apache );
		$this->assertStringContainsString( 'RewriteRule ^wp-content/uploads/(.*)$ /site/media/$1', $apache );
		$this->assertStringContainsString( 'AddOutputFilterByType DEFLATE', $apache );

		$nginx = AOUWAL_Server_Rules::nginx();
		$this->assertStringContainsString( 'try_files $uri $uri/ $uri/index.html =404;', $nginx );
		$this->assertStringContainsString( 'error_page 404 /site/404.html;', $nginx );
		$this->assertStringContainsString( 'gzip_static on;', $nginx );
	}

	/**
	 * Legacy rule text converts and stored rules win.
	 *
	 * @return void
	 */
	public function test_legacy_and_effective_text() {
		$legacy = AOUWAL_URL_Rules::legacy_text( "https://example.test/one/\nhttps://example.test/two/", "/private/\ntrack" );
		$this->assertStringContainsString( 'include exact https://example.test/one/', $legacy );
		$this->assertStringContainsString( 'exclude regex /private/', $legacy );
		$this->assertStringContainsString( 'exclude contains track', $legacy );

		update_option( 'aouwal_settings', array( 'url_rules' => '' ) );
		update_option(
			'aouwal_settings',
			array(
				'url_rules'       => 'include exact https://example.test/new/',
				'additional_urls' => 'https://example.test/legacy/',
			)
		);
		$this->assertSame( 'include exact https://example.test/new/', AOUWAL_URL_Rules::effective_text() );
	}

	/**
	 * Sanitize keeps valid rules and drops invalid text and regex.
	 *
	 * @return void
	 */
	public function test_sanitize_text() {
		$input = "# comment\ninclude exact https://example.test/one/\nbad line\nexclude regex /[/\n";

		$out = AOUWAL_URL_Rules::sanitize_text( $input );

		$this->assertStringContainsString( 'include exact https://example.test/one/', $out );
		$this->assertStringNotContainsString( 'bad line', $out );
		$this->assertStringNotContainsString( '/[/', $out );
	}

	/**
	 * Constructor, stats reset and summary text.
	 *
	 * @return void
	 */
	public function test_rules_stats() {
		$rules = new AOUWAL_URL_Rules();
		$rules->reset_stats();

		$summary = AOUWAL_URL_Rules::summary_text(
			array(
				'included' => 2,
				'excluded' => 3,
				'by_rule'  => array( 'exclude:prefix' => 1 ),
			),
			1
		);

		$this->assertStringContainsString( '2 included, 3 excluded, 1 duplicate', $summary );
		$this->assertStringContainsString( 'exclude:prefix (1)', $summary );
	}
}
