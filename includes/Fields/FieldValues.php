<?php
/**
 * Reading and writing custom field values.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Fields;

use Kanzoo\StoreManager\Media\MediaPresenter;
use Kanzoo\StoreManager\Support\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * The one path custom field values take in and out of the portal.
 *
 * Three rules hold here, and between them they are what makes the custom field
 * system safe to point at somebody's live store:
 *
 * A field is written because an administrator approved it and a provider owns
 * it, never because it appeared in a request. A key with no approved definition
 * behind it is discarded before anything else happens, so no crafted payload
 * can reach a meta key the portal was never given.
 *
 * Only fields actually present in the request are written, tested with
 * array_key_exists against the decoded body. A field the editor did not render
 * is a field the save leaves exactly as it was.
 *
 * A provider that reports a field read-only, or a field whose declared
 * capabilities the person does not hold, is skipped on write even if the
 * browser sent it. Frontend state is never the authority on what may be saved.
 */
final class FieldValues {

	/**
	 * Field registry.
	 *
	 * @var FieldRegistry
	 */
	private FieldRegistry $registry;

	/**
	 * Value sanitiser.
	 *
	 * @var FieldSanitizer
	 */
	private FieldSanitizer $sanitizer;

	/**
	 * Attachment presenter, for image and gallery fields.
	 *
	 * @var MediaPresenter
	 */
	private MediaPresenter $media;

	/**
	 * Constructor.
	 *
	 * @param FieldRegistry       $registry  Field registry.
	 * @param FieldSanitizer|null $sanitizer Value sanitiser.
	 * @param MediaPresenter|null $media     Attachment presenter.
	 */
	public function __construct( FieldRegistry $registry, ?FieldSanitizer $sanitizer = null, ?MediaPresenter $media = null ) {
		$this->registry  = $registry;
		$this->sanitizer = $sanitizer ?? new FieldSanitizer();
		$this->media     = $media ?? new MediaPresenter();
	}

	/**
	 * The fields and values the editor should show for an object.
	 *
	 * @param int    $object_id Product or variation id, or 0 for a new object.
	 * @param string $scope     Field scope.
	 *
	 * @return array{sections: array<int, array<string, mixed>>, fields: array<int, array<string, mixed>>, values: array<string, mixed>}
	 */
	public function payload( int $object_id = 0, string $scope = FieldDefinition::SCOPE_PRODUCT ): array {
		$definitions = $this->registry->definitions( $object_id, $scope );
		$providers   = $this->registry->available_providers();

		$fields = array();
		$values = array();
		$used   = array();

		foreach ( $definitions as $definition ) {
			$provider = $providers[ $definition->provider() ] ?? null;

			/*
			 * A definition whose provider is gone is not shown at all. Showing
			 * it would offer an edit that cannot be read back or saved, and an
			 * empty control over a stored value is how a field gets wiped.
			 */
			if ( null === $provider ) {
				continue;
			}

			$field = $definition->to_array();
			$value = $object_id > 0 ? $provider->get_value( $object_id, $definition ) : $definition->get( 'default', '' );

			$fields[]                     = $field;
			$values[ $definition->key() ] = $this->present( $definition, $value );

			// Remembered so a section can be named after the group it came from.
			$used[ $definition->section() ] = (string) $definition->storage( 'title', '' );
		}

		// A section with no fields in it is a heading over nothing.
		$sections = array_values(
			array_filter(
				$this->registry->sections( $object_id, $scope ),
				static function ( array $section ) use ( $used ): bool {
					return isset( $used[ $section['id'] ] );
				}
			)
		);

		/*
		 * The editor draws a section and then the fields inside it, so a field
		 * whose section is missing is not drawn at all — silently, with the rest
		 * of the editor looking perfectly complete. Whatever the reason a
		 * section failed to register, the field still has to be reachable, so
		 * one is made for it here. This is a backstop and not the mechanism:
		 * `FieldRegistry::sections()` resolving for the same object is what
		 * normally makes it unnecessary.
		 */
		$named = array_column( $sections, 'id' );
		$order = 900;

		foreach ( $used as $id => $title ) {
			if ( in_array( $id, $named, true ) ) {
				continue;
			}

			$sections[] = array(
				'id'    => $id,
				'label' => '' !== $title ? $title : __( 'More details', 'kanzoo-store-manager' ),
				'order' => $order,
			);

			++$order;
		}

		return array(
			'sections' => $sections,
			'fields'   => $fields,
			'values'   => $values,
		);
	}

