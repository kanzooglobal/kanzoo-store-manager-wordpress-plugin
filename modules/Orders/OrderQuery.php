<?php
/**
 * Order queries.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Orders;

defined( 'ABSPATH' ) || exit;

/**
 * Finds orders, the same way whichever engine is storing them.
 *
 * This class exists to use WooCommerce's documented surface and nothing else.
 * With High-Performance Order Storage on, an order is a row in its own table
 * and the posts table holds nothing; with it off, an order is a post. Anything
 * that reaches for `post__in`, `meta_query` or `WP_Query` works perfectly on
 * one engine and silently returns nothing on the other, which is the worst
 * possible failure: the screen looks fine and the store looks empty.
 *
 * So there are exactly two paths, and both go through interfaces WooCommerce
 * guarantees on both engines:
 *
 * Without a search, `wc_get_orders( [ 'paginate' => true ] )` — the data store
 * implements `query()` on both engines and returns the same `{orders, total}`
 * shape from each.
 *
 * With a search, ids first and everything else here. On posts that is
 * `search_orders()` on the order data store, part of
 * `WC_Order_Data_Store_Interface`. On the order tables `search_orders()` is
 * only `wc_get_orders()` with a search term and no limit, so it quietly stops
 * at WooCommerce's default page of ten; there the same query is made with the
 * limit, statuses and dates this class needs. Either way the result is ids and
 * nothing else, so the filtering, ordering and paging that a query would
 * normally do has to happen here. That is why searching is capped: the
 * alternative is loading every order that matched a common word.
 */
final class OrderQuery {

	/**
	 * Orderings this screen offers.
	 *
	 * @var array<int, string>
	 */
	public const ORDER_BY = array( 'date', 'total', 'status' );

	/**
	 * Most orders a search will consider.
	 *
	 * A search returns only ids, so everything past this point would have to
	 * be loaded to be sorted or counted. A shopkeeper looking up an order does
	 * not page through five hundred matches; they search again for something
	 * narrower, and the screen says so rather than pretending the list is
	 * complete.
	 */
	public const MAX_SEARCH_RESULTS = 500;

	/**
	 * Statuses whose orders this portal never lists or opens.
	 *
	 * A trashed order is on its way out, and a checkout draft is a basket the
	 * block checkout is still filling in, not an order anybody placed.
	 * wp-admin keeps both out of its list of orders, and a shopkeeper has
	 * nothing to do with either: moving one to processing would turn it into
	 * an order nobody paid for.
	 *
	 * @var array<int, string>
	 */
	public const HIDDEN_STATUSES = array( 'trash', 'checkout-draft' );

	/**
	 * Presenter.
	 *
	 * @var OrderPresenter
	 */
	private OrderPresenter $presenter;

	/**
	 * Constructor.
	 *
	 * @param OrderPresenter $presenter Presenter.
	 */
	public function __construct( OrderPresenter $presenter ) {
		$this->presenter = $presenter;
	}

	/**
	 * Run a query.
	 *
	 * @param array<string, mixed> $args `page`, `per_page`, `search`, `status`,
	 *                                   `from`, `to`, `orderby`, `order`.
	 *
	 * @return array{items: array<int, array<string, mixed>>, total: int, page: int, per_page: int, truncated: bool}
	 */
	public function run( array $args = array() ): array {
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$per_page = max( 1, min( 100, (int) ( $args['per_page'] ?? 20 ) ) );
		$search   = trim( (string) ( $args['search'] ?? '' ) );

		$result = '' === $search
			? $this->by_filters( $args, $page, $per_page )
			: $this->by_search( $search, $args, $page, $per_page );

		/*
		 * A page past the end reports nothing and would strand the screen on an
		 * empty state with no pager to get back, so the first page is served
		 * instead and the response says which page it actually is.
		 */
		if ( array() === $result['items'] && $result['total'] > 0 && $page > 1 ) {
			$page   = 1;
			$result = '' === $search
				? $this->by_filters( $args, $page, $per_page )
				: $this->by_search( $search, $args, $page, $per_page );
		}

		return array(
			'items'     => $result['items'],
			'total'     => $result['total'],
			'page'      => $page,
			'per_page'  => $per_page,
			'truncated' => $result['truncated'],
		);
	}

	/**
	 * The ordinary path: let WooCommerce query and page.
	 *
	 * @param array<string, mixed> $args     Request arguments.
	 * @param int                  $page     Page number.
	 * @param int                  $per_page Page size.
	 *
	 * @return array{items: array<int, array<string, mixed>>, total: int, truncated: bool}
	 */
	private function by_filters( array $args, int $page, int $per_page ): array {
		$query_args = array(
			'limit'    => $per_page,
			'page'     => $page,
			'paginate' => true,
			'type'     => 'shop_order',
			'orderby'  => $this->orderby( $args ),
			'order'    => $this->order( $args ),
		);

		$status = $this->statuses( $args );

		if ( array() !== $status ) {
			$query_args['status'] = $status;
		}

		$this->apply_dates( $query_args, $args );

		$result = wc_get_orders( $query_args );

		$orders = is_object( $result ) && isset( $result->orders ) ? (array) $result->orders : array();
		$total  = is_object( $result ) && isset( $result->total ) ? (int) $result->total : count( $orders );

		return array(
			'items'     => $this->present( $orders ),
			'total'     => $total,
			'truncated' => false,
		);
	}

