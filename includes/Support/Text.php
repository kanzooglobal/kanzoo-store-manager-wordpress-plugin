<?php
/**
 * Character-aware string helpers that do not depend on mbstring.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Counts and trims text by character rather than by byte.
 *
 * A length limit on text somebody typed has to count what they see: "Crème
 * brûlée" is twelve characters and fifteen bytes, and a limit that counted
 * bytes would refuse text that is visibly inside it. Trimming by byte is worse,
 * because it can cut a character in half and store bytes that are not text.
 *
 * PHP only counts characters through the mbstring extension, which is common
 * but optional, and a host without it would turn every call to `mb_strlen()`
 * into a fatal error part-way through saving a product. WordPress happens to
 * define `mb_strlen()` and `mb_substr()` itself when the extension is missing,
 * but relying on that means relying on the plugin always running inside
 * WordPress's compatibility layer, which the plugin's own tests, tools and
 * any code loaded early do not. So every character count and trim in the
 * plugin comes through here: mbstring when it is present, and otherwise a
 * UTF-8 reading that needs nothing beyond PHP itself.
 *
 * The text is taken to be UTF-8, which is what WordPress stores and what the
 * portal sends. Without mbstring, text that is not valid UTF-8 is counted and
 * cut by its bytes: that can only count it as longer than it is, never
 * shorter, so a length limit still holds.
 */
final class Text {

	/**
	 * The number of characters in some text.
	 *
	 * @param string $text Text.
	 */
	public static function length( string $text ): int {
		if ( function_exists( 'mb_strlen' ) ) {
			return mb_strlen( $text, 'UTF-8' );
		}

		if ( ! self::is_utf8( $text ) ) {
			return strlen( $text );
		}

		/*
		 * Every UTF-8 character starts with exactly one byte that is not a
		 * continuation byte (10xxxxxx), so counting those counts characters.
		 */
		return (int) preg_match_all( '/[\x00-\x7F\xC0-\xFF]/', $text );
	}

	/**
	 * The first `$length` characters of some text.
	 *
	 * Text already within the limit is returned exactly as it was.
	 *
	 * @param string $text   Text.
	 * @param int    $length Most characters to keep.
	 */
	public static function truncate( string $text, int $length ): string {
		if ( $length <= 0 ) {
			return '';
		}

		if ( self::length( $text ) <= $length ) {
			return $text;
		}

		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, $length, 'UTF-8' );
		}

		if ( ! self::is_utf8( $text ) ) {
			return substr( $text, 0, $length );
		}

		/*
		 * Cut immediately before the character after the last one kept, so a
		 * character's continuation bytes always stay with it. The walk stops
		 * there, which is at most four bytes per character kept.
		 */
		$bytes = strlen( $text );
		$seen  = 0;

		for ( $i = 0; $i < $bytes; $i++ ) {
			$byte = ord( $text[ $i ] );

			if ( $byte < 0x80 || $byte >= 0xC0 ) {
				if ( $seen === $length ) {
					return substr( $text, 0, $i );
				}

				++$seen;
			}
		}

		return $text;
	}

	/**
	 * Some text in capitals, such as a person's initials.
	 *
	 * Without mbstring only the letters a to z change. `strtoupper()` is not
	 * used for that: before PHP 8.2 it follows the server's locale, and in a
	 * single-byte locale it rewrites bytes inside UTF-8 characters, which
	 * leaves text that is no longer text. An "é" stays an "é" instead.
	 *
	 * @param string $text Text.
	 */
	public static function upper( string $text ): string {
		if ( function_exists( 'mb_strtoupper' ) ) {
			return mb_strtoupper( $text, 'UTF-8' );
		}

		return strtr( $text, 'abcdefghijklmnopqrstuvwxyz', 'ABCDEFGHIJKLMNOPQRSTUVWXYZ' );
	}

	/**
	 * Whether some text is valid UTF-8, asked of PCRE, which PHP always has.
	 *
	 * @param string $text Text.
	 */
	private static function is_utf8( string $text ): bool {
		return 1 === preg_match( '//u', $text );
	}
}
