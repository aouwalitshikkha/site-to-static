/**
 * Guard against mojibake in shipped JavaScript.
 */

const fs = require( 'fs' );
const path = require( 'path' );

const roots = [
	path.join( __dirname, '..', '..', 'admin', 'assets' ),
	path.join( __dirname, '..', '..', 'assets' ),
];

const files = roots.flatMap( ( dir ) =>
	fs.readdirSync( dir )
		.filter( ( name ) => name.endsWith( '.js' ) )
		.map( ( name ) => ( { dir, name, file: path.join( dir, name ) } ) )
);

// Sequences produced when UTF-8 is decoded as Windows-1252 and re-encoded.
const mojibake = /(?:Â|â€|Ã|�)/;

describe( 'shipped JavaScript encoding', () => {
	it( 'finds JavaScript files to scan', () => {
		expect( files.length ).toBeGreaterThan( 0 );
	} );

	it.each( files )( '$name has no mojibake or BOM', ( { file } ) => {
		const text = fs.readFileSync( file, 'utf8' );

		expect( text.charCodeAt( 0 ) ).not.toBe( 0xfeff );
		expect( text.match( mojibake ) ).toBeNull();
	} );
} );
