<?php
/**
 * Product writes.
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
 * Creates and updates products without touching anything it was not asked to.
 *
 * Three properties of WooCommerce make this harder than it looks, and each has
 * a guard here. All three were confirmed against WooCommerce's source rather
 * than assumed:
 *
 * 1. `WC_Product_Data_Store_CPT::update()` writes the post columns as one
 *    block. Changing only a product's name rewrites its description, excerpt,
 *    status, slug, menu order and password from whatever the in-memory object
 *    holds. A product is therefore loaded immediately before it is written, and
 *    a version token refuses the save if anything the editor showed changed in
 *    between.
 * 2. `WC_Product_Factory::get_product_classname()` falls back to
 *    `WC_Product_Simple` whenever the class for a product type does not exist.
 *    If the plugin that registers a bespoke type is momentarily inactive, an
 *    innocent save would permanently rewrite that product's type term and strip
 *    it of everything that type owns. The stored term is compared with the
 *    loaded object's type before anything is applied.
 * 3. `WC_Product::validate_props()` clears the quantity, backorder setting and
 *    low-stock threshold when stock counting is switched off, and derives the
 *    stock status from the quantity when it is on. That is WooCommerce's
 *    behaviour and is left alone rather than worked around, because a
 *    workaround would mean storing product data outside WooCommerce.
 *
 * Only the fields in `MANAGED` are ever written, and only the ones actually
 * present in the request. Everything else in the payload is ignored, which is
 * what makes a crafted body unable to reach a setter this editor does not own.
 */
final class ProductWriter {

	/**
	 * The only fields this writer will ever set.
	 *
	 * Anything outside this list is discarded before validation, so no payload
	 * can reach catalog visibility, the featured flag, attributes, downloads,
	 * shipping class, menu order or arbitrary metadata.
	 *
	 * The two image fields carry ids, not the rendered objects the presenter
	 * returns under `image` and `gallery`. Reading and writing the same name
	 * with different shapes would break the client's ability to diff a record
	 * against what it loaded, which is what keeps a save to one field from
	 * sending every other.
	 *
	 * @var array<int, string>
	 */
	public const MANAGED = array(
		'name',
		'status',
		'shortDescription',
		'description',
		'regularPrice',
		'salePrice',
		'saleFrom',
		'saleTo',
		'sku',
		'manageStock',
		'stockQuantity',
		'stockStatus',
		'backorders',
		'lowStockAmount',
		'soldIndividually',
		'categories',
		'tags',
		'imageId',
		'galleryIds',
	);

	/**
	 * Largest gallery this writer will accept.
	 *
	 * A product page with hundreds of images is a mistake rather than a
	 * catalogue, and an unbounded list is an unbounded number of attachment
	 * lookups on every save.
	 */
	public const MAX_GALLERY = 30;

	/**
	 * Image library, for checking submitted attachment ids.
	 *
	 * @var MediaLibrary
	 */
	private MediaLibrary $media;

	/**
	 * Tags this write created, so a save that then fails can remove them.
	 *
	 * @var array<int, int>
	 */
	private array $created_tags = array();

	/**
	 * Tags each create made, by the id of the product it made, so a create
	 * undone afterwards can take them away with the product.
	 *
	 * @var array<int, array<int, int>>
	 */
	private array $tags_created_for = array();

	/**
	 * Constructor.
	 *
	 * @param MediaLibrary|null $media Image library.
	 */
	public function __construct( ?MediaLibrary $media = null ) {
		$this->media = $media ?? new MediaLibrary( new MediaPresenter() );
	}

	/**
	 * Create a product.
	 *
	 * @param array<string, mixed> $submitted     Raw submitted body.
	 * @param bool                 $hold_as_draft Store it as a draft whatever status was asked for,
	 *                                            because more must be saved before it is finished.
	 *
	 * @return \WC_Product|\WP_Error
	 */
	public function create( array $submitted, bool $hold_as_draft = false ) {
		$fields    = $this->managed_fields( $submitted );
		$validator = new Validator();
		$product   = $this->new_product_for( $submitted, $validator );

		if ( null === $product ) {
			return $validator->to_wp_error( 'kzsm_invalid_product', $this->invalid_message() );
		}

		$this->validate( $validator, $fields, $product, true );

		if ( $validator->has_errors() ) {
			return $validator->to_wp_error( 'kzsm_invalid_product', $this->invalid_message() );
		}

		// A product must have a name, and a create with none never reaches here.
		$this->apply( $product, $fields, $validator );

		if ( $validator->has_errors() ) {
			return $validator->to_wp_error( 'kzsm_invalid_product', $this->invalid_message() );
		}

		/*
		 * Held back as a draft when more has to be saved before it is
		 * finished. The requested status was still checked above — including
		 * whether this person may publish at all — so releasing it afterwards
		 * is not a second decision, only the end of the first.
		 */
		if ( $hold_as_draft ) {
			$product->set_status( 'draft' );
		}

		$tags   = $this->created_tags;
		$result = $this->persist( $product, $validator );

		if ( ! is_wp_error( $result ) && array() !== $tags ) {
			$this->tags_created_for[ $result->get_id() ] = $tags;
		}

		return $result;
	}

