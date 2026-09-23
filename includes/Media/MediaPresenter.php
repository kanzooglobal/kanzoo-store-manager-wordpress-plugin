<?php
/**
 * Attachment payloads for the portal.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Media;

use Kanzoo\StoreManager\Permissions;

defined( 'ABSPATH' ) || exit;

/**
 * Turns an attachment into the small, fixed payload the portal needs.
 *
 * WordPress attachment metadata is large, nested and full of things a store
 * manager has no use for: every registered image size, EXIF, the original
 * upload path. The editor needs a thumbnail to show, a larger preview to open,
 * alternative text to edit and a filename to recognise, so that is all this
 * sends. Keeping the payload fixed also means a plugin that adds image sizes
 * cannot change the size of every media response.
 */
final class MediaPresenter {

	/**
	 * The size shown in a grid or beside a product row.
	 */
	public const SIZE_THUMBNAIL = 'thumbnail';

	/**
	 * The size shown in the editor's image panel.
	 */
	public const SIZE_PREVIEW = 'medium';

	/**
	 * Present one attachment, or null when it is not a usable image.
	 *
	 * @param int $attachment_id Attachment id.
	 *
	 * @return array<string, mixed>|null
	 */
	public function item( int $attachment_id ): ?array {
		if ( $attachment_id <= 0 || 'attachment' !== get_post_type( $attachment_id ) ) {
			return null;
		}

		$mime = (string) get_post_mime_type( $attachment_id );

		if ( 0 !== strpos( $mime, 'image/' ) ) {
			return null;
		}

		$thumbnail = wp_get_attachment_image_src( $attachment_id, self::SIZE_THUMBNAIL );
		$preview   = wp_get_attachment_image_src( $attachment_id, self::SIZE_PREVIEW );
		$full      = wp_get_attachment_image_src( $attachment_id, 'full' );

		/*
		 * An attachment row can outlive its file. Reporting a url of '' rather
		 * than a broken link lets the editor show its placeholder instead of a
		 * missing-image icon the person cannot do anything about.
		 */
		$url = $thumbnail ? (string) $thumbnail[0] : (string) wp_get_attachment_url( $attachment_id );

		return array(
			'id'       => $attachment_id,
			'url'      => $url,
			'preview'  => $preview ? (string) $preview[0] : $url,
			'full'     => $full ? (string) $full[0] : $url,
			'alt'      => (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ),
			'title'    => (string) get_the_title( $attachment_id ),
			'filename' => (string) wp_basename( (string) get_attached_file( $attachment_id ) ),
			'mime'     => $mime,
			'width'    => $full ? (int) $full[1] : 0,
			'height'   => $full ? (int) $full[2] : 0,
			'uploaded' => (string) get_post_time( 'c', true, $attachment_id ),
			// Whether this person may describe it, so the button is offered only then.
			'canEdit'  => Permissions::can( 'media.edit', $attachment_id ),
		);
	}

	/**
	 * Present one attachment as a file, or null when there is none.
	 *
	 * Any kind of file, a photo included, and never assumed to be one: what a
	 * person needs to recognise a document is its name, what kind of file it
	 * is and how large, and a link to open it.
	 *
	 * @param int $attachment_id Attachment id.
	 *
	 * @return array<string, mixed>|null
	 */
	public function file( int $attachment_id ): ?array {
		if ( $attachment_id <= 0 || 'attachment' !== get_post_type( $attachment_id ) ) {
			return null;
		}

		$filename  = (string) wp_basename( (string) get_attached_file( $attachment_id ) );
		$extension = strtoupper( (string) pathinfo( $filename, PATHINFO_EXTENSION ) );
		$size      = self::file_size( $attachment_id );
		$mime      = (string) get_post_mime_type( $attachment_id );

		return array(
			'id'        => $attachment_id,
			'title'     => (string) get_the_title( $attachment_id ),
			'filename'  => $filename,
			'mime'      => $mime,
			'typeLabel' => '' === $extension
				? __( 'File', 'kanzoo-store-manager' )
				/* translators: %s: a file extension in capitals, such as PDF. */
				: sprintf( __( '%s file', 'kanzoo-store-manager' ), $extension ),
			'size'      => $size,
			'sizeLabel' => $size > 0 ? (string) size_format( $size ) : '',
			'url'       => (string) wp_get_attachment_url( $attachment_id ),
			'icon'      => (string) wp_mime_type_icon( $attachment_id ),
			'isImage'   => 0 === strpos( $mime, 'image/' ),
		);
	}

	/**
	 * How large an attachment's file is, in bytes, or 0 when it is not known.
	 *
	 * WordPress records the size when a file is uploaded; for a file uploaded
	 * before it did, the file on disk is asked instead.
	 *
	 * @param int $attachment_id Attachment id.
	 */
	public static function file_size( int $attachment_id ): int {
		$meta = wp_get_attachment_metadata( $attachment_id );

		if ( is_array( $meta ) && isset( $meta['filesize'] ) ) {
			return (int) $meta['filesize'];
		}

		$path = (string) get_attached_file( $attachment_id );

		return '' !== $path && is_file( $path ) ? (int) filesize( $path ) : 0;
	}

	/**
	 * Present a list of attachment ids, dropping any that are not usable.
	 *
	 * @param array<int, int> $attachment_ids Attachment ids, in order.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function items( array $attachment_ids ): array {
		$items = array();

		foreach ( $attachment_ids as $attachment_id ) {
			$item = $this->item( (int) $attachment_id );

			if ( null !== $item ) {
				$items[] = $item;
			}
		}

		return $items;
	}
}
