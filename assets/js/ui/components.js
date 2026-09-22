/**
 * Reusable interface primitives.
 *
 * Every screen composes these. Keeping buttons, cards, tables, badges, empty
 * states and skeletons in one place is what stops the portal drifting into a
 * different visual language on every page.
 */

import { el, icon, replaceChildren } from '../core/dom.js';

/**
 * A button.
 *
 * @param {Object} options `label`, `variant`, `size`, `iconName`, `onClick`,
 *                         `href`, `disabled`, `type`, `block`.
 *
 * @return {HTMLElement} Button or link styled as a button.
 */
export function button( options = {} ) {
	const {
		label,
		variant = 'secondary',
		size = '',
		iconName = '',
		onClick,
		href,
		path,
		disabled = false,
		type = 'button',
		block = false,
	} = options;

	const className = [
		'kzsm-button',
		`kzsm-button--${ variant }`,
		size ? `kzsm-button--${ size }` : '',
		block ? 'kzsm-button--block' : '',
	]
		.filter( Boolean )
		.join( ' ' );

	const children = [ iconName ? icon( iconName, 'kzsm-icon--sm' ) : null, label ? el( 'span', {}, label ) : null ];

	if ( href ) {
		return el(
			'a',
			{
				class: className,
				href,
				...( path !== undefined ? { dataset: { path } } : {} ),
				...( disabled ? { 'aria-disabled': 'true' } : {} ),
			},
			children
		);
	}

	return el( 'button', { class: className, type, disabled, onClick }, children );
}

/**
 * Put a button into, or out of, its saving state.
 *
 * @param {HTMLElement} node  Button element.
 * @param {boolean}     busy  Whether the button is working.
 */
export function setBusy( node, busy ) {
	if ( ! node ) {
		return;
	}

	node.classList.toggle( 'is-busy', busy );
	node.disabled = busy;
	node.setAttribute( 'aria-busy', busy ? 'true' : 'false' );
}

/**
 * An icon-only button. Always carries an accessible name.
 *
 * @param {Object} options `iconName`, `label`, `onClick`, `className`.
 *
 * @return {HTMLElement} Button.
 */
export function iconButton( options = {} ) {
	const { iconName, label, onClick, className = '' } = options;

	return el(
		'button',
		{
			class: `kzsm-icon-button${ className ? ' ' + className : '' }`,
			type: 'button',
			'aria-label': label,
			onClick,
		},
		icon( iconName )
	);
}

/**
 * A surface card, optionally with a header and footer.
 *
 * @param {Object} options `title`, `actions`, `body`, `footer`, `flush`.
 *
 * @return {HTMLElement} Card.
 */
export function card( options = {} ) {
	const { title, actions, body, footer, flush = false } = options;
	const children = [];

	if ( title || actions ) {
		children.push(
			el(
				'div',
				{ class: 'kzsm-card__header' },
				title ? el( 'h3', { class: 'kzsm-card__title' }, title ) : el( 'span' ),
				actions ? el( 'div', { class: 'kzsm-row' }, actions ) : null
			)
		);
	}

	children.push( el( 'div', { class: `kzsm-card__body${ flush ? ' kzsm-card__body--flush' : '' }` }, body ) );

	if ( footer ) {
		children.push( el( 'div', { class: 'kzsm-card__footer' }, footer ) );
	}

	return el( 'section', { class: 'kzsm-card' }, children );
}

/**
 * A headline figure.
 *
 * @param {Object} options `label`, `value`, `hint`, `iconName`, `tone`.
 *
 * @return {HTMLElement} Stat card.
 */
export function stat( options = {} ) {
	const { label, value, hint, iconName, tone = '' } = options;

	return el(
		'div',
		{ class: `kzsm-stat${ tone ? ` kzsm-stat--${ tone }` : '' }` },
		el( 'div', { class: 'kzsm-stat__label' }, iconName ? icon( iconName, 'kzsm-icon--sm' ) : null, label ),
		el( 'div', { class: 'kzsm-stat__value' }, value ),
		hint ? el( 'div', { class: 'kzsm-stat__hint' }, hint ) : null
	);
}

/**
 * A status pill.
 *
 * @param {string} label Text.
 * @param {string} tone  One of `success`, `warning`, `danger`, `info`, or ''.
 * @param {boolean} dot  Whether to show a leading dot.
 *
 * @return {HTMLElement} Badge.
 */
