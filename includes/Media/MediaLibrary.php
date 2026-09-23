<?php
/**
 * Reading the image library.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Media;

use Kanzoo\StoreManager\Permissions;

defined( 'ABSPATH' ) || exit;

/**
 * Queries the attachments the portal may offer, and decides which it accepts.
 *
 * The query is deliberately narrow. The kinds of file are chosen here rather
 * than taken from the request — images, or files of a type this site
 * accepts and this class considers safe — so no parameter can widen this into
 * a listing of everything in the library, and the page size is capped here as
 * well as at the controller. The library is shared across the whole site.
 */
final class MediaLibrary {

	/**
	 * Largest page this class will build, whatever it is asked for.
	 */
	private const MAX_PER_PAGE = 60;

	/**
	 * Photographs.
	 */
	public const KIND_IMAGE = 'image';

	/**
	 * Any file a store keeps with a product: a care sheet, a manual, a
	 * certificate.
	 */
	public const KIND_FILE = 'file';

	/**
	 * Extensions never accepted, whatever the site allows.
	 *
	 * A file in the uploads directory is served from the shop's own address.
	 * Anything a browser would run there — a page, a script, an SVG drawing
	 * with a script in it — or a server might execute is refused, even on a
	 * site that lets administrators upload it in the WordPress admin: the
	 * portal's users are not administrators.
	 *
	 * Kept as one string, split when used, so the list reads as a list.
	 */
	private const BLOCKED_EXTENSIONS = 'php php3 php4 php5 php7 php8 phtml phar pht phps htm html shtml xhtml xht svg svgz xml xsl xslt js mjs cjs jsx vbs vbe wsf wsh hta swf exe com bat cmd msi dll scr sh bash cgi pl py rb jar class asp aspx jsp htaccess';

	/**
	 * Mime types never accepted, for the same reason, matched anywhere in the type.
	 */
	private const BLOCKED_MIME = '#html|javascript|ecmascript|php|x-httpd|x-sh|shellscript|msdownload|msdos-program|x-executable|java|shockwave|vbscript|svg|[/+]xml$#i';

	/**
	 * The files of a kind this site accepts, as get_allowed_mime_types() lists them.
	 *
	 * The site's own list is the starting point, so a type the site has
	 * switched off stays off. Types this class considers unsafe are taken out
	 * of it, and a field that accepts only some types — an ACF file field set
	 * to PDF — narrows it further: `$only` can only take types away.
	 *
	 * @param string             $kind One of the KIND_ constants.
	 * @param array<int, string> $only Extensions to keep, lowercase without the dot; empty for all.
	 *
	 * @return array<string, string> Extension patterns, `jpg|jpeg`, and their mime types.
	 */
	public static function allowed_types( string $kind, array $only = array() ): array {
		$only    = array_filter( array_map( static fn ( $extension ) => strtolower( ltrim( trim( (string) $extension ), '.' ) ), $only ) );
		$allowed = array();

		foreach ( get_allowed_mime_types() as $pattern => $mime ) {
			$mime       = (string) $mime;
			$extensions = explode( '|', strtolower( (string) $pattern ) );

			if ( 1 === preg_match( self::BLOCKED_MIME, $mime ) || array() !== array_intersect( $extensions, explode( ' ', self::BLOCKED_EXTENSIONS ) ) ) {
				continue;
			}

			if ( self::KIND_IMAGE === $kind && 0 !== strpos( $mime, 'image/' ) ) {
				continue;
			}

			if ( array() !== $only ) {
				$extensions = array_values( array_intersect( $extensions, $only ) );
			}

			if ( array() !== $extensions ) {
				$allowed[ implode( '|', $extensions ) ] = $mime;
			}
		}

		return $allowed;
	}

	/**
	 * Whether a file's extension and type are both on a list of allowed types.
	 *
	 * @param array<string, string> $types     From allowed_types().
	 * @param string                $extension File extension.
	 * @param string                $mime      Mime type.
	 */
	public static function type_allowed( array $types, string $extension, string $mime ): bool {
		$extension = strtolower( $extension );

		foreach ( $types as $pattern => $type ) {
			if ( $type === $mime && in_array( $extension, explode( '|', (string) $pattern ), true ) ) {
				return true;
			}
		}

		return false;
	}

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
	 * A page of attachments of one kind, newest first.
	 *
	 * Files are whatever a file field takes: everything this site accepts
	 * and this class considers safe, narrowed to the types in `types` when a
	 * field accepts only some. Images are among them. A file field may hold
	 * a logo or a size chart, the upload and the save both accept one, and a
	 * file field has no photo picker to fall back on, so leaving images out
	 * here made a file uploaded to such a field impossible to choose again.
	 *
	 * @param array<string, mixed> $args `page`, `per_page`, `search`, `mine`, `kind`, `types`.
	 *
	 * @return array{items: array<int, array<string, mixed>>, total: int, page: int, per_page: int}
	 */
	public function run( array $args = array() ): array {
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$per_page = max( 1, min( self::MAX_PER_PAGE, (int) ( $args['per_page'] ?? 24 ) ) );
		$search   = trim( (string) ( $args['search'] ?? '' ) );
		$is_file  = self::KIND_FILE === ( $args['kind'] ?? self::KIND_IMAGE );
		$types    = $is_file ? self::allowed_types( self::KIND_FILE, (array) ( $args['types'] ?? array() ) ) : array();

		$mimes = array_values( array_unique( $types ) );

		// A field whose types the site refuses takes nothing, and an empty list would ask for everything.
		if ( $is_file && array() === $mimes ) {
			return array(
				'items'    => array(),
				'total'    => 0,
				'page'     => $page,
				'per_page' => $per_page,
			);
		}

		$query_args = array(
			'post_type'              => 'attachment',
			'post_status'            => 'inherit',
			'post_mime_type'         => $is_file ? $mimes : 'image',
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
			// Nothing the person may not use is listed, such as somebody else's private upload.
			if ( ! self::may_use( (int) $post->ID ) ) {
				continue;
			}

			$item = $is_file ? $this->presenter->file( (int) $post->ID ) : $this->presenter->item( (int) $post->ID );

			if ( null !== $item ) {
				$items[] = $item;
			}
		}

		/*
		 * Counted by the query, before the check above. What that check
		 * leaves out is only somebody else's uploads to pages or posts that
		 * are not published, and counting those exactly would mean loading
		 * every file in the library on every page.
		 */
		return array(
			'items'    => $items,
			'total'    => (int) $query->found_posts,
			'page'     => $page,
			'per_page' => $per_page,
		);
	}

