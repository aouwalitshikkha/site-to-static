/**
 * URL rules tester behavior.
 */

const path = require( 'path' );

const i18n = {
	testing: 'Testing rules...',
	enterUrl: 'Enter a URL to test first.',
	failed: 'The rules could not be tested.',
};

/**
 * Load the script with a fresh DOM.
 *
 * @param {Object} options Fixture options.
 * @param {string} options.url    URL field value.
 * @param {string} options.rules  Rules textarea value.
 * @param {boolean} options.config Whether AOUWAL_RULES is present.
 * @return {Function} The fetch mock.
 */
function load( { url = '', rules = '', config = true } = {} ) {
	document.body.innerHTML = [
		'<input id="aouwal_rule_test_url" />',
		'<button id="aouwal_rule_test_button" type="button"></button>',
		'<div id="aouwal_rule_test_result"></div>',
		'<textarea id="aouwal_url_rules"></textarea>',
	].join( '' );

	document.getElementById( 'aouwal_rule_test_url' ).value = url;
	document.getElementById( 'aouwal_url_rules' ).value = rules;

	window.AOUWAL_RULES = config
		? { ajaxUrl: '/wp-admin/admin-ajax.php', nonce: 'nonce', i18n }
		: undefined;

	const fetchMock = jest.fn();

	// Requiring the script lets Istanbul record the executed functions.
	global.fetch = fetchMock;
	global.AOUWAL_RULES = window.AOUWAL_RULES;

	jest.resetModules();
	require( path.join( __dirname, '..', '..', 'admin', 'assets', 'rules.js' ) );

	return fetchMock;
}

/**
 * Result element.
 *
 * @return {HTMLElement} Result box.
 */
function resultBox() {
	return document.getElementById( 'aouwal_rule_test_result' );
}

/**
 * Flush pending promise callbacks.
 *
 * @return {Promise<void>} Resolves after the microtask queue.
 */
function flush() {
	return new Promise( ( resolve ) => setTimeout( resolve, 0 ) );
}

describe( 'rules.js', () => {
	afterEach( () => {
		document.body.innerHTML = '';
		delete window.AOUWAL_RULES;
	} );

	it( 'does nothing when the page has no rules tester', () => {
		document.body.innerHTML = '';
		window.AOUWAL_RULES = { ajaxUrl: '/x', nonce: 'n', i18n };
		global.AOUWAL_RULES = window.AOUWAL_RULES;
		global.fetch = jest.fn();

		jest.resetModules();

		expect( () => require( path.join( __dirname, '..', '..', 'admin', 'assets', 'rules.js' ) ) ).not.toThrow();
	} );

	it( 'asks for a URL before sending a request', () => {
		const fetchMock = load( { url: '   ' } );
		const input = document.getElementById( 'aouwal_rule_test_url' );

		document.getElementById( 'aouwal_rule_test_button' ).click();

		expect( fetchMock ).not.toHaveBeenCalled();
		expect( resultBox().textContent ).toBe( i18n.enterUrl );
		expect( resultBox().className ).toContain( 'is-error' );
		expect( document.activeElement ).toBe( input );
	} );

	it( 'posts the URL and the current rules text', async () => {
		const fetchMock = load( { url: ' https://example.test/private/ ', rules: 'exclude prefix /private/' } );
		fetchMock.mockResolvedValue( {
			json: () => Promise.resolve( { success: true, data: { allowed: false, message: 'Excluded by rule 1' } } ),
		} );

		document.getElementById( 'aouwal_rule_test_button' ).click();
		await flush();

		expect( fetchMock ).toHaveBeenCalledTimes( 1 );
		const [ url, options ] = fetchMock.mock.calls[ 0 ];
		expect( url ).toBe( '/wp-admin/admin-ajax.php' );
		expect( options.method ).toBe( 'POST' );
		expect( options.credentials ).toBe( 'same-origin' );

		const body = new URLSearchParams( options.body );
		expect( body.get( 'action' ) ).toBe( 'aouwal_test_url_rules' );
		expect( body.get( 'nonce' ) ).toBe( 'nonce' );
		expect( body.get( 'url' ) ).toBe( 'https://example.test/private/' );
		expect( body.get( 'rules' ) ).toBe( 'exclude prefix /private/' );

		expect( resultBox().textContent ).toBe( 'Excluded by rule 1' );
		expect( resultBox().className ).toContain( 'is-exclude' );
		expect( document.getElementById( 'aouwal_rule_test_button' ).disabled ).toBe( false );
	} );

	it( 'marks an included URL and re-enables the button', async () => {
		const fetchMock = load( { url: 'https://example.test/post/' } );
		fetchMock.mockResolvedValue( {
			json: () => Promise.resolve( { success: true, data: { allowed: true, message: 'Included: no rule matched this URL.' } } ),
		} );

		document.getElementById( 'aouwal_rule_test_button' ).click();
		await flush();

		expect( resultBox().className ).toContain( 'is-include' );
		expect( resultBox().textContent ).toContain( 'no rule matched' );
	} );

	it( 'renders the server message when the request is refused', async () => {
		const fetchMock = load( { url: 'https://example.test/x/' } );
		fetchMock.mockResolvedValue( {
			json: () => Promise.resolve( { success: false, data: { message: 'Permission denied.' } } ),
		} );

		document.getElementById( 'aouwal_rule_test_button' ).click();
		await flush();

		expect( resultBox().textContent ).toBe( 'Permission denied.' );
		expect( resultBox().className ).toContain( 'is-error' );
	} );

	it( 'falls back to the translated error when the network fails', async () => {
		const fetchMock = load( { url: 'https://example.test/x/' } );
		fetchMock.mockRejectedValue( new Error( 'Network down' ) );

		document.getElementById( 'aouwal_rule_test_button' ).click();
		await flush();

		expect( resultBox().textContent ).toBe( 'Network down' );
		expect( resultBox().className ).toContain( 'is-error' );
		expect( document.getElementById( 'aouwal_rule_test_button' ).disabled ).toBe( false );
	} );

	it( 'does not send a second request while one is running', async () => {
		const fetchMock = load( { url: 'https://example.test/x/' } );
		let resolve;
		fetchMock.mockReturnValue(
			new Promise( ( done ) => {
				resolve = done;
			} )
		);

		const button = document.getElementById( 'aouwal_rule_test_button' );
		button.click();
		button.click();
		button.click();

		expect( fetchMock ).toHaveBeenCalledTimes( 1 );

		resolve( { json: () => Promise.resolve( { success: true, data: { allowed: true, message: 'ok' } } ) } );
		await flush();
	} );

	it( 'runs when Enter is pressed in the URL field', async () => {
		const fetchMock = load( { url: 'https://example.test/x/' } );
		fetchMock.mockResolvedValue( {
			json: () => Promise.resolve( { success: true, data: { allowed: true, message: 'ok' } } ),
		} );

		const input = document.getElementById( 'aouwal_rule_test_url' );
		const event = new window.KeyboardEvent( 'keydown', { key: 'Enter', cancelable: true } );
		input.dispatchEvent( event );
		await flush();

		expect( event.defaultPrevented ).toBe( true );
		expect( fetchMock ).toHaveBeenCalledTimes( 1 );
	} );
} );
