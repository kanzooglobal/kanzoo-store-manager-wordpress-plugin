<?php
/**
 * WooCommerce Analytics report queries, recording how they are used.
 *
 * @package Kanzoo\StoreManager
 */

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, Universal.Namespaces.DisallowCurlyBraceSyntax.Forbidden, Universal.Namespaces.OneDeclarationPerFile.MultipleFound

namespace Automattic\WooCommerce\Admin\API\Reports {

	/**
	 * Every report query built in a test, in order.
	 */
	final class Test_Queries {

		/**
		 * Class, name and arguments of each query built.
		 *
		 * @var array<int, array<string, mixed>>
		 */
		public static array $built = array();
	}

	if ( ! class_exists( GenericQuery::class ) ) {
		/**
		 * The query WooCommerce 9.3 and later offer for any report.
		 */
		class GenericQuery { // phpcs:ignore

			/**
			 * Query arguments.
			 *
			 * @var array<string, mixed>
			 */
			protected array $args;

			/**
			 * Report name.
			 *
			 * @var string|null
			 */
			protected $name;

			/**
			 * Record the query.
			 *
			 * @param array<string, mixed> $args Arguments.
			 * @param string|null          $name Report name.
			 */
			public function __construct( $args, $name = null ) {
				$this->args = $args;
				$this->name = $name;

				Test_Queries::$built[] = array(
					'class' => static::class,
					'name'  => $name,
					'args'  => $args,
				);
			}

			/**
			 * One product sold.
			 */
			public function get_data() {
				return (object) array(
					'data' => array(
						array(
							'product_id'   => 7,
							'items_sold'   => 3,
							'net_revenue'  => 30.5,
							'orders_count' => 2,
						),
					),
				);
			}
		}
	}
}

namespace Automattic\WooCommerce\Admin\API\Reports\Products {

	use Automattic\WooCommerce\Admin\API\Reports\Test_Queries;

	if ( ! class_exists( Query::class ) ) {
		/**
		 * The product query class of WooCommerce before 9.3.
		 */
		class Query { // phpcs:ignore

			/**
			 * Record the query.
			 *
			 * @param array<string, mixed> $args Arguments.
			 */
			public function __construct( $args = array() ) {
				Test_Queries::$built[] = array(
					'class' => static::class,
					'name'  => null,
					'args'  => $args,
				);
			}

			/**
			 * One product sold.
			 */
			public function get_data() {
				return (object) array(
					'data' => array(
						array(
							'product_id'   => 9,
							'items_sold'   => 1,
							'net_revenue'  => 12.0,
							'orders_count' => 1,
						),
					),
				);
			}
		}
	}
}

namespace Automattic\WooCommerce\Admin\API\Reports\Revenue {

	use Automattic\WooCommerce\Admin\API\Reports\Test_Queries;

	if ( ! class_exists( Query::class ) ) {
		/**
		 * WooCommerce's revenue statistics query.
		 */
		class Query { // phpcs:ignore

			/**
			 * The totals the next query answers with.
			 *
			 * @var array<string, mixed>
			 */
			public static array $totals = array();

			/**
			 * Query arguments.
			 *
			 * @var array<string, mixed>
			 */
			private array $args;

			/**
			 * Record the query.
			 *
			 * @param array<string, mixed> $args Arguments.
			 */
			public function __construct( $args = array() ) {
				$this->args = $args;

				Test_Queries::$built[] = array(
					'class' => static::class,
					'name'  => null,
					'args'  => $args,
				);
			}

			/**
			 * The seeded totals, limited to the fields asked for, as the data
			 * store limits its columns.
			 */
			public function get_data() {
				$fields = isset( $this->args['fields'] ) && is_array( $this->args['fields'] ) ? $this->args['fields'] : array_keys( self::$totals );

				return (object) array(
					'totals'    => (object) array_intersect_key( self::$totals, array_flip( $fields ) ),
					'intervals' => array(),
				);
			}
		}
	}
}
