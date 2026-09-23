<?php
/**
 * Customer endpoints.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Customers;

use Kanzoo\StoreManager\Rest\AbstractController;

defined( 'ABSPATH' ) || exit;

/**
 * Serves the customers screen.
 *
 * Read-only, and checked against the orders permission rather than a
 * capability of its own. Everything this screen shows is already on an order
 * that somebody with that permission can open; a separate permission would
 * suggest a separate level of access that does not exist, and a new capability
 * would have to be granted to every existing store manager by hand.
 *
 * There is deliberately no write route. Editing a customer means editing a
 * WordPress user account, which is administration rather than shopkeeping and
 * belongs in wp-admin where the rest of that lives.
 */
final class CustomersController extends AbstractController {

	/**
	 * Query service.
	 *
	 * @var CustomerQuery
	 */
	private CustomerQuery $query;

	/**
	 * Constructor.
	 *
	 * @param CustomerQuery $query Query service.
	 */
	public function __construct( CustomerQuery $query ) {
		$this->query = $query;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace(),
			'/customers',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_customers' ),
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
						'orderby'  => array(
							'type'              => 'string',
							'default'           => 'spent',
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
			'/customers/(?P<id>[\d]+)',
			array(
				'args' => array(
					'id' => array(
						'description'       => __( 'The customer to look at.', 'kanzoo-store-manager' ),
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_customer' ),
					'permission_callback' => $this->permission_for( 'orders.read' ),
				),
			)
		);
	}

	/**
	 * A page of customers.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function list_customers( \WP_REST_Request $request ) {
		if ( ! $this->query->is_available() ) {
			return $this->unavailable();
		}

		$result = $this->query->run(
			array(
				'page'     => (int) $request->get_param( 'page' ),
				'per_page' => $this->per_page( $request->get_param( 'per_page' ) ),
				'search'   => (string) $request->get_param( 'search' ),
				'orderby'  => (string) $request->get_param( 'orderby' ),
				'order'    => (string) $request->get_param( 'order' ),
			)
		);

		if ( null === $result ) {
			return $this->unavailable();
		}

		return $this->respond(
			$result['items'],
			array(
				'pagination' => array(
					'page'    => $result['page'],
					'perPage' => $result['per_page'],
					'total'   => $result['total'],
				),
			)
		);
	}

	/**
	 * One customer, with their recent orders.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_customer( \WP_REST_Request $request ) {
		if ( ! $this->query->is_available() ) {
			return $this->unavailable();
		}

		$customer = $this->query->find( (int) $request->get_param( 'id' ) );

		if ( null === $customer ) {
			return $this->error(
				'kzsm_customer_not_found',
				__( 'We could not find that customer.', 'kanzoo-store-manager' ),
				404
			);
		}

		return $this->respond( $customer );
	}

	/**
	 * The answer when WooCommerce cannot supply these figures.
	 *
	 * The same shape the reporting screen uses, and for the same reason: a
	 * store whose analytics tables are not there or not filled should be told
	 * so plainly rather than shown an empty list that reads as "no customers".
	 */
	private function unavailable(): \WP_Error {
		return $this->error(
			'kzsm_customers_unavailable',
			__( 'Customer figures are not available on this store yet. WooCommerce builds them in the background, and they appear here once it has.', 'kanzoo-store-manager' ),
			503
		);
	}
}
