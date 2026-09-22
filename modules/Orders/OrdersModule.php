<?php
/**
 * Orders module.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Orders;

use Kanzoo\StoreManager\Modules\AbstractModule;
use Kanzoo\StoreManager\Rest\RestServer;

defined( 'ABSPATH' ) || exit;

/**
 * Orders: what has been bought, and moving each one along.
 */
final class OrdersModule extends AbstractModule {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'orders';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Orders', 'kanzoo-store-manager' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'orders';
	}

	/**
	 * {@inheritDoc}
	 */
	public function capability(): string {
		return 'orders.read';
	}

	/**
	 * {@inheritDoc}
	 */
	public function position(): int {
		return 40;
	}

	/**
	 * Register the order endpoints.
	 *
	 * @param RestServer $server REST server.
	 */
	public function register_rest( RestServer $server ): void {
		$presenter = new OrderPresenter();

		$server->add(
			new OrdersController(
				new OrderQuery( $presenter ),
				new OrderWriter(),
				$presenter
			)
		);
	}
}
