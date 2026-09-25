<?php
/**
 * Why an approved ACF field is, or is not, on a product in the portal.
 *
 * Read-only. It changes nothing, and it never prints what a field holds: only
 * whether it holds anything. Run it on the site with WP-CLI, as the person
 * who uses the portal, so it sees what the portal sees:
 *
 *   wp eval-file diagnose-fields.php <product-id> --user=<store manager login>
 *
 * It runs outside wp-admin, as the portal's own requests do. That matters:
 * a field group a theme registers only inside wp-admin, or one whose rules
 * say "Current User is Viewing back end", exists in wp-admin and on the Extra
 * fields page but not when the portal asks. Each field it finds is traced
 * through the same steps the portal takes, and the first step that stops it is
 * named.
 *
 * Not part of the plugin: it is not in the release zip.
 *
 * @package Kanzoo\StoreManager
 */

// No strict_types: WP-CLI's eval-file runs this through eval().

use Kanzoo\StoreManager\Fields\FieldApprovals;
use Kanzoo\StoreManager\Fields\FieldDefinition;
use Kanzoo\StoreManager\Fields\FieldResponse;
use Kanzoo\StoreManager\Fields\FieldValues;
use Kanzoo\StoreManager\Fields\ReservedKeys;
use Kanzoo\StoreManager\Integrations\Acf\AcfFieldProvider;
use Kanzoo\StoreManager\Plugin;

$kzsm_out = static function ( string $line = '' ): void {
	echo $line, "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A terminal report.
};

$kzsm_id = (int) ( $args[0] ?? 0 );

if ( $kzsm_id <= 0 ) {
	$kzsm_out( 'Usage: wp eval-file diagnose-fields.php <product-id> --user=<store manager login>' );
	return;
}

if ( ! class_exists( Plugin::class ) ) {
	$kzsm_out( 'Kanzoo Store Manager is not active on this site.' );
	return;
}

// ---- Environment ----------------------------------------------------------------

$kzsm_user    = wp_get_current_user();
$kzsm_theme   = wp_get_theme();
$kzsm_plugins = array();

foreach ( (array) get_option( 'active_plugins', array() ) as $kzsm_file ) {
	$kzsm_data      = get_plugin_data( WP_PLUGIN_DIR . '/' . $kzsm_file, false, false );
	$kzsm_plugins[] = ( $kzsm_data['Name'] ? $kzsm_data['Name'] : $kzsm_file ) . ' ' . $kzsm_data['Version'];
}

$kzsm_out( '# Store Manager field check, product ' . $kzsm_id );
$kzsm_out();
$kzsm_out( '## Environment' );
$kzsm_out( '- WordPress: ' . get_bloginfo( 'version' ) );
$kzsm_out( '- WooCommerce: ' . ( defined( 'WC_VERSION' ) ? WC_VERSION : 'not active' ) );
$kzsm_out( '- PHP: ' . PHP_VERSION );
$kzsm_out( '- ACF: ' . ( function_exists( 'acf_get_setting' ) ? acf_get_setting( 'version' ) . ( acf_get_setting( 'pro' ) ? ' (Pro)' : '' ) : 'not active' ) );
$kzsm_out( '- Store Manager: ' . ( defined( 'KZSM_VERSION' ) ? KZSM_VERSION : '?' ) );
$kzsm_out( '- Theme: ' . $kzsm_theme->get( 'Name' ) . ' ' . $kzsm_theme->get( 'Version' ) . ( $kzsm_theme->parent() ? ' (child of ' . $kzsm_theme->parent()->get( 'Name' ) . ')' : '' ) );
$kzsm_out( '- Persistent object cache: ' . ( wp_using_ext_object_cache() ? 'yes' : 'no' ) );
$kzsm_out( '- Multilingual: ' . ( defined( 'ICL_SITEPRESS_VERSION' ) ? 'WPML ' . ICL_SITEPRESS_VERSION : ( function_exists( 'pll_current_language' ) ? 'Polylang' : 'none found' ) ) );
$kzsm_out( '- Running as: ' . ( $kzsm_user->exists() ? $kzsm_user->user_login . ' (' . implode( ', ', $kzsm_user->roles ) . ')' : 'nobody: pass --user=<store manager login>' ) );
$kzsm_out( '- In wp-admin: ' . ( is_admin() ? 'yes (results will not match the portal)' : 'no, as the portal' ) );
$kzsm_out( '- Active plugins: ' . implode( '; ', $kzsm_plugins ) );
$kzsm_out();

