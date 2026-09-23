<?php
/**
 * Fields stored as plain product metadata.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Fields\Providers;

use Kanzoo\StoreManager\Fields\FieldDefinition;
use Kanzoo\StoreManager\Fields\ProductFieldProviderInterface;
use Kanzoo\StoreManager\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Serves the custom fields an administrator has approved by hand.
 *
 * This provider is the answer to the obvious but wrong design: reading every
 * meta key a product happens to carry and offering them all for editing. A
 * product on a real store carries dozens of keys belonging to WooCommerce, to
 * the theme, to a reviews plugin, to an SEO plugin and to whatever else is
 * installed. Most are internal, several are structured in ways a text box
 * cannot represent, and writing to one of those destroys whatever owned it.
 *
 * So nothing appears here that an administrator did not add deliberately, with
 * a label and a type, in the plugin's settings. The list is short, it is theirs,
 * and every key on it passes the reserved-key check before it is usable.
 */
final class MetaFieldProvider implements ProductFieldProviderInterface {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'meta';
	}

	/**
	 * {@inheritDoc}
	 *
	 * Always available: this provider integrates with nothing but WordPress
	 * itself, so there is nothing that could be missing.
	 */
	public function is_available(): bool {
		return true;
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
		$fields = array();

		foreach ( (array) Settings::get( 'custom_fields', array() ) as $raw ) {
			if ( ! is_array( $raw ) ) {
				continue;
			}

			$raw['provider'] = $this->id();

			$definition = FieldDefinition::from_array( $raw );

			if ( null === $definition || $definition->scope() !== $scope ) {
				continue;
			}

			/*
			 * A key Advanced Custom Fields keeps on this product is ACF's to
			 * read and write, through the ACF field once it is approved. Left
			 * here, a text box added by hand under the same name would win,
			 * because this provider is asked first, and would write its text
			 * over whatever ACF keeps there: a list, a gallery, the row count
			 * of a repeater.
			 */
			if ( $object_id > 0 && $this->kept_by_acf( $object_id, $definition->key() ) ) {
				continue;
			}

			/*
			 * A stored value this kind of field cannot represent — a list
			 * under a single-value field — is shown and left alone. Saving the
			 * field would write one value over the whole list.
			 */
			if ( $object_id > 0 && ! $this->is_list( $definition ) && ! is_scalar( get_post_meta( $object_id, $definition->key(), true ) ) ) {
				$definition = $definition->with( array( 'readonly' => true ) );
			}

			$fields[] = $definition;
		}

		return $fields;
	}

	/**
	 * Whether Advanced Custom Fields keeps this key on this object.
	 *
	 * ACF stores a pointer to its field beside every value it saves, under the
	 * same name with an underscore in front, holding the field's `field_` key.
	 *
	 * @param int    $object_id Product or variation id.
	 * @param string $key       Meta key.
	 */
	private function kept_by_acf( int $object_id, string $key ): bool {
		$pointer = get_post_meta( $object_id, '_' . $key, true );

		return is_string( $pointer ) && 0 === strpos( $pointer, 'field_' );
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
		$stored = get_post_meta( $object_id, $field->key(), true );

		if ( '' === $stored || null === $stored ) {
			return $this->is_list( $field ) ? array() : '';
		}

		if ( $this->is_list( $field ) ) {
			return is_array( $stored ) ? array_values( $stored ) : array( $stored );
		}

		return is_scalar( $stored ) ? $stored : '';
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
		// The same two rules as get_fields(), held here too for any caller
		// that reaches a save without asking for the fields first.
		$stored = get_post_meta( $object_id, $field->key(), true );

		if ( $this->kept_by_acf( $object_id, $field->key() ) || ( ! $this->is_list( $field ) && ! is_scalar( $stored ) && '' !== $stored ) ) {
			return new \WP_Error( 'kzsm_field_kept_elsewhere', __( 'This detail is kept by another part of your store, so it cannot be changed here.', 'kanzoo-store-manager' ) );
		}

		/*
		 * An empty value deletes the row rather than storing an empty string.
		 * A product that has never held a value and one whose value was
		 * cleared should look the same to everything else on the site, and an
		 * empty row makes a "has this been filled in" query answer wrongly.
		 */
		if ( '' === $value || array() === $value ) {
			delete_post_meta( $object_id, $field->key() );

			return metadata_exists( 'post', $object_id, $field->key() )
				? new \WP_Error( 'kzsm_field_not_saved', __( 'That field could not be cleared.', 'kanzoo-store-manager' ) )
				: true;
		}

		/*
		 * update_post_meta() returns false both for a failed write and for a
		 * value that was already stored, so a false is only a failure when the
		 * value read back disagrees — the same test the ACF provider applies.
		 */
		if ( false === update_post_meta( $object_id, $field->key(), $value ) ) {
			$stored = get_post_meta( $object_id, $field->key(), true );
			$same   = is_array( $stored ) || is_array( $value )
				? wp_json_encode( $stored ) === wp_json_encode( $value )
				: (string) $stored === (string) $value;

			if ( ! $same ) {
				return new \WP_Error( 'kzsm_field_not_saved', __( 'That field could not be saved.', 'kanzoo-store-manager' ) );
			}
		}

		return true;
	}

	/**
	 * Whether a field type stores several values.
	 *
	 * @param FieldDefinition $field Field definition.
	 */
	private function is_list( FieldDefinition $field ): bool {
		return in_array( $field->type(), array( 'multiselect', 'checkbox_group', 'gallery' ), true );
	}
}
