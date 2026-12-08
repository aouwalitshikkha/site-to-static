<?php
/**
 * Redirect text validation and rule normalization.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Redirects;

/**
 * Covers the custom textarea, normalization and Apache formatting.
 */
class RedirectsTest extends IntegrationTestCase {

	/**
	 * Invalid lines are reported and valid ones normalized.
	 *
	 * @return void
	 */
	public function test_sanitize_text() {
		$input = implode(
			"\n",
			array(
				'# keep this comment',
				'/old /new 301',
				'/old2 new2',
				'/bad /target 999',
				'/four /target 301 extra',
				'/dup /a 301',
				'/dup /b 301',
				'https://other.test/away /target 301',
				'/same /same 301',
				'',
			)
		);

		$errors = array();
		$out    = AOUWAL_Redirects::sanitize_text( $input, $errors );

		$this->assertStringContainsString( '# keep this comment', $out );
		$this->assertStringContainsString( '/old /new 301', $out );
		$this->assertStringContainsString( '/old2 /new2 301', $out );
		$this->assertStringNotContainsString( '/bad', $out );
		$this->assertStringNotContainsString( '/four', $out );
		$this->assertStringNotContainsString( 'other.test', $out );
		$this->assertStringNotContainsString( '/same', $out );

		$this->assertCount( 5, $errors );
		$this->assertStringContainsString( 'status must be', $errors[0] );
		$this->assertStringContainsString( 'use "source destination [status]"', $errors[1] );
		$this->assertStringContainsString( 'duplicate source /dup', $errors[2] );
		$this->assertStringContainsString( 'source must be a path on this site', $errors[3] );
		$this->assertStringContainsString( 'source must be a path on this site', $errors[4] );
	}

	/**
	 * Call a protected static method.
	 *
	 * @param string $method Method.
	 * @param array  $args   Args.
	 * @return mixed
	 */
	protected function static_call( $method, array $args ) {
		$reflection = new \ReflectionMethod( 'AOUWAL_Redirects', $method );
		$reflection->setAccessible( true );
		return $reflection->invokeArgs( null, $args );
	}

	/**
	 * Manual rules normalize paths, absolute URLs and relative targets.
	 *
	 * @return void
	 */
	public function test_normalize_manual() {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );

		$this->assertSame(
			array(
				'source' => '/old',
				'target' => '/new',
				'code'   => 301,
			),
			$this->static_call( 'normalize_manual', array( '/old', '/new', 301 ) )
		);

		$this->assertSame(
			'/abs',
			$this->static_call( 'normalize_manual', array( 'https://' . $host . '/abs', 'dest', 302 ) )['source']
		);

		$this->assertNull( $this->static_call( 'normalize_manual', array( 'https://other.test/abs', '/dest', 301 ) ) );
		$this->assertNull( $this->static_call( 'normalize_manual', array( '/same', '/same', 301 ) ) );
		$this->assertNull( $this->static_call( 'normalize_manual', array( '/old?x=1', '/new', 301 ) ) );
		$this->assertNull( $this->static_call( 'normalize_manual', array( '/old', '/new', 200 ) ) );
	}

	/**
	 * Apache rules escape the source and keep the target and code.
	 *
	 * @return void
	 */
	public function test_apache_rule() {
		$rule = array(
			'source' => '/old',
			'target' => '/new',
			'code'   => 301,
		);

		$this->assertSame(
			'RewriteRule ^old/?$ /new [R=301,L]',
			$this->static_call( 'apache_rule', array( $rule ) )
		);

		$rule['source'] = '/a.b+c';
		$rule['code']   = 308;
		$this->assertSame(
			'RewriteRule ^a\.b\+c/?$ /new [R=308,L]',
			$this->static_call( 'apache_rule', array( $rule ) )
		);
	}
}
