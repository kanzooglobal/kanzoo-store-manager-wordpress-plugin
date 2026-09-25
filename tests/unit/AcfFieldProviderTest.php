<?php
/**
 * The Advanced Custom Fields integration.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Fields\FieldDefinition;
use Kanzoo\StoreManager\Fields\FieldSanitizer;
use Kanzoo\StoreManager\Integrations\Acf\AcfFieldProvider;
use PHPUnit\Framework\TestCase;

/**
 * ACF is how most real stores carry the information that makes a product theirs
 * — the sub-title, the materials, who made it, how long it took. If the portal
 * cannot show those, a store manager still has to open wp-admin, and the whole
 * point of the portal is gone.
 *
 * It is also the integration where a mistake is silent and permanent. ACF keeps
 * a value in one row and a pointer to the field's key in another; writing by
 * name loses the pointer, and the value disappears from ACF while still sitting
 * in the database. So these tests are as much about *how* a value is written as
 * about what appears on screen.
 */
final class AcfFieldProviderTest extends TestCase {

	/**
	 * Start each test with an empty ACF.
	 */
	protected function setUp(): void {
		parent::setUp();

		\ACF_Test_State::reset();
	}

	/**
	 * Give ACF a group of fields attached to products.
	 *
	 * @param array<int, array<string, mixed>> $fields Raw ACF fields.
	 * @param string                           $type   Post type the group targets.
	 */
	private function group_of( array $fields, string $type = 'product' ): void {
		\ACF_Test_State::$groups     = array(
			array(
				'key'      => 'group_single_product',
				'title'    => 'Single Product Page',
				'location' => array(
					array(
						array(
							'param' => 'post_type',
							'value' => $type,
						),
					),
				),
				'fields'   => $fields,
			),
		);
		\ACF_Test_State::$post_types = array( 2219 => 'product' );
	}

	/**
	 * A plain ACF field, with anything the test does not care about filled in.
	 *
	 * @param string               $type    ACF field type.
	 * @param array<string, mixed> $extra   Anything else to set.
	 * @param string               $name    Field name.
	 */
	private function field( string $type, array $extra = array(), string $name = 'sub_title' ): array {
		return array_merge(
			array(
				'key'   => 'field_' . $name,
				'name'  => $name,
				'label' => 'Sub-title',
				'type'  => $type,
			),
			$extra
		);
	}

	/**
	 * The fields a store actually uses appear in the portal.
	 *
	 * This is the case in front of us: a group of plain text and textarea
	 * fields describing a handmade product.
	 */
	public function test_text_fields_reach_the_portal(): void {
		$this->group_of(
			array(
				$this->field( 'text', array( 'label' => 'Sub-title' ), 'sub_title' ),
				$this->field( 'textarea', array( 'label' => 'Origin' ), 'origin' ),
				$this->field( 'text', array( 'label' => 'Made By' ), 'made_by' ),
			)
		);

		$fields = ( new AcfFieldProvider() )->get_fields( 2219 );

		$this->assertCount( 3, $fields );
		$this->assertSame( array( 'sub_title', 'origin', 'made_by' ), array_map( static fn ( $f ) => $f->key(), $fields ) );
		$this->assertSame( array( 'Sub-title', 'Origin', 'Made By' ), array_map( static fn ( $f ) => (string) $f->get( 'label' ), $fields ) );
		$this->assertSame( array( 'text', 'textarea', 'text' ), array_map( static fn ( $f ) => $f->type(), $fields ) );
	}

	/**
	 * Fields are grouped under the name the administrator gave the group.
	 *
	 * Without this the store manager sees thirty unrelated boxes instead of the
	 * section they built in ACF.
	 */
	public function test_fields_are_grouped_under_their_acf_group(): void {
		$this->group_of( array( $this->field( 'text' ) ) );

		$field = ( new AcfFieldProvider() )->get_fields( 2219 )[0];

		$this->assertSame( 'acf_group_single_product', $field->get( 'section' ) );
		$this->assertSame( 'Single Product Page', $field->storage( 'title' ) );
	}

	/**
	 * A group attached to something other than products is left alone.
	 */
	public function test_a_group_for_another_post_type_is_not_offered(): void {
		$this->group_of( array( $this->field( 'text' ) ), 'page' );

		$this->assertSame( array(), ( new AcfFieldProvider() )->get_fields( 2219 ) );
	}

	/**
	 * A type the editor cannot round-trip is not offered at all.
	 *
	 * Offering it would mean rendering a flat control over structured data and
	 * writing an empty value over somebody's work.
	 */
	public function test_structured_types_are_not_offered(): void {
		$this->group_of(
			array(
				$this->field( 'repeater', array(), 'features' ),
				$this->field( 'flexible_content', array(), 'blocks' ),
				$this->field( 'relationship', array(), 'related' ),
				$this->field( 'post_object', array(), 'maker' ),
				$this->field( 'taxonomy', array(), 'craft' ),
				$this->field( 'clone', array(), 'shared' ),
				$this->field( 'group', array(), 'measurements' ),
				$this->field( 'text', array(), 'sub_title' ),
			)
		);

		$fields = ( new AcfFieldProvider() )->get_fields( 2219 );

		$this->assertCount( 1, $fields, 'Only the text field can be round-tripped safely.' );
		$this->assertSame( 'sub_title', $fields[0]->key() );
	}

