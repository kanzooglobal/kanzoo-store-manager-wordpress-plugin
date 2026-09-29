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
	 * Category and product-type memberships, keyed by post id.
	 *
	 * @var array<int, array<int, string>>
	 */
	public static array $terms = array();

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
		self::$terms        = array();
		self::$written_with = array();
		self::$refuse       = array();

		// No field is approved until a test approves it, as on a real site.
		acf_test_approve( array() );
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
	 * Field groups whose location rules match the given context.
	 *
	 * ACF evaluates location as an OR of ANDs: a group applies when every rule
	 * in any one of its rule groups matches. That structure is the reason the
	 * portal must ask ACF rather than read the rules itself, so the double
	 * honours it — a matcher that only understood `post_type` would agree with
	 * the bug rather than catch it.
	 *
	 * @param array<string, mixed> $args Location arguments.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	function acf_get_field_groups( array $args = array() ): array { // phpcs:ignore
		// Asked about nothing in particular, ACF returns every group it has.
		if ( array() === $args ) {
			return array_values( ACF_Test_State::$groups );
		}

		$post_id   = isset( $args['post_id'] ) ? (int) $args['post_id'] : 0;
		$post_type = (string) ( $args['post_type'] ?? '' );

		if ( '' === $post_type && $post_id > 0 ) {
			$post_type = ACF_Test_State::$post_types[ $post_id ] ?? '';
		}

		// ACF reads the post type of whatever the id is, including a product
		// created a moment ago in the same request.
		if ( '' === $post_type && $post_id > 0 && class_exists( 'WC_Test_State' ) && isset( \WC_Test_State::$products[ $post_id ] ) ) {
			$post_type = \WC_Test_State::$products[ $post_id ] instanceof \WC_Product_Variation ? 'product_variation' : 'product';
		}

		return array_values(
			array_filter(
				ACF_Test_State::$groups,
				static function ( array $group ) use ( $post_id, $post_type ): bool {
					foreach ( (array) ( $group['location'] ?? array() ) as $rule_group ) {
						$rules   = (array) $rule_group;
						$matched = array() !== $rules;

						foreach ( $rules as $rule ) {
							if ( ! acf_test_rule_matches( (array) $rule, $post_id, $post_type ) ) {
								$matched = false;
								break;
							}
						}

						if ( $matched ) {
							return true;
						}
					}

					return false;
				}
			)
		);
	}
}

if ( ! function_exists( 'acf_test_rule_matches' ) ) {
	/**
	 * Whether one location rule matches the context.
	 *
	 * @param array<string, mixed> $rule      Location rule.
	 * @param int                  $post_id   Post id, or 0.
	 * @param string               $post_type Post type, or empty.
	 */
	function acf_test_rule_matches( array $rule, int $post_id, string $post_type ): bool { // phpcs:ignore
		/*
		 * "Current User" as ACF 6 answers it: logged in or not, and the front
		 * or back end by is_admin(), which is false here as it is for every
		 * request the portal makes. ACF passes the result through the same
		 * filter the portal uses, so the double does too.
		 */
		if ( 'current_user' === (string) ( $rule['param'] ?? '' ) ) {
			$value  = (string) ( $rule['value'] ?? '' );
			$result = 'logged_in' === $value || 'viewing_front' === $value;

			if ( '!=' === (string) ( $rule['operator'] ?? '==' ) ) {
				$result = ! $result;
			}

			return (bool) apply_filters( 'acf/location/match_rule/type=current_user', $result, $rule, array(), array() );
		}

		/*
		 * A template rule, as ACF 6 answers it: false, whatever the operator,
		 * for a post type that has no templates. Products and variations have
		 * none, so such a group never applies to them.
		 */
		if ( in_array( (string) ( $rule['param'] ?? '' ), array( 'post_template', 'page_template' ), true ) ) {
			return false;
		}

		// ACF reads "is not equal to" as the opposite of the same rule.
		if ( '!=' === (string) ( $rule['operator'] ?? '==' ) ) {
			$rule['operator'] = '==';

			return ! acf_test_rule_matches( $rule, $post_id, $post_type );
		}

		$param = (string) ( $rule['param'] ?? '' );
		$value = (string) ( $rule['value'] ?? '' );

		if ( 'post_type' === $param ) {
			return '' !== $post_type && $value === $post_type;
		}

		/*
		 * A group attached to one specific product. ACF matches this for that
		 * product and for nothing else — not for a product being created, which
		 * has no id to match. That asymmetry is the whole bug being guarded
		 * against here.
		 */
		if ( 'post' === $param ) {
			return $post_id > 0 && (int) $value === $post_id;
		}

		if ( 'product_cat' === $param || 'product_type' === $param ) {
			return $post_id > 0 && in_array( $value, ACF_Test_State::$terms[ $post_id ] ?? array(), true );
		}

		return false;
	}
}

if ( ! function_exists( 'acf_get_location_screen' ) ) {
	/**
	 * The screen ACF matches rules against, with the post type filled in.
	 *
	 * @param array<string, mixed> $args Screen arguments.
	 *
	 * @return array<string, mixed>
	 */
	function acf_get_location_screen( array $args = array() ): array { // phpcs:ignore
		$post_id = (int) ( $args['post_id'] ?? 0 );

		if ( ! isset( $args['post_type'] ) && $post_id > 0 ) {
			$args['post_type'] = ACF_Test_State::$post_types[ $post_id ] ?? '';

			if ( '' === $args['post_type'] && class_exists( 'WC_Test_State' ) && isset( \WC_Test_State::$products[ $post_id ] ) ) {
				$args['post_type'] = \WC_Test_State::$products[ $post_id ] instanceof \WC_Product_Variation ? 'product_variation' : 'product';
			}
		}

		return $args;
	}
}

