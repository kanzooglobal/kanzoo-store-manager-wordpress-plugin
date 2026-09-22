/**
 * Dashboard view.
 *
 * Every figure on this screen comes from WooCommerce. Nothing is estimated and
 * nothing is invented: a metric that cannot be produced reliably is not shown
 * rather than approximated.
 */

import { el } from '../core/dom.js';
import {
	badge,
	button,
	card,
	emptyState,
	pageHeader,
	section,
	stat,
	statChange,
	table,
	thumbnail,
} from '../ui/components.js';
import { barChart } from '../ui/chart.js';
import { sprintf } from '../core/format.js';

/** Maps a WooCommerce order status to a badge tone. */
const STATUS_TONES = {
	completed: 'success',
	processing: 'info',
	'on-hold': 'warning',
	pending: '',
	cancelled: 'danger',
	refunded: 'danger',
	failed: 'danger',
};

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
	 * Top bar actions.
	 *
	 * @param {Object} context View context.
	 *
	 * @return {Node} Actions.
	 */
	actions( context ) {
		return button( {
			label: context.strings.refresh,
			variant: 'secondary',
			size: 'sm',
			iconName: 'refresh',
			onClick: () => context.reload(),
		} );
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
		const snapshot = await api.get( 'dashboard', { alerts: 6, orders: 6 }, { signal } );

		return el(
			'div',
			{ class: 'kzsm-page' },
			this.heading( context ),
			this.revenue( context, snapshot.revenue ),
			this.stats( context, snapshot.stats || {} ),
			this.quickActions( context ),
			this.orders( context, snapshot ),
			this.inventory( context, snapshot )
		);
	},

	/**
	 * Greeting block.
	 *
	 * @param {Object} context View context.
	 *
	 * @return {Node} Header.
	 */
	heading( context ) {
		const name = context.bootstrap.user.firstName || context.bootstrap.user.displayName;

		return pageHeader( {
			title: name ? sprintf( context.strings.welcomeBack, name ) : context.strings.dashboardTitle,
			subtitle: context.strings.dashboardSubtitle,
		} );
	},

	/**
	 * How the store has been trading.
	 *
	 * Absent entirely when the server sends nothing, which is what it does when
	 * this person may not see revenue, the reports section is switched off, or
	 * WooCommerce has no sales figures to read. An empty sales panel would
	 * look like a store that had sold nothing.
	 *
	 * @param {Object}      context View context.
	 * @param {Object|null} revenue Revenue payload.
	 *
	 * @return {Node|null} Section, or null.
	 */
	revenue( context, revenue ) {
		if ( ! revenue || ! revenue.totals ) {
			return null;
		}

		const { strings, formatter, bootstrap, router } = context;
		const totals = revenue.totals;
		const previous = revenue.previous || {};
		const change = revenue.change || {};
		const reportsAvailable = ( bootstrap.navigation || [] ).some( ( item ) => item.path === '/reports' );

		const figures = [
			{
				key: 'netRevenue',
				label: strings.statNetSales,
				iconName: 'reports',
				format: ( value ) => formatter.money( value ),
			},
			{
				key: 'orders',
				label: strings.statOrdersPlaced,
				iconName: 'orders',
				format: ( value ) => formatter.number( value ),
			},
			{
				key: 'averageOrder',
				label: strings.statAverageOrder,
				iconName: 'coupons',
				format: ( value ) => formatter.money( value ),
			},
		];

		const points = ( revenue.points || [] ).map( ( point ) => ( {
			...point,
			label: formatter.dayShort( point.start ),
			full: formatter.date( point.start ),
			value: point.netRevenue,
		} ) );

		return section( {
			title: strings.salesLast30Days,
			action: reportsAvailable
				? button( {
					label: strings.viewReports,
					variant: 'ghost',
					size: 'sm',
					href: router.href( '/reports' ),
					path: '/reports',
				} )
				: null,
			body: card( {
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
								iconName: figure.iconName,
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
			} ),
		} );
	},

	/**
	 * Headline figures.
	 *
	 * @param {Object} context View context.
	 * @param {Object} stats   Stats payload.
	 *
	 * @return {Node} Stats grid.
	 */
	stats( context, stats ) {
		const { strings, formatter } = context;
		const cards = [
			stat( {
				label: strings.statProducts,
				value: formatter.number( stats.products || 0 ),
				iconName: 'products',
				hint: strings.statProductsHint,
			} ),
			stat( {
				label: strings.statOrdersToFulfil,
				value: formatter.number( stats.ordersToFulfil || 0 ),
				iconName: 'orders',
				hint: strings.statOrdersToFulfilHint,
			} ),
			stat( {
				label: strings.statLowStock,
				value: formatter.number( stats.lowStock || 0 ),
				iconName: 'alert',
				tone: ( stats.lowStock || 0 ) > 0 ? 'warning' : '',
				hint: strings.statLowStockHint,
			} ),
			stat( {
				label: strings.statOutOfStock,
				value: formatter.number( stats.outOfStock || 0 ),
				iconName: 'error',
				tone: ( stats.outOfStock || 0 ) > 0 ? 'danger' : '',
				hint: strings.statOutOfStockHint,
			} ),
		];

		return el( 'div', { class: 'kzsm-grid' }, cards );
	},

	/**
	 * Shortcuts to the things people do most.
	 *
	 * Only actions whose section is actually available are offered, so the
	 * dashboard never links somewhere that does not exist.
	 *
	 * @param {Object} context View context.
	 *
	 * @return {Node|null} Section, or null when there is nothing to offer.
	 */
	quickActions( context ) {
		const { bootstrap, strings, router } = context;
		const paths = new Set( ( bootstrap.navigation || [] ).map( ( item ) => item.path ) );
		const can = bootstrap.capabilities || {};
		const actions = [];

		if ( paths.has( '/products' ) && can[ 'products.create' ] ) {
			actions.push( { label: strings.addProduct, iconName: 'plus', path: '/products/new', variant: 'primary' } );
		}

		if ( paths.has( '/inventory' ) && can[ 'inventory.read' ] ) {
			actions.push( { label: strings.manageInventory, iconName: 'inventory', path: '/inventory' } );
		}

		if ( paths.has( '/coupons' ) && can[ 'coupons.create' ] ) {
			actions.push( { label: strings.createCoupon, iconName: 'coupons', path: '/coupons/new' } );
		}

		if ( paths.has( '/orders' ) && can[ 'orders.read' ] ) {
			actions.push( { label: strings.viewOrders, iconName: 'orders', path: '/orders' } );
		}

		if ( actions.length === 0 ) {
			return null;
		}

		return section( {
			title: strings.quickActions,
			body: el(
				'div',
				{ class: 'kzsm-row' },
				actions.map( ( action ) =>
					button( {
						label: action.label,
						iconName: action.iconName,
						variant: action.variant || 'secondary',
						href: router.href( action.path ),
						path: action.path,
					} )
				)
			),
		} );
	},

	/**
	 * Recent orders.
	 *
	 * @param {Object} context  View context.
	 * @param {Object} snapshot Dashboard payload.
	 *
	 * @return {Node|null} Section, or null when orders are not visible.
	 */
	orders( context, snapshot ) {
		if ( ! snapshot.canSeeOrders ) {
			return null;
		}

		const { strings, formatter, bootstrap, router } = context;
		const rows = snapshot.recentOrders || [];
		const ordersAvailable = ( bootstrap.navigation || [] ).some( ( item ) => item.path === '/orders' );

		const body =
			rows.length === 0
				? emptyState( {
					iconName: 'orders',
					title: strings.noOrdersTitle,
					text: strings.noOrdersText,
				} )
				: table( {
					caption: strings.recentOrders,
					columns: [
						{
							key: 'number',
							label: strings.columnOrder,
							nowrap: true,
							render: ( row ) => {
								const label = `#${ row.number }`;

								return ordersAvailable
									? el( 'a', { href: router.href( `/orders/${ row.id }` ), dataset: { path: `/orders/${ row.id }` } }, label )
									: el( 'span', { class: 'kzsm-table__primary' }, label );
							},
						},
						{ key: 'customer', label: strings.columnCustomer },
						{
							key: 'date',
							label: strings.columnDate,
							nowrap: true,
							render: ( row ) => formatter.date( row.date ),
						},
						{
							key: 'total',
							label: strings.columnTotal,
							numeric: true,
							nowrap: true,
							render: ( row ) => formatter.money( row.total ),
						},
						{
							key: 'status',
							label: strings.columnStatus,
							nowrap: true,
							render: ( row ) => badge( row.statusLabel, STATUS_TONES[ row.status ] ?? '', true ),
						},
					],
					rows,
				} );

		return section( {
			title: strings.recentOrders,
			action: ordersAvailable
				? button( {
					label: strings.viewAll,
					variant: 'ghost',
					size: 'sm',
					href: router.href( '/orders' ),
					path: '/orders',
				} )
				: null,
			body: card( { body, flush: rows.length > 0 } ),
		} );
	},

	/**
	 * Inventory alerts.
	 *
	 * @param {Object} context  View context.
	 * @param {Object} snapshot Dashboard payload.
	 *
	 * @return {Node|null} Section, or null when inventory is not visible.
	 */
	inventory( context, snapshot ) {
		if ( ! snapshot.canSeeInventory ) {
			return null;
		}

		const { strings, formatter, bootstrap, router } = context;
		const rows = snapshot.inventoryAlerts || [];
		const inventoryAvailable = ( bootstrap.navigation || [] ).some( ( item ) => item.path === '/inventory' );

		const body =
			rows.length === 0
				? emptyState( {
					iconName: 'check',
					title: strings.stockHealthyTitle,
					text: strings.stockHealthyText,
				} )
				: table( {
					caption: strings.inventoryAlerts,
					columns: [
						{
							key: 'name',
							label: strings.columnProduct,
							render: ( row ) =>
								el(
									'div',
									{ class: 'kzsm-media-cell' },
									thumbnail( row.image, '' ),
									el(
										'div',
										{},
										el( 'span', { class: 'kzsm-table__primary' }, row.name ),
										row.sku ? el( 'span', { class: 'kzsm-table__meta' }, `${ strings.sku }: ${ row.sku }` ) : null
									)
								),
						},
						{
							key: 'quantity',
							label: strings.columnStock,
							numeric: true,
							nowrap: true,
							render: ( row ) => {
								if ( row.severity === 'out' ) {
									return badge( strings.outOfStock, 'danger' );
								}

								return badge(
									sprintf( strings.unitsLeft, formatter.number( row.quantity ?? 0 ) ),
									'warning'
								);
							},
						},
					],
					rows,
				} );

		return section( {
			title: strings.inventoryAlerts,
			action: inventoryAvailable
				? button( {
					label: strings.viewAll,
					variant: 'ghost',
					size: 'sm',
					href: router.href( '/inventory' ),
					path: '/inventory',
				} )
				: null,
			body: card( { body, flush: rows.length > 0 } ),
		} );
	},
};