	/**
	 * A multi-value select is offered as a multi-value control.
	 *
	 * ACF stores a `multiple` select as an array. Rendering it as a single
	 * select means the first save writes one string over that array, and every
	 * other choice the store had made is gone. The value is destroyed by the
	 * act of opening the product and pressing Save, which is the worst kind of
	 * bug: it needs no mistake from the person using it.
	 */
	public function test_a_multiple_select_is_not_flattened_to_one_value(): void {
		$this->group_of(
			array(
				$this->field(
					'select',
					array(
						'label'    => 'Rooms',
						'multiple' => 1,
						'choices'  => array(
							'living'  => 'Living room',
							'kitchen' => 'Kitchen',
						),
					),
					'rooms'
				),
			)
		);

		$field = ( new AcfFieldProvider() )->get_fields( 2219 )[0];

		$this->assertSame( 'multiselect', $field->type() );
	}

	/**
	 * A single-value select stays a single-value control.
	 */
	public function test_a_single_select_stays_single(): void {
		$this->group_of(
			array( $this->field( 'select', array( 'choices' => array( 'a' => 'A' ) ), 'size' ) )
		);

		$this->assertSame( 'select', ( new AcfFieldProvider() )->get_fields( 2219 )[0]->type() );
	}

	/**
	 * Values are read and written by ACF's field key, never by its name.
	 */
	public function test_values_are_written_by_key(): void {
		$this->group_of( array( $this->field( 'text', array(), 'sub_title' ) ) );

		$provider = new AcfFieldProvider();
		$field    = $provider->get_fields( 2219 )[0];

		$this->assertTrue( $provider->save_value( 2219, $field, 'Transform your space' ) );
		$this->assertSame( array( 'field_sub_title' ), \ACF_Test_State::$written_with );
		$this->assertSame( 'Transform your space', $provider->get_value( 2219, $field ) );
	}

	/**
	 * Saving the value a field already holds is not an error.
	 *
	 * ACF returns false both for a refusal and for a value that did not change,
	 * so a provider that treated false as failure would report an error every
	 * time somebody pressed Save without editing that field.
	 */
	public function test_saving_an_unchanged_value_succeeds(): void {
		$this->group_of( array( $this->field( 'text' ) ) );

		$provider = new AcfFieldProvider();
		$field    = $provider->get_fields( 2219 )[0];

		$provider->save_value( 2219, $field, 'Unchanged' );

		$this->assertTrue( $provider->save_value( 2219, $field, 'Unchanged' ) );
	}

	/**
	 * A write ACF genuinely refused is reported as a failure.
	 */
	public function test_a_refused_write_is_reported(): void {
		$this->group_of( array( $this->field( 'text' ) ) );

		$provider = new AcfFieldProvider();
		$field    = $provider->get_fields( 2219 )[0];

		\ACF_Test_State::$refuse['field_sub_title'] = true;

		$result = $provider->save_value( 2219, $field, 'Never stored' );

		$this->assertInstanceOf( \WP_Error::class, $result );
	}

	/**
	 * A date ACF stored is shown as the date it is.
	 *
	 * ACF keeps a date picker's value as Ymd. The portal's date box speaks
	 * Y-m-d and shows anything else as empty, so a product with a date on it
	 * looked as if it had none.
	 */
	public function test_an_acf_date_is_read_in_the_form_the_date_box_uses(): void {
		$this->group_of( array( $this->field( 'date_picker', array(), 'harvested' ) ) );

		$provider = new AcfFieldProvider();
		$field    = $provider->get_fields( 2219 )[0];

		\ACF_Test_State::$values['2219:field_harvested'] = '20240131';

		$this->assertSame( 'date', $field->type() );
		$this->assertSame( '2024-01-31', $provider->get_value( 2219, $field ) );
	}

	/**
	 * A date chosen in the portal is stored the way ACF stores it.
	 *
	 * Themes sort and compare ACF dates as Ymd numbers; a dashed date among
	 * them sorts wrongly and ACF's own date picker cannot read it.
	 */
	public function test_a_date_is_written_in_the_form_acf_stores(): void {
		$this->group_of( array( $this->field( 'date_picker', array(), 'harvested' ) ) );

		$provider = new AcfFieldProvider();
		$field    = $provider->get_fields( 2219 )[0];

		$this->assertTrue( $provider->save_value( 2219, $field, '2024-02-29' ) );
		$this->assertSame( '20240229', \ACF_Test_State::$values['2219:field_harvested'] );

		$this->assertTrue( $provider->save_value( 2219, $field, '' ) );
		$this->assertSame( '', \ACF_Test_State::$values['2219:field_harvested'], 'Clearing a date stores nothing, not a malformed date.' );
	}

