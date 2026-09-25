/**
 * The option sets a product comes in.
 *
 * WooCommerce calls these attributes and distinguishes two kinds that behave
 * very differently: a **shared** one whose values belong to the whole store,
 * and a **product's own** one whose values are typed here and go no further.
 * The distinction is real and the person has to be able to see it, because
 * adding a value to a shared set changes what every other product can offer —
 * so the portal says which is which, and never lets a shared set take a value
 * the store does not already have.
 *
 * Saved on its own rather than with the rest of the product. WooCommerce
 * replaces the whole list on every write, so this screen always sends every
 * option set it is showing, and it has failure modes the product editor does
 * not — removing a set the variations are built from is refused.
 */

import { el, icon, replaceChildren } from '../core/dom.js';
import { sprintf } from '../core/format.js';
import { ApiError } from '../core/api.js';
import { getCatalogOptions } from '../core/catalog.js';
import {
	alert,
	button,
	card,
	chip,
	emptyState,
	field,
	iconButton,
	input,
	pageHeader,
	select,
	setBusy,
	toggle,
} from '../ui/components.js';
import { productTabs } from './product-tabs.js';
import { confirmDialog } from '../ui/modal.js';

/**
 * The product id in a path like `/products/12/options`.
 *
 * @param {string} path Current path.
 *
 * @return {number} Product id, or 0.
 */
function productIdFrom( path ) {
	const match = /^\/products\/([1-9]\d*)\/options$/.exec( path );

	return match ? Number( match[ 1 ] ) : 0;
}

