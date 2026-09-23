<?php
/**
 * What each kind of product owns.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Products;

use Kanzoo\StoreManager\Support\Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Which parts of a product each WooCommerce product type actually has.
 *
 * One list, read by the editor to decide what to draw and by the writer to
 * decide what to accept. They used to disagree: the editor hid the price of a
 * product with variations, and the writer would still store one if a request
 * sent it — from a spreadsheet import, say — leaving a price on the parent
 * that WooCommerce ignores and every report after it misreads. An external
 * product was offered stock controls that WooCommerce refuses outright, and
 * the refusal reached the person as "something went wrong".
 *
 * WooCommerce's own rules, confirmed against its product classes:
 * - a variable product's price and availability come from its variations;
 * - a grouped product's price comes from the products in it, and it holds no
 *   stock or reference code of its own;
 * - an external product is sold elsewhere, so its stock settings are fixed and
 *   any attempt to change them is an error.
 */
final class ProductTypes {

	/**
	 * The types a product can be created as from the portal.
	 *
	 * Deliberately two. Grouped and external products and the types other
	 * plugins register each come with parts of their own — child products, an
	 * outbound link, a subscription schedule — that this editor does not draw,
	 * and a product created without them is one nobody can finish.
	 *
	 * @var array<int, string>
	 */
	public const CREATABLE = array( 'simple', 'variable' );

	/**
	 * Types whose price does not live on the product itself.
	 *
	 * @var array<int, string>
	 */
	private const NO_PRICE = array( 'variable', 'grouped' );

	/**
	 * Types with no reference code or stock settings of their own at all.
	 *
	 * @var array<int, string>
	 */
	private const NO_INVENTORY = array( 'grouped' );

	/**
	 * Types whose stock cannot be counted or changed.
	 *
	 * @var array<int, string>
	 */
	private const NO_STOCK = array( 'grouped', 'external' );

	/**
	 * Types whose availability WooCommerce works out for itself.
	 *
	 * @var array<int, string>
	 */
	private const DERIVED_AVAILABILITY = array( 'variable', 'grouped', 'external' );

	/**
	 * The editor's fields, by the part of a product they belong to.
	 *
	 * Public because the editor reads it too, from the options payload, to
	 * decide which fields a new product of a given kind should send. A second
	 * copy of this list in the browser is how the two would drift apart.
	 *
	 * @var array<string, array<int, string>>
	 */
	public const PARTS = array(
		'pricing'     => array( 'regularPrice', 'salePrice', 'saleFrom', 'saleTo' ),
		'stock'       => array( 'manageStock', 'stockQuantity', 'backorders', 'lowStockAmount' ),
		'stockStatus' => array( 'stockStatus' ),
		'inventory'   => array( 'sku', 'soldIndividually' ),
	);

	/**
	 * The WooCommerce type another plugin's type is built on.
	 *
	 * Other plugins add types that extend WooCommerce's own: a variable
	 * subscription is a product with variations and a schedule. Its price still
	 * lives on its variations, so the rules for a product with variations have
	 * to hold for it too. Otherwise the editor offers, and the writer stores, a
	 * price that WooCommerce never reads. So a type is answered for as the
	 * WooCommerce type its class extends, and a type that extends none of them
	 * is answered for as itself.
	 *
	 * @param string $type Product type.
	 */
	public static function base_type( string $type ): string {
		$bases = array(
			'variable' => 'WC_Product_Variable',
			'grouped'  => 'WC_Product_Grouped',
			'external' => 'WC_Product_External',
		);

		if ( '' === $type || 'simple' === $type || isset( $bases[ $type ] ) || ! class_exists( 'WC_Product_Factory' ) ) {
			return $type;
		}

		$class = \WC_Product_Factory::get_classname_from_product_type( $type );

		if ( ! is_string( $class ) || ! class_exists( $class ) ) {
			return $type;
		}

		foreach ( $bases as $base => $parent ) {
			if ( is_a( $class, $parent, true ) ) {
				return $base;
			}
		}

		return $type;
	}

