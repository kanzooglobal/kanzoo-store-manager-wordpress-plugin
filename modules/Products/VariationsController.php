<?php
/**
 * Attribute and variation endpoints.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Products;

use Kanzoo\StoreManager\Fields\FieldDefinition;
use Kanzoo\StoreManager\Fields\FieldResponse;
use Kanzoo\StoreManager\Fields\FieldValues;
use Kanzoo\StoreManager\Support\Logger;
use Kanzoo\StoreManager\Rest\AbstractController;

defined( 'ABSPATH' ) || exit;

/**
 * Serves a product's options and the variations built from them.
 *
 * Every route here is nested under a product and authorised against that
 * product, not against the variation. A variation is a post whose capabilities
 * map to the product ones, so checking it directly would answer a question
 * about the wrong object; the parent is what a person is given permission to
 * edit, and the variation is confirmed to belong to it separately.
 */
final class VariationsController extends AbstractController {

	/**
	 * Attribute presenter.
	 *
	 * @var AttributePresenter
	 */
	private AttributePresenter $attributes;

	/**
	 * Attribute writer.
	 *
	 * @var AttributeWriter
	 */
	private AttributeWriter $attribute_writer;

	/**
	 * Variation presenter.
	 *
	 * @var VariationPresenter
	 */
	private VariationPresenter $presenter;

	/**
	 * Variation writer.
	 *
	 * @var VariationWriter
	 */
	private VariationWriter $writer;

	/**
	 * Custom field values.
	 *
	 * @var FieldValues
	 */
	private FieldValues $fields;

