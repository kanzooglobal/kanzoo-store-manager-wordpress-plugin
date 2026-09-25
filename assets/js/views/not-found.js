/**
 * Not-found view.
 *
 * Reached when someone opens a portal address that no available section owns,
 * including a section an administrator has switched off.
 */

import { el } from '../core/dom.js';
import { button, emptyState } from '../ui/components.js';

export default {
	/**
	 * Page title.
	 *
	 * @param {Object} strings Translated strings.
	 *
	 * @return {string} Title.
	 */
	title( strings ) {
		return strings.notFoundTitle;
	},

	/**
	 * Build the page.
	 *
	 * @param {Object} context View context.
	 *
	 * @return {Node} Page content.
	 */
	render( context ) {
		const { strings, router } = context;

		return el(
			'div',
			{ class: 'kzsm-page' },
			emptyState( {
				iconName: 'search',
				title: strings.notFoundHeading,
				level: 'h1',
				text: strings.notFoundText,
				action: button( {
					label: strings.backToDashboard,
					variant: 'primary',
					href: router.href( '/' ),
					path: '/',
				} ),
			} )
		);
	},
};
