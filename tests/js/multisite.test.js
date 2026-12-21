/**
 * Network admin multisite screen: per-site exports, network exports, progress
 * and result handling.
 */

const path = require( 'path' );
const $ = require( 'jquery' );

const i18n = {
	startingSite: 'Starting export for %s…',
	discovering: 'Discovering URLs…',
	processing: 'Exporting: %1$s of %2$s…',
	packaging: 'Packaging export…',
	complete: 'Export complete.',
	failed: 'Export failed.',
	cancelled: 'Export cancelled.',
	paused: 'Export paused.',
	result: '%1$s exported, %2$s skipped, %3$s failed.',
	downloadZip: 'Download ZIP',
	openExport: 'Open the site Export screen',
	confirmSite: 'Export this site now?',
	confirmNetwork: 'Export every site in this network now?',
	networkProgress: 'Network export: %1$s of %2$s sites done.',
	networkSite: 'Exporting %1$s (%2$s of %3$s)…',
	networkStarting: 'Starting network export…',
	networkComplete: 'Network export complete: %s site(s).',
	networkFailed: 'Network export failed.',
	downloadNetworkZip: 'Download network ZIP',
	downloadLog: 'Download combined log',
	requestFailed: 'The request did not reach the server. Try again.',
};

/**
 * Build the page markup.
 *
 * @return {void}
 */
