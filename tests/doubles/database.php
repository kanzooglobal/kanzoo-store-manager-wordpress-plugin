<?php
/**
 * A database for the queries the plugin writes by hand.
 *
 * The stock filters, the dashboard's stock alerts and the product search each
 * add SQL of their own to WordPress's query, and whether that SQL is right is a
 * question only a database can answer. These doubles run it against SQLite, in
 * memory, over the three tables it reads — posts, post meta and WooCommerce's
 * product lookup table — laid out as WordPress and WooCommerce lay them out.
 *
 * What they reproduce of WordPress is the part the plugin's SQL is added to:
 * WP_Query's clauses and the `posts_clauses` filter, the way `orderby` becomes
 * ORDER BY, paging and the found-rows count, and `$wpdb->prepare()`. What they
 * do not reproduce is MySQL itself; the SQL the plugin writes is portable, and
 * a query that needed MySQL's dialect would fail here rather than pass.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

if ( ! class_exists( 'wpdb' ) ) {
	/**
	 * WordPress's database object, over SQLite.
	 */
	class wpdb { // phpcs:ignore

		/**
		 * Table prefix.
		 *
		 * @var string
		 */
		public string $prefix = 'wp_';

		/**
		 * Posts table.
		 *
		 * @var string
		 */
		public string $posts = 'wp_posts';

		/**
		 * Post meta table.
		 *
		 * @var string
		 */
		public string $postmeta = 'wp_postmeta';

		/**
		 * WooCommerce's product lookup table, registered as WooCommerce does.
		 *
		 * @var string
		 */
		public string $wc_product_meta_lookup = 'wp_wc_product_meta_lookup';

		/**
		 * The connection.
		 *
		 * @var PDO
		 */
		private PDO $pdo;

		/**
		 * Every query run, in order, for a test that needs to see one.
		 *
		 * @var array<int, string>
		 */
		public array $queries = array();

		/**
		 * Create the tables, empty.
		 */
		public function __construct() {
			$this->pdo = new PDO( 'sqlite::memory:' );
			$this->pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );

			$this->pdo->exec(
				'CREATE TABLE wp_posts (
					ID INTEGER PRIMARY KEY,
					post_title TEXT NOT NULL DEFAULT "",
					post_type TEXT NOT NULL DEFAULT "product",
					post_status TEXT NOT NULL DEFAULT "publish",
					post_parent INTEGER NOT NULL DEFAULT 0,
					post_modified TEXT NOT NULL DEFAULT "2026-09-01 10:00:00"
				)'
			);
			$this->pdo->exec(
				'CREATE TABLE wp_postmeta (
					meta_id INTEGER PRIMARY KEY AUTOINCREMENT,
					post_id INTEGER NOT NULL,
					meta_key TEXT,
					meta_value TEXT
				)'
			);

			// WooCommerce writes a NULL quantity for anything not counting stock.
			$this->pdo->exec(
				'CREATE TABLE wp_wc_product_meta_lookup (
					product_id INTEGER PRIMARY KEY,
					sku TEXT DEFAULT "",
					stock_quantity REAL NULL,
					stock_status TEXT DEFAULT "instock",
					min_price REAL NULL,
					max_price REAL NULL
				)'
			);
		}

		/**
		 * Insert a row.
		 *
		 * @param string               $table Table.
		 * @param array<string, mixed> $row   Column values.
		 */
		public function insert( string $table, array $row ): void {
			$columns   = implode( ', ', array_keys( $row ) );
			$marks     = implode( ', ', array_fill( 0, count( $row ), '?' ) );
			$statement = $this->pdo->prepare( "INSERT INTO {$table} ( {$columns} ) VALUES ( {$marks} )" );

			$statement->execute( array_values( $row ) );
		}

		/**
		 * Bind values into a query, as WordPress does.
		 *
		 * @param string $query Query with %d, %s and %f placeholders.
		 * @param mixed  ...$args Values, or one array of them.
		 */
		public function prepare( string $query, ...$args ): string {
			if ( 1 === count( $args ) && is_array( $args[0] ) ) {
				$args = $args[0];
			}

			$args = array_values( $args );
			$next = 0;

			return (string) preg_replace_callback(
				'/%(%|d|s|f)/',
				function ( array $match ) use ( &$args, &$next ): string {
					if ( '%' === $match[1] ) {
						return '%';
					}

					$value = $args[ $next++ ] ?? null;

					if ( 'd' === $match[1] ) {
						return (string) (int) $value;
					}

					if ( 'f' === $match[1] ) {
						return (string) (float) $value;
					}

					return (string) $this->pdo->quote( (string) $value );
				},
				$query
			);
		}

		/**
		 * Escape the wildcards in a LIKE value.
		 *
		 * @param string $text Text.
		 */
		public function esc_like( string $text ): string {
			return addcslashes( $text, '_%\\' );
		}

		/**
		 * One value.
		 *
		 * @param string $query Query.
		 *
		 * @return string|null
		 */
		public function get_var( string $query ) {
			$row = $this->run( $query )->fetch( PDO::FETCH_NUM );

			return false === $row || null === $row[0] ? null : (string) $row[0];
		}

		/**
		 * One column.
		 *
		 * @param string $query Query.
		 *
		 * @return array<int, string>
		 */
		public function get_col( string $query ): array {
			return array_map( 'strval', $this->run( $query )->fetchAll( PDO::FETCH_COLUMN, 0 ) );
		}

		/**
		 * Rows, as objects.
		 *
		 * @param string $query Query.
		 *
		 * @return array<int, object>
		 */
		public function get_results( string $query ): array {
			return $this->run( $query )->fetchAll( PDO::FETCH_OBJ );
		}

		/**
		 * Run a query.
		 *
		 * @param string $query Query.
		 */
		private function run( string $query ): PDOStatement {
			$this->queries[] = $query;

			return $this->pdo->query( $query );
		}
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	/**
	 * Register a filter. Only `posts_clauses` is ever applied, by WP_Query.
	 *
	 * @param string   $hook     Hook name.
	 * @param callable $callback Callback.
	 * @param int      $priority Priority.
	 * @param int      $args     Accepted arguments.
	 */
	function add_filter( $hook, $callback, $priority = 10, $args = 1 ): bool {
		$GLOBALS['kzsm_test_filters'][ $hook ][] = $callback;

		return true;
	}
}

