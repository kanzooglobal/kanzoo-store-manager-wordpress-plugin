/**
 * Kanzoo Store Manager — portal application entry point.
 *
 * Plain ES modules, no build step and no framework. The whole runtime is the
 * five files under `core/` plus the primitives under `ui/`, which keeps the
 * portal small, debuggable in the browser exactly as it is on disk, and
 * maintainable by a WordPress developer without a toolchain.
 */

import { Api, ApiError } from './core/api.js';
import { Formatter } from './core/format.js';
import { Router, normalizePath } from './core/router.js';
import { el, find } from './core/dom.js';
import { Shell } from './ui/shell.js';
import { Toasts } from './ui/toast.js';
import { button, card, emptyState, pageHeader } from './ui/components.js';
import dashboardView from './views/dashboard.js';
import accountView from './views/account.js';
import productsView from './views/products.js';
import productEditorView from './views/product-editor.js';
import productOptionsView from './views/product-options.js';
import productVariationsView from './views/product-variations.js';
import inventoryView from './views/inventory.js';
import ordersView from './views/orders.js';
import orderDetailView from './views/order-detail.js';
import couponsView from './views/coupons.js';
import couponEditorView from './views/coupon-editor.js';
import reportsView from './views/reports.js';
import notFoundView from './views/not-found.js';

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
			{ test: ( path ) => path === '/' || path === '/dashboard', view: dashboardView },
			{ test: ( path ) => path === '/account', view: accountView },
		];

		if ( sections.has( '/products' ) ) {
			routes.push( { test: ( path ) => path === '/products', view: productsView } );
			routes.push( { test: ( path ) => /^\/products\/(new|[1-9]\d*)$/.test( path ), view: productEditorView } );
			routes.push( { test: ( path ) => /^\/products\/[1-9]\d*\/options$/.test( path ), view: productOptionsView } );
			routes.push( { test: ( path ) => /^\/products\/[1-9]\d*\/variations$/.test( path ), view: productVariationsView } );
		}

		if ( sections.has( '/inventory' ) ) {
			routes.push( { test: ( path ) => path === '/inventory', view: inventoryView } );
		}

		if ( sections.has( '/orders' ) ) {
			routes.push( { test: ( path ) => path === '/orders', view: ordersView } );
			routes.push( { test: ( path ) => /^\/orders\/[1-9]\d*$/.test( path ), view: orderDetailView } );
		}

		if ( sections.has( '/coupons' ) ) {
			routes.push( { test: ( path ) => path === '/coupons', view: couponsView } );
			routes.push( { test: ( path ) => /^\/coupons\/(new|[1-9]\d*)$/.test( path ), view: couponEditorView } );
		}

		if ( sections.has( '/reports' ) ) {
			routes.push( { test: ( path ) => path === '/reports', view: reportsView } );
		}

		return routes;
	}

	/**
	 * Resolve a path to a view.
	 *
	 * @param {string} path Portal path.
	 *
	 * @return {Object} View module.
	 */
	resolve( path ) {
		const route = this.routes.find( ( candidate ) => candidate.test( path ) );

		return route ? route.view : notFoundView;
	}

	/**
	 * Start the application.
	 */
	start() {
		this.shell.start();
		this.router.start();
		this.router.onChange( ( path ) => this.show( path ) );

		this.show( this.router.current, { initial: true } );
	}

	/**
	 * Render the view for a path.
	 *
	 * @param {string} rawPath Portal path.
	 * @param {Object} options `initial` on first paint.
	 */
	async show( rawPath, options = {} ) {
		const path = normalizePath( rawPath );
		const view = this.resolve( path );

		// Abandon a render that is still in flight: its result is for a page
		// the person has already navigated away from.
		if ( this.pending ) {
			this.pending.abort();
		}

		const controller = new AbortController();

		this.pending = controller;

		this.shell.setActivePath( path );
		this.shell.setTitle( view.title ? view.title( this.strings, path ) : '' );
		this.shell.setActions( view.actions ? view.actions( this.context( controller.signal, path ) ) : null );

		if ( ! options.initial ) {
			this.shell.render( this.loadingState() );
		}

		try {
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
	 * The loading placeholder shown between pages.
	 *
	 * @return {Node} Loading state.
	 */
	loadingState() {
		return el(
			'div',
			{ class: 'kzsm-page' },
			el( 'div', { class: 'kzsm-skeleton kzsm-skeleton--title', 'aria-hidden': 'true' } ),
			el(
				'div',
				{ class: 'kzsm-skeleton-grid', 'aria-hidden': 'true' },
				Array.from( { length: 4 }, () => el( 'div', { class: 'kzsm-skeleton kzsm-skeleton--card' } ) )
			),
			el( 'div', { class: 'kzsm-skeleton kzsm-skeleton--block', 'aria-hidden': 'true' } ),
			el( 'p', { class: 'kzsm-sr-only', role: 'status' }, this.strings.loading )
		);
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
		const isAuth = error instanceof ApiError && error.isAuthError;
		const message = isAuth ? this.strings.sessionExpired : ( error && error.message ) || this.strings.genericError;

		const action = isAuth
			? button( {
				label: this.strings.signInAgain,
				variant: 'primary',
				onClick: () => window.location.reload(),
			} )
			: button( {
				label: this.strings.tryAgain,
				variant: 'primary',
				iconName: 'refresh',
				onClick: () => this.show( path ),
			} );

		/*
		 * Trying again is the first thing to do and rarely the last. Where the
		 * store has somewhere to go for help, this is the screen that should
		 * offer it: a person who has pressed Try again twice needs a person,
		 * not a third press.
		 */
		const support = this.bootstrap.branding && this.bootstrap.branding.support;

		return el(
			'div',
			{ class: 'kzsm-page' },
			pageHeader( { title: this.strings.somethingWentWrong } ),
			card( {
				body: emptyState( {
					iconName: 'alert',
					title: this.strings.couldNotLoad,
					text: message,
					action: support
						? el(
							'div',
							{ class: 'kzsm-row' },
							action,
							button( {
								label: support.label,
								variant: 'secondary',
								iconName: 'help',
								href: support.url,
							} )
						)
						: action,
				} ),
			} )
		);
	}
}

const bootstrap = readBootstrap();

if ( bootstrap ) {
	new App( bootstrap ).start();
}
