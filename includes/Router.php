<?php
/**
 * Frontend portal routing.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager;

defined( 'ABSPATH' ) || exit;

/**
 * Owns the `/manage/` route: rewrite rules, guards and template takeover.
 *
 * The portal renders its own document and never loads a theme template, so it
 * looks and behaves identically on every theme and cannot be broken by a theme
 * update.
 */
final class Router {

	/**
	 * Query variable carrying the portal path.
	 */
	public const QUERY_VAR = 'kzsm_route';

	/**
	 * Option holding a fingerprint of the registered rewrite rules.
	 */
	private const REWRITE_VERSION_OPTION = 'kzsm_rewrite_version';

	/**
	 * Resolved portal path for this request, e.g. `products/42`.
	 *
	 * @var string|null
	 */
	private ?string $current = null;

	/**
	 * Register hooks.
	 */
	public function boot(): void {
		add_action( 'init', array( $this, 'add_rewrite_rules' ) );
		add_action( 'init', array( $this, 'maybe_flush_rewrite_rules' ), 999 );
		add_filter( 'query_vars', array( $this, 'register_query_var' ) );
		add_action( 'template_redirect', array( $this, 'maybe_render_portal' ), 0 );
	}

	/**
	 * Add the portal rewrite rules.
	 */
	public function add_rewrite_rules(): void {
		$base = self::route_base();

		add_rewrite_rule(
			'^' . preg_quote( $base, '/' ) . '/?$',
			'index.php?' . self::QUERY_VAR . '=/',
			'top'
		);

		add_rewrite_rule(
			'^' . preg_quote( $base, '/' ) . '/(.+?)/?$',
			'index.php?' . self::QUERY_VAR . '=$matches[1]',
			'top'
		);
	}

	/**
	 * Flush rewrite rules when, and only when, the registered rules changed.
	 *
	 * Flushing is expensive, so it is keyed on a fingerprint rather than run on
	 * every request.
	 */
	public function maybe_flush_rewrite_rules(): void {
		$fingerprint = md5( self::route_base() . '|' . KZSM_VERSION );

		if ( get_option( self::REWRITE_VERSION_OPTION ) === $fingerprint ) {
			return;
		}

		flush_rewrite_rules( false );
		update_option( self::REWRITE_VERSION_OPTION, $fingerprint, false );
	}

	/**
	 * Make the portal path readable from the query.
	 *
	 * Untyped on purpose. WordPress passes an array here, but a plugin earlier
	 * in the filter chain that returns something else would, under
	 * `strict_types`, turn its own mistake into a fatal error attributed to
	 * this plugin. Whatever arrives is handed back untouched instead: the site
	 * is already misconfigured, and the portal declining to add its variable is
	 * a far better outcome than a white screen.
	 *
	 * @param mixed $vars Registered query variables.
	 *
	 * @return mixed
	 */
	public function register_query_var( $vars ) {
		if ( ! is_array( $vars ) ) {
			return $vars;
		}

		$vars[] = self::QUERY_VAR;

		return $vars;
	}

	/**
	 * Take over the response when the request targets the portal.
	 */
	public function maybe_render_portal(): void {
		$route = get_query_var( self::QUERY_VAR );

		if ( '' === $route || null === $route || false === $route ) {
			return;
		}

		$this->current = self::normalize_path( (string) $route );

		if ( ! Settings::get( 'enabled', true ) ) {
			global $wp_query;

			$wp_query->set_404();
			status_header( 404 );

			return;
		}

		if ( ! is_user_logged_in() ) {
			$this->redirect_to_login();
		}

		if ( ! Permissions::can_access_portal() ) {
			$this->render_denied();
		}

		$this->render_app();
	}

	/**
	 * Send an unauthenticated visitor to the login form and back again.
	 */
	private function redirect_to_login(): void {
		$target = self::portal_url( $this->current ?? '/' );

		nocache_headers();
		wp_safe_redirect( wp_login_url( $target ) );
		exit;
	}

