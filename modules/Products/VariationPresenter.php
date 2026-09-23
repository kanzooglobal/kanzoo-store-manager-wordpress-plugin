<?php
/**
 * Variation payloads.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Products;

use Kanzoo\StoreManager\Media\MediaPresenter;
use Kanzoo\StoreManager\Support\Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Presents one variation of a variable product.
 *
 * A variation is an odd object: it is a post, it carries most of a product's
 * fields, and yet almost everything about it is inherited from its parent until
 * it is given a value of its own. The portal shows what is actually set on the
 * variation and says plainly where a blank falls back to the parent, rather
 * than copying the parent's value into the control and letting a save turn an
 * inherited value into an explicit one.
 *
 * As with products, the names a save writes are the names a read returns, so
 * the editor can diff exactly what changed.
 */
final class VariationPresenter {

	/**
	 * Attachment presenter.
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
	 * A variation, as the variations screen shows it.
	 *
	 * @param \WC_Product_Variation $variation Variation.
	 *
	 * @return array<string, mixed>
	 */
	public function detail( \WC_Product_Variation $variation ): array {
		/*
		 * The stock fields are read in edit context: the variation's own
		 * values. In view context WooCommerce answers with the product's
		 * quantity and backorder setting while the variation draws on the
		 * product's stock, and reports counting as 'parent', which reads as
		 * true — so the editor used to show the product's numbers with
		 * "count stock" switched on, and a save wrote them back onto the
		 * variation where WooCommerce never looks.
		 */
		$quantity = $variation->get_stock_quantity( 'edit' );
		$low      = $variation->get_low_stock_amount( 'edit' );

		$detail = array(
			'id'              => $variation->get_id(),
			'parentId'        => (int) $variation->get_parent_id(),

			// Writable fields, named exactly as a save names them.
			'enabled'         => 'publish' === $variation->get_status(),
			'sku'             => (string) $variation->get_sku(),
			'regularPrice'    => (string) $variation->get_regular_price(),
			'salePrice'       => (string) $variation->get_sale_price(),
			'saleFrom'        => self::date_only( $variation->get_date_on_sale_from() ),
			'saleTo'          => self::date_only( $variation->get_date_on_sale_to() ),
			'manageStock'     => true === $variation->get_manage_stock( 'edit' ),
			'stockQuantity'   => null === $quantity || '' === $quantity ? '' : (string) (int) $quantity,
			'stockStatus'     => (string) $variation->get_stock_status(),
			'backorders'      => (string) $variation->get_backorders( 'edit' ),
			'lowStockAmount'  => '' === (string) $low ? '' : (string) (int) $low,
			'description'     => (string) $variation->get_description(),
			'imageId'         => (int) $variation->get_image_id(),
			'attributes'      => $this->attributes( $variation ),

			// Read-only context.
			'name'            => $variation->get_name(),
			'summary'         => (string) $variation->get_attribute_summary(),
			'image'           => $this->media->item( (int) $variation->get_image_id() ),
			'isOnSale'        => $variation->is_on_sale(),
			'activePrice'     => self::numeric_or_null( $variation->get_price() ),
			'version'         => self::version_token( $variation ),

			/*
			 * The product counts stock itself, so this variation draws on the
			 * product's number whenever it does not count its own. The editor
			 * then shows only where the stock is kept, and keeps the switch
			 * that gives the variation a count of its own.
			 */
			'stockFromParent' => self::product_counts_stock( $variation ),
		);

		/**
		 * Filters a variation record served to the portal.
		 *
		 * @param array<string, mixed>  $detail    Variation payload.
		 * @param \WC_Product_Variation $variation The variation.
		 */
		return (array) apply_filters( 'kanzoo_store_manager_variation_detail', $detail, $variation );
	}

	/**
	 * The attribute values this variation is defined by.
	 *
	 * An empty value means "any", which is how WooCommerce says a variation
	 * covers every value of that attribute rather than one of them.
	 *
	 * @param \WC_Product_Variation $variation Variation.
	 *
	 * @return array<string, string>
	 */
	private function attributes( \WC_Product_Variation $variation ): array {
		$attributes = array();

		foreach ( (array) $variation->get_attributes() as $key => $value ) {
			$attributes[ (string) $key ] = (string) $value;
		}

		return $attributes;
	}

