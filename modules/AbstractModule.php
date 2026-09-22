<?php
/**
 * Shared module defaults.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules;

use Kanzoo\StoreManager\Rest\RestServer;

defined( 'ABSPATH' ) || exit;

/**
 * Sensible defaults so a module only declares what makes it different.
 */
abstract class AbstractModule implements ModuleInterface {

	/**
	 * {@inheritDoc}
	 */
	public function position(): int {
		return 50;
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_optional(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function route_segments(): array {
		return array( $this->id() );
	}

	/**
	 * {@inheritDoc}
	 */
	public function nav_path(): string {
		$segments = $this->route_segments();

		return '/' . ltrim( $segments[0] ?? $this->id(), '/' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function in_navigation(): bool {
		return true;
	}

	/**
	 * Register the module's REST controllers.
	 *
	 * @param RestServer $server REST server.
	 */
	public function register_rest( RestServer $server ): void {
		// Modules without endpoints override nothing.
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot(): void {
		// Modules without WordPress hooks override nothing.
	}
}
