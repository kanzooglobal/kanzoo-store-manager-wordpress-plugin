<?php
/**
 * Customers module.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Customers;

use Kanzoo\StoreManager\Modules\AbstractModule;
use Kanzoo\StoreManager\Modules\Orders\OrderPresenter;
use Kanzoo\StoreManager\Rest\RestServer;

defined( 'ABSPATH' ) || exit;

/**
 * Customers: who has bought, how often, and what they ordered.
 */
final class CustomersModule extends AbstractModule {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'customers';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Customers', 'kanzoo-store-manager' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'users';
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
		return 45;
	}

	/**
	 * Register the customer endpoints.
	 *
	 * @param RestServer $server REST server.
	 */
	public function register_rest( RestServer $server ): void {
		$server->add(
			new CustomersController(
				new CustomerQuery( new CustomerPresenter( new OrderPresenter() ) )
			)
		);
	}
}
