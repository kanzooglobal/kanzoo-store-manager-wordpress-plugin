<?php
/**
 * Fields an administrator added by hand.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Fields\FieldDefinition;
use Kanzoo\StoreManager\Fields\Providers\MetaFieldProvider;
use Kanzoo\StoreManager\Settings;
use PHPUnit\Framework\TestCase;
use WC_Test_State;

/**
 * A field added by hand under a name something else already keeps must not
 * write over what is kept there.
 */
final class MetaFieldProviderTest extends TestCase {

	/**
	 * One hand-added text field, "material".
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();
		WC_Test_State::$options['kzsm_settings'] = array(
			'custom_fields' => array(
				array(
					'key'   => 'material',
					'label' => 'Material',
					'type'  => 'text',
				),
			),
		);
		Settings::flush();
	}

	/**
	 * A value ACF keeps is left to ACF: the hand-added field is not offered
	 * on that product, and cannot be written there.
	 */
	public function test_a_value_acf_keeps_is_left_to_acf(): void {
		WC_Test_State::$meta[42] = array(
			'material'  => 'a:2:{i:0;s:3:"oak";i:1;s:3:"ash";}',
			'_material' => 'field_5f1a2b3c',
		);

		$provider = new MetaFieldProvider();

		$this->assertSame( array(), $provider->get_fields( 42 ) );

		$field = $provider->get_fields( 0 )[0];

		$this->assertInstanceOf( \WP_Error::class, $provider->save_value( 42, $field, 'Pine' ) );
		$this->assertSame( 'a:2:{i:0;s:3:"oak";i:1;s:3:"ash";}', WC_Test_State::$meta[42]['material'] );
	}

	/**
	 * A name an ACF group on products uses is left to ACF even where ACF has
	 * saved nothing yet: on a product being created, and on one made in the
	 * portal or imported. Otherwise the text box added by hand is offered,
	 * writes its text under ACF's name, and the ACF field is never offered
	 * there again.
	 */
	public function test_a_name_acf_uses_is_left_to_acf_before_acf_saves_anything(): void {
		\ACF_Test_State::reset();
		\ACF_Test_State::$groups     = array(
			array(
				'key'      => 'group_materials',
				'title'    => 'Materials',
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
						'key'     => 'field_material',
						'name'    => 'material',
						'label'   => 'Material',
						'type'    => 'checkbox',
						'choices' => array( 'wool' => 'Wool' ),
					),
				),
			),
		);
		\ACF_Test_State::$post_types = array( 42 => 'product' );
		WC_Test_State::$meta[42]     = array();

		$provider = new MetaFieldProvider();

		$this->assertSame( array(), $provider->get_fields( 0 ), 'Not offered on a new product.' );
		$this->assertSame( array(), $provider->get_fields( 42 ), 'Not offered on a product ACF has not saved.' );

		$field = FieldDefinition::from_array(
			array(
				'key'      => 'material',
				'label'    => 'Material',
				'type'     => 'text',
				'provider' => 'meta',
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $provider->save_value( 42, $field, 'wool, cotton' ) );
		$this->assertArrayNotHasKey( 'material', WC_Test_State::$meta[42] );

		\ACF_Test_State::reset();
	}

	/**
	 * A list stored under a single-value field is shown read-only, and a save
	 * cannot write one value over it.
	 */
	public function test_a_list_under_a_single_value_field_is_left_alone(): void {
		WC_Test_State::$meta[42] = array( 'material' => array( 'oak', 'ash' ) );

		$provider = new MetaFieldProvider();
		$field    = $provider->get_fields( 42 )[0];

		$this->assertTrue( (bool) $field->get( 'readonly' ) );
		$this->assertInstanceOf( \WP_Error::class, $provider->save_value( 42, $field, 'Pine' ) );
		$this->assertSame( array( 'oak', 'ash' ), WC_Test_State::$meta[42]['material'] );
	}

	/**
	 * An ordinary value is edited as before.
	 */
	public function test_an_ordinary_value_is_edited(): void {
		WC_Test_State::$meta[42] = array( 'material' => 'Oak' );

		$provider = new MetaFieldProvider();
		$field    = $provider->get_fields( 42 )[0];

		$this->assertFalse( (bool) $field->get( 'readonly' ) );
		$this->assertTrue( $provider->save_value( 42, $field, 'Pine' ) );
		$this->assertSame( 'Pine', WC_Test_State::$meta[42]['material'] );
	}
}
