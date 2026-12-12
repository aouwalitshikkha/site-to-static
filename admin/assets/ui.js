/* global jQuery */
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

		var $flash = $( '#aouwal-flash' );
		if ( $flash.length ) {
			toast( $flash.attr( 'data-message' ), $flash.attr( 'data-type' ) || 'success' );
			$flash.remove();
		}

		var $log = $( '#aouwal-log' );
		if ( $log.length ) {
			try {
				var savedLog = JSON.parse( window.sessionStorage.getItem( 'aouwalExportLog' ) || '[]' );
				if ( Array.isArray( savedLog ) && savedLog.length ) {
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
					var query = String( $( this ).val() || '' ).trim().toLowerCase();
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

	// Show only the fields for the selected comments provider.
	function syncCommentsProvider() {
		var select = document.querySelector( '[data-aouwal-comments-provider]' );
		if ( ! select ) {
			return;
		}

		var groups = document.querySelectorAll( '.aouwal-comments-provider' );
		function sync() {
			for ( var i = 0; i < groups.length; i++ ) {
				var on = groups[ i ].getAttribute( 'data-provider' ) === select.value;
				groups[ i ].hidden = ! on;
			}
		}

		select.addEventListener( 'change', sync );
		sync();
	}

	// Show only the options for the selected search engine.
	function syncSearchEngine() {
		var radios = document.querySelectorAll( '[data-aouwal-search-engine] input[type="radio"]' );
		if ( ! radios.length ) {
			return;
		}

		var blocks = document.querySelectorAll( '[data-search-engine]' );
		function sync() {
			var value = '';
			for ( var i = 0; i < radios.length; i++ ) {
				if ( radios[ i ].checked ) {
					value = radios[ i ].value;
				}
			}
			for ( var j = 0; j < blocks.length; j++ ) {
				blocks[ j ].hidden = blocks[ j ].getAttribute( 'data-search-engine' ) !== value;
			}
		}

		for ( var i = 0; i < radios.length; i++ ) {
			radios[ i ].addEventListener( 'change', sync );
		}
		sync();
	}

	function syncSettingsPanels() {
		syncCommentsProvider();
		syncSearchEngine();
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', syncSettingsPanels );
	} else {
		syncSettingsPanels();
	}

	config.toast = toast;
	config.flash = flash;
	window.AOUWAL_UI = config;
} )( jQuery );
