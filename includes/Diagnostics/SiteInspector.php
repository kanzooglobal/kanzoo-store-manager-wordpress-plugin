<?php
/**
 * Live site inspection.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Diagnostics;

use Kanzoo\StoreManager\Capabilities;
use Kanzoo\StoreManager\Fields\FieldDefinition;
use Kanzoo\StoreManager\Integrations\Acf\AcfFieldProvider;
use Kanzoo\StoreManager\Fields\ReservedKeys;
use Kanzoo\StoreManager\Plugin;
use Kanzoo\StoreManager\Requirements;
use Kanzoo\StoreManager\Router;

defined( 'ABSPATH' ) || exit;

/**
 * Inventories the WordPress and WooCommerce install the plugin is running on.
 *
 * A product editor cannot be built safely against assumptions about where a
 * site keeps its custom fields. This service answers that question on the real
 * site: which field frameworks are installed, which field groups are bound to
 * products and variations, which product types and taxonomies exist, and how
 * orders are stored.
 *
 * Everything here is discovery. Nothing discovered becomes editable: fields
 * become editable only when an administrator approves them, and never when they
 * are merely found.
 *
 * The report is administrator-only. It names plugins, versions and meta keys,
 * which is useful reconnaissance to an attacker and of no use to a store
 * manager.
 */
final class SiteInspector {

	/**
	 * Custom field frameworks the plugin knows how to look for.
	 *
	 * @var array<string, array{label: string, check: string, value: string}>
	 */
	private const FRAMEWORKS = array(
		'acf'          => array(
			'label' => 'Advanced Custom Fields',
			'check' => 'function',
			'value' => 'acf_get_field_groups',
		),
		'acf_pro'      => array(
			'label' => 'Advanced Custom Fields Pro',
			'check' => 'function',
			'value' => 'acf_add_options_page',
		),
		'metabox'      => array(
			'label' => 'Meta Box',
			'check' => 'function',
			'value' => 'rwmb_meta',
		),
		'pods'         => array(
			'label' => 'Pods',
			'check' => 'function',
			'value' => 'pods',
		),
		'jetengine'    => array(
			'label' => 'JetEngine',
			'check' => 'class',
			'value' => 'Jet_Engine',
		),
		'toolset'      => array(
			'label' => 'Toolset Types',
			'check' => 'function',
			'value' => 'wpcf_admin_fields_get_groups',
		),
		'cmb2'         => array(
			'label' => 'CMB2',
			'check' => 'class',
			'value' => 'CMB2',
		),
		'carbonfields' => array(
			'label' => 'Carbon Fields',
			'check' => 'class',
			'value' => 'Carbon_Fields\\Container',
		),
	);

	/**
	 * Build the full report.
	 *
	 * @return array<string, mixed>
	 */
	public function report(): array {
		return array(
			'generatedAt'    => gmdate( 'c' ),
			'environment'    => $this->environment(),
			'woocommerce'    => $this->woocommerce(),
			'theme'          => $this->theme(),
			'plugins'        => $this->plugins(),
			'productTypes'   => $this->product_types(),
			'taxonomies'     => $this->product_taxonomies(),
			'frameworks'     => $this->field_frameworks(),
			'acf'            => $this->acf_groups(),
			'metaKeys'       => $this->product_meta_keys(),
			'roles'          => $this->roles(),
			'restNamespaces' => $this->rest_namespaces(),
			'portal'         => $this->portal(),
			'fields'         => $this->registered_fields(),
		);
	}

	/**
	 * Core versions and configuration.
	 *
	 * @return array<string, mixed>
	 */
	public function environment(): array {
		return array(
			'php'                => PHP_VERSION,
			'wordpress'          => get_bloginfo( 'version' ),
			'multisite'          => is_multisite(),
			'permalinkStructure' => (string) get_option( 'permalink_structure', '' ),
			'prettyPermalinks'   => (bool) get_option( 'permalink_structure' ),
			'locale'             => get_locale(),
			'timezone'           => wp_timezone_string(),
			'memoryLimit'        => (string) ini_get( 'memory_limit' ),
			'maxUpload'          => size_format( wp_max_upload_size() ),
			'debug'              => defined( 'WP_DEBUG' ) && constant( 'WP_DEBUG' ),
		);
	}

