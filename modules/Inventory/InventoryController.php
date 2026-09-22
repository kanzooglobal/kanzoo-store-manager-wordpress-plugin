<?php
/**
 * Inventory endpoints.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Inventory;

use Kanzoo\StoreManager\Modules\Products\ProductPresenter;
use Kanzoo\StoreManager\Permissions;
use Kanzoo\StoreManager\Rest\AbstractController;

defined( 'ABSPATH' ) || exit;

/**
 * Serves the stock screen.
 *
 * The write route takes a product or a variation at the same address, because
 * from the person's point of view both are just a line with a number on it. The
 * difference matters only for authorisation, and that is settled here: a
 * variation's permission is its parent's, never its own.
 */
final class InventoryController extends AbstractController {

	/**
	 * Query service.
	 *
	 * @var InventoryQuery
	 */
	private InventoryQuery $query;

	/**
	 * Write service.
	 *
	 * @var InventoryWriter
	 */
	private InventoryWriter $writer;

	/**
	 * Presenter.
	 *
	 * @var InventoryPresenter
	 */
	private InventoryPresenter $presenter;

	/**
	 * Constructor.
	 *
	 * @param InventoryQuery     $query     Query service.
	 * @param InventoryWriter    $writer    Write service.
	 * @param InventoryPresenter $presenter Presenter.
	 */
	public function __construct( InventoryQuery $query, InventoryWriter $writer, InventoryPresenter $presenter ) {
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
			'/inventory',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_stock' ),
					'permission_callback' => $this->permission_for( 'inventory.read' ),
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
						'filter'   => array(
							'type'              => 'string',
							'default'           => 'all',
							'sanitize_callback' => 'sanitize_key',
						),
						'orderby'  => array(
							'type'              => 'string',
							'default'           => 'title',
							'sanitize_callback' => 'sanitize_key',
						),
						'order'    => array(
							'type'              => 'string',
							'default'           => 'asc',
							'sanitize_callback' => 'sanitize_key',
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace(),
			'/inventory/options',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_options' ),
					'permission_callback' => $this->permission_for( 'inventory.read' ),
				),
			)
		);

		register_rest_route(
			$this->namespace(),
			'/inventory/(?P<id>[\d]+)',
			array(
				'args' => array(
					'id' => array(
						'description'       => __( 'The item to change.', 'kanzoo-store-manager' ),
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_stock' ),

					/*
					 * Deliberately only the plural check here. The object-level
					 * check cannot be made at this point, because whether the
					 * id names a product or a variation decides which object to
					 * check, and that takes a load. update_stock() does it.
					 */
					'permission_callback' => $this->permission_for( 'inventory.edit' ),
				),
			)
		);
	}

	/**
	 * A page of stock rows.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function list_stock( \WP_REST_Request $request ) {
		try {
			$result = $this->query->run(
				array(
					'page'     => (int) $request->get_param( 'page' ),
					'per_page' => min( self::MAX_PER_PAGE, (int) $request->get_param( 'per_page' ) ),
					'search'   => (string) $request->get_param( 'search' ),
					'filter'   => (string) $request->get_param( 'filter' ),
					'orderby'  => (string) $request->get_param( 'orderby' ),
					'order'    => (string) $request->get_param( 'order' ),
				)
			);
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Listing inventory failed' );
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
	 * The vocabulary the screen needs.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_options(): \WP_REST_Response {
		$statuses = function_exists( 'wc_get_product_stock_status_options' )
			? (array) wc_get_product_stock_status_options()
			: array();

		$options = array();

		foreach ( $statuses as $value => $label ) {
			$options[] = array(
				'value' => (string) $value,
				'label' => (string) $label,
			);
		}

		return $this->respond(
			array(
				'stockStatuses' => $options,
				'filters'       => $this->filters(),
			)
		);
	}

	/**
	 * Change the stock on one item.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_stock( \WP_REST_Request $request ) {
		$product = $this->resolve_item( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $product ) ) {
			return $product;
		}

		$body    = $request->get_json_params();
		$body    = is_array( $body ) ? $body : array();
		$version = isset( $body['version'] ) ? (string) $body['version'] : '';

		try {
			$result = $this->writer->update( $product, $body, $version );
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Failed to update stock', array( 'product_id' => $product->get_id() ) );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		/*
		 * The row that comes back is always the parent's, whichever object was
		 * written, because a variation's change moves the parent's availability
		 * too and the screen has to show both.
		 */
		$parent = $result instanceof \WC_Product_Variation
			? wc_get_product( (int) $result->get_parent_id() )
			: $result;

		if ( ! $parent instanceof \WC_Product ) {
			return $this->error(
				'kzsm_product_not_found',
				__( 'We could not find that product.', 'kanzoo-store-manager' ),
				404
			);
		}

		return $this->respond( $this->presenter->row( $parent ) );
	}

	/**
	 * Load the product or variation an id names, checking permission on it.
	 *
	 * @param int $id Product or variation id.
	 *
	 * @return \WC_Product|\WP_Error
	 */
	private function resolve_item( int $id ) {
		$product = $id > 0 ? wc_get_product( $id ) : null;

		if ( ! $product instanceof \WC_Product ) {
			return $this->error(
				'kzsm_product_not_found',
				__( 'We could not find that item.', 'kanzoo-store-manager' ),
				404
			);
		}

		$post_type = get_post_type( $product->get_id() );

		if ( ! in_array( $post_type, array( 'product', 'product_variation' ), true ) ) {
			return $this->error(
				'kzsm_product_not_found',
				__( 'We could not find that item.', 'kanzoo-store-manager' ),
				404
			);
		}

		/*
		 * A variation's own capabilities map to the product ones, so asking
		 * about the variation would appear to work and would answer a question
		 * about the wrong object. Its parent is what somebody is given
		 * permission to edit.
		 */
		$subject = $product instanceof \WC_Product_Variation
			? (int) $product->get_parent_id()
			: $product->get_id();

		if ( $subject <= 0 || ! Permissions::can( 'products.edit', $subject ) ) {
			return $this->error(
				'kzsm_cannot_edit',
				__( 'You do not have permission to change this item.', 'kanzoo-store-manager' ),
				403
			);
		}

		return $product;
	}

	/**
	 * The stock filters, in plain words.
	 *
	 * @return array<int, array{value: string, label: string}>
	 */
	private function filters(): array {
		return array(
			array(
				'value' => 'all',
				'label' => __( 'Everything', 'kanzoo-store-manager' ),
			),
			array(
				'value' => 'lowstock',
				'label' => __( 'Running low', 'kanzoo-store-manager' ),
			),
			array(
				'value' => 'outofstock',
				'label' => ProductPresenter::stock_status_label( 'outofstock' ),
			),
			array(
				'value' => 'onbackorder',
				'label' => ProductPresenter::stock_status_label( 'onbackorder' ),
			),
			array(
				'value' => 'instock',
				'label' => ProductPresenter::stock_status_label( 'instock' ),
			),
			array(
				'value' => 'untracked',
				'label' => __( 'Not counted', 'kanzoo-store-manager' ),
			),
		);
	}
}
