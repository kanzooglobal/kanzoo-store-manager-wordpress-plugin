<?php
/**
 * File fields, and uploading files for them.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Fields\FieldSanitizer;
use Kanzoo\StoreManager\Fields\FieldValues;
use Kanzoo\StoreManager\Fields\FieldRegistry;
use Kanzoo\StoreManager\Integrations\Acf\AcfFieldProvider;
use Kanzoo\StoreManager\Media\MediaController;
use Kanzoo\StoreManager\Media\MediaLibrary;
use Kanzoo\StoreManager\Media\MediaPresenter;
use Kanzoo\StoreManager\Media\MediaUploader;
use Kanzoo\StoreManager\Settings;
use PHPUnit\Framework\TestCase;
use WC_Test_State;
use WP_Media_Test_State;

/**
 * A file field used to be offered and then drawn as a text box holding a
 * number, and the check behind it accepted only photos, so a care sheet or a
 * manual could never be attached. Now a file field takes a file — any type the
 * site accepts, less anything a browser or a server could run from the shop's
 * own address — and the upload behind it says what actually went wrong.
 */
final class FileFieldsTest extends TestCase {

	/**
	 * A library with a PDF, a web page and a photo in it.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();
		Settings::flush();
		\ACF_Test_State::reset();

		WP_Media_Test_State::add(
			401,
			'application/pdf',
			array(
				'title' => 'Care sheet',
				'file'  => '/uploads/2026/09/care-sheet.pdf',
				'size'  => 120000,
			)
		);
		WP_Media_Test_State::add( 402, 'text/html', array( 'file' => '/uploads/2026/09/page.html' ) );
		WP_Media_Test_State::add( 403, 'image/jpeg', array( 'file' => '/uploads/2026/09/mug.jpg' ) );
		WP_Media_Test_State::add(
			404,
			'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			array( 'file' => '/uploads/2026/09/manual.docx' )
		);

		$_FILES = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * Clear the uploads a test made.
	 */
	protected function tearDown(): void {
		$_FILES = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		Settings::flush();

		parent::tearDown();
	}

	/**
	 * The extensions a list of types covers.
	 *
	 * @param array<string, string> $types From allowed_types().
	 *
	 * @return array<int, string>
	 */
	private function extensions( array $types ): array {
		return explode( '|', implode( '|', array_keys( $types ) ) );
	}

	/**
	 * A file field takes documents, and never anything that could run.
	 *
	 * Even an administrator, whom WordPress lets upload a web page, and even
	 * on a site where a plugin allowed SVG drawings or PHP: a file in the
	 * uploads directory is served from the shop's own address.
	 */
	public function test_files_are_the_sites_types_less_anything_that_could_run(): void {
		$GLOBALS['kzsm_test_caps'][]      = 'unfiltered_html';
		WP_Media_Test_State::$extra_mimes = array(
			'svg' => 'image/svg+xml',
			'php' => 'application/x-php',
			'xml' => 'application/xml',
		);

		$files = $this->extensions( MediaLibrary::allowed_types( MediaLibrary::KIND_FILE ) );

		foreach ( array( 'pdf', 'docx', 'zip', 'jpg', 'csv' ) as $wanted ) {
			$this->assertContains( $wanted, $files );
		}

		foreach ( array( 'html', 'htm', 'js', 'svg', 'php', 'xml', 'exe', 'swf', 'class', 'dfxp' ) as $refused ) {
			$this->assertNotContains( $refused, $files, $refused . ' could run from the shop’s address.' );
		}

		$images = $this->extensions( MediaLibrary::allowed_types( MediaLibrary::KIND_IMAGE ) );

		$this->assertContains( 'png', $images );
		$this->assertNotContains( 'pdf', $images );
		$this->assertNotContains( 'svg', $images, 'A drawing can carry a script, even when it is called an image.' );
	}

	/**
	 * A field that takes only some types can only take types away.
	 */
	public function test_a_fields_own_types_narrow_the_list(): void {
		$this->assertSame( array( 'pdf' => 'application/pdf' ), MediaLibrary::allowed_types( MediaLibrary::KIND_FILE, array( '.PDF' ) ) );
		$this->assertSame( array(), MediaLibrary::allowed_types( MediaLibrary::KIND_FILE, array( 'php', 'html' ) ), 'A field cannot allow what the site refuses.' );
	}

