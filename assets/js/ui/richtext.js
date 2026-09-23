/**
 * A formatting editor for a product's descriptions.
 *
 * A store manager should never be shown a tag. Before this, the description box
 * held raw HTML — `<p>The full description.</p>` — which is both unreadable to
 * the person whose job it is to write it and an invitation to break the markup
 * by editing around it.
 *
 * The reason it stayed raw for so long is a real one: a visual editor rewrites
 * whatever passes through it. Point one at a description built by a page builder
 * and the first keystroke can flatten work nobody can get back. So this does not
 * point one at everything.
 *
 * Content is examined first. If every element in it is one this editor can hold
 * and hand back unchanged, the visual editor is offered. If there is anything
 * else — a div, a builder's markup, an attribute this cannot round-trip — the
 * plain box stays, and the screen says why rather than pretending the choice was
 * not made. Either way the field is only ever sent when it has been edited, so
 * opening a product and saving something else cannot rewrite its description.
 *
 * Formatting runs through `document.execCommand`. It is deprecated and it is
 * also the only thing every browser implements consistently for this; the
 * alternative is several hundred lines of Range surgery whose bugs would land on
 * exactly the content this is trying to protect.
 */

import { el, replaceChildren, icon } from '../core/dom.js';
import { textarea } from './components.js';

/**
 * Elements the visual editor can hold and give back unchanged.
 */
const KEEPABLE = new Set( [
	'P', 'BR', 'STRONG', 'B', 'EM', 'I', 'U', 'A',
	'UL', 'OL', 'LI', 'H2', 'H3', 'H4', 'BLOCKQUOTE', 'HR',
] );

/**
 * Attributes the visual editor can hold, per element.
 */
const KEEPABLE_ATTRIBUTES = {
	A: new Set( [ 'href', 'title', 'target', 'rel' ] ),
};

/**
 * Link addresses a description may carry into the editor.
 *
 * Anything with a scheme outside these — `javascript:`, `data:`, `vbscript:` —
 * keeps the content out of the visual editor, and cannot be added through it.
 */
const SAFE_HREF = /^(?:https?:|mailto:|tel:|#|\/|\.|[^:]*$)/i;

/**
 * Parse markup without letting any of it do anything.
 *
 * Markup given to an element in the live page starts working at once, even
 * before the element is shown: an image begins to load, and an `onerror` on it
 * runs. A description written in wp-admin, by an importer or through the
 * WooCommerce API has not been through the portal's own filtering, so it is
 * never parsed that way. A document from DOMParser has no browsing context:
 * nothing in it loads and nothing in it runs.
 *
 * @param {string} html Markup.
 *
 * @return {HTMLElement} The parsed body, in an inert document.
 */
function parseInert( html ) {
	return new DOMParser().parseFromString( `<!DOCTYPE html><body>${ html }</body>`, 'text/html' ).body;
}

/**
 * Whether this content can survive a round trip through the visual editor.
 *
 * Conservative on purpose. A false negative costs somebody a formatting bar; a
 * false positive costs them their product description.
 *
 * @param {string} html Stored markup.
 *
 * @return {boolean} Whether it is safe to edit visually.
 */
export function canEditVisually( html ) {
	if ( typeof html !== 'string' || html.trim() === '' ) {
		return true;
	}

	// A shortcode is text the server expands later. Editing around one is fine;
	// what is not fine is an editor deciding to wrap or move it.
	if ( /\[[a-z][a-z0-9_-]*[^\]]*\]/i.test( html ) ) {
		return false;
	}

	const holder = parseInert( html );

	return Array.from( holder.querySelectorAll( '*' ) ).every( ( node ) => {
		if ( ! KEEPABLE.has( node.tagName ) ) {
			return false;
		}

		if ( node.tagName === 'A' && node.hasAttribute( 'href' ) && ! SAFE_HREF.test( node.getAttribute( 'href' ).trim() ) ) {
			return false;
		}

		const allowed = KEEPABLE_ATTRIBUTES[ node.tagName ] || new Set();

		return Array.from( node.attributes ).every( ( attribute ) => allowed.has( attribute.name.toLowerCase() ) );
	} );
}

/**
 * Block-level elements, whose presence means the markup already says where the
 * paragraphs are.
 */
const BLOCKS = 'p, div, h1, h2, h3, h4, h5, h6, ul, ol, blockquote, pre, table, figure';

