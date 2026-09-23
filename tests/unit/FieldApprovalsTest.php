<?php
/**
 * Fields the portal finds on its own are shown only once approved.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Fields\FieldApprovals;
use Kanzoo\StoreManager\Fields\FieldDefinition;
use Kanzoo\StoreManager\Fields\FieldRegistry;
use Kanzoo\StoreManager\Fields\FieldValues;
use Kanzoo\StoreManager\Fields\Providers\MetaFieldProvider;
use Kanzoo\StoreManager\Integrations\Acf\AcfFieldProvider;
use Kanzoo\StoreManager\Settings;
use PHPUnit\Framework\TestCase;

/**
 * An ACF field being attached to products says that somebody wanted it stored
 * on a product. It does not say the shop floor should edit it: a wholesale
 * cost, a supplier's reference and a feed's sync flag all live on products too.
 *
 * Up to 1.1 every ACF field the portal could render appeared in the editor the
 * moment it existed. These tests hold the replacement: nothing ACF offers is
 * shown or written until an administrator approves it by its ACF key, and a
 * field nobody approved keeps its stored value whatever a request says.
 */
final class FieldApprovalsTest extends TestCase {

	/**
	 * Start each test with an empty ACF and nothing approved.
	 */
	protected function setUp(): void {
		parent::setUp();

		\ACF_Test_State::reset();
		\WC_Test_State::$options['kzsm_settings'] = array();
		Settings::flush();
	}

	/**
	 * A registry wired the way the plugin wires it.
	 */
	private function registry(): FieldRegistry {
		$registry = new FieldRegistry();
		$acf      = new AcfFieldProvider();

		$registry->add_provider( new MetaFieldProvider() );
		$registry->add_provider( $acf );
		$registry->add_section_source( array( $acf, 'register_sections' ) );

		return $registry;
	}

