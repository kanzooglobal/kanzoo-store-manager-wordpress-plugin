<?php
/**
 * Product attribute payloads.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Products;

defined( 'ABSPATH' ) || exit;

/**
 * Presents a product's attributes, and the store's own attribute vocabulary.
 *
 * WooCommerce has two kinds of attribute and the difference matters everywhere
 * downstream. A **global** attribute is a taxonomy — `pa_colour` — whose values
 * are terms shared across the catalogue. A **custom** attribute belongs to one
 * product and its values are free text stored in that product's metadata. The
 * portal shows both in the same list because a shopkeeper does not think in
 * taxonomies, but it never confuses the two when writing, because writing a
 * free string into a global attribute creates a term on the whole store.
 */
final class AttributePresenter {

	/**
	 * The attributes attached to a product.
	 *
	 * @param \WC_Product $product Product.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function for_product( \WC_Product $product ): array {
		$attributes = array();

		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! $attribute instanceof \WC_Product_Attribute ) {
				continue;
			}

			$attributes[] = $this->attribute( $attribute );
		}

		usort(
			$attributes,
			static function ( array $a, array $b ): int {
				return $a['position'] <=> $b['position'];
			}
		);

		return $attributes;
	}

	/**
	 * A short fingerprint of a product's option sets as they are stored.
	 *
	 * The options screen sends back the whole list, and the list replaces what
	 * is there: an option set missing from it is removed. Without a check, a
	 * screen opened before somebody else added a set would delete that set on
	 * its next save, and nobody would be told. The fingerprint is taken when
	 * the screen loads and checked when it saves.
	 *
	 * It is built from what is stored, not from the labels shown, so renaming
	 * a value in the store's shared list does not count as a change here.
	 *
	 * @param \WC_Product $product Product.
	 */
	public function version( \WC_Product $product ): string {
		$stored = array();

		foreach ( $product->get_attributes() as $key => $attribute ) {
			if ( ! $attribute instanceof \WC_Product_Attribute ) {
				continue;
			}

			$stored[ (string) $key ] = array(
				(string) $attribute->get_name(),
				array_map( 'strval', (array) $attribute->get_options() ),
				(int) $attribute->get_position(),
				(bool) $attribute->get_visible(),
				(bool) $attribute->get_variation(),
			);
		}

		ksort( $stored );

		return substr( md5( (string) wp_json_encode( $stored ) ), 0, 16 );
	}

	/**
	 * One attribute.
	 *
	 * @param \WC_Product_Attribute $attribute Attribute.
	 *
	 * @return array<string, mixed>
	 */
	private function attribute( \WC_Product_Attribute $attribute ): array {
		$taxonomy = $attribute->is_taxonomy();

		return array(
			'id'        => (int) $attribute->get_id(),
			'name'      => (string) $attribute->get_name(),
			'label'     => $this->label( $attribute ),
			'taxonomy'  => $taxonomy,
			'position'  => (int) $attribute->get_position(),
			'visible'   => (bool) $attribute->get_visible(),
			'variation' => (bool) $attribute->get_variation(),

			/*
			 * Values travel as `{value, label}` whatever the kind. For a global
			 * attribute the value is the term slug, which is what a variation
			 * stores; for a custom one the value is the text itself. Keeping
			 * the shape the same is what lets one control render both.
			 */
			'options'   => $taxonomy ? $this->term_options( $attribute ) : $this->text_options( $attribute ),
		);
	}

	/**
	 * A global attribute's chosen terms, as value and label pairs.
	 *
	 * Read through `get_options()` and resolved by id or slug rather than
	 * through `WC_Product_Attribute::get_terms()`. That method creates a term
	 * for any option it cannot find, which would turn presenting a product into
	 * a write against the store's shared vocabulary.
	 *
	 * @param \WC_Product_Attribute $attribute Attribute.
	 *
	 * @return array<int, array{value: string, label: string}>
	 */
	private function term_options( \WC_Product_Attribute $attribute ): array {
		$taxonomy = $attribute->get_name();

		if ( ! taxonomy_exists( $taxonomy ) ) {
			return array();
		}

		$options = array();

		foreach ( (array) $attribute->get_options() as $option ) {
			$term = is_numeric( $option )
				? get_term( (int) $option, $taxonomy )
				: get_term_by( 'slug', (string) $option, $taxonomy );

			if ( ! $term instanceof \WP_Term ) {
				continue;
			}

			$options[] = array(
				'value' => (string) $term->slug,
				'label' => (string) $term->name,
			);
		}

		return $options;
	}

	/**
	 * A custom attribute's values.
	 *
	 * @param \WC_Product_Attribute $attribute Attribute.
	 *
	 * @return array<int, array{value: string, label: string}>
	 */
	private function text_options( \WC_Product_Attribute $attribute ): array {
		$options = array();

		foreach ( (array) $attribute->get_options() as $option ) {
			$option = trim( (string) $option );

			if ( '' === $option ) {
				continue;
			}

			$options[] = array(
				'value' => $option,
				'label' => $option,
			);
		}

		return $options;
	}

	/**
	 * The name a person should see for an attribute.
	 *
	 * @param \WC_Product_Attribute $attribute Attribute.
	 */
	private function label( \WC_Product_Attribute $attribute ): string {
		if ( ! $attribute->is_taxonomy() ) {
			return (string) $attribute->get_name();
		}

		return function_exists( 'wc_attribute_label' )
			? (string) wc_attribute_label( $attribute->get_name() )
			: (string) $attribute->get_name();
	}

	/**
	 * The store's global attributes, with the values each one offers.
	 *
	 * Sent once with the catalogue options so the editor can offer real terms
	 * rather than inviting free text that would create them.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function vocabulary(): array {
		if ( ! function_exists( 'wc_get_attribute_taxonomies' ) || ! function_exists( 'wc_attribute_taxonomy_name' ) ) {
			return array();
		}

		$vocabulary = array();

		foreach ( (array) wc_get_attribute_taxonomies() as $taxonomy ) {
			$name = wc_attribute_taxonomy_name( $taxonomy->attribute_name ?? '' );

			if ( '' === $name || ! taxonomy_exists( $name ) ) {
				continue;
			}

			$vocabulary[] = array(
				'id'      => (int) ( $taxonomy->attribute_id ?? 0 ),
				'name'    => $name,
				'label'   => (string) ( $taxonomy->attribute_label ?? $taxonomy->attribute_name ?? $name ),
				'options' => $this->taxonomy_terms( $name ),
			);
		}

		return $vocabulary;
	}

	/**
	 * Every term in one attribute taxonomy.
	 *
	 * @param string $taxonomy Taxonomy name.
	 *
	 * @return array<int, array{value: string, label: string}>
	 */
	private function taxonomy_terms( string $taxonomy ): array {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'number'     => self::MAX_TERMS,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);

		if ( is_wp_error( $terms ) ) {
			return array();
		}

		$options = array();

		foreach ( (array) $terms as $term ) {
			if ( ! $term instanceof \WP_Term ) {
				continue;
			}

			$options[] = array(
				'value' => (string) $term->slug,
				'label' => (string) $term->name,
			);
		}

		return $options;
	}

	/**
	 * Most values one global attribute will offer in the editor.
	 *
	 * A store with more colours than this has a vocabulary problem the portal
	 * cannot fix, and sending them all would make every editor load carry a
	 * list nobody can scan.
	 */
	public const MAX_TERMS = 300;
}