// ---- The product ------------------------------------------------------------------

$kzsm_product = function_exists( 'wc_get_product' ) ? wc_get_product( $kzsm_id ) : null;

if ( ! $kzsm_product ) {
	$kzsm_out( 'There is no product ' . $kzsm_id . '.' );
	return;
}

$kzsm_scope = $kzsm_product->is_type( 'variation' ) ? FieldDefinition::SCOPE_VARIATION : FieldDefinition::SCOPE_PRODUCT;
$kzsm_terms = static function ( int $id, string $taxonomy ): string {
	$terms = get_the_terms( $id, $taxonomy );

	return is_array( $terms ) ? implode( ', ', wp_list_pluck( $terms, 'slug' ) ) : '';
};

$kzsm_out( '## Product' );
$kzsm_out( '- Name: ' . $kzsm_product->get_name() );
$kzsm_out( '- Type: ' . $kzsm_product->get_type() . ', status: ' . $kzsm_product->get_status() . ', scope: ' . $kzsm_scope );
$kzsm_out( '- Categories: ' . $kzsm_terms( $kzsm_id, 'product_cat' ) );
$kzsm_template = (string) get_post_meta( $kzsm_id, '_wp_page_template', true );
$kzsm_out( '- Template: ' . ( '' !== $kzsm_template ? $kzsm_template : 'none' ) );
$kzsm_out();

if ( ! function_exists( 'acf_get_field_groups' ) ) {
	$kzsm_out( 'ACF is not loaded outside wp-admin on this site, so the portal can show no ACF field at all.' );
	return;
}

// ---- What the portal would send --------------------------------------------------

$kzsm_registry = Plugin::instance()->fields();
$kzsm_shown    = array();
$kzsm_failure  = null;

try {
	$kzsm_payload = ( new FieldValues( $kzsm_registry ) )->payload( $kzsm_id, $kzsm_scope );

	foreach ( $kzsm_payload['fields'] as $kzsm_field ) {
		$kzsm_shown[ (string) ( $kzsm_field['key'] ?? '' ) ] = (string) ( $kzsm_field['label'] ?? '' );
	}
} catch ( \Throwable $kzsm_error ) {
	$kzsm_failure = get_class( $kzsm_error ) . ' at ' . basename( $kzsm_error->getFile() ) . ':' . $kzsm_error->getLine();
}

$kzsm_response = FieldResponse::for_object( new FieldValues( $kzsm_registry ), $kzsm_id, $kzsm_scope );

$kzsm_out( '## What the portal sends for this product' );

if ( null !== $kzsm_failure || ! empty( $kzsm_response['customFieldsUnavailable'] ) ) {
	$kzsm_out( '- READING THE FIELDS FAILED, so the portal shows none of them and a warning instead: ' . ( $kzsm_failure ?? 'see the error log' ) );
}

$kzsm_out( '- Fields: ' . ( $kzsm_shown ? implode( ', ', array_keys( $kzsm_shown ) ) : 'none' ) );
$kzsm_out( '- Sections: ' . implode( ', ', wp_list_pluck( (array) $kzsm_response['customFieldSections'], 'label' ) ) );
$kzsm_out();

// ---- Every ACF group, and where each field stops ------------------------------

$kzsm_screen = acf_get_location_screen( array( 'post_id' => $kzsm_id ) );

// From 1.3.0-rc.2 the portal counts as the back end for ACF's "Current User"
// rule, so this check asks the same way when the plugin installed does.
if ( method_exists( AcfFieldProvider::class, 'as_back_end' ) ) {
	add_filter( 'acf/location/match_rule/type=current_user', array( AcfFieldProvider::class, 'as_back_end' ), 10, 2 );
}

