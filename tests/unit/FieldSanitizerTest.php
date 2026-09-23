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
	 * Start from an empty store with one photograph in the library.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();
		WC_Test_State::$attachments = array( 77 => 'image/jpeg' );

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
	 * Removing the photo from a single-photo field is allowed.
	 *
	 * The editor sends no id for a removed photo. That used to be checked as
	 * an id, refused as "no longer in your library", and the whole save was
	 * refused with it — so an optional photo could never be taken away.
	 */
	public function test_an_image_field_can_be_emptied(): void {
		$field = $this->field( 'image' );

		foreach ( array( 0, '0', '', null ) as $nothing ) {
			$this->assertSame( '', $this->sanitizer->validate( $field, $nothing ), 'Nothing chosen is not an error: ' . wp_json_encode( $nothing ) );
			$this->assertSame( '', $this->sanitizer->sanitize( $field, $nothing ), 'Nothing chosen is stored as nothing: ' . wp_json_encode( $nothing ) );
		}

		$this->assertSame( '', $this->sanitizer->validate( $field, 77 ) );
		$this->assertSame( 77, $this->sanitizer->sanitize( $field, '77' ) );
	}

	/**
	 * A required photo field left empty asks for a photo.
	 */
	public function test_a_required_image_field_left_empty_asks_to_be_filled(): void {
		$field = $this->field( 'image', array( 'required' => true ) );

		$this->assertSame( 'Please fill this in.', $this->sanitizer->validate( $field, 0 ) );
		$this->assertSame( 'Please fill this in.', $this->sanitizer->validate( $field, '' ) );
	}

	/**
	 * An id that is not in the library is still refused.
	 */
	public function test_an_image_that_is_not_in_the_library_is_refused(): void {
		$field = $this->field( 'image' );

		$this->assertNotSame( '', $this->sanitizer->validate( $field, 78 ) );
		$this->assertNotSame( '', $this->sanitizer->validate( $field, 'banana' ) );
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
