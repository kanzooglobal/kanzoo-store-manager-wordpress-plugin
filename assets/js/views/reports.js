/**
 * The reports screen.
 *
 * Built on WooCommerce's own sales figures, so a number here is the same number
 * WooCommerce reports elsewhere. Three things follow from that and shape the
 * screen:
 *
 * - When a figure cannot be produced it is shown as a dash, never as a zero.
 * - A comparison with a period that took nothing has no percentage, so none is
 *   shown; the two amounts are shown side by side instead.
 * - The headline sales figure is broken down into the figures it is made of,
 *   because a shopkeeper asked to trust one number will always want to know
 *   where the discounts and the tax went.
 */

import { el, replaceChildren } from '../core/dom.js';
import { sprintf } from '../core/format.js';
import {
	alert,
	button,
	card,
	emptyState,
	failureCard,
	field,
	input,
	pageHeader,
	segmented,
	skeleton,
	stat,
	statChange,
	table,
	thumbnail,
} from '../ui/components.js';
import { barChart } from '../ui/chart.js';

const state = {
	range: 'last_30_days',
	from: '',
	to: '',
	productsBy: 'net_revenue',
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
		return strings.reportsTitle;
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
		let controls = buildControls( context, () => refresh(), () => refresh( { rebuild: true } ) );
		const page = el(
			'div',
			{ class: 'kzsm-page' },
			pageHeader( {
				title: strings.reportsTitle,
				subtitle: strings.reportsSubtitle,
				actions: button( {
					label: strings.refresh,
					variant: 'ghost',
					iconName: 'refresh',
					collapse: true,
					onClick: () => context.reload(),
				} ),
			} ),
			controls,
			region
		);

		let current = null;

		/**
		 * Reload the report.
		 *
		 * @param {Object} settings `rebuild` to re-render the date controls.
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

			if ( settings.rebuild ) {
				const rebuilt = buildControls( context, () => refresh(), () => refresh( { rebuild: true } ) );

				page.replaceChild( rebuilt, controls );
				controls = rebuilt;
			}

			region.setAttribute( 'aria-busy', 'true' );

			if ( region.childNodes.length === 0 ) {
				replaceChildren( region, skeleton( { cards: 4, rows: 6 } ) );
			}

			try {
				const report = await api.get( 'reports', requestParams(), { signal: controller.signal } );

				replaceChildren( region, ...buildReport( context, report ) );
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
 * The query parameters for the current selection.
 *
 * @return {Object} Parameters.
 */
function requestParams() {
	return {
		range: state.range,
		from: state.range === 'custom' ? state.from : '',
		to: state.range === 'custom' ? state.to : '',
		products_by: state.productsBy,
	};
}

/**
 * The date range controls.
 *
 * @param {Object}   context View context.
 * @param {Function} reload  Reloads the report.
 * @param {Function} rebuild Reloads the report and re-renders these controls.
 *
 * @return {Node} Controls.
 */
function buildControls( context, reload, rebuild ) {
	const { strings } = context;

	const choices = [
		{ value: 'today', label: strings.rangeToday },
		{ value: 'yesterday', label: strings.rangeYesterday },
		{ value: 'last_7_days', label: strings.rangeLast7Days },
		{ value: 'last_30_days', label: strings.rangeLast30Days },
		{ value: 'this_month', label: strings.rangeThisMonth },
		{ value: 'last_month', label: strings.rangeLastMonth },
		{ value: 'this_year', label: strings.rangeThisYear },
		{ value: 'custom', label: strings.rangeCustom },
	];

	const picker = segmented( {
		label: strings.dateRange,
		choices,
		value: state.range,
		size: 'sm',
		onChange: ( value ) => {
			state.range = value;

			if ( value !== 'custom' ) {
				rebuild();

				return;
			}

			if ( ! state.from || ! state.to ) {
				const today = new Date();
				const start = new Date( today.getTime() - 29 * 86400000 );

				state.from = isoDay( start );
				state.to = isoDay( today );
			}

			rebuild();
		},
	} );

	return el(
		'div',
		{ class: 'kzsm-reports__controls' },
		picker,
		state.range === 'custom' ? buildCustomRange( context, reload ) : null
	);
}

/**
 * The two date boxes shown when the person is choosing their own range.
 *
 * @param {Object}   context View context.
 * @param {Function} reload  Reloads the report.
 *
 * @return {Node} Custom range controls.
 */
function buildCustomRange( context, reload ) {
	const { strings } = context;

	const fromInput = input( { id: 'kzsm-report-from', type: 'date', value: state.from } );
	const toInput = input( { id: 'kzsm-report-to', type: 'date', value: state.to } );
	const message = el( 'p', { class: 'kzsm-error kzsm-reports__message', role: 'alert', hidden: true } );

	const apply = () => {
		const from = fromInput.value;
		const to = toInput.value;

		if ( ! from || ! to || from > to ) {
			message.textContent = strings.invalidDateRange;
			message.hidden = false;

			return;
		}

		message.textContent = '';
		message.hidden = true;
		state.from = from;
		state.to = to;
		reload();
	};

	return el(
		'div',
		{ class: 'kzsm-reports__custom' },
		field( { id: 'kzsm-report-from', label: strings.rangeFrom, control: fromInput } ),
		field( { id: 'kzsm-report-to', label: strings.rangeTo, control: toInput } ),
		button( { label: strings.applyDates, variant: 'secondary', onClick: apply } ),
		message
	);
}

/**
 * A date as `YYYY-MM-DD` in the browser's own reckoning.
 *
 * Only ever used to seed the two date boxes with something sensible; the
 * store's timezone is what actually decides the range, and the server applies
 * it to whatever dates come back.
 *
 * @param {Date} date Date.
 *
 * @return {string} Formatted date.
 */
function isoDay( date ) {
	const pad = ( value ) => String( value ).padStart( 2, '0' );

	return `${ date.getFullYear() }-${ pad( date.getMonth() + 1 ) }-${ pad( date.getDate() ) }`;
}

/**
 * The whole report.
 *
 * @param {Object} context View context.
 * @param {Object} report  Report payload.
 *
 * @return {Array<Node>} Sections.
 */
function buildReport( context, report ) {
	const { strings } = context;

	if ( ! report || ! report.availability || ! report.availability.ready ) {
		return [
			card( {
				body: emptyState( {
					iconName: 'info',
					title: strings.reportsUnavailableTitle,
					text: strings.reportsUnavailableText,
				} ),
			} ),
		];
	}

	return [
		buildHeading( context, report ),
		buildNotice( context, report.availability ),
		buildStats( context, report ),
		buildChart( context, report ),
		buildBreakdown( context, report ),
		buildProducts( context, report ),
	].filter( Boolean );
}

/**
 * The period the figures cover, written out.
 *
 * @param {Object} context View context.
 * @param {Object} report  Report payload.
 *
 * @return {Node} Heading.
 */
function buildHeading( context, report ) {
	const { strings, formatter } = context;
	const range = report.range || {};
	const comparison = report.comparison || {};

	return el(
		'div',
		{ class: 'kzsm-reports__period' },
		el( 'p', { class: 'kzsm-reports__dates' }, span( formatter, range ) ),
		el( 'p', { class: 'kzsm-reports__against' }, sprintf( strings.comparedWithPeriod, span( formatter, comparison ) ) )
	);
}

/**
 * A period written out.
 *
 * Built from the plain dates rather than the instants beside them. A period
 * runs to the last second of its final day, and rendering that instant in a
 * timezone an hour ahead would name the day after as the end of the period.
 *
 * @param {Object} formatter Formatter.
 * @param {Object} period    Range or comparison payload.
 *
 * @return {string} Written period.
 */
function span( formatter, period ) {
	const from = formatter.date( period.from );

	return period.from === period.to ? from : `${ from } – ${ formatter.date( period.to ) }`;
}

/**
 * Whether the figures are complete, said plainly when they are not.
 *
 * @param {Object} context      View context.
 * @param {Object} availability Availability payload.
 *
 * @return {Node|null} Notice.
 */
function buildNotice( context, availability ) {
	const { strings, formatter } = context;

	if ( availability.importing ) {
		return alert( { tone: 'info', title: strings.reportsImportingTitle, text: strings.reportsImportingText } );
	}

	/*
	 * From WooCommerce 10.4 a store can add new orders to its reports on a
	 * schedule, and new stores on recent versions do, every twelve hours.
	 * Orders placed since the last update are then expected to be missing and
	 * arrive on their own, so this is information rather than a warning. It
	 * still names the administrator: orders a scheduled store never imported
	 * before the schedule began are counted here too, and those need one.
	 */
	if ( availability.pending > 0 && availability.scheduledMinutes > 0 ) {
		const minutes = availability.scheduledMinutes;
		let every;

		if ( minutes % 60 !== 0 && minutes < 120 ) {
			every = 1 === minutes ? strings.reportsEveryMinute : sprintf( strings.reportsEveryMinutes, formatter.number( minutes ) );
		} else {
			const hours = Math.round( minutes / 60 );

			every = 1 === hours ? strings.reportsEveryHour : sprintf( strings.reportsEveryHours, formatter.number( hours ) );
		}

		return alert( {
			tone: 'info',
			title: strings.reportsScheduledTitle,
			text: 1 === availability.pending
				? sprintf( strings.reportsScheduledTextOne, every )
				: sprintf( strings.reportsScheduledText, formatter.number( availability.pending ), every ),
		} );
	}

	if ( availability.pending > 0 ) {
		return alert( {
			tone: 'warning',
			title: strings.reportsIncompleteTitle,
			text: sprintf( strings.reportsIncompleteText, formatter.number( availability.pending ) ),
		} );
	}

	return null;
}

/**
 * The four headline figures.
 *
 * @param {Object} context View context.
 * @param {Object} report  Report payload.
 *
 * @return {Node} Stats grid.
 */
function buildStats( context, report ) {
	const { strings, formatter } = context;
	const totals = report.totals || {};
	const previous = report.previous || {};
	const change = report.change || {};

	/*
	 * WooCommerce counts an order on the day it was paid for unless the store
	 * says otherwise, so "placed" is only true on some stores. The server says
	 * which date this store uses.
	 */
	const ordersHint = {
		placed: strings.statOrdersPlacedHint,
		completed: strings.statOrdersCompletedHint,
	}[ report.dateBasis ] || strings.statOrdersPaidHint;

	const tiles = [
		{
			key: 'netRevenue',
			label: strings.statNetSales,
			hint: strings.statNetSalesHint,
			iconName: 'reports',
			format: ( value ) => formatter.money( value ),
		},
		{
			key: 'orders',
			label: strings.statOrdersPlaced,
			hint: ordersHint,
			iconName: 'orders',
			format: ( value ) => formatter.number( value ),
		},
		{
			key: 'averageOrder',
			label: strings.statAverageOrder,
			hint: strings.statAverageOrderHint,
			iconName: 'coupons',
			format: ( value ) => formatter.money( value ),
		},
		{
			key: 'itemsSold',
			label: strings.statItemsSold,
			hint: strings.statItemsSoldHint,
			iconName: 'products',
			format: ( value ) => formatter.number( value ),
		},
	];

	return el(
		'div',
		{ class: 'kzsm-grid' },
		tiles.map( ( tile ) => {
			const value = totals[ tile.key ];
			const before = previous[ tile.key ];
			const delta = change[ tile.key ];

			const node = stat( {
				label: tile.label,
				value: value === null || value === undefined ? '—' : tile.format( value ),
				iconName: tile.iconName,
				hint: tile.hint,
			} );

			node.append( statChange( { change: delta, previous: before, format: tile.format, strings, formatter } ) );

			return node;
		} )
	);
}

/**
 * Sales over the period.
 *
 * @param {Object} context View context.
 * @param {Object} report  Report payload.
 *
 * @return {Node} Section.
 */
function buildChart( context, report ) {
	const { strings, formatter } = context;
	const points = ( report.points || [] ).map( ( point ) => ( {
		...point,
		label: axisLabel( formatter, point, report.interval ),
		full: fullLabel( formatter, point, report.interval ),
		value: point.netRevenue,
	} ) );

	return card( {
		title: strings.salesOverTime,
		body: barChart( {
			points,
			strings,
			caption: strings.salesOverTime,
			formatValue: ( value ) => formatter.money( value ),
			columns: [
				{ key: 'full', label: strings.columnPeriod, nowrap: true },
				{ key: 'netRevenue', label: strings.columnSales, numeric: true, nowrap: true, render: ( row ) => formatter.money( row.netRevenue ) },
				{ key: 'orders', label: strings.columnOrders, numeric: true, nowrap: true, hideBelow: 'sm', render: ( row ) => formatter.number( row.orders ) },
				{ key: 'itemsSold', label: strings.columnItems, numeric: true, nowrap: true, hideBelow: 'sm', render: ( row ) => formatter.number( row.itemsSold ) },
			],
		} ),
	} );
}

/**
 * The short label under a bar.
 *
 * @param {Object} formatter Formatter.
 * @param {Object} point     Series point.
 * @param {string} interval  Grouping.
 *
 * @return {string} Label.
 */
function axisLabel( formatter, point, interval ) {
	switch ( interval ) {
		case 'hour':
			return formatter.time( point.start );
		case 'month':
			return formatter.month( point.start );
		case 'year':
			return formatter.year( point.start );
		default:
			return formatter.dayShort( point.start );
	}
}

/**
 * The full label, used in the readout and the table.
 *
 * @param {Object} formatter Formatter.
 * @param {Object} point     Series point.
 * @param {string} interval  Grouping.
 *
 * @return {string} Label.
 */
function fullLabel( formatter, point, interval ) {
	switch ( interval ) {
		case 'hour':
			return formatter.dateTime( point.start );
		case 'week':
			return `${ formatter.date( point.start ) } – ${ formatter.date( point.end ) }`;
		case 'month':
			return formatter.month( point.start );
		case 'year':
			return formatter.year( point.start );
		default:
			return formatter.date( point.start );
	}
}

/**
 * Where the headline sales figure comes from.
 *
 * @param {Object} context View context.
 * @param {Object} report  Report payload.
 *
 * @return {Node|null} Section.
 */
function buildBreakdown( context, report ) {
	const { strings, formatter } = context;
	const lines = report.breakdown || null;

	if ( ! lines ) {
		return null;
	}

	const labels = {
		grossSales: strings.lineGrossSales,
		coupons: strings.lineDiscounts,
		refunds: strings.lineRefunds,
		netRevenue: strings.lineNetSales,
		taxes: strings.lineTax,
		shipping: strings.lineDelivery,
		totalSales: strings.lineTotalTaken,
	};

	// A line that is taken off carries its sign on the amount rather than in
	// front of its name, so the column of figures reads as the sum it is: a
	// column of positive numbers that does not add up is harder to trust than
	// one with minus signs in it.
	const signed = ( row ) => ( row.sign === '-' ? -row.value : row.value );
	const total = ( row ) => row.sign === '=';

	return card( {
		title: strings.howThisIsWorkedOut,
		flush: true,
		body: table( {
			caption: strings.howThisIsWorkedOut,
			compact: true,
			rowClass: ( row ) => ( total( row ) ? 'kzsm-table__row--total' : '' ),
			columns: [
				{
					key: 'key',
					label: strings.columnFigure,
					render: ( row ) => labels[ row.key ] || row.key,
				},
				{
					key: 'value',
					label: strings.columnAmount,
					numeric: true,
					nowrap: true,
					render: ( row ) => formatter.money( signed( row ) ),
				},
			],
			rows: lines,
		} ),
	} );
}

/**
 * Which products sold best.
 *
 * Reloads on its own when the ranking changes: the revenue series above it has
 * not changed, and rebuilding ninety days of it to re-sort eight rows would
 * make the quickest control on the screen the slowest.
 *
 * @param {Object} context View context.
 * @param {Object} report  Report payload.
 *
 * @return {Node} Section.
 */
function buildProducts( context, report ) {
	const { api, strings, signal } = context;
	const region = el( 'div', {} );

	let pending = null;

	const show = ( rows ) => replaceChildren( region, buildProductsTable( context, rows ) );

	const reload = async () => {
		if ( pending ) {
			pending.abort();
		}

		const controller = new AbortController();
		const leave = () => controller.abort();

		pending = controller;
		region.setAttribute( 'aria-busy', 'true' );

		if ( signal ) {
			if ( signal.aborted ) {
				leave();
			} else {
				signal.addEventListener( 'abort', leave, { once: true } );
			}
		}

		try {
			const rows = await api.get( 'reports/products', requestParams(), { signal: controller.signal } );

			show( rows || [] );
		} catch ( error ) {
			if ( ! error || error.name !== 'AbortError' ) {
				replaceChildren( region, failureCard( { context, error, onRetry: () => reload() } ) );
			}
		} finally {
			if ( signal ) {
				signal.removeEventListener( 'abort', leave );
			}

			if ( pending === controller ) {
				pending = null;
				region.removeAttribute( 'aria-busy' );
			}
		}
	};

	const ranking = segmented( {
		label: strings.rankProductsBy,
		size: 'sm',
		value: report.topProductsBy || state.productsBy,
		choices: [
			{ value: 'net_revenue', label: strings.rankBySales },
			{ value: 'items_sold', label: strings.rankByItems },
		],
		onChange: ( value ) => {
			state.productsBy = value;
			reload();
		},
	} );

	show( report.topProducts || [] );

	return card( {
		title: strings.bestSellers,
		actions: ranking,
		flush: true,
		body: region,
	} );
}

/**
 * The ranked product table, or an empty state.
 *
 * @param {Object}       context View context.
 * @param {Array<Object>} rows   Product rows.
 *
 * @return {Node} Card.
 */
function buildProductsTable( context, rows ) {
	const { strings, formatter, bootstrap, router } = context;
	const productsAvailable = ( bootstrap.navigation || [] ).some( ( item ) => item.path === '/products' );

	return rows.length === 0
			? emptyState( {
				iconName: 'products',
				title: strings.noSalesTitle,
				text: strings.noSalesText,
				compact: true,
			} )
			: table( {
				caption: strings.bestSellers,
				cards: true,
				rowOpens: productsAvailable,
				cardIndent: 'calc(40px + var(--kzsm-space-3))',
				columns: [
					{
						key: 'name',
						label: strings.columnProduct,
						wide: true,
						priority: 'primary',
						render: ( row ) =>
							el(
								'div',
								{ class: 'kzsm-media-cell' },
								thumbnail( row.image ? row.image.url : '', row.image ? row.image.alt : '' ),
								el(
									'div',
									{ class: 'kzsm-media-cell__text' },
									productsAvailable && row.canEdit
										? el(
											'a',
											{ class: 'kzsm-table__primary', href: router.href( `/products/${ row.id }` ), dataset: { path: `/products/${ row.id }` } },
											row.name
										)
										: el( 'span', { class: 'kzsm-table__primary' }, row.name ),
									row.sku ? el( 'span', { class: 'kzsm-table__meta kzsm-table__meta--code' }, `${ strings.sku }: ${ row.sku }` ) : null
								)
							),
					},
					{
						key: 'itemsSold',
						label: strings.columnItems,
						numeric: true,
						nowrap: true,
						cardLabel: true,
						render: ( row ) => formatter.number( row.itemsSold ),
					},
					{
						key: 'orders',
						label: strings.columnOrders,
						numeric: true,
						nowrap: true,
						hideBelow: 'sm',
						cardLabel: true,
						render: ( row ) => formatter.number( row.orders ),
					},
					{
						key: 'netRevenue',
						label: strings.columnSales,
						numeric: true,
						nowrap: true,
						priority: 'end',
						render: ( row ) => formatter.money( row.netRevenue ),
					},
				],
				rows,
			} );
}
