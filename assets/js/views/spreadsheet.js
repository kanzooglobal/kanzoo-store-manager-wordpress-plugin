/**
 * Taking the catalogue out to a spreadsheet, and bringing numbers back.
 *
 * What a shop asks for is narrow and common: a supplier sends a new price list,
 * or a stock take comes back on a spreadsheet, and a hundred products need one
 * or two numbers changed. WooCommerce's own importer can do far more than that
 * — create products, delete them, rewrite descriptions, move images — and it
 * lives in wp-admin where somebody who understands those consequences is
 * standing. This is the small, safe half of it.
 *
 * Nothing is written until the person has been shown, row by row, what would
 * change. That is not politeness: a bulk write driven by a file somebody
 * received by email is exactly the operation that must not happen on one press.
 */

import { el, replaceChildren } from '../core/dom.js';
import { sprintf } from '../core/format.js';
import { buildCsv, downloadCsv, readCsv } from '../core/csv.js';
import { alert, button, setBusy, skeleton, table } from '../ui/components.js';
import { dialog } from '../ui/modal.js';

/**
 * Fetch the catalogue as it is currently filtered and hand it over as a file.
 *
 * @param {Object} context View context.
 * @param {Object} filters The list screen's current filters.
 * @param {Node}   control The button, so it can show it is working.
 */
export async function exportProducts( context, filters, control ) {
	const { api, strings, toasts } = context;

	setBusy( control, true );

	try {
		const { data, meta } = await api.request( 'products/export', {
			method: 'GET',
			params: filters,
			envelope: true,
		} );

		if ( data.length === 0 ) {
			toasts.error( strings.exportNothing );

			return;
		}

		downloadCsv( strings.exportFilename, buildCsv( meta.columns, data ) );

		// A cap that was hit silently would be half a catalogue in a file
		// somebody is about to send a supplier.
		toasts.success(
			meta.truncated
				? sprintf( strings.exportTruncated, String( data.length ) )
				: ( 1 === data.length ? strings.exportDoneOne : sprintf( strings.exportDone, String( data.length ) ) )
		);
	} catch ( error ) {
		toasts.error( ( error && error.message ) || strings.genericError );
	} finally {
		setBusy( control, false );
	}
}

/**
 * Read a file the person picked, show what it would do, and do it if they say so.
 *
 * @param {Object}   context View context.
 * @param {File}     file    The picked file.
 * @param {Function} onDone  Called after products were changed.
 */
export async function importProducts( context, file, onDone ) {
	const { api, strings, toasts } = context;

	let parsed;

	try {
		parsed = readCsv( await file.text() );
	} catch ( error ) {
		toasts.error( strings.importUnreadable );

		return;
	}

	if ( parsed.rows.length === 0 ) {
		toasts.error( strings.importEmpty );

		return;
	}

	if ( ! parsed.headers.includes( 'sku' ) ) {
		toasts.error( strings.importNeedsSku );

		return;
	}

	const applied = await dialog( { title: strings.importTitle, size: 'wide' }, ( close ) => {
		const body = el( 'div', {}, skeleton( { rows: 4 } ) );
		const apply = button( { label: strings.importApply, variant: 'primary', onClick: () => run() } );

		/**
		 * Whether the file has been applied, so closing reloads the list.
		 *
		 * @type {boolean}
		 */
		let finished = false;

		const dismiss = button( { label: strings.cancel, variant: 'secondary', onClick: () => close( finished ) } );

		apply.disabled = true;

		/**
		 * The rows exactly as the preview showed them.
		 *
		 * @type {Array<Object>}
		 */
		let previewed = [];

		/**
		 * Ask the server what the file would do, then what it did.
		 *
		 * @param {boolean} write Whether to write.
		 */
		const ask = async ( write ) => {
			const result = await api.post( 'products/import', { rows: write ? withPreview( parsed.rows, previewed ) : parsed.rows, apply: write } );

			replaceChildren( body, summary( context, result ), rowsTable( context, result ) );

			return result;
		};

		/**
		 * Show what would happen.
		 */
		const preview = async () => {
			try {
				const result = await ask( false );

				previewed = result.rows || [];
				apply.disabled = result.willChange === 0;
			} catch ( error ) {
				replaceChildren(
					body,
					alert( { tone: 'danger', title: strings.somethingWentWrong, text: ( error && error.message ) || strings.genericError } )
				);
			}
		};

		/**
		 * Do it.
		 */
		const run = async () => {
			setBusy( apply, true );

			try {
				const result = await ask( true );

				toasts.success( 1 === Number( result.willChange ) ? strings.importDoneOne : sprintf( strings.importDone, String( result.willChange ) ) );

				// A row refused only now — its stock moved after the preview —
				// stays on screen with its reason, because closing would leave
				// the person believing the whole file went in.
				const shown = new Map( previewed.map( ( entry ) => [ entry.line, entry ] ) );
				const refusedNow = ( result.rows || [] ).some(
					( row ) => row.problem && ! ( shown.get( row.line ) || {} ).problem
				);

				if ( refusedNow ) {
					finished = true;
					apply.remove();
					replaceChildren( dismiss, el( 'span', {}, strings.importClose ) );
					dismiss.focus();

					return;
				}

				close( true );
			} catch ( error ) {
				replaceChildren(
					body,
					alert( { tone: 'danger', title: strings.somethingWentWrong, text: ( error && error.message ) || strings.genericError } )
				);
			} finally {
				setBusy( apply, false );
			}
		};

		preview();

		return {
			body,
			actions: [ dismiss, apply ],
		};
	} );

	if ( applied ) {
		onDone();
	}
}