function fixture() {
	document.body.innerHTML =
		'<section id="aouwal-ms-panel" hidden>' +
		'<div id="aouwal-ms-progress"><div id="aouwal-ms-progress-bar"></div></div>' +
		'<span id="aouwal-ms-progress-label"></span>' +
		'<div id="aouwal-ms-result"></div>' +
		'</section>' +
		'<button class="aouwal-ms-site-export" type="button" data-blog-id="2" data-site-label="French Site" data-export-url="http://example.org/site2/">Export this site</button>' +
		'<button class="aouwal-ms-network-export" type="button">Export all</button>';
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
		const index    = calls.length;
		calls.push( data );
		const response = respond ? respond( data, index ) : undefined;
		const chain    = {
			done: ( callback ) => {
				if ( response && ! response.__fail && callback ) {
					callback( response );
				}
				return chain;
			},
			fail: ( callback ) => {
				if ( response && response.__fail && callback ) {
					callback( response );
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
	window.AOUWAL_MULTISITE = { ajaxUrl: '/wp-admin/admin-ajax.php', nonce: 'nonce', i18n };

	global.jQuery = $;
	global.$ = $;
	window.jQuery = $;
	window.$ = $;

	jest.resetModules();
	require( path.join( __dirname, '..', '..', 'admin', 'assets', 'multisite.js' ) );

	return calls;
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
 * Find a posted payload by action.
 *
 * @param {Array}  calls  Posted payloads.
 * @param {string} action Action name.
 * @return {Object|undefined} Payload.
 */
function posted( calls, action ) {
	return calls.find( ( call ) => action === call.action );
}

describe( 'multisite.js', () => {
	afterEach( () => {
		$( document ).off();
		document.body.innerHTML = '';
		delete window.AOUWAL_MULTISITE;
	} );

	it( 'exports one site with progress and result links', async () => {
		fixture();
		const calls = load( ( data ) => {
			if ( 'aouwal_multisite_start' === data.action ) {
				return { success: true, data: { job_id: 'job-1' } };
			}
			return {
				success: true,
				data: {
					done: true,
					phase: 'done',
					counts: { done: 5, skipped: 1, error: 0, total: 6 },
					zip_url: 'https://example.org/site2.zip',
				},
			};
		} );
		await ready();

		$( '.aouwal-ms-site-export' ).trigger( 'click' );

		expect( window.confirm ).toHaveBeenCalledWith( 'Export this site now?' );
		expect( posted( calls, 'aouwal_multisite_start' ) ).toEqual( {
			action: 'aouwal_multisite_start',
			nonce: 'nonce',
			blog_id: '2',
		} );
		expect( posted( calls, 'aouwal_multisite_step' ) ).toEqual( {
			action: 'aouwal_multisite_step',
			nonce: 'nonce',
			blog_id: '2',
			job_id: 'job-1',
		} );
		expect( $( '#aouwal-ms-progress' ).attr( 'class' ) ).toContain( 'is-done' );
		expect( $( '#aouwal-ms-progress-bar' ).css( 'width' ) ).toBe( '100%' );
		expect( $( '#aouwal-ms-progress-label' ).text() ).toBe( 'Export complete.' );
		expect( $( '#aouwal-ms-result' ).text() ).toContain( 'Export complete. 5 exported, 1 skipped, 0 failed.' );
		expect( $( '#aouwal-ms-result .notice' ).attr( 'class' ) ).toContain( 'notice-success' );
		const links = Array.from( document.querySelectorAll( '#aouwal-ms-result a' ) ).map( ( a ) => a.getAttribute( 'href' ) );
		expect( links ).toEqual( [ 'https://example.org/site2.zip', 'http://example.org/site2/' ] );
		expect( $( '.aouwal-ms-site-export' ).prop( 'disabled' ) ).toBe( false );
	} );

	it( 'reports a paused site export', async () => {
		fixture();
		load( ( data ) => {
			if ( 'aouwal_multisite_start' === data.action ) {
				return { success: true, data: { job_id: 'job-2' } };
			}
			return { success: true, data: { done: false, paused: true, phase: 'crawl', counts: { done: 1, total: 3 } } };
		} );
		await ready();

		$( '.aouwal-ms-site-export' ).trigger( 'click' );

		expect( $( '#aouwal-ms-progress' ).attr( 'class' ) ).toContain( 'is-error' );
		expect( $( '#aouwal-ms-progress-label' ).text() ).toBe( 'Export paused.' );
		expect( $( '#aouwal-ms-result' ).text() ).toContain( 'Export paused.' );
	} );

	it( 'reports a refused site export and transport failure', async () => {
		fixture();
		load( () => ( { success: false, data: { message: 'Another export is running.' } } ) );
		await ready();

		$( '.aouwal-ms-site-export' ).trigger( 'click' );

		expect( $( '#aouwal-ms-result' ).text() ).toContain( 'Another export is running.' );
		expect( $( '#aouwal-ms-result .notice' ).attr( 'class' ) ).toContain( 'notice-error' );

		load( () => ( { __fail: true } ) );
		await ready();
		$( '.aouwal-ms-site-export' ).trigger( 'click' );
		expect( $( '#aouwal-ms-result' ).text() ).toContain( 'The request did not reach the server.' );
	} );

	it( 'reports a cancelled state and a failed step request', async () => {
		fixture();
		load( ( data ) => {
			if ( 'aouwal_multisite_start' === data.action ) {
				return { success: true, data: { job_id: 'job-3' } };
			}
			return { success: true, data: { done: true, cancelled: true, phase: 'cancelled', counts: {} } };
		} );
		await ready();

		$( '.aouwal-ms-site-export' ).trigger( 'click' );
		expect( $( '#aouwal-ms-result' ).text() ).toContain( 'Export cancelled.' );

		load( ( data ) => {
			if ( 'aouwal_multisite_start' === data.action ) {
				return { success: true, data: { job_id: 'job-4' } };
			}
			return { __fail: true };
		} );
		await ready();
		$( '.aouwal-ms-site-export' ).trigger( 'click' );
		expect( $( '#aouwal-ms-result' ).text() ).toContain( 'The request did not reach the server.' );
	} );

	it( 'runs a network export to completion', async () => {
		fixture();
		let step = 0;
		const calls = load( ( data ) => {
			if ( 'aouwal_network_export_start' === data.action ) {
				return {
					success: true,
					data: { state: { status: 'running', total: 2, completed_count: 0, current_site: 'One', current_counts: { done: 1, total: 4 }, current_phase: 'crawl' } },
				};
			}
			step++;
			if ( 1 === step ) {
				return {
					success: true,
					data: { state: { status: 'running', total: 2, completed_count: 1, current_site: 'Two', current_counts: { done: 2, total: 4 }, current_phase: 'crawl' } },
				};
			}
			return {
				success: true,
				data: {
					state: {
						status: 'done',
						total: 2,
						completed_count: 2,
						current_site: '',
						download_url: 'https://example.org/network.zip',
						log_url: 'https://example.org/log.txt',
					},
				},
			};
		} );
		await ready();

		$( '.aouwal-ms-network-export' ).trigger( 'click' );

		expect( window.confirm ).toHaveBeenCalledWith( 'Export every site in this network now?' );
		expect( posted( calls, 'aouwal_network_export_start' ) ).toEqual( {
			action: 'aouwal_network_export_start',
			nonce: 'nonce',
		} );
		expect( $( '#aouwal-ms-progress' ).attr( 'class' ) ).toContain( 'is-done' );
		expect( $( '#aouwal-ms-progress-label' ).text() ).toBe( 'Network export complete: 2 site(s).' );
		const links = Array.from( document.querySelectorAll( '#aouwal-ms-result a' ) ).map( ( a ) => a.getAttribute( 'href' ) );
		expect( links ).toEqual( [ 'https://example.org/network.zip', 'https://example.org/log.txt' ] );
		expect( $( '.aouwal-ms-network-export' ).prop( 'disabled' ) ).toBe( false );
	} );

	it( 'reports a failed network export', async () => {
		fixture();
		load( () => ( { success: false, data: { message: 'No sites are available.' } } ) );
		await ready();

		$( '.aouwal-ms-network-export' ).trigger( 'click' );
		expect( $( '#aouwal-ms-result' ).text() ).toContain( 'No sites are available.' );
		expect( $( '#aouwal-ms-progress' ).attr( 'class' ) ).toContain( 'is-error' );

		load( ( data ) => {
			if ( 'aouwal_network_export_start' === data.action ) {
				return { success: true, data: { state: { status: 'running', total: 1, completed_count: 0, current_site: 'One', current_counts: null } } };
			}
			return { success: true, data: { state: { status: 'error', error: 'Disk full', total: 1, completed_count: 0, current_site: '' } } };
		} );
		await ready();
		$( '.aouwal-ms-network-export' ).trigger( 'click' );
		expect( $( '#aouwal-ms-result' ).text() ).toContain( 'Disk full' );

		load( () => ( { __fail: true } ) );
		await ready();
		$( '.aouwal-ms-network-export' ).trigger( 'click' );
		expect( $( '#aouwal-ms-result' ).text() ).toContain( 'The request did not reach the server.' );
	} );
} );
