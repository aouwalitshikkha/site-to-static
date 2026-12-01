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
		$( '#aouwal-deploy-run' ).prop( 'disabled', busyState );
		$( '#aouwal-deploy-spinner' ).toggleClass( 'is-active', busyState );
	}

	$( function () {
		$( document ).on( 'change', 'form.aouwal-deploy-target-form input[type="checkbox"][id$="_enabled"]', function () {
			var $status = $( '.aouwal-deploy-target-view .aouwal-deploy-status' ).first();
			if ( ! $status.length ) {
				return;
			}
			var state = this.checked ? 'on' : 'off';
			$status
				.attr( 'class', 'aouwal-deploy-status is-' + state )
				.text( this.checked ? ( i18n.enabled || 'Enabled' ) : ( i18n.off || 'Off' ) );
		} );

		$( document ).on( 'click', '.aouwal-deploy-test-target', function () {
			var $btn   = $( this );
			var target = $btn.attr( 'data-target' );
			var $box   = $( '.aouwal-deploy-test-result' ).first();
			if ( ! target ) {
				return;
			}

			$btn.prop( 'disabled', true );
			$box.removeClass( 'is-success is-error' ).addClass( 'is-testing' ).text( i18n.testing || 'Testing connection…' );

			$.post( cfg.ajaxUrl, {
				action: 'aouwal_deploy_test',
				nonce: cfg.nonce,
				target: target
			} ).done( function ( response ) {
				if ( response && response.success && response.data && response.data.results && response.data.results.length ) {
					var row = response.data.results[ 0 ];
					$box
						.removeClass( 'is-testing' )
						.addClass( row.ok ? 'is-success' : 'is-error' )
						.text( row.message || ( row.ok ? ( i18n.done || 'Connected.' ) : ( i18n.failed || 'Failed.' ) ) );
					return;
				}
				$box
					.removeClass( 'is-testing' )
					.addClass( 'is-error' )
					.text( ( response && response.data && response.data.message ) || i18n.failed || 'Failed.' );
			} ).fail( function () {
				$box.removeClass( 'is-testing' ).addClass( 'is-error' ).text( i18n.error || 'The request did not reach the server.' );
			} ).always( function () {
				$btn.prop( 'disabled', false );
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
