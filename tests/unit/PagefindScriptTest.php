<?php
/**
 * Pagefind bootstrap script.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Unit;

use AOUWAL_Pagefind;
use PHPUnit\Framework\TestCase;

/**
 * Covers the shared Pagefind bootstrap.
 */
class PagefindScriptTest extends TestCase {

	/**
	 * The bootstrap targets the widget, waits for the library and starts on
	 * DOMContentLoaded when the document is still loading.
	 *
	 * @return void
	 */
	public function test_init_script_contract() {
		$script = AOUWAL_Pagefind::init_script();

		$this->assertIsString( $script );
		$this->assertStringContainsString( 'window.PagefindUI', $script );
		$this->assertStringContainsString( '[data-aouwal-pagefind]', $script );
		$this->assertStringContainsString( 'showSubResults:true', $script );
		$this->assertStringContainsString( 'DOMContentLoaded', $script );
	}

	/**
	 * The script has no line breaks, so it can be injected inline safely.
	 *
	 * @return void
	 */
	public function test_init_script_is_single_line() {
		$this->assertStringNotContainsString( "\n", AOUWAL_Pagefind::init_script() );
	}
}
