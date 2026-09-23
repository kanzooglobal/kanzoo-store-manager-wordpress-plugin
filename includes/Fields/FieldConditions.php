<?php
/**
 * Conditions that decide whether a custom field is shown.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the "show this field only when…" rules a field can carry.
 *
 * The rules have ACF's shape because ACF is where they come from: any one of
 * several groups of rules, where every rule in the group has to hold. Each rule
 * names another field of the same product by the key the editor knows it by,
 * an operator and a value.
 *
 * The same rules are evaluated twice, here and in the browser, and the two have
 * to agree. The browser hides a field as the person edits; this class decides,
 * when a save arrives, which fields were hidden — so a field nobody could see
 * is not required and is not written. Both follow ACF's own reading of each
 * operator, which is what the person who set the rules up in ACF was looking
 * at.
 *
 * Anything this class cannot read is treated as "always shown". A field that
 * shows when ACF would hide it costs a moment's confusion; a field that hides
 * when it should show can never be filled in.
 */
final class FieldConditions {

	/**
	 * The operators the portal can follow, in ACF's spelling.
	 *
	 * @var array<int, string>
	 */
	public const OPERATORS = array( '==', '!=', '==empty', '!=empty', '==contains', '!=contains', '==pattern', '<', '>' );

	/**
	 * Most rules a field may carry before it is treated as unreadable.
	 */
	private const MAX_RULES = 50;

	/**
	 * Whether the portal can follow an operator.
	 *
	 * @param string $operator ACF operator.
	 */
	public static function supports( string $operator ): bool {
		return in_array( $operator, self::OPERATORS, true );
	}

	/**
	 * A clean copy of a set of rules, or none at all.
	 *
	 * All or nothing: a set with one rule this class cannot read is dropped
	 * whole, because following only part of it could hide a field in a case
	 * the missing rule would have shown it.
	 *
	 * @param mixed $conditional Rules as supplied.
	 *
	 * @return array<int, array<int, array{field: string, operator: string, value: string}>>
	 */
	public static function normalize( $conditional ): array {
		if ( ! is_array( $conditional ) ) {
			return array();
		}

		$groups = array();
		$count  = 0;

		foreach ( $conditional as $group ) {
			if ( ! is_array( $group ) || array() === $group ) {
				return array();
			}

			$rules = array();

			foreach ( $group as $rule ) {
				$field    = is_array( $rule ) && is_string( $rule['field'] ?? null ) ? $rule['field'] : '';
				$operator = is_array( $rule ) && is_string( $rule['operator'] ?? null ) ? $rule['operator'] : '';
				$value    = is_array( $rule ) ? ( $rule['value'] ?? '' ) : null;

				if ( '' === $field || ! self::supports( $operator ) || ! is_scalar( $value ) || ++$count > self::MAX_RULES ) {
					return array();
				}

				if ( '==pattern' === $operator && ! self::is_valid_pattern( (string) $value ) ) {
					return array();
				}

				$rules[] = array(
					'field'    => $field,
					'operator' => $operator,
					'value'    => (string) $value,
				);
			}

			$groups[] = $rules;
		}

		return $groups;
	}

	/**
	 * Whether a field with these rules is shown.
	 *
	 * @param array<int, array<int, array<string, string>>> $conditional Normalised rules; empty means always shown.
	 * @param callable                                      $value_of    Receives a field key, returns its current value.
	 */
	public static function shows( array $conditional, callable $value_of ): bool {
		if ( array() === $conditional ) {
			return true;
		}

		foreach ( $conditional as $group ) {
			$holds = true;

			foreach ( $group as $rule ) {
				if ( ! self::matches( $rule, $value_of( (string) $rule['field'] ) ) ) {
					$holds = false;
					break;
				}
			}

			if ( $holds ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether one rule holds for a value, read the way ACF reads it.
	 *
	 * A value is a string, a list of strings, or a boolean for a yes-or-no
	 * field, which ACF compares as "1" or "0" and counts as empty when off.
	 *
	 * @param array<string, string> $rule  Rule with `operator` and `value`.
	 * @param mixed                 $value The field's current value.
	 */
	public static function matches( array $rule, $value ): bool {
		$expected = (string) ( $rule['value'] ?? '' );
		$value    = self::normalize_value( $value );

		switch ( (string) ( $rule['operator'] ?? '' ) ) {
			case '==':
				return self::equals( $value, $expected );

			case '!=':
				return ! self::equals( $value, $expected );

			case '==empty':
				return self::is_empty( $value );

			case '!=empty':
				return ! self::is_empty( $value );

			case '==contains':
				return self::contains( $value, $expected );

			case '!=contains':
				return ! self::contains( $value, $expected );

			case '==pattern':
				// Case-insensitive, as ACF's own check is.
				return 1 === @preg_match( self::expression( $expected ), self::text( $value ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Patterns are checked on the way in; a failure here is a no.

			case '<':
				return is_array( $value ) ? count( $value ) < (float) $expected : is_numeric( $value ) && (float) $value < (float) $expected;

			case '>':
				return is_array( $value ) ? count( $value ) > (float) $expected : is_numeric( $value ) && (float) $value > (float) $expected;
		}

		return false;
	}

	/**
	 * Whether a pattern from a rule can be used at all.
	 *
	 * @param string $pattern Pattern, without delimiters.
	 */
	public static function is_valid_pattern( string $pattern ): bool {
		return false !== @preg_match( self::expression( $pattern ), '' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Testing whether it compiles is the point.
	}

	/**
	 * A value in one of the three shapes the rules compare.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return bool|string|array<int, string>
	 */
	private static function normalize_value( $value ) {
		if ( is_bool( $value ) ) {
			return $value;
		}

		if ( is_array( $value ) ) {
			return array_values( array_map( 'strval', array_filter( $value, 'is_scalar' ) ) );
		}

		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Whether a value equals the rule's value; for a list, whether it holds it.
	 *
	 * @param bool|string|array<int, string> $value    Normalised value.
	 * @param string                         $expected Rule value.
	 */
	private static function equals( $value, string $expected ): bool {
		return is_array( $value ) ? in_array( $expected, $value, true ) : self::text( $value ) === $expected;
	}

	/**
	 * Whether a value contains the rule's value.
	 *
	 * @param bool|string|array<int, string> $value    Normalised value.
	 * @param string                         $expected Rule value.
	 */
	private static function contains( $value, string $expected ): bool {
		return is_array( $value ) ? in_array( $expected, $value, true ) : false !== strpos( self::text( $value ), $expected );
	}

	/**
	 * Whether a value counts as empty.
	 *
	 * @param bool|string|array<int, string> $value Normalised value.
	 */
	private static function is_empty( $value ): bool {
		if ( is_bool( $value ) ) {
			return ! $value;
		}

		return is_array( $value ) ? array() === $value : '' === $value;
	}

	/**
	 * A value as the text ACF compares.
	 *
	 * @param bool|string|array<int, string> $value Normalised value.
	 */
	private static function text( $value ): string {
		if ( is_bool( $value ) ) {
			return $value ? '1' : '0';
		}

		return is_array( $value ) ? implode( ',', $value ) : $value;
	}

	/**
	 * A rule's pattern as a PHP regular expression.
	 *
	 * @param string $pattern Pattern, without delimiters.
	 */
	private static function expression( string $pattern ): string {
		return '/' . str_replace( '/', '\/', $pattern ) . '/iu';
	}
}
