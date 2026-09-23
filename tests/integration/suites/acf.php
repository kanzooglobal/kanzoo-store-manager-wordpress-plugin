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
			),
		)
	);

	H::check( ! empty( $group['ID'] ), 'The field group is stored in ACF' );

	$board = new WC_Product_Simple();
	$board->set_name( 'Oak Board' );
	$board->set_regular_price( '40' );
	$board->set_status( 'publish' );
	$board_id = $board->save();

	update_field( 'field_it_password', 'S3cret-Trade-Pass', $board_id );
	update_field( 'field_it_internal', 'Only for the owner', $board_id );
	update_field( 'field_it_material', 'ash', $board_id );
	update_field( 'field_it_batch', 'B-001', $board_id );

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

	foreach ( array( 'sub', 'care', 'story', 'material', 'gift', 'engraving', 'launch', 'weight', 'email', 'batch', 'password', 'link', 'related' ) as $name ) {
		$approvals[ "acf:field_it_{$name}" ] = array( 'enabled' => true );
	}

	$settings                    = (array) get_option( 'kzsm_settings', array() );
	$settings['field_approvals'] = $approvals;
	update_option( 'kzsm_settings', $settings );
}

if ( 'after' === $kzsm_stage ) {
	$board_id = (int) get_option( 'kzsm_it_acf_product' );
	$shown    = H::rest( 'GET', "/products/{$board_id}", $manager );
	$keys     = array_map(
		static function ( array $field ): string {
			return (string) $field['key'];
		},
		(array) ( $shown['data']['customFields'] ?? array() )
	);
	$types    = array_combine( $keys, array_column( (array) $shown['data']['customFields'], 'type' ) );

	sort( $keys );

	H::same(
		array( 'batch_code', 'care', 'engraving', 'gift_wrap', 'launch_date', 'maker_email', 'material', 'story', 'sub_title', 'weight_grams' ),
		$keys,
		'Exactly the approved, supported fields are shown'
	);
	H::same( 'richtext', $types['story'] ?? null, 'A wysiwyg field is offered as formatted text' );
	H::same( 'date', $types['launch_date'] ?? null, 'A date picker is offered as a date' );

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

	H::same( 'S3cret-Trade-Pass', get_field( 'trade_password', $board_id ), 'A password field cannot be written from the portal' );
	H::same( 'Only for the owner', get_field( 'internal_note', $board_id ), 'An unapproved field cannot be written from the portal' );
	H::check( empty( get_field( 'buy_link', $board_id ) ), 'An unsupported field cannot be written from the portal' );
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

H::finish();
