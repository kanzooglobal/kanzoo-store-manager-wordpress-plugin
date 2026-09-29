<?php
/**
 * An ACF field group's location rules, said in words.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Integrations\Acf;

defined( 'ABSPATH' ) || exit;

/**
 * Where ACF shows a field group, as ACF itself would put it.
 *
 * The Extra fields page listed a group's fields without saying where the
 * group applies, so a group limited to one category, one product type or the
 * WordPress admin looked the same as one on every product, and a field could
 * be approved and then appear on no product the administrator tried. The
 * rules are said with ACF's own names for them ("Post Type is Product"), which
 * are what the administrator chose them by in ACF.
 *
 * It also says when a group can never appear in the portal at all, whatever
 * the product: a rule that depends not on the product but on where it is
 * being edited, and that never holds there. It only says so when ACF's own
 * matcher agrees; anything it cannot decide is left as it is.
 */
final class AcfLocationText {

	/**
	 * Rule parameters that depend on where a product is edited rather than
	 * on the product, and that ACF can decide from the post type alone.
	 *
	 * @var array<int, string>
	 */
	private const CONTEXT_PARAMS = array( 'current_user', 'post_template', 'page_template' );

	/**
	 * A group's rules in words: rule sets joined by "or", rules by "and".
	 *
	 * @param array<int, mixed> $location ACF location rules: an OR of ANDs.
	 */
	public static function describe( array $location ): string {
		$sets = array();

		foreach ( $location as $rule_set ) {
			$rules = array();

			foreach ( (array) $rule_set as $rule ) {
				if ( is_array( $rule ) ) {
					$rules[] = self::rule_text( $rule );
				}
			}

			if ( array() !== $rules ) {
				/* translators: joins two rules that must both hold, as in "Post Type is Product and Current User is Logged in". */
				$sets[] = implode( __( ' and ', 'kanzoo-store-manager' ), $rules );
			}
		}

		/* translators: joins two sets of rules where either is enough. */
		return implode( __( '; or ', 'kanzoo-store-manager' ), $sets );
	}

	/**
	 * The rule that keeps a group out of the portal on every product, or ''.
	 *
	 * A group is out when every one of its rule sets holds a rule that fails
	 * wherever the portal asks: for each kind of object the group is attached
	 * to, with the portal counted as the back end, as it is when fields are
	 * shown. Returns the first such rule, in words.
	 *
	 * @param array<int, mixed>  $location ACF location rules.
	 * @param array<int, string> $scopes   `product` and/or `variation`.
	 */
	public static function never_in_portal( array $location, array $scopes ): string {
		if ( ! function_exists( 'acf_match_location_rule' ) || array() === $location ) {
			return '';
		}

		$post_types = array();

		foreach ( $scopes as $scope ) {
			$post_types[] = 'variation' === $scope ? 'product_variation' : 'product';
		}

		if ( array() === $post_types ) {
			return '';
		}

		$first = '';

		add_filter( 'acf/location/match_rule/type=current_user', array( AcfFieldProvider::class, 'as_back_end' ), 10, 2 );

		try {
			foreach ( $location as $rule_set ) {
				$blocked = '';

				foreach ( (array) $rule_set as $rule ) {
					if ( ! is_array( $rule ) || ! in_array( (string) ( $rule['param'] ?? '' ), self::CONTEXT_PARAMS, true ) ) {
						continue;
					}

					$holds_somewhere = false;

					foreach ( $post_types as $post_type ) {
						if ( acf_match_location_rule( $rule, array( 'post_type' => $post_type ), array() ) ) {
							$holds_somewhere = true;
							break;
						}
					}

					if ( ! $holds_somewhere ) {
						$blocked = self::rule_text( $rule );
						break;
					}
				}

				// One rule set that could hold is enough for the group to appear.
				if ( '' === $blocked ) {
					return '';
				}

				if ( '' === $first ) {
					$first = $blocked;
				}
			}
		} finally {
			remove_filter( 'acf/location/match_rule/type=current_user', array( AcfFieldProvider::class, 'as_back_end' ), 10 );
		}

		return $first;
	}

