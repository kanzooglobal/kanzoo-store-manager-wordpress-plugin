<?php
/**
 * Does the plugin ask for a translation before WordPress is ready to give one?
 *
 * WordPress 6.7 began reporting a text domain loaded before `init` as a
 * developer mistake, in a notice the site owner sees with debugging on. The
 * plugin loads its own text domain on `init` priority 0, which is right, but
 * anything that translates before that point still triggers it.
 */

declare( strict_types = 1 );

$GLOBALS['early_translations'] = array();
$GLOBALS['skip_wc']            = 'without-wc' === ( $argv[1] ?? '' );

printf( "Scenario: %s\n", $GLOBALS['skip_wc'] ? 'without-wc' : 'with-wc' );

require __DIR__ . '/boot.php';

printf( "Translation calls made before init: %d\n", count( $GLOBALS['early_translations'] ) );

if ( array() === $GLOBALS['early_translations'] ) {
	echo "Nothing asks for a translation before WordPress can supply one.\n";
	exit( 0 );
}

echo "\nWordPress 6.7 and newer report each of these as a mistake:\n";

foreach ( array_count_values( $GLOBALS['early_translations'] ) as $where => $times ) {
	printf( "  %-70s x%d\n", $where, $times );
}

exit( 1 );
