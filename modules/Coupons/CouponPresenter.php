<?php
/**
 * Coupon payloads.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Coupons;

use Kanzoo\StoreManager\Permissions;

defined( 'ABSPATH' ) || exit;

/**
 * Presents a coupon for the list and for the editor.
 *
 * As with products, the names a save writes are the names a read returns, so
 * the editor can send only what actually changed.
 *
 * One value is not what it looks like. WooCommerce lowercases every coupon code
 * — `wc_strtolower` is hooked to the `woocommerce_coupon_code` filter — so a
 * code typed as SUMMER20 is stored as summer20. Customers still type it in any
 * case they like, because their input goes through the same filter, but the
 * editor shows what was actually stored rather than what was typed, and says
 * why.
 */
final class CouponPresenter {

	/**
	 * A row for the coupons table.
	 *
	 * @param \WC_Coupon $coupon Coupon.
	 *
	 * @return array<string, mixed>
	 */
	public function row( \WC_Coupon $coupon ): array {
		return array(
			'id'           => $coupon->get_id(),
			'code'         => (string) $coupon->get_code(),
			'discountType' => (string) $coupon->get_discount_type(),
			'typeLabel'    => self::type_label( (string) $coupon->get_discount_type() ),
			'amount'       => (string) $coupon->get_amount(),
			'usageCount'   => (int) $coupon->get_usage_count(),
			'usageLimit'   => (int) $coupon->get_usage_limit(),
			'expiresOn'    => CouponExpiry::to_last_day( $coupon->get_date_expires() ),
			'isExpired'    => $this->is_expired( $coupon ),
			'isUsedUp'     => $this->is_used_up( $coupon ),
			'capabilities' => array(
				'canEdit'   => Permissions::can( 'coupons.edit', $coupon->get_id() ),
				'canDelete' => Permissions::can( 'coupons.delete', $coupon->get_id() ),
			),
		);
	}

	/**
	 * The full record for the editor.
	 *
	 * @param \WC_Coupon $coupon Coupon.
	 *
	 * @return array<string, mixed>
	 */
	public function detail( \WC_Coupon $coupon ): array {
		$detail = array(
			'id'                   => $coupon->get_id(),

			// Writable fields, named exactly as a save names them.
			'code'                 => (string) $coupon->get_code(),
			'description'          => (string) $coupon->get_description(),
			'discountType'         => (string) $coupon->get_discount_type(),
			'amount'               => (string) $coupon->get_amount(),
			'expiresOn'            => CouponExpiry::to_last_day( $coupon->get_date_expires() ),
			'freeShipping'         => (bool) $coupon->get_free_shipping(),
			'individualUse'        => (bool) $coupon->get_individual_use(),
			'excludeSaleItems'     => (bool) $coupon->get_exclude_sale_items(),
			'minimumAmount'        => (string) $coupon->get_minimum_amount(),
			'maximumAmount'        => (string) $coupon->get_maximum_amount(),
			'usageLimit'           => (int) $coupon->get_usage_limit(),
			'usageLimitPerUser'    => (int) $coupon->get_usage_limit_per_user(),
			'limitUsageToXItems'   => null === $coupon->get_limit_usage_to_x_items() ? '' : (string) (int) $coupon->get_limit_usage_to_x_items(),
			'products'             => array_map( 'intval', (array) $coupon->get_product_ids() ),
			'excludedProducts'     => array_map( 'intval', (array) $coupon->get_excluded_product_ids() ),
			'categories'           => array_map( 'intval', (array) $coupon->get_product_categories() ),
			'excludedCategories'   => array_map( 'intval', (array) $coupon->get_excluded_product_categories() ),
			'emailRestrictions'    => array_values( array_map( 'strval', (array) $coupon->get_email_restrictions() ) ),

			// Read-only context.
			'typeLabel'            => self::type_label( (string) $coupon->get_discount_type() ),
			'usageCount'           => (int) $coupon->get_usage_count(),
			'isExpired'            => $this->is_expired( $coupon ),
			'isUsedUp'             => $this->is_used_up( $coupon ),
			'version'              => self::version_token( $coupon ),
			'productNames'         => $this->product_names( (array) $coupon->get_product_ids() ),
			'excludedProductNames' => $this->product_names( (array) $coupon->get_excluded_product_ids() ),
			'capabilities'         => array(
				'canEdit'   => Permissions::can( 'coupons.edit', $coupon->get_id() ),
				'canDelete' => Permissions::can( 'coupons.delete', $coupon->get_id() ),
			),
		);

		/**
		 * Filters the coupon record served to the portal's editor.
		 *
		 * @param array<string, mixed> $detail Coupon payload.
		 * @param \WC_Coupon           $coupon The coupon.
		 */
		return (array) apply_filters( 'kanzoo_store_manager_coupon_detail', $detail, $coupon );
	}

