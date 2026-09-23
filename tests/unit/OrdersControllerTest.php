<?php
/**
 * Authorising one order.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Modules\Orders\OrderPresenter;
use Kanzoo\StoreManager\Modules\Orders\OrderQuery;
use Kanzoo\StoreManager\Modules\Orders\OrdersController;
use Kanzoo\StoreManager\Modules\Orders\OrderWriter;
use Kanzoo\StoreManager\Settings;
use PHPUnit\Framework\TestCase;
use WC_Order;
use WC_Test_State;
use WP_REST_Request;

/**
 * Orders are authorised with the plural capability, because a meta capability
 * check on an order id is unreliable on the order tables. That makes two
 * things easy to lose: the order's id reaching the portal's own permission
 * filter, which is how a site limits who sees which orders, and the check that
 * the order is one the portal deals with at all. These tests hold both.
 */
final class OrdersControllerTest extends TestCase {

	/**
	 * Controller under test.
	 *
	 * @var OrdersController
	 */
	private OrdersController $controller;

	/**
	 * Reset the fixtures and register the routes the way WordPress would.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();
		Settings::flush();

		$GLOBALS['kzsm_test_caps']    = array( 'kzsm_access_manager', 'edit_shop_orders' );
		$GLOBALS['kzsm_test_filters'] = array();
		$GLOBALS['kzsm_test_routes']  = array();

		$presenter        = new OrderPresenter();
		$this->controller = new OrdersController( new OrderQuery( $presenter ), new OrderWriter(), $presenter );

		$this->controller->register_routes();
	}

	/**
	 * Clean up.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['kzsm_test_caps'], $GLOBALS['kzsm_test_filters'], $GLOBALS['kzsm_test_routes'] );

		parent::tearDown();
	}

	/**
	 * The permission callback WordPress would call for a route and method.
	 *
	 * @param string $route  Route, after the namespace.
	 * @param string $method HTTP method.
	 */
	private function permission( string $route, string $method ): callable {
		foreach ( $GLOBALS['kzsm_test_routes'] as $registered => $endpoints ) {
			if ( substr( $registered, -strlen( $route ) ) !== $route ) {
				continue;
			}

			foreach ( $endpoints as $key => $endpoint ) {
				if ( 'args' !== $key && in_array( $method, array_map( 'trim', explode( ',', $endpoint['methods'] ) ), true ) ) {
					return $endpoint['permission_callback'];
				}
			}
		}

		$this->fail( "No {$method} endpoint is registered for {$route}." );
	}

	/**
	 * A request for one order.
	 *
	 * @param int                  $id   Order id.
	 * @param array<string, mixed> $body JSON body.
	 */
	private function request( int $id, array $body = array() ): WP_REST_Request {
		$request = new WP_REST_Request();

		$request->set_param( 'id', $id );
		$request->set_body( (string) wp_json_encode( $body ) );

		return $request;
	}

	/**
	 * Store an order.
	 *
	 * @param int    $id     Order id.
	 * @param string $status Status.
	 */
	private function order( int $id, string $status ): WC_Order {
		$order = new WC_Order( $id, array( 'status' => $status ) );

		WC_Test_State::$orders[ $id ] = $order;

		return $order;
	}

	/**
	 * Each route for one order asks about that order.
	 */
	public function test_each_route_for_one_order_hands_its_id_to_the_permission_filter(): void {
		$asked = array();

		$GLOBALS['kzsm_test_filters']['kanzoo_store_manager_can'][] = static function ( bool $allowed, string $action, ?int $object_id ) use ( &$asked ): bool {
			$asked[] = array( $action, $object_id );

			return $allowed;
		};

		$routes = array(
			array( '/orders/(?P<id>[\d]+)', 'GET' ),
			array( '/orders/(?P<id>[\d]+)', 'PATCH' ),
			array( '/orders/(?P<id>[\d]+)/notes', 'POST' ),
		);

		foreach ( $routes as $route ) {
			$this->assertTrue( ( $this->permission( $route[0], $route[1] ) )( $this->request( 42 ) ) );
		}

		$this->assertSame(
			array(
				array( 'orders.read', 42 ),
				array( 'orders.edit', 42 ),
				array( 'orders.edit', 42 ),
			),
			$asked
		);
	}

	/**
	 * A site that limits orders per person can refuse one order and not the
	 * others.
	 */
	public function test_a_site_can_refuse_one_order(): void {
		$GLOBALS['kzsm_test_filters']['kanzoo_store_manager_can'][] = static function ( bool $allowed, string $action, ?int $object_id ): bool {
			return 42 === $object_id ? false : $allowed;
		};

		$read = $this->permission( '/orders/(?P<id>[\d]+)', 'GET' );

		$refused = $read( $this->request( 42 ) );

		$this->assertInstanceOf( \WP_Error::class, $refused );
		$this->assertSame( 'kzsm_forbidden', $refused->get_error_code() );
		$this->assertSame( 403, $refused->get_error_data()['status'] );
		$this->assertTrue( $read( $this->request( 43 ) ) );

		$note = $this->permission( '/orders/(?P<id>[\d]+)/notes', 'POST' );

		$this->assertInstanceOf( \WP_Error::class, $note( $this->request( 42 ) ) );
	}

