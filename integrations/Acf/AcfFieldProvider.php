<?php
/**
 * Advanced Custom Fields integration.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Integrations\Acf;

use Kanzoo\StoreManager\Fields\FieldDefinition;
use Kanzoo\StoreManager\Fields\ProductFieldProviderInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Offers the ACF fields attached to a product, read and written through ACF.
 *
 * Two decisions shape this class.
 *
 * It reads and writes through ACF's own functions rather than touching the meta
 * table. ACF stores a value in one row and a pointer to the field's key in
 * another, and a value written without its pointer is invisible to ACF
 * afterwards. `update_field()` keeps the pair consistent; `update_post_meta()`
 * does not.
 *
 * It offers only the field types it can faithfully render and round-trip.
 * A repeater, a flexible content area, a relationship, a post object, a
 * taxonomy field or a clone all hold structure that a text box cannot
 * represent, and saving a flat value over one of them destroys what was there.
 * Those fields are left out entirely, which means a store manager edits them
 * nowhere rather than editing them wrongly here. That is the whole point of the
 * provider contract: a field a provider cannot write safely is not offered.
 */
final class AcfFieldProvider implements ProductFieldProviderInterface {

	/**
	 * ACF field types this provider can render, mapped to the portal's types.
	 *
	 * @var array<string, string>
	 */
	private const TYPE_MAP = array(
		'text'             => 'text',
		'textarea'         => 'textarea',
		'number'           => 'number',
		'range'            => 'number',
		'email'            => 'email',
		'url'              => 'url',
		'password'         => 'text',
		'wysiwyg'          => 'richtext',
		'select'           => 'select',
		'radio'            => 'radio',
		'button_group'     => 'radio',
		'checkbox'         => 'checkbox_group',
		'true_false'       => 'toggle',
		'date_picker'      => 'date',
		'date_time_picker' => 'datetime',
		'time_picker'      => 'text',
		'color_picker'     => 'text',
		'oembed'           => 'url',
		'image'            => 'image',
		'gallery'          => 'gallery',
		'file'             => 'file',
	);

	/**
	 * ACF types whose value is a list, whatever the control usually is.
	 *
	 * ACF turns a single-value control into a multi-value one with a setting
	 * rather than a different type, and stores the result as an array. The
	 * portal has to follow, or it renders a single control over a list and the
	 * first save writes one value over all of them.
	 *
	 * @var array<string, string>
	 */
	private const MULTIPLE_MAP = array(
		'select' => 'multiselect',
	);

	/**
	 * Every ACF field type this provider can offer.
	 *
	 * Public because the administrator settings screen tells whoever configures
	 * the portal which of their ACF fields will appear in it, and that answer
	 * has to come from here. It used to be a second hand-maintained list, and
	 * the two drifted: a button group worked in the portal while the screen
	 * said it did not.
	 *
	 * @return array<int, string>
	 */
	public static function supported_acf_types(): array {
		return array_keys( self::TYPE_MAP );
	}

