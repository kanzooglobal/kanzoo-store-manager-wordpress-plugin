<?php
/**
 * Router for PHP's built-in web server, so WordPress's pretty permalinks work
 * without Apache or nginx. Files that exist are served as they are, PHP files
 * included; everything else goes to WordPress's front controller.
 *
 * @package Kanzoo\StoreManager
 */

$kzsm_path = (string) parse_url( (string) $_SERVER['REQUEST_URI'], PHP_URL_PATH ); // phpcs:ignore

// Into the server's log before the request is handled, so that if PHP itself
// crashes the last line names the request it was serving.
file_put_contents( 'php://stderr', 'request: ' . $_SERVER['REQUEST_METHOD'] . ' ' . $_SERVER['REQUEST_URI'] . "\n" ); // phpcs:ignore

if ( '/' !== $kzsm_path && file_exists( $_SERVER['DOCUMENT_ROOT'] . $kzsm_path ) ) { // phpcs:ignore
	return false;
}

$_SERVER['SCRIPT_NAME']     = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $_SERVER['DOCUMENT_ROOT'] . '/index.php'; // phpcs:ignore

require $_SERVER['DOCUMENT_ROOT'] . '/index.php'; // phpcs:ignore
