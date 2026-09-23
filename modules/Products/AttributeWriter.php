<?php
/**
 * Writing a product's attributes.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Products;

use Kanzoo\StoreManager\Support\Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Replaces a product's attribute list, carefully.
 *
 * Three WooCommerce behaviours shape everything here, and each was confirmed by
 * reading its source rather than assumed.
 *
 * `WC_Product::set_attributes()` replaces the whole list. The data store writes
 * `_product_attributes` wholesale from whatever the object holds, so a partial
 * list silently deletes the attributes it leaves out. The submitted list is
 * therefore the complete list, and the client sends every attribute whenever it
 * sends any.
 *
 * `WC_Product_Attribute::get_terms()` — which the data store calls on save —
 * creates a term for any option it cannot match, through `wp_insert_term()`.
 * Passing free text into a global attribute would quietly add values to a
 * vocabulary the whole catalogue shares. So every option for a global attribute
 * is resolved against existing terms here and refused if it does not exist.
 *
 * Removing an attribute that variations are built from leaves those variations
 * holding values for something that no longer exists: they stop matching any
 * customer selection and become unreachable without ever being deleted.
 * WooCommerce's own editor allows that. This one refuses it and says which
 * variations are in the way, because a product quietly losing its options is
 * exactly the failure this portal exists to prevent.
 */
final class AttributeWriter {

	/**
	 * Most attributes one product may carry.
	 */
	public const MAX_ATTRIBUTES = 30;

	/**
	 * Most values one attribute may carry.
	 */
	public const MAX_OPTIONS = 100;

	/**
	 * Replace a product's attributes.
	 *
	 * @param \WC_Product       $product   Product.
	 * @param array<int, mixed> $submitted Complete attribute list.
	 *
	 * @return \WC_Product|\WP_Error
	 */
	public function replace( \WC_Product $product, array $submitted ) {
		$validator = new Validator();

		if ( count( $submitted ) > self::MAX_ATTRIBUTES ) {
			$validator->add_error(
				'attributes',
				sprintf(
					/* translators: %s: the largest number of attributes allowed. */
					__( 'A product can have at most %s option sets.', 'kanzoo-store-manager' ),
					number_format_i18n( self::MAX_ATTRIBUTES )
				)
			);

			return $validator->to_wp_error(
				'kzsm_invalid_attributes',
				__( 'Please check the options and try again.', 'kanzoo-store-manager' )
			);
		}

		$attributes = array();
		$seen       = array();
		$position   = 0;

		foreach ( $submitted as $raw ) {
			if ( ! is_array( $raw ) ) {
				continue;
			}

			$attribute = $this->build( $raw, $validator, $position );

			if ( null === $attribute ) {
				continue;
			}

			$key = sanitize_title( $attribute->get_name() );

			if ( isset( $seen[ $key ] ) ) {
				$validator->add_error(
					'attributes',
					sprintf(
						/* translators: %s: the attribute's name. */
						__( '“%s” is listed twice. Each option set can only appear once.', 'kanzoo-store-manager' ),
						$attribute->get_name()
					)
				);

				continue;
			}

			$seen[ $key ]       = true;
			$attributes[ $key ] = $attribute;
			++$position;
		}

		if ( $validator->has_errors() ) {
			return $validator->to_wp_error(
				'kzsm_invalid_attributes',
				__( 'Please check the options and try again.', 'kanzoo-store-manager' )
			);
		}

		$blocked = $this->attributes_still_in_use( $product, $attributes );

		if ( array() !== $blocked ) {
			return new \WP_Error(
				'kzsm_attribute_in_use',
				sprintf(
					/* translators: %s: a list of option set names. */
					__( 'The options for %s are still being used by this product’s variations. Delete those variations first, or leave the options in place.', 'kanzoo-store-manager' ),
					implode( ', ', $blocked )
				),
				array( 'status' => 409 )
			);
		}

		$product->set_attributes( $attributes );

		return $product;
	}

	/**
	 * Build one attribute from a submitted entry.
	 *
	 * @param array<string, mixed> $raw       Submitted attribute.
	 * @param Validator            $validator Error collector.
	 * @param int                  $position  Display position.
	 */
	private function build( array $raw, Validator $validator, int $position ): ?\WC_Product_Attribute {
		$name = trim( (string) ( $raw['name'] ?? '' ) );

		if ( '' === $name ) {
			return null;
		}

		$options = is_array( $raw['options'] ?? null ) ? $raw['options'] : array();

		if ( count( $options ) > self::MAX_OPTIONS ) {
			$validator->add_error(
				'attributes',
				sprintf(
					/* translators: 1: the attribute's name, 2: the largest number of values allowed. */
					__( '“%1$s” has more than %2$s values. Please remove some.', 'kanzoo-store-manager' ),
					$name,
					number_format_i18n( self::MAX_OPTIONS )
				)
			);

			return null;
		}

		$attribute = new \WC_Product_Attribute();
		$taxonomy  = taxonomy_exists( $name ) && 0 === strpos( $name, 'pa_' );

		if ( $taxonomy ) {
			$resolved = $this->resolve_terms( $name, $options, $validator );

			if ( null === $resolved ) {
				return null;
			}

			$attribute->set_id( $this->taxonomy_id( $name ) );
			$attribute->set_name( $name );
			$attribute->set_options( $resolved );
		} else {
			$attribute->set_id( 0 );
			$attribute->set_name( sanitize_text_field( $name ) );
			$attribute->set_options( $this->clean_text_options( $options ) );
		}

		$attribute->set_position( $position );
		$attribute->set_visible( Validator::to_bool( $raw['visible'] ?? true ) );
		$attribute->set_variation( Validator::to_bool( $raw['variation'] ?? false ) );

		return $attribute;
	}

