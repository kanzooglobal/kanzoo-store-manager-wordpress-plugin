<?php
/**
 * Variation writes.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Modules\Products\VariationPresenter;
use Kanzoo\StoreManager\Modules\Products\VariationWriter;
use PHPUnit\Framework\TestCase;
use WC_Product_Attribute;
use WC_Product_Variable;
use WC_Product_Variation;
use WC_Test_State;

/**
 * Generating variations is the portal's only bulk create, which makes it the
 * one place a single press can produce hundreds of posts. These tests hold the
 * three properties that make it safe to offer at all: it never exceeds its cap,
 * it never touches a variation that already exists, and it never creates a
 * combination the product does not actually offer.
 *
 * The editing tests hold the same allow-list promise the product writer makes,
 * because a variation carries shipping data, downloads and third-party metadata
 * that this editor never shows.
 */
final class VariationWriterTest extends TestCase {

	/**
	 * Writer under test.
	 *
	 * @var VariationWriter
	 */
	private VariationWriter $writer;

	/**
	 * Reset the fixtures and register two global attributes.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();
		WC_Test_State::add_term( 'pa_colour', 31, 'Indigo' );
		WC_Test_State::add_term( 'pa_colour', 32, 'Saffron' );
		WC_Test_State::add_term( 'pa_size', 41, 'Small' );
		WC_Test_State::add_term( 'pa_size', 42, 'Large' );

		$this->writer = new VariationWriter();
	}

	/**
	 * Generation creates every missing combination and nothing else.
	 */
	public function test_generation_fills_in_the_missing_combinations(): void {
		$product = $this->variable_product();

		$result = $this->writer->generate( $product );

		$this->assertSame( 4, $result['created'], 'Two colours by two sizes is four combinations.' );
		$this->assertSame( 0, $result['existing'] );
		$this->assertCount( 4, $product->get_children() );

		$combinations = array();

		foreach ( $product->get_children() as $id ) {
			$combinations[] = WC_Test_State::$products[ $id ]->get( 'attributes' );
		}

		$this->assertCount( 4, array_unique( array_map( 'json_encode', $combinations ) ) );
	}

	/**
	 * A second generation adds nothing and disturbs nothing.
	 *
	 * The button is easy to press twice, and the second press must not produce
	 * a duplicate set or reset the prices somebody has just typed.
	 */
	public function test_generating_twice_changes_nothing(): void {
		$product = $this->variable_product();

		$this->writer->generate( $product );

		$first = $product->get_children();

		WC_Test_State::$products[ $first[0] ]->seed( 'regular_price', '19.99' );

		$result = $this->writer->generate( $product );

		$this->assertSame( 0, $result['created'] );
		$this->assertSame( 4, $result['existing'] );
		$this->assertSame( $first, $product->get_children() );
		$this->assertSame( '19.99', WC_Test_State::$products[ $first[0] ]->get( 'regular_price' ) );
	}

	/**
	 * Too many combinations is refused rather than partly created.
	 *
	 * Creating as many as the cap allows and stopping would leave the person
	 * with a product half full of variations and no way to tell which are
	 * missing.
	 */
	public function test_too_many_combinations_creates_none(): void {
		$product = new WC_Product_Variable( 42 );
		$sets    = array();

		// Five attributes of three values each: 243 combinations.
		foreach ( range( 1, 5 ) as $index ) {
			$attribute = new WC_Product_Attribute();
			$attribute->set_id( 0 );
			$attribute->set_name( 'Set ' . $index );
			$attribute->set_options( array( 'a', 'b', 'c' ) );
			$attribute->set_variation( true );

			$sets[ 'set-' . $index ] = $attribute;
		}

		$product->seed( 'attributes', $sets );
		WC_Test_State::$products[42] = $product;

		$result = $this->writer->generate( $product );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_too_many_combinations', $result->get_error_code() );
		$this->assertSame( array(), $product->get_children() );
	}

	/**
	 * A product with nothing marked for variations is told what to do.
	 */
	public function test_generation_without_variation_attributes_explains_itself(): void {
		$product = new WC_Product_Variable( 42 );

		WC_Test_State::$products[42] = $product;

		$result = $this->writer->generate( $product );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_no_variation_attributes', $result->get_error_code() );
	}

