/**
 * Rendering the custom fields an administrator approved.
 *
 * The editor never decides what a field is or where it is stored; it renders
 * the schema the server sends and reports back values under the same keys.
 * A field type this file cannot render gets no control at all, only a note,
 * and its value is never sent — the server refuses to offer one, and this is
 * the second half of that promise. Showing an empty control over a value it
 * cannot represent is how a save wipes it.
 */

import { el, replaceChildren } from '../core/dom.js';
import {
	checkbox,
	field,
	input,
	section,
	select,
	setFieldError,
	textarea,
	toggle,
	card,
	button,
	iconButton,
	setBusy,
} from '../ui/components.js';
import { pickImages, pickFiles, uploadFile } from '../ui/media-picker.js';
import { richText } from '../ui/richtext.js';
import { sprintf } from '../core/format.js';

/**
 * The field types this file draws. Anything else is shown, read-only, and
 * never sent: a control that cannot hold a value faithfully would save over
 * it.
 */
const DRAWN = [
	'text',
	'textarea',
	'richtext',
	'number',
	'email',
	'url',
	'date',
	'datetime',
	'select',
	'radio',
	'toggle',
	'checkbox',
	'multiselect',
	'checkbox_group',
	'image',
	'gallery',
	'file',
];

const TIME = /^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/;
const HEX = /^#([0-9a-f]{3}){1,2}$/i;

/**
 * Whether one "show this field when…" rule holds for a value.
 *
 * Read the way ACF reads each operator, and the way the server reads them
 * again when a save arrives (FieldConditions): the two have to agree, or a
 * person could be asked for a field they cannot see. A yes-or-no field's value
 * compares as "1" or "0" and counts as empty when off; a list holds a value
 * when any of its entries is that value.
 *
 * @param {Object} rule `operator` and `value`.
 * @param {*}      raw  The other field's current value.
 *
 * @return {boolean} Whether the rule holds.
 */
function ruleHolds( rule, raw ) {
	// Trimmed, as the server compares the value it would store, which is trimmed.
	const value = typeof raw === 'boolean' || Array.isArray( raw ) ? raw : String( raw ?? '' ).trim();
	const list = Array.isArray( value ) ? value.map( String ) : null;
	const text = typeof value === 'boolean' ? ( value ? '1' : '0' ) : ( list ? list.join( ',' ) : value );
	const expected = String( rule.value ?? '' );
	const blank = typeof value === 'boolean' ? ! value : ( list ? list.length === 0 : value === '' );
	const numeric = ! list && typeof value !== 'boolean' && value.trim() !== '' && ! Number.isNaN( Number( value ) );

	switch ( rule.operator ) {
		case '==':
			return list ? list.includes( expected ) : text === expected;
		case '!=':
			return list ? ! list.includes( expected ) : text !== expected;
		case '==empty':
			return blank;
		case '!=empty':
			return ! blank;
		case '==contains':
			return list ? list.includes( expected ) : text.includes( expected );
		case '!=contains':
			return list ? ! list.includes( expected ) : ! text.includes( expected );
		case '==pattern':
			try {
				// Unicode-aware and case-blind, as the server's /iu pattern is.
				return new RegExp( expected, 'iu' ).test( text );
			} catch ( error ) {
				// A pattern this browser cannot read shows the field.
				return true;
			}
		case '<':
			return list ? list.length < parseFloat( expected ) : numeric && Number( value ) < parseFloat( expected );
		case '>':
			return list ? list.length > parseFloat( expected ) : numeric && Number( value ) > parseFloat( expected );
	}

	// The server only sends operators it can follow; anything else shows.
	return true;
}

/**
 * Whether a field with these rules is shown: any group whose rules all hold.
 *
 * @param {Array}    conditional Groups of rules; empty means always shown.
 * @param {Function} valueOf     Returns a field's current value by key.
 *
 * @return {boolean} Whether the field is shown.
 */
function isShown( conditional, valueOf ) {
	if ( ! Array.isArray( conditional ) || conditional.length === 0 ) {
		return true;
	}

	return conditional.some( ( group ) => Array.isArray( group ) && group.every( ( rule ) => ruleHolds( rule, valueOf( rule.field ) ) ) );
}

