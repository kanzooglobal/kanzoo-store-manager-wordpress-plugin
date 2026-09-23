/**
 * Reusable interface primitives.
 *
 * Every screen composes these. Keeping buttons, cards, tables, badges, empty
 * states and skeletons in one place is what stops the portal drifting into a
 * different visual language on every page.
 */

import { el, icon, replaceChildren } from '../core/dom.js';
import { sprintf } from '../core/format.js';

/**
 * A button.
 *
 * `ariaLabel` replaces the visible label for assistive technology, for the
 * short labels a table repeats down a column: five buttons all called "Open"
 * are announced out of their row and are then all the same button.
 *
 * @param {Object} options `label`, `ariaLabel`, `variant`, `size`, `iconName`,
 *                         `onClick`, `href`, `disabled`, `type`, `block`.
 *
 * @return {HTMLElement} Button or link styled as a button.
 */
export function button( options = {} ) {
	const {
		label,
		ariaLabel = '',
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
				...( ariaLabel ? { 'aria-label': ariaLabel } : {} ),
				...( path !== undefined ? { dataset: { path } } : {} ),
				...( disabled ? { 'aria-disabled': 'true' } : {} ),
			},
			children
		);
	}

	return el(
		'button',
		{ class: className, type, disabled, onClick, ...( ariaLabel ? { 'aria-label': ariaLabel } : {} ) },
		children
	);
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
 * @param {Object} options `iconName`, `label`, `onClick`, `className`, `disabled`.
 *
 * @return {HTMLElement} Button.
 */
