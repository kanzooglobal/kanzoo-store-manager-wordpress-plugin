<?php
/**
 * Portal asset resolution.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves and prints the portal's stylesheet and application script.
 *
 * The portal renders a self-contained document and does not call `wp_head()` or
 * `wp_footer()`. That is deliberate: a management application must not inherit
 * the storefront theme's CSS, nor load every other plugin's frontend script.
 * The consequence is that portal assets are never enqueued anywhere else on the
 * site, which is exactly the performance requirement.
 */
final class Assets {

	/**
	 * Public URL for a file inside the plugin's `assets/` directory.
	 *
	 * @param string $relative Path relative to `assets/`.
	 */
	public static function url( string $relative ): string {
		return KZSM_PLUGIN_URL . 'assets/' . ltrim( $relative, '/' );
	}

	/**
	 * Cache-busting version for an asset.
	 *
	 * Uses the file modification time while `SCRIPT_DEBUG` is on so that an
	 * agency editing the portal sees changes immediately, and the plugin
	 * version otherwise so that production gets long-lived caching.
	 *
	 * @param string $relative Path relative to `assets/`.
	 */
	public static function version( string $relative ): string {
		if ( defined( 'SCRIPT_DEBUG' ) && constant( 'SCRIPT_DEBUG' ) ) {
			$path = KZSM_PLUGIN_DIR . 'assets/' . ltrim( $relative, '/' );

			if ( is_readable( $path ) ) {
				$mtime = filemtime( $path );

				if ( false !== $mtime ) {
					return (string) $mtime;
				}
			}
		}

		return KZSM_VERSION;
	}

	/**
	 * Versioned URL for an asset.
	 *
	 * @param string $relative Path relative to `assets/`.
	 */
	public static function versioned_url( string $relative ): string {
		return add_query_arg( 'ver', self::version( $relative ), self::url( $relative ) );
	}

	/**
	 * Print the portal's `<head>` assets.
	 *
	 * @param Branding $branding Branding service.
	 */
	public static function print_head( Branding $branding ): void {
		/*
		 * Printed directly rather than enqueued: the portal renders its own
		 * document and never calls wp_head(), so there is no enqueue pipeline
		 * to hook into. That is the design, and it is what keeps the storefront
		 * theme's CSS and every other plugin's script out of the application.
		 */
		// phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet
		printf(
			'<link rel="stylesheet" href="%s" media="all">' . "\n",
			esc_url( self::versioned_url( 'css/app.css' ) )
		);
		// phpcs:enable WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet

		/*
		 * The dark variant is printed here rather than left to the stylesheet's
		 * own dark block. This element comes after the stylesheet, so anything
		 * it sets on :root wins over a later media query in an earlier sheet;
		 * a dark override written in app.css would simply never apply. Keeping
		 * both in the same element makes the order irrelevant.
		 */
		printf(
			'<style id="kzsm-brand">%s</style>' . "\n",
			esc_html( self::brand_css( $branding ) )
		);

		/**
		 * Fires inside the portal document head, after the portal's own assets.
		 *
		 * @param Branding $branding Branding service.
		 */
		do_action( 'kanzoo_store_manager_head', $branding );
	}

	/**
	 * The store's colours as a stylesheet, light and dark.
	 *
	 * Shared by the portal document and the sign-in screen, which is rendered
	 * by WordPress rather than by this plugin and so has to be given the same
	 * values through the ordinary enqueue pipeline.
	 *
	 * @param Branding $branding Branding service.
	 */
	public static function brand_css( Branding $branding ): string {
		return sprintf(
			':root{%1$s}@media (prefers-color-scheme:dark){:root{%2$s}}',
			self::declarations( $branding->css_variables() ),
			self::declarations( $branding->dark_css_variables() )
		);
	}

	/**
	 * Flatten custom properties into a declaration block.
	 *
	 * @param array<string, string> $variables Custom properties.
	 */
	private static function declarations( array $variables ): string {
		$declarations = array();

		foreach ( $variables as $property => $value ) {
			$declarations[] = sprintf( '%s:%s;', $property, $value );
		}

		return implode( '', $declarations );
	}

	/**
	 * Print the bootstrap payload and the application entry module.
	 *
	 * The payload is printed as `application/json` rather than as inline
	 * JavaScript. A JSON script block has no executable context, so no value in
	 * it can break out into script, whatever it contains.
	 *
	 * @param array<string, mixed> $bootstrap Bootstrap payload.
	 */
	public static function print_scripts( array $bootstrap ): void {
		/*
		 * The escaping flags are what stop a value closing the script block:
		 * with JSON_HEX_TAG a literal end-of-script sequence inside any string
		 * is encoded as an escape and cannot terminate the element. Done by the
		 * encoder rather than by a replacement afterwards, because a
		 * replacement is easy to write, easy to break silently, and gives no
		 * sign when it stops working.
		 */
		$json = wp_json_encode( $bootstrap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );

		printf(
			'<script type="application/json" id="kzsm-bootstrap">%s</script>' . "\n",
			$json ? $json : '{}' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded with tag, ampersand and quote escaping above.
		);

		self::print_import_map();

		// phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedScript -- See the note in print_head(); the portal has no wp_head() pipeline.
		printf(
			'<script type="module" src="%s"></script>' . "\n",
			esc_url( self::versioned_url( 'js/app.js' ) )
		);
		// phpcs:enable WordPress.WP.EnqueuedResources.NonEnqueuedScript

		/**
		 * Fires at the end of the portal document body.
		 */
		do_action( 'kanzoo_store_manager_footer' );
	}

