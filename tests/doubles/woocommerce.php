<?php
/**
 * WooCommerce test doubles.
 *
 * Faithful enough to test the plugin's own logic against, and no more. Where
 * WooCommerce's real behaviour matters to a test — the change set a CRUD object
 * accumulates, the way validate_props() clears stock fields when counting is
 * switched off — it is reproduced here, and the behaviour was read from
 * WooCommerce's source rather than assumed.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

/**
 * Fixtures the doubles read, reset between tests.
 */
final class WC_Test_State { // phpcs:ignore

	/**
	 * Products by id.
	 *
	 * @var array<int, WC_Product>
	 */
	public static array $products = array();

	/**
	 * Product type term slug by product id.
	 *
	 * @var array<int, string>
	 */
	public static array $type_terms = array();

	/**
	 * Terms by taxonomy and id.
	 *
	 * @var array<string, array<int, object>>
	 */
	public static array $terms = array();

	/**
	 * SKUs already taken, by product id.
	 *
	 * @var array<string, int>
	 */
	public static array $skus = array();

	/**
	 * Image attachments by id, as `[id => mime]`.
	 *
	 * @var array<int, string>
	 */
	public static array $attachments = array();

	/**
	 * Attribute taxonomy ids, as `[taxonomy => id]`.
	 *
	 * @var array<string, int>
	 */
	public static array $attribute_ids = array();

	/**
	 * Orders by id.
	 *
	 * @var array<int, WC_Order>
	 */
	public static array $orders = array();

	/**
	 * The arguments of every wc_get_orders() call, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public static array $order_queries = array();

	/**
	 * Whether orders live in WooCommerce's own tables (HPOS) rather than posts.
	 *
	 * @var bool
	 */
	public static bool $hpos = false;

	/**
	 * Coupon ids by code, as WooCommerce's own lookup would resolve them.
	 *
	 * @var array<string, int>
	 */
	public static array $coupon_codes = array();

	/**
	 * Post meta, as `[post id => [key => value]]`.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public static array $meta = array();

	/**
	 * Meta keys whose writes fail, to model a database that refuses one.
	 *
	 * @var array<string, bool>
	 */
	public static array $refuse_meta = array();

	/**
	 * Options.
	 *
	 * @var array<string, mixed>
	 */
	public static array $options = array();

	/**
	 * Next id handed out on save.
	 *
	 * @var int
	 */
	public static int $next_id = 1000;

	/**
	 * The last modified time a save stamped, in seconds.
	 *
	 * WooCommerce writes `post_modified` on every save, including the one a
	 * sale makes. The clock only moves forward, so two saves in one test are
	 * always told apart, as two saves a second or more apart are on a site.
	 *
	 * @var int
	 */
	public static int $clock = 1750000000;

	/**
	 * The modified time each saved product or variation has in the store,
	 * in seconds, by id.
	 *
	 * The data store writes `post_modified` to the database and never to the
	 * object it saved, which keeps the time it was loaded with. So the time
	 * is kept here, and an object takes it only when it is read again.
	 *
	 * @var array<int, int>
	 */
	public static array $modified = array();

	/**
	 * How the next product save fails, if it does: `data` throws the
	 * exception WooCommerce raises for a bad value, `zero` returns no id, and
	 * `throw` raises something unexpected.
	 *
	 * @var string
	 */
	public static string $fail_save = '';

	/**
	 * Restore a clean slate.
	 */
	public static function reset(): void {
		self::$order_queries = array();
		self::$products    = array();
		self::$type_terms  = array();
		self::$terms       = array();
		self::$skus        = array();
		self::$attachments   = array();
		self::$attribute_ids = array();
		self::$orders        = array();
		self::$hpos          = false;
		self::$coupon_codes  = array();
		self::$meta          = array();
		self::$refuse_meta   = array();
		self::$next_id     = 1000;
		self::$clock       = 1750000000;
		self::$modified    = array();
		self::$fail_save   = '';
		self::$options    = array(
			'woocommerce_notify_low_stock_amount' => 2,
			'woocommerce_notify_no_stock_amount'  => 0,
		);

		$GLOBALS['kzsm_test_caps'] = array( 'kzsm_access_manager', 'edit_products', 'publish_products', 'manage_product_terms', 'assign_product_terms', 'read_post', 'upload_files' );

		$GLOBALS['kzsm_test_object_caps'] = array();

		if ( class_exists( 'WP_Media_Test_State' ) ) {
			WP_Media_Test_State::reset();
		}
	}

	/**
	 * A storefront sale, as `wc_update_product_stock()` makes one.
	 *
	 * The quantity is written on whichever object holds the stock — the
	 * product, for a variation drawing on it — and that object is then saved,
	 * which moves its modified time. The variation's parent is re-synced as
	 * WooCommerce's deferred product sync does, which saves the parent too.
	 *
	 * @param WC_Product $product  Product or variation sold.
	 * @param int        $quantity How many were sold.
	 */
	public static function sell( WC_Product $product, int $quantity ): void {
		$holder = $product;

		if ( $product instanceof WC_Product_Variation && 'parent' === $product->get_manage_stock() ) {
			$holder = self::$products[ (int) $product->get( 'parent_id' ) ];
		}

		$holder->seed( 'stock_quantity', (int) $holder->get( 'stock_quantity' ) - $quantity );
		$holder->save();

		if ( $product instanceof WC_Product_Variation ) {
			WC_Product_Variable::sync( (int) $product->get( 'parent_id' ) );
		}

		/*
		 * The sale is somebody else's request. What the test holds afterwards
		 * stands for the product as the next request loads it, so it is read
		 * again, which is what gives it the time the sale's save stored.
		 */
		wc_get_product( $holder->get_id() );

		if ( $product instanceof WC_Product_Variation ) {
			wc_get_product( (int) $product->get( 'parent_id' ) );
		}
	}

	/**
	 * Register a term so the doubles can find it.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param int    $id       Term id.
	 * @param string $name     Term name.
	 */
	public static function add_term( string $taxonomy, int $id, string $name ): void {
		$term           = new stdClass();
		$term->term_id  = $id;
		$term->name     = $name;
		$term->slug     = strtolower( str_replace( ' ', '-', $name ) );
		$term->taxonomy = $taxonomy;
		$term->parent   = 0;
		$term->count    = 0;

		self::$terms[ $taxonomy ][ $id ] = $term;
	}
}

if ( ! class_exists( 'WC_Data_Exception' ) ) {
	/**
	 * WooCommerce's CRUD exception.
	 */
	class WC_Data_Exception extends Exception {} // phpcs:ignore
}

if ( ! class_exists( 'WC_DateTime' ) ) {
	/**
	 * WooCommerce's date object.
	 *
	 * WooCommerce gives every date it loads the store's timezone, and date()
	 * formats in that timezone. That is what a presenter reads, so it is what
	 * the double does.
	 */
	class WC_DateTime extends DateTime { // phpcs:ignore

		/**
		 * The timestamp moved by the object's own offset, as WooCommerce has it.
		 */
		public function getOffsetTimestamp(): int { // phpcs:ignore
			return $this->getTimestamp() + $this->getOffset();
		}

		/**
		 * Format in the object's timezone, as WooCommerce does.
		 *
		 * @param string $format PHP date format.
		 */
		public function date( $format ): string {
			return gmdate( (string) $format, $this->getOffsetTimestamp() );
		}
	}
}

