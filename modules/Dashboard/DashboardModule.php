<?php
/**
 * Dashboard module.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Dashboard;

use Kanzoo\StoreManager\Modules\AbstractModule;
use Kanzoo\StoreManager\Rest\RestServer;

defined( 'ABSPATH' ) || exit;

/**
 * The portal's landing screen.
 *
 * Not optional: a portal without a home screen has nowhere to land after
 * signing in.
 */
final class DashboardModule extends AbstractModule {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'dashboard';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Dashboard', 'kanzoo-store-manager' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'dashboard';
	}

	/**
	 * {@inheritDoc}
	 */
	public function capability(): string {
		return 'dashboard.view';
	}

	/**
	 * {@inheritDoc}
	 */
	public function position(): int {
		return 10;
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_optional(): bool {
		return false;
	}

	/**
	 * The dashboard is reached at the portal root.
	 *
	 * {@inheritDoc}
	 */
	public function nav_path(): string {
		return '/';
	}

	/**
	 * Register the dashboard endpoint.
	 *
	 * @param RestServer $server REST server.
	 */
	public function register_rest( RestServer $server ): void {
		$server->add( new DashboardController( new DashboardService() ) );
	}
}