export function iconButton( options = {} ) {
	const { iconName, label, onClick, className = '', disabled = false } = options;

	return el(
		'button',
		{
			class: `kzsm-icon-button${ className ? ' ' + className : '' }`,
			type: 'button',
			'aria-label': label,
			disabled,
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
 * The comparison line under a headline figure.
 *
 * Shared by the dashboard and the reports screen so the same comparison is
 * worded and coloured the same way wherever it appears. A comparison against a
 * period that took nothing has no percentage, and none is invented: the line
 * says so in words instead.
 *
 * @param {Object} options `change` (percentage or null), `previous` (the figure
 *                         for the period before), `format`, `strings`,
 *                         `formatter`.
 *
 * @return {HTMLElement} Comparison line.
 */
export function statChange( options = {} ) {
	const { change, previous, format = ( value ) => String( value ), strings = {}, formatter } = options;

	if ( change === null || change === undefined ) {
		const nothingBefore = previous === null || previous === undefined || Number( previous ) === 0;

		return el(
			'div',
			{ class: 'kzsm-stat__change' },
			nothingBefore ? strings.previousWasNothing : sprintf( strings.comparedWith, format( previous ) )
		);
	}

	const direction = change > 0 ? 'up' : change < 0 ? 'down' : '';

	return el(
		'div',
		{ class: `kzsm-stat__change${ direction ? ` kzsm-stat__change--${ direction }` : '' }` },
		el( 'span', { class: 'kzsm-stat__delta' }, formatter ? formatter.percent( change ) : `${ change }%` ),
		el( 'span', {}, sprintf( strings.comparedWith, format( previous ) ) )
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
	return [
		column.numeric ? 'kzsm-table__numeric' : '',
		column.nowrap ? 'kzsm-table__nowrap' : '',
		column.hideBelow ? `kzsm-col-hide-${ column.hideBelow }` : '',
		column.wide ? 'kzsm-col-wide' : '',
	]
		.filter( Boolean )
		.join( ' ' );
}

/**
 * Controls that answer a click themselves, and must never be treated as a
 * click on the row around them.
 */
const SELF_HANDLED = 'a, button, input, select, textarea, label, summary, [role="button"], [role="menuitem"], [role="checkbox"]';

/**
 * Open the record a row stands for, when the click was meant for the row.
 *
 * The row does not know any paths of its own: it finds the link the row
 * already carries and clicks that, so navigation keeps going through the one
 * route it always did, unsaved-changes guard and all.
 *
 * @param {MouseEvent}  event Click event.
 * @param {HTMLElement} tr    The row.
 */
function openRow( event, tr ) {
	if ( event.defaultPrevented || event.button !== 0 ) {
		return;
	}

	// A held modifier means open in a new tab or window. Leave it to the link.
	if ( event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) {
		return;
	}

	if ( event.target.closest && event.target.closest( SELF_HANDLED ) ) {
		return;
	}

	/*
	 * Somebody dragging across a customer's name to copy it is not asking to
	 * leave the page they are copying from.
	 */
	const selection = window.getSelection ? window.getSelection() : null;

	if ( selection && ! selection.isCollapsed && selection.anchorNode && tr.contains( selection.anchorNode ) ) {
		return;
	}

	const link = tr.querySelector( 'a[data-path]' );

	if ( link ) {
		link.click();
	}
}

/**
 * A data table.
 *
 * A column may set `numeric` to align right, `nowrap` to keep short values such
 * as dates and totals on one line, and `hideBelow` to drop out of the way on a
 * narrow screen. Without `nowrap` a narrow screen wraps "21 Sept 2026" onto
 * three lines instead of letting the table scroll; without `hideBelow` a wide
 * table pushes the columns that matter most off the side of a phone.
 *
 * With `rowOpens`, clicking anywhere in a row opens whatever that row's first
 * link opens — which is what everybody tries first, and what a list of orders
 * or products offered nowhere until a store manager said they could not open
 * an order at all. Rows without such a link are left alone, so a product
 * somebody may not edit stays unclickable without the caller checking. The
 * link itself remains the real target: it is what a keyboard reaches, what a
 * screen reader announces, and what a middle click opens in a new tab.
 *
 * @param {Object} options `columns` ([{key, label, numeric, nowrap, hideBelow,
 *                         render}]), `rows`, `caption`, `rowOpens`.
 *
 * @return {HTMLElement} Scrollable table.
 */
export function table( options = {} ) {
	const { columns = [], rows = [], caption, rowOpens = false } = options;

	const head = el(
		'thead',
		{},
		el(
			'tr',
			{},
			columns.map( ( column ) =>
				el(
					'th',
					{
						scope: 'col',
						class: columnClass( column ),
						/*
						 * Named rather than counted. A column added to the left
						 * of a table silently changes what every position after
						 * it refers to, and anything that addressed a cell by
						 * its position was then quietly reading the wrong one.
						 */
						dataset: { column: column.key },
						/*
						 * aria-sort is only meaningful on a header cell, so it
						 * goes here rather than on the sort button inside it;
						 * on a button assistive technology ignores it and the
						 * sorted column is announced as nothing at all.
						 */
						...( column.sort ? { 'aria-sort': column.sort } : {} ),
					},
					column.label
				)
			)
		)
	);

	const body = el(
		'tbody',
		{},
		rows.map( ( row ) => {
			const tr = el(
				'tr',
				{},
				columns.map( ( column ) =>
					el(
						'td',
						{ class: columnClass( column ), dataset: { column: column.key } },
						column.render ? column.render( row ) : row[ column.key ]
					)
				)
			);

			if ( rowOpens && tr.querySelector( 'a[data-path]' ) ) {
				tr.classList.add( 'kzsm-table__row--opens' );
				tr.addEventListener( 'click', ( event ) => openRow( event, tr ) );
			}

			return tr;
		} )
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
	const { tone = 'info', title, text, list = [] } = options;
	const iconName = tone === 'danger' ? 'error' : tone === 'warning' ? 'alert' : tone === 'success' ? 'check' : 'info';

	return el(
		'div',
		{ class: `kzsm-alert kzsm-alert--${ tone }`, role: tone === 'danger' ? 'alert' : 'status' },
		icon( iconName, 'kzsm-icon--sm' ),
		el(
			'div',
			{ class: 'kzsm-alert__body' },
			title ? el( 'p', { class: 'kzsm-alert__title' }, title ) : null,
			text ? el( 'p', {}, text ) : null,
			// Naming what failed is the difference between "something went
			// wrong" and knowing which items still need doing.
			list.length > 0
				? el( 'ul', { class: 'kzsm-alert__list' }, list.map( ( line ) => el( 'li', {}, line ) ) )
				: null
		)
	);
}

/**
 * The card a screen shows when it could not load.
 *
 * Shared rather than written out per screen, because the right action is not
 * always "try again". A request refused because the session has expired will be
 * refused again, and again: offering Try again there is a button that cannot
 * work, on the one screen where the person most needs to be told what will.
 *
 * @param {Object} options `context` (view context), `error`, `onRetry`.
 *
 * @return {HTMLElement} Failure card.
 */
export function failureCard( options = {} ) {
	const { context, error, onRetry } = options;
	const { strings, bootstrap } = context;

	// 401, and the nonce rejection that means the same thing.
	const expired = !! error && ( error.status === 401 || error.code === 'rest_cookie_invalid_nonce' );

	const primary = expired
		? button( { label: strings.signInAgain, variant: 'primary', onClick: () => window.location.reload() } )
		: button( { label: strings.tryAgain, variant: 'primary', iconName: 'refresh', onClick: onRetry } );

	const support = bootstrap && bootstrap.branding && bootstrap.branding.support;

	return card( {
		body: emptyState( {
			iconName: 'alert',
			title: expired ? strings.somethingWentWrong : strings.couldNotLoad,
			text: expired ? strings.sessionExpired : ( error && error.message ) || strings.genericError,
			action: support
				? el(
					'div',
					{ class: 'kzsm-row' },
					primary,
					button( { label: support.label, variant: 'secondary', iconName: 'help', href: support.url } )
				)
				: primary,
		} ),
	} );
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
	const labelId = `${ id }-label`;

	if ( control ) {
		const describedBy = [ helpId, error ? errorId : null ].filter( Boolean ).join( ' ' );

		if ( describedBy ) {
			control.setAttribute( 'aria-describedby', describedBy );
		}

		if ( error ) {
			control.setAttribute( 'aria-invalid', 'true' );
		}

		/*
		 * A label's `for` only names a real form control. The description
		 * editor is a contenteditable element with a textbox role, so `for`
		 * silently names nothing at all and a screen reader announces the
		 * field as "edit text" with no idea which field it is. Pointing at the
		 * label is what names it.
		 */
		if ( ! [ 'INPUT', 'SELECT', 'TEXTAREA' ].includes( control.tagName ) && ! control.querySelector( 'input, select, textarea' ) ) {
			const named = control.matches( '[role]' ) ? control : control.querySelector( '[role="textbox"]' );

			if ( named ) {
				named.setAttribute( 'aria-labelledby', labelId );
			}
		}
	}

	return el(
		'div',
		{ class: 'kzsm-field' },
		el(
			'label',
			{ class: 'kzsm-label', id: labelId, for: id },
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

	/*
	 * A grouped field such as the category checkboxes carries the invalid
	 * state on the group, not on whichever box happens to come first. The
	 * group precedes its inputs in the document, so it wins the match.
	 */
	const control = fieldNode.querySelector( '[role="group"], input, textarea, select' );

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

		/*
		 * A field drawn without an error was never described by its error
		 * node, so an error that arrives later has to be linked here, or a
		 * screen reader announces the field as invalid without saying why.
		 */
		if ( errorNode && errorNode.id ) {
			const ids = ( control.getAttribute( 'aria-describedby' ) || '' )
				.split( /\s+/ )
				.filter( ( id ) => id && id !== errorNode.id );

			if ( message ) {
				ids.push( errorNode.id );
			}

			if ( ids.length > 0 ) {
				control.setAttribute( 'aria-describedby', ids.join( ' ' ) );
			} else {
				control.removeAttribute( 'aria-describedby' );
			}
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

/**
 * A visually hidden label, for controls whose purpose is clear visually but
 * not to a screen reader.
 *
 * @param {string} text  Label text.
 * @param {string} forId Control id.
 *
 * @return {HTMLElement} Label.
 */
export function hiddenLabel( text, forId ) {
	return el( 'label', { class: 'kzsm-sr-only', for: forId }, text );
}

/**
 * A textarea.
 *
 * @param {Object} options Standard textarea attributes, plus `value`.
 *
 * @return {HTMLElement} Textarea.
 */
export function textarea( options = {} ) {
	const { value = '', ...rest } = options;
	const node = el( 'textarea', { class: 'kzsm-textarea', ...rest } );

	node.value = value;

	return node;
}

/**
 * A select.
 *
 * @param {Object} options `id`, `value`, `choices` ([{value, label}]), `onChange`,
 *                         plus standard attributes.
 *
 * @return {HTMLElement} Select.
 */
export function select( options = {} ) {
	const { choices = [], value = '', onChange, ...rest } = options;

	const node = el(
		'select',
		{ class: 'kzsm-select', ...rest },
		choices.map( ( choice ) =>
			el( 'option', { value: choice.value, selected: String( choice.value ) === String( value ) }, choice.label )
		)
	);

	node.value = String( value );

	if ( onChange ) {
		node.addEventListener( 'change', () => onChange( node.value ) );
	}

	return node;
}

/**
 * A checkbox with a label and optional description.
 *
 * @param {Object} options `id`, `label`, `description`, `checked`, `onChange`,
 *                         plus standard attributes.
 *
 * @return {HTMLElement} Labelled checkbox.
 */
export function checkbox( options = {} ) {
	const { id, label, description, checked = false, onChange, ...rest } = options;
	const control = el( 'input', { type: 'checkbox', id, checked, ...rest } );

	if ( onChange ) {
		control.addEventListener( 'change', () => onChange( control.checked ) );
	}

	return el(
		'label',
		{ class: 'kzsm-checkbox', for: id },
		control,
		el(
			'span',
			{ class: 'kzsm-checkbox__text' },
			label,
			description ? el( 'span', { class: 'kzsm-checkbox__description' }, description ) : null
		)
	);
}

/**
 * A switch.
 *
 * Rendered as a checkbox so it is a real form control with real keyboard
 * behaviour; the track is decoration.
 *
 * @param {Object} options `id`, `label`, `description`, `checked`, `onChange`.
 *
 * @return {HTMLElement} Labelled toggle.
 */
export function toggle( options = {} ) {
	const { id, label, description, checked = false, onChange, ...rest } = options;
	const control = el( 'input', { type: 'checkbox', id, checked, role: 'switch', ...rest } );

	if ( onChange ) {
		control.addEventListener( 'change', () => onChange( control.checked ) );
	}

	return el(
		'label',
		{ class: 'kzsm-toggle', for: id },
		control,
		el( 'span', { class: 'kzsm-toggle__track', 'aria-hidden': 'true' } ),
		el(
			'span',
			{ class: 'kzsm-checkbox__text' },
			label,
			description ? el( 'span', { class: 'kzsm-checkbox__description' }, description ) : null
		)
	);
}

/**
 * A search field with a leading icon.
 *
 * @param {Object} options `id`, `label`, `placeholder`, `value`, `onInput`, `delay`.
 *
 * @return {HTMLElement} Search field.
 */
export function searchInput( options = {} ) {
	const { id, label, placeholder = '', value = '', onInput, delay = 300 } = options;
	const control = input( { id, type: 'search', placeholder, value, autocomplete: 'off' } );

	if ( onInput ) {
		let timer = null;

		control.addEventListener( 'input', () => {
			window.clearTimeout( timer );
			timer = window.setTimeout( () => onInput( control.value ), delay );
		} );

		// Enter searches immediately rather than waiting out the debounce.
		control.addEventListener( 'keydown', ( event ) => {
			if ( event.key === 'Enter' ) {
				event.preventDefault();
				window.clearTimeout( timer );
				onInput( control.value );
			}
		} );
	}

	return el(
		'div',
		{ class: 'kzsm-search' },
		label ? hiddenLabel( label, id ) : null,
		icon( 'search', 'kzsm-icon--sm' ),
		control
	);
}

/**
 * A prefixed control, such as a price field showing the currency symbol.
 *
 * @param {string}      addon   Prefix text.
 * @param {HTMLElement} control The input.
 *
 * @return {HTMLElement} Group.
 */
export function inputGroup( addon, control ) {
	return el(
		'div',
		{ class: 'kzsm-input-group' },
		el( 'span', { class: 'kzsm-input-group__addon', 'aria-hidden': 'true' }, addon ),
		control
	);
}

/**
 * A sortable column header button.
 *
 * The sort state travels back to the caller as `sort` so it can be put on the
 * `th` that owns this button, which is the only place aria-sort counts.
 * `data-sort` on the button drives the chevron and nothing else.
 *
 * @param {Object} options `label`, `active`, `direction`, `onSort`, `sortLabel`.
 *
 * @return {{label: HTMLElement, sort: string}} Header button and its sort state.
 */
export function sortButton( options = {} ) {
	const { label, active = false, direction = 'asc', onSort, sortLabel } = options;
	const sort = active ? ( direction === 'asc' ? 'ascending' : 'descending' ) : 'none';

	return {
		sort,
		label: el(
			'button',
			{
				class: 'kzsm-sort',
				type: 'button',
				'aria-label': sortLabel,
				dataset: { sort },
				onClick: onSort,
			},
			label,
			icon( 'chevron-down', 'kzsm-icon--sm kzsm-sort__arrow' )
		),
	};
}

/**
 * A menu anchored to a trigger button.
 *
 * Handles the keyboard contract a menu owes: Escape closes and restores focus,
 * arrow keys move between items, a click outside dismisses it, and the trigger
 * reports its state.
 *
 * @param {Object} options `label`, `iconName`, `items` ([{label, iconName,
 *                         onSelect, href, danger}]), `align`.
 *
 * @return {HTMLElement} Menu button.
 */
export function menuButton( options = {} ) {
	const { label, iconName = 'dots', items = [], align = 'end' } = options;
	const menuId = `kzsm-menu-${ ++menuButton.counter }`;
	let open = false;

	const trigger = el( 'button', {
		class: 'kzsm-icon-button',
		type: 'button',
		'aria-label': label,
		'aria-haspopup': 'menu',
		'aria-expanded': 'false',
		'aria-controls': menuId,
	} );

	trigger.appendChild( icon( iconName ) );

	const menuItems = items.map( ( item ) => {
		const attributes = {
			class: `kzsm-menu__item${ item.danger ? ' kzsm-menu__item--danger' : '' }`,
			role: 'menuitem',
			tabindex: '-1',
		};

		const children = [ item.iconName ? icon( item.iconName, 'kzsm-icon--sm' ) : null, item.label ];

		if ( item.href ) {
			return el(
				'a',
				{
					...attributes,
					href: item.href,
					...( item.path !== undefined ? { dataset: { path: item.path } } : {} ),
					...( item.external ? { target: '_blank', rel: 'noopener' } : {} ),
					onClick: () => setOpen( false ),
				},
				children
			);
		}

		return el(
			'button',
			{
				...attributes,
				type: 'button',
				onClick: () => {
					setOpen( false );
					item.onSelect();
				},
			},
			children
		);
	} );

	const menu = el(
		'div',
		{ class: 'kzsm-menu', id: menuId, role: 'menu', hidden: true, 'aria-label': label },
		menuItems
	);

	const wrapper = el( 'div', { class: `kzsm-row-menu kzsm-row-menu--${ align }` }, trigger, menu );

	/*
	 * An open menu is moved to the end of the document and positioned against
	 * the trigger's viewport rectangle. Left where it sits, it would be cut off
	 * by any ancestor that scrolls: the products table sets `overflow-x: auto`
	 * so its rows can scroll sideways on a phone, and CSS makes the other axis
	 * clip too, which on a short result set hides every item below the first.
	 */
	function place() {
		const rect = trigger.getBoundingClientRect();
		const height = menu.offsetHeight;
		const width = menu.offsetWidth;
		const room = window.innerHeight - rect.bottom;
		const above = room < height + 8 && rect.top > height + 8;
		const left = 'end' === align ? rect.right - width : rect.left;

		menu.style.top = `${ above ? rect.top - height - 4 : rect.bottom + 4 }px`;
		menu.style.left = `${ Math.max( 8, Math.min( left, window.innerWidth - width - 8 ) ) }px`;
	}

	function setOpen( next, focusIndex = 0 ) {
		if ( open === next ) {
			return;
		}

		open = next;
		trigger.setAttribute( 'aria-expanded', next ? 'true' : 'false' );

		if ( next ) {
			document.body.appendChild( menu );
			menu.hidden = false;
			place();
			document.addEventListener( 'click', onDocumentClick, true );
			window.addEventListener( 'scroll', place, true );
			window.addEventListener( 'resize', place );

			if ( menuItems[ focusIndex ] ) {
				menuItems[ focusIndex ].focus();
			}
		} else {
			menu.hidden = true;
			// Back beside its trigger, so it leaves with the view that owns it.
			wrapper.appendChild( menu );
			document.removeEventListener( 'click', onDocumentClick, true );
			window.removeEventListener( 'scroll', place, true );
			window.removeEventListener( 'resize', place );
		}
	}

	function onDocumentClick( event ) {
		if ( ! wrapper.contains( event.target ) && ! menu.contains( event.target ) ) {
			setOpen( false );
		}
	}

	trigger.addEventListener( 'click', ( event ) => {
		event.stopPropagation();
		setOpen( ! open );
	} );

	/*
	 * Bound to the menu as well as the wrapper: while the menu is open it sits
	 * in the document body, so keystrokes on a focused item never reach the
	 * wrapper and Escape and the arrow keys would stop working.
	 */
	const onKeyDown = ( event ) => {
		if ( event.key === 'Escape' && open ) {
			event.preventDefault();
			setOpen( false );
			trigger.focus();

			return;
		}

		if ( event.key === 'ArrowDown' || event.key === 'ArrowUp' ) {
			event.preventDefault();

			if ( ! open ) {
				setOpen( true, event.key === 'ArrowDown' ? 0 : menuItems.length - 1 );

				return;
			}

			const current = menuItems.indexOf( document.activeElement );
			const step = event.key === 'ArrowDown' ? 1 : -1;
			const next = ( current + step + menuItems.length ) % menuItems.length;

			if ( menuItems[ next ] ) {
				menuItems[ next ].focus();
			}
		}
	};

	wrapper.addEventListener( 'keydown', onKeyDown );
	menu.addEventListener( 'keydown', onKeyDown );

	return wrapper;
}

menuButton.counter = 0;

/**
 * Page controls for a paginated list.
 *
 * @param {Object} options `page`, `perPage`, `total`, `onChange`, `strings`.
 *
 * @return {HTMLElement|null} Pagination, or null when there is one page.
 */
export function pagination( options = {} ) {
	const { page = 1, perPage = 20, total = 0, onChange, strings = {} } = options;
	const totalPages = perPage > 0 ? Math.ceil( total / perPage ) : 0;

	if ( totalPages <= 1 ) {
		return null;
	}

	const from = ( page - 1 ) * perPage + 1;
	const to = Math.min( total, page * perPage );

	return el(
		'nav',
		{ class: 'kzsm-pagination', 'aria-label': strings.pagination },
		el( 'p', { class: 'kzsm-pagination__status', role: 'status' }, sprintf( strings.showingRange, from, to, total ) ),
		el(
			'div',
			{ class: 'kzsm-pagination__controls' },
			button( {
				label: strings.previousPage,
				variant: 'secondary',
				size: 'sm',
				iconName: 'chevron-left',
				disabled: page <= 1,
				onClick: () => onChange( page - 1 ),
			} ),
			el( 'span', { class: 'kzsm-pagination__status' }, sprintf( strings.pageOf, page, totalPages ) ),
			button( {
				label: strings.nextPage,
				variant: 'secondary',
				size: 'sm',
				disabled: page >= totalPages,
				onClick: () => onChange( page + 1 ),
			} )
		)
	);
}

/**
 * A removable chip, used for tags.
 *
 * @param {Object} options `label`, `removeLabel`, `onRemove`.
 *
 * @return {HTMLElement} Chip.
 */
export function chip( options = {} ) {
	const { label, removeLabel, onRemove } = options;

	return el(
		'span',
		{ class: 'kzsm-chip' },
		el( 'span', {}, label ),
		onRemove
			? el(
				'button',
				{ class: 'kzsm-chip__remove', type: 'button', 'aria-label': removeLabel, onClick: onRemove },
				icon( 'close', 'kzsm-icon--sm' )
			)
			: null
	);
}

/**
 * A row of mutually exclusive choices.
 *
 * Buttons rather than radio inputs, because each one acts the moment it is
 * pressed and there is nothing to submit afterwards. `aria-pressed` is what
 * tells a screen reader which one is currently in force.
 *
 * @param {Object} options `label`, `choices` ([{value, label}]), `value`,
 *                         `onChange`, `size`.
 *
 * @return {HTMLElement} Segmented control.
 */
export function segmented( options = {} ) {
	const { label, choices = [], value, onChange, size = '' } = options;

	let current = String( value );

	const buttons = choices.map( ( choice ) =>
		el(
			'button',
			{
				type: 'button',
				class: 'kzsm-segmented__option',
				'aria-pressed': String( choice.value ) === current ? 'true' : 'false',
				dataset: { value: String( choice.value ) },
				onClick: () => {
					if ( String( choice.value ) === current ) {
						return;
					}

					current = String( choice.value );

					// The control acts immediately, so it also reports its own
					// new state immediately rather than waiting to be rebuilt
					// by whatever the press set in motion.
					buttons.forEach( ( node ) => {
						node.setAttribute( 'aria-pressed', node.dataset.value === current ? 'true' : 'false' );
					} );

					if ( onChange ) {
						onChange( choice.value );
					}
				},
			},
			choice.label
		)
	);

	return el(
		'div',
		{ class: `kzsm-segmented${ size ? ` kzsm-segmented--${ size }` : '' }`, role: 'group', 'aria-label': label },
		buttons
	);
}
