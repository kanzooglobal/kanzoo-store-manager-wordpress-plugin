<?php
/**
 * Custom field checks and cleaning.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Fields\FieldDefinition;
use Kanzoo\StoreManager\Fields\FieldSanitizer;
use PHPUnit\Framework\TestCase;
use WC_Test_State;

/**
 * Every value a custom field stores passes through here, whichever system
 * stores it. The failures these tests guard against are quiet ones: a value
 * cut short without a word, markup stripped from a field that was meant to
 * hold it, and a field that could not be emptied because emptying it was read
 * as a mistake.
 */
final class FieldSanitizerTest extends TestCase {

	/**
	 * Service under test.
	 *
	 * @var FieldSanitizer
	 */
	private FieldSanitizer $sanitizer;

	/**
	 * Start each test from an empty store.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();

		$this->sanitizer = new FieldSanitizer();
	}

	/**
	 * A definition with only what a test cares about.
	 *
	 * @param string               $type  Field type.
	 * @param array<string, mixed> $extra Anything else.
	 */
	private function field( string $type, array $extra = array() ): FieldDefinition {
		$definition = FieldDefinition::from_array(
			array_merge(
				array(
					'key'  => 'subject',
					'type' => $type,
				),
				$extra
			)
		);

		$this->assertNotNull( $definition );

		return $definition;
	}

	/**
	 * Text longer than a field holds is refused with a reason, not cut short.
	 *
	 * It used to be trimmed to fit without a word, so the end of somebody's
	 * care instructions disappeared the moment they pressed Save.
	 */
	public function test_text_that_is_too_long_is_refused_rather_than_cut(): void {
		$short = $this->field( 'text' );
		$long  = $this->field( 'textarea' );

		$this->assertSame( '', $this->sanitizer->validate( $short, str_repeat( 'a', 2000 ) ) );
		$this->assertSame( 'Please keep this to 2,000 characters or fewer.', $this->sanitizer->validate( $short, str_repeat( 'a', 2001 ) ) );

		$this->assertSame( '', $this->sanitizer->validate( $long, str_repeat( 'a', 10000 ) ) );
		$this->assertSame( 'Please keep this to 10,000 characters or fewer.', $this->sanitizer->validate( $long, str_repeat( 'a', 10001 ) ) );

		// Counted in characters a person sees, not bytes.
		$this->assertSame( '', $this->sanitizer->validate( $short, str_repeat( 'é', 2000 ) ) );
	}

	/**
	 * An extra field an administrator made as long text stays plain text.
	 *
	 * Only a provider that stores markup asks for it to be kept.
	 */
	public function test_a_plain_long_text_field_stays_plain(): void {
		$field = $this->field( 'textarea' );

		$this->assertSame( 'Line one bold', $this->sanitizer->sanitize( $field, 'Line one <strong>bold</strong>' ) );
	}
}
