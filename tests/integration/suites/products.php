<?php
/**
 * Products on a real store: simple and variable, created and edited through
 * the portal's API, and read back from WooCommerce itself.
 *
 * @package Kanzoo\StoreManager
 */

// No strict_types: WP-CLI's eval-file runs this through eval().

require dirname( __DIR__ ) . '/harness.php';

use Kanzoo\StoreManager\Tests\Integration\Harness as H;

H::begin( 'products' );

$manager = H::manager();

// ---- A simple product, created and read back from WooCommerce -----------------

$created = H::rest(
	'POST',
	'/products',
	$manager,
	array(
		'type'          => 'simple',
		'name'          => 'Stoneware Mug',
		'regularPrice'  => '12.50',
		'salePrice'     => '10',
		'sku'           => 'IT-MUG-1',
		'manageStock'   => true,
		'stockQuantity' => 7,
		'description'   => '<p>Hand <strong>thrown</strong>.</p>',
		'status'        => 'publish',
	)
);

H::same( 201, $created['status'], 'A simple product is created' );

$mug_id = (int) ( $created['data']['id'] ?? 0 );
$mug    = H::fresh_product( $mug_id );

H::check( $mug instanceof WC_Product_Simple, 'WooCommerce loads it as a simple product', $mug ? $mug->get_type() : null );

if ( $mug ) {
	H::same( 'Stoneware Mug', $mug->get_name(), 'Its name is stored' );
	H::same( '12.5', $mug->get_regular_price(), 'Its regular price is stored' );
	H::same( '10', $mug->get_sale_price(), 'Its sale price is stored' );
	H::same( '10', $mug->get_price(), 'WooCommerce charges the sale price' );
	H::same( 'IT-MUG-1', $mug->get_sku(), 'Its SKU is stored' );
	H::same( 7, $mug->get_stock_quantity(), 'Its stock is stored' );
	H::same( 'publish', $mug->get_status(), 'It is published' );
	H::check( $mug->is_purchasable() && $mug->is_in_stock(), 'A customer can buy it' );
	H::same( '<p>Hand <strong>thrown</strong>.</p>', $mug->get_description(), 'Its description keeps its markup' );
}

// ---- Editing one field leaves everything else alone ---------------------------

update_post_meta( $mug_id, 'supplier_code', 'SUP-991' );
update_post_meta( $mug_id, '_yoast_wpseo_title', 'An SEO title set elsewhere' );
wp_set_object_terms( $mug_id, array( 'Kitchen' ), 'product_tag' );

$before  = H::rest( 'GET', "/products/{$mug_id}", $manager );
$renamed = H::rest(
	'PATCH',
	"/products/{$mug_id}",
	$manager,
	array(
		'name'    => 'Stoneware Mug, Large',
		'version' => $before['data']['version'] ?? '',
	)
);

H::same( 200, $renamed['status'], 'Renaming the product is accepted' );

$mug = H::fresh_product( $mug_id );

if ( $mug ) {
	H::same( 'Stoneware Mug, Large', $mug->get_name(), 'The new name is stored' );
	H::same( '<p>Hand <strong>thrown</strong>.</p>', $mug->get_description(), 'The description is untouched by a rename' );
	H::same( '12.5', $mug->get_regular_price(), 'The price is untouched by a rename' );
	H::same( 7, $mug->get_stock_quantity(), 'The stock is untouched by a rename' );
	H::same( 'SUP-991', get_post_meta( $mug_id, 'supplier_code', true ), 'Metadata the portal does not know is untouched' );
	H::same( 'An SEO title set elsewhere', get_post_meta( $mug_id, '_yoast_wpseo_title', true ), "Another plugin's metadata is untouched" );
	H::same( array( 'Kitchen' ), wp_get_object_terms( $mug_id, 'product_tag', array( 'fields' => 'names' ) ), 'Tags are untouched by a rename' );
}

// ---- A crafted body cannot reach what the editor does not manage --------------

