/**
 * Deploy tab: connection tests, account discovery, project/site pickers,
 * deployment runs and the copy buttons.
 */

const path = require( 'path' );
const $ = require( 'jquery' );

const i18n = {
	testing: 'Testing connection…',
	tested: 'Connected.',
	testFail: 'The connection test failed.',
	locked: 'Run Test connection to enable saving.',
	error: 'The request did not reach the server.',
	enabled: 'Enabled',
	off: 'Off',
	noRepos: 'No repository found for this token.',
	accountOk: 'Connected as @%s.',
	reposFound: '%s repositories loaded.',
	checking: 'Checking your GitHub account…',
	failed: 'Failed.',
	noProjects: 'No Pages project found for this token.',
	cfOk: 'Connected to %s.',
	projectsFound: '%s projects loaded.',
	checkingCf: 'Checking your Cloudflare account…',
	useList: 'Choose from the list',
	typeName: 'Type the project name instead',
	noSites: 'No Netlify site found for this token.',
	sitesFound: '%s sites loaded.',
	checkingNf: 'Checking your Netlify account…',
	siteIdNeeded: 'Enter the Site ID or the full domain.',
	deploying: 'Deploying…',
	confirm: 'Deploy now?',
	deployed: 'Deployed.',
	copied: 'Copied',
};

let toast = jest.fn();
let formSubmit = jest.fn();

/**
 * Build the deploy tab shell.
 *
 * @param {string} extra Extra markup.
 * @param {Object} attrs Attributes for the GitHub repository select.
 * @return {void}
 */
