<?php
/**
 * Coupon writes.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Coupons;

use Kanzoo\StoreManager\Support\Logger;
use Kanzoo\StoreManager\Support\Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and edits coupons.
 *
 * The same allow-list discipline as every other writer here, and one problem
 * particular to coupons.
 *
 * WooCommerce does not enforce unique coupon codes. Two coupons can share one,
 * and `WC_Coupon_Data_Store_CPT::get_coupon_id_from_code()` resolves the clash
 * with `ORDER BY post_date DESC` — the newer one silently wins and the older
 * one stops working with nothing anywhere to say so. A shopkeeper who makes a
 * second SUMMER20 has not made a second coupon; they have broken the first.
 * So a duplicate is refused here, and the message names what already holds it.
 *
 * Codes are also lowercased on the way in, by `wc_strtolower` on the
 * `woocommerce_coupon_code` filter. That is WooCommerce's behaviour and not
 * something to work around — a customer's input passes through the same filter,
 * so the codes still match — but it means the editor must show the code that
 * was stored rather than the one that was typed.
 */
final class CouponWriter {

	/**
	 * The only fields this writer will ever set.
	 *
	 * @var array<int, string>
	 */
	public const MANAGED = array(
		'code',
		'description',
		'discountType',
		'amount',
		'expiresOn',
		'freeShipping',
		'individualUse',
		'excludeSaleItems',
		'minimumAmount',
		'maximumAmount',
		'usageLimit',
		'usageLimitPerUser',
		'limitUsageToXItems',
		'products',
		'excludedProducts',
		'categories',
		'excludedCategories',
		'emailRestrictions',
	);

	/**
	 * Most products or categories one restriction list may name.
	 */
	public const MAX_LIST = 100;

	/**
	 * Most email addresses a coupon may be restricted to.
	 */
	public const MAX_EMAILS = 50;

	/**
	 * Create a coupon.
	 *
	 * @param array<string, mixed> $submitted Submitted body.
	 *
	 * @return \WC_Coupon|\WP_Error
	 */
	public function create( array $submitted ) {
		$coupon = new \WC_Coupon();
		$fields = $this->managed_fields( $submitted );

		if ( ! array_key_exists( 'code', $fields ) || '' === trim( (string) $fields['code'] ) ) {
			$validator = new Validator();

			$validator->add_error( 'code', __( 'Please give this coupon a code for customers to type.', 'kanzoo-store-manager' ) );

			return $validator->to_wp_error(
				'kzsm_invalid_coupon',
				__( 'Please check the highlighted fields and try again.', 'kanzoo-store-manager' )
			);
		}

		return $this->apply_and_save( $coupon, $fields );
	}

	/**
	 * Change a coupon.
	 *
	 * @param \WC_Coupon           $coupon    Coupon.
	 * @param array<string, mixed> $submitted Submitted body.
	 * @param string               $version   Version token the editor loaded.
	 *
	 * @return \WC_Coupon|\WP_Error
	 */
	public function update( \WC_Coupon $coupon, array $submitted, string $version ) {
		$fields = $this->managed_fields( $submitted );

		if ( array() === $fields ) {
			return $coupon;
		}

		$conflict = $this->assert_version_matches( $coupon, $version );

		if ( null !== $conflict ) {
			return $conflict;
		}

		return $this->apply_and_save( $coupon, $fields );
	}

	/**
	 * Move a coupon to the trash.
	 *
	 * Trashed rather than deleted, and reversibly: a coupon that has been used
	 * is named on the orders that used it, and a shopkeeper who removes the
	 * wrong one should be able to get it back from wp-admin.
	 *
	 * @param \WC_Coupon $coupon Coupon.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public function trash( \WC_Coupon $coupon ) {
		$id = $coupon->get_id();

		try {
			$coupon->delete( false );
		} catch ( \Throwable $exception ) {
			Logger::error(
				'Trashing a coupon failed: ' . $exception->getMessage(),
				array( 'coupon_id' => $id )
			);

			return new \WP_Error(
				'kzsm_coupon_not_trashed',
				__( 'That coupon could not be removed. Please try again.', 'kanzoo-store-manager' ),
				array( 'status' => 500 )
			);
		}

		return array(
			'id'      => $id,
			'trashed' => true,
		);
	}

	/**
	 * Reduce a submitted body to the fields this writer manages.
	 *
	 * @param array<string, mixed> $submitted Raw submitted body.
	 *
	 * @return array<string, mixed>
	 */
	private function managed_fields( array $submitted ): array {
		$fields = array();

		foreach ( self::MANAGED as $key ) {
			if ( array_key_exists( $key, $submitted ) ) {
				$fields[ $key ] = $submitted[ $key ];
			}
		}

		return $fields;
	}

