/**
 * Modal dialogs.
 *
 * One implementation of the contract a dialog owes: it traps focus, restores
 * it on close, closes on Escape and on a click outside, and is announced as a
 * modal dialog to assistive technology. Confirmations and the image picker
 * both sit on top of it rather than each rebuilding that behaviour.
 *
 * Destructive actions are confirmed here, and the copy always says what will
 * actually happen rather than "Are you sure?".
 */

import { el, focusable } from '../core/dom.js';
import { button } from './components.js';

let counter = 0;

/**
 * Open a modal dialog.
 *
 * `build` receives a `close` function and returns `{ body, actions, focus }`:
 * the content, the buttons along the bottom, and the element to put the
 * keyboard on. Whatever `close` is called with becomes the promise's value.
 *
 * @param {Object}   options `title`, `size`, `describedBy`.
 * @param {Function} build   Builds the dialog's contents.
 *
 * @return {Promise<*>} Resolves with the value passed to `close`.
 */
export function dialog( options = {}, build ) {
	const { title, size = '' } = options;

	return new Promise( ( resolve ) => {
		const previouslyFocused = document.activeElement;
		const titleId = `kzsm-modal-title-${ ++counter }`;
		let settled = false;

		const close = ( result ) => {
			if ( settled ) {
				return;
			}

			settled = true;
			document.removeEventListener( 'keydown', onKeyDown, true );
			scrim.remove();
			modal.remove();

			if ( previouslyFocused && typeof previouslyFocused.focus === 'function' ) {
				previouslyFocused.focus();
			}

			resolve( result );
		};

		const onKeyDown = ( event ) => {
			if ( event.key === 'Escape' ) {
				event.preventDefault();
				close( undefined );

				return;
			}

			if ( event.key !== 'Tab' ) {
				return;
			}

			const items = focusable( panel );

			if ( items.length === 0 ) {
				return;
			}

			const first = items[ 0 ];
			const last = items[ items.length - 1 ];

			if ( event.shiftKey && document.activeElement === first ) {
				event.preventDefault();
				last.focus();
			} else if ( ! event.shiftKey && document.activeElement === last ) {
				event.preventDefault();
				first.focus();
			}
		};

		const contents = build( close );

		const panel = el(
			'div',
			{ class: `kzsm-modal__panel${ size ? ` kzsm-modal__panel--${ size }` : '' }`, role: 'document' },
			el( 'h2', { class: 'kzsm-modal__title', id: titleId }, title ),
			contents.body,
			contents.actions ? el( 'div', { class: 'kzsm-modal__actions' }, contents.actions ) : null
		);

		const modal = el(
			'div',
			{
				class: 'kzsm-modal',
				role: 'dialog',
				'aria-modal': 'true',
				'aria-labelledby': titleId,
				onClick: ( event ) => {
					if ( event.target === modal ) {
						close( undefined );
					}
				},
			},
			panel
		);

		const scrim = el( 'div', { class: 'kzsm-scrim kzsm-scrim--modal' } );

		document.body.appendChild( scrim );
		document.body.appendChild( modal );
		document.addEventListener( 'keydown', onKeyDown, true );

		if ( contents.focus && typeof contents.focus.focus === 'function' ) {
			contents.focus.focus();
		}
	} );
}

/**
 * Ask the person to confirm an action.
 *
 * @param {Object} options `title`, `text`, `confirmLabel`, `cancelLabel`,
 *                         `destructive`.
 *
 * @return {Promise<boolean>} Resolves true when confirmed.
 */
export async function confirmDialog( options = {} ) {
	const {
		title,
		text,
		confirmLabel,
		cancelLabel,
		destructive = false,
	} = options;

	const result = await dialog( { title }, ( close ) => {
		const confirmButton = button( {
			label: confirmLabel,
			variant: destructive ? 'danger' : 'primary',
			onClick: () => close( true ),
		} );

		return {
			body: text ? el( 'p', { class: 'kzsm-modal__text' }, text ) : null,
			actions: [
				button( { label: cancelLabel, variant: 'secondary', onClick: () => close( false ) } ),
				confirmButton,
			],
			focus: confirmButton,
		};
	} );

	// Escape and a click outside both mean "do not do it".
	return true === result;
}
