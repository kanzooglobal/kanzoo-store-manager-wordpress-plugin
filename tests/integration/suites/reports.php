<?php
/**
 * Reports and the dashboard on a real store, against WooCommerce's own
 * analytics tables once they have been filled.
 *
 * @package Kanzoo\StoreManager
 */

// No strict_types: WP-CLI's eval-file runs this through eval().

require dirname( __DIR__ ) . '/harness.php';

use Kanzoo\StoreManager\Tests\Integration\Harness as H;

H::begin( 'reports' );

$manager = H::manager();

// ---- Before WooCommerce has counted today's orders ----------------------------

// WooCommerce 10 and later fill their analytics tables in scheduled batches
// on a new store, so an order can exist for hours before any report counts
// it. The portal must say so rather than show a partial total as a whole one.
$fresh = wc_create_order();
$fresh->add_product( wc_get_product( (int) get_option( 'kzsm_it_lamp' ) ), 1 );
$fresh->calculate_totals();
$fresh->payment_complete();

$sync    = 'Automattic\WooCommerce\Admin\ReportsSync';
$waiting = (int) ( $sync::get_import_totals( false, true )['orders'] ?? 0 );

delete_transient( 'kzsm_reports_backlog' );
$early = H::rest( 'GET', '/reports', $manager, array(), array( 'range' => 'today' ) );

H::same( 200, $early['status'], 'The reports screen opens before WooCommerce has counted the orders' );
if ( 0 === $waiting ) {
	// The portal relays WooCommerce's own count, and with none waiting there
	// is no notice to check.
	H::skip( 'Some orders are still waiting to be counted', 'WooCommerce ' . WC()->version . ' reports none waiting' );
} else {
	H::check( true, 'Some orders are still waiting to be counted' );
}
H::same( $waiting, (int) ( $early['data']['availability']['pending'] ?? -1 ), 'It says how many orders the figures do not include yet' );

// Whether those orders are a backlog or simply waiting for WooCommerce's next
// scheduled update depends on the WooCommerce version and its settings.
// WooCommerce is asked itself where its answer is public (11.0 and later);
// before that the portal reads it from WooCommerce's options, and the options
// say what WooCommerce does.
$scheduler = 'Automattic\\WooCommerce\\Internal\\Admin\\Schedulers\\OrdersScheduler';
$minutes   = 0;

if ( is_callable( array( $scheduler, 'is_scheduled_import_enabled' ) ) ) {
	$minutes = $scheduler::is_scheduled_import_enabled() ? max( 1, (int) round( $scheduler::get_import_interval() / MINUTE_IN_SECONDS ) ) : 0;
} elseif ( 'yes' === get_option( 'woocommerce_analytics_scheduled_import' ) || 'no' === get_option( 'woocommerce_analytics_immediate_import' ) ) {
	$minutes = 720;
}

H::same( $minutes, (int) ( $early['data']['availability']['scheduledMinutes'] ?? -1 ), 'It says how often WooCommerce updates its reports, as WooCommerce is set' );

// ---- Once they are counted -----------------------------------------------------

foreach ( wc_get_orders(
	array(
		'limit'  => -1,
		'return' => 'ids',
		'type'   => 'shop_order',
		'status' => array_keys( wc_get_order_statuses() ),
	)
) as $order_id ) {
	Automattic\WooCommerce\Internal\Admin\Schedulers\OrdersScheduler::import( $order_id );
}

// WooCommerce 9.x fills these tables with a query ending in MySQL's "no limit"
// idiom, LIMIT 0, 18446744073709551615, which the SQLite translator this test
// site runs on rejects. That is the test site, not the store: on MySQL the
// same query is fine. When it happens, the comparison below cannot be made.
global $EZSQL_ERROR;

$sqlite_refused = false;

foreach ( (array) $EZSQL_ERROR as $db_error ) {
	if ( false !== strpos( (string) ( $db_error['error_str'] ?? '' ), 'datatype mismatch' ) ) {
		$sqlite_refused = true;
	}
}

delete_transient( 'kzsm_reports_backlog' );
$report = H::rest( 'GET', '/reports', $manager, array(), array( 'range' => 'today' ) );

H::same( 200, $report['status'], 'The reports screen opens' );

if ( $sqlite_refused ) {
	$why = 'WooCommerce ' . WC()->version . " could not fill its analytics tables on this SQLite test site (its query uses MySQL's LIMIT 0, 18446744073709551615)";

	H::skip( 'It no longer says anything is missing', $why );
	H::skip( 'Net revenue, order count and discounts are the figures WooCommerce Analytics gives', $why );
	H::finish();
}

H::same( 0, (int) ( $report['data']['availability']['pending'] ?? -1 ), 'It no longer says anything is missing' );
H::check( is_array( $report['data']['totals'] ?? null ), 'It has totals', $report['body'] );

// The portal's figures are WooCommerce's own: ask WooCommerce the same question.
$range  = (array) ( $report['data']['range'] ?? array() );
$direct = ( new Automattic\WooCommerce\Admin\API\Reports\Revenue\Query(
	array(
		'after'    => ( new DateTime( (string) ( $range['start'] ?? 'today' ) ) )->format( 'Y-m-d H:i:s' ),
		'before'   => ( new DateTime( (string) ( $range['end'] ?? 'now' ) ) )->format( 'Y-m-d H:i:s' ),
		'interval' => 'day',
		'fields'   => array( 'net_revenue', 'orders_count', 'gross_sales', 'coupons', 'refunds' ),
	)
) )->get_data();

H::check( (int) ( $direct->totals->orders_count ?? 0 ) > 0, 'WooCommerce counts some of today\'s orders', $direct->totals ?? null );
H::same( round( (float) ( $direct->totals->net_revenue ?? -1 ), 2 ), round( (float) ( $report['data']['totals']['netRevenue'] ?? -2 ), 2 ), 'Net revenue is the figure WooCommerce Analytics gives' );
H::same( (int) ( $direct->totals->orders_count ?? -1 ), (int) ( $report['data']['totals']['orders'] ?? -2 ), 'The order count is the one WooCommerce Analytics gives' );
H::same( round( (float) ( $direct->totals->coupons ?? -1 ), 2 ), round( (float) ( $report['data']['totals']['coupons'] ?? -2 ), 2 ), 'Discounts are the figure WooCommerce Analytics gives' );

$products = H::rest( 'GET', '/reports/products', $manager, array(), array( 'range' => 'today' ) );
H::same( 200, $products['status'], 'Product performance opens' );

$dashboard = H::rest( 'GET', '/dashboard', $manager );
H::same( 200, $dashboard['status'], 'The dashboard opens' );

$bad = H::rest(
	'GET',
	'/reports',
	$manager,
	array(),
	array(
		'range' => 'custom',
		'from'  => '2026-13-45',
		'to'    => 'yesterday',
	)
);
H::check( in_array( $bad['status'], array( 400, 422 ), true ), 'A date that does not exist is refused', $bad['status'] );

foreach ( array(
	'a visitor'  => 0,
	'a customer' => H::user( 'customer', 'curious' ),
) as $who => $person ) {
	H::check( in_array( H::rest( 'GET', '/reports', $person )['status'], array( 401, 403 ), true ), "{$who} cannot see reports" );
	H::check( in_array( H::rest( 'GET', '/dashboard', $person )['status'], array( 401, 403 ), true ), "{$who} cannot see the dashboard" );
}

H::finish();
