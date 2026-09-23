<?php
/**
 * Inventory writes.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Inventory;

use Kanzoo\StoreManager\Modules\Products\ProductPresenter;
use Kanzoo\StoreManager\Modules\Products\ProductTypes;
use Kanzoo\StoreManager\Modules\Products\ProductWriter;
use Kanzoo\StoreManager\Modules\Products\VariationPresenter;
use Kanzoo\StoreManager\Modules\Products\VersionToken;
use Kanzoo\StoreManager\Support\Logger;
use Kanzoo\StoreManager\Support\Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Changes stock, and only stock.
 *
 * The allow-list here is four fields long, which is the point: this screen
 * exists so somebody can walk the shelves with a tablet and correct the
 * numbers, and nothing else on the product should be reachable from a screen
 * used that way. A payload naming a price or a description is discarded before
 * validation, exactly as it is in the product editor.
 *
 * The conflict check is stricter than the editor's, and deliberately so. Every
 * field this writer touches is a stock field, and a sale moves stock: it writes
 * the new quantity and saves the product. So any disagreement in the version
 * token refuses the save, whether in the quantity or in anything else. A stock
 * take that silently undoes three sales made while the tablet was open is worse
 * than one that asks the person to look again.
 */
final class InventoryWriter {

	/**
	 * The only fields this writer will ever set.
	 *
	 * @var array<int, string>
	 */
	public const MANAGED = array( 'manageStock', 'stockQuantity', 'stockStatus', 'lowStockAmount' );

	/**
	 * Change the stock on a product or a variation.
	 *
	 * @param \WC_Product          $product   Product or variation.
	 * @param array<string, mixed> $submitted Submitted body.
	 * @param string               $version   Version token the screen loaded.
	 *
	 * @return \WC_Product|\WP_Error
	 */
	public function update( \WC_Product $product, array $submitted, string $version ) {
		$fields = array();

		foreach ( self::MANAGED as $key ) {
			if ( array_key_exists( $key, $submitted ) ) {
				$fields[ $key ] = $submitted[ $key ];
			}
		}

		if ( array() === $fields ) {
			return $product;
		}

		$conflict = $this->assert_version_matches( $product, $version );

		if ( null !== $conflict ) {
			return $conflict;
		}

		/*
		 * A product whose type's plugin is switched off loads as a simple
		 * product, and saving it stores it as one for good. The product editor
		 * refuses that; a stock save is a product save too. A variation has no
		 * type of its own to lose.
		 */
		if ( ! $product instanceof \WC_Product_Variation ) {
			$unavailable = ( new ProductWriter() )->assert_type_is_intact( $product );

			if ( null !== $unavailable ) {
				return $unavailable;
			}
		}

		$validator = new Validator();

		$this->validate( $validator, $product, $fields );

		if ( ! $validator->has_errors() ) {
			$this->apply( $product, $fields, $validator );
		}

		if ( $validator->has_errors() ) {
			return $validator->to_wp_error(
				'kzsm_invalid_stock',
				__( 'Please check the highlighted fields and try again.', 'kanzoo-store-manager' )
			);
		}

		try {
			$product->save();
		} catch ( \Throwable $exception ) {
			Logger::error(
				'Saving stock failed: ' . $exception->getMessage(),
				array( 'product_id' => $product->get_id() )
			);

			return new \WP_Error(
				'kzsm_stock_not_saved',
				__( 'That stock change could not be saved. Please try again.', 'kanzoo-store-manager' ),
				array( 'status' => 500 )
			);
		}

		/*
		 * A variation's change alters what its parent reports as available, and
		 * the parent caches that. Without this the catalogue keeps showing a
		 * product as sold out after its last variation was restocked.
		 */
		if ( $product instanceof \WC_Product_Variation ) {
			$parent_id = (int) $product->get_parent_id();

			if ( $parent_id > 0 && method_exists( '\WC_Product_Variable', 'sync' ) ) {
				\WC_Product_Variable::sync( $parent_id );
			}

			if ( $parent_id > 0 && function_exists( 'wc_delete_product_transients' ) ) {
				wc_delete_product_transients( $parent_id );
			}
		}

		/*
		 * Read back, as the product editor's writer does: WooCommerce writes the
		 * new modified time to the database, not to the object it saved, and a
		 * version taken from that object would refuse the next save as somebody
		 * else's change.
		 */
		$fresh = wc_get_product( $product->get_id() );

		return $fresh instanceof \WC_Product ? $fresh : $product;
	}

