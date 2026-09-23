<?php
/**
 * Order writes.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Orders;

use Kanzoo\StoreManager\Support\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Moves an order through its statuses, and adds notes to it.
 *
 * The portal can change an order's status and write a note on it. It cannot
 * change what was bought, what it cost, or who bought it, because an order is a
 * record of a transaction that already happened and the portal has no business
 * rewriting one.
 *
 * Which statuses are offered is the interesting decision. WooCommerce has seven
 * and the portal offers five.
 *
 * `refunded` is withheld because the portal cannot refund money. Setting that
 * status marks an order refunded without anything being returned to the
 * customer, which is a lie told to whoever reads the order next, and on a store
 * with accounting integrations it is a lie told to the books as well. Refunds
 * belong in WooCommerce, where the payment gateway is.
 *
 * `failed` is withheld because it describes something a payment gateway
 * concluded, not something a person decides. An order a shopkeeper wants to
 * stop is cancelled.
 *
 * The five that remain all have consequences beyond the label, and the portal
 * states them rather than discovering them: moving to processing, on-hold or
 * completed reduces stock, moving to cancelled or pending puts it back, and
 * every one of them may send the customer an email.
 */
final class OrderWriter {

	/**
	 * The statuses this portal will set.
	 *
	 * @var array<int, string>
	 */
	public const STATUSES = array( 'pending', 'processing', 'on-hold', 'completed', 'cancelled' );

	/**
	 * Statuses whose transition reduces stock.
	 *
	 * @var array<int, string>
	 */
	public const REDUCES_STOCK = array( 'processing', 'on-hold', 'completed' );

	/**
	 * Statuses whose transition puts stock back.
	 *
	 * @var array<int, string>
	 */
	public const RESTORES_STOCK = array( 'pending', 'cancelled' );

	/**
	 * Longest note the portal will store.
	 */
	public const MAX_NOTE = 2000;

	/**
	 * Change an order's status.
	 *
	 * @param \WC_Order $order   Order.
	 * @param string    $status  Requested status.
	 * @param string    $version Version token the screen loaded.
	 * @param string    $note    Optional note to record with the change.
	 *
	 * @return \WC_Order|\WP_Error
	 */
	public function set_status( \WC_Order $order, string $status, string $version, string $note = '' ) {
		$status = 0 === strpos( $status, 'wc-' ) ? substr( $status, 3 ) : $status;

		if ( ! in_array( $status, self::STATUSES, true ) ) {
			return new \WP_Error(
				'kzsm_invalid_order_status',
				__( 'That is not a status this portal can set.', 'kanzoo-store-manager' ),
				array( 'status' => 400 )
			);
		}

		$conflict = $this->assert_version_matches( $order, $version );

		if ( null !== $conflict ) {
			return $conflict;
		}

		$before = $order->get_status();

		if ( $before === $status ) {
			return $order;
		}

		try {
			/*
			 * update_status() rather than set_status() plus save(): only the
			 * former fires the status transition, and the transition is what
			 * moves stock, sends the customer's email and writes the order's
			 * own note. Setting the property quietly would change the label
			 * and nothing else, which looks like it worked.
			 */
			$changed = $order->update_status(
				$status,
				'' === $note ? '' : $this->clean_note( $note ) . ' ',
				true
			);
		} catch ( \Throwable $exception ) {
			Logger::error(
				'Changing an order status failed: ' . $exception->getMessage(),
				array( 'order_id' => $order->get_id() )
			);

			return new \WP_Error(
				'kzsm_order_not_saved',
				__( 'That order could not be updated. Please try again.', 'kanzoo-store-manager' ),
				array( 'status' => 500 )
			);
		}

		$fresh  = wc_get_order( $order->get_id() );
		$stored = $fresh instanceof \WC_Order ? $fresh : $order;

		/*
		 * The answer from update_status() cannot be trusted to say whether the
		 * change was stored. It answers false only when something throws
		 * outside the save, such as a handler of the manual status-change
		 * action. An exception from the save itself, from a plugin refusing
		 * the change in a save hook or from the database, is caught inside
		 * WooCommerce's save(): it adds a note saying the save failed, fires
		 * the status-change hooks anyway, and update_status() answers true.
		 * The copy in hand then carries the new status although nothing was
		 * stored, so the order is read again and what it holds decides.
		 *
		 * Only a status still the same as before counts as refused. One that
		 * moved on past the one asked for, as a store that completes an
		 * order the moment it is processing does, was accepted.
		 */
		if ( false === $changed || $stored->get_status() === $before ) {
			return new \WP_Error(
				'kzsm_order_status_refused',
				__( 'Your store did not accept that change, so the order kept its status. Reload the order to see the note saying why. Your store may already have adjusted stock or emailed the customer, so check before trying again.', 'kanzoo-store-manager' ),
				array( 'status' => 422 )
			);
		}

		return $stored;
	}

