<?php
/**
 * Account profile reads and writes.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Account;

use Kanzoo\StoreManager\Permissions;

defined( 'ABSPATH' ) || exit;

/**
 * Lets a store manager maintain their own profile from the portal.
 *
 * Scope is deliberately narrow. A user can change their name, their email and
 * their password, and nothing else. Roles, capabilities and usernames are not
 * writable here at all, so this endpoint cannot become a privilege escalation
 * path however it is called.
 */
final class AccountService {

	/**
	 * Failed password attempts allowed before the endpoint locks out.
	 */
	private const MAX_PASSWORD_ATTEMPTS = 5;

	/**
	 * How long a lockout lasts, in seconds.
	 */
	private const LOCKOUT_SECONDS = 900;

	/**
	 * The current user's profile.
	 *
	 * @return array<string, mixed>
	 */
	public function profile(): array {
		$user = wp_get_current_user();

		return array(
			'id'          => (int) $user->ID,
			'username'    => $user->user_login,
			'firstName'   => $user->first_name,
			'lastName'    => $user->last_name,
			'displayName' => $user->display_name,
			'email'       => $user->user_email,
			'avatar'      => get_avatar_url( $user->ID, array( 'size' => 160 ) ),
			'roleLabel'   => $this->role_label( $user ),
			'isAdmin'     => Permissions::is_administrator(),
		);
	}

	/**
	 * Update the current user's name and email.
	 *
	 * @param array<string, mixed> $values Sanitised values keyed by field.
	 *
	 * @return array<string, mixed>|\WP_Error Updated profile, or field errors.
	 */
	public function update_profile( array $values ) {
		$user   = wp_get_current_user();
		$errors = array();
		$update = array( 'ID' => $user->ID );

		if ( array_key_exists( 'firstName', $values ) ) {
			$update['first_name'] = sanitize_text_field( (string) $values['firstName'] );
		}

		if ( array_key_exists( 'lastName', $values ) ) {
			$update['last_name'] = sanitize_text_field( (string) $values['lastName'] );
		}

		if ( array_key_exists( 'displayName', $values ) ) {
			$display = sanitize_text_field( (string) $values['displayName'] );

			if ( '' === trim( $display ) ) {
				$errors['displayName'] = __( 'Please enter a display name.', 'kanzoo-store-manager' );
			} else {
				$update['display_name'] = $display;
			}
		}

		if ( array_key_exists( 'email', $values ) ) {
			$email = sanitize_email( (string) $values['email'] );

			if ( ! is_email( $email ) ) {
				$errors['email'] = __( 'Please enter a valid email address.', 'kanzoo-store-manager' );
			} else {
				$owner = email_exists( $email );

				if ( $owner && (int) $owner !== (int) $user->ID ) {
					$errors['email'] = __( 'That email address is already in use on this site.', 'kanzoo-store-manager' );
				} elseif ( strtolower( $email ) !== strtolower( $user->user_email ) ) {
					$password = isset( $values['currentPassword'] ) ? (string) $values['currentPassword'] : '';

					if ( ! $this->password_is_correct( $user, $password ) ) {
						$errors['currentPassword'] = __( 'Please enter your current password to change your email address.', 'kanzoo-store-manager' );
					} else {
						$update['user_email'] = $email;
					}
				}
			}
		}

		if ( array() !== $errors ) {
			return new \WP_Error(
				'kzsm_invalid_profile',
				__( 'Please check the highlighted fields and try again.', 'kanzoo-store-manager' ),
				array(
					'status' => 422,
					'fields' => $errors,
				)
			);
		}

		if ( count( $update ) === 1 ) {
			return $this->profile();
		}

		$result = wp_update_user( $update );

		if ( is_wp_error( $result ) ) {
			return new \WP_Error(
				'kzsm_profile_not_saved',
				__( 'We could not save your details. Please try again.', 'kanzoo-store-manager' ),
				array( 'status' => 400 )
			);
		}

		return $this->profile();
	}

