<?php
/**
 * Advanced Custom Fields test double.
 *
 * Faithful about the one thing that decides whether the integration is correct:
 * ACF stores a value in one row and a pointer to the field's key in another, and
 * a value written by field *name* rather than by field *key* loses that pointer
 * and becomes invisible to ACF. So this double stores by key, refuses a write
 * that arrives by name, and records what it was asked for.
 *
 * Everything else does the least that lets the provider run.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

/**
 * The state the ACF doubles read and write.
 */
final class ACF_Test_State { // phpcs:ignore

	/**
	 * Field groups, each with key, title, location and fields.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public static array $groups = array();

	/**
	 * Stored values, keyed by "post id:field key".
	 *
	 * @var array<string, mixed>
	 */
	public static array $values = array();

	/**
	 * Post types, keyed by post id, so location matching has something to match.
	 *
	 * @var array<int, string>
	 */
	public static array $post_types = array();

	/**
	 * Selectors `update_field()` was called with, in order.
	 *
	 * @var array<int, string>
	 */
	public static array $written_with = array();

	/**
	 * Values `update_field()` refuses to store, keyed by field key.
	 *
	 * Models ACF declining a write, which the provider has to tell apart from
	 * ACF returning false for a value that was already what it is being set to.
	 *
	 * @var array<string, bool>
	 */
	public static array $refuse = array();

	/**
	 * Forget everything between tests.
	 */
	public static function reset(): void {
		self::$groups       = array();
		self::$values       = array();
		self::$post_types   = array();
		self::$written_with = array();
		self::$refuse       = array();
	}

	/**
	 * Every field across every group, keyed by field key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function fields_by_key(): array {
		$fields = array();

		foreach ( self::$groups as $group ) {
			foreach ( (array) ( $group['fields'] ?? array() ) as $field ) {
				$fields[ (string) $field['key'] ] = $field;
			}
		}

		return $fields;
	}
}

if ( ! function_exists( 'acf_get_field_groups' ) ) {
	/**
	 * Field groups whose location rules match.
	 *
	 * @param array<string, mixed> $args Location arguments.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	function acf_get_field_groups( array $args = array() ): array { // phpcs:ignore
		$post_type = (string) ( $args['post_type'] ?? '' );

		if ( '' === $post_type && isset( $args['post_id'] ) ) {
			$post_type = ACF_Test_State::$post_types[ (int) $args['post_id'] ] ?? '';
		}

		if ( '' === $post_type ) {
			return ACF_Test_State::$groups;
		}

		return array_values(
			array_filter(
				ACF_Test_State::$groups,
				static function ( array $group ) use ( $post_type ): bool {
					foreach ( (array) ( $group['location'] ?? array() ) as $rule_group ) {
						foreach ( (array) $rule_group as $rule ) {
							if ( 'post_type' === ( $rule['param'] ?? '' ) && $post_type === ( $rule['value'] ?? '' ) ) {
								return true;
							}
						}
					}

					return false;
				}
			)
		);
	}
}

if ( ! function_exists( 'acf_get_fields' ) ) {
	/**
	 * The fields in a group, named by key or given as the group itself.
	 *
	 * @param mixed $parent Field group key or array.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	function acf_get_fields( $parent ): array { // phpcs:ignore
		$key = is_array( $parent ) ? (string) ( $parent['key'] ?? '' ) : (string) $parent;

		foreach ( ACF_Test_State::$groups as $group ) {
			if ( (string) ( $group['key'] ?? '' ) === $key ) {
				return (array) ( $group['fields'] ?? array() );
			}
		}

		return array();
	}
}

if ( ! function_exists( 'get_field' ) ) {
	/**
	 * A stored value.
	 *
	 * @param string $selector Field key or name.
	 * @param int    $post_id  Post id.
	 * @param bool   $format   Whether to format the value.
	 *
	 * @return mixed
	 */
	function get_field( string $selector, int $post_id = 0, bool $format = true ) { // phpcs:ignore
		return ACF_Test_State::$values[ $post_id . ':' . $selector ] ?? null;
	}
}

if ( ! function_exists( 'update_field' ) ) {
	/**
	 * Store a value.
	 *
	 * @param string $selector Field key or name.
	 * @param mixed  $value    Value.
	 * @param int    $post_id  Post id.
	 */
	function update_field( string $selector, $value, int $post_id = 0 ): bool { // phpcs:ignore
		ACF_Test_State::$written_with[] = $selector;

		if ( ! empty( ACF_Test_State::$refuse[ $selector ] ) ) {
			return false;
		}

		$previous = ACF_Test_State::$values[ $post_id . ':' . $selector ] ?? null;

		ACF_Test_State::$values[ $post_id . ':' . $selector ] = $value;

		// ACF returns false for a value that was already what it is being set to.
		return $previous !== $value;
	}
}

if ( ! function_exists( 'acf_add_options_page' ) ) {
	/**
	 * Present only so the site inspector can report ACF Pro.
	 *
	 * @param array<string, mixed> $args Options page arguments.
	 */
	function acf_add_options_page( array $args = array() ): array { // phpcs:ignore
		return $args;
	}
}
