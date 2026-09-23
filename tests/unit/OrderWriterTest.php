<?php
/**
 * Order writes.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Modules\Orders\OrderPresenter;
use Kanzoo\StoreManager\Modules\Orders\OrderWriter;
use PHPUnit\Framework\TestCase;
use WC_Order;
use WC_Test_State;

/**
 * An order is a record of a transaction that already happened, so the portal's
 * reach into one is deliberately small: move it along, or write a note on it.
 *
 * The status allow-list is the decision worth testing. WooCommerce has seven
 * statuses and the portal offers five, and the two it withholds are withheld
 * for reasons that would be easy to undo without noticing.
 */
final class OrderWriterTest extends TestCase {

	/**
	 * Writer under test.
	 *
	 * @var OrderWriter
	 */
	private OrderWriter $writer;

	/**
	 * Reset the fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();

		$this->writer = new OrderWriter();
	}

	/**
	 * Marking an order refunded is refused, because no money moves.
	 *
	 * Setting that status would tell whoever reads the order next — and on a
	 * store with accounting integrations, the books — that a customer was paid
	 * back when they were not. Refunds belong where the payment gateway is.
	 */
	public function test_refunded_cannot_be_set(): void {
		$order = new WC_Order( 5000 );

		$result = $this->writer->set_status( $order, 'refunded', '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_invalid_order_status', $result->get_error_code() );
		$this->assertSame( array(), $order->transitions );
		$this->assertSame( 'processing', $order->get_status() );
	}