	/**
	 * A date nobody changed goes back exactly as it was.
	 *
	 * Read, checked, sanitised and saved again, a stored date must come out
	 * byte for byte what ACF wrote — and the save must not be mistaken for a
	 * failure because ACF reports that nothing changed.
	 */
	public function test_an_unchanged_date_round_trips_unchanged(): void {
		$this->group_of( array( $this->field( 'date_picker', array(), 'harvested' ) ) );

		$provider  = new AcfFieldProvider();
		$sanitizer = new \Kanzoo\StoreManager\Fields\FieldSanitizer();
		$field     = $provider->get_fields( 2219 )[0];

		\ACF_Test_State::$values['2219:field_harvested'] = '20240131';

		$shown = $provider->get_value( 2219, $field );

		$this->assertSame( '', $sanitizer->validate( $field, $shown ) );
		$this->assertTrue( $provider->save_value( 2219, $field, $sanitizer->sanitize( $field, $shown ) ) );
		$this->assertSame( '20240131', \ACF_Test_State::$values['2219:field_harvested'] );
	}

	/**
	 * Only date pickers are converted.
	 *
	 * A date and time is stored as Y-m-d H:i:s by ACF itself, and eight
	 * digits in a text field are just eight digits.
	 */
	public function test_other_fields_that_look_like_dates_are_left_alone(): void {
		$this->group_of(
			array(
				$this->field( 'text', array(), 'batch_code' ),
				$this->field( 'date_time_picker', array(), 'launch' ),
			)
		);

		$provider = new AcfFieldProvider();
		$fields   = $provider->get_fields( 2219 );

		\ACF_Test_State::$values['2219:field_batch_code'] = '20240131';
		\ACF_Test_State::$values['2219:field_launch']     = '2024-01-31 09:30:00';

		$this->assertSame( '20240131', $provider->get_value( 2219, $fields[0] ) );
		$this->assertSame( '2024-01-31 09:30:00', $provider->get_value( 2219, $fields[1] ) );

		$provider->save_value( 2219, $fields[0], '2024-01-31' );

		$this->assertSame( '2024-01-31', \ACF_Test_State::$values['2219:field_batch_code'] );
	}

	/**
	 * A text area keeps the markup ACF holds in it.
	 *
	 * ACF stores a text area as typed. Stripping tags on save turned a link
	 * into plain words the first time somebody corrected a typo nearby.
	 */
	public function test_an_acf_text_area_keeps_its_markup(): void {
		$this->group_of( array( $this->field( 'textarea', array(), 'care' ) ) );

		$field     = ( new AcfFieldProvider() )->get_fields( 2219 )[0];
		$sanitizer = new \Kanzoo\StoreManager\Fields\FieldSanitizer();
		$typed     = "Wash cold.\n<a href=\"https://example.test/care\">Full guide</a> <strong>No bleach</strong><script>alert(1)</script>";

		$this->assertSame(
			"Wash cold.\n<a href=\"https://example.test/care\">Full guide</a> <strong>No bleach</strong>",
			$sanitizer->sanitize( $field, $typed )
		);
	}

	/**
	 * A time and a colour must be in the format ACF stores.
	 */
	public function test_time_and_colour_pickers_check_their_format(): void {
		$this->group_of(
			array(
				$this->field( 'time_picker', array(), 'opens' ),
				$this->field( 'color_picker', array(), 'glaze' ),
				$this->field( 'color_picker', array( 'enable_opacity' => 1 ), 'tint' ),
			)
		);

		list( $time, $colour, $tint ) = ( new AcfFieldProvider() )->get_fields( 2219 );
		$sanitizer                    = new \Kanzoo\StoreManager\Fields\FieldSanitizer();

		$this->assertSame( '', $sanitizer->validate( $time, '14:30' ) );
		$this->assertSame( '', $sanitizer->validate( $time, '09:05:59' ) );
		$this->assertSame( '14:30:00', $sanitizer->sanitize( $time, '14:30' ), 'A time is stored with its seconds, as ACF writes it.' );
		$this->assertSame( '09:05:59', $sanitizer->sanitize( $time, '09:05:59' ) );
		$this->assertNotSame( '', $sanitizer->validate( $time, '2pm' ) );
		$this->assertNotSame( '', $sanitizer->validate( $time, '24:00' ) );

		$this->assertSame( '', $sanitizer->validate( $colour, '#336699' ) );
		$this->assertSame( '', $sanitizer->validate( $colour, '#fff' ) );
		$this->assertNotSame( '', $sanitizer->validate( $colour, 'dark blue' ) );
		$this->assertNotSame( '', $sanitizer->validate( $colour, 'rgba(51, 102, 153, 0.5)' ), 'Without transparency ACF stores a hex code only.' );

		$this->assertSame( '', $sanitizer->validate( $tint, 'rgba(51, 102, 153, 0.5)' ) );
		$this->assertSame( '', $sanitizer->validate( $tint, '#336699' ) );
		$this->assertNotSame( '', $sanitizer->validate( $tint, 'rgba(51, 102)' ) );
		$this->assertStringContainsString( '14:30', $sanitizer->validate( $time, 'noon' ), 'The message says what is expected.' );
	}

