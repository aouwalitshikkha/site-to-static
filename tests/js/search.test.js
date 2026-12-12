/**
 * Offline static search runtime (assets/search.js).
 */

const path = require( 'path' );

const index = {
	pages: [
		{ url: '/getting-started/', title: 'Getting started', headings: [ 'Install' ], text: 'Install the plugin', excerpt: 'Install the plugin' },
		{ url: '/deploy/', title: 'Deploy', headings: [ 'GitHub' ], text: 'Publish the export', excerpt: '' },
	],
	truncated: false,
};

/**
 * Load the script with a fresh document.
 *
 * @param {Object} options Fixture options.
 * @param {boolean} options.script Whether the asset script tag exists.
 * @param {boolean} options.box    Whether a search box exists.
 * @return {Function} fetch mock.
 */
function load( { script = true, box = true } = {} ) {
	document.body.innerHTML =
		( box ? '<div data-aouwal-search></div>' : '' ) +
		( script ? '<script data-aouwal-search-assets data-index="search-index.json"></script>' : '' );

	const fetchMock = jest.fn();

	// Requiring the script lets Istanbul record the executed functions.
	global.fetch = fetchMock;
	jest.resetModules();
	require( path.join( __dirname, '..', '..', 'assets', 'search.js' ) );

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

describe( 'assets/search.js', () => {
	beforeEach( () => {
		jest.useRealTimers();
	} );

	afterEach( () => {
		document.body.innerHTML = '';
	} );

	it( 'does nothing without the asset script tag', () => {
		const fetchMock = load( { script: false } );

		expect( fetchMock ).not.toHaveBeenCalled();
		expect( document.querySelector( '.aouwal-search-input' ) ).toBeNull();
	} );

	it( 'builds the search controls and loads the index on focus', async () => {
		const fetchMock = load();
		fetchMock.mockResolvedValue( { ok: true, json: () => Promise.resolve( index ) } );

		const { input, status, list } = parts();

		expect( input ).not.toBeNull();
		expect( input.getAttribute( 'aria-label' ) ).toBe( 'Search this site' );
		expect( status.getAttribute( 'role' ) ).toBe( 'status' );
		expect( list.tagName ).toBe( 'UL' );

		input.dispatchEvent( new window.Event( 'focus' ) );
		await settle();

		expect( fetchMock ).toHaveBeenCalledWith( 'search-index.json', { credentials: 'same-origin' } );
	} );

	it( 'renders matches with links and excerpts', async () => {
		const fetchMock = load();
		fetchMock.mockResolvedValue( { ok: true, json: () => Promise.resolve( index ) } );

		const { input, status, list } = parts();
		input.value = 'install';
		input.dispatchEvent( new window.Event( 'input' ) );
		await settle();

		expect( status.textContent ).toBe( '1 result' );

		const items = list.querySelectorAll( 'li' );
		expect( items ).toHaveLength( 1 );
		const link = items[ 0 ].querySelector( 'a' );
		expect( link.textContent ).toBe( 'Getting started' );
		expect( link.getAttribute( 'href' ) ).toBe( 'http://localhost/getting-started/' );
		expect( items[ 0 ].querySelector( '.aouwal-search-excerpt' ).textContent ).toBe( 'Install the plugin' );
	} );

	it( 'ranks title matches above body matches', async () => {
		const fetchMock = load();
		fetchMock.mockResolvedValue( { ok: true, json: () => Promise.resolve( index ) } );

		const { input, list } = parts();
		input.value = 'deploy';
		input.dispatchEvent( new window.Event( 'input' ) );
		await settle();

		const links = Array.from( list.querySelectorAll( 'a' ) ).map( ( link ) => link.textContent );
		expect( links ).toEqual( [ 'Deploy' ] );
	} );

	it( 'shows a no-results message', async () => {
		const fetchMock = load();
		fetchMock.mockResolvedValue( { ok: true, json: () => Promise.resolve( index ) } );

		const { input, status, list } = parts();
		input.value = 'nothing-matches';
		input.dispatchEvent( new window.Event( 'input' ) );
		await settle();

		expect( status.textContent ).toBe( 'No results.' );
		expect( list.querySelectorAll( 'li' ) ).toHaveLength( 0 );
	} );

	it( 'clears the results for an empty query', async () => {
		const fetchMock = load();
		fetchMock.mockResolvedValue( { ok: true, json: () => Promise.resolve( index ) } );

		const { input, status, list } = parts();
		input.value = '   ';
		input.dispatchEvent( new window.Event( 'input' ) );
		await settle();

		expect( status.textContent ).toBe( '' );
		expect( list.querySelectorAll( 'li' ) ).toHaveLength( 0 );
	} );

	it( 'reports an unavailable index when the fetch fails', async () => {
		const fetchMock = load();
		fetchMock.mockRejectedValue( new Error( 'offline' ) );

		const { input, status } = parts();
		input.value = 'install';
		input.dispatchEvent( new window.Event( 'input' ) );
		await settle();

		expect( status.textContent ).toBe( 'Search is unavailable.' );
	} );

	it( 'reports an unavailable index for an HTTP error', async () => {
		const fetchMock = load();
		fetchMock.mockResolvedValue( { ok: false, status: 404, json: () => Promise.resolve( {} ) } );

		const { input, status } = parts();
		input.value = 'install';
		input.dispatchEvent( new window.Event( 'input' ) );
		await settle();

		expect( status.textContent ).toBe( 'Search is unavailable.' );
	} );

	it( 'marks a truncated index in the result count', async () => {
		const fetchMock = load();
		fetchMock.mockResolvedValue( { ok: true, json: () => Promise.resolve( { pages: index.pages, truncated: true } ) } );

		const { input, status } = parts();
		input.value = 'install';
		input.dispatchEvent( new window.Event( 'input' ) );
		await settle();

		expect( status.textContent ).toBe( '1 result (index capped)' );
	} );
} );