function fixture( extra = '', attrs = {} ) {
	const current = attrs.current ? ` data-current="${ attrs.current }"` : '';

	document.body.innerHTML =
		'<section id="github-section">' +
		'<form class="aouwal-deploy-target-form" data-target="github" data-has-token="1">' +
		'<input class="aouwal-connection-field" id="aouwal_github_owner" />' +
		'<select class="aouwal-connection-field" id="aouwal_github_repo"' + current + '>' +
		'<option value="repo" data-owner="owner" data-branch="main">owner/repo</option></select>' +
		'<input class="aouwal-connection-field" id="aouwal_github_branch" />' +
		'<input id="aouwal_github_path" />' +
		'<input type="checkbox" id="aouwal_github_prune" />' +
		'<button class="aouwal-github-repo-toggle" type="button"></button>' +
		'<input type="checkbox" id="aouwal_github_enabled" />' +
		'<input id="aouwal_github_repo_manual" hidden disabled />' +
		'<div class="aouwal-deploy-test-result"></div>' +
		'<button class="aouwal-deploy-test-target" data-target="github" type="button"></button>' +
		'</form></section>' +
		'<div id="aouwal-github-repo-card" hidden></div>' +
		'<div class="aouwal-github-account-result"></div>' +
		'<button class="aouwal-deploy-github-check" type="button"></button>' +
		'<span id="aouwal-github-check-spinner"></span>' +
		'<div id="aouwal-github-progress" hidden><div id="aouwal-github-progress-bar"></div><span id="aouwal-github-progress-label"></span></div>' +
		'<select id="aouwal_cloudflare_project" data-current=""></select>' +
		'<input id="aouwal_cloudflare_project_manual" hidden disabled />' +
		'<button class="aouwal-cloudflare-project-toggle" type="button"></button>' +
		'<div class="aouwal-cloudflare-account-result"></div>' +
		'<button class="aouwal-deploy-cloudflare-check" type="button"></button>' +
		'<span id="aouwal-cloudflare-check-spinner"></span>' +
		'<div id="aouwal-cloudflare-step-two" hidden></div>' +
		'<div id="aouwal-cloudflare-progress" hidden><div id="aouwal-cloudflare-progress-bar"></div><span id="aouwal-cloudflare-progress-label"></span></div>' +
		'<select id="aouwal_netlify_site_id"></select>' +
		'<button class="aouwal-netlify-site-toggle" type="button"></button>' +
		'<input id="aouwal_cloudflare_branch" />' +
		'<input id="aouwal_netlify_site_manual" />' +
		'<div class="aouwal-netlify-account-result"></div>' +
		'<button class="aouwal-deploy-netlify-check" type="button"></button>' +
		'<span id="aouwal-netlify-check-spinner"></span>' +
		'<div id="aouwal-netlify-step-two" hidden></div>' +
		'<div id="aouwal-netlify-progress" hidden><div id="aouwal-netlify-progress-bar"></div><span id="aouwal-netlify-progress-label"></span></div>' +
		'<section id="aouwal-deploy-progress-panel" hidden>' +
		'<div id="aouwal-deploy-progress" hidden><div id="aouwal-deploy-progress-bar"></div></div>' +
		'<span id="aouwal-deploy-progress-label"></span>' +
		'</section>' +
		'<div id="aouwal-deploy-result"></div>' +
		'<span id="aouwal-deploy-spinner"></span>' +
		'<button id="aouwal-deploy-save" type="button"></button>' +
		'<span id="aouwal-deploy-save-hint"></span>' +
		'<span id="aouwal-deploy-status"></span>' +
		'<div id="aouwal-overview-deploy-panel" hidden></div>' +
		'<button class="aouwal-overview-deploy-toggle" type="button"></button>' +
		extra;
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
	window.AOUWAL_DEPLOY = { ajaxUrl: '/wp-admin/admin-ajax.php', nonce: 'nonce', activeTarget: 'github', i18n };
	window.AOUWAL_UI = { toast };

	// Requiring the script (instead of eval'ing its text) lets Istanbul record
	// which functions the tests actually execute. resetModules() gives every
	// test a fresh module instance.
	global.jQuery = $;
	global.$ = $;
	window.jQuery = $;
	window.$ = $;

	jest.resetModules();
	require( path.join( __dirname, '..', '..', 'admin', 'assets', 'deploy.js' ) );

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
 * Find a posted action.
 *
 * @param {Array}  calls  Posted payloads.
 * @param {string} action Action name.
 * @return {Object|undefined} Payload.
 */
function posted( calls, action ) {
	return calls.find( ( call ) => action === call.action );
}

describe( 'deploy.js', () => {
	beforeEach( () => {
		toast = jest.fn();
		formSubmit = jest.fn();
		HTMLFormElement.prototype.submit = formSubmit;
	} );

	afterEach( () => {
		$( document ).off();
		document.body.innerHTML = '';
		delete window.AOUWAL_DEPLOY;
		delete window.AOUWAL_UI;
	} );

	it( 'locks saving when a connection value changes', async () => {
		fixture();
		load( () => undefined );
		await ready();

		$( '#aouwal_github_owner' ).val( 'other' ).trigger( 'input' );

		expect( $( '#aouwal-deploy-save' ).prop( 'disabled' ) ).toBe( true );
		expect( $( '#aouwal-deploy-save-hint' ).text() ).toBe( i18n.locked );
	} );

	it( 'follows the enabled checkbox in the status pill', async () => {
		fixture();
		load( () => undefined );
		await ready();

		const enabled = document.getElementById( 'aouwal_github_enabled' );
		enabled.checked = true;
		$( enabled ).trigger( 'change' );

		expect( $( '#aouwal-deploy-status' ).text() ).toBe( i18n.enabled );
		expect( $( '#aouwal-deploy-status' ).attr( 'class' ) ).toContain( 'is-on' );

		enabled.checked = false;
		$( enabled ).trigger( 'change' );

		expect( $( '#aouwal-deploy-status' ).text() ).toBe( i18n.off );
	} );

	it( 'tests the target, unlocks saving and updates the status', async () => {
		fixture();
		const calls = load( () => ( {
			success: true,
			data: {
				results: [ { ok: true, message: 'Read and write access verified.' } ],
				status: { label: 'Enabled', state: 'on' },
			},
		} ) );
		await ready();

		$( '.aouwal-deploy-test-target' ).trigger( 'click' );

		const payload = posted( calls, 'aouwal_deploy_test' );
		expect( payload ).toBeDefined();
		expect( payload.target ).toBe( 'github' );
		expect( payload.nonce ).toBe( 'nonce' );
		expect( typeof payload.form ).toBe( 'string' );

		expect( $( '.aouwal-deploy-test-result' ).text() ).toBe( 'Read and write access verified.' );
		expect( $( '.aouwal-deploy-test-result' ).attr( 'class' ) ).toContain( 'is-success' );
		expect( $( '#aouwal-deploy-save' ).prop( 'disabled' ) ).toBe( false );
		expect( $( '#aouwal-deploy-status' ).text() ).toBe( 'Enabled' );
		expect( $( '.aouwal-deploy-test-target' ).prop( 'disabled' ) ).toBe( false );
	} );

	it( 'keeps saving locked when the connection test fails', async () => {
		fixture();
		load( () => ( {
			success: true,
			data: { results: [ { ok: false, message: 'Bad credentials' } ] },
		} ) );
		await ready();

		$( '.aouwal-deploy-test-target' ).trigger( 'click' );

		expect( $( '.aouwal-deploy-test-result' ).text() ).toBe( 'Bad credentials' );
		expect( $( '.aouwal-deploy-test-result' ).attr( 'class' ) ).toContain( 'is-error' );
		expect( $( '#aouwal-deploy-save' ).prop( 'disabled' ) ).toBe( true );
		expect( $( '#aouwal-deploy-save-hint' ).text() ).toBe( i18n.testFail );
	} );

	it( 'reports a transport failure from the connection test', async () => {
		fixture();
		load( () => undefined );
		$.post = jest.fn( () => {
			const chain = {
				done: () => chain,
				fail: ( callback ) => {
					callback();
					return chain;
				},
				always: ( callback ) => {
					callback();
					return chain;
				},
			};
			return chain;
		} );
		await ready();

		$( '.aouwal-deploy-test-target' ).trigger( 'click' );

		expect( $( '.aouwal-deploy-test-result' ).text() ).toBe( i18n.error );
		expect( $( '.aouwal-deploy-test-result' ).attr( 'class' ) ).toContain( 'is-error' );
		expect( $( '.aouwal-deploy-test-target' ).prop( 'disabled' ) ).toBe( false );
	} );

	it( 'loads the repositories, verifies the selection and saves it', async () => {
		fixture();
		const calls = load( ( data ) => {
			if ( 'aouwal_deploy_github_account' === data.action ) {
				return {
					success: true,
					data: {
						login: 'me',
						repos: [
							{ full_name: 'other/one', private: false, default_branch: 'main', can_push: true },
							{ full_name: 'me/two', private: true, default_branch: 'dev', can_push: true },
						],
					},
				};
			}
			return {
				success: true,
				data: { results: [ { ok: true, message: 'Connected.' } ], status: { label: 'Enabled', state: 'on' } },
			};
		} );
		await ready();

		$( '.aouwal-deploy-github-check' ).trigger( 'click' );

		const options = Array.from( document.querySelectorAll( '#aouwal_github_repo option' ) ).map( ( option ) => option.value );
		expect( options ).toEqual( [ 'two', 'one' ] );
		expect( $( '#aouwal_github_repo' ).val() ).toBe( 'two' );
		expect( $( '#aouwal_github_owner' ).val() ).toBe( 'me' );
		expect( $( '#aouwal_github_branch' ).val() ).toBe( 'dev' );
		expect( document.querySelector( '#aouwal_github_repo option' ).textContent ).toContain( 'private' );
		expect( $( '#aouwal-github-repo-card' ).prop( 'hidden' ) ).toBe( false );
		expect( $( '.aouwal-github-account-result' ).text() ).toContain( 'Connected as @me.' );
		expect( posted( calls, 'aouwal_deploy_test' ) ).toBeDefined();
		expect( formSubmit ).toHaveBeenCalled();
	} );

	it( 'reports a refused GitHub account check', async () => {
		fixture();
		load( () => ( { success: false, data: { message: 'Bad credentials' } } ) );
		await ready();

		$( '.aouwal-deploy-github-check' ).trigger( 'click' );

		expect( $( '.aouwal-github-account-result' ).text() ).toBe( 'Bad credentials' );
		expect( $( '.aouwal-github-account-result' ).attr( 'class' ) ).toContain( 'is-error' );
		expect( $( '.aouwal-deploy-github-check' ).prop( 'disabled' ) ).toBe( false );
	} );

	it( 'keeps a stored repository the token can no longer see', async () => {
		fixture( '', { current: 'gone/repo' } );
		load( ( data ) => ( 'aouwal_deploy_github_account' === data.action
			? { success: true, data: { login: 'me', repos: [ { full_name: 'me/visible', default_branch: 'main' } ] } }
			: undefined ) );
		await ready();

		$( '.aouwal-deploy-github-check' ).trigger( 'click' );

		const options = Array.from( document.querySelectorAll( '#aouwal_github_repo option' ) );
		expect( options[ 0 ].value ).toBe( 'gone/repo' );
		expect( options[ 0 ].textContent ).toContain( 'not in this account' );
		expect( $( '#aouwal_github_repo' ).val() ).toBe( 'gone/repo' );
	} );

	it( 'syncs the owner and branch when another repository is selected', async () => {
		fixture(
			'',
			{ current: 'repo' }
		);
		document.getElementById( 'aouwal_github_repo' ).innerHTML =
			'<option value="repo" data-owner="owner" data-branch="main">owner/repo</option>' +
			'<option value="other" data-owner="team" data-branch="release">team/other</option>';

		const calls = load( () => ( {
			success: true,
			data: { results: [ { ok: true, message: 'ok' } ] },
		} ) );
		await ready();

		$( '#aouwal_github_repo' ).val( 'other' ).trigger( 'change' );

		expect( $( '#aouwal_github_owner' ).val() ).toBe( 'team' );
		expect( $( '#aouwal_github_branch' ).val() ).toBe( 'release' );
		expect( posted( calls, 'aouwal_deploy_test' ) ).toBeDefined();

		// Changing the branch re-verifies the connection as well.
		calls.length = 0;
		$( '#aouwal_github_branch' ).val( 'next' ).trigger( 'change' );
		expect( posted( calls, 'aouwal_deploy_test' ) ).toBeDefined();
	} );

	it( 'only enables pruning inside a repository folder', async () => {
		fixture();
		load( () => undefined );
		await ready();

		expect( $( '#aouwal_github_prune' ).prop( 'disabled' ) ).toBe( true );

		$( '#aouwal_github_path' ).val( 'docs/site' ).trigger( 'input' );
		expect( $( '#aouwal_github_prune' ).prop( 'disabled' ) ).toBe( false );

		$( '#aouwal_github_path' ).val( '  ' ).trigger( 'input' );
		expect( $( '#aouwal_github_prune' ).prop( 'disabled' ) ).toBe( true );
	} );

	it( 'fills the Cloudflare projects and opens step two', async () => {
		fixture();
		const calls = load( ( data ) => {
			if ( 'aouwal_deploy_cloudflare_account' === data.action ) {
				return { success: true, data: { account: 'acc', projects: [ { name: 'proj' }, { name: 'git-proj', git: true } ] } };
			}
			return { success: true, data: { results: [ { ok: true, message: 'ok' } ] } };
		} );
		await ready();

		$( '.aouwal-deploy-cloudflare-check' ).trigger( 'click' );

		const options = Array.from( document.querySelectorAll( '#aouwal_cloudflare_project option' ) ).map( ( option ) => option.value );
		expect( options ).toEqual( [ 'proj', 'git-proj' ] );
		expect( document.querySelectorAll( '#aouwal_cloudflare_project option' )[ 1 ].textContent ).toContain( 'connected to Git' );
		expect( $( '#aouwal-cloudflare-step-two' ).prop( 'hidden' ) ).toBe( false );
		expect( $( '.aouwal-cloudflare-account-result' ).text() ).toContain( 'Connected to acc.' );

		// Changing the production branch or the project re-verifies it.
		calls.length = 0;
		$( '#aouwal_cloudflare_branch' ).val( 'preview' ).trigger( 'change' );
		expect( posted( calls, 'aouwal_deploy_test' ) ).toBeDefined();

		calls.length = 0;
		$( '#aouwal_cloudflare_project' ).val( 'git-proj' ).trigger( 'change' );
		expect( posted( calls, 'aouwal_deploy_test' ) ).toBeDefined();
	} );

	it( 'switches the Cloudflare project field to manual entry and back', async () => {
		fixture();
		load( () => undefined );
		await ready();

		const select = () => $( '#aouwal_cloudflare_project' );
		const manual = () => $( '#aouwal_cloudflare_project_manual' );

		$( '.aouwal-cloudflare-project-toggle' ).trigger( 'click' );

		expect( manual().prop( 'hidden' ) ).toBe( false );
		expect( select().prop( 'hidden' ) ).toBe( true );
		expect( select().prop( 'disabled' ) ).toBe( true );

		manual().val( 'custom-project' );
		$( '.aouwal-cloudflare-project-toggle' ).trigger( 'click' );

		expect( select().prop( 'hidden' ) ).toBe( false );
		expect( select().val() ).toBe( 'custom-project' );
		expect( manual().prop( 'hidden' ) ).toBe( true );
	} );

	it( 'rejects a bare Netlify site name', async () => {
		fixture();
		load( () => undefined );
		await ready();

		$( '#aouwal_netlify_site_manual' ).val( 'my-site' ).trigger( 'change' );

		expect( $( '.aouwal-deploy-test-result' ).text() ).toContain( 'Enter the Site ID or the full domain' );
		expect( $( '.aouwal-deploy-test-result' ).attr( 'class' ) ).toContain( 'is-error' );
		expect( $( '#aouwal-deploy-save' ).prop( 'disabled' ) ).toBe( true );
	} );

	it( 'deploys the finished export after confirmation', async () => {
		fixture( '<button class="aouwal-deploy-target" data-job="job-1" data-target="github" type="button">Deploy to GitHub</button>' );
		const calls = load( () => ( {
			success: true,
			data: {
				results: [ { ok: true, message: 'Deployment complete.' } ],
				status: { label: 'Enabled', state: 'on' },
			},
		} ) );
		await ready();

		$( '.aouwal-deploy-target' ).trigger( 'click' );

		expect( window.confirm ).toHaveBeenCalledWith( 'Deploy to GitHub now?' );
		expect( posted( calls, 'aouwal_deploy_run' ) ).toEqual( {
			action: 'aouwal_deploy_run',
			nonce: 'nonce',
			job_id: 'job-1',
			target: 'github',
		} );
		expect( $( '#aouwal-deploy-result' ).text() ).toContain( 'Deployment complete.' );
		expect( $( '#aouwal-deploy-result .notice' ).attr( 'class' ) ).toContain( 'notice-success' );
		expect( $( '#aouwal-deploy-result .aouwal-deploy-run-summary' ).text() ).toBe( 'Deployment complete' );
		expect( $( '#aouwal-deploy-progress-panel' ).prop( 'hidden' ) ).toBe( false );
		expect( $( '#aouwal-deploy-progress' ).attr( 'class' ) ).toContain( 'is-done' );
		expect( $( '#aouwal-deploy-progress-bar' ).css( 'width' ) ).toBe( '100%' );
		expect( $( '#aouwal-deploy-progress-label' ).text() ).toBe( 'Deployment complete' );
		expect( $( '#aouwal-deploy-spinner' ).attr( 'class' ) || '' ).not.toContain( 'is-active' );
	} );

	it( 'polls deployment progress while the upload is running', async () => {
		fixture( '<button class="aouwal-deploy-target" data-job="job-4" data-target="github" type="button">Deploy to GitHub</button>' );
		load( () => undefined );
		await ready();

		let deployChain = null;
		const polled    = [];
		$.post = jest.fn( ( url, data ) => {
			if ( 'aouwal_deploy_run' === data.action ) {
				deployChain = {
					done( callback ) {
						this.doneCb = callback;
						return this;
					},
					fail() {
						return this;
					},
					always() {
						return this;
					},
				};
				return deployChain;
			}
			polled.push( data );
			const chain = {
				done( callback ) {
					callback( {
						success: true,
						data: { progress: { state: 'running', percent: 48, message: 'Uploading changes to GitHub: 16 of 33 files…' } },
					} );
					return chain;
				},
				fail() {
					return chain;
				},
				always( callback ) {
					if ( callback ) {
						callback();
					}
					return chain;
				},
			};
			return chain;
		} );

		$( '.aouwal-deploy-target' ).trigger( 'click' );

		// Wait for the first poll (400 ms) so the running record is rendered.
		await new Promise( ( resolve ) => setTimeout( resolve, 450 ) );

		expect( posted( polled, 'aouwal_deploy_progress' ) ).toEqual( {
			action: 'aouwal_deploy_progress',
			nonce: 'nonce',
			job_id: 'job-4',
		} );
		expect( $( '#aouwal-deploy-progress-label' ).text() ).toBe( 'Uploading changes to GitHub: 16 of 33 files…' );
		expect( $( '#aouwal-deploy-progress' ).attr( 'class' ) ).toContain( 'is-waiting' );
		expect( $( '#aouwal-deploy-progress-bar' ).css( 'width' ) ).toBe( '48%' );

		// Finish the deploy so the polling loop stops.
		deployChain.doneCb( {
			success: true,
			data: { results: [ { target: 'github', ok: true, message: 'Deployment complete.' } ] },
		} );
		expect( $( '#aouwal-deploy-progress' ).attr( 'class' ) ).toContain( 'is-done' );
	} );

	it( 'shows the failure state on the progress bar when a deploy fails', async () => {
		fixture( '<button class="aouwal-deploy-target" data-job="job-3" data-target="github" type="button">Deploy to GitHub</button>' );
		load( () => ( {
			success: true,
			data: {
				results: [ { target: 'github', ok: false, message: 'Bad credentials' } ],
			},
		} ) );
		await ready();

		$( '.aouwal-deploy-target' ).trigger( 'click' );

		expect( $( '#aouwal-deploy-result' ).text() ).toContain( 'Deployment failed' );
		expect( $( '#aouwal-deploy-result' ).text() ).toContain( 'Bad credentials' );
		expect( $( '#aouwal-deploy-result .notice' ).attr( 'class' ) ).toContain( 'notice-error' );
		expect( $( '#aouwal-deploy-progress' ).attr( 'class' ) ).toContain( 'is-error' );
		expect( $( '#aouwal-deploy-progress-label' ).text() ).toBe( 'Deployment failed' );
	} );

	it( 'reports a refused deployment', async () => {
		fixture( '<button class="aouwal-deploy-target" data-job="job-2" data-target="netlify" type="button">Deploy to Netlify</button>' );
		load( () => ( { success: false, data: { message: 'The token was rejected.' } } ) );
		await ready();

		$( '.aouwal-deploy-target' ).trigger( 'click' );

		expect( $( '#aouwal-deploy-result' ).text() ).toBe( 'The token was rejected.' );
		expect( $( '#aouwal-deploy-result .notice' ).attr( 'class' ) ).toContain( 'notice-error' );
	} );

	it( 'copies server rules and confirms with a toast', async () => {
		fixture(
			'<textarea id="nginx-rules">try_files $uri $uri/ =404;</textarea>' +
				'<button class="aouwal-copy" data-target="nginx-rules" type="button">Copy</button>'
		);

		const writeText = jest.fn().mockResolvedValue( undefined );
		Object.defineProperty( navigator, 'clipboard', { value: { writeText }, configurable: true } );

		load( () => undefined );
		await ready();

		$( '.aouwal-copy' ).trigger( 'click' );
		await Promise.resolve();

		expect( writeText ).toHaveBeenCalledWith( 'try_files $uri $uri/ =404;' );
		expect( $( '.aouwal-copy' ).text() ).toBe( i18n.copied );
		expect( toast ).toHaveBeenCalledWith( i18n.copied, 'success', 2500 );
	} );

	it( 'toggles the overview deploy panel', async () => {
		fixture();
		load( () => undefined );
		await ready();

		const panel = $( '#aouwal-overview-deploy-panel' );
		expect( panel.prop( 'hidden' ) ).toBe( true );

		$( '.aouwal-overview-deploy-toggle' ).trigger( 'click' );

		expect( panel.prop( 'hidden' ) ).toBe( false );
		expect( $( '.aouwal-overview-deploy-toggle' ).attr( 'aria-expanded' ) ).toBe( 'true' );
	} );

	it( 'reveals the credential fields for each provider', async () => {
		fixture(
			'<button class="aouwal-github-change-credentials" type="button"></button>' +
				'<div id="aouwal-github-credentials" hidden></div>' +
				'<div id="aouwal-github-credentials-actions" hidden></div>' +
				'<div id="aouwal-github-credentials-summary"></div>' +
				'<input id="aouwal_github_token" />' +
				'<button class="aouwal-cloudflare-change-credentials" type="button"></button>' +
				'<div id="aouwal-cloudflare-credentials" hidden></div>' +
				'<div id="aouwal-cloudflare-credentials-actions" hidden></div>' +
				'<div id="aouwal-cloudflare-credentials-summary"></div>' +
				'<input id="aouwal_cloudflare_token" />' +
				'<button class="aouwal-netlify-change-credentials" type="button"></button>' +
				'<div id="aouwal-netlify-credentials" hidden></div>' +
				'<div id="aouwal-netlify-credentials-actions" hidden></div>' +
				'<div id="aouwal-netlify-credentials-summary"></div>' +
				'<input id="aouwal_netlify_token" />'
		);
		load( () => undefined );
		await ready();

		$( '.aouwal-github-change-credentials' ).trigger( 'click' );
		expect( $( '#aouwal-github-credentials' ).prop( 'hidden' ) ).toBe( false );
		expect( $( '#aouwal-github-credentials-summary' ).prop( 'hidden' ) ).toBe( true );

		$( '.aouwal-cloudflare-change-credentials' ).trigger( 'click' );
		expect( $( '#aouwal-cloudflare-credentials' ).prop( 'hidden' ) ).toBe( false );
		expect( $( '#aouwal-cloudflare-credentials-summary' ).prop( 'hidden' ) ).toBe( true );

		$( '.aouwal-netlify-change-credentials' ).trigger( 'click' );
		expect( $( '#aouwal-netlify-credentials' ).prop( 'hidden' ) ).toBe( false );
		expect( $( '#aouwal-netlify-credentials-summary' ).prop( 'hidden' ) ).toBe( true );
	} );

	it( 'loads the Netlify sites and verifies the selection', async () => {
		fixture();
		const calls = load( ( data ) => {
			if ( 'aouwal_deploy_netlify_account' === data.action ) {
				return {
					success: true,
					data: { sites: [ { id: 'abc123', name: 'Site One', url: 'https://site1.netlify.app' } ] },
				};
			}
			return { success: true, data: { results: [ { ok: true, message: 'ok' } ] } };
		} );
		await ready();

		$( '.aouwal-deploy-netlify-check' ).trigger( 'click' );

		const options = Array.from( document.querySelectorAll( '#aouwal_netlify_site_id option' ) );
		expect( options ).toHaveLength( 1 );
		expect( options[ 0 ].value ).toBe( 'abc123' );
		expect( options[ 0 ].textContent ).toContain( 'site1.netlify.app' );
		expect( $( '#aouwal-netlify-step-two' ).prop( 'hidden' ) ).toBe( false );
		expect( $( '.aouwal-netlify-account-result' ).text() ).toContain( '1 sites loaded.' );

		// Selecting the site verifies it.
		calls.length = 0;
		$( '#aouwal_netlify_site_id' ).trigger( 'change' );
		expect( posted( calls, 'aouwal_deploy_test' ) ).toBeDefined();
	} );

	it( 'switches the Netlify site field to manual entry and back', async () => {
		fixture();
		document.getElementById( 'aouwal_netlify_site_id' ).innerHTML = '<option value="abc123">Site One · site1.netlify.app</option>';
		$( '#aouwal_netlify_site_manual' ).prop( 'hidden', true ).prop( 'disabled', true );

		load( () => ( { success: true, data: { results: [ { ok: true, message: 'ok' } ] } } ) );
		await ready();

		$( '.aouwal-netlify-site-toggle' ).trigger( 'click' );
		expect( $( '#aouwal_netlify_site_manual' ).prop( 'hidden' ) ).toBe( false );
		expect( $( '#aouwal_netlify_site_id' ).prop( 'hidden' ) ).toBe( true );

		$( '#aouwal_netlify_site_manual' ).val( 'my-site.netlify.app' ).trigger( 'change' );
		$( '.aouwal-netlify-site-toggle' ).trigger( 'click' );

		expect( $( '#aouwal_netlify_site_id' ).prop( 'hidden' ) ).toBe( false );
		expect( $( '#aouwal_netlify_site_id' ).val() ).toBe( 'my-site.netlify.app' );
		expect( $( '#aouwal_netlify_site_manual' ).prop( 'hidden' ) ).toBe( true );
	} );

	it( 'accepts owner/repository in the manual repository field', async () => {
		fixture();
		$( '#aouwal_github_repo_manual' ).prop( 'hidden', true ).prop( 'disabled', true );

		load( () => ( { success: true, data: { results: [ { ok: true, message: 'ok' } ] } } ) );
		await ready();

		$( '.aouwal-github-repo-toggle' ).trigger( 'click' );
		expect( $( '#aouwal_github_repo_manual' ).prop( 'hidden' ) ).toBe( false );

		$( '#aouwal_github_repo_manual' ).val( 'team/manual-repo' ).trigger( 'change' );
		expect( $( '#aouwal_github_owner' ).val() ).toBe( 'team' );
		expect( $( '#aouwal_github_repo_manual' ).val() ).toBe( 'manual-repo' );

		$( '.aouwal-github-repo-toggle' ).trigger( 'click' );
		expect( $( '#aouwal_github_repo' ).prop( 'hidden' ) ).toBe( false );
		expect( $( '#aouwal_github_repo' ).val() ).toBe( 'manual-repo' );
		expect( $( '#aouwal_github_repo_manual' ).prop( 'hidden' ) ).toBe( true );
	} );
} );
