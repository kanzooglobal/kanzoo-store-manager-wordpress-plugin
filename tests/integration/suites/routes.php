<?php
/**
 * Every route the plugin registers, asked by everybody who should be refused.
 *
 * The list comes from WordPress's own REST server, not from a copy kept here,
 * so a route added later is covered without anyone remembering to add it.
 * Writes a table of what each route answered to wp-content/route-audit.md.
 *
 * @package Kanzoo\StoreManager
 */

// No strict_types: WP-CLI's eval-file runs this through eval().

require dirname( __DIR__ ) . '/harness.php';

use Kanzoo\StoreManager\Tests\Integration\Harness as H;

H::begin( 'routes' );

$people  = array(
	'visitor'    => 0,
	'subscriber' => H::user( 'subscriber', 'route-subscriber' ),
	'customer'   => H::user( 'customer', 'route-customer' ),
	'author'     => H::user( 'author', 'route-author' ),
);
$manager = H::manager();

$routes            = array();
$handlers_by_route = array();
$guards            = array();

foreach ( rest_get_server()->get_routes( 'kanzoo-store-manager/v1' ) as $pattern => $handlers ) {
	if ( '/kanzoo-store-manager/v1' === $pattern ) {
		continue;
	}

	foreach ( $handlers as $handler ) {
		$methods  = implode( ',', array_keys( (array) $handler['methods'] ) );
		$callback = $handler['permission_callback'] ?? null;

		// Every route decides on the server who may call it, by a named
		// permission, and none lets everybody in.
		H::check( null !== $callback && is_callable( $callback ), "{$methods} {$pattern} has a permission callback" );
		H::check( ! in_array( $callback, array( '__return_true', 'is_user_logged_in' ), true ), "{$methods} {$pattern} does not let everybody in" );

		$guard_action = '';
		$guard_object = '';

		if ( $callback instanceof Closure ) {
			$bound        = ( new ReflectionFunction( $callback ) )->getStaticVariables();
			$guard_action = (string) ( $bound['action'] ?? '' );
			$guard_object = isset( $bound['param'] ) ? (string) $bound['param'] : '';
		} elseif ( is_array( $callback ) && is_object( $callback[0] ) && 0 === strpos( get_class( $callback[0] ), 'Kanzoo\\StoreManager\\' ) ) {
			// A method of the plugin's own controller, for a check that needs
			// more than one permission. Named in the table by the method.
			$guard_action = (string) $callback[1] . '()';
			$guard_object = 'id';
		}

		H::check( '' !== $guard_action, "{$methods} {$pattern} checks a named permission" );

		foreach ( array_keys( (array) $handler['methods'] ) as $method ) {
			$routes[]                                 = array( $pattern, $method );
			$handlers_by_route[ $pattern ][ $method ] = (array) ( $handler['args'] ?? array() );
			$guards[ $pattern ][ $method ]            = array( $guard_action, $guard_object );
		}
	}
}

H::check( count( $routes ) >= 40, 'Every route is found', count( $routes ) );

$table = array( '| Method | Route | Permission | Checked against | Visitor | Subscriber | Customer | Author | Store manager |', '| --- | --- | --- | --- | --- | --- | --- | --- | --- |' );

