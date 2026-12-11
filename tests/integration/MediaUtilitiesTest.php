<?php
/**
 * External assets, image optimizer and discovery counters.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Brand;
use AOUWAL_External_Assets;
use AOUWAL_Image_Optimizer;
use AOUWAL_URL_Discovery;
use AOUWAL_Writer;

/**
 * Exposes the protected asset processor helpers.
 */
class AssetProcessorProbe extends \AOUWAL_Asset_Processor {

	/**
	 * Call a protected method.
	 *
	 * @param string $method Method name.
	 * @param array  $args   Arguments.
	 * @return mixed
	 */
	public function probe( $method, array $args = array() ) {
		return $this->$method( ...$args );
	}
}

/**
 * Exposes the protected image optimizer helpers.
 */
class ImageOptimizerProbe extends \AOUWAL_Image_Optimizer {

	/**
	 * Call a protected static method.
	 *
	 * @param string $method Method name.
	 * @param mixed  ...$args Arguments.
	 * @return mixed
	 */
	public static function probe( $method, ...$args ) {
		return self::$method( ...$args );
	}
}

/**
 * Covers the group 3 utilities that have no full-flow test yet.
 */
class MediaUtilitiesTest extends IntegrationTestCase {

	/**
	 * Temporary files.
	 *
	 * @var string[]
	 */
	protected $files = array();

	/**
	 * Reset the image stats and remove temporary files.
	 *
	 * @return void
	 */
	public function tear_down() {
		AOUWAL_Image_Optimizer::reset_stats();
		foreach ( $this->files as $file ) {
			if ( is_file( $file ) ) {
				unlink( $file );
			}
		}
		$this->files = array();
		parent::tear_down();
	}

	/**
	 * Create a temporary file.
	 *
	 * @param string $name File name.
	 * @param string $body Contents.
	 * @return string
	 */
	protected function file( $name, $body ) {
		$path = trailingslashit( get_temp_dir() ) . wp_generate_password( 8, false ) . '-' . $name;
		file_put_contents( $path, $body );
		$this->files[] = $path;
		return $path;
	}

	/**
	 * External asset defaults and the enabled flag.
	 *
	 * @return void
	 */
	public function test_external_assets() {
		$hosts = AOUWAL_External_Assets::default_hosts();
		$this->assertContains( 'fonts.googleapis.com', $hosts );
		$this->assertContains( 'fonts.gstatic.com', $hosts );
		$this->assertContains( 'cdn.jsdelivr.net', $hosts );
		$this->assertContains( 'cdnjs.cloudflare.com', $hosts );
		$this->assertContains( 'secure.gravatar.com', $hosts );

		$this->assertStringContainsString( "fonts.googleapis.com\n", AOUWAL_External_Assets::defaults_text() );

		$this->assertFalse( AOUWAL_External_Assets::enabled() );
		update_option( 'aouwal_settings', array( 'mirror_external_assets' => 1 ) );
		$this->assertTrue( AOUWAL_External_Assets::enabled() );
	}

	/**
	 * Discovery rule counters and the allowed-URL check.
	 *
	 * @return void
	 */
	public function test_discovery_stats() {
		$this->set_permalink_structure( '/%postname%/' );
		update_option(
			'aouwal_settings',
			array(
				'post_types'          => array( 'post' ),
				'include_taxonomies'  => 0,
				'include_authors'     => 0,
				'include_dates'       => 0,
				'include_feeds'       => 0,
				'include_attachments' => 0,
				'exclude_urls'        => "/private/\n",
			)
		);

		self::factory()->post->create(
			array(
				'post_title'  => 'Public',
				'post_name'   => 'public',
				'post_status' => 'publish',
			)
		);
		self::factory()->post->create(
			array(
				'post_title'  => 'Private',
				'post_name'   => 'private',
				'post_status' => 'publish',
			)
		);

		$discovery = new AOUWAL_URL_Discovery();
		$urls      = $discovery->discover();

		$stats = $discovery->stats();
		$this->assertArrayHasKey( 'excluded', $stats );
		$this->assertGreaterThan( 0, $stats['evaluated'] );
		$this->assertGreaterThan( 0, $stats['excluded'] );
		$this->assertNotEmpty( $stats['by_rule'] );
		$this->assertStringContainsString( 'exclude', (string) array_key_first( $stats['by_rule'] ) );

		$this->assertNotContains( home_url( '/private/' ), $urls );
		$this->assertContains( home_url( '/public/' ), $urls );

		$this->assertTrue( $discovery->is_allowed( home_url( '/public/' ) ) );
		$this->assertFalse( $discovery->is_allowed( home_url( '/private/' ) ) );
		$this->assertFalse( $discovery->is_allowed( 'https://external.test/page/' ) );
		$this->assertFalse( $discovery->is_allowed( '' ) );
	}

