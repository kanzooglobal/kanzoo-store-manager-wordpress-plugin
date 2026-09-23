/**
 * Stock.
 *
 * This is the screen somebody uses with a tablet in one hand while walking the
 * shelves, so it is built for correcting numbers rather than for browsing. Lines
 * edit in place and are saved together, and nothing else about the product is
 * reachable from here — the endpoint accepts four stock fields and discards the
 * rest, and this screen offers exactly those four.
 *
 * Saving is one press for the whole screen rather than one press per line. A
 * stock take is thirty corrections, and a line that saves itself turns that into
 * thirty presses — which is the same work done twice, and the second half is the
 * half people abandon halfway down a shelf. Edited lines are collected and sent
 * together; the server still checks each one's permission and version on its
 * own, so a line somebody else changed in the meantime is refused by itself and
 * the rest of the shelf still saves.
 *
 * A variable product's stock lives on its variations, so its line opens to show
 * them. Showing only products would show nothing useful for exactly the
 * products whose stock is hardest to keep track of.
 */

import { el, replaceChildren } from '../core/dom.js';
import { sprintf } from '../core/format.js';
import {
	alert,
	badge,
	button,
	card,
	emptyState,
	failureCard,
	hiddenLabel,
	input,
	pagination,
	searchInput,
	select,
	setBusy,
	skeleton,
	thumbnail,
} from '../ui/components.js';

/**
 * Screen state, kept in module scope so returning from a product comes back to
 * the same filter and page rather than to the top of the list.
 */
const state = {
	page: 1,
	perPage: 20,
	search: '',
	filter: 'all',
	orderby: 'title',
	order: 'asc',
};

export default {
	/**
	 * The page title.
	 *
	 * @param {Object} strings Translated text.
	 *
	 * @return {string} Title.
	 */
	title( strings ) {
		return strings.inventoryTitle;
	},

	/**
	 * Build the page.
	 *
	 * @param {Object} context View context.
	 *
	 * @return {Promise<Node>} Page content.
	 */
	async render( context ) {
		const { api, strings, signal } = context;
		const options = await api.get( 'inventory/options', {}, { signal } );

		const region = el( 'div', { class: 'kzsm-stack' } );
		let toolbar = buildToolbar( context, options, ( next ) => refresh( next ) );

		/**
		 * Lines edited but not yet saved, keyed by the id of the thing counted.
		 * Rebuilt from nothing whenever the rows are, because a row that is no
		 * longer on screen has no business still being saved.
		 */
		const pending = new Map();

		const savebar = buildSaveBar( context, pending, () => refresh() );
		const page = el( 'div', { class: 'kzsm-page' }, toolbar, region, savebar.element );

		// The newest request wins, as on the products list and for the same
		// reason: a slower earlier response must not overwrite a newer one.
		let current = null;

		/**
		 * Reload the rows.
		 *
		 * @param {Object} settings `rebuildToolbar` to re-render the controls.
		 */
		async function refresh( settings = {} ) {
			if ( current ) {
				current.abort();
			}

			const controller = new AbortController();
			const leave = () => controller.abort();

			current = controller;

			if ( signal ) {
				if ( signal.aborted ) {
					leave();
				} else {
					signal.addEventListener( 'abort', leave, { once: true } );
				}
			}

			if ( settings.rebuildToolbar ) {
				const rebuilt = buildToolbar( context, options, ( next ) => refresh( next ) );

				page.replaceChild( rebuilt, toolbar );
				toolbar = rebuilt;
			}

			pending.clear();
			savebar.sync();

			region.setAttribute( 'aria-busy', 'true' );

			if ( region.childNodes.length === 0 ) {
				replaceChildren( region, skeleton( { rows: 8 } ) );
			}

			try {
				const { data, meta } = await api.request( 'inventory', {
					method: 'GET',
					params: {
						page: state.page,
						per_page: state.perPage,
						search: state.search,
						filter: state.filter,
						orderby: state.orderby,
						order: state.order,
					},
					signal: controller.signal,
					envelope: true,
				} );

				const paging = ( meta && meta.pagination ) || { page: state.page, perPage: state.perPage, total: data.length };

				// Adopt the page the server served, which may not be the one
				// asked for when rows were removed from the last page.
				state.page = paging.page;

				replaceChildren(
					region,
					buildRows( context, options, data, refresh, pending, savebar ),
					pagination( {
						page: paging.page,
						perPage: paging.perPage,
						total: paging.total,
						strings,
						onChange: ( next ) => {
							state.page = next;
							refresh();
							context.shell.focusPage();
						},
					} )
				);
			} catch ( error ) {
				if ( error && error.name === 'AbortError' ) {
					return;
				}

				replaceChildren( region, failureCard( { context, error, onRetry: () => refresh() } ) );
			} finally {
				if ( signal ) {
					signal.removeEventListener( 'abort', leave );
				}

				if ( current === controller ) {
					current = null;
					region.removeAttribute( 'aria-busy' );
				}
			}
		}

		await refresh();

		return page;
	},
};

