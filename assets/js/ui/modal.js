/**
 * Confirmation dialog.
 *
 * Destructive actions are confirmed here, and the copy always says what will
 * actually happen rather than "Are you sure?".
 *
 * The dialog traps focus, restores it on close, closes on Escape and on a
 * click outside, and is announced as a modal dialog to assistive technology.
 */

import { el, focusable } from '../core/dom.js';
import { button } from './components.js';

/**
 * Ask the person to confirm an action.
 *
 * @param {Object} options `title`, `text`, `confirmLabel`, `cancelLabel`,
 *                         `destructive`.
 *
 * @return {Promise<boolean>} Resolves true when confirmed.
 */
export function confirmDialog( options = {} ) {
	const {
		title,
		text,
		confirmLabel,
		cancelLabel,
		destructive = false,
	} = options;

	return new Promise( ( resolve ) => {
		const previouslyFocused = document.activeElement;
		const titleId = `kzsm-modal-title-${ Date.now() }`;

		const close = ( result ) => {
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
				close( false );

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

		const confirmButton = button( {
			label: confirmLabel,
			variant: destructive ? 'danger' : 'primary',
			onClick: () => close( true ),
		} );

		const panel = el(
			'div',
			{ class: 'kzsm-modal__panel', role: 'document' },
			el( 'h2', { class: 'kzsm-modal__title', id: titleId }, title ),
			text ? el( 'p', { class: 'kzsm-modal__text' }, text ) : null,
			el(
				'div',
				{ class: 'kzsm-modal__actions' },
				button( { label: cancelLabel, variant: 'secondary', onClick: () => close( false ) } ),
				confirmButton
			)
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
						close( false );
					}
				},
			},
			panel
		);

		const scrim = el( 'div', { class: 'kzsm-scrim' } );

		document.body.appendChild( scrim );
		document.body.appendChild( modal );
		document.addEventListener( 'keydown', onKeyDown, true );

		confirmButton.focus();
	} );
}
