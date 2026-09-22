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
			'<style id="kzsm-brand">:root{%1$s}@media (prefers-color-scheme:dark){:root{%2$s}}</style>' . "\n",
			esc_html( self::declarations( $branding->css_variables() ) ),
			esc_html( self::declarations( $branding->dark_css_variables() ) )
		);

		/**
		 * Fires inside the portal document head, after the portal's own assets.
		 *
		 * @param Branding $branding Branding service.
		 */
		do_action( 'kanzoo_store_manager_head', $branding );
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