	/**
	 * A product carrying one group with a public field, a private one, a
	 * password and a repeater.
	 */
	private function product_with_fields(): void {
		\ACF_Test_State::$groups     = array(
			array(
				'key'      => 'group_product_info',
				'title'    => 'Product Information',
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
						'key'   => 'field_material',
						'name'  => 'material',
						'label' => 'Material',
						'type'  => 'text',
					),
					array(
						'key'   => 'field_wholesale_cost',
						'name'  => 'wholesale_cost',
						'label' => 'Wholesale Cost',
						'type'  => 'number',
					),
					array(
						'key'   => 'field_feed_token',
						'name'  => 'feed_token',
						'label' => 'Feed Token',
						'type'  => 'password',
					),
					array(
						'key'        => 'field_care_steps',
						'name'       => 'care_steps',
						'label'      => 'Care Steps',
						'type'       => 'repeater',
						'sub_fields' => array(),
					),
					array(
						'key'   => 'field_tab',
						'name'  => '',
						'label' => 'Details tab',
						'type'  => 'tab',
					),
				),
			),
		);
		\ACF_Test_State::$post_types = array( 2219 => 'product' );
		\ACF_Test_State::$values     = array(
			'2219:field_material'       => 'Linen',
			'2219:field_wholesale_cost' => '12.40',
			'2219:field_feed_token'     => 'sk_live_do_not_show',
		);
	}

	/**
	 * Keys of the fields the editor would be given.
	 *
	 * @param FieldRegistry $registry Registry.
	 *
	 * @return array<int, string>
	 */
	private function offered( FieldRegistry $registry ): array {
		return array_column( ( new FieldValues( $registry ) )->payload( 2219 )['fields'], 'key' );
	}

	/**
	 * Nothing ACF offers is shown before anybody has reviewed it.
	 */
	public function test_no_acf_field_is_shown_until_approved(): void {
		$this->product_with_fields();

		$this->assertSame( array(), $this->offered( $this->registry() ) );
	}

	/**
	 * An approved field is shown; the fields beside it are not.
	 */
	public function test_only_approved_fields_are_shown(): void {
		$this->product_with_fields();
		\acf_test_approve( array( 'field_material' ) );

		$this->assertSame( array( 'material' ), $this->offered( $this->registry() ) );
	}

	/**
	 * A field an administrator reviewed and left off stays hidden.
	 */
	public function test_a_reviewed_and_disabled_field_stays_hidden(): void {
		$this->product_with_fields();
		\acf_test_approve(
			array( 'field_material' ),
			array( 'field_wholesale_cost' => array( 'enabled' => false ) )
		);

		$this->assertSame( array( 'material' ), $this->offered( $this->registry() ) );
	}

	/**
	 * A request cannot write a field nobody approved, and its value survives.
	 */
	public function test_an_unapproved_field_in_a_request_is_never_written(): void {
		$this->product_with_fields();
		\acf_test_approve( array( 'field_material' ) );

		$errors = ( new FieldValues( $this->registry() ) )->save(
			2219,
			array(
				'material'       => 'Hemp',
				'wholesale_cost' => '0.01',
				'feed_token'     => 'stolen',
			)
		);

		$this->assertSame( array(), $errors );
		$this->assertSame( array( 'field_material' ), \ACF_Test_State::$written_with, 'Only the approved field was written.' );
		$this->assertSame( '12.40', \ACF_Test_State::$values['2219:field_wholesale_cost'] );
		$this->assertSame( 'sk_live_do_not_show', \ACF_Test_State::$values['2219:field_feed_token'] );
	}

	/**
	 * A password field is never offered, even when a setting says it is approved.
	 */
	public function test_a_password_field_is_never_offered(): void {
		$this->product_with_fields();
		\acf_test_approve( array( 'field_material', 'field_feed_token' ) );

		$payload = ( new FieldValues( $this->registry() ) )->payload( 2219 );

		$this->assertSame( array( 'material' ), array_column( $payload['fields'], 'key' ) );
		$this->assertStringNotContainsString( 'sk_live_do_not_show', (string) wp_json_encode( $payload ) );
	}

	/**
	 * A field that holds a structure is refused, however it is approved.
	 */
	public function test_a_repeater_is_never_offered(): void {
		$this->product_with_fields();
		\acf_test_approve( array( 'field_care_steps' ) );

		$this->assertSame( array(), $this->offered( $this->registry() ) );
	}

	/**
	 * An approval follows the field's key, not its name or its label.
	 */
	public function test_an_approval_survives_a_rename(): void {
		$this->product_with_fields();
		\acf_test_approve( array( 'field_material' ) );

		\ACF_Test_State::$groups[0]['fields'][0]['name']  = 'fabric';
		\ACF_Test_State::$groups[0]['fields'][0]['label'] = 'Fabric';

		$this->assertSame( array( 'fabric' ), $this->offered( $this->registry() ) );
	}

	/**
	 * An approval does not pass to a different field that takes over a name.
	 */
	public function test_an_approval_does_not_pass_to_a_new_field_with_the_same_name(): void {
		$this->product_with_fields();
		\acf_test_approve( array( 'field_material' ) );

		\ACF_Test_State::$groups[0]['fields'][0]['key'] = 'field_material_v2';

		$this->assertSame( array(), $this->offered( $this->registry() ) );
	}

	/**
	 * The administrator's label, section, order and lock are applied.
	 */
	public function test_presentation_choices_are_applied(): void {
		$this->product_with_fields();
		\acf_test_approve(
			array( 'field_material' ),
			array(
				'field_material' => array(
					'enabled'  => true,
					'label'    => 'What it is made of',
					'section'  => 'product_details',
					'order'    => 5,
					'readonly' => true,
				),
			)
		);

		$field = ( new FieldValues( $this->registry() ) )->payload( 2219 )['fields'][0];

		$this->assertSame( 'What it is made of', $field['label'] );
		$this->assertSame( 'product_details', $field['section'] );
		$this->assertSame( 5, $field['order'] );
		$this->assertFalse( $field['editable'] );
		$this->assertSame( 'text', $field['type'], 'An approval can present a field differently, never change what it is.' );
	}

	/**
	 * A field locked in the settings is not written even if a request sends it.
	 */
	public function test_a_locked_field_is_not_written(): void {
		$this->product_with_fields();
		\acf_test_approve(
			array( 'field_material' ),
			array(
				'field_material' => array(
					'enabled'  => true,
					'readonly' => true,
				),
			)
		);

		( new FieldValues( $this->registry() ) )->save( 2219, array( 'material' => 'Hemp' ) );

		$this->assertSame( array(), \ACF_Test_State::$written_with );
		$this->assertSame( 'Linen', \ACF_Test_State::$values['2219:field_material'] );
	}

	/**
	 * The fields an administrator types in by hand need no second approval.
	 */
	public function test_hand_made_fields_need_no_approval(): void {
		\WC_Test_State::$options['kzsm_settings'] = array(
			'custom_fields' => array(
				array(
					'key'   => 'care_notes',
					'label' => 'Care notes',
					'type'  => 'textarea',
				),
			),
		);
		Settings::flush();

		$this->assertSame( array( 'care_notes' ), $this->offered( $this->registry() ) );
	}

	/**
	 * A hidden field cannot shadow an approved one with the same name.
	 */
	public function test_a_hidden_field_does_not_shadow_an_approved_one(): void {
		$this->product_with_fields();

		\ACF_Test_State::$groups[] = array(
			'key'      => 'group_later',
			'title'    => 'Later Group',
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
					'key'   => 'field_material_public',
					'name'  => 'material',
					'label' => 'Material (public)',
					'type'  => 'text',
				),
			),
		);

		\acf_test_approve( array( 'field_material_public' ) );

		$fields = ( new FieldValues( $this->registry() ) )->payload( 2219 )['fields'];

		$this->assertCount( 1, $fields );
		$this->assertSame( 'Material (public)', $fields[0]['label'] );
	}

	/**
	 * The settings screen is told about every field, supported or not, and why.
	 */
	public function test_discovery_reports_every_field_with_a_reason(): void {
		$this->product_with_fields();

		$groups = ( new AcfFieldProvider() )->discover();

		$this->assertCount( 1, $groups );

		$fields = array();

		foreach ( $groups[0]['fields'] as $field ) {
			$fields[ $field['name'] ] = $field;
		}

		$this->assertSame( array( 'material', 'wholesale_cost', 'feed_token', 'care_steps' ), array_keys( $fields ), 'A tab arranges the form and holds nothing, so it is not listed.' );
		$this->assertSame( 'acf:field_material', $fields['material']['id'] );
		$this->assertTrue( $fields['material']['supported'] );
		$this->assertFalse( $fields['feed_token']['supported'] );
		$this->assertStringContainsString( 'secret', $fields['feed_token']['reason'] );
		$this->assertFalse( $fields['care_steps']['supported'] );
		$this->assertNotSame( '', $fields['care_steps']['reason'] );
	}

	/**
	 * A group attached only to a product category is still found for review.
	 *
	 * ACF does not match such a group against "a product" in general, so asking
	 * it by post type alone would leave the group unlisted — and unapprovable.
	 */
	public function test_discovery_finds_groups_attached_by_category_or_to_one_product(): void {
		\ACF_Test_State::$groups = array(
			array(
				'key'      => 'group_shoes',
				'title'    => 'Shoe sizing',
				'location' => array(
					array(
						array(
							'param'    => 'post_taxonomy',
							'operator' => '==',
							'value'    => 'product_cat:shoes',
						),
					),
				),
				'fields'   => array(
					array(
						'key'   => 'field_last',
						'name'  => 'last',
						'label' => 'Last',
						'type'  => 'text',
					),
				),
			),
			array(
				'key'      => 'group_blog',
				'title'    => 'Blog extras',
				'location' => array(
					array(
						array(
							'param'    => 'post_type',
							'operator' => '==',
							'value'    => 'post',
						),
					),
				),
				'fields'   => array(
					array(
						'key'   => 'field_byline',
						'name'  => 'byline',
						'label' => 'Byline',
						'type'  => 'text',
					),
				),
			),
			array(
				'key'      => 'group_not_products',
				'title'    => 'Everything but products',
				'location' => array(
					array(
						array(
							'param'    => 'post_type',
							'operator' => '!=',
							'value'    => 'product',
						),
					),
				),
				'fields'   => array(),
			),
		);

		$found = array();

		foreach ( ( new AcfFieldProvider() )->discover() as $group ) {
			$found[ $group['title'] ] = $group['scopes'];
		}

		$this->assertArrayHasKey( 'Shoe sizing', $found, 'A group attached by category was not listed, so it could never be approved.' );
		$this->assertSame( array( FieldDefinition::SCOPE_PRODUCT ), $found['Shoe sizing'] );
		$this->assertArrayNotHasKey( 'Blog extras', $found, 'A group for blog posts is not a product field group.' );

		/*
		 * "Not a product" is still true of a variation, so ACF applies this
		 * group to variations, and so would the portal once approved. It is
		 * listed under variations for exactly that reason, and nowhere else.
		 */
		$this->assertSame( array( FieldDefinition::SCOPE_VARIATION ), $found['Everything but products'] );
	}

	/**
	 * Stored decisions are cleaned before they can decide anything.
	 */
	public function test_decisions_are_sanitised(): void {
		$clean = FieldApprovals::sanitize(
			array(
				'acf:field_ok'         => array(
					'enabled' => '1',
					'label'   => '<b>Material</b>',
					'section' => 'somewhere_else',
					'order'   => '99999999',
				),
				'acf:field_blank'      => array(
					'enabled' => '0',
					'order'   => '',
				),
				'not an id'            => array( 'enabled' => '1' ),
				'acf:field_x" onclick' => array( 'enabled' => '1' ),
				'acf:field_scalar'     => 'yes',
			)
		);

		$this->assertSame( array( 'acf:field_ok', 'acf:field_blank' ), array_keys( $clean ) );
		$this->assertTrue( $clean['acf:field_ok']['enabled'] );
		$this->assertSame( 'Material', $clean['acf:field_ok']['label'] );
		$this->assertSame( '', $clean['acf:field_ok']['section'], 'Only the listed sections can be chosen.' );
		$this->assertSame( 10000, $clean['acf:field_ok']['order'] );
		$this->assertFalse( $clean['acf:field_blank']['enabled'] );
		$this->assertNull( $clean['acf:field_blank']['order'] );
	}

	/**
	 * A definition with no reference of its own can never be approved.
	 */
	public function test_a_field_without_a_stable_reference_cannot_be_approved(): void {
		$definition = FieldDefinition::from_array(
			array(
				'key'      => 'orphan',
				'provider' => 'acf',
				'type'     => 'text',
			)
		);

		$this->assertNotNull( $definition );
		$this->assertSame( '', FieldApprovals::id_for( $definition ) );
		$this->assertNull( FieldApprovals::apply( $definition ) );
	}
}