if ( ! function_exists( 'add_action' ) ) {
	/**
	 * Record an action, as WordPress does: an action is a filter whose
	 * return value nobody reads.
	 *
	 * @param string   $hook     Hook name.
	 * @param callable $callback Callback.
	 * @param int      $priority Priority.
	 * @param int      $args     Accepted arguments.
	 */
	function add_action( $hook, $callback, $priority = 10, $args = 1 ): bool {
		return add_filter( $hook, $callback, $priority, $args );
	}
}

if ( ! function_exists( 'remove_filter' ) ) {
	/**
	 * Remove a filter.
	 *
	 * @param string   $hook     Hook name.
	 * @param callable $callback Callback.
	 * @param int      $priority Priority.
	 */
	function remove_filter( $hook, $callback, $priority = 10 ): bool {
		foreach ( $GLOBALS['kzsm_test_filters'][ $hook ] ?? array() as $index => $registered ) {
			if ( $registered === $callback ) {
				unset( $GLOBALS['kzsm_test_filters'][ $hook ][ $index ] );

				return true;
			}
		}

		return false;
	}
}

if ( ! function_exists( 'wp_list_pluck' ) ) {
	/**
	 * One field from each object in a list.
	 *
	 * @param array<int, object> $list  Objects.
	 * @param string             $field Field.
	 *
	 * @return array<int, mixed>
	 */
	function wp_list_pluck( $list, $field ): array {
		return array_map(
			static function ( $item ) use ( $field ) {
				return is_object( $item ) ? $item->$field : $item[ $field ];
			},
			(array) $list
		);
	}
}

if ( ! function_exists( '_prime_post_caches' ) ) {
	/**
	 * Warm the caches. There are none here.
	 *
	 * @param array<int, int> $ids Post ids.
	 */
	function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ): void { // phpcs:ignore
	}
}

if ( ! function_exists( 'wp_generate_password' ) ) {
	/**
	 * A random string.
	 *
	 * @param int $length Length.
	 */
	function wp_generate_password( $length = 12, $special = true, $extra = false ): string { // phpcs:ignore
		return substr( str_repeat( bin2hex( random_bytes( 8 ) ), 4 ), 0, (int) $length );
	}
}