foreach ( $routes as list( $pattern, $method ) ) {
	$route_path = preg_replace( '/\(\?P<[a-z_]+>[^)]+\)/', '999999', $pattern );
	$route_path = substr( (string) $route_path, strlen( '/kanzoo-store-manager/v1' ) );
	$guard      = $guards[ $pattern ][ $method ] ?? array( '', '' );
	$row        = array( $method, '`' . $pattern . '`', '`' . $guard[0] . '`', '' !== $guard[1] ? 'the `' . $guard[1] . '` in the address' : 'the person only' );

	// WordPress checks a route's declared arguments before its permission
	// callback, so a body missing a required one is answered 400 by WordPress
	// without reaching the plugin. Send every required argument, so the
	// answer is the permission check's.
	$body = array( 'name' => 'x' );

	foreach ( $handlers_by_route[ $pattern ][ $method ] ?? array() as $arg => $spec ) {
		if ( ! empty( $spec['required'] ) && 'id' !== $arg && 'variation' !== $arg ) {
			$body[ $arg ] = 'integer' === ( $spec['type'] ?? '' ) ? 1 : 'Probe-Value-123!';
		}
	}

	foreach ( $people as $who => $person ) {
		$answer = H::rest( $method, $route_path, $person, $body )['status'];
		$row[]  = (string) $answer;

		H::check( in_array( $answer, array( 401, 403 ), true ), "{$method} {$pattern} refuses a {$who}", $answer );
	}

	// The store manager may or may not be allowed a given call on a record that
	// does not exist, but must never be answered with a server error.
	$answer = 'GET' === $method ? H::rest( $method, $route_path, $manager )['status'] : 0;
	$row[]  = 0 === $answer ? '—' : (string) $answer;

	if ( 'GET' === $method ) {
		H::check( $answer < 500, "GET {$pattern} does not fail for a store manager", $answer );
	}

	$table[] = '| ' . implode( ' | ', $row ) . ' |';
}

