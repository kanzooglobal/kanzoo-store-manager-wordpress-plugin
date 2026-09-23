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
			'/inventory/batch',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'update_many' ),

					/*
					 * The plural check only, exactly as the single-item route
					 * does. Every item in the batch is then resolved and
					 * checked on its own object before anything is written: a
					 * batch is a convenience for the person, never a way around
					 * a permission.
					 */
					'permission_callback' => $this->permission_for( 'inventory.edit' ),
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
	 * Change the stock on several items at once.
	 *
	 * A stock-take is the reason this exists. Counting a shelf and then pressing
	 * Save on every line separately is the same work done twice, and the second
	 * half of it is the half people abandon.
	 *
	 * Each item is still resolved, permission-checked and version-checked on its
	 * own, and one item failing does not stop the others: the shelf that was
	 * counted correctly should be saved even if one line was edited by somebody
	 * else in the meantime. What came back is reported item by item, so the
	 * screen can say which lines saved and which did not, and why.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_many( \WP_REST_Request $request ) {
		$body  = $request->get_json_params();
		$items = is_array( $body ) && isset( $body['items'] ) && is_array( $body['items'] ) ? $body['items'] : array();

		if ( array() === $items ) {
			return $this->error(
				'kzsm_nothing_to_save',
				__( 'There were no changes to save.', 'kanzoo-store-manager' ),
				400
			);
		}

		if ( count( $items ) > self::MAX_PER_PAGE ) {
			return $this->error(
				'kzsm_too_many_items',
				sprintf(
					/* translators: %s: the largest number of items that can be saved at once. */
					__( 'Only %s items can be saved at once. Please save these in smaller batches.', 'kanzoo-store-manager' ),
					number_format_i18n( self::MAX_PER_PAGE )
				),
				400
			);
		}

		$saved      = array();
		$failed     = array();
		$parents    = array();
		$products   = array();
		$variations = array();

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$id      = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
			$product = $this->resolve_item( $id );

			if ( is_wp_error( $product ) ) {
				$failed[] = array(
					'id'      => $id,
					'code'    => $product->get_error_code(),
					'message' => $product->get_error_message(),
				);

				continue;
			}

			if ( $product instanceof \WC_Product_Variation ) {
				$variations[] = array( $id, $product, $item );
			} else {
				$products[] = array( $id, $product, $item );
			}
		}

		/*
		 * Products before variations. Saving a variation re-syncs its product,
		 * and that save moves the product's version on; a product counting its
		 * own stock, taken after one of its variations in the same batch, would
		 * be refused as changed by somebody else when the change was this
		 * batch's own. Each group keeps the order it was sent in.
		 */
		foreach ( array_merge( $products, $variations ) as list( $id, $product, $item ) ) {
			$version = isset( $item['version'] ) ? (string) $item['version'] : '';

			try {
				$result = $this->writer->update( $product, $item, $version );
			} catch ( \Throwable $exception ) {
				// Logs it and produces the message the browser is allowed to see.
				$reported = $this->unexpected( $exception, 'Failed to update stock in a batch', array( 'product_id' => $id ) );

				$failed[] = array(
					'id'      => $id,
					'code'    => $reported->get_error_code(),
					'message' => $reported->get_error_message(),
				);

				continue;
			}

			if ( is_wp_error( $result ) ) {
				$failed[] = array(
					'id'      => $id,
					'code'    => $result->get_error_code(),
					'message' => $this->line_message( $result ),
				);

				continue;
			}

			$saved[] = $id;

			/*
			 * A variation's change moves its parent's availability, so the
			 * parent is what the screen needs back — once, however many of its
			 * variations were in the batch.
			 */
			$parent = $result instanceof \WC_Product_Variation
				? (int) $result->get_parent_id()
				: (int) $result->get_id();

			if ( $parent > 0 ) {
				$parents[ $parent ] = true;
			}
		}

		$rows = array();

		foreach ( array_keys( $parents ) as $parent_id ) {
			$product = wc_get_product( $parent_id );

			if ( $product instanceof \WC_Product ) {
				$rows[] = $this->presenter->row( $product );
			}
		}

		return $this->respond(
			array(
				'saved'  => $saved,
				'failed' => $failed,
				'rows'   => $rows,
			)
		);
	}

	/**
	 * What to tell the person about one line that was not saved.
	 *
	 * A refused field carries its reason on the field, under a summary that
	 * asks the person to check the highlighted fields. A line on this screen
	 * has no fields to highlight, so the reason itself is what it shows.
	 *
	 * @param \WP_Error $error Why the line was not saved.
	 */
	private function line_message( \WP_Error $error ): string {
		$data    = $error->get_error_data();
		$reasons = is_array( $data ) && isset( $data['fields'] ) && is_array( $data['fields'] ) ? array_values( $data['fields'] ) : array();

		return array() !== $reasons ? (string) $reasons[0] : $error->get_error_message();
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

		// A trashed product, and its variations, are not on this screen or
		// any other, and are not changed from here either. Asked after the
		// permission check, so the answer tells nobody else what is in the trash.
		$owner = $subject === $product->get_id() ? $product : wc_get_product( $subject );

		if ( 'trash' === $product->get_status() || ( $owner instanceof \WC_Product && 'trash' === $owner->get_status() ) ) {
			return $this->error(
				'kzsm_product_not_found',
				__( 'This item is in the trash, so it cannot be changed here.', 'kanzoo-store-manager' ),
				404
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
