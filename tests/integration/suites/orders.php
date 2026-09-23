<?php
/**
 * Orders on a real store, in whichever storage the site was built with
 * (HPOS tables or posts; see install.sh).
 *
 * @package Kanzoo\StoreManager
 */

// No strict_types: WP-CLI's eval-file runs this through eval().

require dirname( __DIR__ ) . '/harness.php';

use Automattic\WooCommerce\Utilities\OrderUtil;
use Kanzoo\StoreManager\Tests\Integration\Harness as H;

$kzsm_hpos = OrderUtil::custom_orders_table_usage_is_enabled();

H::begin( 'orders (' . ( $kzsm_hpos ? 'HPOS' : 'posts' ) . ')' );

$manager  = H::manager();
$customer = H::user( 'customer', 'buyer' );

$lamp = new WC_Product_Simple();
$lamp->set_name( 'Brass Lamp' );
$lamp->set_regular_price( '60' );
$lamp->set_manage_stock( true );
$lamp->set_stock_quantity( 10 );
$lamp->set_status( 'publish' );
$lamp_id = $lamp->save();

/**
 * An order as checkout would leave it.
 *
 * @param string $status   Status.
 * @param int    $customer Customer id.
 * @param string $email    Billing email.
 */
function kzsm_it_order( string $status, int $customer, string $email ): WC_Order {
	$order = wc_create_order( array( 'customer_id' => $customer ) );
	$order->add_product( wc_get_product( (int) get_option( 'kzsm_it_lamp' ) ), 2 );
	$order->set_billing_first_name( 'Ada' );
	$order->set_billing_last_name( 'Lovelace' );
	$order->set_billing_email( $email );
	$order->set_billing_address_1( '12 Analytical Row' );
	$order->set_billing_city( 'London' );
	$order->set_billing_country( 'GB' );
	$order->set_payment_method( 'cod' );
	$order->calculate_totals();
	$order->set_status( $status );
	$order->save();

	return $order;
}

update_option( 'kzsm_it_lamp', $lamp_id );

$processing = kzsm_it_order( 'processing', $customer, 'ada@example.test' );
$on_hold    = kzsm_it_order( 'on-hold', $customer, 'ada@example.test' );
$trashed    = kzsm_it_order( 'processing', $customer, 'ada@example.test' );
$draft      = kzsm_it_order( 'checkout-draft', $customer, 'ada@example.test' );

// WooCommerce sets an order's id to 0 on the object it trashes, so keep it first.
$trashed_id = $trashed->get_id();
$trashed->delete( false );

global $wpdb;

$kzsm_in_tables = $kzsm_hpos && (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}wc_orders WHERE id = %d", $processing->get_id() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$kzsm_as_post   = 'shop_order' === get_post_type( $processing->get_id() );

// With HPOS the order's row is in WooCommerce's table. The posts table may
// still hold a placeholder: WooCommerce before 8 kept it as a shop_order post.
H::check( $kzsm_hpos ? $kzsm_in_tables : $kzsm_as_post, 'Orders are stored where the site says they are' );

// ---- The list -----------------------------------------------------------------

$list = H::rest( 'GET', '/orders', $manager, array(), array( 'per_page' => 50 ) );
$ids  = array_map( 'intval', array_column( (array) $list['data'], 'id' ) );

H::same( 200, $list['status'], 'The orders list opens' );
H::check( in_array( $processing->get_id(), $ids, true ) && in_array( $on_hold->get_id(), $ids, true ), 'Both live orders are listed', $ids );
H::check( ! in_array( $trashed_id, $ids, true ), 'A trashed order is not listed' );
H::check( ! in_array( $draft->get_id(), $ids, true ), 'A checkout draft is not listed' );

$filtered = H::rest( 'GET', '/orders', $manager, array(), array( 'status' => 'on-hold' ) );
H::same( array( $on_hold->get_id() ), array_map( 'intval', array_column( (array) $filtered['data'], 'id' ) ), 'The list filters by status' );

$searched = H::rest( 'GET', '/orders', $manager, array(), array( 'search' => 'ada@example.test' ) );

if ( $kzsm_hpos && version_compare( WC()->version, '8.2', '<' ) ) {
	// Before 8.2, when HPOS was still experimental, WooCommerce's own search
	// of its order tables looked only at a few meta keys and item names, not
	// at the billing email. The portal asks WooCommerce, so it finds what
	// WooCommerce's own order screen finds: nothing.
	H::skip( 'The list finds an order by email', 'WooCommerce ' . WC()->version . "'s HPOS search does not look at email addresses" );
} else {
	H::check( in_array( $processing->get_id(), array_map( 'intval', array_column( (array) $searched['data'], 'id' ) ), true ), 'The list finds an order by email', $searched['body'] );
}

// ---- One order ----------------------------------------------------------------

$detail = H::rest( 'GET', "/orders/{$processing->get_id()}", $manager );