	/**
	 * Whether every id is a file of an allowed type the current user may attach.
	 *
	 * The file-field counterpart of validate_ids(). A file is judged by its
	 * extension and its stored type together, as WordPress judged it when it
	 * was uploaded, against the types the field accepts; and by its size,
	 * when the field sets a largest one.
	 *
	 * @param array<int, int>       $attachment_ids Attachment ids.
	 * @param array<string, string> $types          From allowed_types().
	 * @param int                   $max_bytes      Largest file accepted, or 0 for any.
	 *
	 * @return true|\WP_Error
	 */
	public function validate_file_ids( array $attachment_ids, array $types, int $max_bytes = 0 ) {
		foreach ( $attachment_ids as $attachment_id ) {
			$attachment_id = (int) $attachment_id;

			if ( $attachment_id <= 0 || 'attachment' !== get_post_type( $attachment_id ) ) {
				return new \WP_Error(
					'kzsm_invalid_file',
					__( 'That file is no longer in your library. Please choose again.', 'kanzoo-store-manager' )
				);
			}

			// Asked first, so a file the person may not see is not described.
			if ( ! self::may_use( $attachment_id ) ) {
				return new \WP_Error(
					'kzsm_invalid_file',
					__( 'That file is not available to you.', 'kanzoo-store-manager' )
				);
			}

			$extension = (string) pathinfo( (string) get_attached_file( $attachment_id ), PATHINFO_EXTENSION );

			if ( ! self::type_allowed( $types, $extension, (string) get_post_mime_type( $attachment_id ) ) ) {
				return new \WP_Error( 'kzsm_invalid_file', self::not_accepted( $types ) );
			}

			$size = MediaPresenter::file_size( $attachment_id );

			if ( $max_bytes > 0 && $size > $max_bytes ) {
				return new \WP_Error(
					'kzsm_invalid_file',
					sprintf(
						/* translators: %s: the largest file allowed, such as "2 MB". */
						__( 'That file is too large for this field. The most it takes is %s.', 'kanzoo-store-manager' ),
						size_format( $max_bytes )
					)
				);
			}
		}

		return true;
	}

	/**
	 * Whether the current user may use an attachment: be offered it, and
	 * attach it to something they are editing.
	 *
	 * WordPress's read_post decides for most of the library, and is what
	 * refuses somebody else's private upload. On its own it also refused the
	 * photos on a product nobody has published yet. WordPress gives an
	 * uploaded file the status of the post it was uploaded to, so a photo an
	 * administrator added to a draft product is as private as the draft, and
	 * reading somebody else's needs edit_others_posts, which the Store
	 * Manager role does not have. The draft could be opened but never
	 * finished: saving its gallery refused the photos already in it. Whoever
	 * may edit a product may use what was uploaded to it, so that is asked as
	 * well. A file uploaded to somebody else's unpublished page or post is
	 * still refused.
	 *
	 * @param int $attachment_id Attachment id.
	 */
	private static function may_use( int $attachment_id ): bool {
		if ( current_user_can( 'read_post', $attachment_id ) ) {
			return true;
		}

		$parent = (int) wp_get_post_parent_id( $attachment_id );

		// A variation is edited as part of its product.
		if ( $parent > 0 && 'product_variation' === get_post_type( $parent ) ) {
			$parent = (int) wp_get_post_parent_id( $parent );
		}

		return $parent > 0 && 'product' === get_post_type( $parent ) && Permissions::can( 'products.edit', $parent );
	}

	/**
	 * Why a file of the wrong kind was refused, naming the kinds that are not.
	 *
	 * @param array<string, string> $types From allowed_types().
	 */
	public static function not_accepted( array $types ): string {
		$extensions = array();

		foreach ( array_keys( $types ) as $pattern ) {
			$extensions[] = strtoupper( explode( '|', (string) $pattern )[0] );
		}

		// A short list helps; the whole of a site's list would not.
		if ( array() === $extensions || count( $extensions ) > 8 ) {
			return __( 'That kind of file cannot be added here.', 'kanzoo-store-manager' );
		}

		return sprintf(
			/* translators: %s: the kinds of file accepted, such as "PDF, DOCX". */
			__( 'That kind of file cannot be added here. It takes %s.', 'kanzoo-store-manager' ),
			implode( ', ', $extensions )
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

			// Covers a private upload belonging to somebody else.
			if ( ! self::may_use( $attachment_id ) ) {
				return new \WP_Error(
					'kzsm_invalid_image',
					__( 'One of those images is not available to you.', 'kanzoo-store-manager' )
				);
			}
		}

		return true;
	}
}