$current = H::rest( 'GET', "/products/{$mug_id}", $manager );
$crafted = H::rest(
	'PATCH',
	"/products/{$mug_id}",
	$manager,
	array(
		'version'           => $current['data']['version'] ?? '',
		'featured'          => true,
		'catalogVisibility' => 'hidden',
		'metaData'          => array(
			array(
				'key'   => 'injected',
				'value' => 'yes',
			),
		),
		'meta_data'         => array(
			array(
				'key'   => 'injected',
				'value' => 'yes',
			),
		),
		'post_author'       => 1,
		'menuOrder'         => 99,
		'type'              => 'external',
		'shortDescription'  => 'Now with a short description.',
	)
);

$mug = H::fresh_product( $mug_id );

H::same( 200, $crafted['status'], 'A body with unmanaged keys still saves what it may' );

if ( $mug ) {
	H::same( 'Now with a short description.', $mug->get_short_description(), 'The managed field in it is saved' );
	H::same( false, $mug->get_featured(), 'The featured flag cannot be set' );
	H::same( 'visible', $mug->get_catalog_visibility(), 'Catalogue visibility cannot be set' );
	H::same( '', get_post_meta( $mug_id, 'injected', true ), 'Arbitrary metadata cannot be written' );
	H::same( 0, $mug->get_menu_order(), 'Menu order cannot be set' );
	H::same( 'simple', $mug->get_type(), 'The product type cannot be changed by an edit' );
}

// ---- A save with a problem changes nothing ------------------------------------

$current = H::rest( 'GET', "/products/{$mug_id}", $manager );
$refused = H::rest(
	'PATCH',
	"/products/{$mug_id}",
	$manager,
	array(
		'version'      => $current['data']['version'] ?? '',
		'name'         => 'This name must not be saved',
		'regularPrice' => 'twelve',
	)
);

H::same( 422, $refused['status'], 'A price that is not a number is refused' );
H::same( 'kzsm_invalid_product', $refused['body']['code'] ?? null, 'It is refused as an invalid product' );
H::check( isset( $refused['body']['data']['fields']['regularPrice'] ), 'The refusal names the price field', $refused['body'] );
H::same( 'Stoneware Mug, Large', H::fresh_product( $mug_id )->get_name(), 'Nothing in a refused save is written, including valid fields' );

$count_before = (int) wp_count_posts( 'product' )->draft + (int) wp_count_posts( 'product' )->publish;
$bad_create   = H::rest(
	'POST',
	'/products',
	$manager,
	array(
		'type'          => 'simple',
		'name'          => 'Never created',
		'regularPrice'  => '-5',
		'stockQuantity' => 'lots',
		'manageStock'   => true,
	)
);
wp_cache_flush();
$count_after = (int) wp_count_posts( 'product' )->draft + (int) wp_count_posts( 'product' )->publish;

H::same( 422, $bad_create['status'], 'A create with problems is refused' );
H::same( $count_before, $count_after, 'A refused create leaves no product behind' );

$grouped = H::rest(
	'POST',
	'/products',
	$manager,
	array(
		'type' => 'grouped',
		'name' => 'A group',
	)
);
H::same( 422, $grouped['status'], 'A kind of product the portal cannot finish is not created' );

// ---- Somebody else's save is not overwritten ----------------------------------

$stale = H::rest( 'GET', "/products/{$mug_id}", $manager );
$other = wc_get_product( $mug_id );
$other->set_regular_price( '13' );
$other->save();

$overwrite = H::rest(
	'PATCH',
	"/products/{$mug_id}",
	$manager,
	array(
		'version'      => $stale['data']['version'] ?? '',
		'regularPrice' => '11',
	)
);

H::same( 409, $overwrite['status'], 'A save from a screen opened before somebody else saved is refused' );
H::same( '13', H::fresh_product( $mug_id )->get_regular_price(), "The other person's price stands" );

// A sale in the meantime does not block a price edit, but blocks a stock edit.
$opened = H::rest( 'GET', "/products/{$mug_id}", $manager );
wc_update_product_stock( wc_get_product( $mug_id ), 1, 'decrease' );

$price_after_sale = H::rest(
	'PATCH',
	"/products/{$mug_id}",
	$manager,
	array(
		'version'      => $opened['data']['version'] ?? '',
		'regularPrice' => '14',
	)
);
H::same( 200, $price_after_sale['status'], 'A price edit goes through after a sale' );
H::same( 6, H::fresh_product( $mug_id )->get_stock_quantity(), 'The sale is not undone by it' );

