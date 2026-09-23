/**
 * The variations a product comes in.
 *
 * Each variation is edited in place and saved on its own. A screen with twenty
 * variations and one Save button is a screen where a mistake in one row loses
 * the work in the other nineteen, and where nothing tells you which row the
 * error came from. So each row saves itself, reports its own errors, and
 * carries its own version token — a variation's stock can move through a sale
 * while this screen is open, and a save built on the older number would undo it.
 */

import { el, icon, replaceChildren } from '../core/dom.js';
import { sprintf } from '../core/format.js';
import { ApiError } from '../core/api.js';
import { getCatalogOptions } from '../core/catalog.js';
import {
	alert,
	badge,
	button,
	card,
	emptyState,
	field,
	input,
	inputGroup,
	section,
	select,
	setBusy,
	setFieldError,
	textarea,
	toggle,
} from '../ui/components.js';
import { confirmDialog } from '../ui/modal.js';
import { pickImages } from '../ui/media-picker.js';
import { buildCustomFields, setCustomFieldError } from './custom-fields.js';

const EDITABLE = [
	'enabled',
	'sku',
	'regularPrice',
	'salePrice',
	'saleFrom',
	'saleTo',
	'manageStock',
	'stockQuantity',
	'stockStatus',
	'backorders',
	'lowStockAmount',
	'description',
	'imageId',
];

/**
 * The product id in a path like `/products/12/variations`.
 *
 * @param {string} path Current path.
 *
 * @return {number} Product id, or 0.
 */
function productIdFrom( path ) {
	const match = /^\/products\/([1-9]\d*)\/variations$/.exec( path );

	return match ? Number( match[ 1 ] ) : 0;
}

/**
 * Whether two values are the same for diffing purposes.
 *
 * @param {*} a First value.
 * @param {*} b Second value.
 *
 * @return {boolean} True when they match.
 */
