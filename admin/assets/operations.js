/* global jQuery */
( function ( $ ) {
	'use strict';

	var compareJobs = { a: '', b: '' };
	var syncing     = false;

	function ops() {
		return window.AOUWAL_OPS || { i18n: {} };
	}

	function text( key, fallback ) {
		var i18n = ops().i18n || {};
		return i18n[ key ] || fallback || key;
	}

	function post( action, data ) {
		return $.post(
			ops().ajaxUrl,
			$.extend( { action: action, nonce: ops().nonce }, data || {} )
		);
	}

	function errorMessage( res ) {
		if ( res && res.data && res.data.message ) {
			return res.data.message;
		}
		return text( 'request_failed', 'The request did not reach the server. Try again.' );
	}

	function flash( message, type ) {
		if ( window.AOUWAL_UI && window.AOUWAL_UI.flash ) {
			window.AOUWAL_UI.flash( message, type );
		}
	}

	function notify( message, type ) {
		if ( window.AOUWAL_UI && window.AOUWAL_UI.toast ) {
			window.AOUWAL_UI.toast( message, type );
		}
	}

	function panel( html, type ) {
		var $panel = $( '#aouwal-inspect' );
		if ( ! $panel.length ) {
			return;
		}
		$panel.removeAttr( 'hidden' ).empty();

		// The notice is created even without a message: renderVerify() and
		// renderAudit() write the pass/fail sentence into it afterwards.
		var $notice = $( '<div class="notice ' + ( type || 'notice-info' ) + '"><p></p></div>' );
		if ( html ) {
			$notice.find( 'p' ).text( html );
		}
		$panel.append( $notice );

		return $panel;
	}

	function table( title, rows ) {
		if ( ! rows || ! rows.length ) {
			return '';
		}
		var $wrap = $( '<div class="aouwal-inspect-group"></div>' );
		$wrap.append( $( '<h3></h3>' ).text( title + ' (' + rows.length + ')' ) );
		var $table = $( '<table class="widefat striped"><thead><tr><th>Path</th><th>Message</th></tr></thead><tbody></tbody></table>' );
		rows.slice( 0, 300 ).forEach( function ( row ) {
			$table.find( 'tbody' ).append(
				$( '<tr></tr>' )
					.append( $( '<td><code></code></td>' ).find( 'code' ).text( row.path || '' ).end() )
					.append( $( '<td></td>' ).text( row.message || '' ) )
			);
		} );
		$wrap.append( $table );
		if ( rows.length > 300 ) {
			$wrap.append( $( '<p class="description"></p>' ).text( text( 'showing', 'Showing the first %s rows.' ).replace( '%s', '300' ) ) );
		}
		return $wrap;
	}

	function tableHtml( title, rows ) {
		return table( title, rows );
	}

	// Dynamic features that stop working once the site is static.
	function compatTable( rows ) {
		var $wrap = $( '<div class="aouwal-inspect-group"></div>' );
		$wrap.append( $( '<h3></h3>' ).text( text( 'compatibility', 'Compatibility' ) + ' (' + rows.length + ')' ) );
		var $table = $( '<table class="widefat striped"><thead><tr><th></th><th></th><th></th><th></th></tr></thead><tbody></tbody></table>' );
		$table.find( 'thead tr' ).children().eq( 0 ).text( text( 'page', 'Page' ) );
		$table.find( 'thead tr' ).children().eq( 1 ).text( text( 'kind', 'Kind' ) );
		$table.find( 'thead tr' ).children().eq( 2 ).text( text( 'certainty', 'Certainty' ) );
		$table.find( 'thead tr' ).children().eq( 3 ).text( text( 'what_to_do', 'What to do' ) );
		rows.slice( 0, 300 ).forEach( function ( row ) {
			var $tr = $( '<tr></tr>' );
			$tr.append( $( '<td><code></code></td>' ).find( 'code' ).text( row.path || '' ).end() );
			$tr.append( $( '<td></td>' ).text( row.type || '' ) );
			$tr.append( $( '<td></td>' ).text( row.certainty || '' ) );
			$tr.append( $( '<td></td>' ).text( ( row.message || '' ) + ( row.count > 1 ? ' (' + row.count + ')' : '' ) ) );
			$table.find( 'tbody' ).append( $tr );
		} );
		$wrap.append( $table );
		return $wrap;
	}

	function renderVerify( result ) {
		var $panel = panel( '', result.ok ? 'notice-success' : 'notice-warning' );
		if ( ! $panel ) {
			return;
		}
		$panel.find( '.notice p' ).text(
			result.ok
				? text( 'verify_ok', 'Integrity check passed.' )
				: text( 'verifying_fail', 'Integrity check found issues.' )
		);
		$panel.append(
			$( '<p></p>' ).text(
				( result.pages || 0 ) + ' pages, ' + ( result.files || 0 ) + ' files' + ( result.truncated ? ' (scan capped)' : '' )
			)
		);
		$panel.append( tableHtml( 'Issues', result.issues || [] ) );
	}

	function renderAudit( result ) {
		var $panel = panel( '', result.ok ? 'notice-success' : 'notice-warning' );
		if ( ! $panel ) {
			return;
		}
		$panel.find( '.notice p' ).text(
			result.ok ? text( 'audit_ok', 'No health or SEO issues found.' ) : text( 'audit_fail', 'Audit found issues.' )
		);
		var summary = ( result.pages || 0 ) + ' pages, ' + ( result.files || 0 ) + ' files' + ( result.truncated ? ' (audit capped)' : '' );
		if ( result.compat && result.compat.length ) {
			summary += ', ' + text( 'compat_count', '%s compatibility finding(s)' ).replace( '%s', result.compat.length );
		}
		$panel.append( $( '<p></p>' ).text( summary ) );
		$panel.append( tableHtml( 'Issues', result.issues || [] ) );
		if ( result.compat && result.compat.length ) {
			$panel.append( compatTable( result.compat ) );
		}

		var base = ops().previewUrl + '?action=aouwal_audit_report&job_id=' + encodeURIComponent( result.job_id ) + '&_wpnonce=' + encodeURIComponent( ops().auditNonce );
		$panel.append(
			$( '<p></p>' )
				.append( $( '<a class="button button-small"></a>' ).attr( 'href', base + '&format=json' ).text( text( 'download_json', 'Download JSON' ) ) )
				.append( ' ' )
				.append( $( '<a class="button button-small"></a>' ).attr( 'href', base + '&format=csv' ).text( text( 'download_csv', 'Download CSV' ) ) )
		);
	}

	function compareDownload( format ) {
		var base = ops().previewUrl + '?action=aouwal_compare_report&format=' + encodeURIComponent( format );
		base += '&job_a=' + encodeURIComponent( compareJobs.a ) + '&job_b=' + encodeURIComponent( compareJobs.b );
		base += '&_wpnonce=' + encodeURIComponent( ops().compareNonce );
		return base;
	}

	function renderCompare( result ) {
		var $result = $( '#aouwal-compare-result' );
		$result.empty();

		var $summary = $( '<div class="notice notice-info"><p></p></div>' );
		$summary.find( 'p' ).text(
			( text( 'added', 'Added' ) + ': ' + result.summary.added + ' · ' +
				text( 'changed', 'Changed' ) + ': ' + result.summary.changed + ' · ' +
				text( 'deleted', 'Deleted' ) + ': ' + result.summary.deleted )
		);
		$result.append( $summary );

		function group( label, rows, withSizes ) {
			var list = Object.keys( rows || {} );
			if ( ! list.length ) {
				return;
			}
			var $wrap = $( '<div class="aouwal-inspect-group"></div>' );
			$wrap.append( $( '<h3></h3>' ).text( label + ' (' + list.length + ')' ) );
			var $table = $( '<table class="widefat striped"><thead><tr><th>' + text( 'path', 'Path' ) + '</th><th>' + text( 'size', 'Size' ) + '</th></tr></thead><tbody></tbody></table>' );
			list.slice( 0, 300 ).forEach( function ( path ) {
				var info = rows[ path ];
				var size = withSizes ? ( ( info.size_a || 0 ) + ' → ' + ( info.size_b || 0 ) ) : ( info.size || 0 );
				$table.find( 'tbody' ).append(
					$( '<tr></tr>' )
						.append( $( '<td><code></code></td>' ).find( 'code' ).text( path ).end() )
						.append( $( '<td></td>' ).text( size ) )
				);
			} );
			$wrap.append( $table );
			if ( list.length > 300 ) {
				$wrap.append( $( '<p class="description"></p>' ).text( text( 'showing', 'Showing the first %s rows.' ).replace( '%s', '300' ) ) );
			}
			$result.append( $wrap );
		}

		group( text( 'added', 'Added' ), result.added, false );
		group( text( 'changed', 'Changed' ), result.changed, true );
		group( text( 'deleted', 'Deleted' ), result.deleted, false );

		$( '#aouwal-compare-downloads' ).removeAttr( 'hidden' );
		$( '#aouwal-compare-json' ).attr( 'href', compareDownload( 'json' ) );
		$( '#aouwal-compare-csv' ).attr( 'href', compareDownload( 'csv' ) );
	}

	function loadPages( jobId ) {
		if ( ! jobId ) {
			return;
		}
		var $list = $( '#aouwal-page-list' );
		var $path = $( '#aouwal-page-path' );
		$list.empty();
		if ( $path.val() ) {
			return;
		}
		post( 'aouwal_pages', { job_id: jobId } ).done( function ( res ) {
			if ( ! res || ! res.success ) {
				return;
			}
			var pages = res.data.pages || [];
			pages.forEach( function ( page ) {
				$list.append( $( '<option></option>' ).attr( 'value', page ) );
			} );
			if ( pages.length && ! $path.val() ) {
				$path.val( pages.indexOf( 'index.html' ) !== -1 ? 'index.html' : pages[ 0 ] );
			}
			if ( ! pages.length ) {
				$path.attr( 'placeholder', text( 'no_pages', 'No HTML pages were found in this export.' ) );
			}
		} );
	}

	function previewUrl( jobId, path ) {
		var url = ops().previewUrl + '?action=aouwal_preview';
		url += '&job_id=' + encodeURIComponent( jobId );
		url += '&path=' + encodeURIComponent( path );
		url += '&_wpnonce=' + encodeURIComponent( ops().previewNonce );
		return url;
	}

	function setupSync() {
		var frames = [ document.getElementById( 'aouwal-preview-a-frame' ), document.getElementById( 'aouwal-preview-b-frame' ) ];
		if ( ! frames[ 0 ] || ! frames[ 1 ] ) {
			return;
		}
		frames.forEach( function ( frame, index ) {
			try {
				frame.addEventListener( 'load', function () {
					var doc = frame.contentWindow.document;
					doc.addEventListener( 'scroll', function () {
						if ( syncing || ! $( '#aouwal-preview-sync' ).is( ':checked' ) ) {
							return;
						}
						var other = frames[ 1 - index ];
						if ( ! other || ! other.contentWindow ) {
							return;
						}
						syncing = true;
						try {
							other.contentWindow.scrollTo( 0, doc.documentElement.scrollTop || doc.body.scrollTop );
						} catch ( e ) {}
						syncing = false;
					} );
				} );
			} catch ( e ) {}
		} );
	}

	function updatePreviewLabel() {
		$( '#aouwal-preview-a-label' ).text( $( '#aouwal-compare-a option:selected' ).text() );
		$( '#aouwal-preview-b-label' ).text( $( '#aouwal-compare-b option:selected' ).text() );
	}

	function runPreview() {
		var jobA = $( '#aouwal-compare-a' ).val();
		var jobB = $( '#aouwal-compare-b' ).val();
		var path = String( $( '#aouwal-page-path' ).val() || '' ).trim();
		if ( ! jobA || ! jobB || ! path ) {
			panel( text( 'preview_missing', 'Choose a page to preview.' ), 'notice-warning' );
			return;
		}
		var width = parseInt( $( '#aouwal-preview-width' ).val(), 10 ) || 1280;
		var stage = document.getElementById( 'aouwal-preview-stage' );
		$( '#aouwal-preview-panel' ).removeAttr( 'hidden' );
		$( '#aouwal-preview-empty' ).attr( 'hidden', 'hidden' );
		$( '#aouwal-preview-a-frame' ).attr( 'src', previewUrl( jobA, path ) );
		$( '#aouwal-preview-b-frame' ).attr( 'src', previewUrl( jobB, path ) );
		$( '#aouwal-preview-a-frame' ).css( 'width', width + 'px' );
		$( '#aouwal-preview-b-frame' ).css( 'width', width + 'px' );
		if ( stage ) {
			stage.style.setProperty( '--aouwal-preview-width', width + 'px' );
		}
		updatePreviewLabel();
		setupSync();
	}

	$( function () {
		$( '.aouwal-restore' ).on( 'click', function () {
			var id = $( this ).data( 'job' );
			if ( ! id || ! window.confirm( text( 'restore_confirm', 'Make this export the active snapshot?' ) ) ) {
				return;
			}
			var $button = $( this ).prop( 'disabled', true ).text( text( 'restoring', 'Restoring export…' ) );
			post( 'aouwal_restore', { job_id: id } )
				.done( function ( res ) {
					if ( ! res || ! res.success ) {
						$button.prop( 'disabled', false );
						panel( errorMessage( res ), 'notice-error' );
						return;
					}
					flash( ( res.data && res.data.message ) || text( 'restored', 'Export restored.' ), 'success' );
					window.location.reload();
				} )
				.fail( function () {
					$button.prop( 'disabled', false );
					panel( text( 'request_failed', 'The request did not reach the server.' ), 'notice-error' );
				} );
		} );

		$( '#aouwal-restore-latest' ).on( 'click', function () {
			if ( ! window.confirm( text( 'restore_latest', 'Use the newest export again?' ) ) ) {
				return;
			}
			post( 'aouwal_restore', { latest: 1 } ).done( function ( res ) {
				if ( res && res.success ) {
					flash( ( res.data && res.data.message ) || text( 'restored', 'Export restored.' ), 'success' );
					window.location.reload();
					return;
				}
				panel( errorMessage( res ), 'notice-error' );
			} );
		} );

		$( '.aouwal-verify' ).on( 'click', function () {
			var id = $( this ).data( 'job' );
			var $button = $( this ).prop( 'disabled', true );
			panel( text( 'verifying', 'Verifying export…' ), 'notice-info' );
			post( 'aouwal_verify', { job_id: id } )
				.done( function ( res ) {
					$button.prop( 'disabled', false );
					if ( ! res || ! res.success ) {
						panel( errorMessage( res ), 'notice-error' );
						return;
					}
					renderVerify( res.data );
				} )
				.fail( function () {
					$button.prop( 'disabled', false );
					panel( text( 'request_failed', 'The request did not reach the server.' ), 'notice-error' );
				} );
		} );

		$( '.aouwal-audit' ).on( 'click', function () {
			var id = $( this ).data( 'job' );
			var $button = $( this ).prop( 'disabled', true );
			panel( text( 'auditing', 'Auditing export…' ), 'notice-info' );
			post( 'aouwal_audit', { job_id: id } )
				.done( function ( res ) {
					$button.prop( 'disabled', false );
					if ( ! res || ! res.success ) {
						panel( errorMessage( res ), 'notice-error' );
						return;
					}
					renderAudit( res.data );
				} )
				.fail( function () {
					$button.prop( 'disabled', false );
					panel( text( 'request_failed', 'The request did not reach the server.' ), 'notice-error' );
				} );
		} );

		$( '#aouwal-compare' ).on( 'click', function () {
			var a = $( '#aouwal-compare-a' ).val();
			var b = $( '#aouwal-compare-b' ).val();
			if ( ! a || ! b || a === b ) {
				panel( 'Choose two different exports.', 'notice-warning' );
				return;
			}
			compareJobs = { a: a, b: b };
			var $spinner = $( '#aouwal-compare-spinner' ).addClass( 'is-active' );
			$( '#aouwal-compare-result' ).empty();
			post( 'aouwal_compare', { job_a: a, job_b: b } )
				.done( function ( res ) {
					$spinner.removeClass( 'is-active' );
					if ( ! res || ! res.success ) {
						panel( errorMessage( res ), 'notice-error' );
						return;
					}
					renderCompare( res.data );
				} )
				.fail( function () {
					$spinner.removeClass( 'is-active' );
					panel( text( 'request_failed', 'The request did not reach the server.' ), 'notice-error' );
				} );
		} );

		$( '#aouwal-preview' ).on( 'click', runPreview );

		$( '#aouwal-compare-a' ).on( 'change', function () {
			$( '#aouwal-page-path' ).val( '' );
			loadPages( $( this ).val() );
		} );

		$( '#aouwal-preview-overlay' ).on( 'change', function () {
			$( '#aouwal-preview-stage' ).toggleClass( 'is-overlay', $( this ).is( ':checked' ) );
		} );

		if ( $( '#aouwal-compare-a' ).length ) {
			loadPages( $( '#aouwal-compare-a' ).val() );
		}

		$( document ).on( 'click', '.aouwal-delete-export', function () {
			var $button = $( this );
			var id      = $button.data( 'job' );
			var size    = $button.data( 'size' );
			if ( ! id ) {
				return;
			}
			var message = text( 'delete_confirm', 'Delete this export? The output folder and ZIP are removed. This cannot be undone.' );
			if ( size ) {
				message += ' (' + size + ')';
			}
			if ( ! window.confirm( message ) ) {
				return;
			}

			function send( force ) {
				$button.prop( 'disabled', true ).text( text( 'deleting', 'Deleting…' ) );
				post( 'aouwal_delete_export', { job_id: id, force: force ? 1 : 0 } )
					.done( function ( res ) {
						if ( ! res || ! res.success ) {
							$button.prop( 'disabled', false ).text( 'Delete' );
							if ( res && res.data && 'aouwal_job_published' === res.data.code && window.confirm( text( 'delete_force', 'This export is a rollback candidate. Delete it and its publication history anyway?' ) ) ) {
								send( true );
								return;
							}
							notify( errorMessage( res ), 'error' );
							return;
						}
						flash( ( res.data && res.data.message ) || text( 'deleted_export', 'Export deleted.' ), 'success' );
						window.location.reload();
					} )
					.fail( function () {
						$button.prop( 'disabled', false ).text( 'Delete' );
						notify( text( 'request_failed', 'The request did not reach the server.' ), 'error' );
					} );
			}

			send( false );
		} );

		$( '#aouwal-delete-old' ).on( 'click', function () {
			if ( ! window.confirm( text( 'delete_old_confirm', 'Delete every stored export except the active one? This frees disk space and cannot be undone.' ) ) ) {
				return;
			}
			var $button = $( this ).prop( 'disabled', true ).text( text( 'deleting', 'Deleting…' ) );
			post( 'aouwal_delete_old', {} )
				.done( function ( res ) {
					$button.prop( 'disabled', false ).text( 'Delete old exports' );
					if ( ! res || ! res.success ) {
						notify( errorMessage( res ), 'error' );
						return;
					}
					flash( ( res.data && res.data.message ) || text( 'deleted_export', 'Export deleted.' ), 'success' );
					window.location.reload();
				} )
				.fail( function () {
					$button.prop( 'disabled', false ).text( 'Delete old exports' );
					notify( text( 'request_failed', 'The request did not reach the server.' ), 'error' );
				} );
		} );

		$( '.aouwal-rollback' ).on( 'click', function () {
			var $button = $( this );
			var target = $button.data( 'target' );
			var publication = $button.data( 'publication' );
			if ( ! target || ! publication || ! window.confirm( text( 'rollback_confirm', 'Restore this publication on the live target?' ) ) ) {
				return;
			}
			$button.prop( 'disabled', true ).text( text( 'rolling_back', 'Rolling back…' ) );
			post( 'aouwal_deploy_rollback', { target: target, publication: publication } )
				.done( function ( res ) {
					$button.prop( 'disabled', false ).text( 'Rollback' );
					if ( ! res || ! res.success ) {
						notify( errorMessage( res ), 'error' );
						return;
					}
					var message = res.data.message || ( res.data.ok ? text( 'rollback_done', 'Rollback finished.' ) : text( 'rollback_failed', 'Rollback failed.' ) );
					if ( res.data.ok ) {
						flash( message, 'success' );
						window.setTimeout( function () {
							window.location.reload();
						}, 300 );
						return;
					}
					notify( message, 'error' );
				} )
				.fail( function () {
					$button.prop( 'disabled', false ).text( 'Rollback' );
					notify( text( 'request_failed', 'The request did not reach the server.' ), 'error' );
				} );
		} );
	} );
} )( jQuery );
