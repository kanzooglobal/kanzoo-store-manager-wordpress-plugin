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

			/*
			 * WooCommerce keeps the product itself in underscored keys. Each
			 * of these, approved as an extra field, would have been written
			 * with update_post_meta() around WooCommerce entirely.
			 */
			'price'             => array( '_price' ),
			'regular price'     => array( '_regular_price' ),
			'sku'               => array( '_sku' ),
			'stock'             => array( '_stock' ),
			'stock status'      => array( '_stock_status' ),
			'gallery'           => array( '_product_image_gallery' ),
			'any underscore'    => array( '_care_instructions' ),
			'sales total'       => array( 'total_sales' ),

			// Meta keys are looked up without regard to case, so these read
			// and write the same rows as their lowercase forms.
			'mixed case'        => array( 'Total_Sales' ),
			'upper case'        => array( 'TOTAL_SALES' ),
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
			'artisan name'     => array( 'artisan_name' ),
			'material'         => array( 'material' ),
			'inner underscore' => array( 'care_instructions_' ),
			'acf key'          => array( 'field_5f3a1b2c3d4e5' ),
			'country'          => array( 'country_of_origin' ),
		);
	}
}
