<?php
/**
 * Every offered field reaches a section, or it never reaches the screen.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Fields\FieldDefinition;
use Kanzoo\StoreManager\Fields\FieldRegistry;
use Kanzoo\StoreManager\Fields\FieldValues;
use Kanzoo\StoreManager\Integrations\Acf\AcfFieldProvider;
use PHPUnit\Framework\TestCase;

/**
 * The editor draws a section, then the fields inside it. A field whose section
 * is missing is therefore not drawn at all — no gap, no message, nothing. The
 * store manager sees a product editor that looks complete and is quietly
 * missing the half of the product that makes it theirs.
 *
 * That is exactly what happened to ACF groups whose location rules are anything
 * more specific than "the product post type". Sections were resolved once, from
 * a hypothetical new product, while fields were resolved from the real one. A
 * group attached by category, by product type, by template or to one product
 * matched the second question and not the first, so its fields arrived with a
 * section that had never been registered, and vanished.
 */
final class CustomFieldSectionsTest extends TestCase {

	/**
	 * Start each test with an empty ACF.
	 */
	protected function setUp(): void {
		parent::setUp();

		\ACF_Test_State::reset();
	}

	/**
	 * A registry with the ACF provider wired the way the plugin wires it.
	 */
	private function registry(): FieldRegistry {
		$registry = new FieldRegistry();
		$provider = new AcfFieldProvider();

		$registry->add_provider( $provider );
		$registry->add_section_source( array( $provider, 'register_sections' ) );

		return $registry;
	}

	/**
	 * An ACF group that only applies to one specific product.
	 *
	 * ACF matches it for that product and not for a product that does not exist
	 * yet, which is the whole difficulty.
	 *
	 * @param int $product_id The one product the group is attached to.
	 */
	private function group_for_one_product_only( int $product_id ): void {
		\ACF_Test_State::$groups     = array(
			array(
				'key'      => 'group_single_product',
				'title'    => 'Single Product Page',
				'location' => array(
					array(
						array(
							'param' => 'post',
							'value' => (string) $product_id,
						),
					),
				),
				'fields'   => array(
					array(
						'key'   => 'field_sub_title',
						'name'  => 'sub_title',
						'label' => 'Sub-title',
						'type'  => 'text',
					),
					array(
						'key'   => 'field_made_by',
						'name'  => 'made_by',
						'label' => 'Made By',
						'type'  => 'text',
					),
				),
			),
		);
		\ACF_Test_State::$post_types = array( $product_id => 'product' );

		\acf_test_approve( array( 'field_sub_title', 'field_made_by' ) );
	}

	/**
	 * Fields from a narrowly targeted group still reach the screen.
	 */
	public function test_fields_from_a_narrowly_targeted_group_are_shown(): void {
		$this->group_for_one_product_only( 2219 );

		$payload = ( new FieldValues( $this->registry() ) )->payload( 2219 );

		$this->assertCount( 2, $payload['fields'], 'The fields were offered.' );

		$sections = array_column( $payload['sections'], 'id' );

		$this->assertContains(
			'acf_group_single_product',
			$sections,
			'Their section was not registered, so the editor draws neither the heading nor the fields under it.'
		);
	}

	/**
	 * No offered field is ever left without a section.
	 *
	 * The guarantee, rather than the particular bug: whatever a provider
	 * offers, and however sections come to be registered, the payload cannot
	 * describe a field the editor has nowhere to draw.
	 */
	public function test_no_field_is_left_without_a_section(): void {
		$this->group_for_one_product_only( 2219 );

		$payload  = ( new FieldValues( $this->registry() ) )->payload( 2219 );
		$sections = array_column( $payload['sections'], 'id' );

		foreach ( $payload['fields'] as $field ) {
			$this->assertContains(
				$field['section'],
				$sections,
				sprintf( 'The field "%s" has no section, so it would never be drawn.', $field['label'] )
			);
		}
	}

	/**
	 * A section with nothing in it is still not shown.
	 *
	 * The fix must not turn into "show every section always", which would put
	 * empty headings above nothing on most products.
	 */
	public function test_a_section_with_no_fields_is_not_shown(): void {
		$this->group_for_one_product_only( 2219 );

		$payload = ( new FieldValues( $this->registry() ) )->payload( 4040, FieldDefinition::SCOPE_PRODUCT );

		$this->assertSame( array(), $payload['fields'] );
		$this->assertSame( array(), $payload['sections'] );
	}

	/**
	 * Variations resolve their own sections, not the product's.
	 */
	public function test_variation_sections_are_resolved_for_variations(): void {
		\ACF_Test_State::$groups     = array(
			array(
				'key'      => 'group_variation',
				'title'    => 'Variation Detail',
				'location' => array(
					array(
						array(
							'param' => 'post_type',
							'value' => 'product_variation',
						),
					),
				),
				'fields'   => array(
					array(
						'key'   => 'field_weave',
						'name'  => 'weave',
						'label' => 'Weave',
						'type'  => 'text',
					),
				),
			),
		);
		\ACF_Test_State::$post_types = array( 9001 => 'product_variation' );

		\acf_test_approve( array( 'field_weave' ) );

		$payload = ( new FieldValues( $this->registry() ) )->payload( 9001, FieldDefinition::SCOPE_VARIATION );

		$this->assertCount( 1, $payload['fields'] );
		$this->assertSame( array( 'acf_group_variation' ), array_column( $payload['sections'], 'id' ) );
	}
}
