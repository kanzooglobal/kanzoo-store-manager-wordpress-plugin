<?php
/**
 * The custom field schema.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Fields\FieldDefinition;
use PHPUnit\Framework\TestCase;

/**
 * A definition that gets through here becomes an editable control on a real
 * product. A field the editor cannot render must be refused rather than
 * rendered half-way, because a half-rendered field that saves an empty value
 * destroys the site's data.
 */
final class FieldDefinitionTest extends TestCase {

	/**
	 * Reset the capability stub before each test.
	 */
	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['kzsm_test_caps'] = array( 'edit_products' );
	}

	/**
	 * A minimal definition fills in sensible defaults.
	 */
	public function test_defaults_are_applied(): void {
		$field = FieldDefinition::from_array( array( 'key' => 'material' ) );

		$this->assertInstanceOf( FieldDefinition::class, $field );
		$this->assertSame( 'material', $field->key() );
		$this->assertSame( 'text', $field->type() );
		$this->assertSame( 'meta', $field->provider() );
		$this->assertSame( 'product_details', $field->section() );
		$this->assertSame( FieldDefinition::SCOPE_PRODUCT, $field->scope() );
		$this->assertSame( 'material', $field->get( 'label' ) );
		$this->assertFalse( $field->is_required() );
		$this->assertFalse( $field->is_readonly() );
	}

	/**
	 * A reserved key can never become a field, however it is declared.
	 */
	public function test_reserved_keys_are_refused(): void {
		$this->assertNull( FieldDefinition::from_array( array( 'key' => '_edit_lock' ) ) );
		$this->assertNull(
			FieldDefinition::from_array(
				array(
					'key'  => '_thumbnail_id',
					'type' => 'image',
				)
			)
		);
	}

	/**
	 * A missing key is refused.
	 */
	public function test_missing_key_is_refused(): void {
		$this->assertNull( FieldDefinition::from_array( array( 'label' => 'Orphan' ) ) );
		$this->assertNull( FieldDefinition::from_array( array( 'key' => '   ' ) ) );
	}

	/**
	 * A type the editor cannot render is refused rather than downgraded.
	 */
	public function test_unsupported_type_is_refused(): void {
		$this->assertNull(
			FieldDefinition::from_array(
				array(
					'key'  => 'layouts',
					'type' => 'flexible_content',
				)
			)
		);
		$this->assertNull(
			FieldDefinition::from_array(
				array(
					'key'  => 'rows',
					'type' => 'repeater',
				)
			)
		);
	}

	/**
	 * An unknown scope falls back to the product scope rather than vanishing.
	 */
	public function test_unknown_scope_falls_back_to_product(): void {
		$field = FieldDefinition::from_array(
			array(
				'key'   => 'barcode',
				'scope' => 'nonsense',
			)
		);

		$this->assertSame( FieldDefinition::SCOPE_PRODUCT, $field->scope() );
	}

	/**
	 * Variation scope survives.
	 */
	public function test_variation_scope_is_preserved(): void {
		$field = FieldDefinition::from_array(
			array(
				'key'   => 'warehouse_bin',
				'scope' => FieldDefinition::SCOPE_VARIATION,
			)
		);

		$this->assertSame( FieldDefinition::SCOPE_VARIATION, $field->scope() );
	}

	/**
	 * Choices are accepted in both common shapes and normalised to one.
	 */
	public function test_options_are_normalised(): void {
		$from_map = FieldDefinition::from_array(
			array(
				'key'     => 'fabric',
				'type'    => 'select',
				'options' => array(
					'linen'  => 'Linen',
					'cotton' => 'Cotton',
				),
			)
		);

		$from_list = FieldDefinition::from_array(
			array(
				'key'     => 'fabric',
				'type'    => 'select',
				'options' => array(
					array(
						'value' => 'linen',
						'label' => 'Linen',
					),
					array(
						'value' => 'cotton',
						'label' => 'Cotton',
					),
				),
			)
		);

		$expected = array(
			array(
				'value' => 'linen',
				'label' => 'Linen',
			),
			array(
				'value' => 'cotton',
				'label' => 'Cotton',
			),
		);

		$this->assertSame( $expected, $from_map->get( 'options' ) );
		$this->assertSame( $expected, $from_list->get( 'options' ) );
	}

	/**
	 * Labels and descriptions are sanitised, so a field definition cannot
	 * inject markup into the editor.
	 */
	public function test_label_is_sanitised(): void {
		$field = FieldDefinition::from_array(
			array(
				'key'   => 'brand',
				'label' => '<script>alert(1)</script>Brand',
			)
		);

		$this->assertSame( 'alert(1)Brand', $field->get( 'label' ) );
	}

	/**
	 * A field that declares capabilities is only editable by a user who holds
	 * all of them.
	 */
	public function test_permissions_gate_editing(): void {
		$allowed = FieldDefinition::from_array(
			array(
				'key'         => 'cost',
				'permissions' => array( 'edit_products' ),
			)
		);

		$refused = FieldDefinition::from_array(
			array(
				'key'         => 'margin',
				'permissions' => array( 'manage_woocommerce' ),
			)
		);

		$this->assertTrue( $allowed->is_editable_by_current_user() );
		$this->assertFalse( $refused->is_editable_by_current_user() );
	}

	/**
	 * A read-only field is never editable, whatever the user can do.
	 */
	public function test_readonly_is_never_editable(): void {
		$field = FieldDefinition::from_array(
			array(
				'key'      => 'imported_code',
				'readonly' => true,
			)
		);

		$this->assertFalse( $field->is_editable_by_current_user() );
	}
}
