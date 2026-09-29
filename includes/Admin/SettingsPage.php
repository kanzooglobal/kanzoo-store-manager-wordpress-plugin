<?php
/**
 * Administrator settings screen.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Admin;

use Kanzoo\StoreManager\Capabilities;
use Kanzoo\StoreManager\Diagnostics\SiteInspector;
use Kanzoo\StoreManager\Fields\FieldApprovals;
use Kanzoo\StoreManager\Integrations\Acf\AcfFieldProvider;
use Kanzoo\StoreManager\Permissions;
use Kanzoo\StoreManager\Plugin;
use Kanzoo\StoreManager\Router;
use Kanzoo\StoreManager\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * The only part of the plugin that lives in wp-admin.
 *
 * This screen is for administrators and developers, so it uses WordPress admin
 * styling deliberately: it should look like the rest of the admin, because that
 * is where it belongs. The client-facing portal is the part that must not.
 */
final class SettingsPage {

	/**
	 * Menu slug.
	 */
	public const SLUG = 'kzsm-settings';

	/**
	 * Settings API group.
	 */
	private const GROUP = 'kzsm_settings_group';

	/**
	 * How many people the access summary names before it stops counting.
	 */
	private const MAX_LISTED_USERS = 20;

	/**
	 * Plugin container.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin container.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Register hooks.
	 */
	public function boot(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . KZSM_PLUGIN_BASENAME, array( $this, 'add_action_link' ) );
	}

	/**
	 * Add the menu entry.
	 */
	public function register_menu(): void {
		$parent = class_exists( 'WooCommerce' ) ? 'woocommerce' : 'options-general.php';

		add_submenu_page(
			$parent,
			__( 'Store Manager', 'kanzoo-store-manager' ),
			__( 'Store Manager', 'kanzoo-store-manager' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Register the option with the Settings API.
	 *
	 * The sanitise callback merges onto the stored settings so that saving one
	 * tab never clears the settings that live on another.
	 */
	public function register_settings(): void {
		register_setting(
			self::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => Settings::defaults(),
			)
		);
	}

	/**
	 * Sanitise a submitted settings form.
	 *
	 * @param mixed $input Raw submission.
	 *
	 * @return array<string, mixed>
	 */
	public function sanitize( $input ): array {
		$current = Settings::stored();

		if ( ! is_array( $input ) ) {
			return $current;
		}

		$previous_base = Settings::sanitize_route_base( (string) ( $current['route_base'] ?? 'manage' ) );

		/*
		 * PHP stops reading a form at max_input_vars without saying so. A
		 * table cut short would delete every stored row after the cut, and an
		 * approval cut part way would lose a read-only lock. So each approval
		 * row, and the extra fields table as a whole, ends with a marker; what
		 * arrived without its marker is ignored and the stored version kept.
		 */
		$complete = ! empty( $input['custom_fields_complete'] );

		unset( $input['custom_fields_complete'] );

		if ( isset( $input['custom_fields'] ) && ! $complete ) {
			unset( $input['custom_fields'] );
			self::report_cut_short();
		}

		if ( isset( $input['field_approvals'] ) && is_array( $input['field_approvals'] ) ) {
			foreach ( $input['field_approvals'] as $id => $entry ) {
				if ( ! is_array( $entry ) || empty( $entry['complete'] ) ) {
					unset( $input['field_approvals'][ $id ] );
					self::report_cut_short();
				}
			}
		}

		/*
		 * The extra fields table shows only some of what a field can hold, and
		 * the rest used to be reset to its default every time the tab was
		 * saved: a description, a placeholder, a required flag, rules or
		 * permissions set any other way were silently lost. Each submitted row
		 * is laid over the stored row with the same storage name instead, so
		 * the table changes what it shows and keeps everything else.
		 */
		if ( isset( $input['custom_fields'] ) && is_array( $input['custom_fields'] ) ) {
			$input['custom_fields'] = self::merge_field_rows( (array) ( $current['custom_fields'] ?? array() ), $input['custom_fields'] );
		}

		$merged = array_merge( $current, Settings::sanitize( $input ) );

		/*
		 * Approvals are merged field by field rather than replaced. The form
		 * lists the fields ACF can see right now, and a group that is briefly
		 * missing — ACF deactivated for an update, a group set to inactive —
		 * must not lose every decision made about it because it was absent
		 * from one save. A field that is listed always submits its whole entry,
		 * so switching one off still takes effect.
		 */
		if ( array_key_exists( 'field_approvals', $input ) ) {
			$merged['field_approvals'] = FieldApprovals::sanitize(
				array_merge(
					FieldApprovals::sanitize( $current['field_approvals'] ?? array() ),
					FieldApprovals::sanitize( $input['field_approvals'] )
				)
			);
		}

		// Changing the portal address changes the rewrite rules, so they have
		// to be rebuilt or the new address returns the theme's 404 page.
		if ( Settings::sanitize_route_base( (string) $merged['route_base'] ) !== $previous_base ) {
			add_action( 'shutdown', 'flush_rewrite_rules' );
		}

		Settings::flush();

		return $merged;
	}

	/**
	 * Say, once, that part of the form did not arrive.
	 */
	private static function report_cut_short(): void {
		static $said = false;

		if ( $said || ! function_exists( 'add_settings_error' ) ) {
			return;
		}

		$said = true;

		add_settings_error(
			Settings::OPTION,
			'kzsm_form_cut_short',
			__( 'Part of this form did not reach the server, which accepts only so many values at once, so the fields it left out were kept as they were. Ask your host to raise max_input_vars, or change fewer fields at a time.', 'kanzoo-store-manager' )
		);
	}

	/**
	 * Submitted extra field rows, each laid over the stored row it edits.
	 *
	 * Matched by storage name, which is what a row is. A row whose name is
	 * blank, or new, is left as submitted; a stored row nobody submitted is
	 * gone, because leaving the name blank is how the table removes one.
	 *
	 * @param array<int, mixed> $stored    Rows as stored.
	 * @param array<int, mixed> $submitted Rows as submitted.
	 *
	 * @return array<int, mixed>
	 */
	public static function merge_field_rows( array $stored, array $submitted ): array {
		$by_key = array();

		foreach ( $stored as $row ) {
			if ( is_array( $row ) && isset( $row['key'] ) ) {
				$by_key[ (string) $row['key'] ] = $row;
			}
		}

		foreach ( $submitted as $index => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$key = isset( $row['key'] ) ? trim( (string) $row['key'] ) : '';

			if ( '' !== $key && isset( $by_key[ $key ] ) ) {
				$submitted[ $index ] = array_merge( $by_key[ $key ], $row );
			}
		}

		return $submitted;
	}

	/**
	 * Load the media picker on this screen only.
	 *
	 * Deliberately untyped. WordPress passes `$GLOBALS['hook_suffix']` to this
	 * action, which is not guaranteed to be set, and a plugin firing
	 * `admin_enqueue_scripts` by hand may pass nothing at all. Under
	 * `strict_types` a declared `string` turns either of those into a fatal in
	 * wp-admin, so the value is accepted as it comes and made a string here.
	 *
	 * @param mixed $hook_suffix Current admin page.
	 */
	public function enqueue( $hook_suffix = '' ): void {
		if ( false === strpos( (string) $hook_suffix, self::SLUG ) ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_script(
			'kzsm-admin',
			KZSM_PLUGIN_URL . 'assets/js/admin.js',
			array(),
			KZSM_VERSION,
			true
		);

		wp_localize_script(
			'kzsm-admin',
			'kzsmAdmin',
			array(
				'chooseLogo' => __( 'Choose a logo', 'kanzoo-store-manager' ),
				'useLogo'    => __( 'Use this logo', 'kanzoo-store-manager' ),
				'copied'     => __( 'Report copied to the clipboard.', 'kanzoo-store-manager' ),
				'fieldCheck' => $this->field_check_strings(),
			)
		);
	}

	/**
	 * Add a Settings link on the plugins screen.
	 *
	 * @param array<int, string> $links Existing links.
	 *
	 * @return array<int, string>
	 */
	public function add_action_link( $links ): array {
		$links = (array) $links;

		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ),
				esc_html__( 'Settings', 'kanzoo-store-manager' )
			)
		);

		return $links;
	}

	/**
	 * Render the screen.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage these settings.', 'kanzoo-store-manager' ) );
		}

		$tabs = array(
			'general'     => __( 'General', 'kanzoo-store-manager' ),
			'branding'    => __( 'Branding', 'kanzoo-store-manager' ),
			'access'      => __( 'Access', 'kanzoo-store-manager' ),
			'modules'     => __( 'Modules', 'kanzoo-store-manager' ),
			'fields'      => __( 'Extra fields', 'kanzoo-store-manager' ),
			'diagnostics' => __( 'Diagnostics', 'kanzoo-store-manager' ),
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Tab selection only; reading it changes nothing.
		$active = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';

		if ( ! isset( $tabs[ $active ] ) ) {
			$active = 'general';
		}

		echo '<div class="wrap">';
		printf( '<h1>%s</h1>', esc_html__( 'Store Manager', 'kanzoo-store-manager' ) );

		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Store Manager settings sections', 'kanzoo-store-manager' ) . '">';

		foreach ( $tabs as $slug => $label ) {
			printf(
				'<a href="%s" class="nav-tab%s"%s>%s</a>',
				esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&tab=' . $slug ) ),
				$slug === $active ? ' nav-tab-active' : '',
				$slug === $active ? ' aria-current="page"' : '',
				esc_html( $label )
			);
		}

		echo '</nav>';

		if ( 'diagnostics' === $active ) {
			$this->render_diagnostics();
		} else {
			echo '<form method="post" action="options.php">';
			settings_fields( self::GROUP );

			switch ( $active ) {
				case 'branding':
					$this->render_branding_tab();
					break;
				case 'access':
					$this->render_access_tab();
					break;
				case 'modules':
					$this->render_modules_tab();
					break;
				case 'fields':
					$this->render_fields_tab();
					break;
				default:
					$this->render_general_tab();
					break;
			}

			submit_button();
			echo '</form>';
		}

		echo '</div>';
	}

	/**
	 * General tab.
	 */
	private function render_general_tab(): void {
		$settings = Settings::stored();

		echo '<table class="form-table" role="presentation"><tbody>';

		$this->checkbox_row(
			'enabled',
			__( 'Frontend manager', 'kanzoo-store-manager' ),
			__( 'Enable the Store Manager portal', 'kanzoo-store-manager' ),
			__( 'When this is off the portal address returns a normal page-not-found and every portal endpoint refuses access.', 'kanzoo-store-manager' ),
			(bool) $settings['enabled']
		);

		printf(
			'<tr><th scope="row"><label for="kzsm-route-base">%s</label></th><td>
				<code>%s</code><input type="text" id="kzsm-route-base" class="regular-text" name="%s[route_base]" value="%s"><code>/</code>
				<p class="description">%s</p>
				<p class="description"><strong>%s</strong> <a href="%s">%s</a></p>
			</td></tr>',
			esc_html__( 'Portal address', 'kanzoo-store-manager' ),
			esc_html( trailingslashit( home_url( '/' ) ) ),
			esc_attr( Settings::OPTION ),
			esc_attr( (string) $settings['route_base'] ),
			esc_html__( 'A single word, letters and dashes only. Changing this rebuilds the site permalinks automatically.', 'kanzoo-store-manager' ),
			esc_html__( 'Current address:', 'kanzoo-store-manager' ),
			esc_url( Router::portal_url( '/' ) ),
			esc_html( Router::portal_url( '/' ) )
		);

		echo '</tbody></table>';

		if ( ! get_option( 'permalink_structure' ) ) {
			printf(
				'<div class="notice notice-warning inline"><p>%s</p></div>',
				esc_html__( 'This site uses plain permalinks, so the portal runs from a query-string address instead of a clean one. Choosing any other permalink setting under Settings → Permalinks gives the portal a proper address.', 'kanzoo-store-manager' )
			);
		}
	}

	/**
	 * Branding tab.
	 */
	private function render_branding_tab(): void {
		$settings = Settings::stored();

		echo '<table class="form-table" role="presentation"><tbody>';

		$this->text_row(
			'portal_title',
			__( 'Portal name', 'kanzoo-store-manager' ),
			(string) $settings['portal_title'],
			__( 'Shown in the browser tab and above the navigation. The internal plugin name is never shown to the client.', 'kanzoo-store-manager' ),
			$this->plugin->branding()->portal_title()
		);

		$this->text_row(
			'store_name',
			__( 'Store name', 'kanzoo-store-manager' ),
			(string) $settings['store_name'],
			sprintf(
				/* translators: %s: the site title. */
				__( 'Leave empty to use the site title (%s).', 'kanzoo-store-manager' ),
				get_bloginfo( 'name' )
			)
		);

		$this->image_row(
			'logo_id',
			__( 'Logo', 'kanzoo-store-manager' ),
			(int) $settings['logo_id'],
			__( 'A wide logo around 240 by 56 pixels works best.', 'kanzoo-store-manager' ),
			__( 'No logo set. The portal shows the store initials instead.', 'kanzoo-store-manager' )
		);

		$this->image_row(
			'logo_dark_id',
			__( 'Logo for dark mode', 'kanzoo-store-manager' ),
			(int) $settings['logo_dark_id'],
			__( 'Optional. The portal follows the reader\'s light or dark setting, and a logo drawn in dark ink disappears on a dark background. Leave this empty if your logo reads on both.', 'kanzoo-store-manager' ),
			__( 'Not set. The main logo is used on dark backgrounds too.', 'kanzoo-store-manager' )
		);

		$this->image_row(
			'icon_id',
			__( 'Browser tab icon', 'kanzoo-store-manager' ),
			(int) $settings['icon_id'],
			__( 'Optional, and square: a wide logo shrunk into a browser tab is a smudge. Without one the portal uses the site icon from Settings → General.', 'kanzoo-store-manager' ),
			__( 'Not set. The portal uses the site icon.', 'kanzoo-store-manager' )
		);

		$this->render_accent_row( (string) $settings['accent_color'] );

		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Where your client goes for help', 'kanzoo-store-manager' ) . '</h2>';
		printf(
			'<p class="description" style="max-width:40em;">%s</p>',
			esc_html__( 'A portal you built for somebody else needs somewhere for them to go when something is wrong, and it is not the plugin author. Fill this in and a link appears in their account menu, on the page they see if something fails to load, and on the screen somebody sees if they are signed in without access. Leave it empty and none of those appear.', 'kanzoo-store-manager' )
		);

		echo '<table class="form-table" role="presentation"><tbody>';

		$this->text_row(
			'support_label',
			__( 'Link text', 'kanzoo-store-manager' ),
			(string) $settings['support_label'],
			__( 'What the link says, for example "Get help" or your company name. Defaults to "Get help".', 'kanzoo-store-manager' )
		);

		$this->text_row(
			'support_link',
			__( 'Where it goes', 'kanzoo-store-manager' ),
			(string) $settings['support_link'],
			__( 'A web address or an email address. An email address becomes a link that opens their mail program.', 'kanzoo-store-manager' )
		);

		echo '</tbody></table>';
	}

	/**
	 * The accent colour control, with what the choice actually produces.
	 *
	 * A colour picker on its own cannot say whether the colour will be legible
	 * once it is a link on a white panel, and that is exactly what somebody
	 * choosing a brand colour cannot see and will not find out until a client
	 * complains. So the screen measures it and says.
	 *
	 * @param string $accent Chosen colour.
	 */
	private function render_accent_row( string $accent ): void {
		$branding = $this->plugin->branding();
		$contrast = $branding->accent_text_contrast();
		$adapted  = $branding->accent_was_adapted_for_text();

		printf(
			'<tr><th scope="row"><label for="kzsm-accent">%1$s</label></th><td>
				<span style="display:inline-flex;align-items:center;gap:10px;">
					<input type="color" id="kzsm-accent" name="%2$s[accent_color]" value="%3$s">
					<span id="kzsm-accent-swatch" style="display:inline-block;width:40px;height:24px;border-radius:4px;border:1px solid #c3c4c7;background:%3$s;"></span>
				</span>
				<p class="description">%4$s</p>
				<p class="description">%5$s</p>
			</td></tr>',
			esc_html__( 'Accent colour', 'kanzoo-store-manager' ),
			esc_attr( Settings::OPTION ),
			esc_attr( $accent ),
			esc_html__( 'Used for buttons, links and highlights. Hover, edge and text colours are derived from it so the result stays readable whichever colour you choose.', 'kanzoo-store-manager' ),
			$adapted
				? sprintf(
					/* translators: 1: contrast ratio, 2: the colour links are drawn in. */
					esc_html__( 'As text this colour measures %1$s against the page, under the 4.5 that body text needs, so links and the current section are drawn in %2$s instead — the same colour, darkened until it can be read. Buttons and highlights still use exactly the colour you chose.', 'kanzoo-store-manager' ),
					esc_html( number_format_i18n( $contrast, 1 ) . ':1' ),
					'<code>' . esc_html( $branding->accent_text_color() ) . '</code>'
				)
				: sprintf(
					/* translators: %s: contrast ratio. */
					esc_html__( 'As text this colour measures %s against the page, which clears what body text needs, so it is used exactly as chosen throughout.', 'kanzoo-store-manager' ),
					esc_html( number_format_i18n( $contrast, 1 ) . ':1' )
				)
		);
	}

	/**
	 * An image picker row.
	 *
	 * @param string $key      Setting key.
	 * @param string $label    Field label.
	 * @param int    $image_id Current attachment id.
	 * @param string $help     Help text.
	 * @param string $nothing    What to say when nothing is chosen.
	 */
	private function image_row( string $key, string $label, int $image_id, string $help, string $nothing ): void {
		$url = $image_id ? wp_get_attachment_image_url( $image_id, 'medium' ) : '';

		printf(
			'<tr><th scope="row">%1$s</th><td data-kzsm-image-picker>
				<div data-kzsm-preview="%2$s" style="margin-bottom:8px;">%3$s</div>
				<input type="hidden" name="%4$s[%5$s]" value="%6$s">
				<button type="button" class="button" data-kzsm-choose="%7$s">%7$s</button>
				<button type="button" class="button-link" data-kzsm-remove%8$s>%9$s</button>
				<p class="description">%10$s</p>
			</td></tr>',
			esc_html( $label ),
			esc_attr( $nothing ),
			$url
				? sprintf( '<img src="%s" alt="" style="max-height:56px;width:auto;">', esc_url( $url ) )
				: '<em>' . esc_html( $nothing ) . '</em>',
			esc_attr( Settings::OPTION ),
			esc_attr( $key ),
			esc_attr( (string) $image_id ),
			esc_attr( sprintf( /* translators: %s: field label, e.g. "Logo". */ __( 'Choose %s', 'kanzoo-store-manager' ), strtolower( $label ) ) ),
			$image_id ? '' : ' hidden',
			esc_html__( 'Remove', 'kanzoo-store-manager' ),
			esc_html( $help )
		);
	}

	/**
	 * Access tab.
	 */
	private function render_access_tab(): void {
		$settings = Settings::stored();
		$allowed  = (array) $settings['allowed_roles'];

		echo '<table class="form-table" role="presentation"><tbody>';

		printf(
			'<tr><th scope="row">%s</th><td><fieldset><legend class="screen-reader-text">%s</legend>',
			esc_html__( 'Roles with portal access', 'kanzoo-store-manager' ),
			esc_html__( 'Roles with portal access', 'kanzoo-store-manager' )
		);

		printf( '<input type="hidden" name="%s[allowed_roles][]" value="">', esc_attr( Settings::OPTION ) );

		foreach ( wp_roles()->roles as $slug => $role ) {
			$slug           = (string) $slug;
			$has_access_cap = ! empty( $role['capabilities'][ Capabilities::ACCESS ] );

			printf(
				'<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="%s[allowed_roles][]" value="%s"%s> %s%s</label>',
				esc_attr( Settings::OPTION ),
				esc_attr( $slug ),
				checked( in_array( $slug, $allowed, true ), true, false ),
				esc_html( translate_user_role( (string) ( $role['name'] ?? $slug ) ) ),
				$has_access_cap ? '' : ' <span class="description">' . esc_html__( '(this role also needs the portal access capability)', 'kanzoo-store-manager' ) . '</span>'
			);
		}

		printf(
			'</fieldset><p class="description">%s</p></td></tr>',
			esc_html__( 'Administrators can always open the portal. A user needs both a role on this list and the portal access capability, which the Store Manager role has by default.', 'kanzoo-store-manager' )
		);

		$this->checkbox_row(
			'block_admin',
			__( 'WordPress admin', 'kanzoo-store-manager' ),
			__( 'Send portal users back to the portal if they open the WordPress admin', 'kanzoo-store-manager' ),
			__( 'Administrators are never affected. Background requests, uploads and integrations keep working.', 'kanzoo-store-manager' ),
			(bool) $settings['block_admin']
		);

		$this->checkbox_row(
			'branded_login',
			__( 'Sign-in screen', 'kanzoo-store-manager' ),
			__( 'Show the store\'s logo and colours on the sign-in screen', 'kanzoo-store-manager' ),
			__( 'WordPress still does the signing in, so two-factor, single sign-on and security plugins are unaffected. Everyone who signs in to this site sees it, including administrators.', 'kanzoo-store-manager' ),
			(bool) $settings['branded_login']
		);

		$this->checkbox_row(
			'hide_admin_bar',
			__( 'Toolbar', 'kanzoo-store-manager' ),
			__( 'Hide the WordPress toolbar for portal users', 'kanzoo-store-manager' ),
			__( 'Applies while they browse the public site. Administrators keep their toolbar.', 'kanzoo-store-manager' ),
			(bool) $settings['hide_admin_bar']
		);

		echo '</tbody></table>';

		$this->render_access_holders();

		printf(
			'<div class="notice notice-info inline"><p><strong>%s</strong> %s <code>%s</code></p></div>',
			esc_html__( 'Locked out?', 'kanzoo-store-manager' ),
			esc_html__( 'Add this line to wp-config.php to restore admin access for everyone, whatever these settings say:', 'kanzoo-store-manager' ),
			"define( 'KZSM_DISABLE_ADMIN_BLOCK', true );"
		);
	}

	/**
	 * Who can actually open the portal right now.
	 *
	 * Access is two conditions that have to hold together — a role on the list
	 * and the portal capability — and reading a settings screen is not the same
	 * as knowing who that adds up to. Administrators are left out because they
	 * can always open it and listing every one of them would bury the answer.
	 */
	private function render_access_holders(): void {
		$roles = array_values( array_filter( (array) ( Settings::stored()['allowed_roles'] ?? array() ), 'is_string' ) );

		if ( array() === $roles ) {
			printf(
				'<div class="notice notice-warning inline"><p>%s</p></div>',
				esc_html__( 'No roles are on the list, so nobody but an administrator can open the portal.', 'kanzoo-store-manager' )
			);

			return;
		}

		/*
		 * `all` rather than a field list, because the check below asks
		 * WordPress about each user and the query primes the user cache for
		 * exactly these ids when it returns whole users. A field list would
		 * make every check its own query.
		 */
		$users = get_users(
			array(
				'role__in' => $roles,
				'number'   => self::MAX_LISTED_USERS + 1,
				'fields'   => 'all',
				'orderby'  => 'display_name',
			)
		);

		/*
		 * Whether the list was cut short is decided by what was fetched, not by
		 * what survived the filtering below. Administrators are dropped from the
		 * list, so counting survivors would let the screen say it had shown
		 * everybody when it had not.
		 */
		$capped  = count( $users ) > self::MAX_LISTED_USERS;
		$holders = array();

		foreach ( $users as $user ) {
			if ( user_can( (int) $user->ID, 'manage_options' ) ) {
				continue;
			}

			if ( Permissions::can_access_portal( (int) $user->ID ) ) {
				$holders[] = $user;
			}
		}

		if ( array() === $holders ) {
			printf(
				'<div class="notice notice-warning inline"><p>%s</p></div>',
				esc_html__( 'Nobody outside the administrators can open the portal yet. Give somebody one of the roles above, and check that role has the portal access capability.', 'kanzoo-store-manager' )
			);

			return;
		}

		$holders = array_slice( $holders, 0, self::MAX_LISTED_USERS );
		$names   = array();

		foreach ( $holders as $user ) {
			$names[] = sprintf(
				'<li>%s <span class="description">%s</span></li>',
				esc_html( (string) $user->display_name ),
				esc_html( (string) $user->user_email )
			);
		}

		printf(
			'<h2>%s</h2><p class="description">%s</p><ul style="margin-top:8px;">%s</ul>%s',
			esc_html__( 'Who can open the portal', 'kanzoo-store-manager' ),
			esc_html__( 'Administrators can always open it and are not listed.', 'kanzoo-store-manager' ),
			implode( '', $names ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each item is escaped above.
			$capped
				? '<p class="description">' . sprintf(
					/* translators: %s: how many people are listed. */
					esc_html__( 'Showing the first %s.', 'kanzoo-store-manager' ),
					esc_html( number_format_i18n( self::MAX_LISTED_USERS ) )
				) . '</p>'
				: ''
		);
	}

	/**
	 * Modules tab.
	 */
	private function render_modules_tab(): void {
		$registry = $this->plugin->modules();

		// What is stored, not what a filter makes of it: the form saves what it
		// shows, and a filtered state saved here would outlive the filter.
		$stored = (array) ( Settings::stored()['modules'] ?? array() );

		echo '<table class="form-table" role="presentation"><tbody>';
		printf(
			'<tr><th scope="row">%s</th><td><fieldset><legend class="screen-reader-text">%s</legend>',
			esc_html__( 'Available sections', 'kanzoo-store-manager' ),
			esc_html__( 'Available sections', 'kanzoo-store-manager' )
		);

		foreach ( $registry->all() as $module ) {
			if ( ! $module->is_optional() ) {
				printf(
					'<label style="display:block;margin-bottom:6px;"><input type="checkbox" checked disabled> %s <span class="description">%s</span></label>',
					esc_html( $module->label() ),
					esc_html__( '(always available)', 'kanzoo-store-manager' )
				);

				continue;
			}

			printf(
				'<input type="hidden" name="%1$s[modules][%2$s]" value="0">
				<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="%1$s[modules][%2$s]" value="1"%3$s> %4$s <span class="description">%5$s</span></label>',
				esc_attr( Settings::OPTION ),
				esc_attr( $module->id() ),
				checked( ! array_key_exists( $module->id(), $stored ) || (bool) $stored[ $module->id() ], true, false ),
				esc_html( $module->label() ),
				esc_html( Router::portal_url( $module->nav_path() ) )
			);
		}

		printf(
			'</fieldset><p class="description">%s</p></td></tr>',
			esc_html__( 'Switching a section off hides it from the portal and refuses its endpoints. It never changes or removes any store data.', 'kanzoo-store-manager' )
		);

		echo '</tbody></table>';
	}

	/**
	 * Extra fields tab.
	 *
	 * This screen is the whole reason the portal can show custom fields safely.
	 * The obvious design — list every meta key a product carries and let the
	 * store manager edit them — cannot be made safe: a product on a real store
	 * carries WooCommerce internals, the theme's state and every plugin's
	 * bookkeeping, most of it structured in ways a text box cannot represent,
	 * and writing a flat value over one of them destroys whatever owned it.
	 *
	 * So an administrator names each field here, with a label and a type, and
	 * that list is the only thing the portal will ever write. Fields that come
	 * from Advanced Custom Fields need no entry: that integration reads its own
	 * field groups and writes through ACF.
	 */
	private function render_fields_tab(): void {
		$fields    = (array) ( Settings::stored()['custom_fields'] ?? array() );
		$available = $this->plugin->fields()->available_providers();
		$rows      = max( 1, count( $fields ) ) + 3;

		if ( isset( $available['acf'] ) ) {
			$this->render_field_approvals();
		}

		printf( '<h2%s>%s</h2>', isset( $available['acf'] ) ? ' style="margin-top:2em;"' : '', esc_html__( 'Extra product fields', 'kanzoo-store-manager' ) );
		printf(
			'<p class="description" style="max-width:46em;">%s</p>',
			esc_html__( 'Add a row for each piece of information your team should be able to edit on a product beyond the standard WooCommerce fields. Only the fields listed here are ever shown or saved by the portal. Leave the name blank to remove a row.', 'kanzoo-store-manager' )
		);

		echo '<table class="widefat striped" style="max-width:80em;margin-top:1em;"><thead><tr>';
		printf( '<th scope="col">%s</th>', esc_html__( 'Storage name', 'kanzoo-store-manager' ) );
		printf( '<th scope="col">%s</th>', esc_html__( 'Label shown to your team', 'kanzoo-store-manager' ) );
		printf( '<th scope="col">%s</th>', esc_html__( 'Kind of value', 'kanzoo-store-manager' ) );
		printf( '<th scope="col">%s</th>', esc_html__( 'Choices', 'kanzoo-store-manager' ) );
		printf( '<th scope="col">%s</th>', esc_html__( 'Section', 'kanzoo-store-manager' ) );
		printf( '<th scope="col">%s</th>', esc_html__( 'Shown on', 'kanzoo-store-manager' ) );
		printf( '<th scope="col">%s</th>', esc_html__( 'Read-only', 'kanzoo-store-manager' ) );
		echo '</tr></thead><tbody>';

		for ( $index = 0; $index < $rows; $index++ ) {
			$field = $fields[ $index ] ?? array();

			$this->render_field_row( $index, is_array( $field ) ? $field : array() );
		}

		echo '</tbody></table>';

		// Last input on the tab: its arrival says the table arrived whole. See sanitize().
		printf( '<input type="hidden" name="%s[custom_fields_complete]" value="1">', esc_attr( Settings::OPTION ) );

		printf(
			'<p class="description" style="max-width:46em;">%s</p>',
			esc_html__( 'The storage name is the key the value is saved under. Use lowercase letters, numbers and underscores. Choices apply to the dropdown, radio and checklist kinds: enter one per line as value|Label, or just the label to use it as both.', 'kanzoo-store-manager' )
		);
		printf(
			'<p class="description" style="max-width:46em;">%s</p>',
			esc_html__( '“Shown on” decides whether a field belongs to the product as a whole or to each of its variations. A view-only field is shown in the portal but cannot be changed there.', 'kanzoo-store-manager' )
		);
		printf(
			'<p class="description" style="max-width:46em;">%s</p>',
			esc_html(
				sprintf(
					/* translators: %s: the largest number of extra fields allowed. */
					__( 'Up to %s fields can be added. Names belonging to WordPress or WooCommerce are refused, because editing them from the portal would break the store.', 'kanzoo-store-manager' ),
					number_format_i18n( Settings::MAX_CUSTOM_FIELDS )
				)
			)
		);
	}

	/**
	 * Which of this site's ACF fields the portal may show.
	 *
	 * Nothing ACF holds reaches the portal until it is switched on here. A field
	 * being attached to products says somebody wanted it stored on a product,
	 * not that the shop floor should edit it, and only the person configuring
	 * the portal can tell a care instruction from a wholesale cost.
	 *
	 * Every field is listed, including the ones that cannot be offered, with the
	 * reason: somebody who built thirty fields and sees twenty-six should be told
	 * where the other four went. A field nobody has reviewed yet is marked New,
	 * which is how a field a developer adds next month gets noticed rather than
	 * either appearing unannounced or quietly never appearing.
	 */
	private function render_field_approvals(): void {
		$discovered = $this->plugin->fields()->discovered();
		$groups     = (array) ( $discovered['acf'] ?? array() );
		$approvals  = FieldApprovals::sanitize( Settings::stored()['field_approvals'] ?? array() );
		$name       = Settings::OPTION . '[field_approvals]';

		printf( '<h2>%s</h2>', esc_html__( 'Fields from Advanced Custom Fields', 'kanzoo-store-manager' ) );

		if ( array() === $groups ) {
			printf(
				'<p class="description" style="max-width:46em;">%s</p>',
				esc_html__( 'Advanced Custom Fields is active, but none of its field groups are attached to products or variations. Once a group is attached to products, its fields will be listed here for you to review.', 'kanzoo-store-manager' )
			);

			return;
		}

		printf(
			'<p class="description" style="max-width:46em;">%s</p>',
			esc_html__( 'Store Manager shows only the fields you switch on here. Leave off anything your team should not edit, such as costs, supplier references or codes that other plugins rely on. A field added in ACF later starts switched off and is marked New.', 'kanzoo-store-manager' )
		);

		$inputs = 0;

		foreach ( $groups as $group ) {
			$fields  = (array) ( $group['fields'] ?? array() );
			$shown   = 0;
			$pending = 0;

			foreach ( $fields as $field ) {
				$entry = $approvals[ (string) $field['id'] ] ?? null;

				if ( ! empty( $field['supported'] ) ) {
					$shown   += null !== $entry && $entry['enabled'] ? 1 : 0;
					$pending += null === $entry ? 1 : 0;
					$inputs  += 6;
				}
			}

			$table_id = 'kzsm-approvals-' . sanitize_html_class( (string) ( $group['key'] ?? '' ) );

			printf(
				'<h3 style="margin:1.5em 0 0.25em;">%1$s <span style="font-weight:400;color:#646970;">— %2$s · %3$s</span></h3>',
				esc_html( (string) ( $group['title'] ?? '' ) ),
				esc_html( $this->scope_label( (array) ( $group['scopes'] ?? array() ) ) ),
				esc_html(
					sprintf(
						/* translators: 1: number of fields switched on, 2: number of fields in the group. */
						_n( '%1$s of %2$s field shown', '%1$s of %2$s fields shown', count( $fields ), 'kanzoo-store-manager' ),
						number_format_i18n( $shown ),
						number_format_i18n( count( $fields ) )
					)
				)
			);

			/*
			 * Where the group applies, in ACF's own words, so a field approved
			 * here is looked for on the right products; and, when a rule keeps
			 * the group out of the portal whatever the product, which rule.
			 */
			if ( '' !== (string) ( $group['where'] ?? '' ) ) {
				printf(
					'<p class="description kzsm-group-where" style="margin:0 0 0.5em;">%s</p>',
					esc_html( sprintf( /* translators: %s: the group's ACF location rules in words. */ __( 'Where ACF shows this group: %s.', 'kanzoo-store-manager' ), (string) $group['where'] ) )
				);
			}

			if ( '' !== (string) ( $group['never'] ?? '' ) ) {
				printf(
					'<p class="kzsm-group-never" style="margin:0 0 0.5em;color:#b32d2e;">%s</p>',
					esc_html( sprintf( /* translators: %s: the ACF location rule, in words. */ __( 'This group never appears in the portal, on any product, because this rule never holds there: %s. Its fields can be switched on, but nobody will see them until the rule is changed in ACF.', 'kanzoo-store-manager' ), (string) $group['never'] ) )
				);
			}

			if ( $pending > 0 ) {
				printf(
					'<p style="margin:0 0 0.5em;"><span class="kzsm-new-badge" style="display:inline-block;padding:0 6px;border-radius:3px;background:#dbe7fb;color:#1d4ed8;font-weight:600;">%s</span> %s</p>',
					esc_html__( 'New', 'kanzoo-store-manager' ),
					esc_html(
						sprintf(
							/* translators: %s: number of fields nobody has reviewed yet. */
							_n( '%s field here has not been reviewed yet.', '%s fields here have not been reviewed yet.', $pending, 'kanzoo-store-manager' ),
							number_format_i18n( $pending )
						)
					)
				);
			}

			printf(
				'<p style="margin:0 0 0.5em;"><button type="button" class="button button-small" data-kzsm-show-all="%1$s">%2$s</button> <button type="button" class="button button-small" data-kzsm-show-none="%1$s">%3$s</button></p>',
				esc_attr( $table_id ),
				esc_html__( 'Switch on every field in this group', 'kanzoo-store-manager' ),
				esc_html__( 'Switch them all off', 'kanzoo-store-manager' )
			);

			printf( '<table class="widefat striped" id="%s" style="max-width:72em;"><thead><tr>', esc_attr( $table_id ) );
			printf( '<th scope="col" style="width:5em;">%s</th>', esc_html__( 'Show', 'kanzoo-store-manager' ) );
			printf( '<th scope="col">%s</th>', esc_html__( 'Field', 'kanzoo-store-manager' ) );
			printf( '<th scope="col">%s</th>', esc_html__( 'Label your team sees', 'kanzoo-store-manager' ) );
			printf( '<th scope="col">%s</th>', esc_html__( 'Section', 'kanzoo-store-manager' ) );
			printf( '<th scope="col" style="width:6em;">%s</th>', esc_html__( 'Order', 'kanzoo-store-manager' ) );
			printf( '<th scope="col" style="width:7em;">%s</th>', esc_html__( 'Read-only', 'kanzoo-store-manager' ) );
			echo '</tr></thead><tbody>';

			foreach ( $fields as $field ) {
				$this->render_approval_row( $name, (array) $field, $approvals, (string) ( $group['title'] ?? '' ) );
			}

			echo '</tbody></table>';
		}

		/*
		 * PHP drops form values past max_input_vars without saying so. The
		 * merge in sanitize() means nothing already decided is lost when that
		 * happens, but the changes past the limit are, so the administrator is
		 * told before they find out by the field that did not switch on.
		 */
		$limit = (int) ini_get( 'max_input_vars' );

		// The extra fields table below is in the same form: about ten values a row.
		$inputs += 10 * ( count( (array) ( Settings::stored()['custom_fields'] ?? array() ) ) + 4 );

		if ( $limit > 0 && $inputs + 200 > $limit ) {
			printf(
				'<div class="notice notice-warning inline"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: %s: the server's max_input_vars setting. */
						__( 'This site has a lot of fields, and the server accepts at most %s values per form. Some changes on this screen may not save. Ask your host to raise max_input_vars, or review a few groups at a time.', 'kanzoo-store-manager' ),
						number_format_i18n( $limit )
					)
				)
			);
		}
	}

	/**
	 * One field in the approvals table.
	 *
	 * @param string                              $name        Input name prefix.
	 * @param array<string, mixed>                $field       Discovered field.
	 * @param array<string, array<string, mixed>> $approvals Stored decisions.
	 * @param string                              $group_title The field's ACF group title.
	 */
	private function render_approval_row( string $name, array $field, array $approvals, string $group_title ): void {
		$id        = (string) ( $field['id'] ?? '' );
		$entry     = $approvals[ $id ] ?? null;
		$supported = ! empty( $field['supported'] );
		$prefix    = $name . '[' . $id . ']';
		$control   = 'kzsm-approve-' . md5( $id );

		$notes = array();

		if ( null === $entry && $supported ) {
			$notes[] = '<span style="display:inline-block;padding:0 6px;border-radius:3px;background:#dbe7fb;color:#1d4ed8;font-weight:600;">' . esc_html__( 'New', 'kanzoo-store-manager' ) . '</span>';
		}

		if ( ! empty( $field['required'] ) ) {
			$notes[] = esc_html__( 'Required in ACF', 'kanzoo-store-manager' );
		}

		/*
		 * Whether the portal can follow the field's ACF conditions decides
		 * what the team will see, so the table says which it is: a field the
		 * portal cannot follow them for is shown all the time.
		 */
		if ( 'followed' === ( $field['conditional'] ?? '' ) ) {
			$notes[] = esc_html__( 'Shown only when another field has a certain value, in the portal as in ACF', 'kanzoo-store-manager' );
		} elseif ( ! empty( $field['conditional'] ) ) {
			$notes[] = esc_html__( 'Has conditions in ACF that the portal cannot follow, so the portal always shows it', 'kanzoo-store-manager' );
		}

		/*
		 * Two ways a field can be switched on here and still never reach the
		 * portal. Both are invisible from this page without being said: the
		 * page runs inside wp-admin, and each field looks fine on its own.
		 */
		$warnings = array();

		if ( $supported && null !== $entry && $entry['enabled'] && in_array( $id, AcfFieldProvider::not_loaded(), true ) ) {
			$warnings[] = esc_html__( 'Switched on, but the portal cannot show it: WordPress loads this field only inside the WordPress admin, not when the portal asks for it. Ask whoever built your site to register its field group on ACF’s acf/init hook for every request, not only for the admin.', 'kanzoo-store-manager' );
		}

		if ( $supported && ! empty( $field['sharesName'] ) ) {
			$warnings[] = esc_html(
				sprintf(
					/* translators: %s: other fields with the same name, as "Group › Field". */
					__( 'Has the same name as %s. The portal shows one field for each name, so only one of them can appear. Switch on just one, or give the other a different name in ACF.', 'kanzoo-store-manager' ),
					implode( ', ', array_map( 'strval', (array) $field['sharesName'] ) )
				)
			);
		}

		$description = sprintf(
			'<label for="%1$s"><strong>%2$s</strong></label><br><span class="description"><code>%3$s</code> · %4$s</span>%5$s',
			esc_attr( $control ),
			esc_html( (string) ( $field['label'] ?? '' ) ),
			esc_html( (string) ( $field['name'] ?? '' ) ),
			esc_html( (string) ( $field['type'] ?? '' ) ),
			( array() === $notes ? '' : '<br><span class="description">' . implode( ' · ', $notes ) . '</span>' )
			. ( array() === $warnings ? '' : '<br><span class="kzsm-field-warning" style="color:#b32d2e;">' . implode( '<br>', $warnings ) . '</span>' )
		);

		if ( ! $supported ) {
			printf(
				'<tr><td>—</td><td>%1$s</td><td colspan="4"><span style="color:#996800;">%2$s</span></td></tr>',
				$description, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts above.
				esc_html( sprintf( /* translators: %s: why the field cannot be offered. */ __( 'Not available in Store Manager. %s', 'kanzoo-store-manager' ), (string) ( $field['reason'] ?? '' ) ) )
			);

			return;
		}

		echo '<tr>';

		printf(
			'<td><input type="hidden" name="%1$s[enabled]" value="0"><input type="checkbox" id="%2$s" name="%1$s[enabled]" value="1" data-kzsm-approval%3$s></td>',
			esc_attr( $prefix ),
			esc_attr( $control ),
			checked( null !== $entry && $entry['enabled'], true, false )
		);

		printf( '<td>%s</td>', $description ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts above.

		printf(
			'<td><input type="text" class="regular-text" style="width:100%%;" name="%1$s[label]" value="%2$s" placeholder="%3$s" aria-label="%4$s"></td>',
			esc_attr( $prefix ),
			esc_attr( null !== $entry ? (string) $entry['label'] : '' ),
			esc_attr( (string) ( $field['label'] ?? '' ) ),
			esc_attr( sprintf( /* translators: %s: field label. */ __( 'Label your team sees for %s', 'kanzoo-store-manager' ), (string) ( $field['label'] ?? '' ) ) )
		);

		$section  = null !== $entry ? (string) $entry['section'] : '';
		$sections = array(
			''                   => sprintf( /* translators: %s: ACF field group title. */ __( 'Its own group (%s)', 'kanzoo-store-manager' ), $group_title ),
			'product_details'    => __( 'Product Details', 'kanzoo-store-manager' ),
			'additional_content' => __( 'Additional Information', 'kanzoo-store-manager' ),
		);

		printf( '<td><select name="%1$s[section]" aria-label="%2$s">', esc_attr( $prefix ), esc_attr__( 'Section', 'kanzoo-store-manager' ) );

		foreach ( $sections as $value => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $value ), selected( $section, $value, false ), esc_html( $label ) );
		}

		echo '</select></td>';

		printf(
			'<td><input type="number" step="1" style="width:5em;" name="%1$s[order]" value="%2$s" placeholder="%3$s" aria-label="%4$s"></td>',
			esc_attr( $prefix ),
			esc_attr( null !== $entry && null !== $entry['order'] ? (string) $entry['order'] : '' ),
			esc_attr__( 'Auto', 'kanzoo-store-manager' ),
			esc_attr__( 'Order', 'kanzoo-store-manager' )
		);

		printf(
			'<td><label><input type="checkbox" name="%1$s[readonly]" value="1"%2$s> %3$s</label><input type="hidden" name="%1$s[complete]" value="1"></td>',
			esc_attr( $prefix ),
			checked( null !== $entry && $entry['readonly'], true, false ),
			esc_html__( 'View only', 'kanzoo-store-manager' )
		);

		echo '</tr>';
	}

	/**
	 * Where a group of fields appears, in words.
	 *
	 * @param array<int, string> $scopes Scopes the group was found under.
	 */
	private function scope_label( array $scopes ): string {
		$product   = in_array( 'product', $scopes, true );
		$variation = in_array( 'variation', $scopes, true );

		if ( $product && $variation ) {
			return __( 'on products and variations', 'kanzoo-store-manager' );
		}

		return $variation ? __( 'on variations', 'kanzoo-store-manager' ) : __( 'on products', 'kanzoo-store-manager' );
	}

	/**
	 * One row of the extra fields table.
	 *
	 * @param int                  $index Row index.
	 * @param array<string, mixed> $field Stored field, if any.
	 */
	private function render_field_row( int $index, array $field ): void {
		$name = sprintf( '%s[custom_fields][%d]', Settings::OPTION, $index );

		echo '<tr>';

		printf(
			'<td><input type="text" class="regular-text code" name="%s[key]" value="%s" placeholder="%s" style="width:100%%;"></td>',
			esc_attr( $name ),
			esc_attr( (string) ( $field['key'] ?? '' ) ),
			esc_attr__( 'e.g. material', 'kanzoo-store-manager' )
		);

		printf(
			'<td><input type="text" class="regular-text" name="%s[label]" value="%s" placeholder="%s" style="width:100%%;"></td>',
			esc_attr( $name ),
			esc_attr( (string) ( $field['label'] ?? '' ) ),
			esc_attr__( 'e.g. Material', 'kanzoo-store-manager' )
		);

		$this->render_row_select( $name . '[type]', (string) ( $field['type'] ?? 'text' ), $this->field_type_labels(), __( 'Kind of value', 'kanzoo-store-manager' ) );

		printf(
			'<td><textarea name="%s[options]" rows="3" style="width:100%%;" placeholder="%s">%s</textarea></td>',
			esc_attr( $name ),
			esc_attr__( "small|Small\nlarge|Large", 'kanzoo-store-manager' ),
			esc_textarea( $this->options_as_text( $field['options'] ?? array() ) )
		);

		$this->render_row_select(
			$name . '[section]',
			(string) ( $field['section'] ?? 'product_details' ),
			array(
				'product_details'    => __( 'Product Details', 'kanzoo-store-manager' ),
				'additional_content' => __( 'Additional Information', 'kanzoo-store-manager' ),
			),
			__( 'Section', 'kanzoo-store-manager' )
		);

		$this->render_row_select(
			$name . '[scope]',
			(string) ( $field['scope'] ?? 'product' ),
			array(
				'product'   => __( 'Products', 'kanzoo-store-manager' ),
				'variation' => __( 'Each variation', 'kanzoo-store-manager' ),
			),
			__( 'Shown on', 'kanzoo-store-manager' )
		);

		// The hidden 0 is what lets an unticked box switch read-only off again.
		printf(
			'<td><input type="hidden" name="%1$s[readonly]" value="0"><label><input type="checkbox" name="%1$s[readonly]" value="1"%2$s> %3$s</label></td>',
			esc_attr( $name ),
			checked( ! empty( $field['readonly'] ), true, false ),
			esc_html__( 'View only', 'kanzoo-store-manager' )
		);

		echo '</tr>';
	}

	/**
	 * One drop-down cell in the extra fields table.
	 *
	 * A stored value the list does not name is offered as it is rather than
	 * dropped: otherwise the first entry would be selected in its place, and
	 * saving the tab would quietly change a field set up some other way.
	 *
	 * @param string                $name    Input name.
	 * @param string                $current Stored value.
	 * @param array<string, string> $choices Values and their labels.
	 * @param string                $label   Accessible name.
	 */
	private function render_row_select( string $name, string $current, array $choices, string $label ): void {
		if ( '' !== $current && ! isset( $choices[ $current ] ) ) {
			$choices[ $current ] = $current;
		}

		printf( '<td><select name="%1$s" aria-label="%2$s">', esc_attr( $name ), esc_attr( $label ) );

		foreach ( $choices as $value => $text ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( (string) $value ),
				selected( $current, (string) $value, false ),
				esc_html( $text )
			);
		}

		echo '</select></td>';
	}

	/**
	 * The field types an administrator may choose, in plain words.
	 *
	 * @return array<string, string>
	 */
	private function field_type_labels(): array {
		return array(
			'text'           => __( 'Short text', 'kanzoo-store-manager' ),
			'textarea'       => __( 'Long text', 'kanzoo-store-manager' ),
			'richtext'       => __( 'Formatted text', 'kanzoo-store-manager' ),
			'number'         => __( 'Number', 'kanzoo-store-manager' ),
			'email'          => __( 'Email address', 'kanzoo-store-manager' ),
			'url'            => __( 'Web address', 'kanzoo-store-manager' ),
			'date'           => __( 'Date', 'kanzoo-store-manager' ),
			'datetime'       => __( 'Date and time', 'kanzoo-store-manager' ),
			'select'         => __( 'Dropdown', 'kanzoo-store-manager' ),
			'multiselect'    => __( 'Several from a list', 'kanzoo-store-manager' ),
			'radio'          => __( 'One of several', 'kanzoo-store-manager' ),
			'checkbox_group' => __( 'Any of several', 'kanzoo-store-manager' ),
			'toggle'         => __( 'Yes or no', 'kanzoo-store-manager' ),
			'checkbox'       => __( 'Tick box', 'kanzoo-store-manager' ),
			'image'          => __( 'Image', 'kanzoo-store-manager' ),
			'gallery'        => __( 'Several images', 'kanzoo-store-manager' ),
			'file'           => __( 'File, such as a PDF', 'kanzoo-store-manager' ),
		);
	}

	/**
	 * Present a stored choice list as the text the textarea shows.
	 *
	 * @param mixed $options Stored options.
	 */
	private function options_as_text( $options ): string {
		if ( ! is_array( $options ) ) {
			return '';
		}

		$lines = array();

		foreach ( $options as $option ) {
			if ( ! is_array( $option ) || ! isset( $option['value'] ) ) {
				continue;
			}

			$value = (string) $option['value'];
			$label = (string) ( $option['label'] ?? $value );

			$lines[] = $value === $label ? $value : $value . '|' . $label;
		}

		return implode( "\n", $lines );
	}

	/**
	 * Diagnostics tab.
	 */
	private function render_diagnostics(): void {
		$report = ( new SiteInspector() )->report();

		$this->render_field_check();

		printf(
			'<p class="description" style="max-width:48em;">%s</p>',
			esc_html__( 'What this site actually contains. Use it to decide which custom product fields the portal should manage before switching the product editor on. Nothing listed here is editable in the portal until it is explicitly approved.', 'kanzoo-store-manager' )
		);

		$this->render_report_section( __( 'Environment', 'kanzoo-store-manager' ), $report['environment'] );
		$this->render_report_section( __( 'WooCommerce', 'kanzoo-store-manager' ), $report['woocommerce'] );
		$this->render_report_section( __( 'Theme', 'kanzoo-store-manager' ), $report['theme'] );
		$this->render_report_section( __( 'Portal route', 'kanzoo-store-manager' ), $report['portal'] );

		echo '<h2>' . esc_html__( 'Custom field systems', 'kanzoo-store-manager' ) . '</h2>';
		echo '<table class="widefat striped"><thead><tr>';
		printf( '<th>%s</th><th>%s</th>', esc_html__( 'System', 'kanzoo-store-manager' ), esc_html__( 'Detected', 'kanzoo-store-manager' ) );
		echo '</tr></thead><tbody>';

		foreach ( $report['frameworks'] as $framework ) {
			printf(
				'<tr><td>%s</td><td>%s</td></tr>',
				esc_html( (string) $framework['label'] ),
				$framework['present'] ? esc_html__( 'Yes', 'kanzoo-store-manager' ) : '—'
			);
		}

		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Full report', 'kanzoo-store-manager' ) . '</h2>';
		printf(
			'<p><button type="button" class="button" id="kzsm-copy-report">%s</button></p>',
			esc_html__( 'Copy report', 'kanzoo-store-manager' )
		);
		printf(
			'<textarea id="kzsm-report" readonly rows="18" class="large-text code" style="font-family:monospace;">%s</textarea>',
			esc_textarea( (string) wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) )
		);
	}

	/**
	 * The field check: why a field is, or is not, on a product in the portal.
	 *
	 * The answer is fetched from the REST API by the page's script, so that it
	 * is worked out outside wp-admin, where the portal runs.
	 */
	private function render_field_check(): void {
		printf( '<h2>%s</h2>', esc_html__( 'Check a product’s fields', 'kanzoo-store-manager' ) );
		printf(
			'<p class="description" style="max-width:48em;">%s</p>',
			esc_html__( 'Enter a product or variation number to see each ACF field meant for it and, for any the portal does not show, why not. A variation’s fields are checked on the variation itself. The check runs the way the portal does, outside the WordPress admin, and never shows what a field holds.', 'kanzoo-store-manager' )
		);
		printf(
			'<form id="kzsm-field-check"><p><label for="kzsm-field-check-id">%1$s</label> <input type="number" min="1" step="1" id="kzsm-field-check-id" class="small-text" required> <button type="submit" class="button" id="kzsm-field-check-run">%2$s</button></p></form>',
			esc_html__( 'Product or variation number', 'kanzoo-store-manager' ),
			esc_html__( 'Check', 'kanzoo-store-manager' )
		);
		echo '<div id="kzsm-field-check-result" aria-live="polite"></div>';
	}

	/**
	 * What the field check's script needs to ask and to answer.
	 *
	 * @return array<string, mixed>
	 */
	private function field_check_strings(): array {
		return array(
			'url'       => esc_url_raw( rest_url( 'kanzoo-store-manager/v1/diagnostics/fields/' ) ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'checking'  => __( 'Checking…', 'kanzoo-store-manager' ),
			'enterId'   => __( 'Enter a product or variation number.', 'kanzoo-store-manager' ),
			'failed'    => __( 'The check could not be run.', 'kanzoo-store-manager' ),
			/* translators: 1: product name, 2: product type, such as simple or variation, 3: how many of its ACF fields the portal shows, 4: how many it has. */
			'summary'   => __( '%1$s (%2$s): the portal shows %3$s of its %4$s ACF fields.', 'kanzoo-store-manager' ),
			'noFields'  => __( 'No ACF field group applies to this product, or none has fields.', 'kanzoo-store-manager' ),
			'noAcf'     => __( 'Advanced Custom Fields is not loaded when the portal asks, so the portal can show none of its fields.', 'kanzoo-store-manager' ),
			'readFail'  => __( 'Reading this product’s fields failed, so the portal shows none of them and a warning instead. The error log has the details.', 'kanzoo-store-manager' ),
			/* translators: %s: field group titles, separated by commas. */
			'byRole'    => __( 'These groups depend on the signed-in person’s role, and the check answers for you, an administrator. A store manager may see less: %s.', 'kanzoo-store-manager' ),
			'notLoaded' => __( 'Switched on, but not loaded when the portal asks, so never shown: its field group is registered only inside the WordPress admin, or the field was deleted since. Field keys:', 'kanzoo-store-manager' ),
			'columns'   => array(
				__( 'Group', 'kanzoo-store-manager' ),
				__( 'Field', 'kanzoo-store-manager' ),
				__( 'Kind', 'kanzoo-store-manager' ),
				__( 'Switched on', 'kanzoo-store-manager' ),
				__( 'Stored', 'kanzoo-store-manager' ),
				__( 'In the portal', 'kanzoo-store-manager' ),
			),
			'words'     => array(
				'yes'   => __( 'Yes', 'kanzoo-store-manager' ),
				'no'    => __( 'No', 'kanzoo-store-manager' ),
				'off'   => __( 'Off', 'kanzoo-store-manager' ),
				'empty' => __( 'Nothing', 'kanzoo-store-manager' ),
				'value' => __( 'A value', 'kanzoo-store-manager' ),
				'shown' => __( 'Shown', 'kanzoo-store-manager' ),
			),
		);
	}

	/**
	 * Render a flat key/value block of the report.
	 *
	 * @param string               $title  Section heading.
	 * @param array<string, mixed> $values Values.
	 */
	private function render_report_section( string $title, array $values ): void {
		printf( '<h2>%s</h2>', esc_html( $title ) );
		echo '<table class="widefat striped"><tbody>';

		foreach ( $values as $key => $value ) {
			if ( is_array( $value ) ) {
				$value = (string) wp_json_encode( $value );
			} elseif ( is_bool( $value ) ) {
				$value = $value ? __( 'Yes', 'kanzoo-store-manager' ) : __( 'No', 'kanzoo-store-manager' );
			} elseif ( null === $value ) {
				$value = '—';
			}

			printf(
				'<tr><th scope="row" style="width:220px;">%s</th><td><code>%s</code></td></tr>',
				esc_html( (string) $key ),
				esc_html( (string) $value )
			);
		}

		echo '</tbody></table>';
	}

	/**
	 * Render a text input row.
	 *
	 * @param string $key         Setting key.
	 * @param string $label       Field label.
	 * @param string $value       Current value.
	 * @param string $description Help text.
	 * @param string $placeholder Shown when the field is empty, so the client can
	 *                            see what the portal will be called if they leave
	 *                            it blank.
	 */
	private function text_row( string $key, string $label, string $value, string $description, string $placeholder = '' ): void {
		printf(
			'<tr><th scope="row"><label for="kzsm-%1$s">%2$s</label></th><td>
				<input type="text" id="kzsm-%1$s" class="regular-text" name="%3$s[%1$s]" value="%4$s" placeholder="%6$s">
				<p class="description">%5$s</p>
			</td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			esc_attr( Settings::OPTION ),
			esc_attr( $value ),
			esc_html( $description ),
			esc_attr( $placeholder )
		);
	}

	/**
	 * Render a checkbox row, with the hidden companion input that makes
	 * unchecking actually save.
	 *
	 * @param string $key         Setting key.
	 * @param string $label       Row label.
	 * @param string $text        Checkbox label.
	 * @param string $description Help text.
	 * @param bool   $checked     Current value.
	 */
	private function checkbox_row( string $key, string $label, string $text, string $description, bool $checked ): void {
		printf(
			'<tr><th scope="row">%1$s</th><td>
				<input type="hidden" name="%2$s[%3$s]" value="0">
				<label><input type="checkbox" name="%2$s[%3$s]" value="1"%4$s> %5$s</label>
				<p class="description">%6$s</p>
			</td></tr>',
			esc_html( $label ),
			esc_attr( Settings::OPTION ),
			esc_attr( $key ),
			checked( $checked, true, false ),
			esc_html( $text ),
			esc_html( $description )
		);
	}
}
