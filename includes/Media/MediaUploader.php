<?php
/**
 * Handling uploads from the portal.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Media;

use Kanzoo\StoreManager\Permissions;

defined( 'ABSPATH' ) || exit;

/**
 * Accepts an uploaded image and turns it into an attachment.
 *
 * Uploading is the portal's only endpoint that writes a file to disk, so it is
 * the one that has to be most careful. It refuses anyone without the
 * capability, accepts only image types the site itself allows, and hands the
 * file to WordPress rather than moving it about directly: `media_handle_upload`
 * is what runs the extension and content checks, puts the file in the uploads
 * directory for the current month and builds the attachment record. Doing any
 * of that by hand is how an upload endpoint becomes a way to write a PHP file
 * into a web-readable directory.
 */
final class MediaUploader {

	/**
	 * Attachment presenter.
	 *
	 * @var MediaPresenter
	 */
	private MediaPresenter $presenter;

	/**
	 * Constructor.
	 *
	 * @param MediaPresenter $presenter Attachment presenter.
	 */
	public function __construct( MediaPresenter $presenter ) {
		$this->presenter = $presenter;
	}

	/**
	 * Image types this site allows.
	 *
	 * Derived from the site's own list rather than hard-coded, so a site that
	 * has switched a type off stays switched off, and narrowed to images so
	 * that this endpoint can never accept anything else.
	 *
	 * @return array<string, string>
	 */
	public function allowed_mime_types(): array {
		$allowed = array();

		foreach ( get_allowed_mime_types() as $extensions => $mime ) {
			if ( 0 === strpos( (string) $mime, 'image/' ) ) {
				$allowed[ $extensions ] = (string) $mime;
			}
		}

		return $allowed;
	}

	/**
	 * Store one uploaded file as an image attachment.
	 *
	 * @param string $field_name Key in $_FILES carrying the upload.
	 * @param string $alt        Alternative text for the image.
	 *
	 * @return array<string, mixed>|\WP_Error Presented attachment, or an error.
	 */
	public function handle( string $field_name = 'file', string $alt = '' ) {
		if ( ! current_user_can( 'upload_files' ) ) {
			return new \WP_Error(
				'kzsm_cannot_upload',
				__( 'You do not have permission to add images.', 'kanzoo-store-manager' )
			);
		}

		// These are admin-side includes, and a REST request has not loaded them.
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$mimes = $this->allowed_mime_types();

		if ( empty( $mimes ) ) {
			return new \WP_Error(
				'kzsm_cannot_upload',
				__( 'This site is not set up to accept image uploads.', 'kanzoo-store-manager' )
			);
		}

		/*
		 * test_form is off because a REST request carries no admin form nonce
		 * field; the request's own authentication and capability check have
		 * already happened. mimes is the list above, so the type check runs
		 * against images only whatever the filename claims.
		 */
		$attachment_id = media_handle_upload(
			$field_name,
			0,
			array(),
			array(
				'test_form' => false,
				'mimes'     => $mimes,
			)
		);

		if ( is_wp_error( $attachment_id ) ) {
			return new \WP_Error(
				'kzsm_upload_failed',
				$this->readable_message( $attachment_id )
			);
		}

		$alt = sanitize_text_field( $alt );

		if ( '' !== $alt ) {
			update_post_meta( (int) $attachment_id, '_wp_attachment_image_alt', $alt );
		}

		$item = $this->presenter->item( (int) $attachment_id );

		if ( null === $item ) {
			return new \WP_Error(
				'kzsm_upload_failed',
				__( 'That file was saved but could not be read back as an image.', 'kanzoo-store-manager' )
			);
		}

		return $item;
	}

	/**
	 * Set an image's alternative text.
	 *
	 * @param int    $attachment_id Attachment id.
	 * @param string $alt           Alternative text.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public function set_alt_text( int $attachment_id, string $alt ) {
		if ( 'attachment' !== get_post_type( $attachment_id ) ) {
			return new \WP_Error(
				'kzsm_invalid_image',
				__( 'That image is no longer in your library.', 'kanzoo-store-manager' )
			);
		}

		if ( ! Permissions::can( 'media.edit', $attachment_id ) ) {
			return new \WP_Error(
				'kzsm_cannot_edit_image',
				__( 'You do not have permission to change this image.', 'kanzoo-store-manager' )
			);
		}

		update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );

		$item = $this->presenter->item( $attachment_id );

		return null === $item
			? new \WP_Error( 'kzsm_invalid_image', __( 'That image could not be read.', 'kanzoo-store-manager' ) )
			: $item;
	}

	/**
	 * Turn an upload failure into something a shopkeeper can act on.
	 *
	 * WordPress reports upload problems in terms of the file system and the
	 * server configuration. Those messages name paths and directives that mean
	 * nothing to the person holding the photo, so the common cases are
	 * restated and the rest falls back to a plain sentence.
	 *
	 * @param \WP_Error $error Upload error.
	 */
	private function readable_message( \WP_Error $error ): string {
		$code    = $error->get_error_code();
		$message = (string) $error->get_error_message();

		if ( false !== stripos( $message, 'file type' ) || 'upload_error' === $code ) {
			return __( 'That file is not an image this store accepts. Try a JPEG, PNG or WebP.', 'kanzoo-store-manager' );
		}

		if ( false !== stripos( $message, 'exceeds' ) || false !== stripos( $message, 'size' ) ) {
			return sprintf(
				/* translators: %s: the largest upload the site accepts, e.g. "8 MB". */
				__( 'That image is too large. The most this store accepts is %s.', 'kanzoo-store-manager' ),
				size_format( wp_max_upload_size() )
			);
		}

		return __( 'That image could not be saved. Please try again.', 'kanzoo-store-manager' );
	}
}
