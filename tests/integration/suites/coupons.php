<?php
/**
 * Coupons on a real store. The coupon made here is used at checkout by the
 * HTTP suite, which is where a customer would use it.
 *
 * @package Kanzoo\StoreManager
 */

// No strict_types: WP-CLI's eval-file runs this through eval().

require dirname( __DIR__ ) . '/harness.php';

use Kanzoo\StoreManager\Tests\Integration\Harness as H;

H::begin( 'coupons' );

$manager = H::manager();

// So a customer can check out: free delivery everywhere the store has no zone for.
$everywhere = new WC_Shipping_Zone( 0 );

if ( array() === $everywhere->get_shipping_methods() ) {
	$everywhere->add_shipping_method( 'free_shipping' );
}

$vase = new WC_Product_Simple();
$vase->set_name( 'Glass Vase' );
$vase->set_regular_price( '50' );
$vase->set_status( 'publish' );
$vase_id = $vase->save();

$other = new WC_Product_Simple();
$other->set_name( 'Paper Napkins' );
$other->set_regular_price( '4' );
$other->set_status( 'publish' );
$other_id = $other->save();

$created = H::rest(
	'POST',
	'/coupons',
	$manager,
	array(
		'code'              => 'SPRING10',
		'description'       => 'Spring sale',
		'discountType'      => 'percent',
		'amount'            => '10',
		'expiresOn'         => '2030-01-15',
		'usageLimit'        => 5,
		'usageLimitPerUser' => 1,
		'products'          => array( $vase_id ),
	)
);

H::same( 201, $created['status'], 'A coupon is created', $created['body'] );

$coupon_id = (int) ( $created['data']['id'] ?? 0 );
$coupon    = new WC_Coupon( $coupon_id );

H::same( 'spring10', $coupon->get_code(), 'WooCommerce stores its code as WooCommerce does' );
H::same( 'percent', $coupon->get_discount_type(), 'Its kind is stored' );
H::same( 10.0, (float) $coupon->get_amount(), 'Its amount is stored' );
H::same( 5, $coupon->get_usage_limit(), 'Its usage limit is stored' );
H::same( array( $vase_id ), $coupon->get_product_ids(), 'It is limited to the product chosen' );
H::check( $coupon->get_date_expires() instanceof WC_DateTime, 'It has an expiry date' );

if ( $coupon->get_date_expires() ) {
	H::same( '2030-01-16 00:00', $coupon->get_date_expires()->date_i18n( 'Y-m-d H:i' ), 'It expires at the end of the day chosen, in the store\'s time' );
}

$again = H::rest(
	'POST',
	'/coupons',
	$manager,
	array(
		'code'         => 'spring10',
		'discountType' => 'percent',
		'amount'       => '5',
	)
);
H::check( in_array( $again['status'], array( 409, 422 ), true ), 'A second coupon with the same code is refused', $again['status'] );

$shown  = H::rest( 'GET', "/coupons/{$coupon_id}", $manager );
$edited = H::rest(
	'PATCH',
	"/coupons/{$coupon_id}",
	$manager,
	array(
		'version' => $shown['data']['version'] ?? '',
		'amount'  => '15',
	)
);

H::same( 200, $edited['status'], 'The coupon can be edited' );

$coupon = new WC_Coupon( $coupon_id );
H::same( 15.0, (float) $coupon->get_amount(), 'The new amount is stored' );
H::same( array( $vase_id ), $coupon->get_product_ids(), 'An edit leaves its product limit alone' );
H::same( 5, $coupon->get_usage_limit(), 'An edit leaves its usage limit alone' );

$refused = H::rest(
	'PATCH',
	"/coupons/{$coupon_id}",
	$manager,
	array(
		'version' => $edited['data']['version'] ?? '',
		'amount'  => '150',
	)
);
H::same( 422, $refused['status'], 'A percentage over 100 is refused' );

$crafted = H::rest(
	'PATCH',
	"/coupons/{$coupon_id}",
	$manager,
	array(
		'version'  => $edited['data']['version'] ?? '',
		'products' => array( $vase_id, 999999 ),
	)
);
H::check( 200 !== $crafted['status'], 'A product that does not exist cannot be added to its limit', $crafted['status'] );

foreach ( array(
	'a visitor'  => 0,
	'a customer' => H::user( 'customer', 'bargain' ),
) as $who => $person ) {
	H::check( in_array( H::rest( 'GET', "/coupons/{$coupon_id}", $person )['status'], array( 401, 403 ), true ), "{$who} cannot open a coupon" );
	H::check(
		in_array(
			H::rest(
				'POST',
				'/coupons',
				$person,
				array(
					'code'         => 'FREE100',
					'discountType' => 'percent',
					'amount'       => '100',
				)
			)['status'],
			array( 401, 403 ),
			true
		),
		"{$who} cannot create a coupon"
	);
	H::check( in_array( H::rest( 'PATCH', "/coupons/{$coupon_id}", $person, array( 'amount' => '100' ) )['status'], array( 401, 403 ), true ), "{$who} cannot change a coupon" );
}

H::same( 15.0, (float) ( new WC_Coupon( $coupon_id ) )->get_amount(), 'The coupon nobody else could change is unchanged' );
H::check( ! wc_get_coupon_id_by_code( 'free100' ), 'No coupon was created by anybody else' );

update_option(
	'kzsm_it_coupon',
	array(
		'id'      => $coupon_id,
		'code'    => 'spring10',
		'product' => $vase_id,
		'other'   => $other_id,
	)
);

H::finish();
