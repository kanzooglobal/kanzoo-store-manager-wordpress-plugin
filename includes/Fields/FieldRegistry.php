<?php
/**
 * Custom field registry.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves which custom fields the portal may show and write.
 *
 * The registry answers one question: given this object, which fields are
 * approved, renderable and writable? Providers answer how each of them is
 * stored. Nothing reaches the editor that did not come through here.
 */
final class FieldRegistry {

	/**
	 * Registered providers, keyed by id.
	 *
	 * @var array<string, ProductFieldProviderInterface>
	 */
	private array $providers = array();

	/**
	 * Resolved definitions per object and scope, for this request.
	 *
	 * @var array<string, array<int, FieldDefinition>>
	 */
	private array $cache = array();

	/**
	 * Add a provider.
	 *
	 * @param ProductFieldProviderInterface $provider Provider instance.
	 */
	public function add_provider( ProductFieldProviderInterface $provider ): void {
		$this->providers[ $provider->id() ] = $provider;
	}

	/**
	 * Providers that are present and usable on this site.
	 *
	 * @return array<string, ProductFieldProviderInterface>
	 */
	public function available_providers(): array {
		return array_filter(
			$this->providers,
			static function ( ProductFieldProviderInterface $provider ): bool {
				return $provider->is_available();
			}
		);
	}

	/**
	 * Every approved field definition for an object.
	 *
	 * @param int    $object_id Product or variation id, or 0 for a new object.
	 * @param string $scope     Either `product` or `variation`.
	 *
	 * @return array<int, FieldDefinition>
	 */
	public function definitions( int $object_id = 0, string $scope = FieldDefinition::SCOPE_PRODUCT ): array {
		$cache_key = $scope . ':' . $object_id;

		if ( isset( $this->cache[ $cache_key ] ) ) {
			return $this->cache[ $cache_key ];
		}

		$raw = array();

		foreach ( $this->available_providers() as $provider ) {
			foreach ( $provider->get_fields( $object_id, $scope ) as $definition ) {
				$raw[] = $definition;
			}
		}

		/**
		 * Filters the custom product fields the portal offers.
		 *
		 * Each entry may be a FieldDefinition or a raw array in the plugin's
		 * field schema. Entries whose key is reserved, or whose type the editor
		 * cannot render, are dropped: an unrenderable field that saved an empty
		 * value would destroy data.
		 *
		 * @param array<int, FieldDefinition|array<string, mixed>> $raw       Field definitions.
		 * @param int                                              $object_id Object id, or 0.
		 * @param string                                           $scope     Field scope.
		 */
		$raw = (array) apply_filters( 'kanzoo_store_manager_product_fields', $raw, $object_id, $scope );

		$definitions = array();
		$seen        = array();

		foreach ( $raw as $entry ) {
			$definition = $entry instanceof FieldDefinition ? $entry : ( is_array( $entry ) ? FieldDefinition::from_array( $entry ) : null );

			if ( null === $definition ) {
				continue;
			}

			if ( $definition->scope() !== $scope ) {
				continue;
			}

			if ( isset( $seen[ $definition->key() ] ) ) {
				continue;
			}

			$seen[ $definition->key() ] = true;
			$definitions[]              = $definition;
		}

		usort(
			$definitions,
			static function ( FieldDefinition $a, FieldDefinition $b ): int {
				return (int) $a->get( 'order', 50 ) <=> (int) $b->get( 'order', 50 );
			}
		);

		$this->cache[ $cache_key ] = $definitions;

		return $definitions;
	}

	/**
	 * A single approved definition, or null.
	 *
	 * @param string $key       Field key.
	 * @param int    $object_id Object id.
	 * @param string $scope     Field scope.
	 */
	public function definition( string $key, int $object_id = 0, string $scope = FieldDefinition::SCOPE_PRODUCT ): ?FieldDefinition {
		foreach ( $this->definitions( $object_id, $scope ) as $definition ) {
			if ( $definition->key() === $key ) {
				return $definition;
			}
		}

		return null;
	}

	/**
	 * Section labels, in display order.
	 *
	 * Sections let the client see "Artisan Information" rather than a wall of
	 * unrelated fields.
	 *
	 * @return array<int, array{id: string, label: string, order: int}>
	 */
	public function sections(): array {
		$sections = array(
			array(
				'id'    => 'product_details',
				'label' => __( 'Product Details', 'kanzoo-store-manager' ),
				'order' => 10,
			),
			array(
				'id'    => 'additional_content',
				'label' => __( 'Additional Information', 'kanzoo-store-manager' ),
				'order' => 20,
			),
		);

		/**
		 * Filters the custom field sections shown in the product editor.
		 *
		 * @param array<int, array{id: string, label: string, order: int}> $sections Sections.
		 */
		$sections = (array) apply_filters( 'kanzoo_store_manager_product_field_sections', $sections );

		usort(
			$sections,
			static function ( array $a, array $b ): int {
				return ( $a['order'] ?? 50 ) <=> ( $b['order'] ?? 50 );
			}
		);

		return array_values( $sections );
	}
}
