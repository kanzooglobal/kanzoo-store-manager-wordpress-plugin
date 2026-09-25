/**
 * Dashboard view.
 *
 * Every figure on this screen comes from WooCommerce. Nothing is estimated and
 * nothing is invented: a metric that cannot be produced reliably is not shown
 * rather than approximated.
 *
 * It is laid out in order of what somebody opening their store wants to know:
 * how it is trading, what needs them (orders to send, stock running out), and
 * what happened last. The creating actions sit in the header. Moving between
 * sections is what the sidebar is for, so the page does not repeat it as a row
 * of buttons.
 */

import { el } from '../core/dom.js';
import {
	badge,
	button,
	card,
	emptyState,
	pageHeader,
	stat,
	statChange,
	table,
	thumbnail,
} from '../ui/components.js';
import { orderStatusBadge } from '../ui/status.js';
import { barChart } from '../ui/chart.js';
import { sprintf } from '../core/format.js';

/**
 * A greeting for the time of day where the person is reading it.
 *
 * @param {Object} strings Translated strings.
 * @param {string} name    First name.
 *
 * @return {string} Greeting.
 */
function greeting( strings, name ) {
	const hour = new Date().getHours();
	const format = hour < 12 ? strings.goodMorning : hour < 18 ? strings.goodAfternoon : strings.goodEvening;

	return sprintf( format, name );
}

/**
 * Whether a section of the portal is available to this person.
 *
 * @param {Object} bootstrap Bootstrap payload.
 * @param {string} path      Section path.
 *
 * @return {boolean} Available.
 */
