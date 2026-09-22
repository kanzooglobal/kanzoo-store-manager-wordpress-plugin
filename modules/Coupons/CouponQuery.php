<?php
/**
 * Coupon queries.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Coupons;

defined( 'ABSPATH' ) || exit;

/**
 * Lists coupons.
 *
 * Coupons are posts under both storage engines — High-Performance Order Storage
 * moved orders, not coupons — so `WP_Query` is the right tool here and carries
 * none of the risk it would carry for an order. `perm => editable` is what
 * answers "may this person see it", as it does for products.
 *
 * A coupon's code is its post title, which is why searching is a title search
 * and nothing more: there is no second place a code could be hiding.
 */
final class CouponQuery {

	/**
	 * Orderings this screen offers.
	 *
	 * @var array<int, string>
	 */
	public const ORDER_BY = array( 'code', 'expires', 'usage', 'date' );

	/**
	 * Presenter.
	 *
	 * @var CouponPresenter
	 */
	private CouponPresenter $presenter;

	/**
	 * Constructor.
	 *
	 * @param CouponPresenter $presenter Presenter.
	 */
	public function __construct( CouponPresenter $presenter ) {
		$this->presenter = $presenter;
	}

	/**
	 * Run a query.
	 *
	 * @param array<string, mixed> $args `page`, `per_page`, `search`, `filter`,
	 *                                   `orderby`, `order`.
	 *
	 * @return array{items: array<int, array<string, mixed>>, total: int, page: int, per_page: int}
	 */
	public function run( array $args = array() ): array {
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$per_page = max( 1, min( 100, (int) ( $args['per_page'] ?? 20 ) ) );
		$search   = trim( (string) ( $args['search'] ?? '' ) );
		$filter   = (string) ( $args['filter'] ?? 'all' );
		$orderby  = in_array( (string) ( $args['orderby'] ?? 'date' ), self::ORDER_BY, true ) ? (string) $args['orderby'] : 'date';
		$order    = 'ASC' === strtoupper( (string) ( $args['order'] ?? 'DESC' ) ) ? 'ASC' : 'DESC';

		$query_args = array(
			'post_type'              => 'shop_coupon',
			'post_status'            => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page'         => $per_page,
			'paged'                  => $page,
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => false,
			'update_post_term_cache' => false,
			'perm'                   => 'editable',
		);

		if ( '' !== $search ) {
			/*
			 * A coupon's code is its post title, so the search is a title
			 * search. `s` would also scan the description, which is a note to
			 * the shop rather than something a customer types.
			 */
			$query_args['s']     = $search;
			$query_args['exact'] = false;

			/*
			 * search_columns arrived in WordPress 6.2 and this plugin supports
			 * 6.0, where it is ignored and `s` also scans the description. That
			 * degrades to searching a little more rather than a little less,
			 * and the description is a note to the shop, so it is harmless.
			 */
			$query_args['search_columns'] = array( 'post_title' );
		}

		/*
		 * Ordering and filtering both want a meta query, so they are built
		 * together into one with named clauses. Setting `meta_query` twice
		 * would have let the filter quietly discard the ordering.
		 */
		$meta_query = $this->filter_clauses( $filter );

		$this->apply_ordering( $query_args, $meta_query, $orderby, $order );

		if ( array() !== $meta_query ) {
			$query_args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- A store has tens of coupons, not thousands.
		}

		$query = new \WP_Query( $query_args );
		$total = (int) $query->found_posts;

		/*
		 * A page past the end reports nothing and would strand the screen on an
		 * empty state with no pager to get back.
		 */
		if ( 0 === $total && $page > 1 ) {
			$query_args['paged'] = 1;
			$query               = new \WP_Query( $query_args );
			$page                = 1;
			$total               = (int) $query->found_posts;
		}

		$items = array();

		foreach ( $query->posts as $post ) {
			$coupon = new \WC_Coupon( (int) $post->ID );

			if ( $coupon->get_id() > 0 ) {
				$items[] = $this->presenter->row( $coupon );
			}
		}

		return array(
			'items'    => $items,
			'total'    => $total,
			'page'     => $page,
			'per_page' => $per_page,
		);
	}

	/**
	 * Translate an ordering into query arguments.
	 *
	 * @param array<string, mixed> $query_args Query arguments, modified in place.
	 * @param array<string, mixed> $meta_query Meta query, modified in place.
	 * @param string               $orderby    Ordering field.
	 * @param string               $order      Ordering direction.
	 */
	private function apply_ordering( array &$query_args, array &$meta_query, string $orderby, string $order ): void {
		$query_args['order'] = $order;

		if ( 'code' === $orderby ) {
			$query_args['orderby'] = 'title';

			return;
		}

		$key = 'expires' === $orderby ? 'date_expires' : ( 'usage' === $orderby ? 'usage_count' : '' );

		if ( '' === $key ) {
			$query_args['orderby'] = 'date';

			return;
		}

		/*
		 * A coupon with no expiry has no meta row at all, and one that has
		 * never been used may have none either. Ordering on a key alone drops
		 * every row that lacks it, which on most stores is most coupons, so
		 * the clause matches both and WordPress groups the missing ones.
		 */
		$meta_query['kzsm_order'] = array(
			'relation' => 'OR',
			array(
				'key'     => $key,
				'compare' => 'EXISTS',
				'type'    => 'NUMERIC',
			),
			array(
				'key'     => $key,
				'compare' => 'NOT EXISTS',
			),
		);

		$query_args['orderby'] = array( 'kzsm_order' => $order );
	}

	/**
	 * The meta clauses for a state filter, if any.
	 *
	 * @param string $filter Filter name.
	 *
	 * @return array<string, mixed>
	 */
	private function filter_clauses( string $filter ): array {
		if ( 'expired' !== $filter && 'active' !== $filter ) {
			return array();
		}

		$now = (string) time();

		if ( 'expired' === $filter ) {
			return array(
				'kzsm_state' => array(
					array(
						'key'     => 'date_expires',
						'value'   => $now,
						'compare' => '<',
						'type'    => 'NUMERIC',
					),
				),
			);
		}

		/*
		 * A coupon with no expiry never expires, so "still running" has to
		 * include the ones with no date at all -- which is most of them.
		 */
		return array(
			'kzsm_state' => array(
				'relation' => 'OR',
				array(
					'key'     => 'date_expires',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => 'date_expires',
					'value'   => '',
					'compare' => '=',
				),
				array(
					'key'     => 'date_expires',
					'value'   => $now,
					'compare' => '>=',
					'type'    => 'NUMERIC',
				),
			),
		);
	}
}