	/**
	 * Stats reset, mode helpers and the WebP capability probe.
	 *
	 * @return void
	 */
	public function test_image_stats() {
		AOUWAL_Image_Optimizer::reset_stats();

		$this->assertSame(
			array(
				'converted' => 0,
				'skipped'   => 0,
				'bytes_in'  => 0,
				'bytes_out' => 0,
				'reasons'   => array(),
				'budget'    => false,
			),
			AOUWAL_Image_Optimizer::stats()
		);

		$this->assertSame(
			function_exists( 'wp_image_editor_supports' ) && wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ),
			AOUWAL_Image_Optimizer::webp_supported()
		);
	}

	/**
	 * converted(), skip() and delete_file() update the counters.
	 *
	 * @return void
	 */
	public function test_image_counters() {
		AOUWAL_Image_Optimizer::reset_stats();

		$result = ImageOptimizerProbe::probe( 'converted', array( 'converted' => false ), 1000, 400 );
		$this->assertTrue( $result['converted'] );
		$this->assertSame( 400, $result['bytes_out'] );

		$skipped = ImageOptimizerProbe::probe( 'skip', array( 'converted' => false ), 'format' );
		$this->assertSame( 'format', $skipped['reason'] );
		ImageOptimizerProbe::probe( 'skip', array( 'converted' => false ), 'format' );

		$stats = AOUWAL_Image_Optimizer::stats();
		$this->assertSame( 1, $stats['converted'] );
		$this->assertSame( 2, $stats['skipped'] );
		$this->assertSame( 1000, $stats['bytes_in'] );
		$this->assertSame( 400, $stats['bytes_out'] );
		$this->assertSame( array( 'format' => 2 ), $stats['reasons'] );

		$file = $this->file( 'delete.txt', 'x' );
		ImageOptimizerProbe::probe( 'delete_file', $file );
		$this->assertFileDoesNotExist( $file );

		// A missing file is ignored.
		ImageOptimizerProbe::probe( 'delete_file', $file );
		$this->assertFileDoesNotExist( $file );
	}

	/**
	 * over_budget() flips once the deadline has passed and reloads after
	 * reset_stats().
	 *
	 * @return void
	 */
	public function test_over_budget() {
		AOUWAL_Image_Optimizer::reset_stats();
		$this->assertFalse( ImageOptimizerProbe::probe( 'over_budget' ) );

		$deadline = new \ReflectionProperty( AOUWAL_Image_Optimizer::class, 'deadline' );
		$deadline->setAccessible( true );
		$deadline->setValue( null, time() - 1 );

		$this->assertTrue( ImageOptimizerProbe::probe( 'over_budget' ) );
		$this->assertTrue( AOUWAL_Image_Optimizer::stats()['budget'] );

		AOUWAL_Image_Optimizer::reset_stats();
		$this->assertFalse( AOUWAL_Image_Optimizer::stats()['budget'] );
	}

	/**
	 * compress() keeps a smaller re-encode and rejects a larger one.
	 *
	 * @return void
	 */
	public function test_compress() {
		AOUWAL_Image_Optimizer::reset_stats();

		$path = $this->file( 'photo.jpg', str_repeat( 'a', 500 ) );

		$smaller = new class() {
			/**
			 * Mime type.
			 *
			 * @var string
			 */
			public $mime_type = 'image/jpeg';

			/**
			 * Write a smaller file.
			 *
			 * @param string $path Target.
			 * @param string $mime Mime type.
			 * @return array
			 */
			public function save( $path, $mime ) {
				unset( $mime );
				file_put_contents( $path, str_repeat( 'b', 50 ) );
				return array( 'path' => $path );
			}
		};

		$result = ImageOptimizerProbe::probe( 'compress', $smaller, $path, 500, array( 'converted' => false ) );
		$this->assertTrue( $result['converted'] );
		$this->assertSame( 50, $result['bytes_out'] );
		$this->assertSame( 50, filesize( $path ) );
		$this->assertSame( 1, AOUWAL_Image_Optimizer::stats()['converted'] );

		$larger = new class() {
			/**
			 * Mime type.
			 *
			 * @var string
			 */
			public $mime_type = 'image/jpeg';

			/**
			 * Write a bigger file.
			 *
			 * @param string $path Target.
			 * @param string $mime Mime type.
			 * @return array
			 */
			public function save( $path, $mime ) {
				unset( $mime );
				file_put_contents( $path, str_repeat( 'c', 900 ) );
				return array( 'path' => $path );
			}
		};

		$result = ImageOptimizerProbe::probe( 'compress', $larger, $path, 50, array( 'converted' => false ) );
		$this->assertFalse( $result['converted'] );
		$this->assertSame( 'larger', $result['reason'] );
		$this->assertSame( 50, filesize( $path ), 'The original file is untouched.' );
	}

	/**
	 * to_webp() writes the sibling and skips an up-to-date one.
	 *
	 * @return void
	 */
	public function test_to_webp() {
		AOUWAL_Image_Optimizer::reset_stats();

		$path = $this->file( 'photo.png', str_repeat( 'a', 400 ) );
		$webp = preg_replace( '/\.png$/', '.webp', $path );
		$this->files[] = $webp;

		$editor = new class() {
			/**
			 * Write a smaller WebP file.
			 *
			 * @param string $path Target.
			 * @param string $mime Mime type.
			 * @return array
			 */
			public function save( $path, $mime ) {
				file_put_contents( $path, 'WEBP' . $mime );
				return array( 'path' => $path );
			}
		};

		$result = ImageOptimizerProbe::probe( 'to_webp', $editor, $path, 400, array( 'converted' => false ) );
		$this->assertTrue( $result['converted'] );
		$this->assertSame( $webp, $result['webp'] );
		$this->assertFileExists( $webp );

		// An existing, newer sibling is skipped.
		touch( $webp, time() + 10 );
		$result = ImageOptimizerProbe::probe( 'to_webp', $editor, $path, 400, array( 'converted' => false ) );
		$this->assertFalse( $result['converted'] );
		$this->assertSame( 'exists', $result['reason'] );
	}

	/**
	 * Build an asset processor whose crawler accepts every URL.
	 *
	 * @return AssetProcessorProbe
	 */
	protected function asset_processor() {
		$crawler = new class() extends \AOUWAL_Crawler {
			/**
			 * Accept any URL for the manifest test.
			 *
			 * @param string $url URL.
			 * @return bool
			 */
			public function is_url_allowed_for_fetch( $url ) {
				unset( $url );
				return true;
			}
		};

		$dir = $this->file( 'root.txt', 'x' );

		return new AssetProcessorProbe( new AOUWAL_Writer( dirname( $dir ) ), $crawler );
	}

	/**
	 * is_manifest() only accepts JSON with manifest keys.
	 *
	 * @return void
	 */
	public function test_is_manifest() {
		$processor = $this->asset_processor();

		$this->assertTrue( $processor->probe( 'is_manifest', array( 'json', '{"icons":[]}' ) ) );
		$this->assertTrue( $processor->probe( 'is_manifest', array( 'webmanifest', '{"start_url":"/"}' ) ) );
		$this->assertFalse( $processor->probe( 'is_manifest', array( 'json', '{"name":"Not a manifest"}' ) ) );
		$this->assertFalse( $processor->probe( 'is_manifest', array( 'xml', '{"icons":[]}' ) ) );
		$this->assertFalse( $processor->probe( 'is_manifest', array( 'json', 'not json' ) ) );
	}

	/**
	 * process_manifest() rewrites icon and start_url entries and collects the
	 * icons as assets.
	 *
	 * @return void
	 */
	public function test_process_manifest() {
		$processor = $this->asset_processor();
		$base      = home_url( '/' );
		$manifest  = (string) wp_json_encode(
			array(
				'name'      => 'App',
				'start_url' => '/app/',
				'icons'     => array(
					array(
						'src'   => '/icons/192.png',
						'sizes' => '192x192',
					),
					array(
						'src'   => 'data:image/png;base64,AAA',
					),
				),
			)
		);

		$result = $processor->probe( 'process_manifest', array( $manifest, $base, 'manifest.webmanifest' ) );

		$this->assertArrayHasKey( 'manifest', $result );
		$this->assertArrayHasKey( 'assets', $result );
		$this->assertContains( home_url( '/icons/192.png' ), $result['assets'] );

		$data = json_decode( $result['manifest'], true );
		$this->assertIsArray( $data );
		$this->assertSame( 'icons/192.png', $data['icons'][0]['src'] );
		$this->assertSame( 'data:image/png;base64,AAA', $data['icons'][1]['src'], 'Data URIs are kept.' );
		$this->assertSame( '/app/', $data['start_url'], 'start_url is left as written; only icons are rewritten.' );

		// Invalid JSON is returned untouched.
		$raw    = $processor->probe( 'process_manifest', array( 'not json', $base, 'manifest.webmanifest' ) );
		$this->assertSame( 'not json', $raw['manifest'] );
		$this->assertSame( array(), $raw['assets'] );
	}

	/**
	 * prepend_css_credit() keeps @charset first and adds the credit once.
	 *
	 * @return void
	 */
	public function test_css_credit() {
		update_option( 'aouwal_settings', array( 'show_credit' => 1 ) );
		$processor = $this->asset_processor();

		$css = $processor->probe( 'prepend_css_credit', array( 'body{color:red}' ) );
		$this->assertStringStartsWith( '/* ', $css );
		$this->assertStringContainsString( 'body{color:red}', $css );
		$this->assertStringContainsString( AOUWAL_Brand::REPO, $css );

		$with_charset = $processor->probe( 'prepend_css_credit', array( '@charset "UTF-8";body{}' ) );
		$this->assertStringStartsWith( '@charset "UTF-8";' . "\n" . '/* ', $with_charset );

		$bom = $processor->probe( 'prepend_css_credit', array( "\xEF\xBB\xBF@charset \"UTF-8\";a{}" ) );
		$this->assertStringStartsWith( '@charset "UTF-8";' . "\n" . '/* ', $bom );
	}
}