	/**
	 * A file is checked for being there, readable, of a kind and small enough.
	 */
	public function test_a_chosen_file_is_checked(): void {
		$library = new MediaLibrary( new MediaPresenter() );
		$any     = MediaLibrary::allowed_types( MediaLibrary::KIND_FILE );
		$pdf     = MediaLibrary::allowed_types( MediaLibrary::KIND_FILE, array( 'pdf' ) );

		$this->assertTrue( $library->validate_file_ids( array( 401 ), $any ) );
		$this->assertTrue( $library->validate_file_ids( array( 403 ), $any ), 'A photo is a file too.' );
		$this->assertInstanceOf( \WP_Error::class, $library->validate_file_ids( array( 402 ), $any ), 'A web page is never accepted.' );

		$wrong = $library->validate_file_ids( array( 404 ), $pdf );

		$this->assertInstanceOf( \WP_Error::class, $wrong );
		$this->assertSame( 'That kind of file cannot be added here. It takes PDF.', $wrong->get_error_message() );

		$large = $library->validate_file_ids( array( 401 ), $pdf, 100000 );

		$this->assertInstanceOf( \WP_Error::class, $large );
		$this->assertStringContainsString( '98 KB', $large->get_error_message() );
		$this->assertTrue( $library->validate_file_ids( array( 401 ), $pdf, 200000 ) );

		$this->assertInstanceOf( \WP_Error::class, $library->validate_file_ids( array( 499 ), $any ), 'Not in the library.' );

		$GLOBALS['kzsm_test_object_caps']['read_post'][401] = false;

		$this->assertSame( 'That file is not available to you.', $library->validate_file_ids( array( 401 ), $any )->get_error_message() );
	}

	/**
	 * An ACF file field's own types and largest size carry across.
	 */
	public function test_an_acf_file_fields_limits_carry_across(): void {
		\ACF_Test_State::$groups     = array(
			array(
				'key'      => 'group_docs',
				'title'    => 'Documents',
				'location' => array(
					array(
						array(
							'param' => 'post_type',
							'value' => 'product',
						),
					),
				),
				'fields'   => array(
					array(
						'key'        => 'field_care',
						'name'       => 'care_sheet',
						'label'      => 'Care sheet',
						'type'       => 'file',
						'mime_types' => 'pdf, .DOCX',
						'max_size'   => 2,
					),
					array(
						'key'      => 'field_manual',
						'name'     => 'manual',
						'label'    => 'Manual',
						'type'     => 'file',
						'max_size' => '500 KB',
					),
				),
			),
		);
		\ACF_Test_State::$post_types = array( 2219 => 'product' );

		list( $care, $manual ) = ( new AcfFieldProvider() )->get_fields( 2219 );

		$this->assertSame(
			array(
				'mimeTypes' => array( 'pdf', 'docx' ),
				'maxSize'   => 2097152,
			),
			$care->get( 'validation' )
		);
		$this->assertSame( array( 'maxSize' => 512000 ), $manual->get( 'validation' ) );

		$sanitizer = new FieldSanitizer();

		$this->assertSame( '', $sanitizer->validate( $care, 401 ) );
		$this->assertSame( '', $sanitizer->validate( $care, 404 ) );
		$this->assertNotSame( '', $sanitizer->validate( $care, 403 ), 'A photo is not a PDF or a Word file.' );
		$this->assertSame( 401, $sanitizer->sanitize( $care, '401' ) );
	}

	/**
	 * A file is presented by name, kind and size, never as a number.
	 */
	public function test_a_file_is_presented_by_name_kind_and_size(): void {
		$record = ( new MediaPresenter() )->file( 401 );

		$this->assertSame( 'care-sheet.pdf', $record['filename'] );
		$this->assertSame( 'PDF file', $record['typeLabel'] );
		$this->assertSame( 120000, $record['size'] );
		$this->assertSame( '117 KB', $record['sizeLabel'] );
		$this->assertSame( 'https://example.test/wp-content/uploads/care-sheet.pdf', $record['url'] );
		$this->assertNotSame( '', $record['icon'] );
		$this->assertFalse( $record['isImage'] );

		$media = ( new FieldValues( new FieldRegistry() ) )->media_for(
			array(
				'care'  => 401,
				'gone'  => 499,
				'empty' => '',
			),
			array(
				array(
					'key'  => 'care',
					'type' => 'file',
				),
				array(
					'key'  => 'gone',
					'type' => 'file',
				),
				array(
					'key'  => 'empty',
					'type' => 'file',
				),
			)
		);

		$this->assertSame( 'care-sheet.pdf', $media['care']['filename'] );
		$this->assertTrue( $media['gone']['missing'] );
		$this->assertNull( $media['empty'] );
	}