/**
 * The search box and filters.
 *
 * @param {Object}   context View context.
 * @param {Object}   options Stock vocabulary.
 * @param {Function} refresh Reloads the rows.
 *
 * @return {Node} Toolbar.
 */
function buildToolbar( context, options, refresh ) {
	const { strings } = context;

	return el(
		'div',
		{ class: 'kzsm-toolbar' },
		el(
			'div',
			{ class: 'kzsm-toolbar__search' },
			searchInput( {
				id: 'kzsm-inventory-search',
				label: strings.searchStock,
				placeholder: strings.searchStockPlaceholder,
				value: state.search,
				onInput: ( value ) => {
					if ( value === state.search ) {
						return;
					}

					state.search = value;
					state.page = 1;
					refresh();
				},
			} )
		),
		el(
			'div',
			{ class: 'kzsm-toolbar__filters' },
			hiddenLabel( strings.filterStock, 'kzsm-inventory-filter' ),
			select( {
				id: 'kzsm-inventory-filter',
				value: state.filter,
				choices: options.filters,
				onChange: ( value ) => {
					state.filter = value;
					state.page = 1;
					refresh();
				},
			} ),
			hiddenLabel( strings.sortBy, 'kzsm-inventory-sort' ),
			select( {
				id: 'kzsm-inventory-sort',
				value: `${ state.orderby }:${ state.order }`,
				choices: [
					{ value: 'title:asc', label: strings.sortByName },
					{ value: 'stock:asc', label: strings.sortByStockLowest },
					{ value: 'stock:desc', label: strings.sortByStockHighest },
					{ value: 'modified:desc', label: strings.sortByUpdated },
				],
				onChange: ( value ) => {
					const [ orderby, order ] = value.split( ':' );

					state.orderby = orderby;
					state.order = order;
					state.page = 1;
					refresh();
				},
			} )
		)
	);
}

/**
 * The rows, or an empty state.
 *
 * @param {Object}   context View context.
 * @param {Object}   options Stock vocabulary.
 * @param {Array}    rows     Stock rows.
 * @param {Function} refresh  Reloads the rows.
 * @param {Map}      pending  Edited-but-unsaved lines.
 * @param {Object}   savebar  The save bar, told whenever a line changes.
 *
 * @return {Node} Rows.
 */
function buildRows( context, options, rows, refresh, pending, savebar ) {
	const { strings } = context;

	if ( rows.length === 0 ) {
		const filtered = state.search !== '' || state.filter !== 'all';

		return card( {
			body: emptyState( {
				iconName: filtered ? 'search' : 'inventory',
				title: filtered ? strings.noStockMatchesTitle : strings.noStockTitle,
				text: filtered ? strings.noStockMatchesText : strings.noStockText,
				action: filtered
					? button( {
						label: strings.clearFilters,
						variant: 'secondary',
						onClick: () => {
							state.search = '';
							state.filter = 'all';
							state.page = 1;
							refresh( { rebuildToolbar: true } );
						},
					} )
					: null,
			} ),
		} );
	}

	return el(
		'div',
		{ class: 'kzsm-stack' },
		rows.map( ( row ) => buildRow( context, options, row, refresh, pending, savebar ) )
	);
}

