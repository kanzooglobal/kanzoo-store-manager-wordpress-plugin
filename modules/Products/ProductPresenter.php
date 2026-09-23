<?php
/**
 * Shapes WooCommerce products for the portal.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Products;

use Kanzoo\StoreManager\Media\MediaPresenter;
use Kanzoo\StoreManager\Permissions;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a WC_Product into the exact payload a screen needs, and nothing more.
 *
 * Two shapes are produced: a narrow row for the list, and a fuller record for
 * the editor. Neither is a dump of the product object. The portal never sends
 * the browser a field it does not display, which keeps list responses small on
 * a large store and keeps internal metadata out of the client entirely.
 */
final class ProductPresenter {

	/**
	 * Attachment presenter, for the editor's images.
	 *
	 * @var MediaPresenter
	 */
	private MediaPresenter $media;

	/**
	 * Constructor.
	 *
	 * @param MediaPresenter|null $media Attachment presenter.
	 */
	public function __construct( ?MediaPresenter $media = null ) {
		$this->media = $media ?? new MediaPresenter();
	}

	/**
	 * A row for the products table.
	 *
	 * @param \WC_Product $product Product.
	 *
	 * @return array<string, mixed>
	 */
	public function row( \WC_Product $product ): array {
		$modified = $product->get_date_modified();

		$row = array(
			'id'           => $product->get_id(),
			'name'         => $product->get_name(),
			'sku'          => $product->get_sku(),
			'type'         => $product->get_type(),
			'typeLabel'    => self::type_label( $product->get_type() ),
			'status'       => $product->get_status(),
			'statusLabel'  => self::status_label( $product->get_status() ),
			'image'        => $this->image( $product ),
			'price'        => $this->price( $product ),
			'stock'        => $this->stock( $product ),
			'updatedAt'    => $modified ? $modified->date( 'c' ) : '',
			'permalink'    => $product->get_permalink(),
			'canEdit'      => Permissions::can( 'products.edit', $product->get_id() ),
			'canDelete'    => Permissions::can( 'products.delete', $product->get_id() ),
			'canDuplicate' => self::can_be_duplicated( $product ),

			/*
			 * Carried on the row so that a change made from the list — a bulk
			 * status change, say — can be refused if somebody else edited the
			 * product since the list was drawn. Editing one product from a list
			 * of twenty should be no less careful than opening it.
			 */
			'version'      => self::version_token( $product ),
		);

		/**
		 * Filters a product row in the portal's products table.
		 *
		 * Anything added here is sent to the signed-in store manager, so it
		 * must already be safe for them to see.
		 *
		 * @param array<string, mixed> $row     Row payload.
		 * @param \WC_Product          $product The product.
		 */
		return (array) apply_filters( 'kanzoo_store_manager_product_row', $row, $product );
	}

