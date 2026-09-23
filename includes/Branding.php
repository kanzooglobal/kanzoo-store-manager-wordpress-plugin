<?php
/**
 * White-label branding for the client-facing portal.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager;

use Kanzoo\StoreManager\Support\Text;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves what the client actually sees at the top of the portal.
 *
 * "Kanzoo" is the internal product name and never appears in the client
 * interface: the portal presents the store's own identity.
 */
final class Branding {

	/**
	 * The darkest background a link sits on in light mode.
	 *
	 * Contrast is measured against this rather than against white, because a
	 * colour that only just clears white fails on a sunken panel.
	 */
	private const LIGHT_TEXT_BACKDROP = '#f1f3f6';

	/**
	 * The lightest background a link sits on in dark mode.
	 */
	private const DARK_TEXT_BACKDROP = '#1e242f';

	/**
	 * The surface an accent-filled control sits on in dark mode.
	 */
	private const DARK_FILL_BACKDROP = '#151a23';

	/**
	 * The card an accent-filled control sits on in light mode.
	 */
	private const LIGHT_SURFACE = '#ffffff';

	/**
	 * How much accent the "current section" tint carries.
	 */
	private const SOFT_TINT = 0.10;

	/**
	 * WCAG AA for body text.
	 */
	private const TEXT_CONTRAST = 4.5;

	/**
	 * WCAG AA for the boundary of a control, as opposed to text.
	 */
	private const FILL_CONTRAST = 3.0;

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
	 * Logo attachment id for dark mode, or 0.
	 */
	public function dark_logo_id(): int {
		return (int) Settings::get( 'logo_dark_id', 0 );
	}

	/**
	 * Logo image URL for dark mode.
	 *
	 * Empty when no separate dark logo is set, which is the common case: most
	 * logos read on both. The template only swaps when there is something to
	 * swap to, so a store that needs one has one and a store that does not is
	 * not made to choose.
	 */
	public function dark_logo_url(): string {
		$id = $this->dark_logo_id();

		if ( $id <= 0 || $id === $this->logo_id() ) {
			return '';
		}

		$src = wp_get_attachment_image_src( $id, 'medium' );

		return is_array( $src ) && isset( $src[0] ) ? (string) $src[0] : '';
	}

	/**
	 * The browser tab icon.
	 *
	 * A logo is not an icon. A wide logo scaled into a 16 pixel square is a
	 * smudge, so the portal asks for a square one and otherwise falls back to
	 * the site icon WordPress already has, rather than making a smudge from
	 * whatever is to hand.
	 */
	public function icon_url(): string {
		$id = (int) Settings::get( 'icon_id', 0 );

		if ( $id > 0 ) {
			$src = wp_get_attachment_image_src( $id, 'full' );

			if ( is_array( $src ) && isset( $src[0] ) ) {
				return (string) $src[0];
			}
		}

		return function_exists( 'get_site_icon_url' ) ? (string) get_site_icon_url( 180 ) : '';
	}

	/**
	 * Where the client goes for help, or null.
	 *
	 * A portal an agency built for a client needs somewhere for the client to
	 * go when something is wrong, and it is not the plugin author. Nothing is
	 * shown until an administrator says what that somewhere is.
	 *
	 * @return array{label: string, url: string}|null
	 */
	public function support(): ?array {
		/*
		 * Sanitised on the way out as well as on the way in. The settings form
		 * is not the only thing that can write this option, and this value ends
		 * up as the href of a link in the client's browser; a stored
		 * `javascript:` address would otherwise be handed straight to it.
		 */
		$url = Settings::sanitize_support_link( (string) Settings::get( 'support_link', '' ) );

		if ( '' === $url ) {
			return null;
		}

		$label = trim( (string) Settings::get( 'support_label', '' ) );

		return array(
			'label' => '' !== $label ? $label : __( 'Get help', 'kanzoo-store-manager' ),
			'url'   => $url,
		);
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
			return strtoupper( Text::truncate( $words[0], 2 ) );
		}

