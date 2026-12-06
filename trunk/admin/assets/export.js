/* global jQuery, AOUWAL */
( function ( $ ) {
	'use strict';

	var jobId   = null;
	var stopped = false;
	var logKey  = 'aouwalExportLog';
	var watchTimer = null;

	function storedLines() {
		try {
			var raw = window.sessionStorage.getItem( logKey );
			return raw ? JSON.parse( raw ) : [];
		} catch ( e ) {
			return [];
		}
	}

	function persistLines( lines ) {
		try {
			var stored = storedLines().concat( lines );
			window.sessionStorage.setItem( logKey, JSON.stringify( stored.slice( -400 ) ) );
		} catch ( e ) {}
	}

	function log( lines ) {
		if ( ! lines ) {
			return;
		}
		if ( ! $.isArray( lines ) ) {
			lines = [ lines ];
		}
		var clean = lines.filter( function ( line ) {
			return !! line;
		} );
		persistLines( clean );

		var $log = $( '#aouwal-log' );
		clean.forEach( function ( line ) {
			$log.append( $( '<div>' ).text( line ) );
		} );
		if ( $log.length ) {
			$log.scrollTop( $log[ 0 ].scrollHeight );
		}
	}

	function phase( text ) {
		$( '#aouwal-phase' ).text( text );
	}

	function setCounts( counts ) {
		counts = counts || {};
		var done  = counts.done || 0;
		var skip  = counts.skipped || 0;
		var err   = counts.error || 0;
		var total = counts.total || 0;
		// Skipped items are finished work too, so they count as progress.
		var processed = done + skip;
		$( '#aouwal-processed' ).text( processed );
		$( '#aouwal-total' ).text( total );
		$( '#aouwal-errors' ).text( err );
		var pct = total > 0 ? Math.min( 100, Math.round( ( ( processed + err ) / total ) * 100 ) ) : 0;
		$( '#aouwal-bar-fill' ).css( 'width', pct + '%' );
	}

	/**
	 * Show only the controls that make sense for the current state.
	 *
	 * @param {string} state One of starting, running, paused, idle.
	 */
	function setButtons( state ) {
		var active  = ( 'running' === state || 'paused' === state );
		var working = ( 'running' === state || 'starting' === state );

		$( '#aouwal-start' ).prop( 'disabled', active || 'starting' === state );
		$( '#aouwal-pause' ).prop( 'disabled', false );
		$( '#aouwal-resume' ).prop( 'disabled', false );
		$( '#aouwal-cancel' ).prop( 'disabled', false );
		// A paused export is not doing anything, so it must not look busy.
		$( '#aouwal-spinner' ).toggleClass( 'is-active', working );

		if ( 'running' === state ) {
			$( '#aouwal-pause' ).removeAttr( 'hidden' );
		} else {
			$( '#aouwal-pause' ).attr( 'hidden', 'hidden' );
		}

		if ( 'paused' === state ) {
			$( '#aouwal-resume' ).removeAttr( 'hidden' );
		} else {
			$( '#aouwal-resume' ).attr( 'hidden', 'hidden' );
		}

		if ( active ) {
			$( '#aouwal-cancel' ).removeAttr( 'hidden' );
		} else {
			$( '#aouwal-cancel' ).attr( 'hidden', 'hidden' );
		}
	}

	/**
	 * Replace the result area with a notice.
	 *
	 * @param {string} message Message text.
	 * @param {string} type    Notice class.
	 * @return {jQuery} The notice element.
	 */
	function notice( message, type ) {
		var $notice = $( '<div class="notice ' + type + '"><p></p></div>' );
		$notice.find( 'p' ).text( message );
		$( '#aouwal-result' ).removeAttr( 'hidden' ).empty().append( $notice );
		return $notice;
	}

	function downloadLink( $notice, url ) {
		$notice.find( 'p' ).append(
			$( '<a class="button button-primary" download></a>' ).attr( 'href', url ).text( AOUWAL.i18n.download )
		);
	}

	function describeFailure( res, action ) {
		var message = AOUWAL.i18n.error;
		var status  = res && res.status ? parseInt( res.status, 10 ) : 0;
		var payload = res && res.responseJSON ? res.responseJSON : res;

		if ( payload && payload.data && typeof payload.data.message === 'string' && payload.data.message ) {
			message = payload.data.message;
		} else if ( payload && typeof payload.message === 'string' && payload.message ) {
			message = payload.message;
		} else if ( status ) {
			message = AOUWAL.i18n.error + ' (HTTP ' + status + ')';
		}

		if ( action ) {
			message += ' [' + action + ']';
		}
		return message;
	}

	function fail( res, action ) {
		var message = describeFailure( res, action );
		phase( AOUWAL.i18n.error );
		setButtons( 'idle' );
		notice( message, 'notice-error' );
		log( [ message ] );
	}

	function showCancelled( lines ) {
		var message = ( lines && lines.length ) ? lines[ lines.length - 1 ] : AOUWAL.i18n.cancelled;
		stopped = true;
		jobId   = null;
		phase( AOUWAL.i18n.cancelled );
		setButtons( 'idle' );
		notice( message, 'notice-warning' );
	}

	function showPaused( counts ) {
		setCounts( counts );
		phase( AOUWAL.i18n.paused );
		setButtons( 'paused' );
	}

	function finalize() {
		if ( stopped ) {
			return;
		}
		phase( AOUWAL.i18n.finalizing );
		$.post( AOUWAL.ajaxUrl, { action: 'aouwal_finalize', nonce: AOUWAL.nonce, job_id: jobId } )
			.done( function ( res ) {
				if ( stopped ) {
					return;
				}
				if ( ! res || ! res.success ) {
					fail( res );
					return;
				}
				if ( res.data.cancelled ) {
					showCancelled( res.data.log );
					return;
				}
				if ( res.data.paused ) {
					showPaused( res.data.counts );
					return;
				}
				if ( res.data.done === false ) {
					if ( res.data.finalize && res.data.finalize.total > 0 ) {
						log( AOUWAL.i18n.packing.replace( '%1$s', res.data.finalize.packed ).replace( '%2$s', res.data.finalize.total ) );
					}
					finalize();
					return;
				}
				setCounts( res.data.counts );
				setButtons( 'idle' );
				phase( AOUWAL.i18n.done );
				log( res.data.log );
				// The crawl is over, so the bar is full regardless of how the
				// totals were counted.
				$( '#aouwal-bar-fill' ).css( 'width', '100%' );
				var hasErrors = res.data.counts && res.data.counts.error > 0;
				// One download control lives at the top of the screen, so the
				// completion notice is only the result, not a second button.
				notice(
					( hasErrors ? AOUWAL.i18n.done_with_errors : AOUWAL.i18n.done ) + ' ',
					hasErrors ? 'notice-warning' : 'notice-success'
				);
				$( '#aouwal-download-latest' ).attr( 'href', res.data.zip || '#download' ).prop( 'hidden', ! res.data.zip );
			} )
			.fail( function ( jqXHR ) {
				if ( ! stopped ) {
					fail( jqXHR, 'aouwal_finalize' );
				}
			} );
	}

	function runBatch() {
		if ( stopped ) {
			return;
		}
		phase( AOUWAL.i18n.crawling );
		$.post( AOUWAL.ajaxUrl, { action: 'aouwal_batch', nonce: AOUWAL.nonce, job_id: jobId } )
			.done( function ( res ) {
				if ( stopped ) {
					return;
				}
				if ( ! res || ! res.success ) {
					fail( res );
					return;
				}
				setCounts( res.data.counts );
				log( res.data.log );
				if ( res.data.phase === 'discover' ) {
					phase( AOUWAL.i18n.starting );
				} else if ( res.data.phase === 'finalize' ) {
					phase( AOUWAL.i18n.finalizing );
				}
				if ( res.data.cancelled ) {
					showCancelled( res.data.log );
				} else if ( res.data.paused ) {
					showPaused( res.data.counts );
				} else if ( res.data.done ) {
					finalize();
				} else {
					runBatch();
				}
			} )
			.fail( function ( jqXHR ) {
				if ( ! stopped ) {
					fail( jqXHR, 'aouwal_batch' );
				}
			} );
	}

	/**
	 * Restore the screen for a job that is still stored, for example after a
	 * reload. The loop is never restarted automatically: two tabs would both
	 * drive the same queue.
	 *
	 * @param {Object} state Status payload.
	 */
	function attach( state ) {
		jobId = state.job_id;

		if ( state.paused ) {
			$( '#aouwal-progress' ).removeAttr( 'hidden' );
			setCounts( state.counts );
			log( AOUWAL.i18n.paused + ( state.current_url ? ' ' + state.current_url : '' ) );
			showPaused( state.counts );
			return;
		}

		if ( state.running ) {
			$( '#aouwal-progress' ).removeAttr( 'hidden' );
			setCounts( state.counts );
			if ( state.stale ) {
				setButtons( 'paused' );
				phase( AOUWAL.i18n.interrupted );
				log( AOUWAL.i18n.interrupted );
			} else {
				setButtons( 'running' );
				phase( AOUWAL.i18n.running_elsewhere );
				log( AOUWAL.i18n.running_elsewhere );
				// The server only calls a job stale after five quiet minutes.
				// Watch it here so a job whose tab is gone shows Resume much
				// sooner instead of looking frozen.
				watchProgress();
			}
			return;
		}

		if ( 'cancelled' === state.phase && state.notice && state.notice.length ) {
			phase( AOUWAL.i18n.cancelled );
			notice( state.notice[ state.notice.length - 1 ], 'notice-warning' );
			jobId = null;
			return;
		}

		if ( state.zip ) {
			// A finished job from an earlier visit needs no completion notice:
			// only point the existing download link at its archive.
			$( '#aouwal-download-latest' ).attr( 'href', state.zip ).prop( 'hidden', false );
			jobId = null;
		}
	}

	$( function () {
		$( '#aouwal-start' ).on( 'click', function () {
			if ( ! window.confirm( AOUWAL.i18n.confirm ) ) {
				return;
			}
			startRun();
		} );

		// The Overview tab links here with autostart=1 so one click there starts
		// an export with the saved settings.
		if ( /[?&]autostart=1\b/.test( window.location.search ) && $( '#aouwal-start' ).length && ! $( '#aouwal-start' ).prop( 'disabled' ) ) {
			window.history.replaceState( {}, '', window.location.pathname + window.location.search.replace( /([?&])autostart=1(&|$)/, '$1' ).replace( /[?&]$/, '' ) );
			startRun();
		}

		function startRun() {
			stopped = false;
			jobId   = null;
			stopWatching();
			try {
				window.sessionStorage.removeItem( logKey );
			} catch ( e ) {}
			setButtons( 'starting' );
			$( '#aouwal-progress' ).removeAttr( 'hidden' );
			$( '#aouwal-result' ).attr( 'hidden', 'hidden' ).empty();
			$( '#aouwal-log' ).empty();
			setCounts( {} );
			phase( AOUWAL.i18n.starting );
			log( AOUWAL.i18n.starting );

			$.post( AOUWAL.ajaxUrl, { action: 'aouwal_start', nonce: AOUWAL.nonce } )
				.done( function ( res ) {
					if ( ! res || ! res.success ) {
						fail( res );
						return;
					}
					jobId = res.data.job_id;
					setCounts( res.data.counts );
					if ( res.data.total > 0 ) {
						log( AOUWAL.i18n.discovered.replace( '%s', res.data.total ) );
					}
					setButtons( 'running' );
					runBatch();
				} )
				.fail( function ( jqXHR ) {
					fail( jqXHR, 'aouwal_start' );
				} );
		}

		$( '#aouwal-pause' ).on( 'click', function () {
			if ( ! jobId ) {
				return;
			}
			$( '#aouwal-pause' ).prop( 'disabled', true );
			$( '#aouwal-cancel' ).prop( 'disabled', true );
			$.post( AOUWAL.ajaxUrl, { action: 'aouwal_pause', nonce: AOUWAL.nonce, job_id: jobId } )
				.done( function ( res ) {
					if ( ! res || ! res.success ) {
						fail( res );
						return;
					}
					log( AOUWAL.i18n.paused );
					showPaused( res.data.counts );
				} )
				.fail( function ( jqXHR ) {
					fail( jqXHR, 'aouwal_pause' );
				} );
		} );

		// Watch a job that another tab is supposedly driving.
		//
		// Polls the status every 15 s and, when the processed count has not
		// moved for 90 s, offers Resume. Resuming is safe: the server refuses
		// it while another process holds a fresh lock.
		function watchProgress() {
			stopWatching();
			if ( ! jobId ) {
				return;
			}

			var lastCount   = -1;
			var lastPhase   = '';
			var lastPacked  = -1;
			var lastFound   = -1;
			var lastChanged = Date.now();

			watchTimer = window.setInterval( function () {
				if ( ! jobId ) {
					stopWatching();
					return;
				}

				$.post( AOUWAL.ajaxUrl, { action: 'aouwal_status', nonce: AOUWAL.nonce } )
					.done( function ( res ) {
						if ( ! res || ! res.success || ! res.data || ! res.data.job_id ) {
							return;
						}

						var state = res.data;

						if ( state.stale ) {
							stopWatching();
							setButtons( 'paused' );
							phase( AOUWAL.i18n.interrupted );
							log( AOUWAL.i18n.interrupted );
							return;
						}

						if ( ! state.running ) {
							stopWatching();
							return;
						}

						var done         = state.counts && state.counts.done ? state.counts.done : 0;
						var currentPhase = state.phase || '';
						var packed       = state.finalize && state.finalize.packed ? state.finalize.packed : 0;
						var found        = state.discover && state.discover.urls ? state.discover.urls : 0;

						if ( done !== lastCount || currentPhase !== lastPhase || packed !== lastPacked || found !== lastFound ) {
							lastCount   = done;
							lastPhase   = currentPhase;
							lastPacked  = packed;
							lastFound   = found;
							lastChanged = Date.now();
							return;
						}

						// Packaging and deployment can hold one stage for minutes
						// without an item count change. Only discovery and crawl
						// are expected to keep moving; the server heartbeat covers
						// the rest, so a dead tab is still caught there.
						if ( 'discover' !== currentPhase && 'crawl' !== currentPhase ) {
							return;
						}

						if ( Date.now() - lastChanged > 90000 ) {
							stopWatching();
							setButtons( 'paused' );
							phase( AOUWAL.i18n.interrupted );
							log( AOUWAL.i18n.interrupted );
						}
					} );
			}, 15000 );
		}

		function stopWatching() {
			if ( watchTimer ) {
				window.clearInterval( watchTimer );
				watchTimer = null;
			}
		}

		$( '#aouwal-resume' ).on( 'click', function () {
			if ( ! jobId ) {
				return;
			}
			stopWatching();
			stopped = false;
			$( '#aouwal-resume' ).prop( 'disabled', true );
			$( '#aouwal-cancel' ).prop( 'disabled', true );
			phase( AOUWAL.i18n.resuming );
			$.post( AOUWAL.ajaxUrl, { action: 'aouwal_resume', nonce: AOUWAL.nonce, job_id: jobId } )
				.done( function ( res ) {
					if ( ! res || ! res.success ) {
						fail( res );
						return;
					}
					setCounts( res.data.counts );
					log( AOUWAL.i18n.resuming );
					setButtons( 'running' );
					runBatch();
				} )
				.fail( function ( jqXHR ) {
					fail( jqXHR, 'aouwal_resume' );
				} );
		} );

		$( '#aouwal-cancel' ).on( 'click', function () {
			if ( ! jobId ) {
				return;
			}
			if ( ! window.confirm( AOUWAL.i18n.cancel_confirm ) ) {
				return;
			}
			// Stop this tab at once. The request below tells the server, which
			// removes the partial files and stops any batch still in flight.
			stopped = true;
			$( '#aouwal-cancel' ).prop( 'disabled', true );
			$( '#aouwal-pause' ).prop( 'disabled', true );
			phase( AOUWAL.i18n.cancelling );
			$.post( AOUWAL.ajaxUrl, { action: 'aouwal_cancel', nonce: AOUWAL.nonce, job_id: jobId } )
				.done( function ( res ) {
					if ( ! res || ! res.success ) {
						fail( res );
						return;
					}
					setCounts( res.data.counts );
					log( res.data.log );
					showCancelled( res.data.log );
				} )
				.fail( function ( jqXHR ) {
					$( '#aouwal-cancel' ).prop( 'disabled', false );
					phase( AOUWAL.i18n.cancelled );
					notice( AOUWAL.i18n.cancel_failed + ' ' + describeFailure( jqXHR, 'aouwal_cancel' ), 'notice-error' );
				} );
		} );

		$( '#aouwal-retry' ).on( 'click', function () {
			var $button = $( this );
			var id      = $button.data( 'job' );
			if ( ! id ) {
				return;
			}
			stopped = false;
			jobId   = id;
			try {
				window.sessionStorage.removeItem( logKey );
			} catch ( e ) {}
			$button.prop( 'disabled', true );
			$( '#aouwal-progress' ).removeAttr( 'hidden' );
			$( '#aouwal-result' ).attr( 'hidden', 'hidden' ).empty();
			setButtons( 'running' );
			setCounts( {} );
			phase( AOUWAL.i18n.retrying );
			log( AOUWAL.i18n.retrying );

			$.post( AOUWAL.ajaxUrl, { action: 'aouwal_retry', nonce: AOUWAL.nonce, job_id: jobId } )
				.done( function ( res ) {
					if ( ! res || ! res.success ) {
						fail( res );
						return;
					}
					setCounts( res.data.counts );
					runBatch();
				} )
				.fail( function ( jqXHR ) {
					fail( jqXHR, 'aouwal_retry' );
				} );
		} );

		$.post( AOUWAL.ajaxUrl, { action: 'aouwal_status', nonce: AOUWAL.nonce } )
			.done( function ( res ) {
				if ( res && res.success && res.data && res.data.job_id ) {
					attach( res.data );
				}
			} );
	} );
} )( jQuery );
