<?php
/**
 * Coupon endpoints.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Coupons;

use Kanzoo\StoreManager\Rest\AbstractController;

defined( 'ABSPATH' ) || exit;

/**
 * Serves the coupon screens.
 *
 * Unlike orders, object-level capability checks are safe here: a coupon is a
 * post under both storage engines, and `shop_coupon` is registered with
 * `map_meta_cap`, so `edit_post` with an id answers the right question.
 *
 * As with products, the write endpoints declare almost no `args`. Declaring a
 * field makes WordPress materialise it with its default, which would destroy
 * the difference between "the client did not send this" and "the client sent
 * this empty" — and an empty box on a coupon means "no limit", which is a real
 * instruction rather than an absence.
 */
final class CouponsController extends AbstractController {

	/**
	 * Query service.
	 *
	 * @var CouponQuery
	 */
	private CouponQuery $query;

	/**
	 * Write service.
	 *
	 * @var CouponWriter
	 */
	private CouponWriter $writer;

	/**
	 * Presenter.
	 *
	 * @var CouponPresenter
	 */
	private CouponPresenter $presenter;

	/**
	 * Constructor.
	 *
	 * @param CouponQuery     $query     Query service.
	 * @param CouponWriter    $writer    Write service.
	 * @param CouponPresenter $presenter Presenter.
	 */
	public function __construct( CouponQuery $query, CouponWriter $writer, CouponPresenter $presenter ) {
		$this->query     = $query;
		$this->writer    = $writer;
		$this->presenter = $presenter;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace(),
			'/coupons',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_coupons' ),
					'permission_callback' => $this->permission_for( 'coupons.read' ),
					'args'                => array(
						'page'     => array(
							'type'              => 'integer',
							'default'           => 1,
							'sanitize_callback' => 'absint',
						),
						'per_page' => array(
							'type'              => 'integer',
							'default'           => 20,
							'sanitize_callback' => 'absint',
						),
						'search'   => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'filter'   => array(
							'type'              => 'string',
							'default'           => 'all',
							'sanitize_callback' => 'sanitize_key',
						),
						'orderby'  => array(
							'type'              => 'string',
							'default'           => 'date',
							'sanitize_callback' => 'sanitize_key',
						),
						'order'    => array(
							'type'              => 'string',
							'default'           => 'desc',
							'sanitize_callback' => 'sanitize_key',
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_coupon' ),
					'permission_callback' => $this->permission_for( 'coupons.create' ),
				),
			)
		);

