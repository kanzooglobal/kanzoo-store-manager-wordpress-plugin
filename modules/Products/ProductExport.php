<?php
/**
 * Exporting and importing the parts of a catalogue a spreadsheet is good for.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Products;

use Kanzoo\StoreManager\Permissions;

defined( 'ABSPATH' ) || exit;

/**
 * The narrow slice of a product that belongs in a spreadsheet.
 *
 * WooCommerce ships a full CSV importer and exporter, and this is deliberately
 * not a second one. That tool can create products, delete them, rewrite their
 * descriptions and move their images, and it lives in wp-admin where somebody
 * who understands those consequences is standing. Rebuilding it in a portal
 * aimed at a shopkeeper would be rebuilding the sharpest tool in the shed
 * somewhere nobody expects to be cut.
 *
 * What a shop actually asks for is much smaller and much more common: a
 * supplier sends a new price list, or a stock take comes back on a spreadsheet,
 * and a hundred products need one or two numbers changed. So this exports the
 * columns that answer that, and imports exactly four of them back:
 *
 * - matched on SKU, never on id, because a spreadsheet that came from a
 *   supplier has SKUs in it and knows nothing about this site's ids;
 * - updating only, never creating and never deleting;
 * - a column left out of the file changes nothing, so a price list with no
 *   stock column cannot empty the shop's stock;
 * - and nothing is written until somebody has been shown, row by row, what
 *   would change.
 */
final class ProductExport {

	/**
	 * Columns the export writes, in order.
	 *
	 * @var array<int, string>
	 */
	public const COLUMNS = array(
		'sku',
		'name',
		'type',
		'status',
		'regularPrice',
		'salePrice',
		'manageStock',
		'stockQuantity',
		'stockStatus',
		'categories',
		'tags',
		'updatedAt',
	);

	/**
	 * Columns an import will act on. Everything else in the file is ignored.
	 *
	 * @var array<int, string>
	 */
	public const IMPORTABLE = array( 'regularPrice', 'salePrice', 'stockQuantity', 'status' );

	/**
	 * Most rows one export will build, or one import will act on.
	 *
	 * A cap rather than a stream, because both ends of this are held in memory:
	 * the request that builds it and the browser that receives it. A catalogue
	 * past this size is one WooCommerce's own exporter should handle, and the
	 * screen says so rather than quietly sending half a catalogue.
	 */
	public const MAX_ROWS = 5000;

	/**
	 * Presenter, for the category names the export writes.
	 *
	 * @var ProductPresenter
	 */
	private ProductPresenter $presenter;

	/**
	 * Query service.
	 *
	 * @var ProductQuery
	 */
	private ProductQuery $query;

	/**
	 * Write service.
	 *
	 * @var ProductWriter
	 */
	private ProductWriter $writer;

	/**
	 * Constructor.
	 *
	 * @param ProductQuery     $query     Query service.
	 * @param ProductWriter    $writer    Write service.
	 * @param ProductPresenter $presenter Presenter.
	 */
	public function __construct( ProductQuery $query, ProductWriter $writer, ProductPresenter $presenter ) {
		$this->query     = $query;
		$this->writer    = $writer;
		$this->presenter = $presenter;
	}

	/**
	 * Every product matching a filter, as rows a spreadsheet can hold.
	 *
	 * @param array<string, mixed> $filters The same filters the list screen uses.
	 *
	 * @return array{rows: array<int, array<string, string>>, truncated: bool}
	 */
	public function rows( array $filters ): array {
		$rows      = array();
		$page      = 1;
		$truncated = false;

		do {
			$result = $this->query->search(
				array_merge(
					$filters,
					array(
						'page'     => $page,
						'per_page' => 100,
					)
				)
			);

			foreach ( $result['items'] as $item ) {
				if ( count( $rows ) >= self::MAX_ROWS ) {
					$truncated = true;

					break 2;
				}

				$product = wc_get_product( (int) ( $item['id'] ?? 0 ) );

				if ( $product instanceof \WC_Product ) {
					$rows[] = $this->row( $product );
				}
			}

			$pages = (int) ceil( max( 1, (int) $result['total'] ) / 100 );
			++$page;
		} while ( $page <= $pages );

		return array(
			'rows'      => $rows,
			'truncated' => $truncated,
		);
	}

	/**
	 * One product, as a row.
	 *
	 * Everything is a string. A spreadsheet has no types, and deciding what a
	 * blank cell meant is the importer's job, done once and explicitly.
	 *
	 * @param \WC_Product $product Product.
	 *
	 * @return array<string, string>
	 */
	private function row( \WC_Product $product ): array {
		$modified = $product->get_date_modified();
		$quantity = $product->get_stock_quantity();

		return array(
			'sku'           => (string) $product->get_sku(),
			'name'          => (string) $product->get_name(),
			'type'          => (string) $product->get_type(),
			'status'        => (string) $product->get_status(),
			'regularPrice'  => (string) $product->get_regular_price(),
			'salePrice'     => (string) $product->get_sale_price(),
			'manageStock'   => $product->get_manage_stock() ? 'yes' : 'no',
			'stockQuantity' => null === $quantity ? '' : (string) (int) $quantity,
			'stockStatus'   => (string) $product->get_stock_status(),
			'categories'    => implode( ', ', $this->category_names( $product ) ),
			'tags'          => implode( ', ', $this->presenter->tag_names( $product ) ),
			'updatedAt'     => $modified ? $modified->date( 'c' ) : '',
		);
	}