H::same( 200, $detail['status'], 'An order opens' );
H::same( 'processing', $detail['data']['status'] ?? null, 'Its status is shown' );
H::same( 1, count( (array) ( $detail['data']['items'] ?? array() ) ), 'Its line is shown' );
H::same( 2, (int) ( $detail['data']['items'][0]['quantity'] ?? 0 ), 'With its quantity' );
H::check( false !== strpos( (string) ( $detail['data']['editUrl'] ?? '' ), $kzsm_hpos ? 'page=wc-orders' : 'post.php' ), 'Its wp-admin link suits the storage in use', $detail['data']['editUrl'] ?? null );

H::same( 404, H::rest( 'GET', "/orders/{$trashed_id}", $manager )['status'], 'A trashed order is not found' );
H::same( 404, H::rest( 'PATCH', "/orders/{$trashed_id}", $manager, array( 'status' => 'processing' ) )['status'], 'A trashed order cannot be moved out of the trash here' );
H::same( 404, H::rest( 'GET', "/orders/{$draft->get_id()}", $manager )['status'], 'A checkout draft is not found' );
H::same( 404, H::rest( 'GET', "/orders/{$lamp_id}", $manager )['status'], 'A product id is not an order' );

// ---- Changing its status ------------------------------------------------------

$version  = (string) ( $detail['data']['version'] ?? '' );
$complete = H::rest(
	'PATCH',
	"/orders/{$processing->get_id()}",
	$manager,
	array(
		'status'  => 'completed',
		'version' => $version,
	)
);

H::same( 200, $complete['status'], 'The order can be completed' );
H::same( 'completed', wc_get_order( $processing->get_id() )->get_status(), 'WooCommerce has it as completed' );

$again = H::rest(
	'PATCH',
	"/orders/{$processing->get_id()}",
	$manager,
	array(
		'status'  => 'on-hold',
		'version' => $version,
	)
);
H::same( 409, $again['status'], 'A status change from a screen opened before the last one is refused' );
H::same( 'completed', wc_get_order( $processing->get_id() )->get_status(), 'The order keeps the newer status' );

$bogus = H::rest(
	'PATCH',
	"/orders/{$on_hold->get_id()}",
	$manager,
	array(
		'status'  => 'shipped-to-mars',
		'version' => (string) ( H::rest( 'GET', "/orders/{$on_hold->get_id()}", $manager )['data']['version'] ?? '' ),
	)
);
H::check( in_array( $bogus['status'], array( 400, 422 ), true ), 'A status WooCommerce does not have is refused', $bogus['status'] );
H::same( 'on-hold', wc_get_order( $on_hold->get_id() )->get_status(), 'The order keeps its status' );

// ---- Notes --------------------------------------------------------------------

$note = H::rest( 'POST', "/orders/{$on_hold->get_id()}/notes", $manager, array( 'note' => 'Packed <b>today</b><script>x</script>' ) );
H::check( in_array( $note['status'], array( 200, 201 ), true ), 'A note can be added', $note['body'] );

$notes = wc_get_order_notes( array( 'order_id' => $on_hold->get_id() ) );
$texts = array_map(
	static function ( $n ) {
		return $n->content;
	},
	$notes
);

H::check( in_array( 'Packed today', $texts, true ), 'The note is stored as plain text, a script and all', $texts );

// ---- Nobody else gets in, including the customer the order belongs to ---------

$people = array(
	'a visitor'                => 0,
	"the order's own customer" => $customer,
	'a subscriber'             => H::user( 'subscriber', 'nosy' ),
);

foreach ( $people as $who => $person ) {
	$read   = H::rest( 'GET', "/orders/{$on_hold->get_id()}", $person );
	$list   = H::rest( 'GET', '/orders', $person );
	$change = H::rest( 'PATCH', "/orders/{$on_hold->get_id()}", $person, array( 'status' => 'cancelled' ) );
	$write  = H::rest( 'POST', "/orders/{$on_hold->get_id()}/notes", $person, array( 'note' => 'hello' ) );

	H::check( in_array( $read['status'], array( 401, 403 ), true ), "{$who} cannot open an order", $read['status'] );
	H::check( in_array( $list['status'], array( 401, 403 ), true ), "{$who} cannot list orders", $list['status'] );
	H::check( in_array( $change['status'], array( 401, 403 ), true ), "{$who} cannot change an order", $change['status'] );
	H::check( in_array( $write['status'], array( 401, 403 ), true ), "{$who} cannot add a note", $write['status'] );
}

H::same( 'on-hold', wc_get_order( $on_hold->get_id() )->get_status(), 'The order nobody else could change is unchanged' );

// ---- Customers are read from orders -------------------------------------------

$customers = H::rest( 'GET', '/customers', $manager );
H::same( 200, $customers['status'], 'The customers list opens' );

H::finish();
