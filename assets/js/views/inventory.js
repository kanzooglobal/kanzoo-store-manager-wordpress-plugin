/**
 * Stock.
 *
 * This is the screen somebody uses with a tablet in one hand while walking the
 * shelves, so it is built for correcting numbers rather than for browsing. Each
 * line edits in place and saves itself, and nothing else about the product is
 * reachable from here — the endpoint accepts four stock fields and discards the
 * rest, and this screen offers exactly those four.
 *
 * A variable product's stock lives on its variations, so its line opens to show
 * them. Showing only products would show nothing useful for exactly the
 * products whose stock is hardest to keep track of.
 */

import { el, replaceChildren } from '../core/dom.js';
import { sprintf } from '../core/format.js';
import { ApiError } from '../core/api.js';
import {
	alert,
	badge,
	button,
	card,
	emptyState,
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
		const page = el( 'div', { class: 'kzsm-page' }, toolbar, region );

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
					buildRows( context, options, data, refresh ),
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

				replaceChildren(
					region,
					card( {
						body: emptyState( {
							iconName: 'alert',
							title: strings.couldNotLoad,
							text: error.message || strings.genericError,
							action: button( { label: strings.tryAgain, variant: 'primary', iconName: 'refresh', onClick: () => refresh() } ),
						} ),
					} )
				);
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
 * @param {Array}    rows    Stock rows.
 * @param {Function} refresh Reloads the rows.
 *
 * @return {Node} Rows.
 */
function buildRows( context, options, rows, refresh ) {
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

	return el( 'div', { class: 'kzsm-stack' }, rows.map( ( row ) => buildRow( context, options, row, refresh ) ) );
}

/**
 * One product's line, with its variations when it has any.
 *
 * @param {Object}   context View context.
 * @param {Object}   options Stock vocabulary.
 * @param {Object}   row     Stock row.
 * @param {Function} refresh Reloads the rows.
 *
 * @return {Node} Card.
 */
function buildRow( context, options, row, refresh ) {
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
			? stockControls( context, options, row, `/inventory/${ row.id }`, refresh )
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
				? stockControls( context, options, variation, `/inventory/${ variation.id }`, refresh )
				: el( 'p', { class: 'kzsm-help' }, strings.stockCountedOnProduct )
		)
	);

	return card( { body: el( 'div', {}, body, variations ) } );
}

/**
 * The editable part of a line.
 *
 * @param {Object}   context View context.
 * @param {Object}   options Stock vocabulary.
 * @param {Object}   record  Product or variation stock row.
 * @param {string}   path    Endpoint path.
 * @param {Function} refresh Reloads the rows.
 *
 * @return {Node} Controls.
 */
function stockControls( context, options, record, path, refresh ) {
	const { api, strings, toasts } = context;
	const draft = { ...record.stock };
	const errorSlot = el( 'div' );
	const version = record.version;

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

	const saveButton = button( {
		label: strings.save,
		variant: 'primary',
		onClick: () => save(),
	} );

	saveButton.disabled = true;

	/**
	 * Enable saving once something has actually changed.
	 */
	const markDirty = () => {
		const changed = draft.managed
			? String( quantity.value ) !== String( draft.quantity )
			: String( status.value ) !== String( draft.status );

		saveButton.disabled = ! changed || ! record.canEdit;
	};

	quantity.addEventListener( 'input', markDirty );
	status.addEventListener( 'change', markDirty );

	/**
	 * Send this line's change alone.
	 */
	const save = async () => {
		setBusy( saveButton, true );
		replaceChildren( errorSlot );

		const body = { version };

		if ( draft.managed ) {
			body.stockQuantity = quantity.value;
		} else {
			body.stockStatus = status.value;
		}

		try {
			await api.patch( path.replace( /^\//, '' ), body );

			/*
			 * The response carries the whole product line, because a
			 * variation's change moves the parent's availability too.
			 * Reloading is the honest way to show that rather than patching
			 * one figure and leaving the rest of the line stale.
			 */
			toasts.success( strings.stockSaved );
			await refresh();
		} catch ( error ) {
			if ( error instanceof ApiError && error.status === 409 ) {
				replaceChildren(
					errorSlot,
					alert( { tone: 'warning', title: strings.conflictTitle, text: error.message } )
				);
			} else if ( error instanceof ApiError && error.fields && error.fields.stockQuantity ) {
				replaceChildren(
					errorSlot,
					alert( { tone: 'danger', title: strings.checkFields, text: error.fields.stockQuantity } )
				);
			} else {
				replaceChildren(
					errorSlot,
					alert( { tone: 'danger', title: strings.couldNotSave, text: error.message || strings.genericError } )
				);
			}

			setBusy( saveButton, false );
			markDirty();
		}
	};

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
		saveButton,
		errorSlot
	);
}
