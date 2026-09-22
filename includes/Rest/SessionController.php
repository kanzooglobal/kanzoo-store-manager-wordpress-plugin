<?php
/**
 * Session endpoint.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Rest;

use Kanzoo\StoreManager\Permissions;
use Kanzoo\StoreManager\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Lets the running application refresh who it thinks the user is.
 *
 * The shell is bootstrapped from the rendered document, but branding, module
 * availability and capabilities can change while a tab is open. This endpoint
 * is how the application picks that up without a reload.
 */
final class SessionController extends AbstractController {

	/**
	 * {@inheritDoc}
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace(),
			'/session',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_session' ),
					'permission_callback' => $this->permission_for( 'dashboard.view' ),
				),
			)
		);
	}

	/**
	 * Return the current session.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_session(): \WP_REST_Response {
		$plugin = Plugin::instance();
		$user   = wp_get_current_user();

		return $this->respond(
			array(
				'branding'     => $plugin->branding()->to_array(),
				'navigation'   => $plugin->modules()->navigation(),
				'capabilities' => Permissions::snapshot(),
				'user'         => array(
					'id'          => (int) $user->ID,
					'displayName' => $user->display_name,
					'firstName'   => $user->first_name,
					'email'       => $user->user_email,
					'avatar'      => get_avatar_url( $user->ID, array( 'size' => 96 ) ),
					'isAdmin'     => Permissions::is_administrator(),
				),
			)
		);
	}
}