	/**
	 * Undo a create: delete the product it made, and the tags it made.
	 *
	 * The product alone used to be deleted. WordPress takes a deleted
	 * product's tags off it but keeps every tag, even one nothing uses any
	 * more, so a tag typed for a product that was never finished stayed in
	 * the store and was offered as a suggestion from then on. If the product
	 * cannot be deleted it stays as a draft, and so do its tags, because the
	 * draft still uses them.
	 *
	 * @param \WC_Product $product A product made by create() on this writer.
	 *
	 * @return bool Whether the product was deleted.
	 */
	public function discard_created( \WC_Product $product ): bool {
		$id   = $product->get_id();
		$tags = $this->tags_created_for[ $id ] ?? array();

		unset( $this->tags_created_for[ $id ] );

		if ( ! $product->delete( true ) ) {
			return false;
		}

		// The product is gone whatever happens to its tags, and the answer
		// has to say so, or the person is sent looking for a draft.
		try {
			$this->remove_tags( $tags );
		} catch ( \Throwable $exception ) {
			Logger::error(
				'Removing the tags of an undone product failed',
				array(
					'product_id' => $id,
					'exception'  => get_class( $exception ),
				)
			);
		}

		return true;
	}

	/**
	 * Check a create or an update, writing nothing.
	 *
	 * Runs every check create() and update() would, in the same order —
	 * the kind of product, the stored type, the version, every field — and
	 * stops there. The save path calls this before anything is stored, so a
	 * product and its custom fields are checked together and either both are
	 * written or neither is.
	 *
	 * @param array<string, mixed> $submitted Raw submitted body.
	 * @param \WC_Product|null     $product   The product being updated, or null for a create.
	 * @param string               $version   Version token the client loaded.
	 *
	 * @return true|\WP_Error
	 */
	public function check( array $submitted, ?\WC_Product $product = null, string $version = '' ) {
		$fields    = $this->managed_fields( $submitted );
		$validator = new Validator();

		if ( null === $product ) {
			$product = $this->new_product_for( $submitted, $validator );

			if ( null === $product ) {
				return $validator->to_wp_error( 'kzsm_invalid_product', $this->invalid_message() );
			}

			$this->validate( $validator, $fields, $product, true );
		} else {
			$type_error = $this->assert_type_is_intact( $product );

			if ( null !== $type_error ) {
				return $type_error;
			}

			$conflict = $this->assert_version_matches( $product, $version, $fields, $submitted );

			if ( null !== $conflict ) {
				return $conflict;
			}

			$this->validate( $validator, $fields, $product, false );
		}

		return $validator->has_errors()
			? $validator->to_wp_error( 'kzsm_invalid_product', $this->invalid_message() )
			: true;
	}

	/**
	 * Give a product that was held as a draft the status that was asked for.
	 *
	 * @param \WC_Product $product Product created by create( …, true ).
	 * @param string      $status  The status the create asked for.
	 *
	 * @return \WC_Product|\WP_Error
	 */
	public function release( \WC_Product $product, string $status ) {
		if ( 'draft' === $status || ! in_array( $status, ProductOptions::STATUSES, true ) ) {
			return $product;
		}

		$product->set_status( $status );

		return $this->persist( $product, new Validator() );
	}

	/**
	 * The new, unsaved product a create asks for, or null.
	 *
	 * The kind of product is chosen once, here, and never written again. Each
	 * kind is created as its own WooCommerce class rather than made simple and
	 * converted afterwards: converting means rewriting the type term and
	 * hoping everything that type owns follows, which is exactly the operation
	 * update() refuses to do by accident.
	 *
	 * @param array<string, mixed> $submitted Raw submitted body.
	 * @param Validator            $validator Error collector.
	 */
	private function new_product_for( array $submitted, Validator $validator ): ?\WC_Product {
		$type = array_key_exists( 'type', $submitted )
			? ( is_string( $submitted['type'] ) ? $submitted['type'] : '' )
			: 'simple';

		if ( ! in_array( $type, ProductTypes::CREATABLE, true ) ) {
			$validator->add_error( 'type', __( 'Please choose one of the listed kinds of product.', 'kanzoo-store-manager' ) );

			return null;
		}

		return 'variable' === $type ? new \WC_Product_Variable() : new \WC_Product_Simple();
	}

	/**
	 * Update a product.
	 *
	 * @param \WC_Product          $product   Product, loaded moments ago.
	 * @param array<string, mixed> $submitted Raw submitted body.
	 * @param string               $version   Version token the client loaded.
	 *
	 * @return \WC_Product|\WP_Error
	 */
	public function update( \WC_Product $product, array $submitted, string $version ) {
		$type_error = $this->assert_type_is_intact( $product );

		if ( null !== $type_error ) {
			return $type_error;
		}

		$fields = $this->managed_fields( $submitted );

		/*
		 * Checked before the empty-save shortcut, not after it. A save that
		 * changes only custom fields sends no product fields at all, and used
		 * to skip this check entirely — so a screen left open for an hour could
		 * write its custom fields over a product somebody else had changed.
		 */
		$conflict = $this->assert_version_matches( $product, $version, $fields, $submitted );

		if ( null !== $conflict ) {
			return $conflict;
		}

		/*
		 * A save of custom fields alone still saves the product. They are
		 * stored as post meta, which leaves the modified time where it was,
		 * so the version did not move: a second screen still holding the old
		 * one compared as unchanged and wrote its own values straight over
		 * these. Saving the product records the change as any other save
		 * does, and persist() reads it back, so the version handed back is
		 * the new one.
		 */
		if ( array() === $fields ) {
			return empty( $submitted['customFields'] ) ? $product : $this->persist( $product, new Validator() );
		}

		$validator = new Validator();

		$this->validate( $validator, $fields, $product, false );

		if ( $validator->has_errors() ) {
			return $validator->to_wp_error( 'kzsm_invalid_product', $this->invalid_message() );
		}

		$this->apply( $product, $fields, $validator );

		if ( $validator->has_errors() ) {
			return $validator->to_wp_error( 'kzsm_invalid_product', $this->invalid_message() );
		}

		return $this->persist( $product, $validator );
	}