if ( ! class_exists( 'WP_Query' ) ) {
	/**
	 * WordPress's post query, over the SQLite tables.
	 *
	 * Builds the clauses WP_Query builds for the arguments the plugin uses,
	 * hands them to every `posts_clauses` filter, and runs what comes back.
	 */
	class WP_Query { // phpcs:ignore

		/**
		 * Query variables.
		 *
		 * @var array<string, mixed>
		 */
		public array $query_vars = array();

		/**
		 * The page of posts, each with an ID.
		 *
		 * @var array<int, object>
		 */
		public array $posts = array();

		/**
		 * Every post the query matched, across pages.
		 *
		 * @var int
		 */
		public int $found_posts = 0;

		/**
		 * The final ORDER BY, for a test that needs to see it.
		 *
		 * @var string
		 */
		public string $orderby_sql = '';

		/**
		 * The arguments of the last query run, for tests to inspect.
		 *
		 * @var array<string, mixed>
		 */
		public static array $last = array();

		/**
		 * Run the query.
		 *
		 * @param array<string, mixed> $args Query arguments.
		 */
		public function __construct( array $args = array() ) {
			global $wpdb;

			self::$last       = $args;
			$this->query_vars = $args;

			// The media library is not in this database; its double answers.
			if ( 'attachment' === ( $args['post_type'] ?? '' ) ) {
				$media             = new \KZSM_Test_Attachment_Query( $args );
				$this->posts       = $media->posts;
				$this->found_posts = $media->found_posts;

				return;
			}

			$posts    = $wpdb->posts;
			$statuses = (array) ( $args['post_status'] ?? array( 'publish' ) );
			$per_page = (int) ( $args['posts_per_page'] ?? 10 );
			$page     = max( 1, (int) ( $args['paged'] ?? 1 ) );
			$order    = 'ASC' === strtoupper( (string) ( $args['order'] ?? 'DESC' ) ) ? 'ASC' : 'DESC';

			$clauses = array(
				'where'    => $wpdb->prepare( " AND {$posts}.post_type = %s", (string) ( $args['post_type'] ?? 'post' ) )
					. ' AND ' . $posts . '.post_status IN ( ' . implode( ', ', array_map( array( $this, 'quote' ), $statuses ) ) . ' )',
				'groupby'  => '',
				'join'     => '',
				'orderby'  => $this->orderby( $args['orderby'] ?? 'date', $order ),
				'distinct' => '',
				'fields'   => "{$posts}.ID",
				'limits'   => $per_page > 0 ? 'LIMIT ' . ( ( $page - 1 ) * $per_page ) . ', ' . $per_page : '',
			);

			foreach ( $GLOBALS['kzsm_test_filters']['posts_clauses'] ?? array() as $callback ) {
				$clauses = call_user_func( $callback, $clauses, $this );
			}

			$this->orderby_sql = (string) $clauses['orderby'];

			$from  = "FROM {$posts} {$clauses['join']} WHERE 1=1 {$clauses['where']}";
			$group = '' !== $clauses['groupby'] ? "GROUP BY {$clauses['groupby']}" : '';
			$order = '' !== $clauses['orderby'] ? "ORDER BY {$clauses['orderby']}" : '';

			$this->posts       = $wpdb->get_results( "SELECT {$clauses['distinct']} {$clauses['fields']} {$from} {$group} {$order} {$clauses['limits']}" );
			$this->found_posts = (int) $wpdb->get_var( "SELECT COUNT(*) FROM ( SELECT {$clauses['distinct']} {$clauses['fields']} {$from} {$group} ) AS kzsm_found" );
		}

		/**
		 * A query variable.
		 *
		 * @param string $key Name.
		 *
		 * @return mixed
		 */
		public function get( string $key ) {
			return $this->query_vars[ $key ] ?? '';
		}

		/**
		 * ORDER BY for an `orderby` argument, as WP_Query::parse_orderby() makes it.
		 *
		 * @param mixed  $orderby A field, space-separated fields, or field => order pairs.
		 * @param string $order   Default direction.
		 */
		private function orderby( $orderby, string $order ): string {
			global $wpdb;

			$columns = array(
				'title'    => "{$wpdb->posts}.post_title",
				'ID'       => "{$wpdb->posts}.ID",
				'modified' => "{$wpdb->posts}.post_modified",
				'date'     => "{$wpdb->posts}.ID",
			);

			$pairs = is_array( $orderby ) ? $orderby : array_fill_keys( preg_split( '/\s+/', trim( (string) $orderby ) ), $order );
			$parts = array();

			foreach ( $pairs as $field => $direction ) {
				if ( isset( $columns[ $field ] ) ) {
					$parts[] = $columns[ $field ] . ' ' . ( 'ASC' === strtoupper( (string) $direction ) ? 'ASC' : 'DESC' );
				}
			}

			return implode( ', ', $parts );
		}

		/**
		 * A quoted string.
		 *
		 * @param string $value Value.
		 */
		private function quote( string $value ): string {
			global $wpdb;

			return $wpdb->prepare( '%s', $value );
		}
	}
}

if ( ! function_exists( 'wc_get_products' ) ) {
	/**
	 * WooCommerce's product query, as far as the plugin uses it.
	 *
	 * WooCommerce turns its arguments into a WP_Query and passes anything it
	 * does not recognise straight through, which is how the plugin's own query
	 * token and `perm` reach WordPress.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 *
	 * @return object|array<int, mixed>
	 */
	function wc_get_products( array $args ) {
		$query_args = $args;

		$query_args['post_type']      = 'product';
		$query_args['post_status']    = $args['status'] ?? array( 'publish' );
		$query_args['posts_per_page'] = $args['limit'] ?? 10;
		$query_args['paged']          = $args['page'] ?? 1;

		unset( $query_args['status'], $query_args['limit'], $query_args['page'], $query_args['paginate'], $query_args['return'] );

		$query    = new WP_Query( $query_args );
		$products = array();

		foreach ( $query->posts as $post ) {
			$product = wc_get_product( (int) $post->ID );

			if ( $product ) {
				$products[] = $product;
			}
		}

		if ( empty( $args['paginate'] ) ) {
			return $products;
		}

		return (object) array(
			'products'      => $products,
			'total'         => $query->found_posts,
			'max_num_pages' => $query->found_posts > 0 ? (int) ceil( $query->found_posts / max( 1, (int) $query_args['posts_per_page'] ) ) : 0,
		);
	}
}