	/**
	 * One rule in words, with ACF's names for its parts where ACF has them.
	 *
	 * @param array<string, mixed> $rule Location rule.
	 */
	public static function rule_text( array $rule ): string {
		$param = (string) ( $rule['param'] ?? '' );
		$value = (string) ( $rule['value'] ?? '' );
		$is    = '!=' === (string) ( $rule['operator'] ?? '==' );

		return sprintf(
			/* translators: 1: what the rule looks at, such as Post Type; 2: the value, such as Product. */
			$is ? __( '%1$s is not %2$s', 'kanzoo-store-manager' ) : __( '%1$s is %2$s', 'kanzoo-store-manager' ),
			self::param_label( $param ),
			self::value_label( $param, $value, $rule )
		);
	}

	/**
	 * ACF's name for what a rule looks at.
	 *
	 * @param string $param Rule parameter.
	 */
	private static function param_label( string $param ): string {
		$type = function_exists( 'acf_get_location_type' ) ? acf_get_location_type( $param ) : null;

		if ( is_object( $type ) && isset( $type->label ) && '' !== (string) $type->label ) {
			return (string) $type->label;
		}

		return ucwords( str_replace( '_', ' ', $param ) );
	}

	/**
	 * The name of a rule's value, looked up without listing the whole site.
	 *
	 * ACF can list every value a rule could take, but for a single post or a
	 * term that means every post or term on the site, so those are looked up
	 * one by one instead.
	 *
	 * @param string               $param Rule parameter.
	 * @param string               $value Rule value.
	 * @param array<string, mixed> $rule  Location rule.
	 */
	private static function value_label( string $param, string $value, array $rule ): string {
		if ( 'post' === $param || 'page' === $param || 'page_parent' === $param ) {
			$title = 1 === preg_match( '/^[0-9]+$/D', $value ) && function_exists( 'get_the_title' ) ? (string) get_the_title( (int) $value ) : '';

			return '' !== $title ? '“' . $title . '”' : $value;
		}

		if ( in_array( $param, array( 'post_taxonomy', 'post_category', 'post_term' ), true ) && false !== strpos( $value, ':' ) ) {
			list( $taxonomy, $slug ) = explode( ':', $value, 2 );

			$term  = function_exists( 'get_term_by' ) ? get_term_by( 'slug', $slug, $taxonomy ) : null;
			$name  = is_object( $term ) && isset( $term->name ) ? (string) $term->name : $slug;
			$types = 'product_type' === $taxonomy && function_exists( 'wc_get_product_types' ) ? (array) wc_get_product_types() : array();

			// WooCommerce names its product types' terms by slug, and the types themselves.
			if ( isset( $types[ $slug ] ) && is_scalar( $types[ $slug ] ) ) {
				$name = (string) $types[ $slug ];
			}

			$tax  = function_exists( 'get_taxonomy' ) ? get_taxonomy( $taxonomy ) : null;
			$kind = is_object( $tax ) && isset( $tax->labels->singular_name ) ? (string) $tax->labels->singular_name : $taxonomy;

			return $kind . ' “' . $name . '”';
		}

		$type = function_exists( 'acf_get_location_type' ) ? acf_get_location_type( $param ) : null;

		if ( is_object( $type ) && method_exists( $type, 'get_values' ) ) {
			try {
				$values = (array) $type->get_values( $rule );
			} catch ( \Throwable $error ) {
				$values = array();
			}

			// Some rules list their values in groups, such as post types by kind.
			foreach ( $values as $key => $label ) {
				if ( (string) $key === $value && is_scalar( $label ) ) {
					return (string) $label;
				}

				if ( is_array( $label ) && isset( $label[ $value ] ) && is_scalar( $label[ $value ] ) ) {
					return (string) $label[ $value ];
				}
			}
		}

		// ACF lists only public post types; variations are not one.
		if ( 'post_type' === $param && 'product_variation' === $value ) {
			return __( 'Variation', 'kanzoo-store-manager' );
		}

		$object = 'post_type' === $param && function_exists( 'get_post_type_object' ) ? get_post_type_object( $value ) : null;

		if ( is_object( $object ) && isset( $object->labels->singular_name ) && '' !== (string) $object->labels->singular_name ) {
			return (string) $object->labels->singular_name;
		}

		return $value;
	}
}
