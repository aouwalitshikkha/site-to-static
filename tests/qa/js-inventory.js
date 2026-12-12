#!/usr/bin/env node
/**
 * AST inventory of the plugin's JavaScript.
 *
 * Parses every shipped script with @babel/parser and prints a JSON array of
 * functions, method/arrow functions, anonymous callbacks, jQuery .on()
 * handlers, addEventListener handlers and $( function ) ready callbacks.
 *
 * Usage: node tests/qa/js-inventory.js [--dir admin/assets --dir assets]
 */

const fs = require( 'fs' );
const path = require( 'path' );
const parser = require( '@babel/parser' );

const root = path.join( __dirname, '..', '..' );
const dirs = [ 'admin/assets', 'assets' ];
const files = [];

for ( const dir of dirs ) {
	const full = path.join( root, dir );
	if ( ! fs.existsSync( full ) ) {
		continue;
	}
	for ( const name of fs.readdirSync( full ).sort() ) {
		if ( name.endsWith( '.js' ) ) {
			files.push( `${ dir }/${ name }` );
		}
	}
}

const entries = [];

for ( const file of files ) {
	const source = fs.readFileSync( path.join( root, file ), 'utf8' );
	let ast;

	try {
		ast = parser.parse( source, { sourceType: 'script', errorRecovery: false } );
	} catch ( error ) {
		process.stderr.write( `Cannot parse ${ file }: ${ error.message }\n` );
		process.exit( 1 );
	}

	const names = new Map();

	/**
	 * Whether a node is a function.
	 *
	 * @param {Object} node Node.
	 * @return {boolean} True for functions and arrows.
	 */
	function isFunction( node ) {
		return !! node && [
			'FunctionDeclaration',
			'FunctionExpression',
			'ArrowFunctionExpression',
			'ObjectMethod',
			'ClassMethod',
		].includes( node.type );
	}

	/**
	 * Source slice.
	 *
	 * @param {Object} node Node.
	 * @return {string} Text.
	 */
	function slice( node ) {
		return node ? source.slice( node.start, node.end ) : '';
	}

	/**
	 * Readable receiver for an event registration.
	 *
	 * @param {Object} node Callee object.
	 * @return {string} Selector or receiver.
	 */
	function receiverName( node ) {
		const text = slice( node ).trim();
		const quoted = text.match( /^[\s\S]*?\(\s*'([^']*)'\s*\)$/ );
		if ( quoted ) {
			return quoted[ 1 ];
		}
		if ( /\bdocument\b/.test( text ) ) {
			return 'document';
		}
		if ( /\bwindow\b/.test( text ) ) {
			return 'window';
		}
		return text;
	}

	/**
	 * Name one function if it has a natural name.
	 *
	 * @param {Object} fn       Function node.
	 * @param {string} name     Candidate name.
	 * @return {void}
	 */
	function nameFunction( fn, name ) {
		if ( isFunction( fn ) && name && ! names.has( fn ) ) {
			names.set( fn, name );
		}
	}

	/**
	 * First pass: declarations, variable functions, event registrations,
	 * ready callbacks and object/class methods get names.
	 *
	 * @param {Object} node Node.
	 * @param {Object} parent Parent node.
	 * @return {void}
	 */
	function collect( node, parent ) {
		if ( ! node || typeof node.type !== 'string' ) {
			return;
		}

		if ( node.type === 'FunctionDeclaration' && node.id ) {
			nameFunction( node, node.id.name );
		}

		if ( node.type === 'VariableDeclarator' && node.id.type === 'Identifier' && isFunction( node.init ) ) {
			nameFunction( node.init, node.id.name );
		}

		if ( node.type === 'ObjectProperty' && isFunction( node.value ) && node.key ) {
			nameFunction( node.value, node.key.name || node.key.value );
		}

		if ( node.type === 'ObjectMethod' && node.key ) {
			nameFunction( node, node.key.name || node.key.value );
		}

		if ( node.type === 'ClassMethod' && node.key ) {
			nameFunction( node, node.key.name || node.key.value );
		}

		if ( node.type === 'CallExpression' && node.callee.type === 'MemberExpression' ) {
			const property = node.callee.property.name || node.callee.property.value;
			if ( 'on' === property || 'addEventListener' === property ) {
				const event = node.arguments[ 0 ] && 'StringLiteral' === node.arguments[ 0 ].type
					? node.arguments[ 0 ].value
					: '';
				let target = '';
				if ( 'on' === property ) {
					const second = node.arguments[ 1 ];
					if ( second && 'StringLiteral' === second.type ) {
						target = second.value;
					} else {
						target = receiverName( node.callee.object );
					}
				} else {
					target = receiverName( node.callee.object );
				}

				const handler = node.arguments.find( isFunction );
				if ( handler ) {
					nameFunction( handler, `${ 'on' === property ? 'on' : 'listen' }:${ event }:${ target }` );
				}
			}
		}

		if ( node.type === 'CallExpression' && 'Identifier' === node.callee.type && [ '$', 'jQuery' ].includes( node.callee.name ) ) {
			const handler = node.arguments.find( isFunction );
			if ( handler && 1 === node.arguments.length ) {
				nameFunction( handler, 'ready' );
			}
		}

		// ( function () { ... } )() and ( function ( $ ) { ... } )( jQuery )
		if ( node.type === 'CallExpression' && isFunction( node.callee ) ) {
			nameFunction( node.callee, 'iife' );
		}

		for ( const key of Object.keys( node ) ) {
			if ( 'loc' === key || 'start' === key || 'end' === key ) {
				continue;
			}
			const child = node[ key ];
			if ( Array.isArray( child ) ) {
				for ( const item of child ) {
					if ( item && typeof item.type === 'string' ) {
						collect( item, node );
					}
				}
			} else if ( child && typeof child.type === 'string' ) {
				collect( child, node );
			}
		}
	}

	collect( ast.program, null );

	const used = new Map();
	const counter = new Map();

	/**
	 * Second pass: emit one entry per function with its parent.
	 *
	 * @param {Object} node   Node.
	 * @param {string} parent Nearest named parent function.
	 * @return {void}
	 */
	function emit( node, parent ) {
		if ( ! node || typeof node.type !== 'string' ) {
			return;
		}

		let currentParent = parent;

		if ( isFunction( node ) ) {
			let name = names.get( node );

			if ( ! name ) {
				const key = parent || 'top';
				const index = ( counter.get( key ) || 0 ) + 1;
				counter.set( key, index );
				name = `callback:${ key }#${ index }`;
			}

			if ( used.has( name ) ) {
				const count = used.get( name ) + 1;
				used.set( name, count );
				name = `${ name } #${ count }`;
			} else {
				used.set( name, 1 );
			}

			entries.push( {
				file,
				name,
				line: node.loc.start.line,
				kind: names.has( node ) ? 'function' : 'anonymous callback',
				parent: parent || '',
			} );

			currentParent = name;
		}

		for ( const key of Object.keys( node ) ) {
			if ( 'loc' === key || 'start' === key || 'end' === key ) {
				continue;
			}
			const child = node[ key ];
			if ( Array.isArray( child ) ) {
				for ( const item of child ) {
					if ( item && typeof item.type === 'string' ) {
						emit( item, currentParent );
					}
				}
			} else if ( child && typeof child.type === 'string' ) {
				emit( child, currentParent );
			}
		}
	}

	emit( ast.program, '' );
}

process.stdout.write( `${ JSON.stringify( entries, null, '\t' ) }\n` );
