<?php
/**
 * Writing variations.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Products;

use Kanzoo\StoreManager\Media\MediaLibrary;
use Kanzoo\StoreManager\Media\MediaPresenter;
use Kanzoo\StoreManager\Support\Logger;
use Kanzoo\StoreManager\Support\Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Creates, edits and removes the variations of a variable product.
 *
 * The same allow-list discipline as the product writer, for the same reason: a
 * variation carries shipping data, downloads, tax settings and third-party
 * metadata that this editor never shows, and a save must leave all of it alone.
 * Only the fields in `MANAGED` are ever set, and only the ones actually present
 * in the request.
 *
 * Generation deserves its own note. Filling in every missing combination of a
 * product's variation attributes is genuinely useful and genuinely dangerous:
 * a product with four attributes of five values each has 625 combinations, and
 * creating them is 625 posts nobody asked for. So generation is capped, it only
 * ever adds combinations that are missing, and it never touches or removes a
 * variation that already exists.
 */
final class VariationWriter {

	/**
	 * The only fields this writer will ever set.
	 *
	 * @var array<int, string>
	 */
	public const MANAGED = array(
		'enabled',
		'sku',
		'regularPrice',
		'salePrice',
		'saleFrom',
		'saleTo',
		'manageStock',
		'stockQuantity',
		'stockStatus',
		'backorders',
		'lowStockAmount',
		'description',
		'imageId',
		'attributes',
	);

	/**
	 * Most variations generation will create in one go.
	 *
	 * Chosen to be larger than any catalogue a person manages by hand and far
	 * smaller than a combinatorial explosion. Anything above it is a mistake
	 * in the attribute list rather than an intention.
	 */
	public const MAX_GENERATED = 100;

	/**
	 * Most variations one product may hold.
	 */
	public const MAX_VARIATIONS = 200;

	/**
	 * Image library, for checking submitted attachment ids.
	 *
	 * @var MediaLibrary
	 */
	private MediaLibrary $media;

	/**
	 * Constructor.
	 *
	 * @param MediaLibrary|null $media Image library.
	 */
	public function __construct( ?MediaLibrary $media = null ) {
		$this->media = $media ?? new MediaLibrary( new MediaPresenter() );
	}

	/**
	 * Add one variation to a product.
	 *
	 * @param \WC_Product_Variable $product   Parent product.
	 * @param array<string, mixed> $submitted Submitted body.
	 *
	 * @return \WC_Product_Variation|\WP_Error
	 */
	public function create( \WC_Product_Variable $product, array $submitted ) {
		$limit = $this->assert_room_for( $product, 1 );

		if ( null !== $limit ) {
			return $limit;
		}

		$variation = new \WC_Product_Variation();

		$variation->set_parent_id( $product->get_id() );
		$variation->set_status( 'publish' );

		return $this->apply_and_save( $product, $variation, $this->new_variation_fields( $submitted ) );
	}

	/**
	 * The fields of a new variation, with its combination always present.
	 *
	 * A variation created without naming its options covers every
	 * combination ("any"), and the duplicate check only ran when options were
	 * named. Two such requests made two identical variations; checking an
	 * empty combination is what catches the second.
	 *
	 * @param array<string, mixed> $submitted Submitted body.
	 *
	 * @return array<string, mixed>
	 */
	private function new_variation_fields( array $submitted ): array {
		return $this->managed_fields( $submitted ) + array( 'attributes' => array() );
	}

	/**
	 * Change one variation.
	 *
	 * @param \WC_Product_Variable  $product   Parent product.
	 * @param \WC_Product_Variation $variation Variation.
	 * @param array<string, mixed>  $submitted Submitted body.
	 * @param string                $version   Version token the editor loaded.
	 *
	 * @return \WC_Product_Variation|\WP_Error
	 */
	public function update( \WC_Product_Variable $product, \WC_Product_Variation $variation, array $submitted, string $version ) {
		$fields = $this->managed_fields( $submitted );

		// Before the empty-save shortcut: a save of custom fields alone sends
		// no managed fields, and must not skip the conflict check for that.
		$conflict = $this->assert_version_matches( $variation, $version, $fields, $submitted );

		if ( null !== $conflict ) {
			return $conflict;
		}

		// A save of custom fields alone still saves the variation, so its
		// version moves; ProductWriter::update() explains why.
		if ( array() === $fields ) {
			return empty( $submitted['customFields'] ) ? $variation : $this->persist( $product, $variation );
		}

		return $this->apply_and_save( $product, $variation, $fields );
	}

