/**
 * The orders list.
 *
 * Nothing here touches how orders are stored. With High-Performance Order
 * Storage on, an order lives in its own table rather than in posts, and this
 * screen cannot tell — the endpoint answers the same shape from either engine.
 *
 * The list carries who, when and how much. Addresses, line items and emails
 * arrive only when somebody opens an order, so a page of twenty orders is not
 * a page of twenty customers' addresses that nobody reads.
 */

import { el, replaceChildren } from '../core/dom.js';
import { sprintf } from '../core/format.js';
import { rememberQueue } from '../core/queue.js';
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
	skeleton,
	table,
} from '../ui/components.js';

/**
 * Screen state, kept so returning from an order comes back to the same place.
 */
const state = {
	page: 1,
	perPage: 20,
	search: '',
	status: '',
	from: '',
	to: '',
	orderby: 'date',
	order: 'desc',
};

/**
 * What a filtered run of orders is called, for the screen to say.
 *
 * @param {Object} options Order vocabulary.
 * @param {string} status  Status key.
 *
 * @return {string} Label.
 */
function statusLabelFor( options, status ) {
	const found = ( options.statuses || [] ).find( ( entry ) => entry.value === status );

	return found ? found.label : status;
}

/**
 * The tone a status should be shown in.
 *
 * @param {string} status Order status.
 *
 * @return {string} Badge tone.
 */
function statusTone( status ) {
	if ( status === 'completed' ) {
		return 'success';
	}

	if ( status === 'processing' || status === 'on-hold' ) {
		return 'warning';
	}

	if ( status === 'cancelled' || status === 'failed' ) {
		return 'danger';
	}

	return '';
}

