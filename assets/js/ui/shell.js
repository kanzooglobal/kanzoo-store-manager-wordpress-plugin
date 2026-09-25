/**
 * The application shell: sidebar, mobile drawer, account menu, page region.
 *
 * The shell markup is rendered by the server, so it is present and correct
 * before this module runs. This file only adds behaviour to it.
 */

import { find, findAll, focusable, replaceChildren } from '../core/dom.js';

/**
 * Wires up and controls the persistent chrome around the page content.
 */
export class Shell {
	/**
	 * @param {Object} options `router`, `strings`, `defaultTitle`.
	 */
	constructor( options = {} ) {
		this.router = options.router;
		this.strings = options.strings || {};
		this.defaultTitle = options.defaultTitle || '';

		this.app = find( '#kzsm-app' );
		this.sidebar = find( '#kzsm-sidebar' );
		this.main = find( '[data-kzsm-main]' );
		this.scrim = find( '[data-kzsm-scrim]' );
		this.titleNode = find( '[data-kzsm-page-title]' );
		this.crumbSection = find( '[data-kzsm-crumb-section]' );
		this.crumbLink = find( '[data-kzsm-crumb-link]' );
		this.section = null;
		this.openNavButton = find( '[data-kzsm-open-nav]' );
		this.closeNavButton = find( '[data-kzsm-close-nav]' );
		this.accountTrigger = find( '[data-kzsm-account-trigger]' );
		this.accountMenu = find( '[data-kzsm-account-menu]' );

		this.navOpen = false;
		this.menuOpen = false;
	}

	/**
	 * Attach event listeners.
	 */
	start() {
		if ( this.openNavButton ) {
			this.openNavButton.addEventListener( 'click', () => this.toggleNav( true ) );
		}

		if ( this.closeNavButton ) {
			this.closeNavButton.addEventListener( 'click', () => this.toggleNav( false ) );
		}

		if ( this.scrim ) {
			this.scrim.addEventListener( 'click', () => this.toggleNav( false ) );
		}

		if ( this.accountTrigger ) {
			this.accountTrigger.addEventListener( 'click', ( event ) => {
				event.stopPropagation();
				this.toggleAccountMenu( ! this.menuOpen );
			} );
		}

		document.addEventListener( 'click', ( event ) => {
			if ( this.menuOpen && this.accountMenu && ! this.accountMenu.contains( event.target ) ) {
				this.toggleAccountMenu( false );
			}
		} );

		document.addEventListener( 'keydown', ( event ) => {
			if ( event.key !== 'Escape' ) {
				return;
			}

			if ( this.menuOpen ) {
				this.toggleAccountMenu( false );
				this.accountTrigger.focus();
			} else if ( this.navOpen ) {
				this.toggleNav( false );
				this.openNavButton.focus();
			}
		} );

		// A route change always closes the mobile drawer: leaving it open over
		// the page the person just navigated to hides what they asked for.
		if ( this.router ) {
			this.router.onChange( () => {
				this.toggleNav( false );
				this.toggleAccountMenu( false );
			} );
		}
	}

	/**
	 * Open or close the mobile navigation drawer.
	 *
	 * @param {boolean} open Desired state.
	 */
	toggleNav( open ) {
		if ( ! this.app || this.navOpen === open ) {
			return;
		}

		this.navOpen = open;
		this.app.classList.toggle( 'is-nav-open', open );
		document.body.style.overflow = open ? 'hidden' : '';

		if ( this.scrim ) {
			this.scrim.hidden = ! open;
		}

		if ( this.openNavButton ) {
			this.openNavButton.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		}

		if ( open ) {
			const first = focusable( this.sidebar )[ 0 ];

			if ( first ) {
				first.focus();
			}
		}
	}

	/**
	 * Open or close the account menu.
	 *
	 * @param {boolean} open Desired state.
	 */
	toggleAccountMenu( open ) {
		if ( ! this.accountMenu || this.menuOpen === open ) {
			return;
		}

		this.menuOpen = open;
		this.accountMenu.hidden = ! open;
		this.accountTrigger.setAttribute( 'aria-expanded', open ? 'true' : 'false' );

		if ( open ) {
			const first = focusable( this.accountMenu )[ 0 ];

			if ( first ) {
				first.focus();
			}
		}
	}

	/**
	 * Set the page title: the last step of the breadcrumb, and the document title.
	 *
	 * The breadcrumb leads with the section when the page is a record inside it
	 * (Products / Classic Linen Shirt), and is the section alone on the section's
	 * own page. The page's heading is its own `h1`, drawn by the screen.
	 *
	 * @param {string} title   Page title.
	 * @param {Object} options `section: false` for a page that is its own section.
	 */
	setTitle( title, options = {} ) {
		const text = title || this.defaultTitle;

		if ( options.section !== undefined ) {
			this.showSection = options.section;
		}

		if ( this.titleNode ) {
			this.titleNode.textContent = text;
		}

		const section = this.showSection !== false && this.section && this.section.label !== text ? this.section : null;

		if ( this.crumbSection && this.crumbLink ) {
			this.crumbSection.hidden = ! section;

			if ( section ) {
				this.crumbLink.textContent = section.label;
				this.crumbLink.setAttribute( 'href', section.href );
				this.crumbLink.dataset.path = section.path;
			}
		}

		document.title = this.defaultTitle && text !== this.defaultTitle ? `${ text } — ${ this.defaultTitle }` : text;
	}

	/**
	 * Mark the navigation item matching a path as current.
	 *
	 * @param {string} path Portal path.
	 */
	setActivePath( path ) {
		let section = null;

		findAll( '[data-kzsm-nav] .kzsm-nav__link, .kzsm-sidebar__footer .kzsm-nav__link' ).forEach( ( link ) => {
			const linkPath = link.dataset.path;

			/*
			 * A section stays current while you are anywhere inside it, so
			 * editing a product still highlights Products in the sidebar.
			 */
			const isActive =
				linkPath === path ||
				( linkPath === '/' && ( path === '/' || path === '/dashboard' ) ) ||
				( linkPath !== '/' && path.startsWith( `${ linkPath }/` ) );

			link.classList.toggle( 'is-active', isActive );

			if ( isActive ) {
				link.setAttribute( 'aria-current', 'page' );
				section = { label: link.textContent.trim(), href: link.getAttribute( 'href' ), path: linkPath };
			} else {
				link.removeAttribute( 'aria-current' );
			}
		} );

		this.section = section;
	}

	/**
	 * Replace the page content.
	 *
	 * @param {Node} content Page node.
	 */
	render( content ) {
		if ( ! this.main ) {
			return;
		}

		replaceChildren( this.main, content );
	}

	/**
	 * Move focus to the page region after a navigation.
	 *
	 * Without this a keyboard or screen reader user stays focused on the link
	 * they activated and has no idea the page changed.
	 */
	focusPage() {
		if ( this.main ) {
			this.main.focus( { preventScroll: true } );
			window.scrollTo( { top: 0, behavior: 'auto' } );
		}
	}
}
