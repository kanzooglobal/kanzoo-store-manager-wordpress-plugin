<?php
/**
 * Plugin container and boot sequence.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager;

use Kanzoo\StoreManager\Admin\Notices;
use Kanzoo\StoreManager\Admin\SettingsPage;
use Kanzoo\StoreManager\Fields\FieldRegistry;
use Kanzoo\StoreManager\Fields\Providers\MetaFieldProvider;
use Kanzoo\StoreManager\Integrations\Acf\AcfFieldProvider;
use Kanzoo\StoreManager\Modules\Account\AccountModule;
use Kanzoo\StoreManager\Modules\Coupons\CouponsModule;
use Kanzoo\StoreManager\Modules\Customers\CustomersModule;
use Kanzoo\StoreManager\Modules\Dashboard\DashboardModule;
use Kanzoo\StoreManager\Modules\Inventory\InventoryModule;
use Kanzoo\StoreManager\Modules\Orders\OrdersModule;
use Kanzoo\StoreManager\Modules\Products\ProductsModule;
use Kanzoo\StoreManager\Modules\Reports\ReportsModule;
use Kanzoo\StoreManager\Modules\ModuleInterface;
use Kanzoo\StoreManager\Modules\ModuleRegistry;
use Kanzoo\StoreManager\Rest\RestServer;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin together.
 *
 * Deliberately a small lazy registry rather than a dependency injection
 * container: the plugin has a dozen services, not a hundred, and a framework
 * here would be cost without benefit.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Module registry.
	 *
	 * @var ModuleRegistry|null
	 */
	private ?ModuleRegistry $modules = null;

	/**
	 * Frontend router.
	 *
	 * @var Router|null
	 */
	private ?Router $router = null;

	/**
	 * Branding service.
	 *
	 * @var Branding|null
	 */
	private ?Branding $branding = null;

	/**
	 * WordPress admin access control.
	 *
	 * @var AdminAccess|null
	 */
	private ?AdminAccess $admin_access = null;

	/**
	 * The branded sign-in screen.
	 *
	 * @var LoginScreen|null
	 */
	private ?LoginScreen $login_screen = null;

	/**
	 * REST server.
	 *
	 * @var RestServer|null
	 */
	private ?RestServer $rest = null;

	/**
	 * Custom field registry.
	 *
	 * @var FieldRegistry|null
	 */
	private ?FieldRegistry $fields = null;

	/**
	 * Administrator settings screen.
	 *
	 * @var SettingsPage|null
	 */
	private ?SettingsPage $settings_page = null;

	/**
	 * Administrator notices.
	 *
	 * @var Notices|null
	 */
	private ?Notices $notices = null;

	/**
	 * Whether boot() already ran.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Private constructor: use instance().
	 */
	private function __construct() {}

	/**
	 * The shared plugin instance.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Start the plugin.
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}

		$this->booted = true;

		add_action( 'init', array( $this, 'load_textdomain' ), 0 );

		$this->register_modules();

		$this->router()->boot();
		$this->admin_access()->boot();
		$this->login_screen()->boot();
		$this->rest()->boot();

		if ( is_admin() ) {
			$this->settings_page()->boot();
			$this->notices()->boot();
		}

		foreach ( $this->modules()->enabled() as $module ) {
			$module->boot();
		}

		/**
		 * Fires once the plugin has booted.
		 *
		 * The moment to register custom field providers, modules and navigation.
		 *
		 * @param Plugin $plugin Plugin container.
		 */
		do_action( 'kanzoo_store_manager_booted', $this );
	}

	/**
	 * Load translations.
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain(
			'kanzoo-store-manager',
			false,
			dirname( KZSM_PLUGIN_BASENAME ) . '/languages'
		);
	}

	/**
	 * The modules that ship with the plugin, in registration order.
	 *
	 * Public and static because the browser harness stands in for WordPress
	 * and has to register the same set. Kept as one list so a module added
	 * here cannot quietly go missing there, which is exactly what happened
	 * when the two were maintained separately.
	 *
	 * @return array<int, ModuleInterface>
	 */
	public static function default_modules(): array {
		return array(
			new DashboardModule(),
			new ProductsModule(),
			new InventoryModule(),
			new OrdersModule(),
			new CustomersModule(),
			new CouponsModule(),
			new ReportsModule(),
			new AccountModule(),
		);
	}

	/**
	 * Register the modules that ship with the plugin.
	 *
	 * Modules that are not yet implemented are not registered, so they do not
	 * appear in navigation and their routes resolve to the portal's "not found"
	 * state. The portal never ships a placeholder screen.
	 */
	private function register_modules(): void {
		$registry = $this->modules();

		foreach ( self::default_modules() as $module ) {
			$registry->register( $module );
		}

		/**
		 * Fires so integrations can register additional portal modules.
		 *
		 * @param ModuleRegistry $registry Module registry.
		 * @param Plugin         $plugin   Plugin container.
		 */
		do_action( 'kanzoo_store_manager_register_modules', $registry, $this );
	}

	/**
	 * Everything the browser needs to start the application.
	 *
	 * @param string $path Portal path being rendered.
	 *
	 * @return array<string, mixed>
	 */
	public function bootstrap_payload( string $path ): array {
		$user   = wp_get_current_user();
		$pretty = (bool) get_option( 'permalink_structure' );

		$payload = array(
			'version'      => KZSM_VERSION,
			'path'         => '/' . ltrim( Router::normalize_path( $path ), '/' ),
			'restUrl'      => esc_url_raw( rest_url( RestServer::NAMESPACE_V1 . '/' ) ),
			'nonce'        => wp_create_nonce( 'wp_rest' ),
			'router'       => array(
				'mode'     => $pretty ? 'path' : 'query',
				'base'     => $pretty ? $this->portal_base_path() : '/',
				'queryVar' => Router::QUERY_VAR,
			),
			'homeUrl'      => home_url( '/' ),
			'logoutUrl'    => wp_logout_url( home_url( '/' ) ),
			'branding'     => $this->branding()->to_array(),
			'navigation'   => $this->modules()->navigation(),
			'capabilities' => Permissions::snapshot(),
			'user'         => array(
				'id'          => (int) $user->ID,
				'displayName' => $user->display_name,
				'firstName'   => $user->first_name,
				'email'       => $user->user_email,
				'avatar'      => get_avatar_url( $user->ID, array( 'size' => 96 ) ),
				'isAdmin'     => Permissions::is_administrator(),
				'adminUrl'    => Permissions::is_administrator() ? admin_url() : '',
			),
			'locale'       => str_replace( '_', '-', get_user_locale() ),
			'formats'      => array(
				'date'     => (string) get_option( 'date_format', 'F j, Y' ),
				'time'     => (string) get_option( 'time_format', 'g:i a' ),
				'timezone' => wp_timezone_string(),
			),
			'currency'     => $this->currency_settings(),
			'i18n'         => Strings::all(),
		);

		/**
		 * Filters the bootstrap payload handed to the portal application.
		 *
		 * Anything added here is visible to the signed-in store manager, so it
		 * must already be safe for them to see.
		 *
		 * @param array<string, mixed> $payload Bootstrap payload.
		 * @param string               $path    Portal path being rendered.
		 */
		return (array) apply_filters( 'kanzoo_store_manager_bootstrap', $payload, $path );
	}

	/**
	 * The portal's URL path prefix, with leading and trailing slashes.
	 *
	 * The client router uses this to strip the prefix off `location.pathname`,
	 * so it has to match what the server actually serves, including when the
	 * site lives in a subdirectory.
	 */
	private function portal_base_path(): string {
		$path = wp_parse_url( Router::portal_url( '/' ), PHP_URL_PATH );

		if ( ! is_string( $path ) || '' === $path ) {
			return '/';
		}

		return '/' . trim( $path, '/' ) . '/';
	}

	/**
	 * Currency formatting rules, read from WooCommerce.
	 *
	 * @return array<string, mixed>
	 */
	private function currency_settings(): array {
		if ( ! Requirements::woocommerce_is_active() ) {
			return array();
		}

		return array(
			'code'              => get_woocommerce_currency(),
			'symbol'            => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
			'position'          => (string) get_option( 'woocommerce_currency_pos', 'left' ),
			'decimals'          => wc_get_price_decimals(),
			'decimalSeparator'  => wc_get_price_decimal_separator(),
			'thousandSeparator' => wc_get_price_thousand_separator(),
		);
	}

	/**
	 * The module registry, holding every registered portal section.
	 */
	public function modules(): ModuleRegistry {
		if ( null === $this->modules ) {
			$this->modules = new ModuleRegistry();
		}

		return $this->modules;
	}

	/**
	 * The frontend router, which owns the portal address.
	 */
	public function router(): Router {
		if ( null === $this->router ) {
			$this->router = new Router();
		}

		return $this->router;
	}

	/**
	 * The branding service, resolving what the client sees.
	 */
	public function branding(): Branding {
		if ( null === $this->branding ) {
			$this->branding = new Branding();
		}

		return $this->branding;
	}

	/**
	 * The wp-admin access control service.
	 */
	public function admin_access(): AdminAccess {
		if ( null === $this->admin_access ) {
			$this->admin_access = new AdminAccess();
		}

		return $this->admin_access;
	}

	/**
	 * The sign-in screen's branding.
	 */
	public function login_screen(): LoginScreen {
		if ( null === $this->login_screen ) {
			$this->login_screen = new LoginScreen();
		}

		return $this->login_screen;
	}

	/**
	 * The REST server, which registers the portal's endpoints.
	 */
	public function rest(): RestServer {
		if ( null === $this->rest ) {
			$this->rest = new RestServer( $this );
		}

		return $this->rest;
	}

	/**
	 * The custom field registry, resolving approved product fields.
	 */
	public function fields(): FieldRegistry {
		if ( null === $this->fields ) {
			$this->fields = new FieldRegistry();

			$this->fields->add_provider( new MetaFieldProvider() );

			/*
			 * ACF reports itself unavailable when it is not installed, so the
			 * provider is registered unconditionally and answers for itself.
			 * Its sections are named after the field groups they came from,
			 * which is the only place that mapping is known.
			 */
			$acf = new AcfFieldProvider();

			$this->fields->add_provider( $acf );

			/*
			 * Registered on the registry rather than on the WordPress filter,
			 * so that the product being edited always travels with the
			 * question. Which ACF groups exist depends on the product, and a
			 * filter callback would have to remember to ask for the extra
			 * arguments to find that out.
			 */
			$this->fields->add_section_source( array( $acf, 'register_sections' ) );
		}

		return $this->fields;
	}

	/**
	 * The administrator settings screen.
	 */
	public function settings_page(): SettingsPage {
		if ( null === $this->settings_page ) {
			$this->settings_page = new SettingsPage( $this );
		}

		return $this->settings_page;
	}

	/**
	 * The administrator notice service.
	 */
	public function notices(): Notices {
		if ( null === $this->notices ) {
			$this->notices = new Notices();
		}

		return $this->notices;
	}
}
