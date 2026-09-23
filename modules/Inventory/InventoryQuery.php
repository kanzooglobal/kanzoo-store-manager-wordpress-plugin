<?php
/**
 * Inventory queries.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Inventory;

use Kanzoo\StoreManager\Modules\Products\ProductQuery;

defined( 'ABSPATH' ) || exit;

/**
 * Finds the products a stock filter is asking about.
 *
 * Paging is over products, not over products and variations mixed together,
 * for two reasons. A variation carries its own `post_author` — WooCommerce sets
 * it to whoever created the variation — so asking WordPress whether a variation
 * is editable answers a question about the wrong object; permission on a
 * variation belongs to its parent. And a page of twenty rows that sometimes
 * means twenty products and sometimes means one product's twenty variations is
 * a page nobody can reason about.
 *
 * The stock filter still reaches into the variations, because a variable
 * product's own row usually holds no quantity: "show me what is running low"
 * has to find the product whose medium is down to two even though the product
 * itself has no number at all. A product with variations can count stock
 * itself instead, and then its own row holds the number and its variations
 * draw on it.
 */
final class InventoryQuery {

	/**
	 * Filters this screen offers.
	 *
	 * @var array<int, string>
	 */
	public const FILTERS = array( 'all', 'lowstock', 'outofstock', 'onbackorder', 'instock', 'untracked' );

	/**
	 * Orderings this screen offers.
	 *
	 * @var array<int, string>
	 */
	public const ORDER_BY = array( 'title', 'stock', 'modified' );

	/**
	 * Presenter.
	 *
	 * @var InventoryPresenter
	 */
	private InventoryPresenter $presenter;

	/**
	 * Clause configuration for the query currently running.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $clauses = null;

	/**
	 * A token identifying the query this instance added its filter for.
	 *
	 * @var string
	 */
	private string $token = '';

	/**
	 * Constructor.
	 *
	 * @param InventoryPresenter $presenter Presenter.
	 */
	public function __construct( InventoryPresenter $presenter ) {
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
		$filter   = in_array( (string) ( $args['filter'] ?? 'all' ), self::FILTERS, true ) ? (string) $args['filter'] : 'all';
		$orderby  = in_array( (string) ( $args['orderby'] ?? 'title' ), self::ORDER_BY, true ) ? (string) $args['orderby'] : 'title';
		$order    = 'DESC' === strtoupper( (string) ( $args['order'] ?? 'ASC' ) ) ? 'DESC' : 'ASC';

		$query_args = array(
			'post_type'              => 'product',
			'post_status'            => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page'         => $per_page,
			'paged'                  => $page,
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => false,
			'update_post_term_cache' => false,

			// WordPress's own answer to "may this person edit it", which is the
			// only place that question should be answered.
			'perm'                   => 'editable',

			/*
			 * The id breaks ties. Two products with the same name — a common
			 * sight on a shop with a "Gift card" per brand — otherwise come
			 * back in whatever order the database likes that time, and one of
			 * them can appear on two pages while the other appears on none.
			 */
			'orderby'                => array(
				( 'modified' === $orderby ? 'modified' : 'title' ) => $order,
				'ID' => $order,
			),
			'order'                  => $order,
		);

		$result = $this->query( $query_args, $search, $filter, $orderby, $order );

		/*
		 * WP_Query reports a total of zero for a page past the end, which would
		 * strand the screen on an empty state with no pager to get back. Serve
		 * the first page instead, and say so in the response.
		 */
		if ( 0 === $result['total'] && $page > 1 ) {
			$query_args['paged'] = 1;

			$result = $this->query( $query_args, $search, $filter, $orderby, $order );
			$page   = 1;
		}

		return array(
			'items'    => $result['items'],
			'total'    => $result['total'],
			'page'     => $page,
			'per_page' => $per_page,
		);
	}

	/**
	 * Run one WP_Query with the clause filter attached.
	 *
	 * @param array<string, mixed> $query_args Query arguments.
	 * @param string               $search     Search term.
	 * @param string               $filter     Stock filter.
	 * @param string               $orderby    Ordering field.
	 * @param string               $order      Ordering direction.
	 *
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	private function query( array $query_args, string $search, string $filter, string $orderby, string $order ): array {
		$this->token   = uniqid( 'kzsm_inv_', true );
		$this->clauses = array(
			'search'  => $search,
			'filter'  => $filter,
			'orderby' => $orderby,
			'order'   => $order,
		);

		// Read back by the filter so it only touches the query it was added for.
		$query_args['kzsm_inventory_token'] = $this->token;

		add_filter( 'posts_clauses', array( $this, 'filter_clauses' ), 10, 2 );

		try {
			$query = new \WP_Query( $query_args );
		} finally {
			remove_filter( 'posts_clauses', array( $this, 'filter_clauses' ), 10 );

			$this->clauses = null;
			$this->token   = '';
		}

		$ids = wp_list_pluck( $query->posts, 'ID' );

		/*
		 * Prime the caches the rows will read. Without this a page of twenty
		 * products costs a query per thumbnail and another per variation.
		 */
		if ( array() !== $ids ) {
			_prime_post_caches( $ids, false, true );
		}

		$items = array();

		foreach ( $ids as $id ) {
			$product = wc_get_product( (int) $id );

			if ( $product instanceof \WC_Product ) {
				$items[] = $this->presenter->row( $product );
			}
		}