	/**
	 * Check the custom fields present in a submitted body, writing nothing.
	 *
	 * @param int                  $object_id Product or variation id.
	 * @param array<string, mixed> $submitted Raw submitted custom fields.
	 * @param string               $scope     Field scope.
	 *
	 * @return array<string, string> Field errors, keyed by field key.
	 */
	public function validate( int $object_id, array $submitted, string $scope = FieldDefinition::SCOPE_PRODUCT ): array {
		$errors = array();

		foreach ( $this->writable( $object_id, $submitted, $scope ) as $writable ) {
			list( , $definition, $value ) = $writable;

			$message = $this->sanitizer->validate( $definition, $value );

			if ( '' !== $message ) {
				$errors[ $definition->key() ] = $message;
			}
		}

		/*
		 * A new object has no stored values, so a required field the person
		 * left alone is not in the request at all — and would otherwise never
		 * be checked. On an existing one, a field nobody touched is left as it
		 * is, filled in or not: refusing to save a price because some other
		 * field was always empty would make the price unsaveable.
		 *
		 * Products only. Variations are mostly made in bulk from their option
		 * sets, where there is no form to fill in, and a required field would
		 * make every one of them impossible to create.
		 */
		if ( $object_id <= 0 && FieldDefinition::SCOPE_PRODUCT === $scope ) {
			$hidden = $this->hidden( 0, $submitted, $scope );

			foreach ( $this->registry->definitions( 0, $scope ) as $definition ) {
				if ( $definition->is_required() && $definition->is_editable_by_current_user() && ! isset( $hidden[ $definition->key() ] ) && ! array_key_exists( $definition->key(), $submitted ) && ! isset( $errors[ $definition->key() ] ) ) {
					$errors[ $definition->key() ] = __( 'Please fill this in.', 'kanzoo-store-manager' );
				}
			}
		}

		return $errors;
	}

	/**
	 * The submitted fields this person may actually write, with their values.
	 *
	 * A key with no approved definition behind it never appears here, nor does
	 * one whose provider is gone, one the definition marks read-only, one
	 * whose declared capabilities the person does not hold, or one its
	 * conditions hide.
	 *
	 * @param int                  $object_id Product or variation id.
	 * @param array<string, mixed> $submitted Raw submitted custom fields.
	 * @param string               $scope     Field scope.
	 *
	 * @return array<int, array{0: ProductFieldProviderInterface, 1: FieldDefinition, 2: mixed}>
	 */
	private function writable( int $object_id, array $submitted, string $scope ): array {
		$providers = $this->registry->available_providers();
		$hidden    = $this->hidden( $object_id, $submitted, $scope );
		$writable  = array();

		foreach ( $this->registry->definitions( $object_id, $scope ) as $definition ) {
			$key = $definition->key();

			if ( ! array_key_exists( $key, $submitted ) ) {
				continue;
			}

			$provider = $providers[ $definition->provider() ] ?? null;

			if ( null === $provider || ! $definition->is_editable_by_current_user() ) {
				continue;
			}

			/*
			 * A field its conditions hide is one nobody could see or fill in,
			 * so it is neither required nor written — not even an empty value
			 * for it, which would delete what it holds. This mirrors ACF, which
			 * leaves a hidden field's value alone when a post is saved.
			 */
			if ( isset( $hidden[ $key ] ) ) {
				continue;
			}

			$writable[] = array( $provider, $definition, $submitted[ $key ] );
		}

		return $writable;
	}

