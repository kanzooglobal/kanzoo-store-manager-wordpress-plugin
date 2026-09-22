<?php
/**
 * Dashboard endpoint.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Dashboard;

use Kanzoo\StoreManager\Rest\AbstractController;

defined( 'ABSPATH' ) || exit;

/**
 * Serves the store snapshot.
 */
final class DashboardController extends AbstractController {

	/**
	 * Dashboard data service.
	 *
	 * @var DashboardService
	 */
	private DashboardService $service;

	/**
	 * Constructor.
	 *
	 * @param DashboardService $service Data service.
	 */
	public function __construct( DashboardService $service ) {
		$this->service = $service;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace(),
			'/dashboard',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_dashboard' ),
					'permission_callback' => $this->permission_for( 'dashboard.view' ),
					'args'                => array(
						'alerts' => array(
							'type'              => 'integer',
							'default'           => 5,
							'minimum'           => 1,
							'maximum'           => 20,
							'sanitize_callback' => 'absint',
						),
						'orders' => array(
							'type'              => 'integer',
							'default'           => 5,
							'minimum'           => 1,
							'maximum'           => 20,
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);
	}

	/**
	 * Return the store snapshot.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_dashboard( \WP_REST_Request $request ) {
		try {
			$snapshot = $this->service->snapshot(
				(int) $request->get_param( 'alerts' ),
				(int) $request->get_param( 'orders' )
			);
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Failed to build the dashboard snapshot' );
		}

		return $this->respond( $snapshot, array( 'generatedAt' => gmdate( 'c' ) ) );
	}
}