	/**
	 * The full record the product editor loads.
	 *
	 * Deliberately flat, and using the same field names the editor sends back.
	 * That symmetry is what lets the client compute an exact diff and submit
	 * only the fields the person actually changed, which is the client-side
	 * half of never overwriting data this editor does not manage.
	 *
	 * @param \WC_Product $product Product.
	 *
	 * @return array<string, mixed>
	 */
	public function detail( \WC_Product $product ): array {
		$type     = $product->get_type();
		$modified = $product->get_date_modified();
		$low      = $product->get_low_stock_amount();

		$detail = array(
			'id'               => $product->get_id(),
			'type'             => $type,
			'typeLabel'        => self::type_label( $type ),

			// Editable fields. These names are the write contract.
			'name'             => $product->get_name(),
			'status'           => $product->get_status(),
			'shortDescription' => $product->get_short_description(),
			'description'      => $product->get_description(),
			'regularPrice'     => (string) $product->get_regular_price(),
			'salePrice'        => (string) $product->get_sale_price(),
			'saleFrom'         => self::date_string( $product->get_date_on_sale_from() ),
			'saleTo'           => self::date_string( $product->get_date_on_sale_to() ),
			'sku'              => (string) $product->get_sku(),
			'manageStock'      => (bool) $product->get_manage_stock(),
			'stockQuantity'    => null === $product->get_stock_quantity() ? '' : (string) (int) $product->get_stock_quantity(),
			'stockStatus'      => $product->get_stock_status(),
			'backorders'       => $product->get_backorders(),
			'lowStockAmount'   => '' === (string) $low ? '' : (string) (int) $low,
			'soldIndividually' => (bool) $product->get_sold_individually(),
			'categories'       => array_map( 'intval', (array) $product->get_category_ids() ),
			'tags'             => $this->tag_names( $product ),
			'imageId'          => (int) $product->get_image_id(),
			'galleryIds'       => array_map( 'intval', (array) $product->get_gallery_image_ids() ),

			// Read-only context for the editor.
			'statusLabel'      => self::status_label( $product->get_status() ),
			'isOnSale'         => $product->is_on_sale(),
			'activePrice'      => self::numeric_or_null( $product->get_price() ),
			'image'            => $this->media->item( (int) $product->get_image_id() ),
			'gallery'          => $this->media->items( array_map( 'intval', (array) $product->get_gallery_image_ids() ) ),
			'permalink'        => $product->get_permalink(),
			'version'          => self::version_token( $product ),
			'updatedAt'        => $modified ? $modified->date( 'c' ) : '',
			'supports'         => ProductTypes::supports( $type ),
			'capabilities'     => array(
				'canEdit'      => Permissions::can( 'products.edit', $product->get_id() ),
				'canDelete'    => Permissions::can( 'products.delete', $product->get_id() ),
				'canDuplicate' => self::can_be_duplicated( $product ),
			),

			/*
			 * How many variations a product with variations has, so the editor
			 * can say "none yet" before somebody publishes a product nobody can
			 * buy. The ids come from WooCommerce's own cached list of children.
			 */
			'variationCount'   => $product instanceof \WC_Product_Variable ? count( (array) $product->get_children() ) : 0,
			'notice'           => $this->type_notice( $type ),
			'priceOutOfDate'   => $this->price_is_stale( $product ),
		);

		/**
		 * Filters the product record loaded by the portal's product editor.
		 *
		 * @param array<string, mixed> $detail  Editor payload.
		 * @param \WC_Product          $product The product.
		 */
		return (array) apply_filters( 'kanzoo_store_manager_product_detail', $detail, $product );
	}

	/**
	 * The blank record the editor starts a new product from.
	 *
	 * Built here rather than in the client so both ends agree on the defaults,
	 * including the ones that come from the store settings.
	 *
	 * @return array<string, mixed>
	 */
	public function blank(): array {
		$blank = array(
			'id'               => 0,
			'type'             => 'simple',
			'typeLabel'        => self::type_label( 'simple' ),
			'name'             => '',
			'status'           => 'draft',
			'shortDescription' => '',
			'description'      => '',
			'regularPrice'     => '',
			'salePrice'        => '',
			'saleFrom'         => '',
			'saleTo'           => '',
			'sku'              => '',
			'manageStock'      => false,
			'stockQuantity'    => '',
			'stockStatus'      => 'instock',
			'backorders'       => 'no',
			'lowStockAmount'   => '',
			'soldIndividually' => false,
			'categories'       => array(),
			'tags'             => array(),
			'imageId'          => 0,
			'galleryIds'       => array(),
			'statusLabel'      => self::status_label( 'draft' ),
			'isOnSale'         => false,
			'activePrice'      => null,
			'image'            => null,
			'gallery'          => array(),
			'permalink'        => '',
			'version'          => '',
			'updatedAt'        => '',
			'supports'         => ProductTypes::supports( 'simple' ),
			'capabilities'     => array(
				'canEdit'      => Permissions::can( 'products.create' ),
				'canDelete'    => false,
				'canDuplicate' => false,
			),
			'variationCount'   => 0,
			'notice'           => '',
			'priceOutOfDate'   => false,
		);

		/**
		 * Filters the blank record used when adding a product.
		 *
		 * @param array<string, mixed> $blank Blank product payload.
		 */
		return (array) apply_filters( 'kanzoo_store_manager_product_blank', $blank );
	}