/**
 * Put explicit paragraphs into content that was relying on WordPress to add them.
 *
 * A great many descriptions are stored as plain runs of text with blank lines
 * between them and no `<p>` anywhere, because WordPress inserts the paragraphs
 * when the page is rendered. In a text box that reads correctly. In an editor
 * that shows formatted content it does not: HTML collapses those newlines to
 * spaces, so two paragraphs appear as one run-on line, and saving from there
 * would lose the break the customer currently sees.
 *
 * So the same rule WordPress applies on the way out is applied here on the way
 * in: a blank line starts a paragraph, a single newline is a line break. The
 * result renders identically, and the field is still only written when somebody
 * edits it — so a description nobody touches is stored exactly as it was.
 *
 * The paragraphs are built from the parsed content, never by cutting the stored
 * text at its blank lines. A blank line can sit inside a tag, in an attribute
 * value, and cutting there turns text that was only an attribute into a tag of
 * its own: `<a title=` then a blank line then `<img onerror=…>` is one harmless
 * link until it is split, and a working image after. Only text between tags is
 * divided here, and what comes back is the parsed content written out again, so
 * it can hold nothing that `canEditVisually()` did not look at.
 *
 * @param {string} html Stored markup.
 *
 * @return {string} Markup with its paragraphs made explicit.
 */
export function toEditable( html ) {
	const text = String( html || '' );

	if ( text.trim() === '' ) {
		return text;
	}

	const holder = parseInert( text );

	// Markup that already says where its paragraphs are is left alone, as is a
	// single line that has nothing to divide.
	if ( holder.querySelector( BLOCKS ) || ! /\n/.test( text ) ) {
		return holder.innerHTML;
	}

	const doc = holder.ownerDocument;
	const out = doc.createElement( 'div' );
	let paragraph = null;

	const current = () => paragraph || ( paragraph = doc.createElement( 'p' ) );

	// Close the paragraph being built, without the line breaks and spaces at
	// either end that the old blank line left behind.
	const close = () => {
		if ( ! paragraph ) {
			return;
		}

		for ( const edge of [ 'firstChild', 'lastChild' ] ) {
			while ( paragraph[ edge ] && (
				paragraph[ edge ].nodeName === 'BR' ||
				( paragraph[ edge ].nodeType === 3 && paragraph[ edge ].data.trim() === '' )
			) ) {
				paragraph[ edge ].remove();
			}
		}

		if ( paragraph.firstChild && paragraph.firstChild.nodeType === 3 ) {
			paragraph.firstChild.data = paragraph.firstChild.data.replace( /^\s+/, '' );
		}

		if ( paragraph.lastChild && paragraph.lastChild.nodeType === 3 ) {
			paragraph.lastChild.data = paragraph.lastChild.data.replace( /\s+$/, '' );
		}

		if ( paragraph.firstChild ) {
			out.appendChild( paragraph );
		}

		paragraph = null;
	};

	for ( const node of Array.from( holder.childNodes ) ) {
		if ( node.nodeType !== 3 ) {
			current().appendChild( node );
			continue;
		}

		node.data.split( /\n\s*\n/ ).forEach( ( part, index ) => {
			if ( index > 0 ) {
				close();
			}

			part.split( '\n' ).forEach( ( line, lineIndex ) => {
				if ( lineIndex > 0 ) {
					current().appendChild( doc.createElement( 'br' ) );
				}

				if ( line !== '' ) {
					current().appendChild( doc.createTextNode( line ) );
				}
			} );
		} );
	}

	close();

	return out.innerHTML;
}

/**
 * A description field: formatting bar and editor, or the plain box.
 *
 * @param {Object} options `id`, `value`, `rows`, `onChange`, `strings`.
 *
 * @return {{element: HTMLElement, control: HTMLElement}} The field and the
 *         control a label should point at.
 */