		register_rest_route(
			$this->namespace(),
			'/coupons/options',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_options' ),
					'permission_callback' => $this->permission_for( 'coupons.read' ),
				),
			)
		);

		register_rest_route(
			$this->namespace(),
			'/coupons/(?P<id>[\d]+)',
			array(
				'args' => array(
					'id' => array(
						'description'       => __( 'The coupon to act on.', 'kanzoo-store-manager' ),
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_coupon' ),
					'permission_callback' => $this->permission_for_object( 'coupons.edit' ),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_coupon' ),
					'permission_callback' => $this->permission_for_object( 'coupons.edit' ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'trash_coupon' ),
					'permission_callback' => $this->permission_for_object( 'coupons.delete' ),
				),
			)
		);
	}

	/**
	 * A page of coupons.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function list_coupons( \WP_REST_Request $request ) {
		try {
			$result = $this->query->run(
				array(
					'page'     => (int) $request->get_param( 'page' ),
					'per_page' => min( self::MAX_PER_PAGE, (int) $request->get_param( 'per_page' ) ),
					'search'   => (string) $request->get_param( 'search' ),
					'filter'   => (string) $request->get_param( 'filter' ),
					'orderby'  => (string) $request->get_param( 'orderby' ),
					'order'    => (string) $request->get_param( 'order' ),
				)
			);
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Listing coupons failed' );
		}

		return $this->respond(
			$result['items'],
			array(
				'pagination' => array(
					'page'    => $result['page'],
					'perPage' => $result['per_page'],
					'total'   => $result['total'],
				),
			)
		);
	}

	/**
	 * The vocabulary the coupon editor needs.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_options(): \WP_REST_Response {
		$types = function_exists( 'wc_get_coupon_types' ) ? (array) wc_get_coupon_types() : array();
		$kinds = array();

		foreach ( $types as $value => $label ) {
			$kinds[] = array(
				'value' => (string) $value,
				'label' => (string) $label,
			);
		}

		return $this->respond(
			array(
				'discountTypes' => $kinds,
				'blank'         => $this->presenter->blank(),
				'limits'        => array(
					'maxList'   => CouponWriter::MAX_LIST,
					'maxEmails' => CouponWriter::MAX_EMAILS,
				),
			)
		);
	}

	/**
	 * One coupon.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_coupon( \WP_REST_Request $request ) {
		$coupon = $this->resolve_coupon( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $coupon ) ) {
			return $coupon;
		}

		try {
			return $this->respond( $this->presenter->detail( $coupon ) );
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Failed to show a coupon', array( 'coupon_id' => $coupon->get_id() ) );
		}
	}

	/**
	 * Create a coupon.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_coupon( \WP_REST_Request $request ) {
		$body = $request->get_json_params();
		$body = is_array( $body ) ? $body : array();

		try {
			$result = $this->writer->create( $body );
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Failed to create a coupon' );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		try {
			return $this->respond( $this->presenter->detail( $result ), array(), 201 );
		} catch ( \Throwable $exception ) {
			return $this->saved_but_not_shown( $exception, 'Showing a coupon after creating it failed', array( 'coupon_id' => $result->get_id() ) );
		}
	}

	/**
	 * Change a coupon.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_coupon( \WP_REST_Request $request ) {
		$coupon = $this->resolve_coupon( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $coupon ) ) {
			return $coupon;
		}

		$body    = $request->get_json_params();
		$body    = is_array( $body ) ? $body : array();
		$version = isset( $body['version'] ) ? (string) $body['version'] : '';

		unset( $body['version'] );

		try {
			$result = $this->writer->update( $coupon, $body, $version );
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Failed to update a coupon', array( 'coupon_id' => $coupon->get_id() ) );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		try {
			return $this->respond( $this->presenter->detail( $result ) );
		} catch ( \Throwable $exception ) {
			return $this->saved_but_not_shown( $exception, 'Showing a coupon after saving it failed', array( 'coupon_id' => $coupon->get_id() ) );
		}
	}

	/**
	 * Move a coupon to the trash.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function trash_coupon( \WP_REST_Request $request ) {
		$coupon = $this->resolve_coupon( (int) $request->get_param( 'id' ) );

		if ( is_wp_error( $coupon ) ) {
			return $coupon;
		}

		try {
			$result = $this->writer->trash( $coupon );
		} catch ( \Throwable $exception ) {
			return $this->unexpected( $exception, 'Failed to trash a coupon', array( 'coupon_id' => $coupon->get_id() ) );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $this->respond( $result );
	}

	/**
	 * Load a coupon this portal manages.
	 *
	 * @param int $coupon_id Coupon id.
	 *
	 * @return \WC_Coupon|\WP_Error
	 */
	private function resolve_coupon( int $coupon_id ) {
		/*
		 * The post type is checked as well as the id, because WC_Coupon happily
		 * constructs from any post id and would then present a product as a
		 * coupon with every field empty.
		 */
		$is_coupon = $coupon_id > 0 && 'shop_coupon' === get_post_type( $coupon_id );

		if ( ! $is_coupon ) {
			return $this->error(
				'kzsm_coupon_not_found',
				__( 'We could not find that coupon.', 'kanzoo-store-manager' ),
				404
			);
		}

		$coupon = new \WC_Coupon( $coupon_id );

		if ( $coupon->get_id() <= 0 ) {
			return $this->error(
				'kzsm_coupon_not_found',
				__( 'We could not find that coupon.', 'kanzoo-store-manager' ),
				404
			);
		}

		return $coupon;
	}
}