	/**
	 * Add a note to an order.
	 *
	 * @param \WC_Order $order    Order.
	 * @param string    $note     Note text.
	 * @param bool      $customer Whether the customer is emailed the note.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public function add_note( \WC_Order $order, string $note, bool $customer = false ) {
		$note = $this->clean_note( $note );

		if ( '' === $note ) {
			return new \WP_Error(
				'kzsm_empty_note',
				__( 'Please write something before adding a note.', 'kanzoo-store-manager' ),
				array( 'status' => 400 )
			);
		}

		try {
			/*
			 * The third argument records the note as added by a person rather
			 * than by the system, so the order's history says who wrote it.
			 */
			$note_id = $order->add_order_note( $note, $customer ? 1 : 0, true );
		} catch ( \Throwable $exception ) {
			Logger::error(
				'Adding an order note failed: ' . $exception->getMessage(),
				array( 'order_id' => $order->get_id() )
			);

			return new \WP_Error(
				'kzsm_note_not_saved',
				__( 'That note could not be added. Please try again.', 'kanzoo-store-manager' ),
				array( 'status' => 500 )
			);
		}

		if ( ! $note_id ) {
			return new \WP_Error(
				'kzsm_note_not_saved',
				__( 'That note could not be added. Please try again.', 'kanzoo-store-manager' ),
				array( 'status' => 500 )
			);
		}

		return array(
			'id'       => (int) $note_id,
			'customer' => $customer,
		);
	}

	/**
	 * The notes already on an order.
	 *
	 * @param \WC_Order $order Order.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function notes( \WC_Order $order ): array {
		if ( ! function_exists( 'wc_get_order_notes' ) ) {
			return array();
		}

		$notes = wc_get_order_notes(
			array(
				'order_id' => $order->get_id(),
				'order_by' => 'date_created',
				'order'    => 'DESC',
			)
		);

		$items = array();

		foreach ( (array) $notes as $note ) {
			$items[] = array(
				'id'        => (int) ( $note->id ?? 0 ),
				'author'    => (string) ( $note->added_by ?? '' ),
				'content'   => wp_strip_all_tags( (string) ( $note->content ?? '' ) ),
				'customer'  => ! empty( $note->customer_note ),
				'createdAt' => isset( $note->date_created ) && $note->date_created instanceof \WC_DateTime
					? $note->date_created->date( 'c' )
					: '',
			);
		}

		return $items;
	}

	/**
	 * What changing to a status will actually do.
	 *
	 * Returned with the order so the screen can say it before the person
	 * presses, rather than afterwards.
	 *
	 * @param \WC_Order $order Order.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function transitions( \WC_Order $order ): array {
		$current     = $order->get_status();
		$transitions = array();

		foreach ( self::STATUSES as $status ) {
			$transitions[] = array(
				'value'         => $status,
				'label'         => OrderPresenter::status_label( $status ),
				'current'       => $current === $status,
				'reducesStock'  => in_array( $status, self::REDUCES_STOCK, true ),
				'restoresStock' => in_array( $status, self::RESTORES_STOCK, true ),
			);
		}

		return $transitions;
	}

	/**
	 * Reduce a note to plain text of a sensible length.
	 *
	 * Notes are shown back in the order's history and, when marked for the
	 * customer, emailed to them, so markup is stripped rather than filtered:
	 * there is nothing a note needs to express that plain text cannot.
	 *
	 * @param string $note Raw note.
	 */
	private function clean_note( string $note ): string {
		$note = trim( wp_strip_all_tags( $note ) );

		return mb_strlen( $note ) > self::MAX_NOTE ? mb_substr( $note, 0, self::MAX_NOTE ) : $note;
	}

	/**
	 * Refuse a change built on a stale copy of the order.
	 *
	 * @param \WC_Order $order   Order.
	 * @param string    $version Token the screen loaded.
	 */
	private function assert_version_matches( \WC_Order $order, string $version ): ?\WP_Error {
		if ( '' === $version ) {
			return null;
		}

		if ( OrderPresenter::version_token( $order ) === $version ) {
			return null;
		}

		return new \WP_Error(
			'kzsm_order_conflict',
			__( 'This order changed while you were looking at it. Reload to see where it is now.', 'kanzoo-store-manager' ),
			array( 'status' => 409 )
		);
	}
}
