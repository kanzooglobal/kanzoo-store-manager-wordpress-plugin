<?php
/**
 * Account endpoints.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Account;

use Kanzoo\StoreManager\Rest\AbstractController;

defined( 'ABSPATH' ) || exit;

/**
 * Serves and updates the signed-in user's own profile.
 */
final class AccountController extends AbstractController {

	/**
	 * Account service.
	 *
	 * @var AccountService
	 */
	private AccountService $service;

	/**
	 * Constructor.
	 *
	 * @param AccountService $service Account service.
	 */
	public function __construct( AccountService $service ) {
		$this->service = $service;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace(),
			'/profile',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_profile' ),
					'permission_callback' => $this->permission_for( 'account.view' ),
				),
				array(
					'methods'             => 'PATCH, PUT, POST',
					'callback'            => array( $this, 'update_profile' ),
					'permission_callback' => $this->permission_for( 'account.edit' ),
					'args'                => array(
						'firstName'       => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'lastName'        => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'displayName'     => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'email'           => array(
							'type'              => 'string',
							'format'            => 'email',
							'sanitize_callback' => 'sanitize_email',
						),
						'currentPassword' => array(
							'type' => 'string',
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace(),
			'/profile/password',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'change_password' ),
					'permission_callback' => $this->permission_for( 'account.edit' ),
					'args'                => array(
						'currentPassword' => array(
							'type'     => 'string',
							'required' => true,
						),
						'newPassword'     => array(
							'type'     => 'string',
							'required' => true,
						),
					),
				),
			)
		);
	}

	/**
	 * Return the current user's profile.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_profile(): \WP_REST_Response {
		return $this->respond( $this->service->profile() );
	}

	/**
	 * Update the current user's profile.
	 *
	 * Only keys the client actually submitted are applied, so a partial form
	 * submission never blanks a field it did not include.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_profile( \WP_REST_Request $request ) {
		$submitted = $request->get_json_params();

		if ( ! is_array( $submitted ) ) {
			$submitted = (array) $request->get_body_params();
		}

		$values   = array();
		$editable = array( 'firstName', 'lastName', 'displayName', 'email', 'currentPassword' );

		foreach ( $editable as $key ) {
			if ( array_key_exists( $key, $submitted ) ) {
				$values[ $key ] = $request->get_param( $key );
			}
		}

		try {
			$result = $this->service->update_profile( $values );
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Failed to update a profile', array( 'user_id' => get_current_user_id() ) );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $this->respond( $result );
	}

	/**
	 * Change the current user's password.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function change_password( \WP_REST_Request $request ) {
		/*
		 * Read exactly as sent. The REST server has already unslashed request
		 * parameters, so unslashing again here would silently strip backslashes
		 * out of a real password and break the current-password check for
		 * anyone whose password contains one.
		 */
		$current     = (string) $request->get_param( 'currentPassword' );
		$replacement = (string) $request->get_param( 'newPassword' );

		try {
			$result = $this->service->change_password( $current, $replacement );
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Failed to change a password', array( 'user_id' => get_current_user_id() ) );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $this->respond( $result );
	}
}