	/**
	 * Whether the price customers pay disagrees with the sale schedule.
	 *
	 * WooCommerce moves a product on and off sale with a daily cron event
	 * rather than by re-evaluating the schedule on every request. On a site
	 * where cron does not run — a quiet store, or a host with WP-Cron disabled
	 * and nothing replacing it — a finished sale keeps charging the sale price
	 * even though the product is no longer on sale. Saving the product
	 * recalculates it, so the portal says so plainly instead of letting the
	 * store owner discover it in their takings.
	 *
	 * @param \WC_Product $product Product.
	 */
	private function price_is_stale( \WC_Product $product ): bool {
		if ( ! ProductTypes::supports( $product->get_type() )['pricing'] ) {
			return false;
		}

		$active   = $product->get_price();
		$expected = $product->is_on_sale() ? $product->get_sale_price() : $product->get_regular_price();

		if ( ! is_numeric( $active ) || ! is_numeric( $expected ) ) {
			return false;
		}

		return abs( (float) $active - (float) $expected ) > 0.0001;
	}

	/**
	 * Whether the portal can copy this product.
	 *
	 * Only a simple product. A copy made here carries what this editor manages
	 * and nothing else, which for a simple product is the product. For one with
	 * variations it would be a shell with none of them, and for anything else a
	 * product missing whatever made it that kind of product — so the offer is
	 * not made, rather than made and quietly broken.
	 *
	 * @param \WC_Product $product Product.
	 */
	public static function can_be_duplicated( \WC_Product $product ): bool {
		return 'simple' === $product->get_type() && Permissions::can( 'products.create' );
	}

	/**
	 * Which explanatory notice, if any, the editor should show for a type.
	 *
	 * The portal edits simple products fully. Anything else keeps its name,
	 * descriptions, organization and status editable while the parts another
	 * system owns stay untouched, and the client is told why in plain words.
	 *
	 * @param string $type Product type.
	 */
	private function type_notice( string $type ): string {
		if ( 'simple' === $type ) {
			return '';
		}

		return 'variable' === $type ? 'hasOptions' : 'otherType';
	}

	/**
	 * Price data, covering both a single price and a variable range.
	 *
	 * @param \WC_Product $product Product.
	 *
	 * @return array<string, mixed>
	 */
	private function price( \WC_Product $product ): array {
		$min = $product->get_price();
		$max = $min;

		if ( $product instanceof \WC_Product_Variable ) {
			/*
			 * The second argument is `for_display`, which runs the price
			 * through the store's tax display setting. get_price() above does
			 * not, so passing true here would put tax-inclusive prices for
			 * variable products in the same column as tax-exclusive ones for
			 * everything else.
			 */
			$min = $product->get_variation_price( 'min', false );
			$max = $product->get_variation_price( 'max', false );
		}

		return array(
			'min'      => self::numeric_or_null( $min ),
			'max'      => self::numeric_or_null( $max ),
			'regular'  => self::numeric_or_null( $product->get_regular_price() ),
			'sale'     => self::numeric_or_null( $product->get_sale_price() ),
			'isOnSale' => $product->is_on_sale(),
		);
	}

	/**
	 * Stock data for a row or record.
	 *
	 * @param \WC_Product $product Product.
	 *
	 * @return array<string, mixed>
	 */
	private function stock( \WC_Product $product ): array {
		$quantity = $product->get_stock_quantity();
		$status   = $product->get_stock_status();

		return array(
			'managed'     => (bool) $product->get_manage_stock(),
			'quantity'    => null === $quantity ? null : (int) $quantity,
			'status'      => $status,
			'statusLabel' => self::stock_status_label( $status ),
			'isLow'       => self::is_low_stock( $product ),
		);
	}

