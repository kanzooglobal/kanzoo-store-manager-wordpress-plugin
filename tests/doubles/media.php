<?php
/**
 * WordPress media library test doubles.
 *
 * Attachments live in WC_Test_State::$attachments as `[id => mime]`, which is
 * all most tests need. What a file-handling test needs besides — a title, a
 * file on disk, who uploaded it, how large it is — is kept here, together with
 * the site's upload settings and the one upload a test hands in.
 *
 * The functions follow WordPress where the plugin's behaviour depends on
 * them: get_allowed_mime_types() drops executables always and HTML and
 * scripts for anybody without unfiltered_html, wp_check_filetype_and_ext()
 * judges by the file's real type when a test says what that is, and
 * media_handle_upload() refuses a type that is not in the list it is given.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

/**
 * The media state the doubles read and write.
 */
final class WP_Media_Test_State { // phpcs:ignore

	/**
	 * Details per attachment id: `title`, `file`, `author`, `size`.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public static array $details = array();

	/**
	 * Posts that are neither products nor attachments, such as a page or a
	 * blog post a file was uploaded to: `type`, `status`, `author`.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public static array $posts = array();

	/**
	 * Types a plugin on the site has added to the allowed list.
	 *
	 * @var array<string, string>
	 */
	public static array $extra_mimes = array();

	/**
	 * What a file really is, by file name, whatever its name claims.
	 *
	 * @var array<string, string>
	 */
	public static array $real_types = array();

	/**
	 * The largest upload the server accepts, in bytes.
	 *
	 * @var int
	 */
	public static int $max_upload = 8388608;

	/**
	 * When set, the next upload fails with this message.
	 *
	 * @var string
	 */
	public static string $fail_upload = '';

	/**
	 * Whether media_handle_upload() was reached.
	 *
	 * @var int
	 */
	public static int $handled = 0;

	/**
	 * Forget everything between tests.
	 */
	public static function reset(): void {
		self::$details     = array();
		self::$posts       = array();
		self::$extra_mimes = array();
		self::$real_types  = array();
		self::$max_upload  = 8388608;
		self::$fail_upload = '';
		self::$handled     = 0;
	}

	/**
	 * Add an attachment to the library.
	 *
	 * @param int                  $id      Attachment id.
	 * @param string               $mime    Mime type.
	 * @param array<string, mixed> $details `title`, `file`, `author`, `size`,
	 *                                      and `parent`, the post it was
	 *                                      uploaded to.
	 */
	public static function add( int $id, string $mime, array $details = array() ): void {
		\WC_Test_State::$attachments[ $id ] = $mime;
		self::$details[ $id ]               = $details;
	}
}

if ( ! function_exists( 'get_the_title' ) ) {
	/**
	 * A post's title.
	 *
	 * @param int $id Post id.
	 */
	function get_the_title( $id = 0 ): string {
		return (string) ( WP_Media_Test_State::$details[ (int) $id ]['title'] ?? 'Attachment ' . (int) $id );
	}
}

if ( ! function_exists( 'get_attached_file' ) ) {
	/**
	 * The path of an attachment's file.
	 *
	 * @param int $id Attachment id.
	 *
	 * @return string|false
	 */
	function get_attached_file( $id ) {
		if ( ! isset( \WC_Test_State::$attachments[ (int) $id ] ) ) {
			return false;
		}

		return (string) ( WP_Media_Test_State::$details[ (int) $id ]['file'] ?? '/uploads/2026/09/attachment-' . (int) $id . '.jpg' );
	}
}

if ( ! function_exists( 'wp_basename' ) ) {
	/**
	 * The last part of a path.
	 *
	 * @param string $path   Path.
	 * @param string $suffix Suffix to remove.
	 */
	function wp_basename( $path, $suffix = '' ): string {
		return basename( (string) $path, (string) $suffix );
	}
}

if ( ! function_exists( 'get_post_time' ) ) {
	/**
	 * When a post was published.
	 *
	 * @param string $format Date format.
	 * @param bool   $gmt    Whether in UTC.
	 * @param int    $id     Post id.
	 */
	function get_post_time( $format = 'U', $gmt = false, $id = 0 ): string {
		return '2026-09-01T09:00:00+00:00';
	}
}

