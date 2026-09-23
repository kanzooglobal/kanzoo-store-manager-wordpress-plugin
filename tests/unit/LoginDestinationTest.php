<?php
/**
 * Which sign-ins are for the portal.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\LoginScreen;
use PHPUnit\Framework\TestCase;

/**
 * The sign-in screen says "Sign in to Store Manager" only when the visitor was
 * actually heading for the portal. Getting that wrong in one direction tells an
 * administrator signing in to WordPress that they are signing in to manage a
 * store; getting it wrong in the other drops the one line on the screen that
 * says where the person is going.
 *
 * The comparison is against an address the visitor supplied, so it is also the
 * kind of prefix test that is easy to write wrongly.
 */
final class LoginDestinationTest extends TestCase {

	/**
	 * Addresses are matched a whole segment at a time.
	 *
	 * @dataProvider provide_addresses
	 *
	 * @param string $target   Where the visitor was heading.
	 * @param string $portal   The portal's address.
	 * @param bool   $expected Whether that is the portal.
	 */
	public function test_targets_portal( string $target, string $portal, bool $expected ): void {
		$this->assertSame( $expected, LoginScreen::targets_portal( $target, $portal ) );
	}

	/**
	 * Destination cases.
	 *
	 * @return array<string, array{0: string, 1: string, 2: bool}>
	 */
	public function provide_addresses(): array {
		$portal = 'https://shop.test/manage/';

		return array(
			'the portal itself'         => array( 'https://shop.test/manage/', $portal, true ),
			'a screen inside it'        => array( 'https://shop.test/manage/orders/3116/', $portal, true ),
			'without a trailing slash'  => array( 'https://shop.test/manage', $portal, true ),
			'as a bare path'            => array( '/manage/orders/', $portal, true ),

			/*
			 * The one that a raw prefix test gets wrong: a different page whose
			 * address happens to start with the same letters.
			 */
			'a page named like it'      => array( 'https://shop.test/managed-services/', $portal, false ),
			'the shop front'            => array( 'https://shop.test/', $portal, false ),
			'the admin'                 => array( 'https://shop.test/wp-admin/', $portal, false ),
			'nothing at all'            => array( '', $portal, false ),
			'no portal address'         => array( 'https://shop.test/manage/', '', false ),

			// A site in a subdirectory carries that directory in both.
			'subdirectory install'      => array(
				'https://shop.test/staging3/manage/orders/',
				'https://shop.test/staging3/manage/',
				true,
			),
			'subdirectory, outside'     => array(
				'https://shop.test/staging3/shop/',
				'https://shop.test/staging3/manage/',
				false,
			),

			/*
			 * Without pretty permalinks the portal is the site root plus a
			 * route variable. Every page shares that path, so the path cannot
			 * be the answer and the variable is.
			 */
			'query routing, the portal' => array(
				'https://shop.test/?kzsm_route=/orders',
				'https://shop.test/?kzsm_route=/',
				true,
			),
			'query routing, a page'     => array(
				'https://shop.test/?page_id=4',
				'https://shop.test/?kzsm_route=/',
				false,
			),
			'query routing, bare root'  => array(
				'https://shop.test/',
				'https://shop.test/?kzsm_route=/',
				false,
			),
		);
	}
}
