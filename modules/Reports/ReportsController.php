<?php
/**
 * Reporting endpoints.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Reports;

use Kanzoo\StoreManager\Rest\AbstractController;

defined( 'ABSPATH' ) || exit;

/**
 * Serves the reports screen.
 *
 * Read-only throughout: there is nothing here to write, so there is nothing
 * here that can be made to write. Both routes are authorized against
 * `reports.view`, which resolves to the same WooCommerce capability that
 * governs its own reports, so somebody who cannot see revenue in WooCommerce
 * cannot see it here either.
 */
final class ReportsController extends AbstractController {

	/**
	 * How many products the ranked list holds by default.
	 */
	private const DEFAULT_PRODUCTS = 8;

	/**
	 * The most products either route will rank.
	 */
	private const MAX_PRODUCTS = 20;

	/**
	 * Data access.
	 *
	 * @var ReportsQuery
	 */
	private ReportsQuery $query;

	/**
	 * Payload shaping.
	 *
	 * @var ReportsPresenter
	 */
	private ReportsPresenter $presenter;

	/**
	 * Constructor.
	 *
	 * @param ReportsQuery     $query     Data access.
	 * @param ReportsPresenter $presenter Payload shaping.
	 */
	public function __construct( ReportsQuery $query, ReportsPresenter $presenter ) {
		$this->query     = $query;
		$this->presenter = $presenter;
	}

	/**
	 * Register the reporting routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace(),
			'/reports',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_summary' ),
					'permission_callback' => $this->permission_for( 'reports.view' ),
					'args'                => $this->range_args(),
				),
			)
		);

		register_rest_route(
			$this->namespace(),
			'/reports/products',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_products' ),
					'permission_callback' => $this->permission_for( 'reports.view' ),
					'args'                => $this->range_args(),
				),
			)
		);
	}

	/**
	 * The whole reports screen in one response.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_summary( \WP_REST_Request $request ) {
		$range = $this->range( $request );

		if ( $range instanceof \WP_Error ) {
			return $range;
		}

		if ( ! $this->query->is_available() ) {
			return $this->respond( $this->unavailable( $range ) );
		}

		try {
			$comparison = $range->previous();
			$by         = $this->products_by( $request );

			$payload = $this->presenter->summary(
				$range,
				$comparison,
				$this->query->revenue( $range ),
				$this->query->totals_only( $comparison ),
				$this->query->top_products( $range, $by, $this->product_limit( $request ) ),
				$by,
				$this->availability()
			);
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Failed to build the reports summary' );
		}

		return $this->respond( $payload, array( 'generatedAt' => gmdate( 'c' ) ) );
	}

	/**
	 * The ranked product list on its own.
	 *
	 * Separate from the summary so changing what the list is ranked by does not
	 * make the site rebuild the revenue series it is not changing.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_products( \WP_REST_Request $request ) {
		$range = $this->range( $request );

		if ( $range instanceof \WP_Error ) {
			return $range;
		}

		if ( ! $this->query->is_available() ) {
			return $this->respond( null );
		}

		try {
			$rows = $this->query->top_products( $range, $this->products_by( $request ), $this->product_limit( $request ) );

			return $this->respond( null === $rows ? null : $this->presenter->products( $rows ) );
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Failed to build the product performance report' );
		}
	}

	/**
	 * The arguments both routes accept.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function range_args(): array {
		return array(
			'range'       => array(
				'type'              => 'string',
				'default'           => 'last_30_days',
				'enum'              => DateRange::PRESETS,
				'sanitize_callback' => 'sanitize_key',
			),
			'from'        => array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'to'          => array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'products_by' => array(
				'type'              => 'string',
				'default'           => 'net_revenue',
				'enum'              => array( 'net_revenue', 'items_sold' ),
				'sanitize_callback' => 'sanitize_key',
			),
			'products'    => array(
				'type'              => 'integer',
				'default'           => self::DEFAULT_PRODUCTS,
				'minimum'           => 1,
				'maximum'           => self::MAX_PRODUCTS,
				'sanitize_callback' => 'absint',
			),
		);
	}

	/**
	 * Resolve the requested range, or a client-safe error.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return DateRange|\WP_Error
	 */
	private function range( \WP_REST_Request $request ) {
		try {
			return DateRange::resolve(
				(string) $request->get_param( 'range' ),
				(string) $request->get_param( 'from' ),
				(string) $request->get_param( 'to' )
			);
		} catch ( \InvalidArgumentException $exception ) {
			return $this->error(
				'kzsm_invalid_date_range',
				__( 'Please choose a start date and an end date, with the start first.', 'kanzoo-store-manager' ),
				400
			);
		}
	}

	/**
	 * Which figure the product list is ranked by.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	private function products_by( \WP_REST_Request $request ): string {
		$by = (string) $request->get_param( 'products_by' );

		return 'items_sold' === $by ? 'items_sold' : 'net_revenue';
	}

	/**
	 * How many products to rank.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	private function product_limit( \WP_REST_Request $request ): int {
		$limit = (int) $request->get_param( 'products' );

		if ( $limit < 1 ) {
			$limit = self::DEFAULT_PRODUCTS;
		}

		return min( $limit, self::MAX_PRODUCTS );
	}

	/**
	 * What the reporting data can currently tell us.
	 *
	 * @return array<string, mixed>
	 */
	private function availability(): array {
		$backlog = $this->query->backlog();

		return array(
			'ready'            => true,
			'importing'        => (bool) $backlog['importing'],
			'pending'          => (int) $backlog['pending'],
			'scheduledMinutes' => (int) ( $backlog['scheduledMinutes'] ?? 0 ),
		);
	}

	/**
	 * The payload for a store whose reporting data is not available at all.
	 *
	 * @param DateRange $range Range that was asked for.
	 *
	 * @return array<string, mixed>
	 */
	private function unavailable( DateRange $range ): array {
		return $this->presenter->summary(
			$range,
			$range->previous(),
			null,
			null,
			null,
			'net_revenue',
			array(
				'ready'            => false,
				'importing'        => false,
				'pending'          => 0,
				'scheduledMinutes' => 0,
			)
		);
	}
}