	/**
	 * Validate, apply and save.
	 *
	 * @param \WC_Coupon           $coupon Coupon.
	 * @param array<string, mixed> $fields Managed fields.
	 *
	 * @return \WC_Coupon|\WP_Error
	 */
	private function apply_and_save( \WC_Coupon $coupon, array $fields ) {
		$validator = new Validator();

		$this->validate( $validator, $coupon, $fields );

		if ( $validator->has_errors() ) {
			return $validator->to_wp_error(
				'kzsm_invalid_coupon',
				__( 'Please check the highlighted fields and try again.', 'kanzoo-store-manager' )
			);
		}

		$this->apply( $coupon, $fields );

		try {
			$coupon->save();
		} catch ( \Throwable $exception ) {
			Logger::error(
				'Saving a coupon failed: ' . $exception->getMessage(),
				array( 'coupon_id' => $coupon->get_id() )
			);

			return new \WP_Error(
				'kzsm_coupon_not_saved',
				__( 'That coupon could not be saved. Please try again.', 'kanzoo-store-manager' ),
				array( 'status' => 500 )
			);
		}

		return $coupon;
	}

	/**
	 * Check the submitted fields.
	 *
	 * @param Validator            $validator Error collector.
	 * @param \WC_Coupon           $coupon    Coupon being written.
	 * @param array<string, mixed> $fields    Managed fields.
	 */
	private function validate( Validator $validator, \WC_Coupon $coupon, array $fields ): void {
		if ( array_key_exists( 'code', $fields ) ) {
			$this->validate_code( $validator, $coupon, (string) $fields['code'] );
		}

		if ( array_key_exists( 'discountType', $fields ) ) {
			$types = function_exists( 'wc_get_coupon_types' ) ? array_keys( (array) wc_get_coupon_types() ) : array();

			if ( ! Validator::is_one_of( $fields['discountType'], $types ) ) {
				$validator->add_error( 'discountType', __( 'Please choose one of the listed discount kinds.', 'kanzoo-store-manager' ) );
			}
		}

		$type = array_key_exists( 'discountType', $fields )
			? (string) $fields['discountType']
			: (string) $coupon->get_discount_type();

		if ( array_key_exists( 'amount', $fields ) ) {
			$amount = trim( (string) $fields['amount'] );

			if ( '' === $amount || ! is_numeric( $amount ) || (float) $amount < 0 ) {
				$validator->add_error( 'amount', __( 'Please enter the amount to take off, as a number.', 'kanzoo-store-manager' ) );
			} elseif ( 'percent' === $type && (float) $amount > 100 ) {
				/*
				 * WooCommerce stores it and then takes the whole order off.
				 * A percentage above a hundred is always a typo.
				 */
				$validator->add_error( 'amount', __( 'A percentage cannot be more than 100.', 'kanzoo-store-manager' ) );
			}
		}

		foreach ( array( 'minimumAmount', 'maximumAmount' ) as $key ) {
			if ( array_key_exists( $key, $fields ) && ! Validator::is_price( $fields[ $key ] ) ) {
				$validator->add_error( $key, __( 'Please enter an amount, or leave it blank.', 'kanzoo-store-manager' ) );
			}
		}

		$minimum = array_key_exists( 'minimumAmount', $fields ) ? (string) $fields['minimumAmount'] : (string) $coupon->get_minimum_amount();
		$maximum = array_key_exists( 'maximumAmount', $fields ) ? (string) $fields['maximumAmount'] : (string) $coupon->get_maximum_amount();

		if ( '' !== $minimum && '' !== $maximum && is_numeric( $minimum ) && is_numeric( $maximum ) && (float) $minimum > (float) $maximum ) {
			$validator->add_error( 'maximumAmount', __( 'The largest order this applies to cannot be smaller than the smallest.', 'kanzoo-store-manager' ) );
		}

		if ( array_key_exists( 'expiresOn', $fields ) ) {
			$expires = trim( (string) $fields['expiresOn'] );

			if ( '' !== $expires && ! Validator::is_date( $expires ) ) {
				$validator->add_error( 'expiresOn', __( 'Please choose a date, or leave it blank.', 'kanzoo-store-manager' ) );
			}
		}

		foreach ( array( 'usageLimit', 'usageLimitPerUser', 'limitUsageToXItems' ) as $key ) {
			if ( ! array_key_exists( $key, $fields ) ) {
				continue;
			}

			$value = trim( (string) $fields[ $key ] );

			if ( '' !== $value && '0' !== $value && ! Validator::is_integer_between( $value, 1, 1000000 ) ) {
				$validator->add_error( $key, __( 'Please enter a whole number, or leave it blank.', 'kanzoo-store-manager' ) );
			}
		}

		$this->validate_lists( $validator, $fields );
		$this->validate_emails( $validator, $fields );
	}

