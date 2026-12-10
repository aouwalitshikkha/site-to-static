<?php
/**
 * Pagefind detection, bundle handling and HTML rewriting.
 *
 * @package Aouwal_Static_Export
 */

namespace Aouwal\Tests\Integration;

use AOUWAL_Pagefind;

/**
 * Exposes the protected Pagefind helpers for direct assertions.
 */
class PagefindProbe extends \AOUWAL_Pagefind {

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
 * Covers everything that does not require the Pagefind binary.
 */
class PagefindTest extends IntegrationTestCase {

	/**
	 * Temporary export folders.
	 *
	 * @var string[]
	 */
	protected $sites = array();

	/**
	 * Remove the temporary folders.
	 *
	 * @return void
	 */
	public function tear_down() {
		foreach ( $this->sites as $dir ) {
			$this->rm_tree( $dir );
		}
		$this->sites = array();
		parent::tear_down();
	}

	/**
	 * Create an export folder with the given relative files.
	 *
	 * @param array $files Relative path => contents.
	 * @return string
	 */
	protected function site( array $files ) {
		$dir = trailingslashit( get_temp_dir() ) . 'aouwal-pf-' . wp_generate_password( 8, false );
		wp_mkdir_p( $dir );
		$this->sites[] = $dir;

		foreach ( $files as $relative => $contents ) {
			$path = $dir . '/' . $relative;
			wp_mkdir_p( dirname( $path ) );
			file_put_contents( $path, $contents );
		}

		return $dir;
	}

	/**
	 * Settings accessors and their clamps.
	 *
	 * @return void
	 */
	public function test_settings() {
		update_option( 'aouwal_settings', array( 'search_engine' => 'builtin' ) );
		$this->assertFalse( AOUWAL_Pagefind::enabled() );
		$this->assertSame( 'pagefind', AOUWAL_Pagefind::binary() );
		$this->assertSame( 120, AOUWAL_Pagefind::time_limit() );

		update_option( 'aouwal_settings', array( 'search_engine' => 'pagefind' ) );
		$this->assertTrue( AOUWAL_Pagefind::enabled() );

		update_option( 'aouwal_settings', array( 'search_engine' => 'pagefind', 'pagefind_binary' => '   ' ) );
		$this->assertSame( 'pagefind', AOUWAL_Pagefind::binary() );

		update_option( 'aouwal_settings', array( 'search_engine' => 'pagefind', 'pagefind_binary' => '/opt/pagefind' ) );
		$this->assertSame( '/opt/pagefind', AOUWAL_Pagefind::binary() );

		update_option( 'aouwal_settings', array( 'search_engine' => 'pagefind', 'pagefind_max_seconds' => 1 ) );
		$this->assertSame( AOUWAL_Pagefind::MIN_SECONDS, AOUWAL_Pagefind::time_limit() );

		update_option( 'aouwal_settings', array( 'search_engine' => 'pagefind', 'pagefind_max_seconds' => 9999 ) );
		$this->assertSame( AOUWAL_Pagefind::MAX_SECONDS, AOUWAL_Pagefind::time_limit() );
	}

	/**
	 * Path detection, command building and PATH lookup.
	 *
	 * @return void
	 */
	public function test_paths() {
		$this->assertTrue( PagefindProbe::probe( 'is_absolute', '/usr/local/bin/pagefind' ) );
		$this->assertTrue( PagefindProbe::probe( 'is_absolute', '\\tools\\pagefind.exe' ) );
		$this->assertTrue( PagefindProbe::probe( 'is_absolute', 'C:\\tools\\pagefind.exe' ) );
		$this->assertTrue( PagefindProbe::probe( 'is_absolute', 'd:/tools/pagefind' ) );
		$this->assertFalse( PagefindProbe::probe( 'is_absolute', 'pagefind' ) );
		$this->assertFalse( PagefindProbe::probe( 'is_absolute', '' ) );

		$command = PagefindProbe::probe( 'command', '/tmp/site' );
		$this->assertStringContainsString( '--site', $command );
		$this->assertStringContainsString( '--output-subdir pagefind', $command );
		$this->assertStringContainsString( '--glob', $command );
		$this->assertStringContainsString( '**/*.html', $command );
		$this->assertStringContainsString( '--quiet', $command );

		$this->assertTrue( PagefindProbe::probe( 'process_available' ) );
		$this->assertSame( '', PagefindProbe::probe( 'locate', 'aouwal-no-such-binary-a1b2c3' ) );
	}

