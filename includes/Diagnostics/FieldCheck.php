<?php
/**
 * Why an approved field is, or is not, on a product in the portal.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Diagnostics;

use Kanzoo\StoreManager\Fields\FieldApprovals;
use Kanzoo\StoreManager\Fields\FieldDefinition;
use Kanzoo\StoreManager\Fields\FieldRegistry;
use Kanzoo\StoreManager\Fields\FieldValues;
use Kanzoo\StoreManager\Fields\ReservedKeys;
use Kanzoo\StoreManager\Integrations\Acf\AcfFieldProvider;
use Kanzoo\StoreManager\Integrations\Acf\AcfLocationText;

defined( 'ABSPATH' ) || exit;

/**
 * Traces one product's ACF fields through every step the portal takes.
 *
 * Written after a staging report of approved fields missing from the product
 * editor, which took a developer with WP-CLI to explain. Here it is a question
 * an administrator can ask from the Diagnostics tab. It is asked through the
 * REST API, so it runs outside wp-admin as the portal does, and answers
 * exactly as the portal would: a group registered only inside wp-admin is
 * missing here too.
 *
 * It reads and changes nothing but the portal's own note of fields it could
 * not load, and it never returns what a field holds, only whether it holds
 * anything.
 */
final class FieldCheck {

	/**
	 * Field registry.
	 *
	 * @var FieldRegistry
	 */
	private FieldRegistry $registry;

	/**
	 * Constructor.
	 *
	 * @param FieldRegistry $registry Field registry.
	 */
	public function __construct( FieldRegistry $registry ) {
		$this->registry = $registry;
	}

	/**
	 * The check for one product or variation, or null when the id is neither.
	 *
	 * @param int $object_id Product or variation id.
	 *
	 * @return array<string, mixed>|null
	 */
	public function run( int $object_id ): ?array {
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $object_id ) : null;

		if ( ! $product instanceof \WC_Product ) {
			return null;
		}

		$scope  = $product->is_type( 'variation' ) ? FieldDefinition::SCOPE_VARIATION : FieldDefinition::SCOPE_PRODUCT;
		$types  = function_exists( 'wc_get_product_types' ) ? (array) wc_get_product_types() : array();
		$report = array(
			'product'   => array(
				'id'       => $object_id,
				'name'     => $product->get_name(),
				'type'     => $product->get_type(),
				'typeName' => FieldDefinition::SCOPE_VARIATION === $scope ? __( 'Variation', 'kanzoo-store-manager' ) : (string) ( $types[ $product->get_type() ] ?? $product->get_type() ),
				'status'   => $product->get_status(),
				'scope'    => $scope,
			),
			'acf'       => function_exists( 'acf_get_field_groups' ) && function_exists( 'acf_get_fields' ),
			'failed'    => false,
			'shown'     => array(),
			'groups'    => array(),
			'fields'    => array(),
			'notLoaded' => array(),
			'byRole'    => array(),
		);

		$shown_keys = array();

		// What the portal would send for this product, from the same code.
		try {
			foreach ( ( new FieldValues( $this->registry ) )->payload( $object_id, $scope )['fields'] as $field ) {
				$report['shown'][] = (string) ( $field['key'] ?? '' );
			}

			// Which ACF field each shown name is, since two can share a name.
			foreach ( $this->registry->definitions( $object_id, $scope ) as $definition ) {
				if ( 'acf' === $definition->provider() ) {
					$shown_keys[ (string) $definition->storage( 'key', '' ) ] = true;
				}
			}
		} catch ( \Throwable $error ) {
			$report['failed'] = true;
		}

		if ( ! $report['acf'] ) {
			return $report;
		}

		$shown_names = array_flip( $report['shown'] );
		$known       = array();

		add_filter( 'acf/location/match_rule/type=current_user', array( AcfFieldProvider::class, 'as_back_end' ), 10, 2 );