	/**
	 * Move a product to trash.
	 *
	 * Trashing rather than deleting: it is reversible, and WooCommerce moves a
	 * variable product's variations with it.
	 *
	 * @param \WC_Product $product Product.
	 *
	 * @return true|\WP_Error
	 */
	public function trash( \WC_Product $product ) {
		$type_error = $this->assert_type_is_intact( $product );

		if ( null !== $type_error ) {
			return $type_error;
		}

		$result = $product->delete( false );

		if ( ! $result ) {
			return new \WP_Error(
				'kzsm_product_not_trashed',
				__( 'We could not remove that product. Please try again.', 'kanzoo-store-manager' ),
				array( 'status' => 500 )
			);
		}

		return true;
	}

	/**
	 * Copy a product.
	 *
	 * Copies only what this editor manages. Everything else — the gallery,
	 * attributes, variations, downloads, third-party metadata — is deliberately
	 * left off the copy rather than half-copied, because a partially cloned
	 * product that looks complete is worse than an obviously fresh one. The
	 * copy is always a draft so it cannot go on sale by accident.
	 *
	 * @param \WC_Product $product Product to copy.
	 *
	 * @return \WC_Product|\WP_Error
	 */
	public function duplicate( \WC_Product $product ) {
		$type_error = $this->assert_type_is_intact( $product );

		if ( null !== $type_error ) {
			return $type_error;
		}

		/*
		 * The copy below is a simple product built from the fields this editor
		 * manages. For a simple product that is the product. For one with
		 * variations it was a simple product carrying none of them — a
		 * different product with the same name — so only simple products are
		 * copied here.
		 */
		if ( 'simple' !== $product->get_type() ) {
			return new \WP_Error(
				'kzsm_product_not_copyable',
				__( 'Only simple products can be copied here. Products with variations, and other kinds of product, can be copied in the WordPress admin.', 'kanzoo-store-manager' ),
				array( 'status' => 422 )
			);
		}

		$copy = new \WC_Product_Simple();

		$copy->set_name(
			sprintf(
				/* translators: %s: the name of the product being copied. */
				__( '%s (copy)', 'kanzoo-store-manager' ),
				$product->get_name()
			)
		);
		$copy->set_status( 'draft' );
		$copy->set_short_description( $product->get_short_description() );
		$copy->set_description( $product->get_description() );
		$copy->set_regular_price( $product->get_regular_price() );
		$copy->set_sale_price( $product->get_sale_price() );

		/*
		 * The schedule travels with the price. Copying one without the other
		 * would put the copy on sale permanently: an expired sale still has its
		 * sale price stored until the daily cron clears it, and a copy that
		 * kept the price but lost the end date would never come off.
		 */
		$copy->set_date_on_sale_from( $product->get_date_on_sale_from() );
		$copy->set_date_on_sale_to( $product->get_date_on_sale_to() );
		$copy->set_manage_stock( $product->get_manage_stock() );
		$copy->set_stock_quantity( $product->get_stock_quantity() );
		$copy->set_stock_status( $product->get_stock_status() );
		$copy->set_backorders( $product->get_backorders() );
		$copy->set_low_stock_amount( $product->get_low_stock_amount() );
		$copy->set_sold_individually( $product->get_sold_individually() );
		$copy->set_category_ids( $product->get_category_ids() );
		$copy->set_tag_ids( $product->get_tag_ids() );

		/*
		 * Images are shared, not duplicated: both products point at the same
		 * attachments. Copying the files would fill the library with
		 * near-identical uploads, and a copy made to be edited into a variant
		 * almost always keeps the same photography.
		 */
		$copy->set_image_id( $product->get_image_id() );
		$copy->set_gallery_image_ids( $product->get_gallery_image_ids() );

		// SKUs are unique, so the copy starts without one rather than with a
		// guess the store owner did not choose.
		$copy->set_sku( '' );

		$validator = new Validator();

		return $this->persist( $copy, $validator );
	}