export default {
	/**
	 * The page title.
	 *
	 * @param {Object} strings Translated text.
	 *
	 * @return {string} Title.
	 */
	title( strings ) {
		return strings.optionSetsTitle;
	},

	/**
	 * Build the page.
	 *
	 * @param {Object} context View context.
	 *
	 * @return {Promise<Node>} Page content.
	 */
	async render( context ) {
		const { api, strings, router, toasts, shell, signal } = context;
		const productId = productIdFrom( context.path );
		const catalogue = await getCatalogOptions( api, signal );
		const vocabulary = catalogue.attributeVocabulary || [];

		const [ product, payload ] = await Promise.all( [
			api.get( `products/${ productId }`, {}, { signal } ),
			api.get( `products/${ productId }/attributes`, {}, { signal } ),
		] );

		shell.setTitle( product.name || strings.optionSetsTitle );

		// New option sets on a product with variations are meant for them.
		const hasVariations = product.type === 'variable';

		// Which stored list this screen was built from; a save is refused if
		// the list changed since, rather than removing what was added.
		let version = payload.version || '';

		// A working copy. Nothing reaches the store until Save is pressed.
		let draft = ( payload.attributes || [] ).map( ( attribute ) => ( {
			...attribute,
			options: attribute.options.map( ( option ) => ( { ...option } ) ),
		} ) );

		const listSlot = el( 'div', { class: 'kzsm-stack' } );
		const noticeSlot = el( 'div' );
		const saveButton = button( {
			label: strings.saveOptionSets,
			variant: 'primary',
			onClick: () => save(),
		} );

		/*
		 * What the list was when it was loaded or last saved, so the bar can
		 * say whether anything is waiting to be saved, and leaving can ask.
		 */
		const snapshot = () =>
			JSON.stringify(
				draft.map( ( attribute ) => [
					attribute.name,
					attribute.options.map( ( option ) => option.value ),
					Boolean( attribute.visible ),
					Boolean( attribute.variation ),
				] )
			);

		let saved = snapshot();
		const stateDot = el( 'span', { class: 'kzsm-dot kzsm-dot--saved' } );
		const stateText = el( 'span', {}, strings.allChangesSaved );
		const isDirty = () => snapshot() !== saved;

		/**
		 * Say whether the list holds unsaved changes.
		 */
		const refreshState = () => {
			const dirty = isDirty();

			stateDot.className = `kzsm-dot kzsm-dot--${ dirty ? 'unsaved' : 'saved' }`;
			stateText.textContent = dirty ? strings.unsavedChanges : strings.allChangesSaved;
		};

		/**
		 * Values a shared set may still be given, as select choices.
		 *
		 * @param {Object} attribute The set being edited.
		 *
		 * @return {Array} Choices.
		 */
		const remainingValues = ( attribute ) => {
			const known = vocabulary.find( ( entry ) => entry.name === attribute.name );

			if ( ! known ) {
				return [];
			}

			const taken = attribute.options.map( ( option ) => option.value );

			return known.options.filter( ( option ) => ! taken.includes( option.value ) );
		};

		/**
		 * Redraw the whole list.
		 */
		const draw = () => {
			if ( draft.length === 0 ) {
				replaceChildren(
					listSlot,
					card( {
						body: emptyState( {
							iconName: 'filter',
							title: strings.noOptionSetsTitle,
							text: strings.noOptionSetsText,
						} ),
					} )
				);
			} else {
				replaceChildren( listSlot, draft.map( ( attribute, index ) => drawOne( attribute, index ) ) );
			}

			refreshState();

			listSlot.appendChild( addControls() );
		};

		/**
		 * One option set.
		 *
		 * @param {Object} attribute The set.
		 * @param {number} index     Its position.
		 *
		 * @return {Node} Card.
		 */
		const drawOne = ( attribute, index ) => {
			const chips = el(
				'div',
				{ class: 'kzsm-chips' },
				attribute.options.map( ( option ) =>
					chip( {
						label: option.label,
						removeLabel: sprintf( strings.removeValue, option.label ),
						onRemove: () => {
							attribute.options = attribute.options.filter( ( entry ) => entry.value !== option.value );
							draw();
						},
					} )
				)
			);

			const valueControl = attribute.taxonomy
				? sharedValueControl( attribute )
				: ownValueControl( attribute );

			return card( {
				title: attribute.label,
				actions: iconButton( {
					label: sprintf( strings.removeOptionSet, attribute.label ),
					iconName: 'trash',
					onClick: async () => {
						const confirmed = await confirmDialog( {
							title: sprintf( strings.removeOptionSet, attribute.label ),
							text: strings.removeOptionSetText,
							confirmLabel: strings.remove,
							cancelLabel: strings.cancel,
							destructive: true,
						} );

						if ( confirmed ) {
							draft = draft.filter( ( entry, position ) => position !== index );
							draw();
						}
					},
				} ),
				body: el(
					'div',
					{ class: 'kzsm-fieldset' },
					el(
						'p',
						{ class: 'kzsm-help' },
						attribute.taxonomy ? strings.sharedOptionSetHelp : strings.ownOptionSetHelp
					),
					chips,
					valueControl,
					toggle( {
						id: `kzsm-visible-${ index }`,
						label: strings.showOnProductPage,
						checked: Boolean( attribute.visible ),
						onChange: ( on ) => {
							attribute.visible = on;
							refreshState();
						},
					} ),
					/*
					 * Only a product with variations uses this. On a simple
					 * product it changes nothing a customer sees, so it is not
					 * offered — and whatever is stored is sent back untouched.
					 */
					hasVariations
						? toggle( {
							id: `kzsm-variation-${ index }`,
							label: strings.usedForVariations,
							description: strings.usedForVariationsHelp,
							checked: Boolean( attribute.variation ),
							onChange: ( on ) => {
								attribute.variation = on;
								refreshState();
							},
						} )
						: null
				),
			} );
		};

		/**
		 * A dropdown of the store's remaining values for a shared set.
		 *
		 * Deliberately not a text box. Typing a new value here would add it to
		 * a list the whole catalogue draws on, and the endpoint refuses it, so
		 * offering the box at all would be offering something that cannot work.
		 *
		 * @param {Object} attribute The set.
		 *
		 * @return {Node} Control.
		 */
		const sharedValueControl = ( attribute ) => {
			const remaining = remainingValues( attribute );

			if ( remaining.length === 0 ) {
				return el( 'p', { class: 'kzsm-help' }, strings.allSharedValuesUsed );
			}

			const control = select( {
				id: `kzsm-add-value-${ attribute.name }`,
				value: '',
				choices: [ { value: '', label: strings.addValue } ].concat( remaining ),
				onChange: ( value ) => {
					const chosen = remaining.find( ( option ) => option.value === value );

					if ( chosen ) {
						attribute.options.push( { ...chosen } );
						draw();
					}
				},
			} );

			return field( {
				id: `kzsm-add-value-${ attribute.name }`,
				label: strings.addValue,
				control,
			} );
		};

		/**
		 * A text box for a set that belongs to this product alone.
		 *
		 * @param {Object} attribute The set.
		 *
		 * @return {Node} Control.
		 */
		const ownValueControl = ( attribute ) => {
			const control = input( {
				id: `kzsm-add-value-${ attribute.name.replace( /[^A-Za-z0-9]/g, '-' ) }`,
				placeholder: strings.addValuePlaceholder,
				autocomplete: 'off',
			} );

			const commit = () => {
				const value = control.value.trim();

				control.value = '';

				if ( ! value || attribute.options.some( ( option ) => option.value === value ) ) {
					return;
				}

				attribute.options.push( { value, label: value } );
				draw();
			};

			control.addEventListener( 'keydown', ( event ) => {
				if ( event.key === 'Enter' || event.key === ',' ) {
					event.preventDefault();
					commit();
				}
			} );

			control.addEventListener( 'blur', commit );

			return field( {
				id: control.id,
				label: strings.addValue,
				control,
				help: strings.addValueHelp,
			} );
		};

		/**
		 * The controls for adding a new option set.
		 *
		 * @return {Node} Card.
		 */
		const addControls = () => {
			const used = draft.map( ( attribute ) => attribute.name );
			const available = vocabulary.filter( ( entry ) => ! used.includes( entry.name ) );

			const chooser = available.length
				? select( {
					id: 'kzsm-add-shared',
					value: '',
					choices: [ { value: '', label: strings.addSharedOptionSet } ].concat(
						available.map( ( entry ) => ( { value: entry.name, label: entry.label } ) )
					),
					onChange: ( value ) => {
						const chosen = available.find( ( entry ) => entry.name === value );

						if ( ! chosen ) {
							return;
						}

						draft.push( {
							id: chosen.id,
							name: chosen.name,
							label: chosen.label,
							taxonomy: true,
							position: draft.length,
							visible: true,
							variation: hasVariations,
							options: [],
						} );
						draw();
					},
				} )
				: null;

			const ownName = input( {
				id: 'kzsm-own-name',
				placeholder: strings.ownOptionSetPlaceholder,
				autocomplete: 'off',
			} );

			const addOwn = () => {
				const name = ownName.value.trim();

				if ( ! name ) {
					return;
				}

				if ( draft.some( ( attribute ) => attribute.label.toLowerCase() === name.toLowerCase() ) ) {
					toasts.error( strings.optionSetAlreadyThere );

					return;
				}

				ownName.value = '';
				draft.push( {
					id: 0,
					name,
					label: name,
					taxonomy: false,
					position: draft.length,
					visible: true,
					variation: hasVariations,
					options: [],
				} );
				draw();
			};

			return card( {
				title: strings.addOptionSet,
				body: el(
					'div',
					{ class: 'kzsm-fieldset' },
					chooser
						? field( { id: 'kzsm-add-shared', label: strings.addSharedOptionSet, control: chooser, help: strings.addSharedOptionSetHelp } )
						: null,
					field( {
						id: 'kzsm-own-name',
						label: strings.addOwnOptionSet,
						control: ownName,
						help: strings.addOwnOptionSetHelp,
					} ),
					button( { label: strings.add, variant: 'secondary', iconName: 'plus', onClick: addOwn } )
				),
			} );
		};

		/**
		 * Send the whole list.
		 */
		const save = async () => {
			replaceChildren( noticeSlot );
			setBusy( saveButton, true );

			try {
				const result = await api.patch( `products/${ productId }/attributes`, {
					attributes: draft.map( ( attribute ) => ( {
						name: attribute.name,
						options: attribute.options.map( ( option ) => option.value ),
						visible: attribute.visible,
						variation: attribute.variation,
					} ) ),
					version,
				} );

				version = result.version || '';
				draft = ( result.attributes || [] ).map( ( attribute ) => ( {
					...attribute,
					options: attribute.options.map( ( option ) => ( { ...option } ) ),
				} ) );

				saved = snapshot();
				draw();
				toasts.success( strings.optionSetsSaved );
			} catch ( error ) {
				/*
				 * A refusal here is usually the one that matters: an option set
				 * the variations are built from cannot be taken away, and the
				 * message names it. It goes on the page rather than in a toast
				 * because it needs reading, not glancing at.
				 */
				const message = error instanceof ApiError && error.message ? error.message : strings.genericError;

				replaceChildren(
					noticeSlot,
					alert( { tone: 'warning', title: strings.couldNotSave, text: message } )
				);
			} finally {
				setBusy( saveButton, false );
			}
		};

		draw();

		router.setGuard( async () => {
			if ( ! isDirty() ) {
				return true;
			}

			return confirmDialog( {
				title: strings.leaveWithoutSavingTitle,
				text: strings.leaveWithoutSavingText,
				confirmLabel: strings.leaveWithoutSaving,
				cancelLabel: strings.keepEditing,
				destructive: true,
			} );
		} );

		return el(
			'div',
			{ class: 'kzsm-page' },
			pageHeader( {
				back: { label: strings.backToProduct, href: router.href( `/products/${ productId }` ), path: `/products/${ productId }` },
				title: product.name || strings.optionSetsTitle,
				subtitle: hasVariations ? strings.optionSetsVariableHelp : strings.optionSetsSimpleHelp,
				/*
				 * A product that has no variations yet is being set up, and
				 * creating them is the next step, so it is offered here.
				 */
				actions: hasVariations && ! product.variationCount
					? button( {
						label: strings.nextCreateVariations,
						variant: 'secondary',
						iconName: 'arrow-right',
						href: router.href( `/products/${ productId }/variations` ),
						path: `/products/${ productId }/variations`,
					} )
					: null,
			} ),
			productTabs( context, product, 'options' ),
			noticeSlot,
			listSlot,
			el(
				'div',
				{ class: 'kzsm-savebar' },
				el( 'span', { class: 'kzsm-savebar__state', role: 'status' }, stateDot, stateText ),
				saveButton
			)
		);
	},
};
