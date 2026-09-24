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

/**
 * Everything stored for a product or variation, read from the database
 * itself: its row, every metadata row, and its terms.
 *
 * @param int $id Post id.
 *
 * @return array{post: array<string, string>, meta: array<string, array<int, string>>, terms: array<string, array<int, string>>}
 */
function kzsm_it_stored( int $id ): array {
	global $wpdb;

	clean_post_cache( $id );

	// Read from the database itself, past every cache, on purpose.
	$post = (array) $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$meta = array();

	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d ORDER BY meta_id", $id ), ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$meta[ $row['meta_key'] ][] = (string) $row['meta_value'];
	}

	ksort( $meta );

	$terms = array();

	foreach ( get_object_taxonomies( (string) ( $post['post_type'] ?? 'product' ) ) as $taxonomy ) {
		$slugs = wp_get_object_terms( $id, $taxonomy, array( 'fields' => 'slugs' ) );

		if ( is_array( $slugs ) && array() !== $slugs ) {
			sort( $slugs );
			$terms[ $taxonomy ] = $slugs;
		}
	}

	return array(
		'post'  => array_map( 'strval', $post ),
		'meta'  => $meta,
		'terms' => $terms,
	);
}

/**
 * What differs between two readings of kzsm_it_stored(), as a sorted list of
 * `post:field`, `meta:key` and `terms:taxonomy`. The modified time is left
 * out: it changes on any save, or not at all within the same second.
 *
 * @param array<string, array<string, mixed>> $before Earlier reading.
 * @param array<string, array<string, mixed>> $after  Later reading.
 *
 * @return array<int, string>
 */
function kzsm_it_changed( array $before, array $after ): array {
	$changed = array();

	foreach ( array( 'post', 'meta', 'terms' ) as $part ) {
		$keys = array_unique( array_merge( array_keys( $before[ $part ] ), array_keys( $after[ $part ] ) ) );

		foreach ( $keys as $key ) {
			if ( 'post' === $part && in_array( $key, array( 'post_modified', 'post_modified_gmt' ), true ) ) {
				continue;
			}

			if ( ( $before[ $part ][ $key ] ?? null ) !== ( $after[ $part ][ $key ] ?? null ) ) {
				$changed[] = "{$part}:{$key}";
			}
		}
	}

	sort( $changed );

	return $changed;
}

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

// ---- An edit changes what it edits and nothing else, row for row ---------------

// A product set up in wp-admin with everything the portal does not manage:
// shipping, tax, dimensions, visibility, linked products, a purchase note, and
// metadata of every shape, including a key stored twice.
$bulky = wp_insert_term( 'Bulky', 'product_shipping_class' );
$crate = new WC_Product_Simple();
$crate->set_name( 'Oak Crate' );
$crate->set_status( 'publish' );
$crate->set_regular_price( '60' );
$crate->set_sku( 'IT-CRATE' );
$crate->set_manage_stock( true );
$crate->set_stock_quantity( 4 );
$crate->set_backorders( 'notify' );
$crate->set_low_stock_amount( 2 );
$crate->set_weight( '3.5' );
$crate->set_length( '40' );
$crate->set_width( '30' );
$crate->set_height( '25' );
$crate->set_shipping_class_id( (int) $bulky['term_id'] );
$crate->set_tax_class( 'reduced-rate' );
$crate->set_tax_status( 'shipping' );
$crate->set_catalog_visibility( 'catalog' );
$crate->set_featured( true );
$crate->set_menu_order( 3 );
$crate->set_reviews_allowed( false );
$crate->set_purchase_note( 'Thank you for buying a crate.' );
$crate->set_upsell_ids( array( $tee_id ) );
$crate->set_cross_sell_ids( array( $scarf_id ) );
$crate->update_meta_data( '_third_party_settings', array( 'nested' => array( 1, 2 ) ) );
$crate->update_meta_data( 'plain_note', 'kept' );
$crate_id = $crate->save();
add_post_meta( $crate_id, 'twice', 'one' );
add_post_meta( $crate_id, 'twice', 'two' );
wp_set_object_terms( $crate_id, array( 'Storage' ), 'product_tag' );

$crate_before = kzsm_it_stored( $crate_id );
$opened       = H::rest( 'GET', "/products/{$crate_id}", $manager );
$edited       = H::rest(
	'PATCH',
	"/products/{$crate_id}",
	$manager,
	array(
		'version'       => $opened['data']['version'] ?? '',
		'name'          => 'Oak Crate, Large',
		'description'   => '<p>Now larger.</p>',
		'regularPrice'  => '65',
		'stockQuantity' => 5,
	)
);

