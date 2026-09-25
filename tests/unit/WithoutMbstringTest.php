<?php
/**
 * The plugin on a PHP without mbstring or ctype.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The mbstring and ctype extensions are both optional in PHP. A host can be
 * built without either, and on such a host a single direct call to
 * `mb_strlen()` is a fatal error in the middle of saving a product, a custom
 * field, the branding settings or an order note.
 *
 * Two checks keep that from coming back. One reads the shipped code and fails
 * on any direct call to either extension outside `Support\Text`, which is the
 * one place allowed to use mbstring and only when it is there. The other runs
 * the real code in a separate PHP process with both extensions disabled and
 * compares its answers with the ones mbstring gives here.
 */
final class WithoutMbstringTest extends TestCase {

	/**
	 * What the build ships, relative to the plugin directory.
	 */
	private const SHIPPED = array( 'kanzoo-store-manager.php', 'uninstall.php', 'includes', 'integrations', 'modules', 'templates' );

	/**
	 * The one file allowed to call mbstring, behind a check that it exists.
	 */
	private const TEXT = 'includes/Support/Text.php';

	/**
	 * Text chosen to disagree when bytes are counted as characters.
	 */
	private const SAMPLES = array(
		'',
		'plain ascii',
		'Crème brûlée',
		'日本語のテキスト',
		'👍 thumbs 👍👍',
		"e\u{301}clair",
		'Ørsted — Łódź — Straße',
	);

	/**
	 * Limits to cut every sample at.
	 */
	private const CUTS = array( 0, 1, 2, 3, 5, 10, 100 );

	/**
	 * Nothing shipped calls mbstring or ctype except through `Text`.
	 */
	public function test_no_shipped_file_calls_mbstring_or_ctype_directly(): void {
		$root    = dirname( __DIR__, 2 ) . '/';
		$calls   = array();
		$guarded = array();
		$in_text = array();

		foreach ( $this->shipped_files( $root ) as $file ) {
			$relative = substr( $file, strlen( $root ) );
			$source   = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

			foreach ( $this->function_calls( $source ) as $name ) {
				if ( 0 !== strpos( $name, 'mb_' ) && 0 !== strpos( $name, 'ctype_' ) ) {
					continue;
				}

				if ( self::TEXT === $relative ) {
					$in_text[] = $name;
					continue;
				}

				$calls[] = $relative . ': ' . $name . '()';
			}

			if ( self::TEXT === $relative && preg_match_all( "/function_exists\(\s*'(mb_[a-z_]+)'\s*\)/", $source, $found ) ) {
				$guarded = $found[1];
			}
		}

		$this->assertSame( array(), $calls, 'Call these through Support\Text so a PHP without the extension still works.' );
		$this->assertNotSame( array(), $in_text, 'The scan found nothing in Text, so it is not reading the files it should.' );
		$this->assertSame( array(), array_values( array_diff( $in_text, $guarded ) ), 'Text calls an mbstring function without first checking that it exists.' );
	}