	/**
	 * Reduce a submitted body to the fields this writer manages.
	 *
	 * Uses array_key_exists rather than isset or empty: an empty array is a
	 * legitimate instruction to remove every tag, and null is a legitimate
	 * value. Treating "absent" and "empty" as the same thing is exactly how an
	 * editor silently wipes the fields it did not render.
	 *
	 * Categories are the exception, and not one this writer creates:
	 * WC_Product_Data_Store_CPT::update_terms() puts the store's default
	 * category back whenever the category list is saved empty.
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
	 * Refuse to write a product whose type WooCommerce cannot currently load.
	 *
	 * @param \WC_Product $product Product.
	 *
	 * @return \WP_Error|null
	 */
	public function assert_type_is_intact( \WC_Product $product ): ?\WP_Error {
		$terms = get_the_terms( $product->get_id(), 'product_type' );
		$slug  = is_array( $terms ) && isset( $terms[0]->slug ) ? (string) $terms[0]->slug : 'simple';

		if ( $slug === $product->get_type() ) {
			return null;
		}

		Logger::error(
			'Refused a product save because its stored type does not match the loaded object',
			array(
				'product_id' => $product->get_id(),
				'stored'     => $slug,
				'loaded'     => $product->get_type(),
			)
		);

		return new \WP_Error(
			'kzsm_product_type_unavailable',
			__( 'Another part of your store looks after this product, and it is not available at the moment. Please try again shortly.', 'kanzoo-store-manager' ),
			array( 'status' => 409 )
		);
	}

	/**
	 * Refuse the save when the product moved under the client's feet.
	 *
	 * VersionToken decides, and explains the token. In short: a save that
	 * writes stock is refused whenever anything has moved, because a stale
	 * absolute quantity written over real sales cannot be put right later;
	 * any other save is refused only when something it could overwrite has
	 * changed, so a sale made while the editor was open — which saves the
	 * product — does not refuse a price edit.
	 *
	 * @param \WC_Product          $product   Product.
	 * @param string               $version   Version token the client loaded.
	 * @param array<string, mixed> $fields    Managed fields being written.
	 * @param array<string, mixed> $submitted Raw submitted body.
	 *
	 * @return \WP_Error|null
	 */
	private function assert_version_matches( \WC_Product $product, string $version, array $fields, array $submitted ): ?\WP_Error {
		if ( '' === $version ) {
			return null;
		}

		// Custom fields travel with the save but are not part of the token.
		$covered = ! array_key_exists( 'customFields', $submitted );

		if ( VersionToken::permits( $version, ProductPresenter::version_token( $product ), $fields, $covered ) ) {
			return null;
		}

		return new \WP_Error(
			'kzsm_product_conflict',
			__( 'This product was changed somewhere else while you were editing it.', 'kanzoo-store-manager' ),
			array( 'status' => 409 )
		);
	}

	/**
	 * Check the submitted values, collecting every problem rather than the first.
	 *
	 * @param Validator            $validator Error collector.
	 * @param array<string, mixed> $fields    Managed fields.
	 * @param \WC_Product          $product   Product being written.
	 * @param bool                 $is_new    Whether this is a creation.
	 */
	private function validate( Validator $validator, array $fields, \WC_Product $product, bool $is_new ): void {
		/*
		 * A field this kind of product does not have is refused, not quietly
		 * stored. WooCommerce would keep a price written onto a product with
		 * variations and then ignore it — until a report or an export read it.
		 */
		foreach ( array_keys( $fields ) as $key ) {
			$refusal = ProductTypes::refusal( $product->get_type(), (string) $key );

			if ( '' !== $refusal ) {
				$validator->add_error( (string) $key, $refusal );
			}
		}

		if ( $is_new && ! array_key_exists( 'name', $fields ) ) {
			$validator->add_error( 'name', __( 'Please give this product a name.', 'kanzoo-store-manager' ) );
		}

		if ( array_key_exists( 'name', $fields ) && '' === trim( (string) $fields['name'] ) ) {
			$validator->add_error( 'name', __( 'Please give this product a name.', 'kanzoo-store-manager' ) );
		}

		if ( array_key_exists( 'status', $fields ) ) {
			if ( ! Validator::is_one_of( $fields['status'], ProductOptions::STATUSES ) ) {
				$validator->add_error( 'status', __( 'Please choose one of the listed statuses.', 'kanzoo-store-manager' ) );
			} elseif ( in_array( (string) $fields['status'], array( 'publish', 'private' ), true ) && ! current_user_can( 'publish_products' ) ) {
				/*
				 * Being allowed to edit a product does not imply being allowed
				 * to put it on sale. The shipped role holds both, but an
				 * administrator may add a role that holds only the first, and
				 * that configuration has to hold.
				 */
				$validator->add_error( 'status', __( 'You do not have permission to publish products. Save it as a draft instead.', 'kanzoo-store-manager' ) );
			}
		}

		foreach ( array(
			'regularPrice' => __( 'Please enter a price as a number, or leave it empty.', 'kanzoo-store-manager' ),
			'salePrice'    => __( 'Please enter a sale price as a number, or leave it empty.', 'kanzoo-store-manager' ),
		) as $key => $message ) {
			if ( array_key_exists( $key, $fields ) && ! Validator::is_price( $fields[ $key ] ) ) {
				$validator->add_error( $key, $message );
			}
		}

		$this->validate_sale( $validator, $fields, $product );

		if ( array_key_exists( 'stockQuantity', $fields ) && '' !== trim( (string) $fields['stockQuantity'] ) && ! Validator::is_stock_quantity( $fields['stockQuantity'] ) ) {
			$validator->add_error( 'stockQuantity', Validator::stock_quantity_message() );
		}

		if ( array_key_exists( 'lowStockAmount', $fields ) && '' !== trim( (string) $fields['lowStockAmount'] ) && ! Validator::is_integer_between( $fields['lowStockAmount'], 0, Validator::STOCK_MAX ) ) {
			$validator->add_error( 'lowStockAmount', __( 'Please enter a whole number, or leave it empty.', 'kanzoo-store-manager' ) );
		}

		$this->validate_choice( $validator, $fields, 'stockStatus', 'wc_get_product_stock_status_options', __( 'Please choose one of the listed availability options.', 'kanzoo-store-manager' ) );
		$this->validate_choice( $validator, $fields, 'backorders', 'wc_get_product_backorder_options', __( 'Please choose one of the listed options.', 'kanzoo-store-manager' ) );

		$this->validate_sku( $validator, $fields, $product );
		$this->validate_term_permissions( $validator, $fields );
		$this->validate_new_tags( $validator, $fields );
		$this->validate_categories( $validator, $fields );
		$this->validate_images( $validator, $fields );
	}