if ( ! function_exists( 'wp_get_attachment_url' ) ) {
	/**
	 * The address of an attachment's file.
	 *
	 * @param int $id Attachment id.
	 *
	 * @return string|false
	 */
	function wp_get_attachment_url( $id ) {
		$file = get_attached_file( $id );

		return false === $file ? false : 'https://example.test/wp-content/uploads/' . basename( $file );
	}
}

if ( ! function_exists( 'wp_get_attachment_metadata' ) ) {
	/**
	 * An attachment's metadata; since WordPress 6.0 it records the file size.
	 *
	 * @param int $id Attachment id.
	 *
	 * @return array<string, mixed>|false
	 */
	function wp_get_attachment_metadata( $id ) {
		$size = WP_Media_Test_State::$details[ (int) $id ]['size'] ?? null;

		return null === $size ? false : array( 'filesize' => (int) $size );
	}
}

if ( ! function_exists( 'get_post_field' ) ) {
	/**
	 * One field of a post.
	 *
	 * @param string $field Field name.
	 * @param int    $id    Post id.
	 *
	 * @return mixed
	 */
	function get_post_field( $field, $id = 0 ) {
		if ( 'post_author' === $field ) {
			return (string) ( WP_Media_Test_State::$details[ (int) $id ]['author'] ?? '0' );
		}

		return '';
	}
}

if ( ! function_exists( 'wp_get_post_parent_id' ) ) {
	/**
	 * The post a post belongs to: the one an attachment was uploaded to, or a
	 * variation's product.
	 *
	 * @param int $id Post id.
	 *
	 * @return int|false Zero for none, false for a post that does not exist.
	 */
	function wp_get_post_parent_id( $id = 0 ) {
		$id = (int) $id;

		if ( isset( \WC_Test_State::$attachments[ $id ] ) ) {
			return (int) ( WP_Media_Test_State::$details[ $id ]['parent'] ?? 0 );
		}

		if ( isset( \WC_Test_State::$products[ $id ] ) ) {
			return (int) \WC_Test_State::$products[ $id ]->get( 'parent_id' );
		}

		return isset( WP_Media_Test_State::$posts[ $id ] ) ? 0 : false;
	}
}

if ( ! function_exists( 'wp_test_read_post_needs' ) ) {
	/**
	 * What WordPress asks of somebody before they may read an attachment,
	 * when it is more than being signed in.
	 *
	 * An attachment has no status of its own: get_post_status() gives it the
	 * status of the post it was uploaded to, and one uploaded to nothing, or
	 * to a post that is gone, counts as published. For a status that is not
	 * public, map_meta_cap() lets the file's own uploader read it, asks
	 * anybody else for read_private_posts when the post is private, and
	 * otherwise maps to edit_post on the attachment, which for somebody
	 * else's upload is edit_others_posts.
	 *
	 * @param int $id Post id.
	 *
	 * @return string|null The capability needed, or null when the ordinary
	 *                     allow-list decides: the post is not an attachment,
	 *                     is public, or is the person's own upload.
	 */
	function wp_test_read_post_needs( int $id ): ?string {
		if ( ! isset( \WC_Test_State::$attachments[ $id ] ) ) {
			return null;
		}

		$parent = (int) ( WP_Media_Test_State::$details[ $id ]['parent'] ?? 0 );
		$status = 'publish';

		if ( isset( WP_Media_Test_State::$posts[ $parent ] ) ) {
			$status = (string) WP_Media_Test_State::$posts[ $parent ]['status'];
		} elseif ( isset( \WC_Test_State::$products[ $parent ] ) ) {
			$status = (string) \WC_Test_State::$products[ $parent ]->get( 'status' );
		}

		if ( 'publish' === $status || (int) get_post_field( 'post_author', $id ) === get_current_user_id() ) {
			return null;
		}

		return 'private' === $status ? 'read_private_posts' : 'edit_others_posts';
	}
}

if ( ! function_exists( 'get_current_user_id' ) ) {
	/**
	 * The signed-in user's id.
	 */
	function get_current_user_id(): int {
		return wp_get_current_user()->ID;
	}
}

if ( ! function_exists( 'wp_mime_type_icon' ) ) {
	/**
	 * The icon WordPress shows for a kind of file.
	 *
	 * @param mixed $mime Mime type or attachment id.
	 *
	 * @return string|false
	 */
	function wp_mime_type_icon( $mime = 0 ) {
		return 'https://example.test/wp-includes/images/media/document.png';
	}
}