		try {
			foreach ( (array) acf_get_field_groups() as $group ) {
				if ( ! is_array( $group ) || '' === (string) ( $group['key'] ?? '' ) ) {
					continue;
				}

				$location = (array) ( $group['location'] ?? array() );
				$applies  = function_exists( 'acf_get_field_group_visibility' ) && acf_get_field_group_visibility( $group, array( 'post_id' => $object_id ) );
				$stopper  = $applies ? '' : $this->stopping_rule( $group, $object_id );
				$title    = (string) ( $group['title'] ?? '' );
				$fields   = array_filter( (array) acf_get_fields( $group['key'] ), 'is_array' );

				foreach ( $fields as $acf_field ) {
					$known[ (string) ( $acf_field['key'] ?? '' ) ] = true;
				}

				/*
				 * A group meant for something else is not this check's business:
				 * one for blog posts, or, on a variation, one for products. The
				 * Extra fields page says which each group is for.
				 */
				if ( ! $applies && ! in_array( $scope, AcfFieldProvider::scopes_targeted( $location ), true ) ) {
					continue;
				}

				$by_role = self::depends_on_role( $location );

				$report['groups'][] = array(
					'key'     => (string) $group['key'],
					'title'   => $title,
					'source'  => ! empty( $group['local'] ) ? (string) $group['local'] : 'database',
					'applies' => $applies,
					'where'   => AcfLocationText::describe( $location ),
					'stopper' => $stopper,
					'byRole'  => $by_role,
				);

				if ( $by_role ) {
					$report['byRole'][] = $title;
				}

				foreach ( $fields as $acf_field ) {
					$row = $this->field_row( $acf_field, $title, $applies, $stopper, $object_id, $shown_keys, $shown_names );

					if ( null !== $row ) {
						$report['fields'][] = $row;
					}
				}
			}
		} finally {
			remove_filter( 'acf/location/match_rule/type=current_user', array( AcfFieldProvider::class, 'as_back_end' ), 10 );
		}

		foreach ( FieldApprovals::all() as $id => $entry ) {
			if ( ! $entry['enabled'] || 0 !== strpos( $id, 'acf:' ) ) {
				continue;
			}

			$key = substr( $id, 4 );

			if ( ! isset( $known[ $key ] ) && ! ( function_exists( 'acf_get_field' ) && acf_get_field( $key ) ) ) {
				$report['notLoaded'][] = $key;
			}
		}

