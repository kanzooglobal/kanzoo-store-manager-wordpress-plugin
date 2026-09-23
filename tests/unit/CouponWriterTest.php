<?php
/**
 * Coupon writes.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Modules\Coupons\CouponPresenter;
use Kanzoo\StoreManager\Modules\Coupons\CouponWriter;
use PHPUnit\Framework\TestCase;
use WC_Coupon;
use WC_Test_State;

/**
 * WooCommerce does not enforce unique coupon codes, and resolves a clash with
 * `ORDER BY post_date DESC` — the newer coupon silently wins and the older one
 * stops working with nothing anywhere to say so. A shopkeeper who makes a
 * second SUMMER20 has not made a second coupon; they have broken the first.
 * That is the behaviour these tests exist to hold the line on.
 */
final class CouponWriterTest extends TestCase {

	/**
	 * Writer under test.
	 *
	 * @var CouponWriter
	 */
	private CouponWriter $writer;

	/**
	 * Reset the fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();

		$this->writer = new CouponWriter();
	}

	/**
	 * A code another coupon already holds is refused.
	 */
	public function test_a_duplicate_code_is_refused(): void {
		WC_Test_State::$coupon_codes['summer20'] = 900;

		$result = $this->writer->create(
			array(
				'code'   => 'summer20',
				'amount' => '10',
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'code', $result->get_error_data()['fields'] ?? array() );
	}

	/**
	 * The comparison follows WooCommerce's own lowercasing.
	 *
	 * SUMMER20 and summer20 are the same code to WooCommerce, so a check that
	 * compared them as typed would let the clash straight through.
	 */
	public function test_a_duplicate_in_a_different_case_is_refused(): void {
		WC_Test_State::$coupon_codes['summer20'] = 900;

		$result = $this->writer->create(
			array(
				'code'   => 'SUMMER20',
				'amount' => '10',
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'code', $result->get_error_data()['fields'] ?? array() );
	}

	/**
	 * A coupon keeping its own code is not a clash with itself.
	 */
	public function test_a_coupon_may_keep_its_own_code(): void {
		$coupon = new WC_Coupon( 900 );

		$coupon->seed( 'code', 'summer20' );
		WC_Test_State::$coupon_codes['summer20'] = 900;

		$result = $this->writer->update(
			$coupon,
			array(
				'code'   => 'summer20',
				'amount' => '15',
			),
			''
		);

		$this->assertInstanceOf( WC_Coupon::class, $result );
	}

	/**
	 * A code typed in capitals is stored as WooCommerce stores it.
	 */
	public function test_a_code_is_stored_in_lower_case(): void {
		$result = $this->writer->create(
			array(
				'code'   => 'AUTUMN30',
				'amount' => '30',
			)
		);

		$this->assertInstanceOf( WC_Coupon::class, $result );
		$this->assertSame( 'autumn30', $result->get( 'code' ) );
	}

	/**
	 * A coupon has to have a code before it can be created.
	 */
	public function test_a_coupon_needs_a_code(): void {
		$result = $this->writer->create( array( 'amount' => '10' ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'code', $result->get_error_data()['fields'] ?? array() );
	}

	/**
	 * A percentage above a hundred is always a typo.
	 *
	 * WooCommerce stores it and then takes the whole order off.
	 */
	public function test_a_percentage_over_a_hundred_is_refused(): void {
		$result = $this->writer->create(
			array(
				'code'         => 'oops',
				'discountType' => 'percent',
				'amount'       => '150',
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'amount', $result->get_error_data()['fields'] ?? array() );
	}

	/**
	 * Switching a coupon to a percentage checks the amount it already has.
	 *
	 * The editor sends only what changed, so the kind arrives without the
	 * amount. WooCommerce stores the pair, then refuses the amount the next
	 * time it loads the coupon and uses nought instead: a 150 off coupon
	 * would quietly become 0% off, at checkout too.
	 */
	public function test_switching_to_a_percentage_checks_the_amount_already_there(): void {
		$coupon = new WC_Coupon( 900 );

		$coupon->seed( 'code', 'bigone' );
		$coupon->seed( 'discount_type', 'fixed_cart' );
		$coupon->seed( 'amount', '150' );
		WC_Test_State::$coupon_codes['bigone'] = 900;

		$result = $this->writer->update( $coupon, array( 'discountType' => 'percent' ), '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'amount', $result->get_error_data()['fields'] ?? array() );
		$this->assertSame( array(), $coupon->get_changes() );

		// A stored amount that fits is fine.
		$coupon->seed( 'amount', '15' );

		$this->assertInstanceOf( WC_Coupon::class, $this->writer->update( $coupon, array( 'discountType' => 'percent' ), '' ) );
		$this->assertSame( 'percent', $coupon->get( 'discount_type' ) );
	}

	/**
	 * The kind and the amount changed together are checked as the pair they
	 * make.
	 */
	public function test_the_kind_and_amount_changed_together_are_checked_together(): void {
		$coupon = new WC_Coupon( 900 );

		$coupon->seed( 'code', 'bigone' );
		$coupon->seed( 'discount_type', 'fixed_cart' );
		$coupon->seed( 'amount', '150' );
		WC_Test_State::$coupon_codes['bigone'] = 900;

		$result = $this->writer->update(
			$coupon,
			array(
				'discountType' => 'percent',
				'amount'       => '15',
			),
			''
		);

		$this->assertInstanceOf( WC_Coupon::class, $result );
		$this->assertSame( 'percent', $coupon->get( 'discount_type' ) );
		$this->assertSame( '15', $coupon->get( 'amount' ) );

		// And the other way: a percentage coupon becoming a large fixed one.
		$result = $this->writer->update(
			$coupon,
			array(
				'discountType' => 'fixed_cart',
				'amount'       => '150',
			),
			''
		);

		$this->assertInstanceOf( WC_Coupon::class, $result );
		$this->assertSame( '150', $coupon->get( 'amount' ) );
	}

	/**
	 * An amount is read with the store's decimal separator, as the spend
	 * limits already were.
	 */
	public function test_an_amount_with_a_decimal_comma_is_accepted(): void {
		$result = $this->writer->create(
			array(
				'code'   => 'half',
				'amount' => '10,5',
			)
		);

		$this->assertInstanceOf( WC_Coupon::class, $result );
		$this->assertSame( '10.5', $result->get( 'amount' ) );
	}

	/**
	 * A decimal comma does not get a percentage past the ceiling.
	 */
	public function test_a_percentage_over_a_hundred_with_a_decimal_comma_is_refused(): void {
		$result = $this->writer->create(
			array(
				'code'         => 'oops',
				'discountType' => 'percent',
				'amount'       => '100,5',
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'A percentage cannot be more than 100.', $result->get_error_data()['fields']['amount'] ?? '' );
	}

	/**
	 * Something that is not an amount at all, or is below nothing, is refused.
	 *
	 * @dataProvider provide_bad_amounts
	 *
	 * @param string $amount Submitted amount.
	 */
	public function test_an_amount_that_is_not_one_is_refused( string $amount ): void {
		$result = $this->writer->create(
			array(
				'code'   => 'bad',
				'amount' => $amount,
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'Please enter the amount to take off, as a number.', $result->get_error_data()['fields']['amount'] ?? '' );
	}

	/**
	 * Amounts that are not amounts.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function provide_bad_amounts(): array {
		return array(
			'blank'    => array( '' ),
			'words'    => array( 'ten' ),
			'negative' => array( '-5' ),
		);
	}

	/**
	 * Spend limits written with a decimal comma are compared as the numbers
	 * they are.
	 */
	public function test_spend_limits_with_a_decimal_comma_are_compared(): void {
		$result = $this->writer->create(
			array(
				'code'          => 'range',
				'amount'        => '5',
				'minimumAmount' => '50,5',
				'maximumAmount' => '20',
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'maximumAmount', $result->get_error_data()['fields'] ?? array() );
	}

	/**
	 * A product list takes products and their variations, and nothing else.
	 */
	public function test_a_product_list_takes_only_products(): void {
		WC_Test_State::$products[5]    = new \WC_Product_Simple( 5 );
		WC_Test_State::$products[6]    = new \WC_Product_Variation( 6 );
		WC_Test_State::$attachments[7] = 'image/jpeg';

		$made = $this->writer->create(
			array(
				'code'     => 'mugs',
				'amount'   => '5',
				'products' => array( 5, 6 ),
			)
		);

		$this->assertInstanceOf( WC_Coupon::class, $made );
		$this->assertSame( array( 5, 6 ), $made->get( 'product_ids' ) );

		foreach ( array( 'products', 'excludedProducts' ) as $key ) {
			foreach ( array( 7, 404 ) as $not_a_product ) {
				$result = $this->writer->create(
					array(
						'code'   => 'crafted' . $key . $not_a_product,
						'amount' => '5',
						$key     => array( 5, $not_a_product ),
					)
				);

				$this->assertInstanceOf( \WP_Error::class, $result, "{$key} took {$not_a_product}" );
				$this->assertArrayHasKey( $key, $result->get_error_data()['fields'] ?? array() );
			}
		}
	}

	/**
	 * A category list takes product categories, and not terms of any other
	 * kind that happen to share the number.
	 */
	public function test_a_category_list_takes_only_product_categories(): void {
		WC_Test_State::add_term( 'product_cat', 30, 'Mugs' );
		WC_Test_State::add_term( 'product_tag', 31, 'Sale' );

		$made = $this->writer->create(
			array(
				'code'       => 'mugs',
				'amount'     => '5',
				'categories' => array( 30 ),
			)
		);

		$this->assertInstanceOf( WC_Coupon::class, $made );
		$this->assertSame( array( 30 ), $made->get( 'product_categories' ) );

		foreach ( array( 'categories', 'excludedCategories' ) as $key ) {
			$result = $this->writer->create(
				array(
					'code'   => 'crafted' . $key,
					'amount' => '5',
					$key     => array( 30, 31 ),
				)
			);

			$this->assertInstanceOf( \WP_Error::class, $result, "{$key} took a tag" );
			$this->assertArrayHasKey( $key, $result->get_error_data()['fields'] ?? array() );
		}
	}

	/**
	 * What a coupon already names is kept, even once it has been deleted.
	 *
	 * The editor shows such an entry and lets it be removed; refusing it would
	 * refuse every other change to the list.
	 */
	public function test_entries_already_on_the_coupon_are_kept(): void {
		WC_Test_State::$products[5] = new \WC_Product_Simple( 5 );

		$coupon = new WC_Coupon( 900 );

		$coupon->seed( 'code', 'mugs' );
		$coupon->seed( 'product_ids', array( 77 ) );
		$coupon->seed( 'product_categories', array( 88 ) );
		WC_Test_State::$coupon_codes['mugs'] = 900;

		$result = $this->writer->update(
			$coupon,
			array(
				'products'   => array( 77, 5 ),
				'categories' => array( 88 ),
			),
			''
		);

		$this->assertInstanceOf( WC_Coupon::class, $result );
		$this->assertSame( array( 77, 5 ), $coupon->get( 'product_ids' ) );
	}

	/**
	 * The same figure is fine as a fixed amount, which has no ceiling.
	 */
	public function test_a_large_fixed_amount_is_allowed(): void {
		$result = $this->writer->create(
			array(
				'code'         => 'bigone',
				'discountType' => 'fixed_cart',
				'amount'       => '150',
			)
		);

		$this->assertInstanceOf( WC_Coupon::class, $result );
	}

	/**
	 * A maximum below the minimum can never match an order.
	 */
	public function test_a_maximum_below_the_minimum_is_refused(): void {
		$result = $this->writer->create(
			array(
				'code'          => 'range',
				'amount'        => '5',
				'minimumAmount' => '50',
				'maximumAmount' => '20',
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'maximumAmount', $result->get_error_data()['fields'] ?? array() );
	}

	/**
	 * A blank item limit clears the value rather than storing a nought.
	 *
	 * Null and zero mean different things to WooCommerce here: it checks for
	 * null explicitly to mean "no limit", and a stored zero would read as a
	 * limit of none.
	 */
	public function test_a_blank_item_limit_stores_null(): void {
		$coupon = new WC_Coupon( 900 );

		$coupon->seed( 'limit_usage_to_x_items', 3 );

		$this->writer->update( $coupon, array( 'limitUsageToXItems' => '' ), '' );

		$this->assertNull( $coupon->get( 'limit_usage_to_x_items' ) );
	}

	/**
	 * An address that is not one is refused, because the coupon would then
	 * silently never work for that customer.
	 */
	public function test_a_malformed_email_restriction_is_refused(): void {
		$result = $this->writer->create(
			array(
				'code'              => 'vips',
				'amount'            => '5',
				'emailRestrictions' => array( 'sam@example.com', 'not-an-address' ),
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'emailRestrictions', $result->get_error_data()['fields'] ?? array() );
	}

	/**
	 * WooCommerce's own wildcard form is kept.
	 */
	public function test_a_wildcard_email_restriction_is_allowed(): void {
		$result = $this->writer->create(
			array(
				'code'              => 'staff',
				'amount'            => '5',
				'emailRestrictions' => array( '*@example.com' ),
			)
		);

		$this->assertInstanceOf( WC_Coupon::class, $result );
	}

	/**
	 * A save that does not mention a field leaves it alone.
	 */
	public function test_an_unmentioned_field_is_untouched(): void {
		$coupon = new WC_Coupon( 900 );

		$coupon->seed( 'code', 'summer20' );
		$coupon->seed( 'amount', '20' );
		$coupon->seed( 'individual_use', true );
		WC_Test_State::$coupon_codes['summer20'] = 900;

		$this->writer->update( $coupon, array( 'description' => 'Summer sale' ), '' );

		$this->assertSame( array( 'description' ), array_keys( $coupon->get_changes() ) );
		$this->assertSame( '20', $coupon->get( 'amount' ) );
		$this->assertTrue( $coupon->get( 'individual_use' ) );
	}

	/**
	 * A field outside the allow-list never reaches a setter.
	 */
	public function test_an_unmanaged_field_is_discarded(): void {
		$coupon = new WC_Coupon( 900 );

		$coupon->seed( 'code', 'summer20' );
		WC_Test_State::$coupon_codes['summer20'] = 900;

		$this->writer->update(
			$coupon,
			array(
				'description' => 'Summer sale',
				'usageCount'  => 9999,
				'usedBy'      => array( 1, 2, 3 ),
				'status'      => 'draft',
			),
			''
		);

		$this->assertSame( array( 'description' ), array_keys( $coupon->get_changes() ) );
	}

	/**
	 * An edit built on a stale copy is refused.
	 *
	 * The usage count travels in the token because a coupon is redeemed at
	 * checkout without anybody editing it, and an edit made without knowing
	 * that is an edit made on the wrong figures.
	 */
	public function test_a_stale_edit_is_refused(): void {
		$coupon = new WC_Coupon( 900 );

		$coupon->seed( 'code', 'summer20' );
		$stale = CouponPresenter::version_token( $coupon );

		// Somebody redeemed it while the editor was open.
		$coupon->seed( 'usage_count', 4 );

		$result = $this->writer->update( $coupon, array( 'usageLimit' => '10' ), $stale );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_coupon_conflict', $result->get_error_code() );
		$this->assertSame( array(), $coupon->get_changes() );
	}

	/**
	 * A restriction list longer than the cap is refused, not trimmed.
	 *
	 * Trimming would leave a coupon applying to products the person thought
	 * they had excluded.
	 */
	public function test_an_over_long_restriction_list_is_refused(): void {
		$result = $this->writer->create(
			array(
				'code'             => 'toomany',
				'amount'           => '5',
				'excludedProducts' => range( 1, CouponWriter::MAX_LIST + 1 ),
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'excludedProducts', $result->get_error_data()['fields'] ?? array() );
	}
}
