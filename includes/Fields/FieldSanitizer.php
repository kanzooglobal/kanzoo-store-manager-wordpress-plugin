<?php
/**
 * Custom field sanitisation and validation.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Fields;

use Kanzoo\StoreManager\Media\MediaLibrary;
use Kanzoo\StoreManager\Media\MediaPresenter;
use Kanzoo\StoreManager\Support\Text;
use Kanzoo\StoreManager\Support\Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a submitted custom field value into something safe to store.
 *
 * Sanitising by the field's declared type rather than by inspecting the value
 * is what makes this predictable: a field declared as a number stores a number
 * however the request described it, and a field declared as a choice stores one
 * of its own options or nothing. A provider receives an already-clean value and
 * never has to guess.
 *
 * Validation and sanitisation are separate passes on purpose. Sanitising first
 * and then validating what came out would report errors against a value the
 * person never typed.
 */
final class FieldSanitizer {

	/**
	 * Longest text a single-line field will store.
	 */
	private const MAX_TEXT = 2000;

	/**
	 * Longest text a multi-line field will store.
	 */
	private const MAX_LONG_TEXT = 10000;

	/**
	 * Most choices a multiple-choice field will store.
	 */
	private const MAX_CHOICES = 100;

	/**
	 * Most images a gallery field will store, when its owner sets no limit.
	 *
	 * High enough that a gallery built in the WordPress admin is not made
	 * unsaveable the first time somebody reorders it here, and the most any
	 * list of ids from a request is read to.
	 */
	private const MAX_GALLERY = 100;

	/**
	 * Image library, for checking attachment ids.
	 *
	 * @var MediaLibrary
	 */
	private MediaLibrary $media;

	/**
	 * Constructor.
	 *
	 * @param MediaLibrary|null $media Image library.
	 */
	public function __construct( ?MediaLibrary $media = null ) {
		$this->media = $media ?? new MediaLibrary( new MediaPresenter() );
	}

	/**
	 * Clean a submitted value for storage.
	 *
	 * @param FieldDefinition $field Field definition.
	 * @param mixed           $value Submitted value.
	 *
	 * @return mixed Cleaned value.
	 */
	public function sanitize( FieldDefinition $field, $value ) {
		$rules = (array) $field->get( 'validation', array() );

		/*
		 * validate() refuses text longer than these limits with a message, so
		 * the trims below only guard a caller that skipped it. Cutting a
		 * value short without saying so is how the end of somebody's care
		 * instructions quietly disappears.
		 */
		switch ( $field->type() ) {
			case 'textarea':
				$text = (string) $this->scalar( $value );

				/*
				 * A provider whose text areas hold markup says so, and gets
				 * the filter WordPress applies to post content rather than
				 * having every tag stripped. The plain kind stays plain.
				 */
				return $this->trim_to( ! empty( $rules['html'] ) ? wp_kses_post( $text ) : sanitize_textarea_field( $text ), self::MAX_LONG_TEXT );

			case 'richtext':
				/*
				 * The portal's role deliberately lacks unfiltered_html, so
				 * markup goes through the same filter WordPress applies to
				 * post content rather than being stored as typed.
				 */
				return wp_kses_post( (string) $this->scalar( $value ) );

			case 'number':
				$raw = trim( (string) $this->scalar( $value ) );

				return '' === $raw ? '' : (string) ( 0 + $raw );

			case 'email':
				return sanitize_email( (string) $this->scalar( $value ) );

			case 'url':
				return esc_url_raw( trim( (string) $this->scalar( $value ) ) );

			case 'checkbox':
			case 'toggle':
				return Validator::to_bool( $value ) ? 1 : 0;

			case 'date':
				$raw = trim( (string) $this->scalar( $value ) );

				return Validator::is_date( $raw ) ? $raw : '';

			case 'datetime':
				return $this->datetime( (string) $this->scalar( $value ) );

			case 'select':
			case 'radio':
				return $this->one_choice( $field, $this->scalar( $value ) );

			case 'multiselect':
			case 'checkbox_group':
				return $this->many_choices( $field, $value );

			case 'image':
			case 'file':
				$id = (int) $this->scalar( $value );

				/*
				 * No file is stored as nothing at all, never as 0: the meta
				 * provider deletes the row for an empty value and ACF clears
				 * the field, where a 0 would sit there as a file that is not.
				 */
				return $id > 0 ? $id : '';

			case 'gallery':
				return array_slice( Validator::to_ids( is_array( $value ) ? $value : array() ), 0, $this->gallery_limit( $rules ) );

			default:
				$text = $this->trim_to( sanitize_text_field( (string) $this->scalar( $value ) ), self::MAX_TEXT );

				// A time is stored with its seconds, the one form a time picker writes.
				if ( 'time' === ( $rules['format'] ?? '' ) && 1 === preg_match( '/^\d{2}:\d{2}$/', $text ) ) {
					$text .= ':00';
				}

				return $text;
		}
	}

