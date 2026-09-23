<?php
/**
 * Shared validation.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Collects field-level errors and holds the rules shared across the portal.
 *
 * The portal answers a bad submission with "please check the highlighted
 * fields" plus a message attached to each offending field, never with a single
 * opaque failure. That only works if validation is collected rather than
 * thrown, which is what this class is for: every rule records an error and
 * carries on, so the person sees everything wrong at once instead of fixing one
 * field per round trip.
 */
final class Validator {

	/**
	 * The lowest stock quantity any screen accepts.
	 *
	 * Below zero, because WooCommerce lets stock go negative while backorders
	 * are allowed, and a stock take that could not record an oversell would be
	 * a stock take that lies.
	 */
	public const STOCK_MIN = -1000000;

	/**
	 * The highest stock quantity, or low-stock threshold, any screen accepts.
	 *
	 * One pair of bounds for the product editor, the variations screen and the
	 * stock screen. They used to disagree, so a quantity the editor had saved
	 * could not be saved again from the stock screen, and the only reason given
	 * was "Please enter a whole number."
	 */
	public const STOCK_MAX = 100000000;

	/**
	 * Errors collected so far, keyed by field.
	 *
	 * @var array<string, string>
	 */
	private array $errors = array();

	/**
	 * Record an error against a field.
	 *
	 * The first error on a field wins, so the most specific rule should run
	 * first and a later generic rule cannot overwrite it.
	 *
	 * @param string $field   Field key, as the client knows it.
	 * @param string $message Message, already translated, written for a person.
	 */
	public function add_error( string $field, string $message ): void {
		if ( ! isset( $this->errors[ $field ] ) ) {
			$this->errors[ $field ] = $message;
		}
	}

	/**
	 * Whether anything failed.
	 */
	public function has_errors(): bool {
		return array() !== $this->errors;
	}

	/**
	 * The collected errors.
	 *
	 * @return array<string, string>
	 */
	public function errors(): array {
		return $this->errors;
	}

	/**
	 * The collected errors as a REST error the client can render per field.
	 *
	 * @param string $code    Machine-readable error code.
	 * @param string $message Summary message, already translated.
	 */
	public function to_wp_error( string $code, string $message ): \WP_Error {
		return new \WP_Error(
			$code,
			$message,
			array(
				'status' => 422,
				'fields' => $this->errors,
			)
		);
	}

	/**
	 * Whether a value is acceptable as a price.
	 *
	 * An empty string is acceptable and means "no price", which is how a sale
	 * price is cleared.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function is_price( $value ): bool {
		if ( null === $value ) {
			return false;
		}

		$raw = trim( (string) $value );

		if ( '' === $raw ) {
			return true;
		}

		$normalized = self::to_price( $raw );

		return '' !== $normalized && is_numeric( $normalized ) && (float) $normalized >= 0;
	}

	/**
	 * Normalise a price into the decimal string WooCommerce stores.
	 *
	 * Runs the value through WooCommerce's own decimal formatter so a store
	 * using a comma as its decimal separator accepts what its owner types.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function to_price( $value ): string {
		$raw = trim( (string) $value );

		if ( '' === $raw ) {
			return '';
		}

		if ( function_exists( 'wc_format_decimal' ) ) {
			return (string) wc_format_decimal( $raw, false, true );
		}

		$normalized = str_replace( ',', '.', $raw );

		if ( ! is_numeric( $normalized ) ) {
			return '';
		}

		// Match wc_format_decimal()'s trim_zeros behaviour so both paths agree.
		if ( false !== strpos( $normalized, '.' ) ) {
			$normalized = rtrim( rtrim( $normalized, '0' ), '.' );
		}

		return '' === $normalized ? '0' : $normalized;
	}

	/**
	 * Whether a value is a whole number within an inclusive range.
	 *
	 * @param mixed    $value Raw value.
	 * @param int      $min   Lowest acceptable value.
	 * @param int|null $max   Highest acceptable value, or null for no ceiling.
	 */
	public static function is_integer_between( $value, int $min, ?int $max = null ): bool {
		if ( is_bool( $value ) || null === $value ) {
			return false;
		}

		$raw = trim( (string) $value );

		if ( '' === $raw || ! preg_match( '/^-?\d+$/', $raw ) ) {
			return false;
		}

		$number = (int) $raw;

		if ( $number < $min ) {
			return false;
		}

		return null === $max || $number <= $max;
	}

