/**
 * Products list.
 *
 * Filter and search state lives in this module rather than in the URL, so
 * stepping into a product and coming back returns to the same filtered view.
 * Changing a filter swaps only the results region, not the whole page, so the
 * toolbar does not flicker under the person using it.
 */

import { el, replaceChildren } from '../core/dom.js';
import { sprintf } from '../core/format.js';
import { getCatalogOptions } from '../core/catalog.js';
import {
	alert,
	button,
	card,
	emptyState,
	failureCard,
	hiddenLabel,
	menuButton,
	pageHeader,
	pagination,
	searchInput,
	select,
	setBusy,
	skeleton,
	setFilterCount,
	sortButton,
	table,
	thumbnail,
	toolbar,
} from '../ui/components.js';
import { productStatusBadge, stockBadge } from '../ui/status.js';
import { confirmDialog } from '../ui/modal.js';
import { exportProducts, importProducts } from './spreadsheet.js';

/** Columns the server can sort on without scanning the whole catalogue. */
const SORTABLE = {
	name: 'title',
	price: 'price',
	stock: 'stock',
	updatedAt: 'modified',
};

/** List state, deliberately persistent for the lifetime of the page. */
const state = {
	page: 1,
	perPage: 20,
	search: '',
	status: '',
	type: '',
	category: '',
	stock: '',
	orderby: 'modified',
	order: 'desc',
};

/**
 * Whether the person has narrowed the list at all.
 *
 * A store with no products needs a different empty state from a search that
 * matched nothing, and this is how the view tells them apart.
 *
 * @return {boolean} True when any filter or search is active.
 */
function isFiltered() {
	return Boolean( state.search || state.status || state.type || state.category || state.stock );
}

/**
 * The filters as the server takes them.
 *
 * Shared with the export so that what is downloaded is exactly what is listed.
 *
 * @return {Object} Filters.
 */
function currentFilters() {
	return {
		search: state.search,
		status: state.status,
		type: state.type,
		category: state.category,
		stock: state.stock,
		orderby: state.orderby,
		order: state.order,
	};
}

/**
 * Reset every filter and return to the first page.
 */
function clearFilters() {
	state.page = 1;
	state.search = '';
	state.status = '';
	state.type = '';
	state.category = '';
	state.stock = '';
}

/**
 * The search and filter controls.
 *
 * @param {Object}   context View context.
 * @param {Object}   options Catalogue options.
 * @param {Function} refresh Reloads the results region.
 *
 * @return {Node} Toolbar.
 */
/**
 * Taking the list out to a spreadsheet, and bringing numbers back.
 *
 * Placed with the filters rather than beside Add product, because what is
 * exported is what the filters are showing: exporting the whole catalogue when
 * somebody had narrowed it to twelve drafts would be a surprise in a file they
 * are about to send somebody.
 *
 * @param {Object}   context View context.
 * @param {Function} refresh Reloads the results region.
 *
 * @return {Node} Controls.
 */
function spreadsheetControls( context, refresh ) {
	const { strings, bootstrap } = context;

	const download = button( {
		label: strings.exportLabel,
		variant: 'secondary',
		iconName: 'upload',
		collapse: true,
		onClick: () => exportProducts( context, currentFilters(), download ),
	} );

	if ( ! bootstrap.capabilities[ 'products.edit' ] ) {
		return download;
	}

	/*
	 * A file input rather than a drop zone: picking a file is the thing every
	 * person already knows how to do, on a phone as well as a desktop.
	 *
	 * Out of the tab order, because the Import button beside it is the control
	 * — a hidden input left in the tab order is a stop that announces nothing
	 * and appears to do nothing, which is worse than no stop at all. It keeps a
	 * name anyway, for the case where something focuses it directly.
	 */
	const file = el( 'input', {
		type: 'file',
		accept: '.csv,text/csv',
		id: 'kzsm-import-file',
		class: 'kzsm-sr-only',
		tabindex: '-1',
		'aria-label': strings.importLabel,
	} );

	const upload = button( {
		label: strings.importLabel,
		variant: 'secondary',
		iconName: 'inbox',
		collapse: true,
		onClick: () => file.click(),
	} );

	file.addEventListener( 'change', async () => {
		const picked = file.files && file.files[ 0 ];

		if ( ! picked ) {
			return;
		}

		await importProducts( context, picked, () => refresh() );

		// Cleared so picking the same file again is still a change event.
		file.value = '';
	} );

	return el( 'div', { class: 'kzsm-toolbar__spreadsheet' }, download, upload, file );
}

