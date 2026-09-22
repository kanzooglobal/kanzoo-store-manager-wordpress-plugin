<?php
/**
 * Custom field provider contract.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Owns the storage semantics for a group of custom fields.
 *
 * The point of this contract is that the portal never has to know how a field
 * is stored. An ACF field is read and written through ACF's own API by field
 * key; a plain registered meta field is read and written through the meta API;
 * a third-party system's field is read and written through that system's API.
 * The editor, the validator and the renderer see the same normalised schema in
 * every case.
 *
 * A provider that cannot write a field safely must report it as read-only
 * rather than guessing at its storage. Silently overwriting another plugin's
 * state is the one failure mode this architecture exists to prevent.
 */
interface ProductFieldProviderInterface {

	/**
	 * Stable provider id, e.g. `acf`.
	 */
	public function id(): string;

	/**
	 * Whether the system this provider integrates with is present and usable.
	 */
	public function is_available(): bool;

	/**
	 * Field definitions this provider offers for an object.
	 *
	 * @param int    $object_id Product or variation id, or 0 for a new object.
	 * @param string $scope     Either `product` or `variation`.
	 *
	 * @return array<int, FieldDefinition>
	 */
	public function get_fields( int $object_id = 0, string $scope = FieldDefinition::SCOPE_PRODUCT ): array;

	/**
	 * Read a field's stored value.
	 *
	 * @param int             $object_id Product or variation id.
	 * @param FieldDefinition $field     Field definition.
	 *
	 * @return mixed
	 */
	public function get_value( int $object_id, FieldDefinition $field );

	/**
	 * Persist a field's value.
	 *
	 * Called only for fields present in the request payload, so a provider
	 * never needs to distinguish "cleared" from "not submitted".
	 *
	 * @param int             $object_id Product or variation id.
	 * @param FieldDefinition $field     Field definition.
	 * @param mixed           $value     Already-sanitised value.
	 *
	 * @return true|\WP_Error
	 */
	public function save_value( int $object_id, FieldDefinition $field, $value );
}
