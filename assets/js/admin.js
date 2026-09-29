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

	/**
	 * Fill in a translated message's placeholders, numbered (%1$s) or not (%s).
	 *
	 * @param {string} message Translated message.
	 * @param {Array}  values  Values, in order.
	 * @return {string} The message.
	 */
	function fill( message, values ) {
		var next = 0;

		return String( message || '' ).replace( /%(?:(\d+)\$)?s/g, function ( match, index ) {
			var value = values[ index ? Number( index ) - 1 : next++ ];

			return undefined === value ? match : String( value );
		} );
	}

	/**
	 * Make an element holding only text.
	 *
	 * Everything the field check shows comes from field and product names that
	 * anyone with access to ACF or the products could have typed, so it is only
	 * ever set as text, never as markup.
	 *
	 * @param {string} tag  Tag name.
	 * @param {string} text Text.
	 * @return {HTMLElement} The element.
	 */
	function textElement( tag, text ) {
		var element = document.createElement( tag );

		element.textContent = text;

		return element;
	}

	/**
	 * Draw a field check's answer.
	 *
	 * @param {HTMLElement} result Where to draw it.
	 * @param {Object}      report The check, from the REST API.
	 * @param {Object}      fc     The check's strings.
	 */
	function drawFieldCheck( result, report, fc ) {
		var words = fc.words || {};
		var fields = report.fields || [];
		var shown = fields.filter( function ( field ) {
			return field.shown;
		} ).length;
		var product = report.product || {};

		result.textContent = '';
		result.appendChild( textElement( 'p', fill( fc.summary, [ product.name, product.typeName || product.type, shown, fields.length ] ) ) );

		var warn = function ( text ) {
			var warning = result.appendChild( textElement( 'p', text ) );

			warning.className = 'kzsm-field-check-warning';
			warning.style.color = '#b32d2e';
		};

		if ( ! report.acf ) {
			warn( fc.noAcf );
		}

		if ( report.failed ) {
			warn( fc.readFail );
		}

		if ( report.notLoaded && report.notLoaded.length ) {
			warn( fc.notLoaded + ' ' + report.notLoaded.join( ', ' ) );
		}

		if ( report.byRole && report.byRole.length ) {
			result.appendChild( textElement( 'p', fill( fc.byRole, [ report.byRole.join( ', ' ) ] ) ) );
		}

		if ( report.acf && ! fields.length ) {
			result.appendChild( textElement( 'p', fc.noFields ) );

			return;
		}

		if ( ! fields.length ) {
			return;
		}

		var table = document.createElement( 'table' );
		var head = table.appendChild( document.createElement( 'thead' ) ).appendChild( document.createElement( 'tr' ) );
		var body = table.appendChild( document.createElement( 'tbody' ) );

		table.className = 'widefat striped kzsm-field-check-table';
		table.style.maxWidth = '72em';

		( fc.columns || [] ).forEach( function ( column ) {
			head.appendChild( textElement( 'th', column ) ).setAttribute( 'scope', 'col' );
		} );

		fields.forEach( function ( field ) {
			var row = body.appendChild( document.createElement( 'tr' ) );
			var name = textElement( 'td', field.label || field.name );

			if ( field.name && field.name !== field.label ) {
				name.appendChild( document.createElement( 'br' ) );
				name.appendChild( textElement( 'code', field.name ) );
			}

			row.dataset.kzsmFieldKey = field.key;
			row.appendChild( textElement( 'td', field.group ) );
			row.appendChild( name );
			row.appendChild( textElement( 'td', field.type ) );
			row.appendChild( textElement( 'td', words[ field.approved ] || field.approved ) );
			row.appendChild( textElement( 'td', words[ field.stored ] || field.stored ) );
			row.appendChild( textElement( 'td', field.shown ? words.shown : field.reason ) );
		} );

		result.appendChild( table );
	}

	/**
	 * The Diagnostics tab's field check.
	 *
	 * It asks the REST API rather than this page, because the answer has to be
	 * worked out where the portal runs, outside wp-admin.
	 */
	function setupFieldCheck() {
		var form = document.getElementById( 'kzsm-field-check' );
		var input = document.getElementById( 'kzsm-field-check-id' );
		var button = document.getElementById( 'kzsm-field-check-run' );
		var result = document.getElementById( 'kzsm-field-check-result' );
		var fc = strings.fieldCheck || {};

		if ( ! form || ! input || ! button || ! result || ! fc.url || ! window.fetch ) {
			return;
		}

		form.addEventListener( 'submit', function ( event ) {
			var id = parseInt( input.value, 10 );

			event.preventDefault();

			if ( ! id || id < 1 ) {
				result.textContent = fc.enterId;
				input.focus();

				return;
			}

			button.disabled = true;
			result.textContent = fc.checking;

			window.fetch( fc.url + id, {
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': fc.nonce },
			} ).then( function ( response ) {
				return response.json().catch( function () {
					return {};
				} ).then( function ( body ) {
					if ( ! response.ok || ! body || ! body.data ) {
						result.textContent = body && body.message ? body.message : fc.failed;

						return;
					}

					drawFieldCheck( result, body.data, fc );
				} );
			} ).catch( function () {
				result.textContent = fc.failed;
			} ).then( function () {
				button.disabled = false;
			} );
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-kzsm-image-picker]' ), setupImagePicker );
		setupAccentPreview();
		setupReportCopy();
		setupApprovalButtons();
		setupFieldCheck();
	} );
} )();