	/**
	 * A warranty group: a switch, and a number shown only when it is on.
	 *
	 * @param array<int, array<int, array<string, string>>> $logic Conditions on the number.
	 */
	private function warranty_group( array $logic ): void {
		$this->group_of(
			array(
				$this->field( 'true_false', array( 'label' => 'Has warranty' ), 'has_warranty' ),
				$this->field(
					'number',
					array(
						'label'             => 'Warranty years',
						'conditional_logic' => $logic,
					),
					'warranty_years'
				),
			)
		);
	}

	/**
	 * One ACF rule about the warranty switch.
	 *
	 * @param string $operator ACF operator.
	 * @param string $value    Rule value.
	 * @param string $field    ACF key of the field the rule is about.
	 */
	private function rule( string $operator = '==', string $value = '1', string $field = 'field_has_warranty' ): array {
		return array(
			'field'    => $field,
			'operator' => $operator,
			'value'    => $value,
		);
	}

	/**
	 * The number field, by name, from what the provider offers.
	 *
	 * @param int $object_id Product id.
	 */
	private function years( int $object_id = 2219 ): ?FieldDefinition {
		foreach ( ( new AcfFieldProvider() )->get_fields( $object_id ) as $field ) {
			if ( 'warranty_years' === $field->key() ) {
				return $field;
			}
		}

		return null;
	}

	/**
	 * ACF's conditions reach the editor, naming fields the way it knows them.
	 *
	 * ACF names the field a rule depends on by its ACF key, which never
	 * reaches the browser. Without rewriting, every conditional field was
	 * shown all the time, whatever ACF would have done.
	 */
	public function test_conditions_reach_the_editor_by_field_name(): void {
		$this->warranty_group( array( array( $this->rule() ), array( $this->rule( '!=empty', '', 'field_warranty_years' ) ) ) );
		acf_test_approve( array( 'field_has_warranty', 'field_warranty_years' ) );

		$this->assertSame(
			array(
				array(
					array(
						'field'    => 'has_warranty',
						'operator' => '==',
						'value'    => '1',
					),
				),
				array(
					array(
						'field'    => 'warranty_years',
						'operator' => '!=empty',
						'value'    => '',
					),
				),
			),
			$this->years()->get( 'conditional' )
		);
	}

	/**
	 * Conditions the portal cannot follow leave the field always shown.
	 *
	 * An operator it does not know, or a rule about a field this product does
	 * not have: following half a set of rules could hide a field exactly when
	 * the half it skipped would have shown it.
	 */
	public function test_conditions_the_portal_cannot_follow_leave_the_field_shown(): void {
		acf_test_approve( array( 'field_has_warranty', 'field_warranty_years' ) );

		foreach ( array( $this->rule( '===' ), $this->rule( '==', '1', 'field_somewhere_else' ) ) as $unreadable ) {
			$this->warranty_group( array( array( $this->rule(), $unreadable ) ) );

			$this->assertSame( array(), $this->years()->get( 'conditional' ) );
		}
	}

	/**
	 * A rule about a field the portal does not show is decided on the server.
	 *
	 * Its value is looked up here and only the outcome is kept, so a value
	 * nobody approved for the portal never reaches the browser — and nobody
	 * can change it in the portal, so the outcome holds while the product is
	 * open.
	 */
	public function test_a_rule_about_a_field_not_shown_is_decided_on_the_server(): void {
		$this->warranty_group( array( array( $this->rule() ) ) );
		acf_test_approve( array( 'field_warranty_years' ) );

		\ACF_Test_State::$values['2219:field_has_warranty'] = '1';

		$years = $this->years();

		$this->assertNotNull( $years, 'The switch is on, so the number shows.' );
		$this->assertSame( array(), $years->get( 'conditional' ) );
		$this->assertStringNotContainsString( 'has_warranty', (string) wp_json_encode( $years->to_array() ), 'Nothing about the unapproved field is sent.' );

		\ACF_Test_State::$values['2219:field_has_warranty'] = '0';

		$this->assertNull( $this->years(), 'The switch is off, so the number is never shown.' );

		// A product being created has nothing stored, and the switch has no
		// default, so it is off.
		$this->assertNull( $this->years( 0 ) );
	}

