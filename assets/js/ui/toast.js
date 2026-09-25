/**
 * Transient feedback.
 *
 * Used for the outcome of an action the person just took, and nothing else.
 * A toast for every event would train people to ignore them.
 */

import { el, icon } from '../core/dom.js';
import { iconButton } from './components.js';

const DURATIONS = {
	success: 4000,
	info: 5000,
	error: 8000,
};

/**
 * How many can be on screen at once. A fourth pushes out the oldest: a stack
 * of confirmations is read as none of them.
 */
const LIMIT = 3;

/**
 * Manages the toast region.
 */
export class Toasts {
	/**
	 * @param {HTMLElement} region  Live region element.
	 * @param {Object}      strings Translated strings.
	 */
	constructor( region, strings ) {
		this.region = region;
		this.strings = strings;
	}

	/**
	 * Show a toast.
	 *
	 * @param {string} message Message text.
	 * @param {string} tone    `success`, `error` or `info`.
	 */
	show( message, tone = 'info' ) {
		if ( ! this.region || ! message ) {
			return;
		}

		const iconName = tone === 'success' ? 'check' : tone === 'error' ? 'error' : 'info';
		const duration = DURATIONS[ tone ] || DURATIONS.info;
		let timer = null;

		const dismiss = () => {
			window.clearTimeout( timer );

			if ( node.parentNode ) {
				node.parentNode.removeChild( node );
			}
		};

		/*
		 * A toast somebody is reading, or has tabbed into to dismiss, stays
		 * until they move away: it never vanishes from under the pointer.
		 */
		const hold = () => window.clearTimeout( timer );
		const release = () => {
			window.clearTimeout( timer );

			if ( ! node.matches( ':hover' ) && ! node.contains( document.activeElement ) ) {
				timer = window.setTimeout( dismiss, duration );
			}
		};

		const node = el(
			'div',
			{ class: `kzsm-toast kzsm-toast--${ tone }` },
			el( 'span', { class: 'kzsm-toast__icon' }, icon( iconName, 'kzsm-icon--sm' ) ),
			el( 'div', { class: 'kzsm-toast__body' }, message ),
			iconButton( {
				iconName: 'close',
				label: this.strings.dismiss,
				className: 'kzsm-toast__close',
				onClick: dismiss,
			} )
		);

		node.addEventListener( 'mouseenter', hold );
		node.addEventListener( 'focusin', hold );
		node.addEventListener( 'mouseleave', release );
		node.addEventListener( 'focusout', () => window.setTimeout( release, 0 ) );

		while ( this.region.children.length >= LIMIT ) {
			this.region.removeChild( this.region.firstElementChild );
		}

		this.region.appendChild( node );

		timer = window.setTimeout( dismiss, duration );
	}

	/**
	 * Show a success toast.
	 *
	 * @param {string} message Message text.
	 */
	success( message ) {
		this.show( message, 'success' );
	}

	/**
	 * Show an error toast.
	 *
	 * @param {string} message Message text.
	 */
	error( message ) {
		this.show( message, 'error' );
	}

	/**
	 * Show an informational toast.
	 *
	 * @param {string} message Message text.
	 */
	info( message ) {
		this.show( message, 'info' );
	}
}
