<?php
/**
 * PSR-4 style autoloader.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager;

defined( 'ABSPATH' ) || exit;

/**
 * Maps the plugin namespace onto the plugin's directory layout.
 *
 * The plugin deliberately has no Composer runtime dependency so that it can be
 * installed from a plain zip on any host.
 */
final class Autoloader {

	/**
	 * Namespace prefix to directory map.
	 *
	 * Ordered longest prefix first: `...\Modules\Dashboard\Service` must resolve
	 * to `modules/Dashboard/Service.php`, not `includes/Modules/...`.
	 *
	 * @var array<string, string>
	 */
	private const PREFIXES = array(
		'Kanzoo\\StoreManager\\Integrations\\' => 'integrations/',
		'Kanzoo\\StoreManager\\Modules\\'      => 'modules/',
		'Kanzoo\\StoreManager\\'               => 'includes/',
	);

	/**
	 * Register the autoloader with SPL.
	 */
	public static function register(): void {
		spl_autoload_register( array( self::class, 'load' ) );
	}

	/**
	 * Resolve and require a class file.
	 *
	 * @param string $class_name Fully qualified class name.
	 */
	public static function load( string $class_name ): void {
		foreach ( self::PREFIXES as $prefix => $directory ) {
			if ( 0 !== strpos( $class_name, $prefix ) ) {
				continue;
			}

			$relative = substr( $class_name, strlen( $prefix ) );
			$path     = KZSM_PLUGIN_DIR . $directory . str_replace( '\\', '/', $relative ) . '.php';

			if ( is_readable( $path ) ) {
				require_once $path;
			}

			return;
		}
	}
}