export default {
	/**
	 * The page title.
	 *
	 * @param {Object} strings Translated text.
	 *
	 * @return {string} Title.
	 */
	title( strings ) {
		return strings.ordersTitle;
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
		const options = await api.get( 'orders/options', {}, { signal } );

		const region = el( 'div', { class: 'kzsm-stack' } );
		let toolbar = buildToolbar( context, options, ( next ) => refresh( next ) );
		const page = el( 'div', { class: 'kzsm-page' }, toolbar, region );

		// The newest request wins, as everywhere else that filters a list.
		let current = null;

		/**
		 * Reload the results.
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
				const { data, meta } = await api.request( 'orders', {
					method: 'GET',
					params: {
						page: state.page,
						per_page: state.perPage,
						search: state.search,
						status: state.status,
						from: state.from,
						to: state.to,
						orderby: state.orderby,
						order: state.order,
					},
					signal: controller.signal,
					envelope: true,
				} );

				const paging = ( meta && meta.pagination ) || { page: state.page, perPage: state.perPage, total: data.length };

				state.page = paging.page;

				/*
				 * Remember what this page is showing, in the order it is
				 * showing it, so an order opened from here knows what comes
				 * next. Fulfilment is a queue, and the run somebody is working
				 * through is whatever they have filtered the list down to.
				 */
				rememberQueue(
					data.map( ( row ) => row.id ),
					state.status ? statusLabelFor( options, state.status ) : strings.allOrders
				);

				replaceChildren(
					region,

					/*
					 * A search that matched more than the server will sort says
					 * so. A count that quietly stopped at the cap would read as
					 * the whole answer.
					 */
					meta && meta.truncated
						? alert( {
							tone: 'info',
							title: strings.tooManyMatchesTitle,
							text: sprintf( strings.tooManyMatchesText, meta.searchCap ),
						} )
						: null,
					buildResults( context, data, paging, refresh ),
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
 * The search box, status filter and date range.
 *
 * @param {Object}   context View context.
 * @param {Object}   options Order vocabulary.
 * @param {Function} refresh Reloads the results.
 *
 * @return {Node} Toolbar.
 */
function buildToolbar( context, options, refresh ) {
	const { strings } = context;

	const dateField = ( key, label ) => {
		const control = input( {
			id: `kzsm-orders-${ key }`,
			type: 'date',
			value: state[ key ],
			max: '9999-12-31',
		} );

		control.addEventListener( 'change', () => {
			state[ key ] = control.value;
			state.page = 1;
			refresh();
		} );

		return el( 'div', {}, hiddenLabel( label, control.id ), control );
	};

	return el(
		'div',
		{ class: 'kzsm-toolbar' },
		el(
			'div',
			{ class: 'kzsm-toolbar__search' },
			searchInput( {
				id: 'kzsm-orders-search',
				label: strings.searchOrders,
				placeholder: strings.searchOrdersPlaceholder,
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
			hiddenLabel( strings.filterStatus, 'kzsm-orders-status' ),
			select( {
				id: 'kzsm-orders-status',
				value: state.status,
				choices: [ { value: '', label: strings.allStatuses } ].concat( options.statuses ),
				onChange: ( value ) => {
					state.status = value;
					state.page = 1;
					refresh();
				},
			} ),
			dateField( 'from', strings.ordersFrom ),
			dateField( 'to', strings.ordersTo )
		)
	);
}

/**
 * The results table, or an empty state.
 *
 * @param {Object}   context View context.
 * @param {Array}    rows    Order rows.
 * @param {Object}   paging  Pagination meta.
 * @param {Function} refresh Reloads the results.
 *
 * @return {Node} Results.
 */
function buildResults( context, rows, paging, refresh ) {
	const { strings, formatter, router } = context;

	if ( rows.length === 0 ) {
		const filtered = state.search !== '' || state.status !== '' || state.from !== '' || state.to !== '';

		return card( {
			body: emptyState( {
				iconName: filtered ? 'search' : 'orders',
				title: filtered ? strings.noOrdersMatchTitle : strings.noOrdersTitle,
				text: filtered ? strings.noOrdersMatchText : strings.noOrdersText,
				action: filtered
					? button( {
						label: strings.clearFilters,
						variant: 'secondary',
						onClick: () => {
							state.search = '';
							state.status = '';
							state.from = '';
							state.to = '';
							state.page = 1;
							refresh( { rebuildToolbar: true } );
						},
					} )
					: null,
			} ),
		} );
	}

	const count = el(
		'p',
		{ class: 'kzsm-toolbar__count', role: 'status' },
		sprintf( strings.showingRange, ( paging.page - 1 ) * paging.perPage + 1, Math.min( paging.total, paging.page * paging.perPage ), paging.total )
	);

	return el(
		'div',
		{ class: 'kzsm-stack' },
		count,
		table( {
			caption: strings.ordersTitle,
			columns: [
				{
					key: 'number',
					label: strings.columnOrder,
					nowrap: true,
					render: ( row ) =>
						el(
							'a',
							{
								class: 'kzsm-table__primary',
								href: router.href( `/orders/${ row.id }` ),
								dataset: { path: `/orders/${ row.id }` },
							},
							`#${ row.number }`
						),
				},
				{
					key: 'customer',
					label: strings.columnCustomer,
					wide: true,
					render: ( row ) =>
						el(
							'div',
							{},
							el( 'p', { class: 'kzsm-table__primary' }, row.customer ),
							el( 'p', { class: 'kzsm-table__meta' }, 1 === Number( row.itemCount ) ? strings.itemCountOne : sprintf( strings.itemCount, row.itemCount ) )
						),
				},
				{
					key: 'createdAt',
					label: strings.columnDate,
					nowrap: true,
					hideBelow: 'md',
					render: ( row ) => el( 'span', { class: 'kzsm-table__meta' }, formatter.dateTime( row.createdAt ) ),
				},
				{
					key: 'total',
					label: strings.columnTotal,
					nowrap: true,
					render: ( row ) => el( 'span', { class: 'kzsm-table__numeric' }, formatter.money( row.total ) ),
				},
				{
					key: 'status',
					label: strings.columnStatus,
					nowrap: true,
					render: ( row ) => badge( row.statusLabel, statusTone( row.status ), true ),
				},

				/*
				 * Orders were the one list with nothing in the row that looked
				 * like a way in. Products and coupons both end in an actions
				 * menu; this ends in the one action an order has.
				 */
				{
					key: 'actions',
					label: el( 'span', { class: 'kzsm-sr-only' }, strings.columnActions ),
					nowrap: true,
					render: ( row ) =>
						button( {
							label: strings.openOrder,
							ariaLabel: sprintf( strings.openOrderNumber, row.number ),
							variant: 'secondary',
							size: 'sm',
							href: router.href( `/orders/${ row.id }` ),
							path: `/orders/${ row.id }`,
						} ),
				},
			],
			rows,
			rowOpens: true,
		} )
	);
}
