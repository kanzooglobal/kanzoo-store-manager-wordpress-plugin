<?php
/**
 * Custom field reads and writes.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Fields\FieldDefinition;
use Kanzoo\StoreManager\Fields\FieldRegistry;
use Kanzoo\StoreManager\Fields\FieldValues;
use Kanzoo\StoreManager\Fields\Providers\MetaFieldProvider;
use Kanzoo\StoreManager\Settings;
use PHPUnit\Framework\TestCase;
use WC_Test_State;

/**
 * The custom field system's promise is that a value is written because an
 * administrator approved the field and a provider owns it, never because a key
 * turned up in a request. These tests attack that promise directly: they send
 * keys nobody approved, keys the definition marks read-only, keys the person
 * lacks the capability for, and keys belonging to WordPress itself.
 */
final class FieldValuesTest extends TestCase {

	/**
	 * The product every test writes to.
	 */
	private const PRODUCT_ID = 42;

	/**
	 * Service under test.
	 *
	 * @var FieldValues
	 */
	private FieldValues $values;

	/**
	 * Reset the fixtures and approve a small set of fields.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();
		Settings::flush();

		WC_Test_State::$options[ Settings::OPTION ] = array(
			'custom_fields' => array(
				array(
					'key'     => 'material',
					'label'   => 'Material',
					'type'    => 'text',
					'section' => 'product_details',
				),
				array(
					'key'        => 'batch',
					'label'      => 'Batch number',
					'type'       => 'number',
					'section'    => 'product_details',
					'validation' => array( 'min' => 1 ),
				),
				array(
					'key'      => 'certified',
					'label'    => 'Certification',
					'type'     => 'text',
					'section'  => 'product_details',
					'readonly' => true,
				),
				array(
					'key'         => 'wholesale',
					'label'       => 'Wholesale note',
					'type'        => 'text',
					'section'     => 'product_details',
					'permissions' => array( 'manage_woocommerce' ),
				),
				array(
					'key'     => 'maker',
					'label'   => 'Made by',
					'type'    => 'select',
					'section' => 'product_details',
					'options' => array(
						'anna' => 'Anna',
						'ravi' => 'Ravi',
					),
				),
			),
		);

		$registry = new FieldRegistry();

		$registry->add_provider( new MetaFieldProvider() );

		$this->values = new FieldValues( $registry );
	}

	/**
	 * Approve one more field, as an administrator adding a row would.
	 *
	 * @param array<string, mixed> $raw Field row.
	 */
	private function with_field( array $raw ): void {
		$settings                    = WC_Test_State::$options[ Settings::OPTION ];
		$settings['custom_fields'][] = array_merge( array( 'section' => 'product_details' ), $raw );

		WC_Test_State::$options[ Settings::OPTION ] = $settings;
		Settings::flush();

		$registry = new FieldRegistry();

		$registry->add_provider( new MetaFieldProvider() );

		$this->values = new FieldValues( $registry );
	}

	/**
	 * Clear the settings cache so one test's approvals do not leak.
	 */
	protected function tearDown(): void {
		Settings::flush();

		parent::tearDown();
	}

	/**
	 * A key nobody approved is discarded before anything else happens.
	 *
	 * This is the whole design in one test. Product meta on a real store holds
	 * WooCommerce internals, the theme's state and every plugin's bookkeeping,
	 * and a request that could name any of them could destroy any of them.
	 */
	public function test_a_key_that_was_never_approved_is_not_written(): void {
		$errors = $this->values->save(
			self::PRODUCT_ID,
			array(
				'_thumbnail_id'     => 999,
				'total_sales'       => 0,
				'_wp_page_template' => 'evil.php',
				'anything_at_all'   => 'written?',
			)
		);

		$this->assertSame( array(), $errors, 'An unapproved key is ignored, not reported as an error.' );
		$this->assertSame( array(), WC_Test_State::$meta[ self::PRODUCT_ID ] ?? array() );
	}

	/**
	 * A reserved key stays unusable even when an administrator approves it.
	 *
	 * The settings sanitiser drops it, and the definition would refuse it
	 * again. Both layers are checked here because either one alone is a single
	 * point of failure for somebody else's data.
	 */
	public function test_a_reserved_key_cannot_be_approved(): void {
		$this->assertNull(
			FieldDefinition::from_array(
				array(
					'key'  => '_thumbnail_id',
					'type' => 'text',
				)
			)
		);
		$this->assertSame(
			array(),
			Settings::sanitize_custom_fields(
				array(
					array(
						'key'   => '_edit_lock',
						'label' => 'Lock',
						'type'  => 'text',
					),
				)
			)
		);
	}

