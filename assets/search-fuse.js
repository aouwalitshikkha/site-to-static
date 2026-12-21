/**
 * Offline Fuse.js static search.
 *
 * The Fuse.js runtime and the index are loaded from the exported folder.
 * Nothing is fetched from a CDN and no request leaves the static site.
 */
( function () {
	'use strict';

	var script = document.currentScript || document.querySelector( 'script[data-aouwal-search-assets][data-index]' );
	if ( ! script || ! script.dataset.index ) {
		return;
	}

	var indexPromise = null;
	var index = null;
	var fuse = null;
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
				if ( typeof window.Fuse === 'function' && data && Array.isArray( data.pages ) ) {
					fuse = new window.Fuse( data.pages, {
						keys: [
							{ name: 'title', weight: 0.4 },
							{ name: 'headings', weight: 0.3 },
							{ name: 'excerpt', weight: 0.15 },
							{ name: 'text', weight: 0.15 },
						],
						threshold: 0.35,
						ignoreLocation: true,
						minMatchCharLength: 2,
					} );
				}
				return data;
			} )
			.catch( function () {
				index = { pages: [], truncated: false, error: true };
				fuse = null;
				return index;
			} );
		return indexPromise;
	}

	function linkFor( page ) {
		var path = String( page.url || '/' );
		return new URL( path.replace( /^\//, '' ), root ).href;
	}

	function render( box, query ) {
		var list = box.querySelector( '.aouwal-search-results' );
		var status = box.querySelector( '.aouwal-search-status' );
		if ( ! list || ! status ) {
			return;
		}
		list.textContent = '';

		if ( ! query ) {
			status.textContent = '';
			return;
		}
		if ( ! index || index.error || ! fuse || typeof fuse.search !== 'function' ) {
			status.textContent = 'Search is unavailable.';
			return;
		}

		var matches = fuse.search( query ).slice( 0, 10 );
		if ( ! matches.length ) {
			status.textContent = 'No results.';
			return;
		}

		status.textContent = matches.length + ( matches.length === 1 ? ' result' : ' results' ) +
			( index.truncated ? ' (index capped)' : '' );

		matches.forEach( function ( match ) {
			var page = match && match.item ? match.item : {};
			var item = document.createElement( 'li' );
			var link = document.createElement( 'a' );
			link.href = linkFor( page );
			link.textContent = page.title || page.url;
			item.appendChild( link );

			if ( page.excerpt ) {
				var excerpt = document.createElement( 'span' );
				excerpt.className = 'aouwal-search-excerpt';
				excerpt.textContent = page.excerpt;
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
			if ( ! query ) {
				render( box, '' );
				return;
			}
			load().then( function () {
				render( box, query );
			} );
		}

		input.addEventListener( 'input', function () {
			window.clearTimeout( timer );
			timer = window.setTimeout( run, 120 );
		} );
		input.addEventListener( 'focus', load );
	} );
}() );