function same( a, b ) {
	return String( a ?? '' ) === String( b ?? '' );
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
		return strings.variationsTitle;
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
		const currency = ( context.bootstrap.currency && context.bootstrap.currency.symbol ) || '';
		const productId = productIdFrom( context.path );
		const catalogue = await getCatalogOptions( api, signal );

		const [ product, listed ] = await Promise.all( [
			api.get( `products/${ productId }`, {}, { signal } ),
			api.request( `products/${ productId }/variations`, { method: 'GET', signal, envelope: true } ),
		] );

		shell.setTitle( product.name || strings.variationsTitle );

		let variations = listed.data || [];
		const meta = listed.meta || {};
		const attributes = ( meta.attributes || [] ).filter( ( attribute ) => attribute.variation );
		const limits = meta.limits || {};

		const listSlot = el( 'div', { class: 'kzsm-stack' } );
		const noticeSlot = el( 'div' );

		// Kept and updated on every redraw, so it still counts after
		// variations are created or deleted.
		const countNode = el( 'p', { class: 'kzsm-toolbar__count', role: 'status' } );

		/**
		 * Reload the list from the server.
		 */
		const reload = async () => {
			const fresh = await api.request( `products/${ productId }/variations`, { method: 'GET', envelope: true } );

			variations = fresh.data || [];
			draw();
		};

		/**
		 * Redraw every row.
		 */
		const draw = () => {
			countNode.textContent = sprintf( strings.variationCount, variations.length, limits.maxVariations || 0 );

			if ( variations.length === 0 ) {
				replaceChildren(
					listSlot,
					card( {
						body: emptyState( {
							iconName: 'products',
							title: strings.noVariationsTitle,
							text: attributes.length ? strings.noVariationsText : strings.noVariationAttributesText,
							action: attributes.length
								? generateButton( strings.createVariations )
								: button( {
									label: strings.manageOptionSets,
									variant: 'secondary',
									href: router.href( `/products/${ productId }/options` ),
									path: `/products/${ productId }/options`,
								} ),
						} ),
					} )
				);

				return;
			}

			replaceChildren( listSlot, variations.map( ( variation ) => row( variation ) ) );
		};

		/**
		 * One editable variation.
		 *
		 * @param {Object} record Variation record.
		 *
		 * @return {Node} Card.
		 */
		const row = ( record ) => {
			const draft = {};

			EDITABLE.forEach( ( key ) => {
				draft[ key ] = record[ key ];
			} );

			let baseline = { ...draft };
			let image = record.image;
			const controls = {};
			const errorSlot = el( 'div' );
			const busy = { saving: false };

			// Every row is on the page at once, so each needs ids of its own.
			const custom = buildCustomFields( context, record, () => markDirty(), { idPrefix: `kzsm-v${ record.id }-cf-` } );
			const customBaseline = { ...( record.customFieldValues || {} ) };

			const saveButton = button( {
				label: strings.saveChanges,
				variant: 'primary',
				onClick: () => save(),
			} );

			const stateNode = el( 'span', { class: 'kzsm-savebar__state' }, strings.allChangesSaved );

			/**
			 * Whether a field is one this row is currently showing.
			 *
			 * A stock field the "count stock" switch has hidden is not sent.
			 * WooCommerce clears the quantity of a variation that counts
			 * nothing, and a variation drawing on its product's stock has no
			 * quantity or availability of its own, so a value typed before the
			 * switch was turned would be refused, or would change nothing.
			 *
			 * @param {string} key Field key.
			 *
			 * @return {boolean} True when the field is on screen.
			 */
			const shown = ( key ) => {
				if ( [ 'stockQuantity', 'backorders', 'lowStockAmount' ].includes( key ) ) {
					return Boolean( draft.manageStock );
				}

				if ( key === 'stockStatus' ) {
					return ! draft.manageStock && ! record.stockFromParent;
				}

				return true;
			};

			/**
			 * The fields that differ from what was loaded and are on screen.
			 *
			 * @return {Array<string>} Field keys.
			 */
			const changedKeys = () =>
				EDITABLE.filter( ( key ) => shown( key ) && ! same( draft[ key ], baseline[ key ] ) );

			/**
			 * Whether this row holds unsaved work.
			 *
			 * @return {boolean} True when something changed.
			 */
			const isDirty = () =>
				changedKeys().length > 0
				|| Object.keys( custom.values ).some( ( key ) => ! custom.isHidden( key ) && ! same( custom.values[ key ], customBaseline[ key ] ) );

			/**
			 * Reflect the row's state in its save bar.
			 */
			const markDirty = () => {
				const dirty = isDirty();

				stateNode.textContent = dirty ? strings.unsavedChanges : strings.allChangesSaved;
				saveButton.disabled = ! dirty || busy.saving;
			};

			/**
			 * Record a change.
			 *
			 * @param {string} key   Field key.
			 * @param {*}      value New value.
			 */
			const change = ( key, value ) => {
				draft[ key ] = value;
				markDirty();
			};

			/**
			 * Build a text-like control bound to a field.
			 *
			 * @param {string} key     Field key.
			 * @param {Object} options Input attributes.
			 *
			 * @return {HTMLElement} Control.
			 */
			const bind = ( key, options = {} ) => {
				const control = input( { id: `kzsm-v${ record.id }-${ key }`, value: draft[ key ] ?? '', ...options } );

				control.addEventListener( 'input', () => change( key, control.value ) );
				controls[ key ] = control;

				return control;
			};

			const imageSlot = el( 'div', { class: 'kzsm-photo' } );

			/**
			 * Redraw this variation's photo and its controls.
			 */
			const drawImage = () => {
				replaceChildren(
					imageSlot,
					image
						? el( 'div', { class: 'kzsm-photo__frame' }, el( 'img', { src: image.preview || image.url, alt: image.alt || '' } ) )
						: el(
							'div',
							{ class: 'kzsm-photo__frame kzsm-photo__frame--empty' },
							icon( 'image' ),
							el( 'span', {}, strings.usesMainPhoto )
						),
					el(
						'div',
						{ class: 'kzsm-photo__actions' },
						button( {
							label: image ? strings.replacePhoto : strings.choosePhoto,
							variant: 'secondary',
							iconName: 'image',
							onClick: async () => {
								const picked = await pickImages( context );

								if ( picked ) {
									image = picked[ 0 ];
									change( 'imageId', image.id );
									drawImage();
								}
							},
						} ),
						image
							? button( {
								label: strings.removePhoto,
								variant: 'ghost',
								iconName: 'close',
								onClick: () => {
									image = null;
									change( 'imageId', 0 );
									drawImage();
								},
							} )
							: null
					)
				);
			};

			drawImage();

			const stockFields = el( 'div' );

			/**
			 * Show the stock controls that actually apply.
			 *
			 * A variation that does not count its own stock while its product
			 * does draws on the product's number, and WooCommerce works its
			 * availability out from that number too. It has nothing of its own
			 * to set, so it shows only where its stock is kept; the switch
			 * above stays, to give it a count of its own.
			 */
			const drawStock = () => {
				if ( ! draft.manageStock && record.stockFromParent ) {
					replaceChildren(
						stockFields,
						alert( { tone: 'info', title: strings.stockFromParentTitle, text: strings.stockFromParentText } )
					);

					return;
				}

				replaceChildren(
					stockFields,
					el(
						'div',
						{ class: 'kzsm-grid kzsm-grid--2' },
						draft.manageStock
							? [
								field( {
									id: `kzsm-v${ record.id }-stockQuantity`,
									label: strings.stockQuantity,
									control: bind( 'stockQuantity', { type: 'number', step: '1' } ),
								} ),
								field( {
									id: `kzsm-v${ record.id }-lowStockAmount`,
									label: strings.lowStockThreshold,
									control: bind( 'lowStockAmount', { type: 'number', step: '1', min: '0' } ),
									optional: true,
									optionalLabel: strings.optionalLabel,
								} ),
								field( {
									id: `kzsm-v${ record.id }-backorders`,
									label: strings.whenOutOfStock,
									control: ( () => {
										const control = select( {
											id: `kzsm-v${ record.id }-backorders`,
											value: draft.backorders,
											choices: catalogue.backorders,
											onChange: ( value ) => change( 'backorders', value ),
										} );

										controls.backorders = control;

										return control;
									} )(),
								} ),
							]
							: field( {
								id: `kzsm-v${ record.id }-stockStatus`,
								label: strings.availability,
								control: ( () => {
									const control = select( {
										id: `kzsm-v${ record.id }-stockStatus`,
										value: draft.stockStatus,
										choices: catalogue.stockStatuses,
										onChange: ( value ) => change( 'stockStatus', value ),
									} );

									controls.stockStatus = control;

									return control;
								} )(),
							} )
					)
				);
			};

			drawStock();

			/**
			 * Save this row alone.
			 */
			const save = async () => {
				if ( busy.saving ) {
					return;
				}

				busy.saving = true;
				setBusy( saveButton, true );
				replaceChildren( errorSlot );
				form.querySelectorAll( '.kzsm-field' ).forEach( ( node ) => setFieldError( node, '' ) );

				// What this save sends, so a change typed while it runs can be
				// told apart when the answer arrives, and kept.
				const copy = ( value ) => ( Array.isArray( value ) ? value.slice() : value );
				const sent = {};
				const sentCustom = {};

				EDITABLE.forEach( ( key ) => {
					sent[ key ] = copy( draft[ key ] );
				} );

				Object.keys( custom.values ).forEach( ( key ) => {
					sentCustom[ key ] = copy( custom.values[ key ] );
				} );

				const body = { version: record.version };

				changedKeys().forEach( ( key ) => {
					body[ key ] = draft[ key ];
				} );

				const customChanges = {};

				Object.keys( custom.values ).forEach( ( key ) => {
					// A field its conditions hide is never sent.
					if ( ! custom.isHidden( key ) && ! same( custom.values[ key ], customBaseline[ key ] ) ) {
						customChanges[ key ] = custom.values[ key ];
					}
				} );

				if ( Object.keys( customChanges ).length > 0 ) {
					body.customFields = customChanges;
				}

				try {
					const saved = await api.patch( `products/${ productId }/variations/${ record.id }`, body );

					Object.assign( record, saved );

					/*
					 * What was stored becomes the baseline, and the value shown,
					 * so a value the store tidied does not leave the row
					 * unsaved. A field changed again while the save ran keeps
					 * the new value, and still counts as a change.
					 */
					baseline = {};
					EDITABLE.forEach( ( key ) => {
						baseline[ key ] = copy( saved[ key ] );

						if ( same( draft[ key ], sent[ key ] ) ) {
							draft[ key ] = copy( saved[ key ] );
						}
					} );
					const storedCustom = saved.customFieldValues || {};

					Object.keys( custom.values ).forEach( ( key ) => {
						// Not read back: kept as sent, or as it was, as the
						// product editor does, rather than taken as empty.
						if ( saved.customFieldsUnavailable || ! Object.prototype.hasOwnProperty.call( storedCustom, key ) ) {
							if ( Object.prototype.hasOwnProperty.call( customChanges, key ) ) {
								customBaseline[ key ] = copy( customChanges[ key ] );
							}

							return;
						}

						const stored = storedCustom[ key ];

						customBaseline[ key ] = copy( stored );

						if ( undefined !== stored && ! custom.isHidden( key ) && same( custom.values[ key ], sentCustom[ key ] ) && ! same( custom.values[ key ], stored ) ) {
							custom.show( key, copy( stored ) );
						}
					} );

					if ( saved.customFieldsUnavailable ) {
						replaceChildren( errorSlot, alert( { tone: 'warning', text: strings.customFieldsNotReadBack } ) );
					}

					// Drawn again from what was stored, which is what the
					// variation now counts: its own number, or the product's.
					drawStock();
					markDirty();
					toasts.success( strings.variationSaved );
				} catch ( error ) {
					if ( error instanceof ApiError && error.status === 409 ) {
						// Only a conflict is somebody else's change; another
						// refusal is titled as what it is.
						replaceChildren(
							errorSlot,
							alert( {
								tone: 'warning',
								title: error.code === 'kzsm_variation_conflict' ? strings.variationConflictTitle : strings.couldNotSave,
								text: error.message,
							} )
						);
					} else if (
						error instanceof ApiError
						&& ( Object.keys( error.fields ).length > 0 || Object.keys( ( error.data && error.data.customFields ) || {} ).length > 0 )
					) {
						// Custom field errors arrive under their own key, so a
						// field sharing a name with one of the variation's own
						// is never shown the other's message.
						Object.keys( ( error.data && error.data.customFields ) || {} ).forEach( ( key ) => {
							if ( ! setCustomFieldError( custom.controls, key, error.data.customFields[ key ] ) ) {
								replaceChildren(
									errorSlot,
									alert( { tone: 'danger', title: error.status === 422 ? strings.checkFields : strings.couldNotSave, text: error.data.customFields[ key ] } )
								);
							}
						} );

						Object.keys( error.fields ).forEach( ( key ) => {
							const control = controls[ key ];
							const node = control && control.isConnected ? control.closest( '.kzsm-field' ) : null;

							if ( node ) {
								setFieldError( node, error.fields[ key ] );
							} else if ( ! setCustomFieldError( custom.controls, key, error.fields[ key ] ) ) {
								replaceChildren(
									errorSlot,
									alert( { tone: 'danger', title: strings.checkFields, text: error.fields[ key ] } )
								);
							}
						} );
					} else {
						replaceChildren(
							errorSlot,
							alert( { tone: 'danger', title: strings.couldNotSave, text: error.message || strings.genericError } )
						);
					}
				} finally {
					busy.saving = false;
					setBusy( saveButton, false );
					markDirty();
				}
			};

			/**
			 * Remove this variation.
			 */
			const remove = async () => {
				const confirmed = await confirmDialog( {
					title: strings.removeVariation,
					text: strings.removeVariationText,
					confirmLabel: strings.remove,
					cancelLabel: strings.cancel,
					destructive: true,
				} );

				if ( ! confirmed ) {
					return;
				}

				try {
					await api.request( `products/${ productId }/variations/${ record.id }`, { method: 'DELETE' } );
					toasts.success( strings.variationRemoved );
					await reload();
				} catch ( error ) {
					toasts.error( error.message || strings.genericError );
				}
			};

			const form = el(
				'div',
				{ class: 'kzsm-fieldset' },
				errorSlot,
				el(
					'div',
					{ class: 'kzsm-grid kzsm-grid--2' },
					field( {
						id: `kzsm-v${ record.id }-sku`,
						label: strings.sku,
						control: bind( 'sku', { autocomplete: 'off' } ),
						optional: true,
						optionalLabel: strings.optionalLabel,
					} ),
					field( {
						id: `kzsm-v${ record.id }-regularPrice`,
						label: strings.regularPrice,
						control: inputGroup( currency, bind( 'regularPrice', { inputmode: 'decimal' } ) ),
					} ),
					field( {
						id: `kzsm-v${ record.id }-salePrice`,
						label: strings.salePrice,
						control: inputGroup( currency, bind( 'salePrice', { inputmode: 'decimal' } ) ),
						optional: true,
						optionalLabel: strings.optionalLabel,
					} ),
					field( {
						id: `kzsm-v${ record.id }-saleFrom`,
						label: strings.saleStarts,
						control: bind( 'saleFrom', { type: 'date' } ),
						optional: true,
						optionalLabel: strings.optionalLabel,
					} ),
					field( {
						id: `kzsm-v${ record.id }-saleTo`,
						label: strings.saleEnds,
						control: bind( 'saleTo', { type: 'date' } ),
						optional: true,
						optionalLabel: strings.optionalLabel,
					} )
				),
				toggle( {
					id: `kzsm-v${ record.id }-manageStock`,
					label: strings.trackStock,
					description: strings.trackStockHelp,
					checked: Boolean( draft.manageStock ),
					onChange: ( on ) => {
						change( 'manageStock', on );
						drawStock();
					},
				} ),
				stockFields,
				field( {
					id: `kzsm-v${ record.id }-description`,
					label: strings.variationDescription,
					control: ( () => {
						const control = textarea( {
							id: `kzsm-v${ record.id }-description`,
							value: draft.description || '',
							rows: 3,
						} );

						control.addEventListener( 'input', () => change( 'description', control.value ) );
						controls.description = control;

						return control;
					} )(),
					help: strings.variationDescriptionHelp,
					optional: true,
					optionalLabel: strings.optionalLabel,
				} ),
				imageSlot,
				custom.sections,
				el(
					'div',
					{ class: 'kzsm-savebar kzsm-savebar--inline' },
					stateNode,
					button( { label: strings.remove, variant: 'ghost', iconName: 'trash', onClick: remove } ),
					saveButton
				)
			);

			markDirty();

			return card( {
				title: record.summary || strings.anyCombination,
				actions: el(
					'div',
					{ class: 'kzsm-card__badges' },
					record.enabled ? badge( strings.available, 'success', true ) : badge( strings.unavailable, '', true ),
					toggle( {
						id: `kzsm-v${ record.id }-enabled`,
						label: strings.availableForSale,
						checked: Boolean( draft.enabled ),
						onChange: ( on ) => change( 'enabled', on ),
					} )
				),
				body: form,
			} );
		};

		/**
		 * Create every missing combination.
		 */
		const generating = { busy: false };

		/**
		 * A button that creates the missing variations.
		 *
		 * Marked so every one of them on the screen shows the work and refuses
		 * a second press while it runs.
		 *
		 * @param {string} label Button text.
		 *
		 * @return {HTMLElement} Button.
		 */
		function generateButton( label ) {
			const node = button( { label, variant: 'primary', iconName: 'plus', onClick: () => generate() } );

			node.dataset.kzsmGenerate = '';

			return node;
		}

		const generate = async () => {
			/*
			 * One request at a time. Two at once each work out the missing
			 * combinations before either has saved any, and both create them.
			 */
			if ( generating.busy ) {
				return;
			}

			generating.busy = true;
			document.querySelectorAll( '[data-kzsm-generate]' ).forEach( ( node ) => setBusy( node, true ) );
			replaceChildren( noticeSlot );

			try {
				const result = await api.post( `products/${ productId }/variations/generate`, {} );

				await reload();

				toasts.success(
					result.created > 0
						? ( 1 === Number( result.created ) ? strings.variationsCreatedOne : sprintf( strings.variationsCreated, result.created ) )
						: strings.variationsAlreadyThere
				);
			} catch ( error ) {
				replaceChildren(
					noticeSlot,
					alert( { tone: 'warning', title: strings.couldNotCreate, text: error.message || strings.genericError } )
				);
			} finally {
				generating.busy = false;
				document.querySelectorAll( '[data-kzsm-generate]' ).forEach( ( node ) => setBusy( node, false ) );
			}
		};

		draw();

		const backlink = el(
			'a',
			{ class: 'kzsm-backlink', href: router.href( `/products/${ productId }` ), dataset: { path: `/products/${ productId }` } },
			icon( 'chevron-left', 'kzsm-icon--sm' ),
			strings.backToProduct
		);

		return el(
			'div',
			{ class: 'kzsm-page' },
			backlink,
			noticeSlot,
			el(
				'div',
				{ class: 'kzsm-toolbar' },
				countNode,
				button( {
					label: strings.manageOptionSets,
					variant: 'secondary',
					href: router.href( `/products/${ productId }/options` ),
					path: `/products/${ productId }/options`,
				} ),
				attributes.length
					? generateButton( strings.createMissingVariations )
					: null
			),
			section( { title: strings.variationsTitle, body: listSlot } )
		);
	},
};