/**
 * Build the custom field sections for a product.
 *
 * `idPrefix` starts the id of every control, label and field this draws. A
 * screen that shows the same fields more than once — one set per variation —
 * has to give each set its own, because a label points at the first control
 * in the page with its id: with one prefix for all of them, clicking a label
 * in the second variation changed the first, and the first then saved a value
 * nobody chose for it.
 *
 * A field whose conditions hide it — "show Warranty years only when Has
 * warranty is on" — is hidden as soon as the value it depends on changes, and
 * `isHidden()` says so, because a hidden field's value must not be sent: it
 * could not be seen, so any change to it was not one the person meant to save,
 * and an empty value would delete what it holds.
 *
 * @param {Object}   context  View context.
 * @param {Object}   record   Product record, carrying the field schema.
 * @param {Function} onChange Called with (key, value) whenever a field changes.
 * @param {Object}   options  `idPrefix`, defaulting to `kzsm-cf-`.
 *
 * @return {{sections: Array, controls: Object, values: Object, isHidden: Function, show: Function}} Rendered state.
 */
export function buildCustomFields( context, record, onChange, options = {} ) {
	const { strings } = context;
	const idPrefix = options.idPrefix || 'kzsm-cf-';
	const definitions = Array.isArray( record.customFields ) ? record.customFields : [];
	const groups = Array.isArray( record.customFieldSections ) ? record.customFieldSections : [];
	const media = record.customFieldMedia || {};
	const stored = record.customFieldValues || {};
	const values = { ...stored };
	const controls = {};
	const nodes = {};
	const sectionNodes = [];
	const hidden = new Set();
	const isHidden = ( key ) => hidden.has( key );

	if ( definitions.length === 0 ) {
		return { sections: [], controls, values, isHidden, show: () => {} };
	}

	/**
	 * Show and hide fields to match their conditions, and a section with it
	 * when nothing in it is left to show.
	 */
	const refreshVisibility = () => {
		/*
		 * A field its own conditions hide is not sent, so the server works out
		 * the rules that depend on it from what is stored, and this does too.
		 * Reading what was typed into it instead would show a field the save
		 * then skips. Hiding one field can hide another that depends on it, so
		 * the rules are read again until nothing changes; a set of rules that
		 * depend on each other in a circle stops after one pass per field.
		 */
		const valueOf = ( key ) => ( hidden.has( key ) || ! ( key in values ) ? stored[ key ] : values[ key ] );

		for ( let pass = 0, changed = true; changed && pass <= definitions.length; pass++ ) {
			changed = false;

			definitions.forEach( ( definition ) => {
				const shown = isShown( definition.conditional, valueOf );

				if ( shown === hidden.has( definition.key ) ) {
					changed = true;

					if ( shown ) {
						hidden.delete( definition.key );
					} else {
						hidden.add( definition.key );
					}
				}
			} );
		}

		definitions.forEach( ( definition ) => {
			if ( nodes[ definition.key ] ) {
				nodes[ definition.key ].hidden = hidden.has( definition.key );
			}
		} );

		sectionNodes.forEach( ( { node, keys } ) => {
			node.hidden = keys.every( ( key ) => hidden.has( key ) );
		} );
	};

	const set = ( key, value ) => {
		values[ key ] = value;
		refreshVisibility();
		onChange( key, value );
	};

	const draw = ( definition ) => {
		const node = renderField( context, definition, values, media, set, controls, strings, idPrefix );

		nodes[ definition.key ] = node;

		return node;
	};

	const drawn = new Set();

	const sectionFor = ( id, label ) => {
		const inGroup = definitions.filter( ( definition ) => definition.section === id );

		if ( inGroup.length === 0 ) {
			return null;
		}

		inGroup.forEach( ( definition ) => drawn.add( definition.key ) );

		const body = card( {
			body: el( 'div', { class: 'kzsm-fieldset' }, inGroup.map( draw ) ),
		} );

		const node = section( { title: label, body } );

		sectionNodes.push( { node, keys: inGroup.map( ( definition ) => definition.key ) } );

		return node;
	};

	const sections = groups.map( ( group ) => sectionFor( group.id, group.label ) ).filter( Boolean );

	// A field whose section never arrived would otherwise not be drawn at all:
	// no gap, no message, and an editor that looks complete while silently
	// leaving out part of the product. The server already guarantees a section
	// for every field it offers; this is the second lock on the same door.
	const orphans = definitions.filter( ( definition ) => ! drawn.has( definition.key ) );

	if ( orphans.length > 0 ) {
		const node = section( {
			title: strings.sectionMoreDetails,
			body: card( {
				body: el( 'div', { class: 'kzsm-fieldset' }, orphans.map( draw ) ),
			} ),
		} );

		sectionNodes.push( { node, keys: orphans.map( ( definition ) => definition.key ) } );
		sections.push( node );
	}

	// A field this file cannot draw is never sent, so it is not held here.
	definitions.forEach( ( definition ) => {
		if ( ! DRAWN.includes( definition.type ) ) {
			delete values[ definition.key ];
		}
	} );

	refreshVisibility();

	/**
	 * Show a value the store now holds in a field's box, after a save.
	 *
	 * The editors adopt what the store kept as the field's value; this makes
	 * the box say the same, so nothing is typed over a number the screen no
	 * longer holds. Only boxes that hold one value are redrawn: a text box, a
	 * drop-down, a date, a switch. Photos, files, lists and formatted text
	 * keep what they show, and the value is still adopted.
	 *
	 * @param {string} key   Field key.
	 * @param {*}      value Stored value.
	 */
	const show = ( key, value ) => {
		const control = controls[ key ];
		const single = control && control.matches && control.matches( 'input, select, textarea' ) ? control : null;
		const switches = control && ! single && control.querySelectorAll ? control.querySelectorAll( 'input[type="checkbox"]' ) : [];

		values[ key ] = value;

		if ( single && single.type === 'checkbox' ) {
			single.checked = Boolean( value );
		} else if ( single && single.type === 'datetime-local' ) {
			single.value = String( value ?? '' ).replace( ' ', 'T' ).slice( 0, 16 );
		} else if ( single && single.type !== 'file' ) {
			single.value = value ?? '';
		} else if ( switches.length === 1 && control.querySelectorAll( 'input' ).length === 1 ) {
			switches[ 0 ].checked = Boolean( value );
		}

		refreshVisibility();
	};

	return { sections, controls, values, isHidden, show };
}