export function richText( options = {} ) {
	const { id, value = '', rows = 10, onChange = () => {}, strings = {} } = options;

	const plain = textarea( { id, rows, value } );

	plain.addEventListener( 'input', () => onChange( plain.value ) );

	// Nothing else is offered for content this cannot hand back unchanged.
	if ( ! canEditVisually( value ) ) {
		return {
			element: el(
				'div',
				{ class: 'kzsm-richtext kzsm-richtext--plain' },
				plain,
				el( 'p', { class: 'kzsm-help' }, strings.richTextNotAvailable )
			),
			control: plain,
		};
	}

	const surface = el( 'div', {
		id,
		class: 'kzsm-richtext__surface',
		contenteditable: 'true',
		role: 'textbox',
		'aria-multiline': 'true',
		style: { minHeight: `${ rows * 1.6 }em` },
	} );

	surface.innerHTML = toEditable( value );

	let showingSource = false;

	const report = () => onChange( showingSource ? plain.value : surface.innerHTML );

	surface.addEventListener( 'input', report );

	/*
	 * Paste is where markup from anywhere else arrives. Taking the plain text
	 * keeps a description pasted from a word processor from dragging that
	 * processor's stylesheet into the shop.
	 */
	surface.addEventListener( 'paste', ( event ) => {
		event.preventDefault();

		const text = ( event.clipboardData || window.clipboardData ).getData( 'text/plain' );

		document.execCommand( 'insertText', false, text );
	} );

	const commands = [
		{ command: 'bold', iconName: 'bold', label: strings.richTextBold },
		{ command: 'italic', iconName: 'italic', label: strings.richTextItalic },
		{ command: 'formatBlock', argument: 'H3', iconName: 'heading', label: strings.richTextHeading },
		{ command: 'insertUnorderedList', iconName: 'list-bullet', label: strings.richTextBulletList },
		{ command: 'insertOrderedList', iconName: 'list-number', label: strings.richTextNumberList },
		{ command: 'createLink', iconName: 'link', label: strings.richTextLink },
		{ command: 'removeFormat', iconName: 'clear-format', label: strings.richTextClear },
	];

	const buttons = commands.map( ( entry ) => {
		const control = el(
			'button',
			{
				type: 'button',
				class: 'kzsm-richtext__tool',
				'aria-label': entry.label,
				title: entry.label,
				'aria-pressed': 'false',
			},
			icon( entry.iconName, 'kzsm-icon--sm' )
		);

		control.addEventListener( 'click', () => {
			surface.focus();

			if ( entry.command === 'createLink' ) {
				const href = window.prompt( strings.richTextLinkPrompt, 'https://' );

				// A link has to lead somewhere a customer can go.
				if ( ! href || ! SAFE_HREF.test( href.trim() ) ) {
					return;
				}

				document.execCommand( 'createLink', false, href );
			} else if ( entry.command === 'formatBlock' ) {
				// Pressing it on a heading turns it back into a paragraph, so
				// the button is a toggle rather than a one-way trip.
				const current = document.queryCommandValue( 'formatBlock' ).toUpperCase();

				document.execCommand( 'formatBlock', false, current === entry.argument ? 'P' : entry.argument );
			} else {
				document.execCommand( entry.command, false, null );
			}

			report();
			refreshToolState();
		} );

		return { entry, control };
	} );

	/**
	 * Light up the buttons that apply where the cursor is.
	 */
	const refreshToolState = () => {
		buttons.forEach( ( { entry, control } ) => {
			let active = false;

			try {
				active = entry.command === 'formatBlock'
					? document.queryCommandValue( 'formatBlock' ).toUpperCase() === entry.argument
					: document.queryCommandState( entry.command );
			} catch ( error ) {
				active = false;
			}

			control.setAttribute( 'aria-pressed', active ? 'true' : 'false' );
			control.classList.toggle( 'is-active', active );
		} );
	};

	surface.addEventListener( 'keyup', refreshToolState );
	surface.addEventListener( 'mouseup', refreshToolState );

	const body = el( 'div', {}, surface );

	// Said when HTML typed into the HTML view cannot go back to formatting.
	const sourceNote = el( 'p', { class: 'kzsm-help', hidden: true }, strings.richTextKeepHtml );

	const sourceToggle = el(
		'button',
		{ type: 'button', class: 'kzsm-richtext__source', 'aria-pressed': 'false' },
		strings.richTextShowHtml
	);

	sourceToggle.addEventListener( 'click', () => {
		showingSource = ! showingSource;

		if ( showingSource ) {
			plain.value = surface.innerHTML;
			replaceChildren( body, plain );
		} else {
			/*
			 * Whatever was typed into the HTML view is checked the same way the
			 * stored description was before it is handed to the live editor.
			 * Markup the editor cannot hold stays in the HTML view, where it is
			 * text and does nothing.
			 */
			if ( ! canEditVisually( plain.value ) ) {
				showingSource = true;
				sourceNote.hidden = false;

				return;
			}

			sourceNote.hidden = true;
			surface.innerHTML = plain.value;
			replaceChildren( body, surface );
		}

		sourceToggle.textContent = showingSource ? strings.richTextShowFormatting : strings.richTextShowHtml;
		sourceToggle.setAttribute( 'aria-pressed', showingSource ? 'true' : 'false' );
		buttons.forEach( ( { control } ) => {
			control.disabled = showingSource;
		} );

		report();
	} );

	const toolbar = el(
		'div',
		{ class: 'kzsm-richtext__toolbar', role: 'toolbar', 'aria-label': strings.richTextToolbar },
		buttons.map( ( { control } ) => control ),
		sourceToggle
	);

	return {
		element: el( 'div', { class: 'kzsm-richtext' }, toolbar, body, sourceNote ),
		control: surface,
	};
}
