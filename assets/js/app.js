/**
 * Kanzoo Store Manager — portal application entry point.
 *
 * Plain ES modules, no build step and no framework. The whole runtime is the
 * five files under `core/` plus the primitives under `ui/`, which keeps the
 * portal small, debuggable in the browser exactly as it is on disk, and
 * maintainable by a WordPress developer without a toolchain.
 */

import { Api } from './core/api.js';
import { Formatter } from './core/format.js';
import { Router, normalizePath } from './core/router.js';
import { el, find } from './core/dom.js';
import { Shell } from './ui/shell.js';
import { Toasts } from './ui/toast.js';
import { failureCard, pageHeader, pageSkeleton } from './ui/components.js';
import notFoundView from './views/not-found.js';

/*
 * Screens are fetched when they are first opened, not when the portal loads.
 * Importing all of them here made every visit download every screen: opening
 * the dashboard fetched the product editor, the variations grid and the coupon
 * editor, twenty-six modules and a quarter of a megabyte to draw one page.
 *
 * The browser does this natively, so it costs no build step, and it memoises
 * each module, so a screen is fetched once however often it is opened. Once the
 * first screen is on the table the rest are fetched in the background, which is
 * what keeps moving between sections instant.
 *
 * The not-found screen is the exception and stays above: a wrong address should
 * not have to wait on the network to say so.
 */
/**
 * The shape of each screen, so the placeholder shown while it loads looks like
 * the page that is coming rather than a generic one.
 */
const SHAPES = {
	dashboard: 'dashboard',
	reports: 'dashboard',
	account: 'form',
	products: 'list',
	inventory: 'list',
	orders: 'list',
	customers: 'list',
	coupons: 'list',
	productEditor: 'editor',
	productOptions: 'editor',
	productVariations: 'editor',
	couponEditor: 'editor',
	orderDetail: 'detail',
};

const SCREENS = {
	dashboard: () => import( './views/dashboard.js' ),
	account: () => import( './views/account.js' ),
	products: () => import( './views/products.js' ),
	productEditor: () => import( './views/product-editor.js' ),
	productOptions: () => import( './views/product-options.js' ),
	productVariations: () => import( './views/product-variations.js' ),
	inventory: () => import( './views/inventory.js' ),
	orders: () => import( './views/orders.js' ),
	orderDetail: () => import( './views/order-detail.js' ),
	customers: () => import( './views/customers.js' ),
	coupons: () => import( './views/coupons.js' ),
	couponEditor: () => import( './views/coupon-editor.js' ),
	reports: () => import( './views/reports.js' ),
};

/** Modules already fetched, so a screen is only ever loaded once. */
const loaded = new Map();

/**
 * Fetch a screen, or hand back the one already fetched.
 *
 * @param {string} name Screen name.
 *
 * @return {Promise<Object>} The view module.
 */
function screen( name ) {
	if ( ! loaded.has( name ) ) {
		loaded.set( name, SCREENS[ name ]().then( ( module ) => module.default ) );
	}

	return loaded.get( name );
}

/**
 * Read the bootstrap payload the server printed into the document.
 *
 * It is a JSON script block rather than inline JavaScript, so no value inside
 * it has an executable context to escape into.
 *
 * @return {Object|null} Bootstrap payload.
 */
function readBootstrap() {
	const node = document.getElementById( 'kzsm-bootstrap' );

	if ( ! node ) {
		return null;
	}

	try {
		return JSON.parse( node.textContent );
	} catch ( error ) {
		return null;
	}
}

/**
 * The portal application.
 */
class App {
	/**
	 * @param {Object} bootstrap Bootstrap payload.
	 */
	constructor( bootstrap ) {
		this.bootstrap = bootstrap;
		this.strings = bootstrap.i18n || {};
		this.api = new Api( bootstrap, this.strings );
		this.formatter = new Formatter( bootstrap );
		this.router = new Router( bootstrap.router || {} );
		this.toasts = new Toasts( find( '[data-kzsm-toasts]' ), this.strings );
		this.shell = new Shell( {
			router: this.router,
			strings: this.strings,
			defaultTitle: ( bootstrap.branding && bootstrap.branding.portalTitle ) || '',
		} );

		this.pending = null;
		this.routes = this.buildRoutes();
	}

	/**
	 * The route table.
	 *
	 * A section that is not registered on the server is not in this table, so
	 * its address resolves to the not-found view rather than to a placeholder.
	 *
	 * @return {Array<Object>} Routes.
	 */
	buildRoutes() {
		const sections = new Set( ( this.bootstrap.navigation || [] ).map( ( item ) => item.path ) );

		const routes = [
			{ test: ( path ) => path === '/' || path === '/dashboard', screen: 'dashboard' },
			{ test: ( path ) => path === '/account', screen: 'account' },
		];

		if ( sections.has( '/products' ) ) {
			routes.push( { test: ( path ) => path === '/products', screen: 'products' } );
			routes.push( { test: ( path ) => /^\/products\/(new|[1-9]\d*)$/.test( path ), screen: 'productEditor' } );
			routes.push( { test: ( path ) => /^\/products\/[1-9]\d*\/options$/.test( path ), screen: 'productOptions' } );
			routes.push( { test: ( path ) => /^\/products\/[1-9]\d*\/variations$/.test( path ), screen: 'productVariations' } );
		}

		if ( sections.has( '/inventory' ) ) {
			routes.push( { test: ( path ) => path === '/inventory', screen: 'inventory' } );
		}

		if ( sections.has( '/orders' ) ) {
			routes.push( { test: ( path ) => path === '/orders', screen: 'orders' } );
			routes.push( { test: ( path ) => /^\/orders\/[1-9]\d*$/.test( path ), screen: 'orderDetail' } );
		}

		if ( sections.has( '/customers' ) ) {
			routes.push( { test: ( path ) => path === '/customers', screen: 'customers' } );
		}

		if ( sections.has( '/coupons' ) ) {
			routes.push( { test: ( path ) => path === '/coupons', screen: 'coupons' } );
			routes.push( { test: ( path ) => /^\/coupons\/(new|[1-9]\d*)$/.test( path ), screen: 'couponEditor' } );
		}

		if ( sections.has( '/reports' ) ) {
			routes.push( { test: ( path ) => path === '/reports', screen: 'reports' } );
		}

		return routes;
	}