	/**
	 * Nothing stored reads as the field's default, as ACF reads it, for a
	 * product being created and for one that exists alike. Deciding the new
	 * product's form on an empty value would offer a field the created
	 * product then does not have, and drop what was typed into it.
	 */
	public function test_a_rule_about_a_field_not_shown_uses_its_default(): void {
		$this->group_of(
			array(
				$this->field(
					'true_false',
					array(
						'label'         => 'Use the standard care text',
						'default_value' => 1,
					),
					'has_warranty'
				),
				$this->field(
					'number',
					array(
						'label'             => 'Warranty years',
						'conditional_logic' => array( array( $this->rule( '==', '0' ) ) ),
					),
					'warranty_years'
				),
			)
		);
		acf_test_approve( array( 'field_warranty_years' ) );

		$this->assertNull( $this->years( 0 ), 'On a new product the switch is on by default, so the number is not offered.' );
		$this->assertNull( $this->years(), 'Nor on a product with nothing stored for the switch.' );

		\ACF_Test_State::$values['2219:field_has_warranty'] = '0';

		$this->assertNotNull( $this->years(), 'Switched off, the number is offered.' );
	}

	/**
	 * Rules decided on the server combine with the ones the editor follows.
	 */
	public function test_decided_and_followed_rules_combine(): void {
		$this->group_of(
			array(
				$this->field( 'true_false', array(), 'has_warranty' ),
				$this->field( 'text', array(), 'internal_code' ),
				$this->field(
					'number',
					array(
						'conditional_logic' => array(
							// Can never hold here: the code is not "B".
							array( $this->rule( '==', 'B', 'field_internal_code' ), $this->rule() ),
							// Holds for the code, so only the switch is left.
							array( $this->rule( '==contains', 'A', 'field_internal_code' ), $this->rule( '!=', '1' ) ),
						),
					),
					'warranty_years'
				),
			)
		);
		acf_test_approve( array( 'field_has_warranty', 'field_warranty_years' ) );

		\ACF_Test_State::$values['2219:field_internal_code'] = 'A-17';

		$this->assertSame(
			array(
				array(
					array(
						'field'    => 'has_warranty',
						'operator' => '!=',
						'value'    => '1',
					),
				),
			),
			$this->years()->get( 'conditional' )
		);
	}

	/**
	 * Fields a seamless clone brings in are not offered.
	 *
	 * ACF splices a seamless clone's fields into the group as if they were
	 * its own, under composite keys and marked `_clone`. Where their values
	 * are stored depends on the clone's settings, which the portal does not
	 * model, so they stay in the WordPress admin.
	 */
	public function test_fields_brought_in_by_a_clone_are_not_offered(): void {
		$this->group_of(
			array(
				$this->field( 'text', array(), 'sub_title' ),
				$this->field(
					'text',
					array(
						'key'    => 'field_shared_field_dimensions',
						'_clone' => 'field_shared',
						'_name'  => 'dimensions',
					),
					'shared_dimensions'
				),
			)
		);
		acf_test_approve( array( 'field_sub_title', 'field_shared_field_dimensions' ) );

		$provider = new AcfFieldProvider();

		$this->assertSame( array( 'sub_title' ), array_map( static fn ( $f ) => $f->key(), $provider->get_fields( 2219 ) ) );

		$listed = array_column( $provider->discover()[0]['fields'], null, 'name' );

		$this->assertFalse( $listed['shared_dimensions']['supported'], 'The settings screen cannot switch it on.' );
		$this->assertNotSame( '', $listed['shared_dimensions']['reason'] );
	}

	/**
	 * The settings screen says whether a field's conditions are followed.
	 */
	public function test_the_settings_screen_is_told_whether_conditions_are_followed(): void {
		$this->group_of(
			array(
				$this->field( 'true_false', array(), 'has_warranty' ),
				$this->field( 'number', array( 'conditional_logic' => array( array( $this->rule() ) ) ), 'followed' ),
				$this->field( 'number', array( 'conditional_logic' => array( array( $this->rule( '===' ) ) ) ), 'not_followed' ),
				$this->field( 'number', array( 'conditional_logic' => 0 ), 'plain' ),
			)
		);

		$listed = array_column( ( new AcfFieldProvider() )->discover()[0]['fields'], 'conditional', 'name' );

		$this->assertSame( 'followed', $listed['followed'] );
		$this->assertSame( 'always', $listed['not_followed'] );
		$this->assertSame( '', $listed['plain'] );
	}

	/**
	 * A type the provider refuses is named in the reason it gives.
	 */
	public function test_an_unknown_kind_of_field_is_named_in_its_reason(): void {
		$this->assertStringContainsString( 'icon_picker', AcfFieldProvider::unsupported_reason( 'icon_picker' ) );
		$this->assertSame( '', AcfFieldProvider::unsupported_reason( 'text' ) );
	}

