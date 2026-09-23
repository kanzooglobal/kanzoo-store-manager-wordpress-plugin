<?php
/**
 * Products endpoints.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Products;

use Kanzoo\StoreManager\Fields\FieldValues;
use Kanzoo\StoreManager\Permissions;
use Kanzoo\StoreManager\Support\Logger;
use Kanzoo\StoreManager\Rest\AbstractController;

defined( 'ABSPATH' ) || exit;

/**
 * Serves the catalogue screens.
 *
 * One deliberate departure from the usual WordPress REST style: the write
 * endpoints declare almost no `args`. Declaring a field there makes WordPress
 * materialise it on the request, defaults and all, which destroys the one
 * property these endpoints depend on — the ability to tell "the client did not
 * send this field" from "the client sent this field empty". Writes therefore
 * read the raw submitted body and validate it in ProductWriter, where absence
 * and emptiness stay distinguishable.
 */
final class ProductsController extends AbstractController {

	/**
	 * Query service.
	 *
	 * @var ProductQuery
	 */
	private ProductQuery $query;

	/**
	 * Write service.
	 *
	 * @var ProductWriter
	 */
	private ProductWriter $writer;

	/**
	 * Reference data service.
	 *
	 * @var ProductOptions
	 */
	private ProductOptions $options;

	/**
	 * Presenter.
	 *
	 * @var ProductPresenter
	 */
	private ProductPresenter $presenter;

	/**
	 * Custom field values.
	 *
	 * @var FieldValues
	 */
	private FieldValues $fields;

	/**
	 * Attribute presenter.
	 *
	 * @var AttributePresenter
	 */
	private AttributePresenter $attributes;

	/**
	 * Constructor.
	 *
	 * @param ProductQuery       $query      Query service.
	 * @param ProductWriter      $writer     Write service.
	 * @param ProductOptions     $options    Reference data service.
	 * @param ProductPresenter   $presenter  Presenter.
	 * @param FieldValues        $fields     Custom field values.
	 * @param AttributePresenter $attributes Attribute presenter.
	 */
	public function __construct(
		ProductQuery $query,
		ProductWriter $writer,
		ProductOptions $options,
		ProductPresenter $presenter,
		FieldValues $fields,
		AttributePresenter $attributes
	) {
		$this->query      = $query;
		$this->writer     = $writer;
		$this->options    = $options;
		$this->presenter  = $presenter;
		$this->fields     = $fields;
		$this->attributes = $attributes;
	}