	/**
	 * Check the submitted fields.
	 *
	 * @param Validator            $validator Error collector.
	 * @param \WC_Product          $product   Product or variation being changed.
	 * @param array<string, mixed> $fields    Managed fields.
	 */
	private function validate( Validator $validator, \WC_Product $product, array $fields ): void {
		/*
		 * What the kind of product owns comes first. An external product's
		 * stock cannot be changed at all, a grouped product has none, and a
		 * product with variations works its availability out from them; each
		 * is refused with that reason rather than written and then either
		 * rejected by WooCommerce or quietly recalculated.
		 */
		foreach ( array_keys( $fields ) as $key ) {
			$refusal = ProductTypes::refusal( $product->get_type(), (string) $key );

			if ( '' !== $refusal ) {
				$validator->add_error( (string) $key, $refusal );
			}
		}

		foreach ( ProductTypes::stock_refusals( $product, $fields ) as $key => $refusal ) {
			$validator->add_error( $key, $refusal );
		}

		if ( array_key_exists( 'stockQuantity', $fields ) ) {
			$quantity = trim( (string) $fields['stockQuantity'] );

			// Negative is allowed and meaningful; Validator::STOCK_MIN says why.
			if ( '' !== $quantity && ! Validator::is_stock_quantity( $quantity ) ) {
				$validator->add_error( 'stockQuantity', Validator::stock_quantity_message() );
			}
		}

		if ( array_key_exists( 'lowStockAmount', $fields ) ) {
			$low = trim( (string) $fields['lowStockAmount'] );

			if ( '' !== $low && ! Validator::is_integer_between( $low, 0, Validator::STOCK_MAX ) ) {
				$validator->add_error( 'lowStockAmount', __( 'Please enter a whole number, or leave it blank.', 'kanzoo-store-manager' ) );
			}
		}

		if ( array_key_exists( 'stockStatus', $fields ) ) {
			$allowed = function_exists( 'wc_get_product_stock_status_options' )
				? array_keys( (array) wc_get_product_stock_status_options() )
				: array( 'instock', 'outofstock', 'onbackorder' );

			if ( ! Validator::is_one_of( $fields['stockStatus'], $allowed ) ) {
				$validator->add_error( 'stockStatus', __( 'Please choose one of the listed options.', 'kanzoo-store-manager' ) );
			}
		}
	}

	/**
	 * Apply the submitted fields.
	 *
	 * WooCommerce's setters throw for a value a product type will not take —
	 * an external product refuses any availability but "in stock" — and a
	 * product type added by another plugin can have rules of its own. Such a
	 * refusal is reported against the field that caused it, like any other
	 * problem with what was sent, rather than escaping as a failure of the
	 * site. Nothing is saved when one happens.
	 *
	 * @param \WC_Product          $product   Product or variation.
	 * @param array<string, mixed> $fields    Managed fields.
	 * @param Validator            $validator Error collector.
	 */
	private function apply( \WC_Product $product, array $fields, Validator $validator ): void {
		foreach ( self::MANAGED as $key ) {
			if ( ! array_key_exists( $key, $fields ) ) {
				continue;
			}

			try {
				$this->apply_field( $product, $key, $fields[ $key ] );
			} catch ( \WC_Data_Exception $exception ) {
				$validator->add_error( $key, __( 'That cannot be changed on this item.', 'kanzoo-store-manager' ) );
			}
		}
	}

	/**
	 * Set one field.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @param string      $key     Managed field.
	 * @param mixed       $value   Submitted value.
	 *
	 * @throws \WC_Data_Exception When WooCommerce refuses the value.
	 */
	private function apply_field( \WC_Product $product, string $key, $value ): void {
		switch ( $key ) {
			case 'manageStock':
				$product->set_manage_stock( Validator::to_bool( $value ) );
				break;

			case 'stockQuantity':
				$quantity = trim( (string) $value );

				$product->set_stock_quantity( '' === $quantity ? '' : (int) $quantity );
				break;

			case 'stockStatus':
				/*
				 * Only meaningful when nothing is being counted. With counting
				 * on, WooCommerce works the status out from the quantity during
				 * save and would overwrite whatever was set here.
				 */
				if ( ! $product->get_manage_stock() ) {
					$product->set_stock_status( sanitize_key( (string) $value ) );
				}
				break;

			case 'lowStockAmount':
				$low = trim( (string) $value );

				$product->set_low_stock_amount( '' === $low ? '' : (int) $low );
				break;
		}
	}

	/**
	 * Refuse a save built on a stale copy.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @param string      $version Token the screen loaded.
	 */
	private function assert_version_matches( \WC_Product $product, string $version ): ?\WP_Error {
		if ( '' === $version ) {
			return null;
		}

		$current = $product instanceof \WC_Product_Variation
			? VariationPresenter::version_token( $product )
			: ProductPresenter::version_token( $product );

		// A line drawn before tokens carried their third part still compares.
		if ( VersionToken::SAME === VersionToken::compare( $version, $current ) ) {
			return null;
		}

		return new \WP_Error(
			'kzsm_stock_conflict',
			__( 'The stock for this item changed while this screen was open. Reload to see the current numbers.', 'kanzoo-store-manager' ),
			array( 'status' => 409 )
		);
	}
}