	/**
	 * Whether the portal's editor can offer an ACF field type today.
	 *
	 * @param string $type ACF field type.
	 */
	public static function supports_acf_type( string $type ): bool {
		return isset( self::TYPE_MAP[ $type ] );
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'acf';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return function_exists( 'acf_get_field_groups' )
			&& function_exists( 'acf_get_fields' )
			&& function_exists( 'get_field' )
			&& function_exists( 'update_field' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int    $object_id Product or variation id, or 0 for a new object.
	 * @param string $scope     Either `product` or `variation`.
	 *
	 * @return array<int, FieldDefinition>
	 */
	public function get_fields( int $object_id = 0, string $scope = FieldDefinition::SCOPE_PRODUCT ): array {
		if ( ! $this->is_available() ) {
			return array();
		}

		/*
		 * ACF decides which groups apply from the object itself. For a product
		 * that does not exist yet there is nothing to decide from, so it is
		 * asked about the post type instead, which is how ACF's own editor
		 * screen resolves groups for a new post.
		 */
		$location = $object_id > 0
			? array( 'post_id' => $object_id )
			: array( 'post_type' => FieldDefinition::SCOPE_VARIATION === $scope ? 'product_variation' : 'product' );

		$groups = acf_get_field_groups( $location );
		$fields = array();
		$order  = 0;

		foreach ( (array) $groups as $group ) {
			$group_key   = (string) ( $group['key'] ?? '' );
			$group_title = (string) ( $group['title'] ?? '' );

			if ( '' === $group_key ) {
				continue;
			}

			foreach ( (array) acf_get_fields( $group_key ) as $acf_field ) {
				$definition = $this->to_definition( $acf_field, $group_key, $group_title, $scope, $order );

				if ( null !== $definition ) {
					$fields[] = $definition;
					++$order;
				}
			}
		}

		return $fields;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int             $object_id Product or variation id.
	 * @param FieldDefinition $field     Field definition.
	 *
	 * @return mixed
	 */
	public function get_value( int $object_id, FieldDefinition $field ) {
		if ( ! $this->is_available() ) {
			return '';
		}

		/*
		 * The raw value, not the formatted one: formatting turns an image field
		 * into an array or a url depending on its return setting, and a select
		 * into its label. The editor needs the stored value so that saving it
		 * back unchanged is genuinely unchanged.
		 */
		$value = get_field( (string) $field->storage( 'key', $field->key() ), $object_id, false );

		if ( null === $value || false === $value ) {
			return in_array( $field->type(), array( 'gallery', 'checkbox_group', 'multiselect' ), true ) ? array() : '';
		}

		return $value;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int             $object_id Product or variation id.
	 * @param FieldDefinition $field     Field definition.
	 * @param mixed           $value     Already-sanitised value.
	 *
	 * @return true|\WP_Error
	 */
	public function save_value( int $object_id, FieldDefinition $field, $value ) {
		if ( ! $this->is_available() ) {
			return new \WP_Error(
				'kzsm_provider_unavailable',
				__( 'That field cannot be saved right now. Please try again later.', 'kanzoo-store-manager' )
			);
		}

		$saved = update_field( (string) $field->storage( 'key', $field->key() ), $value, $object_id );

		/*
		 * update_field() returns false both for a failure and for a value that
		 * was already what it is being set to, so a false is only treated as a
		 * failure when the stored value actually disagrees afterwards.
		 */
		if ( false === $saved ) {
			$stored = get_field( (string) $field->storage( 'key', $field->key() ), $object_id, false );

			/*
			 * Scalars are compared as strings and lists as encoded structures.
			 * ACF normalises a value on write, so a number saved from a text
			 * control comes back as an integer: comparing those identically
			 * would report a failure on every successful save of that kind.
			 */
			$same = is_array( $stored ) || is_array( $value )
				? wp_json_encode( $stored ) === wp_json_encode( $value )
				: (string) $stored === (string) $value;

			if ( ! $same ) {
				return new \WP_Error(
					'kzsm_field_not_saved',
					__( 'That field could not be saved.', 'kanzoo-store-manager' )
				);
			}
		}

		return true;
	}

	/**
	 * Turn one ACF field into a portal definition, or null if it cannot be.
	 *
	 * @param mixed  $acf_field   Raw ACF field array.
	 * @param string $group_key   Field group key.
	 * @param string $group_title Field group title.
	 * @param string $scope       Field scope.
	 * @param int    $order       Display order.
	 */
	private function to_definition( $acf_field, string $group_key, string $group_title, string $scope, int $order ): ?FieldDefinition {
		if ( ! is_array( $acf_field ) ) {
			return null;
		}

		$acf_type = (string) ( $acf_field['type'] ?? '' );

		// A type this provider cannot round-trip is not offered at all.
		if ( ! isset( self::TYPE_MAP[ $acf_type ] ) ) {
			return null;
		}

		/*
		 * `multiple` turns a select into a list without changing its type, and
		 * ACF then stores an array. Reading that setting is the difference
		 * between showing every choice the store made and overwriting all of
		 * them with one the first time somebody presses Save.
		 */
		$is_multiple = ! empty( $acf_field['multiple'] ) && isset( self::MULTIPLE_MAP[ $acf_type ] );
		$type        = $is_multiple ? self::MULTIPLE_MAP[ $acf_type ] : self::TYPE_MAP[ $acf_type ];

		$name = (string) ( $acf_field['name'] ?? '' );
		$key  = (string) ( $acf_field['key'] ?? '' );

		if ( '' === $name || '' === $key ) {
			return null;
		}

		return FieldDefinition::from_array(
			array(
				'key'         => $name,
				'provider'    => $this->id(),
				'label'       => (string) ( $acf_field['label'] ?? $name ),
				'type'        => $type,
				'section'     => 'acf_' . $group_key,
				'scope'       => $scope,
				'description' => (string) ( $acf_field['instructions'] ?? '' ),
				'placeholder' => (string) ( $acf_field['placeholder'] ?? '' ),
				'required'    => ! empty( $acf_field['required'] ),
				'readonly'    => ! empty( $acf_field['readonly'] ) || ! empty( $acf_field['disabled'] ),
				'default'     => $acf_field['default_value'] ?? '',
				'order'       => 100 + $order,
				'options'     => $this->choices( $acf_field, $acf_type ),
				'validation'  => $this->rules( $acf_field, $acf_type ),
				// Written back through ACF by its own key, never by name.
				'storage'     => array(
					'key'     => $key,
					'group'   => $group_key,
					'title'   => $group_title,
					'acfType' => $acf_type,
				),
			)
		);
	}

	/**
	 * The choices a choice-type ACF field offers.
	 *
	 * @param array<string, mixed> $acf_field Raw ACF field array.
	 * @param string               $acf_type  ACF field type.
	 *
	 * @return array<int, array{value: string, label: string}>
	 */
	private function choices( array $acf_field, string $acf_type ): array {
		if ( ! in_array( $acf_type, array( 'select', 'radio', 'button_group', 'checkbox' ), true ) ) {
			return array();
		}

		$choices = array();

		foreach ( (array) ( $acf_field['choices'] ?? array() ) as $value => $label ) {
			$choices[] = array(
				'value' => (string) $value,
				'label' => is_scalar( $label ) ? (string) $label : (string) $value,
			);
		}

		return $choices;
	}

	/**
	 * The validation rules ACF declares that the portal can enforce.
	 *
	 * @param array<string, mixed> $acf_field Raw ACF field array.
	 * @param string               $acf_type  ACF field type.
	 *
	 * @return array<string, mixed>
	 */
	private function rules( array $acf_field, string $acf_type ): array {
		$rules = array();

		if ( in_array( $acf_type, array( 'number', 'range' ), true ) ) {
			if ( isset( $acf_field['min'] ) && '' !== $acf_field['min'] ) {
				$rules['min'] = (float) $acf_field['min'];
			}

			if ( isset( $acf_field['max'] ) && '' !== $acf_field['max'] ) {
				$rules['max'] = (float) $acf_field['max'];
			}
		}

		if ( isset( $acf_field['maxlength'] ) && '' !== $acf_field['maxlength'] ) {
			$rules['maxLength'] = (int) $acf_field['maxlength'];
		}

		return $rules;
	}

	/**
	 * Name the portal's sections after the ACF groups they came from.
	 *
	 * Without this, every ACF field lands in a section the editor has no label
	 * for and the groups the administrator built disappear.
	 *
	 * Untyped for the same reason as the router's query variable filter: this is
	 * a public filter, and a third-party callback that returns the wrong shape
	 * should not be able to fatal the portal from here.
	 *
	 * Asked about the product being edited, not about products in general. ACF
	 * groups can be attached to one category, one product type, one template or
	 * one product, and a section resolved from a hypothetical new product misses
	 * every one of those — leaving its fields with a section that was never
	 * registered, which the editor cannot draw.
	 *
	 * @param mixed  $sections  Sections.
	 * @param int    $object_id Product or variation id, or 0 for a new object.
	 * @param string $scope     Field scope.
	 *
	 * @return mixed
	 */
	public function register_sections( $sections, $object_id = 0, $scope = FieldDefinition::SCOPE_PRODUCT ) {
		if ( ! is_array( $sections ) || ! $this->is_available() ) {
			return $sections;
		}

		$seen = array();

		foreach ( $sections as $section ) {
			$seen[ $section['id'] ] = true;
		}

		$order = 100;

		foreach ( $this->get_fields( (int) $object_id, (string) $scope ) as $definition ) {
			$id = $definition->section();

			if ( isset( $seen[ $id ] ) ) {
				continue;
			}

			$seen[ $id ] = true;
			$sections[]  = array(
				'id'    => $id,
				'label' => (string) $definition->storage( 'title', __( 'More details', 'kanzoo-store-manager' ) ),
				'order' => $order,
			);

			++$order;
		}

		return $sections;
	}
}