if ( ! function_exists( 'acf_match_location_rule' ) ) {
	/**
	 * Whether one rule holds on a screen.
	 *
	 * @param array<string, mixed> $rule        Location rule.
	 * @param array<string, mixed> $screen      Screen.
	 * @param array<string, mixed> $field_group Field group.
	 */
	function acf_match_location_rule( array $rule, array $screen, array $field_group ): bool { // phpcs:ignore
		unset( $field_group );

		return acf_test_rule_matches( $rule, (int) ( $screen['post_id'] ?? 0 ), (string) ( $screen['post_type'] ?? '' ) );
	}
}

if ( ! function_exists( 'acf_get_field_group_visibility' ) ) {
	/**
	 * Whether a group applies on a screen: every rule of any one rule set.
	 *
	 * @param array<string, mixed> $field_group Field group.
	 * @param array<string, mixed> $args        Screen arguments.
	 */
	function acf_get_field_group_visibility( array $field_group, array $args = array() ): bool { // phpcs:ignore
		$screen = acf_get_location_screen( $args );

		foreach ( (array) ( $field_group['location'] ?? array() ) as $rule_set ) {
			$rules   = (array) $rule_set;
			$matched = array() !== $rules;

			foreach ( $rules as $rule ) {
				if ( ! acf_match_location_rule( (array) $rule, $screen, $field_group ) ) {
					$matched = false;
					break;
				}
			}

			if ( $matched ) {
				return true;
			}
		}

		return false;
	}
}

if ( ! function_exists( 'acf_get_location_type' ) ) {
	/**
	 * A location rule type, with ACF's label and values for the common ones.
	 *
	 * @param string $name Rule parameter.
	 *
	 * @return object|false
	 */
	function acf_get_location_type( string $name ) { // phpcs:ignore
		$types = array(
			'post_type'     => array( 'Post Type', array( 'product' => 'Product', 'post' => 'Post', 'product_variation' => 'Variation' ) ),
			'current_user'  => array( 'Current User', array( 'logged_in' => 'Logged in', 'viewing_front' => 'Viewing front end', 'viewing_back' => 'Viewing back end' ) ),
			'post_template' => array( 'Post Template', array( 'Templates' => array( 'default' => 'Default Template' ) ) ),
			'post_taxonomy' => array( 'Post Taxonomy', array() ),
		);

		if ( ! isset( $types[ $name ] ) ) {
			return false;
		}

		return new class( $types[ $name ][0], $types[ $name ][1] ) {
			/**
			 * Label.
			 *
			 * @var string
			 */
			public $label;

			/**
			 * Values.
			 *
			 * @var array<string, mixed>
			 */
			private $values;

			/**
			 * Constructor.
			 *
			 * @param string               $label  Label.
			 * @param array<string, mixed> $values Values.
			 */
			public function __construct( string $label, array $values ) {
				$this->label  = $label;
				$this->values = $values;
			}

			/**
			 * The values a rule of this type can take.
			 *
			 * @param array<string, mixed> $rule Rule.
			 *
			 * @return array<string, mixed>
			 */
			public function get_values( array $rule ): array {
				unset( $rule );

				return $this->values;
			}
		};
	}
}

if ( ! function_exists( 'acf_get_field' ) ) {
	/**
	 * One field by key, or false when ACF does not know it in this request,
	 * as for a group a theme registers only inside wp-admin.
	 *
	 * @param string $key Field key.
	 *
	 * @return array<string, mixed>|false
	 */
	function acf_get_field( $key ) { // phpcs:ignore
		return ACF_Test_State::fields_by_key()[ (string) $key ] ?? false;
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
		$stored = ACF_Test_State::$values[ $post_id . ':' . $selector ] ?? null;

		if ( null !== $stored ) {
			return $stored;
		}

		// ACF reads a field with nothing stored as its default value
		// (acf_get_value), whether the value is formatted or not.
		foreach ( ACF_Test_State::$groups as $group ) {
			foreach ( (array) ( $group['fields'] ?? array() ) as $field ) {
				if ( ( $field['key'] ?? '' ) === $selector || ( $field['name'] ?? '' ) === $selector ) {
					return $field['default_value'] ?? null;
				}
			}
		}

		return null;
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

if ( ! function_exists( 'acf_test_approve' ) ) {
	/**
	 * Approve ACF fields for the portal, as an administrator would.
	 *
	 * Replaces every earlier approval, so a test states the whole of what is
	 * approved rather than inheriting it from the test before.
	 *
	 * @param array<int, string>                  $keys      ACF field keys to approve.
	 * @param array<string, array<string, mixed>> $overrides Extra settings per field key.
	 */
	function acf_test_approve( array $keys, array $overrides = array() ): void { // phpcs:ignore
		$approvals = array();

		foreach ( $keys as $key ) {
			$approvals[ 'acf:' . $key ] = array_merge( array( 'enabled' => true ), $overrides[ $key ] ?? array() );
		}

		foreach ( $overrides as $key => $entry ) {
			if ( ! isset( $approvals[ 'acf:' . $key ] ) ) {
				$approvals[ 'acf:' . $key ] = $entry;
			}
		}

		$settings                    = (array) ( \WC_Test_State::$options['kzsm_settings'] ?? array() );
		$settings['field_approvals'] = $approvals;

		\WC_Test_State::$options['kzsm_settings'] = $settings;

		if ( class_exists( '\\Kanzoo\\StoreManager\\Settings' ) ) {
			\Kanzoo\StoreManager\Settings::flush();
		}
	}
}