if ( ! function_exists( 'size_format' ) ) {
	/**
	 * A number of bytes in the largest unit that fits, as WordPress writes it.
	 *
	 * @param int|string $bytes    Number of bytes.
	 * @param int        $decimals Decimal places.
	 *
	 * @return string|false
	 */
	function size_format( $bytes, $decimals = 0 ) {
		$units = array(
			'GB' => 1073741824,
			'MB' => 1048576,
			'KB' => 1024,
			'B'  => 1,
		);

		if ( 0 === (int) $bytes ) {
			return number_format_i18n( 0, $decimals ) . ' B';
		}

		foreach ( $units as $unit => $size ) {
			if ( (float) $bytes >= $size ) {
				return number_format_i18n( $bytes / $size, $decimals ) . ' ' . $unit;
			}
		}

		return false;
	}
}

if ( ! function_exists( 'wp_convert_hr_to_bytes' ) ) {
	/**
	 * A php.ini size such as "8M" in bytes, as WordPress reads one.
	 *
	 * @param string $value Size.
	 */
	function wp_convert_hr_to_bytes( $value ): int {
		$value = strtolower( trim( (string) $value ) );
		$bytes = (int) $value;

		if ( false !== strpos( $value, 'g' ) ) {
			$bytes *= 1073741824;
		} elseif ( false !== strpos( $value, 'm' ) ) {
			$bytes *= 1048576;
		} elseif ( false !== strpos( $value, 'k' ) ) {
			$bytes *= 1024;
		}

		return min( $bytes, PHP_INT_MAX );
	}
}

if ( ! function_exists( 'wp_max_upload_size' ) ) {
	/**
	 * The largest upload the server accepts.
	 */
	function wp_max_upload_size(): int {
		return WP_Media_Test_State::$max_upload;
	}
}

if ( ! function_exists( 'get_allowed_mime_types' ) ) {
	/**
	 * The file types this site accepts, as WordPress decides them.
	 *
	 * The core list, less executables and Flash for everybody and less HTML
	 * and JavaScript for anybody without unfiltered_html, plus whatever a
	 * plugin added.
	 *
	 * @return array<string, string>
	 */
	function get_allowed_mime_types(): array {
		$types = array(
			'jpg|jpeg|jpe'                 => 'image/jpeg',
			'gif'                          => 'image/gif',
			'png'                          => 'image/png',
			'webp'                         => 'image/webp',
			'mp4|m4v'                      => 'video/mp4',
			'txt|asc|c|cc|h|srt'           => 'text/plain',
			'csv'                          => 'text/csv',
			'css'                          => 'text/css',
			'htm|html'                     => 'text/html',
			'dfxp'                         => 'application/ttaf+xml',
			'mp3|m4a|m4b'                  => 'audio/mpeg',
			'rtf'                          => 'application/rtf',
			'js'                           => 'application/javascript',
			'pdf'                          => 'application/pdf',
			'class'                        => 'application/java',
			'zip'                          => 'application/zip',
			'swf'                          => 'application/x-shockwave-flash',
			'exe'                          => 'application/x-msdownload',
			'doc'                          => 'application/msword',
			'docx'                         => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			'xlsx'                         => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			'odt'                          => 'application/vnd.oasis.opendocument.text',
		);

		unset( $types['swf'], $types['exe'] );

		if ( ! current_user_can( 'unfiltered_html' ) ) {
			unset( $types['htm|html'], $types['js'] );
		}

		return array_merge( $types, WP_Media_Test_State::$extra_mimes );
	}
}

if ( ! function_exists( 'wp_check_filetype_and_ext' ) ) {
	/**
	 * A file's extension and type, if the list allows it.
	 *
	 * Judged by the name, unless the test says what the file really is, in
	 * which case a real type the list does not allow for that name fails the
	 * check the way WordPress's content sniffing does.
	 *
	 * @param string                $file     Path.
	 * @param string                $filename Name.
	 * @param array<string, string> $mimes    Allowed types.
	 *
	 * @return array{ext: string|false, type: string|false, proper_filename: string|false}
	 */
	function wp_check_filetype_and_ext( $file, $filename, $mimes = null ): array {
		$extension = strtolower( (string) pathinfo( (string) $filename, PATHINFO_EXTENSION ) );
		$found     = array(
			'ext'             => false,
			'type'            => false,
			'proper_filename' => false,
		);

		foreach ( (array) $mimes as $pattern => $type ) {
			if ( in_array( $extension, explode( '|', (string) $pattern ), true ) ) {
				$found['ext']  = $extension;
				$found['type'] = $type;
				break;
			}
		}

		$real = WP_Media_Test_State::$real_types[ (string) $filename ] ?? null;

		if ( null !== $real && false !== $found['type'] && $real !== $found['type'] ) {
			$found['ext']  = false;
			$found['type'] = false;
		}

		return $found;
	}
}

