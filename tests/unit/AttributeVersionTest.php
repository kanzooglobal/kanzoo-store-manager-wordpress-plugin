<?php
/**
 * Option-set saves from a stale screen.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Fields\FieldRegistry;
use Kanzoo\StoreManager\Fields\FieldValues;
use Kanzoo\StoreManager\Modules\Products\AttributePresenter;
use Kanzoo\StoreManager\Modules\Products\AttributeWriter;
use Kanzoo\StoreManager\Modules\Products\VariationPresenter;
use Kanzoo\StoreManager\Modules\Products\VariationsController;
use Kanzoo\StoreManager\Modules\Products\VariationWriter;
use PHPUnit\Framework\TestCase;
use WC_Product_Attribute;
use WC_Product_Simple;
use WC_Test_State;

/**
 * The options screen sends the whole list of option sets, and the list
 * replaces what is stored. A screen opened before somebody else added a set
 * must not delete that set when it saves.
 */
final class AttributeVersionTest extends TestCase {

	/**
	 * Reset the fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();
	}

	/**
	 * The controller, wired the way the plugin wires it.
	 */
	private function controller(): VariationsController {
		return new VariationsController(
			new AttributePresenter(),
			new AttributeWriter(),
			new VariationPresenter(),
			new VariationWriter(),
			new FieldValues( new FieldRegistry() )
		);
	}

	/**
	 * A stored product with one option set.
	 */
	private function stored(): WC_Product_Simple {
		$product = new WC_Product_Simple( 42 );
		$finish  = new WC_Product_Attribute();

		$finish->set_name( 'Finish' );
		$finish->set_options( array( 'Matte', 'Gloss' ) );
		$finish->set_visible( true );

		$product->seed( 'attributes', array( 'finish' => $finish ) );

		WC_Test_State::$products[42] = $product;

		return $product;
	}

	/**
	 * A request carrying a JSON body.
	 *
	 * @param array<string, mixed> $body Body.
	 */
	private function request( array $body ): \WP_REST_Request {
		$request = new \WP_REST_Request( 'PATCH', '/kanzoo-store-manager/v1/products/42/attributes' );

		$request->set_body( (string) wp_json_encode( $body ) );
		$request->set_param( 'id', 42 );

		return $request;
	}

	/**
	 * The version read with the list.
	 */
	private function version(): string {
		$read = new \WP_REST_Request( 'GET', '/kanzoo-store-manager/v1/products/42/attributes' );

		$read->set_param( 'id', 42 );

		return (string) $this->controller()->get_attributes( $read )->get_data()['data']['version'];
	}

	/**
	 * The list as the screen would send it back, with one set added.
	 *
	 * @param string $version Version the screen holds.
	 */
	private function save_with_colour( string $version ) {
		return $this->controller()->update_attributes(
			$this->request(
				array(
					'attributes' => array(
						array(
							'name'    => 'Finish',
							'options' => array( 'Matte', 'Gloss' ),
							'visible' => true,
						),
						array(
							'name'    => 'Colour',
							'options' => array( 'Red' ),
						),
					),
					'version'    => $version,
				)
			)
		);
	}

	/**
	 * A save from a current screen goes through and hands back a new version.
	 */
	public function test_a_current_screen_saves(): void {
		$this->stored();

		$version = $this->version();
		$result  = $this->save_with_colour( $version );

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$this->assertCount( 2, WC_Test_State::$products[42]->get_attributes() );
		$this->assertNotSame( $version, $result->get_data()['data']['version'], 'The next save needs the new version.' );
	}

	/**
	 * A save from a screen opened before somebody else changed the list is
	 * refused, and what they added is still there.
	 */
	public function test_a_stale_screen_cannot_remove_what_was_added_since(): void {
		$product = $this->stored();
		$version = $this->version();

		// Somebody else adds a set after the screen loaded.
		$size       = new WC_Product_Attribute();
		$attributes = $product->get_attributes();

		$size->set_name( 'Size' );
		$size->set_options( array( 'Large' ) );
		$attributes['size'] = $size;
		$product->seed( 'attributes', $attributes );

		$result = $this->save_with_colour( $version );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_attributes_conflict', $result->get_error_code() );
		$this->assertSame( 409, $result->get_error_data()['status'] );
		$this->assertArrayHasKey( 'size', $product->get_attributes(), 'The set added meanwhile is kept.' );
		$this->assertArrayNotHasKey( 'colour', $product->get_attributes() );
	}

	/**
	 * A product whose type's plugin is switched off loads as a simple product.
	 * Saving its options would store it as one for good, so it is refused.
	 */
	public function test_a_product_whose_type_is_unavailable_is_not_saved(): void {
		$product = $this->stored();

		WC_Test_State::$type_terms[42] = 'subscription';

		$result = $this->save_with_colour( $this->version() );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_product_type_unavailable', $result->get_error_code() );
		$this->assertSame( 0, $product->save_count );
		$this->assertArrayNotHasKey( 'colour', $product->get_attributes() );
	}

	/**
	 * A trashed product's options are not open to change.
	 */
	public function test_a_trashed_product_has_no_options_to_change(): void {
		$product = $this->stored();

		$product->seed( 'status', 'trash' );

		$result = $this->save_with_colour( '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 404, $result->get_error_data()['status'] );
		$this->assertSame( 0, $product->save_count );
	}

	/**
	 * The variations of a type another plugin builds on products with
	 * variations carry settings this portal does not know, so they are not
	 * offered for editing here.
	 */
	public function test_the_variations_of_a_variable_subscription_are_not_edited_here(): void {
		WC_Test_State::$products[42] = new \WC_Product_Variable_Subscription( 42 );

		$request = new \WP_REST_Request( 'GET', '/kanzoo-store-manager/v1/products/42/variations' );
		$request->set_param( 'id', 42 );

		$result = $this->controller()->list_variations( $request );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_variations_elsewhere', $result->get_error_code() );
	}

	/**
	 * The shown name of a shared value is not part of the version, so renaming
	 * one elsewhere does not block the save.
	 */
	public function test_the_version_follows_what_is_stored(): void {
		$product   = $this->stored();
		$presenter = new AttributePresenter();
		$before    = $presenter->version( $product );

		$this->assertSame( $before, $presenter->version( $product ), 'Reading twice gives the same version.' );

		$attributes = $product->get_attributes();
		$attributes['finish']->set_options( array( 'Matte' ) );
		$product->seed( 'attributes', $attributes );

		$this->assertNotSame( $before, $presenter->version( $product ) );
	}
}
