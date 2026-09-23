/**
 * Administrator settings screen behaviour.
 *
 * A small classic script, loaded only on the plugin's own admin page. It uses
 * the WordPress media modal, which is appropriate here because this screen is
 * for administrators; the client-facing portal deliberately does not.
 */

( function () {
	'use strict';

	var strings = window.kzsmAdmin || {};

	/**
	 * Wire up one image picker.
	 *
	 * The branding tab has three — a logo, a logo for dark backgrounds and a
	 * browser tab icon — and each behaves identically. They are found by a data
	 * attribute rather than by id so adding a fourth needs no change here.
	 *
	 * @param {HTMLElement} picker Picker wrapper.
	 */
	function setupImagePicker( picker ) {
		var chooseButton = picker.querySelector( '[data-kzsm-choose]' );
		var removeButton = picker.querySelector( '[data-kzsm-remove]' );
		var field = picker.querySelector( 'input[type="hidden"]' );
		var preview = picker.querySelector( '[data-kzsm-preview]' );
		var frame = null;

		if ( ! chooseButton || ! field || ! preview || ! window.wp || ! window.wp.media ) {
			return;
		}

		chooseButton.addEventListener( 'click', function () {
			if ( ! frame ) {
				frame = window.wp.media( {
					title: chooseButton.dataset.kzsmChoose || strings.chooseLogo,
					button: { text: strings.useLogo },
					library: { type: 'image' },
					multiple: false,
				} );

				frame.on( 'select', function () {
					var attachment = frame.state().get( 'selection' ).first().toJSON();
					var url = attachment.sizes && attachment.sizes.medium ? attachment.sizes.medium.url : attachment.url;

					field.value = attachment.id;
					preview.textContent = '';

					var image = document.createElement( 'img' );

					image.src = url;
					image.alt = '';
					image.style.maxHeight = '56px';
					image.style.width = 'auto';
					preview.appendChild( image );

					if ( removeButton ) {
						removeButton.hidden = false;
					}
				} );
			}

			frame.open();
		} );

		if ( removeButton ) {
			removeButton.addEventListener( 'click', function () {
				field.value = '0';
				preview.textContent = '';
				preview.appendChild( document.createTextNode( preview.dataset.kzsmPreview || '' ) );
				removeButton.hidden = true;
			} );
		}
	}

	/**
	 * Keep the accent preview in step with the colour being chosen.
	 *
	 * The contrast figures beside it are worked out on the server when the page
	 * loads, so this only moves the swatch: it never claims a ratio it has not
	 * been told. Saving is what produces the new figures.
	 */
	function setupAccentPreview() {
		var input = document.getElementById( 'kzsm-accent' );
		var swatch = document.getElementById( 'kzsm-accent-swatch' );

		if ( ! input || ! swatch ) {
			return;
		}

		input.addEventListener( 'input', function () {
			swatch.style.background = input.value;
		} );
	}

	/**
	 * Wire up the diagnostics report copy button.
	 */
	function setupReportCopy() {
		var copyButton = document.getElementById( 'kzsm-copy-report' );
		var report = document.getElementById( 'kzsm-report' );

		if ( ! copyButton || ! report ) {
			return;
		}

		copyButton.addEventListener( 'click', function () {
			report.select();

			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( report.value ).then( function () {
					copyButton.textContent = strings.copied;
				} );

				return;
			}

			document.execCommand( 'copy' );
			copyButton.textContent = strings.copied;
		} );
	}

	/**
	 * Switch every field in one ACF group on or off at once.
	 *
	 * A store with thirty fields in one group should not have to tick thirty
	 * boxes, and the buttons only change the boxes: nothing is saved until the
	 * form is, so a wrong click costs nothing.
	 */
	function setupApprovalButtons() {
		var toggleAll = function ( attribute, state ) {
			Array.prototype.forEach.call( document.querySelectorAll( '[' + attribute + ']' ), function ( button ) {
				button.addEventListener( 'click', function () {
					var table = document.getElementById( button.getAttribute( attribute ) );

					if ( ! table ) {
						return;
					}

					Array.prototype.forEach.call( table.querySelectorAll( 'input[data-kzsm-approval]' ), function ( box ) {
						box.checked = state;
					} );
				} );
			} );
		};

		toggleAll( 'data-kzsm-show-all', true );
		toggleAll( 'data-kzsm-show-none', false );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-kzsm-image-picker]' ), setupImagePicker );
		setupAccentPreview();
		setupReportCopy();
		setupApprovalButtons();
	} );
} )();
