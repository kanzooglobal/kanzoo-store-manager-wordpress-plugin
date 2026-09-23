<?php
/**
 * Reference data for the product screens.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Products;

defined( 'ABSPATH' ) || exit;

/**
 * The vocabularies the products list and editor need to render themselves.
 *
 * Every list here is read from WordPress or WooCommerce rather than hard-coded,
 * so a product type or stock status another plugin registers appears with its
 * own name instead of being silently dropped or shown as a raw slug.
 *
 * Served once per page load and shared by both screens.
 */
final class ProductOptions {

	/**
	 * Largest number of categories offered to the browser.
	 *
	 * A store with thousands of categories would otherwise build a select the
	 * browser cannot render and nobody can use. When the list is cut short the
	 * response says so rather than pretending it is complete.
	 */
	private const CATEGORY_LIMIT = 300;

	/**
	 * Product statuses the portal manages.
	 *
	 * Deliberately excludes `trash` and WooCommerce's internal draft states:
	 * the portal has no restore screen yet, so offering the trash as a status
	 * would let someone put a product somewhere they cannot get it back from.
	 *
	 * @var array<int, string>
	 */
	public const STATUSES = array( 'publish', 'draft', 'pending', 'private' );

	/**
	 * Stock filters offered on the list screen.
	 *
	 * @var array<int, string>
	 */
	public const STOCK_FILTERS = array( 'instock', 'lowstock', 'outofstock', 'onbackorder' );

	/**
	 * Product presenter.
	 *
	 * @var ProductPresenter
	 */
	private ProductPresenter $presenter;

	/**
	 * Attribute presenter.
	 *
	 * @var AttributePresenter
	 */
	private AttributePresenter $attributes;

	/**
	 * Constructor.
	 *
	 * @param ProductPresenter        $presenter  Product presenter.
	 * @param AttributePresenter|null $attributes Attribute presenter.
	 */
	public function __construct( ProductPresenter $presenter, ?AttributePresenter $attributes = null ) {
		$this->presenter  = $presenter;
		$this->attributes = $attributes ?? new AttributePresenter();
	}

	/**
	 * The whole payload.
	 *
	 * @return array<string, mixed>
	 */
	public function all(): array {
		$categories = $this->categories();

		$options = array(
			'statuses'            => $this->statuses(),
			'editableStatuses'    => $this->editable_statuses(),
			'types'               => $this->types(),
			'categories'          => $categories['items'],
			'categoriesTruncated' => $categories['truncated'],
			'stock'               => $this->stock_filters(),
			'stockStatuses'       => $this->stock_statuses(),
			'backorders'          => $this->backorder_options(),
			'blank'               => $this->presenter->blank(),

			/*
			 * The kinds of product the portal can create, each with the parts
			 * of a product it has, so the new-product screen can redraw itself
			 * for the choice without a second request or its own copy of the
			 * rules.
			 */
			'creatableTypes'      => array_map(
				static function ( array $choice ): array {
					return $choice + array( 'supports' => ProductTypes::supports( $choice['value'] ) );
				},
				ProductTypes::creatable_choices()
			),
			'typeParts'           => ProductTypes::PARTS,

			/*
			 * The store's shared attribute vocabulary. It belongs with the
			 * options rather than with each product because it is the same on
			 * every screen, and because the editor needs it to offer real
			 * values instead of inviting free text that would create terms.
			 */
			'attributeVocabulary' => $this->attributes->vocabulary(),
		);

		/**
		 * Filters the reference data served to the product screens.
		 *
		 * @param array<string, mixed> $options Options payload.
		 */
		return (array) apply_filters( 'kanzoo_store_manager_product_options', $options );
	}

	/**
	 * Product statuses, as value and label pairs.
	 *
	 * @return array<int, array<string, string>>
	 */
	public function statuses(): array {
		$choices = array();

		foreach ( self::STATUSES as $status ) {
			$choices[] = array(
				'value' => $status,
				'label' => ProductPresenter::status_label( $status ),
			);
		}

		return $choices;
	}

	/**
	 * Registered product types.
	 *
	 * @return array<int, array<string, string>>
	 */
	public function types(): array {
		$types   = function_exists( 'wc_get_product_types' ) ? (array) wc_get_product_types() : array();
		$choices = array();

		foreach ( $types as $slug => $label ) {
			$choices[] = array(
				'value' => (string) $slug,
				'label' => (string) $label,
			);
		}

		return $choices;
	}

	/**
	 * Stock filters for the list screen.
	 *
	 * @return array<int, array<string, string>>
	 */
	public function stock_filters(): array {
		$labels = array(
			'instock'     => __( 'In stock', 'kanzoo-store-manager' ),
			'lowstock'    => __( 'Low stock', 'kanzoo-store-manager' ),
			'outofstock'  => __( 'Out of stock', 'kanzoo-store-manager' ),
			'onbackorder' => __( 'On backorder', 'kanzoo-store-manager' ),
		);

		$choices = array();

		foreach ( self::STOCK_FILTERS as $value ) {
			$choices[] = array(
				'value' => $value,
				'label' => $labels[ $value ],
			);
		}

		return $choices;
	}