	/**
	 * The fields their conditions hide, given what this save would leave.
	 *
	 * The editor hides these as the person works and never sends them, but it
	 * is not the authority: the same rules are worked out again here from the
	 * values the save would leave behind — what was sent, where it will be
	 * written, and what is stored for everything else.
	 *
	 * @param int                  $object_id Product or variation id, or 0 for a new one.
	 * @param array<string, mixed> $submitted Raw submitted custom fields.
	 * @param string               $scope     Field scope.
	 *
	 * @return array<string, bool> Hidden field keys.
	 */
	private function hidden( int $object_id, array $submitted, string $scope ): array {
		$definitions = array();
		$conditional = array();

		foreach ( $this->registry->definitions( $object_id, $scope ) as $definition ) {
			$definitions[ $definition->key() ] = $definition;

			if ( array() !== (array) $definition->get( 'conditional', array() ) ) {
				$conditional[] = $definition;
			}
		}

		if ( array() === $conditional ) {
			return array();
		}

		$providers = $this->registry->available_providers();
		$known     = array();

		$value_of = function ( string $key ) use ( $definitions, $providers, $submitted, $object_id, &$known ) {
			if ( ! array_key_exists( $key, $known ) ) {
				$definition = $definitions[ $key ] ?? null;
				$provider   = null === $definition ? null : ( $providers[ $definition->provider() ] ?? null );

				if ( null === $definition || null === $provider ) {
					$known[ $key ] = '';
				} elseif ( array_key_exists( $key, $submitted ) && $definition->is_editable_by_current_user() ) {
					$known[ $key ] = $this->present( $definition, $this->sanitizer->sanitize( $definition, $submitted[ $key ] ) );
				} else {
					$known[ $key ] = $this->present( $definition, $object_id > 0 ? $provider->get_value( $object_id, $definition ) : $definition->get( 'default', '' ) );
				}
			}

			return $known[ $key ];
		};

		$hidden = array();

		foreach ( $conditional as $definition ) {
			if ( ! FieldConditions::shows( (array) $definition->get( 'conditional', array() ), $value_of ) ) {
				$hidden[ $definition->key() ] = true;
			}
		}

		return $hidden;
	}

	/**
	 * Save the custom fields present in a submitted body.
	 *
	 * @param int                  $object_id Product or variation id.
	 * @param array<string, mixed> $submitted Raw submitted custom fields.
	 * @param string               $scope     Field scope.
	 * @param array<int, mixed>    $undo      Filled with the values the save replaced, for undo().
	 *
	 * @return array<string, string> Field errors, keyed by field key. Empty on success.
	 */
	public function save( int $object_id, array $submitted, string $scope = FieldDefinition::SCOPE_PRODUCT, ?array &$undo = null ): array {
		$undo = array();

		if ( $object_id <= 0 || array() === $submitted ) {
			return array();
		}

		$errors = array();
		$writes = array();

		foreach ( $this->writable( $object_id, $submitted, $scope ) as $writable ) {
			list( $provider, $definition, $value ) = $writable;

			$message = $this->sanitizer->validate( $definition, $value );

			if ( '' !== $message ) {
				$errors[ $definition->key() ] = $message;

				continue;
			}

			$writes[] = array( $provider, $definition, $this->sanitizer->sanitize( $definition, $value ) );
		}

		/*
		 * Nothing is written until every field has passed. A save that stored
		 * the first three fields and then reported an error on the fourth would
		 * leave the product in a state the person never asked for and cannot
		 * see, and pressing save again would not undo it.
		 */
		if ( array() !== $errors ) {
			return $errors;
		}

		/*
		 * All or nothing. Each field's stored value is read before it is
		 * written, and if any write fails the ones already made are put back,
		 * so a failure part way through does not leave a product with some of
		 * a save's changes and not others. The same record is handed back to
		 * the caller, which puts these fields back too if the product itself
		 * then fails to save.
		 */
		foreach ( $writes as $write ) {
			list( $provider, $definition, $value ) = $write;

			try {
				$before = $provider->get_value( $object_id, $definition );
				$result = $provider->save_value( $object_id, $definition, $value );
			} catch ( \Throwable $exception ) {
				Logger::error(
					'A custom field could not be saved',
					array(
						'object_id' => $object_id,
						'field'     => $definition->key(),
						'provider'  => $definition->provider(),
						'exception' => get_class( $exception ),
					)
				);

				$result = new \WP_Error( 'kzsm_field_not_saved', __( 'That field could not be saved.', 'kanzoo-store-manager' ) );
			}

			if ( is_wp_error( $result ) ) {
				$errors[ $definition->key() ] = (string) $result->get_error_message();

				$this->undo( $object_id, $undo );
				$undo = array();

				return $errors;
			}

			$undo[] = array( $provider, $definition, $before );
		}

		return $errors;
	}

