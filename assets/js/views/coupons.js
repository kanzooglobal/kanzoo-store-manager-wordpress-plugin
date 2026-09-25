/**
 * The coupons list.
 *
 * A coupon is a code a customer types at checkout, so the list is built around
 * finding one: the code first, then whether it still works. "Still works" is
 * two separate things — a coupon can be past its date, or used as many times as
 * it may be — and the list says which, because "this code is not working" is the
 * question this screen exists to answer.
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
	menuButton,
	pageHeader,
	pagination,
	searchInput,
	select,
	setFilterCount,
	skeleton,
	table,
	toolbar,
} from '../ui/components.js';
import { confirmDialog } from '../ui/modal.js';

const state = {
	page: 1,
	perPage: 20,
	search: '',
	filter: 'all',
	orderby: 'date',
	order: 'desc',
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
		return strings.couponsTitle;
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
		let bar = buildToolbar( context, ( next ) => refresh( next ) );
		const page = el(
			'div',
			{ class: 'kzsm-page' },
			pageHeader( {
				title: strings.couponsTitle,
				subtitle: strings.couponsSubtitle,
				actions: context.bootstrap.capabilities[ 'coupons.create' ]
					? button( {
						label: strings.addCoupon,
						variant: 'primary',
						iconName: 'plus',
						href: context.router.href( '/coupons/new' ),
						path: '/coupons/new',
					} )
					: null,
			} ),
			bar,
			region
		);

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
				const rebuilt = buildToolbar( context, ( next ) => refresh( next ) );

				page.replaceChild( rebuilt, bar );
				bar = rebuilt;
			} else {
				setFilterCount( bar, state.filter !== 'all' ? 1 : 0, strings );
			}

			region.setAttribute( 'aria-busy', 'true' );

			if ( region.childNodes.length === 0 ) {
				replaceChildren( region, skeleton( { rows: 8 } ) );
			}

			try {
				const { data, meta } = await api.request( 'coupons', {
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

				state.page = paging.page;

				replaceChildren(
					region,
					buildResults( context, data, refresh ),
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
 * The search box and the state filter.
 *
 * @param {Object}   context View context.
 * @param {Function} refresh Reloads the results.
 *
 * @return {Node} Toolbar.
 */
