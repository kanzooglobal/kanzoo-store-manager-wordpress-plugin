<?php
/**
 * Reporting payloads.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Reports;

use Kanzoo\StoreManager\Permissions;

defined( 'ABSPATH' ) || exit;

/**
 * Shapes reporting data for the browser.
 *
 * Two rules hold throughout. A figure that cannot be produced is sent as null
 * and rendered as a dash, never as a zero, because "we sold nothing" and "we
 * cannot tell you" are different sentences. And no percentage is invented from
 * a period that took nothing: a rise from zero has no percentage, so none is
 * sent.
 */
final class ReportsPresenter {

	/**
	 * The figures a change is calculated for.
	 */
	private const COMPARED = array( 'netRevenue', 'orders', 'itemsSold', 'averageOrder' );

	/**
	 * The full reporting payload.
	 *
	 * @param DateRange                             $range        Range reported on.
	 * @param DateRange                             $comparison   Comparison period.
	 * @param array<string, mixed>|null             $revenue      Totals and series.
	 * @param array<string, float|int|null>|null    $previous     Comparison totals.
	 * @param array<int, array<string, mixed>>|null $products     Product performance rows.
	 * @param string                                $products_by  Which figure the products are ranked by.
	 * @param array<string, mixed>                  $availability Reporting data state.
	 *
	 * @return array<string, mixed>
	 */
	public function summary(
		DateRange $range,
		DateRange $comparison,
		?array $revenue,
		?array $previous,
		?array $products,
		string $products_by,
		array $availability
	): array {
		$headline = $this->headline( $range, $comparison, $revenue, $previous );

		return array_merge(
			$headline,
			array(
				'breakdown'     => $this->breakdown( $headline['totals'] ),
				'topProducts'   => null === $products ? null : $this->products( $products ),
				'topProductsBy' => $products_by,
				'availability'  => $availability,
			)
		);
	}

	/**
	 * The headline figures and series for a range.
	 *
	 * The dashboard shows the same figures as the top of the reports screen,
	 * so it builds them here rather than assembling a second, subtly different
	 * version of them.
	 *
	 * @param DateRange                          $range      Range reported on.
	 * @param DateRange                          $comparison Comparison period.
	 * @param array<string, mixed>|null          $revenue    Totals and series.
	 * @param array<string, float|int|null>|null $previous   Comparison totals.
	 *
	 * @return array<string, mixed>
	 */
	public function headline( DateRange $range, DateRange $comparison, ?array $revenue, ?array $previous ): array {
		$totals = is_array( $revenue ) && isset( $revenue['totals'] ) ? (array) $revenue['totals'] : null;
		$points = is_array( $revenue ) && isset( $revenue['points'] ) ? (array) $revenue['points'] : array();

		return array(
			'range'      => $range->to_array(),
			'comparison' => $comparison->to_array(),
			'interval'   => $range->interval(),
			'dateBasis'  => self::date_basis(),
			'totals'     => $totals,
			'previous'   => $previous,
			'change'     => $this->changes( $totals, $previous ),
			'points'     => $points,
		);
	}

	/**
	 * Which of an order's dates puts it in a period.
	 *
	 * WooCommerce Analytics does not count an order on the day it was placed
	 * unless it is told to. Its "Date type" setting chooses between the day
	 * an order was placed, paid for or completed, and it starts at paid: an
	 * order waiting on a bank transfer counts on the day the money arrives.
	 * The screen says which, rather than calling every order "placed". The
	 * fallback is the one WooCommerce itself uses for a value it does not
	 * recognise.
	 *
	 * @return string `placed`, `paid` or `completed`.
	 */
	public static function date_basis(): string {
		$bases = array(
			'date_created'   => 'placed',
			'date_paid'      => 'paid',
			'date_completed' => 'completed',
		);

		$setting = (string) get_option( 'woocommerce_date_type', 'date_paid' );

		return $bases[ $setting ] ?? 'paid';
	}

	/**
	 * Percentage changes against the comparison period.
	 *
	 * @param array<string, float|int|null>|null $totals   This period.
	 * @param array<string, float|int|null>|null $previous The period before.
	 *
	 * @return array<string, float|null>
	 */
	private function changes( ?array $totals, ?array $previous ): array {
		$changes = array();

		foreach ( self::COMPARED as $key ) {
			$changes[ $key ] = $this->change(
				is_array( $totals ) ? $totals[ $key ] ?? null : null,
				is_array( $previous ) ? $previous[ $key ] ?? null : null
			);
		}

		return $changes;
	}

