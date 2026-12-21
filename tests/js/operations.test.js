/**
 * Admin operations: restore, verify, audit, compare, delete, rollback and the
 * preview panel.
 */

const path = require( 'path' );
const $ = require( 'jquery' );

const i18n = {
	restoring: 'Restoring export…',
	restored: 'Export restored.',
	verifying: 'Verifying export…',
	verify_ok: 'Integrity check passed.',
	verifying_fail: 'Integrity check found issues.',
	auditing: 'Auditing export…',
	audit_ok: 'No health or SEO issues found.',
	audit_fail: 'Audit found issues.',
	deleting: 'Deleting…',
	deleted_export: 'Export deleted.',
	delete_old_confirm: 'Delete every stored export?',
	rollback_confirm: 'Restore this publication?',
	rolling_back: 'Rolling back…',
	rollback_done: 'Rollback finished.',
	rollback_failed: 'Rollback failed.',
	preview_missing: 'Choose a page to preview.',
	request_failed: 'The request did not reach the server. Try again.',
	restore_confirm: 'Make this export active?',
	restore_latest: 'Use the newest export again?',
};

let flash = jest.fn();
let toast = jest.fn();

/**
 * Build the page shell.
 *
 * @param {string} html Extra markup.
 * @return {void}
 */
function fixture( html = '' ) {
	document.body.innerHTML =
		'<div id="aouwal-inspect" hidden></div>' +
		'<div id="aouwal-compare-result"></div>' +
		'<div id="aouwal-compare-downloads" hidden><a id="aouwal-compare-json"></a><a id="aouwal-compare-csv"></a></div>' +
		'<div id="aouwal-compare-spinner"></div>' +
		'<div id="aouwal-preview-panel" hidden></div>' +
		'<div id="aouwal-preview-empty"></div>' +
		'<div id="aouwal-preview-stage"></div>' +
		'<div id="aouwal-page-list"></div>' +
		'<input id="aouwal-page-path" />' +
		'<input id="aouwal-preview-width" value="1280" />' +
		'<input id="aouwal-preview-overlay" type="checkbox" />' +
		'<span id="aouwal-preview-a-label"></span>' +
		'<span id="aouwal-preview-b-label"></span>' +
		'<iframe id="aouwal-preview-a-frame"></iframe>' +
		'<iframe id="aouwal-preview-b-frame"></iframe>' +
		'<button id="aouwal-preview" type="button"></button>' +
		html;

	window.AOUWAL_OPS = {
		ajaxUrl: '/wp-admin/admin-ajax.php',
		previewUrl: '/wp-admin/admin-post.php',
		nonce: 'nonce',
		previewNonce: 'preview-nonce',
		compareNonce: 'compare-nonce',
		auditNonce: 'audit-nonce',
		i18n,
	};
	window.AOUWAL_UI = { flash, toast };
}

/**
 * Load the script with a mocked $.post.
 *
 * @param {Function} respond Called with ( data, callIndex ); return a response or undefined.
 * @return {Array} Posted payloads.
 */
function load( respond ) {
	const calls = [];

	$.post = jest.fn( ( url, data ) => {
		const index = calls.length;
		calls.push( data );

		const chain = {
			done: ( callback ) => {
				const response = respond ? respond( data, index ) : undefined;
				if ( undefined !== response ) {
					callback( response );
				}
				return chain;
			},
			fail: ( callback ) => {
				if ( respond && respond.fail ) {
					callback();
				}
				return chain;
			},
			always: ( callback ) => {
				if ( callback ) {
					callback();
				}
				return chain;
			},
		};

		return chain;
	} );

	window.confirm = jest.fn( () => true );

	// Requiring the script lets Istanbul record the executed functions.
	global.jQuery = $;
	jest.resetModules();
	require( path.join( __dirname, '..', '..', 'admin', 'assets', 'operations.js' ) );

	return calls;
}

/**
 * Replace $.post with a request that always fails at the transport level.
 *
 * @return {void}
 */
