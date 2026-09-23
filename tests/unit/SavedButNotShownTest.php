<?php
/**
 * A change that was made but could not be shown.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Modules\Orders\OrderPresenter;
use Kanzoo\StoreManager\Modules\Orders\OrderQuery;
use Kanzoo\StoreManager\Modules\Orders\OrdersController;
use Kanzoo\StoreManager\Modules\Orders\OrderWriter;
use PHPUnit\Framework\TestCase;
use WC_Order;
use WC_Test_State;

/**
 * The response to a save is built after the save. When building it fails the
 * change has still been made, and the answer has to say so: "please try
 * again" on an order note that emails the customer would send it twice.
 */
final class SavedButNotShownTest extends TestCase {

	/**
	 * A stored order whose reading breaks.
	 */
	private function order(): WC_Order {
		WC_Test_State::reset();

		$order                = new WC_Order( 5000 );
		$order->break_reading = true;

		WC_Test_State::$orders[5000] = $order;

		return $order;
	}

	/**
	 * The controller, wired the way the plugin wires it.
	 */
	private function controller(): OrdersController {
		$presenter = new OrderPresenter();

		return new OrdersController( new OrderQuery( $presenter ), new OrderWriter(), $presenter );
	}

	/**
	 * A request carrying a JSON body.
	 *
	 * @param array<string, mixed> $body Body.
	 */
	private function request( array $body ): \WP_REST_Request {
		$request = new \WP_REST_Request( 'PATCH', '/kanzoo-store-manager/v1/orders/5000' );

		$request->set_body( (string) wp_json_encode( $body ) );
		$request->set_param( 'id', 5000 );

		return $request;
	}

	/**
	 * A status change that happened is not reported as a failure to retry.
	 */
	public function test_a_status_change_that_happened_says_so(): void {
		$order = $this->order();

		$result = $this->controller()->update_order( $this->request( array( 'status' => 'completed' ) ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_saved_not_shown', $result->get_error_code() );
		$this->assertSame( 'completed', $order->get_status(), 'The change was made.' );
	}

	/**
	 * A note that was added, and may have been emailed, says so too.
	 */
	public function test_a_note_that_was_added_says_so(): void {
		$order = $this->order();

		$result = $this->controller()->create_note( $this->request( array( 'note' => 'Packed and ready.' ) ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_saved_not_shown', $result->get_error_code() );
		$this->assertCount( 1, $order->added_notes );
	}
}
