<?php
/**
 * Module contract.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules;

use Kanzoo\StoreManager\Rest\RestServer;

defined( 'ABSPATH' ) || exit;

/**
 * A functional area of the portal.
 *
 * Navigation, routing, REST registration and the administrator's module
 * switches are all derived from the registered modules, so shipping a new area
 * of the portal is a registration rather than an edit spread across the
 * codebase.
 */
interface ModuleInterface {

	/**
	 * Stable machine id, e.g. `products`.
	 */
	public function id(): string;

	/**
	 * Client-facing label. Must be translated and free of technical jargon.
	 */
	public function label(): string;

	/**
	 * Icon id from the portal sprite.
	 */
	public function icon(): string;

	/**
	 * Authorization action required to see and use this module.
	 */
	public function capability(): string;

	/**
	 * Sort order in the sidebar. Lower sorts first.
	 */
	public function position(): int;

	/**
	 * Whether an administrator may switch this module off.
	 */
	public function is_optional(): bool;

	/**
	 * Top-level portal path segments this module owns, e.g. `['products']`.
	 *
	 * @return array<int, string>
	 */
	public function route_segments(): array;

	/**
	 * Portal path the sidebar links to, e.g. `/products`.
	 */
	public function nav_path(): string;

	/**
	 * Whether the module should appear in the sidebar.
	 */
	public function in_navigation(): bool;

	/**
	 * Register the module's REST controllers.
	 *
	 * @param RestServer $server REST server.
	 */
	public function register_rest( RestServer $server ): void;

	/**
	 * Hook into WordPress. Called once, during boot, for enabled modules only.
	 */
	public function boot(): void;
}
