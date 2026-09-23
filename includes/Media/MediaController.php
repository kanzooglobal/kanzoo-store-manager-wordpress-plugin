<?php
/**
 * Media endpoints.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Media;

use Kanzoo\StoreManager\Rest\AbstractController;

defined( 'ABSPATH' ) || exit;

/**
 * Serves the image picker and the upload it offers.
 *
 * There is deliberately no delete endpoint. The media library is shared with
 * the rest of the site, so an image a store manager considers finished with may
 * still be the photo on somebody else's page. Removing an image from a product
 * is a product edit and lives with the product endpoints; the file itself stays
 * where it is.
 */
final class MediaController extends AbstractController {

	/**
	 * Library query.
	 *
	 * @var MediaLibrary
	 */
	private MediaLibrary $library;

	/**
	 * Upload handler.
	 *
	 * @var MediaUploader
	 */
	private MediaUploader $uploader;

	/**
	 * Constructor.
	 *
	 * @param MediaLibrary  $library  Library query.
	 * @param MediaUploader $uploader Upload handler.
	 */
	public function __construct( MediaLibrary $library, MediaUploader $uploader ) {
		$this->library  = $library;
		$this->uploader = $uploader;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace(),
			'/media',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_media' ),
					'permission_callback' => $this->permission_for( 'media.read' ),
					'args'                => array(
						'page'     => array(
							'type'              => 'integer',
							'default'           => 1,
							'sanitize_callback' => 'absint',
						),
						'per_page' => array(
							'type'              => 'integer',
							'default'           => 24,
							'sanitize_callback' => 'absint',
						),
						'search'   => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'upload_media' ),
					'permission_callback' => $this->permission_for( 'media.upload' ),
				),
			)
		);

		register_rest_route(
			$this->namespace(),
			'/media/(?P<id>[\d]+)',
			array(
				'args' => array(
					'id' => array(
						'description'       => __( 'The image to act on.', 'kanzoo-store-manager' ),
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_media' ),
					'permission_callback' => $this->permission_for_object( 'media.edit' ),
				),
			)
		);
	}

	/**
	 * A page of images.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function list_media( \WP_REST_Request $request ) {
		try {
			$result = $this->library->run(
				array(
					'page'     => (int) $request->get_param( 'page' ),
					'per_page' => min( self::MAX_PER_PAGE, (int) $request->get_param( 'per_page' ) ),
					'search'   => (string) $request->get_param( 'search' ),
				)
			);
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Listing media failed' );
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
	 * Store an uploaded image.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function upload_media( \WP_REST_Request $request ) {
		$files = $request->get_file_params();

		if ( empty( $files['file'] ) ) {
			return $this->error(
				'kzsm_no_file',
				__( 'No image was received. Please choose a file and try again.', 'kanzoo-store-manager' ),
				400
			);
		}

		try {
			$result = $this->uploader->handle( 'file', (string) $request->get_param( 'alt' ) );
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Uploading media failed' );
		}

		if ( is_wp_error( $result ) ) {
			return $this->error( (string) $result->get_error_code(), (string) $result->get_error_message(), 400 );
		}

		return $this->respond( $result, array(), 201 );
	}

	/**
	 * Change an image's alternative text.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_media( \WP_REST_Request $request ) {
		$body = $request->get_json_params();
		$body = is_array( $body ) ? $body : array();

		if ( ! array_key_exists( 'alt', $body ) ) {
			return $this->error(
				'kzsm_nothing_to_save',
				__( 'There was nothing to change.', 'kanzoo-store-manager' ),
				400
			);
		}

		try {
			$result = $this->uploader->set_alt_text( (int) $request->get_param( 'id' ), (string) $body['alt'] );
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Updating media failed' );
		}

		if ( is_wp_error( $result ) ) {
			$status = 'kzsm_cannot_edit_image' === $result->get_error_code() ? 403 : 404;

			return $this->error( (string) $result->get_error_code(), (string) $result->get_error_message(), $status );
		}

		return $this->respond( $result );
	}
}
