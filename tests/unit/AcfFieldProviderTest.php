<?php
/**
 * The Advanced Custom Fields integration.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Fields\FieldDefinition;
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
}