	/**
	 * A product record with its approved custom fields attached.
	 *
	 * @param \WC_Product $product Product.
	 *
	 * @return array<string, mixed>
	 */
	private function detail_with_fields( \WC_Product $product ): array {
		$detail = $this->presenter->detail( $product );
		$fields = $this->fields->payload( $product->get_id() );

		/*
		 * Attributes travel with the product rather than behind a second
		 * request. They are part of what the editor shows on open, and a round
		 * trip per product opened is a round trip the person waits for.
		 */
		$detail['attributes'] = $this->attributes->for_product( $product );

		$detail['customFields']        = $fields['fields'];
		$detail['customFieldSections'] = $fields['sections'];
		$detail['customFieldValues']   = $fields['values'];
		$detail['customFieldMedia']    = $this->fields->media_for( $fields['values'], $fields['fields'] );

		return $detail;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace(),
			'/products',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_products' ),
					'permission_callback' => $this->permission_for( 'products.read' ),
					'args'                => $this->list_args(),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_product' ),
					'permission_callback' => $this->permission_for( 'products.create' ),
				),
			)
		);

		/*
		 * Registered before the numeric route purely for readability: the id
		 * pattern only matches digits, so `options` can never collide with it.
		 */
		register_rest_route(
			$this->namespace(),
			'/products/options',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_options' ),
					'permission_callback' => $this->permission_for( 'products.read' ),
				),
			)
		);

		register_rest_route(
			$this->namespace(),
			'/products/export',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'export' ),
					'permission_callback' => $this->permission_for( 'products.read' ),
					'args'                => $this->list_args(),
				),
			)
		);

		register_rest_route(
			$this->namespace(),
			'/products/import',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'import' ),

					/*
					 * The plural check only. Each row is matched to a product
					 * and checked on that product before anything is written,
					 * because a file naming a hundred products is a hundred
					 * separate permissions.
					 */
					'permission_callback' => $this->permission_for( 'products.edit' ),
				),
			)
		);

		register_rest_route(
			$this->namespace(),
			'/products/batch',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'batch' ),

					/*
					 * The plural check only. Which capability each product needs
					 * depends on what is being done to it — editing and trashing
					 * are not the same permission — and that is settled per
					 * product inside, on the product itself.
					 */
					'permission_callback' => $this->permission_for( 'products.edit' ),
				),
			)
		);

		register_rest_route(
			$this->namespace(),
			'/products/(?P<id>[\d]+)',
			array(
				'args' => array(
					'id' => array(
						'description'       => __( 'The product to act on.', 'kanzoo-store-manager' ),
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_product' ),
					'permission_callback' => $this->permission_for_object( 'products.edit' ),
				),
				array(
					'methods'             => 'PATCH, PUT, POST',
					'callback'            => array( $this, 'update_product' ),
					'permission_callback' => $this->permission_for_object( 'products.edit' ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'trash_product' ),
					'permission_callback' => $this->permission_for_object( 'products.delete' ),
				),
			)
		);

		register_rest_route(
			$this->namespace(),
			'/products/(?P<id>[\d]+)/duplicate',
			array(
				'args' => array(
					'id' => array(
						'description'       => __( 'The product to copy.', 'kanzoo-store-manager' ),
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'duplicate_product' ),
					'permission_callback' => array( $this, 'can_duplicate_requested_product' ),
				),
			)
		);
	}

	/**
	 * Argument schema for the list endpoint.
	 *
	 * Reads are fully declared: unlike writes, there is no absent-versus-empty
	 * distinction to preserve, so WordPress can validate and sanitise them.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function list_args(): array {
		return array(
			'page'     => array(
				'type'              => 'integer',
				'default'           => 1,
				'minimum'           => 1,
				'sanitize_callback' => 'absint',
			),
			'per_page' => array(
				'type'              => 'integer',
				'default'           => 20,
				'minimum'           => 1,
				'maximum'           => self::MAX_PER_PAGE,
				'sanitize_callback' => 'absint',
			),
			'search'   => array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'status'   => array(
				'type'    => 'string',
				'default' => '',
				'enum'    => array_merge( array( '' ), ProductOptions::STATUSES ),
			),
			'type'     => array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_key',
			),
			'category' => array(
				'type'              => 'integer',
				'default'           => 0,
				'sanitize_callback' => 'absint',
			),
			'stock'    => array(
				'type'    => 'string',
				'default' => '',
				'enum'    => array_merge( array( '' ), ProductOptions::STOCK_FILTERS ),
			),
			'orderby'  => array(
				'type'    => 'string',
				'default' => 'modified',
				'enum'    => ProductQuery::ORDER_BY,
			),
			'order'    => array(
				'type'    => 'string',
				'default' => 'desc',
				'enum'    => array( 'asc', 'desc' ),
			),
		);
	}

	/**
	 * Authorize copying the product named in the route.
	 *
	 * Copying both reads the original and creates a new product, so it needs
	 * permission for each.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return true|\WP_Error
	 */
	public function can_duplicate_requested_product( \WP_REST_Request $request ) {
		$can_read = $this->authorize( 'products.edit', (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $can_read ) ) {
			return $can_read;
		}

		return $this->authorize( 'products.create' );
	}

	/**
	 * List products.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function list_products( \WP_REST_Request $request ) {
		try {
			$result = $this->query->search(
				array(
					'page'     => (int) $request->get_param( 'page' ),
					'per_page' => $this->per_page( $request->get_param( 'per_page' ) ),
					'search'   => (string) $request->get_param( 'search' ),
					'status'   => (string) $request->get_param( 'status' ),
					'type'     => (string) $request->get_param( 'type' ),
					'category' => (int) $request->get_param( 'category' ),
					'stock'    => (string) $request->get_param( 'stock' ),
					'orderby'  => (string) $request->get_param( 'orderby' ),
					'order'    => (string) $request->get_param( 'order' ),
				)
			);
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Failed to list products' );
		}

		return $this->respond(
			$result['items'],
			array( 'pagination' => $this->pagination( $result['page'], $result['per_page'], $result['total'] ) )
		);
	}

	/**
	 * Reference data for the product screens.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_options() {
		try {
			return $this->respond( $this->options->all() );
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Failed to build product options' );
		}
	}

	/**
	 * Read one product.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_product( \WP_REST_Request $request ) {
		$product = $this->resolve_product( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $product ) ) {
			return $product;
		}

		return $this->respond( $this->detail_with_fields( $product ) );
	}

	/**
	 * Create a product.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_product( \WP_REST_Request $request ) {
		$submitted = $this->submitted_fields( $request );
		$custom    = $this->submitted_custom_fields( $submitted );

		unset( $submitted['customFields'] );

		try {
			$result = $this->writer->create( $submitted );
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Failed to create a product' );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$field_errors = $this->save_custom_fields( $result->get_id(), $custom );

		if ( array() !== $field_errors ) {
			/*
			 * The product exists by this point, so the response carries it
			 * rather than pretending the create failed. The field errors sit
			 * alongside it so the editor can show them against the fields they
			 * belong to, on the product that was just made.
			 */
			return $this->respond(
				array_merge( $this->detail_with_fields( $result ), array( 'fieldErrors' => $field_errors ) ),
				array(),
				201
			);
		}

		return $this->respond( $this->detail_with_fields( $result ), array(), 201 );
	}

	/**
	 * Update a product.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_product( \WP_REST_Request $request ) {
		$product = $this->resolve_product( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $product ) ) {
			return $product;
		}

		$submitted = $this->submitted_fields( $request );
		$version   = isset( $submitted['version'] ) ? (string) $submitted['version'] : '';
		$custom    = $this->submitted_custom_fields( $submitted );

		unset( $submitted['version'], $submitted['customFields'] );

		/*
		 * Custom fields are validated before the product is touched, so a bad
		 * value in one of them does not leave a half-applied save: the name is
		 * written and then the request fails on a field the person cannot see
		 * from the screen that reported the error.
		 */
		$field_errors = $this->validate_custom_fields( $product->get_id(), $custom );

		if ( array() !== $field_errors ) {
			return $this->error(
				'kzsm_invalid_product',
				__( 'Please check the highlighted fields and try again.', 'kanzoo-store-manager' ),
				422,
				array( 'fields' => $field_errors )
			);
		}

		try {
			$result = $this->writer->update( $product, $submitted, $version );
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Failed to update a product', array( 'product_id' => $product->get_id() ) );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$field_errors = $this->save_custom_fields( $result->get_id(), $custom );

		if ( array() !== $field_errors ) {
			return $this->respond(
				array_merge( $this->detail_with_fields( $result ), array( 'fieldErrors' => $field_errors ) )
			);
		}

		return $this->respond( $this->detail_with_fields( $result ) );
	}

	/**
	 * The custom fields in a submitted body, if any.
	 *
	 * @param array<string, mixed> $submitted Submitted body.
	 *
	 * @return array<string, mixed>
	 */
	private function submitted_custom_fields( array $submitted ): array {
		return isset( $submitted['customFields'] ) && is_array( $submitted['customFields'] )
			? $submitted['customFields']
			: array();
	}

	/**
	 * Check submitted custom fields without writing anything.
	 *
	 * @param int                  $product_id Product id.
	 * @param array<string, mixed> $custom     Submitted custom fields.
	 *
	 * @return array<string, string>
	 */
	private function validate_custom_fields( int $product_id, array $custom ): array {
		if ( array() === $custom ) {
			return array();
		}

		try {
			return $this->fields->validate( $product_id, $custom );
		} catch ( \Throwable $exception ) {
			Logger::error( 'Validating custom fields failed: ' . $exception->getMessage(), array( 'product_id' => $product_id ) );

			return array();
		}
	}

	/**
	 * Persist submitted custom fields.
	 *
	 * @param int                  $product_id Product id.
	 * @param array<string, mixed> $custom     Submitted custom fields.
	 *
	 * @return array<string, string>
	 */
	private function save_custom_fields( int $product_id, array $custom ): array {
		if ( array() === $custom ) {
			return array();
		}

		try {
			return $this->fields->save( $product_id, $custom );
		} catch ( \Throwable $exception ) {
			Logger::error( 'Saving custom fields failed: ' . $exception->getMessage(), array( 'product_id' => $product_id ) );

			return array( '__all__' => __( 'Some of the extra details could not be saved.', 'kanzoo-store-manager' ) );
		}
	}

	/**
	 * Move a product to trash.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function trash_product( \WP_REST_Request $request ) {
		$product = $this->resolve_product( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $product ) ) {
			return $product;
		}

		try {
			$result = $this->writer->trash( $product );
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Failed to trash a product', array( 'product_id' => $product->get_id() ) );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $this->respond(
			array(
				'id'      => (int) $request->get_param( 'id' ),
				'trashed' => true,
			)
		);
	}

	/**
	 * The catalogue, or the part of it a filter names, as rows.
	 *
	 * The filters are the list screen's own, so what is exported is what is on
	 * screen. Exporting the whole catalogue when somebody had filtered it down
	 * to twelve drafts would be a surprise in a file they are about to send
	 * somebody.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function export( \WP_REST_Request $request ) {
		try {
			$result = $this->export_service()->rows(
				array(
					'search'   => (string) $request->get_param( 'search' ),
					'status'   => (string) $request->get_param( 'status' ),
					'type'     => (string) $request->get_param( 'type' ),
					'category' => (int) $request->get_param( 'category' ),
					'stock'    => (string) $request->get_param( 'stock' ),
					'orderby'  => (string) $request->get_param( 'orderby' ),
					'order'    => (string) $request->get_param( 'order' ),
				)
			);
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Exporting products failed' );
		}

		return $this->respond(
			$result['rows'],
			array(
				'columns'   => ProductExport::COLUMNS,
				'truncated' => $result['truncated'],
				'maxRows'   => ProductExport::MAX_ROWS,
			)
		);
	}

	/**
	 * What a spreadsheet would change, and — when asked twice — changing it.
	 *
	 * Two passes on purpose. The first says row by row what would happen and
	 * writes nothing; the second does it. A bulk write from a file somebody
	 * received by email is exactly the operation that should not happen on one
	 * press.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function import( \WP_REST_Request $request ) {
		$body  = $request->get_json_params();
		$body  = is_array( $body ) ? $body : array();
		$rows  = isset( $body['rows'] ) && is_array( $body['rows'] ) ? $body['rows'] : array();
		$apply = ! empty( $body['apply'] );

		if ( array() === $rows ) {
			return $this->error(
				'kzsm_nothing_to_import',
				__( 'That file had no rows in it.', 'kanzoo-store-manager' ),
				400
			);
		}

		if ( count( $rows ) > ProductExport::MAX_ROWS ) {
			return $this->error(
				'kzsm_too_many_rows',
				sprintf(
					/* translators: %s: the largest number of rows one file may hold. */
					__( 'A file can hold up to %s rows. Please split this one up.', 'kanzoo-store-manager' ),
					number_format_i18n( ProductExport::MAX_ROWS )
				),
				400
			);
		}

		$service = $this->export_service();

		try {
			$result = $apply ? $service->apply( $rows ) : $service->preview( $rows );
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Importing products failed', array( 'apply' => $apply ) );
		}

		return $this->respond(
			array(
				'applied'    => $apply,
				'rows'       => $result['rows'],
				'willChange' => $result['willChange'],
				'problems'   => $result['problems'],
				'columns'    => ProductExport::IMPORTABLE,
			)
		);
	}

	/**
	 * The export service, built from what this controller already holds.
	 */
	private function export_service(): ProductExport {
		return new ProductExport( $this->query, $this->writer, $this->presenter );
	}

	/**
	 * Do one thing to several products.
	 *
	 * The list is where somebody notices that nine products are still drafts, or
	 * that a discontinued range is still on sale. Opening each one to change a
	 * dropdown is the kind of work people stop doing halfway through, and a
	 * half-finished tidy-up is worse than none.
	 *
	 * Every product is still resolved and checked on its own, with the
	 * capability the action actually needs rather than a general one, and
	 * against the version the list was drawn from. One product failing does not
	 * stop the rest, and what happened is reported product by product, so the
	 * screen can say which changed and which did not and why.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function batch( \WP_REST_Request $request ) {
		$body   = $request->get_json_params();
		$body   = is_array( $body ) ? $body : array();
		$action = isset( $body['action'] ) ? sanitize_key( (string) $body['action'] ) : '';
		$items  = isset( $body['items'] ) && is_array( $body['items'] ) ? $body['items'] : array();

		if ( ! in_array( $action, array( 'status', 'trash' ), true ) ) {
			return $this->error(
				'kzsm_unknown_bulk_action',
				__( 'That is not something the portal can do to several products at once.', 'kanzoo-store-manager' ),
				400
			);
		}

		if ( array() === $items ) {
			return $this->error(
				'kzsm_nothing_selected',
				__( 'No products were selected.', 'kanzoo-store-manager' ),
				400
			);
		}

		if ( count( $items ) > self::MAX_PER_PAGE ) {
			return $this->error(
				'kzsm_too_many_items',
				sprintf(
					/* translators: %s: the largest number of products that can be changed at once. */
					__( 'Only %s products can be changed at once. Please do this in smaller batches.', 'kanzoo-store-manager' ),
					number_format_i18n( self::MAX_PER_PAGE )
				),
				400
			);
		}

		$status = 'status' === $action ? sanitize_key( (string) ( $body['status'] ?? '' ) ) : '';

		if ( 'status' === $action && ! in_array( $status, array( 'publish', 'draft', 'pending', 'private' ), true ) ) {
			return $this->error(
				'kzsm_unknown_status',
				__( 'That is not a status a product can be moved to.', 'kanzoo-store-manager' ),
				400
			);
		}

		$capability = 'trash' === $action ? 'products.delete' : 'products.edit';

		$done   = array();
		$failed = array();

		foreach ( $items as $item ) {
			$item = is_array( $item ) ? $item : array( 'id' => $item );
			$id   = isset( $item['id'] ) ? absint( $item['id'] ) : 0;

			$product = $this->resolve_product( $id );

			if ( is_wp_error( $product ) ) {
				$failed[] = $this->batch_failure( $id, $product );

				continue;
			}

			if ( ! Permissions::can( $capability, $id ) ) {
				$failed[] = array(
					'id'      => $id,
					'code'    => 'kzsm_cannot_change',
					'message' => 'trash' === $action
						? __( 'You do not have permission to remove this product.', 'kanzoo-store-manager' )
						: __( 'You do not have permission to change this product.', 'kanzoo-store-manager' ),
				);

				continue;
			}

			$version = isset( $item['version'] ) ? (string) $item['version'] : '';

			try {
				$result = 'trash' === $action
					? $this->writer->trash( $product )
					: $this->writer->update( $product, array( 'status' => $status ), $version );
			} catch ( \Throwable $exception ) {
				$reported = $this->unexpected(
					$exception,
					'Failed a bulk product action',
					array(
						'product_id' => $id,
						'action'     => $action,
					)
				);
				$failed[] = $this->batch_failure( $id, $reported );

				continue;
			}

			if ( is_wp_error( $result ) ) {
				$failed[] = $this->batch_failure( $id, $result );

				continue;
			}

			$done[] = $id;
		}

		return $this->respond(
			array(
				'action' => $action,
				'done'   => $done,
				'failed' => $failed,
			)
		);
	}

	/**
	 * One product's failure, in the shape the screen reports.
	 *
	 * @param int       $id    Product id.
	 * @param \WP_Error $error What went wrong.
	 *
	 * @return array<string, mixed>
	 */
	private function batch_failure( int $id, \WP_Error $error ): array {
		return array(
			'id'      => $id,
			'code'    => $error->get_error_code(),
			'message' => $error->get_error_message(),
		);
	}

	/**
	 * Copy a product.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function duplicate_product( \WP_REST_Request $request ) {
		$product = $this->resolve_product( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $product ) ) {
			return $product;
		}

		try {
			$copy = $this->writer->duplicate( $product );
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Failed to duplicate a product', array( 'product_id' => $product->get_id() ) );
		}

		if ( is_wp_error( $copy ) ) {
			return $copy;
		}

		return $this->respond( $this->presenter->detail( $copy ), array(), 201 );
	}

	/**
	 * Load a product, or produce the error the client should see.
	 *
	 * A missing product, a post of some other type and a variation all produce
	 * the same answer on purpose: the portal should not confirm that an id
	 * exists but is something else.
	 *
	 * The variation case is the one that matters. A variation is a
	 * `product_variation` post, `WC_Product_Variation` extends `WC_Product`,
	 * and WooCommerce registers that post type with `capability_type` set to
	 * `product`. So a variation id passes both the instance check and the
	 * capability check, and without this guard a DELETE against one would trash
	 * a single option out of its parent product — leaving the merchant a
	 * variable product quietly missing a size, with nothing to explain it.
	 *
	 * @param int $id Product id.
	 *
	 * @return \WC_Product|\WP_Error
	 */
	private function resolve_product( int $id ) {
		$product = $id > 0 ? wc_get_product( $id ) : false;

		$is_product = $product instanceof \WC_Product
			&& ! $product->is_type( 'variation' )
			&& 'product' === get_post_type( $product->get_id() );

		if ( ! $is_product ) {
			return $this->error(
				'kzsm_product_not_found',
				__( 'We could not find that product.', 'kanzoo-store-manager' ),
				404
			);
		}

		return $product;
	}

	/**
	 * The fields the client actually submitted.
	 *
	 * Read from the raw body rather than through get_param() so a field the
	 * client left out stays absent instead of arriving as a default.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return array<string, mixed>
	 */
	private function submitted_fields( \WP_REST_Request $request ): array {
		$body = $request->get_json_params();

		if ( ! is_array( $body ) ) {
			$body = (array) $request->get_body_params();
		}

		return $body;
	}
}
