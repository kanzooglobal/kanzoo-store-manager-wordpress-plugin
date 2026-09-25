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
 * `collapse` lets a button with an icon drop its words on a phone, and
 * `external` opens a link, such as the product on the storefront, in a new tab.
 *
 * @param {Object} options `label`, `ariaLabel`, `variant`, `size`, `iconName`,
 *                         `onClick`, `href`, `disabled`, `type`, `block`, `collapse`,
 *                         `external`.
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
		collapse = false,
		external = false,
	} = options;

	const className = [
		'kzsm-button',
		`kzsm-button--${ variant }`,
		size ? `kzsm-button--${ size }` : '',
		block ? 'kzsm-button--block' : '',
		collapse && iconName ? 'kzsm-button--collapse' : '',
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
				...( external ? { target: '_blank', rel: 'noopener' } : {} ),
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
 * The title is an `h2` by default: a card is a section of the page under its
 * `h1`. A card inside a titled section passes `level: 'h3'`.
 *
 * @param {Object} options `title`, `subtitle`, `actions`, `body`, `footer`,
 *                         `flush`, `level`, `className`.
 *
 * @return {HTMLElement} Card.
 */
export function card( options = {} ) {
	const { title, subtitle, actions, body, footer, flush = false, level = 'h2', className = '' } = options;
	const children = [];

	if ( title || actions ) {
		children.push(
			el(
				'div',
				{ class: 'kzsm-card__header' },
				title
					? el(
						'div',
						{ class: 'kzsm-card__heading' },
						el( level, { class: 'kzsm-card__title' }, title ),
						subtitle ? el( 'p', { class: 'kzsm-card__subtitle' }, subtitle ) : null
					)
					: el( 'span' ),
				actions ? el( 'div', { class: 'kzsm-row' }, actions ) : null
			)
		);
	}

	children.push( el( 'div', { class: `kzsm-card__body${ flush ? ' kzsm-card__body--flush' : '' }` }, body ) );

	if ( footer ) {
		children.push( el( 'div', { class: 'kzsm-card__footer' }, footer ) );
	}

	return el( 'section', { class: `kzsm-card${ className ? ` ${ className }` : '' }` }, children );
}

/**
 * A headline figure.
 *
 * With `href` the whole tile is a link to where the figure can be acted on,
 * such as the orders waiting to be fulfilled.
 *
 * @param {Object} options `label`, `value`, `hint`, `iconName`, `tone`, `href`, `path`.
 *
 * @return {HTMLElement} Stat card.
 */
export function stat( options = {} ) {
	const { label, value, hint, iconName, tone = '', href, path } = options;
	const className = `kzsm-stat${ tone ? ` kzsm-stat--${ tone }` : '' }`;
	const children = [
		el( 'div', { class: 'kzsm-stat__label' }, iconName ? icon( iconName, 'kzsm-icon--sm' ) : null, label ),
		el( 'div', { class: 'kzsm-stat__value' }, value ),
		hint ? el( 'div', { class: 'kzsm-stat__hint' }, hint ) : null,
	];

	if ( href ) {
		return el( 'a', { class: className, href, ...( path !== undefined ? { dataset: { path } } : {} ) }, children );
	}

	return el( 'div', { class: className }, children );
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
 * A status badge.
 *
 * `quiet` tones the dot and leaves the label neutral. It is for the normal state
 * of almost every row, such as Published or In stock, so that a column of
 * ordinary rows is not a column of colour.
 *
 * @param {string}  label Text.
 * @param {string}  tone  One of `success`, `warning`, `danger`, `info`, or ''.
 * @param {boolean} dot   Whether to show a leading dot.
 * @param {Object}  options `quiet`.
 *
 * @return {HTMLElement} Badge.
 */
export function badge( label, tone = '', dot = false, options = {} ) {
	const { quiet = false } = options;
	const className = [ 'kzsm-badge', tone ? `kzsm-badge--${ tone }` : '', quiet ? 'kzsm-badge--quiet' : '' ]
		.filter( Boolean )
		.join( ' ' );

	return el( 'span', { class: className }, dot || quiet ? el( 'span', { class: 'kzsm-badge__dot' } ) : null, label );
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
		column.hideInCards ? 'kzsm-col-hide-cards' : '',
		column.className || '',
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
 * A column may set:
 *
 * - `numeric` to align right, header included;
 * - `nowrap` to keep short values such as dates and totals on one line;
 * - `hideBelow` (`lg`, `md`, `sm`) to step out of the way on a narrower screen.
 *
 * Without `nowrap`, a narrow screen wraps "21 Sept 2026" onto three lines. Without
 * `hideBelow`, a wide table pushes the columns that matter most off a phone.
 *
 * With `cards`, a table becomes a list of cards below 768px. Each column says
 * where it goes with `priority`:
 *
 * - `primary`: the record, leading the first line;
 * - `end`: the figure that matters most, opposite it;
 * - `select`: a checkbox before it;
 * - `actions`: a menu after it;
 * - `meta`: the default, on the second line.
 *
 * `cardLabel` prefixes a meta value with its column name where the value alone
 * would not say what it is, and `hideInCards` leaves a column out of the card.
 * Explicit table roles keep it announced as a table once CSS has changed how it
 * is drawn.
 *
 * With `rowOpens`, clicking anywhere in a row opens whatever that row's first
 * link opens. That is what everybody tries first, and what a list of orders or
 * products offered nowhere until a store manager said they could not open an
 * order at all. Rows without such a link are left alone, so a product somebody
 * may not edit stays unclickable without the caller checking. The link itself
 * remains the real target: it is what a keyboard reaches, what a screen reader
 * announces, and what a middle click opens in a new tab.
 *
 * `compact` suits a short list of figures read down a column, such as how a
 * total is worked out, where full-height rows only spread the sum apart.
 *
 * @param {Object} options `columns` ([{key, label, labelText, numeric, nowrap,
 *                         hideBelow, priority, cardLabel, hideInCards, render}]),
 *                         `rows`, `caption`, `rowOpens`, `cards`, `compact`,
 *                         `cardIndent`, `rowClass`.
 *
 * @return {HTMLElement} Scrollable table.
 */
export function table( options = {} ) {
	const { columns = [], rows = [], caption, rowOpens = false, cards = false, compact = false, cardIndent = '', rowClass } = options;

	/*
	 * The label a card shows. A header that is a sort button carries its text in
	 * `labelText`, because a node cannot go into an attribute.
	 */
	const labelOf = ( column ) => column.labelText || ( typeof column.label === 'string' ? column.label : '' );
	const firstMeta = columns.find( ( column ) => ( column.priority || 'meta' ) === 'meta' && ! column.hideInCards );

	const head = el(
		'thead',
		{ role: 'rowgroup' },
		el(
			'tr',
			{ role: 'row' },
			columns.map( ( column ) =>
				el(
					'th',
					{
						scope: 'col',
						role: 'columnheader',
						class: columnClass( column ),
						/*
						 * Named rather than counted. A column added to the left
						 * of a table silently changes what every position after
						 * it refers to, and anything that addressed a cell by
						 * its position was then quietly reading the wrong one.
						 */
						dataset: { column: column.key },
						/*
						 * aria-sort only counts on a header cell, so it goes
						 * here rather than on the sort button inside it. On a
						 * button, assistive technology ignores it and the sorted
						 * column is announced as nothing at all.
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
		{ role: 'rowgroup' },
		rows.map( ( row ) => {
			const extra = rowClass ? rowClass( row ) : '';
			const tr = el(
				'tr',
				{ role: 'row', ...( extra ? { class: extra } : {} ) },
				columns.map( ( column ) => {
					const cardLabel = cards && column.cardLabel ? labelOf( column ) : '';

					return el(
						'td',
						{
							role: 'cell',
							class: [ columnClass( column ), column === firstMeta ? 'kzsm-table__first-meta' : '' ].filter( Boolean ).join( ' ' ),
							dataset: {
								column: column.key,
								priority: column.priority || 'meta',
								...( cardLabel ? { cardLabel } : {} ),
							},
						},
						column.render ? column.render( row ) : row[ column.key ]
					);
				} )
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
		el(
			'table',
			{
				class: [ 'kzsm-table', cards ? 'kzsm-table--cards' : '', compact ? 'kzsm-table--compact' : '' ].filter( Boolean ).join( ' ' ),
				role: 'table',
				...( cardIndent ? { style: { '--kzsm-card-indent': cardIndent } } : {} ),
			},
			caption ? el( 'caption', { class: 'kzsm-sr-only' }, caption ) : null,
			head,
			body
		)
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
 * When the empty state is the whole page, `level` makes its title the page's
 * heading, so the page still has one.
 *
 * @param {Object} options `iconName`, `title`, `text`, `action`, `compact`, `level`.
 *
 * @return {HTMLElement} Empty state.
 */
export function emptyState( options = {} ) {
	const { iconName = 'inbox', title, text, action, compact = false, level = 'p' } = options;

	return el(
		'div',
		{ class: `kzsm-empty${ compact ? ' kzsm-empty--compact' : '' }` },
		el( 'div', { class: 'kzsm-empty__icon' }, icon( iconName, 'kzsm-icon--lg' ) ),
		title ? el( level, { class: 'kzsm-empty__title' }, title ) : null,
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
 * `hideLabel` keeps the label for assistive technology only, for a field whose
 * card title already says what it is.
 *
 * @param {Object} options `id`, `label`, `control`, `help`, `error`, `optional`,
 *                         `optionalLabel`, `hideLabel`.
 *
 * @return {HTMLElement} Field.
 */
export function field( options = {} ) {
	const { id, label, control, help, error, optional = false, optionalLabel = '', hideLabel = false } = options;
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
			{ class: hideLabel ? 'kzsm-sr-only' : 'kzsm-label', id: labelId, for: id },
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
 * The page header: every screen starts with one.
 *
 * It says where you are (the title, the page's only `h1`), what this record is
 * (an optional status badge beside it and one line of context under it), and
 * what you can do here (the actions, primary last). A detail screen passes
 * `back`, the list it belongs to.
 *
 * @param {Object} options `title`, `subtitle` (text, or a node the caller keeps
 *                         to update), `status` (node), `actions` (node or
 *                         nodes), `back` ({label, href, path}).
 *
 * @return {HTMLElement} Page header.
 */
export function pageHeader( options = {} ) {
	const { title, subtitle, status, actions, back } = options;
	const actionNodes = ( Array.isArray( actions ) ? actions : [ actions ] ).filter( Boolean );

	return el(
		'header',
		{ class: 'kzsm-page-header' },
		back
			? el(
				'a',
				{ class: 'kzsm-page-header__back', href: back.href, ...( back.path !== undefined ? { dataset: { path: back.path } } : {} ) },
				icon( 'chevron-left', 'kzsm-icon--sm' ),
				back.label
			)
			: null,
		el(
			'div',
			{ class: 'kzsm-page-header__row' },
			el(
				'div',
				{ class: 'kzsm-page-header__text' },
				el(
					'div',
					{ class: 'kzsm-page-header__heading' },
					el( 'h1', { class: 'kzsm-page__title', 'data-kzsm-heading': '' }, title ),
					status || null
				),
				subtitle instanceof Node ? subtitle : subtitle ? el( 'p', { class: 'kzsm-page__subtitle' }, subtitle ) : null
			),
			actionNodes.length > 0 ? el( 'div', { class: 'kzsm-page-header__actions' }, actionNodes ) : null
		)
	);
}

/**
 * Update a page header drawn earlier, after a save changed its record.
 *
 * @param {HTMLElement} header  Header from `pageHeader()`.
 * @param {Object}      changes `title`, `subtitle`, `status` (node or null).
 */
export function updatePageHeader( header, changes = {} ) {
	if ( ! header ) {
		return;
	}

	const heading = header.querySelector( '.kzsm-page-header__heading' );

	if ( changes.title !== undefined ) {
		header.querySelector( '.kzsm-page__title' ).textContent = changes.title;
	}

	if ( changes.status !== undefined && heading ) {
		Array.from( heading.children ).slice( 1 ).forEach( ( node ) => node.remove() );

		if ( changes.status ) {
			heading.appendChild( changes.status );
		}
	}

	if ( changes.subtitle !== undefined ) {
		const text = header.querySelector( '.kzsm-page-header__text' );
		let line = header.querySelector( '.kzsm-page__subtitle' );

		if ( ! changes.subtitle ) {
			if ( line ) {
				line.remove();
			}

			return;
		}

		if ( ! line ) {
			line = el( 'p', { class: 'kzsm-page__subtitle' } );
			text.appendChild( line );
		}

		line.textContent = changes.subtitle;
	}
}

/**
 * A section wrapper with a heading and optional action.
 *
 * @param {Object} options `title`, `action`, `body`.
 *
 * @return {HTMLElement} Section.
 */
export function section( options = {} ) {
	const { title, action, body, className = '' } = options;

	return el(
		'section',
		{ class: `kzsm-section${ className ? ` ${ className }` : '' }` },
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
		children.push( skeletonRows( rows ) );
	}

	return el( 'div', { 'aria-hidden': 'true' }, children );
}

/**
 * Table rows, drawn in the shape of a product or order row.
 *
 * @param {number} count Rows.
 *
 * @return {HTMLElement} Rows inside a card.
 */
function skeletonRows( count ) {
	return el(
		'div',
		{ class: 'kzsm-card' },
		Array.from( { length: count }, () =>
			el(
				'div',
				{ class: 'kzsm-skeleton-table__row' },
				el( 'div', { class: 'kzsm-skeleton kzsm-skeleton--thumb' } ),
				el( 'div', { class: 'kzsm-skeleton kzsm-skeleton--row' } ),
				el( 'div', { class: 'kzsm-skeleton kzsm-skeleton--row' } ),
				el( 'div', { class: 'kzsm-skeleton kzsm-skeleton--row' } )
			)
		)
	);
}

/**
 * The whole page while its screen and data are on their way, in the shape of
 * the screen that is coming: a list, an editor, a record or a dashboard. The
 * content then arrives where the placeholder was, with nothing jumping.
 *
 * @param {string} kind   `list`, `editor`, `detail`, `dashboard` or `form`.
 * @param {string} status Text announced to assistive technology.
 *
 * @return {HTMLElement} Page skeleton.
 */
export function pageSkeleton( kind = 'dashboard', status = '' ) {
	const block = ( modifier ) => el( 'div', { class: `kzsm-skeleton kzsm-skeleton--${ modifier }` } );
	const header = el( 'div', { class: 'kzsm-skeleton-page__header' }, block( 'title' ), block( 'subtitle' ) );
	let body;

	if ( kind === 'list' ) {
		body = [
			el( 'div', { class: 'kzsm-skeleton-toolbar' }, block( 'control' ), block( 'control' ), block( 'control' ), block( 'control' ) ),
			skeletonRows( 8 ),
		];
	} else if ( kind === 'editor' || kind === 'detail' ) {
		body = el(
			'div',
			{ class: 'kzsm-skeleton-editor' },
			el( 'div', {}, block( 'block' ), block( 'card' ) ),
			el( 'div', {}, block( 'card' ), block( 'card' ) )
		);
	} else if ( kind === 'form' ) {
		body = el( 'div', { class: 'kzsm-stack kzsm-skeleton-form' }, block( 'block' ), block( 'card' ) );
	} else {
		body = [
			block( 'block' ),
			el( 'div', { class: 'kzsm-skeleton-grid' }, block( 'card' ), block( 'card' ), block( 'card' ), block( 'card' ) ),
		];
	}

	return el(
		'div',
		{ class: 'kzsm-page' },
		el( 'div', { 'aria-hidden': 'true' }, header, body ),
		status ? el( 'p', { class: 'kzsm-sr-only', role: 'status' }, status ) : null
	);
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
 * The filter bar above a list: search, then filters, then anything that acts on
 * the list as a whole (such as export), at the far end.
 *
 * On a phone the filters fold behind one button, which says how many are in
 * use, so the list starts near the top of the screen and a filter that is on is
 * never invisibly on.
 *
 * @param {Object} options `search` (node), `filters` (nodes), `trailing`
 *                         (nodes), `active` (filters in use), `strings`.
 *
 * @return {HTMLElement} Filter bar.
 */
export function toolbar( options = {} ) {
	const { search, filters = [], trailing = [], active = 0, strings = {} } = options;
	const shown = filters.filter( Boolean );
	const filtersId = `kzsm-filters-${ ++toolbar.counter }`;
	const box = shown.length > 0 ? el( 'div', { class: 'kzsm-toolbar__filters is-collapsible', id: filtersId }, shown ) : null;

	const toggle = box
		? el(
			'button',
			{
				type: 'button',
				class: 'kzsm-button kzsm-button--secondary kzsm-toolbar__toggle',
				'aria-expanded': 'false',
				'aria-controls': filtersId,
				onClick: () => {
					const open = ! box.classList.contains( 'is-open' );

					box.classList.toggle( 'is-open', open );
					toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
				},
			},
			icon( 'filter', 'kzsm-icon--sm' ),
			el( 'span', {}, strings.filters ),
			active > 0
				? el(
					'span',
					{ class: 'kzsm-toolbar__toggle-count' },
					el( 'span', { 'aria-hidden': 'true' }, String( active ) ),
					el( 'span', { class: 'kzsm-sr-only' }, sprintf( strings.filtersInUse, String( active ) ) )
				)
				: null
		)
		: null;

	const ends = trailing.filter( Boolean );

	return el(
		'div',
		{ class: 'kzsm-toolbar' },
		search ? el( 'div', { class: 'kzsm-toolbar__search' }, search ) : null,
		toggle,
		box,
		ends.length > 0 ? el( 'div', { class: 'kzsm-toolbar__trailing' }, ends ) : null
	);
}

toolbar.counter = 0;

/**
 * Update how many filters a bar says are in use, after one changed.
 *
 * @param {HTMLElement} bar     Bar from `toolbar()`.
 * @param {number}      active  Filters in use.
 * @param {Object}      strings Translated strings.
 */
export function setFilterCount( bar, active, strings ) {
	const toggle = bar ? bar.querySelector( '.kzsm-toolbar__toggle' ) : null;

	if ( ! toggle ) {
		return;
	}

	const existing = toggle.querySelector( '.kzsm-toolbar__toggle-count' );

	if ( existing ) {
		existing.remove();
	}

	if ( active > 0 ) {
		toggle.appendChild(
			el(
				'span',
				{ class: 'kzsm-toolbar__toggle-count' },
				el( 'span', { 'aria-hidden': 'true' }, String( active ) ),
				el( 'span', { class: 'kzsm-sr-only' }, sprintf( strings.filtersInUse, String( active ) ) )
			)
		);
	}
}

/**
 * A section of a form that folds away: advanced settings that most people
 * never need, kept one press from view rather than one scroll from it.
 *
 * `summary` says what is inside while it is closed, such as how many of the
 * settings are in use, so a restriction that applies is never out of sight
 * without a trace.
 *
 * @param {Object} options `id`, `title`, `summary`, `open`, `body`.
 *
 * @return {HTMLElement} Disclosure.
 */
export function disclosure( options = {} ) {
	const { id, title, summary = '', open = false, body } = options;
	const panelId = `${ id }-panel`;
	const summaryNode = el( 'span', { class: 'kzsm-disclosure__summary' }, summary );

	const trigger = el(
		'button',
		{ type: 'button', class: 'kzsm-disclosure__trigger', id, 'aria-expanded': open ? 'true' : 'false', 'aria-controls': panelId },
		el( 'span', { class: 'kzsm-disclosure__heading' }, el( 'span', {}, title ), summaryNode ),
		icon( 'chevron-down', 'kzsm-icon--sm' )
	);

	const panel = el( 'div', { class: 'kzsm-disclosure__panel', id: panelId, hidden: ! open }, body );

	trigger.addEventListener( 'click', () => {
		const next = panel.hidden;

		panel.hidden = ! next;
		trigger.setAttribute( 'aria-expanded', next ? 'true' : 'false' );
	} );

	return el( 'div', { class: 'kzsm-disclosure' }, trigger, panel );
}

/**
 * Open every folded section a field sits in, so an error on it can be seen and
 * focused rather than reported against something hidden.
 *
 * @param {Element} node A field or control.
 */
export function reveal( node ) {
	let panel = node ? node.closest( '.kzsm-disclosure__panel' ) : null;

	while ( panel ) {
		if ( panel.hidden ) {
			const trigger = panel.parentNode.querySelector( '.kzsm-disclosure__trigger' );

			panel.hidden = false;

			if ( trigger ) {
				trigger.setAttribute( 'aria-expanded', 'true' );
			}
		}

		panel = panel.parentNode.closest( '.kzsm-disclosure__panel' );
	}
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

	/*
	 * A destructive item is kept apart from the rest by a rule, so moving to
	 * trash is never one slip of the pointer away from duplicating.
	 */
	const firstDanger = items.findIndex( ( item ) => item.danger );
	const menuChildren = menuItems.flatMap( ( node, index ) =>
		index === firstDanger && index > 0 ? [ el( 'div', { class: 'kzsm-menu__separator', role: 'separator' } ), node ] : [ node ]
	);

	const menu = el(
		'div',
		{ class: 'kzsm-menu', id: menuId, role: 'menu', hidden: true, 'aria-label': label },
		menuChildren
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

		if ( open && ( event.key === 'Home' || event.key === 'End' ) ) {
			event.preventDefault();
			menuItems[ event.key === 'Home' ? 0 : menuItems.length - 1 ].focus();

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