	/**
	 * Resolve a path to its view, fetching the screen if this is its first use.
	 *
	 * @param {string} path Portal path.
	 *
	 * @return {Promise<Object>} View module.
	 */
	resolve( path ) {
		const route = this.routes.find( ( candidate ) => candidate.test( path ) );

		return route ? screen( route.screen ) : Promise.resolve( notFoundView );
	}

	/**
	 * Fetch the screens this person can reach, once the first one is drawn.
	 *
	 * Deferred to idle time so it competes with nothing: the point of loading
	 * screens on demand is a lighter first paint, not a slower portal
	 * afterwards.
	 */
	prefetchScreens() {
		const fetchAll = () => this.routes.forEach( ( route ) => screen( route.screen ).catch( () => {} ) );

		if ( typeof window.requestIdleCallback === 'function' ) {
			window.requestIdleCallback( fetchAll, { timeout: 4000 } );

			return;
		}

		window.setTimeout( fetchAll, 1200 );
	}

	/**
	 * Start the application.
	 */
	start() {
		this.shell.start();
		this.router.start();
		this.router.onChange( ( path ) => this.show( path ) );

		this.show( this.router.current, { initial: true } ).then( () => this.prefetchScreens() );
	}

	/**
	 * Render the view for a path.
	 *
	 * @param {string} rawPath Portal path.
	 * @param {Object} options `initial` on first paint.
	 */
	async show( rawPath, options = {} ) {
		const path = normalizePath( rawPath );

		// Abandon a render that is still in flight: its result is for a page
		// the person has already navigated away from.
		if ( this.pending ) {
			this.pending.abort();
		}

		const controller = new AbortController();

		this.pending = controller;

		this.shell.setActivePath( path );

		if ( ! options.initial ) {
			this.shell.render( this.loadingState( path ) );
		}

		try {
			/*
			 * The screen itself may still be on its way. Everything that needs
			 * it — its title, its top bar actions and its content — waits here,
			 * behind the loading state the person is already looking at.
			 */
			const view = await this.resolve( path );

			if ( controller.signal.aborted ) {
				return;
			}

			this.shell.setTitle( view.title ? view.title( this.strings, path ) : '', { section: ! view.crumbless } );

			const content = await view.render( this.context( controller.signal, path ) );

			if ( controller.signal.aborted ) {
				return;
			}

			this.shell.render( content );
		} catch ( error ) {
			if ( controller.signal.aborted || ( error && error.name === 'AbortError' ) ) {
				return;
			}

			this.shell.render( this.errorState( error, path ) );
		} finally {
			if ( this.pending === controller ) {
				this.pending = null;
			}
		}

		if ( ! options.initial ) {
			this.shell.focusPage();
		}
	}

	/**
	 * The object every view receives.
	 *
	 * @param {AbortSignal} signal Abort signal for this render.
	 * @param {string}      path   Current path.
	 *
	 * @return {Object} View context.
	 */
	context( signal, path ) {
		return {
			api: this.api,
			bootstrap: this.bootstrap,
			formatter: this.formatter,
			router: this.router,
			shell: this.shell,
			strings: this.strings,
			toasts: this.toasts,
			signal,
			path,
			reload: () => this.show( path ),
			refreshIdentity: ( profile ) => this.refreshIdentity( profile ),
		};
	}

	/**
	 * Update the chrome after the person changes their own details.
	 *
	 * @param {Object} profile Updated profile.
	 */
	refreshIdentity( profile ) {
		if ( ! profile || ! profile.displayName ) {
			return;
		}

		this.bootstrap.user.displayName = profile.displayName;
		this.bootstrap.user.firstName = profile.firstName || '';

		const nameNode = find( '.kzsm-account__name' );

		if ( nameNode ) {
			nameNode.textContent = profile.displayName;
		}
	}

	/**
	 * The loading placeholder shown between pages, in the shape of the page on
	 * its way.
	 *
	 * @param {string} path Portal path being opened.
	 *
	 * @return {Node} Loading state.
	 */
	loadingState( path ) {
		const route = this.routes.find( ( candidate ) => candidate.test( path ) );

		return pageSkeleton( ( route && SHAPES[ route.screen ] ) || 'dashboard', this.strings.loading );
	}

	/**
	 * The failure state shown when a page cannot be built.
	 *
	 * Technical detail never reaches this screen: the server logs it and sends
	 * back a message written for the person reading it.
	 *
	 * @param {Error}  error Caught error.
	 * @param {string} path  Path that failed.
	 *
	 * @return {Node} Error state.
	 */
	errorState( error, path ) {
		return el(
			'div',
			{ class: 'kzsm-page' },
			pageHeader( { title: this.strings.somethingWentWrong } ),
			failureCard( {
				context: this.context( new AbortController().signal, path ),
				error,
				onRetry: () => this.show( path ),
			} )
		);
	}
}

const bootstrap = readBootstrap();

if ( bootstrap ) {
	new App( bootstrap ).start();
}
