<?php
/**
 * ACF custom fields on a real store, with real ACF.
 *
 * Run in three stages, each its own process, because each is its own page
 * load on a real site: the plugin works out a product's fields once per
 * request, as it should.
 *
 *   wp eval-file acf.php setup    An administrator's field group, and a product.
 *   wp eval-file acf.php before   Nothing is shown before approval. Then approve.
 *   wp eval-file acf.php after    What approval shows, saves, refuses and hides.
 *
 * @package Kanzoo\StoreManager
 */

// No strict_types: WP-CLI's eval-file runs this through eval().

require dirname( __DIR__ ) . '/harness.php';

use Kanzoo\StoreManager\Tests\Integration\Harness as H;

$kzsm_stage = (string) ( $args[0] ?? '' );

H::begin( "acf ({$kzsm_stage})" );

$manager = H::manager();

if ( 'setup' === $kzsm_stage ) {
	$group = acf_import_field_group(
		array(
			'key'      => 'group_it_details',
			'title'    => 'Product details',
			'location' => array(
				array(
					array(
						'param'    => 'post_type',
						'operator' => '==',
						'value'    => 'product',
					),
				),
			),
			'fields'   => array(
				array(
					'key'       => 'field_it_sub',
					'name'      => 'sub_title',
					'label'     => 'Sub-title',
					'type'      => 'text',
					'maxlength' => 60,
				),
				array(
					'key'   => 'field_it_care',
					'name'  => 'care',
					'label' => 'Care',
					'type'  => 'textarea',
				),
				array(
					'key'   => 'field_it_story',
					'name'  => 'story',
					'label' => 'Story',
					'type'  => 'wysiwyg',
				),
				array(
					'key'     => 'field_it_material',
					'name'    => 'material',
					'label'   => 'Material',
					'type'    => 'select',
					'choices' => array(
						'oak' => 'Oak',
						'ash' => 'Ash',
					),
				),
				array(
					'key'   => 'field_it_gift',
					'name'  => 'gift_wrap',
					'label' => 'Gift wrap',
					'type'  => 'true_false',
				),
				array(
					'key'               => 'field_it_engraving',
					'name'              => 'engraving',
					'label'             => 'Engraving',
					'type'              => 'text',
					'conditional_logic' => array(
						array(
							array(
								'field'    => 'field_it_gift',
								'operator' => '==',
								'value'    => '1',
							),
						),
					),
				),
				array(
					'key'   => 'field_it_launch',
					'name'  => 'launch_date',
					'label' => 'Launch date',
					'type'  => 'date_picker',
				),
				array(
					'key'   => 'field_it_weight',
					'name'  => 'weight_grams',
					'label' => 'Weight (g)',
					'type'  => 'number',
					'min'   => 0,
					'max'   => 5000,
				),
				array(
					'key'   => 'field_it_email',
					'name'  => 'maker_email',
					'label' => 'Maker email',
					'type'  => 'email',
				),
				array(
					'key'      => 'field_it_batch',
					'name'     => 'batch_code',
					'label'    => 'Batch code',
					'type'     => 'text',
					'required' => 1,
				),
				array(
					'key'   => 'field_it_password',
					'name'  => 'trade_password',
					'label' => 'Trade password',
					'type'  => 'password',
				),
				array(
					'key'   => 'field_it_link',
					'name'  => 'buy_link',
					'label' => 'Buy link',
					'type'  => 'link',
				),
				array(
					'key'       => 'field_it_related',
					'name'      => 'related',
					'label'     => 'Related',
					'type'      => 'relationship',
					'post_type' => array( 'product' ),
				),
				array(
					'key'   => 'field_it_internal',
					'name'  => 'internal_note',
					'label' => 'Internal note',
					'type'  => 'text',
				),
				array(
					'key'     => 'field_it_finish',
					'name'    => 'finish',
					'label'   => 'Finish',
					'type'    => 'checkbox',
					'choices' => array(
						'matte' => 'Matte',
						'gloss' => 'Gloss',
						'oiled' => 'Oiled',
					),
				),
				array(
					'key'   => 'field_it_site',
					'name'  => 'maker_site',
					'label' => 'Maker site',
					'type'  => 'url',
				),
				array(
					'key'   => 'field_it_swatch',
					'name'  => 'swatch',
					'label' => 'Swatch',
					'type'  => 'image',
				),
				array(
					'key'   => 'field_it_photos',
					'name'  => 'extra_photos',
					'label' => 'Extra photos',
					'type'  => 'gallery',
					'max'   => 3,
				),
				array(
					'key'        => 'field_it_manual',
					'name'       => 'manual',
					'label'      => 'Manual',
					'type'       => 'file',
					'mime_types' => 'pdf',
				),
				array(
					'key'      => 'field_it_serial',
					'name'     => 'serial',
					'label'    => 'Serial',
					'type'     => 'text',
					'readonly' => 1,
				),
				array(
					'key'   => 'field_it_origin',
					'name'  => 'origin',
					'label' => 'Origin',
					'type'  => 'text',
				),
			),
		)
	);

	H::check( ! empty( $group['ID'] ), 'The field group is stored in ACF' );

	/*
	 * Field groups set up the ways a real store's are, each of which used to
	 * be approvable on the Extra fields page and then never reach the portal:
	 * one limited to the back end, one to the front end, a name the portal
	 * refuses, and a name another group already uses. None is approved until
	 * the "reach" stage, so the stages before it are untouched.
	 */
	$product_rule = array(
		'param'    => 'post_type',
		'operator' => '==',
		'value'    => 'product',
	);

	foreach ( array(
		'viewing_back'  => 'back',
		'viewing_front' => 'front',
	) as $value => $end ) {
		acf_import_field_group(
			array(
				'key'      => "group_it_{$end}",
				'title'    => "Only on the {$end} end",
				'location' => array(
					array(
						$product_rule,
						array(
							'param'    => 'current_user',
							'operator' => '==',
							'value'    => $value,
						),
					),
				),
				'fields'   => array(
					array(
						'key'   => "field_it_{$end}_note",
						'name'  => "{$end}_note",
						'label' => ucfirst( $end ) . ' note',
						'type'  => 'text',
					),
				),
			)
		);
	}

	acf_import_field_group(
		array(
			'key'      => 'group_it_naming',
			'title'    => 'Naming',
			'location' => array( array( $product_rule ) ),
			'fields'   => array(
				array(
					'key'   => 'field_it_reserved',
					'name'  => '_trade_code',
					'label' => 'Trade code',
					'type'  => 'text',
				),
				array(
					'key'   => 'field_it_sub_again',
					'name'  => 'sub_title',
					'label' => 'Tagline',
					'type'  => 'text',
				),
			),
		)
	);

	// A group whose rule never holds for a product: products have no templates.
	acf_import_field_group(
		array(
			'key'      => 'group_it_template',
			'title'    => 'Default template',
			'location' => array(
				array(
					$product_rule,
					array(
						'param'    => 'post_template',
						'operator' => '==',
						'value'    => 'default',
					),
				),
			),
			'fields'   => array(
				array(
					'key'   => 'field_it_template_note',
					'name'  => 'template_note',
					'label' => 'Template note',
					'type'  => 'text',
				),
			),
		)
	);

	// A group the theme registers only inside wp-admin, as some themes do.
	wp_mkdir_p( WPMU_PLUGIN_DIR );
	file_put_contents( // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		WPMU_PLUGIN_DIR . '/kzsm-it-admin-only-fields.php',
		"<?php\nadd_action( 'acf/init', function () {\n\tif ( ! is_admin() ) {\n\t\treturn;\n\t}\n\tacf_add_local_field_group( array( 'key' => 'group_it_admin_only', 'title' => 'Admin only', 'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'product' ) ) ), 'fields' => array( array( 'key' => 'field_it_admin_only', 'name' => 'admin_only_note', 'label' => 'Admin only note', 'type' => 'text' ) ) ) );\n} );\n"
	);

	$board = new WC_Product_Simple();
	$board->set_name( 'Oak Board' );
	$board->set_regular_price( '40' );
	$board->set_status( 'publish' );
	$board_id = $board->save();

	update_field( 'field_it_password', 'S3cret-Trade-Pass', $board_id );
	update_field( 'field_it_internal', 'Only for the owner', $board_id );
	update_field( 'field_it_material', 'ash', $board_id );
	update_field( 'field_it_batch', 'B-001', $board_id );

	// Values the portal must never touch: one it may not write, and two of
	// kinds it does not support.
	$other = new WC_Product_Simple();
	$other->set_name( 'Ash Board' );
	$other_id = $other->save();

	update_field( 'field_it_serial', 'SN-0001', $board_id );
	update_field( 'field_it_origin', 'Devon', $board_id );
	update_field(
		'field_it_link',
		array(
			'url'    => 'https://shop.example/oak',
			'title'  => 'Oak',
			'target' => '',
		),
		$board_id
	);
	update_field( 'field_it_related', array( $other_id ), $board_id );

	// Files in the library, as an administrator would have uploaded them.
	wp_set_current_user( 1 );

	$photo  = (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/photo.jpg' );
	$attach = static function ( string $name, string $contents, string $mime, int $parent_id = 0 ): int {
		$upload = wp_upload_bits( $name, null, $contents );

		return (int) wp_insert_attachment(
			array(
				'post_title'     => $name,
				'post_mime_type' => $mime,
				'post_status'    => 'inherit',
				'post_author'    => 1,
			),
			$upload['file'],
			$parent_id
		);
	};

	$draft = wp_insert_post(
		array(
			'post_title'  => 'Unpublished page',
			'post_type'   => 'page',
			'post_status' => 'draft',
			'post_author' => 1,
		)
	);

	$files = array(
		'photo_a' => $attach( 'swatch-a.jpg', $photo, 'image/jpeg' ),
		'photo_b' => $attach( 'swatch-b.jpg', $photo, 'image/jpeg' ),
		'photo_c' => $attach( 'swatch-c.jpg', $photo, 'image/jpeg' ),
		'photo_d' => $attach( 'swatch-d.jpg', $photo, 'image/jpeg' ),
		'private' => $attach( 'draft-photo.jpg', $photo, 'image/jpeg', (int) $draft ),
		'pdf'     => $attach( 'care-guide.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n", 'application/pdf' ),
		'draft'   => $attach( 'draft-guide.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n", 'application/pdf', (int) $draft ),
		'text'    => $attach( 'notes.txt', 'Plain notes', 'text/plain' ),
	);

	wp_set_current_user( 0 );

	H::check( ! in_array( 0, $files, true ), 'The library files are in place', $files );

	update_option( 'kzsm_it_acf_files', $files );
	update_option( 'kzsm_it_acf_other', $other_id );
	update_option( 'kzsm_it_acf_product', $board_id );
	H::same( 'S3cret-Trade-Pass', get_field( 'trade_password', $board_id ), 'The product has a stored password value' );
}

if ( 'before' === $kzsm_stage ) {
	$board_id = (int) get_option( 'kzsm_it_acf_product' );
	$shown    = H::rest( 'GET', "/products/{$board_id}", $manager );

	H::same( 200, $shown['status'], 'The product opens' );
	H::same( array(), $shown['data']['customFields'] ?? null, 'No ACF field is shown before an administrator approves it' );

	// An administrator approves every field but one — including the password,
	// the link and the relationship, which the settings screen never offers.
	$approvals = array();

	foreach ( array( 'sub', 'care', 'story', 'material', 'gift', 'engraving', 'launch', 'weight', 'email', 'batch', 'password', 'link', 'related', 'finish', 'site', 'swatch', 'photos', 'manual', 'serial' ) as $name ) {
		$approvals[ "acf:field_it_{$name}" ] = array( 'enabled' => true );
	}

	// Shown, but read-only: the administrator's choice, not ACF's.
	$approvals['acf:field_it_origin'] = array(
		'enabled'  => true,
		'readonly' => true,
	);

	$settings                    = (array) get_option( 'kzsm_settings', array() );
	$settings['field_approvals'] = $approvals;
	update_option( 'kzsm_settings', $settings );
}

if ( 'after' === $kzsm_stage ) {
	$board_id = (int) get_option( 'kzsm_it_acf_product' );
	$other_id = (int) get_option( 'kzsm_it_acf_other' );
	$files    = (array) get_option( 'kzsm_it_acf_files' );
	$shown    = H::rest( 'GET', "/products/{$board_id}", $manager );
	$keys     = array_map(
		static function ( array $field ): string {
			return (string) $field['key'];
		},
		(array) ( $shown['data']['customFields'] ?? array() )
	);
	$types    = array_combine( $keys, array_column( (array) $shown['data']['customFields'], 'type' ) );

	$keys_unsorted = $keys;
	sort( $keys );

	H::same(
		array( 'batch_code', 'care', 'engraving', 'extra_photos', 'finish', 'gift_wrap', 'launch_date', 'maker_email', 'maker_site', 'manual', 'material', 'origin', 'serial', 'story', 'sub_title', 'swatch', 'weight_grams' ),
		$keys,
		'Exactly the approved, supported fields are shown'
	);
	H::same( 'richtext', $types['story'] ?? null, 'A wysiwyg field is offered as formatted text' );
	H::same( 'date', $types['launch_date'] ?? null, 'A date picker is offered as a date' );
	H::same( 'checkbox_group', $types['finish'] ?? null, 'A checkbox field is offered as a checklist' );
	H::same( 'url', $types['maker_site'] ?? null, 'A url field is offered as an address' );
	H::same( 'image', $types['swatch'] ?? null, 'An image field is offered as a photo' );
	H::same( 'gallery', $types['extra_photos'] ?? null, 'A gallery field is offered as photos' );
	H::same( 'file', $types['manual'] ?? null, 'A file field is offered as a file' );

	$editable = array_combine( $keys_unsorted, array_column( (array) $shown['data']['customFields'], 'editable' ) );

	H::same( false, $editable['serial'] ?? null, 'A field ACF marks read-only is shown as read-only' );
	H::same( false, $editable['origin'] ?? null, 'A field the administrator made read-only is shown as read-only' );
	H::same( true, $editable['sub_title'] ?? null, 'Other approved fields are editable' );
	H::same( 'SN-0001', $shown['data']['customFieldValues']['serial'] ?? null, 'A read-only value is shown' );

	$raw = (string) wp_json_encode( $shown['body'] );

	H::check( false === strpos( $raw, 'S3cret-Trade-Pass' ), 'A password value never reaches the browser, even approved' );
	H::check( false === strpos( $raw, 'trade_password' ), 'A password field is not even named to the browser' );
	H::check( false === strpos( $raw, 'Only for the owner' ), "An unapproved field's value never reaches the browser" );
	H::same( 'ash', $shown['data']['customFieldValues']['material'] ?? null, 'A stored value is shown as stored' );

	$engraving = null;

	foreach ( (array) $shown['data']['customFields'] as $field ) {
		if ( 'engraving' === $field['key'] ) {
			$engraving = $field;
		}
	}

	H::check( ! empty( $engraving['conditional'] ), 'A conditional field carries its rule to the editor', $engraving );

	// Save a set of values, as the editor sends them.
	$saved = H::rest(
		'PATCH',
		"/products/{$board_id}",
		$manager,
		array(
			'version'      => $shown['data']['version'] ?? '',
			'customFields' => array(
				'sub_title'      => 'Handmade in Devon',
				'care'           => "Oil monthly.\nNo dishwasher.",
				'story'          => '<p>Made from <em>English oak</em>.</p><script>alert(1)</script><p><img src="x" onerror="alert(2)"></p><a href="javascript:alert(3)">link</a>',
				'material'       => 'oak',
				'gift_wrap'      => true,
				'engraving'      => 'For Sam',
				'launch_date'    => '2026-10-01',
				'weight_grams'   => '350',
				'maker_email'    => 'maker@example.test',
				'trade_password' => 'overwritten',
				'internal_note'  => 'overwritten',
				'buy_link'       => array(
					'url'   => 'https://evil.example',
					'title' => 'x',
				),
				'related'        => array( 1 ),
				'finish'         => array( 'matte', 'oiled' ),
				'maker_site'     => 'https://maker.example/oak',
				'swatch'         => $files['photo_a'],
				'extra_photos'   => array( $files['photo_b'], $files['photo_c'] ),
				'manual'         => $files['pdf'],
				'serial'         => 'SN-9999',
				'origin'         => 'Overwritten',
			),
		)
	);

	H::same( 200, $saved['status'], 'The values are saved', $saved['body'] );

	H::same( 'Handmade in Devon', get_field( 'sub_title', $board_id ), 'A text value is stored through ACF' );
	H::same( 'field_it_sub', get_post_meta( $board_id, '_sub_title', true ), "ACF's own pointer to the field is stored with it" );
	H::same( "Oil monthly.\nNo dishwasher.", get_field( 'care', $board_id, false ), 'A text area keeps its line breaks' );
	H::same( 'oak', get_field( 'material', $board_id ), 'A select value is stored' );
	H::same( true, get_field( 'gift_wrap', $board_id ), 'A switch is stored' );
	H::same( 'For Sam', get_field( 'engraving', $board_id ), 'A field its condition shows is stored' );
	H::same( '20261001', get_post_meta( $board_id, 'launch_date', true ), 'A date is stored as ACF stores dates' );
	H::same( '350', (string) get_field( 'weight_grams', $board_id ), 'A number is stored' );
	H::same( 'maker@example.test', get_field( 'maker_email', $board_id ), 'An email is stored' );

	$story = (string) get_field( 'story', $board_id, false );

	H::check( false === stripos( $story, '<script' ), 'A script in formatted text is not stored', $story );
	H::check( false === stripos( $story, 'onerror' ), 'An event handler in formatted text is not stored', $story );
	H::check( false === stripos( $story, 'javascript:' ), 'A javascript: link in formatted text is not stored', $story );
	H::check( false !== strpos( $story, '<p>Made from <em>English oak</em>.</p>' ), 'The formatting itself is kept', $story );

	H::same( array( 'matte', 'oiled' ), get_field( 'finish', $board_id ), 'A checklist is stored as a list of the chosen values' );
	H::same( 'https://maker.example/oak', get_field( 'maker_site', $board_id ), 'An address is stored' );
	H::same( $files['photo_a'], (int) get_field( 'swatch', $board_id, false ), 'A photo is stored as its id' );
	H::same( array( $files['photo_b'], $files['photo_c'] ), array_map( 'intval', (array) get_field( 'extra_photos', $board_id, false ) ), 'A gallery is stored as its ids, in order' );
	H::same( $files['pdf'], (int) get_field( 'manual', $board_id, false ), 'A file is stored as its id' );

	H::same( 'S3cret-Trade-Pass', get_field( 'trade_password', $board_id ), 'A password field cannot be written from the portal' );
	H::same( 'Only for the owner', get_field( 'internal_note', $board_id ), 'An unapproved field cannot be written from the portal' );
	H::same( 'https://shop.example/oak', get_field( 'buy_link', $board_id )['url'] ?? null, 'An unsupported field keeps its value when a save names it' );
	H::same( array( (string) $other_id ), array_map( 'strval', (array) get_field( 'related', $board_id, false ) ), 'A relationship keeps its value when a save names it' );
	H::same( 'SN-0001', get_field( 'serial', $board_id ), 'A field ACF marks read-only cannot be written from the portal' );
	H::same( 'Devon', get_field( 'origin', $board_id ), 'A field the administrator made read-only cannot be written from the portal' );
	H::same( 'B-001', get_field( 'batch_code', $board_id ), 'A field not in the save keeps its value' );
	H::same( '40', H::fresh_product( $board_id )->get_regular_price(), 'The product itself is untouched by a custom field save' );

	// What is stored is what the editor is given back.
	$reopened = H::rest( 'GET', "/products/{$board_id}", $manager );
	H::same( $story, $reopened['data']['customFieldValues']['story'] ?? null, 'Formatted text comes back exactly as stored' );
	H::same( '2026-10-01', $reopened['data']['customFieldValues']['launch_date'] ?? null, 'A date comes back in the form it was sent' );

	// Saving it again unchanged changes nothing.
	$again = H::rest(
		'PATCH',
		"/products/{$board_id}",
		$manager,
		array(
			'version'      => $reopened['data']['version'] ?? '',
			'customFields' => array( 'story' => $reopened['data']['customFieldValues']['story'] ?? '' ),
		)
	);
	H::same( 200, $again['status'], 'Formatted text saves again unchanged' );
	H::same( $story, (string) get_field( 'story', $board_id, false ), 'A round trip does not alter formatted text' );

	// A switched-off condition hides its field, and a hidden field is not written.
	$hide = H::rest(
		'PATCH',
		"/products/{$board_id}",
		$manager,
		array(
			'version'      => $again['data']['version'] ?? '',
			'customFields' => array(
				'gift_wrap' => false,
				'engraving' => '',
			),
		)
	);
	H::same( 200, $hide['status'], 'Switching the gift wrap off is saved' );
	H::same( 'For Sam', get_field( 'engraving', $board_id ), 'A field its condition now hides keeps its value' );

	// Problems are refused whole.
	$current = H::rest( 'GET', "/products/{$board_id}", $manager );
	$refused = H::rest(
		'PATCH',
		"/products/{$board_id}",
		$manager,
		array(
			'version'      => $current['data']['version'] ?? '',
			'name'         => 'Must not be saved',
			'customFields' => array(
				'sub_title'    => str_repeat( 'x', 61 ),
				'weight_grams' => '9000',
				'maker_email'  => 'not an address',
				'material'     => 'plastic',
			),
		)
	);

	H::same( 422, $refused['status'], 'Values ACF would not accept are refused' );

	$field_errors = (array) ( $refused['body']['data']['customFields'] ?? array() );
	ksort( $field_errors );

	H::same( array( 'maker_email', 'material', 'sub_title', 'weight_grams' ), array_keys( $field_errors ), 'Every refused field is named at once' );
	H::same( 'Oak Board', H::fresh_product( $board_id )->get_name(), 'Nothing in a refused save is written' );
	H::same( 'Handmade in Devon', get_field( 'sub_title', $board_id ), 'A refused custom field keeps its value' );

	// Files the fields must not take, each refused whole.
	$refusals = array(
		'a file that is not a photo, as a photo'    => array( 'swatch' => $files['pdf'] ),
		'a photo from an unpublished page'          => array( 'swatch' => $files['private'] ),
		'a photo that does not exist'               => array( 'swatch' => 999999 ),
		'a gallery longer than its limit'           => array( 'extra_photos' => array( $files['photo_a'], $files['photo_b'], $files['photo_c'], $files['photo_d'] ) ),
		'a gallery with a file that is not a photo' => array( 'extra_photos' => array( $files['photo_a'], $files['pdf'] ) ),
		'a file of a type the field does not take'  => array( 'manual' => $files['text'] ),
		'a file from an unpublished page'           => array( 'manual' => $files['draft'] ),
		'a choice that is not offered'              => array( 'finish' => array( 'matte', 'painted' ) ),
		'an address that is not one'                => array( 'maker_site' => 'javascript:alert(1)' ),
	);

	foreach ( $refusals as $what => $fields ) {
		$current = H::rest( 'GET', "/products/{$board_id}", $manager );
		$result  = H::rest(
			'PATCH',
			"/products/{$board_id}",
			$manager,
			array(
				'version'      => $current['data']['version'] ?? '',
				'customFields' => $fields,
			)
		);

		H::same( 422, $result['status'], "The portal refuses {$what}", $result['body'] );
		H::same( array_keys( $fields ), array_keys( (array) ( $result['body']['data']['customFields'] ?? array() ) ), "The refusal of {$what} names the field" );
	}

	H::same( $files['photo_a'], (int) get_field( 'swatch', $board_id, false ), 'A refused photo leaves the stored one' );
	H::same( array( $files['photo_b'], $files['photo_c'] ), array_map( 'intval', (array) get_field( 'extra_photos', $board_id, false ) ), 'A refused gallery leaves the stored one' );
	H::same( $files['pdf'], (int) get_field( 'manual', $board_id, false ), 'A refused file leaves the stored one' );
	H::same( array( 'matte', 'oiled' ), get_field( 'finish', $board_id ), 'A refused checklist leaves the stored one' );

	// Taking a photo off clears the field; the others stay.
	$current = H::rest( 'GET', "/products/{$board_id}", $manager );
	$cleared = H::rest(
		'PATCH',
		"/products/{$board_id}",
		$manager,
		array(
			'version'      => $current['data']['version'] ?? '',
			'customFields' => array( 'swatch' => '' ),
		)
	);

	H::same( 200, $cleared['status'], 'A photo can be taken off', $cleared['body'] );
	H::check( empty( get_field( 'swatch', $board_id, false ) ), 'Taking a photo off clears the field' );
	H::same( $files['pdf'], (int) get_field( 'manual', $board_id, false ), 'Taking a photo off leaves the other fields' );

	// A new product must fill in a required field.
	$missing = H::rest(
		'POST',
		'/products',
		$manager,
		array(
			'type' => 'simple',
			'name' => 'No batch',
		)
	);
	H::same( 422, $missing['status'], 'A new product without a required field is refused' );
	H::check( isset( $missing['body']['data']['customFields']['batch_code'] ), 'The required field is named', $missing['body'] );

	$complete = H::rest(
		'POST',
		'/products',
		$manager,
		array(
			'type'         => 'simple',
			'name'         => 'With batch',
			'status'       => 'publish',
			'customFields' => array( 'batch_code' => 'B-777' ),
		)
	);
	H::same( 201, $complete['status'], 'A new product with the required field is created' );

	$new_id = (int) ( $complete['data']['id'] ?? 0 );

	H::same( 'B-777', get_field( 'batch_code', $new_id ), 'Its custom field is stored' );
	H::same( 'publish', get_post_status( $new_id ), 'It is published once its custom fields are saved' );
}

if ( 'reach' === $kzsm_stage ) {
	$board_id = (int) get_option( 'kzsm_it_acf_product' );

	// Approved as an administrator would on the Extra fields page.
	$settings = (array) get_option( 'kzsm_settings', array() );

	foreach ( array( 'back_note', 'front_note', 'reserved', 'sub_again', 'admin_only' ) as $name ) {
		$settings['field_approvals'][ "acf:field_it_{$name}" ] = array( 'enabled' => true );
	}

	update_option( 'kzsm_settings', $settings );
	Kanzoo\StoreManager\Settings::flush();

	$shown  = H::rest( 'GET', "/products/{$board_id}", $manager );
	$fields = array_column( (array) ( $shown['data']['customFields'] ?? array() ), null, 'key' );

	H::check( isset( $fields['back_note'] ), 'A group limited to the back end reaches the portal, as it reaches wp-admin', array_keys( $fields ) );
	H::check( ! isset( $fields['front_note'] ), 'A group limited to the front end does not' );
	H::check( ! isset( $fields['_trade_code'] ), 'A name the portal refuses is not shown' );
	H::same(
		1,
		count(
			array_filter(
				(array) ( $shown['data']['customFields'] ?? array() ),
				static function ( array $field ): bool {
					return 'sub_title' === $field['key'];
				}
			)
		),
		'Of two approved fields with one name, the portal shows one'
	);
	H::check( in_array( $fields['sub_title']['label'] ?? '', array( 'Sub-title', 'Tagline' ), true ), 'And it is one of the two', $fields['sub_title']['label'] ?? null );
	H::check( ! isset( $fields['admin_only_note'] ), 'A group registered only inside wp-admin is not there for the portal' );
	H::same( array( 'acf:field_it_admin_only' ), Kanzoo\StoreManager\Integrations\Acf\AcfFieldProvider::not_loaded(), 'And the portal notes it for the Extra fields page' );
	H::check( ! isset( $fields['trade_password'] ), 'The password field is still never shown' );

	$listed = array();

	foreach ( ( new Kanzoo\StoreManager\Integrations\Acf\AcfFieldProvider() )->discover() as $group ) {
		foreach ( $group['fields'] as $field ) {
			$listed[ $field['id'] ] = $field;
		}
	}

	H::check( empty( $listed['acf:field_it_reserved']['supported'] ), 'The refused name cannot be approved on the Extra fields page', $listed['acf:field_it_reserved'] ?? null );
	H::same( array( 'Naming › Tagline' ), $listed['acf:field_it_sub']['sharesName'] ?? null, 'The Extra fields page says which field shares a name' );

	// The Extra fields page says where each group applies, and which never can.
	$groups = array_column( ( new Kanzoo\StoreManager\Integrations\Acf\AcfFieldProvider() )->discover(), null, 'key' );

	H::same( 'Post Type is Product and Current User is Viewing front end', $groups['group_it_front']['where'] ?? null, 'The Extra fields page says where a group applies, in ACF\'s words' );
	H::same( 'Current User is Viewing front end', $groups['group_it_front']['never'] ?? null, 'It names the rule that keeps a front-end group out of the portal' );
	H::same( 'Post Template is Default Template', $groups['group_it_template']['never'] ?? null, 'And a template rule, which never holds for a product' );
	H::same( '', $groups['group_it_back']['never'] ?? null, 'A back-end group is not said to be out' );
	H::same( '', $groups['group_it_details']['never'] ?? null, 'Nor is a group on every product' );

	// The Diagnostics tab's field check, asked as an administrator.
	$admin = H::user( 'administrator', 'it-admin' );
	$check = H::rest( 'GET', "/diagnostics/fields/{$board_id}", $admin );
	$rows  = array_column( (array) ( $check['data']['fields'] ?? array() ), null, 'key' );

	H::same( 200, $check['status'], 'An administrator can check a product\'s fields', $check['body'] ?? null );
	H::check( ! empty( $rows['field_it_back_note']['shown'] ), 'The check shows the back-end field as shown' );
	H::check( false !== strpos( (string) ( $rows['field_it_front_note']['reason'] ?? '' ), 'Current User is Viewing front end' ), 'It names the rule that stops the front-end field', $rows['field_it_front_note'] ?? null );
	H::check( false !== strpos( (string) ( $rows['field_it_reserved']['reason'] ?? '' ), '_trade_code' ), 'It explains the refused name', $rows['field_it_reserved'] ?? null );
	H::check( false !== strpos( (string) ( $rows['field_it_password']['reason'] ?? '' ), 'password' ), 'It explains why a password field is never shown', $rows['field_it_password'] ?? null );
	H::same( 1, (int) ! empty( $rows['field_it_sub']['shown'] ) + (int) ! empty( $rows['field_it_sub_again']['shown'] ), 'Of the two fields named sub_title, it shows one as shown' );
	H::check( in_array( 'field_it_admin_only', (array) ( $check['data']['notLoaded'] ?? array() ), true ), 'It lists the field ACF does not load for the portal' );
	H::same( 'value', $rows['field_it_batch']['stored'] ?? null, 'It says a field holds something' );

	$said = (string) wp_json_encode( $check['body'] ?? array() );

	H::check( false === strpos( $said, 'S3cret-Trade-Pass' ) && false === strpos( $said, 'B-001' ) && false === strpos( $said, 'Only for the owner' ), 'And never what' );
	H::same( 403, H::rest( 'GET', "/diagnostics/fields/{$board_id}", $manager )['status'], 'A store manager cannot run the check' );
	H::same( 404, H::rest( 'GET', '/diagnostics/fields/999999', $admin )['status'], 'A number that is no product is answered plainly' );

	// Nothing stored was touched by reading any of this.
	H::same( 'S3cret-Trade-Pass', get_field( 'trade_password', $board_id ), 'The stored password is untouched' );

	// The second field named sub_title goes back to unapproved, as the Extra
	// fields page advises, so the suites after this one edit the field they
	// always have.
	unset( $settings['field_approvals']['acf:field_it_sub_again'] );
	update_option( 'kzsm_settings', $settings );
}

H::finish();