	/**
	 * A field the definition marks read-only is not written, however it arrives.
	 */
	public function test_a_read_only_field_is_not_written(): void {
		$errors = $this->values->save( self::PRODUCT_ID, array( 'certified' => 'CERT-999' ) );

		$this->assertSame( array(), $errors );
		$this->assertArrayNotHasKey( 'certified', WC_Test_State::$meta[ self::PRODUCT_ID ] ?? array() );
	}

	/**
	 * A field whose declared capability the person lacks is not written.
	 *
	 * The browser is never the authority on this: the field may have been
	 * rendered, hidden, re-enabled in the console or never rendered at all, and
	 * the answer has to be the same in every case.
	 */
	public function test_a_field_the_person_may_not_edit_is_not_written(): void {
		$errors = $this->values->save( self::PRODUCT_ID, array( 'wholesale' => 'Trade only' ) );

		$this->assertSame( array(), $errors );
		$this->assertArrayNotHasKey( 'wholesale', WC_Test_State::$meta[ self::PRODUCT_ID ] ?? array() );

		$GLOBALS['kzsm_test_caps'][] = 'manage_woocommerce';

		$this->values->save( self::PRODUCT_ID, array( 'wholesale' => 'Trade only' ) );

		$this->assertSame( 'Trade only', WC_Test_State::$meta[ self::PRODUCT_ID ]['wholesale'] ?? null );
	}

	/**
	 * A field not in the request is left exactly as it was.
	 */
	public function test_a_field_that_was_not_submitted_is_left_alone(): void {
		WC_Test_State::$meta[ self::PRODUCT_ID ] = array( 'material' => 'Stoneware' );

		$this->values->save( self::PRODUCT_ID, array( 'maker' => 'anna' ) );

		$this->assertSame( 'Stoneware', WC_Test_State::$meta[ self::PRODUCT_ID ]['material'] );
		$this->assertSame( 'anna', WC_Test_State::$meta[ self::PRODUCT_ID ]['maker'] );
	}

	/**
	 * One invalid field stops every write, rather than applying some of them.
	 *
	 * A half-applied save leaves the product in a state the person never asked
	 * for and cannot see from the screen that reported the error.
	 */
	public function test_nothing_is_written_when_any_field_is_invalid(): void {
		$errors = $this->values->save(
			self::PRODUCT_ID,
			array(
				'material' => 'Porcelain',
				'batch'    => '0',
			)
		);

		$this->assertArrayHasKey( 'batch', $errors );
		$this->assertArrayNotHasKey( 'material', $errors );
		$this->assertSame( array(), WC_Test_State::$meta[ self::PRODUCT_ID ] ?? array() );
	}

	/**
	 * A choice field stores one of its own options and nothing else.
	 */
	public function test_a_choice_field_refuses_a_value_it_does_not_offer(): void {
		$errors = $this->values->save( self::PRODUCT_ID, array( 'maker' => 'someone-else' ) );

		$this->assertArrayHasKey( 'maker', $errors );
		$this->assertArrayNotHasKey( 'maker', WC_Test_State::$meta[ self::PRODUCT_ID ] ?? array() );
	}

	/**
	 * Clearing a field removes the row rather than storing an empty string.
	 */
	public function test_clearing_a_field_removes_it(): void {
		WC_Test_State::$meta[ self::PRODUCT_ID ] = array( 'material' => 'Stoneware' );

		$this->values->save( self::PRODUCT_ID, array( 'material' => '' ) );

		$this->assertArrayNotHasKey( 'material', WC_Test_State::$meta[ self::PRODUCT_ID ] );
	}

	/**
	 * Taking the photo out of an optional photo field empties it.
	 *
	 * The editor used to send 0 for "no photo", which was checked as an id,
	 * refused, and took the rest of the save down with it. Now no photo is
	 * nothing, and the row is removed like any other cleared field.
	 */
	public function test_removing_the_photo_from_a_photo_field_empties_it(): void {
		$this->with_field(
			array(
				'key'   => 'label_photo',
				'label' => 'Label photo',
				'type'  => 'image',
			)
		);

		WC_Test_State::$attachments              = array( 77 => 'image/jpeg' );
		WC_Test_State::$meta[ self::PRODUCT_ID ] = array( 'label_photo' => 77 );

		$this->assertSame( 77, $this->values->payload( self::PRODUCT_ID )['values']['label_photo'] );

		foreach ( array( 0, '' ) as $nothing ) {
			WC_Test_State::$meta[ self::PRODUCT_ID ] = array( 'label_photo' => 77 );

			$this->assertSame( array(), $this->values->save( self::PRODUCT_ID, array( 'label_photo' => $nothing ) ) );
			$this->assertArrayNotHasKey( 'label_photo', WC_Test_State::$meta[ self::PRODUCT_ID ] );
		}

		$this->assertSame( '', $this->values->payload( self::PRODUCT_ID )['values']['label_photo'], 'An empty photo field reads as nothing, the way it is saved.' );
	}