	/**
	 * A combination the product does not offer is refused.
	 */
	public function test_a_value_the_product_does_not_offer_is_refused(): void {
		$product   = $this->variable_product();
		$variation = $this->variation(
			101,
			$product,
			array(
				'pa_colour' => 'indigo',
				'pa_size'   => 'small',
			)
		);

		$result = $this->writer->update(
			$product,
			$variation,
			array(
				'attributes' => array(
					'pa_colour' => 'vermilion',
					'pa_size'   => 'small',
				),
			),
			''
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'attributes', $result->get_error_data()['fields'] ?? array() );
	}

	/**
	 * Two variations cannot occupy the same combination.
	 */
	public function test_a_duplicate_combination_is_refused(): void {
		$product = $this->variable_product();

		$this->variation(
			101,
			$product,
			array(
				'pa_colour' => 'indigo',
				'pa_size'   => 'small',
			)
		);
		$second = $this->variation(
			102,
			$product,
			array(
				'pa_colour' => 'saffron',
				'pa_size'   => 'small',
			)
		);

		$result = $this->writer->update(
			$product,
			$second,
			array(
				'attributes' => array(
					'pa_colour' => 'indigo',
					'pa_size'   => 'small',
				),
			),
			''
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'attributes', $result->get_error_data()['fields'] ?? array() );
	}