/**
 * Render one field according to its declared type.
 *
 * @param {Object}   context     View context.
 * @param {Object}   definition  Field schema.
 * @param {Object}   values      Current values by key.
 * @param {Object}   media       Rendered image records by key.
 * @param {Function} set         Records a change.
 * @param {Object}   controls    Collects controls so errors can find them.
 * @param {Object}   strings     Translated text.
 * @param {string}   idPrefix    Starts every id this field draws.
 *
 * @return {Node|null} Field node.
 */
function renderField( context, definition, values, media, set, controls, strings, idPrefix ) {
	const { key, label, type, description, placeholder, required } = definition;
	const id = `${ idPrefix }${ key.replace( /[^A-Za-z0-9_-]/g, '-' ) }`;
	const value = values[ key ];
	const readOnly = definition.editable === false;

	const common = {
		id,
		name: key,
		placeholder: placeholder || '',
		required: Boolean( required ),
		disabled: readOnly,
	};

	const wrap = ( control ) => {
		controls[ key ] = control;

		return field( {
			id,
			label,
			control,
			help: description || '',
			optional: ! required,
			optionalLabel: required ? '' : strings.optionalLabel,
		} );
	};

	const format = ( definition.validation && definition.validation.format ) || '';

	switch ( type ) {
		case 'textarea':
			return wrap(
				textarea( {
					...common,
					value: value || '',
					rows: 4,
					onInput: ( event ) => set( key, event.target.value ),
				} )
			);

		case 'richtext': {
			/*
			 * The same editor the product description uses, which parses
			 * stored markup without running it and falls back to the plain
			 * box for anything it could not hand back unchanged. The server
			 * filters what is saved either way.
			 */
			if ( readOnly ) {
				return wrap( textarea( { ...common, value: value || '', rows: 8 } ) );
			}

			const built = richText( {
				id,
				rows: 8,
				value: value || '',
				strings,
				onChange: ( html ) => set( key, html ),
			} );

			const node = field( {
				id,
				label,
				control: built.element,
				help: description || '',
				optional: ! required,
				optionalLabel: required ? '' : strings.optionalLabel,
			} );

			controls[ key ] = built.control;

			return node;
		}

		case 'number':
			return wrap(
				input( {
					...common,
					type: 'number',
					step: 'any',
					value: value || '',
					onInput: ( event ) => set( key, event.target.value ),
				} )
			);

		case 'email':
		case 'url':
		case 'date':
			return wrap(
				input( {
					...common,
					type,
					value: value || '',
					onInput: ( event ) => set( key, event.target.value ),
				} )
			);

		case 'datetime':
			return wrap(
				input( {
					...common,
					type: 'datetime-local',
					// The server stores a space between date and time; the
					// control needs the "T" the HTML format uses.
					value: ( value || '' ).replace( ' ', 'T' ).slice( 0, 16 ),
					onInput: ( event ) => set( key, event.target.value.replace( 'T', ' ' ) ),
				} )
			);

		case 'select':
		case 'radio': {
			const options = definition.options || [];

			/*
			 * A value stored before its choice was taken off the list is
			 * shown as it is, so it can be seen and changed. Left out, the
			 * box would show "Not set" over a value that is still there.
			 */
			const stale = value && ! options.some( ( option ) => String( option.value ) === String( value ) )
				? [ { value: String( value ), label: sprintf( strings.choiceNoLongerOffered, String( value ) ) } ]
				: [];

			return wrap(
				select( {
					...common,
					value: value || '',
					choices: [ { value: '', label: strings.notSet } ].concat( options, stale ),
					onChange: ( next ) => set( key, next ),
				} )
			);
		}

		case 'toggle': {
			const control = toggle( {
				id,
				label,
				description: description || '',
				checked: Boolean( value ),
				disabled: readOnly,
				onChange: ( next ) => set( key, next ),
			} );

			controls[ key ] = control;

			return el( 'div', { class: 'kzsm-field' }, control, el( 'p', { class: 'kzsm-error', hidden: true } ) );
		}

		case 'checkbox': {
			const control = checkbox( {
				id,
				label,
				description: description || '',
				checked: Boolean( value ),
				disabled: readOnly,
				onChange: ( next ) => set( key, next ),
			} );

			controls[ key ] = control;

			return el( 'div', { class: 'kzsm-field' }, control, el( 'p', { class: 'kzsm-error', hidden: true } ) );
		}

		case 'multiselect':
		case 'checkbox_group':
			return renderChoices( definition, id, values, set, controls, strings, readOnly );

		case 'image':
		case 'gallery':
			return renderImages( context, definition, id, values, media, set, controls, strings, readOnly );

		case 'file':
			return renderFile( context, definition, id, media, set, controls, strings, readOnly );

		case 'text': {
			/*
			 * A time picker's value is shown in the browser's own time box
			 * when it holds a time that box can show; anything else stays in
			 * a text box, so a value in some other form is still visible.
			 */
			if ( 'time' === format && ( ! value || TIME.test( String( value ) ) ) ) {
				return wrap(
					input( {
						...common,
						type: 'time',
						step: 1,
						value: value || '',
						onInput: ( event ) => set( key, event.target.value ),
					} )
				);
			}

			const box = input( {
				...common,
				type: 'text',
				value: value || '',
				onInput: ( event ) => set( key, event.target.value ),
			} );

			if ( 'color' !== format || readOnly ) {
				return wrap( box );
			}

			/*
			 * A colour is typed as a code, which is what is stored and what
			 * can hold every form the field accepts. The browser's colour
			 * chooser beside it only writes a code into the box.
			 */
			const hex = ( code ) => ( HEX.test( code ) && code.length === 4 ? `#${ code[ 1 ] }${ code[ 1 ] }${ code[ 2 ] }${ code[ 2 ] }${ code[ 3 ] }${ code[ 3 ] }` : code );
			const chooser = el( 'input', {
				type: 'color',
				'aria-label': sprintf( strings.chooseColour, label ),
				value: HEX.test( String( value || '' ) ) ? hex( String( value ) ).toLowerCase() : '#000000',
				style: { flex: 'none', width: '3rem', minHeight: '2.5rem', padding: '2px' },
			} );

			chooser.addEventListener( 'input', () => {
				box.value = chooser.value;
				set( key, chooser.value );
			} );
			box.addEventListener( 'input', () => {
				if ( HEX.test( box.value ) ) {
					chooser.value = hex( box.value ).toLowerCase();
				}
			} );

			const node = wrap( box );
			const holder = el( 'div', { style: { display: 'flex', gap: '0.5rem', alignItems: 'center' } } );

			box.replaceWith( holder );
			holder.append( box, chooser );

			return node;
		}

		default:
			/*
			 * A kind of field this screen does not know how to draw. The
			 * server never offers one; this is the second lock. Nothing
			 * editable is drawn and nothing is registered, so nothing is
			 * sent and the stored value is left exactly as it is.
			 */
			return el(
				'div',
				{ class: 'kzsm-field' },
				el( 'span', { class: 'kzsm-label' }, label ),
				el( 'p', { class: 'kzsm-help' }, strings.customFieldNotEditable )
			);
	}
}