	/**
	 * The search path: ids from the data store, everything else here.
	 *
	 * @param string               $search   Search term.
	 * @param array<string, mixed> $args     Request arguments.
	 * @param int                  $page     Page number.
	 * @param int                  $per_page Page size.
	 *
	 * @return array{items: array<int, array<string, mixed>>, total: int, truncated: bool}
	 */
	private function by_search( string $search, array $args, int $page, int $per_page ): array {
		$ids = $this->search_ids( $search, $args );

		$truncated = count( $ids ) > self::MAX_SEARCH_RESULTS;
		$ids       = array_slice( array_values( array_unique( array_map( 'intval', $ids ) ) ), 0, self::MAX_SEARCH_RESULTS );

		$statuses = $this->statuses( $args );
		$from     = $this->date_bound( $args, 'from' );
		$to       = $this->date_bound( $args, 'to' );
		$matches  = array();

		foreach ( $ids as $id ) {
			$order = wc_get_order( $id );

			/*
			 * Refunds and other order types share the id space, and
			 * search_orders() does not distinguish them. A refund is not an
			 * order a shopkeeper opens from this screen.
			 */
			if ( ! $order instanceof \WC_Order || 'shop_order' !== $order->get_type() ) {
				continue;
			}

			/*
			 * The posts engine's search looks at every order whatever its
			 * status, the trash included, so the statuses a list may show are
			 * applied here even when nobody filtered by one.
			 */
			if ( array() !== $statuses && ! in_array( 'wc-' . $order->get_status(), $statuses, true ) ) {
				continue;
			}

			$created = $order->get_date_created();
			$stamp   = $created ? $created->getTimestamp() : 0;

			if ( null !== $from && $stamp < $from ) {
				continue;
			}

			if ( null !== $to && $stamp > $to ) {
				continue;
			}

			$matches[] = $order;
		}

		$this->sort( $matches, $args );

		return array(
			'items'     => $this->present( array_slice( $matches, ( $page - 1 ) * $per_page, $per_page ) ),
			'total'     => count( $matches ),
			'truncated' => $truncated,
		);
	}

