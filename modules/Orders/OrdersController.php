<?php
/**
 * Order endpoints.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Orders;

use Kanzoo\StoreManager\Rest\AbstractController;

defined( 'ABSPATH' ) || exit;

/**
 * Serves the orders screens.
 *
 * The capability asked for is the plural, non-meta one, deliberately, and the
 * reason is the storage engine. With High-Performance Order Storage on, an
 * order is not a row in `wp_posts`, so `map_meta_cap()` on `edit_shop_order`
 * with an id can resolve to `do_not_allow` on some WooCommerce versions — the
 * check would refuse a person who plainly does have permission, and only on the
 * engine that is harder to test. `edit_shop_orders` behaves identically under
 * both.
 *
 * The routes for one order still authorise against that order, so its id
 * reaches the `kanzoo_store_manager_can` filter: a site that limits who may
 * see which orders can refuse one there. Beyond that, the order has to load,
 * be a shop order and not be one the portal keeps out of its lists.
 */
final class OrdersController extends AbstractController {

	/**
	 * Query service.
	 *
	 * @var OrderQuery
	 */
	private OrderQuery $query;

	/**
	 * Write service.
	 *
	 * @var OrderWriter
	 */
	private OrderWriter $writer;

	/**
	 * Presenter.
	 *
	 * @var OrderPresenter
	 */
	private OrderPresenter $presenter;