	/**
	 * Check a create or an update, writing nothing.
	 *
	 * The same checks create() and update() make, stopping before anything is
	 * stored, so the variation and its custom fields can be checked together.
	 *
	 * @param \WC_Product_Variable       $product   Parent product.
	 * @param \WC_Product_Variation|null $variation The variation being changed, or null for a new one.
	 * @param array<string, mixed>       $submitted Submitted body.
	 * @param string                     $version   Version token the editor loaded.
	 *
	 * @return true|\WP_Error
	 */
	public function check( \WC_Product_Variable $product, ?\WC_Product_Variation $variation, array $submitted, string $version = '' ) {
		$fields = null === $variation ? $this->new_variation_fields( $submitted ) : $this->managed_fields( $submitted );

		if ( null === $variation ) {
			$limit = $this->assert_room_for( $product, 1 );

			if ( null !== $limit ) {
				return $limit;
			}

			$variation = new \WC_Product_Variation();
			$variation->set_parent_id( $product->get_id() );
		} else {
			$conflict = $this->assert_version_matches( $variation, $version, $fields, $submitted );

			if ( null !== $conflict ) {
				return $conflict;
			}
		}

		$validator = new Validator();

		$this->validate( $validator, $product, $variation, $fields );

		return $validator->has_errors()
			? $validator->to_wp_error( 'kzsm_invalid_variation', __( 'Please check the highlighted fields and try again.', 'kanzoo-store-manager' ) )
			: true;
	}