	/**
	 * available() needs a real executable.
	 *
	 * @return void
	 */
	public function test_available() {
		update_option( 'aouwal_settings', array( 'pagefind_binary' => '/no/such/pagefind-binary' ) );
		$this->assertFalse( AOUWAL_Pagefind::available() );

		update_option( 'aouwal_settings', array( 'pagefind_binary' => 'aouwal-no-such-binary-a1b2c3' ) );
		$this->assertFalse( AOUWAL_Pagefind::available() );

		$dir    = $this->site( array( 'tool.exe' => 'MZ' ) );
		$target = $dir . '/tool.exe';
		if ( '\\' === DIRECTORY_SEPARATOR ) {
			update_option( 'aouwal_settings', array( 'pagefind_binary' => $target ) );
			$this->assertTrue( AOUWAL_Pagefind::available() );
		} else {
			chmod( $target, 0755 );
			update_option( 'aouwal_settings', array( 'pagefind_binary' => $target ) );
			$this->assertTrue( AOUWAL_Pagefind::available() );
		}
	}

	/**
	 * A missing binary fails the build with an install hint.
	 *
	 * @return void
	 */
	public function test_build_without_binary() {
		$site = $this->site( array( 'index.html' => '<html><body>hi</body></html>' ) );
		update_option( 'aouwal_settings', array( 'pagefind_binary' => '/no/such/pagefind-binary' ) );

		$result = AOUWAL_Pagefind::build( $site );

		$this->assertFalse( $result['ok'] );
		$this->assertStringContainsString( 'was not found', $result['message'] );
		$this->assertSame( 0, $result['files'] );
		$this->assertFalse( $result['timed_out'] );
	}

	/**
	 * Build fails when the export folder is missing.
	 *
	 * @return void
	 */
	public function test_build_without_pages() {
		$site = $this->site( array( 'style.css' => 'body{}' ) );
		$bin  = $site . '/tool.exe';
		file_put_contents( $bin, 'MZ' );
		if ( '\\' !== DIRECTORY_SEPARATOR ) {
			chmod( $bin, 0755 );
		}

		update_option( 'aouwal_settings', array( 'pagefind_binary' => $bin ) );
		$result = AOUWAL_Pagefind::build( $site );

		$this->assertFalse( $result['ok'] );
		$this->assertStringContainsString( 'no HTML pages to index', $result['message'] );
	}

	/**
	 * HTML discovery skips the bundle and counts files.
	 *
	 * @return void
	 */
	public function test_html_files() {
		$site = $this->site(
			array(
				'index.html'          => '<html></html>',
				'blog/index.html'     => '<html></html>',
				'style.css'           => 'body{}',
				'pagefind/index.html' => '<html></html>',
				'deep/a/b.html'       => '<html></html>',
			)
		);

		$files = PagefindProbe::probe( 'html_files', $site );
		sort( $files );

		$this->assertSame( array( 'blog/index.html', 'deep/a/b.html', 'index.html' ), $files );
		$this->assertSame( 5, PagefindProbe::probe( 'count_files', $site ) );
		$this->assertSame( 0, PagefindProbe::probe( 'count_files', $site . '/nope' ) );

		PagefindProbe::probe( 'delete_dir', $site . '/blog' );
		$this->assertDirectoryDoesNotExist( $site . '/blog' );
	}

	/**
	 * copy_html copies only HTML into the temporary site.
	 *
	 * @return void
	 */
	public function test_copy_html() {
		$site = $this->site(
			array(
				'index.html'     => '<html>one</html>',
				'post/index.html' => '<html>two</html>',
				'style.css'      => 'body{}',
			)
		);
		$dest = $site . '/copy';
		wp_mkdir_p( $dest );

		$this->assertSame( 2, PagefindProbe::probe( 'copy_html', $site, $dest ) );
		$this->assertFileExists( $dest . '/index.html' );
		$this->assertFileExists( $dest . '/post/index.html' );
		$this->assertFileDoesNotExist( $dest . '/style.css' );
	}

