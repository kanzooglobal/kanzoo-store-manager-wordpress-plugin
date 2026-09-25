<?php
/**
 * Counting and trimming text by character.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Support\Text;
use PHPUnit\Framework\TestCase;

/**
 * Every length limit and trim in the plugin comes through `Text`. These run
 * with mbstring loaded, so they check the answers; `WithoutMbstringTest`
 * checks the same answers come back when it is not.
 */
final class TextTest extends TestCase {

	/**
	 * Characters are counted, not bytes.
	 */
	public function test_length_counts_characters(): void {
		$this->assertSame( 0, Text::length( '' ) );
		$this->assertSame( 5, Text::length( 'hello' ) );
		$this->assertSame( 12, Text::length( 'Crème brûlée' ) );
		$this->assertSame( 3, Text::length( '日本語' ) );
		$this->assertSame( 2, Text::length( '👍👍' ) );
	}

	/**
	 * A trim keeps whole characters, never part of one.
	 */
	public function test_truncate_keeps_whole_characters(): void {
		$this->assertSame( 'Crè', Text::truncate( 'Crème brûlée', 3 ) );
		$this->assertSame( '日本', Text::truncate( '日本語', 2 ) );
		$this->assertSame( '👍', Text::truncate( '👍👍', 1 ) );
		$this->assertSame( 1, preg_match( '//u', Text::truncate( 'éééé', 3 ) ) );
	}

	/**
	 * Text inside the limit comes back exactly as it went in.
	 */
	public function test_text_within_the_limit_is_untouched(): void {
		$this->assertSame( 'Crème', Text::truncate( 'Crème', 5 ) );
		$this->assertSame( 'Crème', Text::truncate( 'Crème', 500 ) );
		$this->assertSame( '', Text::truncate( '', 3 ) );
	}

	/**
	 * A limit of nothing keeps nothing.
	 */
	public function test_a_limit_of_nothing_keeps_nothing(): void {
		$this->assertSame( '', Text::truncate( 'Crème', 0 ) );
		$this->assertSame( '', Text::truncate( 'Crème', -1 ) );
	}

	/**
	 * Capitals follow the letters, not the bytes.
	 */
	public function test_upper_capitalises_letters(): void {
		$this->assertSame( 'SH', Text::upper( 'sh' ) );
		$this->assertSame( 'ÉA', Text::upper( 'éa' ) );
		$this->assertSame( '日本', Text::upper( '日本' ) );
		$this->assertSame( '', Text::upper( '' ) );
	}
}