	/**
	 * An empty multi-value field reads as an empty list, not an empty string.
	 *
	 * The editor renders a list control from it; a string would make it render
	 * nothing at all.
	 */
	public function test_an_empty_list_field_reads_as_a_list(): void {
		$this->group_of(
			array( $this->field( 'checkbox', array( 'choices' => array( 'a' => 'A' ) ), 'tags' ) )
		);

		$provider = new AcfFieldProvider();
		$field    = $provider->get_fields( 2219 )[0];

		$this->assertSame( array(), $provider->get_value( 2219, $field ) );
	}

	/**
	 * A checkbox field holding one stored value, as one changed from a radio
	 * or select does, reads as a list of that value, the way ACF reads it.
	 * Read as nothing ticked, the next save would write a list without it.
	 */
	public function test_a_single_stored_value_reads_as_a_list_of_one(): void {
		$this->group_of(
			array(
				$this->field(
					'checkbox',
					array(
						'choices' => array(
							'red'  => 'Red',
							'blue' => 'Blue',
						),
					),
					'colours'
				),
			)
		);

		$provider = new AcfFieldProvider();
		$field    = $provider->get_fields( 2219 )[0];

		\ACF_Test_State::$values[ '2219:' . $field->storage( 'key' ) ] = 'red';

		$this->assertSame( array( 'red' ), $provider->get_value( 2219, $field ) );
	}

	/**
	 * A required true/false has to be switched on, as ACF itself insists.
	 * Any other switch may be left off.
	 */
	public function test_a_required_switch_has_to_be_on(): void {
		$this->group_of(
			array(
				$this->field(
					'true_false',
					array(
						'label'    => 'Safety sheet checked',
						'required' => 1,
					),
					'safety_checked'
				),
				$this->field( 'true_false', array( 'label' => 'Gift wrap' ), 'gift_wrap' ),
			)
		);

		$fields    = ( new AcfFieldProvider() )->get_fields( 2219 );
		$sanitizer = new FieldSanitizer();

		$this->assertNotSame( '', $sanitizer->validate( $fields[0], false ), 'A required switch left off is refused.' );
		$this->assertSame( '', $sanitizer->validate( $fields[0], true ) );
		$this->assertSame( '', $sanitizer->validate( $fields[1], false ), 'Off is an answer for any other switch.' );
	}

	/**
	 * ACF's own settings carry across to the portal's control.
	 */
	public function test_acf_settings_carry_across(): void {
		$this->group_of(
			array(
				$this->field(
					'number',
					array(
						'label'        => 'Craft time',
						'instructions' => 'Hours of work.',
						'placeholder'  => 'e.g. 32',
						'required'     => 1,
						'min'          => 1,
						'max'          => 500,
					),
					'craft_time'
				),
			)
		);

		$field = ( new AcfFieldProvider() )->get_fields( 2219 )[0];

		$this->assertSame( 'Hours of work.', $field->get( 'description' ) );
		$this->assertSame( 'e.g. 32', $field->get( 'placeholder' ) );
		$this->assertTrue( (bool) $field->get( 'required' ) );
		$this->assertSame( 1.0, $field->get( 'validation' )['min'] );
		$this->assertSame( 500.0, $field->get( 'validation' )['max'] );
	}

	/**
	 * A gallery's smallest and largest sizes carry across from ACF.
	 */
	public function test_a_gallery_carries_its_limits_across(): void {
		$this->group_of(
			array(
				$this->field(
					'gallery',
					array(
						'min' => 2,
						'max' => 6,
					),
					'process'
				),
				$this->field(
					'gallery',
					array(
						'min' => '',
						'max' => 0,
					),
					'extras'
				),
			)
		);

		list( $limited, $open ) = ( new AcfFieldProvider() )->get_fields( 2219 );

		$this->assertSame( 2, $limited->get( 'validation' )['minItems'] );
		$this->assertSame( 6, $limited->get( 'validation' )['maxItems'] );
		$this->assertSame( array(), $open->get( 'validation' ), 'No limit set in ACF means none here.' );
	}

	/**
	 * A new product is offered the fields it will have once it exists.
	 *
	 * ACF resolves groups from the object, and a product being created has no
	 * object to resolve from, so the post type has to stand in for it.
	 */
	public function test_a_product_being_created_is_offered_its_fields(): void {
		$this->group_of( array( $this->field( 'text' ) ) );

		$this->assertCount( 1, ( new AcfFieldProvider() )->get_fields( 0, FieldDefinition::SCOPE_PRODUCT ) );
	}

