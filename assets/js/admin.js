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
	 * Wire up the logo picker.
	 */
	function setupLogoPicker() {
		var chooseButton = document.getElementById( 'kzsm-logo-choose' );
		var removeButton = document.getElementById( 'kzsm-logo-remove' );
		var field = document.getElementById( 'kzsm-logo-id' );
		var preview = document.getElementById( 'kzsm-logo-preview' );
		var frame = null;

		if ( ! chooseButton || ! field || ! preview || ! window.wp || ! window.wp.media ) {
			return;
		}

		chooseButton.addEventListener( 'click', function () {
			if ( ! frame ) {
				frame = window.wp.media( {
					title: strings.chooseLogo,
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
				removeButton.hidden = true;
			} );
		}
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

	document.addEventListener( 'DOMContentLoaded', function () {
		setupLogoPicker();
		setupReportCopy();
	} );
} )();
