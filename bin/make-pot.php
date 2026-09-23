#!/usr/bin/env php
<?php
/**
 * Generate languages/kanzoo-store-manager.pot.
 *
 * WP-CLI's `i18n make-pot` is the usual tool for this, and this script exists
 * so the template can be regenerated on a machine that does not have it. It
 * reads the same call shapes WordPress itself scans for, keeps `translators:`
 * comments, and records every reference for a string.
 *
 * Usage: php bin/make-pot.php
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

const TEXT_DOMAIN = 'kanzoo-store-manager';

/** Translation functions and the argument positions that carry text. */
const FUNCTIONS = array(
	'__'             => array( 'text' => 0, 'domain' => 1 ),
	'esc_html__'     => array( 'text' => 0, 'domain' => 1 ),
	'esc_attr__'     => array( 'text' => 0, 'domain' => 1 ),
	'_e'             => array( 'text' => 0, 'domain' => 1 ),
	'esc_html_e'     => array( 'text' => 0, 'domain' => 1 ),
	'esc_attr_e'     => array( 'text' => 0, 'domain' => 1 ),
	'_x'             => array( 'text' => 0, 'context' => 1, 'domain' => 2 ),
	'esc_html_x'     => array( 'text' => 0, 'context' => 1, 'domain' => 2 ),
	'esc_attr_x'     => array( 'text' => 0, 'context' => 1, 'domain' => 2 ),
	'_n'             => array( 'text' => 0, 'plural' => 1, 'domain' => 3 ),
);

$root  = dirname( __DIR__ );
$files = php_files( $root );
$entries = array();

foreach ( $files as $file ) {
	scan_file( $file, $root, $entries );
}

ksort( $entries );

file_put_contents( $root . '/languages/' . TEXT_DOMAIN . '.pot', render( $entries ) );

printf( "Wrote %d strings to languages/%s.pot%s", count( $entries ), TEXT_DOMAIN, PHP_EOL );

/**
 * Every PHP file that ships with the plugin.
 *
 * @param string $root Plugin root.
 *
 * @return array<int, string>
 */
function php_files( string $root ): array {
	$skip  = array( 'vendor', 'node_modules', 'tests', 'bin', '.git' );
	$found = array();

	$iterator = new RecursiveIteratorIterator(
		new RecursiveCallbackFilterIterator(
			new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ),
			static function ( SplFileInfo $file ) use ( $skip ): bool {
				return ! ( $file->isDir() && in_array( $file->getFilename(), $skip, true ) );
			}
		)
	);

	foreach ( $iterator as $file ) {
		if ( $file instanceof SplFileInfo && 'php' === $file->getExtension() ) {
			$found[] = $file->getPathname();
		}
	}

	sort( $found );

	return $found;
}

/**
 * Extract translatable strings from one file.
 *
 * @param string                     $file    File path.
 * @param string                     $root    Plugin root.
 * @param array<string, array<mixed>> $entries Accumulated entries, by reference.
 */
function scan_file( string $file, string $root, array &$entries ): void {
	$tokens    = token_get_all( (string) file_get_contents( $file ) );
	$reference = ltrim( str_replace( $root, '', $file ), '/' );
	$count     = count( $tokens );

	for ( $i = 0; $i < $count; $i++ ) {
		$token = $tokens[ $i ];

		if ( ! is_array( $token ) || T_STRING !== $token[0] || ! isset( FUNCTIONS[ $token[1] ] ) ) {
			continue;
		}

		$spec      = FUNCTIONS[ $token[1] ];
		$arguments = read_arguments( $tokens, $i, $count );

		if ( array() === $arguments ) {
			continue;
		}

		$domain = $spec['domain'] ?? null;

		if ( null !== $domain && ( ! isset( $arguments[ $domain ] ) || TEXT_DOMAIN !== $arguments[ $domain ] ) ) {
			continue;
		}

		$text = $arguments[ $spec['text'] ] ?? null;

		if ( null === $text || '' === $text ) {
			continue;
		}

		$context = isset( $spec['context'] ) ? ( $arguments[ $spec['context'] ] ?? '' ) : '';
		$plural  = isset( $spec['plural'] ) ? ( $arguments[ $spec['plural'] ] ?? '' ) : '';
		$key     = $context . "\x04" . $text . "\x04" . $plural;

		if ( ! isset( $entries[ $key ] ) ) {
			$entries[ $key ] = array(
				'text'       => $text,
				'context'    => $context,
				'plural'     => $plural,
				'references' => array(),
				'comment'    => translator_comment( $tokens, $i ),
			);
		}

		$entries[ $key ]['references'][] = $reference . ':' . $token[2];
	}
}

/**
 * Read the literal string arguments of a call starting at a token index.
 *
 * Arguments that are not plain string literals are recorded as null, which is
 * enough to reject a call whose text domain is a variable.
 *
 * @param array<int, mixed> $tokens All tokens.
 * @param int               $start  Index of the function name token.
 * @param int               $count  Token count.
 *
 * @return array<int, string|null>
 */
