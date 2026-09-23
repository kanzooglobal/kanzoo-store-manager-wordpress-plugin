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
	 * A gallery built elsewhere is not refused for being larger than thirty.
	 *
	 * The cap used to be thirty whatever the field allowed, so an ACF gallery
	 * of forty photos became unsaveable the first time anybody reordered it
	 * here.
	 */
	public function test_a_large_gallery_can_still_be_saved(): void {
		$field = $this->field( 'gallery' );
		$ids   = range( 1, 40 );

		WC_Test_State::$attachments = array_fill_keys( $ids, 'image/jpeg' );

		$this->assertSame( '', $this->sanitizer->validate( $field, $ids ) );
		$this->assertSame( $ids, $this->sanitizer->sanitize( $field, $ids ) );
	}

	/**
	 * A gallery's own smallest and largest sizes are kept to.
	 *
	 * The smallest applies to an empty gallery too, as ACF applies it:
	 * emptying a gallery is one way to fall below it.
	 */
	public function test_a_gallery_keeps_to_its_own_limits(): void {
		$field = $this->field(
			'gallery',
			array(
				'validation' => array(
					'minItems' => 2,
					'maxItems' => 3,
				),
			)
		);

		WC_Test_State::$attachments = array_fill_keys( range( 1, 5 ), 'image/jpeg' );

		$this->assertSame( 'Please choose at least 2 photos.', $this->sanitizer->validate( $field, array( 1 ) ) );
		$this->assertSame( 'Please choose at least 2 photos.', $this->sanitizer->validate( $field, array() ) );
		$this->assertSame( '', $this->sanitizer->validate( $field, array( 1, 2 ) ) );
		$this->assertSame( 'This field holds at most 3 photos.', $this->sanitizer->validate( $field, array( 1, 2, 3, 4 ) ) );
		$this->assertSame( array( 1, 2, 3 ), $this->sanitizer->sanitize( $field, array( 1, 2, 3, 4 ) ) );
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

	/**
	 * Markup typed into a formatted field is filtered on the server.
	 *
	 * The formatting editor in the portal only produces safe markup, but the
	 * server cannot know a request came from it. Whatever arrives goes through
	 * WordPress's post-content filter, as it would for somebody without
	 * permission to post unfiltered HTML; a plain text area keeps no markup.
	 */
	public function test_markup_is_filtered_on_the_server_whatever_sent_it(): void {
		$typed = '<p>Wash <strong>cold</strong>.</p><script>alert(1)</script>';

		$this->assertSame( '<p>Wash <strong>cold</strong>.</p>', $this->sanitizer->sanitize( $this->field( 'richtext' ), $typed ) );
		$this->assertSame(
			'<p>Wash <strong>cold</strong>.</p>',
			$this->sanitizer->sanitize( $this->field( 'textarea', array( 'validation' => array( 'html' => true ) ) ), $typed )
		);
		$this->assertSame( 'Wash cold.alert(1)', $this->sanitizer->sanitize( $this->field( 'textarea' ), $typed ) );
	}
}