if ( ! function_exists( 'wc_test_date_prop' ) ) {
	/**
	 * Turn a value into a date the way WC_Data::set_date_prop() does.
	 *
	 * Empty is no date; a number is a UTC timestamp; any other string is a time
	 * in the store's timezone, so a bare `Y-m-d` is midnight at the start of
	 * that day there. The result carries the store's timezone.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return WC_DateTime|null
	 */
	function wc_test_date_prop( $value ) {
		if ( empty( $value ) || '0000-00-00 00:00:00' === $value ) {
			return null;
		}

		if ( $value instanceof WC_DateTime ) {
			$date = $value;
		} elseif ( is_numeric( $value ) ) {
			$date = new WC_DateTime( '@' . (int) $value, new DateTimeZone( 'UTC' ) );
		} else {
			$local = new DateTime( (string) $value, wp_timezone() );
			$date  = new WC_DateTime( '@' . $local->getTimestamp(), new DateTimeZone( 'UTC' ) );
		}

		$date->setTimezone( wp_timezone() );

		return $date;
	}
}

if ( ! class_exists( 'WP_Term' ) ) {
	/**
	 * WordPress term object.
	 */
	class WP_Term { // phpcs:ignore

		/**
		 * Term id.
		 *
		 * @var int
		 */
		public int $term_id = 0;

		/**
		 * Term name.
		 *
		 * @var string
		 */
		public string $name = '';

		/**
		 * Term slug.
		 *
		 * @var string
		 */
		public string $slug = '';
	}
}

if ( ! class_exists( 'WC_Product' ) ) {
	/**
	 * A WooCommerce product, faithful to the parts this plugin uses.
	 */
	class WC_Product { // phpcs:ignore

		/**
		 * Product id.
		 *
		 * @var int
		 */
		protected int $id = 0;

		/**
		 * Stored properties.
		 *
		 * @var array<string, mixed>
		 */
		protected array $props = array();

		/**
		 * Properties changed since load, exactly as WC_Data tracks them.
		 *
		 * @var array<string, mixed>
		 */
		protected array $changes = array();

		/**
		 * How many times save() ran.
		 *
		 * @var int
		 */
		public int $save_count = 0;

		/**
		 * The status each successful save stored, in order.
		 *
		 * @var array<int, string>
		 */
		public array $saved_statuses = array();

		/**
		 * Constructor.
		 *
		 * @param int $id Product id.
		 */
		public function __construct( int $id = 0 ) {
			$this->id    = $id;
			$this->props = array(
				'name'              => '',
				'slug'              => '',
				'status'            => 'draft',
				'description'       => '',
				'short_description' => '',
				'regular_price'     => '',
				'sale_price'        => '',
				'date_on_sale_from' => null,
				'date_on_sale_to'   => null,
				'sku'               => '',
				'manage_stock'      => false,
				'stock_quantity'    => null,
				'stock_status'      => 'instock',
				'backorders'        => 'no',
				'low_stock_amount'  => '',
				'sold_individually' => false,
				'category_ids'      => array(),
				'tag_ids'           => array(),
				'image_id'          => 0,
				'gallery_image_ids' => array(),
				'attributes'        => array(),
				'parent_id'         => 0,
				'date_modified'     => null,
			);
		}

		/**
		 * Seed a property without recording it as a change.
		 *
		 * @param string $prop  Property.
		 * @param mixed  $value Value.
		 */
		public function seed( string $prop, $value ): void {
			$this->props[ $prop ] = $value;
		}

		/**
		 * Record a property change, as WC_Data does.
		 *
		 * @param string $prop  Property.
		 * @param mixed  $value Value.
		 */
		protected function set_prop( string $prop, $value ): void {
			if ( ( $this->props[ $prop ] ?? null ) !== $value ) {
				$this->changes[ $prop ] = $value;
			}

			$this->props[ $prop ] = $value;
		}

		/**
		 * Properties changed since load.
		 *
		 * @return array<string, mixed>
		 */
		public function get_changes(): array {
			return $this->changes;
		}

		/**
		 * Product id.
		 */
		public function get_id(): int {
			return $this->id;
		}

		/**
		 * Product type.
		 */
		public function get_type(): string {
			return 'simple';
		}

		/**
		 * Whether this product is of a type.
		 *
		 * @param string|array $type Type or types.
		 */
		public function is_type( $type ): bool {
			return is_array( $type ) ? in_array( $this->get_type(), $type, true ) : $this->get_type() === $type;
		}

		/**
		 * Read a property.
		 *
		 * @param string $prop Property.
		 *
		 * @return mixed
		 */
		public function get( string $prop ) {
			return $this->props[ $prop ] ?? null;
		}

		/**
		 * Magic accessor covering WooCommerce's getter and setter pairs.
		 *
		 * @param string            $method    Method name.
		 * @param array<int, mixed> $arguments Arguments.
		 *
		 * @return mixed
		 *
		 * @throws BadMethodCallException When the method is not a known accessor.
		 */
		public function __call( string $method, array $arguments ) {
			if ( 0 === strpos( $method, 'get_' ) ) {
				return $this->props[ substr( $method, 4 ) ] ?? null;
			}

			if ( 0 === strpos( $method, 'set_' ) ) {
				$prop = substr( $method, 4 );

				if ( 'sku' === $prop && '' !== (string) $arguments[0] ) {
					$owner = WC_Test_State::$skus[ (string) $arguments[0] ] ?? 0;

					if ( $owner && $owner !== $this->id ) {
						throw new WC_Data_Exception( 'Invalid or duplicated SKU.' );
					}
				}

				if ( in_array( $prop, array( 'date_on_sale_from', 'date_on_sale_to' ), true ) ) {
					$this->set_prop( $prop, '' === $arguments[0] || null === $arguments[0] ? null : (string) $arguments[0] );

					return null;
				}

				$this->set_prop( $prop, $arguments[0] );

				return null;
			}

			throw new BadMethodCallException( $method );
		}

		/**
		 * Whether the product is on sale, using WooCommerce's own rule.
		 */
		public function is_on_sale(): bool {
			$sale    = (string) $this->props['sale_price'];
			$regular = (string) $this->props['regular_price'];

			return '' !== $sale && '' !== $regular && (float) $sale < (float) $regular;
		}

		/**
		 * The active price.
		 */
		public function get_price(): string {
			return $this->is_on_sale() ? (string) $this->props['sale_price'] : (string) $this->props['regular_price'];
		}

		/**
		 * Save, applying the same prop alignment WooCommerce applies.
		 */
		public function save(): int {
			if ( '' !== WC_Test_State::$fail_save ) {
				$how                        = WC_Test_State::$fail_save;
				WC_Test_State::$fail_save = '';

				if ( 'data' === $how ) {
					throw new WC_Data_Exception( 'Invalid or duplicated SKU.' );
				}

				if ( 'throw' === $how ) {
					throw new RuntimeException( 'The database went away.' );
				}

				return 0;
			}

			++$this->save_count;
			$this->saved_statuses[] = (string) $this->props['status'];

			/*
			 * WC_Product::validate_props(): stock fields are cleared when
			 * counting is off, and the status is derived when it is on. It
			 * reads through the getters, so a variation drawing on its
			 * product's stock ('parent', which is truthy) keeps whatever it
			 * holds of its own and takes its status from the product's count.
			 */
			if ( ! $this->get_manage_stock() ) {
				$this->props['stock_quantity']   = null;
				$this->props['backorders']       = 'no';
				$this->props['low_stock_amount'] = '';
			} else {
				$floor = (int) ( WC_Test_State::$options['woocommerce_notify_no_stock_amount'] ?? 0 );

				if ( (float) $this->get_stock_quantity() > abs( $floor ) ) {
					$this->props['stock_status'] = 'instock';
				} elseif ( 'no' !== $this->get_backorders() ) {
					$this->props['stock_status'] = 'onbackorder';
				} else {
					$this->props['stock_status'] = 'outofstock';
				}
			}

			if ( ! $this->id ) {
				$this->id = WC_Test_State::$next_id++;
			}

			/*
			 * The data store writes post_modified on every save, whatever
			 * changed, but to the database only: this object keeps the time
			 * it was loaded with until it is read again.
			 */
			WC_Test_State::$modified[ $this->id ] = ++WC_Test_State::$clock;

			if ( '' !== (string) $this->props['sku'] ) {
				WC_Test_State::$skus[ (string) $this->props['sku'] ] = $this->id;
			}

			WC_Test_State::$products[ $this->id ]   = $this;
			WC_Test_State::$type_terms[ $this->id ] = $this->get_type();

			return $this->id;
		}

		/**
		 * Delete or trash.
		 *
		 * @param bool $force Whether to delete permanently.
		 */
		public function delete( bool $force = false ): bool {
			unset( WC_Test_State::$products[ $this->id ] );

			// WC_Product_Data_Store_CPT::delete() zeroes the id on a force
			// delete, which is how callers tell a delete actually happened.
			if ( $force ) {
				$this->id = 0;
			}

			return true;
		}
	}
}