	/**
	 * Point every module at a versioned URL.
	 *
	 * Only the entry point carried a version. Everything it imports —
	 * `./views/product-editor.js`, `../core/dom.js`, all thirty-odd of them —
	 * is a bare relative specifier, so the browser resolved it to the same URL
	 * it had before and served whatever it already had. A host with long
	 * cache headers, or a caching plugin, would keep serving the old portal
	 * after an update while the new PHP ran underneath it: the navigation
	 * changed, the screens did not. That is the worst shape a caching bug can
	 * take, because the plugin looks updated.
	 *
	 * An import map fixes it without a build step and without touching a single
	 * import statement. Each module's plain URL is mapped to the same URL with
	 * the version on it, so the specifier the code writes and the URL the
	 * browser fetches can differ.
	 *
	 * A browser too old for import maps ignores it and behaves exactly as
	 * before — no worse, and no error.
	 */
	private static function print_import_map(): void {
		$map = self::module_map();

		if ( array() === $map ) {
			return;
		}

		$json = wp_json_encode( array( 'imports' => $map ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES );

		if ( ! $json ) {
			return;
		}

		printf(
			'<script type="importmap">%s</script>' . "\n",
			$json // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded with tag, ampersand and quote escaping above.
		);
	}

	/**
	 * Every shipped module, mapped from its plain URL to its versioned one.
	 *
	 * Built by walking the directory rather than from a list, because a list is
	 * a second place to remember and the one that gets forgotten. Held for the
	 * request and cached per plugin version, so the walk happens once after an
	 * update rather than on every page.
	 *
	 * @return array<string, string>
	 */
	private static function module_map(): array {
		static $map = null;

		if ( null !== $map ) {
			return $map;
		}

		$key    = 'kzsm_module_map_' . KZSM_VERSION;
		$cached = get_transient( $key );

		if ( is_array( $cached ) ) {
			$map = $cached;

			return $map;
		}

		$root = KZSM_PLUGIN_DIR . 'assets/js';
		$map  = array();

		if ( ! is_dir( $root ) ) {
			return $map;
		}

		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ) );

		foreach ( $files as $file ) {
			if ( ! $file->isFile() || 'js' !== strtolower( $file->getExtension() ) ) {
				continue;
			}

			$relative = 'js/' . str_replace( '\\', '/', substr( $file->getPathname(), strlen( $root ) + 1 ) );
			$plain    = self::url( $relative );

			$map[ $plain ] = self::versioned_url( $relative );
		}

		/*
		 * Not cached while SCRIPT_DEBUG is on: there the version is the file's
		 * own modification time, which is the whole point of that setting.
		 */
		if ( ! ( defined( 'SCRIPT_DEBUG' ) && constant( 'SCRIPT_DEBUG' ) ) ) {
			set_transient( $key, $map, DAY_IN_SECONDS );
		}

		return $map;
	}

	/**
	 * Inline the icon sprite so `<use>` references resolve without a request.
	 */
	public static function print_icon_sprite(): void {
		$path = KZSM_PLUGIN_DIR . 'assets/icons/sprite.svg';

		if ( ! is_readable( $path ) ) {
			return;
		}

		$svg = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin asset, not a remote request.

		if ( false === $svg ) {
			return;
		}

		echo wp_kses(
			$svg,
			array(
				'svg'      => array(
					'xmlns'       => true,
					'class'       => true,
					'aria-hidden' => true,
					'focusable'   => true,
					'width'       => true,
					'height'      => true,
				),
				'defs'     => array(),
				'symbol'   => array(
					'id'      => true,
					'viewbox' => true,
					'fill'    => true,
					'stroke'  => true,
				),
				'g'        => array(
					'fill'   => true,
					'stroke' => true,
				),
				'title'    => array(),
				'path'     => array(
					'd'      => true,
					'fill'   => true,
					'stroke' => true,
				),
				'circle'   => array(
					'cx'   => true,
					'cy'   => true,
					'r'    => true,
					'fill' => true,
				),
				'rect'     => array(
					'x'      => true,
					'y'      => true,
					'width'  => true,
					'height' => true,
					'rx'     => true,
					'ry'     => true,
					'fill'   => true,
				),
				'line'     => array(
					'x1' => true,
					'y1' => true,
					'x2' => true,
					'y2' => true,
				),
				'polyline' => array( 'points' => true ),
				'polygon'  => array( 'points' => true ),
			)
		);
	}
}
