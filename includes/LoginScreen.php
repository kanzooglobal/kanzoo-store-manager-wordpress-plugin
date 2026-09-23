<?php
/**
 * Dresses the WordPress sign-in screen in the store's own branding.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager;

defined( 'ABSPATH' ) || exit;

/**
 * The sign-in screen a store manager sees.
 *
 * The portal deliberately does not carry a sign-in form of its own. Signing in
 * is the one thing on a WordPress site that must keep working exactly as the
 * site owner has set it up: two-factor plugins, single sign-on, brute-force
 * limits, password policies, reset links and application passwords all hang off
 * `wp-login.php`, and a second form posting to the same place would quietly
 * bypass some of them. It is also the most attacked address on any WordPress
 * site, which is not a good place to add a second implementation.
 *
 * So WordPress keeps doing the signing in, and this changes what it looks like:
 * the store's logo instead of the WordPress one, the store's colours, the
 * portal's typography and card, and a line saying where the person is about to
 * arrive. Nothing here touches authentication, the form fields, or the messages
 * WordPress shows when a sign-in fails.
 */
final class LoginScreen {

	/**
	 * Register hooks.
	 *
	 * Every one of these only ever fires on the sign-in screen, so there is no
	 * cost to the rest of the site in registering them.
	 */
	public function boot(): void {
		add_action( 'login_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'login_headerurl', array( $this, 'filter_header_url' ) );
		add_filter( 'login_headertext', array( $this, 'filter_header_text' ) );
		add_filter( 'login_body_class', array( $this, 'filter_body_class' ) );
		add_filter( 'login_message', array( $this, 'filter_message' ) );
	}

	/**
	 * Whether the sign-in screen should be branded at all.
	 */
	public function is_enabled(): bool {
		if ( ! Settings::get( 'branded_login', true ) ) {
			return false;
		}

		/**
		 * Filters whether the sign-in screen carries the store's branding.
		 *
		 * @param bool $enabled Whether to brand the sign-in screen.
		 */
		return (bool) apply_filters( 'kanzoo_store_manager_brand_login', true );
	}

	/**
	 * Load the portal's stylesheet and colours onto the sign-in screen.
	 *
	 * The portal's own stylesheet is reused rather than restated. It declares
	 * nothing but custom properties outside its own `.kzsm-` scope, so it can
	 * sit on a page this plugin does not render without reaching into it.
	 */
	public function enqueue(): void {
		if ( ! $this->is_enabled() ) {
			return;
		}

		$branding = Plugin::instance()->branding();

		wp_enqueue_style( 'kzsm-app', Assets::url( 'css/app.css' ), array(), Assets::version( 'css/app.css' ) );
		wp_enqueue_style( 'kzsm-login', Assets::url( 'css/login.css' ), array( 'kzsm-app' ), Assets::version( 'css/login.css' ) );

		$css  = Assets::brand_css( $branding );
		$logo = $branding->logo_url();
		$dark = $branding->dark_logo_url();

		/*
		 * The logo is set here rather than in the stylesheet because only the
		 * server knows the address of it. A store with no logo set keeps the
		 * heading as words: the alternative is the WordPress logo, which is the
		 * thing this screen is here to stop showing.
		 */
		if ( '' !== $logo ) {
			$css .= sprintf( '.kzsm-login #login h1 a{background-image:url(%s)}', esc_url_raw( $logo ) );

			if ( '' !== $dark ) {
				$css .= sprintf(
					'@media (prefers-color-scheme:dark){.kzsm-login #login h1 a{background-image:url(%s)}}',
					esc_url_raw( $dark )
				);
			}
		} else {
			$css .= '.kzsm-login #login h1 a{background-image:none;text-indent:0;width:auto;height:auto;overflow:visible}';
		}

		wp_add_inline_style( 'kzsm-login', $css );
	}

	/**
	 * Where the heading above the form links to.
	 *
	 * WordPress sends it to wordpress.org, which is not where anybody signing
	 * in to this store wants to go.
	 *
	 * @param string $url Header link.
	 */
	public function filter_header_url( $url ) {
		if ( ! $this->is_enabled() ) {
			return $url;
		}

		return home_url( '/' );
	}

	/**
	 * The heading above the form, which is also the logo's alternative text.
	 *
	 * Escaped here, not at the other end: WordPress prints this filter's value
	 * into the page without escaping it.
	 *
	 * @param string $text Header text.
	 */
	public function filter_header_text( $text ) {
		if ( ! $this->is_enabled() ) {
			return $text;
		}

		$name = Plugin::instance()->branding()->store_name();

		return '' !== $name ? esc_html( $name ) : $text;
	}

	/**
	 * Mark the document so the stylesheet only applies to a branded screen.
	 *
	 * @param array<int, string> $classes Body classes.
	 *
	 * @return array<int, string>
	 */
	public function filter_body_class( $classes ) {
		if ( ! is_array( $classes ) ) {
			return $classes;
		}

		if ( ! $this->is_enabled() ) {
			return $classes;
		}

		$classes[] = 'kzsm-login';

		return $classes;
	}

	/**
	 * Say where signing in leads, when it leads to the portal.
	 *
	 * Only shown when this sign-in is actually for the portal: an administrator
	 * signing in to WordPress is not told they are signing in to manage a store.
	 * And only when WordPress has nothing of its own to say here, because what
	 * WordPress has to say — that a page needs a sign-in, that a reset link has
	 * been sent — always matters more than a subtitle.
	 *
	 * @param string $message Message above the form.
	 *
	 * @return string
	 */
	public function filter_message( $message ) {
		if ( ! is_string( $message ) || '' !== trim( $message ) ) {
			return $message;
		}

		if ( ! $this->is_enabled() || ! $this->is_for_portal() ) {
			return $message;
		}

		return sprintf(
			'<p class="kzsm-login__destination">%s</p>',
			esc_html(
				sprintf(
					/* translators: %s: the name the portal is called, e.g. "Store Manager". */
					__( 'Sign in to %s', 'kanzoo-store-manager' ),
					Plugin::instance()->branding()->portal_title()
				)
			)
		);
	}

	/**
	 * Whether this sign-in is on its way to the portal.
	 *
	 * Read from `redirect_to`, which is where WordPress records where a visitor
	 * was heading. It is only ever compared against the portal's own address,
	 * and is never echoed or followed here.
	 */
	private function is_for_portal(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A read-only comparison against this site's own address. Nothing here is written, echoed or followed.
		$raw = isset( $_REQUEST['redirect_to'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['redirect_to'] ) ) : '';

		if ( '' === $raw ) {
			return false;
		}

		return self::targets_portal( esc_url_raw( $raw ), Router::portal_url( '/' ) );
	}

	/**
	 * Whether one address is inside the portal.
	 *
	 * Compared a whole segment at a time. A store whose portal lives at
	 * `/manage/` has a page at `/managed-services/` that begins with the same
	 * letters and is not the portal, and a prefix test on raw strings would say
	 * it was.
	 *
	 * A site without pretty permalinks reaches the portal through a query
	 * variable on the site's own root instead, where the path is shared with
	 * every other page and says nothing. There, the variable is the whole
	 * answer.
	 *
	 * @param string $target The address the visitor was heading for.
	 * @param string $portal The portal's own address.
	 */
	public static function targets_portal( string $target, string $portal ): bool {
		if ( '' === trim( $target ) || '' === trim( $portal ) ) {
			return false;
		}

		$portal_query = array();
		parse_str( (string) wp_parse_url( $portal, PHP_URL_QUERY ), $portal_query );

		if ( isset( $portal_query[ Router::QUERY_VAR ] ) ) {
			$target_query = array();
			parse_str( (string) wp_parse_url( $target, PHP_URL_QUERY ), $target_query );

			return isset( $target_query[ Router::QUERY_VAR ] );
		}

		$target_path = (string) wp_parse_url( $target, PHP_URL_PATH );
		$portal_path = (string) wp_parse_url( $portal, PHP_URL_PATH );

		if ( '' === $target_path || '' === $portal_path || '/' === $portal_path ) {
			return false;
		}

		return 0 === strpos( rtrim( $target_path, '/' ) . '/', rtrim( $portal_path, '/' ) . '/' );
	}
}
