<?php
/**
 * Technical logging.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Writes technical failures to the WooCommerce log.
 *
 * Client-facing messages never contain the detail written here. Passwords,
 * authentication tokens, API secrets and customer personal data are never
 * logged: callers pass an identifier, not a payload.
 */
final class Logger {

	/**
	 * WooCommerce log source.
	 */
	private const SOURCE = 'kanzoo-store-manager';

	/**
	 * Record an error.
	 *
	 * @param string               $message Short technical description.
	 * @param array<string, mixed> $context Non-sensitive context, e.g. ids.
	 */
	public static function error( string $message, array $context = array() ): void {
		self::write( 'error', $message, $context );
	}

	/**
	 * Record a warning.
	 *
	 * @param string               $message Short technical description.
	 * @param array<string, mixed> $context Non-sensitive context, e.g. ids.
	 */
	public static function warning( string $message, array $context = array() ): void {
		self::write( 'warning', $message, $context );
	}

	/**
	 * Record an informational event.
	 *
	 * @param string               $message Short technical description.
	 * @param array<string, mixed> $context Non-sensitive context, e.g. ids.
	 */
	public static function info( string $message, array $context = array() ): void {
		self::write( 'info', $message, $context );
	}

	/**
	 * Write to the WooCommerce logger when it is available.
	 *
	 * @param string               $level   Log level.
	 * @param string               $message Short technical description.
	 * @param array<string, mixed> $context Non-sensitive context.
	 */
	private static function write( string $level, string $message, array $context ): void {
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}

		$logger = wc_get_logger();

		if ( ! $logger ) {
			return;
		}

		if ( array() !== $context ) {
			$encoded  = wp_json_encode( self::redact( $context ) );
			$message .= ' ' . ( $encoded ? $encoded : '' );
		}

		$logger->log( $level, $message, array( 'source' => self::SOURCE ) );
	}

	/**
	 * Strip anything that looks like a credential out of log context.
	 *
	 * A defence in depth measure: callers are not supposed to pass these, and
	 * if one ever does, it does not reach disk.
	 *
	 * @param array<string, mixed> $context Raw context.
	 *
	 * @return array<string, mixed>
	 */
	private static function redact( array $context ): array {
		$sensitive = array( 'password', 'pass', 'pwd', 'token', 'secret', 'key', 'nonce', 'cookie', 'authorization', 'email' );
		$clean     = array();

		foreach ( $context as $key => $value ) {
			$needle = strtolower( (string) $key );
			$hit    = false;

			foreach ( $sensitive as $word ) {
				if ( false !== strpos( $needle, $word ) ) {
					$hit = true;
					break;
				}
			}

			if ( $hit ) {
				$clean[ $key ] = '[redacted]';
				continue;
			}

			$clean[ $key ] = is_scalar( $value ) || null === $value ? $value : '[omitted]';
		}

		return $clean;
	}
}
