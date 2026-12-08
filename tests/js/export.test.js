/**
 * Admin export script state and AJAX starts.
 */

const fs = require( 'fs' );
const path = require( 'path' );
const $ = require( 'jquery' );

const source = fs.readFileSync(
	path.join( __dirname, '..', '..', 'admin', 'assets', 'export.js' ),
	'utf8'
);

const ids = [
	'aouwal-start',
	'aouwal-pause',
	'aouwal-resume',
	'aouwal-cancel',
	'aouwal-progress',
	'aouwal-result',
	'aouwal-log',
	'aouwal-phase',
	'aouwal-processed',
	'aouwal-total',
	'aouwal-errors',
	'aouwal-bar-fill',
	'aouwal-spinner',
	'aouwal-download-latest',
	'aouwal-retry',
	'aouwal-delete-old',
];

const i18n = {
	confirm: 'Start?',
	cancel_confirm: 'Cancel?',
	starting: 'Starting',
	crawling: 'Crawling',
	finalizing: 'Finalizing',
	packing: 'Packing',
	paused: 'Paused',
	resuming: 'Resuming',
	retrying: 'Retrying',
	cancelling: 'Cancelling',
	cancelled: 'Cancelled',
	done: 'Done',
	done_with_errors: 'Done with errors',
	error: 'Error',
	download: 'Download',
	discovered: 'Discovered %s',
	interrupted: 'Interrupted',
	running_elsewhere: 'Running elsewhere',
	cancel_failed: 'Cancel failed',
};

/**
 * Load the script with a fresh DOM.
 *
 * @return {Function} The jQuery.post mock.
 */
function load( statusData, responses = {} ) {
	document.body.innerHTML = ids.map( ( id ) => `<div id="${ id }"></div>` ).join( '' );
	$( '#aouwal-start' ).prop( 'disabled', false );

	const post = jest.fn( ( url, data ) => {
		const action = data && data.action;
		const chain = {
			done: ( callback ) => {
				if ( responses[ action ] && responses[ action ].done ) {
					callback( responses[ action ].done );
				} else if ( statusData && 'aouwal_status' === action ) {
					callback( { success: true, data: statusData } );
				}
				return chain;
			},
			fail: ( callback ) => {
				if ( responses[ action ] && responses[ action ].fail ) {
					callback( responses[ action ].fail );
				}
				return chain;
			},
		};
		return chain;
	} );

	window.jQuery = $;
	window.$ = $;
	window.AOUWAL = { ajaxUrl: '/wp-admin/admin-ajax.php', nonce: 'nonce', i18n };
	window.confirm = jest.fn( () => true );

	const jq = $;
	jq.post = post;

	const factory = new Function( 'jQuery', 'AOUWAL', 'window', 'document', source );
	factory( jq, window.AOUWAL, window, document );

	return post;
}

/**
 * Wait for jQuery ready handlers.
 *
 * @return {Promise<void>} Resolves after the current task queue.
 */
function ready() {
	return new Promise( ( resolve ) => setTimeout( resolve, 30 ) );
}

describe( 'export.js', () => {
	afterEach( () => {
		$( document ).off();
		document.body.innerHTML = '';
	} );

	it( 'asks for the current status on load', async () => {
		const post = load();
		await ready();

		expect( post ).toHaveBeenCalledWith(
			'/wp-admin/admin-ajax.php',
			{ action: 'aouwal_status', nonce: 'nonce' }
		);
	} );

	it( 'posts aouwal_start after confirmation', async () => {
		const post = load();
		await ready();
		post.mockClear();

		$( '#aouwal-start' ).trigger( 'click' );

		expect( window.confirm ).toHaveBeenCalled();
		expect( post ).toHaveBeenCalledWith(
			'/wp-admin/admin-ajax.php',
			{ action: 'aouwal_start', nonce: 'nonce' }
		);
	} );

	it( 'does not start when the confirmation is dismissed', async () => {
		const post = load();
		await ready();
		post.mockClear();
		window.confirm.mockReturnValue( false );

		$( '#aouwal-start' ).trigger( 'click' );

		expect( post ).not.toHaveBeenCalled();
	} );

	it( 'starts the other-tab watcher for a running job', async () => {
		const interval = jest.spyOn( window, 'setInterval' ).mockReturnValue( 1 );

		load( {
			job_id: '12345678901234567890',
			running: true,
			stale: false,
			counts: { done: 1, total: 2 },
			phase: 'crawl',
		} );
		await ready();

		expect( interval ).toHaveBeenCalledWith( expect.any( Function ), 15000 );
		expect( $( '#aouwal-phase' ).text() ).toBe( i18n.running_elsewhere );

		interval.mockRestore();
	} );

	it( 'posts pause and resume for the stored job', async () => {
		const post = load( {
			job_id: '12345678901234567890',
			running: false,
			stale: false,
			phase: 'paused',
			counts: { done: 1, total: 2 },
		} );
		await ready();
		post.mockClear();

		$( '#aouwal-pause' ).trigger( 'click' );
		expect( post ).toHaveBeenCalledWith(
			'/wp-admin/admin-ajax.php',
			{ action: 'aouwal_pause', nonce: 'nonce', job_id: '12345678901234567890' }
		);

		post.mockClear();
		$( '#aouwal-resume' ).trigger( 'click' );
		expect( post ).toHaveBeenCalledWith(
			'/wp-admin/admin-ajax.php',
			{ action: 'aouwal_resume', nonce: 'nonce', job_id: '12345678901234567890' }
		);
	} );

	it( 'posts cancel only after confirmation', async () => {
		const post = load( {
			job_id: '12345678901234567890',
			running: true,
			stale: false,
			phase: 'crawl',
			counts: { done: 1, total: 2 },
		} );
		await ready();
		post.mockClear();

		window.confirm.mockReturnValue( false );
		$( '#aouwal-cancel' ).trigger( 'click' );
		expect( post ).not.toHaveBeenCalled();

		window.confirm.mockReturnValue( true );
		$( '#aouwal-cancel' ).trigger( 'click' );
		expect( post ).toHaveBeenCalledWith(
			'/wp-admin/admin-ajax.php',
			{ action: 'aouwal_cancel', nonce: 'nonce', job_id: '12345678901234567890' }
		);
	} );

	it( 'renders the server message when start is refused', async () => {
		const post = load(
			null,
			{
				aouwal_start: {
					fail: {
						status: 500,
						responseJSON: {
							success: false,
							data: { message: 'An export is already running in another tab.' },
						},
					},
				},
			}
		);
		await ready();
		post.mockClear();

		$( '#aouwal-start' ).trigger( 'click' );

		expect( $( '#aouwal-result' ).text() ).toContain( 'An export is already running in another tab.' );
	} );
} );
