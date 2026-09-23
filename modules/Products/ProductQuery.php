<?php
/**
 * Product list querying.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Products;

defined( 'ABSPATH' ) || exit;

/**
 * Answers the products list screen's question in one database round trip.
 *
 * Everything here goes through `wc_get_products()`, but several of the things
 * the screen needs are not expressible in its arguments, so they are added as
 * SQL clauses in the same way WooCommerce itself adds them:
 *
 * - `wc_get_products()` has no text search that covers SKU. Its `s` argument is
 *   WP_Query's, which reads post columns only, and its `sku` argument is a
 *   filter rather than a search. WooCommerce's own REST controller solves this
 *   by joining the product lookup table and adding one OR clause, which keeps
 *   filtering, sorting, counting and paging inside a single statement.
 * - Ordering by price or stock is not in WP_Query's `orderby` allow-list. An
 *   unsupported value is not an error there: it is silently dropped and the
 *   query falls back to ordering by date, so the interface would show a sort
 *   arrow and serve unsorted rows.
 * - Low stock cannot be expressed at all, because it compares a product's own
 *   threshold against the store default.
 *
 * Every clause callback removes itself immediately and refuses to touch any
 * query but the one it was added for, so nothing here can reorder a menu, a
 * widget or another plugin's query running in the same request.
 */
final class ProductQuery {

	/**
	 * Sort fields the list screen may ask for.
	 *
	 * @var array<int, string>
	 */
	public const ORDER_BY = array( 'title', 'price', 'stock', 'modified', 'date' );

	/**
	 * Stock filters answered by WooCommerce's own `stock_status` argument.
	 *
	 * @var array<int, string>
	 */
	private const NATIVE_STOCK_FILTERS = array( 'instock', 'outofstock', 'onbackorder' );

	/**
	 * Presenter.
	 *
	 * @var ProductPresenter
	 */
	private ProductPresenter $presenter;

	/**
	 * Clause configuration for the query currently running.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $clauses = null;

	/**
	 * Token identifying the query this instance added clauses for.
	 *
	 * @var string
	 */
	private string $token = '';

	/**
	 * Constructor.
	 *
	 * @param ProductPresenter $presenter Presenter.
	 */
	public function __construct( ProductPresenter $presenter ) {
		$this->presenter = $presenter;
	}

	/**
	 * Run a products search.
	 *
	 * @param array<string, mixed> $args Normalised request arguments.
	 *
	 * @return array{items: array<int, array<string, mixed>>, total: int, page: int, per_page: int}
	 */
	public function search( array $args ): array {
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$per_page = max( 1, min( 100, (int) ( $args['per_page'] ?? 20 ) ) );
		$category = (int) ( $args['category'] ?? 0 );

		$query_args = array(
			'status'   => '' !== (string) ( $args['status'] ?? '' ) ? array( (string) $args['status'] ) : ProductOptions::STATUSES,
			'limit'    => $per_page,
			'page'     => $page,
			'paginate' => true,
			'return'   => 'objects',
			'order'    => 'asc' === strtolower( (string) ( $args['order'] ?? 'desc' ) ) ? 'ASC' : 'DESC',

			/*
			 * Passed through to WP_Query, which restricts drafts, pending and
			 * private products to their own author for anyone without
			 * edit_others_products. The shipped Store Manager role holds that
			 * capability so nothing changes for it; a narrower role an
			 * administrator builds stops seeing work that is not theirs.
			 */
			'perm'     => 'editable',
		);

		if ( '' !== (string) ( $args['type'] ?? '' ) ) {
			$query_args['type'] = (string) $args['type'];
		}

		if ( $category > 0 ) {
			/*
			 * WooCommerce 7.1's `category` argument matches on slug; the
			 * term-id variant only arrived in a much later release. Resolving
			 * it here keeps the endpoint's contract numeric for the client
			 * without depending on a version we do not require.
			 */
			$slug = $this->category_slug( $category );

			if ( '' === $slug ) {
				return $this->empty_result( $page, $per_page );
			}

			$query_args['category'] = array( $slug );
		}

		$stock = (string) ( $args['stock'] ?? '' );

		if ( in_array( $stock, self::NATIVE_STOCK_FILTERS, true ) ) {
			$query_args['stock_status'] = $stock;
		}

		$orderby = (string) ( $args['orderby'] ?? 'modified' );
		$search  = trim( (string) ( $args['search'] ?? '' ) );

		// A trailing ` ID` gives the sort a stable tiebreak, which is what
		// stops rows shuffling between pages when timestamps collide.
		if ( 'title' === $orderby ) {
			$query_args['orderby'] = 'title ID';
		} elseif ( 'date' === $orderby ) {
			$query_args['orderby'] = 'date ID';
		} else {
			$query_args['orderby'] = 'modified ID';
		}

		$needs_clauses = '' !== $search
			|| 'lowstock' === $stock
			|| in_array( $orderby, array( 'price', 'stock' ), true );

		$result = $needs_clauses
			? $this->query_with_clauses( $query_args, $search, $stock, $orderby )
			: $this->run( $query_args );

		/*
		 * WP_Query leaves found_posts at zero when a page holds no rows, so a
		 * request for a page past the end reports a total of zero rather than
		 * the real one. Left alone the screen would show an empty state and
		 * lose its pager. Fall back to the first page instead.
		 */
		if ( 0 === $result['total'] && $page > 1 ) {
			$query_args['page'] = 1;

			$result = $needs_clauses
				? $this->query_with_clauses( $query_args, $search, $stock, $orderby )
				: $this->run( $query_args );

			$page = 1;
		}

		return array(
			'items'    => $result['items'],
			'total'    => $result['total'],
			'page'     => $page,
			'per_page' => $per_page,
		);
	}

