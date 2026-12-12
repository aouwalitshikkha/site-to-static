<?php
/**
 * Outbound address policy.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Unit;

use AOUWAL_Network;
use Brain\Monkey;
use PHPUnit\Framework\TestCase;

/**
 * Covers the SSRF guard's address judgement.
 */
class NetworkIpTest extends TestCase {

	/**
	 * Set up Brain Monkey.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	/**
	 * Tear down Brain Monkey.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Addresses and whether they may be fetched.
	 *
	 * @return array<string,array{0:string,1:bool,2:bool}>
	 */
	public function address_provider() {
		return array(
			'compressed mapped metadata' => array( '::ffff:a9fe:a9fe', true, false ),
			'uppercase mapped metadata'  => array( '::FFFF:A9FE:A9FE', true, false ),
			'dotted mapped metadata'     => array( '::ffff:169.254.169.254', true, false ),
			'metadata IPv4'              => array( '169.254.169.254', true, false ),
			'alibaba metadata'           => array( '100.100.100.200', true, false ),
			'aws IPv6 metadata'          => array( 'fd00:ec2::254', true, false ),
			'link-local IPv6'            => array( 'fe80::1', true, false ),
			'loopback IPv4'              => array( '127.0.0.1', true, true ),
			'loopback IPv6'              => array( '::1', true, true ),
			'mapped loopback'            => array( '::ffff:7f00:1', true, true ),
			'public IPv4'                => array( '8.8.8.8', false, true ),
			'public IPv4 private opt-in' => array( '8.8.8.8', true, true ),
			'private IPv4 default'       => array( '10.0.0.1', false, false ),
			'private IPv4 opt-in'        => array( '10.0.0.1', true, true ),
			'mapped private opt-in'      => array( '::ffff:a00:1', true, true ),
			'mapped private default'     => array( '::ffff:a00:1', false, false ),
			'reserved IPv4'              => array( '0.0.0.0', true, false ),
			'garbage'                    => array( 'not-an-ip', true, false ),
			'empty'                      => array( '', true, false ),
			'bracketed loopback'         => array( '[::1]', true, true ),
		);
	}

	/**
	 * Judge an address.
	 *
	 * @dataProvider address_provider
	 *
	 * @param string $ip            Address.
	 * @param bool   $allow_private Private hosts allowed.
	 * @param bool   $expected      Expected result.
	 * @return void
	 */
	public function test_is_allowed_ip( $ip, $allow_private, $expected ) {
		$this->assertSame( $expected, AOUWAL_Network::is_allowed_ip( $ip, $allow_private ), $ip );
	}
}