	/**
	 * Somebody without the orders capability is refused whatever the id.
	 */
	public function test_the_orders_capability_is_still_required(): void {
		$GLOBALS['kzsm_test_caps'] = array( 'kzsm_access_manager' );

		$refused = ( $this->permission( '/orders/(?P<id>[\d]+)', 'PATCH' ) )( $this->request( 42 ) );

		$this->assertInstanceOf( \WP_Error::class, $refused );
		$this->assertSame( 'kzsm_forbidden', $refused->get_error_code() );
	}

	/**
	 * An order in a status the lists never show is answered as not there,
	 * and nothing is done to it.
	 *
	 * @dataProvider provide_hidden_statuses
	 *
	 * @param string $status Status the order is in.
	 */
	public function test_an_order_the_lists_never_show_cannot_be_opened_or_moved( string $status ): void {
		$order = $this->order( 42, $status );

		$read = $this->controller->get_order( $this->request( 42 ) );

		$this->assertInstanceOf( \WP_Error::class, $read );
		$this->assertSame( 'kzsm_order_not_found', $read->get_error_code() );
		$this->assertSame( 404, $read->get_error_data()['status'] );

		$moved = $this->controller->update_order( $this->request( 42, array( 'status' => 'processing' ) ) );

		$this->assertInstanceOf( \WP_Error::class, $moved );
		$this->assertSame( 'kzsm_order_not_found', $moved->get_error_code() );
		$this->assertSame( array(), $order->transitions );

		$noted = $this->controller->create_note( $this->request( 42, array( 'note' => 'Packed.' ) ) );

		$this->assertInstanceOf( \WP_Error::class, $noted );
		$this->assertSame( 'kzsm_order_not_found', $noted->get_error_code() );
		$this->assertSame( array(), $order->added_notes );
	}

	/**
	 * Hidden statuses.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function provide_hidden_statuses(): array {
		return array(
			'trashed'                       => array( 'trash' ),
			'checkout draft'                => array( 'checkout-draft' ),
			'left unfinished in wp-admin'   => array( 'auto-draft' ),
			'a draft'                       => array( 'draft' ),
			'a status nobody registers now' => array( 'awaiting-shipment' ),
		);
	}

	/**
	 * An ordinary order still opens, moves and takes a note.
	 */
	public function test_an_ordinary_order_still_opens_and_moves(): void {
		$order = $this->order( 42, 'on-hold' );

		$read = $this->controller->get_order( $this->request( 42 ) );

		$this->assertInstanceOf( \WP_REST_Response::class, $read );
		$this->assertSame( 42, $read->get_data()['data']['id'] );

		$moved = $this->controller->update_order( $this->request( 42, array( 'status' => 'processing' ) ) );

		$this->assertInstanceOf( \WP_REST_Response::class, $moved );
		$this->assertSame( 'processing', $order->transitions[0]['status'] ?? '' );

		$noted = $this->controller->create_note( $this->request( 42, array( 'note' => 'Packed.' ) ) );

		$this->assertInstanceOf( \WP_REST_Response::class, $noted );
		$this->assertSame( 'Packed.', $order->added_notes[0]['note'] ?? '' );
	}

	/**
	 * A status a plugin registers is one the lists show, so its orders open.
	 */
	public function test_an_order_in_a_status_a_plugin_registers_still_opens(): void {
		$GLOBALS['kzsm_test_filters']['wc_order_statuses'][] = static function ( array $statuses ): array {
			$statuses['wc-awaiting-shipment'] = 'Awaiting shipment';

			return $statuses;
		};

		$order = $this->order( 42, 'awaiting-shipment' );

		$this->assertInstanceOf( \WP_REST_Response::class, $this->controller->get_order( $this->request( 42 ) ) );

		$moved = $this->controller->update_order( $this->request( 42, array( 'status' => 'completed' ) ) );

		$this->assertInstanceOf( \WP_REST_Response::class, $moved );
		$this->assertSame( 'completed', $order->transitions[0]['status'] ?? '' );
	}

	/**
	 * The status filter does not offer a status whose orders cannot be opened.
	 */
	public function test_the_status_filter_does_not_offer_checkout_drafts(): void {
		$GLOBALS['kzsm_test_filters']['wc_order_statuses'][] = static function ( array $statuses ): array {
			$statuses['wc-checkout-draft'] = 'Draft';

			return $statuses;
		};

		$offered = array_column( $this->controller->get_options()->get_data()['data']['statuses'], 'value' );

		$this->assertContains( 'processing', $offered );
		$this->assertNotContains( 'checkout-draft', $offered );
	}
}