	/**
	 * Run a query that needs SQL clauses WooCommerce cannot express.
	 *
	 * @param array<string, mixed> $query_args WooCommerce query arguments.
	 * @param string               $search     Search term, or an empty string.
	 * @param string               $stock      Stock filter.
	 * @param string               $orderby    Requested sort field.
	 *
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	private function query_with_clauses( array $query_args, string $search, string $stock, string $orderby ): array {
		$this->token = 'kzsm_' . wp_generate_password( 12, false, false );

		$this->clauses = array(
			'search'  => $search,
			'low'     => 'lowstock' === $stock,
			'orderby' => $orderby,
			'order'   => 'ASC' === ( $query_args['order'] ?? 'DESC' ) ? 'ASC' : 'DESC',
		);

		// Passed through into WP_Query untouched, and read back by the filter
		// so it only ever modifies the query it was added for.
		$query_args['kzsm_query_token'] = $this->token;

		add_filter( 'posts_clauses', array( $this, 'filter_clauses' ), 10, 2 );

		try {
			return $this->run( $query_args );
		} finally {
			remove_filter( 'posts_clauses', array( $this, 'filter_clauses' ), 10 );

			$this->clauses = null;
			$this->token   = '';
		}
	}

	/**
	 * Add the SQL this screen needs to its own query, and no other.
	 *
	 * @param array<string, string> $clauses SQL clauses.
	 * @param \WP_Query             $query   The query being built.
	 *
	 * @return array<string, string>
	 */
	public function filter_clauses( array $clauses, \WP_Query $query ): array {
		global $wpdb;

		if ( null === $this->clauses || '' === $this->token || $query->get( 'kzsm_query_token' ) !== $this->token ) {
			return $clauses;
		}

		$config = $this->clauses;
		$lookup = $wpdb->prefix . 'wc_product_meta_lookup';

		// Join once. A second copy of the alias would make the query invalid.
		if ( false === strpos( (string) $clauses['join'], 'wc_product_meta_lookup' ) ) {
			$clauses['join'] .= " LEFT JOIN {$lookup} AS wc_product_meta_lookup ON {$wpdb->posts}.ID = wc_product_meta_lookup.product_id ";
		}

		if ( '' !== $config['search'] ) {
			$clauses['where'] .= ' AND ' . self::search_condition( $config['search'] ) . ' ';
		}

		if ( $config['low'] ) {
			$no_stock  = max( 0, (int) get_option( 'woocommerce_notify_no_stock_amount', 0 ) );
			$threshold = max( 0, (int) get_option( 'woocommerce_notify_low_stock_amount', 2 ) );

			$clauses['join'] .= " LEFT JOIN {$wpdb->postmeta} AS kzsm_low ON kzsm_low.post_id = {$wpdb->posts}.ID AND kzsm_low.meta_key = '_low_stock_amount' ";

			/*
			 * The floor is the store's own "no longer in stock" threshold, not
			 * zero, so the portal agrees with the low-stock emails WooCommerce
			 * sends. A product's own threshold wins over the store default.
			 */
			$clauses['where'] .= $wpdb->prepare(
				" AND wc_product_meta_lookup.stock_status = 'instock'
				  AND wc_product_meta_lookup.stock_quantity IS NOT NULL
				  AND wc_product_meta_lookup.stock_quantity > %d
				  AND wc_product_meta_lookup.stock_quantity <= CAST( COALESCE( NULLIF( kzsm_low.meta_value, '' ), %d ) AS SIGNED ) ",
				$no_stock,
				$threshold
			);

			// Nothing stops a product carrying two `_low_stock_amount` rows,
			// which would otherwise duplicate it in the results and the count.
			$clauses['groupby'] = "{$wpdb->posts}.ID";
		}

		$order = $config['order'];

		if ( 'price' === $config['orderby'] ) {
			/*
			 * Ascending sorts on the lowest price and descending on the
			 * highest. The asymmetry is deliberate and copied from WooCommerce:
			 * a variable product is a price range, so "most expensive first"
			 * means the top of its range, not the bottom.
			 */
			$clauses['orderby'] = 'ASC' === $order
				? ' wc_product_meta_lookup.min_price ASC, wc_product_meta_lookup.product_id ASC '
				: ' wc_product_meta_lookup.max_price DESC, wc_product_meta_lookup.product_id DESC ';
		} elseif ( 'stock' === $config['orderby'] ) {
			$clauses['orderby'] = " wc_product_meta_lookup.stock_quantity {$order}, wc_product_meta_lookup.product_id {$order} ";
		}

		return $clauses;
	}

