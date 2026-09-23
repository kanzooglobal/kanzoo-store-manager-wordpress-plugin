<?php
/**
 * Dashboard data.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Dashboard;

use Kanzoo\StoreManager\Modules\Orders\OrderQuery;
use Kanzoo\StoreManager\Modules\Reports\DateRange;
use Kanzoo\StoreManager\Modules\Reports\ReportsPresenter;
use Kanzoo\StoreManager\Modules\Reports\ReportsQuery;
use Kanzoo\StoreManager\Permissions;
use Kanzoo\StoreManager\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the store snapshot shown on the dashboard.
 *
 * Every number here is read from WooCommerce. Nothing is estimated, projected
 * or invented; if a figure cannot be produced reliably it is not shown.
 *
 * Inventory figures are never cached. A store manager acting on a stock alert
 * must be acting on the live number, not on a number from a minute ago.
 */
final class DashboardService {

	/**
	 * The complete dashboard payload.
	 *
	 * @param int $alert_limit How many inventory alerts to return.
	 * @param int $order_limit How many recent orders to return.
	 *
	 * @return array<string, mixed>
	 */
	public function snapshot( int $alert_limit = 5, int $order_limit = 5 ): array {
		$low_stock    = $this->count_low_stock();
		$out_of_stock = $this->count_out_of_stock();

		return array(
			'stats'           => array(
				'products'       => $this->count_published_products(),
				'ordersToFulfil' => $this->count_orders_to_fulfil(),
				'lowStock'       => $low_stock,
				'outOfStock'     => $out_of_stock,
			),
			'revenue'         => $this->revenue(),
			'recentOrders'    => Permissions::can( 'orders.read' ) ? $this->recent_orders( $order_limit ) : array(),
			'inventoryAlerts' => Permissions::can( 'inventory.read' ) ? $this->inventory_alerts( $alert_limit ) : array(),
			'canSeeOrders'    => Permissions::can( 'orders.read' ),
			'canSeeInventory' => Permissions::can( 'inventory.read' ),
		);
	}

	/**
	 * The last thirty days of trading, or null.
	 *
	 * Null in three cases, each of which means the dashboard simply does not
	 * show the section rather than showing it empty: the reports section is
	 * switched off, this person may not see revenue, or WooCommerce has no
	 * reporting data to read.
	 *
	 * @return array<string, mixed>|null
	 */
	private function revenue(): ?array {
		if ( ! array_key_exists( 'reports', Plugin::instance()->modules()->available() ) ) {
			return null;
		}

		$reports = new ReportsQuery();

		if ( ! $reports->is_available() ) {
			return null;
		}

		$range   = DateRange::resolve( 'last_30_days' );
		$revenue = $reports->revenue( $range );

		if ( null === $revenue ) {
			return null;
		}

		$comparison = $range->previous();

		return ( new ReportsPresenter() )->headline(
			$range,
			$comparison,
			$revenue,
			$reports->totals_only( $comparison )
		);
	}

	/**
	 * Number of published products.
	 */
	public function count_published_products(): int {
		$counts = wp_count_posts( 'product' );

		return isset( $counts->publish ) ? (int) $counts->publish : 0;
	}

	/**
	 * Orders that are waiting on the store: processing or on hold.
	 *
	 * Read through `wc_get_orders()` so it is correct under both the legacy
	 * post storage and High-Performance Order Storage.
	 */
	public function count_orders_to_fulfil(): int {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return 0;
		}

		$results = wc_get_orders(
			array(
				'type'     => 'shop_order',
				'status'   => array( 'wc-processing', 'wc-on-hold' ),
				'limit'    => 1,
				'paginate' => true,
				'return'   => 'ids',
			)
		);

