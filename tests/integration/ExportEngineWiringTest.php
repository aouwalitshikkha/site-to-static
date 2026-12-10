<?php
/**
 * Export engine wiring and full discovery.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Asset_Processor;
use AOUWAL_Crawler;
use AOUWAL_HTML_Processor;
use AOUWAL_URL_Discovery;
use AOUWAL_Writer;

/**
 * Covers the constructors and the non-chunked discovery entry point.
 */
class ExportEngineWiringTest extends IntegrationTestCase {

	/**
	 * The three processors can be constructed with their dependencies.
	 *
	 * @return void
	 */
	public function test_constructors() {
		$writer = new AOUWAL_Writer( get_temp_dir() );

		$this->assertInstanceOf( AOUWAL_Asset_Processor::class, new AOUWAL_Asset_Processor( $writer, new AOUWAL_Crawler() ) );
		$this->assertInstanceOf( AOUWAL_HTML_Processor::class, new AOUWAL_HTML_Processor( $writer ) );
		$this->assertInstanceOf( AOUWAL_URL_Discovery::class, new AOUWAL_URL_Discovery() );
	}

	/**
	 * discover() returns home plus the selected post types.
	 *
	 * @return void
	 */
	public function test_full_discovery() {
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
			)
		);

		$post = self::factory()->post->create_and_get(
			array(
				'post_title'  => 'Engine post',
				'post_name'   => 'engine-post',
				'post_status' => 'publish',
			)
		);

		$urls = ( new AOUWAL_URL_Discovery() )->discover();

		$this->assertContains( home_url( '/' ), $urls );
		$this->assertContains( get_permalink( $post ), $urls );
		$this->assertSame( $urls, array_values( array_unique( $urls ) ) );
	}
}