	/**
	 * A variation created without naming its options covers every
	 * combination, and a second one like it is a duplicate.
	 */
	public function test_a_second_variation_for_every_combination_is_refused(): void {
		$product = $this->variable_product();

		$this->variation( 101, $product, array() );

		$result = $this->writer->create( $product, array( 'regularPrice' => '10' ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'attributes', $result->get_error_data()['fields'] ?? array() );
		$this->assertInstanceOf( \WP_Error::class, $this->writer->check( $product, null, array( 'regularPrice' => '10' ) ) );
	}

	/**
	 * Changing one attribute keeps the others.
	 *
	 * WooCommerce's set_attributes() replaces the whole set and the data store
	 * deletes whatever the new set leaves out, so a save naming only the
	 * colour used to make the variation "any size".
	 */
	public function test_changing_one_attribute_keeps_the_others(): void {
		$product   = $this->variable_product();
		$variation = $this->variation(
			101,
			$product,
			array(
				'pa_colour' => 'indigo',
				'pa_size'   => 'small',
			)
		);

		$result = $this->writer->update( $product, $variation, array( 'attributes' => array( 'pa_colour' => 'saffron' ) ), '' );

		$this->assertInstanceOf( WC_Product_Variation::class, $result );
		$this->assertSame(
			array(
				'pa_colour' => 'saffron',
				'pa_size'   => 'small',
			),
			$variation->get( 'attributes' )
		);
	}

	/**
	 * Only an explicit empty value makes an attribute "any".
	 */
	public function test_an_explicit_empty_value_means_any(): void {
		$product   = $this->variable_product();
		$variation = $this->variation(
			101,
			$product,
			array(
				'pa_colour' => 'indigo',
				'pa_size'   => 'small',
			)
		);

		$this->writer->update( $product, $variation, array( 'attributes' => array( 'pa_size' => '' ) ), '' );

		$this->assertSame(
			array(
				'pa_colour' => 'indigo',
				'pa_size'   => '',
			),
			$variation->get( 'attributes' )
		);
	}

	/**
	 * The duplicate check looks at the combination the save would leave.
	 *
	 * Changing only the colour of a small saffron variation to indigo makes it
	 * a second small indigo one, even though the request never named a size.
	 */
	public function test_a_partial_change_that_would_duplicate_a_combination_is_refused(): void {
		$product = $this->variable_product();

		$this->variation(
			101,
			$product,
			array(
				'pa_colour' => 'indigo',
				'pa_size'   => 'small',
			)
		);
		$second = $this->variation(
			102,
			$product,
			array(
				'pa_colour' => 'saffron',
				'pa_size'   => 'small',
			)
		);

		$result = $this->writer->update( $product, $second, array( 'attributes' => array( 'pa_colour' => 'indigo' ) ), '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'This product already has a variation with those options.', $result->get_error_data()['fields']['attributes'] ?? '' );
	}

	/**
	 * A save writes the fields it was given and touches nothing else.
	 */
	public function test_a_save_touches_only_the_submitted_fields(): void {
		$product   = $this->variable_product();
		$variation = $this->variation(
			101,
			$product,
			array(
				'pa_colour' => 'indigo',
				'pa_size'   => 'small',
			)
		);

		$variation->seed( 'regular_price', '10.00' );
		$variation->seed( 'sku', 'WS-1-S' );

		$this->writer->update( $product, $variation, array( 'regularPrice' => '12.00' ), '' );

		$changes = $variation->get_changes();

		$this->assertSame( array( 'regular_price' ), array_keys( $changes ) );
		$this->assertSame( 'WS-1-S', $variation->get( 'sku' ) );
	}

	/**
	 * A field outside the allow-list never reaches a setter.
	 */
	public function test_an_unmanaged_field_is_discarded(): void {
		$product   = $this->variable_product();
		$variation = $this->variation(
			101,
			$product,
			array(
				'pa_colour' => 'indigo',
				'pa_size'   => 'small',
			)
		);

		$this->writer->update(
			$product,
			$variation,
			array(
				'regularPrice'  => '12.00',
				'downloadable'  => true,
				'taxClass'      => 'zero-rate',
				'shippingClass' => 'fragile',
				'parentId'      => 9999,
			),
			''
		);

		$this->assertSame( array( 'regular_price' ), array_keys( $variation->get_changes() ) );
	}

	/**
	 * Availability is stored as WooCommerce stores it, as the post's status.
	 */
	public function test_turning_a_variation_off_makes_it_private(): void {
		$product   = $this->variable_product();
		$variation = $this->variation(
			101,
			$product,
			array(
				'pa_colour' => 'indigo',
				'pa_size'   => 'small',
			)
		);

		$this->writer->update( $product, $variation, array( 'enabled' => false ), '' );

		$this->assertSame( 'private', $variation->get( 'status' ) );
	}

	/**
	 * A sale price at or above the regular price is refused.
	 */
	public function test_a_sale_price_must_be_lower(): void {
		$product   = $this->variable_product();
		$variation = $this->variation(
			101,
			$product,
			array(
				'pa_colour' => 'indigo',
				'pa_size'   => 'small',
			)
		);

		$variation->seed( 'regular_price', '10.00' );

		$result = $this->writer->update( $product, $variation, array( 'salePrice' => '10.00' ), '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'salePrice', $result->get_error_data()['fields'] ?? array() );
	}

	/**
	 * A variation drawing on its product's stock takes no stock of its own.
	 *
	 * WooCommerce reports its counting as 'parent', which reads as counting, so
	 * a quantity or backorder setting sent to it used to be stored on the
	 * variation — where WooCommerce never reads it — and reported as saved.
	 */
	public function test_a_variation_drawing_on_its_product_takes_no_stock_of_its_own(): void {
		$product = $this->variable_product();

		$product->seed( 'manage_stock', true );
		$product->seed( 'stock_quantity', 30 );

		$variation = $this->variation( 101, $product, array( 'pa_colour' => 'indigo' ) );

		$result = $this->writer->update(
			$product,
			$variation,
			array(
				'stockQuantity' => '9',
				'backorders'    => 'yes',
			),
			''
		);

		$this->assertInstanceOf( \WP_Error::class, $result );

		foreach ( array( 'stockQuantity', 'backorders' ) as $field ) {
			$this->assertSame(
				'This item\'s stock is counted on the product. Change it there.',
				$result->get_error_data()['fields'][ $field ] ?? '',
				$field
			);
		}

		$this->assertSame( array(), $variation->get_changes() );
	}

	/**
	 * A new variation of a product counting stock draws on it too.
	 *
	 * WooCommerce only learns a variation's product settings when it reads the
	 * variation from the store, so a new one cannot say it draws on the
	 * product; the product has to be asked.
	 */
	public function test_a_new_variation_of_a_counting_product_takes_no_stock_of_its_own(): void {
		$product = $this->variable_product();

		$product->seed( 'manage_stock', true );

		$result = $this->writer->create(
			$product,
			array(
				'attributes'    => array( 'pa_colour' => 'indigo' ),
				'stockQuantity' => '9',
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame(
			'This item\'s stock is counted on the product. Change it there.',
			$result->get_error_data()['fields']['stockQuantity'] ?? ''
		);
		$this->assertSame( array(), $product->get_children() );
	}

	/**
	 * Its own threshold is still its own: WooCommerce reads a variation's
	 * threshold first even while it draws on the product's stock.
	 */
	public function test_a_variation_drawing_on_its_product_keeps_its_own_threshold(): void {
		$product = $this->variable_product();

		$product->seed( 'manage_stock', true );

		$variation = $this->variation( 101, $product, array( 'pa_colour' => 'indigo' ) );
		$result    = $this->writer->update( $product, $variation, array( 'lowStockAmount' => '2' ), '' );

		$this->assertInstanceOf( WC_Product_Variation::class, $result );
		$this->assertSame( 2, $variation->get( 'low_stock_amount' ) );
	}

	/**
	 * Giving the variation a count of its own in the same save lets its
	 * number through.
	 */
	public function test_turning_counting_on_lets_the_number_through(): void {
		$product = $this->variable_product();

		$product->seed( 'manage_stock', true );

		$variation = $this->variation( 101, $product, array( 'pa_colour' => 'indigo' ) );
		$result    = $this->writer->update(
			$product,
			$variation,
			array(
				'manageStock'   => true,
				'stockQuantity' => '9',
			),
			''
		);

		$this->assertInstanceOf( WC_Product_Variation::class, $result );
		$this->assertSame( 9, $variation->get( 'stock_quantity' ) );
	}

	/**
	 * A variation counting nothing, of a product counting nothing, is told to
	 * start counting before it is given a number.
	 */
	public function test_a_quantity_for_a_variation_counting_nothing_is_refused(): void {
		$product   = $this->variable_product();
		$variation = $this->variation( 101, $product, array( 'pa_colour' => 'indigo' ) );

		$result = $this->writer->update( $product, $variation, array( 'stockQuantity' => '9' ), '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'Turn on stock counting for this item first.', $result->get_error_data()['fields']['stockQuantity'] ?? '' );
	}

	/**
	 * A variation that moved since the editor loaded it is not overwritten.
	 */
	public function test_a_stale_version_is_refused(): void {
		$product   = $this->variable_product();
		$variation = $this->variation( 101, $product, array( 'pa_colour' => 'indigo' ) );
		$token     = VariationPresenter::version_token( $variation );

		// Somebody else changes the price on another screen.
		$this->writer->update( $product, $variation, array( 'regularPrice' => '14.00' ), VariationPresenter::version_token( $variation ) );

		$result = $this->writer->update( $product, $variation, array( 'description' => 'Mine.' ), $token );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_variation_conflict', $result->get_error_code() );
		$this->assertSame( 409, $result->get_error_data()['status'] );
		$this->assertSame( '', (string) $variation->get( 'description' ) );
	}

	/**
	 * A sale made while the editor was open blocks only a stock write.
	 *
	 * The sale saves the variation, so its modified time moves; a price edit
	 * made at the same moment used to be refused as a conflict.
	 *
	 * @dataProvider provide_saves_after_a_sale
	 *
	 * @param array<string, mixed> $fields   What the editor saves.
	 * @param bool                 $accepted Whether it goes through.
	 */
	public function test_a_sale_blocks_only_a_stock_write( array $fields, bool $accepted ): void {
		$product   = $this->variable_product();
		$variation = $this->variation( 101, $product, array( 'pa_colour' => 'indigo' ) );

		$variation->seed( 'manage_stock', true );
		$variation->seed( 'stock_quantity', 8 );
		$variation->seed( 'regular_price', '10.00' );

		$token = VariationPresenter::version_token( $variation );

		WC_Test_State::sell( $variation, 2 );

		$result = $this->writer->update( $product, $variation, $fields, $token );

		$this->assertSame( $accepted, ! is_wp_error( $result ) );

		if ( ! $accepted ) {
			$this->assertSame( 6, $variation->get( 'stock_quantity' ), 'The sale stands.' );
		}
	}

	/**
	 * Saves made after a sale.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: bool}>
	 */
	public function provide_saves_after_a_sale(): array {
		return array(
			'a new price'                  => array( array( 'regularPrice' => '12.00' ), true ),
			'a note'                       => array( array( 'description' => 'Hand dyed.' ), true ),
			'a stock take'                 => array( array( 'stockQuantity' => '8' ), false ),
			'counting switched off'        => array( array( 'manageStock' => false ), false ),
			'a price, with a custom field' => array(
				array(
					'regularPrice' => '12.00',
					'customFields' => array( 'origin' => 'Spain' ),
				),
				false,
			),
		);
	}

	/**
	 * A sale of the product a variation draws on moves the variation's token,
	 * because the variation's quantity is the product's; a stock write is
	 * refused and a price edit is not.
	 */
	public function test_a_sale_of_the_product_it_draws_on_blocks_only_a_stock_write(): void {
		$product = $this->variable_product();

		$product->seed( 'manage_stock', true );
		$product->seed( 'stock_quantity', 30 );

		$variation = $this->variation( 101, $product, array( 'pa_colour' => 'indigo' ) );
		$token     = VariationPresenter::version_token( $variation );

		WC_Test_State::sell( $variation, 3 );

		$this->assertSame( 27, $product->get( 'stock_quantity' ), 'The product held the stock that was sold.' );
		$this->assertNotSame( $token, VariationPresenter::version_token( $variation ) );

		$this->assertInstanceOf( WC_Product_Variation::class, $this->writer->update( $product, $variation, array( 'regularPrice' => '12.00' ), $token ) );

		$refused = $this->writer->update(
			$product,
			$variation,
			array(
				'manageStock'   => true,
				'stockQuantity' => '30',
			),
			$token
		);

		$this->assertInstanceOf( \WP_Error::class, $refused );
	}

	/**
	 * A row saved twice keeps saving.
	 *
	 * The data store writes a save's modified time to the database, not to
	 * the object it saved. The version handed back used to be built from that
	 * object, so it carried the time the variation was loaded with, and the
	 * row's next stock or custom-field save was refused as somebody else's
	 * change although nobody else had touched it.
	 *
	 * @dataProvider provide_saves_in_a_row
	 *
	 * @param array<string, mixed> $first  The first save.
	 * @param array<string, mixed> $second The save made next, on the version the first handed back.
	 */
	public function test_the_version_a_save_hands_back_lets_the_next_save_through( array $first, array $second ): void {
		$product   = $this->variable_product();
		$variation = $this->variation( 101, $product, array( 'pa_colour' => 'indigo' ) );

		$variation->seed( 'manage_stock', true );
		$variation->seed( 'stock_quantity', 5 );
		$variation->seed( 'regular_price', '10.00' );

		$saved = $this->writer->update( $product, $variation, $first, VariationPresenter::version_token( $variation ) );

		$this->assertInstanceOf( WC_Product_Variation::class, $saved );

		// Taken as the reply is built, before anything reads the variation again.
		$version = VariationPresenter::version_token( $saved );

		// The next request loads the variation afresh, as the endpoint does.
		$next = $this->writer->update( $product, wc_get_product( 101 ), $second, $version );

		$this->assertInstanceOf( WC_Product_Variation::class, $next, 'Nobody else changed the variation between the two saves.' );
	}

	/**
	 * Two saves of one row, one after the other.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>}>
	 */
	public function provide_saves_in_a_row(): array {
		return array(
			'a stock count, then another'  => array( array( 'stockQuantity' => '10' ), array( 'stockQuantity' => '12' ) ),
			'a price, then a custom field' => array( array( 'regularPrice' => '12.00' ), array( 'customFields' => array( 'origin' => 'Spain' ) ) ),
		);
	}

	/**
	 * A variation just created can have its stock counted on the version its
	 * create handed back. That version used to carry no time at all.
	 */
	public function test_the_version_a_create_hands_back_lets_a_stock_save_through(): void {
		$product = $this->variable_product();
		$created = $this->writer->create(
			$product,
			array(
				'attributes'    => array( 'pa_colour' => 'indigo' ),
				'manageStock'   => true,
				'stockQuantity' => '4',
			)
		);

		$this->assertInstanceOf( WC_Product_Variation::class, $created );

		$version = VariationPresenter::version_token( $created );
		$next    = $this->writer->update( $product, wc_get_product( $created->get_id() ), array( 'stockQuantity' => '6' ), $version );

		$this->assertInstanceOf( WC_Product_Variation::class, $next );
		$this->assertSame( 6, $next->get( 'stock_quantity' ) );
	}

	/**
	 * A save of a variation's custom fields alone moves its version, so a
	 * second screen still holding the old one cannot save its own custom
	 * fields over them.
	 */
	public function test_a_custom_field_only_save_moves_the_version(): void {
		$product   = $this->variable_product();
		$variation = $this->variation( 101, $product, array( 'pa_colour' => 'indigo' ) );
		$loaded    = VariationPresenter::version_token( $variation );

		$first = $this->writer->update( $product, $variation, array( 'customFields' => array( 'origin' => 'Spain' ) ), $loaded );

		$this->assertInstanceOf( WC_Product_Variation::class, $first );
		$this->assertNotSame( $loaded, VariationPresenter::version_token( $first ), 'The save moved the version.' );

		$second = $this->writer->update( $product, wc_get_product( 101 ), array( 'customFields' => array( 'origin' => 'France' ) ), $loaded );

		$this->assertInstanceOf( \WP_Error::class, $second );
		$this->assertSame( 'kzsm_variation_conflict', $second->get_error_code() );
	}

	/**
	 * A variation is deleted outright rather than trashed.
	 *
	 * A trashed variation still belongs to its parent and still occupies its
	 * combination, so the person who removed it could not create a replacement
	 * and would have nowhere to find it again.
	 */
	public function test_deleting_a_variation_removes_it(): void {
		$product   = $this->variable_product();
		$variation = $this->variation(
			101,
			$product,
			array(
				'pa_colour' => 'indigo',
				'pa_size'   => 'small',
			)
		);

		$result = $this->writer->delete( $product, $variation );

		$this->assertSame( 101, $result['id'] );
		$this->assertTrue( $result['deleted'] );
		$this->assertArrayNotHasKey( 101, WC_Test_State::$products );
	}

	/**
	 * A variable product with colour and size, both used for variations.
	 */
	private function variable_product(): WC_Product_Variable {
		$product = new WC_Product_Variable( 42 );

		$colour = new WC_Product_Attribute();
		$colour->set_id( 7 );
		$colour->set_name( 'pa_colour' );
		$colour->set_options( array( 31, 32 ) );
		$colour->set_variation( true );

		$size = new WC_Product_Attribute();
		$size->set_id( 8 );
		$size->set_name( 'pa_size' );
		$size->set_options( array( 41, 42 ) );
		$size->set_variation( true );

		$product->seed(
			'attributes',
			array(
				'pa_colour' => $colour,
				'pa_size'   => $size,
			)
		);

		WC_Test_State::$products[42] = $product;

		return $product;
	}

	/**
	 * A stored variation of a product.
	 *
	 * @param int                   $id         Variation id.
	 * @param WC_Product_Variable   $product    Parent product.
	 * @param array<string, string> $attributes Attribute values.
	 */
	private function variation( int $id, WC_Product_Variable $product, array $attributes ): WC_Product_Variation {
		$variation = new WC_Product_Variation( $id );

		$variation->seed( 'parent_id', $product->get_id() );
		$variation->seed( 'attributes', $attributes );
		$variation->seed( 'status', 'publish' );

		WC_Test_State::$products[ $id ] = $variation;

		return $variation;
	}
}
