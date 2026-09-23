<?php
/**
 * Normalised custom field schema.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * One editable field, described the same way whatever system stores it.
 *
 * Separating the definition from rendering, validation and persistence is what
 * lets the product editor support ACF, plain meta and a third-party system side
 * by side without a single conditional in the interface layer.
 */
final class FieldDefinition {

	public const SCOPE_PRODUCT   = 'product';
	public const SCOPE_VARIATION = 'variation';

	/**
	 * Field types the editor can render today.
	 *
	 * @var array<int, string>
	 */
	public const SUPPORTED_TYPES = array(
		'text',
		'textarea',
		'number',
		'email',
		'url',
		'select',
		'multiselect',
		'checkbox',
		'checkbox_group',
		'radio',
		'toggle',
		'date',
		'datetime',
		'image',
		'gallery',
		'file',
		'richtext',
	);

	/**
	 * Normalised field data.
	 *
	 * @var array<string, mixed>
	 */
	private array $data;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $data Normalised field data.
	 */
	private function __construct( array $data ) {
		$this->data = $data;
	}

	/**
	 * Build a definition from a loosely shaped array.
	 *
	 * Returns null when the definition is unusable: no key, a reserved key, or
	 * a type the editor cannot render. Refusing here is deliberate — a field
	 * the editor cannot render correctly must not be shown at all, because a
	 * half-rendered field that saves an empty value destroys data.
	 *
	 * @param array<string, mixed> $raw Raw definition.
	 */
	public static function from_array( array $raw ): ?self {
		$key = isset( $raw['key'] ) ? trim( (string) $raw['key'] ) : '';

		if ( '' === $key || ReservedKeys::is_reserved( $key ) ) {
			return null;
		}

		$type = isset( $raw['type'] ) ? (string) $raw['type'] : 'text';

		if ( ! in_array( $type, self::SUPPORTED_TYPES, true ) ) {
			return null;
		}

		$scope = isset( $raw['scope'] ) ? (string) $raw['scope'] : self::SCOPE_PRODUCT;

		if ( ! in_array( $scope, array( self::SCOPE_PRODUCT, self::SCOPE_VARIATION ), true ) ) {
			$scope = self::SCOPE_PRODUCT;
		}

		return new self(
			array(
				'key'         => $key,
				'provider'    => isset( $raw['provider'] ) ? sanitize_key( (string) $raw['provider'] ) : 'meta',
				'label'       => isset( $raw['label'] ) ? sanitize_text_field( (string) $raw['label'] ) : $key,
				'type'        => $type,
				'section'     => isset( $raw['section'] ) ? sanitize_key( (string) $raw['section'] ) : 'product_details',
				'scope'       => $scope,
				'description' => isset( $raw['description'] ) ? sanitize_text_field( (string) $raw['description'] ) : '',
				'placeholder' => isset( $raw['placeholder'] ) ? sanitize_text_field( (string) $raw['placeholder'] ) : '',
				'required'    => ! empty( $raw['required'] ),
				'readonly'    => ! empty( $raw['readonly'] ),
				'default'     => $raw['default'] ?? '',
				'order'       => isset( $raw['order'] ) ? (int) $raw['order'] : 50,
				'options'     => self::normalize_options( $raw['options'] ?? array() ),
				'validation'  => is_array( $raw['validation'] ?? null ) ? $raw['validation'] : array(),
				'permissions' => is_array( $raw['permissions'] ?? null ) ? array_values( array_map( 'strval', $raw['permissions'] ) ) : array(),
				// Rules the portal cannot follow are dropped, so the field is always shown.
				'conditional' => FieldConditions::normalize( $raw['conditional'] ?? array() ),

				/*
				 * Whatever the owning provider needs to find this field again
				 * when it comes to read or write it: ACF's own field key, a
				 * meta key that differs from the field key, and so on. It is
				 * never sent to the browser, because it is storage detail the
				 * interface has no use for and no business knowing.
				 */
				'storage'     => is_array( $raw['storage'] ?? null ) ? $raw['storage'] : array(),
			)
		);
	}

