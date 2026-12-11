/**
 * Admin UI shell: toasts, flash messages, dirty state, accordions and
 * conditional settings panels.
 */

const fs = require( 'fs' );
const path = require( 'path' );
const $ = require( 'jquery' );

const source = fs.readFileSync(
	path.join( __dirname, '..', '..', 'admin', 'assets', 'ui.js' ),
	'utf8'
);

/**
 * Load the script with a fresh DOM and configuration.
 *
 * @param {string} html Body markup.
 * @return {void}
 */
function load( html = '' ) {
	document.body.innerHTML = html;
	window.AOUWAL_UI = {
		dismiss: 'Dismiss',
		unsaved: 'Unsaved changes',
		searchSettings: 'Search settings…',
		expandAll: 'Expand all',
		collapseAll: 'Collapse all',
	};

	const factory = new Function( 'jQuery', 'window', 'document', source );
	factory( $, window, document );
}

/**
 * Wait for jQuery ready handlers.
 *
 * @return {Promise<void>} Resolves after the current task queue.
 */
function ready() {
	return new Promise( ( resolve ) => setTimeout( resolve, 30 ) );
}

/**
 * Wait for a real timer.
 *
 * @param {number} ms Milliseconds.
 * @return {Promise<void>} Resolves after the delay.
 */
function wait( ms ) {
	return new Promise( ( resolve ) => setTimeout( resolve, ms ) );
}