	/**
	 * Check that the submitted image ids are images this person may use.
	 *
	 * Without this, a crafted payload could point a product's featured image at
	 * any post id on the site: attachment ids are not secret, and WooCommerce's
	 * setter stores whatever number it is given. The library does the checking
	 * because it owns what counts as a usable image.
	 *
	 * @param Validator            $validator Error collector.
	 * @param array<string, mixed> $fields    Managed fields.
	 */
	private function validate_images( Validator $validator, array $fields ): void {
		if ( array_key_exists( 'imageId', $fields ) ) {
			$image_id = (int) $fields['imageId'];

			if ( $image_id > 0 ) {
				$valid = $this->media->validate_ids( array( $image_id ) );

				if ( is_wp_error( $valid ) ) {
					$validator->add_error( 'imageId', (string) $valid->get_error_message() );
				}
			}
		}

		if ( ! array_key_exists( 'galleryIds', $fields ) ) {
			return;
		}

		if ( ! is_array( $fields['galleryIds'] ) ) {
			$validator->add_error( 'galleryIds', __( 'Please choose photos from your library.', 'kanzoo-store-manager' ) );

			return;
		}

		// Refuse rather than truncate, for the same reason categories do.
		if ( count( $fields['galleryIds'] ) > self::MAX_GALLERY ) {
			$validator->add_error(
				'galleryIds',
				sprintf(
					/* translators: %s: the largest number of gallery photos allowed. */
					__( 'A product can have at most %s extra photos.', 'kanzoo-store-manager' ),
					number_format_i18n( self::MAX_GALLERY )
				)
			);

			return;
		}

		/*
		 * to_ids collapses a repeated id rather than refusing the save. That
		 * is not the silent truncation the cap above exists to prevent: the
		 * second copy of a photo carries no information, so dropping it loses
		 * the merchant nothing, whereas cutting a list short would lose photos
		 * they chose.
		 */
		$ids = Validator::to_ids( $fields['galleryIds'] );

		if ( array() === $ids ) {
			return;
		}

		$valid = $this->media->validate_ids( $ids );

		if ( is_wp_error( $valid ) ) {
			$validator->add_error( 'galleryIds', (string) $valid->get_error_message() );
		}
	}

	/**
	 * Check a field against a WooCommerce-provided allow-list.
	 *
	 * When WooCommerce is not far enough along to supply the list, the field is
	 * left to WooCommerce's own setter rather than refused: rejecting every
	 * value because the vocabulary is unavailable would be worse than letting
	 * the setter decide.
	 *
	 * @param Validator            $validator     Error collector.
	 * @param array<string, mixed> $fields        Managed fields.
	 * @param string               $key           Field key.
	 * @param string               $function_name WooCommerce function returning the allow-list.
	 * @param string               $message       Message shown on the field.
	 */
	private function validate_choice( Validator $validator, array $fields, string $key, string $function_name, string $message ): void {
		if ( ! array_key_exists( $key, $fields ) ) {
			return;
		}

		$allowed = $this->allowed_keys( $function_name );

		if ( array() === $allowed ) {
			return;
		}

		if ( ! Validator::is_one_of( $fields[ $key ], $allowed ) ) {
			$validator->add_error( $key, $message );
		}
	}

	/**
	 * Check the sale price and its schedule against the regular price.
	 *
	 * The regular price used is the one the save will end up with, not the one
	 * on disk, so submitting both at once is checked against each other.
	 *
	 * @param Validator            $validator Error collector.
	 * @param array<string, mixed> $fields    Managed fields.
	 * @param \WC_Product          $product   Product being written.
	 */
	private function validate_sale( Validator $validator, array $fields, \WC_Product $product ): void {
		$regular = array_key_exists( 'regularPrice', $fields )
			? Validator::to_price( $fields['regularPrice'] )
			: (string) $product->get_regular_price();

		$sale = array_key_exists( 'salePrice', $fields )
			? Validator::to_price( $fields['salePrice'] )
			: (string) $product->get_sale_price();

		if ( '' !== $sale && '' !== $regular && is_numeric( $sale ) && is_numeric( $regular ) && (float) $sale >= (float) $regular ) {
			$validator->add_error( 'salePrice', __( 'The sale price needs to be lower than the regular price.', 'kanzoo-store-manager' ) );
		}

		foreach ( array( 'saleFrom', 'saleTo' ) as $key ) {
			if ( array_key_exists( $key, $fields ) && ! Validator::is_date( $fields[ $key ] ) ) {
				$validator->add_error( $key, __( 'Please choose a valid date.', 'kanzoo-store-manager' ) );
			}
		}

		if ( $validator->has_errors() ) {
			return;
		}

		$from = array_key_exists( 'saleFrom', $fields ) ? trim( (string) $fields['saleFrom'] ) : $this->stored_sale_date( $product, 'from' );
		$to   = array_key_exists( 'saleTo', $fields ) ? trim( (string) $fields['saleTo'] ) : $this->stored_sale_date( $product, 'to' );

		if ( ! Validator::is_ordered_range( $from, $to ) ) {
			$validator->add_error( 'saleTo', __( 'The sale cannot end before it starts.', 'kanzoo-store-manager' ) );
		}
	}

