/* global AOUWAL_SEARCH */
/**
 * Offline static search.
 *
 * The index is generated during the export and fetched from the same folder.
 * No network request leaves the exported site.
 */
( function () {
	'use strict';

	var script = document.currentScript || document.querySelector( 'script[data-aouwal-search-assets][data-index]' );
	if ( ! script || ! script.dataset.index ) {
		return;
	}

	var indexPromise = null;
	var index = null;
	var root = new URL( '.', new URL( script.dataset.index, document.baseURI ) );
	var boxes = Array.prototype.slice.call( document.querySelectorAll( '[data-aouwal-search]' ) );

	if ( ! boxes.length ) {
		return;
	}

	function load() {
		if ( indexPromise ) {
			return indexPromise;
		}
		indexPromise = fetch( script.dataset.index, { credentials: 'same-origin' } )
			.then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( 'HTTP ' + response.status );
				}
				return response.json();
			} )
			.then( function ( data ) {
				index = data;
				return data;
			} )
			.catch( function () {
				index = { pages: [], truncated: false, error: true };
				return index;
			} );
		return indexPromise;
	}

	function score( page, terms ) {
		var title = String( page.title || '' ).toLowerCase();
		var headings = ( page.headings || [] ).join( ' ' ).toLowerCase();
		var text = String( page.text || '' ).toLowerCase();
		var total = 0;

		for ( var i = 0; i < terms.length; i++ ) {
			var term = terms[ i ];
			if ( title.indexOf( term ) !== -1 ) {
				total += 8;
			} else if ( headings.indexOf( term ) !== -1 ) {
				total += 5;
			} else if ( text.indexOf( term ) !== -1 ) {
				total += 2;
			} else {
				return -1;
			}
		}
		return total;
	}

	function linkFor( page ) {
		var path = String( page.url || '/' );
		return new URL( path.replace( /^\//, '' ), root ).href;
	}

	function render( box, terms ) {
		var list = box.querySelector( '.aouwal-search-results' );
		var status = box.querySelector( '.aouwal-search-status' );
		if ( ! list || ! status ) {
			return;
		}
		list.textContent = '';

		if ( ! terms.length ) {
			status.textContent = '';
			return;
		}
		if ( ! index || index.error ) {
			status.textContent = 'Search is unavailable.';
			return;
		}

		var matches = [];
		var pages = index.pages || [];
		for ( var i = 0; i < pages.length; i++ ) {
			var value = score( pages[ i ], terms );
			if ( value >= 0 ) {
				matches.push( { page: pages[ i ], score: value } );
			}
		}
		matches.sort( function ( a, b ) {
			return b.score - a.score;
		} );
		matches = matches.slice( 0, 10 );

		if ( ! matches.length ) {
			status.textContent = 'No results.';
			return;
		}

		status.textContent = matches.length + ( matches.length === 1 ? ' result' : ' results' ) +
			( index.truncated ? ' (index capped)' : '' );

		matches.forEach( function ( match ) {
			var item = document.createElement( 'li' );
			var link = document.createElement( 'a' );
			link.href = linkFor( match.page );
			link.textContent = match.page.title || match.page.url;
			item.appendChild( link );

			if ( match.page.excerpt ) {
				var excerpt = document.createElement( 'span' );
				excerpt.className = 'aouwal-search-excerpt';
				excerpt.textContent = match.page.excerpt;
				item.appendChild( excerpt );
			}
			list.appendChild( item );
		} );
	}

	boxes.forEach( function ( box ) {
		var input = document.createElement( 'input' );
		input.type = 'search';
		input.className = 'aouwal-search-input';
		input.placeholder = 'Search this site';
		input.setAttribute( 'aria-label', 'Search this site' );

		var status = document.createElement( 'p' );
		status.className = 'aouwal-search-status';
		status.setAttribute( 'role', 'status' );
		status.setAttribute( 'aria-live', 'polite' );

		var list = document.createElement( 'ul' );
		list.className = 'aouwal-search-results';

		box.textContent = '';
		box.appendChild( input );
		box.appendChild( status );
		box.appendChild( list );

		var timer = 0;
		function run() {
			var query = input.value.trim();
			var terms = query.toLowerCase().split( /\s+/ ).filter( Boolean );
			if ( ! terms.length ) {
				render( box, [] );
				return;
			}
			load().then( function () {
				render( box, terms );
			} );
		}

		input.addEventListener( 'input', function () {
			window.clearTimeout( timer );
			timer = window.setTimeout( run, 120 );
		} );
		input.addEventListener( 'focus', load );
	} );
}() );
