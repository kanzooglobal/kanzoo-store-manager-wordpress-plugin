/**
 * Customers.
 *
 * Who has bought, how often, and how much — and, for one person, what they
 * ordered. That is the whole screen, on purpose. It exists so a shopkeeper can
 * see who their regulars are and look somebody up when they write in, not to be
 * a customer database: there is nothing here to edit, no account details, no
 * marketing consent and no history but orders.
 *
 * The figures come from the ones WooCommerce already keeps, the same ones the
 * reporting screen reads. A second way of working out what somebody has spent
 * would be a second answer, and the client would be shown two different totals
 * for the same person depending on which screen they opened.
 */

import { el, replaceChildren } from '../core/dom.js';
import { sprintf } from '../core/format.js';
import {
	badge,
	button,
	card,
	emptyState,
	failureCard,
	hiddenLabel,
	pageHeader,
	pagination,
	searchInput,
	select,
	skeleton,
	table,
	toolbar,
} from '../ui/components.js';

/**
 * Screen state, kept in module scope so coming back from a customer returns to
 * the same page and ordering rather than to the top of the list.
 */
const state = {
	page: 1,
	perPage: 20,
	search: '',
	orderby: 'spent',
	order: 'desc',
	open: 0,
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
		return strings.customersTitle;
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

		const region = el( 'div', { class: 'kzsm-stack' } );
		const page = el(
			'div',
			{ class: 'kzsm-page' },
			pageHeader( { title: strings.customersTitle, subtitle: strings.customersSubtitle } ),
			buildToolbar( context, () => refresh() ),
			region
		);

		// The newest request wins, as everywhere else a list is filtered.
		let current = null;

		/**
		 * Reload the list.
		 */
		async function refresh() {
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

			region.setAttribute( 'aria-busy', 'true' );

			if ( region.childNodes.length === 0 ) {
				replaceChildren( region, skeleton( { rows: 8 } ) );
			}

			try {
				const { data, meta } = await api.request( 'customers', {
					method: 'GET',
					params: {
						page: state.page,
						per_page: state.perPage,
						search: state.search,
						orderby: state.orderby,
						order: state.order,
					},
					signal: controller.signal,
					envelope: true,
				} );

				const paging = ( meta && meta.pagination ) || { page: state.page, perPage: state.perPage, total: data.length };

				state.page = paging.page;

				replaceChildren(
					region,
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
 * The search box and ordering.
 *
 * @param {Object}   context View context.
 * @param {Function} refresh Reloads the list.
 *
 * @return {Node} Toolbar.
 */
function buildToolbar( context, refresh ) {
	const { strings } = context;

	return toolbar( {
		strings,
		search: searchInput( {
			id: 'kzsm-customer-search',
			label: strings.searchCustomers,
			placeholder: strings.searchCustomersPlaceholder,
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
		trailing: [
			el(
				'div',
				{ class: 'kzsm-toolbar__sort' },
				hiddenLabel( strings.sortBy, 'kzsm-customer-sort' ),
				select( {
					id: 'kzsm-customer-sort',
					value: `${ state.orderby }:${ state.order }`,
					choices: [
						{ value: 'spent:desc', label: strings.sortBySpentMost },
						{ value: 'orders:desc', label: strings.sortByOrdersMost },
						{ value: 'last:desc', label: strings.sortByLastOrder },
						{ value: 'name:asc', label: strings.sortByName },
					],
					onChange: ( value ) => {
						const [ orderby, order ] = value.split( ':' );

						state.orderby = orderby;
						state.order = order;
						state.page = 1;
						refresh();
					},
				} )
			),
		],
	} );
}

/**
 * The table, or the empty state that fits the situation.
 *
 * @param {Object}        context View context.
 * @param {Array<Object>} rows    Customer rows.
 * @param {Object}        paging  Pagination metadata.
 * @param {Function}      refresh Reloads the list.
 *
 * @return {Node} Results.
 */
function buildResults( context, rows, paging, refresh ) {
	const { strings, formatter } = context;

	if ( rows.length === 0 ) {
		const searching = state.search !== '';

		return card( {
			body: emptyState( {
				iconName: searching ? 'search' : 'user',
				title: searching ? strings.noCustomerMatchesTitle : strings.noCustomersTitle,
				text: searching ? strings.noCustomerMatchesText : strings.noCustomersText,
				action: searching
					? button( {
						label: strings.clearSearch,
						variant: 'secondary',
						onClick: () => {
							state.search = '';
							state.page = 1;
							refresh();
						},
					} )
					: null,
			} ),
		} );
	}

	return el(
		'div',
		{ class: 'kzsm-stack' },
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
		card( {
			flush: true,
			body: table( {
				caption: strings.customersTitle,
				cards: true,
				columns: [
					{
						key: 'name',
						label: strings.columnCustomer,
						wide: true,
						priority: 'primary',
						render: ( row ) => nameCell( context, row ),
					},
					{
						key: 'place',
						label: strings.columnPlace,
						nowrap: true,
						hideBelow: 'lg',
						hideInCards: true,
						className: 'kzsm-table__muted',
						render: ( row ) => row.place || '—',
					},
					{
						key: 'orders',
						label: strings.columnOrders,
						numeric: true,
						nowrap: true,
						cardLabel: true,
						render: ( row ) => formatter.number( row.orders ),
					},
					{
						key: 'spent',
						label: strings.columnSpent,
						numeric: true,
						nowrap: true,
						priority: 'end',
						render: ( row ) => el( 'span', { class: 'kzsm-table__primary' }, formatter.money( row.spent ) ),
					},
					{
						key: 'averageSpend',
						label: strings.columnAverageOrder,
						numeric: true,
						nowrap: true,
						hideBelow: 'md',
						hideInCards: true,
						className: 'kzsm-table__muted',
						render: ( row ) => formatter.money( row.averageSpend ),
					},
					{
						key: 'lastOrderAt',
						label: strings.columnLastOrder,
						nowrap: true,
						hideBelow: 'md',
						cardLabel: true,
						className: 'kzsm-table__muted',
						render: ( row ) => ( row.lastOrderAt ? formatter.date( row.lastOrderAt ) : '—' ),
					},
				],
				rows,
			} ),
		} )
	);
}

/**
 * The name cell: who they are, how to reach them, and what they ordered.
 *
 * Their orders open here rather than beside the row because this is the wide
 * column. Opened from the narrow one at the end, the list was cut off by the
 * table's own sideways scroll — the dates and totals were there and unreadable.
 *
 * @param {Object} context View context.
 * @param {Object} row     Customer row.
 *
 * @return {Node} Cell.
 */
function nameCell( context, row ) {
	const { strings } = context;

	return el(
		'div',
		{},
		el(
			'span',
			{ class: 'kzsm-table__primary' },
			row.name
		),
		row.isGuest ? [ ' ', badge( strings.customerGuest, '', false ) ] : null,
		row.email
			? el( 'p', { class: 'kzsm-table__meta' }, el( 'a', { href: `mailto:${ row.email }` }, row.email ) )
			: null,
		ordersButton( context, row )
	);
}

/**
 * The control that opens somebody's orders.
 *
 * @param {Object} context View context.
 * @param {Object} row     Customer row.
 *
 * @return {Node} Button.
 */
function ordersButton( context, row ) {
	const { api, strings } = context;

	const panel = el( 'div', { class: 'kzsm-customer-orders', hidden: true } );

	const control = button( {
		label: strings.customerViewOrders,
		variant: 'ghost',
		size: 'sm',
		iconName: 'chevron-down',
		onClick: async () => {
			if ( ! panel.hidden ) {
				panel.hidden = true;
				control.setAttribute( 'aria-expanded', 'false' );

				return;
			}

			panel.hidden = false;
			control.setAttribute( 'aria-expanded', 'true' );

			if ( panel.dataset.loaded === 'yes' ) {
				return;
			}

			replaceChildren( panel, skeleton( { rows: 3 } ) );

			try {
				const customer = await api.get( `customers/${ row.id }` );

				panel.dataset.loaded = 'yes';
				replaceChildren( panel, buildOrderList( context, customer ) );
			} catch ( error ) {
				replaceChildren( panel, failureCard( { context, error, onRetry: null } ) );
			}
		},
	} );

	control.setAttribute( 'aria-expanded', 'false' );

	return el( 'div', { class: 'kzsm-customer-orders__holder' }, control, panel );
}

/**
 * The orders behind one customer.
 *
 * @param {Object} context  View context.
 * @param {Object} customer Customer detail.
 *
 * @return {Node} Order list.
 */
function buildOrderList( context, customer ) {
	const { strings, formatter, router } = context;
	const orders = customer.orderList || [];

	if ( orders.length === 0 ) {
		return el( 'p', { class: 'kzsm-help' }, strings.customerNoOrders );
	}

	return el(
		'ul',
		{ class: 'kzsm-customer-orders__list' },
		orders.map( ( order ) =>
			el(
				'li',
				{},
				el(
					'a',
					{ href: router.href( `/orders/${ order.id }` ), dataset: { path: `/orders/${ order.id }` } },
					`#${ order.number }`
				),
				el(
					'span',
					{ class: 'kzsm-table__meta' },
					`${ formatter.date( order.createdAt ) } · ${ formatter.money( order.total ) } · ${ order.statusLabel }`
				)
			)
		)
	);
}
