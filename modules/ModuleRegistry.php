<?php
/**
 * Module registry.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules;

use Kanzoo\StoreManager\Permissions;
use Kanzoo\StoreManager\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Holds the portal's modules and answers questions about them.
 */
final class ModuleRegistry {

	/**
	 * Registered modules, keyed by id.
	 *
	 * @var array<string, ModuleInterface>
	 */
	private array $modules = array();

	/**
	 * Add a module.
	 *
	 * @param ModuleInterface $module Module instance.
	 */
	public function register( ModuleInterface $module ): void {
		$this->modules[ $module->id() ] = $module;
	}

	/**
	 * Every registered module, sorted for display.
	 *
	 * @return array<string, ModuleInterface>
	 */
	public function all(): array {
		$modules = $this->modules;

		uasort(
			$modules,
			static function ( ModuleInterface $a, ModuleInterface $b ): int {
				return $a->position() <=> $b->position();
			}
		);

		return $modules;
	}

	/**
	 * A single module.
	 *
	 * @param string $id Module id.
	 */
	public function get( string $id ): ?ModuleInterface {
		return $this->modules[ $id ] ?? null;
	}

	/**
	 * Whether an administrator has this module switched on.
	 *
	 * Modules default to on; a module is only off when it is optional and the
	 * administrator explicitly disabled it.
	 *
	 * @param ModuleInterface $module Module instance.
	 */
	public function is_enabled( ModuleInterface $module ): bool {
		if ( ! $module->is_optional() ) {
			return true;
		}

		$states = (array) Settings::get( 'modules', array() );

		if ( ! array_key_exists( $module->id(), $states ) ) {
			return true;
		}

		return (bool) $states[ $module->id() ];
	}

	/**
	 * Modules that are switched on, in display order.
	 *
	 * @return array<string, ModuleInterface>
	 */
	public function enabled(): array {
		return array_filter(
			$this->all(),
			function ( ModuleInterface $module ): bool {
				return $this->is_enabled( $module );
			}
		);
	}

	/**
	 * Modules the current user is both allowed to use and has switched on.
	 *
	 * @return array<string, ModuleInterface>
	 */
	public function available(): array {
		return array_filter(
			$this->enabled(),
			static function ( ModuleInterface $module ): bool {
				return Permissions::can( $module->capability() );
			}
		);
	}

	/**
	 * Every top-level path segment owned by an available module.
	 *
	 * @return array<int, string>
	 */
	public function available_route_segments(): array {
		$segments = array();

		foreach ( $this->available() as $module ) {
			foreach ( $module->route_segments() as $segment ) {
				$segments[] = $segment;
			}
		}

		return array_values( array_unique( $segments ) );
	}

	/**
	 * Sidebar navigation for the current user.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function navigation(): array {
		$items = array();

		foreach ( $this->available() as $module ) {
			if ( ! $module->in_navigation() ) {
				continue;
			}

			$items[] = array(
				'id'       => $module->id(),
				'label'    => $module->label(),
				'icon'     => $module->icon(),
				'path'     => $module->nav_path(),
				'position' => $module->position(),
			);
		}

		/**
		 * Filters the portal's sidebar navigation.
		 *
		 * Items must already be authorized: this filter is for adding links to
		 * areas the integrator has themselves permission-checked.
		 *
		 * @param array<int, array<string, mixed>> $items Navigation items.
		 */
		$items = (array) apply_filters( 'kanzoo_store_manager_navigation', $items );

		usort(
			$items,
			static function ( array $a, array $b ): int {
				return ( $a['position'] ?? 50 ) <=> ( $b['position'] ?? 50 );
			}
		);

		return array_values( $items );
	}
}
