/**
 * How a state is shown, in one place.
 *
 * The same order status was amber on one screen and blue on another before this
 * module existed. Every list, record and dashboard asks here, so a state has one
 * colour and one word wherever it appears (docs/UI-STANDARD-1.3.md, section 7).
 * The words themselves come from the server, which takes them from WooCommerce
 * and WordPress.
 */

import { badge } from './components.js';
import { sprintf } from '../core/format.js';

/** Order status to tone. A state that needs nobody's attention is neutral. */
const ORDER_TONES = {
	completed: 'success',
	processing: 'info',
	'on-hold': 'warning',
	pending: 'warning',
	failed: 'danger',
	cancelled: '',
	refunded: '',
	'checkout-draft': '',
};

/** Product visibility to tone. Published is the normal state, so it is quiet. */
const PRODUCT_TONES = {
	publish: 'success',
	future: 'info',
	pending: 'warning',
	draft: '',
	private: '',
};

/**
 * The tone an order status is shown in.
 *
 * @param {string} status WooCommerce order status, without its `wc-` prefix.
 *
 * @return {string} Badge tone.
 */
export function orderTone( status ) {
	return ORDER_TONES[ status ] ?? '';
}

/**
 * An order's status.
 *
 * @param {string} status Order status.
 * @param {string} label  Its name, from the server.
 *
 * @return {HTMLElement} Badge.
 */
export function orderStatusBadge( status, label ) {
	return badge( label, orderTone( status ), true );
}

/**
 * A product's visibility.
 *
 * @param {string} status Post status.
 * @param {string} label  Its name, from the server.
 *
 * @return {HTMLElement} Badge.
 */
export function productStatusBadge( status, label ) {
	const tone = PRODUCT_TONES[ status ] ?? '';

	return status === 'publish' ? badge( label, tone, false, { quiet: true } ) : badge( label, tone, true );
}

/**
 * A product's or variation's availability.
 *
 * Only an exception is coloured. Healthy stock is a quiet green dot and the
 * figure, because colouring every healthy row trains people to stop reading
 * the column, which defeats the point of it.
 *
 * @param {Object} strings Translated strings.
 * @param {Object} stock   `status`, `statusLabel`, `managed`, `quantity`, `isLow`.
 *
 * @return {HTMLElement} Badge.
 */
export function stockBadge( strings, stock ) {
	if ( stock.status === 'outofstock' ) {
		return badge( strings.outOfStock, 'danger', true );
	}

	if ( stock.status === 'onbackorder' ) {
		return badge( stock.statusLabel, 'warning', true );
	}

	if ( ! stock.managed || stock.quantity === null || stock.quantity === undefined ) {
		return badge( stock.statusLabel, 'success', false, { quiet: true } );
	}

	const label = sprintf( strings.unitsInStock, stock.quantity );

	return stock.isLow ? badge( label, 'warning', true ) : badge( label, 'success', false, { quiet: true } );
}
