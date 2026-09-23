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
 * Accepts an uploaded photo or file and turns it into an attachment.
 *
 * Uploading is the portal's only endpoint that writes a file to disk, so it is
 * the one that has to be most careful. It refuses anyone without the
 * capability, accepts only types the site itself allows — less anything a
 * browser or server could run, see MediaLibrary — and hands the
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
	 * that an image upload can never accept anything else.
	 *
	 * @return array<string, string>
	 */
	public function allowed_mime_types(): array {
		return MediaLibrary::allowed_types( MediaLibrary::KIND_IMAGE );
	}

	/**
	 * Store one uploaded file as an attachment.
	 *
	 * The kind decides what is accepted, and it is only ever one of two the
	 * server knows: a photograph, or a file of a type this site accepts and
	 * MediaLibrary considers safe. `$only` and `$max_bytes` come from the
	 * field the file is for and can only narrow that: they let a field that
	 * takes PDFs up to 2 MB say so the moment somebody picks the wrong file,
	 * rather than when the product is saved, which checks it again anyway.
	 *
	 * @param array<string, mixed> $file       The upload, as the request received it.
	 * @param string               $alt        Alternative text, for an image.
	 * @param string               $kind       One of MediaLibrary's KIND_ constants.
	 * @param array<int, string>   $only       Extensions the file may have; empty for any allowed.
	 * @param int                  $max_bytes  Largest file the field takes, or 0.
	 * @param string               $field_name Key in $_FILES carrying the upload.
	 *
	 * @return array<string, mixed>|\WP_Error Presented attachment, or an error.
	 */
	public function handle( array $file, string $alt = '', string $kind = MediaLibrary::KIND_IMAGE, array $only = array(), int $max_bytes = 0, string $field_name = 'file' ) {
		$kind = MediaLibrary::KIND_FILE === $kind ? MediaLibrary::KIND_FILE : MediaLibrary::KIND_IMAGE;

		if ( ! current_user_can( 'upload_files' ) ) {
			return new \WP_Error(
				'kzsm_cannot_upload',
				MediaLibrary::KIND_FILE === $kind
					? __( 'You do not have permission to add files.', 'kanzoo-store-manager' )
					: __( 'You do not have permission to add images.', 'kanzoo-store-manager' )
			);
		}

		$mimes = MediaLibrary::allowed_types( $kind, $only );

		if ( array() === $mimes ) {
			return new \WP_Error(
				'kzsm_cannot_upload',
				MediaLibrary::KIND_FILE === $kind && array() !== $only
					? MediaLibrary::not_accepted( $mimes )
					: __( 'This site is not set up to accept uploads of this kind.', 'kanzoo-store-manager' )
			);
		}

		$limit   = $this->limit( $max_bytes );
		$checked = $this->check( $file, $kind, $mimes, $limit );

		if ( is_wp_error( $checked ) ) {
			return $checked;
		}

		// These are admin-side includes, and a REST request has not loaded them.
		if ( ! function_exists( 'media_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		/*
		 * test_form is off because a REST request carries no admin form nonce
		 * field; the request's own authentication and capability check have
		 * already happened. mimes is the list above, so WordPress's own type
		 * check runs against it again whatever the filename claims.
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
			return new \WP_Error( 'kzsm_upload_failed', $this->readable_message( $attachment_id, $kind, $mimes, $limit ) );
		}

		if ( MediaLibrary::KIND_FILE === $kind ) {
			$record = $this->presenter->file( (int) $attachment_id );

			return null === $record
				? new \WP_Error( 'kzsm_upload_failed', __( 'That file was saved but could not be read back.', 'kanzoo-store-manager' ) )
				: $record;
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
	 * The largest upload accepted: the server's limit, or the field's if smaller.
	 *
	 * @param int $max_bytes The field's limit, or 0.
	 */
	private function limit( int $max_bytes ): int {
		$server = (int) wp_max_upload_size();

		if ( $max_bytes <= 0 ) {
			return $server;
		}

		return $server > 0 ? min( $server, $max_bytes ) : $max_bytes;
	}

	/**
	 * Check an upload before WordPress is handed it.
	 *
	 * PHP reports a file that was too large, or that never fully arrived, in
	 * the upload's error code, and WordPress turns every such failure into the
	 * same error with a message about server settings. Reading the code, the
	 * size and the type here is what lets the person be told which it was.
	 *
	 * @param array<string, mixed>  $file  The upload.
	 * @param string                $kind  One of MediaLibrary's KIND_ constants.
	 * @param array<string, string> $mimes Accepted types.
	 * @param int                   $limit Largest upload accepted, in bytes.
	 *
	 * @return true|\WP_Error
	 */
	private function check( array $file, string $kind, array $mimes, int $limit ) {
		$error = (int) ( $file['error'] ?? UPLOAD_ERR_OK );

		if ( UPLOAD_ERR_NO_FILE === $error || '' === (string) ( $file['name'] ?? '' ) ) {
			return new \WP_Error( 'kzsm_no_file', __( 'No file was received. Please choose a file and try again.', 'kanzoo-store-manager' ) );
		}

		if ( in_array( $error, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) || ( $limit > 0 && (int) ( $file['size'] ?? 0 ) > $limit ) ) {
			return new \WP_Error( 'kzsm_upload_too_large', $this->too_large( $kind, $limit ) );
		}

		if ( UPLOAD_ERR_OK !== $error ) {
			return new \WP_Error( 'kzsm_upload_failed', $this->failed( $kind ) );
		}

		/*
		 * The same check WordPress makes when it stores the file, made first
		 * so the answer can say what went wrong: the file's name and, where
		 * the server can tell, its content have to be one of the types above.
		 */
		$type = wp_check_filetype_and_ext( (string) ( $file['tmp_name'] ?? '' ), (string) $file['name'], $mimes );

		if ( empty( $type['ext'] ) || empty( $type['type'] ) ) {
			return new \WP_Error( 'kzsm_upload_wrong_type', $this->wrong_type( $kind, $mimes ) );
		}

		return true;
	}

	/**
	 * Why a file was too large.
	 *
	 * @param string $kind  One of MediaLibrary's KIND_ constants.
	 * @param int    $limit Largest upload accepted, in bytes.
	 */
	private function too_large( string $kind, int $limit ): string {
		return MediaLibrary::KIND_FILE === $kind
			? sprintf(
				/* translators: %s: the largest upload accepted, e.g. "8 MB". */
				__( 'That file is too large. The most that can be added here is %s.', 'kanzoo-store-manager' ),
				size_format( $limit )
			)
			: sprintf(
				/* translators: %s: the largest upload the site accepts, e.g. "8 MB". */
				__( 'That image is too large. The most this store accepts is %s.', 'kanzoo-store-manager' ),
				size_format( $limit )
			);
	}

	/**
	 * Why a file of the wrong kind was refused.
	 *
	 * @param string                $kind  One of MediaLibrary's KIND_ constants.
	 * @param array<string, string> $mimes Accepted types.
	 */
	private function wrong_type( string $kind, array $mimes ): string {
		return MediaLibrary::KIND_FILE === $kind
			? MediaLibrary::not_accepted( $mimes )
			: __( 'That file is not an image this store accepts. Try a JPEG, PNG or WebP.', 'kanzoo-store-manager' );
	}

	/**
	 * What to say when an upload failed for a reason the person cannot fix.
	 *
	 * @param string $kind One of MediaLibrary's KIND_ constants.
	 */
	private function failed( string $kind ): string {
		return MediaLibrary::KIND_FILE === $kind
			? __( 'That file could not be saved. Please try again.', 'kanzoo-store-manager' )
			: __( 'That image could not be saved. Please try again.', 'kanzoo-store-manager' );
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
	 * server configuration, and reports all of them as the same error. Size
	 * and type were checked before the upload was handed over, so a failure
	 * here is usually neither; what WordPress says is still read for either,
	 * size first, and anything else falls back to a plain sentence rather
	 * than a guess.
	 *
	 * @param \WP_Error             $error Upload error.
	 * @param string                $kind  One of MediaLibrary's KIND_ constants.
	 * @param array<string, string> $mimes Accepted types.
	 * @param int                   $limit Largest upload accepted, in bytes.
	 */
	private function readable_message( \WP_Error $error, string $kind, array $mimes, int $limit ): string {
		$message = (string) $error->get_error_message();

		if ( false !== stripos( $message, 'exceeds' ) || false !== stripos( $message, 'too large' ) || false !== stripos( $message, 'size' ) ) {
			return $this->too_large( $kind, $limit );
		}

		if ( false !== stripos( $message, 'file type' ) ) {
			return $this->wrong_type( $kind, $mimes );
		}

		return $this->failed( $kind );
	}
}