if ( ! class_exists( 'WC_Product_Simple' ) ) {
	/**
	 * A simple product.
	 */
	class WC_Product_Simple extends WC_Product {} // phpcs:ignore
}

if ( ! class_exists( 'WC_Product_Variation' ) ) {
	/**
	 * A single variation of a variable product.
	 */
	class WC_Product_Variation extends WC_Product { // phpcs:ignore

		/**
		 * Product type.
		 */
		public function get_type(): string {
			return 'variation';
		}

		/**
		 * The product's own stock settings, as WooCommerce reads them for a
		 * variation (`WC_Product_Variation::read()` fills this from the
		 * parent's meta).
		 *
		 * @return array<string, mixed>
		 */
		public function get_parent_data(): array {
			$parent = WC_Test_State::$products[ (int) $this->props['parent_id'] ] ?? null;

			// A variation not yet read from the store holds the class defaults.
			if ( ! $this->id || ! $parent instanceof WC_Product ) {
				return array(
					'manage_stock'   => 'no',
					'stock_quantity' => '',
					'backorders'     => 'no',
				);
			}

			return array(
				'manage_stock'   => $parent->get( 'manage_stock' ) ? 'yes' : 'no',
				'stock_quantity' => $parent->get( 'stock_quantity' ),
				'backorders'     => $parent->get( 'backorders' ),
			);
		}

		/**
		 * Whether stock is counted: true, false, or 'parent' in view context
		 * when this variation does not count its own and its product does.
		 *
		 * @param string $context 'view' or 'edit'.
		 *
		 * @return bool|string
		 */
		public function get_manage_stock( $context = 'view' ) {
			$value = $this->props['manage_stock'];

			if ( 'view' === $context && false === $value && 'yes' === ( $this->get_parent_data()['manage_stock'] ?? 'no' ) ) {
				return 'parent';
			}

			return $value;
		}

		/**
		 * The quantity, which in view context is the product's while this
		 * variation draws on it.
		 *
		 * @param string $context 'view' or 'edit'.
		 *
		 * @return int|null
		 */
		public function get_stock_quantity( $context = 'view' ) {
			if ( 'view' === $context && 'parent' === $this->get_manage_stock() ) {
				return $this->get_parent_data()['stock_quantity'];
			}

			return $this->props['stock_quantity'];
		}

		/**
		 * The backorder setting, which in view context is the product's while
		 * this variation draws on it.
		 *
		 * @param string $context 'view' or 'edit'.
		 */
		public function get_backorders( $context = 'view' ): string {
			if ( 'view' === $context && 'parent' === $this->get_manage_stock() ) {
				return (string) $this->get_parent_data()['backorders'];
			}

			return (string) $this->props['backorders'];
		}

		/**
		 * The low-stock threshold, which in view context falls back to the
		 * product's when this variation has none of its own.
		 *
		 * @param string $context 'view' or 'edit'.
		 *
		 * @return int|string
		 */
		public function get_low_stock_amount( $context = 'view' ) {
			$value  = $this->props['low_stock_amount'];
			$parent = WC_Test_State::$products[ (int) $this->props['parent_id'] ] ?? null;

			if ( 'view' === $context && '' === $value && $parent instanceof WC_Product ) {
				return $parent->get( 'low_stock_amount' );
			}

			return $value;
		}
	}
}

if ( ! class_exists( 'WC_Product_Variable' ) ) {
	/**
	 * A variable product.
	 */
	class WC_Product_Variable extends WC_Product { // phpcs:ignore

		/**
		 * Product type.
		 */
		public function get_type(): string {
			return 'variable';
		}

		/**
		 * A variation price bound.
		 *
		 * @param string $bound   Either `min` or `max`.
		 * @param bool   $display Whether the price is for display.
		 */
		public function get_variation_price( string $bound = 'min', bool $display = false ): string {
			return 'min' === $bound ? '10' : '30';
		}

		/**
		 * The ids of this product's variations.
		 *
		 * @return array<int, int>
		 */
		public function get_children(): array {
			$children = array();

			foreach ( WC_Test_State::$products as $id => $product ) {
				if ( $product instanceof WC_Product_Variation && (int) $product->get( 'parent_id' ) === $this->get_id() ) {
					$children[] = (int) $id;
				}
			}

			return $children;
		}

		/**
		 * Recalculate derived values.
		 *
		 * Only the part that matters to the plugin is reproduced: sync() ends
		 * by saving the parent, so the parent's modified time moves every
		 * time one of its variations is saved or sold.
		 *
		 * @param int $product_id Product id.
		 */
		public static function sync( $product_id ) {
			$product = WC_Test_State::$products[ (int) $product_id ] ?? null;

			if ( $product instanceof WC_Product_Variable ) {
				$product->save();
			}

			return $product;
		}
	}
}

// --- Function doubles -------------------------------------------------------

if ( ! class_exists( 'WC_Product_Variable_Subscription' ) ) {
	/**
	 * A type another plugin builds on products with variations, as WooCommerce
	 * Subscriptions does.
	 */
	class WC_Product_Variable_Subscription extends WC_Product_Variable { // phpcs:ignore

		/**
		 * Product type.
		 */
		public function get_type(): string {
			return 'variable-subscription';
		}
	}
}

if ( ! class_exists( 'WC_Product_Factory' ) ) {
	/**
	 * WooCommerce's product factory, for the one static lookup the plugin uses.
	 */
	class WC_Product_Factory { // phpcs:ignore

		/**
		 * The class name WooCommerce derives from a product type.
		 *
		 * @param string $product_type Product type.
		 *
		 * @return string|false
		 */
		public static function get_classname_from_product_type( $product_type ) {
			return $product_type ? 'WC_Product_' . implode( '_', array_map( 'ucfirst', explode( '-', $product_type ) ) ) : false;
		}
	}
}

if ( ! class_exists( 'WC_Product_External' ) ) {
	/**
	 * A product sold on another website.
	 */
	class WC_Product_External extends WC_Product { // phpcs:ignore

		/**
		 * Product type.
		 */
		public function get_type(): string {
			return 'external';
		}
	}
}

if ( ! class_exists( 'WC_Product_Grouped' ) ) {
	/**
	 * A product made of other products.
	 */
	class WC_Product_Grouped extends WC_Product { // phpcs:ignore

		/**
		 * Product type.
		 */
		public function get_type(): string {
			return 'grouped';
		}
	}
}

if ( ! function_exists( 'wc_get_product_id_by_sku' ) ) {
	/**
	 * The product id holding a SKU, or 0.
	 *
	 * @param string $sku SKU.
	 */
	function wc_get_product_id_by_sku( $sku ): int { // phpcs:ignore
		return (int) ( WC_Test_State::$skus[ (string) $sku ] ?? 0 );
	}
}