	/**
	 * The blank record a new coupon starts from.
	 *
	 * @return array<string, mixed>
	 */
	public function blank(): array {
		return array(
			'id'                   => 0,
			'code'                 => '',
			'description'          => '',
			'discountType'         => 'percent',
			'amount'               => '',
			'expiresOn'            => '',
			'freeShipping'         => false,
			'individualUse'        => false,
			'excludeSaleItems'     => false,
			'minimumAmount'        => '',
			'maximumAmount'        => '',
			'usageLimit'           => 0,
			'usageLimitPerUser'    => 0,
			'limitUsageToXItems'   => '',
			'products'             => array(),
			'excludedProducts'     => array(),
			'categories'           => array(),
			'excludedCategories'   => array(),
			'emailRestrictions'    => array(),
			'typeLabel'            => self::type_label( 'percent' ),
			'usageCount'           => 0,
			'isExpired'            => false,
			'isUsedUp'             => false,
			'version'              => '',
			'productNames'         => array(),
			'excludedProductNames' => array(),
			'capabilities'         => array(
				'canEdit'   => Permissions::can( 'coupons.create' ),
				'canDelete' => false,
			),
		);
	}

	/**
	 * Whether a coupon has stopped working because of its date.
	 *
	 * The stored moment is compared exactly as checkout compares it, so the
	 * list and the editor never call a coupon expired that a customer can
	 * still use, or the other way round. It is the moment the coupon stops,
	 * not its last day; see CouponExpiry.
	 *
	 * @param \WC_Coupon $coupon Coupon.
	 */
	private function is_expired( \WC_Coupon $coupon ): bool {
		$expires = $coupon->get_date_expires();

		if ( ! $expires ) {
			return false;
		}

		return time() > $expires->getTimestamp();
	}

	/**
	 * Whether a coupon has been used as many times as it may be.
	 *
	 * @param \WC_Coupon $coupon Coupon.
	 */
	private function is_used_up( \WC_Coupon $coupon ): bool {
		$limit = (int) $coupon->get_usage_limit();

		return $limit > 0 && (int) $coupon->get_usage_count() >= $limit;
	}

	/**
	 * The names of the products a coupon names, so the editor can show them.
	 *
	 * Sent alongside the ids rather than instead of them, the same separation
	 * the product editor uses for photographs: a record the client renders is
	 * not a field it writes.
	 *
	 * @param array<int, mixed> $ids Product ids.
	 *
	 * @return array<int, array{id: int, name: string}>
	 */
	private function product_names( array $ids ): array {
		$names = array();

		foreach ( $ids as $id ) {
			$product = wc_get_product( (int) $id );

			if ( ! $product instanceof \WC_Product ) {
				continue;
			}

			$names[] = array(
				'id'   => $product->get_id(),
				'name' => $product->get_name(),
			);
		}

		return $names;
	}

	/**
	 * A token that changes whenever the coupon does.
	 *
	 * The usage count travels with the timestamp because a coupon is used at
	 * checkout without anybody editing it, and an edit built on a stale count
	 * would be an edit made without knowing the coupon had just been redeemed.
	 *
	 * @param \WC_Coupon $coupon Coupon.
	 */
	public static function version_token( \WC_Coupon $coupon ): string {
		$modified = $coupon->get_date_modified();

		return sprintf(
			'%s:%s',
			$modified ? (string) $modified->getTimestamp() : '0',
			(string) (int) $coupon->get_usage_count()
		);
	}

	/**
	 * A discount type in the words WooCommerce itself uses.
	 *
	 * @param string $type Discount type.
	 */
	public static function type_label( string $type ): string {
		$types = function_exists( 'wc_get_coupon_types' ) ? (array) wc_get_coupon_types() : array();

		return isset( $types[ $type ] ) ? (string) $types[ $type ] : $type;
	}
}