	/**
	 * Check that a code is usable and not already taken.
	 *
	 * @param Validator  $validator Error collector.
	 * @param \WC_Coupon $coupon    Coupon being written.
	 * @param string     $code      Submitted code.
	 */
	private function validate_code( Validator $validator, \WC_Coupon $coupon, string $code ): void {
		$code = trim( $code );

		if ( '' === $code ) {
			$validator->add_error( 'code', __( 'Please give this coupon a code for customers to type.', 'kanzoo-store-manager' ) );

			return;
		}

		$formatted = function_exists( 'wc_format_coupon_code' ) ? (string) wc_format_coupon_code( $code ) : strtolower( $code );

		if ( '' === trim( $formatted ) ) {
			$validator->add_error( 'code', __( 'That code cannot be used. Try letters and numbers.', 'kanzoo-store-manager' ) );

			return;
		}

		if ( ! function_exists( 'wc_get_coupon_id_by_code' ) ) {
			return;
		}

		$existing = (int) wc_get_coupon_id_by_code( $formatted );

		if ( $existing > 0 && $existing !== $coupon->get_id() ) {
			/*
			 * Refused rather than allowed. WooCommerce resolves a clash by
			 * date and the newer coupon silently wins, so a second SUMMER20 is
			 * not a second coupon: it is the first one broken.
			 */
			$validator->add_error(
				'code',
				__( 'Another coupon already uses that code. Codes have to be unique, or only the newest one works.', 'kanzoo-store-manager' )
			);
		}
	}

	/**
	 * Check the product and category restriction lists.
	 *
	 * @param Validator            $validator Error collector.
	 * @param array<string, mixed> $fields    Managed fields.
	 */
	private function validate_lists( Validator $validator, array $fields ): void {
		foreach ( array( 'products', 'excludedProducts', 'categories', 'excludedCategories' ) as $key ) {
			if ( ! array_key_exists( $key, $fields ) ) {
				continue;
			}

			if ( ! is_array( $fields[ $key ] ) ) {
				$validator->add_error( $key, __( 'Please choose from the list.', 'kanzoo-store-manager' ) );

				continue;
			}

			// Refuse rather than trim, as the product editor does.
			if ( count( $fields[ $key ] ) > self::MAX_LIST ) {
				$validator->add_error(
					$key,
					sprintf(
						/* translators: %s: the largest number of entries allowed. */
						__( 'A coupon can name at most %s of these.', 'kanzoo-store-manager' ),
						number_format_i18n( self::MAX_LIST )
					)
				);
			}
		}
	}

	/**
	 * Check the email restrictions.
	 *
	 * @param Validator            $validator Error collector.
	 * @param array<string, mixed> $fields    Managed fields.
	 */
	private function validate_emails( Validator $validator, array $fields ): void {
		if ( ! array_key_exists( 'emailRestrictions', $fields ) ) {
			return;
		}

		if ( ! is_array( $fields['emailRestrictions'] ) ) {
			$validator->add_error( 'emailRestrictions', __( 'Please enter one email address per line.', 'kanzoo-store-manager' ) );

			return;
		}

		if ( count( $fields['emailRestrictions'] ) > self::MAX_EMAILS ) {
			$validator->add_error(
				'emailRestrictions',
				sprintf(
					/* translators: %s: the largest number of addresses allowed. */
					__( 'A coupon can be limited to at most %s addresses.', 'kanzoo-store-manager' ),
					number_format_i18n( self::MAX_EMAILS )
				)
			);

			return;
		}

		foreach ( $fields['emailRestrictions'] as $email ) {
			$email = trim( (string) $email );

			/*
			 * WooCommerce allows a wildcard such as *@example.com, so those are
			 * kept; anything else has to look like an address, because a typo
			 * here silently stops the coupon working for that customer.
			 */
			if ( '' === $email || 0 === strpos( $email, '*@' ) ) {
				continue;
			}

			if ( ! is_email( $email ) ) {
				$validator->add_error(
					'emailRestrictions',
					sprintf(
						/* translators: %s: the address that was not recognised. */
						__( '“%s” is not an email address.', 'kanzoo-store-manager' ),
						$email
					)
				);

				return;
			}
		}
	}

