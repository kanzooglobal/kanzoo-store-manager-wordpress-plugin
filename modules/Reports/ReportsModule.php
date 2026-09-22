<?php
/**
 * Reports module.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Reports;

use Kanzoo\StoreManager\Modules\AbstractModule;
use Kanzoo\StoreManager\Rest\RestServer;

defined( 'ABSPATH' ) || exit;

/**
 * Reports: how the store is trading.
 */
final class ReportsModule extends AbstractModule {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'reports';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Reports', 'kanzoo-store-manager' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'reports';
	}

	/**
	 * {@inheritDoc}
	 */
	public function capability(): string {
		return 'reports.view';
	}

	/**
	 * {@inheritDoc}
	 */
	public function position(): int {
		return 60;
	}

	/**
	 * Register the reporting endpoints.
	 *
	 * @param RestServer $server REST server.
	 */
	public function register_rest( RestServer $server ): void {
		$server->add( new ReportsController( new ReportsQuery(), new ReportsPresenter() ) );
	}
}
