<?php
/**
 * Environment requirement checks.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager;

defined( 'ABSPATH' ) || exit;

/**
 * Verifies PHP, WordPress and WooCommerce versions before the plugin boots.
 *
 * Failing here produces an admin notice. It never produces a fatal error, and it
 * never deactivates the plugin behind the site owner's back — a site that is
 * temporarily missing WooCommerce (during an update, for instance) should
 * recover on its own.
 */
final class Requirements {

	/**
	 * Ids of the requirements that are not met.
	 *
	 * Ids, not messages. Requirements are checked on `plugins_loaded`, which is
	 * before `init`, and WordPress 6.7 and newer report a text domain loaded
	 * that early as a developer mistake — in a notice the site owner sees. So
	 * the wording is worked out when the notice is drawn instead, by which time
	 * translations are loaded. This matters precisely on a site that has just
	 * installed the plugin and not yet activated WooCommerce, which is the one
	 * case these messages exist for.
	 *
	 * @var array<int, string>
	 */
	private array $failures = array();

	/**
	 * Whether every requirement is satisfied.
	 */
	public function are_met(): bool {
		$this->failures = array();

		if ( version_compare( PHP_VERSION, KZSM_MIN_PHP, '<' ) ) {
			$this->failures[] = 'php';
		}

		if ( version_compare( (string) get_bloginfo( 'version' ), KZSM_MIN_WP, '<' ) ) {
			$this->failures[] = 'wp';
		}

		if ( ! self::woocommerce_is_active() ) {
			$this->failures[] = 'wc_missing';
		} elseif ( version_compare( self::woocommerce_version(), KZSM_MIN_WC, '<' ) ) {
			$this->failures[] = 'wc_version';
		}

		return array() === $this->failures;
	}

	/**
	 * Show the unmet requirements to users who can act on them.
	 */
	public function register_notices(): void {
		$failures = $this->failures;

		add_action(
			'admin_notices',
			static function () use ( $failures ) {
				if ( ! current_user_can( 'activate_plugins' ) ) {
					return;
				}

				foreach ( self::describe( $failures ) as $message ) {
					printf(
						'<div class="notice notice-error"><p><strong>%s</strong> %s</p></div>',
						esc_html__( 'Kanzoo Store Manager is inactive.', 'kanzoo-store-manager' ),
						esc_html( $message )
					);
				}
			}
		);
	}

	/**
	 * Put the unmet requirements into words.
	 *
	 * Called from the `admin_notices` callback and nowhere else, so that no
	 * translation is requested before WordPress is ready to provide one.
	 *
	 * @param array<int, string> $failures Unmet requirement ids.
	 *
	 * @return array<int, string>
	 */
	private static function describe( array $failures ): array {
		$messages = array();

		foreach ( $failures as $failure ) {
			switch ( $failure ) {
				case 'php':
					$messages[] = sprintf(
						/* translators: 1: required PHP version, 2: current PHP version. */
						__( 'Kanzoo Store Manager requires PHP %1$s or newer. This site is running PHP %2$s.', 'kanzoo-store-manager' ),
						KZSM_MIN_PHP,
						PHP_VERSION
					);
					break;
				case 'wp':
					$messages[] = sprintf(
						/* translators: 1: required WordPress version, 2: current WordPress version. */
						__( 'Kanzoo Store Manager requires WordPress %1$s or newer. This site is running WordPress %2$s.', 'kanzoo-store-manager' ),
						KZSM_MIN_WP,
						get_bloginfo( 'version' )
					);
					break;
				case 'wc_missing':
					$messages[] = __( 'Kanzoo Store Manager requires WooCommerce to be installed and active.', 'kanzoo-store-manager' );
					break;
				case 'wc_version':
					$messages[] = sprintf(
						/* translators: 1: required WooCommerce version, 2: current WooCommerce version. */
						__( 'Kanzoo Store Manager requires WooCommerce %1$s or newer. This site is running WooCommerce %2$s.', 'kanzoo-store-manager' ),
						KZSM_MIN_WC,
						self::woocommerce_version()
					);
					break;
			}
		}

		return $messages;
	}

	/**
	 * Whether WooCommerce is loaded.
	 */
	public static function woocommerce_is_active(): bool {
		return class_exists( 'WooCommerce' ) && function_exists( 'WC' );
	}

	/**
	 * The active WooCommerce version, or '0' when WooCommerce is absent.
	 */
	public static function woocommerce_version(): string {
		if ( defined( 'WC_VERSION' ) ) {
			return (string) constant( 'WC_VERSION' );
		}

		return '0';
	}
}
