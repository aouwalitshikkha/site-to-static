/* global AOUWAL_RULES */
/**
 * URL rules tester.
 *
 * Sends the URL and the current textarea text to the AJAX endpoint, which
 * parses the rules the same way discovery does, and renders why the URL is
 * included or excluded.
 */
( function () {
	'use strict';

	var input = document.getElementById( 'aouwal_rule_test_url' );
	var button = document.getElementById( 'aouwal_rule_test_button' );
	var result = document.getElementById( 'aouwal_rule_test_result' );
	var box = document.getElementById( 'aouwal_url_rules' );

	if ( ! input || ! button || ! result || ! box || ! window.AOUWAL_RULES ) {
		return;
	}

	var running = false;

	function render( className, text ) {
		result.className = 'aouwal-rule-result ' + className;
		result.textContent = text;
	}

	function run() {
		if ( running ) {
			return;
		}

		var url = input.value.trim();
		if ( ! url ) {
			render( 'is-error', AOUWAL_RULES.i18n.enterUrl );
			input.focus();
			return;
		}

		running = true;
		button.disabled = true;
		render( 'is-loading', AOUWAL_RULES.i18n.testing );

		var body = new URLSearchParams();
		body.set( 'action', 'aouwal_test_url_rules' );
		body.set( 'nonce', AOUWAL_RULES.nonce );
		body.set( 'url', url );
		body.set( 'rules', box.value );

		fetch( AOUWAL_RULES.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		} )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( json ) {
				if ( ! json || ! json.success || ! json.data ) {
					throw new Error( ( json && json.data && json.data.message ) || AOUWAL_RULES.i18n.failed );
				}
				render( json.data.allowed ? 'is-include' : 'is-exclude', json.data.message );
			} )
			.catch( function ( error ) {
				render( 'is-error', error.message || AOUWAL_RULES.i18n.failed );
			} )
			.finally( function () {
				running = false;
				button.disabled = false;
			} );
	}

	button.addEventListener( 'click', run );
	input.addEventListener( 'keydown', function ( event ) {
		if ( 'Enter' === event.key ) {
			event.preventDefault();
			run();
		}
	} );
}() );
