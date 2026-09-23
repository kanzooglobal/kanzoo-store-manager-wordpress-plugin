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
	 * Callables that contribute sections, in registration order.
	 *
	 * @var array<int, callable>
	 */
	private array $section_sources = array();

	/**
	 * Add a provider.
	 *
	 * @param ProductFieldProviderInterface $provider Provider instance.
	 */
	public function add_provider( ProductFieldProviderInterface $provider ): void {
		$this->providers[ $provider->id() ] = $provider;
	}

	/**
	 * Add something that names sections for the object being edited.
	 *
	 * A provider that invents its own sections has to be asked about the
	 * particular product, because which sections exist can depend on it — an
	 * ACF group may be attached to one category, one product type, or one
	 * product. Registered here rather than on a WordPress filter so that the
	 * object and scope always travel with the question.
	 *
	 * @param callable $source Receives (sections, object id, scope), returns sections.
	 */
	public function add_section_source( callable $source ): void {
		$this->section_sources[] = $source;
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

			/*
			 * A field its provider found on its own is shown only once an
			 * administrator has approved it, and then as they configured it.
			 * This runs after the filter above, so no route into this list —
			 * a provider, a filter, a third-party plugin — can put an
			 * unapproved discovered field in front of a store manager.
			 *
			 * It also runs before duplicates are dropped, so a hidden field
			 * cannot shadow an approved one that happens to share its name.
			 */
			if ( $this->needs_approval( $definition ) ) {
				$definition = FieldApprovals::apply( $definition );

				if ( null === $definition ) {
					continue;
				}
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
	 * Whether a definition belongs to a provider that finds fields by itself.
	 *
	 * Decided by the provider that owns the field, not by the definition: a
	 * definition that merely claims to belong to a hand-made list cannot excuse
	 * itself from review, because it is the owning provider that is looked up.
	 * A definition naming no registered provider is treated as needing
	 * approval, which it can never get, so it is never shown.
	 *
	 * @param FieldDefinition $definition Field definition.
	 */
	private function needs_approval( FieldDefinition $definition ): bool {
		$provider = $this->providers[ $definition->provider() ] ?? null;

		return ! $provider instanceof ProductFieldProviderInterface || $provider instanceof DiscoversFieldsInterface;
	}

	/**
	 * Everything the discovering providers can see, for the settings screen.
	 *
	 * @return array<string, array<int, array<string, mixed>>> Groups, keyed by provider id.
	 */
	public function discovered(): array {
		$found = array();

		foreach ( $this->available_providers() as $id => $provider ) {
			if ( $provider instanceof DiscoversFieldsInterface ) {
				$found[ $id ] = $provider->discover();
			}
		}

		return $found;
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
	 * Section labels, in display order, for the object being edited.
	 *
	 * Sections let the client see "Artisan Information" rather than a wall of
	 * unrelated fields.
	 *
	 * Resolved for a particular object, because a section can exist for one
	 * product and not another. They used to be resolved once, from a product
	 * that did not exist, while the fields inside them were resolved from the
	 * real one. Any section that only the real product had was therefore
	 * missing — and since the editor draws a section and then the fields in it,
	 * those fields were not drawn at all. No gap, no message: a product editor
	 * that looked complete and silently left out half the product.
	 *
	 * @param int    $object_id Product or variation id, or 0 for a new object.
	 * @param string $scope     Field scope.
	 *
	 * @return array<int, array{id: string, label: string, order: int}>
	 */
	public function sections( int $object_id = 0, string $scope = FieldDefinition::SCOPE_PRODUCT ): array {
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

		foreach ( $this->section_sources as $source ) {
			$offered = $source( $sections, $object_id, $scope );

			if ( is_array( $offered ) ) {
				$sections = $offered;
			}
		}

		/**
		 * Filters the custom field sections shown in the product editor.
		 *
		 * @param array<int, array{id: string, label: string, order: int}> $sections  Sections.
		 * @param int                                                      $object_id Object id, or 0.
		 * @param string                                                   $scope     Field scope.
		 */
		$sections = (array) apply_filters( 'kanzoo_store_manager_product_field_sections', $sections, $object_id, $scope );

		usort(
			$sections,
			static function ( array $a, array $b ): int {
				return ( $a['order'] ?? 50 ) <=> ( $b['order'] ?? 50 );
			}
		);

		return array_values( $sections );
	}
}
