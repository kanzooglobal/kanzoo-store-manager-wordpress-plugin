<?php
/**
 * Stock on a real store: a stock take saved in one go, and what happens when
 * a customer buys something while the screen is open.
 *
 * @package Kanzoo\StoreManager
 */

// No strict_types: WP-CLI's eval-file runs this through eval().

require dirname( __DIR__ ) . '/harness.php';

use Kanzoo\StoreManager\Tests\Integration\Harness as H;

H::begin( 'inventory' );

$manager = H::manager();

/**
 * A stocked simple product.
 *
 * @param string $name     Name.
 * @param int    $quantity Stock.
 */
function kzsm_it_stocked( string $name, int $quantity ): int {
	$product = new WC_Product_Simple();
	$product->set_name( $name );
	$product->set_regular_price( '5' );
	$product->set_manage_stock( true );
	$product->set_stock_quantity( $quantity );
	$product->set_status( 'publish' );

	return $product->save();
}

$candle = kzsm_it_stocked( 'Beeswax Candle', 10 );
$soap   = kzsm_it_stocked( 'Olive Soap', 4 );
$jar    = kzsm_it_stocked( 'Honey Jar', 2 );

$shaker = new WC_Product_Variable();
$shaker->set_name( 'Salt Shaker' );
$shaker->set_status( 'publish' );
$finish = new WC_Product_Attribute();
$finish->set_name( 'Finish' );
$finish->set_options( array( 'Matte', 'Gloss' ) );
$finish->set_visible( true );
$finish->set_variation( true );
$shaker->set_attributes( array( $finish ) );
$shaker_id = $shaker->save();

$matte = new WC_Product_Variation();
$matte->set_parent_id( $shaker_id );
$matte->set_attributes( array( 'finish' => 'Matte' ) );
$matte->set_regular_price( '9' );
$matte->set_manage_stock( true );
$matte->set_stock_quantity( 3 );
$matte_id = $matte->save();
WC_Product_Variable::sync( $shaker_id );

// ---- The stock list -----------------------------------------------------------

$list = H::rest( 'GET', '/inventory', $manager, array(), array( 'per_page' => 100 ) );
$rows = array();

/**
 * Index stock rows by id, a product's variations included.
 *
 * @param array<int, array<string, mixed>> $listed Rows as the endpoint lists them.
 */
function kzsm_it_rows( array $listed ): array {
	$rows = array();

	foreach ( $listed as $row ) {
		$rows[ (int) $row['id'] ] = $row;

		foreach ( (array) ( $row['variations'] ?? array() ) as $variation ) {
			$rows[ (int) $variation['id'] ] = $variation;
		}
	}

	return $rows;
}

$rows = kzsm_it_rows( (array) $list['data'] );

H::same( 200, $list['status'], 'The stock list opens' );
H::check( isset( $rows[ $candle ], $rows[ $soap ], $rows[ $jar ] ), 'Stocked products are listed', array_keys( $rows ) );
H::check( isset( $rows[ $matte_id ] ), 'A stocked variation is listed under its product', array_keys( $rows ) );

// ---- A stock take, saved together ---------------------------------------------

$batch = H::rest(
	'POST',
	'/inventory/batch',
	$manager,
	array(
		'items' => array(
			array(
				'id'            => $candle,
				'version'       => $rows[ $candle ]['version'] ?? '',
				'stockQuantity' => 12,
			),
			array(
				'id'            => $matte_id,
				'version'       => $rows[ $matte_id ]['version'] ?? '',
				'stockQuantity' => 6,
			),
		),
	)
);

H::same( 200, $batch['status'], 'A stock take is accepted' );
H::same( 12, H::fresh_product( $candle )->get_stock_quantity(), 'The product count is stored' );
H::same( 6, H::fresh_product( $matte_id )->get_stock_quantity(), 'The variation count is stored' );

// ---- A sale while the screen is open ------------------------------------------

$opened = H::rest( 'GET', '/inventory', $manager, array(), array( 'per_page' => 100 ) );
$rows   = kzsm_it_rows( (array) $opened['data'] );

// A customer buys one bar of soap after the list was drawn.
wc_update_product_stock( wc_get_product( $soap ), 1, 'decrease' );

$counted = H::rest(
	'POST',
	'/inventory/batch',
	$manager,
	array(
		'items' => array(
			array(
				'id'            => $soap,
				'version'       => $rows[ $soap ]['version'] ?? '',
				'stockQuantity' => 4,
			),
			array(
				'id'            => $jar,
				'version'       => $rows[ $jar ]['version'] ?? '',
				'stockQuantity' => 5,
			),
		),
	)
);

$failed = array_map( 'intval', array_column( (array) ( $counted['data']['failed'] ?? array() ), 'id' ) );

H::same( 200, $counted['status'], 'The stock take is answered line by line' );
H::same( array( $soap ), $failed, 'The line that sold while the screen was open is refused' );
H::same( 3, H::fresh_product( $soap )->get_stock_quantity(), 'The sale is not overwritten by a count from before it' );
H::same( 5, H::fresh_product( $jar )->get_stock_quantity(), 'The other line is saved anyway' );

// ---- Checks on every line -----------------------------------------------------

$bad = H::rest(
	'POST',
	'/inventory/batch',
	$manager,
	array(
		'items' => array(
			array(
				'id'            => $jar,
				'version'       => (string) ( H::rest( 'GET', '/inventory', $manager, array(), array( 'per_page' => 100 ) )['data'][0]['version'] ?? '' ),
				'stockQuantity' => 'plenty',
			),
		),
	)
);
H::check( 200 !== $bad['status'] || array() !== (array) ( $bad['data']['failed'] ?? array() ), 'A quantity that is not a number is refused', $bad['body'] );
H::same( 5, H::fresh_product( $jar )->get_stock_quantity(), 'And nothing is written' );

$many = array();

for ( $i = 0; $i < 101; $i++ ) {
	$many[] = array(
		'id'            => $jar,
		'version'       => 'x',
		'stockQuantity' => 1,
	);
}

$too_many = H::rest( 'POST', '/inventory/batch', $manager, array( 'items' => $many ) );
H::check( in_array( $too_many['status'], array( 400, 413, 422 ), true ), 'More than a hundred lines in one request is refused', $too_many['status'] );

wp_trash_post( $candle );
$trashed = H::rest(
	'PATCH',
	"/inventory/{$candle}",
	$manager,
	array(
		'stockQuantity' => 99,
		'version'       => 'x',
	)
);
H::check( in_array( $trashed['status'], array( 404, 409, 410 ), true ), 'A trashed product cannot be counted', $trashed['status'] );

foreach ( array(
	'a visitor'  => 0,
	'a customer' => H::user( 'customer', 'counter' ),
) as $who => $person ) {
	$attempt = H::rest(
		'POST',
		'/inventory/batch',
		$person,
		array(
			'items' => array(
				array(
					'id'            => $jar,
					'version'       => 'x',
					'stockQuantity' => 0,
				),
			),
		)
	);
	H::check( in_array( $attempt['status'], array( 401, 403 ), true ), "{$who} cannot change stock", $attempt['status'] );
}

H::same( 5, H::fresh_product( $jar )->get_stock_quantity(), 'Stock nobody else could change is unchanged' );

H::finish();