	/**
	 * The portal and the diagnostics screen agree on what ACF types work.
	 *
	 * The administrator settings screen tells whoever configures the portal
	 * which of their ACF fields will appear in it. That answer came from a
	 * second, hand-maintained list, and the two had already drifted: a button
	 * group was editable in the portal while the screen said it was not. A
	 * diagnostic that disagrees with the code is worse than no diagnostic,
	 * because it is believed.
	 */
	public function test_the_diagnostics_screen_agrees_with_the_provider(): void {
		$inspector = new \Kanzoo\StoreManager\Diagnostics\SiteInspector();
		$reported  = array();

		foreach ( AcfFieldProvider::supported_acf_types() as $type ) {
			$reported[ $type ] = true;
		}

		foreach ( array( 'repeater', 'flexible_content', 'relationship', 'clone', 'group', 'message', 'tab' ) as $unsupported ) {
			$this->assertArrayNotHasKey( $unsupported, $reported, $unsupported . ' cannot be round-tripped and must not be listed.' );
		}

		$this->group_of(
			array_map(
				fn ( string $type ) => $this->field( $type, array(), 'f_' . $type ),
				AcfFieldProvider::supported_acf_types()
			)
		);

		$offered = array_map(
			static fn ( $f ) => (string) $f->storage( 'acfType', '' ),
			( new AcfFieldProvider() )->get_fields( 2219 )
		);

		$this->assertSame(
			AcfFieldProvider::supported_acf_types(),
			$offered,
			'Every type the provider says it supports must actually produce a field.'
		);

		$this->assertIsArray( $inspector->acf_groups() );
	}

	/**
	 * A group attached to one product or one variation by its id is found.
	 *
	 * ACF stores the id as text. Only whole numbers are ids: anything else,
	 * including a number with a line break after it, points at nothing.
	 */
	public function test_a_group_attached_to_one_post_by_id_is_scoped_to_it(): void {
		\WC_Test_State::$products[40] = new \WC_Product_Simple( 40 );
		\WC_Test_State::$products[41] = new \WC_Product_Variation( 41 );
		$rule                         = static function ( string $value ): array {
			return array(
				array(
					array(
						'param'    => 'post',
						'operator' => '==',
						'value'    => $value,
					),
				),
			);
		};

		$this->assertSame( array( FieldDefinition::SCOPE_PRODUCT ), AcfFieldProvider::scopes_targeted( $rule( '40' ) ) );
		$this->assertSame( array( FieldDefinition::SCOPE_VARIATION ), AcfFieldProvider::scopes_targeted( $rule( '41' ) ) );
		$this->assertSame( array(), AcfFieldProvider::scopes_targeted( $rule( '40abc' ) ) );
		$this->assertSame( array(), AcfFieldProvider::scopes_targeted( $rule( "40\n" ) ) );
		$this->assertSame( array(), AcfFieldProvider::scopes_targeted( $rule( '' ) ) );
	}

	/**
	 * A group with a location of its own.
	 *
	 * @param string                           $key      Group key.
	 * @param string                           $title    Group title.
	 * @param array<int, array<string, mixed>> $rules    Rules that must all hold.
	 * @param array<int, array<string, mixed>> $fields   Raw ACF fields.
	 */
	private function add_group( string $key, string $title, array $rules, array $fields ): void {
		\ACF_Test_State::$groups[]   = array(
			'key'      => $key,
			'title'    => $title,
			'location' => array( $rules ),
			'fields'   => $fields,
		);
		\ACF_Test_State::$post_types = array( 2219 => 'product' );
	}

	/**
	 * A group limited to the back end reaches the portal.
	 *
	 * ACF answers "Current User is Viewing back end" with is_admin(), false for
	 * every portal request, so such a group was listed and approved on the
	 * Extra fields page, shown in wp-admin, and never shown in the portal.
	 */
	public function test_a_group_for_the_back_end_reaches_the_portal(): void {
		$product = array(
			'param' => 'post_type',
			'value' => 'product',
		);

		$this->add_group(
			'group_back',
			'Back office',
			array(
				$product,
				array(
					'param'    => 'current_user',
					'operator' => '==',
					'value'    => 'viewing_back',
				),
			),
			array( $this->field( 'text', array(), 'back_note' ) )
		);
		$this->add_group(
			'group_front',
			'Front end only',
			array(
				$product,
				array(
					'param'    => 'current_user',
					'operator' => '==',
					'value'    => 'viewing_front',
				),
			),
			array( $this->field( 'text', array(), 'front_note' ) )
		);
		$this->add_group(
			'group_not_back',
			'Not the back end',
			array(
				$product,
				array(
					'param'    => 'current_user',
					'operator' => '!=',
					'value'    => 'viewing_back',
				),
			),
			array( $this->field( 'text', array(), 'not_back_note' ) )
		);

		$keys = array_map( static fn ( $f ) => $f->key(), ( new AcfFieldProvider() )->get_fields( 2219 ) );

		$this->assertSame( array( 'back_note' ), $keys, 'The portal is the back end: back-end groups apply, front-end ones do not.' );
	}