	/**
	 * replace_bundle swaps the live folder and keeps a failure safe.
	 *
	 * @return void
	 */
	public function test_replace_bundle() {
		$site = $this->site( array( 'pagefind/old.txt' => 'old', 'new/keep.txt' => 'new' ) );
		$live = $site . '/pagefind';
		$new  = $site . '/new';

		$this->assertTrue( PagefindProbe::probe( 'replace_bundle', $new, $live ) );
		$this->assertFileExists( $live . '/keep.txt' );
		$this->assertFileDoesNotExist( $live . '/old.txt' );
		$this->assertDirectoryDoesNotExist( $new );

		$this->assertFalse( PagefindProbe::probe( 'replace_bundle', $site . '/missing', $live ) );

		// A first-time bundle needs no backup.
		$fresh = $site . '/fresh';
		wp_mkdir_p( $fresh );
		file_put_contents( $fresh . '/index.js', 'x' );
		$this->assertTrue( PagefindProbe::probe( 'replace_bundle', $fresh, $site . '/pagefind2' ) );
		$this->assertFileExists( $site . '/pagefind2/index.js' );
	}

	/**
	 * strip_references removes the injected markup from exported pages.
	 *
	 * @return void
	 */
	public function test_strip_references() {
		$page = '<html><head><link rel="stylesheet" href="pagefind/pagefind-ui.css" data-aouwal-pagefind-assets="">'
			. '<script src="pagefind/pagefind-ui.js" data-aouwal-pagefind-assets=""></script>'
			. '<script data-aouwal-pagefind-assets="">init()</script></head>'
			. '<body><div data-aouwal-pagefind class="search"></div><p>Keep me</p></body></html>';

		$site = $this->site(
			array(
				'index.html'      => $page,
				'blog/index.html' => '<html><body>plain</body></html>',
			)
		);

		$this->assertSame( 1, AOUWAL_Pagefind::strip_references( $site ) );
		$clean = (string) file_get_contents( $site . '/index.html' );
		$this->assertStringNotContainsString( 'data-aouwal-pagefind', $clean );
		$this->assertStringContainsString( 'Keep me', $clean );

		$this->assertSame( 0, AOUWAL_Pagefind::strip_references( $site ) );
		$this->assertSame( 0, AOUWAL_Pagefind::strip_references( $site . '/nope' ) );
	}

	/**
	 * inject adds the widget once and follows the folder depth.
	 *
	 * @return void
	 */
	public function test_inject() {
		$site = $this->site(
			array(
				'pagefind/pagefind-ui.js' => 'ui',
				'index.html'              => '<html><head><title>Home</title></head><body>home</body></html>',
				'blog/index.html'         => '<html><head></head><body>post</body></html>',
			)
		);

		$this->assertSame( 2, AOUWAL_Pagefind::inject( $site ) );

		$home = (string) file_get_contents( $site . '/index.html' );
		$this->assertStringContainsString( 'href="pagefind/pagefind-ui.css"', $home );
		$this->assertStringContainsString( 'data-aouwal-pagefind', $home );
		$this->assertStringContainsString( AOUWAL_Pagefind::init_script(), $home );

		$post = (string) file_get_contents( $site . '/blog/index.html' );
		$this->assertStringContainsString( 'href="../pagefind/pagefind-ui.css"', $post );

		// Idempotent: a second run leaves the pages alone.
		$this->assertSame( 0, AOUWAL_Pagefind::inject( $site ) );

		// No bundle, no injection.
		$bare = $this->site( array( 'index.html' => '<html><head></head></html>' ) );
		$this->assertSame( 0, AOUWAL_Pagefind::inject( $bare ) );
		$this->assertSame( 0, AOUWAL_Pagefind::inject( $bare . '/nope' ) );
	}
}