	/**
	 * A switch, and a required number shown only when the switch is on.
	 */
	private function with_warranty_fields(): void {
		$this->with_field(
			array(
				'key'   => 'has_warranty',
				'label' => 'Has warranty',
				'type'  => 'toggle',
			)
		);
		$this->with_field(
			array(
				'key'         => 'warranty_years',
				'label'       => 'Warranty years',
				'type'        => 'number',
				'required'    => true,
				'conditional' => array(
					array(
						array(
							'field'    => 'has_warranty',
							'operator' => '==',
							'value'    => '1',
						),
					),
				),
			)
		);
	}

	/**
	 * A required field its conditions hide is not required.
	 *
	 * Nobody can fill in a field they cannot see, so asking for it would
	 * make the product impossible to create.
	 */
	public function test_a_hidden_required_field_is_not_required(): void {
		$this->with_warranty_fields();

		$this->assertArrayNotHasKey( 'warranty_years', $this->values->validate( 0, array( 'has_warranty' => false ) ) );
		$this->assertArrayNotHasKey( 'warranty_years', $this->values->validate( 0, array() ), 'With nothing sent the switch is off.' );

		$this->assertSame(
			'Please fill this in.',
			$this->values->validate( 0, array( 'has_warranty' => true ) )['warranty_years'] ?? '',
			'Once the switch is on, the field is shown and required.'
		);
	}

	/**
	 * Whether a field is hidden is worked out from what the save will leave.
	 *
	 * The switch being turned on in this same save shows the number, so an
	 * empty number is refused; the switch already stored on does the same.
	 */
	public function test_visibility_follows_the_values_the_save_leaves(): void {
		$this->with_warranty_fields();

		WC_Test_State::$meta[ self::PRODUCT_ID ] = array( 'warranty_years' => 3 );

		$errors = $this->values->save(
			self::PRODUCT_ID,
			array(
				'has_warranty'   => true,
				'warranty_years' => '',
			)
		);

		$this->assertSame( 'Please fill this in.', $errors['warranty_years'] ?? '' );

		WC_Test_State::$meta[ self::PRODUCT_ID ] = array(
			'has_warranty'   => 1,
			'warranty_years' => 3,
		);

		$this->assertSame( array(), $this->values->save( self::PRODUCT_ID, array( 'warranty_years' => '5' ) ) );
		$this->assertSame( '5', WC_Test_State::$meta[ self::PRODUCT_ID ]['warranty_years'] );
	}

	/**
	 * A hidden field keeps its value, whatever the request says.
	 *
	 * The editor never sends a hidden field. A request that does anyway — an
	 * old screen, a script — must not be able to empty it, which would delete
	 * what it holds; ACF leaves a hidden field alone on save too.
	 */
	public function test_a_hidden_field_is_never_written(): void {
		$this->with_warranty_fields();

		WC_Test_State::$meta[ self::PRODUCT_ID ] = array( 'warranty_years' => 3 );

		$this->assertSame( array(), $this->values->save( self::PRODUCT_ID, array( 'warranty_years' => '' ) ) );
		$this->assertSame( 3, WC_Test_State::$meta[ self::PRODUCT_ID ]['warranty_years'] );

		$this->assertSame( array(), $this->values->save( self::PRODUCT_ID, array( 'warranty_years' => '9' ) ) );
		$this->assertSame( 3, WC_Test_State::$meta[ self::PRODUCT_ID ]['warranty_years'] );
	}

