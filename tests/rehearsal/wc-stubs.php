<?php
/**
 * The WooCommerce surface, present only in the "WooCommerce active" rehearsals.
 *
 * These live in their own file because `function_exists( 'WC' )` cannot be
 * un-declared once declared: the only honest way to rehearse both a site with
 * WooCommerce and a site without it is two separate processes.
 */

declare( strict_types = 1 );

define( 'WC_VERSION', '9.3.3' );
define( 'WC_PLUGIN_FILE', '/wp-content/plugins/woocommerce/woocommerce.php' );

class WooCommerce {
	public $version = '9.3.3';
}

class KZSM_Stub_WC {
	public $version = '9.3.3';
	public function __call( $name, $args ) { return null; }
}

function WC() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid
	static $wc = null;
	if ( null === $wc ) { $wc = new KZSM_Stub_WC(); }
	return $wc;
}

function wc_get_low_stock_amount( $product = null ) { return 2; }
function get_woocommerce_currency() { return 'GBP'; }
function get_woocommerce_currency_symbol( $currency = '' ) { return '&pound;'; }
function wc_get_price_decimals() { return 2; }
function wc_get_price_decimal_separator() { return '.'; }
function wc_get_price_thousand_separator() { return ','; }
