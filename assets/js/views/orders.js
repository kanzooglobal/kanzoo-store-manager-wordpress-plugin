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
	button,
	card,
	emptyState,
	failureCard,
	hiddenLabel,
	input,
	pageHeader,
	pagination,
	searchInput,
	select,
	setFilterCount,
	skeleton,
	table,
	toolbar,
} from '../ui/components.js';
import { orderStatusBadge } from '../ui/status.js';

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
		let bar = buildToolbar( context, options, ( next ) => refresh( next ) );
		const page = el(
			'div',
			{ class: 'kzsm-page' },
			pageHeader( { title: strings.ordersTitle, subtitle: strings.ordersSubtitle } ),
			bar,
			region
		);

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

				page.replaceChild( rebuilt, bar );
				bar = rebuilt;
			} else {
				setFilterCount( bar, activeFilters(), strings );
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

		return el( 'div', { class: 'kzsm-toolbar__date' }, hiddenLabel( label, control.id ), control );
	};

	return toolbar( {
		strings,
		active: activeFilters(),
		search: searchInput( {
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
		} ),
		filters: [
			el(
				'div',
				{},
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
				} )
			),
			dateField( 'from', strings.ordersFrom ),
			dateField( 'to', strings.ordersTo ),
		],
	} );
}

/**
 * How many filters are narrowing the list, search aside.
 *
 * @return {number} Filters in use.
 */
function activeFilters() {
	return [ state.status, state.from, state.to ].filter( Boolean ).length;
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
		{ class: paging.total > paging.perPage ? 'kzsm-sr-only' : 'kzsm-toolbar__count', role: 'status' },
		sprintf( strings.showingRange, ( paging.page - 1 ) * paging.perPage + 1, Math.min( paging.total, paging.page * paging.perPage ), paging.total )
	);

	return el(
		'div',
		{ class: 'kzsm-stack' },
		count,
		card( {
			flush: true,
			body: table( {
				caption: strings.ordersTitle,
				cards: true,
				rowOpens: true,
				columns: [
					{
						key: 'number',
						label: strings.columnOrder,
						nowrap: true,
						priority: 'primary',
						render: ( row ) =>
							el(
								'div',
								{},
								el(
									'a',
									{
										class: 'kzsm-table__primary',
										href: router.href( `/orders/${ row.id }` ),
										dataset: { path: `/orders/${ row.id }` },
									},
									`#${ row.number }`
								),
								el( 'span', { class: 'kzsm-table__meta' }, formatter.dateTime( row.createdAt ) )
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
								el( 'span', { class: 'kzsm-orders__customer' }, row.customer ),
								el( 'span', { class: 'kzsm-table__meta' }, 1 === Number( row.itemCount ) ? strings.itemCountOne : sprintf( strings.itemCount, row.itemCount ) )
							),
					},
					{
						key: 'status',
						label: strings.columnStatus,
						nowrap: true,
						render: ( row ) => orderStatusBadge( row.status, row.statusLabel ),
					},
					{
						key: 'total',
						label: strings.columnTotal,
						numeric: true,
						nowrap: true,
						priority: 'end',
						render: ( row ) => formatter.money( row.total ),
					},

					/*
					 * Orders were the one list with nothing in the row that
					 * looked like a way in. Products and coupons both end in an
					 * actions menu; this ends in the one action an order has.
					 * On a phone the whole card is the way in.
					 */
					{
						key: 'actions',
						label: el( 'span', { class: 'kzsm-sr-only' }, strings.columnActions ),
						nowrap: true,
						hideInCards: true,
						className: 'kzsm-table__actions',
						render: ( row ) =>
							button( {
								label: strings.openOrder,
								ariaLabel: sprintf( strings.openOrderNumber, row.number ),
								variant: 'ghost',
								size: 'sm',
								href: router.href( `/orders/${ row.id }` ),
								path: `/orders/${ row.id }`,
							} ),
					},
				],
				rows,
			} ),
		} )
	);
}