	/**
	 * A photo the library cannot show keeps its place in the field.
	 *
	 * The editor saves a gallery from the records it is given. A photo that
	 * was deleted, or a file that is not a photo, used to get no record, so
	 * the next change anywhere in the gallery dropped it without a word.
	 */
	public function test_a_photo_that_cannot_be_shown_keeps_its_place(): void {
		WC_Test_State::$attachments = array(
			77 => 'image/jpeg',
			79 => 'application/pdf',
		);

		$media = $this->values->media_for(
			array(
				'process' => array( 77, 78, 79 ),
				'label'   => 78,
				'nothing' => '',
			),
			array(
				array(
					'key'  => 'process',
					'type' => 'gallery',
				),
				array(
					'key'  => 'label',
					'type' => 'image',
				),
				array(
					'key'  => 'nothing',
					'type' => 'image',
				),
			)
		);

		$this->assertSame( array( 77, 78, 79 ), array_column( $media['process'], 'id' ), 'Every stored photo has a record, in order.' );
		$this->assertArrayNotHasKey( 'missing', $media['process'][0] );
		$this->assertTrue( $media['process'][1]['missing'] );
		$this->assertTrue( $media['process'][2]['missing'] );
		$this->assertSame(
			array(
				'id'      => 78,
				'missing' => true,
			),
			$media['label']
		);
		$this->assertNull( $media['nothing'] );
	}

	/**
	 * The payload the editor gets carries only approved fields, with their
	 * values, and no storage detail.
	 */
	public function test_the_payload_describes_only_approved_fields(): void {
		WC_Test_State::$meta[ self::PRODUCT_ID ] = array(
			'material'      => 'Stoneware',
			'_thumbnail_id' => 77,
			'total_sales'   => 14,
		);

		$payload = $this->values->payload( self::PRODUCT_ID );
		$keys    = array_column( $payload['fields'], 'key' );

		sort( $keys );

		$this->assertSame( array( 'batch', 'certified', 'maker', 'material', 'wholesale' ), $keys );
		$this->assertSame( 'Stoneware', $payload['values']['material'] );
		$this->assertArrayNotHasKey( '_thumbnail_id', $payload['values'] );
		$this->assertArrayNotHasKey( 'total_sales', $payload['values'] );

		foreach ( $payload['fields'] as $field ) {
			$this->assertArrayNotHasKey( 'storage', $field, 'Storage detail must never reach the browser.' );
		}
	}

	/**
	 * A blank row on the settings screen is dropped rather than stored.
	 *
	 * The screen always shows a few spare rows, so most saves carry empty ones.
	 */
	public function test_blank_rows_are_not_stored(): void {
		$stored = Settings::sanitize_custom_fields(
			array(
				array(
					'key'     => '',
					'label'   => '',
					'type'    => 'text',
					'options' => '',
				),
				array(
					'key'     => 'material',
					'label'   => 'Material',
					'type'    => 'text',
					'options' => '',
				),
				array(
					'key'     => '',
					'label'   => 'Orphan label',
					'type'    => 'text',
					'options' => '',
				),
			)
		);

		$this->assertCount( 1, $stored );
		$this->assertSame( 'material', $stored[0]['key'] );
	}

	/**
	 * The same name twice is stored once, so one row cannot shadow another.
	 */
	public function test_a_duplicate_name_is_stored_once(): void {
		$stored = Settings::sanitize_custom_fields(
			array(
				array(
					'key'   => 'material',
					'label' => 'Material',
					'type'  => 'text',
				),
				array(
					'key'   => 'material',
					'label' => 'Material again',
					'type'  => 'number',
				),
			)
		);

		$this->assertCount( 1, $stored );
		$this->assertSame( 'Material', $stored[0]['label'] );
	}

	/**
	 * Choices typed one per line become a usable option list.
	 */
	public function test_choices_are_read_one_per_line(): void {
		$stored = Settings::sanitize_custom_fields(
			array(
				array(
					'key'     => 'size',
					'label'   => 'Size',
					'type'    => 'select',
					'options' => "small|Small\nlarge|Large\n\nhuge",
				),
			)
		);

		$this->assertSame(
			array(
				array(
					'value' => 'small',
					'label' => 'Small',
				),
				array(
					'value' => 'large',
					'label' => 'Large',
				),
				array(
					'value' => 'huge',
					'label' => 'huge',
				),
			),
			$stored[0]['options']
		);
	}

	/**
	 * Validation reports problems without writing anything.
	 */
	public function test_validate_writes_nothing(): void {
		$errors = $this->values->validate(
			self::PRODUCT_ID,
			array(
				'material' => 'Porcelain',
				'batch'    => 'not a number',
			)
		);

		$this->assertArrayHasKey( 'batch', $errors );
		$this->assertSame( array(), WC_Test_State::$meta[ self::PRODUCT_ID ] ?? array() );
	}
}
