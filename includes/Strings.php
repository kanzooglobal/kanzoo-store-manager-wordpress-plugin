<?php
/**
 * Client-facing strings.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager;

defined( 'ABSPATH' ) || exit;

/**
 * Every string the browser renders, translated on the server.
 *
 * Keeping translation in PHP means the portal needs no JavaScript translation
 * runtime, no generated JSON language files and no build step, and it means the
 * text ships through the same `.pot` workflow as the rest of the plugin.
 *
 * The wording here is the product. It is written for a shop owner, not a
 * developer: no post types, no taxonomies, no meta, no endpoints.
 */
final class Strings {

	/**
	 * The translated string map handed to the application.
	 *
	 * @return array<string, string>
	 */
	public static function all(): array {
		$strings = array(

			// Generic feedback.
			'genericError'                => __( 'Something went wrong. Please try again.', 'kanzoo-store-manager' ),
			'networkError'                => __( 'We could not reach your store. Please check your connection and try again.', 'kanzoo-store-manager' ),
			'unreadableResponse'          => __( 'Your store replied, but the reply could not be read. The change may already be saved, so reload the page and check before trying again.', 'kanzoo-store-manager' ),
			'somethingWentWrong'          => __( 'Something went wrong', 'kanzoo-store-manager' ),
			'couldNotLoad'                => __( 'We could not load this page', 'kanzoo-store-manager' ),
			'tryAgain'                    => __( 'Try again', 'kanzoo-store-manager' ),
			'sessionExpired'              => __( 'You have been signed out. Sign in again to carry on where you left off.', 'kanzoo-store-manager' ),
			'signInAgain'                 => __( 'Sign in again', 'kanzoo-store-manager' ),
			'loading'                     => __( 'Loading…', 'kanzoo-store-manager' ),
			'refresh'                     => __( 'Refresh', 'kanzoo-store-manager' ),
			'dismiss'                     => __( 'Dismiss', 'kanzoo-store-manager' ),
			'viewAll'                     => __( 'View all', 'kanzoo-store-manager' ),
			'saveChanges'                 => __( 'Save changes', 'kanzoo-store-manager' ),
			'cancel'                      => __( 'Cancel', 'kanzoo-store-manager' ),

			// Dashboard.
			'dashboardTitle'              => __( 'Dashboard', 'kanzoo-store-manager' ),
			'dashboardSubtitle'           => __( 'A live look at your store right now.', 'kanzoo-store-manager' ),
			/* translators: %s: the person's first name. */
			'goodMorning'                 => __( 'Good morning, %s', 'kanzoo-store-manager' ),
			/* translators: %s: the person's first name. */
			'goodAfternoon'               => __( 'Good afternoon, %s', 'kanzoo-store-manager' ),
			/* translators: %s: the person's first name. */
			'goodEvening'                 => __( 'Good evening, %s', 'kanzoo-store-manager' ),
			'statProducts'                => __( 'Products', 'kanzoo-store-manager' ),
			'statProductsHint'            => __( 'Live on your store', 'kanzoo-store-manager' ),
			'statOrdersToFulfil'          => __( 'Orders to fulfil', 'kanzoo-store-manager' ),
			'statOrdersToFulfilHint'      => __( 'Processing or on hold', 'kanzoo-store-manager' ),
			'statLowStock'                => __( 'Low stock', 'kanzoo-store-manager' ),
			'statLowStockHint'            => __( 'Running down, worth reordering', 'kanzoo-store-manager' ),
			'statOutOfStock'              => __( 'Out of stock', 'kanzoo-store-manager' ),
			'statOutOfStockHint'          => __( 'Customers cannot buy these', 'kanzoo-store-manager' ),
			'addProduct'                  => __( 'Add product', 'kanzoo-store-manager' ),
			'createCoupon'                => __( 'Create coupon', 'kanzoo-store-manager' ),

			// Orders on the dashboard.
			'recentOrders'                => __( 'Recent orders', 'kanzoo-store-manager' ),
			'noOrdersTitle'               => __( 'No orders yet', 'kanzoo-store-manager' ),
			'noOrdersText'                => __( 'When a customer places an order it will appear here.', 'kanzoo-store-manager' ),
			'columnOrder'                 => __( 'Order', 'kanzoo-store-manager' ),
			'columnCustomer'              => __( 'Customer', 'kanzoo-store-manager' ),
			'columnDate'                  => __( 'Date', 'kanzoo-store-manager' ),
			'columnTotal'                 => __( 'Total', 'kanzoo-store-manager' ),
			'columnStatus'                => __( 'Status', 'kanzoo-store-manager' ),

			// Inventory on the dashboard.
			'inventoryAlerts'             => __( 'Inventory alerts', 'kanzoo-store-manager' ),
			'stockHealthyTitle'           => __( 'Everything is well stocked', 'kanzoo-store-manager' ),
			'stockHealthyText'            => __( 'Nothing is running low or sold out at the moment.', 'kanzoo-store-manager' ),
			'columnProduct'               => __( 'Product', 'kanzoo-store-manager' ),
			'columnStock'                 => __( 'Stock', 'kanzoo-store-manager' ),
			'sku'                         => __( 'SKU', 'kanzoo-store-manager' ),
			'outOfStock'                  => __( 'Out of stock', 'kanzoo-store-manager' ),
			/* translators: %s: number of items remaining. */
			'unitsLeft'                   => __( '%s left', 'kanzoo-store-manager' ),

			// Account.
			'accountTitle'                => __( 'Your account', 'kanzoo-store-manager' ),
			'accountSubtitle'             => __( 'Update your name, your email address and your password.', 'kanzoo-store-manager' ),
			'yourDetails'                 => __( 'Your details', 'kanzoo-store-manager' ),
			'firstName'                   => __( 'First name', 'kanzoo-store-manager' ),
			'lastName'                    => __( 'Last name', 'kanzoo-store-manager' ),
			'displayName'                 => __( 'Display name', 'kanzoo-store-manager' ),
			'displayNameHelp'             => __( 'This is the name shown to you inside the Store Manager.', 'kanzoo-store-manager' ),
			'emailAddress'                => __( 'Email address', 'kanzoo-store-manager' ),
			'detailsSaved'                => __( 'Your details have been saved.', 'kanzoo-store-manager' ),
			'password'                    => __( 'Password', 'kanzoo-store-manager' ),
			'currentPassword'             => __( 'Current password', 'kanzoo-store-manager' ),
			'currentPasswordForEmailHelp' => __( 'For your security, confirm your password before changing your email address.', 'kanzoo-store-manager' ),
			'newPassword'                 => __( 'New password', 'kanzoo-store-manager' ),
			'newPasswordHelp'             => __( 'Use at least 12 characters. A few unrelated words makes a strong, memorable password.', 'kanzoo-store-manager' ),
			'confirmPassword'             => __( 'Confirm new password', 'kanzoo-store-manager' ),
			'changePassword'              => __( 'Change password', 'kanzoo-store-manager' ),
			'passwordsDoNotMatch'         => __( 'These two passwords do not match.', 'kanzoo-store-manager' ),
			'passwordChanged'             => __( 'Your password has been changed.', 'kanzoo-store-manager' ),

			// Products list.
			'productsTitle'               => __( 'Products', 'kanzoo-store-manager' ),
			'productsSubtitle'            => __( 'Manage your catalogue, prices and availability.', 'kanzoo-store-manager' ),
			'searchProducts'              => __( 'Search products', 'kanzoo-store-manager' ),
			'searchProductsPlaceholder'   => __( 'Search by name or SKU', 'kanzoo-store-manager' ),
			'filterStatus'                => __( 'Status', 'kanzoo-store-manager' ),
			'filterType'                  => __( 'Type', 'kanzoo-store-manager' ),
			'filterCategory'              => __( 'Category', 'kanzoo-store-manager' ),
			'filterStock'                 => __( 'Stock', 'kanzoo-store-manager' ),
			'allStatuses'                 => __( 'All statuses', 'kanzoo-store-manager' ),
			'allTypes'                    => __( 'All types', 'kanzoo-store-manager' ),
			'allCategories'               => __( 'All categories', 'kanzoo-store-manager' ),
			'allStock'                    => __( 'Any stock level', 'kanzoo-store-manager' ),
			'columnType'                  => __( 'Type', 'kanzoo-store-manager' ),
			'columnPrice'                 => __( 'Price', 'kanzoo-store-manager' ),
			'columnUpdated'               => __( 'Last updated', 'kanzoo-store-manager' ),
			'columnActions'               => __( 'Actions', 'kanzoo-store-manager' ),
			/* translators: %s: product name. */
			'actionsForProduct'           => __( 'Actions for %s', 'kanzoo-store-manager' ),
			'edit'                        => __( 'Edit', 'kanzoo-store-manager' ),
			'duplicate'                   => __( 'Duplicate', 'kanzoo-store-manager' ),
			'viewProduct'                 => __( 'View product', 'kanzoo-store-manager' ),
			'moveToTrash'                 => __( 'Move to trash', 'kanzoo-store-manager' ),

			// Choosing several products on the list and doing one thing to all of them.
			/* translators: %s: the product's name. */
			'selectProduct'               => __( 'Select %s', 'kanzoo-store-manager' ),
			'selectEveryProductHere'      => __( 'Select every product on this page', 'kanzoo-store-manager' ),
			'bulkOneSelected'             => __( '1 product selected', 'kanzoo-store-manager' ),
			/* translators: %s: how many products are ticked. */
			'bulkManySelected'            => __( '%s products selected', 'kanzoo-store-manager' ),
			'bulkChooseStatus'            => __( 'Move to…', 'kanzoo-store-manager' ),
			'bulkChooseStatusFirst'       => __( 'Choose what to move these products to first.', 'kanzoo-store-manager' ),
			'bulkApply'                   => __( 'Apply', 'kanzoo-store-manager' ),
			'bulkClearSelection'          => __( 'Clear selection', 'kanzoo-store-manager' ),
			'bulkStatusTitle'             => __( 'Change these products?', 'kanzoo-store-manager' ),
			/* translators: %s: the status the product will be moved to. */
			'bulkStatusTextOne'           => __( '1 product will be moved to %s. Nothing else about it changes.', 'kanzoo-store-manager' ),
			/* translators: 1: how many products, 2: the status they will be moved to. */
			'bulkStatusText'              => __( '%1$s products will be moved to %2$s. Nothing else about them changes.', 'kanzoo-store-manager' ),
			'bulkStatusChangedOne'        => __( '1 product updated.', 'kanzoo-store-manager' ),
			/* translators: %s: how many products were updated. */
			'bulkStatusChanged'           => __( '%s products updated.', 'kanzoo-store-manager' ),
			'bulkTrashTitle'              => __( 'Move these products to trash?', 'kanzoo-store-manager' ),
			'bulkTrashTextOne'            => __( '1 product will be moved to trash. Customers will no longer see it. You can put it back from the WordPress admin.', 'kanzoo-store-manager' ),
			/* translators: %s: how many products will be moved to trash. */
			'bulkTrashText'               => __( '%s products will be moved to trash. Customers will no longer see them. You can put them back from the WordPress admin.', 'kanzoo-store-manager' ),
			'bulkTrashedOne'              => __( '1 product moved to trash.', 'kanzoo-store-manager' ),
			/* translators: %s: how many products were moved to trash. */
			'bulkTrashed'                 => __( '%s products moved to trash.', 'kanzoo-store-manager' ),
			'bulkPartlyDoneTitle'         => __( 'Some products were not changed', 'kanzoo-store-manager' ),
			/* translators: 1: how many products changed, 2: how many could not. */
			'bulkPartlyDoneText'          => __( '%1$s changed. %2$s could not be, and each one is named below.', 'kanzoo-store-manager' ),
			'statusPublished'             => __( 'Published', 'kanzoo-store-manager' ),
			'statusDraft'                 => __( 'Draft', 'kanzoo-store-manager' ),
			'statusPending'               => __( 'Pending review', 'kanzoo-store-manager' ),
			'noProductsTitle'             => __( 'You have not added any products yet', 'kanzoo-store-manager' ),
			'noProductsText'              => __( 'Once you add a product it will appear here, ready to sell.', 'kanzoo-store-manager' ),
			'addFirstProduct'             => __( 'Add your first product', 'kanzoo-store-manager' ),
			'noMatchesTitle'              => __( 'Nothing matches that search', 'kanzoo-store-manager' ),
			'noMatchesText'               => __( 'Try a different word, or clear the filters to see everything again.', 'kanzoo-store-manager' ),
			'clearFilters'                => __( 'Clear filters', 'kanzoo-store-manager' ),

			// Taking the catalogue out to a spreadsheet, and bringing numbers back.
			'exportLabel'                 => __( 'Export', 'kanzoo-store-manager' ),
			'exportFilename'              => __( 'products.csv', 'kanzoo-store-manager' ),
			'exportDoneOne'               => __( '1 product exported.', 'kanzoo-store-manager' ),
			/* translators: %s: how many products were written to the file. */
			'exportDone'                  => __( '%s products exported.', 'kanzoo-store-manager' ),
			'exportNothing'               => __( 'There is nothing to export with these filters.', 'kanzoo-store-manager' ),
			/* translators: %s: how many products were written to the file. */
			'exportTruncated'             => __( 'The first %s products were exported. Narrow the list with the filters to export the rest.', 'kanzoo-store-manager' ),
			'importLabel'                 => __( 'Import', 'kanzoo-store-manager' ),
			'importTitle'                 => __( 'Update products from a spreadsheet', 'kanzoo-store-manager' ),
			'importApply'                 => __( 'Make these changes', 'kanzoo-store-manager' ),
			'importWhatChanges'           => __( 'What changes', 'kanzoo-store-manager' ),
			'importUnreadable'            => __( 'That file could not be read. It needs to be a CSV saved from a spreadsheet.', 'kanzoo-store-manager' ),
			'importEmpty'                 => __( 'That file has a heading row and nothing under it.', 'kanzoo-store-manager' ),
			'importNeedsSku'              => __( 'That file needs a column called sku, so each row can be matched to a product.', 'kanzoo-store-manager' ),
			'importPreviewTitle'          => __( 'Nothing has changed yet', 'kanzoo-store-manager' ),
			/* translators: 1: how many products would change, 2: how many rows could not be used. */
			'importPreviewText'           => __( '%1$s products would change. %2$s of the rows could not be used, and each one says why. Nothing is saved until you choose to make these changes.', 'kanzoo-store-manager' ),
			'importAppliedTitle'          => __( 'Done', 'kanzoo-store-manager' ),
			/* translators: 1: how many products were changed, 2: how many rows could not be used. */
			'importAppliedText'           => __( '%1$s products were changed. %2$s of the rows could not be used.', 'kanzoo-store-manager' ),
			'importDoneOne'               => __( '1 product updated from the spreadsheet.', 'kanzoo-store-manager' ),
			/* translators: %s: how many products were updated. */
			'importDone'                  => __( '%s products updated from the spreadsheet.', 'kanzoo-store-manager' ),
			'importNothingToDoTitle'      => __( 'Nothing to change', 'kanzoo-store-manager' ),
			'importNothingToDoText'       => __( 'Every product in that file already matches what the shop holds.', 'kanzoo-store-manager' ),
			'importClose'                 => __( 'Close', 'kanzoo-store-manager' ),
			/* translators: 1: first row number, 2: last row number, 3: total number of products. */
			'showingRange'                => __( 'Showing %1$s to %2$s of %3$s', 'kanzoo-store-manager' ),
			'filters'                     => __( 'Filters', 'kanzoo-store-manager' ),
			/* translators: %s: how many filters are switched on. */
			'filtersInUse'                => __( '%s in use', 'kanzoo-store-manager' ),
			'pagination'                  => __( 'Pagination', 'kanzoo-store-manager' ),
			'previousPage'                => __( 'Previous', 'kanzoo-store-manager' ),
			'nextPage'                    => __( 'Next', 'kanzoo-store-manager' ),
			/* translators: 1: current page number, 2: total number of pages. */
			'pageOf'                      => __( 'Page %1$s of %2$s', 'kanzoo-store-manager' ),
			/* translators: %s: column name. */
			'sortByColumn'                => __( 'Sort by %s', 'kanzoo-store-manager' ),
			'noPrice'                     => __( 'No price set', 'kanzoo-store-manager' ),
			/* translators: %s: number of units in stock. */
			'unitsInStock'                => __( '%s in stock', 'kanzoo-store-manager' ),

			// Product editor.
			'addProductTitle'             => __( 'Add product', 'kanzoo-store-manager' ),
			'editProductTitle'            => __( 'Edit product', 'kanzoo-store-manager' ),
			'productDetailsTab'           => __( 'Details', 'kanzoo-store-manager' ),
			'productSectionsLabel'        => __( 'Product sections', 'kanzoo-store-manager' ),
			'addProductSubtitle'          => __( 'Fill in what customers will see, then publish it or keep it as a draft.', 'kanzoo-store-manager' ),
			/* translators: %s: date and time the product was last changed. */
			'lastUpdatedOn'               => __( 'Last updated %s', 'kanzoo-store-manager' ),
			'sectionGeneral'              => __( 'Product information', 'kanzoo-store-manager' ),
			'sectionPricing'              => __( 'Pricing', 'kanzoo-store-manager' ),
			'sectionInventory'            => __( 'Inventory', 'kanzoo-store-manager' ),
			'sectionOrganization'         => __( 'Organization', 'kanzoo-store-manager' ),
			'sectionPhotos'               => __( 'Photos', 'kanzoo-store-manager' ),

			// Photographs. Never "media" or "attachment": the person is
			// looking at pictures of the thing they are selling.
			'choosePhoto'                 => __( 'Choose a photo', 'kanzoo-store-manager' ),
			'replacePhoto'                => __( 'Replace photo', 'kanzoo-store-manager' ),
			'removePhoto'                 => __( 'Remove photo', 'kanzoo-store-manager' ),
			'noMainPhoto'                 => __( 'No main photo yet', 'kanzoo-store-manager' ),
			'extraPhotos'                 => __( 'More photos', 'kanzoo-store-manager' ),
			'addPhotos'                   => __( 'Add photos', 'kanzoo-store-manager' ),
			'photosHelp'                  => __( 'The main photo is the one customers see first. The rest appear alongside it on the product page.', 'kanzoo-store-manager' ),
			'uploadPhoto'                 => __( 'Upload a photo', 'kanzoo-store-manager' ),
			'uploadFailed'                => __( 'That photo could not be added', 'kanzoo-store-manager' ),
			'uploadTooLarge'              => __( 'That file is too large for this store to accept. Please choose a smaller one.', 'kanzoo-store-manager' ),
			'yourPhotos'                  => __( 'Your photos', 'kanzoo-store-manager' ),
			'searchPhotos'                => __( 'Search photos', 'kanzoo-store-manager' ),
			'searchPhotosPlaceholder'     => __( 'Search by name…', 'kanzoo-store-manager' ),
			'useSelected'                 => __( 'Use these', 'kanzoo-store-manager' ),
			'imageMissing'                => __( 'Preview unavailable', 'kanzoo-store-manager' ),
			'photoNoLongerAvailable'      => __( 'This photo is no longer in your library. Remove it to save changes here.', 'kanzoo-store-manager' ),
			'noPhotosYet'                 => __( 'No photos yet', 'kanzoo-store-manager' ),
			'noPhotosYetText'             => __( 'Upload a photo and it will be here whenever you need it.', 'kanzoo-store-manager' ),
			'noPhotosMatch'               => __( 'Nothing matches that search', 'kanzoo-store-manager' ),
			'noPhotosMatchText'           => __( 'Try a different word, or upload a new photo.', 'kanzoo-store-manager' ),
			'describePhoto'               => __( 'Describe this photo', 'kanzoo-store-manager' ),
			'photoDescription'            => __( 'What is in the photo?', 'kanzoo-store-manager' ),
			'photoDescriptionHelp'        => __( 'Read aloud to customers who cannot see the picture, and used by search engines. A short sentence is enough.', 'kanzoo-store-manager' ),
			/* translators: %d: the photo's position in the list, counting from one. */
			'movePhotoEarlier'            => __( 'Move photo %d earlier', 'kanzoo-store-manager' ),
			/* translators: %d: the photo's position in the list, counting from one. */
			'movePhotoLater'              => __( 'Move photo %d later', 'kanzoo-store-manager' ),
			/* translators: %d: the photo's position in the list, counting from one. */
			'makeMainPhoto'               => __( 'Make photo %d the main one', 'kanzoo-store-manager' ),
			/* translators: %d: the photo's position in the list, counting from one. */
			'removePhotoNumbered'         => __( 'Remove photo %d', 'kanzoo-store-manager' ),
			'save'                        => __( 'Save', 'kanzoo-store-manager' ),
			'couldNotSave'                => __( 'That could not be saved', 'kanzoo-store-manager' ),

			// Files a custom field holds: a care sheet, a manual, a certificate.
			'uploadFile'                  => __( 'Upload a file', 'kanzoo-store-manager' ),
			'replaceFile'                 => __( 'Replace file', 'kanzoo-store-manager' ),
			'removeFile'                  => __( 'Remove file', 'kanzoo-store-manager' ),
			'chooseFile'                  => __( 'Choose from your files', 'kanzoo-store-manager' ),
			'noFileChosen'                => __( 'No file chosen yet', 'kanzoo-store-manager' ),
			'fileNoLongerAvailable'       => __( 'This file is no longer in your library. Remove it or choose another.', 'kanzoo-store-manager' ),
			/* translators: %s: the kinds of file a field takes, such as "PDF, DOCX". */
			'fileKindsAccepted'           => __( 'Takes %s files.', 'kanzoo-store-manager' ),
			'yourFiles'                   => __( 'Your files', 'kanzoo-store-manager' ),
			'searchFiles'                 => __( 'Search files', 'kanzoo-store-manager' ),
			'useThisFile'                 => __( 'Use this file', 'kanzoo-store-manager' ),
			'noFilesYet'                  => __( 'No files yet', 'kanzoo-store-manager' ),
			'noFilesYetText'              => __( 'Upload a file here and it will be kept in your library.', 'kanzoo-store-manager' ),
			'noFilesMatchText'            => __( 'Try a different word.', 'kanzoo-store-manager' ),

			// Custom fields an administrator approved.
			'notSet'                      => __( 'Not set', 'kanzoo-store-manager' ),
			'nothingChosen'               => __( 'Nothing chosen', 'kanzoo-store-manager' ),
			/* translators: %s: a choice that was saved before it was taken off the field's list. */
			'choiceNoLongerOffered'       => __( '%s (no longer offered)', 'kanzoo-store-manager' ),
			'customFieldNotEditable'      => __( 'This can only be changed in the WordPress admin.', 'kanzoo-store-manager' ),
			/* translators: %s: the name of a colour field, such as "Glaze colour". */
			'chooseColour'                => __( 'Choose a colour for %s', 'kanzoo-store-manager' ),

			/*
			 * Options and variations. WooCommerce calls these attributes and
			 * variations; a shopkeeper calls them the choices a product comes
			 * in. The wording here follows the shopkeeper.
			 */
			'sectionOptions'              => __( 'Options', 'kanzoo-store-manager' ),
			'optionSetsTitle'             => __( 'Option sets', 'kanzoo-store-manager' ),
			'manageOptionSets'            => __( 'Edit option sets', 'kanzoo-store-manager' ),
			'saveOptionSets'              => __( 'Save option sets', 'kanzoo-store-manager' ),
			'optionSetsSaved'             => __( 'Option sets saved.', 'kanzoo-store-manager' ),
			'optionSetsSimpleHelp'        => __( 'These appear on the product page as extra details. To sell separate versions with their own prices, change this product’s type to one with options.', 'kanzoo-store-manager' ),
			'optionSetsVariableHelp'      => __( 'Mark a set as used for variations, then create the variations that go on sale.', 'kanzoo-store-manager' ),
			'noOptionSetsTitle'           => __( 'No option sets yet', 'kanzoo-store-manager' ),
			'noOptionSetsText'            => __( 'Add one below to describe the choices this product comes in.', 'kanzoo-store-manager' ),
			'addOptionSet'                => __( 'Add an option set', 'kanzoo-store-manager' ),
			'addSharedOptionSet'          => __( 'Use one of your store’s sets', 'kanzoo-store-manager' ),
			'addSharedOptionSetHelp'      => __( 'These are shared with the rest of your catalogue.', 'kanzoo-store-manager' ),
			'addOwnOptionSet'             => __( 'Or create one for this product', 'kanzoo-store-manager' ),
			'addOwnOptionSetHelp'         => __( 'Used only here. Give it a name, then add the values below.', 'kanzoo-store-manager' ),
			'ownOptionSetPlaceholder'     => __( 'e.g. Finish', 'kanzoo-store-manager' ),
			'optionSetAlreadyThere'       => __( 'This product already has a set with that name.', 'kanzoo-store-manager' ),
			'sharedOptionSetHelp'         => __( 'Shared with your whole catalogue. Choose from the values your store already has.', 'kanzoo-store-manager' ),
			'ownOptionSetHelp'            => __( 'Used only by this product, so you can type whatever you like.', 'kanzoo-store-manager' ),
			'allSharedValuesUsed'         => __( 'Every value your store has for this set is already here.', 'kanzoo-store-manager' ),
			'addValue'                    => __( 'Add a value', 'kanzoo-store-manager' ),
			'addValueHelp'                => __( 'Press Enter after each one.', 'kanzoo-store-manager' ),
			'addValuePlaceholder'         => __( 'e.g. Matte', 'kanzoo-store-manager' ),
			/* translators: %s: the value being removed. */
			'removeValue'                 => __( 'Remove %s', 'kanzoo-store-manager' ),
			/* translators: %s: the option set being removed. */
			'removeOptionSet'             => __( 'Remove %s', 'kanzoo-store-manager' ),
			'removeOptionSetText'         => __( 'The set is removed from this product when you save. Your store keeps it for other products.', 'kanzoo-store-manager' ),
			'showOnProductPage'           => __( 'Show on the product page', 'kanzoo-store-manager' ),
			'usedForVariations'           => __( 'Used for variations', 'kanzoo-store-manager' ),
			'usedForVariationsHelp'       => __( 'Customers choose from this set, and each combination can have its own price and stock.', 'kanzoo-store-manager' ),
			'add'                         => __( 'Add', 'kanzoo-store-manager' ),
			'remove'                      => __( 'Remove', 'kanzoo-store-manager' ),

			// Variations.
			'variationsTitle'             => __( 'Variations', 'kanzoo-store-manager' ),
			/* translators: 1: how many variations this product has, 2: the most it may have. */
			'variationCount'              => __( '%1$s of %2$s variations', 'kanzoo-store-manager' ),
			'noVariationsTitle'           => __( 'No variations yet', 'kanzoo-store-manager' ),
			'noVariationsText'            => __( 'Create the combinations your option sets describe, then give each one its price and stock.', 'kanzoo-store-manager' ),
			'noVariationAttributesText'   => __( 'First mark an option set as used for variations, and give it some values.', 'kanzoo-store-manager' ),
			'createVariations'            => __( 'Create the variations', 'kanzoo-store-manager' ),
			'createMissingVariations'     => __( 'Create missing variations', 'kanzoo-store-manager' ),
			'variationsCreatedOne'        => __( '1 variation created.', 'kanzoo-store-manager' ),
			/* translators: %s: how many variations were created. */
			'variationsCreated'           => __( '%s variations created.', 'kanzoo-store-manager' ),
			'variationsAlreadyThere'      => __( 'Every combination already exists.', 'kanzoo-store-manager' ),
			'couldNotCreate'              => __( 'Those could not be created', 'kanzoo-store-manager' ),
			'variationSaved'              => __( 'Variation saved.', 'kanzoo-store-manager' ),
			'variationRemoved'            => __( 'Variation removed.', 'kanzoo-store-manager' ),
			'removeVariation'             => __( 'Remove this variation?', 'kanzoo-store-manager' ),
			'removeVariationText'         => __( 'It is removed from your store straight away. Customers can no longer buy this combination.', 'kanzoo-store-manager' ),
			'anyCombination'              => __( 'Any combination', 'kanzoo-store-manager' ),
			'available'                   => __( 'Available', 'kanzoo-store-manager' ),
			'unavailable'                 => __( 'Not available', 'kanzoo-store-manager' ),
			'availableForSale'            => __( 'Available for sale', 'kanzoo-store-manager' ),
			'variationDescription'        => __( 'Note for this variation', 'kanzoo-store-manager' ),
			'variationDescriptionHelp'    => __( 'Shown to customers when they choose this combination.', 'kanzoo-store-manager' ),
			'usesMainPhoto'               => __( 'Uses the product’s main photo', 'kanzoo-store-manager' ),
			'stockFromParentTitle'        => __( 'Stock is counted on the product', 'kanzoo-store-manager' ),
			'stockOnProduct'              => __( 'Counted on the product', 'kanzoo-store-manager' ),
			'stockFromParentText'         => __( 'This variation sells from the product’s own stock. Change the number on the product, or count stock for this variation to give it a number of its own.', 'kanzoo-store-manager' ),
			'trackStock'                  => __( 'Count stock for this variation', 'kanzoo-store-manager' ),
			'trackStockHelp'              => __( 'Turn this on to keep a number that goes down as customers buy.', 'kanzoo-store-manager' ),
			'backToProduct'               => __( 'Back to the product', 'kanzoo-store-manager' ),

			// Stock.
			'inventoryTitle'              => __( 'Inventory', 'kanzoo-store-manager' ),
			'inventorySubtitle'           => __( 'Correct stock counts and see what is running low. Changes are saved together.', 'kanzoo-store-manager' ),
			'lineSaved'                   => __( 'Saved', 'kanzoo-store-manager' ),
			'searchStock'                 => __( 'Search stock', 'kanzoo-store-manager' ),
			'searchStockPlaceholder'      => __( 'Search by name or code', 'kanzoo-store-manager' ),
			'sortBy'                      => __( 'Sort by', 'kanzoo-store-manager' ),
			'sortByName'                  => __( 'Name, A to Z', 'kanzoo-store-manager' ),
			'sortByStockLowest'           => __( 'Fewest in stock first', 'kanzoo-store-manager' ),
			'sortByStockHighest'          => __( 'Most in stock first', 'kanzoo-store-manager' ),
			'sortByUpdated'               => __( 'Recently updated', 'kanzoo-store-manager' ),
			'noStockTitle'                => __( 'Nothing to count yet', 'kanzoo-store-manager' ),
			'noStockText'                 => __( 'Once you add a product it will appear here, ready to count.', 'kanzoo-store-manager' ),
			'noStockMatchesTitle'         => __( 'Nothing matches', 'kanzoo-store-manager' ),
			'noStockMatchesText'          => __( 'Try a different word, or clear the filters to see everything.', 'kanzoo-store-manager' ),
			'stockSaved'                  => __( 'Stock updated.', 'kanzoo-store-manager' ),
			/* translators: %s: how many lines were saved. */
			'stockLinesSaved'             => __( '%s lines saved.', 'kanzoo-store-manager' ),
			'stockOneLineWaiting'         => __( '1 line to save', 'kanzoo-store-manager' ),
			/* translators: %s: how many lines are waiting to be saved. */
			'stockLinesWaiting'           => __( '%s lines to save', 'kanzoo-store-manager' ),
			'stockPartlySavedTitle'       => __( 'Some lines were not saved', 'kanzoo-store-manager' ),
			/* translators: 1: how many lines saved, 2: how many could not. */
			'stockPartlySavedText'        => __( '%1$s saved. %2$s could not be, and each one says why. Your typing on those lines has been kept.', 'kanzoo-store-manager' ),
			/* translators: %s: the quantity in stock, or the availability, that the store holds now. */
			'stockHeldNow'                => __( 'In the store now: %s. Save again to replace it with what you entered.', 'kanzoo-store-manager' ),
			'discardChanges'              => __( 'Discard', 'kanzoo-store-manager' ),
			'stockLivesOnVariations'      => __( 'Stock is kept on each variation below.', 'kanzoo-store-manager' ),
			'stockNoVariations'           => __( 'This product has no variations yet, so there is no stock to count.', 'kanzoo-store-manager' ),
			'stockSoldElsewhere'          => __( 'Sold on another website, so there is no stock to keep here.', 'kanzoo-store-manager' ),
			'stockOnGroupedProducts'      => __( 'Stock is kept on each product in this group.', 'kanzoo-store-manager' ),
			'stockNotKept'                => __( 'This product does not keep stock of its own.', 'kanzoo-store-manager' ),
			'stockCountedOnProduct'       => __( 'Counted on the product, not here.', 'kanzoo-store-manager' ),
			/* translators: %s: the product or variation name. */
			'stockForItem'                => __( 'Quantity in stock for %s', 'kanzoo-store-manager' ),
			/* translators: %s: the product or variation name. */
			'availabilityForItem'         => __( 'Availability for %s', 'kanzoo-store-manager' ),

			// Orders.
			'ordersTitle'                 => __( 'Orders', 'kanzoo-store-manager' ),
			'ordersSubtitle'              => __( 'Find, check and fulfil the orders your customers place.', 'kanzoo-store-manager' ),

			// Customers: who has bought, how often, and what they ordered.
			'customersTitle'              => __( 'Customers', 'kanzoo-store-manager' ),
			'customersSubtitle'           => __( 'Who buys from you, how often, and what they have spent.', 'kanzoo-store-manager' ),
			'searchCustomers'             => __( 'Search customers', 'kanzoo-store-manager' ),
			'searchCustomersPlaceholder'  => __( 'Search by name or email', 'kanzoo-store-manager' ),
			'columnPlace'                 => __( 'Where', 'kanzoo-store-manager' ),
			'columnSpent'                 => __( 'Spent', 'kanzoo-store-manager' ),
			'columnAverageOrder'          => __( 'Average order', 'kanzoo-store-manager' ),
			'columnLastOrder'             => __( 'Last order', 'kanzoo-store-manager' ),
			'sortBySpentMost'             => __( 'Spent the most', 'kanzoo-store-manager' ),
			'sortByOrdersMost'            => __( 'Ordered most often', 'kanzoo-store-manager' ),
			'sortByLastOrder'             => __( 'Ordered most recently', 'kanzoo-store-manager' ),
			'customerGuest'               => __( 'Guest', 'kanzoo-store-manager' ),
			'customerViewOrders'          => __( 'Order history', 'kanzoo-store-manager' ),
			'customerNoOrders'            => __( 'No orders to show for this customer yet.', 'kanzoo-store-manager' ),
			'noCustomersTitle'            => __( 'No customers yet', 'kanzoo-store-manager' ),
			'noCustomersText'             => __( 'Once your shop takes its first order, whoever placed it appears here.', 'kanzoo-store-manager' ),
			'noCustomerMatchesTitle'      => __( 'No customers match that', 'kanzoo-store-manager' ),
			'noCustomerMatchesText'       => __( 'Try part of a name, or the email address they ordered with.', 'kanzoo-store-manager' ),
			'clearSearch'                 => __( 'Clear search', 'kanzoo-store-manager' ),
			'orderTitle'                  => __( 'Order', 'kanzoo-store-manager' ),
			/* translators: %s: the order number. */
			'orderNumber'                 => __( 'Order #%s', 'kanzoo-store-manager' ),
			'backToOrders'                => __( 'Back to orders', 'kanzoo-store-manager' ),

			// Working through the run of orders the list was showing.
			'allOrders'                   => __( 'all orders', 'kanzoo-store-manager' ),
			/* translators: 1: this order's place in the run, 2: how many orders are in it, 3: what the run is, such as “Processing”. */
			'orderQueuePosition'          => __( '%1$s of %2$s in %3$s', 'kanzoo-store-manager' ),
			'orderQueuePrevious'          => __( 'Previous', 'kanzoo-store-manager' ),
			'orderQueueNext'              => __( 'Next', 'kanzoo-store-manager' ),
			'printOrder'                  => __( 'Print', 'kanzoo-store-manager' ),
			'openOrder'                   => __( 'Open', 'kanzoo-store-manager' ),
			/* translators: %s: order number. */
			'openOrderNumber'             => __( 'Open order %s', 'kanzoo-store-manager' ),
			'searchOrders'                => __( 'Search orders', 'kanzoo-store-manager' ),
			'searchOrdersPlaceholder'     => __( 'Order number, name or email', 'kanzoo-store-manager' ),
			'ordersFrom'                  => __( 'Placed on or after', 'kanzoo-store-manager' ),
			'ordersTo'                    => __( 'Placed on or before', 'kanzoo-store-manager' ),
			'noOrdersMatchTitle'          => __( 'No orders match', 'kanzoo-store-manager' ),
			'noOrdersMatchText'           => __( 'Try a different search, or clear the filters to see everything.', 'kanzoo-store-manager' ),
			'tooManyMatchesTitle'         => __( 'Showing the first matches only', 'kanzoo-store-manager' ),
			/* translators: %s: the largest number of matches shown. */
			'tooManyMatchesText'          => __( 'That search found more than %s orders. Search for something more specific to see them all.', 'kanzoo-store-manager' ),
			'itemCountOne'                => __( '1 item', 'kanzoo-store-manager' ),
			/* translators: %s: how many items are on the order. */
			'itemCount'                   => __( '%s items', 'kanzoo-store-manager' ),
			'columnQuantity'              => __( 'Quantity', 'kanzoo-store-manager' ),
			'whatWasBought'               => __( 'Items', 'kanzoo-store-manager' ),
			'subtotal'                    => __( 'Items', 'kanzoo-store-manager' ),
			'discount'                    => __( 'Discount', 'kanzoo-store-manager' ),
			'shipping'                    => __( 'Delivery', 'kanzoo-store-manager' ),
			'tax'                         => __( 'Tax', 'kanzoo-store-manager' ),
			'refunded'                    => __( 'Refunded', 'kanzoo-store-manager' ),
			'customerTitle'               => __( 'Customer', 'kanzoo-store-manager' ),
			'paymentTitle'                => __( 'Payment', 'kanzoo-store-manager' ),
			'addressesTitle'              => __( 'Addresses', 'kanzoo-store-manager' ),
			/* translators: %s: date and time the order was placed. */
			'placedOn'                    => __( 'Placed %s', 'kanzoo-store-manager' ),
			'billingAddress'              => __( 'Billing address', 'kanzoo-store-manager' ),
			'shippingAddress'             => __( 'Delivery address', 'kanzoo-store-manager' ),
			'phone'                       => __( 'Phone', 'kanzoo-store-manager' ),
			'customerNote'                => __( 'Note from the customer', 'kanzoo-store-manager' ),
			'noPaymentMethod'             => __( 'No payment method recorded', 'kanzoo-store-manager' ),
			'paid'                        => __( 'Paid', 'kanzoo-store-manager' ),
			'awaitingPayment'             => __( 'Awaiting payment', 'kanzoo-store-manager' ),

			/*
			 * Status changes. The wording says what actually happens, because
			 * a status change moves stock and emails the customer, and finding
			 * that out afterwards is finding out too late.
			 */
			'orderStatusTitle'            => __( 'Status', 'kanzoo-store-manager' ),
			/* translators: %s: the order's current status. */
			'currentStatusIs'             => __( 'This order is currently %s.', 'kanzoo-store-manager' ),
			'changeStatusTo'              => __( 'Move it to', 'kanzoo-store-manager' ),
			'chooseNewStatus'             => __( 'Choose a status…', 'kanzoo-store-manager' ),
			'updateStatus'                => __( 'Update status', 'kanzoo-store-manager' ),
			'orderUpdated'                => __( 'Order updated.', 'kanzoo-store-manager' ),
			'orderConflictTitle'          => __( 'Someone else changed this order', 'kanzoo-store-manager' ),
			'statusConsequenceNone'       => __( 'Choose a status to see what it will do.', 'kanzoo-store-manager' ),
			'statusMayEmail'              => __( 'The customer may be emailed about this.', 'kanzoo-store-manager' ),
			'statusReducesStock'          => __( 'Stock for the items on this order will be taken off your shelves, if it has not been already.', 'kanzoo-store-manager' ),
			'statusRestoresStock'         => __( 'Stock for the items on this order will be put back, if it was taken off.', 'kanzoo-store-manager' ),
			/* translators: %s: the status being moved to. */
			'confirmStatusTitle'          => __( 'Move this order to %s?', 'kanzoo-store-manager' ),
			/* translators: %s: the status being moved to. */
			'confirmStatusAction'         => __( 'Move to %s', 'kanzoo-store-manager' ),

			// Order notes.
			'orderNotesTitle'             => __( 'History and notes', 'kanzoo-store-manager' ),
			'addNote'                     => __( 'Add a note', 'kanzoo-store-manager' ),
			'notePlaceholder'             => __( 'Anything worth recording about this order…', 'kanzoo-store-manager' ),
			'noteAdded'                   => __( 'Note added.', 'kanzoo-store-manager' ),
			'noNotesYet'                  => __( 'Nothing has been recorded on this order yet.', 'kanzoo-store-manager' ),
			'sendNoteToCustomer'          => __( 'Email this note to the customer', 'kanzoo-store-manager' ),
			'sendNoteToCustomerHelp'      => __( 'Leave this off to keep the note for your team only.', 'kanzoo-store-manager' ),
			'sentToCustomer'              => __( 'Sent to the customer', 'kanzoo-store-manager' ),

			// Coupons.
			'couponsTitle'                => __( 'Coupons', 'kanzoo-store-manager' ),
			'couponsSubtitle'             => __( 'Discount codes customers type at checkout.', 'kanzoo-store-manager' ),
			'addCoupon'                   => __( 'Add coupon', 'kanzoo-store-manager' ),
			'addCouponTitle'              => __( 'Add coupon', 'kanzoo-store-manager' ),
			'editCouponTitle'             => __( 'Edit coupon', 'kanzoo-store-manager' ),
			'addFirstCoupon'              => __( 'Create your first coupon', 'kanzoo-store-manager' ),
			'backToCoupons'               => __( 'Back to coupons', 'kanzoo-store-manager' ),
			'searchCoupons'               => __( 'Search coupons', 'kanzoo-store-manager' ),
			'searchCouponsPlaceholder'    => __( 'Search by code', 'kanzoo-store-manager' ),
			'filterCoupons'               => __( 'Show', 'kanzoo-store-manager' ),
			'allCoupons'                  => __( 'All coupons', 'kanzoo-store-manager' ),
			'stillRunning'                => __( 'Still running', 'kanzoo-store-manager' ),
			'pastItsDate'                 => __( 'Past its date', 'kanzoo-store-manager' ),
			'usedUp'                      => __( 'Used up', 'kanzoo-store-manager' ),
			'sortByNewest'                => __( 'Newest first', 'kanzoo-store-manager' ),
			'sortByCode'                  => __( 'Code, A to Z', 'kanzoo-store-manager' ),
			'sortByExpiringSoonest'       => __( 'Expiring soonest', 'kanzoo-store-manager' ),
			'sortByMostUsed'              => __( 'Most used first', 'kanzoo-store-manager' ),
			'noCouponsTitle'              => __( 'No coupons yet', 'kanzoo-store-manager' ),
			'noCouponsText'               => __( 'A coupon is a code customers type at checkout to get money off.', 'kanzoo-store-manager' ),
			'noCouponsMatchTitle'         => __( 'No coupons match', 'kanzoo-store-manager' ),
			'noCouponsMatchText'          => __( 'Try a different code, or clear the filters to see everything.', 'kanzoo-store-manager' ),
			'couponCode'                  => __( 'Code', 'kanzoo-store-manager' ),
			'timesUsed'                   => __( 'Used', 'kanzoo-store-manager' ),
			'expires'                     => __( 'Last day', 'kanzoo-store-manager' ),
			'noExpiry'                    => __( 'No end date', 'kanzoo-store-manager' ),
			/* translators: %s: the coupon code. */
			'actionsForCoupon'            => __( 'Actions for %s', 'kanzoo-store-manager' ),
			/* translators: %s: the coupon code. */
			'removeCoupon'                => __( 'Remove %s?', 'kanzoo-store-manager' ),
			'removeCouponText'            => __( 'It goes to the trash, so an administrator can put it back. Customers can no longer use the code.', 'kanzoo-store-manager' ),
			'removeUsedCouponText'        => __( 'This coupon has already been used. Removing it does not change the orders that used it, but customers can no longer use the code.', 'kanzoo-store-manager' ),
			'couponRemoved'               => __( 'Coupon removed.', 'kanzoo-store-manager' ),
			'couponCreated'               => __( 'Coupon created.', 'kanzoo-store-manager' ),
			'couponSaved'                 => __( 'Coupon saved.', 'kanzoo-store-manager' ),
			'couponConflictTitle'         => __( 'Someone else changed this coupon', 'kanzoo-store-manager' ),

			// The coupon editor.
			'couponBasics'                => __( 'Coupon details', 'kanzoo-store-manager' ),
			'generateCode'                => __( 'Generate', 'kanzoo-store-manager' ),
			'moreRestrictions'            => __( 'More restrictions', 'kanzoo-store-manager' ),
			'moreRestrictionsHelp'        => __( 'Products, categories, customers and other offers', 'kanzoo-store-manager' ),
			/* translators: %s: how many of these restrictions are set. */
			'restrictionsInUse'           => __( '%s in use', 'kanzoo-store-manager' ),
			'addCouponSubtitle'           => __( 'Create a code customers type at checkout.', 'kanzoo-store-manager' ),
			'whenItApplies'               => __( 'Restrictions', 'kanzoo-store-manager' ),
			'howOftenItWorks'             => __( 'Usage limits', 'kanzoo-store-manager' ),
			'couponCodeHelp'              => __( 'What customers type at checkout. It is stored in lower case, but customers can type it any way they like.', 'kanzoo-store-manager' ),
			'couponDescription'           => __( 'Note for your team', 'kanzoo-store-manager' ),
			'couponDescriptionHelp'       => __( 'Customers never see this. It is here so you remember what the coupon was for.', 'kanzoo-store-manager' ),
			'discountKind'                => __( 'Kind of discount', 'kanzoo-store-manager' ),
			'discountAmount'              => __( 'Amount off', 'kanzoo-store-manager' ),
			'percentHelp'                 => __( 'A share of the order, so 10 takes off a tenth.', 'kanzoo-store-manager' ),
			'fixedHelp'                   => __( 'A flat amount taken off.', 'kanzoo-store-manager' ),
			'couponExpires'               => __( 'Last day it works', 'kanzoo-store-manager' ),
			'couponExpiresHelp'           => __( 'Leave this empty for a coupon that runs until you stop it.', 'kanzoo-store-manager' ),
			'alsoFreeShipping'            => __( 'Also gives free delivery', 'kanzoo-store-manager' ),
			'alsoFreeShippingHelp'        => __( 'Your delivery settings must offer a free option for this to apply.', 'kanzoo-store-manager' ),
			'minimumSpend'                => __( 'Smallest order it applies to', 'kanzoo-store-manager' ),
			'maximumSpend'                => __( 'Largest order it applies to', 'kanzoo-store-manager' ),
			'individualUse'               => __( 'Cannot be used with other coupons', 'kanzoo-store-manager' ),
			'individualUseHelp'           => __( 'Customers can only use this one on an order.', 'kanzoo-store-manager' ),
			'excludeSaleItems'            => __( 'Does not apply to items already on sale', 'kanzoo-store-manager' ),
			'excludeSaleItemsHelp'        => __( 'Stops a discount stacking on top of a sale price.', 'kanzoo-store-manager' ),
			'onlyTheseCustomers'          => __( 'Only for these email addresses', 'kanzoo-store-manager' ),
			'onlyTheseCustomersHelp'      => __( 'One per line. Leave empty to let anybody use it.', 'kanzoo-store-manager' ),

			// Which products and categories a discount is limited to.
			'onlyTheseProducts'           => __( 'Only these products', 'kanzoo-store-manager' ),
			'onlyTheseProductsHelp'       => __( 'The code only discounts these products. Leave empty to let it apply to anything.', 'kanzoo-store-manager' ),
			'notTheseProducts'            => __( 'Never these products', 'kanzoo-store-manager' ),
			'notTheseProductsHelp'        => __( 'The code never discounts these, even when it applies to the rest of the basket.', 'kanzoo-store-manager' ),
			'onlyTheseCategories'         => __( 'Only these categories', 'kanzoo-store-manager' ),
			'onlyTheseCategoriesHelp'     => __( 'The code only discounts products in these categories.', 'kanzoo-store-manager' ),
			'notTheseCategories'          => __( 'Never these categories', 'kanzoo-store-manager' ),
			'notTheseCategoriesHelp'      => __( 'The code never discounts products in these categories.', 'kanzoo-store-manager' ),
			'addCategory'                 => __( 'Add a category…', 'kanzoo-store-manager' ),
			/* translators: %s: the name of the thing being removed. */
			'removeFromList'              => __( 'Remove %s', 'kanzoo-store-manager' ),
			/* translators: %s: the product's number, used when its name is not known. */
			'productNumber'               => __( 'Product %s', 'kanzoo-store-manager' ),
			'usageLimit'                  => __( 'Times it can be used in total', 'kanzoo-store-manager' ),
			'usageLimitHelp'              => __( 'Leave empty or zero for no limit.', 'kanzoo-store-manager' ),
			'noLimit'                     => __( 'No limit', 'kanzoo-store-manager' ),
			'usageLimitPerUser'           => __( 'Times one customer can use it', 'kanzoo-store-manager' ),
			'usageLimitPerUserHelp'       => __( 'Leave empty or zero for no limit.', 'kanzoo-store-manager' ),
			'limitToItems'                => __( 'Most items it applies to', 'kanzoo-store-manager' ),
			'limitToItemsHelp'            => __( 'For discounts that come off each item. Leave empty for all of them.', 'kanzoo-store-manager' ),
			/* translators: %s: how many times the coupon has been used. */
			'timesUsedSoFar'              => __( 'Used %s times so far.', 'kanzoo-store-manager' ),
			'expiredCouponHelp'           => __( 'Customers cannot use this code until you give it a later date, or clear the date altogether.', 'kanzoo-store-manager' ),
			'usedUpCouponHelp'            => __( 'It has been used as many times as it is allowed. Raise the limit to let it work again.', 'kanzoo-store-manager' ),
			'sectionPublishing'           => __( 'Status', 'kanzoo-store-manager' ),
			'sectionMoreDetails'          => __( 'More details', 'kanzoo-store-manager' ),
			'productName'                 => __( 'Product name', 'kanzoo-store-manager' ),
			'productNamePlaceholder'      => __( 'For example, Hand-thrown ceramic mug', 'kanzoo-store-manager' ),
			'shortDescription'            => __( 'Short description', 'kanzoo-store-manager' ),
			'shortDescriptionHelp'        => __( 'A line or two shown near the price. Keep it brief.', 'kanzoo-store-manager' ),
			'fullDescription'             => __( 'Description', 'kanzoo-store-manager' ),
			'fullDescriptionHelp'         => __( 'The full description customers read on the product page.', 'kanzoo-store-manager' ),

			// The description editor. Formatting where the content allows it, and the
			// plain box with a reason where it does not.
			'richTextToolbar'             => __( 'Formatting', 'kanzoo-store-manager' ),
			'richTextBold'                => __( 'Bold', 'kanzoo-store-manager' ),
			'richTextItalic'              => __( 'Italic', 'kanzoo-store-manager' ),
			'richTextHeading'             => __( 'Heading', 'kanzoo-store-manager' ),
			'richTextBulletList'          => __( 'Bulleted list', 'kanzoo-store-manager' ),
			'richTextNumberList'          => __( 'Numbered list', 'kanzoo-store-manager' ),
			'richTextLink'                => __( 'Add a link', 'kanzoo-store-manager' ),
			'richTextLinkPrompt'          => __( 'Where should this link go?', 'kanzoo-store-manager' ),
			'richTextClear'               => __( 'Remove formatting', 'kanzoo-store-manager' ),
			'richTextShowHtml'            => __( 'Edit the code', 'kanzoo-store-manager' ),
			'richTextShowFormatting'      => __( 'Back to formatting', 'kanzoo-store-manager' ),
			'richTextNotAvailable'        => __( 'This description was built with something else — a page builder, or code the formatting buttons cannot rebuild exactly. It is shown here as it is stored so that editing it cannot damage it.', 'kanzoo-store-manager' ),
			'richTextKeepHtml'            => __( 'This HTML has parts the formatting editor cannot hold, so it stays in the HTML view.', 'kanzoo-store-manager' ),
			'regularPrice'                => __( 'Regular price', 'kanzoo-store-manager' ),
			'salePrice'                   => __( 'Sale price', 'kanzoo-store-manager' ),
			'salePriceHelp'               => __( 'Leave this empty if the product is not on sale.', 'kanzoo-store-manager' ),
			'scheduleSale'                => __( 'Run this sale between set dates', 'kanzoo-store-manager' ),
			'saleStarts'                  => __( 'Sale starts', 'kanzoo-store-manager' ),
			'saleEnds'                    => __( 'Sale ends', 'kanzoo-store-manager' ),
			'saleScheduleHelp'            => __( 'Leave a date empty to start straight away or to run until you stop it.', 'kanzoo-store-manager' ),
			'skuHelp'                     => __( 'Your own reference code. No two products can share one.', 'kanzoo-store-manager' ),
			'manageStock'                 => __( 'Count stock for this product', 'kanzoo-store-manager' ),
			'manageStockHelp'             => __( 'Turn this on to keep a running count and stop sales when you run out.', 'kanzoo-store-manager' ),
			'stockQuantity'               => __( 'Quantity in stock', 'kanzoo-store-manager' ),
			'availability'                => __( 'Availability', 'kanzoo-store-manager' ),
			'whenOutOfStock'              => __( 'When it runs out', 'kanzoo-store-manager' ),
			'lowStockThreshold'           => __( 'Warn me at', 'kanzoo-store-manager' ),
			'lowStockThresholdHelp'       => __( 'Leave empty to use your store default.', 'kanzoo-store-manager' ),
			'soldIndividually'            => __( 'Only one per order', 'kanzoo-store-manager' ),
			'soldIndividuallyHelp'        => __( 'Customers can buy one of these at a time.', 'kanzoo-store-manager' ),
			'categories'                  => __( 'Categories', 'kanzoo-store-manager' ),
			'noCategoriesYet'             => __( 'No categories have been set up for your store yet.', 'kanzoo-store-manager' ),
			'tags'                        => __( 'Tags', 'kanzoo-store-manager' ),
			'tagsHelp'                    => __( 'Type a tag and press Enter to add it.', 'kanzoo-store-manager' ),
			'addTag'                      => __( 'Add tag', 'kanzoo-store-manager' ),
			/* translators: %s: tag name. */
			'removeTag'                   => __( 'Remove %s', 'kanzoo-store-manager' ),
			'status'                      => __( 'Status', 'kanzoo-store-manager' ),
			'newProductPublishingHelp'    => __( 'Save this as a draft while you work on it, or publish it to put it on sale straight away.', 'kanzoo-store-manager' ),
			'newProductDraftHelp'         => __( 'This will be saved as a draft. Someone with permission to publish can put it on sale.', 'kanzoo-store-manager' ),
			'priceOutOfDateTitle'         => __( 'This price is out of date', 'kanzoo-store-manager' ),
			'priceOutOfDateText'          => __( 'The price customers are being charged does not match this product\'s sale dates. Saving the product will put that right.', 'kanzoo-store-manager' ),
			'customFieldsUnavailable'     => __( 'The extra details for this product could not be loaded, so they are hidden for now. Everything else can be changed and saved as usual.', 'kanzoo-store-manager' ),
			'customFieldsNotReadBack'     => __( 'Your changes were saved, but the extra details could not be read back afterwards, so they may not show what is stored now. Reload the page before changing them again.', 'kanzoo-store-manager' ),
			'conflictTitle'               => __( 'Someone else changed this product', 'kanzoo-store-manager' ),
			'variationConflictTitle'      => __( 'Someone else changed this variation', 'kanzoo-store-manager' ),
			'conflictText'                => __( 'This product was changed somewhere else while you were editing it. Reload the page to see the current version, then make your changes again.', 'kanzoo-store-manager' ),
			'saveDraft'                   => __( 'Save draft', 'kanzoo-store-manager' ),
			'publish'                     => __( 'Publish', 'kanzoo-store-manager' ),
			'update'                      => __( 'Save changes', 'kanzoo-store-manager' ),
			'unsavedChanges'              => __( 'Unsaved changes', 'kanzoo-store-manager' ),
			'allChangesSaved'             => __( 'All changes saved', 'kanzoo-store-manager' ),
			'notSavedYet'                 => __( 'Not saved yet', 'kanzoo-store-manager' ),
			'productCreated'              => __( 'Product added.', 'kanzoo-store-manager' ),
			'productUpdated'              => __( 'Product saved.', 'kanzoo-store-manager' ),
			'productDuplicated'           => __( 'Copy created. You are now editing the copy.', 'kanzoo-store-manager' ),
			'productTrashed'              => __( 'Product moved to trash.', 'kanzoo-store-manager' ),
			'leaveWithoutSavingTitle'     => __( 'Leave without saving?', 'kanzoo-store-manager' ),
			'leaveWithoutSavingText'      => __( 'Your changes have not been saved yet. If you leave this page now they will be lost.', 'kanzoo-store-manager' ),
			'leaveWithoutSaving'          => __( 'Leave without saving', 'kanzoo-store-manager' ),
			'keepEditing'                 => __( 'Keep editing', 'kanzoo-store-manager' ),
			'trashProductTitle'           => __( 'Move this product to trash?', 'kanzoo-store-manager' ),
			/* translators: %s: product name. */
			'trashProductText'            => __( '%s will be taken off your store straight away and customers will no longer be able to see or buy it. An administrator can restore it afterwards.', 'kanzoo-store-manager' ),
			'productNotFoundTitle'        => __( 'We could not find that product', 'kanzoo-store-manager' ),
			'productNotFoundText'         => __( 'It may have been removed, or the link may be out of date.', 'kanzoo-store-manager' ),
			'backToProducts'              => __( 'Back to products', 'kanzoo-store-manager' ),
			'optionalLabel'               => __( '(optional)', 'kanzoo-store-manager' ),
			'hasOptionsTitle'             => __( 'This product has options', 'kanzoo-store-manager' ),
			'hasOptionsText'              => __( 'Prices and availability are set on each variation. Everything else on this page is edited and saved here.', 'kanzoo-store-manager' ),
			'productTypeLabel'            => __( 'Kind of product', 'kanzoo-store-manager' ),
			'savingState'                 => __( 'Saving…', 'kanzoo-store-manager' ),
			'saveFailedState'             => __( 'Could not save', 'kanzoo-store-manager' ),
			'newVariableHelp'             => __( 'Save the basics first. Next you add the options this product comes in, such as size or colour, and create a variation for each combination with its own price and stock. It stays a draft until you publish it.', 'kanzoo-store-manager' ),
			'saveAndAddOptions'           => __( 'Save and add options', 'kanzoo-store-manager' ),
			'variableProductCreated'      => __( 'Saved as a draft. Now add the options this product comes in.', 'kanzoo-store-manager' ),
			'noVariationsYetTitle'        => __( 'No variations yet', 'kanzoo-store-manager' ),
			'noVariationsYetText'         => __( 'Customers cannot buy this product until it has at least one variation with a price. Add its options, then create its variations.', 'kanzoo-store-manager' ),
			'nextCreateVariations'        => __( 'Next: create the variations', 'kanzoo-store-manager' ),
			'otherTypeTitle'              => __( 'This is a special kind of product', 'kanzoo-store-manager' ),
			'otherTypeText'               => __( 'Another part of your store looks after how this product is priced and sold. You can still edit its name, description and categories here.', 'kanzoo-store-manager' ),
			'checkFields'                 => __( 'Please check the highlighted fields and try again.', 'kanzoo-store-manager' ),

			// Reports.
			'reportsTitle'                => __( 'Reports', 'kanzoo-store-manager' ),
			'reportsSubtitle'             => __( 'How your store is trading, worked out from your orders.', 'kanzoo-store-manager' ),
			'dateRange'                   => __( 'Date range', 'kanzoo-store-manager' ),
			'rangeToday'                  => __( 'Today', 'kanzoo-store-manager' ),
			'rangeYesterday'              => __( 'Yesterday', 'kanzoo-store-manager' ),
			'rangeLast7Days'              => __( 'Last 7 days', 'kanzoo-store-manager' ),
			'rangeLast30Days'             => __( 'Last 30 days', 'kanzoo-store-manager' ),
			'rangeThisMonth'              => __( 'This month', 'kanzoo-store-manager' ),
			'rangeLastMonth'              => __( 'Last month', 'kanzoo-store-manager' ),
			'rangeThisYear'               => __( 'This year', 'kanzoo-store-manager' ),
			'rangeCustom'                 => __( 'Choose dates', 'kanzoo-store-manager' ),
			'rangeFrom'                   => __( 'From', 'kanzoo-store-manager' ),
			'rangeTo'                     => __( 'To', 'kanzoo-store-manager' ),
			'applyDates'                  => __( 'Show these dates', 'kanzoo-store-manager' ),
			'invalidDateRange'            => __( 'Please choose a start date and an end date, with the start first.', 'kanzoo-store-manager' ),
			/* translators: %s: the dates of the period being compared against. */
			'comparedWithPeriod'          => __( 'Compared with %s', 'kanzoo-store-manager' ),
			'statNetSales'                => __( 'Sales', 'kanzoo-store-manager' ),
			'statNetSalesHint'            => __( 'After discounts and refunds, before tax and delivery', 'kanzoo-store-manager' ),
			'statOrdersPlaced'            => __( 'Orders', 'kanzoo-store-manager' ),
			'statOrdersPlacedHint'        => __( 'Orders placed in this period', 'kanzoo-store-manager' ),
			'statOrdersPaidHint'          => __( 'Orders paid for in this period', 'kanzoo-store-manager' ),
			'statOrdersCompletedHint'     => __( 'Orders completed in this period', 'kanzoo-store-manager' ),
			'statAverageOrder'            => __( 'Average order', 'kanzoo-store-manager' ),
			'statAverageOrderHint'        => __( 'What an order came to on average, before any refunds', 'kanzoo-store-manager' ),
			'statItemsSold'               => __( 'Items sold', 'kanzoo-store-manager' ),
			'statItemsSoldHint'           => __( 'Items in those orders, less any refunded in this period', 'kanzoo-store-manager' ),
			/* translators: %s: the same figure for the period before. */
			'comparedWith'                => __( 'was %s', 'kanzoo-store-manager' ),
			'previousWasNothing'          => __( 'nothing in the period before', 'kanzoo-store-manager' ),
			'salesOverTime'               => __( 'Sales over time', 'kanzoo-store-manager' ),
			'chartNoSales'                => __( 'No sales in this period', 'kanzoo-store-manager' ),
			'showTheNumbers'              => __( 'Show the numbers', 'kanzoo-store-manager' ),
			'columnPeriod'                => __( 'Period', 'kanzoo-store-manager' ),
			'columnSales'                 => __( 'Sales', 'kanzoo-store-manager' ),
			'columnOrders'                => __( 'Orders', 'kanzoo-store-manager' ),
			'columnItems'                 => __( 'Items', 'kanzoo-store-manager' ),
			'columnFigure'                => __( 'Figure', 'kanzoo-store-manager' ),
			'columnAmount'                => __( 'Amount', 'kanzoo-store-manager' ),
			'howThisIsWorkedOut'          => __( 'How this is worked out', 'kanzoo-store-manager' ),
			'lineGrossSales'              => __( 'Before discounts and refunds', 'kanzoo-store-manager' ),
			'lineDiscounts'               => __( 'Discounts', 'kanzoo-store-manager' ),
			'lineRefunds'                 => __( 'Refunds', 'kanzoo-store-manager' ),
			'lineNetSales'                => __( 'Sales', 'kanzoo-store-manager' ),
			'lineTax'                     => __( 'Tax', 'kanzoo-store-manager' ),
			'lineDelivery'                => __( 'Delivery', 'kanzoo-store-manager' ),
			'lineTotalTaken'              => __( 'Total taken from customers', 'kanzoo-store-manager' ),
			'bestSellers'                 => __( 'Best sellers', 'kanzoo-store-manager' ),
			'rankProductsBy'              => __( 'Rank products by', 'kanzoo-store-manager' ),
			'rankBySales'                 => __( 'By sales', 'kanzoo-store-manager' ),
			'rankByItems'                 => __( 'By items sold', 'kanzoo-store-manager' ),
			'noSalesTitle'                => __( 'Nothing sold in this period', 'kanzoo-store-manager' ),
			'noSalesText'                 => __( 'Try a longer date range, or come back once you have taken some orders.', 'kanzoo-store-manager' ),
			'reportsUnavailableTitle'     => __( 'Sales figures are not available', 'kanzoo-store-manager' ),
			'reportsUnavailableText'      => __( 'Your store is not currently keeping the sales figures this page reports on. An administrator can switch them back on in WooCommerce.', 'kanzoo-store-manager' ),
			'reportsImportingTitle'       => __( 'Your figures are still being prepared', 'kanzoo-store-manager' ),
			'reportsImportingText'        => __( 'Your store is still working through its past orders, so the figures below are not complete yet. They will fill in on their own.', 'kanzoo-store-manager' ),
			'reportsIncompleteTitle'      => __( 'These figures may be incomplete', 'kanzoo-store-manager' ),
			'reportsScheduledTitle'       => __( 'Your newest orders may not be in these figures yet', 'kanzoo-store-manager' ),
			/* translators: %s: how often WooCommerce updates its reports, e.g. "12 hours", "hour" or "15 minutes". */
			'reportsScheduledTextOne'     => __( '1 order is not in these figures yet. WooCommerce adds new orders to its reports on a schedule, every %s. If it is still missing after that, an administrator can import it in WooCommerce.', 'kanzoo-store-manager' ),
			/* translators: 1: how many orders are not counted yet, 2: how often WooCommerce updates its reports, e.g. "12 hours", "hour" or "15 minutes". */
			'reportsScheduledText'        => __( '%1$s orders are not in these figures yet. WooCommerce adds new orders to its reports on a schedule, every %2$s. If they are still missing after that, an administrator can import them in WooCommerce.', 'kanzoo-store-manager' ),
			'reportsEveryHour'            => __( 'hour', 'kanzoo-store-manager' ),
			/* translators: %s: a number of hours. */
			'reportsEveryHours'           => __( '%s hours', 'kanzoo-store-manager' ),
			'reportsEveryMinute'          => __( 'minute', 'kanzoo-store-manager' ),
			/* translators: %s: a number of minutes. */
			'reportsEveryMinutes'         => __( '%s minutes', 'kanzoo-store-manager' ),
			/* translators: %s: how many orders are waiting. */
			'reportsIncompleteText'       => __( '%s of your orders have not been added to your sales figures yet, so anything below may be understated. An administrator can start that off in WooCommerce.', 'kanzoo-store-manager' ),
			'salesLast30Days'             => __( 'Sales in the last 30 days', 'kanzoo-store-manager' ),
			'viewReports'                 => __( 'View reports', 'kanzoo-store-manager' ),

			// Not found.
			'notFoundTitle'               => __( 'Page not found', 'kanzoo-store-manager' ),
			'notFoundHeading'             => __( 'We could not find that page', 'kanzoo-store-manager' ),
			'notFoundText'                => __( 'The link may be out of date, or this section may not be switched on for your store.', 'kanzoo-store-manager' ),
			'backToDashboard'             => __( 'Back to the dashboard', 'kanzoo-store-manager' ),
		);

		/**
		 * Filters the strings handed to the portal application.
		 *
		 * @param array<string, string> $strings Translated strings, keyed by id.
		 */
		return (array) apply_filters( 'kanzoo_store_manager_strings', $strings );
	}
}
