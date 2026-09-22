<?php
/**
 * Shared validation rules.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Support\Validator;
use PHPUnit\Framework\TestCase;

/**
 * These rules stand between a submitted form and a real product. A rule that is
 * too loose writes nonsense into the store; one that is too strict refuses a
 * price its owner typed in their own number format. Both are covered here.
 *
 * WooCommerce is not available to these tests, so the price rules exercise the
 * fallback path rather than wc_format_decimal().
 */
final class ValidatorTest extends TestCase {

	/**
	 * The first message on a field wins, so a specific rule is not overwritten
	 * by a later generic one.
	 */
	public function test_first_error_on_a_field_wins(): void {
		$validator = new Validator();

		$validator->add_error( 'salePrice', 'Sale price must be lower than the regular price.' );
		$validator->add_error( 'salePrice', 'Please enter a number.' );

		$this->assertSame(
			array( 'salePrice' => 'Sale price must be lower than the regular price.' ),
			$validator->errors()
		);
	}

	/**
	 * A fresh validator has nothing wrong with it.
	 */
	public function test_starts_clean(): void {
		$validator = new Validator();

		$this->assertFalse( $validator->has_errors() );
		$this->assertSame( array(), $validator->errors() );
	}

	/**
	 * Errors travel to the client as a field map with a 422 status.
	 */
	public function test_errors_become_a_field_level_rest_error(): void {
		$validator = new Validator();

		$validator->add_error( 'name', 'Please give this product a name.' );

		$error = $validator->to_wp_error( 'kzsm_invalid_product', 'Please check the highlighted fields.' );
		$data  = $error->get_error_data();

		$this->assertTrue( $validator->has_errors() );
		$this->assertSame( 'kzsm_invalid_product', $error->get_error_code() );
		$this->assertSame( 422, $data['status'] );
		$this->assertSame( array( 'name' => 'Please give this product a name.' ), $data['fields'] );
	}

	/**
	 * Prices a store owner would actually type.
	 *
	 * @dataProvider provide_prices
	 *
	 * @param mixed  $value    Raw value.
	 * @param bool   $expected Whether it is acceptable.
	 * @param string $because  Why.
	 */
	public function test_is_price( $value, bool $expected, string $because ): void {
		$this->assertSame( $expected, Validator::is_price( $value ), $because );
	}

	/**
	 * Price cases.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	public function provide_prices(): array {
		return array(
			'plain integer'     => array( '10', true, 'A whole-number price is normal.' ),
			'two decimals'      => array( '10.50', true, 'The commonest form of all.' ),
			'comma decimal'     => array( '10,50', true, 'Many stores use a comma as the decimal separator.' ),
			'zero'              => array( '0', true, 'A free product is legitimate.' ),
			'empty clears'      => array( '', true, 'An empty price is how a sale price is removed.' ),
			'whitespace clears' => array( '   ', true, 'Whitespace is an empty price, not an error.' ),
			'numeric type'      => array( 12.5, true, 'A JSON number is acceptable.' ),
			'negative'          => array( '-1', false, 'A negative price is never valid.' ),
			'letters'           => array( 'free', false, 'Words are not prices.' ),
			'null'              => array( null, false, 'Null is not a submitted value.' ),
			'injection'         => array( "10'; DROP TABLE", false, 'Anything but a number is refused.' ),
		);
	}

	/**
	 * Normalising a price produces what WooCommerce stores.
	 */
	public function test_to_price_normalises(): void {
		$this->assertSame( '10.5', Validator::to_price( '10,50' ) );
		$this->assertSame( '10.5', Validator::to_price( ' 10.50 ' ) );
		$this->assertSame( '', Validator::to_price( '' ) );
		$this->assertSame( '', Validator::to_price( 'free' ) );
	}

	/**
	 * Whole numbers within bounds.
	 */
	public function test_is_integer_between(): void {
		$this->assertTrue( Validator::is_integer_between( '5', 0, 10 ) );
		$this->assertTrue( Validator::is_integer_between( 0, 0 ) );
		$this->assertTrue( Validator::is_integer_between( '-3', -10 ), 'Negative stock is real: it records a backorder.' );
		$this->assertFalse( Validator::is_integer_between( '5.5', 0 ), 'A fraction of a unit is not a stock count.' );
		$this->assertFalse( Validator::is_integer_between( '', 0 ) );
		$this->assertFalse( Validator::is_integer_between( 'ten', 0 ) );
		$this->assertFalse( Validator::is_integer_between( '11', 0, 10 ) );
		$this->assertFalse( Validator::is_integer_between( '-1', 0 ) );
		$this->assertFalse( Validator::is_integer_between( true, 0 ), 'A boolean is not a quantity.' );
		$this->assertFalse( Validator::is_integer_between( null, 0 ) );
	}

