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
 * Serves the photo and file pickers and the uploads they offer.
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
						'kind'     => $this->kind_arg(),
						'types'    => $this->types_arg(),
					),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'upload_media' ),
					'permission_callback' => $this->permission_for( 'media.upload' ),
					'args'                => array(
						'kind'    => $this->kind_arg(),
						'types'   => $this->types_arg(),
						'maxSize' => array(
							'description'       => __( 'The largest file the field it is for takes, in bytes.', 'kanzoo-store-manager' ),
							'type'              => 'integer',
							'default'           => 0,
							'sanitize_callback' => 'absint',
						),
					),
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
	 * The `kind` argument: a photograph, or any other file.
	 *
	 * An enum, so nothing but the two kinds the server knows can be asked
	 * for; what each accepts is decided in MediaLibrary, never here.
	 *
	 * @return array<string, mixed>
	 */
	private function kind_arg(): array {
		return array(
			'description' => __( 'What kind of file: a photo, or any other file.', 'kanzoo-store-manager' ),
			'type'        => 'string',
			'enum'        => array( MediaLibrary::KIND_IMAGE, MediaLibrary::KIND_FILE ),
			'default'     => MediaLibrary::KIND_IMAGE,
		);
	}

	/**
	 * The `types` argument: file extensions to narrow a file listing or upload to.
	 *
	 * @return array<string, mixed>
	 */
	private function types_arg(): array {
		return array(
			'description'       => __( 'The file extensions a field takes, separated by commas.', 'kanzoo-store-manager' ),
			'type'              => 'string',
			'default'           => '',
			'sanitize_callback' => 'sanitize_text_field',
		);
	}

	/**
	 * The requested kind, which can only be one the server knows.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	private function kind( \WP_REST_Request $request ): string {
		return MediaLibrary::KIND_FILE === $request->get_param( 'kind' ) ? MediaLibrary::KIND_FILE : MediaLibrary::KIND_IMAGE;
	}

	/**
	 * The requested extensions, as a list; it can only narrow what is accepted.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return array<int, string>
	 */
	private function types( \WP_REST_Request $request ): array {
		$types = preg_split( '/[\s,]+/', strtolower( (string) $request->get_param( 'types' ) ) );

		return array_values( array_filter( is_array( $types ) ? $types : array(), static fn ( string $type ) => 1 === preg_match( '/^\.?[a-z0-9]{1,10}$/', $type ) ) );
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
					'kind'     => $this->kind( $request ),
					'types'    => $this->types( $request ),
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
	 * Store an uploaded photo or file.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function upload_media( \WP_REST_Request $request ) {
		$files = $request->get_file_params();

		if ( empty( $files['file'] ) || ! is_array( $files['file'] ) ) {
			if ( $this->body_was_discarded( $request ) ) {
				return $this->error(
					'kzsm_upload_too_large',
					sprintf(
						/* translators: %s: the largest upload the site accepts, e.g. "8 MB". */
						__( 'That file is too large. The most this store accepts is %s.', 'kanzoo-store-manager' ),
						size_format( wp_max_upload_size() )
					),
					400
				);
			}

			return $this->error(
				'kzsm_no_file',
				__( 'No file was received. Please choose a file and try again.', 'kanzoo-store-manager' ),
				400
			);
		}

		try {
			$result = $this->uploader->handle(
				$files['file'],
				(string) $request->get_param( 'alt' ),
				$this->kind( $request ),
				$this->types( $request ),
				(int) $request->get_param( 'maxSize' )
			);
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Uploading media failed' );
		}

		if ( is_wp_error( $result ) ) {
			return $this->error( (string) $result->get_error_code(), (string) $result->get_error_message(), 400 );
		}

		return $this->respond( $result, array(), 201 );
	}

	/**
	 * Whether PHP threw the request's body away for being too large.
	 *
	 * Above post_max_size PHP keeps neither the file nor any other part of
	 * the form, so the request arrives looking as if nothing was chosen, and
	 * "No file was received" sends the person to choose the same file again.
	 * The length the browser declared for the body is still there to say
	 * what happened. A limit of 0 means there is none.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	private function body_was_discarded( \WP_REST_Request $request ): bool {
		$limit = wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) );

		return $limit > 0 && (int) $request->get_header( 'content_length' ) > $limit;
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