	/**
	 * What a file would do, without doing any of it.
	 *
	 * @param array<int, array<string, mixed>> $rows Submitted rows.
	 *
	 * @return array{rows: array<int, array<string, mixed>>, willChange: int, problems: int}
	 */
	public function preview( array $rows ): array {
		return $this->walk( $rows, false );
	}

	/**
	 * Write what the preview described.
	 *
	 * @param array<int, array<string, mixed>> $rows Submitted rows.
	 *
	 * @return array{rows: array<int, array<string, mixed>>, willChange: int, problems: int}
	 */
	public function apply( array $rows ): array {
		return $this->walk( $rows, true );
	}

	/**
	 * Work out what each row means, and optionally do it.
	 *
	 * The same code answers both questions on purpose. A preview produced by
	 * different code from the write is a preview of something else, and the one
	 * thing this feature promises is that what was shown is what happens.
	 *
	 * @param array<int, array<string, mixed>> $rows  Submitted rows.
	 * @param bool                             $write Whether to save.
	 *
	 * @return array{rows: array<int, array<string, mixed>>, willChange: int, problems: int}
	 */
	private function walk( array $rows, bool $write ): array {
		$out      = array();
		$changing = 0;
		$problems = 0;

		foreach ( $rows as $index => $row ) {
			$row = is_array( $row ) ? $row : array();
			$sku = trim( (string) ( $row['sku'] ?? '' ) );

			$entry = array(
				'line'    => (int) $index + 1,
				'sku'     => $sku,
				'name'    => '',
				'changes' => array(),
				'problem' => '',
				'note'    => '',
			);

			if ( '' === $sku ) {
				$entry['problem'] = __( 'This row has no product code, so there is nothing to match it to.', 'kanzoo-store-manager' );
				$out[]            = $entry;
				++$problems;

				continue;
			}

			$product_id = (int) wc_get_product_id_by_sku( $sku );
			$product    = $product_id > 0 ? wc_get_product( $product_id ) : null;

			/*
			 * A stock take's codes are often a variation's, because that is the
			 * code on the label. The code exists, so the row says whose it is
			 * and where its stock is changed, rather than that nothing has it.
			 */
			if ( $product instanceof \WC_Product_Variation ) {
				$entry['problem'] = __( 'That code belongs to one option of a product. Change its stock on the Inventory screen or the product\'s variations.', 'kanzoo-store-manager' );
				$out[]            = $entry;
				++$problems;

				continue;
			}

			if ( ! $product instanceof \WC_Product ) {
				$entry['problem'] = __( 'No product on this store has that code. Nothing was created — this importer only updates products that already exist.', 'kanzoo-store-manager' );
				$out[]            = $entry;
				++$problems;

				continue;
			}

			/*
			 * The name is only shown for a product this person may change.
			 * Otherwise a file of guessed codes would read out the names of
			 * drafts and private products the list keeps from them.
			 */
			if ( ! Permissions::can( 'products.edit', $product_id ) ) {
				$entry['problem'] = __( 'You do not have permission to change this product.', 'kanzoo-store-manager' );
				$out[]            = $entry;
				++$problems;

				continue;
			}

			$entry['name'] = (string) $product->get_name();

			$wanted = $this->wanted_changes( $product, $row );

			/*
			 * Every part of the row left out says so, in the one note. A row
			 * can lose its quantity and its price for different reasons, and
			 * reporting only the last would leave the other unmentioned. The
			 * same reason given for two columns is said once.
			 */
			$notes = array();

			/*
			 * A quantity means nothing on a product that is not counting stock:
			 * WooCommerce stores the number and ignores it. Applying it would
			 * be a change that changes nothing, reported as done — which is
			 * worse than refusing it, because somebody would believe the shelf
			 * had been counted.
			 */
			if ( isset( $wanted['stockQuantity'] ) && ! $product->get_manage_stock() ) {
				unset( $wanted['stockQuantity'] );

				$notes[] = __( 'This product is not counting stock, so the quantity in the file was left out. Turn on stock counting for it first.', 'kanzoo-store-manager' );
			}

			/*
			 * A column this kind of product does not have — a price for one
			 * whose price lives on its variations — is said so in the preview,
			 * not discovered as a failure after "Apply". The writer refuses it
			 * either way; this is where the person can still read why.
			 */
			foreach ( array_keys( $wanted ) as $field ) {
				$refusal = ProductTypes::refusal( $product->get_type(), (string) $field );

				if ( '' !== $refusal ) {
					unset( $wanted[ $field ] );

					$notes[] = $refusal . ' ' . __( 'That part of the row was left out.', 'kanzoo-store-manager' );
				}
			}

			$entry['note'] = implode( ' ', array_unique( $notes ) );

			if ( array() === $wanted ) {
				if ( '' !== $entry['note'] ) {
					++$problems;
				}

				$out[] = $entry;

				continue;
			}

			/*
			 * A quantity is written as the number in the file, not as a
			 * change to the number on the shelf, so a sale made between the
			 * preview and "Make these changes" would be written over. The
			 * screen sends back, for each row, the quantity its preview showed
			 * as current; a row whose stock has moved since is left alone.
			 */
			if ( $write && ! $this->stock_is_as_previewed( $row, $wanted ) ) {
				$entry['problem'] = __( 'The stock for this product changed after the preview, so nothing in this row was changed. Import the file again to see the current numbers.', 'kanzoo-store-manager' );
				$out[]            = $entry;
				++$problems;

				continue;
			}

			$entry['changes'] = $wanted;
			++$changing;

			if ( $write ) {
				$fields = array();

				foreach ( $wanted as $field => $pair ) {
					$fields[ $field ] = $pair['to'];
				}

				/*
				 * Written through the same writer the editor uses, with an
				 * empty version: a spreadsheet has no version to carry, and
				 * the quantity was checked against the preview above. Every
				 * other guard — the type check, the validation, the
				 * partial-update rule that leaves untouched fields alone —
				 * still applies.
				 */
				$result = $this->writer->update( $product, $fields, '' );

				if ( is_wp_error( $result ) ) {
					// The reason given against a field says more than the summary.
					$data             = $result->get_error_data();
					$reasons          = is_array( $data ) && isset( $data['fields'] ) && is_array( $data['fields'] ) ? array_values( $data['fields'] ) : array();
					$entry['problem'] = array() !== $reasons ? (string) $reasons[0] : $result->get_error_message();
					$entry['changes'] = array();
					--$changing;
					++$problems;
				}
			}

			$out[] = $entry;
		}

		return array(
			'rows'       => $out,
			'willChange' => $changing,
			'problems'   => $problems,
		);
	}

