/**
 * The coupon editor.
 *
 * Diffs against the record it loaded and sends only what changed, the same
 * contract the product editor keeps, for the same reason: a coupon carries
 * settings this screen shows and settings it does not, and a save must leave
 * the second kind alone.
 *
 * Two things about coupon codes are worth saying on screen rather than leaving
 * somebody to discover. WooCommerce stores every code in lower case, so SUMMER20
 * comes back as summer20 — customers can still type it either way, because their
 * input goes through the same conversion. And two coupons may not share a code:
 * WooCommerce would resolve the clash by date and the older one would quietly
 * stop working, so the editor refuses instead.
 */

import { el, replaceChildren } from '../core/dom.js';
import { sprintf } from '../core/format.js';
import { ApiError } from '../core/api.js';
import {
	alert,
	badge,
	button,
	card,
	checkbox,
	chip,
	disclosure,
	field,
	input,
	inputGroup,
	pageHeader,
	reveal,
	select,
	setBusy,
	setFieldError,
	textarea,
	toggle,
	updatePageHeader,
} from '../ui/components.js';
import { confirmDialog } from '../ui/modal.js';
import { getCatalogOptions } from '../core/catalog.js';
import { listPicker, productPicker } from '../ui/picker.js';

/** The fields this editor manages. Nothing outside this list is ever sent. */
const EDITABLE = [
	'code',
	'description',
	'discountType',
	'amount',
	'expiresOn',
	'freeShipping',
	'individualUse',
	'excludeSaleItems',
	'minimumAmount',
	'maximumAmount',
	'usageLimit',
	'usageLimitPerUser',
	'limitUsageToXItems',
	'emailRestrictions',

	/*
	 * The four restriction lists. They were left out while there was no way to
	 * edit them, which was right then and a silent bug the moment a picker
	 * existed: the chips appeared, the screen said "All changes saved", and
	 * pressing Save sent nothing at all.
	 */
	'products',
	'excludedProducts',
	'categories',
	'excludedCategories',
];

/**
 * Whether two values are the same for diffing purposes.
 *
 * @param {*} a First value.
 * @param {*} b Second value.
 *
 * @return {boolean} True when they match.
 */
function same( a, b ) {
	if ( Array.isArray( a ) && Array.isArray( b ) ) {
		return a.length === b.length && a.every( ( value, index ) => String( value ) === String( b[ index ] ) );
	}

	return String( a ?? '' ) === String( b ?? '' );
}

/**
 * A code nobody has to think up: eight characters, with none of the letters
 * and digits a customer reading it off a card could mistake for another
 * (no 0 and O, no 1, I and L).
 *
 * @return {string} Code.
 */
function generatedCode() {
	const alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
	const values = new Uint32Array( 8 );

	window.crypto.getRandomValues( values );

	return Array.from( values, ( value ) => alphabet[ value % alphabet.length ] ).join( '' );
}

