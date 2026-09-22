/**
 * Value formatting.
 *
 * Money and dates are formatted with the store's own WooCommerce settings, not
 * with the browser's guesses: a store selling in one currency should never see
 * a total rendered in another.
 */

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

		let amount = grouped + ( fraction ? decimalSeparator + fraction : '' );

		if ( numeric < 0 ) {
			amount = `-${ amount }`;
		}

		switch ( this.currency.position ) {
			case 'right':
				return `${ amount }${ symbol }`;
			case 'left_space':
				return `${ symbol } ${ amount }`;
			case 'right_space':
				return `${ amount } ${ symbol }`;
			default:
				return `${ symbol }${ amount }`;
		}
	}

	/**
	 * Format an ISO date as a short, readable date.
	 *
	 * @param {string} iso ISO 8601 date string.
	 *
	 * @return {string} Formatted date.
	 */
	date( iso ) {
		const parsed = this.parse( iso );

		if ( ! parsed ) {
			return '—';
		}

		try {
			return new Intl.DateTimeFormat( this.locale, {
				day: 'numeric',
				month: 'short',
				year: 'numeric',
				timeZone: this.formats.timezone || undefined,
			} ).format( parsed );
		} catch ( error ) {
			return parsed.toLocaleDateString();
		}
	}

	/**
	 * Format an ISO date as a date and time.
	 *
	 * @param {string} iso ISO 8601 date string.
	 *
	 * @return {string} Formatted date and time.
	 */
	dateTime( iso ) {
		const parsed = this.parse( iso );

		if ( ! parsed ) {
			return '—';
		}

		try {
			return new Intl.DateTimeFormat( this.locale, {
				day: 'numeric',
				month: 'short',
				year: 'numeric',
				hour: 'numeric',
				minute: '2-digit',
				timeZone: this.formats.timezone || undefined,
			} ).format( parsed );
		} catch ( error ) {
			return parsed.toLocaleString();
		}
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

		const parsed = new Date( iso );

		return Number.isNaN( parsed.getTime() ) ? null : parsed;
	}
}

/**
 * Substitute `%s` style placeholders in a translated string.
 *
 * @param {string} template Template with `%s` or `%1$s` placeholders.
 * @param {...*}   values   Replacement values.
 *
 * @return {string} Interpolated string.
 */
export function sprintf( template, ...values ) {
	let index = 0;

	return String( template ).replace( /%(\d+\$)?s/g, ( match, position ) => {
		const target = position ? Number( position.slice( 0, -1 ) ) - 1 : index++;

		return values[ target ] !== undefined ? String( values[ target ] ) : match;
	} );
}
