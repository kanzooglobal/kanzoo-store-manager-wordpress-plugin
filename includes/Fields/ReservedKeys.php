<?php
/**
 * Meta keys the portal must never expose or write.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * The hard deny-list for the custom field system.
 *
 * The portal works from an allow-list: a field is editable because an
 * administrator approved it, never because it happens to exist in the database.
 * Within the custom field system this class is the second line of defence —
 * even an approved or filter-added field is refused if its key belongs to
 * WordPress or WooCommerce internals.
 *
 * Its scope is exactly that and no wider. It is consulted by
 * `FieldDefinition::from_array()`, which every custom field passes through. It
 * is deliberately not consulted by the product editor's save path: that path
 * writes a fixed list of WooCommerce properties through CRUD setters and never
 * touches a meta key by name, so there is nothing there for a deny-list to
 * deny. Do not read this class as a guarantee that other code cannot write a
 * reserved key — `ProductWriter::MANAGED` is what protects that path.
 */
final class ReservedKeys {

	/**
	 * Exact keys that are always refused.
	 *
	 * @var array<int, string>
	 */
	private const EXACT = array(
		'_edit_lock',
		'_edit_last',
		'_thumbnail_id',
		'_product_version',
		'_wp_old_slug',
		'_wp_old_date',
		'_wp_page_template',
		'_wp_attached_file',
		'_wp_attachment_metadata',
		'_wc_review_count',
		'_wc_rating_count',
		'_wc_average_rating',
		'_children',
		'_default_attributes',
		'_product_attributes',
		'total_sales',
	);

	/**
	 * Key prefixes that are always refused.
	 *
	 * @var array<int, string>
	 */
	private const PREFIXES = array(
		'_oembed_',
		'_transient_',
		'_site_transient_',
		'_wp_attachment',
		'_menu_item_',
		'_elementor',
		'_yoast_',
		'_edd_',
	);

	/**
	 * Whether a meta key is refused.
	 *
	 * @param string $key Meta key.
	 */
	public static function is_reserved( string $key ): bool {
		$key = trim( $key );

		if ( '' === $key ) {
			return true;
		}

		/*
		 * Every key that starts with an underscore is refused. WordPress treats
		 * those as protected metadata, and they are where WooCommerce keeps
		 * the product itself — `_price`, `_sku`, `_stock`, `_regular_price` —
		 * along with ACF's pointers to its field definitions. Writing one of
		 * them by name goes around WooCommerce and leaves its lookup tables
		 * describing a product that no longer exists. The list below it stays,
		 * for the unprefixed keys that are just as internal.
		 *
		 * The list is compared without regard to case. WordPress looks meta
		 * keys up with `meta_key = %s`, and the usual collation of the meta
		 * table ignores case, so a field named `Total_Sales` reads and writes
		 * the row that `total_sales` names.
		 */
		$lower    = strtolower( $key );
		$reserved = 0 === strpos( $key, '_' ) || in_array( $lower, self::EXACT, true );

		if ( ! $reserved ) {
			foreach ( self::PREFIXES as $prefix ) {
				if ( 0 === strpos( $lower, $prefix ) ) {
					$reserved = true;
					break;
				}
			}
		}

		/**
		 * Filters whether a meta key is refused by the portal.
		 *
		 * Integrations should use this to protect their own internal metadata
		 * from ever being surfaced as an editable field.
		 *
		 * @param bool   $reserved Whether the key is refused.
		 * @param string $key      Meta key.
		 */
		return (bool) apply_filters( 'kanzoo_store_manager_is_reserved_meta_key', $reserved, $key );
	}

	/**
	 * The keys and prefixes, for display on the diagnostics screen.
	 *
	 * @return array{exact: array<int, string>, prefixes: array<int, string>}
	 */
	public static function all(): array {
		return array(
			'exact'    => self::EXACT,
			'prefixes' => self::PREFIXES,
		);
	}
}
