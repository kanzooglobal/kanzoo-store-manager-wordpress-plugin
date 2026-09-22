<?php
/**
 * White-label branding for the client-facing portal.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves what the client actually sees at the top of the portal.
 *
 * "Kanzoo" is the internal product name and never appears in the client
 * interface: the portal presents the store's own identity.
 */
final class Branding {

	/**
	 * Portal title, e.g. "Store Manager".
	 */
	public function portal_title(): string {
		$title = trim( (string) Settings::get( 'portal_title', '' ) );

		return '' !== $title ? $title : __( 'Store Manager', 'kanzoo-store-manager' );
	}

	/**
	 * The store's display name, falling back to the site title.
	 */
	public function store_name(): string {
		$name = trim( (string) Settings::get( 'store_name', '' ) );

		if ( '' !== $name ) {
			return $name;
		}

		return (string) get_bloginfo( 'name', 'display' );
	}

	/**
	 * Logo attachment id, or 0.
	 */
	public function logo_id(): int {
		return (int) Settings::get( 'logo_id', 0 );
	}

	/**
	 * Logo image URL, or an empty string when no logo is configured.
	 */
	public function logo_url(): string {
		$id = $this->logo_id();

		if ( $id <= 0 ) {
			return '';
		}

		$src = wp_get_attachment_image_src( $id, 'medium' );

		return is_array( $src ) && isset( $src[0] ) ? (string) $src[0] : '';
	}

	/**
	 * Two-character monogram used when there is no logo.
	 */
	public function monogram(): string {
		$name  = trim( wp_strip_all_tags( $this->store_name() ) );
		$words = preg_split( '/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY );

		if ( ! is_array( $words ) || array() === $words ) {
			return 'S';
		}

		if ( count( $words ) === 1 ) {
			return strtoupper( mb_substr( $words[0], 0, 2 ) );
		}

		return strtoupper( mb_substr( $words[0], 0, 1 ) . mb_substr( $words[1], 0, 1 ) );
	}

	/**
	 * The configured accent colour as a `#rrggbb` string.
	 */
	public function accent(): string {
		$color = sanitize_hex_color( (string) Settings::get( 'accent_color', '' ) );

		return $color ? $color : '#4338ca';
	}

	/**
	 * CSS custom properties derived from the accent colour.
	 *
	 * Derived tints keep the interface coherent when a site owner picks an
	 * arbitrary colour, instead of pairing a custom accent with a hard-coded
	 * hover state that clashes with it.
	 *
	 * @return array<string, string>
	 */
	public function css_variables(): array {
		$accent = $this->accent();
		$rgb    = self::hex_to_rgb( $accent );

		return array(
			'--kzsm-accent'          => $accent,
			'--kzsm-accent-rgb'      => implode( ' ', $rgb ),
			'--kzsm-accent-hover'    => self::shade( $rgb, -0.12 ),
			'--kzsm-accent-active'   => self::shade( $rgb, -0.22 ),
			'--kzsm-accent-soft'     => 'rgb(' . implode( ' ', $rgb ) . ' / 0.10)',
			'--kzsm-accent-softer'   => 'rgb(' . implode( ' ', $rgb ) . ' / 0.06)',
			'--kzsm-accent-ring'     => 'rgb(' . implode( ' ', $rgb ) . ' / 0.35)',
			'--kzsm-accent-contrast' => self::readable_text_color( $rgb ),
		);
	}

	/**
	 * Everything the shell and the client need to render the brand.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		$data = array(
			'portalTitle' => $this->portal_title(),
			'storeName'   => $this->store_name(),
			'logoUrl'     => $this->logo_url(),
			'monogram'    => $this->monogram(),
			'accent'      => $this->accent(),
			'siteUrl'     => home_url( '/' ),
		);

		/**
		 * Filters the branding handed to the portal.
		 *
		 * @param array<string, mixed> $data     Branding data.
		 * @param Branding             $branding Branding service.
		 */
		return (array) apply_filters( 'kanzoo_store_manager_branding', $data, $this );
	}

	/**
	 * Convert `#rrggbb` to an `[r, g, b]` triple.
	 *
	 * @param string $hex Hex colour.
	 *
	 * @return array<int, int>
	 */
	public static function hex_to_rgb( string $hex ): array {
		$hex = ltrim( $hex, '#' );

		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
			return array( 67, 56, 202 );
		}

		return array(
			(int) hexdec( substr( $hex, 0, 2 ) ),
			(int) hexdec( substr( $hex, 2, 2 ) ),
			(int) hexdec( substr( $hex, 4, 2 ) ),
		);
	}

	/**
	 * Lighten (positive amount) or darken (negative amount) an RGB triple.
	 *
	 * @param array<int, int> $rgb    Colour channels.
	 * @param float           $amount Amount between -1 and 1.
	 */
	public static function shade( array $rgb, float $amount ): string {
		$shaded = array();

		foreach ( $rgb as $channel ) {
			$target   = $amount < 0 ? 0 : 255;
			$shaded[] = (int) round( $channel + ( ( $target - $channel ) * abs( $amount ) ) );
		}

		return sprintf( '#%02x%02x%02x', $shaded[0], $shaded[1], $shaded[2] );
	}

	/**
	 * Pick black or white text for a background, using WCAG relative luminance.
	 *
	 * @param array<int, int> $rgb Background colour channels.
	 */
	public static function readable_text_color( array $rgb ): string {
		$channels = array();

		foreach ( $rgb as $channel ) {
			$value      = $channel / 255;
			$channels[] = $value <= 0.03928 ? $value / 12.92 : pow( ( $value + 0.055 ) / 1.055, 2.4 );
		}

		$luminance = ( 0.2126 * $channels[0] ) + ( 0.7152 * $channels[1] ) + ( 0.0722 * $channels[2] );

		// Contrast against white vs against black; pick the higher one.
		$against_white = 1.05 / ( $luminance + 0.05 );
		$against_black = ( $luminance + 0.05 ) / 0.05;

		return $against_black >= $against_white ? '#0b0d12' : '#ffffff';
	}
}