export function badge( label, tone = '', dot = false ) {
	return el(
		'span',
		{ class: `kzsm-badge${ tone ? ` kzsm-badge--${ tone }` : '' }` },
		dot ? el( 'span', { class: 'kzsm-badge__dot' } ) : null,
		label
	);
}

/**
 * The class list for a table cell, from its column definition.
 *
 * @param {Object} column Column definition.
 *
 * @return {string} Class attribute value.
 */
function columnClass( column ) {
	return [ column.numeric ? 'kzsm-table__numeric' : '', column.nowrap ? 'kzsm-table__nowrap' : '' ]
		.filter( Boolean )
		.join( ' ' );
}

/**
 * A data table.
 *
 * A column may set `numeric` to align right, and `nowrap` to keep short values
 * such as dates and totals on one line. Without `nowrap` a narrow screen wraps
 * "21 Sept 2026" onto three lines instead of letting the table scroll.
 *
 * @param {Object} options `columns` ([{key, label, numeric, nowrap, render}]),
 *                         `rows`, `caption`.
 *
 * @return {HTMLElement} Scrollable table.
 */
export function table( options = {} ) {
	const { columns = [], rows = [], caption } = options;

	const head = el(
		'thead',
		{},
		el(
			'tr',
			{},
			columns.map( ( column ) =>
				el( 'th', { scope: 'col', class: columnClass( column ) }, column.label )
			)
		)
	);

	const body = el(
		'tbody',
		{},
		rows.map( ( row ) =>
			el(
				'tr',
				{},
				columns.map( ( column ) =>
					el(
						'td',
						{ class: columnClass( column ) },
						column.render ? column.render( row ) : row[ column.key ]
					)
				)
			)
		)
	);

	return el(
		'div',
		{ class: 'kzsm-table-wrap' },
		el( 'table', { class: 'kzsm-table' }, caption ? el( 'caption', { class: 'kzsm-sr-only' }, caption ) : null, head, body )
	);
}

/**
 * A small product or order thumbnail, falling back to an icon.
 *
 * @param {string} src Image URL.
 * @param {string} alt Alternative text.
 *
 * @return {HTMLElement} Thumbnail.
 */
export function thumbnail( src, alt = '' ) {
	if ( src ) {
		return el( 'img', { class: 'kzsm-thumb', src, alt, loading: 'lazy', width: 40, height: 40 } );
	}

	return el( 'span', { class: 'kzsm-thumb', 'aria-hidden': 'true' }, icon( 'image', 'kzsm-icon--sm' ) );
}

/**
 * An empty state.
 *
 * Copy should say what the person can do next, in their words, never
 * "No results found".
 *
 * @param {Object} options `iconName`, `title`, `text`, `action`.
 *
 * @return {HTMLElement} Empty state.
 */
export function emptyState( options = {} ) {
	const { iconName = 'inbox', title, text, action } = options;

	return el(
		'div',
		{ class: 'kzsm-empty' },
		el( 'div', { class: 'kzsm-empty__icon' }, icon( iconName, 'kzsm-icon--lg' ) ),
		title ? el( 'p', { class: 'kzsm-empty__title' }, title ) : null,
		text ? el( 'p', { class: 'kzsm-empty__text' }, text ) : null,
		action || null
	);
}

/**
 * An inline message.
 *
 * @param {Object} options `tone`, `title`, `text`.
 *
 * @return {HTMLElement} Alert.
 */
export function alert( options = {} ) {
	const { tone = 'info', title, text } = options;
	const iconName = tone === 'danger' ? 'error' : tone === 'warning' ? 'alert' : tone === 'success' ? 'check' : 'info';

	return el(
		'div',
		{ class: `kzsm-alert kzsm-alert--${ tone }`, role: tone === 'danger' ? 'alert' : 'status' },
		icon( iconName, 'kzsm-icon--sm' ),
		el(
			'div',
			{ class: 'kzsm-alert__body' },
			title ? el( 'p', { class: 'kzsm-alert__title' }, title ) : null,
			text ? el( 'p', {}, text ) : null
		)
	);
}