	/**
	 * Treating the portal as the back end ends with the question.
	 *
	 * The answer is hooked into ACF only while the portal asks which groups
	 * apply, so nothing else on the site ever sees it.
	 */
	public function test_the_back_end_answer_is_not_left_hooked(): void {
		$this->group_of( array( $this->field( 'text' ) ) );

		( new AcfFieldProvider() )->get_fields( 2219 );

		$this->assertSame( array(), array_values( $GLOBALS['kzsm_test_filters']['acf/location/match_rule/type=current_user'] ?? array() ) );
		$this->assertFalse(
			AcfFieldProvider::as_back_end(
				false,
				array(
					'param' => 'current_user',
					'value' => 'viewing_front',
				)
			)
		);
		$this->assertTrue(
			AcfFieldProvider::as_back_end(
				true,
				array(
					'param' => 'current_user',
					'value' => 'logged_in',
				)
			),
			'Other values are ACF\'s to decide.'
		);
	}

	/**
	 * An approved field ACF does not load for the portal is noted.
	 *
	 * The Extra fields page runs inside wp-admin, where a group a theme
	 * registers only for the admin is loaded, so nothing there looked wrong.
	 * The portal notes the approved fields it could not find, the page shows
	 * the note, and the note clears once the field is loaded again.
	 */
	public function test_approved_fields_acf_does_not_load_are_noted(): void {
		$this->group_of( array( $this->field( 'text' ) ) );
		acf_test_approve( array( 'field_sub_title', 'field_admin_only' ) );

		( new AcfFieldProvider() )->get_fields( 2219 );

		$this->assertSame( array( 'acf:field_admin_only' ), AcfFieldProvider::not_loaded() );

		$this->add_group(
			'group_admin',
			'Admin',
			array(
				array(
					'param' => 'post_type',
					'value' => 'product',
				),
			),
			array( $this->field( 'text', array(), 'admin_only' ) )
		);

		( new AcfFieldProvider() )->get_fields( 2219 );

		$this->assertSame( array(), AcfFieldProvider::not_loaded(), 'Loaded again, so no longer noted.' );
	}

	/**
	 * A field switched off is not noted, whether ACF loads it or not.
	 */
	public function test_a_field_switched_off_is_not_noted(): void {
		$this->group_of( array( $this->field( 'text' ) ) );
		acf_test_approve( array(), array( 'field_gone' => array( 'enabled' => false ) ) );

		( new AcfFieldProvider() )->get_fields( 2219 );

		$this->assertSame( array(), AcfFieldProvider::not_loaded() );
	}

	/**
	 * A name the portal refuses cannot be approved.
	 *
	 * The portal leaves alone a name WordPress keeps for itself, such as one
	 * starting with an underscore. It was offered for approval all the same,
	 * and then never appeared.
	 */
	public function test_a_reserved_name_is_not_offered_for_approval(): void {
		$this->group_of(
			array(
				$this->field( 'text', array(), '_hidden_code' ),
				$this->field( 'text', array(), 'shown' ),
			)
		);

		$listed = array_column( ( new AcfFieldProvider() )->discover()[0]['fields'], null, 'name' );

		$this->assertFalse( $listed['_hidden_code']['supported'] );
		$this->assertStringContainsString( '_hidden_code', $listed['_hidden_code']['reason'] );
		$this->assertTrue( $listed['shown']['supported'] );
	}

	/**
	 * Fields that share a name are told so.
	 *
	 * The portal knows a field by its name, so of two approved fields with one
	 * name on products only the first appeared. Fields that share a name only
	 * across products and variations do not collide and are not marked.
	 */
	public function test_fields_sharing_a_name_are_marked(): void {
		$product   = array(
			'param' => 'post_type',
			'value' => 'product',
		);
		$variation = array(
			'param' => 'post_type',
			'value' => 'product_variation',
		);

		$this->add_group( 'group_a', 'Details', array( $product ), array( $this->field( 'text', array( 'label' => 'Subtitle' ), 'subtitle' ), $this->field( 'text', array( 'label' => 'Maker' ), 'maker' ) ) );
		$this->add_group(
			'group_b',
			'Marketing',
			array( $product ),
			array(
				$this->field(
					'text',
					array(
						'key'   => 'field_b_subtitle',
						'label' => 'Tagline',
					),
					'subtitle'
				),
			)
		);
		$this->add_group(
			'group_c',
			'Variation details',
			array( $variation ),
			array(
				$this->field(
					'text',
					array(
						'key'   => 'field_c_maker',
						'label' => 'Maker',
					),
					'maker'
				),
			)
		);

		$groups = array_column( ( new AcfFieldProvider() )->discover(), null, 'key' );
		$fields = static fn ( string $group ) => array_column( $groups[ $group ]['fields'], null, 'label' );

		$this->assertSame( array( 'Marketing › Tagline' ), $fields( 'group_a' )['Subtitle']['sharesName'] );
		$this->assertSame( array( 'Details › Subtitle' ), $fields( 'group_b' )['Tagline']['sharesName'] );
		$this->assertArrayNotHasKey( 'sharesName', $fields( 'group_a' )['Maker'], 'A product field and a variation field do not collide.' );
	}
}
