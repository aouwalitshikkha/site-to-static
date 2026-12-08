<?php
/**
 * Retry backoff schedule.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Unit;

use AOUWAL_Crawler;
use PHPUnit\Framework\TestCase;

/**
 * Covers the delay before the next attempt.
 */
class RetryBackoffTest extends TestCase {

	/**
	 * The base schedule doubles from 250 ms.
	 *
	 * @return void
	 */
	public function test_backoff_doubles() {
		$result = array(
			'status'  => 500,
			'headers' => array(),
		);

		$this->assertSame( 250, AOUWAL_Crawler::retry_delay_ms( $result, 1 ) );
		$this->assertSame( 500, AOUWAL_Crawler::retry_delay_ms( $result, 2 ) );
		$this->assertSame( 1000, AOUWAL_Crawler::retry_delay_ms( $result, 3 ) );
		$this->assertSame( 2000, AOUWAL_Crawler::retry_delay_ms( $result, 4 ) );
	}

	/**
	 * Retry-After wins on 429 and 503.
	 *
	 * @return void
	 */
	public function test_retry_after_wins() {
		$limited = array(
			'status'  => 429,
			'headers' => array( 'retry-after' => '2' ),
		);
		$service = array(
			'status'  => 503,
			'headers' => array( 'retry-after' => '3' ),
		);

		$this->assertSame( 2000, AOUWAL_Crawler::retry_delay_ms( $limited, 1 ) );
		$this->assertSame( 3000, AOUWAL_Crawler::retry_delay_ms( $service, 1 ) );
	}

	/**
	 * Retry-After is ignored for statuses that do not carry it, and an invalid
	 * value falls back to the base delay.
	 *
	 * @return void
	 */
	public function test_retry_after_is_scoped() {
		$ok = array(
			'status'  => 200,
			'headers' => array( 'retry-after' => '10' ),
		);
		$junk = array(
			'status'  => 429,
			'headers' => array( 'retry-after' => 'soon' ),
		);

		$this->assertSame( 250, AOUWAL_Crawler::retry_delay_ms( $ok, 1 ) );
		$this->assertSame( 250, AOUWAL_Crawler::retry_delay_ms( $junk, 1 ) );

		// The header can arrive as an array from the HTTP API.
		$array = array(
			'status'  => 503,
			'headers' => array( 'retry-after' => array( '4' ) ),
		);
		$this->assertSame( 4000, AOUWAL_Crawler::retry_delay_ms( $array, 1 ) );
	}
}
