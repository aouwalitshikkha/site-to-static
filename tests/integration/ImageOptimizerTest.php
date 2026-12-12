<?php
/**
 * Image optimizer budgets, formats and clamps.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Image_Optimizer;

/**
 * Covers the skip reasons and limits without needing a real encoder.
 */
class ImageOptimizerTest extends IntegrationTestCase {

	/**
	 * Reset the counters between tests.
	 *
	 * @return void
	 */
	public function tear_down() {
		AOUWAL_Image_Optimizer::reset_stats();
		parent::tear_down();
	}

	/**
	 * Create a file of the requested size.
	 *
	 * @param string $name Extension included.
	 * @param int    $size Bytes.
	 * @return string
	 */
	protected function file( $name, $size = 16 ) {
		$dir = get_temp_dir() . 'aouwal-image-' . wp_generate_password( 6, false, false );
		$this->dirs[] = $dir;
		wp_mkdir_p( $dir );
		$path = $dir . '/' . $name;
		file_put_contents( $path, str_repeat( 'a', $size ) );
		return $path;
	}

	/**
	 * The mode and size settings are clamped.
	 *
	 * @return void
	 */
	public function test_clamps() {
		update_option( 'aouwal_settings', array( 'image_quality' => 200, 'image_max_mb' => 0 ) );
		$this->assertSame( 100, AOUWAL_Image_Optimizer::quality() );
		$this->assertSame( MB_IN_BYTES, AOUWAL_Image_Optimizer::max_bytes() );

		update_option( 'aouwal_settings', array( 'image_quality' => 5, 'image_max_mb' => 500 ) );
		$this->assertSame( 30, AOUWAL_Image_Optimizer::quality() );
		$this->assertSame( 100 * MB_IN_BYTES, AOUWAL_Image_Optimizer::max_bytes() );

		update_option( 'aouwal_settings', array( 'image_budget' => 0 ) );
		$this->assertSame( 5, AOUWAL_Image_Optimizer::budget() );
	}

	/**
	 * Mode off leaves the file alone and records nothing.
	 *
	 * @return void
	 */
	public function test_mode_off() {
		update_option( 'aouwal_settings', array( 'image_optimization' => 'off' ) );
		AOUWAL_Image_Optimizer::reset_stats();

		$path   = $this->file( 'a.jpg' );
		$result = AOUWAL_Image_Optimizer::optimize( $path );

		$this->assertFalse( $result['converted'] );
		$this->assertSame( '', $result['reason'] );
		$this->assertSame( 0, AOUWAL_Image_Optimizer::stats()['skipped'] );
	}

	/**
	 * An unsupported format is skipped.
	 *
	 * @return void
	 */
	public function test_format_skip() {
		update_option( 'aouwal_settings', array( 'image_optimization' => 'compress' ) );
		AOUWAL_Image_Optimizer::reset_stats();

		$result = AOUWAL_Image_Optimizer::optimize( $this->file( 'a.gif' ) );

		$this->assertSame( 'format', $result['reason'] );
		$this->assertSame( 1, AOUWAL_Image_Optimizer::stats()['skipped'] );
	}

	/**
	 * A file over the size limit is skipped before an editor is created.
	 *
	 * @return void
	 */
	public function test_size_skip() {
		update_option( 'aouwal_settings', array( 'image_optimization' => 'compress', 'image_max_mb' => 1 ) );
		AOUWAL_Image_Optimizer::reset_stats();

		$result = AOUWAL_Image_Optimizer::optimize( $this->file( 'big.jpg', MB_IN_BYTES + 1 ) );

		$this->assertSame( 'size', $result['reason'] );
		$this->assertSame( MB_IN_BYTES + 1, $result['bytes_in'] );
	}

	/**
	 * An exhausted time budget skips the file and raises the flag.
	 *
	 * @return void
	 */
	public function test_budget_skip() {
		update_option( 'aouwal_settings', array( 'image_optimization' => 'compress' ) );
		AOUWAL_Image_Optimizer::reset_stats();

		$deadline = new \ReflectionProperty( 'AOUWAL_Image_Optimizer', 'deadline' );
		$deadline->setAccessible( true );
		$deadline->setValue( null, time() - 1 );

		$result = AOUWAL_Image_Optimizer::optimize( $this->file( 'small.jpg' ) );
		$stats  = AOUWAL_Image_Optimizer::stats();

		$this->assertSame( 'budget', $result['reason'] );
		$this->assertTrue( $stats['budget'] );
	}

	/**
	 * WebP mode is skipped when the editor cannot write WebP.
	 *
	 * @return void
	 */
	public function test_webp_unsupported_skip() {
		if ( AOUWAL_Image_Optimizer::webp_supported() ) {
			$this->markTestSkipped( 'This host can write WebP.' );
		}

		update_option( 'aouwal_settings', array( 'image_optimization' => 'webp' ) );
		AOUWAL_Image_Optimizer::reset_stats();

		$result = AOUWAL_Image_Optimizer::optimize( $this->file( 'small.jpg' ) );

		$this->assertSame( 'webp-unsupported', $result['reason'] );
	}
}

