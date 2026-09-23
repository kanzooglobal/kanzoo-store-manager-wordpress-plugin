/**
 * Value formatting.
 *
 * Money and dates are formatted with the store's own WooCommerce settings, not
 * with the browser's guesses: a store selling in one currency should never see
 * a total rendered in another.
 */

/** A date with no time of day: a day in the calendar rather than an instant. */
const CALENDAR_DATE = /^\d{4}-\d{2}-\d{2}$/;

/**
 * Builds formatters from the bootstrap payload.
 */
export class Formatter {
	/**
	 * @param {Object} bootstrap Bootstrap payload.
	 */
	constructor( bootstrap ) {
		this.locale = bootstrap.locale || 'en-US';
		this.currency = bootstrap.currency || {};
		this.formats = bootstrap.formats || {};

		try {
			this.numberFormatter = new Intl.NumberFormat( this.locale );
		} catch ( error ) {
			this.numberFormatter = new Intl.NumberFormat( 'en-US' );
		}
	}

	/**
	 * Format an integer or decimal.
	 *
	 * @param {number} value Value.
	 *
	 * @return {string} Formatted number.
	 */
	number( value ) {
		const numeric = Number( value );

		return Number.isFinite( numeric ) ? this.numberFormatter.format( numeric ) : '—';
	}

	/**
	 * Format an amount using the store's currency settings.
	 *
	 * WooCommerce's own separators, decimal count and symbol position are used
	 * so the portal matches what the storefront and the emails show.
	 *
	 * @param {number} value Amount.
	 *
	 * @return {string} Formatted amount.
	 */
	money( value ) {
		const numeric = Number( value );

		if ( ! Number.isFinite( numeric ) ) {
			return '—';
		}

		const decimals = Number.isFinite( Number( this.currency.decimals ) ) ? Number( this.currency.decimals ) : 2;
		const decimalSeparator = this.currency.decimalSeparator ?? '.';
		const thousandSeparator = this.currency.thousandSeparator ?? ',';
		const symbol = this.currency.symbol ?? '';

		const fixed = Math.abs( numeric ).toFixed( decimals );
		const [ whole, fraction ] = fixed.split( '.' );
		const grouped = whole.replace( /\B(?=(\d{3})+(?!\d))/g, thousandSeparator );
		const amount = grouped + ( fraction ? decimalSeparator + fraction : '' );

		let formatted;

		switch ( this.currency.position ) {
			case 'right':
				formatted = `${ amount }${ symbol }`;
				break;
			case 'left_space':
				formatted = `${ symbol } ${ amount }`;
				break;
			case 'right_space':
				formatted = `${ amount } ${ symbol }`;
				break;
			default:
				formatted = `${ symbol }${ amount }`;
		}

		/*
		 * The sign goes in front of the whole amount, symbol included. Applied
		 * to the digits alone it lands between the symbol and the number —
		 * "£-2,026.21" — which is not how any currency is written.
		 */
		return numeric < 0 ? `-${ formatted }` : formatted;
	}

	/**
	 * Format an ISO date as a short, readable date.
	 *
	 * @param {string} iso ISO 8601 date string.
	 *
	 * @return {string} Formatted date.
	 */
	date( iso ) {
		return this.parts( iso, { day: 'numeric', month: 'short', year: 'numeric' } );
	}

	/**
	 * Format an ISO date as a time of day.
	 *
	 * @param {string} iso ISO 8601 date string.
	 *
	 * @return {string} Formatted time.
	 */
	time( iso ) {
		return this.parts( iso, { hour: 'numeric', minute: '2-digit' } );
	}

	/**
	 * Format an ISO date as a day and month, without the year.
	 *
	 * Used on chart axes, where the year is already established by the range
	 * and repeating it on ninety labels would crowd out the days.
	 *
	 * @param {string} iso ISO 8601 date string.
	 *
	 * @return {string} Formatted day.
	 */
	dayShort( iso ) {
		return this.parts( iso, { day: 'numeric', month: 'short' } );
	}