function read_arguments( array $tokens, int $start, int $count ): array {
	$i = $start + 1;

	while ( $i < $count && is_array( $tokens[ $i ] ) && T_WHITESPACE === $tokens[ $i ][0] ) {
		$i++;
	}

	if ( $i >= $count || '(' !== $tokens[ $i ] ) {
		return array();
	}

	$depth     = 0;
	$arguments = array();
	$current   = null;
	$literal   = true;

	for ( ; $i < $count; $i++ ) {
		$token = $tokens[ $i ];

		if ( '(' === $token ) {
			$depth++;

			if ( 1 === $depth ) {
				continue;
			}
		}

		if ( ')' === $token ) {
			$depth--;

			if ( 0 === $depth ) {
				$arguments[] = $literal ? $current : null;

				return $arguments;
			}
		}

		if ( ',' === $token && 1 === $depth ) {
			$arguments[] = $literal ? $current : null;
			$current     = null;
			$literal     = true;

			continue;
		}

		if ( is_array( $token ) && T_WHITESPACE === $token[0] ) {
			continue;
		}

		if ( is_array( $token ) && T_CONSTANT_ENCAPSED_STRING === $token[0] ) {
			$current = ( null === $current ? '' : $current ) . unquote( $token[1] );

			continue;
		}

		if ( '.' === $token ) {
			continue;
		}

		$literal = false;
	}

	return $arguments;
}

/**
 * Turn a quoted PHP string literal into its value.
 *
 * @param string $literal Raw literal including quotes.
 */
function unquote( string $literal ): string {
	$quote = $literal[0];
	$inner = substr( $literal, 1, -1 );

	if ( "'" === $quote ) {
		return str_replace( array( "\\'", '\\\\' ), array( "'", '\\' ), $inner );
	}

	return stripcslashes( $inner );
}

/**
 * Find a `translators:` comment immediately above a call.
 *
 * @param array<int, mixed> $tokens All tokens.
 * @param int               $index  Index of the function name token.
 */
function translator_comment( array $tokens, int $index ): string {
	for ( $i = $index - 1; $i >= 0 && $i > $index - 12; $i-- ) {
		$token = $tokens[ $i ];

		if ( ! is_array( $token ) ) {
			continue;
		}

		if ( T_COMMENT === $token[0] || T_DOC_COMMENT === $token[0] ) {
			if ( false !== stripos( $token[1], 'translators:' ) ) {
				$comment = trim( preg_replace( '#^/\*+|\*+/$|^//#', '', $token[1] ) ?? '' );

				return trim( preg_replace( '/\s+/', ' ', $comment ) ?? '' );
			}
		}
	}

	return '';
}

/**
 * The plugin's version, from its header, so the template names the release
 * it was made from rather than whichever one this script was written for.
 */
function plugin_version(): string {
	$header = (string) file_get_contents( dirname( __DIR__ ) . '/kanzoo-store-manager.php' );

	return 1 === preg_match( '/^\s*\*\s*Version:\s*(\S+)/m', $header, $match ) ? $match[1] : '';
}

/**
 * Render the POT file.
 *
 * @param array<string, array<mixed>> $entries Entries.
 */
function render( array $entries ): string {
	$now = gmdate( 'Y-m-d H:iO' );

	$out  = "# Copyright (C) Kanzoo\n";
	$out .= "# This file is distributed under the GPL-2.0-or-later license.\n";
	$out .= "msgid \"\"\nmsgstr \"\"\n";
	$out .= "\"Project-Id-Version: Kanzoo Store Manager " . plugin_version() . "\\n\"\n";
	$out .= "\"Report-Msgid-Bugs-To: https://github.com/kanzooglobal/kanzoo-store-manager/issues\\n\"\n";
	$out .= "\"MIME-Version: 1.0\\n\"\n";
	$out .= "\"Content-Type: text/plain; charset=UTF-8\\n\"\n";
	$out .= "\"Content-Transfer-Encoding: 8bit\\n\"\n";
	$out .= "\"POT-Creation-Date: {$now}\\n\"\n";
	$out .= "\"X-Generator: bin/make-pot.php\\n\"\n";
	$out .= "\"X-Domain: " . TEXT_DOMAIN . "\\n\"\n";

	foreach ( $entries as $entry ) {
		$out .= "\n";

		if ( '' !== $entry['comment'] ) {
			$out .= '#. ' . $entry['comment'] . "\n";
		}

		foreach ( $entry['references'] as $reference ) {
			$out .= '#: ' . $reference . "\n";
		}

		if ( '' !== $entry['context'] ) {
			$out .= 'msgctxt ' . escape( $entry['context'] ) . "\n";
		}

		$out .= 'msgid ' . escape( $entry['text'] ) . "\n";

		if ( '' !== $entry['plural'] ) {
			$out .= 'msgid_plural ' . escape( $entry['plural'] ) . "\n";
			$out .= "msgstr[0] \"\"\nmsgstr[1] \"\"\n";

			continue;
		}

		$out .= "msgstr \"\"\n";
	}

	return $out;
}

/**
 * Escape a string for the POT format.
 *
 * @param string $value Raw value.
 */
function escape( string $value ): string {
	return '"' . str_replace( array( '\\', '"', "\n", "\t" ), array( '\\\\', '\"', '\\n', '\\t' ), $value ) . '"';
}