function buildToolbar( context, options, refresh ) {
	const { strings } = context;

	const filter = ( key, label, choices, allLabel ) =>
		el(
			'div',
			{},
			hiddenLabel( label, `kzsm-filter-${ key }` ),
			select( {
				id: `kzsm-filter-${ key }`,
				value: state[ key ],
				choices: [ { value: '', label: allLabel } ].concat( choices ),
				onChange: ( value ) => {
					state[ key ] = value;
					state.page = 1;
					refresh();
				},
			} )
		);

	return toolbar( {
		strings,
		active: [ state.status, state.type, state.category, state.stock ].filter( Boolean ).length,
		search: searchInput( {
			id: 'kzsm-product-search',
			label: strings.searchProducts,
			placeholder: strings.searchProductsPlaceholder,
			value: state.search,
			onInput: ( value ) => {
				if ( value === state.search ) {
					return;
				}

				state.search = value;
				state.page = 1;
				refresh();
			},
		} ),
		filters: [
			filter( 'status', strings.filterStatus, options.statuses, strings.allStatuses ),
			filter( 'type', strings.filterType, options.types, strings.allTypes ),
			filter( 'category', strings.filterCategory, options.categories, strings.allCategories ),
			filter( 'stock', strings.filterStock, options.stock, strings.allStock ),
		],
		trailing: [ spreadsheetControls( context, refresh ) ],
	} );
}

/**
 * The product name cell, linking to the editor when it can be opened.
 *
 * @param {Object} context View context.
 * @param {Object} row     Product row.
 *
 * @return {Node} Cell contents.
 */
function nameCell( context, row ) {
	const { router, strings } = context;
	const path = `/products/${ row.id }`;

	const label = row.canEdit
		? el( 'a', { class: 'kzsm-table__primary', href: router.href( path ), dataset: { path } }, row.name )
		: el( 'span', { class: 'kzsm-table__primary' }, row.name );

	return el(
		'div',
		{ class: 'kzsm-media-cell' },
		thumbnail( row.image ? row.image.url : '', row.image ? row.image.alt : '' ),
		el(
			'div',
			{ class: 'kzsm-media-cell__text' },
			label,
			row.sku ? el( 'span', { class: 'kzsm-table__meta kzsm-table__meta--code' }, `${ strings.sku }: ${ row.sku }` ) : null
		)
	);
}

/**
 * The price cell, covering a single price, a range and a sale.
 *
 * @param {Object} formatter Currency formatter.
 * @param {Object} strings   Translated strings.
 * @param {Object} row       Product row.
 *
 * @return {Node} Cell contents.
 */
function priceCell( formatter, strings, row ) {
	const { min, max, regular, isOnSale } = row.price;

	if ( min === null && max === null ) {
		return el( 'span', { class: 'kzsm-table__meta' }, strings.noPrice );
	}

	if ( min !== null && max !== null && max !== min ) {
		return el( 'span', {}, `${ formatter.money( min ) } – ${ formatter.money( max ) }` );
	}

	const current = el( 'span', {}, formatter.money( min ) );

	if ( isOnSale && regular !== null && regular !== min ) {
		return el( 'span', {}, current, ' ', el( 's', { class: 'kzsm-table__meta' }, formatter.money( regular ) ) );
	}

	return current;
}

/**
 * Duplicate a product and open the copy.
 *
 * @param {Object} context View context.
 * @param {Object} row     Product row.
 */
async function duplicateProduct( context, row ) {
	const { api, strings, toasts, router } = context;

	try {
		const copy = await api.post( `products/${ row.id }/duplicate` );

		toasts.success( strings.productDuplicated );
		router.navigate( `/products/${ copy.id }` );
	} catch ( error ) {
		toasts.error( error.message || strings.genericError );
	}
}

/**
 * Move a product to trash, after confirming.
 *
 * @param {Object}   context View context.
 * @param {Object}   row     Product row.
 * @param {Function} refresh Reloads the results region.
 */
async function trashProduct( context, row, refresh ) {
	const { api, strings, toasts } = context;

	const confirmed = await confirmDialog( {
		title: strings.trashProductTitle,
		text: sprintf( strings.trashProductText, row.name ),
		confirmLabel: strings.moveToTrash,
		cancelLabel: strings.cancel,
		destructive: true,
	} );

	if ( ! confirmed ) {
		return;
	}

	try {
		await api.request( `products/${ row.id }`, { method: 'DELETE' } );
		toasts.success( strings.productTrashed );
		refresh();
	} catch ( error ) {
		toasts.error( error.message || strings.genericError );
	}
}

