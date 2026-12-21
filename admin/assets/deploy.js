/* global jQuery */
( function ( $ ) {
	'use strict';

	var cfg  = window.AOUWAL_DEPLOY || {};
	var i18n = cfg.i18n || {};

	function fmt( template, value ) {
		return String( template || '' ).replace( '%s', value );
	}

	function show( text, ok ) {
		var $box = $( '#aouwal-deploy-result' );
		$box.empty();
		if ( ! text ) {
			return;
		}
		$( '<div>' )
			.addClass( 'notice inline ' + ( ok ? 'notice-success' : 'notice-error' ) )
			.append( $( '<p>' ).text( text ) )
			.appendTo( $box );
	}

	function showResults( results ) {
		var $box = $( '#aouwal-deploy-result' );
		var rows = results || [];
		var ok   = rows.length > 0;

		rows.forEach( function ( row ) {
			if ( row && ! row.ok ) {
				ok = false;
			}
		} );

		$box.empty();
		if ( ! rows.length ) {
			return;
		}

		var $notice = $( '<div>' )
			.addClass( 'notice inline aouwal-deploy-run-result ' + ( ok ? 'notice-success' : 'notice-error' ) )
			.attr( 'role', 'status' )
			.appendTo( $box );

		$( '<p>' )
			.addClass( 'aouwal-deploy-run-summary' )
			.append(
				$( '<strong>' ).text(
					ok ? ( i18n.complete || 'Deployment complete' ) : ( i18n.deployFailed || 'Deployment failed' )
				)
			)
			.appendTo( $notice );

		var $list = $( '<ul>' ).addClass( 'aouwal-deploy-run-list' ).appendTo( $notice );
		rows.forEach( function ( row ) {
			if ( ! row ) {
				return;
			}
			var $item = $( '<li>' ).addClass( row.ok ? 'is-ok' : 'is-error' );
			$( '<span>' ).addClass( 'aouwal-deploy-run-mark' ).attr( 'aria-hidden', 'true' ).text( row.ok ? '✓' : '✗' ).appendTo( $item );
			if ( row.target ) {
				var names  = { github: 'GitHub', cloudflare: 'Cloudflare Pages', netlify: 'Netlify' };
				var raw    = String( row.target );
				var target = names[ raw ] || ( raw.charAt( 0 ).toUpperCase() + raw.slice( 1 ) );
				$( '<strong>' ).text( target + ': ' ).appendTo( $item );
			}
			$( '<span>' ).text( row.message || '' ).appendTo( $item );
			if ( row.url ) {
				$item.append( ' ' );
				$( '<a>' )
					.attr( { href: row.url, target: '_blank', rel: 'noopener noreferrer' } )
					.text( i18n.viewCommit || 'View commit' )
					.appendTo( $item );
			}
			$list.append( $item );
		} );
	}

	function busy( busyState ) {
		$( '#aouwal-deploy-spinner' ).toggleClass( 'is-active', busyState );
	}

	/* Progress bar for a deployment run, polled while the upload is in flight. */
	function runProgress( percent, label, state ) {
		var $wrap  = $( '#aouwal-deploy-progress' );
		var $panel = $( '#aouwal-deploy-progress-panel' );
		if ( ! $wrap.length ) {
			return;
		}
		if ( $panel.length ) {
			$panel.prop( 'hidden', false );
		}
		$wrap
			.prop( 'hidden', false )
			.removeClass( 'is-waiting is-done is-error' )
			.addClass( 'waiting' === state ? 'is-waiting' : ( 'done' === state ? 'is-done' : 'is-error' ) );
		$( '#aouwal-deploy-progress-bar' ).css( 'width', Math.max( 2, Math.min( 100, percent ) ) + '%' );
		$( '#aouwal-deploy-progress-label' ).text( label || '' );
	}

	// Saving is only allowed for values a connection test verified.
	function lockSave( locked, message ) {
		$( '#aouwal-deploy-save' ).prop( 'disabled', !! locked );
		if ( message ) {
			$( '#aouwal-deploy-save-hint' ).text( message );
		}
	}

	function setStatus( status ) {
		if ( ! status || ! status.label ) {
			return;
		}
		$( '#aouwal-deploy-status' )
			.attr( 'class', 'aouwal-deploy-status is-' + ( status.state || 'off' ) )
			.text( status.label );
	}

	/* Progress bar for the GitHub check, which makes several requests. */
	function progress( percent, label, state ) {
		var $wrap = $( '#aouwal-github-progress' );
		if ( ! $wrap.length ) {
			return;
		}
		$wrap.prop( 'hidden', false ).removeClass( 'is-waiting is-done is-error' );
		if ( state ) {
			$wrap.addClass( 'is-' + state );
		}
		$( '#aouwal-github-progress-bar' ).css( 'width', Math.max( 0, Math.min( 100, percent ) ) + '%' );
		$( '#aouwal-github-progress-label' ).text( label || '' );
	}

	function progressWaiting( percent, label ) {
		progress( percent, label, 'waiting' );
	}

	function progressDone( label ) {
		progress( 100, label, 'done' );
	}

	// The result box already prints the failure text, so the bar turns red
	// without repeating the same sentence underneath it.
	function progressError() {
		progress( 100, '', 'error' );
	}

	function repoSelect() {
		return $( '#aouwal_github_repo' );
	}

	// The owner field and the branch follow the selected repository.
	function syncRepoFields() {
		var $opt = repoSelect().find( 'option:selected' );
		if ( ! $opt.length ) {
			return;
		}
		var branch = $opt.attr( 'data-branch' );
		if ( branch ) {
			$( '#aouwal_github_branch' ).val( branch );
		}
		var owner = $opt.attr( 'data-owner' );
		if ( owner ) {
			$( '#aouwal_github_owner' ).val( owner );
		}
	}

	// Fill the repository dropdown, keeping a stored repository that the token
	// can no longer see so the form never silently changes its value.
	//
	// A token also sees repositories owned by other people, so a repository of
	// the account itself is listed first and selected by default. Deploying
	// into a repository that belongs to someone else has to be a deliberate
	// choice, never the value a form lands on by itself.
	function fillRepos( repos, current, login ) {
		var $select = repoSelect();
		if ( ! $select.length ) {
			return 0;
		}

		$select.empty();

		if ( ! repos.length ) {
			$( '<option>' ).val( current || '' ).text( i18n.noRepos || 'No repository found for this token.' ).appendTo( $select );
			return 0;
		}

		login = String( login || '' ).toLowerCase();

		var own = [];
		var rest = [];
		repos.forEach( function ( repo ) {
			var owner = String( repo.full_name ).split( '/' )[ 0 ].toLowerCase();
			( login && owner === login ? own : rest ).push( repo );
		} );

		var ordered = own.concat( rest );
		var found   = false;

		ordered.forEach( function ( repo ) {
			var parts = String( repo.full_name ).split( '/' );
			var owner = parts.length > 1 ? parts.shift() : '';
			var name  = parts.join( '/' );

			if ( name === current ) {
				found = true;
			}

			var label = repo.full_name;
			if ( repo.private ) {
				label += ' · ' + ( i18n.repoPrivate || 'private' );
			}
			if ( ! repo.can_push ) {
				label += ' · ' + ( i18n.repoReadOnly || 'read only' );
			}

			$( '<option>' )
				.val( name )
				.text( label )
				.attr( 'data-owner', owner )
				.attr( 'data-branch', repo.default_branch || 'main' )
				.appendTo( $select );
		} );

		if ( current && ! found ) {
			$( '<option>' ).val( current ).text( current + ' · ' + ( i18n.repoMissing || 'not in this account' ) ).prependTo( $select );
		}

		if ( current ) {
			$select.val( current );
		}
		if ( ! $select.val() ) {
			$select.prop( 'selectedIndex', 0 );
		}

		// Only adopt the repository defaults when no repository was stored.
		// On a reload the saved owner and branch must survive, otherwise a
		// custom branch would silently snap back to the repository default.
		if ( ! current ) {
			syncRepoFields();
		}

		return repos.length;
	}

	function testBox( $scope ) {
		if ( $scope && $scope.length ) {
			var $local = $scope.find( '.aouwal-deploy-test-result' ).first();
			if ( $local.length ) {
				return $local;
			}
		}
		var $step = $( '#aouwal-github-repo-card, #aouwal-cloudflare-step-two, #aouwal-netlify-step-two' );
		var $box  = $step.find( '.aouwal-deploy-test-result' );
		return $box.length ? $box.first() : $( '.aouwal-deploy-test-result' ).first();
	}

	function runTest( $btn, onDone ) {
		var $form  = $btn && $btn.length ? $btn.closest( 'form' ) : $( 'form.aouwal-deploy-target-form' );
		var target = ( $btn && $btn.attr( 'data-target' ) ) || $form.attr( 'data-target' ) || cfg.activeTarget;
		var $box   = testBox( $btn && $btn.length ? $btn.closest( 'section' ) : null );
		if ( ! target ) {
			return;
		}

		if ( $btn && $btn.length ) {
			$btn.prop( 'disabled', true );
		}
		lockSave( true );
		$box.removeClass( 'is-success is-error' ).addClass( 'is-testing' ).text( i18n.testing || 'Testing connection…' );

		$.post( cfg.ajaxUrl, {
			action: 'aouwal_deploy_test',
			nonce: cfg.nonce,
			target: target,
			// The saved-target button checks the stored option, not whatever is
			// currently typed, so a half-edited form cannot be reported as
			// verified. The first-time check still posts the form.
			form: ( $btn && $btn.length && $btn.data( 'saved' ) ) ? '' : ( $form.length ? $form.serialize() : '' )
		} ).done( function ( response ) {
			var data = response && response.data ? response.data : {};
			var row  = data.results && data.results.length ? data.results[ 0 ] : null;
			if ( row ) {
				$box
					.removeClass( 'is-testing' )
					.addClass( row.ok ? 'is-success' : 'is-error' )
					.text( row.message || ( row.ok ? ( i18n.tested || 'Connected.' ) : ( i18n.testFail || 'Failed.' ) ) );
				lockSave( ! row.ok, row.ok ? ( i18n.tested || 'Connection verified.' ) : ( i18n.testFail || 'The connection test failed.' ) );
				setStatus( data.status );
				if ( onDone ) {
					onDone( !! row.ok, row.message || '' );
				}
				return;
			}
			$box
				.removeClass( 'is-testing' )
				.addClass( 'is-error' )
				.text( data.message || i18n.testFail || 'Failed.' );
			if ( onDone ) {
				onDone( false, data.message || '' );
			}
		} ).fail( function () {
			$box.removeClass( 'is-testing' ).addClass( 'is-error' ).text( i18n.error || 'The request did not reach the server.' );
			if ( onDone ) {
				onDone( false, i18n.error || '' );
			}
		} ).always( function () {
			if ( $btn && $btn.length ) {
				$btn.prop( 'disabled', false );
			}
		} );
	}

	// Verify the repository that is currently selected.
	function verifyRepo( onDone ) {
		var repo = repoSelect().val();
		if ( ! repo ) {
			return;
		}
		progressWaiting( 70, fmt( i18n.verifying || 'Verifying %s…', repo ) );
		runTest( null, function ( ok, message ) {
			if ( ok ) {
				progressDone( i18n.ready || 'Ready to save.' );
				if ( onDone ) {
					onDone();
				}
			} else {
				progressError( message || i18n.testFail || 'The connection test failed.' );
			}
		} );
	}

	// A successful check is the confirmation: save without asking for a click.
	var autoSaving = false;

	function autoSave() {
		var $form = $( 'form.aouwal-deploy-target-form' );
		var $save = $( '#aouwal-deploy-save' );
		if ( autoSaving || ! $form.length || ! hasStepTwo() || ! $save.length || $save.prop( 'disabled' ) ) {
			return;
		}
		autoSaving = true;
		$form[0].submit();
	}

	function hasStepTwo() {
		return $( '#aouwal-github-repo-card, #aouwal-cloudflare-step-two, #aouwal-netlify-step-two' ).length > 0;
	}

	// Reopen the credential fields after they were verified once.
	function revealCredentials() {
		$( '#aouwal-github-credentials' ).prop( 'hidden', false );
		$( '#aouwal-github-credentials-actions' ).prop( 'hidden', false );
		$( '#aouwal-github-credentials-summary' ).prop( 'hidden', true );
	}

	$( function () {
		$( document ).on( 'change', 'form.aouwal-deploy-target-form input[type="checkbox"][id$="_enabled"]', function () {
			var $status = $( '#aouwal-deploy-status' );
			if ( ! $status.length ) {
				return;
			}
			var state = this.checked ? 'on' : 'off';
			$status
				.attr( 'class', 'aouwal-deploy-status is-' + state )
				.text( this.checked ? ( i18n.enabled || 'Enabled' ) : ( i18n.off || 'Off' ) );
		} );

		// Editing a connection value invalidates the result of the last test.
		// Other fields (message, folder, options) do not affect the test, so
		// they must not lock saving.
		$( document ).on( 'input change', 'form.aouwal-deploy-target-form .aouwal-connection-field', function () {
			lockSave( true, i18n.locked || 'Run Test connection to enable saving.' );
		} );

		$( document ).on( 'click', '.aouwal-deploy-test-target', function () {
			runTest( $( this ) );
		} );

		// Step 1: verify the account and load its repositories.
		$( document ).on( 'click', '.aouwal-deploy-github-check', function () {
			var $btn  = $( this );
			var $form = $btn.closest( 'form' );
			var $box  = $( '.aouwal-github-account-result' ).first();

			$btn.prop( 'disabled', true );
			$( '#aouwal-github-check-spinner' ).addClass( 'is-active' );
			$box.removeClass( 'is-success is-error' ).empty();
			progressWaiting( 10, i18n.checking || 'Checking your GitHub account…' );

			$.post( cfg.ajaxUrl, {
				action: 'aouwal_deploy_github_account',
				nonce: cfg.nonce,
				form: $form.serialize()
			} ).done( function ( response ) {
				var data = response && response.data ? response.data : {};
				if ( ! response || ! response.success ) {
					$box.addClass( 'is-error' ).text( data.message || i18n.failed || 'Failed.' );
					progressError( data.message || i18n.failed || 'Failed.' );
					return;
				}

				var repos = data.repos || [];
				var login = data.login || '';
				var $owner = $( '#aouwal_github_owner' );

				if ( $owner.length && ! $owner.val() && login ) {
					$owner.val( login );
				}

				var count = fillRepos( repos, repoSelect().attr( 'data-current' ) || '', login );
				$( '#aouwal-github-repo-card' ).prop( 'hidden', false );

				if ( ! count ) {
					$box.addClass( 'is-error' ).text( i18n.noRepos || 'No repository found for this token.' );
					progressError( i18n.noRepos || 'No repository found for this token.' );
					return;
				}

				$box
					.addClass( 'is-success' )
					.text( fmt( i18n.accountOk || 'Connected as @%s.', login ) + ' ' + fmt( i18n.reposFound || '%s repositories loaded.', count ) );
				// Credentials are proven, so save them and let the card collapse.
				verifyRepo( autoSave );
			} ).fail( function () {
				$box.addClass( 'is-error' ).text( i18n.error || 'The request did not reach the server.' );
				progressError( i18n.error || 'The request did not reach the server.' );
			} ).always( function () {
				$btn.prop( 'disabled', false );
				$( '#aouwal-github-check-spinner' ).removeClass( 'is-active' );
			} );
		} );

		// Picking another repository re-verifies it and saves just that change.
		$( document ).on( 'change', '#aouwal_github_repo', function () {
			syncRepoFields();
			verifyRepo( autoSave );
		} );

		// A new branch name is verified and saved the same way.
		$( document ).on( 'change', '#aouwal_github_branch', function () {
			if ( repoSelect().val() ) {
				verifyRepo( autoSave );
			}
		} );

		// The verified credentials collapse into one line; this reopens them.
		$( document ).on( 'click', '.aouwal-github-change-credentials', function () {
			revealCredentials();
			$( '#aouwal_github_token' ).trigger( 'focus' );
		} );

		// Pruning deletes every remote file the export does not contain, so it
		// only applies inside a repository folder. Mirror the server guard in
		// the form instead of letting a ticked box silently revert on save.
		function syncPrune() {
			var $path  = $( '#aouwal_github_path' );
			var $prune = $( '#aouwal_github_prune' );
			if ( ! $path.length || ! $prune.length ) {
				return;
			}
			$prune.prop( 'disabled', String( $path.val() || '' ).trim() === '' );
		}

		$( document ).on( 'input change', '#aouwal_github_path', syncPrune );
		syncPrune();

		/* Cloudflare ------------------------------------------------------ */

		function cfSelect() {
			return $( '#aouwal_cloudflare_project' );
		}

		function cfProgress( percent, label, state ) {
			var $wrap = $( '#aouwal-cloudflare-progress' );
			var $bar  = $( '#aouwal-cloudflare-progress-bar' );
			var $text = $( '#aouwal-cloudflare-progress-label' );
			if ( ! $wrap.length ) {
				return;
			}
			$wrap
				.prop( 'hidden', false )
				.removeClass( 'is-waiting is-done is-error' )
				.addClass( 'waiting' === state ? 'is-waiting' : ( 'done' === state ? 'is-done' : 'is-error' ) );
			$bar.css( 'width', Math.max( 2, Math.min( 100, percent ) ) + '%' );
			$text.text( label || '' );
		}

		// Fill the project dropdown, keeping a stored project the token cannot
		// see so the form never silently changes its value.
		function fillProjects( projects, current ) {
			var $select = cfSelect();
			if ( ! $select.length ) {
				return 0;
			}

			$select.empty();

			if ( ! projects.length ) {
				$( '<option>' ).val( current || '' ).text( i18n.noProjects || 'No Pages project found for this token.' ).appendTo( $select );
				return 0;
			}

			var found = false;
			projects.forEach( function ( project ) {
				if ( project.name === current ) {
					found = true;
				}
				var label = project.name;
				if ( project.git ) {
					label += ' · ' + ( i18n.projectGit || 'connected to Git' );
				}
				$( '<option>' ).val( project.name ).text( label ).appendTo( $select );
			} );

			if ( current && ! found ) {
				$( '<option>' ).val( current ).text( current + ' · ' + ( i18n.projectMissing || 'not in this account' ) ).prependTo( $select );
			}

			if ( current ) {
				$select.val( current );
			}
			if ( ! $select.val() ) {
				$select.prop( 'selectedIndex', 0 );
			}

			return projects.length;
		}

		function verifyProject( onDone ) {
			var project = cfSelect().val();
			if ( ! project ) {
				return;
			}
			cfProgress( 70, fmt( i18n.verifying || 'Verifying %s…', project ), 'waiting' );
			runTest( null, function ( ok ) {
				if ( ok ) {
					cfProgress( 100, i18n.ready || 'Ready to save.', 'done' );
					if ( onDone ) {
						onDone();
					}
				} else {
					cfProgress( 100, '', 'error' );
				}
			} );
		}

		// Step 1: verify the account and load its Pages projects.
		$( document ).on( 'click', '.aouwal-deploy-cloudflare-check', function () {
			var $btn  = $( this );
			var $form = $btn.closest( 'form' );
			var $box  = $( '.aouwal-cloudflare-account-result' ).first();

			$btn.prop( 'disabled', true );
			$( '#aouwal-cloudflare-check-spinner' ).addClass( 'is-active' );
			$box.removeClass( 'is-success is-error' ).empty();
			cfProgress( 10, i18n.checkingCf || 'Checking your Cloudflare account…', 'waiting' );

			$.post( cfg.ajaxUrl, {
				action: 'aouwal_deploy_cloudflare_account',
				nonce: cfg.nonce,
				form: $form.serialize()
			} ).done( function ( response ) {
				var data = response && response.data ? response.data : {};
				if ( ! response || ! response.success ) {
					$box.addClass( 'is-error' ).text( data.message || i18n.failed || 'Failed.' );
					cfProgress( 100, '', 'error' );
					return;
				}

				var projects = data.projects || [];
				var count    = fillProjects( projects, cfSelect().attr( 'data-current' ) || '' );
				$( '#aouwal-cloudflare-step-two' ).prop( 'hidden', false );

				if ( ! count ) {
					$box.addClass( 'is-error' ).text( i18n.noProjects || 'No Pages project found for this token.' );
					cfProgress( 100, '', 'error' );
					return;
				}

				$box
					.addClass( 'is-success' )
					.text( fmt( i18n.cfOk || 'Connected to %s.', data.account ) + ' ' + fmt( i18n.projectsFound || '%s projects loaded.', count ) );
				verifyProject( autoSave );
			} ).fail( function () {
				$box.addClass( 'is-error' ).text( i18n.error || 'The request did not reach the server.' );
				cfProgress( 100, '', 'error' );
			} ).always( function () {
				$btn.prop( 'disabled', false );
				$( '#aouwal-cloudflare-check-spinner' ).removeClass( 'is-active' );
			} );
		} );

		$( document ).on( 'change', '#aouwal_cloudflare_project', function () {
			verifyProject( autoSave );
		} );

		$( document ).on( 'change', '#aouwal_cloudflare_branch', function () {
			if ( cfSelect().val() ) {
				verifyProject( autoSave );
			}
		} );

		$( document ).on( 'click', '.aouwal-cloudflare-project-toggle', function () {
			var $btn   = $( this );
			var $select = cfSelect();
			var $input = $( '#aouwal_cloudflare_project_manual' );

			if ( $input.prop( 'hidden' ) ) {
				$input
					.val( $select.val() || '' )
					.prop( 'hidden', false )
					.prop( 'disabled', false )
					.trigger( 'focus' );
				$select.prop( 'hidden', true ).prop( 'disabled', true );
				$btn.text( i18n.useList || 'Choose from the list' );
				return;
			}

			var typed = $input.val();
			if ( typed && ! $select.find( 'option' ).filter( function () {
				return this.value === typed;
			} ).length ) {
				$( '<option>' ).val( typed ).text( typed ).prependTo( $select );
			}
			if ( typed ) {
				$select.val( typed );
			}
			$select.prop( 'hidden', false ).prop( 'disabled', false );
			$input.prop( 'hidden', true ).prop( 'disabled', true );
			$btn.text( i18n.typeName || 'Type the project name instead' );

			if ( typed ) {
				verifyProject( autoSave );
			}
		} );

		$( document ).on( 'click', '.aouwal-cloudflare-change-credentials', function () {
			$( '#aouwal-cloudflare-credentials' ).prop( 'hidden', false );
			$( '#aouwal-cloudflare-credentials-actions' ).prop( 'hidden', false );
			$( '#aouwal-cloudflare-credentials-summary' ).prop( 'hidden', true );
			$( '#aouwal_cloudflare_token' ).trigger( 'focus' );
		} );

		// Fill the project dropdown quietly when step 2 is already open.
		var $cfCard = $( '#aouwal-cloudflare-step-two' );
		if ( $cfCard.length && ! $cfCard.prop( 'hidden' ) ) {
			var $cfForm = $cfCard.closest( 'form' );
			if ( '1' === $cfForm.attr( 'data-has-token' ) ) {
				$.post( cfg.ajaxUrl, {
					action: 'aouwal_deploy_cloudflare_account',
					nonce: cfg.nonce,
					form: $cfForm.serialize()
				} ).done( function ( response ) {
					if ( response && response.success && response.data && response.data.projects && response.data.projects.length ) {
						fillProjects( response.data.projects, cfSelect().attr( 'data-current' ) || '' );
					}
				} );
			}
		}

		/* Netlify --------------------------------------------------------- */

		function nfSelect() {
			return $( '#aouwal_netlify_site_id' );
		}

		function nfProgress( percent, label, state ) {
			var $wrap = $( '#aouwal-netlify-progress' );
			var $bar  = $( '#aouwal-netlify-progress-bar' );
			var $text = $( '#aouwal-netlify-progress-label' );
			if ( ! $wrap.length ) {
				return;
			}
			$wrap
				.prop( 'hidden', false )
				.removeClass( 'is-waiting is-done is-error' )
				.addClass( 'waiting' === state ? 'is-waiting' : ( 'done' === state ? 'is-done' : 'is-error' ) );
			$bar.css( 'width', Math.max( 2, Math.min( 100, percent ) ) + '%' );
			$text.text( label || '' );
		}

		function fillSites( sites, current ) {
			var $select = nfSelect();
			if ( ! $select.length ) {
				return 0;
			}

			$select.empty();

			if ( ! sites.length ) {
				$( '<option>' ).val( current || '' ).text( i18n.noSites || 'No Netlify site found for this token.' ).appendTo( $select );
				return 0;
			}

			var found = false;
			sites.forEach( function ( site ) {
				// The API wants the site ID; the name is only the label.
				if ( site.id === current || site.name === current ) {
					found = true;
				}
				$( '<option>' )
					.val( site.id )
					.text( site.name + ( site.url ? ' · ' + site.url.replace( /^https?:\/\//, '' ) : '' ) )
					.attr( 'data-id', site.id )
					.appendTo( $select );
			} );

			if ( current && ! found ) {
				$( '<option>' ).val( current ).text( current + ' · ' + ( i18n.siteMissing || 'not in this account' ) ).prependTo( $select );
			}

			if ( current ) {
				$select.val( current );
			}
			if ( ! $select.val() ) {
				$select.prop( 'selectedIndex', 0 );
			}

			return sites.length;
		}

		function verifySite( onDone ) {
			var site = nfSelect().val();
			if ( ! site ) {
				return;
			}
			nfProgress( 70, fmt( i18n.verifying || 'Verifying %s…', site ), 'waiting' );
			runTest( null, function ( ok ) {
				if ( ok ) {
					nfProgress( 100, i18n.ready || 'Ready to save.', 'done' );
					if ( onDone ) {
						onDone();
					}
				} else {
					nfProgress( 100, '', 'error' );
				}
			} );
		}

		$( document ).on( 'click', '.aouwal-deploy-netlify-check', function () {
			var $btn  = $( this );
			var $form = $btn.closest( 'form' );
			var $box  = $( '.aouwal-netlify-account-result' ).first();

			$btn.prop( 'disabled', true );
			$( '#aouwal-netlify-check-spinner' ).addClass( 'is-active' );
			$box.removeClass( 'is-success is-error' ).empty();
			nfProgress( 10, i18n.checkingNf || 'Checking your Netlify account…', 'waiting' );

			$.post( cfg.ajaxUrl, {
				action: 'aouwal_deploy_netlify_account',
				nonce: cfg.nonce,
				form: $form.serialize()
			} ).done( function ( response ) {
				var data = response && response.data ? response.data : {};
				if ( ! response || ! response.success ) {
					$box.addClass( 'is-error' ).text( data.message || i18n.failed || 'Failed.' );
					nfProgress( 100, '', 'error' );
					return;
				}

				var sites = data.sites || [];
				var count = fillSites( sites, nfSelect().attr( 'data-current' ) || '' );
				$( '#aouwal-netlify-step-two' ).prop( 'hidden', false );

				if ( ! count ) {
					$box.addClass( 'is-error' ).text( i18n.noSites || 'No Netlify site found for this token.' );
					nfProgress( 100, '', 'error' );
					return;
				}

				$box
					.addClass( 'is-success' )
					.text( fmt( i18n.sitesFound || '%s sites loaded.', count ) );
				verifySite( autoSave );
			} ).fail( function () {
				$box.addClass( 'is-error' ).text( i18n.error || 'The request did not reach the server.' );
				nfProgress( 100, '', 'error' );
			} ).always( function () {
				$btn.prop( 'disabled', false );
				$( '#aouwal-netlify-check-spinner' ).removeClass( 'is-active' );
			} );
		} );

		$( document ).on( 'change', '#aouwal_netlify_site_id', function () {
			verifySite( autoSave );
		} );

		// Netlify resolves a site by ID or by its full domain; a bare name
		// returns 404, so ask for one of the two accepted forms instead of
		// guessing.
		$( document ).on( 'change', '#aouwal_netlify_site_manual', function () {
			var $input = $( this );
			var value  = String( $input.val() || '' ).trim();

			if ( ! value ) {
				return;
			}
			if ( /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test( value ) || value.indexOf( '.' ) > -1 ) {
				verifySite( autoSave );
				return;
			}

			// A listed site with that name can be resolved to its ID.
			var match = '';
			nfSelect().find( 'option' ).each( function () {
				if ( String( $( this ).text() ).split( ' · ' )[0] === value ) {
					match = String( $( this ).val() );
				}
			} );

			if ( match ) {
				$input.val( match );
				verifySite( autoSave );
				return;
			}

			var $box = testBox();
			$box.removeClass( 'is-success' ).addClass( 'is-error' ).text(
				i18n.siteIdNeeded || 'Enter the Site ID or the full domain, not the site name. The Site ID is under Site configuration > General, called Project ID there.'
			);
			lockSave( true, i18n.siteIdNeeded || 'Enter the Site ID or the full domain.' );
		} );

		$( document ).on( 'click', '.aouwal-netlify-site-toggle', function () {
			var $btn    = $( this );
			var $select = nfSelect();
			var $input  = $( '#aouwal_netlify_site_manual' );

			if ( $input.prop( 'hidden' ) ) {
				$input
					.val( $select.val() || '' )
					.prop( 'hidden', false )
					.prop( 'disabled', false )
					.trigger( 'focus' );
				$select.prop( 'hidden', true ).prop( 'disabled', true );
				$btn.text( i18n.useList || 'Choose from the list' );
				return;
			}

			var typed = $input.val();
			if ( typed && ! $select.find( 'option' ).filter( function () {
				return this.value === typed;
			} ).length ) {
				$( '<option>' ).val( typed ).text( typed ).prependTo( $select );
			}
			if ( typed ) {
				$select.val( typed );
			}
			$select.prop( 'hidden', false ).prop( 'disabled', false );
			$input.prop( 'hidden', true ).prop( 'disabled', true );
			$btn.text( i18n.typeSite || 'Type the site name or ID instead' );

			if ( typed ) {
				verifySite( autoSave );
			}
		} );

		$( document ).on( 'click', '.aouwal-netlify-change-credentials', function () {
			$( '#aouwal-netlify-credentials' ).prop( 'hidden', false );
			$( '#aouwal-netlify-credentials-actions' ).prop( 'hidden', false );
			$( '#aouwal-netlify-credentials-summary' ).prop( 'hidden', true );
			$( '#aouwal_netlify_token' ).trigger( 'focus' );
		} );

		var $nfCard = $( '#aouwal-netlify-step-two' );
		if ( $nfCard.length && ! $nfCard.prop( 'hidden' ) ) {
			var $nfForm = $nfCard.closest( 'form' );
			if ( '1' === $nfForm.attr( 'data-has-token' ) ) {
				$.post( cfg.ajaxUrl, {
					action: 'aouwal_deploy_netlify_account',
					nonce: cfg.nonce,
					form: $nfForm.serialize()
				} ).done( function ( response ) {
					if ( response && response.success && response.data && response.data.sites && response.data.sites.length ) {
						fillSites( response.data.sites, nfSelect().attr( 'data-current' ) || '' );
					}
				} );
			}
		}

		// Accept "owner/repository" in the free-text field.
		$( document ).on( 'change', '#aouwal_github_repo_manual', function () {
			var value = String( $( this ).val() || '' ).trim();
			if ( value.indexOf( '/' ) === -1 ) {
				return;
			}
			var parts = value.split( '/' );
			$( this ).val( parts.pop() );
			var owner = parts.join( '/' );
			if ( owner ) {
				$( '#aouwal_github_owner' ).val( owner );
			}
		} );

		// Switch between the repository dropdown and a free-text name.
		$( document ).on( 'click', '.aouwal-github-repo-toggle', function () {
			var $btn    = $( this );
			var $select = repoSelect();
			var $input  = $( '#aouwal_github_repo_manual' );
			var manual  = $input.prop( 'hidden' );

			if ( manual ) {
				$input.val( $select.val() || '' ).prop( 'hidden', false ).prop( 'disabled', false );
				$select.prop( 'hidden', true ).prop( 'disabled', true );
				$btn.text( i18n.useList || 'Choose from the list' );
				$input.trigger( 'focus' );
				return;
			}

			var typed = $input.val();
			if ( typed && ! $select.find( 'option' ).filter( function () { return this.value === typed; } ).length ) {
				$( '<option>' ).val( typed ).text( typed ).prependTo( $select );
			}
			if ( typed ) {
				$select.val( typed );
			}
			$select.prop( 'hidden', false ).prop( 'disabled', false );
			$input.prop( 'hidden', true ).prop( 'disabled', true );
			$btn.text( i18n.typeName || 'Type the repository name instead' );

			if ( typed ) {
				verifyRepo();
			}
		} );

		// Fill the dropdown quietly when the repository step is already open.
		var $card = $( '#aouwal-github-repo-card' );
		if ( $card.length && ! $card.prop( 'hidden' ) ) {
			var $form = $card.closest( 'form' );
			if ( '1' === $form.attr( 'data-has-token' ) ) {
				$.post( cfg.ajaxUrl, {
					action: 'aouwal_deploy_github_account',
					nonce: cfg.nonce,
					form: $form.serialize()
				} ).done( function ( response ) {
					if ( response && response.success && response.data && response.data.repos && response.data.repos.length ) {
						fillRepos( response.data.repos, repoSelect().attr( 'data-current' ) || '', response.data.login || '' );
					}
				} );
			}
		}

		function deploy( jobId, target, targetLabel ) {
			if ( ! jobId ) {
				return;
			}
			var label = targetLabel ? 'Deploy to ' + targetLabel + ' now?' : ( i18n.confirm || 'Deploy now?' );
			if ( ! window.confirm( label ) ) {
				return;
			}
			busy( true );
			show( '', true );
			runProgress( 2, i18n.starting || 'Starting deployment…', 'waiting' );

			var finished = false;
			var timer    = null;

			function stopPolling() {
				if ( timer ) {
					window.clearTimeout( timer );
					timer = null;
				}
			}

			function pollProgress() {
				if ( finished ) {
					return;
				}
				$.post( cfg.ajaxUrl, {
					action: 'aouwal_deploy_progress',
					nonce: cfg.nonce,
					job_id: jobId
				} ).done( function ( response ) {
					if ( finished || ! response || ! response.success || ! response.data || ! response.data.progress ) {
						return;
					}
					var progress = response.data.progress;
					// Only a running record describes this request; a finished
					// record may still belong to the previous deployment.
					if ( 'running' !== progress.state ) {
						return;
					}
					runProgress( progress.percent || 0, progress.message || '', 'waiting' );
				} ).always( function () {
					if ( ! finished ) {
						timer = window.setTimeout( pollProgress, 700 );
					}
				} );
			}

			timer = window.setTimeout( pollProgress, 400 );

			$.post( cfg.ajaxUrl, {
				action: 'aouwal_deploy_run',
				nonce: cfg.nonce,
				job_id: jobId,
				target: target || ''
			} ).done( function ( response ) {
				finished = true;
				stopPolling();
				if ( response && response.success && response.data ) {
					var results = response.data.results || [];
					var ok      = results.length > 0;
					results.forEach( function ( row ) {
						if ( row && ! row.ok ) {
							ok = false;
						}
					} );
					showResults( results );
					runProgress(
						100,
						ok ? ( i18n.complete || 'Deployment complete' ) : ( i18n.deployFailed || 'Deployment failed' ),
						ok ? 'done' : 'error'
					);
					// A rejected token turns the card label to Bad configuration
					// straight away instead of still claiming Enabled.
					if ( response.data.status ) {
						setStatus( response.data.status );
					}
				} else {
					show( ( response && response.data && response.data.message ) || i18n.failed || 'Failed.', false );
					runProgress( 100, i18n.deployFailed || 'Deployment failed', 'error' );
				}
			} ).fail( function () {
				finished = true;
				stopPolling();
				show( i18n.error || 'The request did not reach the server.', false );
				runProgress( 100, i18n.deployFailed || 'Deployment failed', 'error' );
			} ).always( function () {
				busy( false );
			} );
		}

		// Overview: the Deploy button reveals the hosts that are ready.
		$( document ).on( 'click', '.aouwal-overview-deploy-toggle', function () {
			var $btn   = $( this );
			var $panel = $( '#aouwal-overview-deploy-panel' );
			var open   = $panel.prop( 'hidden' );
			$panel.prop( 'hidden', ! open );
			$btn.attr( 'aria-expanded', open ? 'true' : 'false' );
		} );

		$( '.aouwal-deploy-target' ).on( 'click', function () {
			var $btn  = $( this );
			var label = $btn.text().trim().replace( /^Deploy to /, '' );
			deploy( $btn.attr( 'data-job' ), $btn.attr( 'data-target' ), label );
		} );

		$( document ).on( 'click', '.aouwal-copy', function () {
			var $btn = $( this );
			var text = $( '#' + $btn.attr( 'data-target' ) ).val();
			if ( ! text ) {
				return;
			}

			function done() {
				var label = $btn.text();
				$btn.text( i18n.copied || 'Copied' );
				if ( window.AOUWAL_UI && window.AOUWAL_UI.toast ) {
					window.AOUWAL_UI.toast( i18n.copied || 'Copied', 'success', 2500 );
				}
				window.setTimeout( function () {
					$btn.text( label );
				}, 1500 );
			}

			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( text ).then( done );
				return;
			}

			var $temp = $( '<textarea>' ).val( text ).appendTo( document.body );
			$temp.trigger( 'select' );
			document.execCommand( 'copy' );
			$temp.remove();
			done();
		} );
	} );
}( jQuery ) );
