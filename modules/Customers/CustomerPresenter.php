<?php
/**
 * Customer presentation.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Customers;

use Kanzoo\StoreManager\Modules\Orders\OrderPresenter;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a customer into the few facts a shopkeeper needs.
 *
 * What is left out matters more here than what is included. This screen exists
 * so somebody can see who their regulars are and look up what a person ordered
 * when they write in — not to be a customer database. So it carries a name, a
 * way to contact them, where they are, what they have spent and what they
 * bought, and nothing else. No account details, no roles, no notes, no
 * marketing consent, no history of anything but orders. Every one of those is
 * personal data that this screen has no use for, and data that is never sent is
 * data that cannot leak.
 */
final class CustomerPresenter {

	/**
	 * Order presenter, for the orders behind a customer.
	 *
	 * @var OrderPresenter
	 */
	private OrderPresenter $orders;

	/**
	 * Constructor.
	 *
	 * @param OrderPresenter $orders Order presenter.
	 */
	public function __construct( OrderPresenter $orders ) {
		$this->orders = $orders;
	}

	/**
	 * One row of the customers list.
	 *
	 * @param array<string, mixed> $row Analytics customer row.
	 *
	 * @return array<string, mixed>
	 */
	public function row( array $row ): array {
		return array(
			'id'           => isset( $row['id'] ) ? (int) $row['id'] : 0,
			'name'         => $this->name( $row ),
			'email'        => isset( $row['email'] ) ? (string) $row['email'] : '',
			'place'        => $this->place( $row ),
			'orders'       => isset( $row['orders_count'] ) ? (int) $row['orders_count'] : 0,
			'spent'        => isset( $row['total_spend'] ) ? (float) $row['total_spend'] : 0.0,
			'averageSpend' => isset( $row['avg_order_value'] ) ? (float) $row['avg_order_value'] : 0.0,
			'lastOrderAt'  => $this->date( $row['date_last_order'] ?? '' ),

			/*
			 * Whether they have an account, so the screen can say "guest"
			 * rather than leaving a blank where a link would be. The account
			 * itself is not reachable from the portal.
			 */
			'isGuest'      => empty( $row['user_id'] ),
		);
	}

	/**
	 * One customer, with their recent orders.
	 *
	 * @param array<string, mixed>  $row    Analytics customer row.
	 * @param array<int, \WC_Order> $orders Their orders, newest first.
	 *
	 * @return array<string, mixed>
	 */
	public function detail( array $row, array $orders ): array {
		$detail = $this->row( $row );

		$detail['firstOrderAt'] = $this->date( $row['date_registered'] ?? '' );
		$detail['country']      = isset( $row['country'] ) ? (string) $row['country'] : '';
		$detail['orderList']    = array_map(
			fn ( \WC_Order $order ) => $this->orders->row( $order ),
			$orders
		);

		return $detail;
	}

	/**
	 * What to call this person.
	 *
	 * @param array<string, mixed> $row Analytics customer row.
	 */
	private function name( array $row ): string {
		$name = trim( sprintf( '%s %s', (string) ( $row['first_name'] ?? '' ), (string) ( $row['last_name'] ?? '' ) ) );

		if ( '' !== $name ) {
			return $name;
		}

		$username = trim( (string) ( $row['username'] ?? '' ) );

		if ( '' !== $username ) {
			return $username;
		}

		/*
		 * An order can be placed with an email and nothing else. Showing the
		 * address is better than showing a blank row somebody cannot identify.
		 */
		return trim( (string) ( $row['email'] ?? '' ) );
	}

	/**
	 * Where they are, in the way an address is normally written.
	 *
	 * @param array<string, mixed> $row Analytics customer row.
	 */
	private function place( array $row ): string {
		$city    = trim( (string) ( $row['city'] ?? '' ) );
		$country = trim( (string) ( $row['country'] ?? '' ) );

		if ( '' !== $country && function_exists( 'WC' ) ) {
			$countries = WC()->countries;

			if ( is_object( $countries ) && method_exists( $countries, 'get_countries' ) ) {
				$names   = (array) $countries->get_countries();
				$country = isset( $names[ $country ] ) ? (string) $names[ $country ] : $country;
			}
		}

		return trim( implode( ', ', array_filter( array( $city, $country ) ) ), ', ' );
	}

	/**
	 * A stored date, as an instant the browser can read.
	 *
	 * @param mixed $value Stored value.
	 */
	private function date( $value ): string {
		$value = trim( (string) $value );

		if ( '' === $value ) {
			return '';
		}

		try {
			return ( new \DateTimeImmutable( $value, wp_timezone() ) )->format( 'c' );
		} catch ( \Throwable $exception ) {
			return '';
		}
	}
}
