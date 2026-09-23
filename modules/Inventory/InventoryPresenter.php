<?php
/**
 * Inventory payloads.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Inventory;

use Kanzoo\StoreManager\Modules\Products\ProductPresenter;
use Kanzoo\StoreManager\Modules\Products\ProductTypes;
use Kanzoo\StoreManager\Modules\Products\VariationPresenter;
use Kanzoo\StoreManager\Permissions;

defined( 'ABSPATH' ) || exit;

/**
 * Presents a stock row: a product, and the variations that hold its stock.
 *
 * A variable product usually keeps its stock on its variations — its
 * availability is worked out from theirs — so a stock screen that showed only
 * products would show nothing useful for exactly the products whose stock is
 * hardest to keep track of. Each row therefore carries its variations with it.
 *
 * Where the number lives is WooCommerce's decision, and each line shows it
 * there and nowhere else. A product with variations can count stock itself,
 * and then its variations draw on that one number unless they count their
 * own; its line shows the number, and theirs say where it is kept. Kinds of
 * product that keep no stock of their own say why instead of offering a
 * control WooCommerce would refuse or recalculate.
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
		$type       = $product->get_type();
		$supports   = ProductTypes::supports( $type );
		$counts     = true === $product->get_manage_stock();

		/*
		 * A product holds stock here when it counts its own, or when it is a
		 * kind whose availability is set by hand. A product with variations
		 * that does not count stock itself has an availability WooCommerce
		 * works out from its variations on every save — outofstock when it
		 * has none — so a control for it would be overwritten.
		 */
		$holds = $counts ? $supports['stock'] : $supports['stockStatus'];

		return array(
			'id'         => $product->get_id(),
			'name'       => $product->get_name(),
			'sku'        => (string) $product->get_sku(),
			'type'       => $product->get_type(),
			'typeLabel'  => ProductPresenter::type_label( $product->get_type() ),
			'status'     => $product->get_status(),
			'image'      => $this->thumbnail( (int) $product->get_image_id() ),

			'holdsStock' => $holds,

			// Why a line holds no stock, so the screen can say where it is.
			'stockNote'  => $holds ? '' : $this->stock_note( $type, $variations ),
			'stock'      => $this->stock( $product ),
			'version'    => ProductPresenter::version_token( $product ),
			'canEdit'    => Permissions::can( 'products.edit', $product->get_id() ),
			'variations' => $variations,
		);
	}

	/**
	 * Which explanation a line without stock controls carries.
	 *
	 * @param string                           $type       Product type.
	 * @param array<int, array<string, mixed>> $variations The product's variation rows.
	 */
	private function stock_note( string $type, array $variations ): string {
		switch ( ProductTypes::base_type( $type ) ) {
			case 'variable':
				return array() === $variations ? 'noVariations' : 'variations';

			case 'external':
				return 'external';

			case 'grouped':
				return 'grouped';

			default:
				return 'none';
		}
	}

	/**
	 * The stock rows for a product's variations.
	 *
	 * @param \WC_Product $product Product.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function variations( \WC_Product $product ): array {
		// Any product with variations, including a type another plugin builds
		// on one: its variations' stock is stock like any other.
		if ( ! $product instanceof \WC_Product_Variable ) {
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