	/**
	 * WooCommerce version, storage engine and currency.
	 *
	 * @return array<string, mixed>
	 */
	public function woocommerce(): array {
		if ( ! Requirements::woocommerce_is_active() ) {
			return array( 'active' => false );
		}

		return array(
			'active'         => true,
			'version'        => Requirements::woocommerce_version(),
			'hpos'           => $this->hpos_status(),
			'currency'       => get_woocommerce_currency(),
			'manageStock'    => 'yes' === get_option( 'woocommerce_manage_stock', 'yes' ),
			'lowStockAmount' => (int) get_option( 'woocommerce_notify_low_stock_amount', 2 ),
			'productCount'   => $this->published_product_count(),
		);
	}

	/**
	 * Published product count, guarded against an unexpected count shape.
	 */
	private function published_product_count(): int {
		$counts = wp_count_posts( 'product' );

		return isset( $counts->publish ) ? (int) $counts->publish : 0;
	}

	/**
	 * High-Performance Order Storage state.
	 *
	 * @return array<string, mixed>
	 */
	public function hpos_status(): array {
		if ( ! class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) ) {
			return array(
				'supported' => false,
				'enabled'   => false,
				'note'      => 'This WooCommerce version predates High-Performance Order Storage.',
			);
		}

		$enabled = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

