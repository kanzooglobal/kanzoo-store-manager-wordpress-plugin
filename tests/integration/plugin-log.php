<?php
/**
 * Print the entries in a WordPress debug.log that are the plugin's own fault.
 *
 * A PHP error counts when the file it names is one of the plugin's. A
 * database error counts when the first caller outside wpdb and the SQLite
 * layer is one of the plugin's files, which is what made the query.
 *
 * Usage: php plugin-log.php wp-content/debug.log
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

$kzsm_log   = (string) @file_get_contents( $argv[1] ?? '' ); // phpcs:ignore
$kzsm_mine  = '/wp-content/plugins/kanzoo-store-manager/';
$kzsm_found = array();

// Every entry starts with a timestamp in brackets at the start of a line.
foreach ( preg_split( '/^(?=\[\d{2}-[A-Za-z]{3}-\d{4} )/m', $kzsm_log ) as $kzsm_entry ) {
	if ( '' === trim( $kzsm_entry ) ) {
		continue;
	}

	$kzsm_first = strtok( $kzsm_entry, "\n" );

	if ( preg_match( '/PHP [A-Za-z ]+:.* in (\S+) on line \d+/', (string) $kzsm_first, $kzsm_match ) ) {
		if ( false !== strpos( $kzsm_match[1], $kzsm_mine ) ) {
			$kzsm_found[] = $kzsm_first;
		}

		continue;
	}

	if ( false !== strpos( (string) $kzsm_first, 'WordPress database error' ) ) {
		preg_match_all( '/^#\d+ (\S+)\(\d+\)/m', $kzsm_entry, $kzsm_frames );

		foreach ( $kzsm_frames[1] as $kzsm_frame ) {
			if ( false !== strpos( $kzsm_frame, 'sqlite-database-integration' ) || false !== strpos( $kzsm_frame, 'class-wpdb.php' ) ) {
				continue;
			}

			if ( false !== strpos( $kzsm_frame, $kzsm_mine ) ) {
				$kzsm_found[] = 'Database error from a query in ' . $kzsm_frame;
			}

			break;
		}
	}
}

echo implode( "\n", array_unique( $kzsm_found ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
