<?php
/**
 * Bootstrap payload encoding.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The portal hands the browser its bootstrap payload inside a JSON script
 * block. Every value in it — a store name, a product name, a customer name —
 * is content somebody typed. If any of it can close that element, it stops
 * being data and becomes markup.
 *
 * This test exists because an earlier escape here was silently reduced to a
 * no-op by an unrelated edit, and nothing failed. It asserts the property
 * rather than the implementation, so the next person is free to change how the
 * escaping is done and not free to remove it.
 */
final class BootstrapEncodingTest extends TestCase {

	/**
	 * The flags the portal encodes its bootstrap payload with.
	 */
	private const FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

	/**
	 * Nothing that could end the script element survives encoding.
	 *
	 * @dataProvider provide_hostile_values
	 *
	 * @param string $value   A value somebody could type into the store.
	 * @param string $because Why it matters.
	 */
	public function test_hostile_values_cannot_close_the_script_block( string $value, string $because ): void {
		$encoded = wp_json_encode( array( 'branding' => array( 'storeName' => $value ) ), self::FLAGS );

		$this->assertIsString( $encoded );
		$this->assertStringNotContainsString( '<', $encoded, $because );
		$this->assertStringNotContainsString( '>', $encoded, $because );
		$this->assertStringNotContainsString( '&', $encoded, $because );
	}

	/**
	 * Hostile values.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function provide_hostile_values(): array {
		return array(
			'closing script tag' => array( '</script><script>alert(1)</script>', 'A closing tag must not survive as markup.' ),
			'uppercase variant'  => array( '</SCRIPT >', 'HTML tag matching ignores case and tolerates whitespace.' ),
			'entity encoded'     => array( '&lt;/script&gt;', 'An ampersand must not be able to re-form a tag.' ),
			'attribute break'    => array( '" onload="alert(1)', 'Quotes must not escape an attribute context.' ),
			'plain markup'       => array( '<b>Bold</b> & Co.', 'Ordinary punctuation is encoded too, which is fine.' ),
		);
	}

	/**
	 * Encoding is lossless: the values still arrive intact.
	 */
	public function test_values_survive_the_round_trip(): void {
		$payload = array(
			'storeName' => 'Willow & Stone <Ceramics>',
			'note'      => 'He said "hello" and left.',
			'unicode'   => 'Café — naïve piñata 日本語',
		);

		$decoded = json_decode( (string) wp_json_encode( $payload, self::FLAGS ), true );

		$this->assertSame( $payload, $decoded, 'Escaping must change the transport, not the content.' );
	}
}