if ( ! function_exists( 'wc_get_product' ) ) {
	/**
	 * Load a product.
	 *
	 * @param int $id Product id.
	 *
	 * @return WC_Product|false
	 */
	function wc_get_product( $id = 0 ) {
		$product = WC_Test_State::$products[ (int) $id ] ?? false;

		/*
		 * Loading reads the modified time from the database. The double keeps
		 * one object per id, so reading it again brings that object up to date.
		 */
		if ( $product instanceof WC_Product && isset( WC_Test_State::$modified[ (int) $id ] ) ) {
			$product->seed( 'date_modified', new WC_DateTime( '@' . WC_Test_State::$modified[ (int) $id ] ) );
		}

		return $product;
	}
}

if ( ! function_exists( 'wc_format_decimal' ) ) {
	/**
	 * Normalise a decimal, as WooCommerce does.
	 *
	 * @param mixed $number     Raw value.
	 * @param mixed $dp         Decimal places, or false.
	 * @param bool  $trim_zeros Whether to trim trailing zeros.
	 */
	function wc_format_decimal( $number, $dp = false, bool $trim_zeros = false ): string {
		$number = str_replace( ',', '.', trim( (string) $number ) );

		if ( ! is_numeric( $number ) ) {
			return '';
		}

		if ( $trim_zeros && false !== strpos( $number, '.' ) ) {
			$number = rtrim( rtrim( $number, '0' ), '.' );
		}

		return '' === $number ? '0' : $number;
	}
}

if ( ! function_exists( 'wc_clean' ) ) {
	/**
	 * Clean a value.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return mixed
	 */
	function wc_clean( $value ) {
		return is_string( $value ) ? sanitize_text_field( $value ) : $value;
	}
}

if ( ! function_exists( 'wc_product_has_unique_sku' ) ) {
	/**
	 * Whether a SKU is free.
	 *
	 * @param int    $product_id Product id.
	 * @param string $sku        SKU.
	 */
	function wc_product_has_unique_sku( $product_id, $sku ): bool {
		$owner = WC_Test_State::$skus[ (string) $sku ] ?? 0;

		return ! $owner || (int) $owner === (int) $product_id;
	}
}

if ( ! function_exists( 'wc_get_product_stock_status_options' ) ) {
	/**
	 * Stock status vocabulary.
	 *
	 * @return array<string, string>
	 */
	function wc_get_product_stock_status_options(): array {
		return array(
			'instock'     => 'In stock',
			'outofstock'  => 'Out of stock',
			'onbackorder' => 'On backorder',
		);
	}
}

if ( ! function_exists( 'wc_get_product_backorder_options' ) ) {
	/**
	 * Backorder vocabulary.
	 *
	 * @return array<string, string>
	 */
	function wc_get_product_backorder_options(): array {
		return array(
			'no'     => 'Do not allow',
			'notify' => 'Allow, but notify customer',
			'yes'    => 'Allow',
		);
	}
}

if ( ! function_exists( 'get_the_terms' ) ) {
	/**
	 * Terms attached to an object.
	 *
	 * @param int    $id       Object id.
	 * @param string $taxonomy Taxonomy.
	 *
	 * @return array<int, object>|false
	 */
	function get_the_terms( $id, $taxonomy ) {
		if ( 'product_type' !== $taxonomy ) {
			return false;
		}

		$slug = WC_Test_State::$type_terms[ (int) $id ] ?? null;

		// A product WooCommerce stored carries the type term of the class it
		// was saved as; a test sets a different one to stand for a type whose
		// plugin is switched off.
		if ( null === $slug && isset( WC_Test_State::$products[ (int) $id ] ) && ! WC_Test_State::$products[ (int) $id ] instanceof WC_Product_Variation ) {
			$slug = WC_Test_State::$products[ (int) $id ]->get_type();
		}

		if ( null === $slug ) {
			return false;
		}

		$term       = new stdClass();
		$term->slug = $slug;
		$term->name = $slug;

		return array( $term );
	}
}

if ( ! function_exists( 'get_term' ) ) {
	/**
	 * A term by id.
	 *
	 * @param int    $id       Term id.
	 * @param string $taxonomy Taxonomy.
	 *
	 * @return WP_Term|null
	 */
	function get_term( $id, $taxonomy = '' ) {
		$stored = WC_Test_State::$terms[ $taxonomy ][ (int) $id ] ?? null;

		if ( null === $stored ) {
			return null;
		}

		$term          = new WP_Term();
		$term->term_id = (int) $stored->term_id;
		$term->name    = (string) $stored->name;
		$term->slug    = (string) $stored->slug;

		return $term;
	}
}

if ( ! function_exists( 'get_term_by' ) ) {
	/**
	 * A term by field.
	 *
	 * @param string $field    Field.
	 * @param mixed  $value    Value.
	 * @param string $taxonomy Taxonomy.
	 *
	 * @return WP_Term|false
	 */
	function get_term_by( $field, $value, $taxonomy = '' ) {
		foreach ( WC_Test_State::$terms[ $taxonomy ] ?? array() as $stored ) {
			if ( 'name' === $field && $stored->name === $value ) {
				return get_term( (int) $stored->term_id, $taxonomy );
			}

			if ( 'slug' === $field && $stored->slug === $value ) {
				return get_term( (int) $stored->term_id, $taxonomy );
			}
		}

		return false;
	}
}

if ( ! function_exists( 'wp_insert_term' ) ) {
	/**
	 * Create a term.
	 *
	 * @param string $name     Term name.
	 * @param string $taxonomy Taxonomy.
	 *
	 * @return array<string, int>
	 */
	function wp_insert_term( $name, $taxonomy = '', $args = array() ) {
		$id = WC_Test_State::$next_id++;

		WC_Test_State::add_term( $taxonomy, $id, (string) $name );

		return array( 'term_id' => $id );
	}
}

if ( ! function_exists( 'wp_delete_term' ) ) {
	/**
	 * Remove a term.
	 *
	 * @param int    $term_id  Term id.
	 * @param string $taxonomy Taxonomy.
	 */
	function wp_delete_term( $term_id, $taxonomy ): bool { // phpcs:ignore
		foreach ( WC_Test_State::$terms[ $taxonomy ] ?? array() as $index => $term ) {
			if ( (int) $term->term_id === (int) $term_id ) {
				unset( WC_Test_State::$terms[ $taxonomy ][ $index ] );

				return true;
			}
		}

		return false;
	}
}

if ( ! function_exists( 'get_option' ) ) {
	/**
	 * Read an option.
	 *
	 * @param string $key      Option name.
	 * @param mixed  $fallback Default.
	 *
	 * @return mixed
	 */
	function get_option( $key, $fallback = false ) {
		return WC_Test_State::$options[ $key ] ?? $fallback;
	}
}

if ( ! function_exists( 'update_option' ) ) {
	/**
	 * Store an option.
	 *
	 * @param string $key      Option name.
	 * @param mixed  $value    Value.
	 * @param mixed  $autoload Whether to load it on every request.
	 */
	function update_option( $key, $value, $autoload = null ): bool {
		WC_Test_State::$options[ $key ] = $value;

		return true;
	}
}

if ( ! function_exists( 'wp_kses_post' ) ) {
	/**
	 * Strip what a user without unfiltered_html may not post.
	 *
	 * @param string $value Raw value.
	 */
	function wp_kses_post( $value ): string {
		return (string) preg_replace( '#<script\b[^>]*>.*?</script>#is', '', (string) $value );
	}
}

if ( ! class_exists( 'WP_User' ) ) {
	/**
	 * WordPress user object.
	 */
	class WP_User { // phpcs:ignore

		/**
		 * User id.
		 *
		 * @var int
		 */
		public int $ID = 1; // phpcs:ignore

		/**
		 * Roles.
		 *
		 * @var array<int, string>
		 */
		public array $roles = array( 'kzsm_store_manager' );
	}
}