	/**
	 * Render the "you do not have access" page for a signed-in user.
	 */
	private function render_denied(): void {
		$this->send_headers( 403 );

		$context = array(
			'branding' => Plugin::instance()->branding()->to_array(),
			'user'     => wp_get_current_user(),
		);

		self::render_template( 'denied.php', $context );
		exit;
	}

	/**
	 * Render the single-page application shell.
	 */
	private function render_app(): void {
		$plugin   = Plugin::instance();
		$path     = $this->current ?? '/';
		$segment  = self::first_segment( $path );
		$segments = $plugin->modules()->available_route_segments();
		$known    = '' === $segment || in_array( $segment, $segments, true );

		$this->send_headers( $known ? 200 : 404 );

		self::render_template(
			'app.php',
			array(
				'branding'  => $plugin->branding()->to_array(),
				'bootstrap' => $plugin->bootstrap_payload( $path ),
				'path'      => $path,
			)
		);
		exit;
	}

	/**
	 * Send the response headers the portal always needs.
	 *
	 * The portal is private, per-user and shows live stock levels, so it must
	 * never be stored by a page cache, a proxy or a search engine.
	 *
	 * @param int $status HTTP status code.
	 */
	private function send_headers( int $status ): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			/*
			 * An unprefixed name on purpose: this is the constant page caching
			 * plugins agree on, and a prefixed one would tell them nothing.
			 */
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
			define( 'DONOTCACHEPAGE', true );
		}

		nocache_headers();
		status_header( $status );

		if ( ! headers_sent() ) {
			header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0', true );
			header( 'X-Robots-Tag: noindex, nofollow', true );
			header( 'Referrer-Policy: same-origin', true );
			header( 'X-Content-Type-Options: nosniff', true );
		}
	}

	/**
	 * Include a portal template with an extracted context.
	 *
	 * @param string               $template Template file name inside `templates/`.
	 * @param array<string, mixed> $context  Variables made available to the template.
	 */
	public static function render_template( string $template, array $context = array() ): void {
		$path = KZSM_PLUGIN_DIR . 'templates/' . ltrim( $template, '/' );

		if ( ! is_readable( $path ) ) {
			wp_die( esc_html__( 'The Store Manager could not be displayed.', 'kanzoo-store-manager' ) );
		}

		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- Controlled, internal template context.
		extract( $context, EXTR_SKIP );

		require $path;
	}

	/**
	 * The configured portal base segment.
	 */
	public static function route_base(): string {
		return Settings::sanitize_route_base( (string) Settings::get( 'route_base', 'manage' ) );
	}

	/**
	 * Absolute URL for a path inside the portal.
	 *
	 * Falls back to a query-string URL when the site uses plain permalinks, so
	 * the portal still works on a site that has never configured permalinks.
	 *
	 * @param string $path Portal path, e.g. `products/42`.
	 */
	public static function portal_url( string $path = '/' ): string {
		$path = self::normalize_path( $path );

		if ( ! get_option( 'permalink_structure' ) ) {
			return add_query_arg( self::QUERY_VAR, '' === $path ? '/' : $path, home_url( '/' ) );
		}

		return home_url( user_trailingslashit( trailingslashit( self::route_base() ) . $path ) );
	}

	/**
	 * Strip the leading and trailing slashes from a portal path.
	 *
	 * @param string $path Raw path.
	 */
	public static function normalize_path( string $path ): string {
		$path = wp_unslash( $path );
		$path = trim( (string) $path, '/' );

		// Drop any query string a rewrite may have carried through.
		$query = strpos( $path, '?' );

		if ( false !== $query ) {
			$path = substr( $path, 0, $query );
		}

		return $path;
	}

	/**
	 * The first path segment, used to decide whether a route is known.
	 *
	 * @param string $path Portal path.
	 */
	public static function first_segment( string $path ): string {
		$path = self::normalize_path( $path );

		if ( '' === $path ) {
			return '';
		}

		$parts = explode( '/', $path );

		return sanitize_key( $parts[0] );
	}

	/**
	 * Whether the current request is a portal request.
	 */
	public function is_portal_request(): bool {
		return null !== $this->current;
	}
}