	/**
	 * Resolve submitted values to existing term ids, or fail.
	 *
	 * Returns term ids rather than slugs because that is what the data store
	 * stores for a taxonomy attribute, and because an id cannot be mistaken for
	 * a name and turned into a new term on save.
	 *
	 * @param string            $taxonomy  Attribute taxonomy.
	 * @param array<int, mixed> $options   Submitted values.
	 * @param Validator         $validator Error collector.
	 *
	 * @return array<int, int>|null
	 */
	private function resolve_terms( string $taxonomy, array $options, Validator $validator ): ?array {
		$object = get_taxonomy( $taxonomy );

		if ( $object && isset( $object->cap->assign_terms ) && ! current_user_can( $object->cap->assign_terms ) ) {
			$validator->add_error(
				'attributes',
				__( 'You do not have permission to change this product’s options.', 'kanzoo-store-manager' )
			);

			return null;
		}

		$ids = array();

		foreach ( $options as $option ) {
			if ( ! is_scalar( $option ) ) {
				continue;
			}

			$option = trim( (string) $option );

			if ( '' === $option ) {
				continue;
			}

			$term = is_numeric( $option )
				? get_term( (int) $option, $taxonomy )
				: get_term_by( 'slug', $option, $taxonomy );

			/*
			 * Refused rather than created. WooCommerce would happily add the
			 * value to the store's shared vocabulary on save, and a typo would
			 * become a colour every product in the catalogue can be given.
			 */
			if ( ! $term instanceof \WP_Term ) {
				$validator->add_error(
					'attributes',
					sprintf(
						/* translators: %s: the value that was not recognised. */
						__( '“%s” is not one of the values this option set offers.', 'kanzoo-store-manager' ),
						$option
					)
				);

				return null;
			}

			$ids[] = (int) $term->term_id;
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Clean the free-text values of a custom attribute.
	 *
	 * @param array<int, mixed> $options Submitted values.
	 *
	 * @return array<int, string>
	 */
	private function clean_text_options( array $options ): array {
		$clean = array();

		foreach ( $options as $option ) {
			if ( ! is_scalar( $option ) ) {
				continue;
			}

			$value = sanitize_text_field( trim( (string) $option ) );

			/*
			 * WooCommerce joins custom values with its own delimiter when it
			 * stores them, so a value containing that character would split
			 * into two on the next read.
			 */
			if ( defined( 'WC_DELIMITER' ) ) {
				$value = str_replace( WC_DELIMITER, ' ', $value );
			}

			$value = trim( $value );

			if ( '' !== $value && ! in_array( $value, $clean, true ) ) {
				$clean[] = $value;
			}
		}

		return $clean;
	}

	/**
	 * The store's id for an attribute taxonomy.
	 *
	 * @param string $taxonomy Taxonomy name.
	 */
	private function taxonomy_id( string $taxonomy ): int {
		if ( ! function_exists( 'wc_attribute_taxonomy_id_by_name' ) ) {
			return 0;
		}

		return (int) wc_attribute_taxonomy_id_by_name( $taxonomy );
	}

	/**
	 * Names of attributes the product's variations still depend on.
	 *
	 * An attribute counts as still in use when it is disappearing from the list
	 * altogether, or when it is being switched off for variations, while a
	 * variation holds a value for it.
	 *
	 * @param \WC_Product                          $product    Product.
	 * @param array<string, \WC_Product_Attribute> $attributes The new list.
	 *
	 * @return array<int, string>
	 */
	private function attributes_still_in_use( \WC_Product $product, array $attributes ): array {
		// Any product with variations, including types other plugins build on
		// it, since their variations are made from the same option sets.
		if ( ! $product instanceof \WC_Product_Variable ) {
			return array();
		}

		$children = (array) $product->get_children();

		if ( array() === $children ) {
			return array();
		}

		$used = array();

		foreach ( $children as $child_id ) {
			$variation = wc_get_product( (int) $child_id );

			if ( ! $variation instanceof \WC_Product_Variation ) {
				continue;
			}

			foreach ( (array) $variation->get_attributes() as $key => $value ) {
				if ( '' !== (string) $value ) {
					$used[ sanitize_title( (string) $key ) ] = true;
				}
			}
		}

		$blocked = array();

		foreach ( $product->get_attributes() as $existing ) {
			if ( ! $existing instanceof \WC_Product_Attribute || ! $existing->get_variation() ) {
				continue;
			}

			$key = sanitize_title( $existing->get_name() );

			if ( ! isset( $used[ $key ] ) ) {
				continue;
			}

			$kept = $attributes[ $key ] ?? null;

			if ( null === $kept || ! $kept->get_variation() ) {
				$blocked[] = $this->readable_name( $existing );
			}
		}

		return $blocked;
	}

	/**
	 * An attribute's name as a person would recognise it.
	 *
	 * @param \WC_Product_Attribute $attribute Attribute.
	 */
	private function readable_name( \WC_Product_Attribute $attribute ): string {
		if ( $attribute->is_taxonomy() && function_exists( 'wc_attribute_label' ) ) {
			return (string) wc_attribute_label( $attribute->get_name() );
		}

		return (string) $attribute->get_name();
	}
}