	/**
	 * Whether a row's stock change is the one its preview showed.
	 *
	 * A row sent without a preview's record — by a caller from before this
	 * check, or one that never previewed — is taken as it comes, as a save
	 * without a version token is elsewhere.
	 *
	 * @param array<string, mixed>                           $row    Submitted row.
	 * @param array<string, array{from: string, to: string}> $wanted What the row would change now.
	 */
	private function stock_is_as_previewed( array $row, array $wanted ): bool {
		if ( ! isset( $row['previewed'] ) || ! is_array( $row['previewed'] ) || ! isset( $wanted['stockQuantity'] ) ) {
			return true;
		}

		// A stock change the preview did not show at all is a change since.
		if ( ! array_key_exists( 'stockQuantity', $row['previewed'] ) || ! is_scalar( $row['previewed']['stockQuantity'] ) ) {
			return false;
		}

		return trim( (string) $row['previewed']['stockQuantity'] ) === $wanted['stockQuantity']['from'];
	}

	/**
	 * What one row would change about one product.
	 *
	 * A column absent from the row changes nothing. That is the rule that makes
	 * a price list safe to import: it has no stock column, and so it cannot
	 * empty the shop's stock.
	 *
	 * @param \WC_Product          $product Product.
	 * @param array<string, mixed> $row     Submitted row.
	 *
	 * @return array<string, array{from: string, to: string}>
	 */
	private function wanted_changes( \WC_Product $product, array $row ): array {
		$current = array(
			'regularPrice'  => (string) $product->get_regular_price(),
			'salePrice'     => (string) $product->get_sale_price(),
			'stockQuantity' => null === $product->get_stock_quantity() ? '' : (string) (int) $product->get_stock_quantity(),
			'status'        => (string) $product->get_status(),
		);

		$changes = array();

		foreach ( self::IMPORTABLE as $field ) {
			if ( ! array_key_exists( $field, $row ) ) {
				continue;
			}

			$value = trim( (string) $row[ $field ] );

			if ( $value === $current[ $field ] ) {
				continue;
			}

			$changes[ $field ] = array(
				'from' => $current[ $field ],
				'to'   => $value,
			);
		}

		return $changes;
	}

	/**
	 * The names of a product's categories.
	 *
	 * @param \WC_Product $product Product.
	 *
	 * @return array<int, string>
	 */
	private function category_names( \WC_Product $product ): array {
		$names = array();

		foreach ( (array) $product->get_category_ids() as $term_id ) {
			$term = get_term( (int) $term_id, 'product_cat' );

			if ( $term instanceof \WP_Term ) {
				$names[] = $term->name;
			}
		}

		return $names;
	}
}