	/**
	 * Constructor.
	 *
	 * @param AttributePresenter $attributes       Attribute presenter.
	 * @param AttributeWriter    $attribute_writer Attribute writer.
	 * @param VariationPresenter $presenter        Variation presenter.
	 * @param VariationWriter    $writer           Variation writer.
	 * @param FieldValues        $fields           Custom field values.
	 */
	public function __construct(
		AttributePresenter $attributes,
		AttributeWriter $attribute_writer,
		VariationPresenter $presenter,
		VariationWriter $writer,
		FieldValues $fields
	) {
		$this->attributes       = $attributes;
		$this->attribute_writer = $attribute_writer;
		$this->presenter        = $presenter;
		$this->writer           = $writer;
		$this->fields           = $fields;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_routes(): void {
		$id_arg = array(
			'id' => array(
				'description'       => __( 'The product to act on.', 'kanzoo-store-manager' ),
				'type'              => 'integer',
				'required'          => true,
				'sanitize_callback' => 'absint',
			),
		);

		register_rest_route(
			$this->namespace(),
			'/products/(?P<id>[\d]+)/attributes',
			array(
				'args' => $id_arg,
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_attributes' ),
					'permission_callback' => $this->permission_for_object( 'products.edit' ),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_attributes' ),
					'permission_callback' => $this->permission_for_object( 'products.edit' ),
				),
			)
		);

		register_rest_route(
			$this->namespace(),
			'/products/(?P<id>[\d]+)/variations',
			array(
				'args' => $id_arg,
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_variations' ),
					'permission_callback' => $this->permission_for_object( 'products.edit' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_variation' ),
					'permission_callback' => $this->permission_for_object( 'products.edit' ),
				),
			)
		);

		register_rest_route(
			$this->namespace(),
			'/products/(?P<id>[\d]+)/variations/generate',
			array(
				'args' => $id_arg,
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'generate_variations' ),
					'permission_callback' => $this->permission_for_object( 'products.edit' ),
				),
			)
		);

		register_rest_route(
			$this->namespace(),
			'/products/(?P<id>[\d]+)/variations/(?P<variation>[\d]+)',
			array(
				'args' => array_merge(
					$id_arg,
					array(
						'variation' => array(
							'description'       => __( 'The variation to act on.', 'kanzoo-store-manager' ),
							'type'              => 'integer',
							'required'          => true,
							'sanitize_callback' => 'absint',
						),
					)
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_variation' ),
					'permission_callback' => $this->permission_for_object( 'products.edit' ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_variation' ),
					'permission_callback' => $this->permission_for_object( 'products.edit' ),
				),
			)
		);
	}

	/**
	 * A product's attributes, with the store's vocabulary to choose from.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_attributes( \WP_REST_Request $request ) {
		$product = $this->resolve_product( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $product ) ) {
			return $product;
		}

		return $this->respond(
			array(
				'attributes' => $this->attributes->for_product( $product ),
				'vocabulary' => $this->attributes->vocabulary(),
				'version'    => $this->attributes->version( $product ),
			)
		);
	}

	/**
	 * Replace a product's attributes.
	 *
	 * The list sent replaces the stored one, so it is refused if the stored one
	 * changed after it was read: saving a stale list would remove whatever was
	 * added in between. A request with no version is not checked, as before.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_attributes( \WP_REST_Request $request ) {
		$product = $this->resolve_product( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $product ) ) {
			return $product;
		}

		$body = $request->get_json_params();
		$body = is_array( $body ) ? $body : array();

		if ( ! isset( $body['attributes'] ) || ! is_array( $body['attributes'] ) ) {
			return $this->error(
				'kzsm_invalid_attributes',
				__( 'There was nothing to save.', 'kanzoo-store-manager' ),
				400
			);
		}

		$version = isset( $body['version'] ) && is_string( $body['version'] ) ? $body['version'] : '';

		if ( '' !== $version && ! hash_equals( $this->attributes->version( $product ), $version ) ) {
			return $this->error(
				'kzsm_attributes_conflict',
				__( 'The options for this product were changed somewhere else while you were editing them. Reload the page to see them, then make your changes again.', 'kanzoo-store-manager' ),
				409
			);
		}

		/*
		 * Saving a product whose type's plugin is switched off would turn it
		 * into a simple product for good, since WooCommerce stores the type of
		 * the object it saves. The product editor refuses that already; the
		 * options are saved with the product, so they are refused the same way.
		 */
		$unavailable = ( new ProductWriter() )->assert_type_is_intact( $product );

		if ( null !== $unavailable ) {
			return $unavailable;
		}

		try {
			$result = $this->attribute_writer->replace( $product, $body['attributes'] );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			$product->save();
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Failed to save attributes', array( 'product_id' => $product->get_id() ) );
		}

		$saved = wc_get_product( $product->get_id() );
		$saved = $saved instanceof \WC_Product ? $saved : $product;

		return $this->respond(
			array(
				'attributes' => $this->attributes->for_product( $saved ),
				'vocabulary' => $this->attributes->vocabulary(),
				'version'    => $this->attributes->version( $saved ),
			)
		);
	}

	/**
	 * A product's variations.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function list_variations( \WP_REST_Request $request ) {
		$product = $this->resolve_variable_product( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $product ) ) {
			return $product;
		}

		$variations = array();

		foreach ( (array) $product->get_children() as $child_id ) {
			$variation = wc_get_product( (int) $child_id );

			if ( $variation instanceof \WC_Product_Variation ) {
				$variations[] = $this->with_fields( $variation );
			}
		}

		return $this->respond(
			$variations,
			array(
				'attributes' => $this->attributes->for_product( $product ),
				'blank'      => $this->presenter->blank( $product->get_id() ),
				'limits'     => array(
					'maxVariations' => VariationWriter::MAX_VARIATIONS,
					'maxGenerated'  => VariationWriter::MAX_GENERATED,
				),
			)
		);
	}

	/**
	 * Add a variation.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_variation( \WP_REST_Request $request ) {
		$product = $this->resolve_variable_product( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $product ) ) {
			return $product;
		}

		$body = $request->get_json_params();
		$body = is_array( $body ) ? $body : array();

		$problem = $this->check_before_writing( $product, null, $body, '' );

		if ( null !== $problem ) {
			return $problem;
		}

		try {
			$result = $this->writer->create( $product, $body );
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Failed to create a variation', array( 'product_id' => $product->get_id() ) );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$errors = $this->save_fields( $result->get_id(), $body );

		// A variation made moments ago by this request is taken away again,
		// so a failure leaves no half-made option on the product.
		if ( array() !== $errors ) {
			$removed = $this->writer->delete( $product, $result );

			if ( is_wp_error( $removed ) ) {
				Logger::error( 'A new variation whose custom fields failed could not be removed', array( 'variation_id' => $result->get_id() ) );
			}

			return $this->error(
				'kzsm_variation_not_created',
				__( 'Nothing was saved, because some of the extra details could not be stored. Please try again.', 'kanzoo-store-manager' ),
				500,
				array( 'customFields' => $errors )
			);
		}

		return $this->respond( $this->with_fields( $result ), array(), 201 );
	}

	/**
	 * Change a variation.
	 *
	 * Checked in full first, then custom fields, then the variation, with the
	 * custom fields put back if the variation fails to save — the same order,
	 * for the same reasons, as a product update.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_variation( \WP_REST_Request $request ) {
		$resolved = $this->resolve_pair( $request );

		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}

		list( $product, $variation ) = $resolved;

		$body    = $request->get_json_params();
		$body    = is_array( $body ) ? $body : array();
		$version = isset( $body['version'] ) ? (string) $body['version'] : '';

		$problem = $this->check_before_writing( $product, $variation, $body, $version );

		if ( null !== $problem ) {
			return $problem;
		}

		$undo   = array();
		$errors = $this->save_fields( $variation->get_id(), $body, $undo );

		if ( array() !== $errors ) {
			return $this->error(
				'kzsm_variation_not_saved',
				__( 'Nothing was saved, because some of the extra details could not be stored. Please try again.', 'kanzoo-store-manager' ),
				500,
				array( 'customFields' => $errors )
			);
		}

		try {
			$result = $this->writer->update( $product, $variation, $body, $version );
		} catch ( \Throwable $exception ) {
			$this->fields->undo( $variation->get_id(), $undo );

			return $this->unexpected( $exception, 'Failed to update a variation', array( 'variation_id' => $variation->get_id() ) );
		}

		if ( is_wp_error( $result ) ) {
			$this->fields->undo( $variation->get_id(), $undo );

			return $result;
		}

		return $this->respond( $this->with_fields( $result ) );
	}

	/**
	 * Check a variation save in full, writing nothing.
	 *
	 * @param \WC_Product_Variable       $product   Parent product.
	 * @param \WC_Product_Variation|null $variation Variation, or null for a new one.
	 * @param array<string, mixed>       $body      Submitted body.
	 * @param string                     $version   Version token.
	 *
	 * @return \WP_Error|null
	 */
	private function check_before_writing( \WC_Product_Variable $product, ?\WC_Product_Variation $variation, array $body, string $version ): ?\WP_Error {
		$custom_errors = $this->validate_fields( null === $variation ? 0 : $variation->get_id(), $body );

		if ( is_wp_error( $custom_errors ) ) {
			return $custom_errors;
		}

		try {
			$checked = $this->writer->check( $product, $variation, $body, $version );
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Checking a variation failed', array( 'product_id' => $product->get_id() ) );
		}

		if ( is_wp_error( $checked ) && 'kzsm_invalid_variation' !== $checked->get_error_code() ) {
			return $checked;
		}

		$data   = is_wp_error( $checked ) ? $checked->get_error_data() : array();
		$fields = is_array( $data ) && isset( $data['fields'] ) && is_array( $data['fields'] ) ? $data['fields'] : array();

		if ( array() === $fields && array() === $custom_errors ) {
			return null;
		}

		return $this->error(
			'kzsm_invalid_variation',
			__( 'Please check the highlighted fields and try again.', 'kanzoo-store-manager' ),
			422,
			array(
				'fields'       => $fields,
				'customFields' => $custom_errors,
			)
		);
	}

	/**
	 * Remove a variation.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete_variation( \WP_REST_Request $request ) {
		$resolved = $this->resolve_pair( $request );

		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}

		list( $product, $variation ) = $resolved;

		if ( ! \Kanzoo\StoreManager\Permissions::can( 'products.delete', $product->get_id() ) ) {
			return $this->error(
				'kzsm_cannot_delete',
				__( 'You do not have permission to remove this product’s variations.', 'kanzoo-store-manager' ),
				403
			);
		}

		try {
			$result = $this->writer->delete( $product, $variation );
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Failed to delete a variation', array( 'variation_id' => $variation->get_id() ) );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $this->respond( $result );
	}

	/**
	 * Create every combination the product is missing.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function generate_variations( \WP_REST_Request $request ) {
		$product = $this->resolve_variable_product( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $product ) ) {
			return $product;
		}

		try {
			$result = $this->writer->generate( $product );
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Failed to generate variations', array( 'product_id' => $product->get_id() ) );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $this->respond( $result );
	}

	/**
	 * A variation payload with its approved custom fields attached.
	 *
	 * @param \WC_Product_Variation $variation Variation.
	 * @param array<string, string> $errors    Field errors from a save, if any.
	 *
	 * @return array<string, mixed>
	 */
	private function with_fields( \WC_Product_Variation $variation, array $errors = array() ): array {
		$detail = array_merge(
			$this->presenter->detail( $variation ),
			FieldResponse::for_object( $this->fields, $variation->get_id(), FieldDefinition::SCOPE_VARIATION )
		);

		if ( array() !== $errors ) {
			$detail['fieldErrors'] = $errors;
		}

		return $detail;
	}

	/**
	 * Check a variation's submitted custom fields without writing anything.
	 *
	 * @param int                  $variation_id Variation id, or 0 for a new one.
	 * @param array<string, mixed> $body         Submitted body.
	 *
	 * @return array<string, string>|\WP_Error
	 */
	private function validate_fields( int $variation_id, array $body ) {
		$custom = isset( $body['customFields'] ) && is_array( $body['customFields'] ) ? $body['customFields'] : array();

		if ( array() === $custom ) {
			return array();
		}

		// Fails closed: a check that breaks refuses the save.
		try {
			return $this->fields->validate( $variation_id, $custom, FieldDefinition::SCOPE_VARIATION );
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Validating variation fields failed', array( 'variation_id' => $variation_id ) );
		}
	}

	/**
	 * Persist a variation's submitted custom fields.
	 *
	 * @param int                  $variation_id Variation id.
	 * @param array<string, mixed> $body         Submitted body.
	 * @param array<int, mixed>    $undo         Filled with what to put back if a later step fails.
	 *
	 * @return array<string, string>
	 */
	private function save_fields( int $variation_id, array $body, array &$undo = array() ): array {
		$undo   = array();
		$custom = isset( $body['customFields'] ) && is_array( $body['customFields'] ) ? $body['customFields'] : array();

		if ( array() === $custom ) {
			return array();
		}

		try {
			return $this->fields->save( $variation_id, $custom, FieldDefinition::SCOPE_VARIATION, $undo );
		} catch ( \Throwable $exception ) {
			Logger::error(
				'Saving variation fields failed',
				array(
					'variation_id' => $variation_id,
					'exception'    => get_class( $exception ),
				)
			);

			return array( '__all__' => __( 'Some of the extra details could not be saved.', 'kanzoo-store-manager' ) );
		}
	}

	/**
	 * Load a product this portal manages.
	 *
	 * @param int $product_id Product id.
	 *
	 * @return \WC_Product|\WP_Error
	 */
	private function resolve_product( int $product_id ) {
		$product = $product_id > 0 ? wc_get_product( $product_id ) : null;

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

		// A trashed product is not offered anywhere, and neither are its
		// options or variations; see ProductsController::resolve_product().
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
	 * Load a product that can actually have variations.
	 *
	 * @param int $product_id Product id.
	 *
	 * @return \WC_Product_Variable|\WP_Error
	 */
	private function resolve_variable_product( int $product_id ) {
		$product = $this->resolve_product( $product_id );

		if ( is_wp_error( $product ) ) {
			return $product;
		}

		if ( ! $product instanceof \WC_Product_Variable ) {
			return $this->error(
				'kzsm_not_variable',
				__( 'This product does not have variations.', 'kanzoo-store-manager' ),
				400
			);
		}

		/*
		 * A type another plugin builds on products with variations, such as a
		 * variable subscription, keeps settings of its own on each variation:
		 * a renewal price, a schedule. This screen does not know them, and a
		 * price changed here without them would leave the two disagreeing.
		 * Stock is still counted on the Stock screen, which is only stock.
		 */
		if ( ! $product->is_type( 'variable' ) ) {
			return $this->error(
				'kzsm_variations_elsewhere',
				__( 'The variations of this kind of product have settings this screen cannot show, so they cannot be changed here.', 'kanzoo-store-manager' ),
				409
			);
		}

		return $product;
	}

	/**
	 * Load a product and one of its own variations.
	 *
	 * Confirming the variation belongs to this product is what keeps the
	 * parent's permission check meaningful: without it, a request authorised
	 * against a product the person may edit could reach a variation of one
	 * they may not.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return array{0: \WC_Product_Variable, 1: \WC_Product_Variation}|\WP_Error
	 */
	private function resolve_pair( \WP_REST_Request $request ) {
		$product = $this->resolve_variable_product( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $product ) ) {
			return $product;
		}

		$variation_id = (int) $request->get_param( 'variation' );
		$variation    = $variation_id > 0 ? wc_get_product( $variation_id ) : null;

		$belongs = $variation instanceof \WC_Product_Variation
			&& (int) $variation->get_parent_id() === $product->get_id();

		if ( ! $belongs ) {
			return $this->error(
				'kzsm_variation_not_found',
				__( 'We could not find that variation.', 'kanzoo-store-manager' ),
				404
			);
		}

		return array( $product, $variation );
	}
}
