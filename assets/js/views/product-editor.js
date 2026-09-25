/**
 * Product editor.
 *
 * The editor keeps the record it loaded as a baseline and submits only the
 * fields that actually changed. That is the client half of never overwriting
 * data this screen does not manage: a save that only moved the sale price
 * sends only the sale price, so nothing else can be touched even by accident.
 * The server enforces the same rule independently.
 */

import { el, icon, replaceChildren } from '../core/dom.js';
import { sprintf } from '../core/format.js';
import { ApiError } from '../core/api.js';
import { getCatalogOptions, invalidateCatalogOptions } from '../core/catalog.js';
import {
	alert,
	button,
	card,
	checkbox,
	chip,
	emptyState,
	field,
	iconButton,
	input,
	inputGroup,
	pageHeader,
	segmented,
	select,
	setBusy,
	setFieldError,
	textarea,
	toggle,
	updatePageHeader,
} from '../ui/components.js';
import { productStatusBadge } from '../ui/status.js';
import { productTabs } from './product-tabs.js';
import { confirmDialog } from '../ui/modal.js';
import { richText } from '../ui/richtext.js';
import { pickImages, editImageDescription } from '../ui/media-picker.js';
import { buildCustomFields, setCustomFieldError } from './custom-fields.js';

/** The fields this editor manages. Nothing outside this list is ever sent. */
const EDITABLE = [
	'name',
	'status',
	'shortDescription',
	'description',
	'regularPrice',
	'salePrice',
	'saleFrom',
	'saleTo',
	'sku',
	'manageStock',
	'stockQuantity',
	'stockStatus',
	'backorders',
	'lowStockAmount',
	'soldIndividually',
	'categories',
	'tags',
	'imageId',
	'galleryIds',
];

/**
 * Whether the editor currently holds unsaved work.
 *
 * Module scope so the page-unload warning can read it without the editor
 * having to register and tear down a listener on every render.
 */
let unsavedChanges = false;

window.addEventListener( 'beforeunload', ( event ) => {
	if ( ! unsavedChanges ) {
		return;
	}

	// The browser shows its own wording; assigning returnValue is what asks.
	event.preventDefault();
	event.returnValue = '';
} );

const UNORDERED = [ 'categories', 'tags' ];

/**
 * Compare two field values for equality.
 *
 * Whether order counts depends on the field, and getting it wrong is wrong in
 * both directions. Categories and tags are sets: un-ticking a category and
 * ticking it again puts it back at the end of the array, and treating that as
 * a change leaves the editor dirty with nothing to save. The gallery is a
 * sequence: its order is the order customers see the photographs in, so moving
 * one is exactly the change the person just made.
 *
 * @param {*}      a   First value.
 * @param {*}      b   Second value.
 * @param {string} key Field the values belong to.
 *
 * @return {boolean} True when they are the same.
 */
function same( a, b, key = '' ) {
	if ( Array.isArray( a ) && Array.isArray( b ) ) {
		if ( a.length !== b.length ) {
			return false;
		}

		const left = a.map( String );
		const right = b.map( String );

		if ( UNORDERED.includes( key ) ) {
			left.sort();
			right.sort();
		}

		return left.every( ( value, index ) => value === right[ index ] );
	}

	return String( a ?? '' ) === String( b ?? '' );
}

/**
 * The custom fields that differ from the loaded record.
 *
 * Compared by key against what was loaded, exactly as the product's own fields
 * are, so a save carries only what the person actually changed. A field the
 * schema does not mention is not compared and never sent, and neither is one
 * its conditions hide.
 *
 * @param {Object}   values   Current custom field values.
 * @param {Object}   baseline Values as loaded.
 * @param {Function} isHidden Whether a field is hidden by its conditions.
 *
 * @return {Object} Changed custom fields only.
 */
function changedCustomFields( values, baseline, isHidden = () => false ) {
	const changes = {};

	Object.keys( values ).forEach( ( key ) => {
		if ( ! isHidden( key ) && ! same( values[ key ], baseline[ key ], key ) ) {
			changes[ key ] = values[ key ];
		}
	} );

	return changes;
}

/**
 * The fields that differ from the loaded record.
 *
 * @param {Object} draft    Current values.
 * @param {Object} baseline Values as loaded.
 *
 * @return {Object} Changed fields only.
 */
function changedFields( draft, baseline ) {
	const changes = {};

	EDITABLE.forEach( ( key ) => {
		if ( ! same( draft[ key ], baseline[ key ], key ) ) {
			changes[ key ] = draft[ key ];
		}
	} );

	return changes;
}

