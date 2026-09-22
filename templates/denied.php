<?php
/**
 * Shown to a signed-in user who may not open the portal.
 *
 * Deliberately plain and free of detail: it does not say which capability is
 * missing, which roles are allowed or whether the portal exists at all beyond
 * this address. A user who should not be here learns nothing from it.
 *
 * @package Kanzoo\StoreManager
 *
 * @var array<string, mixed> $branding Branding data.
 * @var \WP_User             $user     Current user.
 */

declare( strict_types = 1 );

use Kanzoo\StoreManager\Assets;
use Kanzoo\StoreManager\Plugin;

defined( 'ABSPATH' ) || exit;

$kzsm_title   = (string) ( $branding['portalTitle'] ?? __( 'Store Manager', 'kanzoo-store-manager' ) );
$kzsm_support = isset( $branding['support'] ) && is_array( $branding['support'] ) ? $branding['support'] : null;
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?> class="kzsm-html">
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<meta name="color-scheme" content="light dark">
	<title><?php echo esc_html( $kzsm_title ); ?></title>
	<?php Assets::print_head( Plugin::instance()->branding() ); ?>
</head>
<body class="kzsm-body kzsm-body--centered">
	<main class="kzsm-standalone" id="kzsm-main">
		<div class="kzsm-standalone__card">
			<svg class="kzsm-standalone__icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
				<rect x="4" y="10.5" width="16" height="10" rx="2"></rect>
				<path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"></path>
			</svg>
			<h1><?php esc_html_e( 'You do not have access to this area', 'kanzoo-store-manager' ); ?></h1>
			<p>
				<?php
				printf(
					/* translators: %s: the signed-in user's display name. */
					esc_html__( 'You are signed in as %s, and this account is not set up to manage the store. If you think that is wrong, please ask the site owner to give you access.', 'kanzoo-store-manager' ),
					'<strong>' . esc_html( $user->display_name ) . '</strong>'
				);
				?>
			</p>
			<div class="kzsm-standalone__actions">
				<a class="kzsm-button kzsm-button--primary" href="<?php echo esc_url( home_url( '/' ) ); ?>">
					<?php esc_html_e( 'Go to the store', 'kanzoo-store-manager' ); ?>
				</a>
				<a class="kzsm-button kzsm-button--ghost" href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>">
					<?php esc_html_e( 'Sign out', 'kanzoo-store-manager' ); ?>
				</a>
			</div>

			<?php if ( null !== $kzsm_support ) : ?>
				<?php /* Somewhere to go from a dead end. It still says nothing about what is missing. */ ?>
				<p class="kzsm-standalone__help">
					<a href="<?php echo esc_url( (string) $kzsm_support['url'] ); ?>"><?php echo esc_html( (string) $kzsm_support['label'] ); ?></a>
				</p>
			<?php endif; ?>
		</div>
	</main>
</body>
</html>
