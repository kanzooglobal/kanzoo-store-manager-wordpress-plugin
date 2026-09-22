<?php
/**
 * Inventory payloads.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Inventory;

use Kanzoo\StoreManager\Modules\Products\ProductPresenter;
use Kanzoo\StoreManager\Modules\Products\VariationPresenter;
use Kanzoo\StoreManager\Permissions;

defined( 'ABSPATH' ) || exit;

/**
 * Presents a stock row: a product, and the variations that hold its stock.
 *
 * A variable product has no stock of its own — its availability is worked out
 * from its variations — so a stock screen that showed only products would show
 * nothing useful for exactly the products whose stock is hardest to keep track
 * of. Each row therefore carries its variations with it, and the row for the
 * parent says plainly that the numbers belong to the children.
 */
final class InventoryPresenter {

	/**
	 * One product, with its variations when it has any.
	 *
	 * @param \WC_Product $product Product.
	 *
	 * @return array<string, mixed>
	 */
	public function row( \WC_Product $product ): array {
		$variations = $this->variations( $product );

		return array(
			'id'         => $product->get_id(),
			'name'       => $product->get_name(),
			'sku'        => (string) $product->get_sku(),
			'type'       => $product->get_type(),
			'typeLabel'  => ProductPresenter::type_label( $product->get_type() ),
			'status'     => $product->get_status(),
			'image'      => $this->thumbnail( (int) $product->get_image_id() ),

			/*
			 * A variable product's own stock controls are hidden rather than
			 * disabled: WooCommerce derives its availability from the
			 * variations on every save, so a number set here does nothing and
			 * showing the control would promise otherwise.
			 */
			'holdsStock' => array() === $variations,
			'stock'      => $this->stock( $product ),
			'version'    => ProductPresenter::version_token( $product ),
			'canEdit'    => Permissions::can( 'products.edit', $product->get_id() ),
			'variations' => $variations,
		);
	}

	/**
	 * The stock rows for a product's variations.
	 *
	 * @param \WC_Product $product Product.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function variations( \WC_Product $product ): array {
		if ( ! $product->is_type( 'variable' ) || ! method_exists( $product, 'get_children' ) ) {
			return array();
		}

		$rows = array();

		foreach ( (array) $product->get_children() as $child_id ) {
			$variation = wc_get_product( (int) $child_id );

			if ( ! $variation instanceof \WC_Product_Variation ) {
				continue;
			}

			$rows[] = array(
				'id'         => $variation->get_id(),
				'parentId'   => (int) $variation->get_parent_id(),
				'name'       => (string) $variation->get_attribute_summary(),
				'sku'        => (string) $variation->get_sku(),
				'enabled'    => 'publish' === $variation->get_status(),

				/*
				 * A variation whose stock is counted on the parent has no
				 * number of its own, and WooCommerce ignores one set here.
				 */
				'holdsStock' => 'parent' !== $variation->get_manage_stock(),
				'stock'      => $this->stock( $variation ),
				'version'    => VariationPresenter::version_token( $variation ),

				// Permission on a variation follows its parent, never itself.
				'canEdit'    => Permissions::can( 'products.edit', (int) $variation->get_parent_id() ),
			);
		}

		return $rows;
	}

	/**
	 * The stock figures for a product or variation.
	 *
	 * @param \WC_Product $product Product or variation.
	 *
	 * @return array<string, mixed>
	 */
	private function stock( \WC_Product $product ): array {
		$quantity = $product->get_stock_quantity();
		$status   = (string) $product->get_stock_status();
		$low      = $product->get_low_stock_amount();

		return array(
			'managed'        => true === $product->get_manage_stock(),
			'quantity'       => null === $quantity ? '' : (string) (int) $quantity,
			'status'         => $status,
			'statusLabel'    => ProductPresenter::stock_status_label( $status ),
			'backorders'     => (string) $product->get_backorders(),
			'lowStockAmount' => '' === (string) $low ? '' : (string) (int) $low,
			'isLow'          => ProductPresenter::is_low_stock( $product ),
		);
	}

	/**
	 * A small thumbnail, or null.
	 *
	 * @param int $image_id Attachment id.
	 *
	 * @return array<string, string>|null
	 */
	private function thumbnail( int $image_id ): ?array {
		if ( $image_id <= 0 ) {
			return null;
		}

		$src = wp_get_attachment_image_src( $image_id, 'thumbnail' );

		if ( ! $src ) {
			return null;
		}

		return array(
			'url' => (string) $src[0],
			'alt' => (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true ),
		);
	}
}
