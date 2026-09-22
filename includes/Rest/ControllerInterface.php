<?php
/**
 * REST controller contract.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * A controller registers its own routes inside the plugin's namespace.
 */
interface ControllerInterface {

	/**
	 * Register routes with the REST API.
	 */
	public function register_routes(): void;
}