	/**
	 * One percentage change, or null when the comparison cannot carry one.
	 *
	 * @param float|int|null $current  Value this period.
	 * @param float|int|null $previous Value the period before.
	 */
	private function change( $current, $previous ): ?float {
		if ( ! is_numeric( $current ) || ! is_numeric( $previous ) ) {
			return null;
		}

		$before = (float) $previous;

		/*
		 * Anything divided by nothing is not a percentage. The browser shows
		 * the two figures side by side instead, which is the honest way to say
		 * "from nothing to something".
		 */
		if ( abs( $before ) < 0.005 ) {
			return null;
		}

		return round( ( ( (float) $current - $before ) / abs( $before ) ) * 100, 1 );
	}

	/**
	 * How the headline sales figure is arrived at.
	 *
	 * Each line is a figure WooCommerce reports, in the order they combine, so
	 * the client can see where the number came from rather than being asked to
	 * trust it.
	 *
	 * The refunds line is the one exception, and it is taken from the others so
	 * the table adds up. From WooCommerce 10.2, stores on its newer refund
	 * records report refunds including the tax and delivery that were refunded.
	 * Those also come off the tax and delivery lines further down, so showing
	 * WooCommerce's figure here would take them off twice, and "before
	 * discounts, less discounts, less refunds" would no longer equal sales. What
	 * is shown is what came off sales: before discounts, less discounts, less
	 * sales. On older records that is exactly WooCommerce's own refunds figure.
	 *
	 * @param array<string, float|int|null>|null $totals Totals for the period.
	 *
	 * @return array<int, array<string, mixed>>|null
	 */
	private function breakdown( ?array $totals ): ?array {
		if ( null === $totals ) {
			return null;
		}

		$gross   = (float) ( $totals['grossSales'] ?? 0 );
		$coupons = (float) ( $totals['coupons'] ?? 0 );
		$net     = (float) ( $totals['netRevenue'] ?? 0 );

		// Rounded, and added to zero, so floating point leaves no -0 behind.
		$refunds = round( $gross - $coupons - $net, 6 ) + 0.0;

		return array(
			array(
				'key'   => 'grossSales',
				'value' => $gross,
				'sign'  => '',
			),
			array(
				'key'   => 'coupons',
				'value' => $coupons,
				'sign'  => '-',
			),
			array(
				'key'   => 'refunds',
				'value' => $refunds,
				'sign'  => '-',
			),
			array(
				'key'   => 'netRevenue',
				'value' => $net,
				'sign'  => '=',
			),
			array(
				'key'   => 'taxes',
				'value' => (float) ( $totals['taxes'] ?? 0 ),
				'sign'  => '+',
			),
			array(
				'key'   => 'shipping',
				'value' => (float) ( $totals['shipping'] ?? 0 ),
				'sign'  => '+',
			),
			array(
				'key'   => 'totalSales',
				'value' => (float) ( $totals['totalSales'] ?? 0 ),
				'sign'  => '=',
			),
		);
	}

	/**
	 * Resolve product performance rows into something a person can read.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows from the reporting tables.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function products( array $rows ): array {
		$ids = array();

		foreach ( $rows as $row ) {
			$id = (int) ( $row['productId'] ?? 0 );

			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}

		if ( array() !== $ids && function_exists( '_prime_post_caches' ) ) {
			// One pass for the whole list; without it each product below costs
			// its own pair of queries.
			_prime_post_caches( $ids, false, true );
		}

		$resolved = array();

		foreach ( $rows as $row ) {
			$resolved[] = $this->product( $row );
		}

		return $resolved;
	}

	/**
	 * One product performance row.
	 *
	 * @param array<string, mixed> $row Row from the reporting tables.
	 *
	 * @return array<string, mixed>
	 */
	private function product( array $row ): array {
		$id      = (int) ( $row['productId'] ?? 0 );
		$product = $id > 0 && function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
		$exists  = $product instanceof \WC_Product;

		/*
		 * A product can be sold and later deleted. It still earned the money,
		 * so it still belongs in the report; WooCommerce keeps the name it was
		 * sold under and that is what it is listed as.
		 */
		$recorded = trim( (string) ( $row['recordedName'] ?? '' ) );
		$name     = $exists ? $product->get_name() : $recorded;

		return array(
			'id'         => $id,
			'name'       => '' !== $name ? $name : __( 'A product that is no longer in your store', 'kanzoo-store-manager' ),
			'sku'        => $exists ? (string) $product->get_sku() : '',
			'image'      => $exists ? $this->thumbnail( (int) $product->get_image_id() ) : null,
			'itemsSold'  => (int) ( $row['itemsSold'] ?? 0 ),
			'netRevenue' => (float) ( $row['netRevenue'] ?? 0 ),
			'orders'     => (int) ( $row['orders'] ?? 0 ),
			'available'  => $exists,
			'canEdit'    => $exists && Permissions::can( 'products.edit', $id ),
		);
	}

	/**
	 * A small thumbnail, or null.
	 *
	 * @param int $image_id Attachment id.
	 *
	 * @return array<string, string>|null
	 */
	private function thumbnail( int $image_id ): ?array {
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
}