	/**
	 * Check the SKU is usable and not already taken.
	 *
	 * @param Validator            $validator Error collector.
	 * @param array<string, mixed> $fields    Managed fields.
	 * @param \WC_Product          $product   Product being written.
	 */
	private function validate_sku( Validator $validator, array $fields, \WC_Product $product ): void {
		if ( ! array_key_exists( 'sku', $fields ) ) {
			return;
		}

		$sku = trim( (string) $fields['sku'] );

		if ( '' === $sku ) {
			return;
		}

		if ( strlen( $sku ) > 100 ) {
			$validator->add_error( 'sku', __( 'Please use a shorter reference code.', 'kanzoo-store-manager' ) );

			return;
		}

		if ( function_exists( 'wc_product_has_unique_sku' ) && ! wc_product_has_unique_sku( $product->get_id(), $sku ) ) {
			$validator->add_error( 'sku', __( 'Another product already uses that reference code.', 'kanzoo-store-manager' ) );
		}
	}

	/**
	 * Most terms of one kind a single product may be given.
	 *
	 * Matches the cap in Validator::to_ids(), which is what makes exceeding it
	 * an error here rather than a silent trim there.
	 */
	private const MAX_TERMS = 100;

	/**
	 * Check every submitted category is a real product category.
	 *
	 * Without this a crafted payload could attach a product to a term in some
	 * other taxonomy entirely.
	 *
	 * @param Validator            $validator Error collector.
	 * @param array<string, mixed> $fields    Managed fields.
	 */
	private function validate_categories( Validator $validator, array $fields ): void {
		if ( ! array_key_exists( 'categories', $fields ) ) {
			return;
		}

		if ( ! is_array( $fields['categories'] ) ) {
			$validator->add_error( 'categories', __( 'Please choose categories from the list.', 'kanzoo-store-manager' ) );

			return;
		}

		/*
		 * Refuse rather than truncate. The id list is capped downstream, so a
		 * longer one would otherwise be quietly cut and the merchant would find
		 * categories missing from a product they thought they had just saved.
		 */
		if ( count( $fields['categories'] ) > self::MAX_TERMS ) {
			$validator->add_error(
				'categories',
				sprintf(
					/* translators: %s: the largest number of categories allowed. */
					__( 'A product can be in at most %s categories.', 'kanzoo-store-manager' ),
					number_format_i18n( self::MAX_TERMS )
				)
			);

			return;
		}

		foreach ( Validator::to_ids( $fields['categories'] ) as $id ) {
			$term = get_term( $id, 'product_cat' );

			if ( ! $term instanceof \WP_Term ) {
				$validator->add_error( 'categories', __( 'One of those categories no longer exists. Please choose again.', 'kanzoo-store-manager' ) );

				return;
			}
		}
	}

	/**
	 * Check the user may file products under categories and tags at all.
	 *
	 * WooCommerce governs this with its own capability, which a site owner can
	 * withhold from a role while still letting it edit products. Nothing else
	 * in the save path consults it.
	 *
	 * @param Validator            $validator Error collector.
	 * @param array<string, mixed> $fields    Managed fields.
	 */
	private function validate_term_permissions( Validator $validator, array $fields ): void {
		$taxonomies = array(
			'categories' => 'product_cat',
			'tags'       => 'product_tag',
		);

		foreach ( $taxonomies as $field => $taxonomy ) {
			if ( ! array_key_exists( $field, $fields ) ) {
				continue;
			}

			$object     = get_taxonomy( $taxonomy );
			$capability = is_object( $object ) && isset( $object->cap->assign_terms )
				? (string) $object->cap->assign_terms
				: 'assign_product_terms';

			if ( ! current_user_can( $capability ) ) {
				$validator->add_error(
					$field,
					'categories' === $field
						? __( 'You do not have permission to change which categories a product is in.', 'kanzoo-store-manager' )
						: __( 'You do not have permission to change a product\'s tags.', 'kanzoo-store-manager' )
				);
			}
		}
	}