H::same( 200, $edited['status'], 'A name, description, price and stock edit is saved', $edited['body'] );

$crate_after = kzsm_it_stored( $crate_id );

H::same(
	array( 'meta:_price', 'meta:_regular_price', 'meta:_stock', 'post:post_content', 'post:post_title' ),
	kzsm_it_changed( $crate_before, $crate_after ),
	'Only the edited values change in the database'
);

$crate = H::fresh_product( $crate_id );

if ( $crate ) {
	H::same( 'bulky', $crate->get_shipping_class(), 'The shipping class is kept' );
	H::same( array( '3.5', '40', '30', '25' ), array( $crate->get_weight(), $crate->get_length(), $crate->get_width(), $crate->get_height() ), 'The weight and dimensions are kept' );
	H::same( array( 'reduced-rate', 'shipping' ), array( $crate->get_tax_class(), $crate->get_tax_status() ), 'The tax settings are kept' );
	H::same( array( 'catalog', true, 3 ), array( $crate->get_catalog_visibility(), $crate->get_featured(), $crate->get_menu_order() ), 'Visibility, featured and order are kept' );
	H::same( array( array( $tee_id ), array( $scarf_id ) ), array( $crate->get_upsell_ids(), $crate->get_cross_sell_ids() ), 'Linked products are kept' );
	H::same( array( 'one', 'two' ), get_post_meta( $crate_id, 'twice', false ), 'A key stored twice keeps both values' );
	H::same( array( 'nested' => array( 1, 2 ) ), get_post_meta( $crate_id, '_third_party_settings', true ), 'Structured metadata is kept' );
}

// The same for a variation: a price change, and nothing else. WooCommerce
// fills in rows a variation was created without, such as `_thumbnail_id`,
// the first time anything saves it, wp-admin included. It saves it once
// first, so that what is compared is the portal's edit alone.
wc_get_product( $variation_ids['Blue'] )->save();

$blue_before = kzsm_it_stored( $variation_ids['Blue'] );
$blue_row    = null;

foreach ( (array) H::rest( 'GET', "/products/{$scarf_id}/variations", $manager )['data'] as $row ) {
	if ( (int) $row['id'] === $variation_ids['Blue'] ) {
		$blue_row = $row;
	}
}

$blue_saved = H::rest(
	'PATCH',
	"/products/{$scarf_id}/variations/{$variation_ids['Blue']}",
	$manager,
	array(
		'version'      => $blue_row['version'] ?? '',
		'regularPrice' => '31',
	)
);

H::same( 200, $blue_saved['status'], 'A variation price edit is saved' );
H::same(
	array( 'meta:_price', 'meta:_regular_price' ),
	kzsm_it_changed( $blue_before, kzsm_it_stored( $variation_ids['Blue'] ) ),
	'Only the price changes in the database for the variation'
);

// ---- "Classic Shirt": three sizes, each with its own code, price and stock ------

$shirt = H::rest(
	'POST',
	'/products',
	$manager,
	array(
		'type'   => 'variable',
		'name'   => 'Classic Shirt',
		'sku'    => 'CS',
		'status' => 'publish',
	)
);

H::same( 201, $shirt['status'], 'Classic Shirt is created' );

$shirt_id = (int) ( $shirt['data']['id'] ?? 0 );
$sizes    = H::rest( 'GET', "/products/{$shirt_id}/attributes", $manager );
$sized    = H::rest(
	'PATCH',
	"/products/{$shirt_id}/attributes",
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
		'version'    => $sizes['data']['version'] ?? '',
	)
);

H::same( 200, $sized['status'], 'Its sizes are saved' );
H::rest( 'POST', "/products/{$shirt_id}/variations/generate", $manager );

$by_size = array();

foreach ( (array) H::rest( 'GET', "/products/{$shirt_id}/variations", $manager )['data'] as $row ) {
	$by_size[ (string) wc_get_product( (int) $row['id'] )->get_attribute( 'size' ) ] = $row;
}

ksort( $by_size );
H::same( array( 'Large', 'Medium', 'Small' ), array_keys( $by_size ), 'One variation for each size' );

$plan = array(
	'Small'  => array(
		'sku'           => 'CS-S',
		'regularPrice'  => '25',
		'manageStock'   => true,
		'stockQuantity' => 4,
		'enabled'       => true,
	),
	'Medium' => array(
		'sku'           => 'CS-M',
		'regularPrice'  => '27',
		'salePrice'     => '24',
		'manageStock'   => true,
		'stockQuantity' => 0,
		'enabled'       => true,
	),
	'Large'  => array(
		'sku'           => 'CS-L',
		'regularPrice'  => '29',
		'manageStock'   => true,
		'stockQuantity' => 6,
		'enabled'       => false,
	),
);

