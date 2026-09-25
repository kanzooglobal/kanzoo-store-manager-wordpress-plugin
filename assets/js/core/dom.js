/**
 * Element construction helpers.
 *
 * Every node in the portal is built here, through `createElement` and
 * `textContent`, which is what makes a product name, a customer name or a
 * custom field value structurally unable to become markup, whatever it
 * contains. The one exception is the description editor in `ui/richtext.js`,
 * whose job is formatted markup: it parses stored content in an inert document,
 * checks every element and attribute, and only then hands it to the page.
 */

const SVG_NS = 'http://www.w3.org/2000/svg';
const XLINK_NS = 'http://www.w3.org/1999/xlink';

/** Attributes that must be assigned as properties, not attributes. */
const PROPERTIES = new Set( [ 'value', 'checked', 'selected', 'disabled', 'indeterminate' ] );

/**
 * Append a child, an array of children, or a text value to a node.
 *
 * @param {Node}  parent Target node.
 * @param {*}     child  Child value.
 */
function append( parent, child ) {
	if ( child === null || child === undefined || child === false || child === true ) {
		return;
	}

	if ( Array.isArray( child ) ) {
		child.forEach( ( item ) => append( parent, item ) );

		return;
	}

	if ( child instanceof Node ) {
		parent.appendChild( child );

		return;
	}

	parent.appendChild( document.createTextNode( String( child ) ) );
}

/**
 * Create an element.
 *
 * @param {string} tag      Tag name.
 * @param {Object} props    Attributes, properties, `dataset`, and `on*` handlers.
 * @param {...*}   children Children.
 *
 * @return {HTMLElement} The element.
 */
export function el( tag, props = {}, ...children ) {
	const node = document.createElement( tag );

	applyProps( node, props );
	append( node, children );

	return node;
}

/**
 * Apply a props object to an element.
 *
 * @param {Element} node  Target element.
 * @param {Object}  props Props.
 */
function applyProps( node, props ) {
	if ( ! props ) {
		return;
	}

	Object.keys( props ).forEach( ( key ) => {
		const value = props[ key ];

		if ( value === null || value === undefined || value === false ) {
			return;
		}

		if ( key === 'dataset' ) {
			Object.assign( node.dataset, value );

			return;
		}

		if ( key === 'style' && typeof value === 'object' ) {
			// A custom property can only be set through setProperty().
			Object.keys( value ).forEach( ( name ) => {
				if ( name.startsWith( '--' ) ) {
					node.style.setProperty( name, value[ name ] );
				} else {
					node.style[ name ] = value[ name ];
				}
			} );

			return;
		}

		if ( key.startsWith( 'on' ) && typeof value === 'function' ) {
			node.addEventListener( key.slice( 2 ).toLowerCase(), value );

			return;
		}

		if ( PROPERTIES.has( key ) ) {
			node[ key ] = value;

			return;
		}

		node.setAttribute( key, value === true ? '' : String( value ) );
	} );
}

/**
 * Reference an icon from the inlined sprite.
 *
 * @param {string} name      Icon id without the `kzsm-icon-` prefix.
 * @param {string} modifier  Optional size modifier class, e.g. `kzsm-icon--sm`.
 *
 * @return {SVGElement} The icon.
 */
export function icon( name, modifier = '' ) {
	const svg = document.createElementNS( SVG_NS, 'svg' );

	svg.setAttribute( 'class', `kzsm-icon${ modifier ? ' ' + modifier : '' }` );
	svg.setAttribute( 'aria-hidden', 'true' );
	svg.setAttribute( 'focusable', 'false' );

	const use = document.createElementNS( SVG_NS, 'use' );
	const href = `#kzsm-icon-${ name }`;

	use.setAttribute( 'href', href );
	use.setAttributeNS( XLINK_NS, 'xlink:href', href );
	svg.appendChild( use );

	return svg;
}

/**
 * Replace a node's children.
 *
 * @param {Element} node     Target node.
 * @param {...*}    children New children.
 */
export function replaceChildren( node, ...children ) {
	node.textContent = '';
	append( node, children );
}

/**
 * Find the first matching element.
 *
 * @param {string}          selector CSS selector.
 * @param {ParentNode}      scope    Search scope.
 *
 * @return {Element|null} The element.
 */
export function find( selector, scope = document ) {
	return scope.querySelector( selector );
}

/**
 * Find every matching element.
 *
 * @param {string}     selector CSS selector.
 * @param {ParentNode} scope    Search scope.
 *
 * @return {Element[]} The elements.
 */
export function findAll( selector, scope = document ) {
	return Array.from( scope.querySelectorAll( selector ) );
}

/**
 * Elements inside a container that can receive keyboard focus.
 *
 * @param {Element} container Container.
 *
 * @return {HTMLElement[]} Focusable elements.
 */
export function focusable( container ) {
	return findAll(
		'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
		container
	).filter( ( node ) => node.offsetParent !== null || node === document.activeElement );
}
