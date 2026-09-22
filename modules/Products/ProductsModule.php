<?php
/**
 * Products module.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Products;

use Kanzoo\StoreManager\Fields\FieldValues;
use Kanzoo\StoreManager\Modules\AbstractModule;
use Kanzoo\StoreManager\Plugin;
use Kanzoo\StoreManager\Rest\RestServer;

defined( 'ABSPATH' ) || exit;

/**
 * The catalogue: listing, creating and editing products.
 */
final class ProductsModule extends AbstractModule {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'products';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Products', 'kanzoo-store-manager' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'products';
	}

	/**
	 * {@inheritDoc}
	 */
	public function capability(): string {
		return 'products.read';
	}

	/**
	 * {@inheritDoc}
	 */
	public function position(): int {
		return 20;
	}

	/**
	 * Register the products endpoints.
	 *
	 * @param RestServer $server REST server.
	 */
	public function register_rest( RestServer $server ): void {
		$presenter = new ProductPresenter();

		$fields     = new FieldValues( Plugin::instance()->fields() );
		$attributes = new AttributePresenter();

		$server->add(
			new ProductsController(
				new ProductQuery( $presenter ),
				new ProductWriter(),
				new ProductOptions( $presenter, $attributes ),
				$presenter,
				$fields,
				$attributes
			)
		);

		$server->add(
			new VariationsController(
				$attributes,
				new AttributeWriter(),
				new VariationPresenter(),
				new VariationWriter(),
				$fields
			)
		);
	}
}