/**
 * A group of checkboxes for a field that holds several choices.
 *
 * @param {Object}   definition Field schema.
 * @param {string}   id         Control id.
 * @param {Object}   values     Current values.
 * @param {Function} set        Records a change.
 * @param {Object}   controls   Control registry.
 * @param {Object}   strings    Translated text.
 * @param {boolean}  readOnly   Whether the field may be edited.
 *
 * @return {Node} Field node.
 */
function renderChoices( definition, id, values, set, controls, strings, readOnly ) {
	const { key, label, description } = definition;
	const chosen = Array.isArray( values[ key ] ) ? values[ key ].map( String ) : [];

	/*
	 * Choices stored before they were taken off the list are shown, ticked,
	 * after the ones still offered, so they can be seen and unticked. Hidden,
	 * they could not be removed, and the field could not be saved at all: the
	 * server refuses a list holding a choice it no longer offers.
	 */
	const offered = definition.options || [];
	const stale = chosen
		.filter( ( entry ) => ! offered.some( ( option ) => String( option.value ) === entry ) )
		.map( ( entry ) => ( { value: entry, label: sprintf( strings.choiceNoLongerOffered, entry ) } ) );
	const options = offered.concat( stale );

	const group = el(
		'div',
		{ class: 'kzsm-checkbox-list', role: 'group', 'aria-label': label },
		options.map( ( option, index ) =>
			checkbox( {
				// Numbered, because two values can clean up to the same id.
				id: `${ id }-${ index }-${ String( option.value ).replace( /[^A-Za-z0-9_-]/g, '-' ) }`,
				label: option.label,
				checked: chosen.includes( String( option.value ) ),
				disabled: readOnly,
				onChange: ( on ) => {
					const next = ( Array.isArray( values[ key ] ) ? values[ key ] : [] )
						.map( String )
						.filter( ( entry ) => entry !== String( option.value ) );

					if ( on ) {
						next.push( String( option.value ) );
					}

					set( key, next );
				},
			} )
		)
	);

	controls[ key ] = group;

	return el(
		'div',
		{ class: 'kzsm-field' },
		el( 'span', { class: 'kzsm-label' }, label ),
		group,
		description ? el( 'p', { class: 'kzsm-help' }, description ) : null,
		el( 'p', { class: 'kzsm-error', hidden: true } )
	);
}