	/**
	 * Whether a value is a stock quantity any screen may save.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function is_stock_quantity( $value ): bool {
		return self::is_integer_between( $value, self::STOCK_MIN, self::STOCK_MAX );
	}

	/**
	 * What to say about a quantity that is not one, naming the range.
	 */
	public static function stock_quantity_message(): string {
		return sprintf(
			/* translators: 1: the lowest quantity that can be saved, 2: the highest. */
			__( 'Please enter a whole number from %1$s to %2$s.', 'kanzoo-store-manager' ),
			number_format_i18n( self::STOCK_MIN ),
			number_format_i18n( self::STOCK_MAX )
		);
	}

	/**
	 * Whether a value is a calendar date in `Y-m-d` form.
	 *
	 * An empty string is acceptable and means "no date", which is how one end
	 * of a sale schedule is cleared.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function is_date( $value ): bool {
		$raw = trim( (string) $value );

		if ( '' === $raw ) {
			return true;
		}

		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $parts ) ) {
			return false;
		}

		return checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] );
	}

	/**
	 * Whether a value is one of an allow-list.
	 *
	 * Comparison is strict on the string form, so `0` cannot match `false` and
	 * a numeric-looking value cannot match a different numeric-looking value.
	 *
	 * @param mixed              $value   Raw value.
	 * @param array<int, string> $allowed Allowed values.
	 */
	public static function is_one_of( $value, array $allowed ): bool {
		if ( is_array( $value ) || is_object( $value ) ) {
			return false;
		}

		return in_array( (string) $value, array_map( 'strval', $allowed ), true );
	}

	/**
	 * Read a submitted value as a boolean.
	 *
	 * Accepts both the JSON booleans a client sends and the string forms an
	 * HTML form produces.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function to_bool( $value ): bool {
		if ( is_string( $value ) ) {
			return in_array( strtolower( trim( $value ) ), array( '1', 'true', 'yes', 'on' ), true );
		}

		return (bool) $value;
	}

	/**
	 * Reduce a submitted list to unique positive integers.
	 *
	 * Deliberately strict rather than coercive. A plain `(int)` cast turns
	 * `true` into 1 and `"12abc"` into 12, either of which would arrive at a
	 * taxonomy call as a real term id that nobody chose. Anything that is not
	 * already a whole number is dropped instead.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $limit Most ids to accept, so one request cannot submit
	 *                     thousands of terms.
	 *
	 * @return array<int, int>
	 */
	public static function to_ids( $value, int $limit = 100 ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$ids = array();

		foreach ( $value as $candidate ) {
			if ( is_bool( $candidate ) || is_array( $candidate ) || is_object( $candidate ) || null === $candidate ) {
				continue;
			}

			if ( ! preg_match( '/^[1-9]\d*$/', trim( (string) $candidate ) ) ) {
				continue;
			}

			$id = (int) $candidate;

			if ( ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}

			if ( count( $ids ) >= $limit ) {
				break;
			}
		}

		return $ids;
	}

	/**
	 * Whether the first date is on or before the second.
	 *
	 * Both must already have passed `is_date()`. An empty date is open-ended
	 * and therefore never out of order.
	 *
	 * @param string $from Start date in `Y-m-d` form, or an empty string.
	 * @param string $to   End date in `Y-m-d` form, or an empty string.
	 */
	public static function is_ordered_range( string $from, string $to ): bool {
		$from = trim( $from );
		$to   = trim( $to );

		if ( '' === $from || '' === $to ) {
			return true;
		}

		return strcmp( $from, $to ) <= 0;
	}
}