	/**
	 * A gateway's conclusion is not a person's decision.
	 */
	public function test_failed_cannot_be_set(): void {
		$order = new WC_Order( 5000 );

		$result = $this->writer->set_status( $order, 'failed', '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( array(), $order->transitions );
	}

	/**
	 * Nor can a status WooCommerce has never heard of.
	 */
	public function test_an_invented_status_is_refused(): void {
		$order = new WC_Order( 5000 );

		$result = $this->writer->set_status( $order, 'out-for-delivery', '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( array(), $order->transitions );
	}

	/**
	 * The five fulfilment statuses go through, prefix or no prefix.
	 *
	 * @dataProvider provide_settable_statuses
	 *
	 * @param string $submitted The status as a request might name it.
	 * @param string $expected  The status WooCommerce should be asked for.
	 */
	public function test_a_fulfilment_status_is_applied( string $submitted, string $expected ): void {
		$order = new WC_Order( 5000 );

		$result = $this->writer->set_status( $order, $submitted, '' );

		$this->assertInstanceOf( WC_Order::class, $result );
		$this->assertCount( 1, $order->transitions );
		$this->assertSame( $expected, $order->transitions[0]['status'] );
	}

	/**
	 * Settable statuses, with and without WooCommerce's own prefix.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function provide_settable_statuses(): array {
		return array(
			'pending'       => array( 'pending', 'pending' ),
			'on hold'       => array( 'on-hold', 'on-hold' ),
			'completed'     => array( 'completed', 'completed' ),
			'cancelled'     => array( 'cancelled', 'cancelled' ),
			'with a prefix' => array( 'wc-completed', 'completed' ),
		);
	}

	/**
	 * The transition is fired, not the property set quietly.
	 *
	 * WooCommerce's update_status() is what moves stock, sends the customer's email and
	 * writes the order's own history. Setting the property and saving would
	 * change the label and nothing else, which looks like it worked.
	 */
	public function test_the_change_goes_through_the_transition(): void {
		$order = new WC_Order( 5000 );

		$this->writer->set_status( $order, 'completed', '' );

		$this->assertTrue( $order->transitions[0]['manual'], 'The change must be recorded as a person’s.' );
	}

	/**
	 * A change WooCommerce did not store is not reported as made.
	 *
	 * The case that matters is a refusal from a save hook. WooCommerce catches
	 * that inside the save and update_status() still answers true, and the
	 * order in hand carries the new status although nothing was stored. Only
	 * reading the order again tells the two apart.
	 *
	 * @dataProvider provide_refusals
	 *
	 * @param string $refusal How the change is refused.
	 */
	public function test_a_refused_change_is_reported_as_refused( string $refusal ): void {
		$order = new WC_Order( 5000, array( 'status' => 'processing' ) );

		WC_Test_State::$orders[5000] = $order;
		$order->refuse_status        = $refusal;

		$result = $this->writer->set_status( $order, 'completed', '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_order_status_refused', $result->get_error_code() );
		$this->assertSame( 422, $result->get_error_data()['status'] );
		$this->assertSame( 'processing', wc_get_order( 5000 )->get_status() );
	}

	/**
	 * The two ways WooCommerce refuses a status change.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function provide_refusals(): array {
		return array(
			'from a save hook, update_status() answering true' => array( 'save' ),
			'from the status-change action, update_status() answering false' => array( 'edit' ),
		);
	}

	/**
	 * A change the store carried further than asked was still made.
	 *
	 * A store that completes an order the moment it is processing moves it
	 * on from a status hook. The order no longer holds the status asked for,
	 * but it did leave the one it was in, so it is not reported as refused.
	 */
	public function test_a_change_the_store_carried_further_is_not_refused(): void {
		$order = new WC_Order( 5000, array( 'status' => 'on-hold' ) );
		$later = new WC_Order( 5000, array( 'status' => 'completed' ) );

		WC_Test_State::$orders[5000] = $later;

		$result = $this->writer->set_status( $order, 'processing', '' );

		$this->assertSame( $later, $result );
	}

	/**
	 * Moving an order to the status it is already in does nothing.
	 *
	 * Firing the transition again would re-send the customer's email for a
	 * change that did not happen.
	 */
	public function test_moving_to_the_current_status_does_nothing(): void {
		$order = new WC_Order( 5000, array( 'status' => 'completed' ) );

		$result = $this->writer->set_status( $order, 'completed', '' );

		$this->assertInstanceOf( WC_Order::class, $result );
		$this->assertSame( array(), $order->transitions );
	}

	/**
	 * A change built on a stale copy is refused.
	 */
	public function test_a_stale_change_is_refused(): void {
		$order = new WC_Order( 5000 );
		$stale = OrderPresenter::version_token( $order );

		// Somebody else moved it in the meantime.
		$order->seed( 'status', 'on-hold' );

		$result = $this->writer->set_status( $order, 'completed', $stale );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_order_conflict', $result->get_error_code() );
		$this->assertSame( array(), $order->transitions );
	}

	/**
	 * The token covers the status, not only the timestamp.
	 *
	 * A status can change twice within the same second, and an order moved to
	 * the wrong place and back would otherwise look untouched.
	 */
	public function test_the_token_includes_the_status(): void {
		$order = new WC_Order( 5000 );

		$before = OrderPresenter::version_token( $order );

		$order->seed( 'status', 'on-hold' );

		$this->assertNotSame( $before, OrderPresenter::version_token( $order ) );
	}

	/**
	 * A note is stored as plain text, however it arrives.
	 *
	 * Notes are shown back in the order's history and, when marked for the
	 * customer, emailed to them. There is nothing a note needs that plain text
	 * cannot express.
	 */
	public function test_a_note_is_stored_as_plain_text(): void {
		$order = new WC_Order( 5000 );

		$this->writer->add_note( $order, '<script>alert(1)</script>Packed and <b>ready</b>', false );

		$this->assertSame( 'alert(1)Packed and ready', $order->added_notes[0]['note'] );
	}

	/**
	 * An empty note is refused rather than recorded.
	 */
	public function test_an_empty_note_is_refused(): void {
		$order = new WC_Order( 5000 );

		$result = $this->writer->add_note( $order, "   \n  ", false );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( array(), $order->added_notes );
	}

	/**
	 * Whether the customer is emailed is carried through exactly as asked.
	 */
	public function test_a_customer_note_is_marked_as_one(): void {
		$order = new WC_Order( 5000 );

		$this->writer->add_note( $order, 'Your parcel is on its way.', true );
		$this->writer->add_note( $order, 'Packed by Sam.', false );

		$this->assertSame( 1, $order->added_notes[0]['customer'] );
		$this->assertSame( 0, $order->added_notes[1]['customer'] );
	}

	/**
	 * The screen is told what each status will do before anybody presses.
	 */
	public function test_transitions_say_what_they_will_do(): void {
		$order = new WC_Order( 5000 );

		$by_status = array();

		foreach ( $this->writer->transitions( $order ) as $transition ) {
			$by_status[ $transition['value'] ] = $transition;
		}

		$this->assertCount( 5, $by_status );
		$this->assertArrayNotHasKey( 'refunded', $by_status );

		$this->assertTrue( $by_status['completed']['reducesStock'] );
		$this->assertTrue( $by_status['processing']['reducesStock'] );
		$this->assertTrue( $by_status['on-hold']['reducesStock'] );
		$this->assertTrue( $by_status['cancelled']['restoresStock'] );
		$this->assertTrue( $by_status['pending']['restoresStock'] );
		$this->assertTrue( $by_status['processing']['current'], 'The order is already processing.' );
	}
}