function buildToolbar( context, refresh ) {
	const { strings } = context;

	return toolbar( {
		strings,
		active: state.filter !== 'all' ? 1 : 0,
		search: searchInput( {
			id: 'kzsm-coupon-search',
			label: strings.searchCoupons,
			placeholder: strings.searchCouponsPlaceholder,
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
				hiddenLabel( strings.filterCoupons, 'kzsm-coupon-filter' ),
				select( {
					id: 'kzsm-coupon-filter',
					value: state.filter,
					choices: [
						{ value: 'all', label: strings.allCoupons },
						{ value: 'active', label: strings.stillRunning },
						{ value: 'expired', label: strings.pastItsDate },
					],
					onChange: ( value ) => {
						state.filter = value;
						state.page = 1;
						refresh();
					},
				} )
			),
			el(
				'div',
				{},
				hiddenLabel( strings.sortBy, 'kzsm-coupon-sort' ),
				select( {
					id: 'kzsm-coupon-sort',
					value: `${ state.orderby }:${ state.order }`,
					choices: [
						{ value: 'date:desc', label: strings.sortByNewest },
						{ value: 'code:asc', label: strings.sortByCode },
						{ value: 'expires:asc', label: strings.sortByExpiringSoonest },
						{ value: 'usage:desc', label: strings.sortByMostUsed },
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
 * The results table, or an empty state.
 *
 * @param {Object}   context View context.
 * @param {Array}    rows    Coupon rows.
 * @param {Function} refresh Reloads the results.
 *
 * @return {Node} Results.
 */
function buildResults( context, rows, refresh ) {
	const { strings, formatter, router, api, toasts, bootstrap } = context;

	if ( rows.length === 0 ) {
		const filtered = state.search !== '' || state.filter !== 'all';

		return card( {
			body: emptyState( {
				iconName: filtered ? 'search' : 'coupons',
				title: filtered ? strings.noCouponsMatchTitle : strings.noCouponsTitle,
				text: filtered ? strings.noCouponsMatchText : strings.noCouponsText,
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
					: bootstrap.capabilities[ 'coupons.create' ]
						? button( {
							label: strings.addFirstCoupon,
							variant: 'primary',
							iconName: 'plus',
							href: router.href( '/coupons/new' ),
							path: '/coupons/new',
						} )
						: null,
			} ),
		} );
	}

	/**
	 * Move a coupon to the trash, after asking.
	 *
	 * @param {Object} row Coupon row.
	 */
	const trash = async ( row ) => {
		const confirmed = await confirmDialog( {
			title: sprintf( strings.removeCoupon, row.code ),
			text: row.usageCount > 0 ? strings.removeUsedCouponText : strings.removeCouponText,
			confirmLabel: strings.remove,
			cancelLabel: strings.cancel,
			destructive: true,
		} );

		if ( ! confirmed ) {
			return;
		}

		try {
			await api.request( `coupons/${ row.id }`, { method: 'DELETE' } );
			toasts.success( strings.couponRemoved );
			await refresh();
		} catch ( error ) {
			toasts.error( error.message || strings.genericError );
		}
	};

	return card( {
		flush: true,
		body: table( {
			caption: strings.couponsTitle,
			cards: true,
			rowOpens: true,
			columns: [
				{
					key: 'code',
					label: strings.couponCode,
					wide: true,
					priority: 'primary',
					render: ( row ) =>
						el(
							'div',
							{},
							el(
								'a',
								{
									class: 'kzsm-table__primary kzsm-code',
									href: router.href( `/coupons/${ row.id }` ),
									dataset: { path: `/coupons/${ row.id }` },
								},
								row.code
							),
							el( 'span', { class: 'kzsm-table__meta' }, row.typeLabel )
						),
				},
				{
					key: 'amount',
					label: strings.discount,
					numeric: true,
					nowrap: true,
					priority: 'end',
					render: ( row ) =>
						'percent' === row.discountType ? `${ row.amount }%` : formatter.money( Number( row.amount ) ),
				},
				{
					key: 'usageCount',
					label: strings.timesUsed,
					numeric: true,
					nowrap: true,
					hideBelow: 'md',
					cardLabel: true,
					className: 'kzsm-table__muted',
					render: ( row ) => ( row.usageLimit > 0 ? `${ row.usageCount } / ${ row.usageLimit }` : String( row.usageCount ) ),
				},
				{
					key: 'expiresOn',
					label: strings.expires,
					nowrap: true,
					hideBelow: 'lg',
					hideInCards: true,
					className: 'kzsm-table__muted',
					render: ( row ) => ( row.expiresOn ? formatter.date( row.expiresOn ) : strings.noExpiry ),
				},
				{
					key: 'state',
					label: strings.columnStatus,
					nowrap: true,
					render: ( row ) => {
						/*
						 * Two different reasons a code stops working, said apart.
						 * Neither is an alarm: a coupon running out is how a
						 * promotion ends.
						 */
						if ( row.isExpired ) {
							return badge( strings.pastItsDate, '', true );
						}

						if ( row.isUsedUp ) {
							return badge( strings.usedUp, '', true );
						}

						return badge( strings.stillRunning, 'success', false, { quiet: true } );
					},
				},
				{
					key: 'actions',
					label: el( 'span', { class: 'kzsm-sr-only' }, strings.columnActions ),
					nowrap: true,
					priority: 'actions',
					className: 'kzsm-table__actions',
					render: ( row ) => {
						const items = [
							{
								label: strings.edit,
								iconName: 'edit',
								href: router.href( `/coupons/${ row.id }` ),
								path: `/coupons/${ row.id }`,
							},
						];

						if ( row.capabilities.canDelete ) {
							items.push( {
								label: strings.moveToTrash,
								iconName: 'trash',
								danger: true,
								onSelect: () => trash( row ),
							} );
						}

						return menuButton( { label: sprintf( strings.actionsForCoupon, row.code ), items } );
					},
				},
			],
			rows,
		} ),
	} );
}