describe( 'ui.js', () => {
	afterEach( () => {
		$( document ).off();
		$( window ).off();
		document.body.innerHTML = '';
		window.sessionStorage.clear();
		delete window.AOUWAL_UI;
	} );

	it( 'renders a toast in a container it creates and closes on demand', async () => {
		load();
		await ready();

		window.AOUWAL_UI.toast( 'Settings saved', 'success' );

		const box = document.getElementById( 'aouwal-toasts' );
		expect( box ).not.toBeNull();
		const toast = box.querySelector( '.aouwal-toast' );
		expect( toast.className ).toContain( 'is-success' );
		expect( toast.querySelector( '.aouwal-toast-message' ).textContent ).toBe( 'Settings saved' );
		expect( toast.querySelector( '.aouwal-toast-close' ).getAttribute( 'aria-label' ) ).toBe( 'Dismiss' );

		toast.querySelector( '.aouwal-toast-close' ).click();
		expect( box.querySelectorAll( '.aouwal-toast' ).length ).toBe( 0 );
	} );

	it( 'ignores an empty toast message', async () => {
		load();
		await ready();

		window.AOUWAL_UI.toast( '', 'success' );

		expect( document.querySelectorAll( '.aouwal-toast' ).length ).toBe( 0 );
	} );

	it( 'removes a toast after its timeout', async () => {
		load();
		await ready();

		window.AOUWAL_UI.toast( 'Temporary', 'info', 10 );
		expect( document.querySelectorAll( '.aouwal-toast' ).length ).toBe( 1 );

		await wait( 260 );
		expect( document.querySelectorAll( '.aouwal-toast' ).length ).toBe( 0 );
	} );

	it( 'stores a flash message and shows it after the next load', async () => {
		load();
		await ready();

		window.AOUWAL_UI.flash( 'Export deleted', 'success' );
		expect( JSON.parse( window.sessionStorage.getItem( 'aouwalUiFlash' ) ) ).toEqual( {
			message: 'Export deleted',
			type: 'success',
		} );

		load();
		await ready();

		expect( document.querySelector( '.aouwal-toast-message' ).textContent ).toBe( 'Export deleted' );
		expect( window.sessionStorage.getItem( 'aouwalUiFlash' ) ).toBeNull();
	} );

	it( 'turns the inline flash element into a toast and removes it', async () => {
		load( '<span id="aouwal-flash" data-message="Saved" data-type="success" hidden></span>' );
		await ready();

		expect( document.querySelector( '.aouwal-toast-message' ).textContent ).toBe( 'Saved' );
		expect( document.getElementById( 'aouwal-flash' ) ).toBeNull();
	} );

	it( 'restores the saved export log', async () => {
		window.sessionStorage.setItem( 'aouwalExportLog', JSON.stringify( [ 'line one', 'line two' ] ) );

		load( '<div id="aouwal-log"></div>' );
		await ready();

		const lines = document.querySelectorAll( '#aouwal-log div' );
		expect( Array.from( lines ).map( ( line ) => line.textContent ) ).toEqual( [ 'line one', 'line two' ] );
	} );

	it( 'tracks unsaved settings and warns before leaving', async () => {
		load(
			'<form class="aouwal-settings">' +
				'<h2>General</h2><table class="form-table"><tr><td><input id="field" /></td></tr></table>' +
				'<div class="submit"></div></form>'
		);
		await ready();

		const status = document.querySelector( '.aouwal-dirty-status' );
		expect( status ).not.toBeNull();
		expect( status.style.display ).toBe( 'none' );

		$( '#field' ).val( 'x' ).trigger( 'change' );
		expect( status.style.display ).not.toBe( 'none' );

		const leaving = $.Event( 'beforeunload' );
		$( window ).trigger( leaving );
		expect( leaving.result ).toBe( '' );

		$( 'form.aouwal-settings' ).triggerHandler( 'submit' );
		expect( status.style.display ).toBe( 'none' );

		const clean = $.Event( 'beforeunload' );
		$( window ).trigger( clean );
		expect( clean.result ).toBeUndefined();
	} );

	it( 'builds collapsible sections with expand, collapse and search', async () => {
		load(
			'<form class="aouwal-settings">' +
				'<h2>First section</h2><table class="form-table"><tr><td>alpha</td></tr></table>' +
				'<h2>Second section</h2><table class="form-table"><tr><td>beta</td></tr></table>' +
				'<div class="submit"></div></form>'
		);
		await ready();

		const details = document.querySelectorAll( 'details.aouwal-accordion' );
		expect( details.length ).toBe( 2 );
		expect( details[ 0 ].hasAttribute( 'open' ) ).toBe( true );
		expect( details[ 1 ].hasAttribute( 'open' ) ).toBe( false );
		expect( document.querySelector( '.aouwal-accordion-title' ).textContent ).toBe( 'First section' );

		document.querySelector( '[data-aouwal-expand]' ).click();
		expect( details[ 1 ].hasAttribute( 'open' ) ).toBe( true );

		document.querySelector( '[data-aouwal-collapse]' ).click();
		expect( details[ 0 ].hasAttribute( 'open' ) ).toBe( false );

		const search = document.querySelector( '.aouwal-settings-search' );
		search.value = 'beta';
		$( search ).trigger( 'input' );

		expect( details[ 0 ].style.display ).toBe( 'none' );
		expect( details[ 1 ].style.display ).not.toBe( 'none' );
		expect( details[ 1 ].hasAttribute( 'open' ) ).toBe( true );
	} );

	it( 'shows only the fields for the selected comments provider', () => {
		load(
			'<select data-aouwal-comments-provider>' +
				'<option value="none">None</option><option value="disqus">Disqus</option></select>' +
				'<div class="aouwal-comments-provider" data-provider="none">none fields</div>' +
				'<div class="aouwal-comments-provider" data-provider="disqus">disqus fields</div>'
		);

		const groups = document.querySelectorAll( '.aouwal-comments-provider' );
		expect( groups[ 0 ].hidden ).toBe( false );
		expect( groups[ 1 ].hidden ).toBe( true );

		const select = document.querySelector( '[data-aouwal-comments-provider]' );
		select.value = 'disqus';
		select.dispatchEvent( new window.Event( 'change' ) );

		expect( groups[ 0 ].hidden ).toBe( true );
		expect( groups[ 1 ].hidden ).toBe( false );
	} );

	it( 'shows only the options for the selected search engine', () => {
		load(
			'<div data-aouwal-search-engine>' +
				'<input type="radio" name="engine" value="none" checked />' +
				'<input type="radio" name="engine" value="pagefind" /></div>' +
				'<div data-search-engine="none">none options</div>' +
				'<div data-search-engine="pagefind">pagefind options</div>'
		);

		const blocks = document.querySelectorAll( '[data-search-engine]' );
		expect( blocks[ 0 ].hidden ).toBe( false );
		expect( blocks[ 1 ].hidden ).toBe( true );

		const radio = document.querySelector( 'input[value="pagefind"]' );
		radio.checked = true;
		radio.dispatchEvent( new window.Event( 'change' ) );

		expect( blocks[ 0 ].hidden ).toBe( true );
		expect( blocks[ 1 ].hidden ).toBe( false );
	} );
} );
