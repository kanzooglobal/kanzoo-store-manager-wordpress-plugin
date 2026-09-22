<?php
/**
 * Coupons module.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Coupons;

use Kanzoo\StoreManager\Modules\AbstractModule;
use Kanzoo\StoreManager\Rest\RestServer;

defined( 'ABSPATH' ) || exit;

/**
 * Coupons: the discount codes customers type at checkout.
 */
final class CouponsModule extends AbstractModule {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'coupons';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Coupons', 'kanzoo-store-manager' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'coupons';
	}

	/**
	 * {@inheritDoc}
	 */
	public function capability(): string {
		return 'coupons.read';
	}

	/**
	 * {@inheritDoc}
	 */
	public function position(): int {
		return 50;
	}

	/**
	 * Register the coupon endpoints.
	 *
	 * @param RestServer $server REST server.
	 */
	public function register_rest( RestServer $server ): void {
		$presenter = new CouponPresenter();

		$server->add(
			new CouponsController(
				new CouponQuery( $presenter ),
				new CouponWriter(),
				$presenter
			)
		);
	}
}