	/**
	 * Apply the submitted fields to the product object.
	 *
	 * @param \WC_Product          $product   Product.
	 * @param array<string, mixed> $fields    Managed fields.
	 * @param Validator            $validator Error collector.
	 */
	private function apply( \WC_Product $product, array $fields, Validator $validator ): void {
		$this->created_tags = array();

		if ( array_key_exists( 'name', $fields ) ) {
			$product->set_name( sanitize_text_field( (string) $fields['name'] ) );
		}

		if ( array_key_exists( 'status', $fields ) ) {
			$product->set_status( sanitize_key( (string) $fields['status'] ) );
		}

		/*
		 * Descriptions may carry markup, so they are run through the same
		 * filter WordPress applies to post content. The Store Manager role
		 * deliberately lacks unfiltered_html, and this makes that explicit
		 * rather than relying on the save path to apply it later.
		 */
		if ( array_key_exists( 'shortDescription', $fields ) ) {
			$product->set_short_description( wp_kses_post( (string) $fields['shortDescription'] ) );
		}

		if ( array_key_exists( 'description', $fields ) ) {
			$product->set_description( wp_kses_post( (string) $fields['description'] ) );
		}

		if ( array_key_exists( 'regularPrice', $fields ) ) {
			$product->set_regular_price( Validator::to_price( $fields['regularPrice'] ) );
		}

		if ( array_key_exists( 'salePrice', $fields ) ) {
			$product->set_sale_price( Validator::to_price( $fields['salePrice'] ) );
		}

		/*
		 * A sale runs from the start of its first day to the end of its last,
		 * which is what WooCommerce's own editor writes. Storing the end date
		 * at midnight instead would end every scheduled sale a day early.
		 */
		if ( array_key_exists( 'saleFrom', $fields ) ) {
			$from = trim( (string) $fields['saleFrom'] );

			$product->set_date_on_sale_from( '' === $from ? '' : $from . ' 00:00:00' );
		}

		if ( array_key_exists( 'saleTo', $fields ) ) {
			$to = trim( (string) $fields['saleTo'] );

			$product->set_date_on_sale_to( '' === $to ? '' : $to . ' 23:59:59' );
		}

		if ( array_key_exists( 'sku', $fields ) ) {
			try {
				$product->set_sku( wc_clean( (string) $fields['sku'] ) );
			} catch ( \WC_Data_Exception $exception ) {
				$validator->add_error( 'sku', __( 'Another product already uses that reference code.', 'kanzoo-store-manager' ) );
			}
		}

		if ( array_key_exists( 'manageStock', $fields ) ) {
			$product->set_manage_stock( Validator::to_bool( $fields['manageStock'] ) );
		}

		if ( array_key_exists( 'stockQuantity', $fields ) ) {
			$quantity = trim( (string) $fields['stockQuantity'] );

			$product->set_stock_quantity( '' === $quantity ? '' : (int) $quantity );
		}

		/*
		 * Only meaningful when stock is not being counted: with counting on,
		 * WooCommerce derives the status from the quantity during save and
		 * would overwrite anything set here.
		 */
		if (
			array_key_exists( 'stockStatus', $fields )
			&& ! $product->get_manage_stock()
			&& ! in_array( $product->get_type(), array( 'variable', 'grouped' ), true )
		) {
			$product->set_stock_status( sanitize_key( (string) $fields['stockStatus'] ) );
		}

		if ( array_key_exists( 'backorders', $fields ) ) {
			$product->set_backorders( sanitize_key( (string) $fields['backorders'] ) );
		}

		if ( array_key_exists( 'lowStockAmount', $fields ) ) {
			$low = trim( (string) $fields['lowStockAmount'] );

			$product->set_low_stock_amount( '' === $low ? '' : (int) $low );
		}

		if ( array_key_exists( 'soldIndividually', $fields ) ) {
			$product->set_sold_individually( Validator::to_bool( $fields['soldIndividually'] ) );
		}

		if ( array_key_exists( 'categories', $fields ) ) {
			$product->set_category_ids( Validator::to_ids( $fields['categories'] ) );
		}

		if ( array_key_exists( 'tags', $fields ) ) {
			$product->set_tag_ids( $this->resolve_tag_ids( $fields['tags'], $validator ) );
		}

		/*
		 * Null and '' both mean "no featured image". WooCommerce's setter takes
		 * '' for that, so they are normalised here rather than storing the
		 * integer zero, which would leave a _thumbnail_id row pointing nowhere.
		 */
		if ( array_key_exists( 'imageId', $fields ) ) {
			$image_id = (int) $fields['imageId'];

			$product->set_image_id( $image_id > 0 ? $image_id : '' );
		}

		if ( array_key_exists( 'galleryIds', $fields ) ) {
			$product->set_gallery_image_ids( Validator::to_ids( $fields['galleryIds'] ) );
		}
	}

	/**
	 * Refuse tags that would have to be created by somebody who may not.
	 *
	 * Checked here, with everything else, because creating a tag is a write:
	 * finding out halfway through the save used to leave the tags created
	 * before the refusal sitting in the store, attached to nothing.
	 *
	 * @param Validator            $validator Error collector.
	 * @param array<string, mixed> $fields    Managed fields.
	 */
	private function validate_new_tags( Validator $validator, array $fields ): void {
		if ( ! array_key_exists( 'tags', $fields ) ) {
			return;
		}

		if ( ! is_array( $fields['tags'] ) ) {
			$validator->add_error( 'tags', __( 'Please enter tags one at a time.', 'kanzoo-store-manager' ) );

			return;
		}

		if ( current_user_can( 'manage_product_terms' ) ) {
			return;
		}

		foreach ( $fields['tags'] as $raw ) {
			if ( is_array( $raw ) || is_object( $raw ) ) {
				continue;
			}

			$name = trim( sanitize_text_field( (string) $raw ) );

			if ( '' === $name || strlen( $name ) > 200 || get_term_by( 'name', $name, 'product_tag' ) instanceof \WP_Term ) {
				continue;
			}

			$validator->add_error(
				'tags',
				sprintf(
					/* translators: %s: the tag the person typed. */
					__( '“%s” is not an existing tag, and you do not have permission to create new ones.', 'kanzoo-store-manager' ),
					$name
				)
			);
		}
	}