	/**
	 * Apply the submitted fields.
	 *
	 * @param \WC_Coupon           $coupon Coupon.
	 * @param array<string, mixed> $fields Managed fields.
	 */
	private function apply( \WC_Coupon $coupon, array $fields ): void {
		if ( array_key_exists( 'code', $fields ) ) {
			// WooCommerce lowercases this itself, on the way into the setter.
			$coupon->set_code( (string) $fields['code'] );
		}

		if ( array_key_exists( 'description', $fields ) ) {
			$coupon->set_description( sanitize_textarea_field( (string) $fields['description'] ) );
		}

		if ( array_key_exists( 'discountType', $fields ) ) {
			$coupon->set_discount_type( sanitize_key( (string) $fields['discountType'] ) );
		}

		if ( array_key_exists( 'amount', $fields ) ) {
			$coupon->set_amount( Validator::to_price( $fields['amount'] ) );
		}

		if ( array_key_exists( 'expiresOn', $fields ) ) {
			$expires = trim( (string) $fields['expiresOn'] );

			$coupon->set_date_expires( '' === $expires ? null : $expires );
		}

		foreach ( array(
			'freeShipping'     => 'set_free_shipping',
			'individualUse'    => 'set_individual_use',
			'excludeSaleItems' => 'set_exclude_sale_items',
		) as $key => $setter ) {
			if ( array_key_exists( $key, $fields ) ) {
				$coupon->{$setter}( Validator::to_bool( $fields[ $key ] ) );
			}
		}

		foreach ( array(
			'minimumAmount' => 'set_minimum_amount',
			'maximumAmount' => 'set_maximum_amount',
		) as $key => $setter ) {
			if ( array_key_exists( $key, $fields ) ) {
				$coupon->{$setter}( Validator::to_price( $fields[ $key ] ) );
			}
		}

		foreach ( array(
			'usageLimit'        => 'set_usage_limit',
			'usageLimitPerUser' => 'set_usage_limit_per_user',
		) as $key => $setter ) {
			if ( array_key_exists( $key, $fields ) ) {
				$value = trim( (string) $fields[ $key ] );

				$coupon->{$setter}( '' === $value ? 0 : (int) $value );
			}
		}

		if ( array_key_exists( 'limitUsageToXItems', $fields ) ) {
			$value = trim( (string) $fields['limitUsageToXItems'] );

			/*
			 * Null and zero mean different things here: null is "no limit" and
			 * WooCommerce checks for it explicitly, so a blank box must clear
			 * the value rather than store a nought.
			 */
			$coupon->set_limit_usage_to_x_items( '' === $value || '0' === $value ? null : (int) $value );
		}

		foreach (
			array(
				'products'           => 'set_product_ids',
				'excludedProducts'   => 'set_excluded_product_ids',
				'categories'         => 'set_product_categories',
				'excludedCategories' => 'set_excluded_product_categories',
			) as $key => $setter
		) {
			if ( array_key_exists( $key, $fields ) ) {
				$coupon->{$setter}( Validator::to_ids( $fields[ $key ], self::MAX_LIST ) );
			}
		}

		if ( array_key_exists( 'emailRestrictions', $fields ) ) {
			$emails = is_array( $fields['emailRestrictions'] ) ? $fields['emailRestrictions'] : array();

			$coupon->set_email_restrictions( array_slice( array_map( 'strval', $emails ), 0, self::MAX_EMAILS ) );
		}
	}

	/**
	 * Refuse a save built on a stale copy.
	 *
	 * @param \WC_Coupon $coupon  Coupon.
	 * @param string     $version Token the editor loaded.
	 */
	private function assert_version_matches( \WC_Coupon $coupon, string $version ): ?\WP_Error {
		if ( '' === $version ) {
			return null;
		}

		if ( CouponPresenter::version_token( $coupon ) === $version ) {
			return null;
		}

		return new \WP_Error(
			'kzsm_coupon_conflict',
			__( 'This coupon changed while you were editing it. Reload to see the current values.', 'kanzoo-store-manager' ),
			array( 'status' => 409 )
		);
	}
}