	/**
	 * Normalise a choice list into `[{value, label}]`.
	 *
	 * Accepts both `['a' => 'Label A']` and `[['value' => 'a', 'label' => 'Label A']]`.
	 *
	 * @param mixed $options Raw options.
	 *
	 * @return array<int, array{value: string, label: string}>
	 */
	private static function normalize_options( $options ): array {
		/*
		 * The settings screen collects choices as one per line, because a
		 * repeating sub-form for something most fields do not have is a worse
		 * screen than a text box. `value|Label`, or just a label used as both.
		 */
		if ( is_string( $options ) ) {
			$lines   = preg_split( '/\r\n|\r|\n/', $options );
			$lines   = is_array( $lines ) ? $lines : array();
			$options = array();

			foreach ( $lines as $line ) {
				$line = trim( (string) $line );

				if ( '' === $line ) {
					continue;
				}

				$parts = explode( '|', $line, 2 );

				$options[] = array(
					'value' => trim( $parts[0] ),
					'label' => trim( $parts[1] ?? $parts[0] ),
				);
			}
		}

		if ( ! is_array( $options ) ) {
			return array();
		}

		$normalized = array();

		foreach ( $options as $key => $option ) {
			if ( is_array( $option ) && isset( $option['value'] ) ) {
				$value = (string) $option['value'];
				$label = isset( $option['label'] ) ? (string) $option['label'] : $value;
			} else {
				$value = (string) $key;
				$label = is_scalar( $option ) ? (string) $option : $value;
			}

			$normalized[] = array(
				'value' => sanitize_text_field( $value ),
				'label' => sanitize_text_field( $label ),
			);
		}

		return $normalized;
	}

	/**
	 * A copy with an administrator's presentation choices applied.
	 *
	 * Deliberately narrow: a field can be relabelled, moved to another section,
	 * reordered or locked, and nothing else. What a field is and where it is
	 * stored belong to the system that owns it, and an override that could turn
	 * a number into free text could corrupt the value it was meant to present.
	 * A lock can be added and never removed, so a field its owner made
	 * read-only stays read-only whatever the settings say.
	 *
	 * @param array<string, mixed> $changes `label`, `section`, `order`, `readonly`.
	 */
	public function with( array $changes ): self {
		$data = $this->data;

		if ( isset( $changes['label'] ) && '' !== trim( (string) $changes['label'] ) ) {
			$data['label'] = sanitize_text_field( (string) $changes['label'] );
		}

		if ( isset( $changes['section'] ) && '' !== (string) $changes['section'] ) {
			$data['section'] = sanitize_key( (string) $changes['section'] );
		}

		if ( array_key_exists( 'order', $changes ) && null !== $changes['order'] ) {
			$data['order'] = (int) $changes['order'];
		}

		if ( ! empty( $changes['readonly'] ) ) {
			$data['readonly'] = true;
		}

		return new self( $data );
	}

	/**
	 * Read a property.
	 *
	 * @param string $property Property name.
	 * @param mixed  $fallback Value when the property is unset.
	 *
	 * @return mixed
	 */
	public function get( string $property, $fallback = null ) {
		return $this->data[ $property ] ?? $fallback;
	}

	/**
	 * The field key.
	 */
	public function key(): string {
		return (string) $this->data['key'];
	}

	/**
	 * The provider id that owns this field's storage.
	 */
	public function provider(): string {
		return (string) $this->data['provider'];
	}

	/**
	 * The field type.
	 */
	public function type(): string {
		return (string) $this->data['type'];
	}

	/**
	 * The section the field is grouped under.
	 */
	public function section(): string {
		return (string) $this->data['section'];
	}

	/**
	 * The field scope, product or variation.
	 */
	public function scope(): string {
		return (string) $this->data['scope'];
	}

	/**
	 * Whether the field must have a value.
	 */
	public function is_required(): bool {
		return (bool) $this->data['required'];
	}

	/**
	 * Whether the field is displayed but not writable.
	 */
	public function is_readonly(): bool {
		return (bool) $this->data['readonly'];
	}

	/**
	 * Whether the current user may edit this field.
	 *
	 * A field with no declared permissions is editable by anyone who can edit
	 * the object it belongs to; the object-level check happens separately.
	 */
	public function is_editable_by_current_user(): bool {
		if ( $this->is_readonly() ) {
			return false;
		}

		foreach ( (array) $this->data['permissions'] as $capability ) {
			if ( ! current_user_can( (string) $capability ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The definition as an array, for the API and the editor.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		$data             = $this->data;
		$data['editable'] = $this->is_editable_by_current_user();

		unset( $data['storage'] );

		return $data;
	}

	/**
	 * A storage detail the owning provider recorded.
	 *
	 * @param string $property Property name.
	 * @param mixed  $fallback Value when the property is unset.
	 *
	 * @return mixed
	 */
	public function storage( string $property, $fallback = null ) {
		return $this->data['storage'][ $property ] ?? $fallback;
	}
}