	/**
	 * Whether a product is at or below its low-stock threshold.
	 *
	 * Delegates the threshold to `wc_get_low_stock_amount()` rather than
	 * re-deriving it, so the portal agrees with the low-stock emails
	 * WooCommerce sends. That function also resolves a variation's threshold
	 * from its parent, which a hand-rolled version would miss.
	 *
	 * The floor is the store's own "no longer in stock" amount rather than
	 * zero: on a store where that is set to two, a quantity of two is out of
	 * stock to WooCommerce and must not be reported here as merely low.
	 *
	 * @param \WC_Product $product Product.
	 */
	public static function is_low_stock( \WC_Product $product ): bool {
		if ( ! $product->get_manage_stock() || 'instock' !== $product->get_stock_status() ) {
			return false;
		}

		$quantity = $product->get_stock_quantity();

		if ( null === $quantity ) {
			return false;
		}

		$floor = max( 0, (int) get_option( 'woocommerce_notify_no_stock_amount', 0 ) );

		if ( (int) $quantity <= $floor ) {
			return false;
		}

		$threshold = function_exists( 'wc_get_low_stock_amount' )
			? (int) wc_get_low_stock_amount( $product )
			: max( 0, (int) get_option( 'woocommerce_notify_low_stock_amount', 2 ) );

		return (int) $quantity <= $threshold;
	}

	/**
	 * The product's featured image as a table row needs it, or null.
	 *
	 * Deliberately smaller than MediaPresenter::item(): a row needs a thumbnail
	 * and alternative text, and a page of twenty rows should not carry twenty
	 * copies of every registered image size. The editor, which shows one
	 * product, uses the fuller payload.
	 *
	 * @param \WC_Product $product Product.
	 *
	 * @return array<string, string>|null
	 */
	private function image( \WC_Product $product ): ?array {
		$image_id = (int) $product->get_image_id();

		if ( $image_id <= 0 ) {
			return null;
		}

		$src = wp_get_attachment_image_src( $image_id, 'thumbnail' );

		if ( ! is_array( $src ) || empty( $src[0] ) ) {
			return null;
		}

		return array(
			'url' => (string) $src[0],
			'alt' => (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true ),
		);
	}

	/**
	 * The product's tag names.
	 *
	 * Tags travel as names rather than ids because the editor lets someone
	 * type a new tag, and a name is the only thing they can supply for one
	 * that does not exist yet.
	 *
	 * @param \WC_Product $product Product.
	 *
	 * @return array<int, string>
	 */
	public function tag_names( \WC_Product $product ): array {
		$ids = array_map( 'intval', (array) $product->get_tag_ids() );

		if ( array() === $ids ) {
			return array();
		}

		$terms = get_terms(
			array(
				'taxonomy'   => 'product_tag',
				'include'    => $ids,
				'hide_empty' => false,
			)
		);

		if ( is_wp_error( $terms ) ) {
			return array();
		}

		$names = array();

		foreach ( $terms as $term ) {
			$names[] = $term->name;
		}

		sort( $names );

		return $names;
	}

	/**
	 * The token used to detect that a product moved under the editor's feet.
	 *
	 * VersionToken explains its three parts. The content part covers every
	 * value the product writer manages except the two a sale changes — the
	 * quantity, carried on its own, and the availability WooCommerce works out
	 * from it — read as stored, so a filter that changes how a price is shown
	 * cannot make a product look edited.
	 *
	 * @param \WC_Product $product Product.
	 */
	public static function version_token( \WC_Product $product ): string {
		$ids = static function ( $value, bool $sorted ): array {
			$ids = array_map( 'intval', (array) $value );

			if ( $sorted ) {
				sort( $ids );
			}

			return $ids;
		};

		return VersionToken::build(
			$product->get_date_modified(),
			$product->get_stock_quantity(),
			array(
				'type'             => $product->get_type(),
				'name'             => (string) $product->get_name( 'edit' ),
				'status'           => (string) $product->get_status( 'edit' ),
				'shortDescription' => (string) $product->get_short_description( 'edit' ),
				'description'      => (string) $product->get_description( 'edit' ),
				'regularPrice'     => (string) $product->get_regular_price( 'edit' ),
				'salePrice'        => (string) $product->get_sale_price( 'edit' ),
				'saleFrom'         => self::timestamp( $product->get_date_on_sale_from( 'edit' ) ),
				'saleTo'           => self::timestamp( $product->get_date_on_sale_to( 'edit' ) ),
				'sku'              => (string) $product->get_sku( 'edit' ),
				'manageStock'      => (bool) $product->get_manage_stock( 'edit' ),
				'backorders'       => (string) $product->get_backorders( 'edit' ),
				'lowStockAmount'   => (string) $product->get_low_stock_amount( 'edit' ),
				'soldIndividually' => (bool) $product->get_sold_individually( 'edit' ),
				'categories'       => $ids( $product->get_category_ids( 'edit' ), true ),
				'tags'             => $ids( $product->get_tag_ids( 'edit' ), true ),
				'imageId'          => (int) $product->get_image_id( 'edit' ),

				// The gallery's order is what customers see, so it counts.
				'galleryIds'       => $ids( $product->get_gallery_image_ids( 'edit' ), false ),
			)
		);
	}

