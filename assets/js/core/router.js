/**
 * Client-side routing over the History API.
 *
 * Navigation inside the portal never reloads the document, but every portal URL
 * is a real, server-rendered address: opening one directly, refreshing it or
 * sharing it all work, because the server renders the shell for any portal path
 * and the client resolves the view from there.
 */

/**
 * Normalise a portal path to a leading-slash, no-trailing-slash form.
 *
 * @param {string} path Raw path.
 *
 * @return {string} Normalised path, e.g. `/products/42`.
 */
export function normalizePath( path ) {
	const clean = String( path || '/' )
		.split( '?' )[ 0 ]
		.split( '#' )[ 0 ]
		.replace( /^\/+|\/+$/g, '' );

	return clean === '' ? '/' : `/${ clean }`;
}

/**
 * Resolves portal paths to and from browser URLs.
 */
export class Router {
	/**
	 * @param {Object} config `mode` (`path` or `query`), `base`, `queryVar`.
	 */
	constructor( config ) {
		this.mode = config.mode === 'query' ? 'query' : 'path';
		this.base = config.base || '/';
		this.queryVar = config.queryVar || 'kzsm_route';
		this.listeners = [];
		this.guard = null;
		this.current = this.readLocation();
	}

	/**
	 * The portal path the browser is currently showing.
	 *
	 * @return {string} Portal path.
	 */
	readLocation() {
		if ( this.mode === 'query' ) {
			const value = new URL( window.location.href ).searchParams.get( this.queryVar );

			return normalizePath( value || '/' );
		}

		const pathname = window.location.pathname;

		if ( pathname.startsWith( this.base ) ) {
			return normalizePath( pathname.slice( this.base.length ) );
		}

		return normalizePath( pathname );
	}

	/**
	 * Build a browser URL for a portal path.
	 *
	 * @param {string} path Portal path.
	 *
	 * @return {string} Browser URL.
	 */
	href( path ) {
		const normalized = normalizePath( path );

		if ( this.mode === 'query' ) {
			const url = new URL( window.location.origin );

			url.searchParams.set( this.queryVar, normalized === '/' ? '/' : normalized.slice( 1 ) );

			return url.pathname + url.search;
		}

		return normalized === '/' ? this.base : this.base + normalized.slice( 1 ) + '/';
	}

	/**
	 * Whether a URL belongs to this portal.
	 *
	 * @param {URL} url Parsed URL.
	 *
	 * @return {boolean} True when the router owns it.
	 */
	owns( url ) {
		if ( url.origin !== window.location.origin ) {
			return false;
		}

		if ( this.mode === 'query' ) {
			return url.searchParams.has( this.queryVar );
		}

		return url.pathname === this.base.replace( /\/$/, '' ) || url.pathname.startsWith( this.base );
	}

	/**
	 * Register a guard that can veto leaving the current screen.
	 *
	 * Used by the product editor to ask before discarding unsaved changes. The
	 * guard is asked before the URL changes, so declining leaves the browser
	 * exactly where it was.
	 *
	 * @param {Function|null} guard Async predicate returning true to allow.
	 */
	setGuard( guard ) {
		this.guard = typeof guard === 'function' ? guard : null;
	}

	/**
	 * Ask the guard, if one is registered.
	 *
	 * @return {Promise<boolean>} Whether navigation may proceed.
	 */
	async mayLeave() {
		if ( ! this.guard ) {
			return true;
		}

		return Boolean( await this.guard() );
	}

	/**
	 * Navigate to a portal path.
	 *
	 * @param {string}  path     Portal path.
	 * @param {Object}  options  `replace` to avoid adding a history entry,
	 *                           `force` to bypass the guard.
	 */
	async navigate( path, options = {} ) {
		const normalized = normalizePath( path );

		if ( ! options.force && normalized !== this.current && ! ( await this.mayLeave() ) ) {
			return;
		}

		this.guard = null;

		const url = this.href( normalized );

		if ( options.replace ) {
			window.history.replaceState( { path: normalized }, '', url );
		} else {
			window.history.pushState( { path: normalized }, '', url );
		}

		this.current = normalized;
		this.emit( normalized );
	}

	/**
	 * Subscribe to route changes.
	 *
	 * @param {Function} listener Called with the new path.
	 */
	onChange( listener ) {
		this.listeners.push( listener );
	}

	/**
	 * Notify subscribers.
	 *
	 * @param {string} path New path.
	 */
	emit( path ) {
		this.listeners.forEach( ( listener ) => listener( path ) );
	}

	/**
	 * Begin listening for history and link navigation.
	 */
	start() {
		window.addEventListener( 'popstate', async () => {
			const target = this.readLocation();
			const from = this.current;

			/*
			 * A back or forward press cannot be prevented, only undone. If the
			 * guard declines, push the previous entry straight back so the
			 * browser ends up where the person actually still is.
			 */
			if ( target !== from && ! ( await this.mayLeave() ) ) {
				window.history.pushState( { path: from }, '', this.href( from ) );

				return;
			}

			this.guard = null;
			this.current = target;
			this.emit( target );
		} );

		document.addEventListener( 'click', ( event ) => this.handleClick( event ) );
	}

	/**
	 * Intercept in-portal link clicks.
	 *
	 * Modified clicks, new-tab clicks, downloads and external links are left
	 * alone: a store manager who opens an order in a new tab should get one.
	 *
	 * @param {MouseEvent} event Click event.
	 */
	handleClick( event ) {
		if ( event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) {
			return;
		}

		const anchor = event.target.closest ? event.target.closest( 'a[href]' ) : null;

		if ( ! anchor || anchor.target === '_blank' || anchor.hasAttribute( 'download' ) || anchor.dataset.kzsmExternal !== undefined ) {
			return;
		}

		let url;

		try {
			url = new URL( anchor.href, window.location.href );
		} catch ( error ) {
			return;
		}

		const declared = anchor.dataset.path;

		if ( declared === undefined && ! this.owns( url ) ) {
			return;
		}

		event.preventDefault();
		this.navigate( declared !== undefined ? declared : this.pathFromUrl( url ) );
	}

	/**
	 * Extract a portal path from a URL this router owns.
	 *
	 * @param {URL} url Parsed URL.
	 *
	 * @return {string} Portal path.
	 */
	pathFromUrl( url ) {
		if ( this.mode === 'query' ) {
			return normalizePath( url.searchParams.get( this.queryVar ) || '/' );
		}

		return normalizePath( url.pathname.slice( this.base.length ) );
	}
}