/**
 * The row actions menu.
 *
 * @param {Object}   context View context.
 * @param {Object}   row     Product row.
 * @param {Function} refresh Reloads the results region.
 *
 * @return {Node} Cell contents.
 */
function actionsCell( context, row, refresh ) {
	const { strings, router, bootstrap } = context;
	const items = [];

	if ( row.canEdit ) {
		items.push( {
			label: strings.edit,
			iconName: 'edit',
			href: router.href( `/products/${ row.id }` ),
			path: `/products/${ row.id }`,
		} );

		// Only a simple product can be copied faithfully; the server says which.
		if ( bootstrap.capabilities[ 'products.create' ] && row.canDuplicate ) {
			items.push( {
				label: strings.duplicate,
				iconName: 'copy',
				onSelect: () => duplicateProduct( context, row ),
			} );
		}
	}

	if ( row.permalink ) {
		items.push( {
			label: strings.viewProduct,
			iconName: 'external',
			href: row.permalink,
			external: true,
		} );
	}

	if ( row.canDelete ) {
		items.push( {
			label: strings.moveToTrash,
			iconName: 'trash',
			danger: true,
			onSelect: () => trashProduct( context, row, refresh ),
		} );
	}

	return el(
		'div',
		{ class: 'kzsm-table__actions' },
		items.length > 0
			? menuButton( { label: sprintf( strings.actionsForProduct, row.name ), items } )
			: null
	);
}

/**
 * The products table.
 *
 * @param {Object}        context  View context.
 * @param {Array<Object>} rows     Product rows.
 * @param {Function}      refresh  Reloads the results region.
 * @param {Map}           selected Products ticked for a bulk change.
 * @param {Object}        bulkbar  The bulk bar, told whenever the selection changes.
 *
 * @return {Node} Table.
 */
function buildTable( context, rows, refresh, selected, bulkbar ) {
	const { strings, formatter } = context;

	// Only rows this person could actually act on can be ticked. Offering a
	// tick box over somebody else's product would promise something the server
	// is right to refuse.
	const selectable = rows.filter( ( row ) => row.canEdit || row.canDelete );
	const boxes = new Map();

	const selectAll = el( 'input', {
		type: 'checkbox',
		id: 'kzsm-select-all',
		disabled: selectable.length === 0,
	} );

	/**
	 * A ticked row is shown as chosen, so a long selection can be checked at a
	 * glance before anything is done to it.
	 *
	 * @param {HTMLInputElement} box The row's tick box.
	 */
	const markRow = ( box ) => {
		const row = box.closest( 'tr' );

		if ( row ) {
			row.classList.toggle( 'is-selected', box.checked );
		}
	};

	/**
	 * Keep the header box in step with the rows under it.
	 */
	const syncHeader = () => {
		const ticked = selectable.filter( ( row ) => selected.has( row.id ) ).length;

		selectAll.checked = ticked > 0 && ticked === selectable.length;
		selectAll.indeterminate = ticked > 0 && ticked < selectable.length;

		bulkbar.sync();
	};

	selectAll.addEventListener( 'change', () => {
		selectable.forEach( ( row ) => {
			if ( selectAll.checked ) {
				selected.set( row.id, row );
			} else {
				selected.delete( row.id );
			}

			const box = boxes.get( row.id );

			if ( box ) {
				box.checked = selectAll.checked;
				markRow( box );
			}
		} );

		syncHeader();
	} );

	const sortable = ( key, label ) => {
		const field = SORTABLE[ key ];

		return sortButton( {
			label,
			sortLabel: sprintf( strings.sortByColumn, label ),
			active: state.orderby === field,
			direction: state.order,
			onSort: () => {
				state.order = state.orderby === field && state.order === 'asc' ? 'desc' : 'asc';
				state.orderby = field;
				state.page = 1;
				refresh();
			},
		} );
	};

	return table( {
		caption: strings.productsTitle,
		cards: true,
		rowOpens: true,

		// A card's second line starts under the name: past the tick box, the photo and their gaps.
		cardIndent: 'calc(16px + 40px + 2 * var(--kzsm-space-3))',
		rowClass: ( row ) => ( selected.has( row.id ) ? 'is-selected' : '' ),
		columns: [
			{
				key: 'select',
				label: el(
					'span',
					{},
					hiddenLabel( strings.selectEveryProductHere, 'kzsm-select-all' ),
					selectAll
				),
				nowrap: true,
				priority: 'select',
				className: 'kzsm-table__select',
				render: ( row ) => {
					if ( ! row.canEdit && ! row.canDelete ) {
						return el( 'span', {} );
					}

					const box = el( 'input', {
						type: 'checkbox',
						id: `kzsm-select-${ row.id }`,
						checked: selected.has( row.id ),
					} );

					boxes.set( row.id, box );

					box.addEventListener( 'change', () => {
						if ( box.checked ) {
							selected.set( row.id, row );
						} else {
							selected.delete( row.id );
						}

						markRow( box );
						syncHeader();
					} );

					return el(
						'span',
						{},
						hiddenLabel( sprintf( strings.selectProduct, row.name ), box.id ),
						box
					);
				},
			},
			{
				key: 'name',
				...sortable( 'name', strings.columnProduct ),
				labelText: strings.columnProduct,
				wide: true,
				priority: 'primary',
				render: ( row ) => nameCell( context, row ),
			},
			{
				key: 'type',
				label: strings.columnType,
				nowrap: true,
				hideBelow: 'lg',
				hideInCards: true,
				className: 'kzsm-table__muted',
				render: ( row ) => row.typeLabel,
			},
			{
				key: 'price',
				...sortable( 'price', strings.columnPrice ),
				labelText: strings.columnPrice,
				numeric: true,
				nowrap: true,
				priority: 'end',
				render: ( row ) => priceCell( formatter, strings, row ),
			},
			{
				key: 'stock',
				...sortable( 'stock', strings.columnStock ),
				labelText: strings.columnStock,
				nowrap: true,
				render: ( row ) => stockBadge( strings, row.stock ),
			},
			{
				key: 'status',
				label: strings.columnStatus,
				nowrap: true,
				render: ( row ) => productStatusBadge( row.status, row.statusLabel ),
			},
			{
				key: 'updatedAt',
				...sortable( 'updatedAt', strings.columnUpdated ),
				labelText: strings.columnUpdated,
				nowrap: true,
				hideBelow: 'md',
				hideInCards: true,
				className: 'kzsm-table__muted',
				render: ( row ) => formatter.date( row.updatedAt ),
			},
			{
				key: 'actions',
				label: el( 'span', { class: 'kzsm-sr-only' }, strings.columnActions ),
				priority: 'actions',
				render: ( row ) => actionsCell( context, row, refresh ),
			},
		],
		rows,
	} );
}