	/**
	 * Check a submitted value, returning a message when it cannot be stored.
	 *
	 * Runs against the value as submitted, not the sanitised one, so the person
	 * is told about what they actually entered.
	 *
	 * @param FieldDefinition $field Field definition.
	 * @param mixed           $value Submitted value.
	 *
	 * @return string Empty string when the value is acceptable.
	 */
	public function validate( FieldDefinition $field, $value ): string {
		$type  = $field->type();
		$rules = (array) $field->get( 'validation', array() );
		$empty = $this->is_empty( $value ) || $this->is_no_file( $type, $value );

		/*
		 * A gallery with a smallest size is checked even when empty, as ACF
		 * checks it: emptying it is one of the ways to fall below it.
		 */
		if ( 'gallery' === $type && isset( $rules['minItems'] ) && is_array( $value ) && count( $value ) < (int) $rules['minItems'] ) {
			return sprintf(
				/* translators: %s: the smallest number of photos allowed. */
				_n( 'Please choose at least %s photo.', 'Please choose at least %s photos.', (int) $rules['minItems'], 'kanzoo-store-manager' ),
				number_format_i18n( (int) $rules['minItems'] )
			);
		}

		if ( $field->is_required() && $empty ) {
			return __( 'Please fill this in.', 'kanzoo-store-manager' );
		}

		// A switch that has to be on, as a required ACF true/false does.
		if ( 'toggle' === $type && ! empty( $rules['mustBeOn'] ) && ! Validator::to_bool( $value ) ) {
			return __( 'Please switch this on.', 'kanzoo-store-manager' );
		}

		if ( $empty ) {
			return '';
		}

		switch ( $type ) {
			case 'text':
				if ( Text::length( (string) $this->scalar( $value ) ) > self::MAX_TEXT ) {
					return $this->too_long( self::MAX_TEXT );
				}

				break;

			case 'textarea':
				if ( Text::length( (string) $this->scalar( $value ) ) > self::MAX_LONG_TEXT ) {
					return $this->too_long( self::MAX_LONG_TEXT );
				}

				break;

			case 'number':
				if ( ! is_numeric( trim( (string) $this->scalar( $value ) ) ) ) {
					return __( 'Please enter a number.', 'kanzoo-store-manager' );
				}

				$number = (float) $this->scalar( $value );

				if ( isset( $rules['min'] ) && $number < (float) $rules['min'] ) {
					return sprintf(
						/* translators: %s: the smallest value allowed. */
						__( 'Please enter %s or more.', 'kanzoo-store-manager' ),
						number_format_i18n( (float) $rules['min'] )
					);
				}

				if ( isset( $rules['max'] ) && $number > (float) $rules['max'] ) {
					return sprintf(
						/* translators: %s: the largest value allowed. */
						__( 'Please enter %s or less.', 'kanzoo-store-manager' ),
						number_format_i18n( (float) $rules['max'] )
					);
				}

				break;

			case 'email':
				if ( ! is_email( trim( (string) $this->scalar( $value ) ) ) ) {
					return __( 'Please enter a valid email address.', 'kanzoo-store-manager' );
				}

				break;

			case 'url':
				if ( '' === esc_url_raw( trim( (string) $this->scalar( $value ) ) ) ) {
					return __( 'Please enter a valid web address.', 'kanzoo-store-manager' );
				}

				break;

			case 'date':
				if ( ! Validator::is_date( trim( (string) $this->scalar( $value ) ) ) ) {
					return __( 'Please choose a date.', 'kanzoo-store-manager' );
				}

				break;

			case 'select':
			case 'radio':
				if ( '' === $this->one_choice( $field, $this->scalar( $value ) ) ) {
					return __( 'Please choose one of the listed options.', 'kanzoo-store-manager' );
				}

				break;

			case 'multiselect':
			case 'checkbox_group':
				if ( ! is_array( $value ) ) {
					return __( 'Please choose from the listed options.', 'kanzoo-store-manager' );
				}

				if ( count( $value ) > self::MAX_CHOICES ) {
					return __( 'That is more options than this field can hold.', 'kanzoo-store-manager' );
				}

				if ( count( $this->many_choices( $field, $value ) ) !== count( array_unique( array_map( 'strval', $value ) ) ) ) {
					return __( 'Please choose from the listed options.', 'kanzoo-store-manager' );
				}

				break;

			case 'image':
				$error = $this->media->validate_ids( array( (int) $this->scalar( $value ) ) );

				if ( is_wp_error( $error ) ) {
					return (string) $error->get_error_message();
				}

				break;

			case 'file':
				/*
				 * Any file the site accepts and the library considers safe,
				 * narrowed to the types and size the field's owner set.
				 */
				$error = $this->media->validate_file_ids(
					array( (int) $this->scalar( $value ) ),
					MediaLibrary::allowed_types( MediaLibrary::KIND_FILE, (array) ( $rules['mimeTypes'] ?? array() ) ),
					(int) ( $rules['maxSize'] ?? 0 )
				);

				if ( is_wp_error( $error ) ) {
					return (string) $error->get_error_message();
				}

				break;

			case 'gallery':
				if ( ! is_array( $value ) ) {
					return __( 'Please choose photos from your library.', 'kanzoo-store-manager' );
				}

				if ( count( $value ) > $this->gallery_limit( $rules ) ) {
					return sprintf(
						/* translators: %s: the largest number of photos allowed. */
						__( 'This field holds at most %s photos.', 'kanzoo-store-manager' ),
						number_format_i18n( $this->gallery_limit( $rules ) )
					);
				}

				$error = $this->media->validate_ids( Validator::to_ids( $value ) );

				if ( is_wp_error( $error ) ) {
					return (string) $error->get_error_message();
				}

				break;
		}

		$text = (string) $this->scalar( $value );

		if ( isset( $rules['maxLength'] ) && Text::length( $text ) > (int) $rules['maxLength'] ) {
			return $this->too_long( (int) $rules['maxLength'] );
		}

		if ( isset( $rules['pattern'] ) && ! $this->matches_pattern( (string) $rules['pattern'], $text ) ) {
			return ! empty( $rules['message'] )
				? sanitize_text_field( (string) $rules['message'] )
				: __( 'That is not in the format this field expects.', 'kanzoo-store-manager' );
		}

		return '';
	}