foreach ( $plan as $size => $fields ) {
	$result = H::rest(
		'PATCH',
		"/products/{$shirt_id}/variations/{$by_size[ $size ]['id']}",
		$manager,
		array( 'version' => $by_size[ $size ]['version'] ?? '' ) + $fields
	);
	H::same( 200, $result['status'], "The {$size} variation is saved", $result['body'] );
}

$taken = H::rest(
	'PATCH',
	"/products/{$shirt_id}/variations/{$by_size['Small']['id']}",
	$manager,
	array(
		'version' => H::rest( 'GET', "/products/{$shirt_id}/variations", $manager )['data'][0]['version'] ?? '',
		'sku'     => 'CS-M',
	)
);

H::check( in_array( $taken['status'], array( 409, 422 ), true ), 'A code another size already uses is refused', $taken['body'] );

// Read back as the portal shows it after a reload, and as WooCommerce has it.
$reloaded = array();

foreach ( (array) H::rest( 'GET', "/products/{$shirt_id}/variations", $manager )['data'] as $row ) {
	$reloaded[ (string) wc_get_product( (int) $row['id'] )->get_attribute( 'size' ) ] = $row;
}

foreach ( $plan as $size => $fields ) {
	$row = $reloaded[ $size ] ?? array();

	H::same(
		array( $fields['sku'], $fields['regularPrice'], $fields['salePrice'] ?? '', (string) $fields['stockQuantity'], $fields['enabled'] ),
		array( $row['sku'] ?? null, $row['regularPrice'] ?? null, $row['salePrice'] ?? null, $row['stockQuantity'] ?? null, $row['enabled'] ?? null ),
		"The {$size} variation reads back as saved"
	);

	$stored = H::fresh_product( (int) ( $row['id'] ?? 0 ) );

	H::same(
		array( $fields['sku'], $fields['regularPrice'], $fields['stockQuantity'], $fields['enabled'] ? 'publish' : 'private' ),
		$stored ? array( $stored->get_sku(), $stored->get_regular_price(), $stored->get_stock_quantity(), $stored->get_status() ) : null,
		"WooCommerce has the {$size} variation as saved"
	);
}

WC_Product_Variable::sync( $shirt_id );
$shirt = H::fresh_product( $shirt_id );

H::same( 'CS', $shirt ? $shirt->get_sku() : null, 'The shirt keeps its own code' );
H::check( $shirt && $shirt->is_in_stock(), 'The shirt is in stock while a size is' );
H::check( ! H::fresh_product( (int) $reloaded['Medium']['id'] )->is_in_stock(), 'The Medium size, with no stock, cannot be bought' );
H::same( array( 24.0, 25.0 ), $shirt ? array( (float) $shirt->get_variation_price( 'min' ), (float) $shirt->get_variation_price( 'max' ) ) : null, 'The price range runs from the Medium sale price to the Small price, leaving out the hidden Large' );

$in_shop = array();

foreach ( ( $shirt ? $shirt->get_available_variations( 'objects' ) : array() ) as $available ) {
	$in_shop[] = $available->get_attribute( 'size' );
}

sort( $in_shop );
H::same( array( 'Medium', 'Small' ), $in_shop, 'A customer is offered the sizes that are switched on' );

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

// ---- Descriptions written outside the portal, for browser.js to open --------

// Stored straight into the database, as an importer, the WooCommerce API or
// an administrator allowed unfiltered HTML would leave them.
$kzsm_descriptions = array(
	'Hostile Markup' => '<p>Safe words.</p><img src="x-missing.png" onerror="window.__kzsmPwned=1"><script>window.__kzsmPwned=2</script><iframe srcdoc="&lt;script&gt;parent.__kzsmPwned=3&lt;/script&gt;"></iframe><p><a href="javascript:window.__kzsmPwned=4">Click</a></p><svg onload="window.__kzsmPwned=5"></svg>',
	'Allowed Markup' => '<p>Hand <strong>thrown</strong> and <em>glazed</em>.</p><ul><li>Oven safe</li><li>Dishwasher safe</li></ul><p><a href="https://example.test/care">Care guide</a></p>',
);

foreach ( $kzsm_descriptions as $described_title => $markup ) {
	$described = new WC_Product_Simple();
	$described->set_name( $described_title );
	$described->set_regular_price( '15' );
	$described->set_status( 'publish' );
	$described_id = $described->save();

	$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_content' => $markup ), array( 'ID' => $described_id ) );
	clean_post_cache( $described_id );

	H::same( $markup, get_post_field( 'post_content', $described_id ), "The {$described_title} description is stored as written" );
}

H::finish();
