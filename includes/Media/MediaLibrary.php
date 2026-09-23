<?php
/**
 * Reading the image library.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Media;

defined( 'ABSPATH' ) || exit;

/**
 * Queries the image attachments the portal may offer.
 *
 * The query is deliberately narrow. The mime type is forced to images rather
 * than taken from the request, so no parameter can widen this into a listing of
 * every private document on the site, and the page size is capped here as well
 * as at the controller. A store manager picking a product photo has no reason
 * to see anything else, and the library is shared across the whole site.
 */
final class MediaLibrary {

	/**
	 * Largest page this class will build, whatever it is asked for.
	 */
	private const MAX_PER_PAGE = 60;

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
	 * A page of image attachments, newest first.
	 *
	 * @param array<string, mixed> $args `page`, `per_page`, `search`, `mine`.
	 *
	 * @return array{items: array<int, array<string, mixed>>, total: int, page: int, per_page: int}
	 */
	public function run( array $args = array() ): array {
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$per_page = max( 1, min( self::MAX_PER_PAGE, (int) ( $args['per_page'] ?? 24 ) ) );
		$search   = trim( (string) ( $args['search'] ?? '' ) );

		$query_args = array(
			'post_type'              => 'attachment',
			'post_status'            => 'inherit',
			'post_mime_type'         => 'image',
			'posts_per_page'         => $per_page,
			'paged'                  => $page,
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => false,
			'update_post_term_cache' => false,
		);

		if ( '' !== $search ) {
			$query_args['s'] = $search;
		}

		/*
		 * Someone who may only upload their own files, such as an author-level
		 * role, is offered their own uploads rather than a library they cannot
		 * use. Somebody who edits everybody's products is offered every photo:
		 * product photos are usually uploaded by whoever set the shop up, and
		 * the save path already accepts any photo they may see. Listing is
		 * all it is; describing a photo is still checked photo by photo.
		 */
		if ( ! empty( $args['mine'] ) || ( ! current_user_can( 'edit_others_posts' ) && ! current_user_can( 'edit_others_products' ) ) ) {
			$query_args['author'] = get_current_user_id();
		}

		$query = new \WP_Query( $query_args );
		$items = array();

		foreach ( $query->posts as $post ) {
			// A private upload that belongs to somebody else is not listed.
			if ( ! current_user_can( 'read_post', (int) $post->ID ) ) {
				continue;
			}

			$item = $this->presenter->item( (int) $post->ID );

			if ( null !== $item ) {
				$items[] = $item;
			}
		}

		return array(
			'items'    => $items,
			'total'    => (int) $query->found_posts,
			'page'     => $page,
			'per_page' => $per_page,
		);
	}

	/**
	 * Whether every id is an image attachment the current user may attach.
	 *
	 * Called before an id from a request is written to a product. Without it a
	 * crafted payload could set a product's image to any post id on the site,
	 * including a private attachment belonging to someone else.
	 *
	 * @param array<int, int> $attachment_ids Attachment ids.
	 *
	 * @return true|\WP_Error
	 */
	public function validate_ids( array $attachment_ids ) {
		foreach ( $attachment_ids as $attachment_id ) {
			$attachment_id = (int) $attachment_id;

			if ( $attachment_id <= 0 || 'attachment' !== get_post_type( $attachment_id ) ) {
				return new \WP_Error(
					'kzsm_invalid_image',
					__( 'One of those images is no longer in your library. Please choose again.', 'kanzoo-store-manager' )
				);
			}

			if ( 0 !== strpos( (string) get_post_mime_type( $attachment_id ), 'image/' ) ) {
				return new \WP_Error(
					'kzsm_invalid_image',
					__( 'Only images can be used as product photos.', 'kanzoo-store-manager' )
				);
			}

			/*
			 * read_post is the meta capability that decides whether this user
			 * may see this attachment at all, which covers a private upload
			 * belonging to somebody else.
			 */
			if ( ! current_user_can( 'read_post', $attachment_id ) ) {
				return new \WP_Error(
					'kzsm_invalid_image',
					__( 'One of those images is not available to you.', 'kanzoo-store-manager' )
				);
			}
		}

		return true;
	}
}