	/**
	 * The most photos a gallery may hold: its owner's limit, within ours.
	 *
	 * @param array<string, mixed> $rules Validation rules.
	 */
	private function gallery_limit( array $rules ): int {
		$limit = isset( $rules['maxItems'] ) ? (int) $rules['maxItems'] : 0;

		return $limit > 0 ? min( $limit, self::MAX_GALLERY ) : self::MAX_GALLERY;
	}

	/**
	 * The message for text longer than a field holds.
	 *
	 * @param int $limit The most characters allowed.
	 */
	private function too_long( int $limit ): string {
		return sprintf(
			/* translators: %s: the largest number of characters allowed. */
			__( 'Please keep this to %s characters or fewer.', 'kanzoo-store-manager' ),
			number_format_i18n( $limit )
		);
	}

	/**
	 * Whether a submitted value counts as blank.
	 *
	 * @param mixed $value Submitted value.
	 */
	private function is_empty( $value ): bool {
		if ( is_array( $value ) ) {
			return array() === $value;
		}

		// False is a value for a checkbox, not an absence.
		if ( is_bool( $value ) ) {
			return false;
		}

		return null === $value || '' === trim( (string) $value );
	}

	/**
	 * Whether a single image or file field was sent with no file in it.
	 *
	 * Removing the image from a field sends no id, which older screens sent as
	 * 0. That is an absence, not an id to look up: checked as one, it was
	 * refused as "no longer in your library", and the whole save with it.
	 *
	 * @param string $type  Field type.
	 * @param mixed  $value Submitted value.
	 */
	private function is_no_file( string $type, $value ): bool {
		if ( ! in_array( $type, array( 'image', 'file' ), true ) ) {
			return false;
		}

		$raw = trim( (string) $this->scalar( $value ) );

		return is_numeric( $raw ) && (int) $raw <= 0;
	}