/**
 * One product's line, with its variations when it has any.
 *
 * @param {Object}   context View context.
 * @param {Object}   options Stock vocabulary.
 * @param {Object}   row      Stock row.
 * @param {Function} refresh  Reloads the rows.
 * @param {Map}      pending  Edited-but-unsaved lines.
 * @param {Object}   savebar  The save bar, told whenever a line changes.
 *
 * @return {Node} Card.
 */
function buildRow( context, options, row, refresh, pending, savebar ) {
	const { strings, router } = context;

	const body = el(
		'div',
		{ class: 'kzsm-stock' },
		el(
			'div',
			{ class: 'kzsm-stock__product' },
			thumbnail( row.image ? row.image.url : '', row.image ? row.image.alt : '' ),
			el(
				'div',
				{},
				el(
					'a',
					{
						class: 'kzsm-table__primary',
						href: router.href( `/products/${ row.id }` ),
						dataset: { path: `/products/${ row.id }` },
					},
					row.name
				),
				el(
					'p',
					{ class: 'kzsm-table__meta' },
					row.sku ? `${ strings.sku }: ${ row.sku }` : row.typeLabel
				)
			)
		),
		row.holdsStock
			? stockControls( context, options, row, pending, savebar )
			: el( 'p', { class: 'kzsm-help' }, strings.stockLivesOnVariations )
	);

	const variations = ( row.variations || [] ).map( ( variation ) =>
		el(
			'div',
			{ class: 'kzsm-stock kzsm-stock--child' },
			el(
				'div',
				{ class: 'kzsm-stock__product' },
				el(
					'div',
					{},
					el( 'p', { class: 'kzsm-table__primary' }, variation.name || strings.anyCombination ),
					el(
						'p',
						{ class: 'kzsm-table__meta' },
						[
							variation.sku ? `${ strings.sku }: ${ variation.sku }` : '',
							variation.enabled ? '' : strings.unavailable,
						]
							.filter( Boolean )
							.join( ' · ' )
					)
				)
			),
			variation.holdsStock
				? stockControls( context, options, variation, pending, savebar )
				: el( 'p', { class: 'kzsm-help' }, strings.stockCountedOnProduct )
		)
	);

	return card( { body: el( 'div', {}, body, variations ) } );
}

/**
 * The editable part of a line.
 *
 * Records what was typed rather than sending it. The screen saves as a whole,
 * so a line's job here is to say what it would like changed and to have
 * somewhere to show what happened to it.
 *
 * @param {Object} context View context.
 * @param {Object} options Stock vocabulary.
 * @param {Object} record  Product or variation stock row.
 * @param {Map}    pending Edited-but-unsaved lines.
 * @param {Object} savebar The save bar, told whenever this line changes.
 *
 * @return {Node} Controls.
 */
function stockControls( context, options, record, pending, savebar ) {
	const { strings } = context;
	const draft = { ...record.stock };
	const errorSlot = el( 'div' );

	const quantity = input( {
		id: `kzsm-stock-${ record.id }`,
		type: 'number',
		step: '1',
		class: 'kzsm-input kzsm-stock__quantity',
		value: draft.quantity,
		disabled: ! record.canEdit,
	} );

	const status = select( {
		id: `kzsm-status-${ record.id }`,
		value: draft.status,
		choices: options.stockStatuses,
		disabled: ! record.canEdit,
	} );

	const field = draft.managed ? quantity : status;
	const original = draft.managed ? String( draft.quantity ) : String( draft.status );

	/**
	 * Remember, or forget, what this line wants changed.
	 */
	const markDirty = () => {
		const changed = String( field.value ) !== original;

		field.classList.toggle( 'is-dirty', changed );

		if ( ! changed || ! record.canEdit ) {
			pending.delete( record.id );
		} else {
			pending.set( record.id, {
				id: record.id,
				version: record.version,
				name: record.name || '',
				errorSlot,
				...( draft.managed ? { stockQuantity: field.value } : { stockStatus: field.value } ),
			} );
		}

		replaceChildren( errorSlot );
		savebar.sync();
	};

	quantity.addEventListener( 'input', markDirty );
	status.addEventListener( 'change', markDirty );

	return el(
		'div',
		{ class: 'kzsm-stock__controls' },
		draft.isLow ? badge( strings.statLowStock, 'warning', true ) : null,
		draft.managed
			? el(
				'div',
				{ class: 'kzsm-stock__field' },
				hiddenLabel( sprintf( strings.stockForItem, record.name || '' ), quantity.id ),
				quantity
			)
			: el(
				'div',
				{ class: 'kzsm-stock__field' },
				hiddenLabel( sprintf( strings.availabilityForItem, record.name || '' ), status.id ),
				status
			),
		errorSlot
	);
}