		return $report;
	}

	/**
	 * One field's row, or null for a field that only arranges the form.
	 *
	 * @param array<string, mixed> $acf_field   Raw ACF field.
	 * @param string               $group_title Its group's title.
	 * @param bool                 $applies     Whether its group applies here.
	 * @param string               $stopper     The rule that stops the group, in words.
	 * @param int                  $object_id   Product or variation id.
	 * @param array<string, bool>  $shown_keys  ACF keys of the fields the portal sends.
	 * @param array<string, int>   $shown_names Names of every field the portal sends.
	 *
	 * @return array<string, mixed>|null
	 */
	private function field_row( array $acf_field, string $group_title, bool $applies, string $stopper, int $object_id, array $shown_keys, array $shown_names ): ?array {
		$type = (string) ( $acf_field['type'] ?? '' );

		if ( in_array( $type, array( 'tab', 'message', 'accordion' ), true ) || '' === (string) ( $acf_field['key'] ?? '' ) ) {
			return null;
		}

		$name      = (string) ( $acf_field['name'] ?? '' );
		$entry     = FieldApprovals::entry( FieldApprovals::id( 'acf', (string) $acf_field['key'] ) );
		$supported = '' === AcfFieldProvider::unsupported_reason( $type ) && empty( $acf_field['_clone'] );
		$stored    = '' !== $name ? get_post_meta( $object_id, $name, true ) : '';
		$reason    = '';

		if ( isset( $shown_keys[ (string) $acf_field['key'] ] ) ) {
			$reason = '';
		} elseif ( ! empty( $acf_field['_clone'] ) ) {
			$reason = __( 'Copied into this group from another one by a clone field. It stays editable in the WordPress admin.', 'kanzoo-store-manager' );
		} elseif ( ! $supported ) {
			/* translators: %s: the ACF field type, such as repeater. */
			$reason = sprintf( __( 'Its kind (%s) is not one the portal edits.', 'kanzoo-store-manager' ), $type );
		} elseif ( ReservedKeys::is_reserved( $name ) ) {
			/* translators: %s: the field's name in ACF. */
			$reason = sprintf( __( 'Its name, “%s”, is one the portal leaves alone.', 'kanzoo-store-manager' ), $name );
		} elseif ( ! $applies ) {
			$reason = '' !== $stopper
				/* translators: %s: the ACF location rule, in words, such as "Post Type is Product". */
				? sprintf( __( 'Its group does not apply to this product. This rule does not hold: %s.', 'kanzoo-store-manager' ), $stopper )
				: __( 'Its group does not apply to this product.', 'kanzoo-store-manager' );
		} elseif ( null === $entry ) {
			$reason = __( 'Not switched on on the Extra fields page yet.', 'kanzoo-store-manager' );
		} elseif ( ! $entry['enabled'] ) {
			$reason = __( 'Switched off on the Extra fields page.', 'kanzoo-store-manager' );
		} elseif ( isset( $shown_names[ $name ] ) ) {
			/* translators: %s: the field's name in ACF. */
			$reason = sprintf( __( 'Another switched-on field with the name “%s” is shown instead.', 'kanzoo-store-manager' ), $name );
		} elseif ( ! empty( $acf_field['conditional_logic'] ) ) {
			$reason = __( 'Its conditions in ACF hide it on this product.', 'kanzoo-store-manager' );
		} else {
			$reason = __( 'Something else on the site, such as another plugin or the theme, takes it out of the portal.', 'kanzoo-store-manager' );
		}

		return array(
			'group'     => $group_title,
			'label'     => (string) ( $acf_field['label'] ?? '' ),
			'name'      => $name,
			'key'       => (string) $acf_field['key'],
			'type'      => $type,
			'supported' => $supported,
			'approved'  => null === $entry ? 'no' : ( $entry['enabled'] ? 'yes' : 'off' ),
			'stored'    => '' === $stored || null === $stored || array() === $stored ? 'empty' : 'value',
			'shown'     => '' === $reason,
			'reason'    => $reason,
		);
	}

	/**
	 * Whether a group's rules ask about the signed-in person's role.
	 *
	 * The check runs as the administrator asking, so for such a group its
	 * answer can differ from a store manager's.
	 *
	 * @param array<int, mixed> $location ACF location rules.
	 */
	private static function depends_on_role( array $location ): bool {
		foreach ( $location as $rule_set ) {
			foreach ( (array) $rule_set as $rule ) {
				if ( is_array( $rule ) && 'current_user_role' === (string) ( $rule['param'] ?? '' ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * The first rule that does not hold for this product, in words.
	 *
	 * @param array<string, mixed> $group     ACF field group.
	 * @param int                  $object_id Product or variation id.
	 */
	private function stopping_rule( array $group, int $object_id ): string {
		if ( ! function_exists( 'acf_match_location_rule' ) || ! function_exists( 'acf_get_location_screen' ) ) {
			return '';
		}

		$screen = acf_get_location_screen( array( 'post_id' => $object_id ) );

		foreach ( (array) ( $group['location'] ?? array() ) as $rule_set ) {
			foreach ( (array) $rule_set as $rule ) {
				if ( is_array( $rule ) && ! acf_match_location_rule( $rule, $screen, $group ) ) {
					return AcfLocationText::rule_text( $rule );
				}
			}
		}

		return '';
	}
}
