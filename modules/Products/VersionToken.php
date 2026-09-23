<?php
/**
 * Version tokens for products and variations.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Products;

defined( 'ABSPATH' ) || exit;

/**
 * Tells a screen's copy of a product from the stored one, and says how they differ.
 *
 * A token has three parts: the modified time, the stock quantity, and a short
 * hash of everything else the portal lets somebody edit.
 *
 * The time catches another save. It cannot be the whole answer, because a
 * storefront sale saves the product too: wc_update_product_stock() writes the
 * new quantity and then calls save(), and the data store writes post_modified
 * on every save, whatever changed. A token of the time alone refused a price
 * or a description edit whenever somebody bought the product while the editor
 * was open.
 *
 * The quantity is carried because it is the one thing a sale changes that an
 * editor shows, so a save that writes stock is refused whenever it moved — a
 * stale absolute number written over real sales is the one conflict that
 * cannot be put right afterwards.
 *
 * The hash is what lets any other save through a sale. When the time has moved
 * but nothing the portal edits has, apart from stock, the save cannot be
 * overwriting anybody's work, and it goes ahead.
 *
 * Tokens from screens opened before the hash existed have two parts. They are
 * compared exactly as they were then: on the time, with the quantity allowed to
 * move under a save that does not write stock.
 */
final class VersionToken {

	/**
	 * Nothing has changed.
	 */
	public const SAME = 'same';

	/**
	 * Only the quantity has changed, without the product being saved.
	 */
	public const STOCK_MOVED = 'stock_moved';

	/**
	 * The product was saved since, and nothing but its stock changed.
	 */
	public const RESAVED = 'resaved';

	/**
	 * Something a save could overwrite has changed.
	 */
	public const CHANGED = 'changed';

	/**
	 * The fields whose save needs the quantity the screen showed to be the
	 * quantity stored: the quantity itself, whether it is counted, and the
	 * availability WooCommerce works out from it.
	 *
	 * @var array<int, string>
	 */
	public const STOCK_FIELDS = array( 'manageStock', 'stockQuantity', 'stockStatus' );

	/**
	 * Build a token.
	 *
	 * @param \WC_DateTime|null    $modified When the product or variation was last saved.
	 * @param int|float|null       $quantity Its stock quantity, or null when it counts none.
	 * @param array<string, mixed> $content Every other value the portal edits.
	 */
	public static function build( $modified, $quantity, array $content ): string {
		return sprintf(
			'%s:%s:%s',
			$modified instanceof \WC_DateTime ? (string) $modified->getTimestamp() : '0',
			null === $quantity || '' === $quantity ? 'n' : (string) (int) $quantity,
			substr( md5( (string) wp_json_encode( $content ) ), 0, 12 )
		);
	}

	/**
	 * Whether a save built on a loaded token may go ahead.
	 *
	 * A save that writes stock goes ahead only when nothing has moved. Any
	 * other save also goes ahead when only the quantity has moved, or when the
	 * product was saved since without anything but its stock changing — which
	 * is what a sale does.
	 *
	 * @param string               $loaded  The token the screen loaded.
	 * @param string               $current The token of the product as stored now.
	 * @param array<string, mixed> $fields  The managed fields the save writes.
	 * @param bool                 $covered Whether the token's content part covers everything
	 *                                      the save writes. Custom fields are not covered, so
	 *                                      a save carrying them is held to the time.
	 */
	public static function permits( string $loaded, string $current, array $fields, bool $covered ): bool {
		$relation = self::compare( $loaded, $current );

		if ( self::SAME === $relation ) {
			return true;
		}

		if ( array() !== array_intersect( array_keys( $fields ), self::STOCK_FIELDS ) ) {
			return false;
		}

		return self::STOCK_MOVED === $relation || ( $covered && self::RESAVED === $relation );
	}

	/**
	 * How a token a screen loaded differs from the current one.
	 *
	 * @param string $loaded  The token the screen loaded.
	 * @param string $current The token of the product as stored now.
	 *
	 * @return string One of the constants on this class.
	 */
	public static function compare( string $loaded, string $current ): string {
		list( $time, $quantity, $content ) = array_pad( explode( ':', $loaded, 3 ), 3, '' );
		list( $now, $stock, $stored )      = array_pad( explode( ':', $current, 3 ), 3, '' );

		// A screen opened before the hash existed vouches for less, not nothing.
		$content_matches = '' === $content || $content === $stored;

		if ( $time === $now && $quantity === $stock && $content_matches ) {
			return self::SAME;
		}

		if ( ! $content_matches ) {
			return self::CHANGED;
		}

		if ( $time === $now ) {
			return self::STOCK_MOVED;
		}

		return '' !== $content ? self::RESAVED : self::CHANGED;
	}
}
