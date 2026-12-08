<?php
/**
 * Retry-After parsing.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Unit;

use AOUWAL_Network;
use PHPUnit\Framework\TestCase;

/**
 * Covers delta-seconds and HTTP-date Retry-After values.
 */
class RetryAfterTest extends TestCase {

	/**
	 * Delta-seconds values.
	 *
	 * @return array<string,array{0:string,1:int,2:bool}>
	 */
	public function delta_provider() {
		return array(
			'seconds'        => array( '120', 120, true ),
			'zero'           => array( '0', 0, true ),
			'whitespace'     => array( ' 30 ', 30, true ),
			'negative text'  => array( '-5', 0, false ),
			'empty'          => array( '', 0, false ),
			'garbage'        => array( 'soon', 0, false ),
			'decimal'        => array( '1.5', 0, false ),
			'relative word'  => array( 'next monday', 0, false ),
		);
	}

	/**
	 * Delta-seconds parsing.
	 *
	 * @dataProvider delta_provider
	 *
	 * @param string $value    Header value.
	 * @param int    $seconds  Expected seconds.
	 * @param bool   $is_valid Expected validity.
	 * @return void
	 */
	public function test_delta_seconds( $value, $seconds, $is_valid ) {
		$this->assertSame( $seconds, AOUWAL_Network::retry_after_seconds( $value ) );
		$this->assertSame( $is_valid, AOUWAL_Network::is_retry_after( $value ) );
	}

	/**
	 * A future HTTP-date returns the remaining seconds.
	 *
	 * @return void
	 */
	public function test_future_date() {
		$timestamp = time() + 90;
		$value     = gmdate( 'D, d M Y H:i:s', $timestamp ) . ' GMT';
		$seconds   = AOUWAL_Network::retry_after_seconds( $value );

		$this->assertTrue( AOUWAL_Network::is_retry_after( $value ) );
		$this->assertGreaterThanOrEqual( 88, $seconds );
		$this->assertLessThanOrEqual( 90, $seconds );
	}

	/**
	 * A date in the past is valid but has no wait left.
	 *
	 * @return void
	 */
	public function test_past_date() {
		$value = gmdate( 'D, d M Y H:i:s', time() - 3600 ) . ' GMT';

		$this->assertTrue( AOUWAL_Network::is_retry_after( $value ) );
		$this->assertSame( 0, AOUWAL_Network::retry_after_seconds( $value ) );
	}

	/**
	 * asctime has no comma but carries a four-digit year.
	 *
	 * @return void
	 */
	public function test_asctime_date() {
		$value = gmdate( 'D M j H:i:s Y', time() - 60 );

		$this->assertTrue( AOUWAL_Network::is_retry_after( $value ) );
		$this->assertSame( 0, AOUWAL_Network::retry_after_seconds( $value ) );
	}

	/**
	 * An HTTP-date without a timezone is still parsed by strtotime, matching
	 * the previous behavior. Unparsable dates are refused.
	 *
	 * @return void
	 */
	public function test_unparsable_date() {
		$this->assertFalse( AOUWAL_Network::is_retry_after( 'not a date' ) );
		$this->assertSame( 0, AOUWAL_Network::retry_after_seconds( 'not a date' ) );
	}
}
