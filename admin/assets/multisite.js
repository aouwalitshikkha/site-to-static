/* global jQuery */
( function ( $ ) {
	'use strict';

	var cfg  = window.AOUWAL_MULTISITE || {};
	var i18n = cfg.i18n || {};

	function fmt( template, values ) {
		var text = String( template || '' );
		( values || [] ).forEach( function ( value, index ) {
			text = text.replace( '%' + ( index + 1 ) + '$s', value ).replace( '%s', value );
		} );
		return text;
	}

	function progress( percent, label, state ) {
		var $panel = $( '#aouwal-ms-panel' );
		var $wrap  = $( '#aouwal-ms-progress' );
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
		$( '#aouwal-ms-progress-bar' ).css( 'width', Math.max( 2, Math.min( 100, percent ) ) + '%' );
		$( '#aouwal-ms-progress-label' ).text( label || '' );
	}

	function clearResult() {
		$( '#aouwal-ms-result' ).empty();
	}

	function notice( text, ok, links ) {
		var $box = $( '#aouwal-ms-result' ).empty();
		if ( ! text ) {
			return;
		}
		var $notice = $( '<div>' )
			.addClass( 'notice inline ' + ( ok ? 'notice-success' : 'notice-error' ) )
			.attr( 'role', 'status' )
			.appendTo( $box );
		$( '<p>' ).text( text ).appendTo( $notice );
		( links || [] ).forEach( function ( link ) {
			if ( ! link || ! link.href ) {
				return;
			}
			$( '<a>' )
				.addClass( 'button button-small' )
				.attr( 'href', link.href )
				.text( link.text || link.href )
				.appendTo( $notice );
			$notice.append( ' ' );
		} );
	}

	function busy( state ) {
		$( '.aouwal-ms-site-export, .aouwal-ms-network-export' ).prop( 'disabled', !! state );
	}

	function post( action, data ) {
		return $.post( cfg.ajaxUrl, $.extend( { action: action, nonce: cfg.nonce }, data || {} ) );
	}

	function errorText( response ) {
		if ( response && response.data && response.data.message ) {
			return String( response.data.message );
		}
		return i18n.failed || 'Export failed.';
	}

	function phaseLabel( result ) {
		var counts = result.counts || {};
		var phase  = String( result.phase || '' );
		if ( 'discover' === phase ) {
			return i18n.discovering || 'Discovering URLs…';
		}
		if ( 'finalize' === phase ) {
			return i18n.packaging || 'Packaging export…';
		}
		var total = parseInt( counts.total, 10 ) || 0;
		var done  = ( parseInt( counts.done, 10 ) || 0 ) + ( parseInt( counts.error, 10 ) || 0 );
		return fmt( i18n.processing || 'Exporting: %1$s of %2$s…', [ done, total ] );
	}

	function percentFromCounts( counts ) {
		var data  = counts || {};
		var total = parseInt( data.total, 10 ) || 0;
		var done  = ( parseInt( data.done, 10 ) || 0 ) + ( parseInt( data.error, 10 ) || 0 );
		if ( total < 1 ) {
			return 20;
		}
		return Math.min( 99, Math.max( 2, Math.round( ( done / total ) * 100 ) ) );
	}

	function finishSite( result, exportUrl ) {
		var counts = result.counts || {};
		var text   = ( i18n.complete || 'Export complete.' ) + ' ' + fmt( i18n.result || '%1$s exported, %2$s skipped, %3$s failed.', [
			parseInt( counts.done, 10 ) || 0,
			parseInt( counts.skipped, 10 ) || 0,
			parseInt( counts.error, 10 ) || 0,
		] );
		progress( 100, i18n.complete || 'Export complete.', 'done' );
		var links = [];
		if ( result.zip_url ) {
			links.push( { href: result.zip_url, text: i18n.downloadZip || 'Download ZIP' } );
		}
		if ( exportUrl ) {
			links.push( { href: exportUrl, text: i18n.openExport || 'Open the site Export screen' } );
		}
		notice( text, true, links );
		busy( false );
	}

	function runSite( blogId, label, exportUrl ) {
		busy( true );
		clearResult();
		progress( 2, fmt( i18n.startingSite || 'Starting export for %s…', [ label ] ), 'waiting' );

		post( 'aouwal_multisite_start', { blog_id: blogId } )
			.done( function ( response ) {
				if ( ! response || ! response.success || ! response.data || ! response.data.job_id ) {
					progress( 100, i18n.failed || 'Export failed.', 'error' );
					notice( errorText( response ), false, [] );
					busy( false );
					return;
				}
				var jobId = response.data.job_id;

				function step() {
					post( 'aouwal_multisite_step', { blog_id: blogId, job_id: jobId } )
						.done( function ( result ) {
							if ( ! result || ! result.success || ! result.data ) {
								progress( 100, i18n.failed || 'Export failed.', 'error' );
								notice( errorText( result ), false, [] );
								busy( false );
								return;
							}
							var data = result.data;
							if ( data.paused ) {
								progress( 100, i18n.paused || 'Export paused.', 'error' );
								notice( i18n.paused || 'Export paused.', false, [] );
								busy( false );
								return;
							}
							if ( data.cancelled ) {
								progress( 100, i18n.cancelled || 'Export cancelled.', 'error' );
								notice( i18n.cancelled || 'Export cancelled.', false, [] );
								busy( false );
								return;
							}
							progress( percentFromCounts( data.counts ), phaseLabel( data ), 'waiting' );
							if ( data.done ) {
								finishSite( data, exportUrl );
								return;
							}
							step();
						} )
						.fail( function () {
							progress( 100, i18n.failed || 'Export failed.', 'error' );
							notice( i18n.requestFailed || 'The request did not reach the server. Try again.', false, [] );
							busy( false );
						} );
				}

				step();
			} )
			.fail( function () {
				progress( 100, i18n.failed || 'Export failed.', 'error' );
				notice( i18n.requestFailed || 'The request did not reach the server. Try again.', false, [] );
				busy( false );
			} );
	}

	function runNetwork() {
		if ( ! window.confirm( i18n.confirmNetwork || 'Export every site in this network now?' ) ) {
			return;
		}
		busy( true );
		clearResult();
		progress( 2, i18n.networkStarting || 'Starting network export…', 'waiting' );

		function failNetwork( message ) {
			progress( 100, i18n.networkFailed || 'Network export failed.', 'error' );
			notice( message || i18n.networkFailed || 'Network export failed.', false, [] );
			busy( false );
		}

		function finishNetwork( state ) {
			var message = fmt( i18n.networkComplete || 'Network export complete: %s site(s).', [ parseInt( state.completed_count, 10 ) || 0 ] );
			progress( 100, message, 'done' );
			var links = [];
			if ( state.download_url ) {
				links.push( { href: state.download_url, text: i18n.downloadNetworkZip || 'Download network ZIP' } );
			}
			if ( state.log_url ) {
				links.push( { href: state.log_url, text: i18n.downloadLog || 'Download combined log' } );
			}
			notice( message, true, links );
			busy( false );
		}

		function applyNetworkState( state ) {
			var total     = parseInt( state.total, 10 ) || 1;
			var completed = parseInt( state.completed_count, 10 ) || 0;
			var counts    = state.current_counts || {};
			var ctotal    = parseInt( counts.total, 10 ) || 0;
			var cdone     = ( parseInt( counts.done, 10 ) || 0 ) + ( parseInt( counts.error, 10 ) || 0 );
			var fraction  = 'running' === state.status && state.current_site && ctotal > 0 ? Math.min( 1, cdone / ctotal ) : 0;
			var percent   = Math.max( 2, Math.min( 100, Math.round( ( ( completed + fraction ) / total ) * 100 ) ) );
			var label     = state.current_site
				? fmt( i18n.networkSite || 'Exporting %1$s (%2$s of %3$s)…', [ state.current_site, completed + 1, total ] )
				: fmt( i18n.networkProgress || 'Network export: %1$s of %2$s sites done.', [ completed, total ] );
			progress( percent, label, 'waiting' );
		}

		function networkStep() {
			post( 'aouwal_network_export_step', {} )
				.done( function ( response ) {
					if ( ! response || ! response.success || ! response.data || ! response.data.state ) {
						failNetwork( errorText( response ) );
						return;
					}
					var state = response.data.state;
					if ( 'running' === state.status ) {
						applyNetworkState( state );
						networkStep();
						return;
					}
					if ( 'done' === state.status ) {
						applyNetworkState( state );
						finishNetwork( state );
						return;
					}
					failNetwork( state.error || i18n.networkFailed || 'Network export failed.' );
				} )
				.fail( function () {
					failNetwork( i18n.requestFailed || 'The request did not reach the server. Try again.' );
				} );
		}

		post( 'aouwal_network_export_start', {} )
			.done( function ( response ) {
				if ( ! response || ! response.success || ! response.data || ! response.data.state ) {
					failNetwork( errorText( response ) );
					return;
				}
				applyNetworkState( response.data.state );
				networkStep();
			} )
			.fail( function () {
				failNetwork( i18n.requestFailed || 'The request did not reach the server. Try again.' );
			} );
	}

	$( function () {
		$( document ).on( 'click', '.aouwal-ms-site-export', function () {
			var $btn = $( this );
			if ( ! window.confirm( i18n.confirmSite || 'Export this site now?' ) ) {
				return;
			}
			runSite( $btn.attr( 'data-blog-id' ), $btn.attr( 'data-site-label' ) || $btn.attr( 'data-blog-id' ), $btn.attr( 'data-export-url' ) || '' );
		} );

		$( document ).on( 'click', '.aouwal-ms-network-export', function () {
			runNetwork();
		} );
	} );
}( jQuery ) );