if ( ! function_exists( 'wp_get_current_user' ) ) {
	/**
	 * The signed-in user.
	 */
	function wp_get_current_user(): WP_User {
		return new WP_User();
	}
}

if ( ! function_exists( 'get_userdata' ) ) {
	/**
	 * A user by id: the same user the tests are signed in as.
	 *
	 * @param int $id User id.
	 *
	 * @return WP_User|false
	 */
	function get_userdata( $id ) {
		if ( (int) $id <= 0 ) {
			return false;
		}

		$user     = new WP_User();
		$user->ID = (int) $id;

		return $user;
	}
}

if ( ! function_exists( 'user_can' ) ) {
	/**
	 * Whether a user has a capability.
	 *
	 * @param mixed  $user       User.
	 * @param string $capability Capability.
	 */
	function user_can( $user, $capability ): bool {
		return current_user_can( $capability );
	}
}

if ( ! function_exists( 'get_post_status_object' ) ) {
	/**
	 * A post status object.
	 *
	 * @param string $status Status slug.
	 *
	 * @return object|null
	 */
	function get_post_status_object( $status ) {
		$labels = array(
			'publish' => 'Published',
			'draft'   => 'Draft',
			'pending' => 'Pending Review',
			'private' => 'Private',
		);

		if ( ! isset( $labels[ $status ] ) ) {
			return null;
		}

		$object        = new stdClass();
		$object->label = $labels[ $status ];

		return $object;
	}
}

if ( ! function_exists( 'wc_get_product_types' ) ) {
	/**
	 * Registered product types.
	 *
	 * @return array<string, string>
	 */
	function wc_get_product_types(): array {
		return array(
			'simple'   => 'Simple product',
			'variable' => 'Variable product',
			'grouped'  => 'Grouped product',
			'external' => 'External/Affiliate product',
		);
	}
}

if ( ! function_exists( 'wc_get_low_stock_amount' ) ) {
	/**
	 * The effective low-stock threshold for a product.
	 *
	 * @param WC_Product $product Product.
	 */
	function wc_get_low_stock_amount( WC_Product $product ): int {
		$own = $product->get( 'low_stock_amount' );

		// A variation with no threshold of its own takes its product's.
		if ( '' === (string) $own && $product instanceof WC_Product_Variation ) {
			$parent = WC_Test_State::$products[ (int) $product->get( 'parent_id' ) ] ?? null;
			$own    = $parent instanceof WC_Product ? $parent->get( 'low_stock_amount' ) : '';
		}

		if ( '' === (string) $own ) {
			return (int) get_option( 'woocommerce_notify_low_stock_amount', 2 );
		}

		return (int) $own;
	}
}

if ( ! function_exists( 'wp_get_attachment_image_src' ) ) {
	/**
	 * An attachment image source.
	 *
	 * @param int    $id   Attachment id.
	 * @param string $size Size name.
	 *
	 * @return array<int, mixed>|false
	 */
	function wp_get_attachment_image_src( $id, $size = 'thumbnail' ) {
		return $id > 0 ? array( 'https://example.test/image-' . (int) $id . '.jpg', 150, 150 ) : false;
	}
}

if ( ! function_exists( 'get_taxonomy' ) ) {
	/**
	 * A taxonomy object carrying its capability map.
	 *
	 * @param string $taxonomy Taxonomy name.
	 *
	 * @return object|false
	 */
	function get_taxonomy( $taxonomy ) {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return false;
		}

		$object                    = new stdClass();
		$object->cap               = new stdClass();
		$object->cap->assign_terms = 'assign_product_terms';

		return $object;
	}
}

if ( ! function_exists( 'taxonomy_exists' ) ) {
	/**
	 * Whether a taxonomy is registered.
	 *
	 * @param string $taxonomy Taxonomy name.
	 */
	function taxonomy_exists( $taxonomy ): bool {
		return in_array( $taxonomy, array( 'product_cat', 'product_tag' ), true )
			|| isset( WC_Test_State::$terms[ $taxonomy ] );
	}
}

if ( ! function_exists( 'wc_attribute_taxonomy_id_by_name' ) ) {
	/**
	 * The store's id for an attribute taxonomy.
	 *
	 * @param string $taxonomy Taxonomy name.
	 */
	function wc_attribute_taxonomy_id_by_name( $taxonomy ): int {
		return WC_Test_State::$attribute_ids[ $taxonomy ] ?? 0;
	}
}

if ( ! function_exists( 'wc_attribute_label' ) ) {
	/**
	 * A readable name for an attribute taxonomy.
	 *
	 * @param string $taxonomy Taxonomy name.
	 */
	function wc_attribute_label( $taxonomy ): string {
		return ucfirst( str_replace( array( 'pa_', '-', '_' ), array( '', ' ', ' ' ), (string) $taxonomy ) );
	}
}

if ( ! class_exists( 'WC_Product_Attribute' ) ) {
	/**
	 * One attribute attached to a product.
	 */
	class WC_Product_Attribute { // phpcs:ignore

		/**
		 * Attribute data.
		 *
		 * @var array<string, mixed>
		 */
		private array $data = array(
			'id'        => 0,
			'name'      => '',
			'options'   => array(),
			'position'  => 0,
			'visible'   => false,
			'variation' => false,
		);

		/**
		 * Whether this attribute is a taxonomy.
		 */
		public function is_taxonomy(): bool {
			return 0 < (int) $this->data['id'];
		}

		/**
		 * Magic accessor covering the getter and setter pairs.
		 *
		 * @param string            $method    Method name.
		 * @param array<int, mixed> $arguments Arguments.
		 *
		 * @return mixed
		 *
		 * @throws BadMethodCallException When the method is not a known accessor.
		 */
		public function __call( string $method, array $arguments ) {
			if ( 0 === strpos( $method, 'get_' ) ) {
				return $this->data[ substr( $method, 4 ) ] ?? null;
			}

			if ( 0 === strpos( $method, 'set_' ) ) {
				$this->data[ substr( $method, 4 ) ] = $arguments[0];

				return null;
			}

			throw new BadMethodCallException( $method );
		}
	}
}

if ( ! function_exists( 'number_format_i18n' ) ) {
	/**
	 * Format a number.
	 *
	 * @param float|int $number   Number.
	 * @param int       $decimals Decimal places.
	 */
	function number_format_i18n( $number, $decimals = 0 ): string {
		return number_format( (float) $number, (int) $decimals );
	}
}

if ( ! function_exists( 'get_post_type' ) ) {
	/**
	 * The post type of an object.
	 *
	 * @param int $id Post id.
	 *
	 * @return string|false
	 */
	function get_post_type( $id = 0 ) {
		if ( isset( WC_Test_State::$attachments[ (int) $id ] ) ) {
			return 'attachment';
		}

		if ( class_exists( 'WP_Media_Test_State' ) && isset( WP_Media_Test_State::$posts[ (int) $id ] ) ) {
			return (string) WP_Media_Test_State::$posts[ (int) $id ]['type'];
		}

		$product = WC_Test_State::$products[ (int) $id ] ?? null;

		if ( ! $product ) {
			return false;
		}

		return 'variation' === $product->get_type() ? 'product_variation' : 'product';
	}
}

if ( ! function_exists( 'get_post_mime_type' ) ) {
	/**
	 * The mime type of an attachment.
	 *
	 * @param int $id Post id.
	 *
	 * @return string|false
	 */
	function get_post_mime_type( $id = 0 ) {
		return WC_Test_State::$attachments[ (int) $id ] ?? false;
	}
}