$kzsm_rule_text = static function ( array $rule ): string {
	return ( $rule['param'] ?? '?' ) . ' ' . ( $rule['operator'] ?? '==' ) . ' ' . ( $rule['value'] ?? '' );
};
$kzsm_known     = array();
$kzsm_by_name   = array();
$kzsm_rows      = array();

$kzsm_out( '## ACF field groups ACF loads outside wp-admin' );

foreach ( (array) acf_get_field_groups() as $kzsm_group ) {
	if ( ! is_array( $kzsm_group ) || empty( $kzsm_group['key'] ) ) {
		continue;
	}

	$kzsm_source  = ! empty( $kzsm_group['local'] ) ? 'registered in ' . $kzsm_group['local'] : 'stored in the database';
	$kzsm_applies = acf_get_field_group_visibility( $kzsm_group, array( 'post_id' => $kzsm_id ) );
	$kzsm_sets    = array();
	$kzsm_failed  = array();

	foreach ( (array) ( $kzsm_group['location'] ?? array() ) as $kzsm_set ) {
		$kzsm_texts = array();

		foreach ( (array) $kzsm_set as $kzsm_rule ) {
			if ( ! is_array( $kzsm_rule ) ) {
				continue;
			}

			$kzsm_texts[] = $kzsm_rule_text( $kzsm_rule );

			if ( ! acf_match_location_rule( $kzsm_rule, $kzsm_screen, $kzsm_group ) ) {
				$kzsm_failed[] = $kzsm_rule_text( $kzsm_rule );
			}
		}

		$kzsm_sets[] = implode( ' AND ', $kzsm_texts );
	}

	$kzsm_out( sprintf( '- %s (%s), %s, %s: %s', $kzsm_group['title'] ?? '', $kzsm_group['key'], $kzsm_source, empty( $kzsm_group['active'] ) ? 'INACTIVE' : 'active', $kzsm_applies ? 'applies to this product' : 'does NOT apply to this product' ) );
	$kzsm_out( '  - Rules: ' . ( $kzsm_sets ? implode( ' OR ', $kzsm_sets ) : 'none' ) );

	if ( ! $kzsm_applies && $kzsm_failed ) {
		$kzsm_out( '  - Rules that do not hold here: ' . implode( '; ', array_unique( $kzsm_failed ) ) );
	}

	foreach ( (array) acf_get_fields( $kzsm_group['key'] ) as $kzsm_field ) {
		if ( ! is_array( $kzsm_field ) || empty( $kzsm_field['key'] ) ) {
			continue;
		}

		$kzsm_known[ $kzsm_field['key'] ] = true;

		if ( in_array( $kzsm_field['type'] ?? '', array( 'tab', 'message', 'accordion' ), true ) ) {
			continue;
		}

		$kzsm_name  = (string) ( $kzsm_field['name'] ?? '' );
		$kzsm_entry = FieldApprovals::entry( FieldApprovals::id( 'acf', $kzsm_field['key'] ) );
		$kzsm_value = get_post_meta( $kzsm_id, $kzsm_name, true );
		$kzsm_why   = '';

		if ( isset( $kzsm_shown[ $kzsm_name ] ) && ! isset( $kzsm_by_name[ $kzsm_name ] ) ) {
			$kzsm_why = '';
		} elseif ( '' !== AcfFieldProvider::unsupported_reason( (string) $kzsm_field['type'] ) ) {
			$kzsm_why = 'its kind (' . $kzsm_field['type'] . ') is not one the portal edits';
		} elseif ( ReservedKeys::is_reserved( $kzsm_name ) ) {
			$kzsm_why = 'its name "' . $kzsm_name . '" starts with an underscore or is one WordPress uses, so the portal refuses it';
		} elseif ( null === $kzsm_entry ) {
			$kzsm_why = 'not approved on the Extra fields page';
		} elseif ( ! $kzsm_entry['enabled'] ) {
			$kzsm_why = 'switched off on the Extra fields page';
		} elseif ( ! $kzsm_applies ) {
			$kzsm_why = 'its group does not apply to this product (see the rules above)';
		} elseif ( isset( $kzsm_by_name[ $kzsm_name ] ) ) {
			$kzsm_why = 'another approved field has the same name "' . $kzsm_name . '" and is shown instead';
		} else {
			$kzsm_why = 'its conditional logic can never show it on this product, or the scope does not match';
		}

		if ( '' === $kzsm_why ) {
			$kzsm_by_name[ $kzsm_name ] = true;
		}

		$kzsm_rows[] = array(
			$kzsm_group['title'] ?? '',
			$kzsm_field['label'] ?? '',
			$kzsm_name,
			$kzsm_field['key'],
			$kzsm_field['type'] ?? '',
			'' === AcfFieldProvider::unsupported_reason( (string) $kzsm_field['type'] ) ? 'yes' : 'no',
			null === $kzsm_entry ? 'no' : ( $kzsm_entry['enabled'] ? 'yes' : 'off' ),
			$kzsm_applies ? 'yes' : 'no',
			( '' === $kzsm_value || null === $kzsm_value || array() === $kzsm_value ) ? 'empty' : 'has a value',
			'' === $kzsm_why ? 'SHOWN' : 'not shown: ' . $kzsm_why,
		);
	}
}