	/**
	 * An upload as PHP hands it over.
	 *
	 * @param string $name  File name.
	 * @param int    $size  Size in bytes.
	 * @param int    $error PHP's upload error code.
	 *
	 * @return array<string, mixed>
	 */
	private function upload( string $name, int $size = 1000, int $error = UPLOAD_ERR_OK ): array {
		$file = array(
			'name'     => $name,
			'type'     => 'application/octet-stream',
			'tmp_name' => '/tmp/php' . md5( $name ),
			'error'    => $error,
			'size'     => $size,
		);

		$_FILES['file'] = $file; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		return $file;
	}

	/**
	 * A document is uploaded and comes back as a file.
	 */
	public function test_a_document_is_uploaded_as_a_file(): void {
		$result = ( new MediaUploader( new MediaPresenter() ) )->handle( $this->upload( 'washing.pdf', 2048 ), '', MediaLibrary::KIND_FILE, array( 'pdf' ) );

		$this->assertIsArray( $result );
		$this->assertSame( 'washing.pdf', $result['filename'] );
		$this->assertSame( 'PDF file', $result['typeLabel'] );
	}

	/**
	 * Something that could run is refused before WordPress is handed it.
	 */
	public function test_a_file_that_could_run_is_refused_before_it_is_stored(): void {
		$uploader = new MediaUploader( new MediaPresenter() );

		foreach ( array( 'shell.php', 'page.html', 'drawing.svg', 'script.js' ) as $name ) {
			$result = $uploader->handle( $this->upload( $name ), '', MediaLibrary::KIND_FILE );

			$this->assertInstanceOf( \WP_Error::class, $result, $name );
			$this->assertSame( 'That kind of file cannot be added here.', $result->get_error_message(), $name );
		}

		$this->assertSame( 0, WP_Media_Test_State::$handled, 'None of them reached the uploads directory.' );

		$renamed = 'invoice.pdf';

		WP_Media_Test_State::$real_types[ $renamed ] = 'text/html';

		$this->assertInstanceOf( \WP_Error::class, $uploader->handle( $this->upload( $renamed ), '', MediaLibrary::KIND_FILE ), 'A web page renamed to .pdf is judged by what it is.' );
	}

	/**
	 * A photo upload still takes photos only.
	 */
	public function test_a_photo_upload_takes_photos_only(): void {
		$result = ( new MediaUploader( new MediaPresenter() ) )->handle( $this->upload( 'manual.pdf' ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'That file is not an image this store accepts. Try a JPEG, PNG or WebP.', $result->get_error_message() );
	}

	/**
	 * A file too large says it is too large, and how large may be sent.
	 *
	 * Every failure used to be reported as "not an image", because WordPress
	 * gives all of them the same error code.
	 */
	public function test_a_file_too_large_is_called_too_large(): void {
		$uploader = new MediaUploader( new MediaPresenter() );

		$refused_by_php = $uploader->handle( $this->upload( 'mug.jpg', 0, UPLOAD_ERR_INI_SIZE ) );

		$this->assertSame( 'That image is too large. The most this store accepts is 8 MB.', $refused_by_php->get_error_message() );

		$too_big = $uploader->handle( $this->upload( 'mug.jpg', 9000000 ) );

		$this->assertSame( 'That image is too large. The most this store accepts is 8 MB.', $too_big->get_error_message() );

		$for_field = $uploader->handle( $this->upload( 'washing.pdf', 3000000 ), '', MediaLibrary::KIND_FILE, array( 'pdf' ), 2097152 );

		$this->assertSame( 'That file is too large. The most that can be added here is 2 MB.', $for_field->get_error_message() );
		$this->assertSame( 0, WP_Media_Test_State::$handled );
	}

	/**
	 * An upload PHP threw away for being too large is called too large.
	 *
	 * Above post_max_size PHP keeps neither the file nor any other part of
	 * the form, so the request looks as if nothing was chosen. Answered "No
	 * file was received", the person chose the same file again and got the
	 * same answer, never a word about its size.
	 */
	public function test_an_upload_php_threw_away_is_called_too_large(): void {
		$limit = wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) );

		if ( $limit <= 0 ) {
			$this->markTestSkipped( 'This PHP sets no post_max_size, so it throws no upload away.' );
		}

		$presenter  = new MediaPresenter();
		$controller = new MediaController( new MediaLibrary( $presenter ), new MediaUploader( $presenter ) );
		$request    = new \WP_REST_Request( 'POST' );

		$request->set_header( 'Content-Length', (string) ( $limit + 1 ) );

		$refused = $controller->upload_media( $request );

		$this->assertSame( 'kzsm_upload_too_large', $refused->get_error_code() );
		$this->assertSame( 'That file is too large. The most this store accepts is 8 MB.', $refused->get_error_message() );