		return strtoupper( Text::truncate( $words[0], 1 ) . Text::truncate( $words[1], 1 ) );
	}

	/**
	 * The configured accent colour as a `#rrggbb` string.
	 */
	public function accent(): string {
		$color = sanitize_hex_color( (string) Settings::get( 'accent_color', '' ) );

		return $color ? $color : '#4338ca';
	}

	/**
	 * CSS custom properties derived from the accent colour, for light mode.
	 *
	 * Derived tints keep the interface coherent when a site owner picks an
	 * arbitrary colour, instead of pairing a custom accent with a hard-coded
	 * hover state that clashes with it.
	 *
	 * @return array<string, string>
	 */
	public function css_variables(): array {
		return self::palette(
			self::hex_to_rgb( $this->accent() ),
			self::LIGHT_TEXT_BACKDROP,
			self::LIGHT_SURFACE,
			-0.12
		);
	}

	/**
	 * The same properties, adapted for dark mode.
	 *
	 * Dark mode is not a filter over the light interface; a colour that works
	 * on white can vanish on near-black. Two things are adjusted. A fill dark
	 * enough to disappear into the canvas is lifted until its edge is visible,
	 * so a shop that brands itself near-black still has a findable button. And
	 * hover lightens rather than darkens, because on a dark surface darkening
	 * is what receding looks like.
	 *
	 * The administrator's own colour is never changed in light mode. They chose
	 * it looking at a light screen, and repainting it there would be answering
	 * a question they did not ask.
	 *
	 * @return array<string, string>
	 */
	public function dark_css_variables(): array {
		$fill = self::adjust_for_contrast(
			self::hex_to_rgb( $this->accent() ),
			self::hex_to_rgb( self::DARK_FILL_BACKDROP ),
			self::FILL_CONTRAST
		);

		return self::palette( $fill, self::DARK_TEXT_BACKDROP, self::DARK_FILL_BACKDROP, 0.14 );
	}

	/**
	 * Whether the accent had to be adapted to be readable as text.
	 *
	 * The settings screen reports this rather than silently substituting a
	 * colour: an administrator who picks a pale yellow should be told that
	 * links will not be pale yellow, and why.
	 */
	public function accent_was_adapted_for_text(): bool {
		return self::contrast_ratio(
			self::hex_to_rgb( $this->accent() ),
			self::hex_to_rgb( self::LIGHT_TEXT_BACKDROP )
		) < self::TEXT_CONTRAST;
	}

	/**
	 * How readable the accent is as text on a light background.
	 */
	public function accent_text_contrast(): float {
		return self::contrast_ratio(
			self::hex_to_rgb( $this->accent() ),
			self::hex_to_rgb( self::LIGHT_TEXT_BACKDROP )
		);
	}

	/**
	 * The colour links are actually drawn in, in light mode.
	 */
	public function accent_text_color(): string {
		return self::css_variables()['--kzsm-accent-text'];
	}

	/**
	 * One accent colour expanded into the set the stylesheet expects.
	 *
	 * @param array<int, int> $rgb           Accent channels.
	 * @param string          $text_backdrop Plainest background links are read against.
	 * @param string          $surface       Card the accent is drawn on.
	 * @param float           $hover         Shade applied on hover.
	 *
	 * @return array<string, string>
	 */
	private static function palette( array $rgb, string $text_backdrop, string $surface, float $hover ): array {
		$channels = implode( ' ', $rgb );
		$card     = self::hex_to_rgb( $surface );

		/*
		 * The section a person is currently in is named in the accent over a
		 * tint of the accent, so its background moves with the brand colour and
		 * is a harder read than a plain panel. Deriving against both is what
		 * stops a bright pink passing on white and failing in the one place the
		 * colour is used most.
		 */
		$backdrops = array(
			self::hex_to_rgb( $text_backdrop ),
			self::composite( $rgb, $card, self::SOFT_TINT ),
		);

		return array(
			'--kzsm-accent'          => self::rgb_to_hex( $rgb ),
			'--kzsm-accent-rgb'      => $channels,
			'--kzsm-accent-hover'    => self::shade( $rgb, $hover ),
			'--kzsm-accent-active'   => self::shade( $rgb, $hover * 1.8 ),
			'--kzsm-accent-soft'     => 'rgb(' . $channels . ' / 0.10)',
			'--kzsm-accent-softer'   => 'rgb(' . $channels . ' / 0.06)',
			'--kzsm-accent-ring'     => 'rgb(' . $channels . ' / 0.35)',
			'--kzsm-accent-contrast' => self::readable_text_color( $rgb ),

			/*
			 * The accent is also the colour of every link and of the section a
			 * person is currently in. As a fill it only has to be seen; as text
			 * it has to be read, and the two need different amounts of contrast.
			 * This is the one that has to clear WCAG AA, so it is derived
			 * separately rather than reused.
			 */
			'--kzsm-accent-text'     => self::rgb_to_hex(
				self::adjust_for_contrasts( $rgb, $backdrops, self::TEXT_CONTRAST )
			),

			/*
			 * The outline of an accent-filled button. A brand colour pale
			 * enough to disappear into the card behind it leaves a button with
			 * no findable edge, so the edge gets a colour of its own. When the
			 * fill already stands apart this is the fill, and nothing changes.
			 */
			'--kzsm-accent-edge'     => self::rgb_to_hex(
				self::adjust_for_contrast( $rgb, self::hex_to_rgb( $text_backdrop ), self::FILL_CONTRAST )
			),
		);
	}

	/**
	 * Lay a translucent colour over an opaque one.
	 *
	 * @param array<int, int> $top    Colour on top.
	 * @param array<int, int> $bottom Colour underneath.
	 * @param float           $alpha  How opaque the top colour is.
	 *
	 * @return array<int, int>
	 */
	private static function composite( array $top, array $bottom, float $alpha ): array {
		$mixed = array();

		foreach ( array( 0, 1, 2 ) as $channel ) {
			$mixed[] = (int) round( ( $top[ $channel ] * $alpha ) + ( $bottom[ $channel ] * ( 1 - $alpha ) ) );
		}

		return $mixed;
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
			'darkLogoUrl' => $this->dark_logo_url(),
			'iconUrl'     => $this->icon_url(),
			'monogram'    => $this->monogram(),
			'accent'      => $this->accent(),
			'support'     => $this->support(),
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

		if ( 1 !== preg_match( '/^[0-9a-f]{6}$/iD', $hex ) ) {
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
	 * Convert an `[r, g, b]` triple to `#rrggbb`.
	 *
	 * @param array<int, int> $rgb Colour channels.
	 */
	public static function rgb_to_hex( array $rgb ): string {
		return sprintf(
			'#%02x%02x%02x',
			max( 0, min( 255, (int) $rgb[0] ) ),
			max( 0, min( 255, (int) $rgb[1] ) ),
			max( 0, min( 255, (int) $rgb[2] ) )
		);
	}

	/**
	 * WCAG relative luminance of a colour.
	 *
	 * @param array<int, int> $rgb Colour channels.
	 */
	public static function relative_luminance( array $rgb ): float {
		$channels = array();

		foreach ( $rgb as $channel ) {
			$value      = max( 0, min( 255, (int) $channel ) ) / 255;
			$channels[] = $value <= 0.03928 ? $value / 12.92 : pow( ( $value + 0.055 ) / 1.055, 2.4 );
		}

		return ( 0.2126 * $channels[0] ) + ( 0.7152 * $channels[1] ) + ( 0.0722 * $channels[2] );
	}

	/**
	 * WCAG contrast ratio between two colours, between 1 and 21.
	 *
	 * @param array<int, int> $first  First colour.
	 * @param array<int, int> $second Second colour.
	 */
	public static function contrast_ratio( array $first, array $second ): float {
		$a = self::relative_luminance( $first );
		$b = self::relative_luminance( $second );

		return ( max( $a, $b ) + 0.05 ) / ( min( $a, $b ) + 0.05 );
	}

	/**
	 * Pick black or white text for a background, using WCAG relative luminance.
	 *
	 * @param array<int, int> $rgb Background colour channels.
	 */
	public static function readable_text_color( array $rgb ): string {
		$luminance = self::relative_luminance( $rgb );

		// Contrast against white vs against black; pick the higher one.
		$against_white = 1.05 / ( $luminance + 0.05 );
		$against_black = ( $luminance + 0.05 ) / 0.05;

		return $against_black >= $against_white ? '#0b0d12' : '#ffffff';
	}

	/**
	 * Move a colour towards black or white until it is readable on a background.
	 *
	 * Only lightness changes: the hue and how saturated the colour is are what
	 * make it the shop's colour, and a brand colour that has been hue-shifted
	 * to pass a contrast check is no longer the brand colour. A darkened teal
	 * is still recognisably teal.
	 *
	 * Contrast rises monotonically as lightness moves away from the background,
	 * so the smallest change that clears the threshold is found by bisection
	 * rather than by stepping, and the result is the closest readable colour to
	 * the one that was asked for.
	 *
	 * @param array<int, int> $rgb        Colour to adjust.
	 * @param array<int, int> $background Background it must be read against.
	 * @param float           $target     Contrast ratio to reach.
	 *
	 * @return array<int, int>
	 */
	public static function adjust_for_contrast( array $rgb, array $background, float $target ): array {
		return self::adjust_for_contrasts( $rgb, array( $background ), $target );
	}

	/**
	 * The same, against every background the colour has to be readable on.
	 *
	 * The backgrounds are all on the same side of the colour — a light
	 * interface's panels are all light — so contrast against the worst of them
	 * still rises monotonically and the same bisection finds the answer.
	 *
	 * @param array<int, int>             $rgb         Colour to adjust.
	 * @param array<int, array<int, int>> $backgrounds Backgrounds it must be read against.
	 * @param float                       $target      Contrast ratio to reach.
	 *
	 * @return array<int, int>
	 */
	public static function adjust_for_contrasts( array $rgb, array $backgrounds, float $target ): array {
		$worst = static function ( array $candidate ) use ( $backgrounds ): float {
			$ratio = 21.0;

			foreach ( $backgrounds as $background ) {
				$ratio = min( $ratio, self::contrast_ratio( $candidate, $background ) );
			}

			return $ratio;
		};

		if ( $worst( $rgb ) >= $target ) {
			return $rgb;
		}

		list( $hue, $saturation, $lightness ) = self::rgb_to_hsl( $rgb );

		// Away from the background: darker on a light one, lighter on a dark one.
		$limit = self::relative_luminance( $backgrounds[0] ) > 0.18 ? 0.0 : 1.0;

		$fails  = 0.0;
		$passes = 1.0;

		for ( $step = 0; $step < 24; $step++ ) {
			$midpoint  = ( $fails + $passes ) / 2;
			$candidate = self::hsl_to_rgb( array( $hue, $saturation, $lightness + ( ( $limit - $lightness ) * $midpoint ) ) );

			if ( $worst( $candidate ) >= $target ) {
				$passes = $midpoint;
			} else {
				$fails = $midpoint;
			}
		}

		return self::hsl_to_rgb( array( $hue, $saturation, $lightness + ( ( $limit - $lightness ) * $passes ) ) );
	}

	/**
	 * Convert `[r, g, b]` to `[hue, saturation, lightness]`, each 0 to 1.
	 *
	 * @param array<int, int> $rgb Colour channels.
	 *
	 * @return array<int, float>
	 */
	public static function rgb_to_hsl( array $rgb ): array {
		/*
		 * Cast to float explicitly. PHP's division operator returns an integer
		 * when both operands are integers and the result is exact, so pure
		 * white would arrive here as int(1) rather than float(1.0), and the
		 * strict comparisons below would all miss. Black and white were both
		 * fatal before this cast.
		 */
		$red   = (float) max( 0, min( 255, (int) $rgb[0] ) ) / 255.0;
		$green = (float) max( 0, min( 255, (int) $rgb[1] ) ) / 255.0;
		$blue  = (float) max( 0, min( 255, (int) $rgb[2] ) ) / 255.0;

		$highest = max( $red, $green, $blue );
		$lowest  = min( $red, $green, $blue );
		$range   = $highest - $lowest;

		$lightness = ( $highest + $lowest ) / 2;

		if ( $range < 0.000001 ) {
			return array( 0.0, 0.0, $lightness );
		}

		$saturation = $lightness > 0.5
			? $range / ( 2 - $highest - $lowest )
			: $range / ( $highest + $lowest );

		if ( $highest === $red ) {
			$hue = ( ( $green - $blue ) / $range ) + ( $green < $blue ? 6 : 0 );
		} elseif ( $highest === $green ) {
			$hue = ( ( $blue - $red ) / $range ) + 2;
		} else {
			$hue = ( ( $red - $green ) / $range ) + 4;
		}

		return array( $hue / 6, $saturation, $lightness );
	}

	/**
	 * Convert `[hue, saturation, lightness]`, each 0 to 1, back to `[r, g, b]`.
	 *
	 * @param array<int, float> $hsl Hue, saturation and lightness.
	 *
	 * @return array<int, int>
	 */
	public static function hsl_to_rgb( array $hsl ): array {
		$hue        = (float) $hsl[0];
		$saturation = max( 0.0, min( 1.0, (float) $hsl[1] ) );
		$lightness  = max( 0.0, min( 1.0, (float) $hsl[2] ) );

		if ( 0.0 === $saturation ) {
			$channel = (int) round( $lightness * 255 );

			return array( $channel, $channel, $channel );
		}

		$upper = $lightness < 0.5
			? $lightness * ( 1 + $saturation )
			: $lightness + $saturation - ( $lightness * $saturation );
		$lower = ( 2 * $lightness ) - $upper;

		return array(
			(int) round( self::hue_to_channel( $lower, $upper, $hue + ( 1 / 3 ) ) * 255 ),
			(int) round( self::hue_to_channel( $lower, $upper, $hue ) * 255 ),
			(int) round( self::hue_to_channel( $lower, $upper, $hue - ( 1 / 3 ) ) * 255 ),
		);
	}

	/**
	 * One channel of an HSL to RGB conversion.
	 *
	 * @param float $lower Lower bound.
	 * @param float $upper Upper bound.
	 * @param float $hue   Hue offset for this channel.
	 */
	private static function hue_to_channel( float $lower, float $upper, float $hue ): float {
		if ( $hue < 0 ) {
			++$hue;
		}

		if ( $hue > 1 ) {
			--$hue;
		}

		if ( $hue < 1 / 6 ) {
			return $lower + ( ( $upper - $lower ) * 6 * $hue );
		}

		if ( $hue < 1 / 2 ) {
			return $upper;
		}

		if ( $hue < 2 / 3 ) {
			return $lower + ( ( $upper - $lower ) * ( ( 2 / 3 ) - $hue ) * 6 );
		}

		return $lower;
	}
}
