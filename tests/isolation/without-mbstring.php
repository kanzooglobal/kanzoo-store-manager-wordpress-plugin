<?php
/**
 * The plugin's text handling, run on a PHP with no mbstring and no ctype.
 *
 * PHP cannot unload an extension from a running process, so this is not a
 * PHPUnit test: `WithoutMbstringTest` starts it as its own PHP process with
 * every function of both extensions disabled, and checks what it prints.
 *
 * It runs the code a store manager's work actually passes through — a custom
 * field's length limit and trim, a field label an administrator typed, an
 * order note, the portal's monogram and accent colour — with text that is not
 * plain ASCII, because that is the only text where counting bytes and counting
 * characters give different answers.
 *
 * Usage: php -d disable_functions=... without-mbstring.php <samples.json>
 * Prints one JSON object. Every string in it is base64, since a failure being
 * looked for is bytes that are not valid UTF-8, which JSON cannot carry.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

use Kanzoo\StoreManager\Branding;
use Kanzoo\StoreManager\Fields\FieldApprovals;
use Kanzoo\StoreManager\Fields\FieldDefinition;
use Kanzoo\StoreManager\Fields\FieldSanitizer;
use Kanzoo\StoreManager\Modules\Orders\OrderWriter;
use Kanzoo\StoreManager\Settings;
use Kanzoo\StoreManager\Support\Text;

require dirname( __DIR__ ) . '/bootstrap.php';

$kzsm_absent = array();

foreach ( array( 'mb_strlen', 'mb_substr', 'ctype_digit', 'ctype_xdigit' ) as $kzsm_function ) {
	if ( ! function_exists( $kzsm_function ) ) {
		$kzsm_absent[] = $kzsm_function;
	}
}

$kzsm_samples = json_decode( (string) file_get_contents( $argv[1] ?? '' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
$kzsm_samples = is_array( $kzsm_samples ) ? $kzsm_samples : array();

$kzsm_text = array();

foreach ( $kzsm_samples['strings'] ?? array() as $kzsm_encoded ) {
	$kzsm_string = (string) base64_decode( (string) $kzsm_encoded, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
	$kzsm_cuts   = array();

	foreach ( $kzsm_samples['cuts'] ?? array() as $kzsm_cut ) {
		$kzsm_cuts[] = base64_encode( Text::truncate( $kzsm_string, (int) $kzsm_cut ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	$kzsm_text[] = array(
		'length' => Text::length( $kzsm_string ),
		'cuts'   => $kzsm_cuts,
		'upper'  => base64_encode( Text::upper( $kzsm_string ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	);
}

WC_Test_State::reset();

$kzsm_sanitizer = new FieldSanitizer();
$kzsm_short     = FieldDefinition::from_array(
	array(
		'key'  => 'subtitle',
		'type' => 'text',
	)
);
$kzsm_long      = FieldDefinition::from_array(
	array(
		'key'  => 'care',
		'type' => 'textarea',
	)
);
$kzsm_limited   = FieldDefinition::from_array(
	array(
		'key'        => 'code',
		'type'       => 'text',
		'validation' => array( 'maxLength' => 5 ),
	)
);

$kzsm_approvals = FieldApprovals::sanitize(
	array(
		'acf:field_sub_title' => array(
			'label'   => str_repeat( 'ü', 130 ),
			'section' => '',
		),
	)
);

$kzsm_order = new WC_Order( 5000 );
( new OrderWriter() )->add_note( $kzsm_order, str_repeat( 'ß', 2100 ), false );

$kzsm_monograms = array();

foreach ( array( 'Ørsted', 'Crème Brûlée', 'Łódź Market' ) as $kzsm_name ) {
	WC_Test_State::$options['kzsm_settings'] = array( 'store_name' => $kzsm_name );
	Settings::flush();

	$kzsm_monograms[] = base64_encode( ( new Branding() )->monogram() ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
}

echo wp_json_encode( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	array(
		'absent'    => $kzsm_absent,
		'text'      => $kzsm_text,
		'validate'  => array(
			'text_at_limit'   => $kzsm_sanitizer->validate( $kzsm_short, str_repeat( 'é', 2000 ) ),
			'text_over_limit' => $kzsm_sanitizer->validate( $kzsm_short, str_repeat( 'é', 2001 ) ),
			'area_at_limit'   => $kzsm_sanitizer->validate( $kzsm_long, str_repeat( '日', 10000 ) ),
			'area_over_limit' => $kzsm_sanitizer->validate( $kzsm_long, str_repeat( '日', 10001 ) ),
			'rule_at_limit'   => $kzsm_sanitizer->validate( $kzsm_limited, 'ÅÄÖåä' ),
			'rule_over_limit' => $kzsm_sanitizer->validate( $kzsm_limited, 'ÅÄÖåäö' ),
		),
		'sanitized' => base64_encode( (string) $kzsm_sanitizer->sanitize( $kzsm_long, str_repeat( '😀', 10005 ) ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		'label'     => base64_encode( (string) ( $kzsm_approvals['acf:field_sub_title']['label'] ?? '' ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		'note'      => base64_encode( (string) ( $kzsm_order->added_notes[0]['note'] ?? '' ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		'monograms' => $kzsm_monograms,
		'colours'   => array(
			Branding::hex_to_rgb( '#ff8800' ),
			Branding::hex_to_rgb( '#FFF' ),
			Branding::hex_to_rgb( '#12345z' ),
		),
	)
);