	/**
	 * Calendar dates, including the ones that look right but do not exist.
	 */
	public function test_is_date(): void {
		$this->assertTrue( Validator::is_date( '2026-09-22' ) );
		$this->assertTrue( Validator::is_date( '2024-02-29' ), '2024 is a leap year.' );
		$this->assertTrue( Validator::is_date( '' ), 'An empty date clears one end of a schedule.' );
		$this->assertFalse( Validator::is_date( '2026-02-30' ), 'February has no thirtieth.' );
		$this->assertFalse( Validator::is_date( '2025-02-29' ), '2025 is not a leap year.' );
		$this->assertFalse( Validator::is_date( '2026-13-01' ) );
		$this->assertFalse( Validator::is_date( '22-09-2026' ), 'Day-first input must be refused, not misread.' );
		$this->assertFalse( Validator::is_date( '2026-9-2' ), 'Unpadded parts are ambiguous.' );
		$this->assertFalse( Validator::is_date( 'today' ) );
	}

	/**
	 * Allow-lists are strict, so a crafted value cannot slip through by type
	 * juggling.
	 */
	public function test_is_one_of(): void {
		$statuses = array( 'publish', 'draft', 'pending', 'private' );

		$this->assertTrue( Validator::is_one_of( 'draft', $statuses ) );
		$this->assertFalse( Validator::is_one_of( 'trash', $statuses ) );
		$this->assertFalse( Validator::is_one_of( '', $statuses ) );
		$this->assertFalse( Validator::is_one_of( array( 'draft' ), $statuses ), 'An array must not match a scalar.' );
		$this->assertFalse( Validator::is_one_of( 0, array( 'publish' ) ), 'Zero must not loosely match a string.' );
	}

	/**
	 * Checkbox values from a form and booleans from JSON both work.
	 */
	public function test_to_bool(): void {
		foreach ( array( '1', 'true', 'TRUE', 'yes', 'on', true, 1 ) as $index => $truthy ) {
			$this->assertTrue( Validator::to_bool( $truthy ), 'Truthy case ' . $index . ' should be true.' );
		}

		foreach ( array( '0', 'false', 'no', 'off', '', false, 0, null ) as $index => $falsy ) {
			$this->assertFalse( Validator::to_bool( $falsy ), 'Falsy case ' . $index . ' should be false.' );
		}
	}

	/**
	 * Term id lists are reduced to unique positive integers, so a crafted
	 * payload cannot reach a taxonomy call with junk in it.
	 */
	public function test_to_ids(): void {
		$this->assertSame( array( 3, 7 ), Validator::to_ids( array( '3', 7, '3' ) ) );
		$this->assertSame( array(), Validator::to_ids( array( 0, -1, 'abc' ) ) );
		$this->assertSame( array(), Validator::to_ids( 'not-an-array' ) );
		$this->assertSame( array(), Validator::to_ids( array( array( 'id' => 4 ) ) ), 'Nested structures are dropped, not coerced.' );
	}

	/**
	 * Values that merely look like ids after a cast must not become ids. Each
	 * of these would otherwise arrive at a taxonomy call as a real term that
	 * nobody selected.
	 *
	 * @dataProvider provide_fake_ids
	 *
	 * @param mixed  $value   Raw value.
	 * @param string $because Why it must be refused.
	 */
	public function test_to_ids_refuses_values_that_only_look_numeric( $value, string $because ): void {
		$this->assertSame( array(), Validator::to_ids( array( $value ) ), $because );
	}

	/**
	 * Values that a plain cast would turn into an id.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	public function provide_fake_ids(): array {
		return array(
			'true'           => array( true, '(int) true is 1, which is a real term id.' ),
			'false'          => array( false, 'A boolean is never a term id.' ),
			'numeric prefix' => array( '12abc', 'A cast would silently accept term 12.' ),
			'decimal'        => array( '4.7', 'A term id is a whole number.' ),
			'negative'       => array( '-3', 'Negative ids do not exist.' ),
			'zero'           => array( '0', 'Zero is not a term.' ),
			'null'           => array( null, 'Null is not a submitted id.' ),
			'scientific'     => array( '1e3', 'Exponent notation is not an id.' ),
			'whitespace'     => array( '  ', 'Blank is not an id.' ),
		);
	}

	/**
	 * A single request cannot submit an unbounded number of terms.
	 */
	public function test_to_ids_is_capped(): void {
		$many = range( 1, 500 );

		$this->assertCount( 100, Validator::to_ids( $many ), 'The default cap should hold.' );
		$this->assertCount( 5, Validator::to_ids( $many, 5 ), 'An explicit cap should hold.' );
	}

	/**
	 * Surrounding whitespace is tolerated, because a pasted value often has it.
	 */
	public function test_to_ids_tolerates_whitespace(): void {
		$this->assertSame( array( 9 ), Validator::to_ids( array( ' 9 ' ) ) );
	}

	/**
	 * A sale that ends before it starts is refused; an open-ended one is not.
	 */
	public function test_is_ordered_range(): void {
		$this->assertTrue( Validator::is_ordered_range( '2026-01-01', '2026-01-31' ) );
		$this->assertTrue( Validator::is_ordered_range( '2026-01-01', '2026-01-01' ), 'A one-day sale is valid.' );
		$this->assertTrue( Validator::is_ordered_range( '', '2026-01-31' ), 'Starting immediately is valid.' );
		$this->assertTrue( Validator::is_ordered_range( '2026-01-01', '' ), 'Running until stopped is valid.' );
		$this->assertTrue( Validator::is_ordered_range( '', '' ) );
		$this->assertFalse( Validator::is_ordered_range( '2026-02-01', '2026-01-31' ) );
	}
}