/**
 * The file's rows, each carrying the quantity its preview showed as current.
 *
 * A quantity in the file is written as it stands, not as a change to what is on
 * the shelf, so a sale made between the preview and "Make these changes" would
 * be written over. The server compares each row's stock with the number shown
 * here and leaves a row whose stock has moved alone, saying why.
 *
 * @param {Array<Object>} rows      The file's rows.
 * @param {Array<Object>} previewed The preview's rows, each naming the line it describes.
 *
 * @return {Array<Object>} Rows to apply.
 */
function withPreview( rows, previewed ) {
	const byLine = new Map( previewed.map( ( entry ) => [ entry.line, entry ] ) );

	return rows.map( ( row, index ) => {
		const shown = byLine.get( index + 1 );
		const stock = shown && shown.changes && shown.changes.stockQuantity;

		return { ...row, previewed: stock ? { stockQuantity: stock.from } : {} };
	} );
}

/**
 * What the file amounts to, in one line.
 *
 * @param {Object} context View context.
 * @param {Object} result  Server answer.
 *
 * @return {Node} Summary.
 */
function summary( context, result ) {
	const { strings } = context;

	if ( result.willChange === 0 && result.problems === 0 ) {
		return alert( { tone: 'info', title: strings.importNothingToDoTitle, text: strings.importNothingToDoText } );
	}

	return alert( {
		tone: result.problems > 0 ? 'warning' : 'info',
		title: result.applied ? strings.importAppliedTitle : strings.importPreviewTitle,
		text: sprintf(
			result.applied ? strings.importAppliedText : strings.importPreviewText,
			String( result.willChange ),
			String( result.problems )
		),
	} );
}

/**
 * Row by row, what would change and what could not.
 *
 * @param {Object} context View context.
 * @param {Object} result  Server answer.
 *
 * @return {Node} Table.
 */
function rowsTable( context, result ) {
	const { strings } = context;

	// Rows that change nothing and have no problem are not worth a line: on a
	// price list where nine products in ten are unchanged, they are the noise
	// the person has to read past to find the ten that matter.
	const worth = result.rows.filter(
		( row ) => row.problem || row.note || Object.keys( row.changes || {} ).length > 0
	);

	if ( worth.length === 0 ) {
		return el( 'p', { class: 'kzsm-help' }, strings.importNothingToDoText );
	}

	const fieldLabels = {
		regularPrice: strings.regularPrice,
		salePrice: strings.salePrice,
		stockQuantity: strings.stockQuantity,
		status: strings.status,
	};

	return table( {
		caption: strings.importTitle,
		columns: [
			{
				key: 'sku',
				label: strings.sku,
				nowrap: true,
				render: ( row ) =>
					el(
						'div',
						{},
						el( 'span', { class: 'kzsm-table__primary' }, row.sku ),
						row.name ? el( 'p', { class: 'kzsm-table__meta' }, row.name ) : null
					),
			},
			{
				key: 'changes',
				label: strings.importWhatChanges,
				wide: true,
				render: ( row ) => {
					if ( row.problem ) {
						return el( 'span', { class: 'kzsm-import__problem' }, row.problem );
					}

					const note = row.note
						? el( 'p', { class: 'kzsm-import__problem' }, row.note )
						: null;

					const fields = Object.keys( row.changes );

					return el(
						'div',
						{},
						// A row can have a note and no changes at all, and an
						// empty list left in the page is a list of nothing.
						fields.length === 0
							? null
							: el(
						'ul',
						{ class: 'kzsm-import__changes' },
						fields.map( ( field ) =>
							el(
								'li',
								{},
								el( 'span', { class: 'kzsm-table__meta' }, fieldLabels[ field ] || field ),
								' ',
								el( 's', {}, row.changes[ field ].from || '—' ),
								' → ',
								el( 'strong', {}, row.changes[ field ].to || '—' )
							)
						)
						),
						note
					);
				},
			},
		],
		rows: worth,
	} );
}