/**
 * A labelled form field with help text and error slot.
 *
 * @param {Object} options `id`, `label`, `control`, `help`, `error`, `optional`,
 *                         `optionalLabel`.
 *
 * @return {HTMLElement} Field.
 */
export function field( options = {} ) {
	const { id, label, control, help, error, optional = false, optionalLabel = '' } = options;
	const helpId = help ? `${ id }-help` : null;
	const errorId = `${ id }-error`;

	if ( control ) {
		const describedBy = [ helpId, error ? errorId : null ].filter( Boolean ).join( ' ' );

		if ( describedBy ) {
			control.setAttribute( 'aria-describedby', describedBy );
		}

		if ( error ) {
			control.setAttribute( 'aria-invalid', 'true' );
		}
	}

	return el(
		'div',
		{ class: 'kzsm-field' },
		el(
			'label',
			{ class: 'kzsm-label', for: id },
			label,
			optional && optionalLabel ? el( 'span', { class: 'kzsm-label__optional' }, optionalLabel ) : null
		),
		control,
		help ? el( 'p', { class: 'kzsm-help', id: helpId }, help ) : null,
		el(
			'p',
			{ class: 'kzsm-error', id: errorId, hidden: ! error },
			error ? [ icon( 'error', 'kzsm-icon--sm' ), error ] : null
		)
	);
}

/**
 * Show or clear a field's error message.
 *
 * @param {HTMLElement} fieldNode Field wrapper from `field()`.
 * @param {string}      message   Error text, or '' to clear.
 */
export function setFieldError( fieldNode, message ) {
	if ( ! fieldNode ) {
		return;
	}

	const errorNode = fieldNode.querySelector( '.kzsm-error' );
	const control = fieldNode.querySelector( 'input, textarea, select' );

	if ( errorNode ) {
		if ( message ) {
			replaceChildren( errorNode, icon( 'error', 'kzsm-icon--sm' ), message );
			errorNode.hidden = false;
		} else {
			errorNode.textContent = '';
			errorNode.hidden = true;
		}
	}

	if ( control ) {
		if ( message ) {
			control.setAttribute( 'aria-invalid', 'true' );
		} else {
			control.removeAttribute( 'aria-invalid' );
		}
	}
}

/**
 * A text-like input.
 *
 * @param {Object} options Standard input attributes.
 *
 * @return {HTMLElement} Input.
 */
export function input( options = {} ) {
	return el( 'input', { class: 'kzsm-input', type: 'text', ...options } );
}

/**
 * A page heading block.
 *
 * @param {Object} options `title`, `subtitle`.
 *
 * @return {HTMLElement} Page header.
 */
export function pageHeader( options = {} ) {
	const { title, subtitle } = options;

	return el(
		'header',
		{ class: 'kzsm-page__header' },
		el( 'h2', { class: 'kzsm-page__title' }, title ),
		subtitle ? el( 'p', { class: 'kzsm-page__subtitle' }, subtitle ) : null
	);
}

/**
 * A section wrapper with a heading and optional action.
 *
 * @param {Object} options `title`, `action`, `body`.
 *
 * @return {HTMLElement} Section.
 */
export function section( options = {} ) {
	const { title, action, body } = options;

	return el(
		'section',
		{ class: 'kzsm-section' },
		el(
			'div',
			{ class: 'kzsm-section__header' },
			el( 'h2', { class: 'kzsm-section__title' }, title ),
			action || null
		),
		body
	);
}

/**
 * A loading placeholder shaped like the content it replaces.
 *
 * @param {Object} options `cards`, `rows`.
 *
 * @return {HTMLElement} Skeleton.
 */
export function skeleton( options = {} ) {
	const { cards = 0, rows = 0 } = options;
	const children = [];

	if ( cards > 0 ) {
		children.push(
			el(
				'div',
				{ class: 'kzsm-skeleton-grid' },
				Array.from( { length: cards }, () => el( 'div', { class: 'kzsm-skeleton kzsm-skeleton--card' } ) )
			)
		);
	}

	if ( rows > 0 ) {
		children.push(
			el(
				'div',
				{ class: 'kzsm-stack', style: { marginTop: '24px' } },
				Array.from( { length: rows }, () => el( 'div', { class: 'kzsm-skeleton kzsm-skeleton--row' } ) )
			)
		);
	}

	return el( 'div', { 'aria-hidden': 'true' }, children );
}