	/**
	 * Put back the values a save replaced, newest first.
	 *
	 * Best effort by necessity: a value that cannot be put back is logged, not
	 * retried, because a store that refuses the first write is unlikely to
	 * accept the second.
	 *
	 * @param int                                                                               $object_id Product or variation id.
	 * @param array<int, array{0: ProductFieldProviderInterface, 1: FieldDefinition, 2: mixed}> $undo Record from save().
	 */
	public function undo( int $object_id, array $undo ): void {
		foreach ( array_reverse( $undo ) as $entry ) {
			list( $provider, $definition, $before ) = $entry;

			try {
				$result = $provider->save_value( $object_id, $definition, $before );
			} catch ( \Throwable $exception ) {
				$result = new \WP_Error( 'kzsm_field_not_restored', get_class( $exception ) );
			}

			if ( is_wp_error( $result ) ) {
				Logger::error(
					'A custom field could not be put back after a failed save',
					array(
						'object_id' => $object_id,
						'field'     => $definition->key(),
					)
				);
			}
		}
	}

	/**
	 * Turn a stored value into what the editor shows.
	 *
	 * Photo and file fields keep only ids here: an id alone cannot be
	 * rendered, so the records travel alongside the values in
	 * `customFieldMedia` (see media_for()), the same separation the product's
	 * own photographs use.
	 *
	 * @param FieldDefinition $definition Field definition.
	 * @param mixed           $value      Stored value.
	 *
	 * @return mixed
	 */
	private function present( FieldDefinition $definition, $value ) {
		switch ( $definition->type() ) {
			case 'checkbox':
			case 'toggle':
				return (bool) $value;

			case 'image':
			case 'file':
				// An empty field reads as nothing, the same as it is saved.
				return (int) $value > 0 ? (int) $value : '';

			case 'gallery':
				return array_map( 'intval', is_array( $value ) ? $value : array() );

			case 'multiselect':
			case 'checkbox_group':
				return array_map( 'strval', is_array( $value ) ? $value : array() );

			default:
				return is_scalar( $value ) ? (string) $value : '';
		}
	}

	/**
	 * The rendered records for any image, gallery or file fields an object holds.
	 *
	 * Every stored id gets a record, in order. One the library can no longer
	 * show — deleted, or not an image — gets a record saying so rather than
	 * none: the editor re-sends a gallery from its records, so an id left out
	 * here was silently dropped from the gallery the next time anybody
	 * changed it. Shown, it can be seen, and removed on purpose.
	 *
	 * @param array<string, mixed>             $values      Presented values.
	 * @param array<int, array<string, mixed>> $definitions Field definitions as arrays.
	 *
	 * @return array<string, mixed>
	 */
	public function media_for( array $values, array $definitions ): array {
		$media = array();

		foreach ( $definitions as $definition ) {
			$key  = (string) ( $definition['key'] ?? '' );
			$type = (string) ( $definition['type'] ?? '' );

			if ( ! isset( $values[ $key ] ) ) {
				continue;
			}

			if ( 'image' === $type ) {
				$media[ $key ] = (int) $values[ $key ] > 0 ? $this->image_or_gap( (int) $values[ $key ] ) : null;
			} elseif ( 'gallery' === $type ) {
				$media[ $key ] = array_map( array( $this, 'image_or_gap' ), array_map( 'intval', (array) $values[ $key ] ) );
			} elseif ( 'file' === $type ) {
				$id = (int) $values[ $key ];

				$media[ $key ] = $id > 0 ? ( $this->media->file( $id ) ?? array(
					'id'      => $id,
					'missing' => true,
				) ) : null;
			}
		}

		return $media;
	}

	/**
	 * An image's record, or one saying the image cannot be shown.
	 *
	 * @param int $attachment_id Attachment id.
	 *
	 * @return array<string, mixed>
	 */
	private function image_or_gap( int $attachment_id ): array {
		return $this->media->item( $attachment_id ) ?? array(
			'id'      => $attachment_id,
			'missing' => true,
		);
	}
}