	/**
	 * The plugin's text handling gives mbstring's answers without it.
	 */
	public function test_text_is_handled_the_same_without_mbstring_or_ctype(): void {
		$result = $this->run_without_extensions(
			array_merge( self::SAMPLES, array( "broken \xC3 byte", "\x80\x80 stray", "cut \xE6\x97", str_repeat( "\x80", 50 ) ) )
		);

		$this->assertSame(
			array( 'mb_strlen', 'mb_substr', 'ctype_digit', 'ctype_xdigit' ),
			$result['absent'],
			'The child process still had the extensions, so it proved nothing.'
		);

		foreach ( self::SAMPLES as $index => $sample ) {
			$this->assertSame( mb_strlen( $sample, 'UTF-8' ), $result['text'][ $index ]['length'], "Length of \"{$sample}\"." );

			// Without mbstring only a to z are capitalised, and the rest of the
			// text comes back byte for byte, still text.
			$upper = base64_decode( $result['text'][ $index ]['upper'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			$this->assertSame( strtr( $sample, 'abcdefghijklmnopqrstuvwxyz', 'ABCDEFGHIJKLMNOPQRSTUVWXYZ' ), $upper, "Capitals of \"{$sample}\"." );
			$this->assertSame( 1, preg_match( '//u', $upper ), "Capitals of \"{$sample}\" are no longer text." );

			foreach ( self::CUTS as $position => $cut ) {
				$this->assertSame(
					mb_substr( $sample, 0, $cut, 'UTF-8' ),
					base64_decode( $result['text'][ $index ]['cuts'][ $position ] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
					"First {$cut} characters of \"{$sample}\"."
				);
			}
		}

		// Bytes that are not text are never counted as fewer than mbstring
		// counts them, so a limit holds, and a cut keeps the start of them.
		foreach ( array( "broken \xC3 byte", "\x80\x80 stray", "cut \xE6\x97", str_repeat( "\x80", 50 ) ) as $offset => $broken ) {
			$this->assertGreaterThanOrEqual( mb_strlen( $broken, 'UTF-8' ), $result['text'][ count( self::SAMPLES ) + $offset ]['length'], 'Broken text was counted as shorter than it is.' );

			foreach ( $result['text'][ count( self::SAMPLES ) + $offset ]['cuts'] as $encoded ) {
				$kept = base64_decode( $encoded ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode

				$this->assertSame( $kept, substr( $broken, 0, strlen( $kept ) ), 'A cut of broken text is not the start of it.' );
			}
		}

		$this->assertSame(
			array(
				'text_at_limit'   => '',
				'text_over_limit' => 'Please keep this to 2,000 characters or fewer.',
				'area_at_limit'   => '',
				'area_over_limit' => 'Please keep this to 10,000 characters or fewer.',
				'rule_at_limit'   => '',
				'rule_over_limit' => 'Please keep this to 5 characters or fewer.',
			),
			$result['validate'],
			'A custom field limit counted bytes, or the check failed.'
		);

		$this->assertTrimmedTo( 10000, '😀', $result['sanitized'], 'A long text area' );
		$this->assertTrimmedTo( 120, 'ü', $result['label'], 'A field label' );
		$this->assertTrimmedTo( 2000, 'ß', $result['note'], 'An order note' );

		$this->assertSame(
			array( 'ØR', 'CB', 'ŁM' ),
			array_map( 'base64_decode', $result['monograms'] ),
			'The monogram cut a letter in half.'
		);

		$this->assertSame( array( array( 255, 136, 0 ), array( 255, 255, 255 ), array( 67, 56, 202 ) ), $result['colours'] );
	}

	/**
	 * A value trimmed to a number of whole characters, and still text.
	 *
	 * @param int    $length    Characters expected.
	 * @param string $character The character repeated.
	 * @param string $encoded   The value, base64.
	 * @param string $what      What the value is, for the message.
	 */
	private function assertTrimmedTo( int $length, string $character, string $encoded, string $what ): void { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		$value = base64_decode( $encoded ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode

		$this->assertSame( str_repeat( $character, $length ), $value, "{$what} was not trimmed to {$length} whole characters." );
	}

	/**
	 * Run the isolation script with mbstring and ctype disabled.
	 *
	 * @param array<int, string> $strings Text to count and cut.
	 *
	 * @return array<string, mixed>
	 */
	private function run_without_extensions( array $strings ): array {
		$disabled = array_filter( array_merge( (array) get_extension_funcs( 'mbstring' ), (array) get_extension_funcs( 'ctype' ) ) );
		$samples  = (string) tempnam( sys_get_temp_dir(), 'kzsm' );

		file_put_contents( // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$samples,
			(string) wp_json_encode(
				array(
					'strings' => array_map( 'base64_encode', $strings ),
					'cuts'    => self::CUTS,
				)
			)
		);

		$command = implode(
			' ',
			array(
				escapeshellarg( PHP_BINARY ),
				'-d',
				escapeshellarg( 'disable_functions=' . implode( ',', $disabled ) ),
				'-d',
				'display_errors=stderr',
				escapeshellarg( dirname( __DIR__ ) . '/isolation/without-mbstring.php' ),
				escapeshellarg( $samples ),
				'2>&1',
			)
		);

		exec( $command, $output, $status ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec
		unlink( $samples ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink

		$printed = implode( "\n", $output );
		$result  = json_decode( $printed, true );

		$this->assertSame( 0, $status, "Without mbstring the plugin failed:\n" . substr( $printed, 0, 2000 ) );
		$this->assertIsArray( $result, "Without mbstring the plugin printed something other than its answers:\n" . substr( $printed, 0, 2000 ) );

		return $result;
	}

	/**
	 * Every PHP file the build ships.
	 *
	 * @param string $root Plugin directory, with a trailing slash.
	 *
	 * @return array<int, string>
	 */
	private function shipped_files( string $root ): array {
		$files = array();

		foreach ( self::SHIPPED as $item ) {
			if ( is_file( $root . $item ) ) {
				$files[] = $root . $item;
				continue;
			}

			$walk = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . $item, \FilesystemIterator::SKIP_DOTS ) );

			foreach ( $walk as $file ) {
				if ( 'php' === $file->getExtension() ) {
					$files[] = $file->getPathname();
				}
			}
		}

		sort( $files );

		return $files;
	}

	/**
	 * Names of plain functions called in some PHP source.
	 *
	 * Read from tokens, so a function named in a comment or a string is not
	 * a call, and a method that happens to share a name is not one either.
	 *
	 * @param string $source PHP source.
	 *
	 * @return array<int, string>
	 */
	private function function_calls( string $source ): array {
		$tokens = array_values(
			array_filter(
				token_get_all( $source ),
				static function ( $token ): bool {
					return ! is_array( $token ) || ! in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true );
				}
			)
		);
		$calls  = array();

		foreach ( $tokens as $index => $token ) {
			if ( ! is_array( $token ) || '(' !== ( $tokens[ $index + 1 ] ?? null ) ) {
				continue;
			}

			$name = ltrim( $token[1], '\\' );

			if ( ! in_array( $token[0], array( T_STRING, defined( 'T_NAME_FULLY_QUALIFIED' ) ? T_NAME_FULLY_QUALIFIED : T_STRING ), true ) ) {
				continue;
			}

			$before = $tokens[ $index - 1 ] ?? null;

			if ( is_array( $before ) && in_array( $before[0], array( T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW ), true ) ) {
				continue;
			}

			$calls[] = strtolower( $name );
		}

		return $calls;
	}
}