if ( ! function_exists( 'get_post_meta' ) ) {
	/**
	 * Read post meta.
	 *
	 * @param int    $id     Post id.
	 * @param string $key    Meta key.
	 * @param bool   $single Whether to return a single value.
	 *
	 * @return mixed
	 */
	function get_post_meta( $id, $key = '', $single = false ) {
		$stored = WC_Test_State::$meta[ (int) $id ] ?? array();

		if ( '' === $key ) {
			return $stored;
		}

		if ( ! array_key_exists( $key, $stored ) ) {
			return $single ? '' : array();
		}

		return $single ? $stored[ $key ] : array( $stored[ $key ] );
	}
}

if ( ! function_exists( 'update_post_meta' ) ) {
	/**
	 * Write post meta.
	 *
	 * @param int    $id    Post id.
	 * @param string $key   Meta key.
	 * @param mixed  $value Value.
	 *
	 * @return bool
	 */
	function update_post_meta( $id, $key, $value ) {
		if ( ! empty( WC_Test_State::$refuse_meta[ $key ] ) ) {
			return false;
		}

		// WordPress returns false for a value that was already stored.
		if ( array_key_exists( $key, WC_Test_State::$meta[ (int) $id ] ?? array() ) && WC_Test_State::$meta[ (int) $id ][ $key ] === $value ) {
			return false;
		}

		WC_Test_State::$meta[ (int) $id ][ $key ] = $value;

		return true;
	}
}

if ( ! function_exists( 'delete_post_meta' ) ) {
	/**
	 * Remove post meta.
	 *
	 * @param int    $id  Post id.
	 * @param string $key Meta key.
	 *
	 * @return bool
	 */
	function delete_post_meta( $id, $key ) {
		if ( ! empty( WC_Test_State::$refuse_meta[ $key ] ) ) {
			return false;
		}

		unset( WC_Test_State::$meta[ (int) $id ][ $key ] );

		return true;
	}
}

if ( ! function_exists( 'metadata_exists' ) ) {
	/**
	 * Whether an object has a meta key at all.
	 *
	 * @param string $type Object type.
	 * @param int    $id   Object id.
	 * @param string $key  Meta key.
	 */
	function metadata_exists( $type, $id, $key ): bool { // phpcs:ignore
		return array_key_exists( $key, WC_Test_State::$meta[ (int) $id ] ?? array() );
	}
}