if ( ! function_exists( 'media_handle_upload' ) ) {
	/**
	 * Store an upload from $_FILES as an attachment.
	 *
	 * @param string               $file_id   Key in $_FILES.
	 * @param int                  $post_id   Parent post.
	 * @param array<string, mixed> $post_data Attachment fields.
	 * @param array<string, mixed> $overrides Upload overrides, including `mimes`.
	 *
	 * @return int|WP_Error
	 */
	function media_handle_upload( $file_id, $post_id, $post_data = array(), $overrides = array() ) {
		++WP_Media_Test_State::$handled;

		$file = $_FILES[ $file_id ] ?? array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput

		if ( '' !== WP_Media_Test_State::$fail_upload ) {
			return new WP_Error( 'upload_error', WP_Media_Test_State::$fail_upload );
		}

		$checked = wp_check_filetype_and_ext( (string) ( $file['tmp_name'] ?? '' ), (string) ( $file['name'] ?? '' ), $overrides['mimes'] ?? get_allowed_mime_types() );

		if ( false === $checked['type'] ) {
			return new WP_Error( 'upload_error', 'Sorry, you are not allowed to upload this file type.' );
		}

		$id = \WC_Test_State::$next_id++;

		WP_Media_Test_State::add(
			$id,
			(string) $checked['type'],
			array(
				'title'  => (string) pathinfo( (string) $file['name'], PATHINFO_FILENAME ),
				'file'   => '/uploads/2026/09/' . (string) $file['name'],
				'author' => get_current_user_id(),
				'size'   => (int) ( $file['size'] ?? 0 ),
			)
		);

		return $id;
	}
}

if ( ! class_exists( 'KZSM_Test_Attachment_Query' ) ) {
	/**
	 * A query over the media library, and nothing else.
	 *
	 * The WP_Query double in doubles/database.php hands attachment queries
	 * here, because the media library is not in its database. Asked for
	 * anything else this says so rather than returning an answer nobody
	 * checked. Mime types match as WordPress matches them: `image` means any
	 * image, `image/png` exactly that, and a list means any of them.
	 */
	class KZSM_Test_Attachment_Query { // phpcs:ignore

		/**
		 * Matching posts on the requested page.
		 *
		 * @var array<int, object>
		 */
		public array $posts = array();

		/**
		 * Matching posts on every page.
		 *
		 * @var int
		 */
		public int $found_posts = 0;

		/**
		 * Run the query.
		 *
		 * @param array<string, mixed> $args Query arguments.
		 *
		 * @throws \LogicException When asked for anything but attachments.
		 */
		public function __construct( array $args = array() ) {
			if ( 'attachment' !== ( $args['post_type'] ?? '' ) ) {
				throw new \LogicException( 'The WP_Query double only queries attachments.' );
			}

			$types   = (array) ( $args['post_mime_type'] ?? array() );
			$author  = isset( $args['author'] ) ? (int) $args['author'] : 0;
			$search  = strtolower( (string) ( $args['s'] ?? '' ) );
			$matched = array();

			foreach ( \WC_Test_State::$attachments as $id => $mime ) {
				$fits = array() === $types;

				foreach ( $types as $type ) {
					$fits = $fits || $mime === $type || ( false === strpos( (string) $type, '/' ) && 0 === strpos( $mime, $type . '/' ) );
				}

				if ( ! $fits || ( $author > 0 && (int) get_post_field( 'post_author', $id ) !== $author ) ) {
					continue;
				}

				if ( '' !== $search && false === strpos( strtolower( get_the_title( $id ) ), $search ) ) {
					continue;
				}

				$matched[] = $id;
			}

			rsort( $matched );

			$per_page = max( 1, (int) ( $args['posts_per_page'] ?? 10 ) );
			$page     = max( 1, (int) ( $args['paged'] ?? 1 ) );

			$this->found_posts = count( $matched );
			$this->posts       = array_map(
				static function ( int $id ): object {
					return (object) array( 'ID' => $id );
				},
				array_slice( $matched, ( $page - 1 ) * $per_page, $per_page )
			);
		}
	}
}