$stock_after_sale = H::rest(
	'PATCH',
	"/products/{$mug_id}",
	$manager,
	array(
		'version'       => $opened['data']['version'] ?? '',
		'stockQuantity' => 7,
	)
);
H::same( 409, $stock_after_sale['status'], 'A stock count from before a sale is refused' );
H::same( 6, H::fresh_product( $mug_id )->get_stock_quantity(), 'The stock after the sale stands' );

// ---- A product with variations, made from nothing -----------------------------

$tee = H::rest(
	'POST',
	'/products',
	$manager,
	array(
		'type'   => 'variable',
		'name'   => 'Linen Tee',
		'status' => 'publish',
	)
);

H::same( 201, $tee['status'], 'A product with variations is created' );

$tee_id = (int) ( $tee['data']['id'] ?? 0 );

H::check( H::fresh_product( $tee_id ) instanceof WC_Product_Variable, 'WooCommerce loads it as a variable product' );

$priced = H::rest(
	'POST',
	'/products',
	$manager,
	array(
		'type'         => 'variable',
		'name'         => 'Priced tee',
		'regularPrice' => '20',
	)
);
H::same( 422, $priced['status'], 'A product with variations cannot be given a price of its own' );

$attributes = H::rest( 'GET', "/products/{$tee_id}/attributes", $manager );
$saved      = H::rest(
	'PATCH',
	"/products/{$tee_id}/attributes",
	$manager,
	array(
		'attributes' => array(
			array(
				'name'      => 'Size',
				'options'   => array( 'Small', 'Medium', 'Large' ),
				'visible'   => true,
				'variation' => true,
			),
		),
		'version'    => $attributes['data']['version'] ?? '',
	)
);

H::same( 200, $saved['status'], 'Its sizes are saved' );

$generated = H::rest( 'POST', "/products/{$tee_id}/variations/generate", $manager );
H::check( in_array( $generated['status'], array( 200, 201 ), true ), 'A variation is made for each size', $generated['body'] );

$variations = H::rest( 'GET', "/products/{$tee_id}/variations", $manager );
$rows       = is_array( $variations['data'] ) ? $variations['data'] : array();

H::same( 3, count( $rows ), 'Three variations are listed' );

$price = 20;

foreach ( $rows as $row ) {
	$result = H::rest(
		'PATCH',
		"/products/{$tee_id}/variations/{$row['id']}",
		$manager,
		array(
			'version'       => $row['version'] ?? '',
			'regularPrice'  => (string) $price,
			'manageStock'   => true,
			'stockQuantity' => 5,
		)
	);
	H::same( 200, $result['status'], "Variation {$row['id']} is priced" );
	$price += 2;
}

$tee = H::fresh_product( $tee_id );

if ( $tee instanceof WC_Product_Variable ) {
	WC_Product_Variable::sync( $tee_id );
	$tee = H::fresh_product( $tee_id );

	H::same( 3, count( $tee->get_children() ), 'WooCommerce sees three variations' );
	H::same( 20.0, (float) $tee->get_variation_price( 'min' ), 'The lowest variation price is what WooCommerce shows from' );
	H::same( 24.0, (float) $tee->get_variation_price( 'max' ), 'The highest variation price is what WooCommerce shows up to' );
	H::check( $tee->is_purchasable() && $tee->is_in_stock(), 'A customer can buy it' );

	$small = null;

	foreach ( $tee->get_children() as $child_id ) {
		$child = wc_get_product( $child_id );

		H::check( $child instanceof WC_Product_Variation && $child->is_purchasable() && $child->is_in_stock(), "Variation {$child_id} can be bought" );

		if ( $child && 'Small' === $child->get_attribute( 'size' ) ) {
			$small = $child;
		}
	}

	H::check( null !== $small, 'The Small variation is the Small size', $tee->get_children() );
}

// ---- A product with variations made in wp-admin, edited in the portal ---------

$existing = new WC_Product_Variable();
$existing->set_name( 'Wool Scarf' );
$existing->set_status( 'publish' );
$colour = new WC_Product_Attribute();
$colour->set_name( 'Colour' );
$colour->set_options( array( 'Red', 'Blue' ) );
$colour->set_visible( true );
$colour->set_variation( true );
$existing->set_attributes( array( $colour ) );
$scarf_id = $existing->save();

