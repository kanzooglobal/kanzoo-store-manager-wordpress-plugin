<?php
/**
 * Inventory module.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Inventory;

use Kanzoo\StoreManager\Modules\AbstractModule;
use Kanzoo\StoreManager\Rest\RestServer;

defined( 'ABSPATH' ) || exit;

/**
 * Stock: what is running low, what has sold out, and correcting the numbers.
 */
final class InventoryModule extends AbstractModule {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'inventory';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Inventory', 'kanzoo-store-manager' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'inventory';
	}

	/**
	 * {@inheritDoc}
	 */
	public function capability(): string {
		return 'inventory.read';
	}

	/**
	 * {@inheritDoc}
	 */
	public function position(): int {
		return 30;
	}

	/**
	 * Register the inventory endpoints.
	 *
	 * @param RestServer $server REST server.
	 */
	public function register_rest( RestServer $server ): void {
		$presenter = new InventoryPresenter();

		$server->add(
			new InventoryController(
				new InventoryQuery( $presenter ),
				new InventoryWriter(),
				$presenter
			)
		);
	}
}
