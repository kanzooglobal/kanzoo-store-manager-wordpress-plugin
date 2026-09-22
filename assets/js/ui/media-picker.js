/**
 * Choosing and uploading product photographs.
 *
 * The picker is a dialog over the store's image library. It is deliberately
 * not a copy of the WordPress media modal: a shopkeeper picking a photo for a
 * product needs to find a picture, add a new one and say what is in it, and
 * everything else that modal offers is a distraction on the way.
 *
 * Only images are ever listed, and the endpoint enforces that too — the
 * library is shared with the rest of the site and may hold documents that have
 * nothing to do with the shop.
 */

import { el, replaceChildren } from '../core/dom.js';
import { button, emptyState, searchInput, skeleton, alert, pagination, input, field } from './components.js';
import { dialog } from './modal.js';

const PER_PAGE = 24;

/**
 * Open the image picker.
 *
 * @param {Object} context View context (`api`, `strings`, `toasts`).
 * @param {Object} options `multiple` to allow several, `title`, `exclude` ids.
 *
 * @return {Promise<Array|null>} The chosen images, or null if nothing was chosen.
 */
export function pickImages( context, options = {} ) {
	const { api, strings } = context;
	const { multiple = false, exclude = [] } = options;

	return dialog(
		{
			title: options.title || ( multiple ? strings.addPhotos : strings.choosePhoto ),
			size: 'wide',
		},
		( close ) => {
			const chosen = new Map();
			const grid = el( 'div', { class: 'kzsm-media-grid', role: 'listbox', 'aria-label': strings.yourPhotos } );
			const pager = el( 'div' );
			const notice = el( 'div' );
			const state = { page: 1, search: '' };
			let request = null;

			const confirmButton = button( {
				label: strings.useSelected,
				variant: 'primary',
				onClick: () => close( Array.from( chosen.values() ) ),
			} );

			/**
			 * Reflect the selection in the confirm button.
			 */
			const refreshConfirm = () => {
				confirmButton.disabled = chosen.size === 0;
			};

			/**
			 * Build one selectable tile.
			 *
			 * @param {Object} item Attachment payload.
			 *
			 * @return {HTMLElement} Tile.
			 */
			const tile = ( item ) => {
				const node = el( 'button', {
					class: 'kzsm-media-tile',
					type: 'button',
					role: 'option',
					'aria-selected': 'false',
					title: item.filename,
					onClick: () => {
						if ( chosen.has( item.id ) ) {
							chosen.delete( item.id );
						} else {
							if ( ! multiple ) {
								chosen.clear();
								grid.querySelectorAll( '.kzsm-media-tile' ).forEach( ( other ) => {
									other.setAttribute( 'aria-selected', 'false' );
								} );
							}

							chosen.set( item.id, item );
						}

						node.setAttribute( 'aria-selected', chosen.has( item.id ) ? 'true' : 'false' );
						refreshConfirm();
					},
				} );

				node.appendChild(
					item.url
						? el( 'img', { src: item.url, alt: item.alt || item.title || '', loading: 'lazy' } )
						: el( 'span', { class: 'kzsm-media-tile__missing' }, strings.imageMissing )
				);

				return node;
			};

			/**
			 * Load a page of the library.
			 */
			const load = async () => {
				if ( request ) {
					request.abort();
				}

				const controller = new AbortController();

				request = controller;
				replaceChildren( grid, skeleton( { rows: 4 } ) );
				replaceChildren( pager );

				try {
					const { data, meta } = await api.request( 'media', {
						method: 'GET',
						params: { page: state.page, per_page: PER_PAGE, search: state.search },
						signal: controller.signal,
						envelope: true,
					} );

					const available = data.filter( ( item ) => ! exclude.includes( item.id ) );

					if ( available.length === 0 ) {
						replaceChildren(
							grid,
							emptyState( {
								iconName: 'image',
								title: state.search ? strings.noPhotosMatch : strings.noPhotosYet,
								text: state.search ? strings.noPhotosMatchText : strings.noPhotosYetText,
							} )
						);
					} else {
						replaceChildren( grid, available.map( tile ) );
					}

					const paging = ( meta && meta.pagination ) || { page: state.page, perPage: PER_PAGE, total: available.length };

					replaceChildren(
						pager,
						pagination( {
							page: paging.page,
							perPage: paging.perPage,
							total: paging.total,
							strings,
							onChange: ( next ) => {
								state.page = next;
								load();
							},
						} )
					);
				} catch ( error ) {
					if ( error && error.name === 'AbortError' ) {
						return;
					}

					replaceChildren(
						grid,
						alert( { tone: 'danger', title: strings.couldNotLoad, text: error.message || strings.genericError } )
					);
				} finally {
					if ( request === controller ) {
						request = null;
					}
				}
			};

			const search = searchInput( {
				id: 'kzsm-media-search',
				label: strings.searchPhotos,
				placeholder: strings.searchPhotosPlaceholder,
				onInput: ( value ) => {
					state.search = value;
					state.page = 1;
					load();
				},
			} );

			/*
			 * A hidden file input rather than a styled one: the browser's own
			 * control cannot be restyled reliably, and the button beside it is
			 * what the person actually presses.
			 */
			const fileInput = el( 'input', {
				type: 'file',
				accept: 'image/*',
				class: 'kzsm-sr-only',
				id: 'kzsm-media-upload',
				onChange: () => upload(),
			} );

			const uploadButton = button( {
				label: strings.uploadPhoto,
				variant: 'secondary',
				iconName: 'upload',
				onClick: () => fileInput.click(),
			} );

			/**
			 * Send the chosen file and select it once it arrives.
			 */
			const upload = async () => {
				const file = fileInput.files && fileInput.files[ 0 ];

				if ( ! file ) {
					return;
				}

				const body = new FormData();

				body.append( 'file', file );

				uploadButton.disabled = true;
				replaceChildren( notice );

				try {
					const uploaded = await api.request( 'media', { method: 'POST', body } );

					chosen.set( uploaded.id, uploaded );
					refreshConfirm();
					state.page = 1;
					state.search = '';
					await load();

					/*
					 * Mark it selected in the freshly loaded grid. The tile is
					 * matched by title because that is the only identifier a
					 * tile carries in the document.
					 */
					grid.querySelectorAll( '.kzsm-media-tile' ).forEach( ( node ) => {
						if ( node.title === uploaded.filename ) {
							node.setAttribute( 'aria-selected', 'true' );
						}
					} );
				} catch ( error ) {
					replaceChildren(
						notice,
						alert( { tone: 'danger', title: strings.uploadFailed, text: error.message || strings.genericError } )
					);
				} finally {
					uploadButton.disabled = false;
					fileInput.value = '';
				}
			};

			refreshConfirm();
			load();

			return {
				body: el(
					'div',
					{ class: 'kzsm-media-picker' },
					el( 'div', { class: 'kzsm-media-picker__bar' }, search, uploadButton, fileInput ),
					notice,
					grid,
					pager
				),
				actions: [
					button( { label: strings.cancel, variant: 'secondary', onClick: () => close( null ) } ),
					confirmButton,
				],
				focus: search.querySelector( 'input' ),
			};
		}
	).then( ( result ) => ( Array.isArray( result ) && result.length ? result : null ) );
}