$variation_ids = array();

foreach ( array( 'Red', 'Blue' ) as $shade ) {
	$variation = new WC_Product_Variation();
	$variation->set_parent_id( $scarf_id );
	$variation->set_attributes( array( 'colour' => $shade ) );
	$variation->set_regular_price( '30' );
	$variation->set_weight( '0.2' );
	$variation->set_description( "The {$shade} one." );
	$variation->update_meta_data( '_supplier_colour_code', "SC-{$shade}" );
	$variation_ids[ $shade ] = $variation->save();
}

WC_Product_Variable::sync( $scarf_id );

$listed = H::rest( 'GET', "/products/{$scarf_id}/variations", $manager );
$red    = null;

foreach ( (array) $listed['data'] as $row ) {
	if ( (int) $row['id'] === $variation_ids['Red'] ) {
		$red = $row;
	}
}

H::check( null !== $red, 'A variation made in wp-admin is listed', $listed['body'] );

$repriced = H::rest(
	'PATCH',
	"/products/{$scarf_id}/variations/{$variation_ids['Red']}",
	$manager,
	array(
		'version'      => $red['version'] ?? '',
		'regularPrice' => '28',
	)
);

H::same( 200, $repriced['status'], 'Its price can be changed' );

$red_product = H::fresh_product( $variation_ids['Red'] );

if ( $red_product ) {
	H::same( '28', $red_product->get_regular_price(), 'The new price is stored' );
	H::same( '0.2', $red_product->get_weight(), 'The weight set in wp-admin is untouched' );
	H::same( 'The Red one.', $red_product->get_description(), 'The description set in wp-admin is untouched' );
	H::same( 'SC-Red', $red_product->get_meta( '_supplier_colour_code' ), "The variation's own metadata is untouched" );
	H::same( array( 'colour' => 'Red' ), $red_product->get_attributes(), 'Its colour is untouched' );
}

H::same( '30', H::fresh_product( $variation_ids['Blue'] )->get_regular_price(), 'The other variation is untouched' );

// ---- The trash is not an editing surface --------------------------------------

$trash = H::rest( 'DELETE', "/products/{$mug_id}", $manager );
H::check( in_array( $trash['status'], array( 200, 204 ), true ), 'A product can be moved to the trash', $trash['body'] );
H::same( 'trash', get_post_status( $mug_id ), 'It is in the trash, not deleted' );
H::same( 404, H::rest( 'GET', "/products/{$mug_id}", $manager )['status'], 'A trashed product is not found' );
H::same( 404, H::rest( 'PATCH', "/products/{$mug_id}", $manager, array( 'name' => 'Back from the dead' ) )['status'], 'A trashed product cannot be edited' );
H::same( 'trash', get_post_status( $mug_id ), 'Editing it did not take it out of the trash' );

// ---- Nobody else gets in ------------------------------------------------------

$people = array(
	'a visitor'    => 0,
	'a customer'   => H::user( 'customer', 'shopper' ),
	'a subscriber' => H::user( 'subscriber', 'reader' ),
);

foreach ( $people as $who => $person ) {
	$list  = H::rest( 'GET', '/products', $person );
	$read  = H::rest( 'GET', "/products/{$tee_id}", $person );
	$write = H::rest( 'PATCH', "/products/{$tee_id}", $person, array( 'name' => 'Taken over' ) );
	$make  = H::rest(
		'POST',
		'/products',
		$person,
		array(
			'type' => 'simple',
			'name' => 'Planted',
		)
	);

	H::check( in_array( $list['status'], array( 401, 403 ), true ), "{$who} cannot list products", $list['status'] );
	H::check( in_array( $read['status'], array( 401, 403 ), true ), "{$who} cannot open a product", $read['status'] );
	H::check( in_array( $write['status'], array( 401, 403 ), true ), "{$who} cannot edit a product", $write['status'] );
	H::check( in_array( $make['status'], array( 401, 403 ), true ), "{$who} cannot create a product", $make['status'] );
}

H::same( 'Linen Tee', H::fresh_product( $tee_id )->get_name(), 'The product nobody else could edit is unchanged' );

H::finish();