	/**
	 * Which parts a type has.
	 *
	 * @param string $type Product type.
	 *
	 * @return array{pricing: bool, inventory: bool, stock: bool, stockStatus: bool}
	 */
	public static function supports( string $type ): array {
		$type      = self::base_type( $type );
		$inventory = ! in_array( $type, self::NO_INVENTORY, true );
		$stock     = $inventory && ! in_array( $type, self::NO_STOCK, true );

		return array(
			'pricing'     => ! in_array( $type, self::NO_PRICE, true ),
			'inventory'   => $inventory,
			'stock'       => $stock,
			'stockStatus' => $stock && ! in_array( $type, self::DERIVED_AVAILABILITY, true ),
		);
	}

	/**
	 * Why a field cannot be written on a product of this type, or ''.
	 *
	 * @param string $type  Product type.
	 * @param string $field Editor field name.
	 */
	public static function refusal( string $type, string $field ): string {
		$type     = self::base_type( $type );
		$supports = self::supports( $type );

		foreach ( self::PARTS as $part => $fields ) {
			if ( ! in_array( $field, $fields, true ) || $supports[ $part ] ) {
				continue;
			}

			if ( 'pricing' === $part ) {
				return 'variable' === $type
					? __( 'This product\'s price is set on each of its variations.', 'kanzoo-store-manager' )
					: __( 'This product\'s price comes from the products grouped in it.', 'kanzoo-store-manager' );
			}

			if ( 'stockStatus' === $part && $supports['stock'] ) {
				return __( 'This product\'s availability is worked out from its variations.', 'kanzoo-store-manager' );
			}

			return 'external' === $type
				? __( 'This product is sold on another website, so it has no stock here.', 'kanzoo-store-manager' )
				: __( 'This kind of product does not keep stock or a reference code of its own.', 'kanzoo-store-manager' );
		}

		return '';
	}

	/**
	 * Why each submitted stock field cannot be written on this item as it
	 * stands, keyed by field.
	 *
	 * A type decides which parts a product has; whether the item counts stock
	 * right now decides whether a number sent to it means anything. WooCommerce
	 * clears the quantity, backorder setting and threshold of an item that is
	 * not counting, on save, and a request that set them would be reported as
	 * saved while nothing was kept. A variation drawing on its product's stock
	 * is worse: WooCommerce reports that as counting, so the values are stored
	 * on the variation — where nothing ever reads them — and the product's own
	 * figures carry on regardless.
	 *
	 * The state checked is the one the save would leave behind, so a request
	 * that also switches counting on is accepted, and one that switches it off
	 * cannot hide a quantity behind it.
	 *
	 * @param \WC_Product          $product Product or variation.
	 * @param array<string, mixed> $fields  Submitted stock fields.
	 *
	 * @return array<string, string>
	 */
	public static function stock_refusals( \WC_Product $product, array $fields ): array {
		$counts = array_key_exists( 'manageStock', $fields )
			? Validator::to_bool( $fields['manageStock'] )
			: true === $product->get_manage_stock();

		if ( $counts ) {
			return array();
		}

		$refusals = array();

		if ( $product instanceof \WC_Product_Variation && VariationPresenter::product_counts_stock( $product ) ) {
			/*
			 * The threshold is not refused here. WooCommerce keeps a
			 * variation's own threshold while it draws on the product, and
			 * reads it first when deciding whether to warn about low stock.
			 */
			foreach ( array( 'stockQuantity', 'backorders', 'stockStatus' ) as $key ) {
				if ( array_key_exists( $key, $fields ) ) {
					$refusals[ $key ] = __( 'This item\'s stock is counted on the product. Change it there.', 'kanzoo-store-manager' );
				}
			}

			return $refusals;
		}

		foreach ( array( 'stockQuantity', 'backorders', 'lowStockAmount' ) as $key ) {
			if ( array_key_exists( $key, $fields ) ) {
				$refusals[ $key ] = __( 'Turn on stock counting for this item first.', 'kanzoo-store-manager' );
			}
		}

		return $refusals;
	}

	/**
	 * The kinds of product the portal can create, in plain words.
	 *
	 * @return array<int, array{value: string, label: string, description: string}>
	 */
	public static function creatable_choices(): array {
		return array(
			array(
				'value'       => 'simple',
				'label'       => __( 'Simple product', 'kanzoo-store-manager' ),
				'description' => __( 'One price and one stock level.', 'kanzoo-store-manager' ),
			),
			array(
				'value'       => 'variable',
				'label'       => __( 'Product with variations', 'kanzoo-store-manager' ),
				'description' => __( 'Comes in options such as size or colour, each with its own price and stock.', 'kanzoo-store-manager' ),
			),
		);
	}
}
