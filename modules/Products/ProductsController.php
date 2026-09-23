<?php
/**
 * Products endpoints.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Products;

use Kanzoo\StoreManager\Fields\FieldDefinition;
use Kanzoo\StoreManager\Fields\FieldResponse;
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

		/*
		 * Attributes travel with the product rather than behind a second
		 * request. They are part of what the editor shows on open, and a round
		 * trip per product opened is a round trip the person waits for.
		 */
		$detail['attributes'] = $this->attributes->for_product( $product );

		return array_merge( $detail, FieldResponse::for_object( $this->fields, $product->get_id() ) );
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
			$options = $this->options->all();

			/*
			 * A new product starts with the approved custom fields in front of
			 * it, not after its first save. It used to start with none, so a
			 * field the store needed on every product could only be filled in
			 * by saving first and coming back — and a required one could not
			 * be required at all.
			 */
			if ( isset( $options['blank'] ) && is_array( $options['blank'] ) ) {
				$fields = $this->fields->payload( 0 );

				$options['blank']['customFields']        = $fields['fields'];
				$options['blank']['customFieldSections'] = $fields['sections'];
				$options['blank']['customFieldValues']   = $fields['values'];
				$options['blank']['customFieldMedia']    = $this->fields->media_for( $fields['values'], $fields['fields'] );
			}

			return $this->respond( $options );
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
	 * Everything is checked before anything is written: the product's own
	 * fields and its custom fields together, so the person sees every problem
	 * at once and a refusal leaves nothing behind. Then:
	 *
	 * 1. The product is created. If it has custom fields to save and was asked
	 *    to be published, it is created as a draft first, so there is never a
	 *    moment when a half-finished product is on sale.
	 * 2. Its custom fields are saved, all or nothing. If they fail, the product
	 *    that was created a moment ago is removed again and the form keeps
	 *    everything that was typed, so trying again starts clean.
	 * 3. It is given the status that was asked for.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_product( \WP_REST_Request $request ) {
		$submitted = $this->submitted_fields( $request );
		$custom    = $this->submitted_custom_fields( $submitted );

		unset( $submitted['customFields'] );

		$problem = $this->check_before_writing( $submitted, $custom, null, '' );

		if ( null !== $problem ) {
			return $problem;
		}

		$status = isset( $submitted['status'] ) && is_string( $submitted['status'] ) ? $submitted['status'] : 'draft';
		$hold   = array() !== $custom && 'draft' !== $status;

		try {
			$result = $this->writer->create( $submitted, $hold );
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Failed to create a product' );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$field_errors = $this->save_custom_fields( $result->get_id(), $custom );

		if ( array() !== $field_errors ) {
			return $this->abandon_new_product( $result, $field_errors );
		}

		if ( $hold ) {
			try {
				$released = $this->writer->release( $result, $status );
			} catch ( \Throwable $exception ) {
				Logger::error(
					'Publishing a product held as a draft failed',
					array(
						'product_id' => $result->get_id(),
						'exception'  => get_class( $exception ),
					)
				);

				$released = new \WP_Error( 'kzsm_product_not_released' );
			}

			if ( is_wp_error( $released ) ) {
				return $this->error(
					'kzsm_product_kept_as_draft',
					__( 'The product and all its details were saved, but it could not be published, so it has been kept as a draft. Open it and publish it from there.', 'kanzoo-store-manager' ),
					500,
					array(
						'productId' => $result->get_id(),
						'product'   => $this->detail_with_fields( $result ),
					)
				);
			}

			$result = $released;
		}

		return $this->respond( $this->detail_with_fields( $result ), array(), 201 );
	}

	/**
	 * Update a product.
	 *
	 * Checked in full first, like a create. Then the custom fields are written,
	 * all or nothing, and then the product; if the product then fails to save,
	 * the custom fields are put back. Either the whole save happens or none of
	 * it does, and the response says which.
	 *
	 * Custom fields go first because they are the part that can be undone: a
	 * product save fires every plugin's hooks and cannot be taken back, a
	 * field value can. Plugins that react to the product save also see the
	 * product as it now is, custom fields included.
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

		/*
		 * The custom fields stay in what the writer is given. It writes none of
		 * them, but it needs to know they are part of the save: the version
		 * token does not cover them, so a save carrying them is held to the
		 * product's modified time.
		 */
		unset( $submitted['version'] );

		$problem = $this->check_before_writing( $submitted, $custom, $product, $version );

		if ( null !== $problem ) {
			return $problem;
		}

		$undo         = array();
		$field_errors = $this->save_custom_fields( $product->get_id(), $custom, $undo );

		if ( array() !== $field_errors ) {
			return $this->error(
				'kzsm_product_not_saved',
				__( 'Nothing was saved, because some of the extra details could not be stored. Please try again.', 'kanzoo-store-manager' ),
				500,
				array( 'customFields' => $field_errors )
			);
		}

		try {
			$result = $this->writer->update( $product, $submitted, $version );
		} catch ( \Throwable $exception ) {
			$this->fields->undo( $product->get_id(), $undo );

			return $this->unexpected( $exception, 'Failed to update a product', array( 'product_id' => $product->get_id() ) );
		}

		if ( is_wp_error( $result ) ) {
			$this->fields->undo( $product->get_id(), $undo );

			return $result;
		}

		return $this->respond( $this->detail_with_fields( $result ) );
	}

	/**
	 * Check a whole save — product fields and custom fields — writing nothing.
	 *
	 * A conflict or a product of a kind that cannot be loaded is reported on
	 * its own, because nothing else about the save matters until it is dealt
	 * with. Otherwise every field problem is gathered into one answer, the
	 * product's under `fields` and the custom fields' under `customFields`,
	 * kept apart so an ACF field that happens to be called `description`
	 * cannot be mistaken for the product's description.
	 *
	 * @param array<string, mixed> $submitted Submitted product fields.
	 * @param array<string, mixed> $custom    Submitted custom fields.
	 * @param \WC_Product|null     $product   The product being updated, or null.
	 * @param string               $version   Version token the client loaded.
	 *
	 * @return \WP_Error|null The error to respond with, or null when all is well.
	 */
	private function check_before_writing( array $submitted, array $custom, ?\WC_Product $product, string $version ): ?\WP_Error {
		$is_new        = null === $product;
		$custom_errors = $this->validate_custom_fields( $is_new ? 0 : $product->get_id(), $custom, $is_new );

		if ( is_wp_error( $custom_errors ) ) {
			return $custom_errors;
		}

		try {
			$checked = $this->writer->check( $submitted, $product, $version );
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Checking a product failed', array( 'product_id' => $is_new ? 0 : $product->get_id() ) );
		}

		if ( is_wp_error( $checked ) && 'kzsm_invalid_product' !== $checked->get_error_code() ) {
			return $checked;
		}

		$data   = is_wp_error( $checked ) ? $checked->get_error_data() : array();
		$fields = is_array( $data ) && isset( $data['fields'] ) && is_array( $data['fields'] ) ? $data['fields'] : array();

		if ( array() === $fields && array() === $custom_errors ) {
			return null;
		}

		return $this->error(
			'kzsm_invalid_product',
			__( 'Please check the highlighted fields and try again.', 'kanzoo-store-manager' ),
			422,
			array(
				'fields'       => $fields,
				'customFields' => $custom_errors,
			)
		);
	}

	/**
	 * Undo a create whose custom fields could not be saved.
	 *
	 * The product was created moments earlier, as a draft, by this request, and
	 * holds nothing that did not come from it. Removing it, with any tags the
	 * create made for it, leaves the store as it was and the form as the
	 * person filled it, so trying again is a clean second attempt rather than
	 * a hunt for the half-made first one. If even that fails, the draft is
	 * kept and the response says where it is.
	 *
	 * @param \WC_Product           $product      The product just created.
	 * @param array<string, string> $field_errors Custom field errors.
	 *
	 * @return \WP_Error
	 */
	private function abandon_new_product( \WC_Product $product, array $field_errors ): \WP_Error {
		$id      = $product->get_id();
		$removed = false;

		try {
			$removed = $this->writer->discard_created( $product );
		} catch ( \Throwable $exception ) {
			$removed = false;
		}

		if ( $removed ) {
			return $this->error(
				'kzsm_product_not_created',
				__( 'Nothing was saved, because some of the extra details could not be stored. Please try again.', 'kanzoo-store-manager' ),
				500,
				array( 'customFields' => $field_errors )
			);
		}

		Logger::error( 'A new product whose custom fields failed could not be removed', array( 'product_id' => $id ) );

		return $this->error(
			'kzsm_product_kept_as_draft',
			__( 'The product was saved as a draft, but some of its extra details could not be stored. Open it to add them again.', 'kanzoo-store-manager' ),
			500,
			array(
				'customFields' => $field_errors,
				'productId'    => $id,
			)
		);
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
	 * Fails closed. If checking the fields goes wrong — a provider throws, a
	 * filter breaks — the save is refused, never waved through as having no
	 * errors. That used to be exactly what happened: the exception was logged
	 * and the empty list of errors it left behind read as "all valid".
	 *
	 * @param int                  $product_id Product id, or 0 for a new product.
	 * @param array<string, mixed> $custom     Submitted custom fields.
	 * @param bool                 $is_new     Whether the product is being created.
	 *
	 * @return array<string, string>|\WP_Error
	 */
	private function validate_custom_fields( int $product_id, array $custom, bool $is_new = false ) {
		// On an existing product only what was sent is checked; a new one is
		// checked in full, so a required field left empty is caught.
		if ( array() === $custom && ! $is_new ) {
			return array();
		}

		try {
			return $this->fields->validate( $product_id, $custom );
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Validating custom fields failed', array( 'product_id' => $product_id ) );
		}
	}

	/**
	 * Persist submitted custom fields.
	 *
	 * @param int                  $product_id Product id.
	 * @param array<string, mixed> $custom     Submitted custom fields.
	 * @param array<int, mixed>    $undo       Filled with what to put back if a later step fails.
	 *
	 * @return array<string, string>
	 */
	private function save_custom_fields( int $product_id, array $custom, array &$undo = array() ): array {
		$undo = array();

		if ( array() === $custom ) {
			return array();
		}

		try {
			return $this->fields->save( $product_id, $custom, FieldDefinition::SCOPE_PRODUCT, $undo );
		} catch ( \Throwable $exception ) {
			Logger::error(
				'Saving custom fields failed',
				array(
					'product_id' => $product_id,
					'exception'  => get_class( $exception ),
				)
			);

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

		/*
		 * A trashed product is not in any list here, and it is not editable
		 * either. WordPress still lets its editor change it, so a request for
		 * one could otherwise publish it straight out of the trash with an
		 * ordinary save. That skips WordPress's own restore, which is what
		 * brings a product's variations back out of the trash with it.
		 */
		if ( 'trash' === $product->get_status() ) {
			return $this->error(
				'kzsm_product_not_found',
				__( 'This product is in the trash, so it cannot be opened or changed here.', 'kanzoo-store-manager' ),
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