/**
 * An image or gallery field, reusing the portal's own picker.
 *
 * @param {Object}   context    View context.
 * @param {Object}   definition Field schema.
 * @param {string}   id         Control id.
 * @param {Object}   values     Current values.
 * @param {Object}   media      Rendered image records by key.
 * @param {Function} set        Records a change.
 * @param {Object}   controls   Control registry.
 * @param {Object}   strings    Translated text.
 * @param {boolean}  readOnly   Whether the field may be edited.
 *
 * @return {Node} Field node.
 */
function renderImages( context, definition, id, values, media, set, controls, strings, readOnly ) {
	const { key, label, description, type } = definition;
	const multiple = 'gallery' === type;
	const slot = el( 'div', { class: multiple ? 'kzsm-photo-grid' : 'kzsm-photo' } );

	let held = multiple
		? ( Array.isArray( media[ key ] ) ? media[ key ].slice() : [] )
		: ( media[ key ] || null );

	/*
	 * A gallery is a sequence, so it is reordered the way the product's own
	 * gallery is: with buttons, because dragging is hard on a touch screen
	 * and impossible from a keyboard.
	 */
	const move = ( from, to ) => {
		held.splice( to, 0, held.splice( from, 1 )[ 0 ] );
		set( key, held.map( ( entry ) => entry.id ) );
		draw();
	};

	const remove = ( index ) => {
		if ( multiple ) {
			held.splice( index, 1 );
			set( key, held.map( ( entry ) => entry.id ) );
		} else {
			// No photo is sent as nothing, the way it is stored.
			held = null;
			set( key, '' );
		}

		draw();
	};

	/*
	 * A photo the library can no longer show — deleted, or not a photo — is
	 * kept in its place and said to be gone, rather than left out: the field
	 * is saved from what is drawn here, so leaving it out would drop it the
	 * next time anything else in the field changed.
	 */
	const picture = ( item ) =>
		item.missing
			? el( 'span', { class: 'kzsm-media-tile__missing' }, strings.photoNoLongerAvailable )
			: el( 'img', { src: item.url, alt: item.alt || '' } );

	const actions = ( index, count ) => {
		if ( ! multiple ) {
			return button( {
				label: strings.removePhoto,
				variant: 'ghost',
				iconName: 'close',
				onClick: () => remove( index ),
			} );
		}

		return [
			iconButton( {
				label: sprintf( strings.movePhotoEarlier, index + 1 ),
				iconName: 'chevron-left',
				disabled: index === 0,
				onClick: () => move( index, index - 1 ),
			} ),
			iconButton( {
				label: sprintf( strings.movePhotoLater, index + 1 ),
				iconName: 'chevron-right',
				disabled: index === count - 1,
				onClick: () => move( index, index + 1 ),
			} ),
			iconButton( {
				label: sprintf( strings.removePhotoNumbered, index + 1 ),
				iconName: 'close',
				onClick: () => remove( index ),
			} ),
		];
	};

	const draw = () => {
		const items = multiple ? held : [ held ].filter( Boolean );

		replaceChildren(
			slot,
			items.map( ( item, index ) =>
				el(
					'div',
					{ class: multiple ? 'kzsm-photo-grid__item' : 'kzsm-photo__frame' },
					picture( item ),
					readOnly ? null : el( 'div', { class: 'kzsm-photo-grid__actions' }, actions( index, items.length ) )
				)
			)
		);

		if ( readOnly ) {
			if ( items.length === 0 ) {
				slot.appendChild( el( 'p', { class: 'kzsm-help' }, strings.nothingChosen ) );
			}

			return;
		}

		slot.appendChild(
			button( {
				label: multiple ? strings.addPhotos : strings.choosePhoto,
				variant: 'secondary',
				iconName: multiple ? 'plus' : 'image',
				onClick: async () => {
					const picked = await pickImages( context, {
						multiple,
						exclude: multiple ? held.map( ( entry ) => entry.id ) : [],
					} );

					if ( ! picked ) {
						return;
					}

					if ( multiple ) {
						held = held.concat( picked );
						set( key, held.map( ( entry ) => entry.id ) );
					} else {
						held = picked[ 0 ];
						set( key, held.id );
					}

					draw();
				},
			} )
		);
	};

	draw();
	controls[ key ] = slot;

	return el(
		'div',
		{ class: 'kzsm-field', id },
		el( 'span', { class: 'kzsm-label' }, label ),
		slot,
		description ? el( 'p', { class: 'kzsm-help' }, description ) : null,
		el( 'p', { class: 'kzsm-error', hidden: true } )
	);
}

