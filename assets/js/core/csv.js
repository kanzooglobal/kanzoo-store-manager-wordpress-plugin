/**
 * Reading and writing the kind of file a spreadsheet produces.
 *
 * Small on purpose, and correct about the two things that actually break: a
 * field containing a comma, and a field containing a line break. Both are
 * ordinary in a product catalogue — "Bowl, large" and a multi-line note — and
 * both turn a split-on-comma parser into a silent data corruption rather than
 * an error.
 *
 * Done in the browser rather than on the server so that a file somebody picked
 * is read where they picked it, and nothing is sent anywhere until they have
 * been shown what it would do.
 */

/**
 * Turn the text of a CSV file into rows of fields.
 *
 * @param {string} text File contents.
 *
 * @return {Array<Array<string>>} Rows.
 */
export function parseCsv( text ) {
	const rows = [];
	let field = '';
	let row = [];
	let quoted = false;

	// A file saved on Windows, or by Excel anywhere, uses CRLF. Normalising
	// first means the state machine below only has one line ending to know
	// about, and a stray \r cannot end up on the end of every last field.
	const source = String( text ).replace( /^﻿/, '' ).replace( /\r\n?/g, '\n' );

	for ( let at = 0; at < source.length; at += 1 ) {
		const character = source[ at ];

		if ( quoted ) {
			if ( character !== '"' ) {
				field += character;
				continue;
			}

			// Two quotes inside a quoted field are one literal quote.
			if ( source[ at + 1 ] === '"' ) {
				field += '"';
				at += 1;
				continue;
			}

			quoted = false;
			continue;
		}

		if ( character === '"' && field === '' ) {
			quoted = true;
			continue;
		}

		if ( character === ',' ) {
			row.push( field );
			field = '';
			continue;
		}

		if ( character === '\n' ) {
			row.push( field );
			rows.push( row );
			field = '';
			row = [];
			continue;
		}

		field += character;
	}

	if ( field !== '' || row.length > 0 ) {
		row.push( field );
		rows.push( row );
	}

	// A file that ends with a newline produces one empty trailing row, which is
	// not a product with no code — it is the end of the file.
	return rows.filter( ( entry ) => entry.some( ( value ) => value.trim() !== '' ) );
}

/**
 * Turn a CSV file into objects keyed by its header row.
 *
 * @param {string} text File contents.
 *
 * @return {{headers: Array<string>, rows: Array<Object>}} Parsed file.
 */
export function readCsv( text ) {
	const raw = parseCsv( text );

	if ( raw.length === 0 ) {
		return { headers: [], rows: [] };
	}

	const headers = raw[ 0 ].map( ( name ) => name.trim() );

	return {
		headers,
		rows: raw.slice( 1 ).map( ( values ) => {
			const entry = {};

			headers.forEach( ( name, index ) => {
				entry[ name ] = ( values[ index ] ?? '' ).trim();
			} );

			return entry;
		} ),
	};
}

/**
 * Turn rows into the text of a CSV file.
 *
 * @param {Array<string>} columns Column keys, in order.
 * @param {Array<Object>} rows    Rows.
 *
 * @return {string} File contents.
 */
export function buildCsv( columns, rows ) {
	const escape = ( value ) => {
		const text = value === null || value === undefined ? '' : String( value );

		return /[",\n]/.test( text ) ? `"${ text.replace( /"/g, '""' ) }"` : text;
	};

	return [ columns.join( ',' ) ]
		.concat( rows.map( ( row ) => columns.map( ( column ) => escape( row[ column ] ) ).join( ',' ) ) )
		.join( '\n' );
}

/**
 * Hand a file to the person, named.
 *
 * The byte order mark is there because Excel reads a UTF-8 file without one as
 * the system's own encoding, which turns every accented name in a European
 * catalogue into mojibake the moment it is opened.
 *
 * @param {string} filename What to call it.
 * @param {string} contents File contents.
 */
export function downloadCsv( filename, contents ) {
	const blob = new Blob( [ '﻿' + contents ], { type: 'text/csv;charset=utf-8;' } );
	const url = URL.createObjectURL( blob );
	const link = document.createElement( 'a' );

	link.href = url;
	link.download = filename;
	document.body.append( link );
	link.click();
	link.remove();

	// Revoked on the next turn of the loop: revoking it immediately races the
	// download in some browsers and produces an empty file.
	setTimeout( () => URL.revokeObjectURL( url ), 0 );
}
