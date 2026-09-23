<?php
/**
 * The sign-in screen's stylesheet.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * This is the one stylesheet the plugin puts on a page it does not render.
 *
 * Two things therefore have to hold. It must never reach past the sign-in
 * screen the plugin has marked as its own, because everything else on
 * `wp-login.php` belongs to WordPress and to whatever security plugin has also
 * hooked it. And every value it reads must be a value the portal defines,
 * because a custom property that does not exist is not an error anywhere: the
 * declaration is simply dropped, and the screen quietly loses a colour.
 */
final class LoginStylesheetTest extends TestCase {

	/**
	 * Every rule is confined to the branded sign-in screen.
	 */
	public function test_every_rule_is_scoped_to_the_branded_screen(): void {
		$selectors = $this->selectors( $this->read( 'login.css' ) );

		$this->assertNotEmpty( $selectors, 'No selectors were found; the scan is broken.' );

		$escaped = array_values(
			array_filter(
				$selectors,
				static function ( string $selector ): bool {
					return 0 !== strpos( $selector, 'body.kzsm-login' );
				}
			)
		);

		$this->assertSame(
			array(),
			$escaped,
			'These rules would apply to a sign-in screen this plugin has not branded: ' . implode( ' | ', $escaped )
		);
	}

	/**
	 * Every custom property it reads is one the portal defines.
	 */
	public function test_every_custom_property_is_defined_by_the_portal(): void {
		$used = array();
		preg_match_all( '/var\(\s*(--kzsm-[a-z0-9-]+)/', $this->read( 'login.css' ), $used );

		$defined = array();
		preg_match_all( '/(--kzsm-[a-z0-9-]+)\s*:/', $this->read( 'app.css' ), $defined );

		$this->assertNotEmpty( $used[1], 'No custom properties were found; the scan is broken.' );

		$missing = array_values( array_unique( array_diff( $used[1], $defined[1] ) ) );

		$this->assertSame(
			array(),
			$missing,
			'The sign-in screen reads properties the portal never defines: ' . implode( ', ', $missing )
		);
	}

	/**
	 * A stylesheet's contents.
	 *
	 * @param string $name File name under assets/css.
	 */
	private function read( string $name ): string {
		$path = dirname( __DIR__, 2 ) . '/assets/css/' . $name;

		$this->assertFileExists( $path );

		return (string) file_get_contents( $path );
	}

	/**
	 * Every selector in a stylesheet, one per rule.
	 *
	 * @param string $css Stylesheet source.
	 *
	 * @return array<int, string>
	 */
	private function selectors( string $css ): array {
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', $css );

		$blocks = array();
		preg_match_all( '/([^{}]+)\{/', $css, $blocks );

		$found = array();

		foreach ( $blocks[1] as $block ) {
			$block = trim( $block, " \t\r\n}" );

			// At-rules carry their own condition, not a selector.
			if ( '' === $block || 0 === strpos( $block, '@' ) ) {
				continue;
			}

			foreach ( explode( ',', $block ) as $selector ) {
				$selector = trim( preg_replace( '/\s+/', ' ', $selector ) ?? '' );

				if ( '' !== $selector ) {
					$found[] = $selector;
				}
			}
		}

		return $found;
	}
}
