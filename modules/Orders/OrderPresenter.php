<?php
/**
 * Order payloads.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Orders;

defined( 'ABSPATH' ) || exit;

/**
 * Presents an order for the list and for the detail screen.
 *
 * Everything here goes through WooCommerce's order object rather than reading
 * the database, which is what makes the screen indifferent to where orders are
 * actually stored. With High-Performance Order Storage on, an order is a row in
 * its own table rather than a post; with it off, it is a post. Neither fact
 * reaches this class.
 *
 * The list row deliberately carries no address, no email and no line items. A
 * page of orders is a page of who, when and how much; the rest is only needed
 * once somebody opens one, and a list that carried it would put every
 * customer's address into a response nobody reads.
 */
final class OrderPresenter {

	/**
	 * A row for the orders table.
	 *
	 * @param \WC_Order $order Order.
	 *
	 * @return array<string, mixed>
	 */
	public function row( \WC_Order $order ): array {
		$created = $order->get_date_created();

		return array(
			'id'          => $order->get_id(),
			'number'      => (string) $order->get_order_number(),
			'status'      => $order->get_status(),
			'statusLabel' => self::status_label( $order->get_status() ),
			'customer'    => $this->customer_name( $order ),
			'createdAt'   => $created ? $created->date( 'c' ) : '',
			'total'       => (float) $order->get_total(),
			'currency'    => $order->get_currency(),
			'itemCount'   => (int) $order->get_item_count(),
			'isPaid'      => (bool) $order->get_date_paid(),
		);
	}

	/**
	 * The full record for the order screen.
	 *
	 * @param \WC_Order $order Order.
	 *
	 * @return array<string, mixed>
	 */
	public function detail( \WC_Order $order ): array {
		$created = $order->get_date_created();
		$paid    = $order->get_date_paid();
		$detail  = $this->row( $order );

		$detail['items']         = $this->items( $order );
		$detail['totals']        = $this->totals( $order );
		$detail['billing']       = $this->address( $order, 'billing' );
		$detail['shipping']      = $this->address( $order, 'shipping' );
		$detail['email']         = (string) $order->get_billing_email();
		$detail['phone']         = (string) $order->get_billing_phone();
		$detail['paymentMethod'] = (string) $order->get_payment_method_title();
		$detail['customerNote']  = (string) $order->get_customer_note();
		$detail['paidAt']        = $paid ? $paid->date( 'c' ) : '';
		$detail['createdAt']     = $created ? $created->date( 'c' ) : '';
		$detail['version']       = self::version_token( $order );
		$detail['needsPayment']  = $order->needs_payment();
		$detail['editUrl']       = $order->get_edit_order_url();

		/**
		 * Filters the order record served to the portal.
		 *
		 * @param array<string, mixed> $detail Order payload.
		 * @param \WC_Order            $order  The order.
		 */
		return (array) apply_filters( 'kanzoo_store_manager_order_detail', $detail, $order );
	}

	/**
	 * The lines on an order.
	 *
	 * @param \WC_Order $order Order.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function items( \WC_Order $order ): array {
		$items = array();

		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}

			$product = $item->get_product();

			$items[] = array(
				'id'        => $item->get_id(),

				/*
				 * The name stored on the line, not the product's current name.
				 * An order is a record of what was sold, and renaming a product
				 * afterwards must not rewrite what somebody bought.
				 */
				'name'      => (string) $item->get_name(),
				'quantity'  => (int) $item->get_quantity(),
				'total'     => (float) $item->get_total(),
				'sku'       => $product instanceof \WC_Product ? (string) $product->get_sku() : '',
				'productId' => $product instanceof \WC_Product ? $product->get_id() : 0,
				'image'     => $this->item_image( $product ),
			);
		}

		return $items;
	}

	/**
	 * The money on an order.
	 *
	 * @param \WC_Order $order Order.
	 *
	 * @return array<string, float>
	 */
	private function totals( \WC_Order $order ): array {
		return array(
			'subtotal' => (float) $order->get_subtotal(),
			'discount' => (float) $order->get_discount_total(),
			'shipping' => (float) $order->get_shipping_total(),
			'tax'      => (float) $order->get_total_tax(),
			'total'    => (float) $order->get_total(),
			'refunded' => (float) $order->get_total_refunded(),
		);
	}

	/**
	 * One of the order's addresses, already formatted.
	 *
	 * @param \WC_Order $order Order.
	 * @param string    $type  Either `billing` or `shipping`.
	 *
	 * @return array<string, string>
	 */
	private function address( \WC_Order $order, string $type ): array {
		$formatted = 'billing' === $type
			? $order->get_formatted_billing_address()
			: $order->get_formatted_shipping_address();

		return array(
			'name'      => 'billing' === $type
				? trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() )
				: trim( $order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name() ),

			/*
			 * Formatted by WooCommerce so it follows the country's own
			 * conventions. The portal would get this wrong for half the world
			 * if it assembled the lines itself.
			 */
			'formatted' => (string) $formatted,
		);
	}

	/**
	 * A thumbnail for an order line, or null.
	 *
	 * @param mixed $product Product, if it still exists.
	 *
	 * @return array<string, string>|null
	 */
	private function item_image( $product ): ?array {
		if ( ! $product instanceof \WC_Product ) {
			return null;
		}

		$image_id = (int) $product->get_image_id();

		if ( $image_id <= 0 ) {
			return null;
		}

		$src = wp_get_attachment_image_src( $image_id, 'thumbnail' );

		if ( ! $src ) {
			return null;
		}

		return array(
			'url' => (string) $src[0],
			'alt' => (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true ),
		);
	}

	/**
	 * The name to show for whoever placed the order.
	 *
	 * @param \WC_Order $order Order.
	 */
	private function customer_name( \WC_Order $order ): string {
		$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );

		if ( '' !== $name ) {
			return $name;
		}

		$company = trim( (string) $order->get_billing_company() );

		if ( '' !== $company ) {
			return $company;
		}

		return __( 'Guest', 'kanzoo-store-manager' );
	}

	/**
	 * A token that changes whenever the order does.
	 *
	 * An order's modified date is enough here: nothing about an order moves
	 * without WooCommerce writing the order, because even a payment gateway's
	 * callback goes through the same CRUD object. A product needs more, because
	 * a sale writes it too without anybody editing it (see VersionToken).
	 *
	 * @param \WC_Order $order Order.
	 */
	public static function version_token( \WC_Order $order ): string {
		$modified = $order->get_date_modified();

		return sprintf(
			'%s:%s',
			$modified ? (string) $modified->getTimestamp() : '0',
			$order->get_status()
		);
	}

	/**
	 * A status in the words WooCommerce itself uses.
	 *
	 * @param string $status Status key, with or without the `wc-` prefix.
	 */
	public static function status_label( string $status ): string {
		$statuses = function_exists( 'wc_get_order_statuses' ) ? (array) wc_get_order_statuses() : array();
		$key      = 0 === strpos( $status, 'wc-' ) ? $status : 'wc-' . $status;

		return isset( $statuses[ $key ] ) ? (string) $statuses[ $key ] : ucfirst( str_replace( '-', ' ', $status ) );
	}
}
