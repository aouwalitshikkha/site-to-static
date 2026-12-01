/* global jQuery, AOUWAL_DEPLOY */
( function ( $ ) {
	'use strict';

	var cfg = window.AOUWAL_DEPLOY || {};
	var i18n = cfg.i18n || {};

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
		var lines = [];
		var ok = true;
		( results || [] ).forEach( function ( row ) {
			if ( row && row.message ) {
				lines.push( row.message );
			}
			if ( row && ! row.ok ) {
				ok = false;
			}
		} );
		show( lines.join( ' ' ), ok );
	}

	function busy( busyState ) {
		$( '#aouwal-deploy-test, #aouwal-deploy-run' ).prop( 'disabled', busyState );
		$( '#aouwal-deploy-spinner' ).toggleClass( 'is-active', busyState );
	}

	$( function () {
		function bindToggle( toggleId, fieldsId ) {
			var $toggle = $( '#' + toggleId );
			var $fields = $( '#' + fieldsId );
			if ( ! $toggle.length || ! $fields.length ) {
				return;
			}
			function sync() {
				if ( $toggle.is( ':checked' ) ) {
					$fields.removeAttr( 'hidden' );
				} else {
					$fields.attr( 'hidden', 'hidden' );
				}
			}
			$toggle.on( 'change', sync );
			sync();
		}

		bindToggle( 'aouwal_github_enabled', 'aouwal-github-fields' );
		bindToggle( 'aouwal_cloudflare_enabled', 'aouwal-cloudflare-fields' );
		bindToggle( 'aouwal_netlify_enabled', 'aouwal-netlify-fields' );

		$( '#aouwal-deploy-test' ).on( 'click', function () {
			busy( true );
			show( i18n.testing || 'Testing connection…', true );
			$.post( cfg.ajaxUrl, {
				action: 'aouwal_deploy_test',
				nonce: cfg.nonce
			} ).done( function ( response ) {
				if ( response && response.success && response.data && response.data.results ) {
					showResults( response.data.results );
				} else {
					show( ( response && response.data && response.data.message ) || i18n.failed || 'Failed.', false );
				}
			} ).fail( function () {
				show( i18n.error || 'The request did not reach the server.', false );
			} ).always( function () {
				busy( false );
			} );
		} );

		function deploy( jobId, target, targetLabel ) {
			if ( ! jobId ) {
				return;
			}
			var label = targetLabel ? 'Deploy to ' + targetLabel + ' now?' : ( i18n.confirm || 'Deploy now?' );
			if ( ! window.confirm( label ) ) {
				return;
			}
			busy( true );
			show( i18n.deploying || 'Deploying…', true );
			$.post( cfg.ajaxUrl, {
				action: 'aouwal_deploy_run',
				nonce: cfg.nonce,
				job_id: jobId,
				target: target || ''
			} ).done( function ( response ) {
				if ( response && response.success && response.data ) {
					showResults( response.data.results );
				} else {
					show( ( response && response.data && response.data.message ) || i18n.failed || 'Failed.', false );
				}
			} ).fail( function () {
				show( i18n.error || 'The request did not reach the server.', false );
			} ).always( function () {
				busy( false );
			} );
		}

		$( '.aouwal-deploy-target' ).on( 'click', function () {
			var $btn  = $( this );
			var label = $btn.text().trim().replace( /^Deploy to /, '' );
			deploy( $btn.attr( 'data-job' ), $btn.attr( 'data-target' ), label );
		} );

		$( '#aouwal-deploy-run' ).on( 'click', function () {
			deploy( $( this ).attr( 'data-job' ), '' );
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