export default {
	/**
	 * Page title.
	 *
	 * @param {Object} strings Translated strings.
	 * @param {string} path    Portal path being rendered.
	 *
	 * @return {string} Title.
	 */
	title( strings, path ) {
		return String( path || '' ).endsWith( '/new' ) ? strings.addProductTitle : strings.editProductTitle;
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
		const options = await getCatalogOptions( api, signal );

		let baseline;

		if ( isNew ) {
			baseline = { ...options.blank };
		} else {
			const id = Number.parseInt( path.split( '/' )[ 2 ], 10 );

			if ( ! Number.isInteger( id ) || id <= 0 ) {
				return this.notFound( context );
			}

			try {
				baseline = await api.get( `products/${ id }`, {}, { signal } );
			} catch ( error ) {
				if ( error instanceof ApiError && error.status === 404 ) {
					return this.notFound( context );
				}

				throw error;
			}
		}

		const draft = {};

		EDITABLE.forEach( ( key ) => {
			draft[ key ] = Array.isArray( baseline[ key ] ) ? baseline[ key ].slice() : baseline[ key ];
		} );

		/*
		 * The kind of product. Fixed for one that exists; chosen here for a new
		 * one, where it decides which parts of the form apply and which fields
		 * are sent. What each kind owns comes from the server, which refuses
		 * anything else: this screen only follows its answer.
		 */
		const creatable = isNew && Array.isArray( options.creatableTypes ) ? options.creatableTypes : [];
		const typeParts = options.typeParts || {};
		let productType = isNew ? 'simple' : baseline.type;

		const supportsFor = ( type ) => {
			const choice = creatable.find( ( entry ) => entry.value === type );

			return ( choice && choice.supports ) || baseline.supports || {};
		};

		let supports = supportsFor( productType );

		/**
		 * Whether a field belongs to a part of the product this kind has.
		 *
		 * @param {string} key Field key.
		 *
		 * @return {boolean} True when the field may be sent.
		 */
		const owned = ( key ) =>
			Object.keys( typeParts ).every( ( part ) => ! typeParts[ part ].includes( key ) || supports[ part ] !== false );

		const controls = {};
		const state = { busy: false };

		const stateNode = el( 'span', {} );
		const stateDot = el( 'span', { class: 'kzsm-dot' } );

		/*
		 * True while this render owns the screen. A save, a blur or any other
		 * continuation that outlives the editor must not write to the shell or
		 * to module state belonging to whatever is showing now.
		 */
		let showing = true;

		/**
		 * Whether anything has changed since the last successful save.
		 *
		 * @return {boolean} True when there is work to save.
		 */
		const isDirty = () =>
			Object.keys( changedFields( draft, baseline ) ).length > 0
			|| Object.keys( changedCustomFields( customValues, customBaseline, custom.isHidden ) ).length > 0;

		/**
		 * Refresh the save bar's state indicator.
		 */
		const refreshState = () => {
			/*
			 * Chromium fires blur when the focused element is removed from the
			 * document, so leaving the editor with text still sitting in the
			 * tag box commits that tag during teardown -- after the router
			 * guard has already cleared the flag. Nothing would clear it again,
			 * and the browser would warn about unsaved work on every screen in
			 * the portal for the rest of the session.
			 */
			if ( ! showing ) {
				return;
			}

			const dirty = isDirty();

			unsavedChanges = dirty;

			// While a save runs the bar says so; the save puts it right after.
			if ( state.busy ) {
				return;
			}

			// A product that does not exist yet has nothing saved to speak of.
			if ( isNew && ! dirty ) {
				stateDot.className = 'kzsm-dot';
				stateNode.textContent = strings.notSavedYet;

				return;
			}

			stateDot.className = `kzsm-dot kzsm-dot--${ dirty ? 'unsaved' : 'saved' }`;
			stateNode.textContent = dirty ? strings.unsavedChanges : strings.allChangesSaved;
		};

		/**
		 * Say that a save is running, or that it failed.
		 *
		 * Between pressing save and hearing back the indicator used to keep
		 * saying "Unsaved changes", and after a failure it said the same —
		 * two different situations shown as one, neither of them the truth.
		 *
		 * @param {string} which `saving` or `failed`.
		 */
		const showSaveState = ( which ) => {
			if ( ! showing ) {
				return;
			}

			stateDot.className = `kzsm-dot kzsm-dot--${ 'saving' === which ? 'saving' : 'error' }`;
			stateNode.textContent = 'saving' === which ? strings.savingState : strings.saveFailedState;
		};

		/**
		 * Record a change and update the indicator.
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
		 * @param {Object} options Control attributes.
		 *
		 * @return {HTMLElement} Control.
		 */
		const bindInput = ( key, options = {} ) => {
			const control = input( { id: `kzsm-${ key }`, name: key, value: draft[ key ] ?? '', ...options } );

			control.addEventListener( 'input', () => change( key, control.value ) );
			controls[ key ] = control;

			return control;
		};

		/**
		 * Build a textarea bound to a field.
		 *
		 * @param {string} key   Field key.
		 * @param {number} rows  Visible rows.
		 *
		 * @return {HTMLElement} Control.
		 */
		const bindTextarea = ( key, rows ) => {
			const control = textarea( { id: `kzsm-${ key }`, name: key, rows, value: draft[ key ] ?? '' } );

			control.addEventListener( 'input', () => change( key, control.value ) );
			controls[ key ] = control;

			return control;
		};

		/**
		 * A description field, with formatting where the content allows it.
		 *
		 * @param {string} key  Field key.
		 * @param {number} rows Visible rows.
		 *
		 * @return {HTMLElement} Control.
		 */
		const bindDescription = ( key, rows ) => {
			const built = richText( {
				id: `kzsm-${ key }`,
				rows,
				value: draft[ key ] ?? '',
				strings,
				onChange: ( html ) => change( key, html ),
			} );

			controls[ key ] = built.control;

			return built.element;
		};

		// ---------------------------------------------------------------
		// Sections
		// ---------------------------------------------------------------

		const typeHelp = el( 'p', { class: 'kzsm-help', id: 'kzsm-type-help' } );

		const typeField = creatable.length > 1
			? el(
				'div',
				{ class: 'kzsm-field' },
				el( 'span', { class: 'kzsm-label' }, strings.productTypeLabel ),
				segmented( {
					label: strings.productTypeLabel,
					choices: creatable.map( ( choice ) => ( { value: choice.value, label: choice.label } ) ),
					value: productType,
					onChange: ( next ) => applyType( next ),
				} ),
				typeHelp
			)
			: null;

		const generalCard = card( {
			title: strings.sectionGeneral,
			body: el(
				'div',
				{ class: 'kzsm-fieldset' },
				typeField,
				field( {
					id: 'kzsm-name',
					label: strings.productName,
					control: bindInput( 'name', { placeholder: strings.productNamePlaceholder, required: true, autocomplete: 'off' } ),
				} ),
				field( {
					id: 'kzsm-shortDescription',
					label: strings.shortDescription,
					control: bindDescription( 'shortDescription', 3 ),
					help: strings.shortDescriptionHelp,
					optional: true,
					optionalLabel: strings.optionalLabel,
				} ),
				field( {
					id: 'kzsm-description',
					label: strings.fullDescription,
					control: bindDescription( 'description', 10 ),
					help: strings.fullDescriptionHelp,
					optional: true,
					optionalLabel: strings.optionalLabel,
				} )
			),
		} );

		const currency = ( context.bootstrap.currency && context.bootstrap.currency.symbol ) || '';

		const saleFromField = field( {
			id: 'kzsm-saleFrom',
			label: strings.saleStarts,
			control: bindInput( 'saleFrom', { type: 'date' } ),
		} );

		const saleToField = field( {
			id: 'kzsm-saleTo',
			label: strings.saleEnds,
			control: bindInput( 'saleTo', { type: 'date' } ),
			help: strings.saleScheduleHelp,
		} );

		const scheduleGroup = el( 'div', { class: 'kzsm-field-pair' }, saleFromField, saleToField );

		scheduleGroup.hidden = ! ( draft.saleFrom || draft.saleTo );

		const scheduleToggle = toggle( {
			id: 'kzsm-schedule-sale',
			label: strings.scheduleSale,
			checked: Boolean( draft.saleFrom || draft.saleTo ),
			onChange: ( on ) => {
				scheduleGroup.hidden = ! on;

				if ( ! on ) {
					controls.saleFrom.value = '';
					controls.saleTo.value = '';
					change( 'saleFrom', '' );
					change( 'saleTo', '' );
				}
			},
		} );

		const pricingCard = card( {
			title: strings.sectionPricing,
			body: el(
				'div',
				{ class: 'kzsm-fieldset' },
				el(
					'div',
					{ class: 'kzsm-field-pair' },
					field( {
						id: 'kzsm-regularPrice',
						label: strings.regularPrice,
						control: inputGroup( currency, bindInput( 'regularPrice', { inputmode: 'decimal', autocomplete: 'off' } ) ),
					} ),
					field( {
						id: 'kzsm-salePrice',
						label: strings.salePrice,
						control: inputGroup( currency, bindInput( 'salePrice', { inputmode: 'decimal', autocomplete: 'off' } ) ),
						help: strings.salePriceHelp,
					} )
				),
				scheduleToggle,
				scheduleGroup
			),
		} );

		// Inventory: managing stock and not managing it are different questions,
		// so only the relevant set of controls is shown.
		const trackedGroup = el( 'div', { class: 'kzsm-fieldset' } );
		const untrackedGroup = el( 'div', { class: 'kzsm-fieldset' } );

		replaceChildren(
			trackedGroup,
			el(
				'div',
				{ class: 'kzsm-field-pair' },
				field( {
					id: 'kzsm-stockQuantity',
					label: strings.stockQuantity,
					control: bindInput( 'stockQuantity', { type: 'number', step: '1', inputmode: 'numeric' } ),
				} ),
				field( {
					id: 'kzsm-lowStockAmount',
					label: strings.lowStockThreshold,
					control: bindInput( 'lowStockAmount', { type: 'number', step: '1', min: '0', inputmode: 'numeric' } ),
					help: strings.lowStockThresholdHelp,
					optional: true,
					optionalLabel: strings.optionalLabel,
				} )
			),
			field( {
				id: 'kzsm-backorders',
				label: strings.whenOutOfStock,
				control: ( () => {
					const control = select( {
						id: 'kzsm-backorders',
						name: 'backorders',
						value: draft.backorders,
						choices: options.backorders,
						onChange: ( value ) => change( 'backorders', value ),
					} );

					controls.backorders = control;

					return control;
				} )(),
			} )
		);

		replaceChildren(
			untrackedGroup,
			field( {
				id: 'kzsm-stockStatus',
				label: strings.availability,
				control: ( () => {
					const control = select( {
						id: 'kzsm-stockStatus',
						name: 'stockStatus',
						value: draft.stockStatus,
						choices: options.stockStatuses,
						onChange: ( value ) => change( 'stockStatus', value ),
					} );

					controls.stockStatus = control;

					return control;
				} )(),
			} )
		);

		let offersStockStatus = supports.stockStatus !== false;

		/**
		 * Show the stock controls that go with whether stock is counted.
		 */
		const showStockGroups = () => {
			trackedGroup.hidden = ! draft.manageStock;
			untrackedGroup.hidden = Boolean( draft.manageStock ) || ! offersStockStatus;
		};

		showStockGroups();

		const manageStockSwitch = toggle( {
			id: 'kzsm-manageStock',
			label: strings.manageStock,
			description: strings.manageStockHelp,
			checked: Boolean( draft.manageStock ),
			onChange: ( on ) => {
				change( 'manageStock', on );
				showStockGroups();
			},
		} );

		const soldIndividuallySwitch = toggle( {
			id: 'kzsm-soldIndividually',
			label: strings.soldIndividually,
			description: strings.soldIndividuallyHelp,
			checked: Boolean( draft.soldIndividually ),
			onChange: ( on ) => change( 'soldIndividually', on ),
		} );

		controls.manageStock = manageStockSwitch.querySelector( 'input' );
		controls.soldIndividually = soldIndividuallySwitch.querySelector( 'input' );

		/*
		 * Stock counting, as its own block: a product sold on another website
		 * keeps a reference code here but no stock, and WooCommerce refuses
		 * any attempt to give it some.
		 */
		const stockBlock = ! isNew && supports.stock === false ? null : el(
			'div',
			{ class: 'kzsm-fieldset' },
			manageStockSwitch,
			trackedGroup,
			untrackedGroup
		);

		const inventoryCard = card( {
			title: strings.sectionInventory,
			body: el(
				'div',
				{ class: 'kzsm-fieldset' },
				field( {
					id: 'kzsm-sku',
					label: strings.sku,
					control: bindInput( 'sku', { autocomplete: 'off', spellcheck: 'false' } ),
					help: strings.skuHelp,
					optional: true,
					optionalLabel: strings.optionalLabel,
				} ),
				stockBlock,
				soldIndividuallySwitch
			),
		} );

		// ---------------------------------------------------------------
		// Side column
		// ---------------------------------------------------------------

		const categoryError = el( 'p', { class: 'kzsm-error', id: 'kzsm-categories-error', hidden: true } );

		const categoryList = options.categories.length
			? el(
				'div',
				{ class: 'kzsm-checkbox-list', role: 'group', 'aria-label': strings.categories },
				options.categories.map( ( category ) =>
					el(
						'div',
						{ class: category.depth > 0 ? 'kzsm-checkbox-list__item--child' : '' },
						checkbox( {
							id: `kzsm-category-${ category.value }`,
							value: String( category.value ),
							label: category.label,
							checked: draft.categories.includes( Number( category.value ) ),
							onChange: ( on ) => {
								const id = Number( category.value );
								const next = draft.categories.filter( ( value ) => value !== id );

								if ( on ) {
									next.push( id );
								}

								change( 'categories', next );
							},
						} )
					)
				)
			)
			: el( 'p', { class: 'kzsm-help' }, strings.noCategoriesYet );

		const chipsNode = el( 'div', { class: 'kzsm-chips' } );

		/**
		 * Re-render the tag chips.
		 */
		const renderTags = () => {
			replaceChildren(
				chipsNode,
				draft.tags.map( ( name ) =>
					chip( {
						label: name,
						removeLabel: sprintf( strings.removeTag, name ),
						onRemove: () => {
							change( 'tags', draft.tags.filter( ( tag ) => tag !== name ) );
							renderTags();
						},
					} )
				)
			);
		};

		const tagInput = input( {
			id: 'kzsm-tag-input',
			placeholder: strings.addTag,
			autocomplete: 'off',
		} );

		/**
		 * Add whatever is typed in the tag box.
		 */
		const commitTag = () => {
			const name = tagInput.value.trim().replace( /,+$/, '' ).trim();

			tagInput.value = '';

			if ( ! name || draft.tags.includes( name ) ) {
				return;
			}

			change( 'tags', draft.tags.concat( [ name ] ) );
			renderTags();
		};

		tagInput.addEventListener( 'keydown', ( event ) => {
			if ( event.key === 'Enter' || event.key === ',' ) {
				event.preventDefault();
				commitTag();
			}
		} );

		tagInput.addEventListener( 'blur', commitTag );

		/*
		 * Registered so applyErrors() can find them. The server reports errors
		 * under exactly these keys -- a tag the person may not create, a
		 * category that has since been deleted -- and an unregistered control
		 * means the message is dropped and the person is told to check fields
		 * that are not highlighted.
		 */
		controls.tags = tagInput;
		controls.categories = categoryList;

		renderTags();

		const organizationCard = card( {
			title: strings.sectionOrganization,
			body: el(
				'div',
				{ class: 'kzsm-fieldset' },
				el(
					'div',
					{ class: 'kzsm-field' },
					el( 'span', { class: 'kzsm-label' }, strings.categories ),
					categoryList,
					categoryError
				),
				field( {
					id: 'kzsm-tag-input',
					label: strings.tags,
					control: tagInput,
					help: strings.tagsHelp,
					optional: true,
					optionalLabel: strings.optionalLabel,
				} ),
				chipsNode
			),
		} );

		/*
		 * A role may hold edit_products without publish_products, in which case
		 * the server withholds Published and Private from editableStatuses and
		 * refuses a publish. Offer saving a draft rather than a button whose
		 * press can only be refused.
		 */
		const canPublish = options.editableStatuses.some( ( choice ) => 'publish' === choice.value );

		// ---------------------------------------------------------------
		// Custom fields
		// ---------------------------------------------------------------

		/*
		 * Held apart from `draft` on purpose. The product's own fields are a
		 * fixed list this editor knows; custom fields are whatever an
		 * administrator approved, and they are sent under their own key so a
		 * field named `name` or `status` can never collide with a WooCommerce
		 * property.
		 */
		const customBaseline = { ...( baseline.customFieldValues || {} ) };

		// buildCustomFields records the value itself before calling back, so
		// this only has to notice that something changed.
		const custom = buildCustomFields( context, baseline, () => refreshState() );
		const customValues = custom.values;

		// ---------------------------------------------------------------
		// Photographs
		// ---------------------------------------------------------------

		/*
		 * The editor holds the full image records so it can show what it has
		 * without a second request, while `imageId` and `galleryIds` remain the
		 * only things it saves. Keeping the two apart is what lets the save
		 * diff work: a record the client renders is not a field it writes.
		 */
		let featured = baseline.image;
		let gallery = Array.isArray( baseline.gallery ) ? baseline.gallery.slice() : [];

		const featuredSlot = el( 'div', { class: 'kzsm-photo' } );
		const gallerySlot = el( 'div', { class: 'kzsm-photo-grid' } );

		/**
		 * Redraw the main photograph and its controls.
		 */
		const renderFeatured = () => {
			const chooseLabel = featured ? strings.replacePhoto : strings.choosePhoto;

			replaceChildren(
				featuredSlot,
				featured
					? el(
						'div',
						{ class: 'kzsm-photo__frame' },
						el( 'img', { src: featured.preview || featured.url, alt: featured.alt || '' } )
					)
					: el(
						'div',
						{ class: 'kzsm-photo__frame kzsm-photo__frame--empty' },
						icon( 'image' ),
						el( 'span', {}, strings.noMainPhoto )
					),
				el(
					'div',
					{ class: 'kzsm-photo__actions' },
					button( {
						label: chooseLabel,
						variant: 'secondary',
						size: 'sm',
						iconName: 'image',
						onClick: async () => {
							const picked = await pickImages( context, { title: chooseLabel } );

							if ( picked ) {
								featured = picked[ 0 ];
								change( 'imageId', featured.id );
								renderFeatured();
							}
						},
					} ),
					// Offered only for a photo this person may describe.
					featured && featured.canEdit
						? button( {
							label: strings.describePhoto,
							variant: 'ghost',
							size: 'sm',
							onClick: async () => {
								const updated = await editImageDescription( context, featured );

								if ( updated ) {
									featured = updated;
									renderFeatured();
								}
							},
						} )
						: null,
					featured
						? button( {
							label: strings.removePhoto,
							variant: 'danger-quiet',
							size: 'sm',
							iconName: 'close',
							onClick: () => {
								featured = null;
								change( 'imageId', 0 );
								renderFeatured();
							},
						} )
						: null
				)
			);
		};

		/**
		 * Redraw the extra photographs.
		 */
		const renderGallery = () => {
			const commit = () => {
				change( 'galleryIds', gallery.map( ( item ) => item.id ) );
				renderGallery();
			};

			replaceChildren(
				gallerySlot,
				gallery.map( ( item, index ) =>
					el(
						'div',
						{ class: 'kzsm-photo-grid__item' },
						el( 'img', { src: item.url, alt: item.alt || '' } ),
						el(
							'div',
							{ class: 'kzsm-photo-grid__actions' },
							/*
							 * Order matters on a product page, so the gallery
							 * can be reordered without dragging: a drag is hard
							 * on a touch screen and impossible from a keyboard.
							 */
							iconButton( {
								label: sprintf( strings.movePhotoEarlier, index + 1 ),
								iconName: 'chevron-left',
								disabled: index === 0,
								onClick: () => {
									gallery.splice( index - 1, 0, gallery.splice( index, 1 )[ 0 ] );
									commit();
								},
							} ),
							iconButton( {
								label: sprintf( strings.movePhotoLater, index + 1 ),
								iconName: 'chevron-right',
								disabled: index === gallery.length - 1,
								onClick: () => {
									gallery.splice( index + 1, 0, gallery.splice( index, 1 )[ 0 ] );
									commit();
								},
							} ),
							iconButton( {
								label: sprintf( strings.makeMainPhoto, index + 1 ),
								iconName: 'star',
								onClick: () => {
									const promoted = gallery.splice( index, 1 )[ 0 ];

									if ( featured ) {
										gallery.push( featured );
									}

									featured = promoted;
									change( 'imageId', featured.id );
									renderFeatured();
									commit();
								},
							} ),
							iconButton( {
								label: sprintf( strings.removePhotoNumbered, index + 1 ),
								iconName: 'close',
								onClick: () => {
									gallery.splice( index, 1 );
									commit();
								},
							} )
						)
					)
				)
			);

			gallerySlot.appendChild(
				button( {
					label: strings.addPhotos,
					variant: 'secondary',
					iconName: 'plus',
					onClick: async () => {
						const picked = await pickImages( context, {
							multiple: true,
							exclude: gallery.map( ( item ) => item.id ).concat( featured ? [ featured.id ] : [] ),
						} );

						if ( picked ) {
							gallery = gallery.concat( picked );
							commit();
						}
					},
				} )
			);
		};

		renderFeatured();
		renderGallery();

		/*
		 * In the main column, where a photograph is big enough to recognise:
		 * the main photo beside the rest, in the order customers see them.
		 */
		const photosCard = card( {
			title: strings.sectionPhotos,
			subtitle: strings.photosHelp,
			body: el(
				'div',
				{ class: 'kzsm-media-editor' },
				el( 'div', { class: 'kzsm-media-editor__main' }, featuredSlot ),
				el(
					'div',
					{ class: 'kzsm-media-editor__gallery' },
					el( 'p', { class: 'kzsm-label' }, strings.extraPhotos ),
					gallerySlot
				)
			),
		} );

		const statusSelect = select( {
			id: 'kzsm-status',
			name: 'status',
			value: draft.status,
			choices: options.editableStatuses,
			onChange: ( value ) => change( 'status', value ),
		} );

		controls.status = statusSelect;

		const newPublishingHelp = el( 'p', { class: 'kzsm-help' } );

		const publishingBody = el(
			'div',
			{ class: 'kzsm-fieldset' },
			isNew
				? newPublishingHelp
				: field( { id: 'kzsm-status', label: strings.status, control: statusSelect, hideLabel: true } )
		);

		const publishingCard = card( { title: strings.sectionPublishing, body: publishingBody } );

		// ---------------------------------------------------------------
		// Save bar
		// ---------------------------------------------------------------

		/*
		 * The save bar is sticky, which means it lives outside the form
		 * element. A type="submit" button out there submits nothing, so the
		 * press calls save() directly; the form's own submit handler still
		 * covers pressing Enter inside a field.
		 */
		const primaryButton = button( {
			label: isNew ? ( canPublish ? strings.publish : strings.saveDraft ) : strings.update,
			variant: 'primary',
			/*
			 * A new product starts as a draft, so Publish has to say so
			 * explicitly. Without the override it saved the blank record's
			 * status and did exactly what Save draft does, while telling the
			 * person their product was on sale.
			 *
			 * A new product with variations is always saved as a draft: it has
			 * nothing anybody can buy until its variations exist.
			 */
			onClick: () => save( isNew ? { status: canPublish && 'variable' !== productType ? 'publish' : 'draft' } : {} ),
		} );

		// Only worth a second button when it does something the first does not.
		const draftButton =
			isNew && canPublish
				? button( {
					label: strings.saveDraft,
					variant: 'secondary',
					onClick: () => save( { status: 'draft' } ),
				} )
				: null;

		const trashButton =
			! isNew && baseline.capabilities.canDelete
				? button( {
					label: strings.moveToTrash,
					variant: 'danger-quiet',
					iconName: 'trash',
					onClick: () => trash(),
				} )
				: null;

		const savebar = el(
			'div',
			{ class: 'kzsm-savebar' },
			el( 'span', { class: 'kzsm-savebar__state', role: 'status' }, stateDot, stateNode ),
			trashButton,
			draftButton,
			primaryButton
		);

		const conflictSlot = el( 'div', {} );

		const noticeMap = {
			hasOptions: { title: strings.hasOptionsTitle, text: strings.hasOptionsText },
			otherType: { title: strings.otherTypeTitle, text: strings.otherTypeText },
		};

		/*
		 * A product that exists cannot change kind, so a part it does not have
		 * is not drawn at all. Only a new product, whose kind is still being
		 * chosen, draws every part and hides the ones that do not apply.
		 */
		const pricingSection = isNew || supports.pricing !== false ? pricingCard : null;
		const inventorySection = isNew || supports.inventory !== false ? inventoryCard : null;

		/**
		 * Redraw the form for a kind of product.
		 *
		 * Only a new product can change kind, and only here, before it exists.
		 * Values typed into a part that goes away are kept in the draft but not
		 * sent, so switching back and forth loses nothing.
		 *
		 * @param {string} type Product type.
		 */
		function applyType( type ) {
			productType = type;
			supports = supportsFor( type );
			offersStockStatus = supports.stockStatus !== false;

			if ( pricingSection ) {
				pricingSection.hidden = supports.pricing === false;
			}

			if ( inventorySection ) {
				inventorySection.hidden = supports.inventory === false;
			}

			if ( stockBlock ) {
				stockBlock.hidden = supports.stock === false;
			}

			untrackedGroup.hidden = Boolean( draft.manageStock ) || ! offersStockStatus;

			if ( ! isNew ) {
				return;
			}

			const variable = 'variable' === type;
			const choice = creatable.find( ( entry ) => entry.value === type );

			typeHelp.textContent = choice ? choice.description : '';
			newPublishingHelp.textContent = variable
				? strings.newVariableHelp
				: ( canPublish ? strings.newProductPublishingHelp : strings.newProductDraftHelp );

			const label = primaryButton.querySelector( 'span' );

			if ( label ) {
				label.textContent = variable ? strings.saveAndAddOptions : ( canPublish ? strings.publish : strings.saveDraft );
			}

			if ( draftButton ) {
				draftButton.hidden = variable;
			}
		}

		const form = el(
			'form',
			{
				class: 'kzsm-editor',
				novalidate: true,
				onSubmit: ( event ) => {
					event.preventDefault();
					save( {} );
				},
			},
			el(
				'div',
				{ class: 'kzsm-editor__main' },
				conflictSlot,
				baseline.notice && noticeMap[ baseline.notice ]
					? alert( { tone: 'info', ...noticeMap[ baseline.notice ] } )
					: null,
				baseline.priceOutOfDate
					? alert( { tone: 'warning', title: strings.priceOutOfDateTitle, text: strings.priceOutOfDateText } )
					: null,
				! isNew && 'variable' === baseline.type && ! baseline.variationCount
					? alert( { tone: 'warning', title: strings.noVariationsYetTitle, text: strings.noVariationsYetText } )
					: null,
				baseline.customFieldsUnavailable
					? alert( { tone: 'warning', text: strings.customFieldsUnavailable } )
					: null,
				generalCard,
				photosCard,
				pricingSection,
				inventorySection,
				custom.sections
			),
			el(
				'div',
				{ class: 'kzsm-editor__side' },
				publishingCard,
				organizationCard
			)
		);

		/**
		 * The line under the title: what kind of product this is, and when it
		 * last changed.
		 *
		 * @param {Object} record Product record.
		 *
		 * @return {string} Line.
		 */
		const metaLine = ( record ) =>
			[
				record.typeLabel,
				record.updatedAt ? sprintf( strings.lastUpdatedOn, context.formatter.dateTime( record.updatedAt ) ) : '',
			]
				.filter( Boolean )
				.join( ' · ' );

		const header = pageHeader( {
			back: { label: strings.backToProducts, href: router.href( '/products' ), path: '/products' },
			title: isNew ? strings.addProductTitle : baseline.name || strings.editProductTitle,
			status: isNew ? null : productStatusBadge( baseline.status, baseline.statusLabel ),
			subtitle: isNew ? strings.addProductSubtitle : metaLine( baseline ),
			actions: ! isNew && baseline.permalink
				? button( {
					label: strings.viewProduct,
					variant: 'secondary',
					iconName: 'external',
					href: baseline.permalink,
					external: true,
				} )
				: null,
		} );

		/*
		 * Options and variations get their own screens rather than another panel
		 * here. Each replaces a whole list on save and has failure modes this form
		 * does not, and the editor is already long. The tabs join them.
		 */
		const page = el(
			'div',
			{ class: 'kzsm-page' },
			header,
			isNew ? null : productTabs( context, baseline, 'details' ),
			form,
			savebar
		);

		applyType( productType );
		refreshState();

		// ---------------------------------------------------------------
		// Behaviour
		// ---------------------------------------------------------------

		/**
		 * Clear every field error currently shown.
		 */
		const clearErrors = () => {
			form.querySelectorAll( '.kzsm-field' ).forEach( ( node ) => setFieldError( node, '' ) );
			replaceChildren( conflictSlot );
		};

		/**
		 * Show server-side field errors and focus the first offender.
		 *
		 * @param {Object} fields Field errors keyed by field name.
		 */
		const applyErrors = ( fields ) => {
			let focused = false;
			const orphaned = [];

			Object.keys( fields || {} ).forEach( ( key ) => {
				const control = controls[ key ];
				const fieldNode = control && control.isConnected ? control.closest( '.kzsm-field' ) : null;

				/*
				 * A message with nowhere to show is shown anyway. The status
				 * select, for one, is never on screen while a product is being
				 * created, yet that is exactly where the server refuses a
				 * publish from a role that may only save drafts -- and being
				 * told to check highlighted fields when none are highlighted
				 * leaves no way to find out what is wrong.
				 */
				if ( ! fieldNode ) {
					// It may be a custom field, which keeps its own registry.
					if ( setCustomFieldError( custom.controls, key, fields[ key ] ) ) {
						return;
					}

					orphaned.push( fields[ key ] );

					return;
				}

				setFieldError( fieldNode, fields[ key ] );

				if ( ! focused && typeof control.focus === 'function' && control.matches( 'input, textarea, select' ) ) {
					control.focus();
					focused = true;
				}
			} );

			if ( orphaned.length ) {
				replaceChildren(
					conflictSlot,
					alert( { tone: 'warning', title: strings.checkFields, text: orphaned.join( ' ' ) } )
				);
			}
		};

		/**
		 * Show errors against custom fields.
		 *
		 * Kept apart from the product's own errors, so a custom field that
		 * happens to share a name with one of the product's fields cannot have
		 * its error shown on the wrong control. A message with no field to sit
		 * on is still shown.
		 *
		 * @param {Object} errors Errors keyed by custom field key.
		 */
		const applyCustomErrors = ( errors ) => {
			const orphaned = [];

			Object.keys( errors || {} ).forEach( ( key ) => {
				if ( ! setCustomFieldError( custom.controls, key, errors[ key ] ) ) {
					orphaned.push( errors[ key ] );
				}
			} );

			if ( orphaned.length ) {
				conflictSlot.appendChild( alert( { tone: 'warning', title: strings.checkFields, text: orphaned.join( ' ' ) } ) );
			}
		};

		/**
		 * Show a field as the draft now holds it.
		 *
		 * Called for a field a save's answer has just set to something other
		 * than what was sent. The draft and the version used to move on while
		 * the screen kept what it loaded: after a sale the stock box still
		 * said 12, the draft and the version said 11, and a delivery of five
		 * typed in as 17 was saved over the sale. The descriptions are left
		 * alone, because their editor keeps a copy of its own and the store
		 * only takes out of them markup it will not keep.
		 *
		 * @param {string} key Field key.
		 */
		const showStored = ( key ) => {
			const value = draft[ key ];
			const control = controls[ key ];

			if ( 'tags' === key ) {
				renderTags();
			} else if ( 'categories' === key ) {
				categoryList.querySelectorAll( 'input[type="checkbox"]' ).forEach( ( box ) => {
					box.checked = ( value || [] ).map( Number ).includes( Number( box.value ) );
				} );
			} else if ( 'manageStock' === key || 'soldIndividually' === key ) {
				control.checked = Boolean( value );

				if ( 'manageStock' === key ) {
					showStockGroups();
				}
			} else if ( control && control.matches( 'select' ) ) {
				// A value the list does not offer would blank the list.
				if ( Array.from( control.options ).some( ( option ) => option.value === String( value ?? '' ) ) ) {
					control.value = String( value ?? '' );
				}
			} else if ( control && control.matches( 'input' ) ) {
				control.value = String( value ?? '' );
			}
		};

		/*
		 * `save` and `trash` are function declarations so the buttons above can
		 * reference them; hoisting is deliberate, not accidental.
		 */

		/**
		 * Save the product.
		 *
		 * @param {Object} overrides Field values to apply before saving, such
		 *                           as the status a Save draft press implies.
		 */
		async function save( overrides ) {
			if ( state.busy ) {
				return;
			}

			Object.keys( overrides || {} ).forEach( ( key ) => {
				draft[ key ] = overrides[ key ];

				if ( controls[ key ] ) {
					controls[ key ].value = overrides[ key ];
				}
			} );

			/*
			 * What this save sends. The fields stay editable while it runs, so
			 * anything typed in the meantime has to be told apart from what
			 * was sent when the answer comes back, or it is quietly replaced
			 * and the bar says everything is saved.
			 */
			const copy = ( value ) => ( Array.isArray( value ) ? value.slice() : value );
			const sent = {};
			const sentCustom = {};

			EDITABLE.forEach( ( key ) => {
				sent[ key ] = copy( draft[ key ] );
			} );

			Object.keys( customValues ).forEach( ( key ) => {
				sentCustom[ key ] = copy( customValues[ key ] );
			} );

			clearErrors();
			state.busy = true;
			setBusy( primaryButton, true );
			showSaveState( 'saving' );

			if ( draftButton ) {
				draftButton.disabled = true;
			}

			// Nothing else on the bar may start while a save is running.
			if ( trashButton ) {
				trashButton.disabled = true;
			}

			let failed = false;

			try {
				let saved;

				const customChanges = changedCustomFields( customValues, customBaseline, custom.isHidden );

				if ( isNew ) {
					const body = { type: productType };

					// Only what this kind of product has. The server refuses the rest.
					EDITABLE.filter( owned ).forEach( ( key ) => {
						body[ key ] = draft[ key ];
					} );

					/*
					 * Every custom field, not only the changed ones: a new
					 * product has nothing stored yet, so a default nobody
					 * touched would otherwise never be saved, and a required
					 * field left empty could not be checked. Every one that
					 * is showing, that is: a hidden field is left unset.
					 */
					const shown = Object.keys( customValues ).filter( ( key ) => ! custom.isHidden( key ) );

					if ( shown.length > 0 ) {
						body.customFields = Object.fromEntries( shown.map( ( key ) => [ key, customValues[ key ] ] ) );
					}

					saved = await api.post( 'products', body );
				} else {
					const changes = changedFields( draft, baseline );

					if ( Object.keys( customChanges ).length > 0 ) {
						changes.customFields = customChanges;
					}

					if ( Object.keys( changes ).length === 0 ) {
						return;
					}

					saved = await api.patch( `products/${ baseline.id }`, { ...changes, version: baseline.version } );
				}

				invalidateCatalogOptions();
				unsavedChanges = false;

				if ( isNew ) {
					showing = false;

					/*
					 * A product with variations goes straight on to its options:
					 * that is the next thing it needs, and the product screen
					 * would only point there.
					 */
					if ( 'variable' === saved.type ) {
						toasts.success( strings.variableProductCreated );
						router.navigate( `/products/${ saved.id }/options`, { replace: true, force: true } );

						return;
					}

					toasts.success( strings.productCreated );
					router.navigate( `/products/${ saved.id }`, { replace: true, force: true } );

					return;
				}

				baseline = saved;

				/*
				 * Adopt what the server stored rather than what was sent: a
				 * value it normalised on the way in is the value the next diff
				 * has to compare against, or the editor stays dirty forever.
				 * A field changed again while the save was running keeps the
				 * new value, so it still counts as a change to save.
				 */
				EDITABLE.forEach( ( key ) => {
					if ( same( draft[ key ], sent[ key ], key ) ) {
						draft[ key ] = copy( saved[ key ] );

						// On screen as sent, so redrawn only where the store kept something else.
						if ( ! same( saved[ key ], sent[ key ], key ) ) {
							showStored( key );
						}
					}
				} );

				const storedCustom = saved.customFieldValues || {};

				Object.keys( customValues ).forEach( ( key ) => {
					/*
					 * A field the answer does not carry could not be read
					 * back. What it holds is still known: what this save
					 * sent, or what it held before. Taking "nothing" as its
					 * value made every filled-in field look changed, and the
					 * next save of anything sent them all.
					 */
					if ( saved.customFieldsUnavailable || ! Object.prototype.hasOwnProperty.call( storedCustom, key ) ) {
						if ( Object.prototype.hasOwnProperty.call( customChanges, key ) ) {
							customBaseline[ key ] = copy( customChanges[ key ] );
						}

						return;
					}

					const stored = storedCustom[ key ];

					customBaseline[ key ] = copy( stored );

					if ( undefined !== stored && ! custom.isHidden( key ) && same( customValues[ key ], sentCustom[ key ], key ) && ! same( customValues[ key ], stored, key ) ) {
						custom.show( key, copy( stored ) );
					}
				} );

				if ( saved.customFieldsUnavailable && showing ) {
					replaceChildren( conflictSlot, alert( { tone: 'warning', text: strings.customFieldsNotReadBack } ) );
				}

				refreshState();
				toasts.success( strings.productUpdated );

				/*
				 * Only the screen that is still showing may rename the top bar.
				 * A slow save that lands after the person has gone back to the
				 * list would otherwise retitle the list with the product's name.
				 */
				if ( showing ) {
					shell.setTitle( saved.name || strings.editProductTitle );
					updatePageHeader( header, {
						title: saved.name || strings.editProductTitle,
						status: productStatusBadge( saved.status, saved.statusLabel ),
						subtitle: metaLine( saved ),
					} );
				}
			} catch ( error ) {
				if ( error instanceof ApiError && error.status === 409 ) {
					/*
					 * Only a conflict means somebody else saved first. Other
					 * refusals arrive as a 409 too — a product whose kind is
					 * looked after by a plugin that is not running, say — and
					 * telling that person to reload would not help, so the
					 * server's own words are shown instead.
					 */
					const isConflict = error.code === 'kzsm_product_conflict';
					const text = isConflict ? strings.conflictText : error.message || strings.genericError;

					/*
					 * The conflict alert lives in the editor. Once that is gone
					 * the alert would be written into a detached node and the
					 * rejected save would produce no feedback at all, so say it
					 * in a toast instead.
					 */
					if ( showing ) {
						replaceChildren(
							conflictSlot,
							alert( { tone: 'warning', title: isConflict ? strings.conflictTitle : strings.couldNotSave, text } )
						);
					} else {
						toasts.error( text );
					}

					return;
				}

				/*
				 * The store answered, but not in a way this page can read. The
				 * save may well have happened, so the bar does not claim it
				 * failed; the message asks for a reload before another try.
				 */
				if ( error instanceof ApiError && error.code === 'kzsm_unreadable' ) {
					toasts.error( error.message );

					return;
				}

				failed = true;

				const customErrors = ( error instanceof ApiError && error.data && error.data.customFields ) || {};

				/*
				 * The product was created, and kept as a draft, but not
				 * finished. It exists, so the person is taken to it rather
				 * than left on a form that would create a second one.
				 */
				if ( error instanceof ApiError && isNew && error.data && error.data.productId ) {
					unsavedChanges = false;
					showing = false;
					toasts.error( error.message || strings.genericError );
					router.navigate( `/products/${ error.data.productId }`, { replace: true, force: true } );

					return;
				}

				if ( error instanceof ApiError && ( Object.keys( error.fields ).length > 0 || Object.keys( customErrors ).length > 0 ) ) {
					applyErrors( error.fields );
					applyCustomErrors( customErrors );
					toasts.error( error.status === 422 ? strings.checkFields : ( error.message || strings.genericError ) );

					return;
				}

				toasts.error( error.message || strings.genericError );
			} finally {
				state.busy = false;
				setBusy( primaryButton, false );

				if ( draftButton ) {
					draftButton.disabled = false;
				}

				if ( trashButton ) {
					trashButton.disabled = false;
				}

				if ( failed ) {
					showSaveState( 'failed' );
				} else {
					refreshState();
				}
			}
		}

		/**
		 * Move this product to trash, after confirming.
		 */
		async function trash() {
			const confirmed = await confirmDialog( {
				title: strings.trashProductTitle,
				text: sprintf( strings.trashProductText, baseline.name ),
				confirmLabel: strings.moveToTrash,
				cancelLabel: strings.cancel,
				destructive: true,
			} );

			if ( ! confirmed ) {
				return;
			}

			try {
				await api.request( `products/${ baseline.id }`, { method: 'DELETE' } );
				unsavedChanges = false;
				showing = false;
				toasts.success( strings.productTrashed );
				router.navigate( '/products', { force: true } );
			} catch ( error ) {
				toasts.error( error.message || strings.genericError );
			}
		}

		// Ask before leaving with unsaved work, for in-app navigation.
		router.setGuard( async () => {
			if ( ! isDirty() ) {
				unsavedChanges = false;
				showing = false;

				return true;
			}

			const leave = await confirmDialog( {
				title: strings.leaveWithoutSavingTitle,
				text: strings.leaveWithoutSavingText,
				confirmLabel: strings.leaveWithoutSaving,
				cancelLabel: strings.keepEditing,
				destructive: true,
			} );

			if ( leave ) {
				unsavedChanges = false;
				showing = false;
			}

			return leave;
		} );

		if ( ! isNew ) {
			shell.setTitle( baseline.name || strings.editProductTitle );
		}

		return page;
	},

	/**
	 * The screen shown when a product id does not resolve.
	 *
	 * @param {Object} context View context.
	 *
	 * @return {Node} Page content.
	 */
	notFound( context ) {
		const { strings, router } = context;

		return el(
			'div',
			{ class: 'kzsm-page' },
			card( {
				body: emptyState( {
					iconName: 'search',
					title: strings.productNotFoundTitle,
					level: 'h1',
					text: strings.productNotFoundText,
					action: button( {
						label: strings.backToProducts,
						variant: 'primary',
						href: router.href( '/products' ),
						path: '/products',
					} ),
				} ),
			} )
		);
	},
};