	/**
	 * A WooCommerce date as seconds, or an empty string.
	 *
	 * @param mixed $date Date object or null.
	 *
	 * @return int|string
	 */
	public static function timestamp( $date ) {
		return $date instanceof \WC_DateTime ? $date->getTimestamp() : '';
	}

	/**
	 * Registered product types, resolved once per request.
	 *
	 * @var array<string, string>|null
	 */
	private static ?array $type_labels = null;

	/**
	 * A readable label for a product type.
	 *
	 * Read from WooCommerce rather than hard-coded, so a product type another
	 * plugin registered shows its own name instead of a raw slug. Memoised
	 * because a list of a hundred rows would otherwise run the filter behind
	 * `wc_get_product_types()` a hundred times for an answer that cannot change
	 * within one request.
	 *
	 * @param string $type Product type slug.
	 */
	public static function type_label( string $type ): string {
		if ( null === self::$type_labels ) {
			self::$type_labels = function_exists( 'wc_get_product_types' )
				? array_map( 'strval', (array) wc_get_product_types() )
				: array();
		}

		return self::$type_labels[ $type ] ?? ucfirst( str_replace( '-', ' ', $type ) );
	}

	/**
	 * A readable label for a post status.
	 *
	 * @param string $status Status slug.
	 */
	public static function status_label( string $status ): string {
		$object = get_post_status_object( $status );

		if ( is_object( $object ) && ! empty( $object->label ) ) {
			return (string) $object->label;
		}

		return ucfirst( str_replace( '-', ' ', $status ) );
	}

	/**
	 * Stock status labels, resolved once per request.
	 *
	 * @var array<string, string>|null
	 */
	private static ?array $stock_labels = null;

	/**
	 * A readable label for a stock status.
	 *
	 * @param string $status Stock status slug.
	 */
	public static function stock_status_label( string $status ): string {
		if ( null === self::$stock_labels ) {
			self::$stock_labels = function_exists( 'wc_get_product_stock_status_options' )
				? array_map( 'strval', (array) wc_get_product_stock_status_options() )
				: array();
		}

		return self::$stock_labels[ $status ] ?? ucfirst( str_replace( '-', ' ', $status ) );
	}

	/**
	 * Format a WooCommerce date for the client, or return an empty string.
	 *
	 * Sale schedule dates are whole days in the store's timezone, so they are
	 * sent as `Y-m-d` rather than as an instant: sending an instant would shift
	 * the date for anyone whose browser is in a different timezone.
	 *
	 * @param \WC_DateTime|null $date Date, if set.
	 */
	private static function date_string( $date ): string {
		return $date instanceof \WC_DateTime ? $date->date( 'Y-m-d' ) : '';
	}

	/**
	 * Cast a WooCommerce price string to a float, or null when it is unset.
	 *
	 * WooCommerce stores prices as strings and an unset price as an empty
	 * string, which would otherwise reach the client as the number zero and
	 * read as "free".
	 *
	 * @param mixed $value Raw price.
	 */
	private static function numeric_or_null( $value ): ?float {
		if ( null === $value || '' === $value || ! is_numeric( $value ) ) {
			return null;
		}

		return (float) $value;
	}
}
