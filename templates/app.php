<?php
/**
 * The portal application shell.
 *
 * Rendered server-side so the navigation, branding and layout are present on
 * first paint, before the application script runs. The script takes over the
 * main region; the shell around it is real HTML either way.
 *
 * @package Kanzoo\StoreManager
 *
 * @var array<string, mixed> $branding  Branding data.
 * @var array<string, mixed> $bootstrap Bootstrap payload.
 * @var string               $path      Portal path being rendered.
 */

declare( strict_types = 1 );

use Kanzoo\StoreManager\Assets;
use Kanzoo\StoreManager\Plugin;
use Kanzoo\StoreManager\Router;

defined( 'ABSPATH' ) || exit;

$kzsm_nav       = isset( $bootstrap['navigation'] ) && is_array( $bootstrap['navigation'] ) ? $bootstrap['navigation'] : array();
$kzsm_user      = isset( $bootstrap['user'] ) && is_array( $bootstrap['user'] ) ? $bootstrap['user'] : array();
$kzsm_current   = '/' . ltrim( Router::normalize_path( (string) $path ), '/' );
$kzsm_title     = (string) ( $branding['portalTitle'] ?? __( 'Store Manager', 'kanzoo-store-manager' ) );
$kzsm_store     = (string) ( $branding['storeName'] ?? '' );
$kzsm_logo      = (string) ( $branding['logoUrl'] ?? '' );
$kzsm_dark_logo = (string) ( $branding['darkLogoUrl'] ?? '' );
$kzsm_icon      = (string) ( $branding['iconUrl'] ?? '' );
$kzsm_monogram  = (string) ( $branding['monogram'] ?? 'S' );
$kzsm_support   = isset( $branding['support'] ) && is_array( $branding['support'] ) ? $branding['support'] : null;
$kzsm_branding  = Plugin::instance()->branding();
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?> class="kzsm-html">
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
	<meta name="robots" content="noindex, nofollow">
	<meta name="color-scheme" content="light dark">
	<title><?php echo esc_html( $kzsm_title . ' — ' . $kzsm_store ); ?></title>
	<?php if ( '' !== $kzsm_icon ) : ?>
		<link rel="icon" href="<?php echo esc_url( $kzsm_icon ); ?>">
	<?php endif; ?>
	<?php Assets::print_head( $kzsm_branding ); ?>
