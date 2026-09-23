<?php
/**
 * Administrator notices.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Admin;

use Kanzoo\StoreManager\Fields\FieldApprovals;
use Kanzoo\StoreManager\Plugin;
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
		$this->maybe_prompt_field_review();
	}

	/**
	 * Say when fields found in ACF are waiting for somebody to review them.
	 *
	 * Nothing ACF holds is shown in the portal until an administrator switches
	 * it on, which is the safe default and also an invisible one: a site that
	 * upgrades, or a developer who adds a field, would otherwise see those
	 * fields simply not appear and have no idea why. This says so, and where.
	 */
	private function maybe_prompt_field_review(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading the tab only decides whether to repeat what the screen already shows.
		if ( isset( $_GET['page'], $_GET['tab'] ) && SettingsPage::SLUG === sanitize_key( wp_unslash( $_GET['page'] ) ) && 'fields' === sanitize_key( wp_unslash( $_GET['tab'] ) ) ) {
			return;
		}

		$approvals = FieldApprovals::all();
		$waiting   = 0;

		foreach ( Plugin::instance()->fields()->discovered() as $groups ) {
			foreach ( (array) $groups as $group ) {
				foreach ( (array) ( $group['fields'] ?? array() ) as $field ) {
					if ( ! empty( $field['supported'] ) && ! isset( $approvals[ (string) ( $field['id'] ?? '' ) ] ) ) {
						++$waiting;
					}
				}
			}
		}

		if ( 0 === $waiting ) {
			return;
		}

		$this->notice(
			'info',
			sprintf(
				/* translators: %s: number of fields waiting for review. */
				_n(
					'%s product field from Advanced Custom Fields is waiting for review. Store Manager shows none of these fields to your team until you switch them on.',
					'%s product fields from Advanced Custom Fields are waiting for review. Store Manager shows none of these fields to your team until you switch them on.',
					$waiting,
					'kanzoo-store-manager'
				),
				number_format_i18n( $waiting )
			),
			admin_url( 'admin.php?page=' . SettingsPage::SLUG . '&tab=fields' ),
			__( 'Review fields', 'kanzoo-store-manager' )
		);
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
	 * @param string $type       Notice type: `info`, `warning` or `error`.
	 * @param string $message    Message text.
	 * @param string $link       Where the notice sends you, or '' for the settings.
	 * @param string $link_label What the link says, or '' for the default.
	 */
	private function notice( string $type, string $message, string $link = '', string $link_label = '' ): void {
		printf(
			'<div class="notice notice-%1$s"><p><strong>%2$s</strong> %3$s</p><p><a href="%4$s">%5$s</a></p></div>',
			esc_attr( $type ),
			esc_html__( 'Store Manager:', 'kanzoo-store-manager' ),
			esc_html( $message ),
			esc_url( '' !== $link ? $link : admin_url( 'admin.php?page=' . SettingsPage::SLUG ) ),
			esc_html( '' !== $link_label ? $link_label : __( 'Open Store Manager settings', 'kanzoo-store-manager' ) )
		);
	}
}