	/**
	 * Delete one variation.
	 *
	 * Variations are deleted rather than trashed. A trashed variation still
	 * belongs to its parent and still occupies its combination of attributes,
	 * so the person who removed it could not create its replacement and would
	 * have no screen on which to find it again.
	 *
	 * @param \WC_Product_Variable  $product   Parent product.
	 * @param \WC_Product_Variation $variation Variation.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public function delete( \WC_Product_Variable $product, \WC_Product_Variation $variation ) {
		$id = $variation->get_id();

		$variation->delete( true );

		if ( $variation->get_id() > 0 ) {
			return new \WP_Error(
				'kzsm_variation_not_deleted',
				__( 'That option could not be removed. Please try again.', 'kanzoo-store-manager' ),
				array( 'status' => 500 )
			);
		}

		$this->resync( $product );

		return array(
			'id'      => $id,
			'deleted' => true,
		);
	}

	/**
	 * Create every combination this product is missing.
	 *
	 * @param \WC_Product_Variable $product Parent product.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public function generate( \WC_Product_Variable $product ) {
		$sets = $this->variation_attribute_sets( $product );

		if ( array() === $sets ) {
			return new \WP_Error(
				'kzsm_no_variation_attributes',
				__( 'Mark at least one option set as “used for variations”, and give it some values, before creating variations.', 'kanzoo-store-manager' ),
				array( 'status' => 400 )
			);
		}

		$total = 1;

		foreach ( $sets as $values ) {
			$total *= count( $values );
		}

		if ( $total > self::MAX_GENERATED ) {
			return new \WP_Error(
				'kzsm_too_many_combinations',
				sprintf(
					/* translators: 1: the number of combinations, 2: the largest number allowed. */
					__( 'Those options make %1$s combinations, and at most %2$s can be created at once. Use fewer values, or add the variations you need one at a time.', 'kanzoo-store-manager' ),
					number_format_i18n( $total ),
					number_format_i18n( self::MAX_GENERATED )
				),
				array( 'status' => 400 )
			);
		}

		$existing     = $this->existing_combinations( $product );
		$combinations = $this->combinations( $sets );
		$missing      = array();

		foreach ( $combinations as $combination ) {
			if ( ! isset( $existing[ $this->signature( $combination ) ] ) ) {
				$missing[] = $combination;
			}
		}

		$limit = $this->assert_room_for( $product, count( $missing ) );

		if ( null !== $limit ) {
			return $limit;
		}

		$created = 0;

		foreach ( $missing as $combination ) {
			$variation = new \WC_Product_Variation();

			$variation->set_parent_id( $product->get_id() );
			$variation->set_status( 'publish' );
			$variation->set_attributes( $combination );

			try {
				$variation->save();
				++$created;
			} catch ( \Throwable $exception ) {
				Logger::error(
					'Generating a variation failed: ' . $exception->getMessage(),
					array( 'product_id' => $product->get_id() )
				);
			}
		}

		$this->resync( $product );

		return array(
			'created'  => $created,
			'existing' => count( $combinations ) - count( $missing ),
		);
	}

	/**
	 * Reduce a submitted body to the fields this writer manages.
	 *
	 * Uses array_key_exists for the same reason the product writer does: an
	 * empty string is a legitimate instruction to clear a price, and treating
	 * absent and empty alike is how an editor wipes what it never rendered.
	 *
	 * @param array<string, mixed> $submitted Raw submitted body.
	 *
	 * @return array<string, mixed>
	 */
	private function managed_fields( array $submitted ): array {
		$fields = array();

		foreach ( self::MANAGED as $key ) {
			if ( array_key_exists( $key, $submitted ) ) {
				$fields[ $key ] = $submitted[ $key ];
			}
		}

		return $fields;
	}

	/**
	 * Validate, apply and save.
	 *
	 * @param \WC_Product_Variable  $product   Parent product.
	 * @param \WC_Product_Variation $variation Variation.
	 * @param array<string, mixed>  $fields    Managed fields.
	 *
	 * @return \WC_Product_Variation|\WP_Error
	 */
	private function apply_and_save( \WC_Product_Variable $product, \WC_Product_Variation $variation, array $fields ) {
		$validator = new Validator();

		$this->validate( $validator, $product, $variation, $fields );

		if ( $validator->has_errors() ) {
			return $validator->to_wp_error(
				'kzsm_invalid_variation',
				__( 'Please check the highlighted fields and try again.', 'kanzoo-store-manager' )
			);
		}

		$this->apply( $variation, $fields, $validator );

		if ( $validator->has_errors() ) {
			return $validator->to_wp_error(
				'kzsm_invalid_variation',
				__( 'Please check the highlighted fields and try again.', 'kanzoo-store-manager' )
			);
		}

		return $this->persist( $product, $variation );
	}

	/**
	 * Save the variation, bring its product up to date, and read it back.
	 *
	 * @param \WC_Product_Variable  $product   Parent product.
	 * @param \WC_Product_Variation $variation Variation.
	 *
	 * @return \WC_Product_Variation|\WP_Error
	 */
	private function persist( \WC_Product_Variable $product, \WC_Product_Variation $variation ) {
		try {
			$variation->save();
		} catch ( \Throwable $exception ) {
			Logger::error(
				'Saving a variation failed: ' . $exception->getMessage(),
				array( 'variation_id' => $variation->get_id() )
			);

			return new \WP_Error(
				'kzsm_variation_not_saved',
				__( 'That option could not be saved. Please try again.', 'kanzoo-store-manager' ),
				array( 'status' => 500 )
			);
		}

		$this->resync( $product );

		/*
		 * Read back, as the product writer does. The data store writes the
		 * new modified time to the database but not to the object it saved,
		 * so a version built from that object still carried the time it was
		 * loaded with, and the row's next stock or custom-field save was
		 * refused as somebody else's change.
		 */
		$saved = wc_get_product( $variation->get_id() );

		return $saved instanceof \WC_Product_Variation ? $saved : $variation;
	}

	/**
	 * Check the submitted fields.
	 *
	 * @param Validator             $validator Error collector.
	 * @param \WC_Product_Variable  $product   Parent product.
	 * @param \WC_Product_Variation $variation Variation.
	 * @param array<string, mixed>  $fields    Managed fields.
	 */
	private function validate( Validator $validator, \WC_Product_Variable $product, \WC_Product_Variation $variation, array $fields ): void {
		foreach ( array( 'regularPrice', 'salePrice' ) as $key ) {
			if ( array_key_exists( $key, $fields ) && ! Validator::is_price( $fields[ $key ] ) ) {
				$validator->add_error( $key, __( 'Please enter a price, or leave it blank.', 'kanzoo-store-manager' ) );
			}
		}

		$regular = array_key_exists( 'regularPrice', $fields ) ? $fields['regularPrice'] : $variation->get_regular_price();
		$sale    = array_key_exists( 'salePrice', $fields ) ? $fields['salePrice'] : $variation->get_sale_price();

		if ( '' !== (string) $sale && '' !== (string) $regular && is_numeric( $sale ) && is_numeric( $regular ) && (float) $sale >= (float) $regular ) {
			$validator->add_error( 'salePrice', __( 'The sale price must be lower than the regular price.', 'kanzoo-store-manager' ) );
		}

		foreach ( array( 'saleFrom', 'saleTo' ) as $key ) {
			if ( array_key_exists( $key, $fields ) && '' !== trim( (string) $fields[ $key ] ) && ! Validator::is_date( $fields[ $key ] ) ) {
				$validator->add_error( $key, __( 'Please choose a date.', 'kanzoo-store-manager' ) );
			}
		}

		$from = array_key_exists( 'saleFrom', $fields ) ? (string) $fields['saleFrom'] : self::date_of( $variation->get_date_on_sale_from() );
		$to   = array_key_exists( 'saleTo', $fields ) ? (string) $fields['saleTo'] : self::date_of( $variation->get_date_on_sale_to() );

		if ( ! Validator::is_ordered_range( $from, $to ) ) {
			$validator->add_error( 'saleTo', __( 'The sale cannot end before it starts.', 'kanzoo-store-manager' ) );
		}

		/*
		 * Stock sent to a variation that is not counting any would be cleared
		 * by WooCommerce on save; sent to one drawing on its product's stock,
		 * it would be stored where WooCommerce never reads it. Either way the
		 * save would be reported as done, so it is refused with the reason.
		 */
		foreach ( ProductTypes::stock_refusals( $variation, $fields ) as $key => $refusal ) {
			$validator->add_error( $key, $refusal );
		}

		if ( array_key_exists( 'stockQuantity', $fields ) ) {
			$quantity = trim( (string) $fields['stockQuantity'] );

			if ( '' !== $quantity && ! Validator::is_stock_quantity( $quantity ) ) {
				$validator->add_error( 'stockQuantity', Validator::stock_quantity_message() );
			}
		}

		if ( array_key_exists( 'lowStockAmount', $fields ) ) {
			$low = trim( (string) $fields['lowStockAmount'] );

			if ( '' !== $low && ! Validator::is_integer_between( $low, 0, Validator::STOCK_MAX ) ) {
				$validator->add_error( 'lowStockAmount', __( 'Please enter a whole number, or leave it blank.', 'kanzoo-store-manager' ) );
			}
		}

		/*
		 * Checked against WooCommerce's own lists, as the product editor
		 * checks them. WooCommerce's setter for the backorder setting takes any
		 * string, so a value outside the list would be stored and then read as
		 * "allow" or "do not allow" depending on what compared it.
		 */
		foreach ( array(
			'stockStatus' => 'wc_get_product_stock_status_options',
			'backorders'  => 'wc_get_product_backorder_options',
		) as $key => $function_name ) {
			if ( array_key_exists( $key, $fields ) && function_exists( $function_name ) ) {
				$allowed = array_map( 'strval', array_keys( (array) call_user_func( $function_name ) ) );

				if ( ! Validator::is_one_of( $fields[ $key ], $allowed ) ) {
					$validator->add_error( $key, __( 'Please choose one of the listed options.', 'kanzoo-store-manager' ) );
				}
			}
		}

		if ( array_key_exists( 'imageId', $fields ) ) {
			$image_id = (int) $fields['imageId'];

			if ( $image_id > 0 ) {
				$error = $this->media->validate_ids( array( $image_id ) );

				if ( is_wp_error( $error ) ) {
					$validator->add_error( 'imageId', (string) $error->get_error_message() );
				}
			}
		}

		if ( array_key_exists( 'attributes', $fields ) ) {
			$this->validate_attributes( $validator, $product, $variation, $fields['attributes'] );
		}
	}

	/**
	 * Check that a submitted combination is one this product actually offers.
	 *
	 * Without this a crafted request could give a variation a value for an
	 * attribute the product does not have, or a value the attribute does not
	 * offer. Neither is reachable from the storefront, so the variation would
	 * simply never be purchasable and nothing would say why.
	 *
	 * @param Validator             $validator  Error collector.
	 * @param \WC_Product_Variable  $product    Parent product.
	 * @param \WC_Product_Variation $variation  Variation being written.
	 * @param mixed                 $submitted  Submitted attribute map.
	 */
	private function validate_attributes( Validator $validator, \WC_Product_Variable $product, \WC_Product_Variation $variation, $submitted ): void {
		if ( ! is_array( $submitted ) ) {
			$validator->add_error( 'attributes', __( 'Please choose from the options this product offers.', 'kanzoo-store-manager' ) );

			return;
		}

		$allowed = $this->variation_attribute_sets( $product );
		$merged  = $this->merged_attributes( $variation, $submitted );

		foreach ( $submitted as $key => $value ) {
			$key   = sanitize_title( (string) $key );
			$value = (string) $value;

			if ( ! isset( $allowed[ $key ] ) ) {
				$validator->add_error( 'attributes', __( 'This product does not offer one of those option sets.', 'kanzoo-store-manager' ) );

				return;
			}

			// An empty value is "any", which is a legitimate choice.
			if ( '' !== $value && ! in_array( $value, $allowed[ $key ], true ) ) {
				$validator->add_error(
					'attributes',
					sprintf(
						/* translators: %s: the value that was not recognised. */
						__( '“%s” is not one of the values this product offers.', 'kanzoo-store-manager' ),
						$value
					)
				);

				return;
			}
		}

		// The combination the save would leave, not just the part that was sent.
		$combination = array();

		foreach ( array_keys( $allowed ) as $key ) {
			$combination[ $key ] = (string) ( $merged[ $key ] ?? '' );
		}

		$existing = $this->existing_combinations( $product );
		$owner    = $existing[ $this->signature( $combination ) ] ?? 0;

		if ( $owner > 0 && $owner !== $variation->get_id() ) {
			$validator->add_error(
				'attributes',
				__( 'This product already has a variation with those options.', 'kanzoo-store-manager' )
			);
		}
	}

	/**
	 * Apply the submitted fields to the variation.
	 *
	 * @param \WC_Product_Variation $variation Variation.
	 * @param array<string, mixed>  $fields    Managed fields.
	 * @param Validator             $validator Error collector.
	 */
	private function apply( \WC_Product_Variation $variation, array $fields, Validator $validator ): void {
		if ( array_key_exists( 'enabled', $fields ) ) {
			/*
			 * WooCommerce disables a variation by making its post private
			 * rather than by a flag of its own, which is why the portal calls
			 * this "available" instead of a status nobody would recognise.
			 */
			$variation->set_status( Validator::to_bool( $fields['enabled'] ) ? 'publish' : 'private' );
		}

		if ( array_key_exists( 'sku', $fields ) ) {
			try {
				$variation->set_sku( wc_clean( (string) $fields['sku'] ) );
			} catch ( \WC_Data_Exception $exception ) {
				$validator->add_error( 'sku', __( 'Another product already uses that reference code.', 'kanzoo-store-manager' ) );
			}
		}

		if ( array_key_exists( 'regularPrice', $fields ) ) {
			$variation->set_regular_price( Validator::to_price( $fields['regularPrice'] ) );
		}

		if ( array_key_exists( 'salePrice', $fields ) ) {
			$variation->set_sale_price( Validator::to_price( $fields['salePrice'] ) );
		}

		if ( array_key_exists( 'saleFrom', $fields ) ) {
			$from = trim( (string) $fields['saleFrom'] );

			$variation->set_date_on_sale_from( '' === $from ? '' : $from . ' 00:00:00' );
		}

		if ( array_key_exists( 'saleTo', $fields ) ) {
			$to = trim( (string) $fields['saleTo'] );

			$variation->set_date_on_sale_to( '' === $to ? '' : $to . ' 23:59:59' );
		}

		if ( array_key_exists( 'manageStock', $fields ) ) {
			$variation->set_manage_stock( Validator::to_bool( $fields['manageStock'] ) );
		}

		if ( array_key_exists( 'stockQuantity', $fields ) ) {
			$quantity = trim( (string) $fields['stockQuantity'] );

			$variation->set_stock_quantity( '' === $quantity ? '' : (int) $quantity );
		}

		// Meaningless while stock is counted here: WooCommerce derives it.
		if ( array_key_exists( 'stockStatus', $fields ) && ! $variation->get_manage_stock() ) {
			$variation->set_stock_status( sanitize_key( (string) $fields['stockStatus'] ) );
		}

		if ( array_key_exists( 'backorders', $fields ) ) {
			$variation->set_backorders( sanitize_key( (string) $fields['backorders'] ) );
		}

		if ( array_key_exists( 'lowStockAmount', $fields ) ) {
			$low = trim( (string) $fields['lowStockAmount'] );

			$variation->set_low_stock_amount( '' === $low ? '' : (int) $low );
		}

		if ( array_key_exists( 'description', $fields ) ) {
			$variation->set_description( wp_kses_post( (string) $fields['description'] ) );
		}

		if ( array_key_exists( 'imageId', $fields ) ) {
			$image_id = (int) $fields['imageId'];

			$variation->set_image_id( $image_id > 0 ? $image_id : '' );
		}

		if ( array_key_exists( 'attributes', $fields ) && is_array( $fields['attributes'] ) ) {
			$variation->set_attributes( $this->merged_attributes( $variation, $fields['attributes'] ) );
		}
	}

	/**
	 * A variation's attribute values with the submitted ones laid over them.
	 *
	 * WooCommerce's set_attributes() replaces the whole set, and the data
	 * store deletes every stored value the new set leaves out, which turns
	 * that attribute into "any". A save naming only the colour used to make
	 * the variation any size. An attribute the request does not name keeps
	 * its value; only an explicit empty value means "any".
	 *
	 * @param \WC_Product_Variation $variation Variation.
	 * @param array<mixed, mixed>   $submitted Submitted attribute values.
	 *
	 * @return array<string, string>
	 */
	private function merged_attributes( \WC_Product_Variation $variation, array $submitted ): array {
		$attributes = array();

		foreach ( (array) $variation->get_attributes( 'edit' ) as $key => $value ) {
			$attributes[ (string) $key ] = (string) $value;
		}

		foreach ( $submitted as $key => $value ) {
			$attributes[ sanitize_title( (string) $key ) ] = (string) $value;
		}

		return $attributes;
	}

	/**
	 * Refuse a save built on a stale copy of the variation.
	 *
	 * The same rule as products, decided by VersionToken: a save that writes
	 * stock is refused whenever anything has moved, and any other save only
	 * when something it could overwrite has changed. A sale saves the
	 * variation, or the product it draws on, so its modified time alone
	 * cannot tell a sale from somebody else's edit.
	 *
	 * @param \WC_Product_Variation $variation Variation.
	 * @param string                $version   Token the editor loaded.
	 * @param array<string, mixed>  $fields    Managed fields.
	 * @param array<string, mixed>  $submitted Raw submitted body.
	 */
	private function assert_version_matches( \WC_Product_Variation $variation, string $version, array $fields, array $submitted ): ?\WP_Error {
		if ( '' === $version ) {
			return null;
		}

		// Custom fields travel with the save but are not part of the token.
		$covered = ! array_key_exists( 'customFields', $submitted );

		if ( VersionToken::permits( $version, VariationPresenter::version_token( $variation ), $fields, $covered ) ) {
			return null;
		}

		return new \WP_Error(
			'kzsm_variation_conflict',
			__( 'This variation was changed somewhere else while you were editing it. Reload to see the current values.', 'kanzoo-store-manager' ),
			array( 'status' => 409 )
		);
	}

	/**
	 * Refuse to exceed the per-product variation limit.
	 *
	 * @param \WC_Product_Variable $product Parent product.
	 * @param int                  $adding  How many are about to be created.
	 */
	private function assert_room_for( \WC_Product_Variable $product, int $adding ): ?\WP_Error {
		$existing = count( (array) $product->get_children() );

		if ( $existing + $adding <= self::MAX_VARIATIONS ) {
			return null;
		}

		return new \WP_Error(
			'kzsm_too_many_variations',
			sprintf(
				/* translators: %s: the largest number of variations allowed. */
				__( 'A product can have at most %s variations.', 'kanzoo-store-manager' ),
				number_format_i18n( self::MAX_VARIATIONS )
			),
			array( 'status' => 400 )
		);
	}

	/**
	 * The attributes this product varies by, and the values each offers.
	 *
	 * @param \WC_Product_Variable $product Parent product.
	 *
	 * @return array<string, array<int, string>>
	 */
	private function variation_attribute_sets( \WC_Product_Variable $product ): array {
		$sets = array();

		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! $attribute instanceof \WC_Product_Attribute || ! $attribute->get_variation() ) {
				continue;
			}

			$values = $attribute->is_taxonomy()
				? $this->term_slugs( $attribute )
				: array_values( array_filter( array_map( 'strval', (array) $attribute->get_options() ) ) );

			if ( array() === $values ) {
				continue;
			}

			$sets[ sanitize_title( $attribute->get_name() ) ] = $values;
		}

		return $sets;
	}

	/**
	 * A global attribute's chosen term slugs.
	 *
	 * Resolved here rather than through `WC_Product_Attribute::get_slugs()`,
	 * which creates a term for any option it cannot find.
	 *
	 * @param \WC_Product_Attribute $attribute Attribute.
	 *
	 * @return array<int, string>
	 */
	private function term_slugs( \WC_Product_Attribute $attribute ): array {
		$taxonomy = $attribute->get_name();

		if ( ! taxonomy_exists( $taxonomy ) ) {
			return array();
		}

		$slugs = array();

		foreach ( (array) $attribute->get_options() as $option ) {
			$term = is_numeric( $option )
				? get_term( (int) $option, $taxonomy )
				: get_term_by( 'slug', (string) $option, $taxonomy );

			if ( $term instanceof \WP_Term ) {
				$slugs[] = (string) $term->slug;
			}
		}

		return array_values( array_unique( $slugs ) );
	}

	/**
	 * The combinations this product's variations already occupy.
	 *
	 * @param \WC_Product_Variable $product Parent product.
	 *
	 * @return array<string, int> Signature to variation id.
	 */
	private function existing_combinations( \WC_Product_Variable $product ): array {
		$keys     = array_keys( $this->variation_attribute_sets( $product ) );
		$occupied = array();

		foreach ( (array) $product->get_children() as $child_id ) {
			$variation = wc_get_product( (int) $child_id );

			if ( ! $variation instanceof \WC_Product_Variation ) {
				continue;
			}

			$stored      = (array) $variation->get_attributes();
			$combination = array();

			foreach ( $keys as $key ) {
				$combination[ $key ] = (string) ( $stored[ $key ] ?? '' );
			}

			$occupied[ $this->signature( $combination ) ] = (int) $variation->get_id();
		}

		return $occupied;
	}

	/**
	 * Every combination of a set of attribute values.
	 *
	 * @param array<string, array<int, string>> $sets Attribute values by key.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function combinations( array $sets ): array {
		$combinations = array( array() );

		foreach ( $sets as $key => $values ) {
			$next = array();

			foreach ( $combinations as $combination ) {
				foreach ( $values as $value ) {
					$next[] = array_merge( $combination, array( $key => $value ) );
				}
			}

			$combinations = $next;
		}

		return $combinations;
	}

	/**
	 * A stable key for one combination of attribute values.
	 *
	 * @param array<string, string> $combination Attribute values by key.
	 */
	private function signature( array $combination ): string {
		ksort( $combination );

		return (string) wp_json_encode( $combination );
	}

	/**
	 * Let WooCommerce recalculate the parent's derived values.
	 *
	 * A variable product's price range, availability and "on sale" flag are
	 * cached on the parent, so without this the catalogue keeps showing the
	 * price of a variation that has just changed.
	 *
	 * @param \WC_Product_Variable $product Parent product.
	 */
	private function resync( \WC_Product_Variable $product ): void {
		if ( method_exists( '\WC_Product_Variable', 'sync' ) ) {
			\WC_Product_Variable::sync( $product->get_id() );
		}

		if ( function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients( $product->get_id() );
		}
	}

	/**
	 * A WooCommerce date as a plain date string.
	 *
	 * @param mixed $date Date object or null.
	 */
	private static function date_of( $date ): string {
		return $date instanceof \WC_DateTime ? $date->date( 'Y-m-d' ) : '';
	}
}