/**
 * A file field: a care sheet, a manual, a certificate.
 *
 * Shown by name, kind and size, with a link to open it, never as the number it
 * is stored under. Nothing here assumes the file is a photo. It can be
 * uploaded, chosen from the files already in the library, replaced or
 * removed; the server decides what is accepted, and says why when it is not.
 *
 * @param {Object}   context    View context.
 * @param {Object}   definition Field schema.
 * @param {string}   id         Control id.
 * @param {Object}   media      File records by key.
 * @param {Function} set        Records a change.
 * @param {Object}   controls   Control registry.
 * @param {Object}   strings    Translated text.
 * @param {boolean}  readOnly   Whether the field may be edited.
 *
 * @return {Node} Field node.
 */
function renderFile( context, definition, id, media, set, controls, strings, readOnly ) {
	const { key, label, description } = definition;
	const rules = definition.validation || {};
	const types = Array.isArray( rules.mimeTypes ) ? rules.mimeTypes.map( String ) : [];
	const slot = el( 'div', { class: 'kzsm-stack' } );
	const errorNode = el( 'p', { class: 'kzsm-error', hidden: true } );
	let held = media[ key ] || null;

	const node = el(
		'div',
		{ class: 'kzsm-field', id },
		el( 'span', { class: 'kzsm-label' }, label ),
		slot,
		description ? el( 'p', { class: 'kzsm-help' }, description ) : null,
		types.length ? el( 'p', { class: 'kzsm-help' }, sprintf( strings.fileKindsAccepted, types.map( ( type ) => type.toUpperCase() ).join( ', ' ) ) ) : null,
		errorNode
	);

	const showError = ( message ) => setFieldError( node, message );

	/*
	 * A hidden file input rather than a styled one, as in the photo picker:
	 * the button beside it is what the person presses.
	 */
	const picker = el( 'input', {
		type: 'file',
		class: 'kzsm-sr-only',
		tabindex: -1,
		'aria-hidden': 'true',
		accept: types.map( ( type ) => `.${ type }` ).join( ',' ),
	} );

	const choose = ( record ) => {
		held = record;
		set( key, record ? record.id : '' );
		showError( '' );
		draw();
	};

	const draw = () => {
		const summary = ( () => {
			if ( ! held ) {
				return el( 'p', { class: 'kzsm-help' }, strings.noFileChosen );
			}

			if ( held.missing ) {
				return el( 'p', { class: 'kzsm-help' }, strings.fileNoLongerAvailable );
			}

			return el(
				'div',
				{ style: { display: 'flex', gap: '0.75rem', alignItems: 'center' } },
				held.icon ? el( 'img', { src: held.icon, alt: '', width: 24, height: 32 } ) : null,
				el(
					'div',
					{},
					el( 'a', { href: held.url, target: '_blank', rel: 'noopener noreferrer' }, held.filename || held.title ),
					el( 'p', { class: 'kzsm-help' }, [ held.typeLabel, held.sizeLabel ].filter( Boolean ).join( ' · ' ) )
				)
			);
		} )();

		if ( readOnly ) {
			replaceChildren( slot, summary );

			return;
		}

		const uploadButton = button( {
			label: held ? strings.replaceFile : strings.uploadFile,
			variant: 'secondary',
			iconName: 'upload',
			onClick: () => picker.click(),
		} );

		picker.onchange = async () => {
			const file = picker.files && picker.files[ 0 ];

			if ( ! file ) {
				return;
			}

			setBusy( uploadButton, true );
			showError( '' );

			try {
				choose( await uploadFile( context, file, { types, maxSize: rules.maxSize || 0 } ) );
			} catch ( error ) {
				// What was there stays; the reason is shown on the field.
				showError( error.message || strings.genericError );
			} finally {
				setBusy( uploadButton, false );
				picker.value = '';
			}
		};

		replaceChildren(
			slot,
			summary,
			el(
				'div',
				{ class: 'kzsm-photo__actions' },
				uploadButton,
				button( {
					label: strings.chooseFile,
					variant: 'ghost',
					iconName: 'search',
					onClick: async () => {
						const picked = await pickFiles( context, { types } );

						if ( picked ) {
							choose( picked );
						}
					},
				} ),
				held
					? button( {
						label: strings.removeFile,
						variant: 'ghost',
						iconName: 'close',
						// No file is sent as nothing, the way it is stored.
						onClick: () => choose( null ),
					} )
					: null,
				picker
			)
		);
	};

	draw();
	controls[ key ] = slot;

	return node;
}

/**
 * Show an error against a custom field.
 *
 * @param {Object} controls Control registry from `buildCustomFields`.
 * @param {string} key      Field key.
 * @param {string} message  Message, or '' to clear.
 *
 * @return {boolean} True when the message was shown somewhere.
 */
export function setCustomFieldError( controls, key, message ) {
	const control = controls[ key ];

	if ( ! control || ! control.isConnected ) {
		return false;
	}

	const fieldNode = control.closest( '.kzsm-field' );

	if ( ! fieldNode ) {
		return false;
	}

	setFieldError( fieldNode, message );

	return true;
}
