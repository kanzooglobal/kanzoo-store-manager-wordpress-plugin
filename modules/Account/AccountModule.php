<?php
/**
 * Account module.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Account;

use Kanzoo\StoreManager\Modules\AbstractModule;
use Kanzoo\StoreManager\Rest\RestServer;

defined( 'ABSPATH' ) || exit;

/**
 * The signed-in user's own profile.
 *
 * Not optional and not in the main navigation: it is reached from the account
 * menu in the top bar, and every portal user needs it.
 */
final class AccountModule extends AbstractModule {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'account';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Account', 'kanzoo-store-manager' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'user';
	}

	/**
	 * {@inheritDoc}
	 */
	public function capability(): string {
		return 'account.view';
	}

	/**
	 * {@inheritDoc}
	 */
	public function position(): int {
		return 900;
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_optional(): bool {
		return false;
	}

	/**
	 * {@inheritDoc}
	 */
	public function in_navigation(): bool {
		return false;
	}

	/**
	 * Register the account endpoints.
	 *
	 * @param RestServer $server REST server.
	 */
	public function register_rest( RestServer $server ): void {
		$server->add( new AccountController( new AccountService() ) );
	}
}