		return array(
			'supported' => true,
			'enabled'   => (bool) $enabled,
			'note'      => $enabled
				? 'Orders are stored in WooCommerce order tables. The portal reads and writes orders through WooCommerce CRUD only.'
				: 'Orders are stored as posts. The portal reads and writes orders through WooCommerce CRUD only, so enabling HPOS later needs no change here.',
		);
	}

	/**
	 * Active theme and its parent.
	 *
	 * @return array<string, mixed>
	 */
	public function theme(): array {
		$theme  = wp_get_theme();
		$parent = $theme->parent();

		return array(
			'name'       => $theme->get( 'Name' ),
			'version'    => $theme->get( 'Version' ),
			'stylesheet' => get_stylesheet(),
			'isChild'    => (bool) $parent,
			'parent'     => $parent ? $parent->get( 'Name' ) : '',
			'blockTheme' => function_exists( 'wp_is_block_theme' ) && wp_is_block_theme(),
		);
	}

	/**
	 * Active plugins with their versions.
	 *
	 * @return array<int, array<string, string>>
	 */
	public function plugins(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$all    = get_plugins();
		$active = (array) get_option( 'active_plugins', array() );

		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}

		$rows = array();

		foreach ( $active as $file ) {
			if ( ! isset( $all[ $file ] ) ) {
				continue;
			}

			$rows[] = array(
				'file'    => (string) $file,
				'name'    => (string) $all[ $file ]['Name'],
				'version' => (string) $all[ $file ]['Version'],
			);
		}

		usort(
			$rows,
			static function ( array $a, array $b ): int {
				return strcasecmp( $a['name'], $b['name'] );
			}
		);

		return $rows;
	}

	/**
	 * Registered WooCommerce product types.
	 *
	 * Read live rather than hard-coded, so a third-party product type appears
	 * here instead of being silently coerced to `simple` by the editor.
	 *
	 * @return array<string, string>
	 */
	public function product_types(): array {
		return function_exists( 'wc_get_product_types' ) ? (array) wc_get_product_types() : array();
	}

	/**
	 * Taxonomies attached to products.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function product_taxonomies(): array {
		$taxonomies = get_object_taxonomies( 'product', 'objects' );
		$rows       = array();

		foreach ( $taxonomies as $taxonomy ) {
			if ( ! $taxonomy instanceof \WP_Taxonomy ) {
				continue;
			}

			$rows[] = array(
				'slug'         => $taxonomy->name,
				'label'        => is_object( $taxonomy->labels ) ? (string) $taxonomy->labels->name : $taxonomy->name,
				'public'       => (bool) $taxonomy->public,
				'hierarchical' => (bool) $taxonomy->hierarchical,
				'core'         => in_array( $taxonomy->name, array( 'product_cat', 'product_tag', 'product_type', 'product_visibility', 'product_shipping_class' ), true ),
				'terms'        => (int) wp_count_terms(
					array(
						'taxonomy'   => $taxonomy->name,
						'hide_empty' => false,
					)
				),
			);
		}

		return $rows;
	}

	/**
	 * Which custom field frameworks are present.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function field_frameworks(): array {
		$rows = array();

		foreach ( self::FRAMEWORKS as $id => $framework ) {
			$present = 'function' === $framework['check']
				? function_exists( $framework['value'] )
				: class_exists( $framework['value'] );

			$rows[] = array(
				'id'      => $id,
				'label'   => $framework['label'],
				'present' => $present,
			);
		}

		return $rows;
	}

	/**
	 * ACF field groups bound to products or variations, with their fields.
	 *
	 * Which groups apply is decided by ACF itself, with the same call the
	 * portal's provider makes, rather than by reading location rules here. ACF
	 * has a dozen ways to target a product — the post type, a category, a
	 * product type, a template, a single product by id — and a rule reader that
	 * knows three of them reports a store's groups as absent while the portal
	 * shows their fields perfectly well. Asking ACF cannot disagree with asking
	 * ACF.
	 *
	 * Field keys are recorded because ACF must be written by key, not by name:
	 * writing by name loses ACF's field reference meta and breaks the site's
	 * own rendering of that field.
	 *
	 * @return array<string, mixed>
	 */
	public function acf_groups(): array {
		if ( ! function_exists( 'acf_get_field_groups' ) || ! function_exists( 'acf_get_fields' ) ) {
			return array(
				'available' => false,
				'groups'    => array(),
			);
		}

		$groups = array();
		$seen   = array();

		$scopes = array(
			FieldDefinition::SCOPE_PRODUCT   => 'product',
			FieldDefinition::SCOPE_VARIATION => 'product_variation',
		);

		foreach ( $scopes as $scope => $post_type ) {
			foreach ( (array) acf_get_field_groups( array( 'post_type' => $post_type ) ) as $group ) {
				if ( ! is_array( $group ) ) {
					continue;
				}

				$key = (string) ( $group['key'] ?? '' );

				if ( '' === $key || isset( $seen[ $key ] ) ) {
					continue;
				}

				$seen[ $key ] = true;
				$fields       = array();
				$offered      = 0;

				foreach ( (array) acf_get_fields( $group ) as $field ) {
					if ( ! is_array( $field ) ) {
						continue;
					}

					$type      = (string) ( $field['type'] ?? '' );
					$supported = $this->acf_type_is_supported( $type );
					$offered  += $supported ? 1 : 0;

					$fields[] = array(
						'key'         => (string) ( $field['key'] ?? '' ),
						'name'        => (string) ( $field['name'] ?? '' ),
						'label'       => (string) ( $field['label'] ?? '' ),
						'type'        => $type,
						'required'    => ! empty( $field['required'] ),
						'hasChoices'  => ! empty( $field['choices'] ),
						'conditional' => ! empty( $field['conditional_logic'] ),
						'supported'   => $supported,
					);
				}

				$groups[] = array(
					'key'     => $key,
					'title'   => (string) ( $group['title'] ?? '' ),
					'scope'   => $scope,
					'fields'  => $fields,
					'offered' => $offered,
				);
			}
		}

		return array(
			'available' => true,
			'groups'    => $groups,
		);
	}

	/**
	 * Whether the portal's editor can render an ACF field type today.
	 *
	 * Asks the provider rather than keeping a list. This screen exists to tell
	 * whoever configures the portal which of their ACF fields will appear in
	 * it, and it used to answer from its own copy of that list. The two drifted:
	 * a button group was editable in the portal while this screen reported it as
	 * unsupported. A diagnostic that disagrees with the code is worse than no
	 * diagnostic, because somebody believes it and stops looking.
	 *
	 * @param string $type ACF field type.
	 */
	private function acf_type_is_supported( string $type ): bool {
		return AcfFieldProvider::supports_acf_type( $type );
	}

	/**
	 * A bounded sample of the meta keys products actually use.
	 *
	 * Discovery only. Appearing in this list gives a key no access whatsoever:
	 * a field becomes editable when an administrator approves it, and reserved
	 * keys can never be approved at all. The list exists so that whoever
	 * configures the portal can see what the site stores before deciding.
	 *
	 * @return array<string, mixed>
	 */
	public function product_meta_keys(): array {
		global $wpdb;

		$limit = 100;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off administrator diagnostic; caching a discovery snapshot would make it misleading.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT m.meta_key AS meta_key, COUNT(*) AS uses
				FROM {$wpdb->postmeta} m
				INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id
				WHERE p.post_type = 'product'
				GROUP BY m.meta_key
				ORDER BY uses DESC
				LIMIT %d",
				$limit
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		$keys = array();

		foreach ( (array) $rows as $row ) {
			$key = (string) ( $row['meta_key'] ?? '' );

			if ( '' === $key ) {
				continue;
			}

			$keys[] = array(
				'key'      => $key,
				'uses'     => (int) ( $row['uses'] ?? 0 ),
				'reserved' => ReservedKeys::is_reserved( $key ),
				'core'     => $this->is_core_product_meta( $key ),
			);
		}

		return array(
			'limit' => $limit,
			'keys'  => $keys,
		);
	}

	/**
	 * Whether a meta key is one WooCommerce core owns.
	 *
	 * @param string $key Meta key.
	 */
	private function is_core_product_meta( string $key ): bool {
		$core = array(
			'_sku',
			'_price',
			'_regular_price',
			'_sale_price',
			'_sale_price_dates_from',
			'_sale_price_dates_to',
			'_stock',
			'_stock_status',
			'_manage_stock',
			'_backorders',
			'_low_stock_amount',
			'_sold_individually',
			'_weight',
			'_length',
			'_width',
			'_height',
			'_virtual',
			'_downloadable',
			'_visibility',
			'_featured',
			'_tax_status',
			'_tax_class',
			'_purchase_note',
			'_product_image_gallery',
			'_downloadable_files',
			'_download_limit',
			'_download_expiry',
			'_product_url',
			'_button_text',
			'_variation_description',
		);

		return in_array( $key, $core, true );
	}

	/**
	 * Site roles, with whether they can open the portal.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function roles(): array {
		$rows = array();

		foreach ( wp_roles()->roles as $slug => $role ) {
			$capabilities = isset( $role['capabilities'] ) && is_array( $role['capabilities'] ) ? $role['capabilities'] : array();

			$rows[] = array(
				'slug'            => (string) $slug,
				'label'           => translate_user_role( (string) ( $role['name'] ?? $slug ) ),
				'hasAccessCap'    => ! empty( $capabilities[ Capabilities::ACCESS ] ),
				'canManageSite'   => ! empty( $capabilities['manage_options'] ),
				'canEditProducts' => ! empty( $capabilities['edit_products'] ),
				'capabilityCount' => count( array_filter( $capabilities ) ),
			);
		}

		return $rows;
	}

	/**
	 * REST namespaces registered on this site.
	 *
	 * @return array<int, string>
	 */
	public function rest_namespaces(): array {
		$server = rest_get_server();

		return array_values( (array) $server->get_namespaces() );
	}

	/**
	 * Portal route configuration, and anything conflicting with it.
	 *
	 * @return array<string, mixed>
	 */
	public function portal(): array {
		$base     = Router::route_base();
		$conflict = get_page_by_path( $base, OBJECT, array( 'page', 'post' ) );

		return array(
			'base'             => $base,
			'url'              => Router::portal_url( '/' ),
			'prettyPermalinks' => (bool) get_option( 'permalink_structure' ),
			'slugConflict'     => $conflict instanceof \WP_Post
				? array(
					'id'    => $conflict->ID,
					'title' => $conflict->post_title,
					'type'  => $conflict->post_type,
				)
				: null,
		);
	}

	/**
	 * Approved custom field definitions, and the reserved key list.
	 *
	 * @return array<string, mixed>
	 */
	public function registered_fields(): array {
		$registry = Plugin::instance()->fields();

		$summarise = static function ( array $definitions ): array {
			$rows = array();

			foreach ( $definitions as $definition ) {
				$rows[] = array(
					'key'      => $definition->key(),
					'label'    => (string) $definition->get( 'label', '' ),
					'type'     => $definition->type(),
					'provider' => $definition->provider(),
					'section'  => $definition->section(),
				);
			}

			return $rows;
		};

		return array(
			'providers'    => array_keys( $registry->available_providers() ),
			'product'      => $summarise( $registry->definitions( 0, FieldDefinition::SCOPE_PRODUCT ) ),
			'variation'    => $summarise( $registry->definitions( 0, FieldDefinition::SCOPE_VARIATION ) ),
			'reservedKeys' => ReservedKeys::all(),
		);
	}
}
