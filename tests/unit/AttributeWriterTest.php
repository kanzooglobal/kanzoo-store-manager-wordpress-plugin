<?php
/**
 * Attribute writes.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Modules\Products\AttributeWriter;
use PHPUnit\Framework\TestCase;
use WC_Product;
use WC_Product_Attribute;
use WC_Product_Variable;
use WC_Product_Variation;
use WC_Test_State;

/**
 * Attributes are where a small mistake escapes one product.
 *
 * A global attribute is a taxonomy shared by the whole catalogue, and
 * WooCommerce's own `WC_Product_Attribute::get_terms()` creates a term for any
 * value it cannot match — so a typo saved here becomes a colour every product
 * in the store can be given. And because `set_attributes()` replaces the list
 * wholesale, an attribute dropped from a save is an attribute deleted.
 *
 * These tests hold both lines.
 */
final class AttributeWriterTest extends TestCase {

	/**
	 * Writer under test.
	 *
	 * @var AttributeWriter
	 */
	private AttributeWriter $writer;

	/**
	 * Reset the fixtures and register a global colour attribute.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();
		WC_Test_State::add_term( 'pa_colour', 31, 'Indigo' );
		WC_Test_State::add_term( 'pa_colour', 32, 'Saffron' );
		WC_Test_State::$attribute_ids['pa_colour'] = 7;

		$this->writer = new AttributeWriter();
	}

	/**
	 * A global attribute only ever stores values that already exist.
	 */
	public function test_an_unknown_value_is_refused_rather_than_created(): void {
		$product = new WC_Product( 42 );
		$before  = count( WC_Test_State::$terms['pa_colour'] );

		$result = $this->writer->replace(
			$product,
			array(
				array(
					'name'    => 'pa_colour',
					'options' => array( 'indigo', 'vermilion' ),
				),
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'attributes', $result->get_error_data()['fields'] ?? array() );
		$this->assertCount( $before, WC_Test_State::$terms['pa_colour'], 'The store vocabulary must be unchanged.' );
		$this->assertArrayNotHasKey( 'attributes', $product->get_changes() );
	}

	/**
	 * Known values are stored as term ids, which cannot be mistaken for names.
	 */
	public function test_known_values_are_stored_as_term_ids(): void {
		$product = new WC_Product( 42 );

		$result = $this->writer->replace(
			$product,
			array(
				array(
					'name'      => 'pa_colour',
					'options'   => array( 'indigo', 'saffron' ),
					'visible'   => true,
					'variation' => true,
				),
			)
		);

		$this->assertInstanceOf( WC_Product::class, $result );

		$stored = $product->get( 'attributes' );

		$this->assertCount( 1, $stored );

		$attribute = reset( $stored );

		$this->assertInstanceOf( WC_Product_Attribute::class, $attribute );
		$this->assertSame( array( 31, 32 ), $attribute->get_options() );
		$this->assertSame( 7, $attribute->get_id() );
		$this->assertTrue( $attribute->get_variation() );
	}

	/**
	 * A custom attribute takes free text, because nothing is shared.
	 */
	public function test_a_custom_attribute_takes_free_text(): void {
		$product = new WC_Product( 42 );

		$this->writer->replace(
			$product,
			array(
				array(
					'name'    => 'Finish',
					'options' => array( 'Matte', 'Gloss', 'Matte' ),
				),
			)
		);

		$stored    = $product->get( 'attributes' );
		$attribute = reset( $stored );

		$this->assertSame( 0, $attribute->get_id(), 'A custom attribute has no taxonomy id.' );
		$this->assertSame( array( 'Matte', 'Gloss' ), $attribute->get_options(), 'Repeats collapse.' );
	}

	/**
	 * Listing the same attribute twice is refused rather than silently merged.
	 */
	public function test_a_repeated_attribute_is_refused(): void {
		$product = new WC_Product( 42 );

		$result = $this->writer->replace(
			$product,
			array(
				array(
					'name'    => 'Finish',
					'options' => array( 'Matte' ),
				),
				array(
					'name'    => 'Finish',
					'options' => array( 'Gloss' ),
				),
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
	}

	/**
	 * An attribute the variations are built from cannot be taken away.
	 *
	 * WooCommerce would allow it, and the variations would quietly stop
	 * matching anything a customer can select: still there, still counted, and
	 * impossible to buy. Refusing and naming them is the honest answer.
	 */
	public function test_an_attribute_the_variations_use_cannot_be_removed(): void {
		$product = $this->variable_product_with_a_variation();

		$result = $this->writer->replace( $product, array() );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_attribute_in_use', $result->get_error_code() );
		$this->assertStringContainsString( 'Colour', (string) $result->get_error_message() );
		$this->assertArrayNotHasKey( 'attributes', $product->get_changes() );
	}

	/**
	 * The same holds for a type another plugin builds on products with
	 * variations, whose variations are made from the same option sets.
	 */
	public function test_a_variable_subscription_keeps_the_attributes_its_variations_use(): void {
		$product = $this->variable_product_with_a_variation( \WC_Product_Variable_Subscription::class );

		$result = $this->writer->replace( $product, array() );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_attribute_in_use', $result->get_error_code() );
	}

	/**
	 * Switching an in-use attribute off for variations is the same removal.
	 */
	public function test_an_in_use_attribute_cannot_stop_being_used_for_variations(): void {
		$product = $this->variable_product_with_a_variation();

		$result = $this->writer->replace(
			$product,
			array(
				array(
					'name'      => 'pa_colour',
					'options'   => array( 'indigo', 'saffron' ),
					'variation' => false,
				),
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_attribute_in_use', $result->get_error_code() );
	}

	/**
	 * An attribute no variation uses can be removed freely.
	 */
	public function test_an_unused_attribute_can_be_removed(): void {
		$product = $this->variable_product_with_a_variation();

		$result = $this->writer->replace(
			$product,
			array(
				array(
					'name'      => 'pa_colour',
					'options'   => array( 'indigo', 'saffron' ),
					'variation' => true,
				),
			)
		);

		$this->assertInstanceOf( WC_Product::class, $result );
		$this->assertCount( 1, $product->get( 'attributes' ) );
	}

	/**
	 * A variable product whose single variation is indigo.
	 *
	 * @param string $type_class The product class, WC_Product_Variable or one built on it.
	 */
	private function variable_product_with_a_variation( string $type_class = WC_Product_Variable::class ): WC_Product_Variable {
		$product = new $type_class( 42 );

		$colour = new WC_Product_Attribute();
		$colour->set_id( 7 );
		$colour->set_name( 'pa_colour' );
		$colour->set_options( array( 31, 32 ) );
		$colour->set_variation( true );

		$finish = new WC_Product_Attribute();
		$finish->set_id( 0 );
		$finish->set_name( 'Finish' );
		$finish->set_options( array( 'Matte' ) );
		$finish->set_variation( false );

		$product->seed(
			'attributes',
			array(
				'pa_colour' => $colour,
				'finish'    => $finish,
			)
		);

		$variation = new WC_Product_Variation( 101 );
		$variation->seed( 'parent_id', 42 );
		$variation->seed( 'attributes', array( 'pa_colour' => 'indigo' ) );

		WC_Test_State::$products[42]  = $product;
		WC_Test_State::$products[101] = $variation;

		return $product;
	}
}