if ( ! function_exists( 'get_terms' ) ) {
	/**
	 * Query terms.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 *
	 * @return array<int, object>
	 */
	function get_terms( $args = array() ) {
		$taxonomy = $args['taxonomy'] ?? '';
		$include  = $args['include'] ?? array();
		$found    = array();

		foreach ( WC_Test_State::$terms[ $taxonomy ] ?? array() as $term ) {
			if ( array() === $include || in_array( (int) $term->term_id, array_map( 'intval', (array) $include ), true ) ) {
				$found[] = $term;
			}
		}

		return $found;
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	/**
	 * Whether a value is an error.
	 *
	 * @param mixed $thing Value.
	 */
	function is_wp_error( $thing ): bool {
		return $thing instanceof WP_Error;
	}
}

if ( ! function_exists( 'wc_get_order_statuses' ) ) {
	/**
	 * The statuses WooCommerce ships with, keyed as it keys them, through the
	 * filter the block checkout uses to add its drafts.
	 *
	 * @return array<string, string>
	 */
	function wc_get_order_statuses(): array {
		return (array) apply_filters(
			'wc_order_statuses',
			array(
				'wc-pending'    => 'Pending payment',
				'wc-processing' => 'Processing',
				'wc-on-hold'    => 'On hold',
				'wc-completed'  => 'Completed',
				'wc-cancelled'  => 'Cancelled',
				'wc-refunded'   => 'Refunded',
				'wc-failed'     => 'Failed',
			)
		);
	}
}

if ( ! class_exists( 'WC_Order' ) ) {
	/**
	 * An order.
	 *
	 * Only the surface the portal touches. update_status() records that it was
	 * called rather than firing WooCommerce's transition, because the whole
	 * point of the portal calling it is that WooCommerce does the rest.
	 */
	class WC_Order { // phpcs:ignore

		/**
		 * Order id.
		 *
		 * @var int
		 */
		private int $id;

		/**
		 * Order properties.
		 *
		 * @var array<string, mixed>
		 */
		private array $props;

		/**
		 * How a status change is refused, if it is.
		 *
		 * `save` is a plugin's save hook or the database throwing while the
		 * order is saved; `edit` is a handler of the manual status-change
		 * action throwing before the save. WooCommerce answers the two
		 * differently, and update_status() below follows it.
		 *
		 * @var string
		 */
		public string $refuse_status = '';

		/**
		 * Whether showing the order throws, as a plugin's filter can.
		 *
		 * @var bool
		 */
		public bool $break_reading = false;

		/**
		 * Status changes this order was asked to make.
		 *
		 * @var array<int, array<string, mixed>>
		 */
		public array $transitions = array();

		/**
		 * Notes added to this order.
		 *
		 * @var array<int, array<string, mixed>>
		 */
		public array $added_notes = array();

		/**
		 * Constructor.
		 *
		 * @param int                  $id    Order id.
		 * @param array<string, mixed> $props Property overrides.
		 */
		public function __construct( int $id = 0, array $props = array() ) {
			$this->id    = $id;
			$this->props = array_merge(
				array(
					'status'        => 'processing',
					'type'          => 'shop_order',
					'total'         => '25.00',
					'currency'      => 'GBP',
					'items'         => array(),
					'item_count'    => 1,
					'date_created'  => new WC_DateTime( '@1700000000' ),
					'date_paid'     => null,
					'date_modified' => new WC_DateTime( '@1700000000' ),
				),
				$props
			);
		}

		/**
		 * Every other getter the presenter reads, from the seeded properties.
		 *
		 * @param string            $method    Method name.
		 * @param array<int, mixed> $arguments Arguments.
		 *
		 * @return mixed
		 *
		 * @throws BadMethodCallException When the method is not a known accessor.
		 */
		public function __call( string $method, array $arguments ) {
			if ( 'get_order_number' === $method ) {
				return (string) ( $this->props['order_number'] ?? $this->id );
			}

			if ( 0 === strpos( $method, 'get_' ) ) {
				return $this->props[ substr( $method, 4 ) ] ?? '';
			}

			if ( 'needs_payment' === $method ) {
				return false;
			}

			throw new BadMethodCallException( $method );
		}

		/**
		 * Order id.
		 */
		public function get_id(): int {
			return $this->id;
		}

		/**
		 * Order status, without the prefix.
		 */
		public function get_status(): string {
			return (string) $this->props['status'];
		}

		/**
		 * When the order was placed; throws when the test breaks reading.
		 *
		 * @throws \RuntimeException When reading is broken.
		 */
		public function get_date_created() {
			if ( $this->break_reading ) {
				throw new \RuntimeException( 'A plugin broke reading the order.' );
			}

			return $this->props['date_created'] ?? null;
		}

		/**
		 * Order type.
		 */
		public function get_type(): string {
			return (string) $this->props['type'];
		}

		/**
		 * Order total.
		 */
		public function get_total(): string {
			return (string) $this->props['total'];
		}

		/**
		 * When the order last changed.
		 *
		 * @return WC_DateTime|null
		 */
		public function get_date_modified() {
			return $this->props['date_modified'];
		}

		/**
		 * Seed a property without recording a change.
		 *
		 * @param string $prop  Property.
		 * @param mixed  $value Value.
		 */
		public function seed( string $prop, $value ): void {
			$this->props[ $prop ] = $value;
		}

		/**
		 * Move the order, as WooCommerce's own transition does.
		 *
		 * A refusal is answered as WooCommerce answers it. An exception from
		 * the manual status-change action escapes set_status(), so
		 * update_status() catches it, adds a note and answers false. An
		 * exception from the save itself is caught inside save(), which adds
		 * its own note and returns normally; the transition then fires anyway
		 * and update_status() answers true. Either way nothing is stored, so
		 * the order wc_get_order() loads next keeps its old status, while
		 * this copy carries the new one as WooCommerce's unsaved change.
		 *
		 * @param string $status   New status.
		 * @param string $note     Note recorded with the change.
		 * @param bool   $manual   Whether a person asked for it.
		 */
		public function update_status( $status, $note = '', $manual = false ): bool {
			if ( '' !== $this->refuse_status ) {
				$stored = clone $this;

				$this->props['status'] = (string) $status;

				if ( 'edit' === $this->refuse_status ) {
					$this->added_notes[] = array(
						'note'     => 'Update status event failed.',
						'customer' => 0,
						'manual'   => false,
					);
				} else {
					$this->added_notes[] = array(
						'note'     => 'Error saving order ID ' . $this->id . '.',
						'customer' => 0,
						'manual'   => false,
					);
					$this->transitions[] = array(
						'status' => $status,
						'note'   => $note,
						'manual' => $manual,
					);
				}

				$stored->added_notes = $this->added_notes;

				if ( isset( WC_Test_State::$orders[ $this->id ] ) ) {
					WC_Test_State::$orders[ $this->id ] = $stored;
				}

				return 'edit' !== $this->refuse_status;
			}

			$this->transitions[]           = array(
				'status' => $status,
				'note'   => $note,
				'manual' => $manual,
			);
			$this->props['status']         = (string) $status;
			$this->props['date_modified']  = new WC_DateTime( '@1700000100' );

			return true;
		}

		/**
		 * Record a note.
		 *
		 * @param string $note     Note text.
		 * @param int    $customer Whether the customer is emailed.
		 * @param bool   $manual   Whether a person wrote it.
		 */
		public function add_order_note( $note, $customer = 0, $manual = false ): int {
			$this->added_notes[] = array(
				'note'     => $note,
				'customer' => $customer,
				'manual'   => $manual,
			);

			return count( $this->added_notes );
		}
	}
}

if ( ! function_exists( 'wc_get_order' ) ) {
	/**
	 * Load an order.
	 *
	 * @param int $id Order id.
	 *
	 * @return WC_Order|false
	 */
	function wc_get_order( $id = 0 ) {
		return WC_Test_State::$orders[ (int) $id ] ?? false;
	}
}

if ( ! function_exists( 'wc_test_order_matches' ) ) {
	/**
	 * Whether an order matches a search, the way an order search reads one.
	 *
	 * WooCommerce searches an order's number and its customer's details. On
	 * the posts engine, passing `s` to wc_get_orders() does none of that: it
	 * becomes a WP_Query search of the order post's title and excerpt, which
	 * hold a generated title and the customer's note. So there only the note
	 * matches.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $term  Search term.
	 * @param bool     $query Whether the search came through wc_get_orders().
	 */
	function wc_test_order_matches( WC_Order $order, string $term, bool $query ): bool {
		$term = strtolower( trim( $term ) );

		if ( '' === $term ) {
			return true;
		}

		$fields = $query && ! WC_Test_State::$hpos
			? array( $order->get_customer_note() )
			: array(
				(string) $order->get_id(),
				$order->get_billing_email(),
				$order->get_billing_first_name(),
				$order->get_billing_last_name(),
			);

		foreach ( $fields as $field ) {
			if ( '' !== (string) $field && false !== strpos( strtolower( (string) $field ), $term ) ) {
				return true;
			}
		}

		return false;
	}
}

if ( ! function_exists( 'wc_test_order_created_within' ) ) {
	/**
	 * Whether an order was placed within a `date_created` query value.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $range `>=from`, `<=to` or `from...to`, as timestamps.
	 *
	 * @throws \LogicException When the value is in a notation the double does not read.
	 */
	function wc_test_order_created_within( WC_Order $order, string $range ): bool {
		$stamp = $order->get_date_created()->getTimestamp();

		if ( 1 === preg_match( '/^(\d+)\.\.\.(\d+)$/', $range, $bounds ) ) {
			return $stamp >= (int) $bounds[1] && $stamp <= (int) $bounds[2];
		}

		if ( 1 === preg_match( '/^(>=|<=)(\d+)$/', $range, $bound ) ) {
			return '>=' === $bound[1] ? $stamp >= (int) $bound[2] : $stamp <= (int) $bound[2];
		}

		throw new \LogicException( 'The wc_get_orders() double reads date_created only as timestamps.' );
	}
}

if ( ! function_exists( 'wc_get_orders' ) ) {
	/**
	 * Query orders, as WC_Order_Query does on either engine.
	 *
	 * The defaults are WooCommerce's: shop orders only, every registered
	 * status (so never the trash), newest first, and a page of
	 * `posts_per_page` — ten on a new site — unless a limit is given. That
	 * last one is the default that matters: a query that does not ask for more
	 * than ten gets ten.
	 *
	 * `date_created` is read in the notation the portal writes, timestamps
	 * with `>=`, `<=` or `...` between two, and anything else is refused
	 * rather than ignored.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 *
	 * @return array<int, mixed>|object
	 */
	function wc_get_orders( $args = array() ) {
		WC_Test_State::$order_queries[] = (array) $args;

		$args = array_merge(
			array(
				'type'     => 'shop_order',
				'status'   => array_keys( wc_get_order_statuses() ),
				'limit'    => (int) get_option( 'posts_per_page', 10 ),
				'page'     => 1,
				'orderby'  => 'date',
				'order'    => 'DESC',
				'return'   => 'objects',
				'paginate' => false,
			),
			(array) $args
		);

		$types    = (array) $args['type'];
		$statuses = array_map(
			static function ( $status ): string {
				return 0 === strpos( (string) $status, 'wc-' ) || 'trash' === $status ? (string) $status : 'wc-' . $status;
			},
			(array) $args['status']
		);
		$matches  = array();

		foreach ( WC_Test_State::$orders as $order ) {
			if ( ! in_array( $order->get_type(), $types, true ) ) {
				continue;
			}

			$status = 'trash' === $order->get_status() ? 'trash' : 'wc-' . $order->get_status();

			if ( ! in_array( $status, $statuses, true ) ) {
				continue;
			}

			if ( isset( $args['s'] ) && ! wc_test_order_matches( $order, (string) $args['s'], true ) ) {
				continue;
			}

			if ( isset( $args['date_created'] ) && ! wc_test_order_created_within( $order, (string) $args['date_created'] ) ) {
				continue;
			}

			$matches[] = $order;
		}

		$direction = 'ASC' === strtoupper( (string) $args['order'] ) ? 1 : -1;

		usort(
			$matches,
			static function ( WC_Order $a, WC_Order $b ) use ( $direction ): int {
				$by_date = $a->get_date_created()->getTimestamp() <=> $b->get_date_created()->getTimestamp();

				return $direction * ( 0 !== $by_date ? $by_date : $a->get_id() <=> $b->get_id() );
			}
		);

		$total = count( $matches );
		$limit = (int) $args['limit'];

		if ( $limit > 0 ) {
			$matches = array_slice( $matches, ( max( 1, (int) $args['page'] ) - 1 ) * $limit, $limit );
		}

		if ( 'ids' === $args['return'] ) {
			$matches = array_map(
				static function ( WC_Order $order ): int {
					return $order->get_id();
				},
				$matches
			);
		}

		if ( ! empty( $args['paginate'] ) ) {
			return (object) array(
				'orders'        => $matches,
				'total'         => $total,
				'max_num_pages' => $limit > 0 ? (int) ceil( $total / $limit ) : 1,
			);
		}

		return $matches;
	}
}

if ( ! class_exists( 'WC_Test_Order_Data_Store' ) ) {
	/**
	 * The order data store, as far as searching goes.
	 */
	final class WC_Test_Order_Data_Store { // phpcs:ignore

		/**
		 * Order ids matching a search.
		 *
		 * On the order tables this is OrdersTableDataStore::search_orders():
		 * wc_get_orders() with `s`, and nothing else — so WooCommerce's
		 * default page size applies — then its own filter. On posts it is a
		 * direct search of every order's details, with no limit and no
		 * regard to status or type, then the posts engine's filter.
		 *
		 * @param string $term Search term.
		 *
		 * @return array<int, int>
		 */
		public function search_orders( $term ): array {
			if ( WC_Test_State::$hpos ) {
				$ids = wc_get_orders(
					array(
						's'      => $term,
						'return' => 'ids',
					)
				);

				return array_map( 'intval', (array) apply_filters( 'woocommerce_cot_shop_order_search_results', $ids, $term ) );
			}

			$ids = array();

			foreach ( WC_Test_State::$orders as $order ) {
				if ( wc_test_order_matches( $order, (string) $term, false ) ) {
					$ids[] = $order->get_id();
				}
			}

			return array_map( 'intval', (array) apply_filters( 'woocommerce_shop_order_search_results', $ids, $term, array() ) );
		}
	}
}

if ( ! class_exists( 'WC_Data_Store' ) ) {
	/**
	 * WooCommerce's data store loader.
	 */
	final class WC_Data_Store { // phpcs:ignore

		/**
		 * Load a data store.
		 *
		 * @param string $type Object type.
		 *
		 * @return WC_Test_Order_Data_Store
		 *
		 * @throws Exception When asked for a store the doubles do not have.
		 */
		public static function load( $type ) {
			if ( 'order' !== $type ) {
				throw new Exception( 'Invalid data store.' );
			}

			return new WC_Test_Order_Data_Store();
		}
	}
}

if ( ! function_exists( 'wc_get_coupon_types' ) ) {
	/**
	 * The discount types WooCommerce ships with.
	 *
	 * @return array<string, string>
	 */
	function wc_get_coupon_types(): array {
		return array(
			'percent'       => 'Percentage discount',
			'fixed_cart'    => 'Fixed cart discount',
			'fixed_product' => 'Fixed product discount',
		);
	}
}

if ( ! function_exists( 'wc_format_coupon_code' ) ) {
	/**
	 * Format a coupon code as WooCommerce does: trimmed and lowercased.
	 *
	 * Core hooks html_entity_decode, wc_sanitize_coupon_code and wc_strtolower
	 * onto the woocommerce_coupon_code filter, and the lowercasing is the part
	 * that matters to the portal.
	 *
	 * @param string $value Raw code.
	 */
	function wc_format_coupon_code( $value ): string {
		return strtolower( trim( (string) $value ) );
	}
}

if ( ! function_exists( 'wc_get_coupon_id_by_code' ) ) {
	/**
	 * The id of the coupon holding a code, or zero.
	 *
	 * @param string $code Coupon code.
	 */
	function wc_get_coupon_id_by_code( $code ): int {
		return WC_Test_State::$coupon_codes[ wc_format_coupon_code( $code ) ] ?? 0;
	}
}

if ( ! class_exists( 'WC_Coupon' ) ) {
	/**
	 * A coupon.
	 *
	 * Only the surface the portal touches, with WooCommerce's own lowercasing
	 * of the code, which is the behaviour the editor has to account for.
	 */
	class WC_Coupon { // phpcs:ignore

		/**
		 * Coupon id.
		 *
		 * @var int
		 */
		private int $id;

		/**
		 * Coupon properties.
		 *
		 * @var array<string, mixed>
		 */
		private array $props;

		/**
		 * Properties changed since load.
		 *
		 * @var array<string, mixed>
		 */
		private array $changes = array();

		/**
		 * Constructor.
		 *
		 * @param int $id Coupon id.
		 */
		public function __construct( int $id = 0 ) {
			$this->id    = $id;
			$this->props = array(
				'code'                   => '',
				'description'            => '',
				'discount_type'          => 'fixed_cart',
				'amount'                 => '0',
				'date_expires'           => null,
				'date_modified'          => new WC_DateTime( '@1700000000' ),
				'usage_count'            => 0,
				'usage_limit'            => 0,
				'usage_limit_per_user'   => 0,
				'limit_usage_to_x_items' => null,
				'free_shipping'          => false,
				'individual_use'         => false,
				'exclude_sale_items'     => false,
				'minimum_amount'         => '',
				'maximum_amount'         => '',
				'product_ids'            => array(),
				'excluded_product_ids'   => array(),
				'product_categories'     => array(),
				'excluded_product_categories' => array(),
				'email_restrictions'     => array(),
			);
		}

		/**
		 * Coupon id.
		 */
		public function get_id(): int {
			return $this->id;
		}

		/**
		 * Properties changed since load.
		 *
		 * @return array<string, mixed>
		 */
		public function get_changes(): array {
			return $this->changes;
		}

		/**
		 * Seed a property without recording a change.
		 *
		 * @param string $prop  Property.
		 * @param mixed  $value Value.
		 */
		public function seed( string $prop, $value ): void {
			$this->props[ $prop ] = $value;
		}

		/**
		 * Read a property.
		 *
		 * @param string $prop Property.
		 *
		 * @return mixed
		 */
		public function get( string $prop ) {
			return $this->props[ $prop ] ?? null;
		}

		/**
		 * Store the coupon, taking an id if it is new.
		 */
		public function save(): int {
			if ( 0 === $this->id ) {
				$this->id = ++WC_Test_State::$next_id;
			}

			WC_Test_State::$coupon_codes[ (string) $this->props['code'] ] = $this->id;

			return $this->id;
		}

		/**
		 * Remove the coupon.
		 *
		 * @param bool $force Whether to bypass the trash.
		 */
		public function delete( bool $force = false ): bool {
			unset( WC_Test_State::$coupon_codes[ (string) $this->props['code'] ] );

			return true;
		}

		/**
		 * Magic accessor covering the getter and setter pairs.
		 *
		 * @param string            $method    Method name.
		 * @param array<int, mixed> $arguments Arguments.
		 *
		 * @return mixed
		 *
		 * @throws BadMethodCallException When the method is not a known accessor.
		 */
		public function __call( string $method, array $arguments ) {
			if ( 0 === strpos( $method, 'get_' ) ) {
				return $this->props[ substr( $method, 4 ) ] ?? null;
			}

			if ( 0 === strpos( $method, 'set_' ) ) {
				$prop  = substr( $method, 4 );
				$value = $arguments[0];

				// WooCommerce lowercases every code on the way into the setter.
				if ( 'code' === $prop ) {
					$value = wc_format_coupon_code( (string) $value );
				}

				// Dates go through WC_Data::set_date_prop().
				if ( 0 === strpos( $prop, 'date_' ) ) {
					$value = wc_test_date_prop( $value );
				}

				/*
				 * WC_Coupon::set_amount() refuses a negative amount, and a
				 * percentage over a hundred against the type the coupon has
				 * at that moment. set_discount_type() checks nothing about the
				 * amount, which is how a coupon can end up holding both.
				 */
				if ( 'amount' === $prop ) {
					$value = wc_format_decimal( $value );
					$value = is_numeric( $value ) ? $value : '0';

					if ( (float) $value < 0 || ( 'percent' === $this->props['discount_type'] && (float) $value > 100 ) ) {
						throw new WC_Data_Exception( 'Invalid discount amount.' );
					}
				}

				if ( ( $this->props[ $prop ] ?? null ) !== $value ) {
					$this->changes[ $prop ] = $value;
				}

				$this->props[ $prop ] = $value;

				return null;
			}

			throw new BadMethodCallException( $method );
		}
	}
}
