<?php
/**
 * Keeps portal users out of the WordPress admin.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager;

defined( 'ABSPATH' ) || exit;

/**
 * Redirects portal users away from `/wp-admin/` without breaking the site.
 *
 * The hard requirement here is that blocking a human being from a screen must
 * never block a machine from an endpoint. AJAX, the REST API, cron, WP-CLI,
 * media uploads, WooCommerce webhooks and `admin-post.php` handlers all keep
 * working, because every one of them is reached through `wp-admin/` too.
 */
final class AdminAccess {

	/**
	 * Admin entry points that must keep working for everyone.
	 *
	 * @var array<int, string>
	 */
	private const ALWAYS_ALLOWED = array(
		'admin-ajax.php',
		'admin-post.php',
		'async-upload.php',
		'media-upload.php',
	);

	/**
	 * Register hooks.
	 */
	public function boot(): void {
		add_action( 'admin_init', array( $this, 'maybe_redirect' ), 0 );

		/*
		 * A screen the person may not open never reaches `admin_init`:
		 * WordPress checks the menu first and stops with its own "Sorry, you
		 * are not allowed to access this page." That is most of wp-admin for
		 * a store manager — Settings, Plugins, WooCommerce's settings, this
		 * plugin's own — so an old bookmark showed WordPress's refusal instead
		 * of the portal. WordPress announces the refusal just before it stops.
		 */
		add_action( 'admin_page_access_denied', array( $this, 'maybe_redirect' ), 0 );
		add_filter( 'show_admin_bar', array( $this, 'filter_admin_bar' ) );
		add_filter( 'login_redirect', array( $this, 'filter_login_redirect' ), 10, 3 );
	}

	/**
	 * Send a portal user who landed in wp-admin back to the portal.
	 */
	public function maybe_redirect(): void {
		if ( ! $this->should_redirect() ) {
			return;
		}

		nocache_headers();
		wp_safe_redirect( Router::portal_url( '/' ) );
		exit;
	}

	/**
	 * Whether this specific request should be redirected.
	 */
	private function should_redirect(): bool {
		/**
		 * A site can disable admin blocking entirely with a constant, which
		 * works even when the database holds a setting that locked someone out.
		 */
		if ( defined( 'KZSM_DISABLE_ADMIN_BLOCK' ) && constant( 'KZSM_DISABLE_ADMIN_BLOCK' ) ) {
			return false;
		}

		/*
		 * With the portal switched off, every address in it answers "page not
		 * found". Sending people there would leave them nowhere to work, so
		 * they keep wp-admin until it is switched back on.
		 */
		if ( ! Settings::get( 'enabled', true ) ) {
			return false;
		}

		if ( ! Settings::get( 'block_admin', true ) ) {
			return false;
		}

		if ( $this->is_machine_request() ) {
			return false;
		}

		if ( ! is_user_logged_in() ) {
			return false;
		}

		// Administrators keep unrestricted access, always.
		if ( current_user_can( 'manage_options' ) ) {
			return false;
		}

		// Users who are not portal users keep whatever access they already had.
		if ( ! Permissions::can_access_portal() ) {
			return false;
		}

		if ( $this->is_allowed_screen() ) {
			return false;
		}

		/**
		 * Filters whether the current wp-admin request is redirected to the portal.
		 *
		 * @param bool $redirect Whether to redirect.
		 */
		return (bool) apply_filters( 'kanzoo_store_manager_block_admin', true );
	}

	/**
	 * Whether the request is a background or programmatic request.
	 */
	private function is_machine_request(): bool {
		if ( wp_doing_ajax() ) {
			return true;
		}

		if ( defined( 'REST_REQUEST' ) && constant( 'REST_REQUEST' ) ) {
			return true;
		}

		if ( wp_doing_cron() ) {
			return true;
		}

		if ( defined( 'WP_CLI' ) && constant( 'WP_CLI' ) ) {
			return true;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && constant( 'DOING_AUTOSAVE' ) ) {
			return true;
		}

		if ( defined( 'XMLRPC_REQUEST' ) && constant( 'XMLRPC_REQUEST' ) ) {
			return true;
		}

		if ( defined( 'IFRAME_REQUEST' ) && constant( 'IFRAME_REQUEST' ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Whether the requested admin screen is on the allow-list.
	 */
	private function is_allowed_screen(): bool {
		global $pagenow;

		$screen = is_string( $pagenow ) ? $pagenow : '';

		/**
		 * Filters the admin entry points portal users may still reach.
		 *
		 * @param array<int, string> $allowed Script names, e.g. `admin-ajax.php`.
		 */
		$allowed = (array) apply_filters( 'kanzoo_store_manager_allowed_admin_screens', self::ALWAYS_ALLOWED );

		return in_array( $screen, $allowed, true );
	}

	/**
	 * Hide the WordPress toolbar on the frontend for portal users.
	 *
	 * Administrators are never affected.
	 *
	 * @param bool $show Whether the toolbar would otherwise show.
	 */
	public function filter_admin_bar( $show ): bool {
		if ( ! Settings::get( 'hide_admin_bar', true ) ) {
			return (bool) $show;
		}

		if ( ! is_user_logged_in() || current_user_can( 'manage_options' ) ) {
			return (bool) $show;
		}

		if ( Permissions::can_access_portal() ) {
			return false;
		}

		return (bool) $show;
	}

	/**
	 * Land portal users in the portal after they sign in.
	 *
	 * An explicit redirect target is honoured when it points into the portal,
	 * so a deep link followed while signed out still works.
	 *
	 * @param string             $redirect_to           Resolved redirect target.
	 * @param string             $requested_redirect_to Target requested by the login form.
	 * @param \WP_User|\WP_Error $user                Authenticated user or error.
	 */
	public function filter_login_redirect( $redirect_to, $requested_redirect_to, $user ): string {
		if ( ! $user instanceof \WP_User ) {
			return (string) $redirect_to;
		}

		// A switched-off portal is a page not found; WordPress decides instead.
		if ( ! Settings::get( 'enabled', true ) ) {
			return (string) $redirect_to;
		}

		if ( ! Permissions::can_access_portal( $user->ID ) ) {
			return (string) $redirect_to;
		}

		if ( user_can( $user, 'manage_options' ) ) {
			return (string) $redirect_to;
		}

		$requested = (string) $requested_redirect_to;

		if ( '' !== $requested && $this->is_portal_url( $requested ) ) {
			return $requested;
		}

		return Router::portal_url( '/' );
	}

	/**
	 * Whether a URL points at this site's portal.
	 *
	 * @param string $url Candidate URL.
	 */
	private function is_portal_url( string $url ): bool {
		$candidate = wp_parse_url( $url );
		$portal    = wp_parse_url( Router::portal_url( '/' ) );

		if ( ! is_array( $candidate ) || ! is_array( $portal ) ) {
			return false;
		}

		$candidate_host = $candidate['host'] ?? wp_parse_url( home_url(), PHP_URL_HOST );

		if ( $candidate_host !== ( $portal['host'] ?? '' ) ) {
			return false;
		}

		$candidate_path = (string) ( $candidate['path'] ?? '' );
		$portal_path    = (string) ( $portal['path'] ?? '' );

		if ( '' === $portal_path ) {
			return false;
		}

		return 0 === strpos( $candidate_path, $portal_path );
	}
}