/**
 * The results card: a table, or the empty state that fits the situation.
 *
 * @param {Object}        context View context.
 * @param {Array<Object>} rows    Product rows.
 * @param {Object}        paging   Pagination metadata.
 * @param {Function}      refresh  Reloads the results region.
 * @param {Map}           selected Products ticked for a bulk change.
 * @param {Object}        bulkbar  The bulk bar, told whenever the selection changes.
 *
 * @return {Node} Results.
 */
function buildResults( context, rows, paging, refresh, selected, bulkbar ) {
	const { strings, bootstrap, router } = context;

	if ( rows.length === 0 ) {
		return card( {
			body: isFiltered()
				? emptyState( {
					iconName: 'search',
					title: strings.noMatchesTitle,
					text: strings.noMatchesText,
					action: button( {
						label: strings.clearFilters,
						variant: 'secondary',
						onClick: () => {
							clearFilters();
							refresh( { rebuildToolbar: true } );
						},
					} ),
				} )
				: emptyState( {
					iconName: 'products',
					title: strings.noProductsTitle,
					text: strings.noProductsText,
					action: bootstrap.capabilities[ 'products.create' ]
						? button( {
							label: strings.addFirstProduct,
							variant: 'primary',
							iconName: 'plus',
							href: router.href( '/products/new' ),
							path: '/products/new',
						} )
						: null,
				} ),
		} );
	}

	return el(
		'div',
		{ class: 'kzsm-stack' },
		/*
		 * Announced whenever the results change. It is only seen when the list
		 * has one page: with more, the pagination under the table says the same.
		 */
		el(
			'p',
			{ class: paging.total > paging.perPage ? 'kzsm-sr-only' : 'kzsm-toolbar__count', role: 'status' },
			sprintf(
				strings.showingRange,
				( paging.page - 1 ) * paging.perPage + 1,
				Math.min( paging.total, paging.page * paging.perPage ),
				paging.total
			)
		),
		card( { flush: true, body: buildTable( context, rows, refresh, selected, bulkbar ) } )
	);
}

