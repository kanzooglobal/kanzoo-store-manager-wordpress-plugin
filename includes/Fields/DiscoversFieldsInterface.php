<?php
/**
 * Providers that find fields on their own.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * A field provider whose fields nobody listed for the portal.
 *
 * Two kinds of provider feed the editor, and they deserve different trust. One
 * serves fields an administrator typed into the plugin's settings, one at a
 * time, with a label and a kind: every one of them was put there on purpose.
 * The other reads fields out of another system — ACF's field groups — where a
 * field being attached to products says only that somebody wanted it stored on
 * a product. A wholesale cost, a supplier's reference, a sync flag from a feed
 * plugin: all of those live on products, and none of them is the shop floor's
 * to edit.
 *
 * A provider that implements this interface is the second kind. The registry
 * shows none of its fields until an administrator has approved each one, and
 * this interface is how the settings screen finds out what there is to approve,
 * including the fields the provider cannot offer at all and why.
 */
interface DiscoversFieldsInterface extends ProductFieldProviderInterface {

	/**
	 * Every field this provider can see on products and variations.
	 *
	 * Includes fields it cannot offer, so the administrator is told why a field
	 * they built is missing rather than left to wonder.
	 *
	 * @return array<int, array{
	 *     key: string,
	 *     title: string,
	 *     scopes: array<int, string>,
	 *     fields: array<int, array{
	 *         id: string,
	 *         name: string,
	 *         label: string,
	 *         type: string,
	 *         supported: bool,
	 *         reason: string,
	 *         required: bool,
	 *         conditional: bool
	 *     }>
	 * }> Groups of fields, in the provider's own order.
	 */
	public function discover(): array;
}