	/**
	 * Format an ISO date as a month and year.
	 *
	 * @param {string} iso ISO 8601 date string.
	 *
	 * @return {string} Formatted month.
	 */
	month( iso ) {
		return this.parts( iso, { month: 'short', year: 'numeric' } );
	}

	/**
	 * Format an ISO date as a year.
	 *
	 * @param {string} iso ISO 8601 date string.
	 *
	 * @return {string} Formatted year.
	 */
	year( iso ) {
		return this.parts( iso, { year: 'numeric' } );
	}

	/**
	 * Format a percentage change, signed.
	 *
	 * The value arrives already expressed as a percentage, so it is divided
	 * back down for Intl, which is the only thing that knows where the sign
	 * and the symbol belong in this language.
	 *
	 * @param {number} value Percentage, e.g. 12.3.
	 *
	 * @return {string} Formatted percentage.
	 */
	percent( value ) {
		const numeric = Number( value );

		if ( ! Number.isFinite( numeric ) ) {
			return '—';
		}

		try {
			return new Intl.NumberFormat( this.locale, {
				style: 'percent',
				signDisplay: 'exceptZero',
				maximumFractionDigits: 1,
			} ).format( numeric / 100 );
		} catch ( error ) {
			return `${ numeric > 0 ? '+' : '' }${ numeric }%`;
		}
	}

	/**
	 * Format a date with the given Intl options, in the store's timezone.
	 *
	 * @param {string} iso     ISO 8601 date string.
	 * @param {Object} options Intl.DateTimeFormat options.
	 *
	 * @return {string} Formatted date.
	 */
	parts( iso, options ) {
		const parsed = this.parse( iso );

		if ( ! parsed ) {
			return '—';
		}

		try {
			return new Intl.DateTimeFormat( this.locale, {
				...options,
				timeZone: this.zoneFor( iso ),
			} ).format( parsed );
		} catch ( error ) {
			return parsed.toLocaleString();
		}
	}

	/**
	 * Which timezone a value should be read in.
	 *
	 * A value carrying a time is an instant, and an instant is read in the
	 * store's timezone. A bare date is not an instant: a coupon that expires on
	 * the 30th expires on the 30th, and shifting it into a timezone would show
	 * it as the 29th to a store in the Americas.
	 *
	 * @param {string} iso ISO 8601 date string.
	 *
	 * @return {string|undefined} Timezone name.
	 */
	zoneFor( iso ) {
		return CALENDAR_DATE.test( String( iso ) ) ? 'UTC' : this.formats.timezone || undefined;
	}

	/**
	 * Format an ISO date as a date and time.
	 *
	 * @param {string} iso ISO 8601 date string.
	 *
	 * @return {string} Formatted date and time.
	 */
	dateTime( iso ) {
		return this.parts( iso, {
			day: 'numeric',
			month: 'short',
			year: 'numeric',
			hour: 'numeric',
			minute: '2-digit',
		} );
	}

	/**
	 * Parse an ISO date defensively.
	 *
	 * @param {string} iso ISO 8601 date string.
	 *
	 * @return {Date|null} Parsed date, or null.
	 */
	parse( iso ) {
		if ( ! iso ) {
			return null;
		}

		// Midday, so that reading the day back out cannot be moved across a
		// date boundary by any timezone on earth.
		const value = CALENDAR_DATE.test( String( iso ) ) ? `${ iso }T12:00:00Z` : iso;
		const parsed = new Date( value );

		return Number.isNaN( parsed.getTime() ) ? null : parsed;
	}
}

/**
 * Substitute `%s` style placeholders in a translated string.
 *
 * `%d` is filled the same way: the photo buttons' strings count with it, and
 * left alone it was read out to screen reader users as "Move photo %d
 * earlier".
 *
 * @param {string} template Template with `%s`, `%d` or `%1$s` placeholders.
 * @param {...*}   values   Replacement values.
 *
 * @return {string} Interpolated string.
 */
export function sprintf( template, ...values ) {
	let index = 0;

	return String( template ).replace( /%(\d+\$)?[sd]/g, ( match, position ) => {
		const target = position ? Number( position.slice( 0, -1 ) ) - 1 : index++;

		return values[ target ] !== undefined ? String( values[ target ] ) : match;
	} );
}
