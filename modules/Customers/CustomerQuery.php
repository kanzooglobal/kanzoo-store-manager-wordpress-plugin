<?php
/**
 * Customer queries.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Customers;

use Kanzoo\StoreManager\Modules\Orders\OrderQuery;
use Kanzoo\StoreManager\Support\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Who has bought, how often, and how much.
 *
 * Read from the customer figures WooCommerce already maintains, through the
 * same Analytics surface the reporting screen uses. That is a deliberate
 * constraint rather than a shortcut: a second implementation of "how much has
 * this person spent" would be a second answer, and the client would be shown
 * two different totals for the same customer depending on which screen they
 * opened.
 *
 * It follows that this screen is only as complete as those tables. When
 * WooCommerce has not finished filling them the screen says so, exactly as the
 * reporting screen does, rather than presenting a partial figure as a whole one.
 */
final class CustomerQuery {

	/**
	 * The Analytics customers query, named rather than imported.
	 *
	 * WooCommerce Admin ships it, and a `use` statement for a class that may be
	 * absent is a fatal error at file load rather than a feature that is not
	 * offered.
	 */
	private const CUSTOMERS_QUERY = '\Automattic\WooCommerce\Admin\API\Reports\Customers\Query';

	/**
	 * Orderings this screen offers, mapped to what Analytics calls them.
	 *
	 * @var array<string, string>
	 */
	public const ORDER_BY = array(
		'spent'  => 'total_spend',
		'orders' => 'orders_count',
		'last'   => 'date_last_order',
		'name'   => 'name',
	);

	/**
	 * Presenter.
	 *
	 * @var CustomerPresenter
	 */
	private CustomerPresenter $presenter;

	/**
	 * Constructor.
	 *
	 * @param CustomerPresenter $presenter Presenter.
	 */
	public function __construct( CustomerPresenter $presenter ) {
		$this->presenter = $presenter;
	}

	/**
	 * Whether this site can answer at all.
	 */
	public function is_available(): bool {
		return class_exists( self::CUSTOMERS_QUERY );
	}

	/**
	 * A page of customers.
	 *
	 * @param array<string, mixed> $args `page`, `per_page`, `search`, `orderby`, `order`.
	 *
	 * @return array{items: array<int, array<string, mixed>>, total: int, page: int, per_page: int}|null
	 */
	public function run( array $args ): ?array {
		if ( ! $this->is_available() ) {
			return null;
		}

		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$per_page = max( 1, min( 100, (int) ( $args['per_page'] ?? 20 ) ) );
		$search   = trim( (string) ( $args['search'] ?? '' ) );
		$orderby  = (string) ( $args['orderby'] ?? 'spent' );
		$order    = 'asc' === strtolower( (string) ( $args['order'] ?? 'desc' ) ) ? 'asc' : 'desc';

		$query_args = array(
			'page'     => $page,
			'per_page' => $per_page,
			'orderby'  => self::ORDER_BY[ $orderby ] ?? 'total_spend',
			'order'    => $order,
		);

		if ( '' !== $search ) {
			/*
			 * Analytics searches names and emails through the same field, and
			 * an email is how a shopkeeper actually looks somebody up when a
			 * customer writes in.
			 */
			$query_args['search']   = $search;
			$query_args['searchby'] = 'all';
		}

		$class = self::CUSTOMERS_QUERY;

		try {
			$query = new $class( $query_args );
			$data  = $query->get_data();
		} catch ( \Throwable $exception ) {
			Logger::error(
				'Customer list failed: ' . $exception->getMessage(),
				array( 'exception' => get_class( $exception ) )
			);

			return null;
		}

		if ( is_wp_error( $data ) || ! is_object( $data ) || ! isset( $data->data ) ) {
			return null;
		}

		$items = array();

		foreach ( (array) $data->data as $row ) {
			$items[] = $this->presenter->row( (array) $row );
		}

		return array(
			'items'    => $items,
			'total'    => isset( $data->total ) ? (int) $data->total : count( $items ),
			'page'     => $page,
			'per_page' => $per_page,
		);
	}

	/**
	 * One customer, with the orders behind their figures.
	 *
	 * @param int $customer_id Analytics customer id.
	 *
	 * @return array<string, mixed>|null
	 */
	public function find( int $customer_id ): ?array {
		if ( ! $this->is_available() || $customer_id <= 0 ) {
			return null;
		}

		$class = self::CUSTOMERS_QUERY;

		try {
			$query = new $class(
				array(
					'customers' => array( $customer_id ),
					'per_page'  => 1,
					'page'      => 1,
				)
			);

			$data = $query->get_data();
		} catch ( \Throwable $exception ) {
			Logger::error(
				'Customer lookup failed: ' . $exception->getMessage(),
				array(
					'exception'   => get_class( $exception ),
					'customer_id' => $customer_id,
				)
			);

			return null;
		}

		if ( is_wp_error( $data ) || ! is_object( $data ) || empty( $data->data ) ) {
			return null;
		}

		$row = (array) ( ( (array) $data->data )[0] ?? array() );

		if ( array() === $row ) {
			return null;
		}

		return $this->presenter->detail( $row, $this->orders_for( $row ) );
	}

	/**
	 * The orders behind one customer's figures.
	 *
	 * Read through `wc_get_orders()` rather than the analytics tables, because
	 * this is the same list the orders screen shows and it has to agree with it
	 * — including for an order the analytics tables have not caught up with.
	 *
	 * @param array<string, mixed> $row Analytics customer row.
	 *
	 * @return array<int, \WC_Order>
	 */
	private function orders_for( array $row ): array {
		$user_id = isset( $row['user_id'] ) ? (int) $row['user_id'] : 0;
		$email   = isset( $row['email'] ) ? (string) $row['email'] : '';

		$args = array(
			'limit'   => 20,
			'orderby' => 'date',
			'order'   => 'DESC',
			'type'    => 'shop_order',
		);

		// The same orders the Orders screen lists, so each one opens.
		$statuses = OrderQuery::listed_statuses();

		if ( array() !== $statuses ) {
			$args['status'] = $statuses;
		}

		/*
		 * A registered customer is found by their account; a guest only ever by
		 * the address they checked out with, which is the only thing tying
		 * their orders together.
		 */
		if ( $user_id > 0 ) {
			$args['customer_id'] = $user_id;
		} elseif ( '' !== $email ) {
			$args['billing_email'] = $email;
		} else {
			return array();
		}

		try {
			$orders = wc_get_orders( $args );
		} catch ( \Throwable $exception ) {
			Logger::error(
				'Customer order list failed: ' . $exception->getMessage(),
				array( 'exception' => get_class( $exception ) )
			);

			return array();
		}

		return array_values( array_filter( (array) $orders, static fn ( $order ) => $order instanceof \WC_Order ) );
	}
}