</head>
<body class="kzsm-body">
	<a class="kzsm-skip-link" href="#kzsm-main"><?php esc_html_e( 'Skip to main content', 'kanzoo-store-manager' ); ?></a>

	<?php Assets::print_icon_sprite(); ?>

	<div class="kzsm-app" id="kzsm-app" data-path="<?php echo esc_attr( $kzsm_current ); ?>">

		<div class="kzsm-scrim" data-kzsm-scrim hidden></div>

		<aside class="kzsm-sidebar" id="kzsm-sidebar" aria-label="<?php esc_attr_e( 'Store sections', 'kanzoo-store-manager' ); ?>">
			<div class="kzsm-sidebar__brand">
				<a class="kzsm-brand" href="<?php echo esc_url( Router::portal_url( '/' ) ); ?>" data-kzsm-link>
					<?php if ( '' !== $kzsm_logo ) : ?>
						<img class="kzsm-brand__logo<?php echo '' !== $kzsm_dark_logo ? ' kzsm-brand__logo--light' : ''; ?>" src="<?php echo esc_url( $kzsm_logo ); ?>" alt="<?php echo esc_attr( $kzsm_store ); ?>">
						<?php if ( '' !== $kzsm_dark_logo ) : ?>
							<?php /* Both are in the document and the stylesheet shows one. A logo drawn for a light background disappears on a dark one, and which background a person is on is not known until the browser says. */ ?>
							<img class="kzsm-brand__logo kzsm-brand__logo--dark" src="<?php echo esc_url( $kzsm_dark_logo ); ?>" alt="" aria-hidden="true">
						<?php endif; ?>
					<?php else : ?>
						<span class="kzsm-brand__mark" aria-hidden="true"><?php echo esc_html( $kzsm_monogram ); ?></span>
					<?php endif; ?>
					<span class="kzsm-brand__text">
						<span class="kzsm-brand__store"><?php echo esc_html( $kzsm_store ); ?></span>
						<span class="kzsm-brand__portal"><?php echo esc_html( $kzsm_title ); ?></span>
					</span>
				</a>
				<button type="button" class="kzsm-icon-button kzsm-sidebar__close" data-kzsm-close-nav aria-label="<?php esc_attr_e( 'Close navigation', 'kanzoo-store-manager' ); ?>">
					<svg class="kzsm-icon" aria-hidden="true" focusable="false"><use href="#kzsm-icon-close"></use></svg>
				</button>
			</div>

			<nav class="kzsm-nav" aria-label="<?php esc_attr_e( 'Primary', 'kanzoo-store-manager' ); ?>">
				<ul class="kzsm-nav__list" data-kzsm-nav>
					<?php foreach ( $kzsm_nav as $kzsm_item ) : ?>
						<?php
						$kzsm_item_path = (string) ( $kzsm_item['path'] ?? '/' );
						$kzsm_is_active = $kzsm_item_path === $kzsm_current
							|| ( '/' === $kzsm_item_path && in_array( $kzsm_current, array( '/', '/dashboard' ), true ) );
						?>
						<li class="kzsm-nav__item">
							<a
								class="kzsm-nav__link<?php echo $kzsm_is_active ? ' is-active' : ''; ?>"
								href="<?php echo esc_url( Router::portal_url( $kzsm_item_path ) ); ?>"
								data-kzsm-link
								data-path="<?php echo esc_attr( $kzsm_item_path ); ?>"
								<?php echo $kzsm_is_active ? 'aria-current="page"' : ''; ?>
							>
								<svg class="kzsm-icon" aria-hidden="true" focusable="false"><use href="#kzsm-icon-<?php echo esc_attr( (string) ( $kzsm_item['icon'] ?? 'dot' ) ); ?>"></use></svg>
								<span><?php echo esc_html( (string) ( $kzsm_item['label'] ?? '' ) ); ?></span>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			</nav>

			<div class="kzsm-sidebar__footer">
				<a class="kzsm-nav__link" href="<?php echo esc_url( Router::portal_url( '/account' ) ); ?>" data-kzsm-link data-path="/account">
					<svg class="kzsm-icon" aria-hidden="true" focusable="false"><use href="#kzsm-icon-user"></use></svg>
					<span><?php esc_html_e( 'Account', 'kanzoo-store-manager' ); ?></span>
				</a>
				<a class="kzsm-nav__link" href="<?php echo esc_url( (string) ( $bootstrap['logoutUrl'] ?? wp_logout_url() ) ); ?>">
					<svg class="kzsm-icon" aria-hidden="true" focusable="false"><use href="#kzsm-icon-logout"></use></svg>
					<span><?php esc_html_e( 'Sign out', 'kanzoo-store-manager' ); ?></span>
				</a>
			</div>
		</aside>

		<div class="kzsm-shell">
			<header class="kzsm-topbar">
				<button type="button" class="kzsm-icon-button kzsm-topbar__menu" data-kzsm-open-nav aria-label="<?php esc_attr_e( 'Open navigation', 'kanzoo-store-manager' ); ?>" aria-controls="kzsm-sidebar" aria-expanded="false">
					<svg class="kzsm-icon" aria-hidden="true" focusable="false"><use href="#kzsm-icon-menu"></use></svg>
				</button>

				<div class="kzsm-topbar__heading">
					<h1 class="kzsm-topbar__title" data-kzsm-page-title><?php echo esc_html( $kzsm_title ); ?></h1>
				</div>

				<div class="kzsm-topbar__actions" data-kzsm-page-actions></div>

				<div class="kzsm-account">
					<button type="button" class="kzsm-account__trigger" data-kzsm-account-trigger aria-haspopup="menu" aria-expanded="false" aria-controls="kzsm-account-menu">
						<?php if ( ! empty( $kzsm_user['avatar'] ) ) : ?>
							<img class="kzsm-avatar" src="<?php echo esc_url( (string) $kzsm_user['avatar'] ); ?>" alt="" width="32" height="32">
						<?php endif; ?>
						<span class="kzsm-account__name"><?php echo esc_html( (string) ( $kzsm_user['displayName'] ?? '' ) ); ?></span>
						<svg class="kzsm-icon kzsm-icon--sm" aria-hidden="true" focusable="false"><use href="#kzsm-icon-chevron-down"></use></svg>
					</button>

					<div class="kzsm-menu" id="kzsm-account-menu" role="menu" data-kzsm-account-menu hidden>
						<a class="kzsm-menu__item" role="menuitem" href="<?php echo esc_url( Router::portal_url( '/account' ) ); ?>" data-kzsm-link data-path="/account">
							<svg class="kzsm-icon kzsm-icon--sm" aria-hidden="true" focusable="false"><use href="#kzsm-icon-user"></use></svg>
							<?php esc_html_e( 'Your account', 'kanzoo-store-manager' ); ?>
						</a>
						<a class="kzsm-menu__item" role="menuitem" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener">
							<svg class="kzsm-icon kzsm-icon--sm" aria-hidden="true" focusable="false"><use href="#kzsm-icon-external"></use></svg>
							<?php esc_html_e( 'View store', 'kanzoo-store-manager' ); ?>
						</a>
						<?php if ( ! empty( $kzsm_user['isAdmin'] ) && ! empty( $kzsm_user['adminUrl'] ) ) : ?>
							<a class="kzsm-menu__item" role="menuitem" href="<?php echo esc_url( (string) $kzsm_user['adminUrl'] ); ?>">
								<svg class="kzsm-icon kzsm-icon--sm" aria-hidden="true" focusable="false"><use href="#kzsm-icon-settings"></use></svg>
								<?php esc_html_e( 'WordPress admin', 'kanzoo-store-manager' ); ?>
							</a>
						<?php endif; ?>
						<?php if ( null !== $kzsm_support ) : ?>
							<a class="kzsm-menu__item" role="menuitem" href="<?php echo esc_url( (string) $kzsm_support['url'] ); ?>"<?php echo 0 === strpos( (string) $kzsm_support['url'], 'mailto:' ) ? '' : ' target="_blank" rel="noopener"'; ?>>
								<svg class="kzsm-icon kzsm-icon--sm" aria-hidden="true" focusable="false"><use href="#kzsm-icon-help"></use></svg>
								<?php echo esc_html( (string) $kzsm_support['label'] ); ?>
							</a>
						<?php endif; ?>
						<div class="kzsm-menu__separator" role="separator"></div>
						<a class="kzsm-menu__item" role="menuitem" href="<?php echo esc_url( (string) ( $bootstrap['logoutUrl'] ?? wp_logout_url() ) ); ?>">
							<svg class="kzsm-icon kzsm-icon--sm" aria-hidden="true" focusable="false"><use href="#kzsm-icon-logout"></use></svg>
							<?php esc_html_e( 'Sign out', 'kanzoo-store-manager' ); ?>
						</a>
					</div>
				</div>
			</header>

			<main class="kzsm-main" id="kzsm-main" tabindex="-1" data-kzsm-main>
				<div class="kzsm-page">
					<div class="kzsm-skeleton-page" aria-hidden="true">
						<div class="kzsm-skeleton kzsm-skeleton--title"></div>
						<div class="kzsm-skeleton-grid">
							<div class="kzsm-skeleton kzsm-skeleton--card"></div>
							<div class="kzsm-skeleton kzsm-skeleton--card"></div>
							<div class="kzsm-skeleton kzsm-skeleton--card"></div>
							<div class="kzsm-skeleton kzsm-skeleton--card"></div>
						</div>
						<div class="kzsm-skeleton kzsm-skeleton--block"></div>
					</div>
					<p class="kzsm-loading-text" role="status"><?php esc_html_e( 'Loading your store…', 'kanzoo-store-manager' ); ?></p>
				</div>
			</main>
		</div>

		<div class="kzsm-toasts" data-kzsm-toasts role="region" aria-live="polite" aria-atomic="false" aria-label="<?php esc_attr_e( 'Notifications', 'kanzoo-store-manager' ); ?>"></div>
	</div>

	<noscript>
		<div class="kzsm-noscript">
			<p><?php esc_html_e( 'The Store Manager needs JavaScript to run. Please turn it on in your browser and reload this page.', 'kanzoo-store-manager' ); ?></p>
		</div>
	</noscript>

	<?php Assets::print_scripts( $bootstrap ); ?>
</body>
</html>
