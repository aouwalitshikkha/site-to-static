/**
 * Offline Fuse.js search runtime (assets/search-fuse.js).
 */

const path = require( 'path' );

const index = {
	pages: [
		{ url: '/getting-started/', title: 'Getting started', headings: [ 'Install' ], text: 'Install the plugin', excerpt: 'Install the plugin', language: 'en' },
		{ url: '/deploy/', title: 'Deploy', headings: [ 'GitHub' ], text: 'Publish the export', excerpt: '', language: 'en' },
	],
	truncated: false,
};

/**
 * Minimal in-memory stand-in for the Fuse.js runtime.
 */
class MockFuse {
	/**
	 * @param {Array}  pages   Indexed pages.
	 * @param {Object} options Fuse options.
	 */
	constructor( pages, options ) {
		this.pages = pages;
		this.options = options;
		window.__fuseOptions = options;
	}

	/**
	 * @param {string} query Search text.
	 * @return {Array} Matches.
	 */
	search( query ) {
		const needle = query.toLowerCase();
		return this.pages
			.filter( ( page ) => ( page.title + ' ' + page.text + ' ' + page.headings.join( ' ' ) ).toLowerCase().includes( needle ) )
			.map( ( page ) => ( { item: page, score: 0.1 } ) );
	}
}

/**
 * Load the script with a fresh document.
 *
 * @param {Object} options Fixture options.
 * @param {boolean} options.script Whether the asset script tag exists.
 * @param {boolean} options.box    Whether a search box exists.
 * @param {boolean} options.fuse   Whether window.Fuse is provided.
 * @return {Function} fetch mock.
 */
function load( { script = true, box = true, fuse = true } = {} ) {
	document.body.innerHTML =
		( box ? '<div data-aouwal-search></div>' : '' ) +
		( script ? '<script data-aouwal-search-assets data-index="search-index.json"></script>' : '' );

	const fetchMock = jest.fn();
	global.fetch = fetchMock;
	if ( fuse ) {
		window.Fuse = MockFuse;
	} else {
		delete window.Fuse;
	}

	jest.resetModules();
	require( path.join( __dirname, '..', '..', 'assets', 'search-fuse.js' ) );

	return fetchMock;
}

/**
 * Wait for the input debounce and the fetch chain.
 *
 * @return {Promise<void>} Resolves after the timers and promises.
 */
function settle() {
	return new Promise( ( resolve ) => setTimeout( resolve, 200 ) );
}

/**
 * Search box parts.
 *
 * @return {Object} Elements.
 */
function parts() {
	const box = document.querySelector( '[data-aouwal-search]' );
	return {
		box,
		input: box.querySelector( '.aouwal-search-input' ),
		status: box.querySelector( '.aouwal-search-status' ),
		list: box.querySelector( '.aouwal-search-results' ),
	};
}

describe( 'assets/search-fuse.js', () => {
	beforeEach( () => {
		jest.useRealTimers();
	} );

	afterEach( () => {
		document.body.innerHTML = '';
		delete window.Fuse;
		delete window.__fuseOptions;
	} );

	it( 'does nothing without the asset script tag or a search box', () => {
		const noScript = load( { script: false } );
		expect( noScript ).not.toHaveBeenCalled();
		expect( document.querySelector( '.aouwal-search-input' ) ).toBeNull();

		const noBox = load( { box: false } );
		expect( noBox ).not.toHaveBeenCalled();
	} );

	it( 'builds the controls, creates Fuse with weighted keys and loads the index on focus', async () => {
		const fetchMock = load();
		fetchMock.mockResolvedValue( { ok: true, json: () => Promise.resolve( index ) } );

		const { input, status, list } = parts();

		expect( input.type ).toBe( 'search' );
		expect( input.getAttribute( 'aria-label' ) ).toBe( 'Search this site' );
		expect( status.getAttribute( 'role' ) ).toBe( 'status' );
		expect( list.tagName ).toBe( 'UL' );

		input.dispatchEvent( new window.Event( 'focus' ) );
		await settle();

		expect( fetchMock ).toHaveBeenCalledWith( 'search-index.json', { credentials: 'same-origin' } );
		expect( window.__fuseOptions.threshold ).toBe( 0.35 );
		expect( window.__fuseOptions.ignoreLocation ).toBe( true );
		expect( window.__fuseOptions.keys.map( ( key ) => key.name ) ).toEqual( [ 'title', 'headings', 'excerpt', 'text' ] );
	} );

	it( 'renders fuzzy matches with links, excerpts and the capped note', async () => {
		const fetchMock = load();
		fetchMock.mockResolvedValue( { ok: true, json: () => Promise.resolve( { ...index, truncated: true } ) } );

		const { input, status, list } = parts();
		input.value = 'instal';
		input.dispatchEvent( new window.Event( 'input' ) );
		await settle();

		expect( status.textContent ).toBe( '1 result (index capped)' );

		const items = list.querySelectorAll( 'li' );
		expect( items ).toHaveLength( 1 );
		expect( items[ 0 ].querySelector( 'a' ).textContent ).toBe( 'Getting started' );
		expect( items[ 0 ].querySelector( 'a' ).getAttribute( 'href' ) ).toBe( 'http://localhost/getting-started/' );
		expect( items[ 0 ].querySelector( '.aouwal-search-excerpt' ).textContent ).toBe( 'Install the plugin' );
	} );

	it( 'handles empty queries, no results and an unavailable runtime', async () => {
		let fetchMock = load();
		fetchMock.mockResolvedValue( { ok: true, json: () => Promise.resolve( index ) } );

		const { input, status, list } = parts();
		input.value = '   ';
		input.dispatchEvent( new window.Event( 'input' ) );
		await settle();
		expect( status.textContent ).toBe( '' );

		input.value = 'zzzz';
		input.dispatchEvent( new window.Event( 'input' ) );
		await settle();
		expect( status.textContent ).toBe( 'No results.' );
		expect( list.querySelectorAll( 'li' ) ).toHaveLength( 0 );

		// Without the Fuse runtime the search stays offline and explains itself.
		fetchMock = load( { fuse: false } );
		fetchMock.mockResolvedValue( { ok: true, json: () => Promise.resolve( index ) } );
		const missing = parts();
		missing.input.value = 'install';
		missing.input.dispatchEvent( new window.Event( 'input' ) );
		await settle();
		expect( missing.status.textContent ).toBe( 'Search is unavailable.' );
	} );

	it( 'reports an unavailable index when the fetch fails', async () => {
		const fetchMock = load();
		fetchMock.mockRejectedValue( new Error( 'offline' ) );

		const { input, status } = parts();
		input.value = 'deploy';
		input.dispatchEvent( new window.Event( 'input' ) );
		await settle();

		expect( status.textContent ).toBe( 'Search is unavailable.' );
	} );
} );