export default {
	/**
	 * The page title.
	 *
	 * @param {Object} strings Translated text.
	 * @param {string} path    Current path.
	 *
	 * @return {string} Title.
	 */
	title( strings, path ) {
		return String( path || '' ).endsWith( '/new' ) ? strings.addCouponTitle : strings.editCouponTitle;
	},

	/**
	 * Build the page.
	 *
	 * @param {Object} context View context.
	 *
	 * @return {Promise<Node>} Page content.
	 */
	async render( context ) {
		const { api, strings, router, shell, toasts, signal, path } = context;
		const isNew = path.endsWith( '/new' );
		const options = await api.get( 'coupons/options', {}, { signal } );

		/*
		 * The categories the shop already has, shared with every other screen
		 * that needs them rather than fetched again here.
		 */
		const catalogue = await getCatalogOptions( api, signal );
		const currency = ( context.bootstrap.currency && context.bootstrap.currency.symbol ) || '';

		let baseline;

		if ( isNew ) {
			baseline = { ...options.blank };
		} else {
			const id = Number.parseInt( path.split( '/' )[ 2 ], 10 );

			baseline = await api.get( `coupons/${ id }`, {}, { signal } );
		}

		const draft = {};

		EDITABLE.forEach( ( key ) => {
			draft[ key ] = Array.isArray( baseline[ key ] ) ? baseline[ key ].slice() : baseline[ key ];
		} );

		/**
		 * Whether the code still works, in the words the list uses.
		 *
		 * @param {Object} record Coupon record.
		 *
		 * @return {Node} Badge.
		 */
		function couponState( record ) {
			if ( record.isExpired ) {
				return badge( strings.pastItsDate, '', true );
			}

			if ( record.isUsedUp ) {
				return badge( strings.usedUp, '', true );
			}

			return badge( strings.stillRunning, 'success', false, { quiet: true } );
		}

		/**
		 * The line under the code: its kind, and how often it has been used.
		 *
		 * @param {Object} record Coupon record.
		 *
		 * @return {string} Line.
		 */
		function metaLine( record ) {
			return [ record.typeLabel, sprintf( strings.timesUsedSoFar, record.usageCount ) ].filter( Boolean ).join( ' · ' );
		}

		const controls = {};
		const busy = { saving: false };
		const conflictSlot = el( 'div' );
		const stateDot = el( 'span', { class: 'kzsm-dot kzsm-dot--saved' } );
		const stateText = el( 'span', {} );
		const stateNode = el( 'span', { class: 'kzsm-savebar__state', role: 'status' }, stateDot, stateText );

		if ( ! isNew ) {
			shell.setTitle( baseline.code );
		}

		/**
		 * Reflect the form's state in the save bar.
		 */
		const isDirty = () => EDITABLE.some( ( key ) => ! same( draft[ key ], baseline[ key ] ) );

		const refreshState = () => {
			if ( busy.saving ) {
				return;
			}

			const dirty = isDirty();

			// A coupon that does not exist yet has nothing saved to speak of.
			if ( isNew && ! dirty ) {
				stateDot.className = 'kzsm-dot';
				stateText.textContent = strings.notSavedYet;

				return;
			}

			stateDot.className = `kzsm-dot kzsm-dot--${ dirty ? 'unsaved' : 'saved' }`;
			stateText.textContent = dirty ? strings.unsavedChanges : strings.allChangesSaved;
		};

		/**
		 * Say that a save is running, or that it failed.
		 *
		 * @param {string} which `saving` or `failed`.
		 */
		const showSaveState = ( which ) => {
			stateDot.className = `kzsm-dot kzsm-dot--${ 'saving' === which ? 'saving' : 'error' }`;
			stateText.textContent = 'saving' === which ? strings.savingState : strings.saveFailedState;
		};

		/**
		 * Record a change.
		 *
		 * @param {string} key   Field key.
		 * @param {*}      value New value.
		 */
		const change = ( key, value ) => {
			draft[ key ] = value;
			refreshState();
		};

		/**
		 * Build a text-like control bound to a field.
		 *
		 * @param {string} key     Field key.
		 * @param {Object} attrs   Input attributes.
		 *
		 * @return {HTMLElement} Control.
		 */
		const bind = ( key, attrs = {} ) => {
			const control = input( { id: `kzsm-${ key }`, value: draft[ key ] ?? '', ...attrs } );

			control.addEventListener( 'input', () => change( key, control.value ) );
			controls[ key ] = control;

			return control;
		};

		/*
		 * A usage limit of zero means there is none. Shown as 0 it read as
		 * "can be used 0 times", so it is shown empty with "No limit" in its
		 * place, and emptying the box puts the zero back rather than counting
		 * as a change.
		 */
		const bindLimit = ( key ) => {
			const control = input( {
				id: `kzsm-${ key }`,
				value: Number( draft[ key ] ) > 0 ? draft[ key ] : '',
				type: 'number',
				min: '0',
				step: '1',
				placeholder: strings.noLimit,
			} );

			control.addEventListener( 'input', () => change( key, '' === control.value ? 0 : control.value ) );
			controls[ key ] = control;

			return control;
		};

		const codeControl = bind( 'code', { autocomplete: 'off', spellcheck: 'false', class: 'kzsm-input kzsm-code' } );

		/**
		 * The amount box, with the unit the chosen kind of discount uses.
		 *
		 * Rebuilt rather than relabelled when the kind changes, because the
		 * unit sits inside the control group and the help text under it.
		 * Returns the node without touching the outer reference, so the caller
		 * decides when to swap it.
		 *
		 * @return {Node} Field.
		 */
		const buildAmountField = () => {
			const control = input( { id: 'kzsm-amount', value: draft.amount ?? '', inputmode: 'decimal', autocomplete: 'off' } );

			control.addEventListener( 'input', () => change( 'amount', control.value ) );
			controls.amount = control;

			return field( {
				id: 'kzsm-amount',
				label: strings.discountAmount,
				control: 'percent' === draft.discountType
					? inputGroup( '%', control )
					: inputGroup( currency, control ),
				help: 'percent' === draft.discountType ? strings.percentHelp : strings.fixedHelp,
			} );
		};

		let amountField = buildAmountField();

		const typeControl = select( {
			id: 'kzsm-discountType',
			value: draft.discountType,
			choices: options.discountTypes,
			onChange: ( value ) => {
				change( 'discountType', value );

				const rebuilt = buildAmountField();

				amountField.replaceWith( rebuilt );
				amountField = rebuilt;
			},
		} );

		controls.discountType = typeControl;

		const emailBox = textarea( {
			id: 'kzsm-emailRestrictions',
			rows: 3,
			value: ( draft.emailRestrictions || [] ).join( '\n' ),
		} );

		emailBox.addEventListener( 'input', () => {
			change(
				'emailRestrictions',
				emailBox.value
					.split( /[\n,]/ )
					.map( ( entry ) => entry.trim() )
					.filter( Boolean )
			);
		} );

		controls.emailRestrictions = emailBox;

		const basicsCard = card( {
			title: strings.couponBasics,
			body: el(
				'div',
				{ class: 'kzsm-fieldset' },
				field( {
					id: 'kzsm-code',
					label: strings.couponCode,
					control: isNew
						? el(
							'div',
							{ class: 'kzsm-input-row' },
							codeControl,
							button( {
								label: strings.generateCode,
								variant: 'secondary',
								onClick: () => {
									codeControl.value = generatedCode();
									change( 'code', codeControl.value );
									codeControl.focus();
								},
							} )
						)
						: codeControl,
					help: strings.couponCodeHelp,
				} ),
				field( {
					id: 'kzsm-description',
					label: strings.couponDescription,
					control: ( () => {
						const control = textarea( { id: 'kzsm-description', rows: 2, value: draft.description || '' } );

						control.addEventListener( 'input', () => change( 'description', control.value ) );
						controls.description = control;

						return control;
					} )(),
					help: strings.couponDescriptionHelp,
					optional: true,
					optionalLabel: strings.optionalLabel,
				} ),
				el(
					'div',
					{ class: 'kzsm-field-pair' },
					field( { id: 'kzsm-discountType', label: strings.discountKind, control: typeControl } ),
					amountField
				),
				field( {
					id: 'kzsm-expiresOn',
					label: strings.couponExpires,
					control: bind( 'expiresOn', { type: 'date' } ),
					help: strings.couponExpiresHelp,
					optional: true,
					optionalLabel: strings.optionalLabel,
				} ),
				toggle( {
					id: 'kzsm-freeShipping',
					label: strings.alsoFreeShipping,
					description: strings.alsoFreeShippingHelp,
					checked: Boolean( draft.freeShipping ),
					onChange: ( on ) => change( 'freeShipping', on ),
				} )
			),
		} );

		/**
		 * A product picker bound to one of the coupon's product lists.
		 *
		 * @param {string} key       Draft key holding the ids.
		 * @param {string} namesKey  Payload key holding their names.
		 *
		 * @return {Node} Picker.
		 */
		const productsPicker = ( key, namesKey ) => {
			// The server sends a list of {id, name}; look names up by id, not
			// by position in that list.
			const listed = Array.isArray( baseline[ namesKey ] ) ? baseline[ namesKey ] : [];
			const names = new Map( listed.map( ( entry ) => [ Number( entry.id ), entry.name ] ) );

			return productPicker( {
				id: `kzsm-${ key }-search`,
				context,
				chosen: ( draft[ key ] || [] ).map( ( productId ) => ( {
					id: Number( productId ),
					// A product that has since been deleted still has an id on
					// the coupon; showing it as an id is better than dropping
					// it silently, which would quietly widen the discount.
					label: names.get( Number( productId ) ) || sprintf( strings.productNumber, String( productId ) ),
				} ) ),
				labels: {
					search: strings.searchProducts,
					placeholder: strings.searchProductsPlaceholder,
					empty: strings.noMatchesTitle,
					removeAs: strings.removeFromList,
					none: strings.nothingChosen,
				},
				onChange: ( picked ) => change( key, picked.map( ( entry ) => entry.id ) ),
			} );
		};

		/**
		 * A category picker bound to one of the coupon's category lists.
		 *
		 * @param {string} key Draft key holding the ids.
		 *
		 * @return {Node} Picker.
		 */
		const categoriesPicker = ( key ) =>
			listPicker( {
				id: `kzsm-${ key }-choose`,
				choices: catalogue.categories || [],
				chosen: draft[ key ] || [],
				labels: {
					add: strings.addCategory,
					removeAs: strings.removeFromList,
					none: strings.nothingChosen,
				},
				onChange: ( picked ) => change( key, picked ),
			} );

		/*
		 * How many of the rarer restrictions are in force, so the folded
		 * section says so while it is closed. A discount narrowed to three
		 * products must never look like one that applies to everything.
		 */
		const advancedInUse = [
			draft.individualUse,
			draft.excludeSaleItems,
			( draft.emailRestrictions || [] ).length,
			( draft.products || [] ).length,
			( draft.excludedProducts || [] ).length,
			( draft.categories || [] ).length,
			( draft.excludedCategories || [] ).length,
		].filter( Boolean ).length;

		const restrictionsCard = card( {
			title: strings.whenItApplies,
			body: el(
				'div',
				{ class: 'kzsm-fieldset' },
				el( 'div', { class: 'kzsm-grid kzsm-grid--2' },
					field( {
						id: 'kzsm-minimumAmount',
						label: strings.minimumSpend,
						control: inputGroup( currency, bind( 'minimumAmount', { inputmode: 'decimal', autocomplete: 'off' } ) ),
						optional: true,
						optionalLabel: strings.optionalLabel,
					} ),
					field( {
						id: 'kzsm-maximumAmount',
						label: strings.maximumSpend,
						control: inputGroup( currency, bind( 'maximumAmount', { inputmode: 'decimal', autocomplete: 'off' } ) ),
						optional: true,
						optionalLabel: strings.optionalLabel,
					} )
				),
				disclosure( {
					id: 'kzsm-more-restrictions',
					title: strings.moreRestrictions,
					summary: advancedInUse > 0 ? sprintf( strings.restrictionsInUse, String( advancedInUse ) ) : strings.moreRestrictionsHelp,
					open: advancedInUse > 0,
					body: el(
						'div',
						{ class: 'kzsm-fieldset' },
						checkbox( {
							id: 'kzsm-individualUse',
							label: strings.individualUse,
							description: strings.individualUseHelp,
							checked: Boolean( draft.individualUse ),
							onChange: ( on ) => change( 'individualUse', on ),
						} ),
						checkbox( {
							id: 'kzsm-excludeSaleItems',
							label: strings.excludeSaleItems,
							description: strings.excludeSaleItemsHelp,
							checked: Boolean( draft.excludeSaleItems ),
							onChange: ( on ) => change( 'excludeSaleItems', on ),
						} ),
						field( {
							id: 'kzsm-emailRestrictions',
							label: strings.onlyTheseCustomers,
							control: emailBox,
							help: strings.onlyTheseCustomersHelp,
							optional: true,
							optionalLabel: strings.optionalLabel,
						} ),

						/*
						 * These four were stored and read back untouched because there
						 * was no way to show them, which meant a discount limited to a
						 * few products could only be finished in wp-admin. They are the
						 * same four fields the writer has always accepted.
						 */
						field( {
							id: 'kzsm-products-search',
							label: strings.onlyTheseProducts,
							control: productsPicker( 'products', 'productNames' ),
							help: strings.onlyTheseProductsHelp,
							optional: true,
							optionalLabel: strings.optionalLabel,
						} ),
						field( {
							id: 'kzsm-excludedProducts-search',
							label: strings.notTheseProducts,
							control: productsPicker( 'excludedProducts', 'excludedProductNames' ),
							help: strings.notTheseProductsHelp,
							optional: true,
							optionalLabel: strings.optionalLabel,
						} ),
						field( {
							id: 'kzsm-categories-choose',
							label: strings.onlyTheseCategories,
							control: categoriesPicker( 'categories' ),
							help: strings.onlyTheseCategoriesHelp,
							optional: true,
							optionalLabel: strings.optionalLabel,
						} ),
						field( {
							id: 'kzsm-excludedCategories-choose',
							label: strings.notTheseCategories,
							control: categoriesPicker( 'excludedCategories' ),
							help: strings.notTheseCategoriesHelp,
							optional: true,
							optionalLabel: strings.optionalLabel,
						} )
					),
				} )
			),
		} );

		const limitsCard = card( {
			title: strings.howOftenItWorks,
			body: el(
				'div',
				{ class: 'kzsm-fieldset' },
				field( {
					id: 'kzsm-usageLimit',
					label: strings.usageLimit,
					control: bindLimit( 'usageLimit' ),
					help: strings.usageLimitHelp,
					optional: true,
					optionalLabel: strings.optionalLabel,
				} ),
				field( {
					id: 'kzsm-usageLimitPerUser',
					label: strings.usageLimitPerUser,
					control: bindLimit( 'usageLimitPerUser' ),
					help: strings.usageLimitPerUserHelp,
					optional: true,
					optionalLabel: strings.optionalLabel,
				} ),
				field( {
					id: 'kzsm-limitUsageToXItems',
					label: strings.limitToItems,
					control: bind( 'limitUsageToXItems', { type: 'number', min: '0', step: '1' } ),
					help: strings.limitToItemsHelp,
					optional: true,
					optionalLabel: strings.optionalLabel,
				} )
			),
		} );

		/**
		 * Clear every field error currently shown.
		 */
		const clearErrors = () => {
			form.querySelectorAll( '.kzsm-field' ).forEach( ( node ) => setFieldError( node, '' ) );
			replaceChildren( conflictSlot );
		};

		/**
		 * Save the coupon.
		 */
		const save = async () => {
			if ( busy.saving ) {
				return;
			}

			busy.saving = true;
			setBusy( saveButton, true );
			showSaveState( 'saving' );
			clearErrors();

			let failed = false;

			try {
				let saved;

				if ( isNew ) {
					const body = {};

					EDITABLE.forEach( ( key ) => {
						body[ key ] = draft[ key ];
					} );

					saved = await api.post( 'coupons', body );
					toasts.success( strings.couponCreated );
					router.navigate( `/coupons/${ saved.id }`, { replace: true, force: true } );

					return;
				}

				const changes = { version: baseline.version };

				EDITABLE.forEach( ( key ) => {
					if ( ! same( draft[ key ], baseline[ key ] ) ) {
						changes[ key ] = draft[ key ];
					}
				} );

				if ( Object.keys( changes ).length === 1 ) {
					return;
				}

				saved = await api.patch( `coupons/${ baseline.id }`, changes );

				baseline = saved;
				EDITABLE.forEach( ( key ) => {
					draft[ key ] = Array.isArray( saved[ key ] ) ? saved[ key ].slice() : saved[ key ];
				} );

				/*
				 * WooCommerce lowercases the code on the way in, so the box is
				 * put back to what was actually stored rather than left showing
				 * what was typed.
				 */
				codeControl.value = saved.code;
				emailBox.value = ( saved.emailRestrictions || [] ).join( '\n' );

				shell.setTitle( saved.code );
				updatePageHeader( header, { title: saved.code, status: couponState( saved ), subtitle: metaLine( saved ) } );
				toasts.success( strings.couponSaved );
			} catch ( error ) {
				/*
				 * The coupon was stored, and only reading it back to show it
				 * failed. Left on this form, a new coupon would be sent again
				 * and an edited one would still say it was unsaved, so the
				 * person is taken to what was stored: the list for a new
				 * coupon, whose id the answer does not carry, or the coupon
				 * itself, read afresh.
				 */
				if ( error instanceof ApiError && error.code === 'kzsm_saved_not_shown' ) {
					toasts.success( isNew ? strings.couponCreated : strings.couponSaved );
					router.navigate( isNew ? '/coupons' : `/coupons/${ baseline.id }`, { replace: true, force: true } );

					return;
				}

				failed = true;

				if ( error instanceof ApiError && error.status === 409 ) {
					replaceChildren(
						conflictSlot,
						alert( { tone: 'warning', title: strings.couponConflictTitle, text: error.message } )
					);

					return;
				}

				if ( error instanceof ApiError && Object.keys( error.fields ).length > 0 ) {
					let focused = false;

					Object.keys( error.fields ).forEach( ( key ) => {
						const control = controls[ key ];
						const node = control && control.isConnected ? control.closest( '.kzsm-field' ) : null;

						if ( node ) {
							// A field folded away with the rarer restrictions is opened to show its error.
							reveal( node );
							setFieldError( node, error.fields[ key ] );

							if ( ! focused ) {
								control.focus();
								focused = true;
							}
						} else {
							replaceChildren(
								conflictSlot,
								alert( { tone: 'danger', title: strings.checkFields, text: error.fields[ key ] } )
							);
						}
					} );

					toasts.error( strings.checkFields );

					return;
				}

				toasts.error( error.message || strings.genericError );
			} finally {
				busy.saving = false;
				setBusy( saveButton, false );

				if ( failed ) {
					showSaveState( 'failed' );
				} else {
					refreshState();
				}
			}
		};

		/**
		 * Move this coupon to the trash.
		 */
		const trash = async () => {
			const confirmed = await confirmDialog( {
				title: sprintf( strings.removeCoupon, baseline.code ),
				text: baseline.usageCount > 0 ? strings.removeUsedCouponText : strings.removeCouponText,
				confirmLabel: strings.remove,
				cancelLabel: strings.cancel,
				destructive: true,
			} );

			if ( ! confirmed ) {
				return;
			}

			try {
				await api.request( `coupons/${ baseline.id }`, { method: 'DELETE' } );
				toasts.success( strings.couponRemoved );
				router.navigate( '/coupons', { force: true } );
			} catch ( error ) {
				toasts.error( error.message || strings.genericError );
			}
		};

		const saveButton = button( {
			label: isNew ? strings.createCoupon : strings.saveChanges,
			variant: 'primary',
			onClick: () => save(),
		} );

		const form = el(
			'form',
			{
				class: 'kzsm-editor',
				onSubmit: ( event ) => {
					event.preventDefault();
					save();
				},
			},
			el(
				'div',
				{ class: 'kzsm-editor__main' },
				conflictSlot,
				baseline.isExpired ? alert( { tone: 'warning', title: strings.pastItsDate, text: strings.expiredCouponHelp } ) : null,
				baseline.isUsedUp ? alert( { tone: 'warning', title: strings.usedUp, text: strings.usedUpCouponHelp } ) : null,
				basicsCard,
				restrictionsCard
			),
			el( 'div', { class: 'kzsm-editor__side' }, limitsCard )
		);

		refreshState();

		const savebar = el(
			'div',
			{ class: 'kzsm-savebar' },
			stateNode,
			! isNew && baseline.capabilities.canDelete
				? button( { label: strings.moveToTrash, variant: 'danger-quiet', iconName: 'trash', onClick: () => trash() } )
				: null,
			saveButton
		);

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

		const header = pageHeader( {
			back: { label: strings.backToCoupons, href: router.href( '/coupons' ), path: '/coupons' },
			title: isNew ? strings.addCouponTitle : baseline.code,
			status: isNew ? null : couponState( baseline ),
			subtitle: isNew ? strings.addCouponSubtitle : metaLine( baseline ),
		} );

		return el( 'div', { class: 'kzsm-page' }, header, form, savebar );
	},
};
