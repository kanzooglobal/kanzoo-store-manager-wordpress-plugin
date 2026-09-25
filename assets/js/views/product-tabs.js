/**
 * The tabs that join a product's screens: its details, its option sets and,
 * for a product with variations, the variations themselves.
 *
 * Three screens that edit one product are found from each other in one place,
 * under the product's name, rather than from buttons scattered across each.
 * They are links, not a tab widget: each is a screen of its own, with its own
 * address and its own Save.
 */

import { el } from '../core/dom.js';

/**
 * Tabs for a product that exists.
 *
 * @param {Object} context View context.
 * @param {Object} product Product record (`id`, `type`, `variationCount`).
 * @param {string} current `details`, `options` or `variations`.
 *
 * @return {HTMLElement} Navigation.
 */
export function productTabs( context, product, current ) {
	const { router, strings, formatter } = context;
	const base = `/products/${ product.id }`;
	const tabs = [
		{ key: 'details', label: strings.productDetailsTab, path: base },
		{ key: 'options', label: strings.sectionOptions, path: `${ base }/options` },
	];

	if ( product.type === 'variable' ) {
		tabs.push( {
			key: 'variations',
			label: strings.variationsTitle,
			path: `${ base }/variations`,
			count: product.variationCount,
		} );
	}

	return el(
		'nav',
		{ class: 'kzsm-tabs', 'aria-label': strings.productSectionsLabel },
		el(
			'ul',
			{ class: 'kzsm-tabs__list' },
			tabs.map( ( tab ) =>
				el(
					'li',
					{},
					el(
						'a',
						{
							class: `kzsm-tabs__link${ tab.key === current ? ' is-current' : '' }`,
							href: router.href( tab.path ),
							dataset: { path: tab.path },
							...( tab.key === current ? { 'aria-current': 'page' } : {} ),
						},
						tab.label,
						tab.count !== undefined && tab.count !== null
							? el( 'span', { class: 'kzsm-tabs__count' }, formatter.number( tab.count ) )
							: null
					)
				)
			)
		)
	);
}