	/**
	 * Reduce a value to something that can be treated as a scalar.
	 *
	 * @param mixed $value Submitted value.
	 *
	 * @return mixed
	 */
	private function scalar( $value ) {
		if ( is_array( $value ) ) {
			return '';
		}

		if ( is_bool( $value ) ) {
			return $value ? '1' : '';
		}

		return null === $value ? '' : $value;
	}

	/**
	 * Trim a string to a maximum length, respecting multi-byte characters.
	 *
	 * @param string $value  Value.
	 * @param int    $length Maximum length.
	 */
	private function trim_to( string $value, int $length ): string {
		return Text::truncate( $value, $length );
	}

	/**
	 * A date and time, or an empty string.
	 *
	 * @param string $value Submitted value.
	 */
	private function datetime( string $value ): string {
		$value = trim( $value );

		if ( '' === $value ) {
			return '';
		}

		$stamp = strtotime( $value );

		return false === $stamp ? '' : gmdate( 'Y-m-d H:i:s', $stamp );
	}

	/**
	 * One of the field's own options, or an empty string.
	 *
	 * @param FieldDefinition $field Field definition.
	 * @param mixed           $value Submitted value.
	 */
	private function one_choice( FieldDefinition $field, $value ): string {
		$value = (string) $value;

		foreach ( (array) $field->get( 'options', array() ) as $option ) {
			if ( isset( $option['value'] ) && (string) $option['value'] === $value ) {
				return $value;
			}
		}

		return '';
	}

	/**
	 * The field's own options that were submitted, in the field's order.
	 *
	 * @param FieldDefinition $field Field definition.
	 * @param mixed           $value Submitted value.
	 *
	 * @return array<int, string>
	 */
	private function many_choices( FieldDefinition $field, $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$submitted = array_map( 'strval', array_filter( $value, 'is_scalar' ) );
		$chosen    = array();

		foreach ( (array) $field->get( 'options', array() ) as $option ) {
			if ( isset( $option['value'] ) && in_array( (string) $option['value'], $submitted, true ) ) {
				$chosen[] = (string) $option['value'];
			}
		}

		return array_slice( $chosen, 0, self::MAX_CHOICES );
	}

	/**
	 * Whether a value matches an administrator-supplied pattern.
	 *
	 * The pattern is applied with delimiters this class chooses and the value
	 * is never interpolated into it, so a pattern cannot carry modifiers of its
	 * own. A pattern that does not compile fails open rather than rejecting
	 * every value: a mistake in the setting should not make a field unsavable.
	 *
	 * @param string $pattern Pattern, without delimiters.
	 * @param string $value   Value to test.
	 */
	private function matches_pattern( string $pattern, string $value ): bool {
		if ( '' === $pattern ) {
			return true;
		}

		$expression = '/' . str_replace( '/', '\/', $pattern ) . '/u';
		$result     = @preg_match( $expression, $value ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A bad pattern is a setting mistake, handled below.

		return false === $result ? true : 1 === $result;
	}
}