	/**
	 * Constructor.
	 *
	 * @param OrderQuery     $query     Query service.
	 * @param OrderWriter    $writer    Write service.
	 * @param OrderPresenter $presenter Presenter.
	 */
	public function __construct( OrderQuery $query, OrderWriter $writer, OrderPresenter $presenter ) {
		$this->query     = $query;
		$this->writer    = $writer;
		$this->presenter = $presenter;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace(),
			'/orders',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_orders' ),
					'permission_callback' => $this->permission_for( 'orders.read' ),
					'args'                => array(
						'page'     => array(
							'type'              => 'integer',
							'default'           => 1,
							'sanitize_callback' => 'absint',
						),
						'per_page' => array(
							'type'              => 'integer',
							'default'           => 20,
							'sanitize_callback' => 'absint',
						),
						'search'   => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'status'   => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_key',
						),
						'from'     => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'to'       => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'orderby'  => array(
							'type'              => 'string',
							'default'           => 'date',
							'sanitize_callback' => 'sanitize_key',
						),
						'order'    => array(
							'type'              => 'string',
							'default'           => 'desc',
							'sanitize_callback' => 'sanitize_key',
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace(),
			'/orders/options',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_options' ),
					'permission_callback' => $this->permission_for( 'orders.read' ),
				),
			)
		);

		register_rest_route(
			$this->namespace(),
			'/orders/(?P<id>[\d]+)',
			array(
				'args' => array(
					'id' => array(
						'description'       => __( 'The order to act on.', 'kanzoo-store-manager' ),
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_order' ),
					'permission_callback' => $this->permission_for_object( 'orders.read' ),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_order' ),
					'permission_callback' => $this->permission_for_object( 'orders.edit' ),
				),
			)
		);

		register_rest_route(
			$this->namespace(),
			'/orders/(?P<id>[\d]+)/notes',
			array(
				'args' => array(
					'id' => array(
						'description'       => __( 'The order to add a note to.', 'kanzoo-store-manager' ),
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_note' ),
					'permission_callback' => $this->permission_for_object( 'orders.edit' ),
				),
			)
		);
	}

	/**
	 * A page of orders.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function list_orders( \WP_REST_Request $request ) {
		try {
			$result = $this->query->run(
				array(
					'page'     => (int) $request->get_param( 'page' ),
					'per_page' => min( self::MAX_PER_PAGE, (int) $request->get_param( 'per_page' ) ),
					'search'   => (string) $request->get_param( 'search' ),
					'status'   => (string) $request->get_param( 'status' ),
					'from'     => (string) $request->get_param( 'from' ),
					'to'       => (string) $request->get_param( 'to' ),
					'orderby'  => (string) $request->get_param( 'orderby' ),
					'order'    => (string) $request->get_param( 'order' ),
				)
			);
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Listing orders failed' );
		}

		return $this->respond(
			$result['items'],
			array(
				'pagination' => array(
					'page'    => $result['page'],
					'perPage' => $result['per_page'],
					'total'   => $result['total'],
				),

				/*
				 * Says the search found more than it is willing to sort. The
				 * screen tells the person to narrow it rather than showing a
				 * count that quietly stops at the cap.
				 */
				'truncated'  => $result['truncated'],
				'searchCap'  => OrderQuery::MAX_SEARCH_RESULTS,
			)
		);
	}

	/**
	 * The vocabulary the screens need.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_options(): \WP_REST_Response {
		$statuses = function_exists( 'wc_get_order_statuses' ) ? (array) wc_get_order_statuses() : array();
		$filters  = array();

		foreach ( $statuses as $key => $label ) {
			$value = (string) preg_replace( '/^wc-/', '', (string) $key );

			// A filter that could only ever find orders the portal will not open.
			if ( in_array( $value, OrderQuery::HIDDEN_STATUSES, true ) ) {
				continue;
			}

			$filters[] = array(
				'value' => $value,
				'label' => (string) $label,
			);
		}

		return $this->respond(
			array(
				// Every status can be filtered by, even the two that cannot be set.
				'statuses' => $filters,
				'settable' => OrderWriter::STATUSES,
			)
		);
	}

	/**
	 * One order.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_order( \WP_REST_Request $request ) {
		$order = $this->resolve_order( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $order ) ) {
			return $order;
		}

		try {
			return $this->respond( $this->detail( $order ) );
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Failed to show an order', array( 'order_id' => $order->get_id() ) );
		}
	}

	/**
	 * Change an order's status.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_order( \WP_REST_Request $request ) {
		$order = $this->resolve_order( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $order ) ) {
			return $order;
		}

		$body = $request->get_json_params();
		$body = is_array( $body ) ? $body : array();

		if ( ! isset( $body['status'] ) ) {
			return $this->error(
				'kzsm_nothing_to_save',
				__( 'There was nothing to change.', 'kanzoo-store-manager' ),
				400
			);
		}

		try {
			$result = $this->writer->set_status(
				$order,
				(string) $body['status'],
				isset( $body['version'] ) ? (string) $body['version'] : '',
				isset( $body['note'] ) ? (string) $body['note'] : ''
			);
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Failed to update an order', array( 'order_id' => $order->get_id() ) );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		try {
			return $this->respond( $this->detail( $result ) );
		} catch ( \Throwable $exception ) {
			return $this->saved_but_not_shown( $exception, 'Showing an order after a status change failed', array( 'order_id' => $order->get_id() ) );
		}
	}

	/**
	 * Add a note to an order.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_note( \WP_REST_Request $request ) {
		$order = $this->resolve_order( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $order ) ) {
			return $order;
		}

		$body = $request->get_json_params();
		$body = is_array( $body ) ? $body : array();

		try {
			$result = $this->writer->add_note(
				$order,
				isset( $body['note'] ) ? (string) $body['note'] : '',
				! empty( $body['customer'] )
			);
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Failed to add an order note', array( 'order_id' => $order->get_id() ) );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		try {
			$fresh = wc_get_order( $order->get_id() );

			return $this->respond( $this->detail( $fresh instanceof \WC_Order ? $fresh : $order ), array(), 201 );
		} catch ( \Throwable $exception ) {
			return $this->saved_but_not_shown( $exception, 'Showing an order after adding a note failed', array( 'order_id' => $order->get_id() ) );
		}
	}

	/**
	 * An order with its notes and the transitions it can make.
	 *
	 * @param \WC_Order $order Order.
	 *
	 * @return array<string, mixed>
	 */
	private function detail( \WC_Order $order ): array {
		$detail = $this->presenter->detail( $order );

		$detail['notes']       = $this->writer->notes( $order );
		$detail['transitions'] = $this->writer->transitions( $order );

		return $detail;
	}

	/**
	 * Load an order this portal manages.
	 *
	 * @param int $order_id Order id.
	 *
	 * @return \WC_Order|\WP_Error
	 */
	private function resolve_order( int $order_id ) {
		$order = $order_id > 0 ? wc_get_order( $order_id ) : null;

		/*
		 * A refund is also a WC_Order subclass with its own id, and an id is
		 * not a secret: without the type check, a request could reach one
		 * through a screen that only ever shows shop orders. An order in a
		 * status the lists never show is answered the same way, as not
		 * there, and a crafted request must not be able to move one to
		 * processing. That is the trash and checkout drafts, but also the
		 * auto-draft wp-admin leaves behind when somebody starts a new order
		 * and walks away, and an order left in a status whose plugin has
		 * gone, so the lists' own statuses decide rather than a list of the
		 * ones known to be missing.
		 */
		if (
			! $order instanceof \WC_Order
			|| 'shop_order' !== $order->get_type()
			|| ! in_array( 'wc-' . $order->get_status(), OrderQuery::listed_statuses(), true )
		) {
			return $this->error(
				'kzsm_order_not_found',
				__( 'We could not find that order.', 'kanzoo-store-manager' ),
				404
			);
		}

		return $order;
	}
}
