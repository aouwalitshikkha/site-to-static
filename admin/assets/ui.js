/* global jQuery, AOUWAL_UI */
( function ( $ ) {
	'use strict';

	var config = window.AOUWAL_UI || {};
	var flashKey = 'aouwalUiFlash';

	function container() {
		var $box = $( '#aouwal-toasts' );
		if ( ! $box.length ) {
			$box = $( '<div id="aouwal-toasts" class="aouwal-toasts" role="status" aria-live="polite" aria-atomic="false"></div>' ).appendTo( document.body );
		}
		return $box;
	}

	function toast( message, type, timeout ) {
		if ( ! message ) {
			return;
		}

		var $item = $( '<div class="aouwal-toast"></div>' )
			.addClass( 'is-' + ( type || 'info' ) )
			.append( $( '<span class="aouwal-toast-message"></span>' ).text( message ) )
			.append(
				$( '<button type="button" class="aouwal-toast-close"></button>' )
					.attr( 'aria-label', config.dismiss || 'Dismiss' )
					.text( '×' )
			);

		container().append( $item );

		var timer = window.setTimeout( function () {
			$item.addClass( 'is-leaving' );
			window.setTimeout( function () {
				$item.remove();
			}, 180 );
		}, timeout || 6000 );

		$item.find( '.aouwal-toast-close' ).on( 'click', function () {
			window.clearTimeout( timer );
			$item.remove();
		} );
	}

	function flash( message, type ) {
		try {
			window.sessionStorage.setItem( flashKey, JSON.stringify( { message: message, type: type || 'success' } ) );
		} catch ( e ) {}
	}

	$( function () {
		var raw = '';
		try {
			raw = window.sessionStorage.getItem( flashKey ) || '';
			window.sessionStorage.removeItem( flashKey );
		} catch ( e ) {}

		if ( raw ) {
			try {
				var data = JSON.parse( raw );
				toast( data.message, data.type );
			} catch ( e ) {}
		}

		var $deployForm = $( 'form.aouwal-deploy-settings' );
		var $targetTables = $deployForm.children( 'table.form-table' );
		if ( $deployForm.length && $targetTables.length && ! $deployForm.find( '.aouwal-deploy-target-card' ).length ) {
			var $grid  = $( '<div class="aouwal-deploy-targets-grid"></div>' );
			var $panel = $( '<div class="aouwal-deploy-settings-panel" hidden></div>' );
			var $panelHead = $( '<div class="aouwal-deploy-settings-head"></div>' )
				.append( $( '<h3></h3>' ) )
				.append(
					$( '<button type="button" class="button-link"></button>' )
						.text( config.close || 'Close' )
						.on( 'click', function () {
							$panel.attr( 'hidden', 'hidden' );
							$submit.attr( 'hidden', 'hidden' );
						} )
				);
			$panel.append( $panelHead );
			var $submit = $deployForm.find( '.submit' ).attr( 'hidden', 'hidden' );

			$targetTables.first().before( $grid );
			$targetTables.first().before( $panel );

			$targetTables.each( function () {
				var $table  = $( this );
				var $fields = $table.next( 'div[id$="-fields"]' );
				if ( ! $fields.length ) {
					return;
				}
				var title = $.trim( $table.find( 'th' ).first().text() );
				if ( ! title ) {
					return;
				}
				var slug = ( $fields.attr( 'id' ) || '' ).replace( /^aouwal-/, '' ).replace( /-fields$/, '' );
				if ( ! slug ) {
					return;
				}

				var $checkbox = $table.find( 'input[type="checkbox"]' ).first();
				var enabled   = $checkbox.is( ':checked' );
				var $status   = $( '<span class="aouwal-deploy-status"></span>' )
					.text( enabled ? ( config.enabled || 'Enabled' ) : ( config.off || 'Off' ) )
					.toggleClass( 'is-on', enabled );
				var $card     = $( '<section class="aouwal-card aouwal-deploy-target-card"></section>' );
				var $head     = $( '<div class="aouwal-card-head"></div>' )
					.append(
						$( '<div></div>' )
							.append( $( '<p class="aouwal-eyebrow"></p>' ).text( config.target || 'Host' ) )
							.append( $( '<h2></h2>' ).text( title ) )
					)
					.append( $status );
				var $body     = $( '<div class="aouwal-deploy-target-body"></div>' );
				var $desc     = $table.find( '.description' ).first().text();
				var $button   = $( '<button type="button" class="button button-primary"></button>' )
					.text( ( config.configure || 'Configure' ) + ' ' + title )
					.attr( 'data-target', slug );
				var $settings = $( '<div class="aouwal-deploy-target-settings"></div>' )
					.attr( 'data-target', slug )
					.attr( 'hidden', 'hidden' );

				if ( $desc ) {
					$body.append( $( '<p class="description"></p>' ).text( $desc ) );
				}
				$body.append( $button );
				$card.append( $head, $body );
				$grid.append( $card );

				$table.find( 'th' ).first().addClass( 'aouwal-deploy-hidden-label' );
				$settings.append( $table, $fields );
				$panel.append( $settings );

				$button.on( 'click', function () {
					$panel.removeAttr( 'hidden' );
					$submit.removeAttr( 'hidden' );
					$panel.find( '.aouwal-deploy-target-settings' ).attr( 'hidden', 'hidden' );
					$settings.removeAttr( 'hidden' );
					$panelHead.find( 'h3' ).text( ( config.configure || 'Configure' ) + ' ' + title );
					$panel[ 0 ].scrollIntoView( { behavior: 'smooth', block: 'start' } );
				} );

				$checkbox.on( 'change', function () {
					$status
						.text( this.checked ? ( config.enabled || 'Enabled' ) : ( config.off || 'Off' ) )
						.toggleClass( 'is-on', this.checked );
				} );
			} );
		}

		var $log = $( '#aouwal-log' );
		if ( $log.length ) {
			try {
				var savedLog = JSON.parse( window.sessionStorage.getItem( 'aouwalExportLog' ) || '[]' );
				if ( $.isArray( savedLog ) && savedLog.length ) {
					$log.empty();
					savedLog.forEach( function ( line ) {
						$log.append( $( '<div>' ).text( line ) );
					} );
					$log.scrollTop( $log[ 0 ].scrollHeight );
				}
			} catch ( e ) {}
		}

		var $settings = $( 'form.aouwal-settings' );
		if ( $settings.length ) {
			var dirty = false;
			var $dirtyStatus = $( '<span class="aouwal-dirty-status"></span>' )
				.text( config.unsaved || 'Unsaved changes' )
				.hide()
				.prependTo( $settings.find( '.submit' ) );

			$settings.on( 'change input', ':input', function () {
				dirty = true;
				$dirtyStatus.show();
			} );
			$settings.on( 'submit', function () {
				dirty = false;
				$dirtyStatus.hide();
			} );
			$( window ).on( 'beforeunload', function () {
				if ( dirty ) {
					return '';
				}
			} );

			var $headings = $settings.children( 'h2' );
			if ( $headings.length && ! $settings.find( '.aouwal-accordion' ).length ) {
				var $tools = $( '<div class="aouwal-accordion-tools"></div>' )
					.append(
						$( '<input type="search" class="aouwal-settings-search" />' )
							.attr( 'placeholder', config.searchSettings || 'Search settings…' )
					)
					.append(
						$( '<button type="button" class="button button-small" data-aouwal-expand="1"></button>' )
							.text( config.expandAll || 'Expand all' )
					)
					.append(
						$( '<button type="button" class="button button-small" data-aouwal-collapse="1"></button>' )
							.text( config.collapseAll || 'Collapse all' )
					);

				$headings.each( function ( index ) {
					var $heading = $( this );
					var $table   = $heading.next( 'table.form-table' );
					if ( ! $table.length ) {
						return;
					}

					var $details = $( '<details class="aouwal-accordion aouwal-card aouwal-settings-section"></details>' );
					var $summary = $( '<summary></summary>' ).append(
						$( '<span class="aouwal-accordion-title"></span>' ).text( $heading.text() )
					);
					var $body = $( '<div class="aouwal-accordion-body"></div>' ).append( $table );

					$details.append( $summary, $body );
					$heading.replaceWith( $details );
					if ( 0 === index ) {
						$details.attr( 'open', 'open' );
					}
				} );

				$settings.prepend( $tools );
				$tools.on( 'click', '[data-aouwal-expand]', function () {
					$settings.find( 'details.aouwal-accordion' ).attr( 'open', 'open' );
				} );
				$tools.on( 'click', '[data-aouwal-collapse]', function () {
					$settings.find( 'details.aouwal-accordion' ).removeAttr( 'open' );
				} );
				$tools.on( 'input', '.aouwal-settings-search', function () {
					var query = $.trim( $( this ).val() ).toLowerCase();
					$settings.find( 'details.aouwal-accordion' ).each( function () {
						var $details = $( this );
						var match    = ! query || $details.text().toLowerCase().indexOf( query ) !== -1;
						$details.toggle( match );
						if ( query && match ) {
							$details.attr( 'open', 'open' );
						}
					} );
				} );
			}
		}
	} );

	config.toast = toast;
	config.flash = flash;
	window.AOUWAL_UI = config;
} )( jQuery );
