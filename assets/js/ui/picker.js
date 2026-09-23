/**
 * Choosing several things from a long list.
 *
 * Built for the coupon editor, which stores the products and categories a
 * discount applies to and, until now, could not edit them. The fields were read
 * and written back untouched rather than cleared by a save that could not show
 * them — correct, and also a discount that could only be finished in wp-admin.
 *
 * Two shapes, because the two lists are not alike. Categories are a few dozen
 * things a shop already knows, so they are offered whole. Products are
 * thousands, so they are searched. Both hand back the same thing: a list of
 * ids, and a chip for each one so somebody can see what they have chosen
 * without reading numbers.
 */

import { el, icon, replaceChildren } from '../core/dom.js';
import { sprintf } from '../core/format.js';
import { hiddenLabel, searchInput, select } from './components.js';

/**
 * A chip for one chosen thing, with the way to remove it.
 *
 * @param {Object}   entry    `id` and `label`.
 * @param {string}   removeAs Template for the remove button's label.
 * @param {Function} onRemove Called when it is removed.
 *
 * @return {HTMLElement} Chip.
 */
function chosenChip( entry, removeAs, onRemove ) {
	const remove = el(
		'button',
		{ type: 'button', class: 'kzsm-chosen__remove', 'aria-label': sprintf( removeAs, entry.label ) },
		icon( 'close', 'kzsm-icon--sm' )
	);

	remove.addEventListener( 'click', () => onRemove( entry.id ) );

	return el( 'span', { class: 'kzsm-chosen__item' }, el( 'span', {}, entry.label ), remove );
}

/**
 * Choose products by searching for them.
 *
 * @param {Object} options `id`, `context`, `chosen` ([{id,label}]), `onChange`,
 *                         `labels` ({ search, placeholder, empty, removeAs, none }).
 *
 * @return {HTMLElement} Picker.
 */
export function productPicker( options = {} ) {
	const { id, context, chosen = [], onChange = () => {}, labels = {} } = options;
	const { api, strings } = context;

	let picked = chosen.slice();

	const chips = el( 'div', { class: 'kzsm-chosen' } );
	const results = el( 'div', { class: 'kzsm-picker__results', hidden: true } );

	const drawChips = () => {
		replaceChildren(
			chips,
			picked.length === 0
				? el( 'p', { class: 'kzsm-help' }, labels.none )
				: picked.map( ( entry ) =>
					chosenChip( entry, labels.removeAs, ( removedId ) => {
						picked = picked.filter( ( item ) => item.id !== removedId );
						drawChips();
						onChange( picked );
					} )
				)
		);
	};

	let pending = null;

	const search = searchInput( {
		id,
		label: labels.search,
		placeholder: labels.placeholder,
		value: '',
		onInput: async ( term ) => {
			if ( pending ) {
				pending.abort();
			}

			if ( term.trim().length < 2 ) {
				results.hidden = true;

				return;
			}

			const controller = new AbortController();

			pending = controller;
			results.hidden = false;
			replaceChildren( results, el( 'p', { class: 'kzsm-help' }, strings.loading ) );

			try {
				const found = await api.get( 'products', { search: term, per_page: 10 }, { signal: controller.signal } );

				// Already-chosen products are left out rather than offered
				// again: choosing one twice does nothing and looks broken.
				const offer = found.filter( ( row ) => ! picked.some( ( item ) => item.id === row.id ) );

				if ( offer.length === 0 ) {
					replaceChildren( results, el( 'p', { class: 'kzsm-help' }, labels.empty ) );

					return;
				}

				replaceChildren(
					results,
					el(
						'ul',
						{ class: 'kzsm-picker__list' },
						offer.map( ( row ) => {
							const add = el(
								'button',
								{ type: 'button', class: 'kzsm-picker__option' },
								el( 'span', {}, row.name ),
								row.sku ? el( 'span', { class: 'kzsm-table__meta' }, row.sku ) : null
							);

							add.addEventListener( 'click', () => {
								picked = picked.concat( { id: row.id, label: row.name } );
								drawChips();
								onChange( picked );
								results.hidden = true;
								search.querySelector( 'input' ).value = '';
							} );

							return el( 'li', {}, add );
						} )
					)
				);
			} catch ( error ) {
				if ( error && error.name === 'AbortError' ) {
					return;
				}

				replaceChildren( results, el( 'p', { class: 'kzsm-help' }, error.message || strings.genericError ) );
			} finally {
				if ( pending === controller ) {
					pending = null;
				}
			}
		},
	} );

	drawChips();

	return el( 'div', { class: 'kzsm-picker' }, search, results, chips );
}

/**
 * Choose from a list short enough to show whole.
 *
 * @param {Object} options `id`, `choices` ([{value,label}]), `chosen` (ids),
 *                         `onChange`, `labels` ({ add, removeAs, none }).
 *
 * @return {HTMLElement} Picker.
 */
export function listPicker( options = {} ) {
	const { id, choices = [], chosen = [], onChange = () => {}, labels = {} } = options;

	let picked = chosen.map( Number ).filter( ( value ) => value > 0 );

	const labelFor = ( value ) => {
		const found = choices.find( ( choice ) => Number( choice.value ) === Number( value ) );

		return found ? found.label : String( value );
	};

	const chips = el( 'div', { class: 'kzsm-chosen' } );

	const drawChips = () => {
		replaceChildren(
			chips,
			picked.length === 0
				? el( 'p', { class: 'kzsm-help' }, labels.none )
				: picked.map( ( value ) =>
					chosenChip( { id: value, label: labelFor( value ) }, labels.removeAs, ( removed ) => {
						picked = picked.filter( ( item ) => item !== removed );
						drawChips();
						drawChoices();
						onChange( picked );
					} )
				)
		);
	};

	const chooser = el( 'div' );

	const drawChoices = () => {
		const remaining = choices.filter( ( choice ) => ! picked.includes( Number( choice.value ) ) );

		const control = select( {
			id,
			value: '',
			choices: [ { value: '', label: labels.add } ].concat( remaining ),
			onChange: ( value ) => {
				if ( ! value ) {
					return;
				}

				picked = picked.concat( Number( value ) );
				drawChips();
				drawChoices();
				onChange( picked );
			},
		} );

		control.disabled = remaining.length === 0;

		replaceChildren( chooser, hiddenLabel( labels.add, id ), control );
	};

	drawChoices();
	drawChips();

	return el( 'div', { class: 'kzsm-picker' }, chooser, chips );
}
