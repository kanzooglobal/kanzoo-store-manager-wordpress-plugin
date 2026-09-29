<?php
/**
 * The field check, for the Diagnostics tab.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Diagnostics;

use Kanzoo\StoreManager\Plugin;
use Kanzoo\StoreManager\Rest\AbstractController;

defined( 'ABSPATH' ) || exit;

/**
 * Answers "why is this field not on this product?" for an administrator.
 *
 * A REST route rather than part of the settings page, because the answer has
 * to come from where the portal runs: outside wp-admin, where a field group
 * registered only for the admin does not exist. Asked from inside wp-admin,
 * such a group would look present and the check would say all is well.
 */
final class FieldCheckController extends AbstractController {

	/**
	 * {@inheritDoc}
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace(),
			'/diagnostics/fields/(?P<id>[\d]+)',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'check' ),
					// Administrators only, as for the settings screen it serves.
					'permission_callback' => $this->permission_for_object( 'settings.manage' ),
					'args'                => array(
						'id' => array(
							'type'     => 'integer',
							'required' => true,
						),
					),
				),
			)
		);
	}

	/**
	 * Check one product or variation.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function check( \WP_REST_Request $request ) {
		$id      = (int) $request['id'];
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;

		if ( ! $product instanceof \WC_Product ) {
			return $this->error( 'kzsm_not_found', __( 'There is no product or variation with that number.', 'kanzoo-store-manager' ), 404 );
		}

		// Settings rights are not rights over every object: ask about this one too.
		if ( ! current_user_can( 'edit_post', $id ) ) {
			return $this->error( 'kzsm_forbidden', __( 'You do not have permission to do that.', 'kanzoo-store-manager' ), 403 );
		}

		$report = ( new FieldCheck( Plugin::instance()->fields() ) )->run( $id );

		return null === $report
			? $this->error( 'kzsm_not_found', __( 'There is no product or variation with that number.', 'kanzoo-store-manager' ), 404 )
			: $this->respond( $report );
	}
}