	/**
	 * The ids of the orders a search matches, newest first.
	 *
	 * @param string               $search Search term.
	 * @param array<string, mixed> $args   Request arguments.
	 *
	 * @return array<int, mixed>
	 */
	private function search_ids( string $search, array $args ): array {
		if ( ! self::order_tables_in_use() ) {
			$ids = array_map( 'intval', (array) \WC_Data_Store::load( 'order' )->search_orders( $search ) );

			/*
			 * The posts engine's search has no order of its own: it returns
			 * ids in whatever order its queries found them, which for a
			 * broad search tends to be oldest first, so the cap would keep
			 * old orders and drop last week's. Post ids only ever grow, so
			 * the highest are the orders placed most recently.
			 */
			rsort( $ids, SORT_NUMERIC );

			return $ids;
		}

		/*
		 * One more than the cap, so the screen can tell a search that found
		 * exactly the cap from one that found more, and newest first, so what
		 * falls past the cap is the oldest. The statuses and dates asked for
		 * go into the query too, so the cap counts only orders the list could
		 * show: a search for a common word narrowed to on-hold orders then
		 * finds the on-hold ones, however many others match the word.
		 */
		$query_args = array(
			's'       => $search,
			'type'    => 'shop_order',
			'return'  => 'ids',
			'limit'   => self::MAX_SEARCH_RESULTS + 1,
			'orderby' => 'date',
			'order'   => 'DESC',
		);

		$statuses = $this->statuses( $args );

		if ( array() !== $statuses ) {
			$query_args['status'] = $statuses;
		}

		$this->apply_dates( $query_args, $args );

		$ids = wc_get_orders( $query_args );

		/**
		 * WooCommerce's own filter on an order-table search, applied here as
		 * search_orders() would, so a plugin that adds matches to an order
		 * search — by tracking number, say — still adds them in the portal.
		 *
		 * @param array<int, int> $ids    Matching order ids.
		 * @param string          $search Search term.
		 */
		return (array) apply_filters( 'woocommerce_cot_shop_order_search_results', (array) $ids, $search ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook, fired as WooCommerce fires it.
	}

	/**
	 * Whether WooCommerce's order tables, rather than posts, hold the orders.
	 *
	 * Asked of WooCommerce rather than inferred, and false on a WooCommerce too
	 * old to have the tables at all.
	 */
	private static function order_tables_in_use(): bool {
		return class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	/**
	 * Sort matched orders the way the query would have.
	 *
	 * @param array<int, \WC_Order> $orders Orders, sorted in place.
	 * @param array<string, mixed>  $args   Request arguments.
	 */
	private function sort( array &$orders, array $args ): void {
		$orderby   = $this->orderby( $args );
		$direction = 'ASC' === $this->order( $args ) ? 1 : -1;

		usort(
			$orders,
			static function ( \WC_Order $a, \WC_Order $b ) use ( $orderby, $direction ): int {
				if ( 'total' === $orderby ) {
					return $direction * ( (float) $a->get_total() <=> (float) $b->get_total() );
				}

				if ( 'status' === $orderby ) {
					return $direction * strcmp( $a->get_status(), $b->get_status() );
				}

				$left  = $a->get_date_created();
				$right = $b->get_date_created();

				return $direction * ( ( $left ? $left->getTimestamp() : 0 ) <=> ( $right ? $right->getTimestamp() : 0 ) );
			}
		);
	}

	/**
	 * Present a list of orders, skipping anything that is not one.
	 *
	 * @param array<int, mixed> $orders Orders.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function present( array $orders ): array {
		$items = array();

		foreach ( $orders as $order ) {
			if ( $order instanceof \WC_Order ) {
				$items[] = $this->presenter->row( $order );
			}
		}

		return $items;
	}

	/**
	 * Every status a list of orders may show, prefixed as WooCommerce stores
	 * them: WooCommerce's own list, less the hidden ones.
	 *
	 * Lists pass this to WooCommerce rather than relying on each engine's
	 * default, because the defaults differ: the posts engine's includes
	 * checkout drafts.
	 *
	 * @return array<int, string>
	 */
	public static function listed_statuses(): array {
		$known = function_exists( 'wc_get_order_statuses' ) ? array_keys( (array) wc_get_order_statuses() ) : array();

		return array_values(
			array_diff(
				$known,
				array_map(
					static function ( string $status ): string {
						return 'wc-' . $status;
					},
					self::HIDDEN_STATUSES
				)
			)
		);
	}

	/**
	 * The statuses a request may see: the one asked for, when a list may show
	 * it, and otherwise every one a list may show.
	 *
	 * @param array<string, mixed> $args Request arguments.
	 *
	 * @return array<int, string>
	 */
	private function statuses( array $args ): array {
		$listed    = self::listed_statuses();
		$requested = trim( (string) ( $args['status'] ?? '' ) );
		$key       = 0 === strpos( $requested, 'wc-' ) ? $requested : 'wc-' . $requested;

		return '' !== $requested && in_array( $key, $listed, true ) ? array( $key ) : $listed;
	}

	/**
	 * Add the date range to a query, in WooCommerce's own notation.
	 *
	 * @param array<string, mixed> $query_args Query arguments, modified in place.
	 * @param array<string, mixed> $args       Request arguments.
	 */
	private function apply_dates( array &$query_args, array $args ): void {
		$from = $this->date_bound( $args, 'from' );
		$to   = $this->date_bound( $args, 'to' );

		if ( null !== $from && null !== $to ) {
			$query_args['date_created'] = $from . '...' . $to;

			return;
		}

		if ( null !== $from ) {
			$query_args['date_created'] = '>=' . $from;
		} elseif ( null !== $to ) {
			$query_args['date_created'] = '<=' . $to;
		}
	}

	/**
	 * One end of the date range as a timestamp, or null.
	 *
	 * The day is taken in the store's own timezone, because "orders from the
	 * 3rd" means the shopkeeper's 3rd, not UTC's.
	 *
	 * @param array<string, mixed> $args Request arguments.
	 * @param string               $key  Either `from` or `to`.
	 */
	private function date_bound( array $args, string $key ): ?int {
		$value = trim( (string) ( $args[ $key ] ?? '' ) );

		if ( '' === $value || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return null;
		}

		$time     = 'from' === $key ? ' 00:00:00' : ' 23:59:59';
		$timezone = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );

		try {
			$date = new \DateTimeImmutable( $value . $time, $timezone );
		} catch ( \Exception $exception ) {
			return null;
		}

		return $date->getTimestamp();
	}

	/**
	 * The ordering field a request asked for.
	 *
	 * @param array<string, mixed> $args Request arguments.
	 */
	private function orderby( array $args ): string {
		$requested = (string) ( $args['orderby'] ?? 'date' );

		return in_array( $requested, self::ORDER_BY, true ) ? $requested : 'date';
	}

	/**
	 * The ordering direction a request asked for.
	 *
	 * @param array<string, mixed> $args Request arguments.
	 */
	private function order( array $args ): string {
		return 'ASC' === strtoupper( (string) ( $args['order'] ?? 'DESC' ) ) ? 'ASC' : 'DESC';
	}
}