function failingPost() {
	const chain = {};

	chain.done = () => chain;
	chain.fail = ( callback ) => {
		callback();
		return chain;
	};
	chain.always = ( callback ) => {
		if ( callback ) {
			callback();
		}
		return chain;
	};

	$.post = jest.fn( () => chain );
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

describe( 'operations.js', () => {
	const originalError = console.error;

	beforeEach( () => {
		jest.spyOn( console, 'error' ).mockImplementation( ( ...args ) => {
			if ( String( args[ 0 ] ).includes( 'Not implemented' ) ) {
				return;
			}
			originalError( ...args );
		} );
		flash = jest.fn();
		toast = jest.fn();
	} );

	afterEach( () => {
		$( document ).off();
		document.body.innerHTML = '';
		delete window.AOUWAL_OPS;
		delete window.AOUWAL_UI;
		console.error.mockRestore();
	} );

	it( 'restores a finished export and reloads', async () => {
		fixture( '<button class="aouwal-restore" data-job="abcdefabcdefabcdef12">Restore</button>' );
		const calls = load( () => ( { success: true, data: { message: 'Export restored.' } } ) );
		await ready();

		$( '.aouwal-restore' ).trigger( 'click' );

		expect( window.confirm ).toHaveBeenCalledWith( i18n.restore_confirm );
		expect( calls ).toEqual( [ { action: 'aouwal_restore', nonce: 'nonce', job_id: 'abcdefabcdefabcdef12' } ] );
		expect( flash ).toHaveBeenCalledWith( 'Export restored.', 'success' );
	} );

	it( 'shows the server message when a restore is refused', async () => {
		fixture( '<button class="aouwal-restore" data-job="abcdefabcdefabcdef12">Restore</button>' );
		load( () => ( { success: false, data: { message: 'That export is already active.' } } ) );
		await ready();

		const button = $( '.aouwal-restore' ).trigger( 'click' );

		expect( document.getElementById( 'aouwal-inspect' ).textContent ).toContain( 'That export is already active.' );
		expect( button.prop( 'disabled' ) ).toBe( false );
	} );

	it( 'renders an integrity report with its issues', async () => {
		fixture( '<button class="aouwal-verify" data-job="job-1">Verify</button>' );
		load( () => ( {
			success: true,
			data: {
				ok: false,
				pages: 2,
				files: 3,
				issues: [ { path: 'missing.html', message: 'Missing asset' } ],
			},
		} ) );
		await ready();

		$( '.aouwal-verify' ).trigger( 'click' );

		const panel = document.getElementById( 'aouwal-inspect' );
		expect( panel.hidden ).toBe( false );
		expect( panel.textContent ).toContain( i18n.verifying_fail );
		expect( panel.textContent ).toContain( '2 pages, 3 files' );
		expect( panel.textContent ).toContain( 'missing.html' );
		expect( panel.querySelector( '.notice' ).className ).toContain( 'notice-warning' );
	} );

	it( 'renders the audit result with JSON and CSV download links', async () => {
		fixture( '<button class="aouwal-audit" data-job="job-2">Audit</button>' );
		load( () => ( { success: true, data: { ok: true, job_id: 'job-2', pages: 1, files: 1, issues: [], compat: [ { type: 'form_wp', path: 'contact/index.html', certainty: 'Confirmed', message: 'Replace the form.', count: 2 } ] } } ) );
		await ready();

		$( '.aouwal-audit' ).trigger( 'click' );

		const panel = document.getElementById( 'aouwal-inspect' );
		expect( panel.textContent ).toContain( i18n.audit_ok );
		expect( panel.textContent ).toContain( '1 compatibility finding(s)' );
		expect( panel.textContent ).toContain( 'Compatibility (1)' );
		expect( panel.textContent ).toContain( 'contact/index.html' );
		expect( panel.textContent ).toContain( 'Confirmed' );
		expect( panel.textContent ).toContain( 'Replace the form. (2)' );

		const links = Array.from( panel.querySelectorAll( 'a' ) ).map( ( link ) => link.getAttribute( 'href' ) );
		expect( links ).toHaveLength( 2 );
		expect( links[ 0 ] ).toContain( 'action=aouwal_audit_report' );
		expect( links[ 0 ] ).toContain( 'format=json' );
		expect( links[ 0 ] ).toContain( '_wpnonce=audit-nonce' );
		expect( links[ 1 ] ).toContain( 'format=csv' );
	} );

	it( 'refuses to compare an export with itself', async () => {
		fixture(
			'<select id="aouwal-compare-a"><option value="same" selected>same</option></select>' +
				'<select id="aouwal-compare-b"><option value="same" selected>same</option></select>' +
				'<button id="aouwal-compare" type="button"></button>'
		);
		const calls = load( () => ( { success: true, data: {} } ) );
		await ready();
		calls.length = 0;

		$( '#aouwal-compare' ).trigger( 'click' );

		expect( document.getElementById( 'aouwal-inspect' ).textContent ).toContain( 'Choose two different exports.' );
		expect( calls ).toHaveLength( 0 );
	} );

	it( 'renders a comparison summary and the download URLs', async () => {
		fixture(
			'<select id="aouwal-compare-a"><option value="job-a" selected>A</option></select>' +
				'<select id="aouwal-compare-b"><option value="job-b" selected>B</option></select>' +
				'<button id="aouwal-compare" type="button"></button>'
		);
		const calls = load( () => ( {
			success: true,
			data: {
				summary: { added: 1, changed: 2, deleted: 0 },
				added: { 'new.html': { size: 10 } },
				changed: { 'edit.html': { size_a: 1, size_b: 2 } },
				deleted: {},
			},
		} ) );

		await ready();
		calls.splice( 0, calls.length );

		$( '#aouwal-compare' ).trigger( 'click' );

		expect( calls ).toEqual( [ { action: 'aouwal_compare', nonce: 'nonce', job_a: 'job-a', job_b: 'job-b' } ] );

		const result = document.getElementById( 'aouwal-compare-result' );
		expect( result.textContent ).toContain( 'Added: 1' );
		expect( result.textContent ).toContain( 'Changed: 2' );
		expect( result.textContent ).toContain( 'new.html' );
		expect( result.textContent ).toContain( '1 → 2' );

		const json = document.getElementById( 'aouwal-compare-json' ).getAttribute( 'href' );
		expect( json ).toContain( 'action=aouwal_compare_report' );
		expect( json ).toContain( 'format=json' );
		expect( json ).toContain( 'job_a=job-a' );
		expect( json ).toContain( '_wpnonce=compare-nonce' );
		expect( document.getElementById( 'aouwal-compare-downloads' ).hidden ).toBe( false );
	} );

	it( 'asks again with force when the export is a rollback candidate', async () => {
		fixture( '<button class="aouwal-delete-export" data-job="job-3" data-size="2 MB"></button>' );
		const calls = load( ( data, index ) => {
			if ( 0 === index ) {
				return { success: false, data: { code: 'aouwal_job_published', message: 'Published export.' } };
			}
			return { success: true, data: { message: 'Export deleted.' } };
		} );
		await ready();

		$( '.aouwal-delete-export' ).trigger( 'click' );

		expect( window.confirm ).toHaveBeenCalledTimes( 2 );
		expect( window.confirm.mock.calls[ 0 ][ 0 ] ).toContain( '(2 MB)' );
		expect( calls ).toEqual( [
			{ action: 'aouwal_delete_export', nonce: 'nonce', job_id: 'job-3', force: 0 },
			{ action: 'aouwal_delete_export', nonce: 'nonce', job_id: 'job-3', force: 1 },
		] );
		expect( flash ).toHaveBeenCalled();
	} );

	it( 'reports a failed delete without leaving the button disabled', async () => {
		fixture( '<button class="aouwal-delete-export" data-job="job-4"></button>' );
		load( () => undefined );
		failingPost();
		await ready();

		const button = $( '.aouwal-delete-export' ).trigger( 'click' );

		expect( toast ).toHaveBeenCalledWith( i18n.request_failed, 'error' );
		expect( button.prop( 'disabled' ) ).toBe( false );
		expect( button.text() ).toBe( 'Delete' );
	} );

	it( 'deletes the other exports after confirmation', async () => {
		fixture( '<button id="aouwal-delete-old" type="button">Delete old exports</button>' );
		const calls = load( () => ( { success: true, data: { message: '3 exports deleted.' } } ) );
		await ready();

		$( '#aouwal-delete-old' ).trigger( 'click' );

		expect( window.confirm ).toHaveBeenCalledWith( i18n.delete_old_confirm );
		expect( calls ).toEqual( [ { action: 'aouwal_delete_old', nonce: 'nonce' } ] );
		expect( flash ).toHaveBeenCalledWith( '3 exports deleted.', 'success' );
	} );

	it( 'rolls a publication back and reloads after the success toast', async () => {
		fixture( '<button class="aouwal-rollback" data-target="github" data-publication="pub-1"></button>' );
		const calls = load( () => ( { success: true, data: { ok: true, message: 'Rolled back.' } } ) );
		await ready();

		$( '.aouwal-rollback' ).trigger( 'click' );
		await wait( 350 );

		expect( calls ).toEqual( [
			{ action: 'aouwal_deploy_rollback', nonce: 'nonce', target: 'github', publication: 'pub-1' },
		] );
		expect( flash ).toHaveBeenCalledWith( 'Rolled back.', 'success' );
	} );

	it( 'reports a refused rollback through a toast', async () => {
		fixture( '<button class="aouwal-rollback" data-target="netlify" data-publication="pub-2"></button>' );
		load( () => ( { success: true, data: { ok: false, message: 'The publication is gone.' } } ) );
		await ready();

		$( '.aouwal-rollback' ).trigger( 'click' );

		expect( toast ).toHaveBeenCalledWith( 'The publication is gone.', 'error' );
	} );

	it( 'loads the page list and preselects the home page', async () => {
		fixture(
			'<select id="aouwal-compare-a"><option value="job-a">A</option><option value="job-b">B</option></select>' +
				'<select id="aouwal-compare-b"><option value="job-a">A</option><option value="job-b" selected>B</option></select>'
		);

		const calls = load( ( data ) => ( 'aouwal_pages' === data.action
			? { success: true, data: { pages: [ 'about/index.html', 'index.html' ] } }
			: undefined ) );
		await ready();

		const pages = Array.from( document.querySelectorAll( '#aouwal-page-list option' ) ).map( ( option ) => option.value );
		expect( pages ).toEqual( [ 'about/index.html', 'index.html' ] );
		expect( document.getElementById( 'aouwal-page-path' ).value ).toBe( 'index.html' );
		expect( calls.some( ( call ) => 'aouwal_pages' === call.action ) ).toBe( true );

		// Selecting the other export reloads the page list.
		calls.length = 0;
		$( '#aouwal-compare-a' ).val( 'job-b' ).trigger( 'change' );
		expect( calls.some( ( call ) => 'aouwal_pages' === call.action ) ).toBe( true );
	} );

	it( 'explains that a preview needs a page and fills both frames', async () => {
		fixture(
			'<select id="aouwal-compare-a"><option value="job-a" selected>A</option></select>' +
				'<select id="aouwal-compare-b"><option value="job-b" selected>B</option></select>'
		);
		load( () => undefined );
		await ready();

		$( '#aouwal-preview' ).trigger( 'click' );
		expect( document.getElementById( 'aouwal-inspect' ).textContent ).toContain( i18n.preview_missing );

		$( '#aouwal-page-path' ).val( 'blog/index.html' );
		$( '#aouwal-preview' ).trigger( 'click' );

		const src = document.getElementById( 'aouwal-preview-a-frame' ).getAttribute( 'src' );
		expect( src ).toContain( 'action=aouwal_preview' );
		expect( src ).toContain( 'job_id=job-a' );
		expect( src ).toContain( 'path=blog%2Findex.html' );
		expect( src ).toContain( '_wpnonce=preview-nonce' );
		expect( document.getElementById( 'aouwal-preview-panel' ).hidden ).toBe( false );
		expect( document.getElementById( 'aouwal-preview-a-label' ).textContent ).toBe( 'A' );

		$( '#aouwal-preview-overlay' ).prop( 'checked', true ).trigger( 'change' );
		expect( document.getElementById( 'aouwal-preview-stage' ).className ).toContain( 'is-overlay' );
	} );

	it( 'restores the newest export again', async () => {
		fixture( '<button id="aouwal-restore-latest" type="button"></button>' );
		const calls = load( () => ( { success: true, data: { message: 'The newest export is active again.' } } ) );
		await ready();

		$( '#aouwal-restore-latest' ).trigger( 'click' );

		expect( window.confirm ).toHaveBeenCalledWith( i18n.restore_latest );
		expect( calls ).toEqual( [ { action: 'aouwal_restore', nonce: 'nonce', latest: 1 } ] );
		expect( flash ).toHaveBeenCalledWith( 'The newest export is active again.', 'success' );
	} );

	it( 'shows the fallback error when the request never reaches the server', async () => {
		fixture( '<button class="aouwal-verify" data-job="job-5"></button>' );
		load( () => undefined );
		failingPost();
		await ready();

		$( '.aouwal-verify' ).trigger( 'click' );

		expect( document.getElementById( 'aouwal-inspect' ).textContent ).toContain( i18n.request_failed );
	} );
} );