$kzsm_out();
$kzsm_out( '## Every field' );
$kzsm_out( '| Group | Field | Name | Key | Type | Supported | Approved | Group applies | Stored | In the portal |' );
$kzsm_out( '|---|---|---|---|---|---|---|---|---|---|' );

foreach ( $kzsm_rows as $kzsm_row ) {
	$kzsm_out( '| ' . implode( ' | ', array_map( 'strval', $kzsm_row ) ) . ' |' );
}

// ---- Approvals ACF does not know here --------------------------------------------

$kzsm_lost = array();

foreach ( FieldApprovals::all() as $kzsm_approval => $kzsm_entry ) {
	if ( 0 !== strpos( $kzsm_approval, 'acf:' ) || ! $kzsm_entry['enabled'] ) {
		continue;
	}

	$kzsm_key = substr( $kzsm_approval, 4 );

	if ( ! isset( $kzsm_known[ $kzsm_key ] ) && ! acf_get_field( $kzsm_key ) ) {
		$kzsm_lost[] = $kzsm_key;
	}
}

$kzsm_out();
$kzsm_out( '## Approved fields ACF does not load outside wp-admin' );

if ( $kzsm_lost ) {
	$kzsm_out( 'These were approved on the Extra fields page, which runs inside wp-admin, but ACF does not know them here. Either the group that holds them is registered only inside wp-admin (by the theme or a plugin), or the field was deleted or given a new key since it was approved.' );

	foreach ( $kzsm_lost as $kzsm_key ) {
		$kzsm_out( '- ' . $kzsm_key );
	}
} else {
	$kzsm_out( 'None.' );
}

// ---- Variations ---------------------------------------------------------------------

if ( $kzsm_product->is_type( 'variable' ) ) {
	$kzsm_out();
	$kzsm_out( '## Variations (the first five)' );

	foreach ( array_slice( $kzsm_product->get_children(), 0, 5 ) as $kzsm_child ) {
		$kzsm_keys = array();

		try {
			foreach ( ( new FieldValues( $kzsm_registry ) )->payload( (int) $kzsm_child, FieldDefinition::SCOPE_VARIATION )['fields'] as $kzsm_field ) {
				$kzsm_keys[] = (string) ( $kzsm_field['key'] ?? '' );
			}
		} catch ( \Throwable $kzsm_error ) {
			$kzsm_keys = array( 'READING FAILED: ' . get_class( $kzsm_error ) );
		}

		$kzsm_out( '- Variation ' . $kzsm_child . ': ' . ( $kzsm_keys ? implode( ', ', $kzsm_keys ) : 'no fields' ) );
	}

	$kzsm_out( 'Run this again with a variation id for its full table.' );
}
