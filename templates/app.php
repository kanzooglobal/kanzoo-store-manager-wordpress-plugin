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
use Kanzoo\StoreManager\Support\Text;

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

/*
 * The navigation is grouped by what the sections are for, and the groups are
 * separated by space rather than headed: seven links need no labels. A section
 * an integration adds joins the group before it.
 */
$kzsm_groups = array(
	'dashboard' => 'overview',
	'products'  => 'catalogue',
	'inventory' => 'catalogue',
	'orders'    => 'sales',
	'customers' => 'sales',
	'coupons'   => 'sales',
	'reports'   => 'insights',
);

$kzsm_name     = (string) ( $kzsm_user['displayName'] ?? '' );
$kzsm_initials = '';

// Somebody without a profile photo is shown their initials, one letter from each of the first two words.
$kzsm_words = preg_split( '/\s+/u', trim( $kzsm_name ) );

foreach ( array_slice( is_array( $kzsm_words ) ? $kzsm_words : array(), 0, 2 ) as $kzsm_word ) {
	$kzsm_initials .= Text::truncate( $kzsm_word, 1 );
}

$kzsm_initials = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $kzsm_initials ) : strtoupper( $kzsm_initials );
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
					<?php $kzsm_group = null; ?>
					<?php foreach ( $kzsm_nav as $kzsm_item ) : ?>
						<?php
						$kzsm_item_path  = (string) ( $kzsm_item['path'] ?? '/' );
						$kzsm_is_active  = $kzsm_item_path === $kzsm_current
							|| ( '/' === $kzsm_item_path && in_array( $kzsm_current, array( '/', '/dashboard' ), true ) )
							|| ( '/' !== $kzsm_item_path && 0 === strpos( $kzsm_current, $kzsm_item_path . '/' ) );
						$kzsm_item_group = $kzsm_groups[ (string) ( $kzsm_item['id'] ?? '' ) ] ?? $kzsm_group;
						$kzsm_new_group  = null !== $kzsm_group && $kzsm_item_group !== $kzsm_group;
						$kzsm_group      = $kzsm_item_group;
						?>
						<li class="kzsm-nav__item<?php echo $kzsm_new_group ? ' kzsm-nav__item--group' : ''; ?>">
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
				<a class="kzsm-nav__link<?php echo '/account' === $kzsm_current ? ' is-active' : ''; ?>" href="<?php echo esc_url( Router::portal_url( '/account' ) ); ?>" data-kzsm-link data-path="/account"<?php echo '/account' === $kzsm_current ? ' aria-current="page"' : ''; ?>>
					<svg class="kzsm-icon" aria-hidden="true" focusable="false"><use href="#kzsm-icon-user"></use></svg>
					<span><?php esc_html_e( 'Account', 'kanzoo-store-manager' ); ?></span>
				</a>
				<a class="kzsm-nav__link" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener">
					<svg class="kzsm-icon" aria-hidden="true" focusable="false"><use href="#kzsm-icon-store"></use></svg>
					<span><?php esc_html_e( 'View store', 'kanzoo-store-manager' ); ?></span>
					<svg class="kzsm-icon kzsm-icon--sm kzsm-nav__external" aria-hidden="true" focusable="false"><use href="#kzsm-icon-external"></use></svg>
				</a>
			</div>
		</aside>

		<div class="kzsm-shell">
			<header class="kzsm-topbar">
				<button type="button" class="kzsm-icon-button kzsm-topbar__menu" data-kzsm-open-nav aria-label="<?php esc_attr_e( 'Open navigation', 'kanzoo-store-manager' ); ?>" aria-controls="kzsm-sidebar" aria-expanded="false">
					<svg class="kzsm-icon" aria-hidden="true" focusable="false"><use href="#kzsm-icon-menu"></use></svg>
				</button>

				<nav class="kzsm-crumbs" aria-label="<?php esc_attr_e( 'Breadcrumb', 'kanzoo-store-manager' ); ?>">
					<ol class="kzsm-crumbs__list">
						<li class="kzsm-crumbs__item" data-kzsm-crumb-section hidden>
							<a class="kzsm-crumbs__link" href="<?php echo esc_url( Router::portal_url( '/' ) ); ?>" data-kzsm-link data-kzsm-crumb-link></a>
						</li>
						<li class="kzsm-crumbs__item">
							<span class="kzsm-crumbs__current" aria-current="page" data-kzsm-page-title><?php echo esc_html( $kzsm_title ); ?></span>
						</li>
					</ol>
				</nav>

				<div class="kzsm-account">
					<button type="button" class="kzsm-account__trigger" data-kzsm-account-trigger aria-haspopup="menu" aria-expanded="false" aria-controls="kzsm-account-menu">
						<?php if ( ! empty( $kzsm_user['avatar'] ) ) : ?>
							<img class="kzsm-avatar" src="<?php echo esc_url( (string) $kzsm_user['avatar'] ); ?>" alt="" width="28" height="28">
						<?php else : ?>
							<span class="kzsm-avatar kzsm-avatar--initials" aria-hidden="true"><?php echo esc_html( $kzsm_initials ); ?></span>
						<?php endif; ?>
						<span class="kzsm-account__name"><?php echo esc_html( $kzsm_name ); ?></span>
						<svg class="kzsm-icon kzsm-icon--sm" aria-hidden="true" focusable="false"><use href="#kzsm-icon-chevron-down"></use></svg>
					</button>

					<div class="kzsm-menu" id="kzsm-account-menu" role="menu" aria-label="<?php esc_attr_e( 'Your account', 'kanzoo-store-manager' ); ?>" data-kzsm-account-menu hidden>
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
						<div class="kzsm-skeleton-page__header">
							<div class="kzsm-skeleton kzsm-skeleton--title"></div>
							<div class="kzsm-skeleton kzsm-skeleton--subtitle"></div>
						</div>
						<div class="kzsm-skeleton kzsm-skeleton--block"></div>
						<div class="kzsm-skeleton-grid">
							<div class="kzsm-skeleton kzsm-skeleton--card"></div>
							<div class="kzsm-skeleton kzsm-skeleton--card"></div>
							<div class="kzsm-skeleton kzsm-skeleton--card"></div>
							<div class="kzsm-skeleton kzsm-skeleton--card"></div>
						</div>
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
