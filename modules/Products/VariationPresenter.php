<?php
/**
 * Variation payloads.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Products;

use Kanzoo\StoreManager\Media\MediaPresenter;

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
		$low = $variation->get_low_stock_amount();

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
			'manageStock'     => (bool) $variation->get_manage_stock(),
			'stockQuantity'   => null === $variation->get_stock_quantity() ? '' : (string) (int) $variation->get_stock_quantity(),
			'stockStatus'     => (string) $variation->get_stock_status(),
			'backorders'      => (string) $variation->get_backorders(),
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
			 * Stock counted on the parent instead of here: WooCommerce then
			 * ignores this variation's own quantity entirely, so the editor
			 * says so rather than showing a number that does nothing.
			 */
			'stockFromParent' => 'parent' === $variation->get_manage_stock(),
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
			'stockFromParent' => false,
		);
	}

	/**
	 * A token that changes whenever the variation does.
	 *
	 * The same composite as a product's, and for the same reason: a stock
	 * movement through a sale does not touch `post_modified`, so a timestamp
	 * alone would let an editor overwrite stock sold while it was open.
	 *
	 * @param \WC_Product_Variation $variation Variation.
	 */
	public static function version_token( \WC_Product_Variation $variation ): string {
		$modified = $variation->get_date_modified();
		$quantity = $variation->get_stock_quantity();

		return sprintf(
			'%s:%s',
			$modified ? (string) $modified->getTimestamp() : '0',
			null === $quantity ? 'n' : (string) (int) $quantity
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
