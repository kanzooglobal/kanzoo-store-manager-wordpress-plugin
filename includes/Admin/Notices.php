<?php
/**
 * Administrator notices.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Admin;

use Kanzoo\StoreManager\Router;
use Kanzoo\StoreManager\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Warns administrators about configuration that would break the portal.
 *
 * Notices appear only on the screens where an administrator can act on them,
 * because a warning on every screen is a warning nobody reads.
 */
final class Notices {

	/**
	 * Register hooks.
	 */
	public function boot(): void {
		add_action( 'admin_notices', array( $this, 'render' ) );
	}

	/**
	 * Render any applicable notices.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) || ! $this->is_relevant_screen() ) {
			return;
		}

		if ( ! Settings::get( 'enabled', true ) ) {
			$this->notice(
				'info',
				__( 'The Store Manager portal is switched off. Store managers cannot open it and its endpoints refuse access.', 'kanzoo-store-manager' )
			);

			return;
		}

		$this->maybe_warn_about_slug_conflict();
	}

	/**
	 * Warn when a page or post already occupies the portal address.
	 */
	private function maybe_warn_about_slug_conflict(): void {
		$base     = Router::route_base();
		$conflict = get_page_by_path( $base, OBJECT, array( 'page', 'post' ) );

		if ( ! $conflict instanceof \WP_Post ) {
			return;
		}

		$this->notice(
			'warning',
			sprintf(
				/* translators: 1: conflicting content title, 2: portal address. */
				__( 'The page "%1$s" uses the same address as the Store Manager portal (%2$s). The portal takes priority, so that page is currently unreachable. Change the portal address or the page address to fix it.', 'kanzoo-store-manager' ),
				$conflict->post_title,
				Router::portal_url( '/' )
			)
		);
	}

	/**
	 * Whether the current screen is one where these notices belong.
	 */
	private function is_relevant_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen instanceof \WP_Screen ) {
			return false;
		}

		if ( in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) ) {
			return true;
		}

		return false !== strpos( (string) $screen->id, SettingsPage::SLUG );
	}

	/**
	 * Print one notice.
	 *
	 * @param string $type    Notice type: `info`, `warning` or `error`.
	 * @param string $message Message text.
	 */
	private function notice( string $type, string $message ): void {
		printf(
			'<div class="notice notice-%1$s"><p><strong>%2$s</strong> %3$s</p><p><a href="%4$s">%5$s</a></p></div>',
			esc_attr( $type ),
			esc_html__( 'Store Manager:', 'kanzoo-store-manager' ),
			esc_html( $message ),
			esc_url( admin_url( 'admin.php?page=' . SettingsPage::SLUG ) ),
			esc_html__( 'Open Store Manager settings', 'kanzoo-store-manager' )
		);
	}
}