function has( bootstrap, path ) {
	return ( bootstrap.navigation || [] ).some( ( item ) => item.path === path );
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
		return strings.dashboardTitle;
	},

	/**
	 * Build the page.
	 *
	 * @param {Object} context View context.
	 *
	 * @return {Promise<Node>} Page content.
	 */
	async render( context ) {
		const { api, signal } = context;
		const snapshot = await api.get( 'dashboard', { alerts: 6, orders: 6 }, { signal } );

		return el(
			'div',
			{ class: 'kzsm-page kzsm-dashboard' },
			this.heading( context ),
			this.revenue( context, snapshot.revenue ),
			this.stats( context, snapshot.stats || {}, snapshot ),
			el(
				'div',
				{ class: 'kzsm-dashboard__lists' },
				this.orders( context, snapshot ),
				this.inventory( context, snapshot )
			)
		);
	},

	/**
	 * The greeting, and the things people come here to start.
	 *
	 * Only actions whose section is available to this person are offered, so
	 * the dashboard never links somewhere that does not exist.
	 *
	 * @param {Object} context View context.
	 *
	 * @return {Node} Header.
	 */
	heading( context ) {
		const { bootstrap, strings, router } = context;
		const name = bootstrap.user.firstName || bootstrap.user.displayName;
		const can = bootstrap.capabilities || {};
		const actions = [
			button( {
				label: strings.refresh,
				variant: 'ghost',
				iconName: 'refresh',
				collapse: true,
				onClick: () => context.reload(),
			} ),
		];

		if ( has( bootstrap, '/coupons' ) && can[ 'coupons.create' ] ) {
			actions.push(
				button( {
					label: strings.createCoupon,
					variant: 'secondary',
					iconName: 'coupons',
					href: router.href( '/coupons/new' ),
					path: '/coupons/new',
				} )
			);
		}

		if ( has( bootstrap, '/products' ) && can[ 'products.create' ] ) {
			actions.push(
				button( {
					label: strings.addProduct,
					variant: 'primary',
					iconName: 'plus',
					href: router.href( '/products/new' ),
					path: '/products/new',
				} )
			);
		}

		return pageHeader( {
			title: name ? greeting( strings, name ) : strings.dashboardTitle,
			subtitle: strings.dashboardSubtitle,
			actions,
		} );
	},

	/**
	 * How the store has been trading.
	 *
	 * Absent entirely when the server sends nothing. It does that when this
	 * person may not see revenue, when the reports section is switched off, or
	 * when WooCommerce has no sales figures to read. An empty sales panel would
	 * look like a store that had sold nothing.
	 *
	 * @param {Object}      context View context.
	 * @param {Object|null} revenue Revenue payload.
	 *
	 * @return {Node|null} Card, or null.
	 */
	revenue( context, revenue ) {
		if ( ! revenue || ! revenue.totals ) {
			return null;
		}

		const { strings, formatter, bootstrap, router } = context;
		const totals = revenue.totals;
		const previous = revenue.previous || {};
		const change = revenue.change || {};

		const figures = [
			{
				key: 'netRevenue',
				label: strings.statNetSales,
				format: ( value ) => formatter.money( value ),
			},
			{
				key: 'orders',
				label: strings.statOrdersPlaced,
				format: ( value ) => formatter.number( value ),
			},
			{
				key: 'averageOrder',
				label: strings.statAverageOrder,
				format: ( value ) => formatter.money( value ),
			},
		];

		const points = ( revenue.points || [] ).map( ( point ) => ( {
			...point,
			label: formatter.dayShort( point.start ),
			full: formatter.date( point.start ),
			value: point.netRevenue,
		} ) );

		return card( {
			className: 'kzsm-dashboard__sales',
			title: strings.salesLast30Days,
			actions: has( bootstrap, '/reports' )
				? button( {
					label: strings.viewReports,
					variant: 'ghost',
					size: 'sm',
					iconName: 'arrow-right',
					href: router.href( '/reports' ),
					path: '/reports',
				} )
				: null,
			body: el(
				'div',
				{ class: 'kzsm-revenue' },
				el(
					'div',
					{ class: 'kzsm-revenue__figures' },
					figures.map( ( figure ) => {
						const value = totals[ figure.key ];

						const node = stat( {
							label: figure.label,
							value: value === null || value === undefined ? '—' : figure.format( value ),
						} );

						node.append(
							statChange( {
								change: change[ figure.key ],
								previous: previous[ figure.key ],
								format: figure.format,
								strings,
								formatter,
							} )
						);

						return node;
					} )
				),
				barChart( {
					points,
					strings,
					compact: true,
					formatValue: ( value ) => formatter.money( value ),
				} )
			),
		} );
	},

	/**
	 * What needs attention, each figure a way into acting on it.
	 *
	 * @param {Object} context  View context.
	 * @param {Object} stats    Stats payload.
	 * @param {Object} snapshot Dashboard payload.
	 *
	 * @return {Node} Tiles.
	 */
	stats( context, stats, snapshot ) {
		const { strings, formatter, bootstrap, router } = context;
		const link = ( path, allowed = true ) =>
			allowed && has( bootstrap, path ) ? { href: router.href( path ), path } : {};

		const lowStock = stats.lowStock || 0;
		const outOfStock = stats.outOfStock || 0;

		return el(
			'div',
			{ class: 'kzsm-grid kzsm-dashboard__tiles' },
			stat( {
				label: strings.statOrdersToFulfil,
				value: formatter.number( stats.ordersToFulfil || 0 ),
				iconName: 'orders',
				hint: strings.statOrdersToFulfilHint,
				...link( '/orders', snapshot.canSeeOrders ),
			} ),
			stat( {
				label: strings.statLowStock,
				value: formatter.number( lowStock ),
				iconName: 'alert',
				tone: lowStock > 0 ? 'warning' : '',
				hint: strings.statLowStockHint,
				...link( '/inventory', snapshot.canSeeInventory ),
			} ),
			stat( {
				label: strings.statOutOfStock,
				value: formatter.number( outOfStock ),
				iconName: 'error',
				tone: outOfStock > 0 ? 'danger' : '',
				hint: strings.statOutOfStockHint,
				...link( '/inventory', snapshot.canSeeInventory ),
			} ),
			stat( {
				label: strings.statProducts,
				value: formatter.number( stats.products || 0 ),
				iconName: 'products',
				hint: strings.statProductsHint,
				...link( '/products' ),
			} )
		);
	},

	/**
	 * Recent orders.
	 *
	 * @param {Object} context  View context.
	 * @param {Object} snapshot Dashboard payload.
	 *
	 * @return {Node|null} Card, or null when orders are not visible.
	 */
	orders( context, snapshot ) {
		if ( ! snapshot.canSeeOrders ) {
			return null;
		}

		const { strings, formatter, bootstrap, router } = context;
		const rows = snapshot.recentOrders || [];
		const ordersAvailable = has( bootstrap, '/orders' );

		const body =
			rows.length === 0
				? emptyState( {
					iconName: 'orders',
					title: strings.noOrdersTitle,
					text: strings.noOrdersText,
					compact: true,
				} )
				: table( {
					caption: strings.recentOrders,
					cards: true,
					rowOpens: ordersAvailable,
					columns: [
						{
							key: 'number',
							label: strings.columnOrder,
							priority: 'primary',
							render: ( row ) => {
								const label = `#${ row.number }`;

								return el(
									'div',
									{},
									ordersAvailable
										? el(
											'a',
											{ class: 'kzsm-table__primary', href: router.href( `/orders/${ row.id }` ), dataset: { path: `/orders/${ row.id }` } },
											label
										)
										: el( 'span', { class: 'kzsm-table__primary' }, label ),
									el( 'span', { class: 'kzsm-table__meta' }, row.customer )
								);
							},
						},
						{
							key: 'status',
							label: strings.columnStatus,
							nowrap: true,
							render: ( row ) => orderStatusBadge( row.status, row.statusLabel ),
						},
						{
							key: 'date',
							label: strings.columnDate,
							nowrap: true,
							hideBelow: 'lg',
							className: 'kzsm-table__muted',
							render: ( row ) => formatter.date( row.date ),
						},
						{
							key: 'total',
							label: strings.columnTotal,
							numeric: true,
							nowrap: true,
							priority: 'end',
							render: ( row ) => formatter.money( row.total ),
						},
					],
					rows,
				} );

		return card( {
			className: 'kzsm-dashboard__orders',
			title: strings.recentOrders,
			actions: ordersAvailable
				? button( {
					label: strings.viewAll,
					variant: 'ghost',
					size: 'sm',
					href: router.href( '/orders' ),
					path: '/orders',
				} )
				: null,
			body,
			flush: rows.length > 0,
		} );
	},

	/**
	 * Inventory alerts.
	 *
	 * @param {Object} context  View context.
	 * @param {Object} snapshot Dashboard payload.
	 *
	 * @return {Node|null} Card, or null when inventory is not visible.
	 */
	inventory( context, snapshot ) {
		if ( ! snapshot.canSeeInventory ) {
			return null;
		}

		const { strings, formatter, bootstrap, router } = context;
		const rows = snapshot.inventoryAlerts || [];
		const inventoryAvailable = has( bootstrap, '/inventory' );

		const body =
			rows.length === 0
				? emptyState( {
					iconName: 'check',
					title: strings.stockHealthyTitle,
					text: strings.stockHealthyText,
					compact: true,
				} )
				: table( {
					caption: strings.inventoryAlerts,
					cards: true,
					columns: [
						{
							key: 'name',
							label: strings.columnProduct,
							priority: 'primary',
							render: ( row ) =>
								el(
									'div',
									{ class: 'kzsm-media-cell' },
									thumbnail( row.image, '' ),
									el(
										'div',
										{ class: 'kzsm-media-cell__text' },
										el( 'span', { class: 'kzsm-table__primary' }, row.name ),
										row.sku ? el( 'span', { class: 'kzsm-table__meta kzsm-table__meta--code' }, `${ strings.sku }: ${ row.sku }` ) : null
									)
								),
						},
						{
							key: 'quantity',
							label: strings.columnStock,
							numeric: true,
							nowrap: true,
							priority: 'end',
							render: ( row ) =>
								row.severity === 'out'
									? badge( strings.outOfStock, 'danger', true )
									: badge( sprintf( strings.unitsLeft, formatter.number( row.quantity ?? 0 ) ), 'warning', true ),
						},
					],
					rows,
				} );

		return card( {
			className: 'kzsm-dashboard__stock',
			title: strings.inventoryAlerts,
			actions: inventoryAvailable
				? button( {
					label: strings.viewAll,
					variant: 'ghost',
					size: 'sm',
					href: router.href( '/inventory' ),
					path: '/inventory',
				} )
				: null,
			body,
			flush: rows.length > 0,
		} );
	},
};
