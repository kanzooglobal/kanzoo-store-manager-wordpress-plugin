<?php
/**
 * Which discovered fields an administrator has approved.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Fields;

use Kanzoo\StoreManager\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * The administrator's decisions about fields the portal found on its own.
 *
 * A field a provider discovers is shown to nobody until it has an entry here
 * that says so. The default is the absence of an entry, and the absence of an
 * entry means hidden: a field a developer adds to a product tomorrow does not
 * appear in front of the shop floor the day after, however harmless its name.
 *
 * Decisions are keyed by the provider and the provider's own stable reference
 * to the field — for ACF, its field key, `field_64abc…`. Never by label, which
 * an administrator changes for wording, and never by name, which a developer
 * changes when tidying up: either would silently withdraw an approval, or worse,
 * transfer it to whatever field took the name over.
 *
 * An approval can relabel a field, move it to another section, reorder it and
 * lock it. It cannot change what a field is or where it is stored: those belong
 * to the system that owns the field, and a setting that could turn a number
 * into free text would be a setting that could corrupt it.
 */
final class FieldApprovals {

	/**
	 * Built-in sections a field may be moved into, besides its own group.
	 *
	 * @var array<int, string>
	 */
	public const SECTIONS = array( 'product_details', 'additional_content' );

	/**
	 * Most decisions stored. A catalogue with more reviewed fields than this
	 * is not something a settings form can present anyway.
	 */
	public const MAX = 500;

	/**
	 * Longest label override.
	 */
	private const MAX_LABEL = 120;

	/**
	 * The stable id a decision about this definition is stored under.
	 *
	 * Empty when the provider recorded no reference of its own, in which case
	 * the field can never be approved and is therefore never shown.
	 *
	 * @param FieldDefinition $definition Field definition.
	 */
	public static function id_for( FieldDefinition $definition ): string {
		$reference = (string) $definition->storage( 'key', '' );

		if ( '' === $reference ) {
			return '';
		}

		return self::id( $definition->provider(), $reference );
	}

	/**
	 * Compose a stable id from its parts.
	 *
	 * @param string $provider  Provider id.
	 * @param string $reference The provider's own reference to the field.
	 */
	public static function id( string $provider, string $reference ): string {
		return $provider . ':' . $reference;
	}

	/**
	 * Every stored decision, keyed by stable id.
	 *
	 * @return array<string, array{enabled: bool, label: string, section: string, order: int|null, readonly: bool}>
	 */
	public static function all(): array {
		return self::sanitize( Settings::get( 'field_approvals', array() ) );
	}

	/**
	 * The decision about one field, or null when nobody has decided yet.
	 *
	 * @param string $id Stable id.
	 *
	 * @return array{enabled: bool, label: string, section: string, order: int|null, readonly: bool}|null
	 */
	public static function entry( string $id ): ?array {
		$all = self::all();

		return $all[ $id ] ?? null;
	}

	/**
	 * A discovered definition as the administrator configured it, or null.
	 *
	 * Null for a field nobody approved, including one nobody has looked at yet.
	 *
	 * @param FieldDefinition $definition Field definition from a discovering provider.
	 */
	public static function apply( FieldDefinition $definition ): ?FieldDefinition {
		$id = self::id_for( $definition );

		if ( '' === $id ) {
			return null;
		}

		$entry = self::entry( $id );

		if ( null === $entry || ! $entry['enabled'] ) {
			return null;
		}

		$changes = array();

		if ( '' !== $entry['label'] ) {
			$changes['label'] = $entry['label'];
		}

		if ( in_array( $entry['section'], self::SECTIONS, true ) ) {
			$changes['section'] = $entry['section'];
		}

		if ( null !== $entry['order'] ) {
			$changes['order'] = $entry['order'];
		}

		if ( $entry['readonly'] ) {
			$changes['readonly'] = true;
		}

		return array() === $changes ? $definition : $definition->with( $changes );
	}

	/**
	 * Clean a submitted or stored set of decisions.
	 *
	 * Anything whose id is not shaped like one is dropped rather than stored:
	 * this list decides what a store manager can write, so it is cleaned on the
	 * way in and again on the way out.
	 *
	 * @param mixed $value Raw decisions.
	 *
	 * @return array<string, array{enabled: bool, label: string, section: string, order: int|null, readonly: bool}>
	 */
	public static function sanitize( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$clean = array();

		foreach ( $value as $id => $raw ) {
			$id = (string) $id;

			if ( ! self::is_valid_id( $id ) || ! is_array( $raw ) ) {
				continue;
			}

			$label = isset( $raw['label'] ) ? sanitize_text_field( (string) $raw['label'] ) : '';

			if ( mb_strlen( $label ) > self::MAX_LABEL ) {
				$label = mb_substr( $label, 0, self::MAX_LABEL );
			}

			$section = isset( $raw['section'] ) ? (string) $raw['section'] : '';
			$order   = $raw['order'] ?? null;

			$clean[ $id ] = array(
				'enabled'  => Settings::to_bool( $raw['enabled'] ?? false ),
				'label'    => $label,
				'section'  => in_array( $section, self::SECTIONS, true ) ? $section : '',
				'order'    => null === $order || '' === $order || ! is_numeric( $order )
					? null
					: max( -1000, min( 10000, (int) $order ) ),
				'readonly' => Settings::to_bool( $raw['readonly'] ?? false ),
			);

			if ( count( $clean ) >= self::MAX ) {
				break;
			}
		}

		return $clean;
	}

	/**
	 * Whether a string is shaped like a stable id: `provider:reference`.
	 *
	 * @param string $id Candidate id.
	 */
	public static function is_valid_id( string $id ): bool {
		return 1 === preg_match( '/^[a-z0-9_]{1,32}:[A-Za-z0-9_\-]{1,100}$/', $id );
	}
}