		// A request that really carried no file is still told so.
		$request->set_header( 'Content-Length', '180' );

		$this->assertSame( 'kzsm_no_file', $controller->upload_media( $request )->get_error_code() );
	}

	/**
	 * A failure WordPress reports is told apart, not called the wrong type.
	 */
	public function test_a_failure_in_wordpress_is_not_called_the_wrong_type(): void {
		$uploader = new MediaUploader( new MediaPresenter() );

		WP_Media_Test_State::$fail_upload = 'The uploaded file could not be moved to wp-content/uploads/2026/09.';

		$this->assertSame( 'That image could not be saved. Please try again.', $uploader->handle( $this->upload( 'mug.jpg' ) )->get_error_message() );

		WP_Media_Test_State::$fail_upload = 'The uploaded file exceeds the upload_max_filesize directive in php.ini.';

		$this->assertSame( 'That image is too large. The most this store accepts is 8 MB.', $uploader->handle( $this->upload( 'mug.jpg' ) )->get_error_message() );

		WP_Media_Test_State::$fail_upload = '';

		$this->assertSame( 'No file was received. Please choose a file and try again.', $uploader->handle( $this->upload( '', 0, UPLOAD_ERR_NO_FILE ) )->get_error_message() );
	}

	/**
	 * The endpoint passes the kind on, and knows only two.
	 */
	public function test_the_endpoint_passes_on_the_kind_it_was_asked_for(): void {
		$presenter  = new MediaPresenter();
		$controller = new MediaController( new MediaLibrary( $presenter ), new MediaUploader( $presenter ) );

		$request = new \WP_REST_Request( 'POST' );

		$request->set_file_params( array( 'file' => $this->upload( 'washing.pdf' ) ) );
		$request->set_param( 'kind', 'file' );
		$request->set_param( 'types', 'pdf, docx' );

		$response = $controller->upload_media( $request );

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( 'washing.pdf', $response->get_data()['data']['filename'] );

		$request->set_param( 'kind', 'anything' );

		$refused = $controller->upload_media( $request );

		$this->assertSame( 400, $refused->get_error_data()['status'] ?? 0, 'An unknown kind is a photo, and a PDF is not one.' );

		// Somebody who edits every product sees every file, as with photos.
		$GLOBALS['kzsm_test_caps'][] = 'edit_others_products';

		$listing = new \WP_REST_Request( 'GET' );

		$listing->set_param( 'kind', 'file' );
		$listing->set_param( 'types', 'pdf' );
		$listing->set_param( 'page', 1 );
		$listing->set_param( 'per_page', 24 );

		$ids = array_column( $controller->list_media( $listing )->get_data()['data'], 'id' );

		$this->assertContains( 401, $ids );
		$this->assertNotContains( 402, $ids );
		$this->assertNotContains( 403, $ids, 'The field takes PDFs only.' );
		$this->assertNotContains( 404, $ids, 'The field takes PDFs only.' );
	}

	/**
	 * A file field that takes pictures lists the pictures it takes.
	 *
	 * A field for a logo or a size chart accepts a JPEG, from an upload and
	 * on the save, and a file field has no photo picker. Leaving images out
	 * of the file picker made such a field's own upload impossible to choose
	 * again, and the picker said there were no files yet straight after it.
	 */
	public function test_a_file_field_lists_the_pictures_it_takes(): void {
		$GLOBALS['kzsm_test_caps'][] = 'edit_others_products';

		$library = new MediaLibrary( new MediaPresenter() );

		$pictures = array_column(
			$library->run(
				array(
					'kind'  => MediaLibrary::KIND_FILE,
					'types' => array( 'jpg', 'png' ),
				)
			)['items'],
			'id'
		);

		$this->assertSame( array( 403 ), $pictures );
		$this->assertTrue( $library->validate_file_ids( $pictures, MediaLibrary::allowed_types( MediaLibrary::KIND_FILE, array( 'jpg', 'png' ) ) ), 'What is listed is what the save accepts.' );

		$anything = array_column( $library->run( array( 'kind' => MediaLibrary::KIND_FILE ) )['items'], 'id' );

		sort( $anything );

		$this->assertSame( array( 401, 403, 404 ), $anything, 'A field that takes any file lists pictures too, and never a web page.' );

		$refused = $library->run(
			array(
				'kind'  => MediaLibrary::KIND_FILE,
				'types' => array( 'php' ),
			)
		);

		$this->assertSame( array(), $refused['items'], 'A field whose only type the site refuses lists nothing, not everything.' );
	}
}