	/**
	 * Statuses the editor may offer.
	 *
	 * An administrator may give a role `edit_products` without
	 * `publish_products`, and ProductWriter refuses a publish from such a role.
	 * Offering Published and Private to someone who will only be told no after
	 * pressing Save is a choice the interface already knows is not theirs to
	 * make, so it is not offered.
	 *
	 * @return array<int, array<string, string>>
	 */
	public function editable_statuses(): array {
		$statuses = $this->statuses();

		if ( current_user_can( 'publish_products' ) ) {
			return $statuses;
		}

		$withheld = array( 'publish', 'private' );

		return array_values(
			array_filter(
				$statuses,
				static function ( array $status ) use ( $withheld ): bool {
					return ! in_array( $status['value'], $withheld, true );
				}
			)
		);
	}

	/**
	 * Stock statuses a product can be set to.
	 *
	 * @return array<int, array<string, string>>
	 */
	public function stock_statuses(): array {
		$options = function_exists( 'wc_get_product_stock_status_options' )
			? (array) wc_get_product_stock_status_options()
			: array( 'instock' => __( 'In stock', 'kanzoo-store-manager' ) );

		return self::to_choices( $options );
	}

	/**
	 * Backorder settings a product can be set to.
	 *
	 * @return array<int, array<string, string>>
	 */
	public function backorder_options(): array {
		$options = function_exists( 'wc_get_product_backorder_options' )
			? (array) wc_get_product_backorder_options()
			: array( 'no' => __( 'Do not allow', 'kanzoo-store-manager' ) );

		return self::to_choices( $options );
	}

	/**
	 * Product categories, flattened depth-first so the client can indent them.
	 *
	 * @return array{items: array<int, array<string, mixed>>, truncated: bool}
	 */
	public function categories(): array {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
				'number'     => self::CATEGORY_LIMIT + 1,
			)
		);

		if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
			return array(
				'items'     => array(),
				'truncated' => false,
			);
		}

		$truncated = count( $terms ) > self::CATEGORY_LIMIT;
		$terms     = array_slice( $terms, 0, self::CATEGORY_LIMIT );

		$by_parent = array();

		foreach ( $terms as $term ) {
			$by_parent[ (int) $term->parent ][] = $term;
		}

		$visited = array();
		$items   = $this->flatten_categories( $by_parent, 0, 0, $visited );

		/*
		 * A child whose parent fell outside the fetched slice is never reached
		 * by the walk above. Rather than dropping it, show it at the root: a
		 * category that exists but cannot be selected is worse than one shown
		 * without its ancestry.
		 */
		foreach ( $terms as $term ) {
			if ( ! isset( $visited[ (int) $term->term_id ] ) ) {
				$items[] = array(
					'value' => (string) $term->term_id,
					'label' => $term->name,
					'depth' => 0,
					'count' => (int) $term->count,
				);
			}
		}

		return array(
			'items'     => $items,
			'truncated' => $truncated,
		);
	}

	/**
	 * Walk a category tree into a flat, indented list.
	 *
	 * @param array<int, array<int, \WP_Term>> $by_parent Terms grouped by parent id.
	 * @param int                              $parent_id Parent id to walk.
	 * @param int                              $depth     Current depth.
	 * @param array<int, bool>                 $visited   Term ids already emitted, by reference.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function flatten_categories( array $by_parent, int $parent_id, int $depth, array &$visited ): array {
		if ( empty( $by_parent[ $parent_id ] ) || $depth > 8 ) {
			return array();
		}

		$items = array();

		foreach ( $by_parent[ $parent_id ] as $term ) {
			$id = (int) $term->term_id;

			// A malformed tree can point a term at itself or at a descendant.
			if ( isset( $visited[ $id ] ) ) {
				continue;
			}

			$visited[ $id ] = true;

			$items[] = array(
				'value' => (string) $id,
				'label' => $term->name,
				'depth' => $depth,
				'count' => (int) $term->count,
			);

			$items = array_merge( $items, $this->flatten_categories( $by_parent, $id, $depth + 1, $visited ) );
		}

		return $items;
	}

	/**
	 * Turn a WooCommerce slug to label map into value and label pairs.
	 *
	 * @param array<string, string> $map Slug to label map.
	 *
	 * @return array<int, array<string, string>>
	 */
	private static function to_choices( array $map ): array {
		$choices = array();

		foreach ( $map as $value => $label ) {
			$choices[] = array(
				'value' => (string) $value,
				'label' => (string) $label,
			);
		}

		return $choices;
	}
}