	/**
	 * Change the current user's password.
	 *
	 * @param string $current     The user's existing password.
	 * @param string $replacement The new password.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public function change_password( string $current, string $replacement ) {
		$user = wp_get_current_user();

		if ( $this->is_locked_out( $user->ID ) ) {
			return new \WP_Error(
				'kzsm_too_many_attempts',
				__( 'Too many incorrect attempts. Please wait a few minutes and try again.', 'kanzoo-store-manager' ),
				array( 'status' => 429 )
			);
		}

		if ( ! $this->password_is_correct( $user, $current ) ) {
			$this->record_failed_attempt( $user->ID );

			return new \WP_Error(
				'kzsm_invalid_password',
				__( 'Please check the highlighted fields and try again.', 'kanzoo-store-manager' ),
				array(
					'status' => 422,
					'fields' => array( 'currentPassword' => __( 'That is not your current password.', 'kanzoo-store-manager' ) ),
				)
			);
		}

		$errors = array();

		if ( strlen( $replacement ) < 12 ) {
			$errors['newPassword'] = __( 'Please use at least 12 characters.', 'kanzoo-store-manager' );
		} elseif ( $replacement === $current ) {
			$errors['newPassword'] = __( 'Please choose a password you have not used here before.', 'kanzoo-store-manager' );
		} elseif ( false !== strpos( $replacement, '\\' ) ) {
			// WordPress strips backslashes from passwords on submission, which
			// silently produces a password the user cannot type back in.
			$errors['newPassword'] = __( 'Please choose a password without backslashes.', 'kanzoo-store-manager' );
		}

		if ( array() !== $errors ) {
			return new \WP_Error(
				'kzsm_invalid_password',
				__( 'Please check the highlighted fields and try again.', 'kanzoo-store-manager' ),
				array(
					'status' => 422,
					'fields' => $errors,
				)
			);
		}

		$this->clear_failed_attempts( $user->ID );

		/*
		 * wp_update_user() re-issues the authentication cookie for the current
		 * user when their password changes, which invalidates the REST nonce
		 * the browser is holding. A fresh nonce is returned so the open tab
		 * keeps working instead of failing its next request.
		 */
		$result = wp_update_user(
			array(
				'ID'        => $user->ID,
				'user_pass' => $replacement,
			)
		);

		if ( is_wp_error( $result ) ) {
			return new \WP_Error(
				'kzsm_password_not_saved',
				__( 'We could not change your password. Please try again.', 'kanzoo-store-manager' ),
				array( 'status' => 400 )
			);
		}

		return array( 'nonce' => wp_create_nonce( 'wp_rest' ) );
	}

	/**
	 * Verify a plaintext password against a user's stored hash.
	 *
	 * @param \WP_User $user     User.
	 * @param string   $password Candidate password.
	 */
	private function password_is_correct( \WP_User $user, string $password ): bool {
		if ( '' === $password ) {
			return false;
		}

		return wp_check_password( $password, $user->user_pass, $user->ID );
	}

	/**
	 * Transient key holding a user's failed attempt count.
	 *
	 * @param int $user_id User id.
	 */
	private function attempts_key( int $user_id ): string {
		return 'kzsm_pw_attempts_' . $user_id;
	}

	/**
	 * Whether the user has exhausted their password attempts.
	 *
	 * @param int $user_id User id.
	 */
	private function is_locked_out( int $user_id ): bool {
		return (int) get_transient( $this->attempts_key( $user_id ) ) >= self::MAX_PASSWORD_ATTEMPTS;
	}

	/**
	 * Record an incorrect password attempt.
	 *
	 * @param int $user_id User id.
	 */
	private function record_failed_attempt( int $user_id ): void {
		$key      = $this->attempts_key( $user_id );
		$attempts = (int) get_transient( $key );

		set_transient( $key, $attempts + 1, self::LOCKOUT_SECONDS );
	}

	/**
	 * Reset the failed attempt counter.
	 *
	 * @param int $user_id User id.
	 */
	private function clear_failed_attempts( int $user_id ): void {
		delete_transient( $this->attempts_key( $user_id ) );
	}

	/**
	 * A readable label for the user's primary role.
	 *
	 * @param \WP_User $user User.
	 */
	private function role_label( \WP_User $user ): string {
		$roles = (array) $user->roles;

		if ( array() === $roles ) {
			return '';
		}

		$names = wp_roles()->get_names();
		$role  = (string) reset( $roles );

		return isset( $names[ $role ] ) ? translate_user_role( $names[ $role ] ) : '';
	}
}