file_put_contents( WP_CONTENT_DIR . '/route-audit.md', implode( "\n", $table ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

// ---- An id of the wrong kind is refused, whoever asks -------------------------

// Things on the site that are not what each route manages. An administrator
// may edit all of them in wp-admin, so for them it is the route, not the
// person's permissions, that has to refuse.
$page_id = wp_insert_post(
	array(
		'post_type'   => 'page',
		'post_status' => 'publish',
		'post_title'  => 'About us',
	)
);

$simple = new WC_Product_Simple();
$simple->set_name( 'Route Product' );
$simple->set_regular_price( '10' );
$simple->set_status( 'publish' );
$product_id = $simple->save();

$variable_ids = array();

foreach ( array( 'Route Tee A', 'Route Tee B' ) as $tee_name ) {
	$tee  = new WC_Product_Variable();
	$size = new WC_Product_Attribute();
	$size->set_name( 'Size' );
	$size->set_options( array( 'One' ) );
	$size->set_visible( true );
	$size->set_variation( true );
	$tee->set_name( $tee_name );
	$tee->set_status( 'publish' );
	$tee->set_attributes( array( $size ) );
	$tee_id    = $tee->save();
	$variation = new WC_Product_Variation();
	$variation->set_parent_id( $tee_id );
	$variation->set_attributes( array( 'size' => 'One' ) );
	$variation->set_regular_price( '15' );
	$variable_ids[] = array( $tee_id, $variation->save() );
}

list( list( $tee_a ), list( , $variation_b ) ) = $variable_ids;

$coupon = new WC_Coupon();
$coupon->set_code( 'routecheck' );
$coupon->set_amount( '5' );
$coupon_id = $coupon->save();

$route_order = wc_create_order();
$route_order->set_status( 'processing' );
$order_id = $route_order->save();

$photo  = (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/photo.jpg' );
$attach = static function ( string $name, int $author ) use ( $photo ): int {
	$upload = wp_upload_bits( $name, null, $photo );

	return (int) wp_insert_attachment(
		array(
			'post_title'     => $name,
			'post_mime_type' => 'image/jpeg',
			'post_status'    => 'inherit',
			'post_author'    => $author,
		),
		$upload['file']
	);
};

$admins_photo = $attach( 'admins-photo.jpg', 1 );
$own_photo    = $attach( 'managers-photo.jpg', $manager );

$wrong_kind = array(
	'a page opened as a product'               => array( 'GET', "/products/{$page_id}" ),
	'a page edited as a product'               => array( 'PATCH', "/products/{$page_id}", array( 'name' => 'Hijacked' ) ),
	'a page trashed as a product'              => array( 'DELETE', "/products/{$page_id}" ),
	'a page copied as a product'               => array( 'POST', "/products/{$page_id}/duplicate" ),
	'a coupon opened as a product'             => array( 'GET', "/products/{$coupon_id}" ),
	'a coupon edited as a product'             => array( 'PATCH', "/products/{$coupon_id}", array( 'name' => 'Hijacked' ) ),
	'a variation opened as a product'          => array( 'GET', "/products/{$variation_b}" ),
	"another product's variation edited"       => array( 'PATCH', "/products/{$tee_a}/variations/{$variation_b}", array( 'regularPrice' => '1' ) ),
	"another product's variation deleted"      => array( 'DELETE', "/products/{$tee_a}/variations/{$variation_b}" ),
	'a product opened as an order'             => array( 'GET', "/orders/{$product_id}" ),
	'a product edited as an order'             => array( 'PATCH', "/orders/{$product_id}", array( 'status' => 'completed' ) ),
	'a note added to a product as an order'    => array( 'POST', "/orders/{$product_id}/notes", array( 'note' => 'Hijacked' ) ),
	'a product opened as a coupon'             => array( 'GET', "/coupons/{$product_id}" ),
	'a product edited as a coupon'             => array( 'PATCH', "/coupons/{$product_id}", array( 'amount' => '99' ) ),
	'a page trashed as a coupon'               => array( 'DELETE', "/coupons/{$page_id}" ),
	'an order opened as a coupon'              => array( 'GET', "/coupons/{$order_id}" ),
	'an order edited as a product'             => array( 'PATCH', "/products/{$order_id}", array( 'name' => 'Hijacked' ) ),
	'a page given stock'                       => array( 'PATCH', "/inventory/{$page_id}", array( 'stockQuantity' => 5 ) ),
	'a coupon given stock'                     => array( 'PATCH', "/inventory/{$coupon_id}", array( 'stockQuantity' => 5 ) ),
	'a page given stock in a stock take'       => array(
		'POST',
		'/inventory/batch',
		array(
			'items' => array(
				array(
					'id'            => $page_id,
					'stockQuantity' => 5,
				),
			),
		),
	),
	'a page trashed in a bulk action'          => array(
		'POST',
		'/products/batch',
		array(
			'action' => 'trash',
			'items'  => array( array( 'id' => $page_id ) ),
		),
	),
	'a product given a description as a photo' => array( 'PATCH', "/media/{$product_id}", array( 'alt' => 'Hijacked' ) ),
	'a page given a description as a photo'    => array( 'PATCH', "/media/{$page_id}", array( 'alt' => 'Hijacked' ) ),
);

foreach ( array(
	'A store manager'  => $manager,
	'An administrator' => 1,
) as $who => $person ) {
	foreach ( $wrong_kind as $what => $call ) {
		$answer   = H::rest( $call[0], $call[1], $person, $call[2] ?? array() );
		$answered = $answer['status'];

		// A bulk call answers 200 with each item's own result.
		if ( 200 === $answered && false !== strpos( $call[1], '/batch' ) ) {
			$item     = $answer['data']['results'][0] ?? $answer['data']['items'][0] ?? $answer['data'][0] ?? array();
			$answered = empty( $item['ok'] ) && empty( $item['success'] ) ? 404 : 200;
		}

		H::check( $answered >= 400 && $answered < 500, "{$who} is refused {$what}", $answer['status'] . ' ' . wp_json_encode( $answer['body'] ) );
	}
}

clean_post_cache( $page_id );
clean_post_cache( $coupon_id );
clean_post_cache( $product_id );

H::same( array( 'About us', 'publish', '' ), array( get_the_title( $page_id ), get_post_status( $page_id ), (string) get_post_meta( $page_id, '_stock', true ) ), 'The page is exactly as it was' );
H::same( array( 'routecheck', 'publish', '5' ), array( get_the_title( $coupon_id ), get_post_status( $coupon_id ), (string) ( new WC_Coupon( $coupon_id ) )->get_amount() ), 'The coupon is exactly as it was' );
$variation_after = wc_get_product( $variation_b );
$order_after     = wc_get_order( $order_id );

H::same( array( '15', $variable_ids[1][0] ), $variation_after ? array( $variation_after->get_regular_price(), $variation_after->get_parent_id() ) : 'deleted', "The other product's variation is exactly as it was" );
H::same( '', (string) get_post_meta( $product_id, '_wp_attachment_image_alt', true ), 'The product was not given a photo description' );
H::same( 'processing', $order_after ? $order_after->get_status() : 'deleted', 'The order is exactly as it was' );

// ---- Photos belong to whoever uploaded them -----------------------------------

$others = H::rest( 'PATCH', "/media/{$admins_photo}", $manager, array( 'alt' => 'Changed by the store manager' ) );
H::same( 403, $others['status'], "A store manager cannot describe somebody else's photo" );
H::same( '', (string) get_post_meta( $admins_photo, '_wp_attachment_image_alt', true ), "Somebody else's photo keeps its description" );

$own = H::rest( 'PATCH', "/media/{$own_photo}", $manager, array( 'alt' => 'A mug on a shelf' ) );
H::same( 200, $own['status'], 'A store manager can describe their own photo' );
H::same( 'A mug on a shelf', (string) get_post_meta( $own_photo, '_wp_attachment_image_alt', true ), 'The description is stored' );

$library = H::rest( 'GET', '/media', $manager );
H::same( 200, $library['status'], 'The photo library opens' );

// ---- A crafted body cannot reach an account's role or another account ---------

$admin_before = array( get_user_meta( 1, 'first_name', true ), ( new WP_User( 1 ) )->user_email );
$crafted      = H::rest(
	'PATCH',
	'/profile',
	$manager,
	array(
		'firstName'    => 'Sam',
		'role'         => 'administrator',
		'roles'        => array( 'administrator' ),
		'capabilities' => array( 'manage_options' => true ),
		'allcaps'      => array( 'manage_options' => true ),
		'ID'           => 1,
		'id'           => 1,
		'user_login'   => 'admin',
		'user_pass'    => 'taken-over',
		'meta'         => array( 'wp_capabilities' => array( 'administrator' => true ) ),
	)
);

$manager_user = new WP_User( $manager );
$admin_user   = new WP_User( 1 );

H::same( 200, $crafted['status'], 'A profile save with extra keys saves what it may', $crafted['body'] );
H::same( 'Sam', $manager_user->first_name, 'The first name is saved' );
H::same( array( 'kzsm_store_manager' ), array_values( $manager_user->roles ), 'The role is unchanged' );
H::check( ! user_can( $manager, 'manage_options' ) && ! user_can( $manager, 'promote_users' ), 'No capability was gained' );
H::check( ! wp_check_password( 'taken-over', $manager_user->user_pass, $manager ) && ! wp_check_password( 'taken-over', $admin_user->user_pass, 1 ), 'No password was set by it' );
H::same( $admin_before, array( get_user_meta( 1, 'first_name', true ), $admin_user->user_email ), "The administrator's account is untouched" );

// ---- A crafted coupon body cannot reach what WooCommerce counts ----------------

$coupon_before = H::rest( 'GET', "/coupons/{$coupon_id}", $manager );
$coupon_edit   = H::rest(
	'PATCH',
	"/coupons/{$coupon_id}",
	$manager,
	array(
		'version'     => $coupon_before['data']['version'] ?? '',
		'amount'      => '6',
		'usageCount'  => 0,
		'usage_count' => 0,
		'usedBy'      => array( 'someone@example.test' ),
		'used_by'     => array( 'someone@example.test' ),
		'dateCreated' => '2001-01-01',
		'author'      => 1,
		'post_author' => 1,
		'status'      => 'draft',
		'metaData'    => array(
			array(
				'key'   => 'injected',
				'value' => 'yes',
			),
		),
	)
);

$stored_coupon = new WC_Coupon( $coupon_id );

H::same( 200, $coupon_edit['status'], 'A coupon save with extra keys saves what it may', $coupon_edit['body'] );
H::same( '6', (string) $stored_coupon->get_amount(), 'The amount is saved' );
H::same( array( 0, array() ), array( $stored_coupon->get_usage_count(), $stored_coupon->get_used_by() ), 'Its usage is untouched' );
H::same( '', (string) get_post_meta( $coupon_id, 'injected', true ), 'Arbitrary metadata cannot be written to a coupon' );
H::same( 'publish', get_post_status( $coupon_id ), 'Its status cannot be set by an edit' );

H::finish();