/**
 * The bar that acts on ticked products.
 *
 * The list is where somebody notices that nine products are still drafts, or
 * that a discontinued range is still on sale. Opening each one to change a
 * dropdown is work people abandon halfway through, and a half-finished tidy-up
 * is worse than none.
 *
 * Anything destructive says what it is about to do and to how many, in words,
 * before it does it. A bulk action is one press that reaches a lot of products,
 * which is exactly why it must not be one press that surprises anybody.
 *
 * @param {Object}   context  View context.
 * @param {Map}      selected Products ticked for a change.
 * @param {Function} refresh  Reloads the results region.
 *
 * @return {{element: Node, sync: Function}} The bar and the way to update it.
 */
function buildBulkBar( context, selected, refresh ) {
	const { api, strings, toasts, bootstrap } = context;

	const count = el( 'p', { class: 'kzsm-savebar__state' } );
	const problems = el( 'div' );

	const status = select( {
		id: 'kzsm-bulk-status',
		value: '',
		choices: [
			{ value: '', label: strings.bulkChooseStatus },
			{ value: 'publish', label: strings.statusPublished },
			{ value: 'draft', label: strings.statusDraft },
			{ value: 'pending', label: strings.statusPending },
		],
	} );

	const apply = button( {
		label: strings.bulkApply,
		variant: 'primary',
		onClick: () => run( 'status', { status: status.value } ),
	} );

	const trash = button( {
		label: strings.moveToTrash,
		variant: 'danger-quiet',
		iconName: 'trash',
		onClick: () => run( 'trash' ),
	} );

	const clear = button( {
		label: strings.bulkClearSelection,
		variant: 'ghost',
		onClick: () => refresh(),
	} );

	const element = el(
		'div',
		{ class: 'kzsm-stock-savebar', hidden: true },
		problems,
		el(
			'div',
			{ class: 'kzsm-savebar' },
			count,
			hiddenLabel( strings.bulkChooseStatus, status.id ),
			status,
			apply,
			bootstrap.capabilities[ 'products.delete' ] ? trash : null,
			clear
		)
	);

	/**
	 * Show or hide the bar, and say how much is ticked.
	 */
	const sync = () => {
		const ticked = selected.size;

		element.hidden = ticked === 0;

		if ( ticked > 0 ) {
			count.textContent = sprintf(
				ticked === 1 ? strings.bulkOneSelected : strings.bulkManySelected,
				String( ticked )
			);
		}
	};

	/**
	 * Do one thing to everything ticked.
	 *
	 * @param {string} action  Either `status` or `trash`.
	 * @param {Object} options `status` for a status change.
	 */
	const run = async ( action, options = {} ) => {
		const chosen = Array.from( selected.values() );

		if ( chosen.length === 0 ) {
			return;
		}

		if ( 'status' === action && ! options.status ) {
			replaceChildren(
				problems,
				alert( { tone: 'warning', title: strings.bulkChooseStatus, text: strings.bulkChooseStatusFirst } )
			);

			return;
		}

		const confirmed = await confirmDialog( {
			title: 'trash' === action ? strings.bulkTrashTitle : strings.bulkStatusTitle,
			text: 'trash' === action
				? ( 1 === chosen.length ? strings.bulkTrashTextOne : sprintf( strings.bulkTrashText, String( chosen.length ) ) )
				: ( 1 === chosen.length
					? sprintf( strings.bulkStatusTextOne, statusLabelFor( strings, options.status ) )
					: sprintf( strings.bulkStatusText, String( chosen.length ), statusLabelFor( strings, options.status ) ) ),
			confirmLabel: 'trash' === action ? strings.moveToTrash : strings.bulkApply,
			cancelLabel: strings.cancel,
			destructive: 'trash' === action,
		} );

		if ( ! confirmed ) {
			return;
		}

		const acting = 'trash' === action ? trash : apply;

		setBusy( acting, true );
		replaceChildren( problems );

		try {
			const result = await api.post( 'products/batch', {
				action,
				status: options.status,
				items: chosen.map( ( row ) => ( { id: row.id, version: row.version } ) ),
			} );

			const failed = result.failed || [];
			const done = ( result.done || [] ).length;

			if ( failed.length === 0 ) {
				toasts.success(
					1 === done
						? ( 'trash' === action ? strings.bulkTrashedOne : strings.bulkStatusChangedOne )
						: sprintf( 'trash' === action ? strings.bulkTrashed : strings.bulkStatusChanged, String( done ) )
				);
				await refresh();

				return;
			}

			replaceChildren(
				problems,
				alert( {
					tone: 'warning',
					title: strings.bulkPartlyDoneTitle,
					text: sprintf( strings.bulkPartlyDoneText, String( done ), String( failed.length ) ),
					// Naming them is the difference between "something went
					// wrong" and knowing which nine products still need doing.
					list: failed.map( ( failure ) => {
						const row = selected.get( failure.id );

						return `${ row ? row.name : failure.id }: ${ failure.message }`;
					} ),
				} )
			);

			( result.done || [] ).forEach( ( id ) => selected.delete( id ) );
			sync();
		} catch ( error ) {
			replaceChildren(
				problems,
				alert( {
					tone: 'danger',
					title: strings.somethingWentWrong,
					text: ( error && error.message ) || strings.genericError,
				} )
			);
		} finally {
			setBusy( acting, false );
		}
	};

	return { element, sync };
}