/**
 * Ask for an image's alternative text.
 *
 * Alternative text is what a customer using a screen reader hears in place of
 * the photograph, and what search engines read, so the portal asks for it in
 * those terms rather than calling it "alt".
 *
 * @param {Object} context View context.
 * @param {Object} image   Attachment payload.
 *
 * @return {Promise<Object|null>} The updated image, or null if cancelled.
 */
export function editImageDescription( context, image ) {
	const { api, strings } = context;

	return dialog( { title: strings.describePhoto }, ( close ) => {
		const control = input( {
			id: 'kzsm-media-alt',
			value: image.alt || '',
			maxlength: 300,
		} );

		const errorSlot = el( 'div' );

		const save = async ( saveButton ) => {
			saveButton.disabled = true;
			replaceChildren( errorSlot );

			try {
				close( await api.patch( `media/${ image.id }`, { alt: control.value } ) );
			} catch ( error ) {
				saveButton.disabled = false;
				replaceChildren(
					errorSlot,
					alert( { tone: 'danger', title: strings.couldNotSave, text: error.message || strings.genericError } )
				);
			}
		};

		const saveButton = button( {
			label: strings.save,
			variant: 'primary',
			onClick: () => save( saveButton ),
		} );

		return {
			body: el(
				'div',
				{ class: 'kzsm-stack' },
				image.preview ? el( 'img', { class: 'kzsm-media-preview', src: image.preview, alt: '' } ) : null,
				field( {
					id: 'kzsm-media-alt',
					label: strings.photoDescription,
					control,
					help: strings.photoDescriptionHelp,
				} ),
				errorSlot
			),
			actions: [
				button( { label: strings.cancel, variant: 'secondary', onClick: () => close( null ) } ),
				saveButton,
			],
			focus: control,
		};
	} ).then( ( result ) => result || null );
}