		return array(
			'items' => $items,
			'total' => (int) $query->found_posts,
		);
	}

	/**
	 * Add the SQL WooCommerce's own query cannot express.
	 *
	 * @param array<string, string> $clauses Query clauses.
	 * @param \WP_Query             $query   The query being filtered.
	 *
	 * @return array<string, string>
	 */
	public function filter_clauses( array $clauses, \WP_Query $query ): array {
		global $wpdb;

		if ( null === $this->clauses || '' === $this->token || $query->get( 'kzsm_inventory_token' ) !== $this->token ) {
			return $clauses;
		}

		$config = $this->clauses;
		$lookup = $wpdb->prefix . 'wc_product_meta_lookup';

		if ( false === strpos( (string) $clauses['join'], 'wc_product_meta_lookup' ) ) {
			$clauses['join'] .= " LEFT JOIN {$lookup} AS wc_product_meta_lookup ON {$wpdb->posts}.ID = wc_product_meta_lookup.product_id ";
		}

		if ( '' !== $config['search'] ) {
			/*
			 * A variation's own reference code is searched too, because a
			 * stock take is usually done from a code on a label and that code
			 * often belongs to the variation rather than the product.
			 */
			$clauses['where'] .= ' AND ' . ProductQuery::search_condition( $config['search'] ) . ' ';
		}

		$condition = $this->stock_condition( $config['filter'] );

		if ( null !== $condition ) {
			/*
			 * The filter matches the product or any of its variations. A
			 * variable product usually holds no quantity of its own, so
			 * without the second half "running low" would never find the
			 * product whose medium is down to two.
			 *
			 * Inside, kzsm_inv is the row being tested — the product's own or
			 * a variation's — and wc_product_meta_lookup is still the
			 * product's own row, joined above. Both threshold joins are there
			 * for "running low": a variation's own threshold, then its
			 * product's, as WooCommerce resolves it.
			 */
			$clauses['where'] .= " AND EXISTS (
				SELECT 1 FROM {$lookup} AS kzsm_inv
				INNER JOIN {$wpdb->posts} AS kzsm_inv_post ON kzsm_inv_post.ID = kzsm_inv.product_id
				LEFT JOIN {$wpdb->postmeta} AS kzsm_inv_low
					ON kzsm_inv_low.post_id = kzsm_inv.product_id AND kzsm_inv_low.meta_key = '_low_stock_amount'
				LEFT JOIN {$wpdb->postmeta} AS kzsm_inv_parent_low
					ON kzsm_inv_parent_low.post_id = kzsm_inv_post.post_parent AND kzsm_inv_parent_low.meta_key = '_low_stock_amount'
				WHERE (
					kzsm_inv.product_id = {$wpdb->posts}.ID
					OR ( kzsm_inv_post.post_parent = {$wpdb->posts}.ID AND kzsm_inv_post.post_type = 'product_variation' )
				)
				AND {$condition}
			) ";
		}

		if ( 'stock' === $config['orderby'] ) {
			/*
			 * Sorted on the product's own quantity. A variable product has
			 * none, so it sorts as if empty; its variations carry the numbers
			 * and are read on the row itself.
			 */
			$clauses['orderby'] = " wc_product_meta_lookup.stock_quantity {$config['order']}, {$wpdb->posts}.ID {$config['order']} ";
		}

		return $clauses;
	}

	/**
	 * The SQL condition for one stock filter, already prepared.
	 *
	 * @param string $filter Filter name.
	 */
	private function stock_condition( string $filter ): ?string {
		global $wpdb;

		switch ( $filter ) {
			case 'outofstock':
			case 'onbackorder':
			case 'instock':
				return $wpdb->prepare( 'kzsm_inv.stock_status = %s', $filter );

			case 'untracked':
				/*
				 * WooCommerce writes no quantity to the lookup table for
				 * anything not counting stock of its own, and that covers two
				 * things that are counted. A product with variations that
				 * leaves counting to them has no quantity of its own, so its
				 * own row only speaks for it when it has no variations. A
				 * variation drawing on its product's stock has none either, so
				 * a variation only counts as not counted when its product does
				 * not count stock either.
				 */
				return "kzsm_inv.stock_quantity IS NULL
					AND (
						(
							kzsm_inv.product_id = {$wpdb->posts}.ID
							AND NOT EXISTS (
								SELECT 1 FROM {$wpdb->posts} AS kzsm_inv_child
								WHERE kzsm_inv_child.post_parent = {$wpdb->posts}.ID
								  AND kzsm_inv_child.post_type = 'product_variation'
							)
						)
						OR (
							kzsm_inv.product_id <> {$wpdb->posts}.ID
							AND wc_product_meta_lookup.stock_quantity IS NULL
						)
					)";

			case 'lowstock':
				$no_stock  = max( 0, (int) get_option( 'woocommerce_notify_no_stock_amount', 0 ) );
				$threshold = max( 0, (int) get_option( 'woocommerce_notify_low_stock_amount', 2 ) );

				/*
				 * The floor is the store's own "no longer in stock" amount
				 * rather than zero, so the screen agrees with the low-stock
				 * emails WooCommerce sends. The threshold is resolved as
				 * wc_get_low_stock_amount() resolves it, and as the line's
				 * badge does: the item's own, then its product's, then the
				 * store's.
				 */
				return $wpdb->prepare(
					"kzsm_inv.stock_status = 'instock'
					 AND kzsm_inv.stock_quantity IS NOT NULL
					 AND kzsm_inv.stock_quantity > %d
					 AND kzsm_inv.stock_quantity <= CAST( COALESCE( NULLIF( kzsm_inv_low.meta_value, '' ), NULLIF( kzsm_inv_parent_low.meta_value, '' ), %d ) AS SIGNED )",
					$no_stock,
					$threshold
				);

			default:
				return null;
		}
	}
}