	/**
	 * The SQL that finds a product by what a search box is typed with, prepared.
	 *
	 * Name and reference code only, which is exactly what the search box
	 * promises. Including post_content would mean scanning a LONGTEXT column on
	 * every keystroke for a match nobody asked for.
	 *
	 * The code of one of the product's variations counts too, because the code
	 * somebody has in front of them — on a label, a delivery note, a supplier's
	 * list — is often the variation's rather than the product's. The Products
	 * list and the stock screen share this, so a code finds the same product on
	 * both.
	 *
	 * Expects the query's posts table unaliased and the product's own row of
	 * WooCommerce's lookup table joined as `wc_product_meta_lookup`, as both
	 * queries join it.
	 *
	 * @param string $search What was typed.
	 */
	public static function search_condition( string $search ): string {
		global $wpdb;

		$like   = '%' . $wpdb->esc_like( $search ) . '%';
		$lookup = $wpdb->prefix . 'wc_product_meta_lookup';

		/*
		 * Every interpolation below is a table name taken from $wpdb, and every
		 * value goes through a placeholder. The sniff cannot tell the two apart
		 * inside one string, so it is switched off for this statement rather
		 * than for the file.
		 */
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (string) $wpdb->prepare(
			"(
				{$wpdb->posts}.post_title LIKE %s
				OR wc_product_meta_lookup.sku LIKE %s
				OR EXISTS (
					SELECT 1 FROM {$lookup} AS kzsm_sku_lookup
					INNER JOIN {$wpdb->posts} AS kzsm_sku_post ON kzsm_sku_post.ID = kzsm_sku_lookup.product_id
					WHERE kzsm_sku_post.post_parent = {$wpdb->posts}.ID
					  AND kzsm_sku_post.post_type = 'product_variation'
					  AND kzsm_sku_lookup.sku LIKE %s
				)
			)",
			$like,
			$like,
			$like
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Execute the query and present the rows.
	 *
	 * @param array<string, mixed> $query_args WooCommerce query arguments.
	 *
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	private function run( array $query_args ): array {
		$results = wc_get_products( $query_args );

		// `paginate => true` returns a plain object carrying `products`,
		// `total` and `max_num_pages`.
		$products = is_object( $results ) && isset( $results->products ) ? (array) $results->products : (array) $results;
		$total    = is_object( $results ) && isset( $results->total ) ? (int) $results->total : count( $products );

		/*
		 * Presenting a row reads the product's featured image. Without priming,
		 * that is two queries per row — the attachment post and its alt text —
		 * so a page of twenty products would cost forty extra queries for the
		 * thumbnails alone.
		 */
		$image_ids = array();

		foreach ( $products as $product ) {
			if ( $product instanceof \WC_Product ) {
				$image_id = (int) $product->get_image_id();

				if ( $image_id > 0 ) {
					$image_ids[] = $image_id;
				}
			}
		}

		if ( array() !== $image_ids ) {
			_prime_post_caches( array_values( array_unique( $image_ids ) ), false, true );
		}

		$items = array();

		foreach ( $products as $product ) {
			if ( $product instanceof \WC_Product ) {
				$items[] = $this->presenter->row( $product );
			}
		}

		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * The slug of a product category, or an empty string when it does not exist.
	 *
	 * @param int $term_id Term id.
	 */
	private function category_slug( int $term_id ): string {
		$term = get_term( $term_id, 'product_cat' );

		return $term instanceof \WP_Term ? (string) $term->slug : '';
	}

	/**
	 * A result set with nothing in it.
	 *
	 * @param int $page     Requested page.
	 * @param int $per_page Page size.
	 *
	 * @return array{items: array<int, mixed>, total: int, page: int, per_page: int}
	 */
	private function empty_result( int $page, int $per_page ): array {
		return array(
			'items'    => array(),
			'total'    => 0,
			'page'     => $page,
			'per_page' => $per_page,
		);
	}
}