		return is_object( $results ) && isset( $results->total ) ? (int) $results->total : 0;
	}

	/**
	 * The most recent orders.
	 *
	 * @param int $limit Maximum orders to return.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function recent_orders( int $limit = 5 ): array {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}

		$args = array(
			'type'    => 'shop_order',
			'limit'   => max( 1, min( 20, $limit ) ),
			'orderby' => 'date',
			'order'   => 'DESC',
		);

		// The same orders the Orders screen lists: a checkout draft or a
		// trashed order is not one to open from here.
		$statuses = OrderQuery::listed_statuses();

		if ( array() !== $statuses ) {
			$args['status'] = $statuses;
		}

		$orders = wc_get_orders( $args );

		$rows = array();

		foreach ( (array) $orders as $order ) {
			if ( ! $order instanceof \WC_Order ) {
				continue;
			}

			$created = $order->get_date_created();

			$rows[] = array(
				'id'          => $order->get_id(),
				'number'      => $order->get_order_number(),
				'customer'    => $this->customer_label( $order ),
				'date'        => $created ? $created->date( 'c' ) : '',
				'total'       => (float) $order->get_total(),
				'status'      => $order->get_status(),
				'statusLabel' => $this->status_label( $order->get_status() ),
			);
		}

		return $rows;
	}

	/**
	 * Products and variations that need restocking.
	 *
	 * @param int $limit Maximum alerts to return.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function inventory_alerts( int $limit = 5 ): array {
		$limit = max( 1, min( 50, $limit ) );

		$ids = array_merge(
			$this->stock_alert_ids( 'outofstock', $limit ),
			$this->stock_alert_ids( 'low', $limit )
		);

		$ids  = array_slice( array_values( array_unique( $ids ) ), 0, $limit );
		$rows = array();

		if ( array() === $ids ) {
			return $rows;
		}

		/*
		 * Prime the post and meta caches in one pass. Without this, loading a
		 * handful of products below costs two queries each.
		 */
		_prime_post_caches( $ids, false, true );

		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );

			if ( ! $product instanceof \WC_Product ) {
				continue;
			}

			$quantity = $product->get_stock_quantity();

			$rows[] = array(
				'id'       => $product->get_id(),
				'parentId' => $product->get_parent_id(),
				'name'     => $this->product_label( $product ),
				'sku'      => $product->get_sku(),
				'quantity' => null === $quantity ? null : (int) $quantity,
				'status'   => $product->get_stock_status(),
				'image'    => $this->thumbnail_url( $product ),
				'severity' => 'outofstock' === $product->get_stock_status() ? 'out' : 'low',
			);
		}

		usort(
			$rows,
			static function ( array $a, array $b ): int {
				if ( $a['severity'] !== $b['severity'] ) {
					return 'out' === $a['severity'] ? -1 : 1;
				}

				return ( $a['quantity'] ?? 0 ) <=> ( $b['quantity'] ?? 0 );
			}
		);

		return $rows;
	}

	/**
	 * Count products and variations that are out of stock.
	 */
	public function count_out_of_stock(): int {
		return $this->stock_alert_count( 'outofstock' );
	}

	/**
	 * Count products and variations at or below their low-stock threshold.
	 */
	public function count_low_stock(): int {
		return $this->stock_alert_count( 'low' );
	}

	/**
	 * Count stock alerts of a kind.
	 *
	 * @param string $kind Either `outofstock` or `low`.
	 */
	private function stock_alert_count( string $kind ): int {
		global $wpdb;

		if ( ! isset( $wpdb->wc_product_meta_lookup ) ) {
			return $this->count_out_of_stock_fallback( $kind );
		}

		list( $where, $args ) = $this->stock_alert_from_where( $kind );

		$sql = 'SELECT COUNT(*) ' . $where;

		if ( array() !== $args ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is built from constants; every variable is bound here.
			$sql = $wpdb->prepare( $sql, $args );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared above; inventory figures are deliberately never cached.
		return (int) $wpdb->get_var( $sql );
	}

	/**
	 * Fetch ids for stock alerts of a kind.
	 *
	 * @param string $kind  Either `outofstock` or `low`.
	 * @param int    $limit Maximum ids.
	 *
	 * @return array<int, int>
	 */
	private function stock_alert_ids( string $kind, int $limit ): array {
		global $wpdb;

		if ( ! isset( $wpdb->wc_product_meta_lookup ) ) {
			return array();
		}

		list( $where, $args ) = $this->stock_alert_from_where( $kind );

		$order  = 'outofstock' === $kind ? 'p.post_modified DESC' : 'lookup.stock_quantity ASC';
		$args[] = $limit;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $where and $order are built from constants; every variable is bound here.
		$sql = $wpdb->prepare( 'SELECT lookup.product_id ' . $where . ' ORDER BY ' . $order . ' LIMIT %d', $args );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared above; inventory figures are deliberately never cached.
		$ids = $wpdb->get_col( $sql );

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * The FROM/WHERE clause for a stock alert query, with its bound arguments.
	 *
	 * Reads WooCommerce's own product lookup table, which carries one row per
	 * product and per variation and is indexed for exactly this question.
	 * Variations are included only when their parent product is published, so
	 * draft products do not raise alerts.
	 *
	 * Each alert is counted once, on the row that holds the stock. WooCommerce
	 * also gives a product whose stock is on its variations an availability of
	 * its own — out of stock once they all are — and gives a variation drawing
	 * on its product's stock the product's availability. Counted as they come,
	 * one product with three sold-out sizes was four alerts. The row that
	 * repeats another is the one with no quantity of its own: a product with
	 * variations that is not counting stock, or a variation whose product is.
	 *
	 * @param string $kind Either `outofstock` or `low`.
	 *
	 * @return array{0: string, 1: array<int, int>}
	 */
	private function stock_alert_from_where( string $kind ): array {
		global $wpdb;

		$from = "FROM {$wpdb->wc_product_meta_lookup} lookup
			INNER JOIN {$wpdb->posts} p ON p.ID = lookup.product_id
			LEFT JOIN {$wpdb->posts} parent ON parent.ID = p.post_parent
			LEFT JOIN {$wpdb->wc_product_meta_lookup} parent_lookup ON parent_lookup.product_id = p.post_parent
			LEFT JOIN {$wpdb->postmeta} threshold
				ON threshold.post_id = lookup.product_id AND threshold.meta_key = '_low_stock_amount'
			LEFT JOIN {$wpdb->postmeta} parent_threshold
				ON parent_threshold.post_id = p.post_parent AND parent_threshold.meta_key = '_low_stock_amount'
			WHERE (
				( p.post_type = 'product' AND p.post_status IN ( 'publish', 'private' ) )
				OR ( p.post_type = 'product_variation' AND parent.post_status IN ( 'publish', 'private' ) )
			)
			AND NOT (
				lookup.stock_quantity IS NULL
				AND p.post_type = 'product'
				AND EXISTS (
					SELECT 1 FROM {$wpdb->posts} child
					WHERE child.post_parent = p.ID AND child.post_type = 'product_variation'
				)
			)
			AND NOT (
				lookup.stock_quantity IS NULL
				AND p.post_type = 'product_variation'
				AND parent_lookup.stock_quantity IS NOT NULL
			)";

		if ( 'outofstock' === $kind ) {
			return array( $from . " AND lookup.stock_status = 'outofstock'", array() );
		}

		/*
		 * A product may carry its own low-stock threshold; a variation without
		 * one takes its product's, and failing both the site-wide threshold
		 * applies, as wc_get_low_stock_amount() resolves it. COALESCE resolves
		 * that per row so the whole question stays a single indexed query.
		 */
		$where = $from . " AND lookup.stock_status = 'instock'
			AND lookup.stock_quantity IS NOT NULL
			AND lookup.stock_quantity > 0
			AND lookup.stock_quantity <= CAST( COALESCE( NULLIF( threshold.meta_value, '' ), NULLIF( parent_threshold.meta_value, '' ), %d ) AS SIGNED )";

		return array( $where, array( $this->global_low_stock_threshold() ) );
	}

	/**
	 * Count out-of-stock parent products when the lookup table is unavailable.
	 *
	 * @param string $kind Either `outofstock` or `low`.
	 */
	private function count_out_of_stock_fallback( string $kind ): int {
		if ( 'outofstock' !== $kind || ! function_exists( 'wc_get_products' ) ) {
			return 0;
		}

		$results = wc_get_products(
			array(
				'status'       => array( 'publish', 'private' ),
				'stock_status' => 'outofstock',
				'limit'        => 1,
				'paginate'     => true,
				'return'       => 'ids',
			)
		);

		return is_object( $results ) && isset( $results->total ) ? (int) $results->total : 0;
	}

	/**
	 * The site-wide low-stock threshold.
	 */
	private function global_low_stock_threshold(): int {
		$threshold = get_option( 'woocommerce_notify_low_stock_amount', 2 );

		return max( 0, (int) $threshold );
	}

	/**
	 * A readable customer name for an order.
	 *
	 * @param \WC_Order $order Order.
	 */
	private function customer_label( \WC_Order $order ): string {
		$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );

		if ( '' !== $name ) {
			return $name;
		}

		$company = trim( $order->get_billing_company() );

		if ( '' !== $company ) {
			return $company;
		}

		return __( 'Guest', 'kanzoo-store-manager' );
	}

	/**
	 * A readable order status label.
	 *
	 * @param string $status Order status slug without the `wc-` prefix.
	 */
	private function status_label( string $status ): string {
		$statuses = function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : array();
		$key      = 0 === strpos( $status, 'wc-' ) ? $status : 'wc-' . $status;

		return isset( $statuses[ $key ] ) ? (string) $statuses[ $key ] : ucfirst( str_replace( '-', ' ', $status ) );
	}

	/**
	 * A readable product name, including variation attributes.
	 *
	 * @param \WC_Product $product Product or variation.
	 */
	private function product_label( \WC_Product $product ): string {
		if ( $product instanceof \WC_Product_Variation ) {
			$attributes = wc_get_formatted_variation( $product, true, false );
			$name       = $product->get_title();

			return '' !== $attributes ? $name . ' — ' . $attributes : $name;
		}

		return $product->get_name();
	}

	/**
	 * A small thumbnail URL for a product, or an empty string.
	 *
	 * @param \WC_Product $product Product or variation.
	 */
	private function thumbnail_url( \WC_Product $product ): string {
		$image_id = (int) $product->get_image_id();

		if ( $image_id <= 0 && $product->get_parent_id() ) {
			$parent = wc_get_product( $product->get_parent_id() );

			if ( $parent instanceof \WC_Product ) {
				$image_id = (int) $parent->get_image_id();
			}
		}

		if ( $image_id <= 0 ) {
			return '';
		}

		$src = wp_get_attachment_image_src( $image_id, 'thumbnail' );

		return is_array( $src ) && isset( $src[0] ) ? (string) $src[0] : '';
	}
}
