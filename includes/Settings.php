<?php
/**
 * Plugin settings storage.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager;

use Kanzoo\StoreManager\Fields\FieldApprovals;
use Kanzoo\StoreManager\Fields\FieldDefinition;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the single plugin option.
 *
 * Everything is stored in one option so that a settings read costs one cached
 * query, and so that uninstall has exactly one key to consider removing.
 */
final class Settings {

	public const OPTION = 'kzsm_settings';

	/**
	 * Most custom fields an administrator may approve.
	 *
	 * The editor renders every one of them on every product, so a list this
	 * long is already a design problem rather than a limit anybody meets.
	 */
	public const MAX_CUSTOM_FIELDS = 50;

	/**
	 * Cached settings for this request.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $cache = null;

	/**
	 * Default settings.
	 *
	 * Nothing here may be translated. `defaults()` is reached while the plugin
	 * is still starting up, before `init`, and WordPress 6.7 reports a text
	 * domain loaded that early as a mistake — in a notice the site owner sees.
	 * It is also simply wrong: the activation hook writes these defaults into
	 * the database, so a translated default would freeze one language into a
	 * site's settings for good.
	 *
	 * An empty value means "no choice has been made". The name the client
	 * actually sees is resolved at display time, in Branding.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'enabled'         => true,
			'route_base'      => 'manage',
			'allowed_roles'   => array( Capabilities::ROLE ),
			'block_admin'     => true,
			'hide_admin_bar'  => true,
			'branded_login'   => true,
			'portal_title'    => '',
			'store_name'      => '',
			'logo_id'         => 0,
			'logo_dark_id'    => 0,
			'icon_id'         => 0,
			'accent_color'    => '#4338ca',
			'support_label'   => '',
			'support_link'    => '',
			'modules'         => array(),
			'custom_fields'   => array(),

			/*
			 * Decisions about fields the portal found on its own, such as ACF's.
			 * Empty means nothing found that way is shown: a field on a product
			 * is not a field for the shop floor until an administrator says so.
			 */
			'field_approvals' => array(),
		);
	}

	/**
	 * All settings, merged over the defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		/**
		 * Filters the resolved plugin settings.
		 *
		 * @param array<string, mixed> $settings Resolved settings.
		 */
		return (array) apply_filters( 'kanzoo_store_manager_settings', self::stored() );
	}

	/**
	 * The settings as stored, merged over the defaults, before any filter.
	 *
	 * What a save starts from. Starting from all() would write whatever a
	 * filter adds into the stored option on the next save of any tab, where
	 * it would stay after the code that added it was removed.
	 *
	 * @return array<string, mixed>
	 */
	public static function stored(): array {
		if ( null === self::$cache ) {
			$stored = get_option( self::OPTION, array() );

			if ( ! is_array( $stored ) ) {
				$stored = array();
			}

			self::$cache = array_merge( self::defaults(), $stored );
		}

		return self::$cache;
	}

	/**
	 * A single setting.
	 *
	 * @param string $key      Setting key.
	 * @param mixed  $fallback Value returned when the key is unknown.
	 *
	 * @return mixed
	 */
	public static function get( string $key, $fallback = null ) {
		$all = self::all();

		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Drop the in-request cache.
	 */
	public static function flush(): void {
		self::$cache = null;
	}

	/**
	 * Sanitise a partial settings payload.
	 *
	 * Only keys present in the payload are returned, so callers can safely
	 * submit a subset without clearing the rest.
	 *
	 * @param array<string, mixed> $values Raw values.
	 *
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $values ): array {
		$clean = array();

		if ( array_key_exists( 'enabled', $values ) ) {
			$clean['enabled'] = self::to_bool( $values['enabled'] );
		}

		if ( array_key_exists( 'block_admin', $values ) ) {
			$clean['block_admin'] = self::to_bool( $values['block_admin'] );
		}

		if ( array_key_exists( 'branded_login', $values ) ) {
			$clean['branded_login'] = self::to_bool( $values['branded_login'] );
		}

		if ( array_key_exists( 'hide_admin_bar', $values ) ) {
			$clean['hide_admin_bar'] = self::to_bool( $values['hide_admin_bar'] );
		}

		if ( array_key_exists( 'route_base', $values ) ) {
			$clean['route_base'] = self::sanitize_route_base( (string) $values['route_base'] );
		}

		if ( array_key_exists( 'portal_title', $values ) ) {
			// Empty means "use the default name", which Branding resolves in the
			// reader's own language. Storing the translated literal here would
			// pin the portal to whichever language the settings were last saved in.
			$clean['portal_title'] = sanitize_text_field( (string) $values['portal_title'] );
		}

		if ( array_key_exists( 'store_name', $values ) ) {
			$clean['store_name'] = sanitize_text_field( (string) $values['store_name'] );
		}

		foreach ( array( 'logo_id', 'logo_dark_id', 'icon_id' ) as $attachment ) {
			if ( array_key_exists( $attachment, $values ) ) {
				$clean[ $attachment ] = max( 0, (int) $values[ $attachment ] );
			}
		}

		if ( array_key_exists( 'support_label', $values ) ) {
			$clean['support_label'] = sanitize_text_field( (string) $values['support_label'] );
		}

		if ( array_key_exists( 'support_link', $values ) ) {
			$clean['support_link'] = self::sanitize_support_link( (string) $values['support_link'] );
		}

		if ( array_key_exists( 'accent_color', $values ) ) {
			$color = sanitize_hex_color( (string) $values['accent_color'] );

			$clean['accent_color'] = $color ? $color : self::defaults()['accent_color'];
		}

		if ( array_key_exists( 'allowed_roles', $values ) ) {
			$clean['allowed_roles'] = self::sanitize_roles( $values['allowed_roles'] );
		}

		if ( array_key_exists( 'modules', $values ) && is_array( $values['modules'] ) ) {
			$modules = array();

			foreach ( $values['modules'] as $module_id => $state ) {
				$module_id = sanitize_key( (string) $module_id );

				if ( '' !== $module_id ) {
					$modules[ $module_id ] = self::to_bool( $state );
				}
			}

			$clean['modules'] = $modules;
		}

		if ( array_key_exists( 'custom_fields', $values ) ) {
			$clean['custom_fields'] = self::sanitize_custom_fields( $values['custom_fields'] );
		}

		if ( array_key_exists( 'field_approvals', $values ) ) {
			$clean['field_approvals'] = FieldApprovals::sanitize( $values['field_approvals'] );
		}

		return $clean;
	}

	/**
	 * Normalise the custom field list an administrator approved.
	 *
	 * The list is the allow-list the portal's custom field system runs on, so
	 * it is cleaned here rather than trusted: an entry whose key is reserved,
	 * or whose type the editor cannot render, is dropped rather than stored,
	 * because a field the editor cannot render correctly but saves anyway is
	 * how a value gets destroyed.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function sanitize_custom_fields( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$fields = array();
		$seen   = array();

		foreach ( $value as $raw ) {
			if ( ! is_array( $raw ) ) {
				continue;
			}

			$definition = FieldDefinition::from_array( $raw );

			if ( null === $definition || isset( $seen[ $definition->key() ] ) ) {
				continue;
			}

			$seen[ $definition->key() ] = true;

			$stored = $definition->to_array();

			unset( $stored['editable'] );

			$fields[] = $stored;

			if ( count( $fields ) >= self::MAX_CUSTOM_FIELDS ) {
				break;
			}
		}

		return $fields;
	}

	/**
	 * Normalise where the client goes for help.
	 *
	 * An administrator may type a web address or an email address, because both
	 * are reasonable answers to "where do they get help", and neither is
	 * obviously the one the field wants. An email becomes a `mailto:` link;
	 * anything else has to survive URL sanitisation and use a scheme a link can
	 * safely carry, which rules out `javascript:` and `data:`.
	 *
	 * @param string $value Raw value.
	 */
	public static function sanitize_support_link( string $value ): string {
		$value = trim( $value );

		if ( '' === $value ) {
			return '';
		}

		if ( is_email( $value ) ) {
			return 'mailto:' . sanitize_email( $value );
		}

		if ( 0 === strpos( strtolower( $value ), 'mailto:' ) ) {
			$address = sanitize_email( substr( $value, 7 ) );

			return is_email( $address ) ? 'mailto:' . $address : '';
		}

		if ( false === strpos( $value, '//' ) && false === strpos( $value, ':' ) ) {
			$value = 'https://' . $value;
		}

		return (string) esc_url_raw( $value, array( 'http', 'https' ) );
	}

	/**
	 * Normalise the portal route base to a safe single path segment.
	 *
	 * @param string $value Raw value.
	 */
	public static function sanitize_route_base( string $value ): string {
		$value = trim( $value, "/ \t\n\r\0\x0B" );
		$value = sanitize_title( $value );

		if ( '' === $value ) {
			return self::defaults()['route_base'];
		}

		return $value;
	}

	/**
	 * Keep only role slugs that actually exist on this site.
	 *
	 * @param mixed $roles Raw roles value.
	 *
	 * @return array<int, string>
	 */
	private static function sanitize_roles( $roles ): array {
		if ( ! is_array( $roles ) ) {
			return array();
		}

		$existing = array_keys( (array) wp_roles()->roles );
		$clean    = array();

		foreach ( $roles as $role ) {
			$role = sanitize_key( (string) $role );

			if ( '' !== $role && in_array( $role, $existing, true ) && ! in_array( $role, $clean, true ) ) {
				$clean[] = $role;
			}
		}

		return $clean;
	}

	/**
	 * Interpret checkbox-ish and JSON-ish truthy values consistently.
	 *
	 * Public because the field approvals are stored inside these settings and
	 * cleaned by the same rule as every other switch on the screen.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function to_bool( $value ): bool {
		if ( is_string( $value ) ) {
			return in_array( strtolower( $value ), array( '1', 'true', 'yes', 'on' ), true );
		}

		return (bool) $value;
	}
}