	/**
	 * Turn submitted tag names into term ids, creating the ones that are new.
	 *
	 * Tags travel as names because the editor lets someone type one that does
	 * not exist yet. Creating a term is a capability of its own, so a user who
	 * lacks it gets told rather than silently losing the tag.
	 *
	 * @param mixed     $value     Raw submitted tags.
	 * @param Validator $validator Error collector.
	 *
	 * @return array<int, int>
	 */
	private function resolve_tag_ids( $value, Validator $validator ): array {
		if ( ! is_array( $value ) ) {
			$validator->add_error( 'tags', __( 'Please enter tags one at a time.', 'kanzoo-store-manager' ) );

			return array();
		}

		$ids      = array();
		$can_make = current_user_can( 'manage_product_terms' );

		foreach ( $value as $raw ) {
			if ( is_array( $raw ) || is_object( $raw ) ) {
				continue;
			}

			$name = sanitize_text_field( (string) $raw );
			$name = trim( $name );

			if ( '' === $name || strlen( $name ) > 200 ) {
				continue;
			}

			$term = get_term_by( 'name', $name, 'product_tag' );

			if ( $term instanceof \WP_Term ) {
				$ids[] = (int) $term->term_id;

				continue;
			}

			if ( ! $can_make ) {
				$validator->add_error(
					'tags',
					sprintf(
						/* translators: %s: the tag the person typed. */
						__( '“%s” is not an existing tag, and you do not have permission to create new ones.', 'kanzoo-store-manager' ),
						$name
					)
				);

				continue;
			}

			$created = wp_insert_term( $name, 'product_tag' );

			if ( is_wp_error( $created ) ) {
				// A term created by a concurrent request reports as existing.
				$existing = $created->get_error_data( 'term_exists' );

				if ( $existing ) {
					$ids[] = (int) $existing;
				}

				continue;
			}

			if ( isset( $created['term_id'] ) ) {
				$ids[]                = (int) $created['term_id'];
				$this->created_tags[] = (int) $created['term_id'];
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Save the product and reload it.
	 *
	 * @param \WC_Product $product   Product.
	 * @param Validator   $validator Error collector.
	 *
	 * @return \WC_Product|\WP_Error
	 */
	private function persist( \WC_Product $product, Validator $validator ) {
		$created_tags       = $this->created_tags;
		$this->created_tags = array();

		try {
			$id = $product->save();
		} catch ( \WC_Data_Exception $exception ) {
			$this->remove_tags( $created_tags );

			/*
			 * WooCommerce raises this for a duplicate SKU and a handful of
			 * other invalid values. The message is WooCommerce's own and is
			 * written for a shop owner, so it is safe to pass on; anything
			 * unrecognised falls back to a generic message.
			 */
			$validator->add_error( 'sku', $exception->getMessage() );

			return $validator->to_wp_error( 'kzsm_invalid_product', $this->invalid_message() );
		}

		if ( ! $id ) {
			$this->remove_tags( $created_tags );

			return new \WP_Error(
				'kzsm_product_not_saved',
				__( 'We could not save this product. Please try again.', 'kanzoo-store-manager' ),
				array( 'status' => 500 )
			);
		}

		// Reload so the response reflects what WooCommerce actually stored,
		// including the values it derived during the save.
		$saved = wc_get_product( $id );

		return $saved instanceof \WC_Product ? $saved : $product;
	}

	/**
	 * Remove tags created for a save that did not happen.
	 *
	 * Tags have to exist before the product can point at them, so they are
	 * created during the save. When the save then fails, the tags it made are
	 * taken away again rather than left in the store attached to nothing.
	 *
	 * @param array<int, int> $term_ids Tags created by the failed save.
	 */
	private function remove_tags( array $term_ids ): void {
		foreach ( $term_ids as $term_id ) {
			wp_delete_term( $term_id, 'product_tag' );
		}
	}

	/**
	 * A sale date already on the product, in the form the client sends.
	 *
	 * @param \WC_Product $product Product.
	 * @param string      $which   Either `from` or `to`.
	 */
	private function stored_sale_date( \WC_Product $product, string $which ): string {
		$date = 'from' === $which ? $product->get_date_on_sale_from() : $product->get_date_on_sale_to();

		return $date instanceof \WC_DateTime ? $date->date( 'Y-m-d' ) : '';
	}

	/**
	 * The keys of a WooCommerce option map, when that map is available.
	 *
	 * @param string $function_name WooCommerce function returning a slug to label map.
	 *
	 * @return array<int, string>
	 */
	private function allowed_keys( string $function_name ): array {
		if ( ! function_exists( $function_name ) ) {
			return array();
		}

		return array_map( 'strval', array_keys( (array) call_user_func( $function_name ) ) );
	}

	/**
	 * The summary shown above field-level errors.
	 */
	private function invalid_message(): string {
		return __( 'Please check the highlighted fields and try again.', 'kanzoo-store-manager' );
	}
}