	/**
	 * The blank record the editor starts a new variation from.
	 *
	 * @param int $parent_id Parent product id.
	 *
	 * @return array<string, mixed>
	 */
	public function blank( int $parent_id ): array {
		return array(
			'id'              => 0,
			'parentId'        => $parent_id,
			'enabled'         => true,
			'sku'             => '',
			'regularPrice'    => '',
			'salePrice'       => '',
			'saleFrom'        => '',
			'saleTo'          => '',
			'manageStock'     => false,
			'stockQuantity'   => '',
			'stockStatus'     => 'instock',
			'backorders'      => 'no',
			'lowStockAmount'  => '',
			'description'     => '',
			'imageId'         => 0,
			'attributes'      => array(),
			'name'            => '',
			'summary'         => '',
			'image'           => null,
			'isOnSale'        => false,
			'activePrice'     => null,
			'version'         => '',
			'stockFromParent' => self::product_counts_stock( $parent_id ),
		);
	}

	/**
	 * Whether a variation's product counts stock itself.
	 *
	 * When it does, WooCommerce takes the quantity, backorder setting and
	 * availability of every variation that does not count its own from the
	 * product, and ignores whatever the variation holds.
	 *
	 * Read from the product's settings WooCommerce loaded with the variation
	 * where it can, rather than by loading the product again for every
	 * variation on the screen.
	 *
	 * @param \WC_Product_Variation|int $variation A variation, or the id of the product a new one would belong to.
	 */
	public static function product_counts_stock( $variation ): bool {
		if ( $variation instanceof \WC_Product_Variation ) {
			// 'parent' is WooCommerce's own answer while the variation counts nothing.
			if ( 'parent' === $variation->get_manage_stock() ) {
				return true;
			}

			// Filled in when the variation is read, so a new one has none yet.
			$parent_data = $variation->get_id() > 0 && method_exists( $variation, 'get_parent_data' )
				? (array) $variation->get_parent_data()
				: array();

			if ( array_key_exists( 'manage_stock', $parent_data ) ) {
				return Validator::to_bool( $parent_data['manage_stock'] );
			}

			$variation = (int) $variation->get_parent_id();
		}

		$product = $variation > 0 ? wc_get_product( $variation ) : null;

		return $product instanceof \WC_Product && true === $product->get_manage_stock();
	}

	/**
	 * A token that changes whenever the variation does.
	 *
	 * The same three parts as a product's, for the same reasons; VersionToken
	 * explains them. The quantity is read in view context, so a variation
	 * drawing on its product's stock carries the product's number: that is
	 * the number a sale moves. The content part covers every value the
	 * variation writer manages except that quantity and the availability
	 * WooCommerce works out from it.
	 *
	 * @param \WC_Product_Variation $variation Variation.
	 */
	public static function version_token( \WC_Product_Variation $variation ): string {
		$attributes = array_map( 'strval', (array) $variation->get_attributes( 'edit' ) );

		ksort( $attributes );

		return VersionToken::build(
			$variation->get_date_modified(),
			$variation->get_stock_quantity(),
			array(
				'status'         => (string) $variation->get_status( 'edit' ),
				'sku'            => (string) $variation->get_sku( 'edit' ),
				'regularPrice'   => (string) $variation->get_regular_price( 'edit' ),
				'salePrice'      => (string) $variation->get_sale_price( 'edit' ),
				'saleFrom'       => ProductPresenter::timestamp( $variation->get_date_on_sale_from( 'edit' ) ),
				'saleTo'         => ProductPresenter::timestamp( $variation->get_date_on_sale_to( 'edit' ) ),
				'manageStock'    => true === $variation->get_manage_stock( 'edit' ),
				'backorders'     => (string) $variation->get_backorders( 'edit' ),
				'lowStockAmount' => (string) $variation->get_low_stock_amount( 'edit' ),
				'description'    => (string) $variation->get_description( 'edit' ),
				'imageId'        => (int) $variation->get_image_id( 'edit' ),
				'attributes'     => $attributes,
			)
		);
	}

	/**
	 * A WooCommerce date as a plain date, or an empty string.
	 *
	 * @param mixed $date Date object or null.
	 */
	private static function date_only( $date ): string {
		return $date instanceof \WC_DateTime ? $date->date( 'Y-m-d' ) : '';
	}

	/**
	 * A price as a number, or null when there is none.
	 *
	 * @param mixed $value Raw price.
	 *
	 * @return float|null
	 */
	private static function numeric_or_null( $value ): ?float {
		return is_numeric( $value ) ? (float) $value : null;
	}
}
