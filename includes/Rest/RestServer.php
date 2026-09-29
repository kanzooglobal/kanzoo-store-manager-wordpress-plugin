<?php
/**
 * REST route registration.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Rest;

use Kanzoo\StoreManager\Diagnostics\FieldCheckController;
use Kanzoo\StoreManager\Media\MediaController;
use Kanzoo\StoreManager\Media\MediaLibrary;
use Kanzoo\StoreManager\Media\MediaPresenter;
use Kanzoo\StoreManager\Media\MediaUploader;
use Kanzoo\StoreManager\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Collects the plugin's REST controllers and registers their routes.
 *
 * The plugin uses its own namespace rather than `wc/v3`: `wc/v3` is built for
 * external integrations authenticated with a consumer key, returns payloads far
 * larger than a table row needs, and has no notion of "the subset of custom
 * fields an administrator approved". A purpose-built namespace gives exact
 * control over payload size, per-action capability checks and a stable contract
 * for a future mobile client.
 */
final class RestServer {

	/**
	 * Version 1 namespace.
	 */
	public const NAMESPACE_V1 = 'kanzoo-store-manager/v1';

	/**
	 * Plugin container.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * Registered controllers.
	 *
	 * @var array<int, ControllerInterface>
	 */
	private array $controllers = array();

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin container.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Register hooks.
	 */
	public function boot(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Add a controller.
	 *
	 * @param ControllerInterface $controller Controller instance.
	 */
	public function add( ControllerInterface $controller ): void {
		$this->controllers[] = $controller;
	}

	/**
	 * Register every controller's routes.
	 */
	public function register_routes(): void {
		$this->controllers = array();

		$this->add( new SessionController() );

		/*
		 * Media is registered here rather than by a module because it is not a
		 * section of the portal: it has no screen of its own and no navigation
		 * entry. It is the image picker that products use today and variations
		 * will use next, so it belongs with the foundation.
		 */
		$media_presenter = new MediaPresenter();

		$this->add(
			new MediaController(
				new MediaLibrary( $media_presenter ),
				new MediaUploader( $media_presenter )
			)
		);

		// The administrator's field check, asked from the Diagnostics tab.
		$this->add( new FieldCheckController() );

		foreach ( $this->plugin->modules()->enabled() as $module ) {
			$module->register_rest( $this );
		}

		/**
		 * Fires so integrations can add their own controllers to the namespace.
		 *
		 * @param RestServer $server REST server.
		 */
		do_action( 'kanzoo_store_manager_register_rest_controllers', $this );

		foreach ( $this->controllers as $controller ) {
			$controller->register_routes();
		}
	}
}