/**
 * The bar that saves the screen.
 *
 * Stays out of the way until something has been edited, then says how many
 * lines are waiting and saves all of them in one request. Discarding reloads
 * the rows rather than restoring the typed values, because the point of
 * discarding is to see what the shop actually holds.
 *
 * @param {Object}   context View context.
 * @param {Map}      pending Edited-but-unsaved lines.
 * @param {Function} refresh Reloads the rows.
 *
 * @return {{element: Node, sync: Function}} The bar and the way to update it.
 */
function buildSaveBar( context, pending, refresh ) {
	const { api, strings, toasts } = context;

	const count = el( 'p', { class: 'kzsm-savebar__state' } );
	const problems = el( 'div' );

	const discard = button( {
		label: strings.discardChanges,
		variant: 'secondary',
		onClick: () => refresh(),
	} );

	const save = button( {
		label: strings.saveChanges,
		variant: 'primary',
		onClick: () => commit(),
	} );

	/*
	 * The message sits above the bar rather than inside it: the bar is a row of
	 * controls, and an alert wedged into that row squeezes the buttons off the
	 * end of a phone.
	 */
	const element = el(
		'div',
		{ class: 'kzsm-stock-savebar', hidden: true },
		problems,
		el( 'div', { class: 'kzsm-savebar' }, count, discard, save )
	);

	/**
	 * Show or hide the bar, and say how much is waiting.
	 */
	const sync = () => {
		const waiting = pending.size;

		element.hidden = waiting === 0;

		if ( waiting > 0 ) {
			count.textContent = sprintf(
				waiting === 1 ? strings.stockOneLineWaiting : strings.stockLinesWaiting,
				String( waiting )
			);
		}
	};

	/**
	 * Send every edited line together.
	 */
	const commit = async () => {
		const lines = Array.from( pending.values() );

		if ( lines.length === 0 ) {
			return;
		}

		setBusy( save, true );
		replaceChildren( problems );

		try {
			const result = await api.post( 'inventory/batch', {
				items: lines.map( ( line ) => {
					const item = { id: line.id, version: line.version };

					if ( 'stockQuantity' in line ) {
						item.stockQuantity = line.stockQuantity;
					} else {
						item.stockStatus = line.stockStatus;
					}

					return item;
				} ),
			} );

			const failed = result.failed || [];
			const saved = ( result.saved || [] ).length;

			// Say what happened to each line that did not save, on that line,
			// before the rows are rebuilt and the chance is gone.
			failed.forEach( ( failure ) => {
				const line = pending.get( failure.id );

				if ( line && line.errorSlot ) {
					replaceChildren(
						line.errorSlot,
						alert( { tone: 'warning', title: strings.couldNotSave, text: failure.message } )
					);
				}
			} );

			if ( failed.length === 0 ) {
				toasts.success( saved === 1 ? strings.stockSaved : sprintf( strings.stockLinesSaved, String( saved ) ) );
				await refresh();

				return;
			}

			replaceChildren(
				problems,
				alert( {
					tone: 'warning',
					title: strings.stockPartlySavedTitle,
					text: sprintf( strings.stockPartlySavedText, String( saved ), String( failed.length ) ),
				} )
			);

			// The lines that saved are no longer waiting; the ones that did not
			// keep their typed value so it is not lost along with the message.
			( result.saved || [] ).forEach( ( id ) => pending.delete( id ) );
			sync();
		} catch ( error ) {
			replaceChildren(
				problems,
				alert( {
					tone: 'danger',
					title: strings.couldNotSave,
					text: ( error && error.message ) || strings.genericError,
				} )
			);
		} finally {
			setBusy( save, false );
		}
	};

	return { element, sync };
}
