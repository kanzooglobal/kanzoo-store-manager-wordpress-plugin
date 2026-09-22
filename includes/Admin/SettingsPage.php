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
		$current = Settings::all();

		if ( ! is_array( $input ) ) {
			return $current;
		}

		$previous_base = Settings::sanitize_route_base( (string) ( $current['route_base'] ?? 'manage' ) );
		$merged        = array_merge( $current, Settings::sanitize( $input ) );

		// Changing the portal address changes the rewrite rules, so they have
		// to be rebuilt or the new address returns the theme's 404 page.
		if ( Settings::sanitize_route_base( (string) $merged['route_base'] ) !== $previous_base ) {
			add_action( 'shutdown', 'flush_rewrite_rules' );
		}

		Settings::flush();

		return $merged;
	}

	/**
	 * Load the media picker on this screen only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue( string $hook_suffix ): void {
		if ( false === strpos( $hook_suffix, self::SLUG ) ) {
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
		$settings = Settings::all();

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
		$settings = Settings::all();
		$logo_id  = (int) $settings['logo_id'];
		$logo_url = $logo_id ? wp_get_attachment_image_url( $logo_id, 'medium' ) : '';

		echo '<table class="form-table" role="presentation"><tbody>';

		$this->text_row(
			'portal_title',
			__( 'Portal name', 'kanzoo-store-manager' ),
			(string) $settings['portal_title'],
			__( 'Shown in the browser tab and above the navigation. The internal plugin name is never shown to the client.', 'kanzoo-store-manager' )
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

		printf(
			'<tr><th scope="row">%s</th><td>
				<div id="kzsm-logo-preview" style="margin-bottom:8px;">%s</div>
				<input type="hidden" id="kzsm-logo-id" name="%s[logo_id]" value="%s">
				<button type="button" class="button" id="kzsm-logo-choose">%s</button>
				<button type="button" class="button-link" id="kzsm-logo-remove"%s>%s</button>
				<p class="description">%s</p>
			</td></tr>',
			esc_html__( 'Logo', 'kanzoo-store-manager' ),
			$logo_url
				? sprintf( '<img src="%s" alt="" style="max-height:56px;width:auto;">', esc_url( $logo_url ) )
				: '<em>' . esc_html__( 'No logo set. The portal shows the store initials instead.', 'kanzoo-store-manager' ) . '</em>',
			esc_attr( Settings::OPTION ),
			esc_attr( (string) $logo_id ),
			esc_html__( 'Choose logo', 'kanzoo-store-manager' ),
			$logo_id ? '' : ' hidden',
			esc_html__( 'Remove', 'kanzoo-store-manager' ),
			esc_html__( 'A wide logo around 240 by 56 pixels works best.', 'kanzoo-store-manager' )
		);

		printf(
			'<tr><th scope="row"><label for="kzsm-accent">%s</label></th><td>
				<input type="color" id="kzsm-accent" name="%s[accent_color]" value="%s">
				<p class="description">%s</p>
			</td></tr>',
			esc_html__( 'Accent colour', 'kanzoo-store-manager' ),
			esc_attr( Settings::OPTION ),
			esc_attr( (string) $settings['accent_color'] ),
			esc_html__( 'Used for buttons, links and highlights. Hover and text colours are derived from it automatically so the result stays readable.', 'kanzoo-store-manager' )
		);

		echo '</tbody></table>';
	}

	/**
	 * Access tab.
	 */
	private function render_access_tab(): void {
		$settings = Settings::all();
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
			'hide_admin_bar',
			__( 'Toolbar', 'kanzoo-store-manager' ),
			__( 'Hide the WordPress toolbar for portal users', 'kanzoo-store-manager' ),
			__( 'Applies while they browse the public site. Administrators keep their toolbar.', 'kanzoo-store-manager' ),
			(bool) $settings['hide_admin_bar']
		);

		echo '</tbody></table>';

		printf(
			'<div class="notice notice-info inline"><p><strong>%s</strong> %s <code>%s</code></p></div>',
			esc_html__( 'Locked out?', 'kanzoo-store-manager' ),
			esc_html__( 'Add this line to wp-config.php to restore admin access for everyone, whatever these settings say:', 'kanzoo-store-manager' ),
			"define( 'KZSM_DISABLE_ADMIN_BLOCK', true );"
		);
	}

	/**
	 * Modules tab.
	 */
	private function render_modules_tab(): void {
		$registry = $this->plugin->modules();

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
				<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="%1$s[modules][%2$s]" value="1"%3$s> %4$s</label>',
				esc_attr( Settings::OPTION ),
				esc_attr( $module->id() ),
				checked( $registry->is_enabled( $module ), true, false ),
				esc_html( $module->label() )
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
		$fields    = (array) Settings::get( 'custom_fields', array() );
		$available = $this->plugin->fields()->available_providers();
		$rows      = max( 1, count( $fields ) ) + 3;

		printf( '<h2>%s</h2>', esc_html__( 'Extra product fields', 'kanzoo-store-manager' ) );
		printf(
			'<p class="description" style="max-width:46em;">%s</p>',
			esc_html__( 'Add a row for each piece of information your team should be able to edit on a product beyond the standard WooCommerce fields. Only the fields listed here are ever shown or saved by the portal. Leave the name blank to remove a row.', 'kanzoo-store-manager' )
		);

		if ( isset( $available['acf'] ) ) {
			printf(
				'<p class="description" style="max-width:46em;">%s</p>',
				esc_html__( 'Advanced Custom Fields was found. Its field groups attached to products appear in the portal automatically, so they do not need a row here.', 'kanzoo-store-manager' )
			);
		}

		echo '<table class="widefat striped" style="max-width:60em;margin-top:1em;"><thead><tr>';
		printf( '<th scope="col">%s</th>', esc_html__( 'Storage name', 'kanzoo-store-manager' ) );
		printf( '<th scope="col">%s</th>', esc_html__( 'Label shown to your team', 'kanzoo-store-manager' ) );
		printf( '<th scope="col">%s</th>', esc_html__( 'Kind of value', 'kanzoo-store-manager' ) );
		printf( '<th scope="col">%s</th>', esc_html__( 'Choices', 'kanzoo-store-manager' ) );
		echo '</tr></thead><tbody>';

		for ( $index = 0; $index < $rows; $index++ ) {
			$field = $fields[ $index ] ?? array();

			$this->render_field_row( $index, is_array( $field ) ? $field : array() );
		}

		echo '</tbody></table>';

		printf(
			'<p class="description" style="max-width:46em;">%s</p>',
			esc_html__( 'The storage name is the key the value is saved under. Use lowercase letters, numbers and underscores. Choices apply to the dropdown, radio and checklist kinds: enter one per line as value|Label, or just the label to use it as both.', 'kanzoo-store-manager' )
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

		printf( '<td><select name="%s[type]">', esc_attr( $name ) );

		foreach ( $this->field_type_labels() as $type => $label ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $type ),
				selected( (string) ( $field['type'] ?? 'text' ), $type, false ),
				esc_html( $label )
			);
		}

		echo '</select></td>';

		printf(
			'<td><textarea name="%s[options]" rows="3" style="width:100%%;" placeholder="%s">%s</textarea></td>',
			esc_attr( $name ),
			esc_attr__( "small|Small\nlarge|Large", 'kanzoo-store-manager' ),
			esc_textarea( $this->options_as_text( $field['options'] ?? array() ) )
		);

		echo '</tr>';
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
			'select'         => __( 'Dropdown', 'kanzoo-store-manager' ),
			'radio'          => __( 'One of several', 'kanzoo-store-manager' ),
			'checkbox_group' => __( 'Any of several', 'kanzoo-store-manager' ),
			'toggle'         => __( 'Yes or no', 'kanzoo-store-manager' ),
			'image'          => __( 'Image', 'kanzoo-store-manager' ),
			'gallery'        => __( 'Several images', 'kanzoo-store-manager' ),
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
	 */
	private function text_row( string $key, string $label, string $value, string $description ): void {
		printf(
			'<tr><th scope="row"><label for="kzsm-%1$s">%2$s</label></th><td>
				<input type="text" id="kzsm-%1$s" class="regular-text" name="%3$s[%1$s]" value="%4$s">
				<p class="description">%5$s</p>
			</td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			esc_attr( Settings::OPTION ),
			esc_attr( $value ),
			esc_html( $description )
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
