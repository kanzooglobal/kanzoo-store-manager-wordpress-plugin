<?php
/**
 * The reserved meta key guard.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Fields\ReservedKeys;
use PHPUnit\Framework\TestCase;

/**
 * This guard is the last thing standing between a misconfigured field
 * definition and a client-editable `_edit_lock`. It is deliberately paranoid.
 */
final class ReservedKeysTest extends TestCase {

	/**
	 * WordPress and WooCommerce internals are always refused.
	 *
	 * @dataProvider provide_reserved
	 *
	 * @param string $key Meta key.
	 */
	public function test_internal_keys_are_reserved( string $key ): void {
		$this->assertTrue( ReservedKeys::is_reserved( $key ), $key . ' must never be editable.' );
	}

	/**
	 * Reserved cases.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function provide_reserved(): array {
		return array(
			'edit lock'         => array( '_edit_lock' ),
			'edit last'         => array( '_edit_last' ),
			'thumbnail'         => array( '_thumbnail_id' ),
			'product version'   => array( '_product_version' ),
			'old slug'          => array( '_wp_old_slug' ),
			'attachment file'   => array( '_wp_attached_file' ),
			'attachment prefix' => array( '_wp_attachment_backup_sizes' ),
			'oembed prefix'     => array( '_oembed_abc123' ),
			'transient prefix'  => array( '_transient_something' ),
			'rating count'      => array( '_wc_rating_count' ),
			'attributes'        => array( '_product_attributes' ),
			'sales total'       => array( 'total_sales' ),
			'empty'             => array( '' ),
			'whitespace'        => array( '   ' ),
		);
	}

	/**
	 * Ordinary field keys are allowed through.
	 *
	 * @dataProvider provide_allowed
	 *
	 * @param string $key Meta key.
	 */
	public function test_ordinary_keys_are_allowed( string $key ): void {
		$this->assertFalse( ReservedKeys::is_reserved( $key ), $key . ' should be available for approval.' );
	}

	/**
	 * Allowed cases.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function provide_allowed(): array {
		return array(
			'artisan name' => array( 'artisan_name' ),
			'material'     => array( 'material' ),
			'underscored'  => array( '_care_instructions' ),
			'acf key'      => array( 'field_5f3a1b2c3d4e5' ),
			'country'      => array( 'country_of_origin' ),
		);
	}
}