/**
 * The words for a status the bulk bar offers.
 *
 * @param {Object} strings Translated text.
 * @param {string} value   Status key.
 *
 * @return {string} Label.
 */
function statusLabelFor( strings, value ) {
	return {
		publish: strings.statusPublished,
		draft: strings.statusDraft,
		pending: strings.statusPending,
	}[ value ] || value;
}

export default {
	/**
	 * Page title.
	 *
	 * @param {Object} strings Translated strings.
	 *
	 * @return {string} Title.
	 */
	title( strings ) {
		return strings.productsTitle;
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
		const options = await getCatalogOptions( api, signal );

		const region = el( 'div', { class: 'kzsm-stack' } );
		let bar = buildToolbar( context, options, ( next ) => refresh( next ) );

		/**
		 * Products ticked for a change, keyed by id and holding the row so the
		 * version the list was drawn from travels with them. Emptied whenever
		 * the results are, because a tick on a row that is no longer listed is
		 * a change nobody can see themselves about to make.
		 */
		const selected = new Map();

		const bulkbar = buildBulkBar( context, selected, () => refresh() );
		const header = pageHeader( {
			title: strings.productsTitle,
			subtitle: strings.productsSubtitle,
			actions: context.bootstrap.capabilities[ 'products.create' ]
				? button( {
					label: strings.addProduct,
					variant: 'primary',
					iconName: 'plus',
					href: context.router.href( '/products/new' ),
					path: '/products/new',
				} )
				: null,
		} );
		const page = el( 'div', { class: 'kzsm-page' }, header, bar, region, bulkbar.element );

		/*
		 * The newest request wins. Filtering, searching, sorting and paging all
		 * reload the same region, and the region shows whichever response lands
		 * last: without this, typing a second search term while the first is
		 * still in flight can leave the table showing results for a term the
		 * person has already replaced, with nothing to say it is stale.
		 */
		let current = null;

		/**
		 * Reload the results region in place.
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

			// Leaving the screen cancels whatever the list is still waiting on.
			if ( signal ) {
				if ( signal.aborted ) {
					leave();
				} else {
					signal.addEventListener( 'abort', leave, { once: true } );
				}
			}

			if ( settings.rebuildToolbar ) {
				const rebuilt = buildToolbar( context, options, ( next ) => refresh( next ) );

				page.replaceChild( rebuilt, bar );
				bar = rebuilt;
			} else {
				setFilterCount( bar, [ state.status, state.type, state.category, state.stock ].filter( Boolean ).length, strings );
			}

			selected.clear();
			bulkbar.sync();

			region.setAttribute( 'aria-busy', 'true' );

			if ( region.childNodes.length === 0 ) {
				replaceChildren( region, skeleton( { rows: 8 } ) );
			}

			try {
				const { data, meta } = await api.request( 'products', {
					method: 'GET',
					params: {
						page: state.page,
						per_page: state.perPage,
						search: state.search,
						status: state.status,
						type: state.type,
						category: state.category,
						stock: state.stock,
						orderby: state.orderby,
						order: state.order,
					},
					signal: controller.signal,
					envelope: true,
				} );

				const paging = ( meta && meta.pagination ) || {
					page: state.page,
					perPage: state.perPage,
					total: data.length,
				};

				/*
				 * The server falls back to the first page when it is asked for
				 * one past the end, which happens whenever rows are removed
				 * from the last page. Adopt the page it served, or the next
				 * request would ask for the same missing page again.
				 */
				state.page = paging.page;

				replaceChildren(
					region,
					buildResults( context, data, paging, refresh, selected, bulkbar ),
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
