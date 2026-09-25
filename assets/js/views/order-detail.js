/**
 * One order.
 *
 * The screen shows what was bought, what it cost and where it is going, and
 * lets somebody move the order along or write a note on it. It cannot change
 * what was bought or what it cost, because an order is a record of a
 * transaction that already happened.
 *
 * Changing a status is not a label change and the screen says so before the
 * press rather than after: moving to processing, on-hold or completed reduces
 * stock, moving to cancelled or pending puts it back, and any of them may send
 * the customer an email.
 */

import { el, replaceChildren } from '../core/dom.js';
import { sprintf } from '../core/format.js';
import { placeInQueue } from '../core/queue.js';
import { ApiError } from '../core/api.js';
import {
	alert,
	badge,
	button,
	card,
	checkbox,
	field,
	pageHeader,
	select,
	setBusy,
	table,
	textarea,
	thumbnail,
	updatePageHeader,
} from '../ui/components.js';
import { orderStatusBadge } from '../ui/status.js';
import { confirmDialog } from '../ui/modal.js';

/**
 * The order id in a path like `/orders/12`.
 *
 * @param {string} path Current path.
 *
 * @return {number} Order id, or 0.
 */
function orderIdFrom( path ) {
	const match = /^\/orders\/([1-9]\d*)$/.exec( path );

	return match ? Number( match[ 1 ] ) : 0;
}

/**
 * Whether a failed request made its change all the same.
 *
 * The store answers this way when the change was stored and only reading the
 * order back to show it failed. Taken as a failure, it would invite the same
 * change again, and a note sent to the customer would reach them twice.
 *
 * @param {*} error What the request threw.
 *
 * @return {boolean} True when the change was saved.
 */
function savedNotShown( error ) {
	return error instanceof ApiError && error.code === 'kzsm_saved_not_shown';
}

export default {
	/**
	 * The page title.
	 *
	 * @param {Object} strings Translated text.
	 *
	 * @return {string} Title.
	 */
	title( strings ) {
		return strings.orderTitle;
	},

	/**
	 * Build the page.
	 *
	 * @param {Object} context View context.
	 *
	 * @return {Promise<Node>} Page content.
	 */
	async render( context ) {
		const { api, strings, router, shell, toasts, formatter, signal } = context;
		const orderId = orderIdFrom( context.path );

		let order = await api.get( `orders/${ orderId }`, {}, { signal } );

		shell.setTitle( sprintf( strings.orderNumber, order.number ) );

		const noticeSlot = el( 'div' );
		const statusSlot = el( 'div' );
		const notesSlot = el( 'div' );

		/**
		 * Adopt a fresh copy of the order and redraw what depends on it.
		 *
		 * @param {Object} fresh Order record.
		 */
		const adopt = ( fresh ) => {
			order = fresh;
			shell.setTitle( sprintf( strings.orderNumber, order.number ) );
			updatePageHeader( header, { status: orderStatusBadge( order.status, order.statusLabel ) } );
			drawStatus();
			drawNotes();
		};

		/**
		 * Show the order as it now is, after a change that was saved but could
		 * not be shown. When the order still cannot be read, the store's own
		 * words stay on the page: the change was saved, and reloading is the
		 * way to see it.
		 *
		 * @param {ApiError} error   The saved-but-not-shown answer.
		 * @param {string}   success What to say once the order is shown.
		 */
		const showSavedChange = async ( error, success ) => {
			try {
				adopt( await api.get( `orders/${ orderId }`, {}, { signal } ) );
				toasts.success( success );
			} catch ( reloadError ) {
				replaceChildren( noticeSlot, alert( { tone: 'info', text: error.message } ) );
			}
		};

		/**
		 * The status control and what pressing it will do.
		 */
		const drawStatus = () => {
			const settable = ( order.transitions || [] ).filter( ( entry ) => ! entry.current );
			const chooser = select( {
				id: 'kzsm-order-status',
				value: '',
				choices: [ { value: '', label: strings.chooseNewStatus } ].concat(
					settable.map( ( entry ) => ( { value: entry.value, label: entry.label } ) )
				),
			} );

			const consequence = el( 'p', { class: 'kzsm-help' }, strings.statusConsequenceNone );

			/**
			 * Say what the chosen status will do, before it is applied.
			 */
			const describe = () => {
				const chosen = settable.find( ( entry ) => entry.value === chooser.value );

				if ( ! chosen ) {
					consequence.textContent = strings.statusConsequenceNone;

					return;
				}

				const parts = [ strings.statusMayEmail ];

				if ( chosen.reducesStock ) {
					parts.push( strings.statusReducesStock );
				}

				if ( chosen.restoresStock ) {
					parts.push( strings.statusRestoresStock );
				}

				consequence.textContent = parts.join( ' ' );
			};

			chooser.addEventListener( 'change', describe );

			const applyButton = button( {
				label: strings.updateStatus,
				variant: 'primary',
				onClick: () => apply( chooser, applyButton ),
			} );

			replaceChildren(
				statusSlot,
				card( {
					title: strings.orderStatusTitle,
					body: el(
						'div',
						{ class: 'kzsm-fieldset' },
						el(
							'p',
							{ class: 'kzsm-help' },
							sprintf( strings.currentStatusIs, order.statusLabel )
						),
						// Where the order is prints; the control for moving it
						// somewhere else does not.
						el(
							'div',
							{ class: 'kzsm-fieldset kzsm-no-print' },
							field( { id: 'kzsm-order-status', label: strings.changeStatusTo, control: chooser } ),
							consequence,
							applyButton
						)
					),
				} )
			);
		};

		/**
		 * Apply the chosen status, after confirming what it will do.
		 *
		 * @param {HTMLElement} chooser     The status select.
		 * @param {HTMLElement} applyButton The button that was pressed.
		 */
		const apply = async ( chooser, applyButton ) => {
			const chosen = ( order.transitions || [] ).find( ( entry ) => entry.value === chooser.value );

			if ( ! chosen ) {
				return;
			}

			const effects = [ strings.statusMayEmail ];

			if ( chosen.reducesStock ) {
				effects.push( strings.statusReducesStock );
			}

			if ( chosen.restoresStock ) {
				effects.push( strings.statusRestoresStock );
			}

			const confirmed = await confirmDialog( {
				title: sprintf( strings.confirmStatusTitle, chosen.label ),
				text: effects.join( ' ' ),
				confirmLabel: sprintf( strings.confirmStatusAction, chosen.label ),
				cancelLabel: strings.cancel,
				destructive: chosen.restoresStock,
			} );

			if ( ! confirmed ) {
				return;
			}

			setBusy( applyButton, true );
			replaceChildren( noticeSlot );

			try {
				adopt( await api.patch( `orders/${ orderId }`, { status: chosen.value, version: order.version } ) );
				toasts.success( strings.orderUpdated );
			} catch ( error ) {
				if ( savedNotShown( error ) ) {
					await showSavedChange( error, strings.orderUpdated );

					return;
				}

				replaceChildren(
					noticeSlot,
					alert( {
						tone: 'warning',
						title: error instanceof ApiError && error.status === 409 ? strings.orderConflictTitle : strings.couldNotSave,
						text: error.message || strings.genericError,
					} )
				);
			} finally {
				setBusy( applyButton, false );
			}
		};

		/**
		 * The order's history, and the box for adding to it.
		 */
		const drawNotes = () => {
			const noteBox = textarea( { id: 'kzsm-order-note', rows: 3, placeholder: strings.notePlaceholder } );
			const forCustomer = checkbox( {
				id: 'kzsm-order-note-customer',
				label: strings.sendNoteToCustomer,
				description: strings.sendNoteToCustomerHelp,
			} );

			const addButton = button( {
				label: strings.addNote,
				variant: 'secondary',
				onClick: async () => {
					const text = noteBox.value.trim();

					if ( ! text ) {
						return;
					}

					setBusy( addButton, true );

					try {
						adopt( await api.post( `orders/${ orderId }/notes`, {
							note: text,
							customer: forCustomer.querySelector( 'input' ).checked,
						} ) );
						toasts.success( strings.noteAdded );
					} catch ( error ) {
						if ( savedNotShown( error ) ) {
							// The note is on the order, and may already have been
							// emailed, so nothing is left here to send again.
							noteBox.value = '';
							forCustomer.querySelector( 'input' ).checked = false;
							await showSavedChange( error, strings.noteAdded );

							return;
						}

						toasts.error( error.message || strings.genericError );
					} finally {
						setBusy( addButton, false );
					}
				},
			} );

			replaceChildren(
				notesSlot,
				card( {
					title: strings.orderNotesTitle,
					body: el(
						'div',
						{ class: 'kzsm-fieldset' },
						// The composer is a way to write a note, not part of the
						// order. An order printed for the box should carry what
						// happened, not an empty box to write in.
						el(
							'div',
							{ class: 'kzsm-fieldset kzsm-no-print' },
							field( { id: 'kzsm-order-note', label: strings.addNote, control: noteBox } ),
							forCustomer,
							addButton
						),
						( order.notes || [] ).length === 0
							? el( 'p', { class: 'kzsm-help' }, strings.noNotesYet )
							: el(
								'ul',
								{ class: 'kzsm-notes' },
								( order.notes || [] ).map( ( note ) =>
									el(
										'li',
										{ class: `kzsm-note${ note.customer ? ' kzsm-note--customer' : '' }` },
										el( 'p', {}, note.content ),
										el(
											'p',
											{ class: 'kzsm-table__meta' },
											[ note.author, formatter.dateTime( note.createdAt ), note.customer ? strings.sentToCustomer : '' ]
												.filter( Boolean )
												.join( ' · ' )
										)
									)
								)
							)
					),
				} )
			);
		};

		/*
		 * The header answers what this order is at a glance: its number, where
		 * it stands, when it came in and how it was paid. The run being worked
		 * through and printing sit beside it.
		 */
		const header = pageHeader( {
			back: { label: strings.backToOrders, href: router.href( '/orders' ), path: '/orders' },
			title: sprintf( strings.orderNumber, order.number ),
			status: orderStatusBadge( order.status, order.statusLabel ),
			subtitle: [
				sprintf( strings.placedOn, formatter.dateTime( order.createdAt ) ),
				order.paymentMethod || strings.noPaymentMethod,
			].join( ' · ' ),
			actions: [ queueNav( context, order ), printButton( context ) ],
		} );

		drawStatus();
		drawNotes();

		return el(
			'div',
			{ class: 'kzsm-page' },
			header,
			noticeSlot,
			el(
				'div',
				{ class: 'kzsm-editor' },
				el(
					'div',
					{ class: 'kzsm-editor__main' },
					itemsCard( context, order ),
					notesSlot
				),
				el(
					'div',
					{ class: 'kzsm-editor__side' },
					statusSlot,
					customerCard( context, order ),
					paymentCard( context, order ),
					addressCard( context, order )
				)
			)
		);
	},
};

/**
 * The lines and the money.
 *
 * @param {Object} context View context.
 * @param {Object} order   Order record.
 *
 * @return {Node} Card.
 */
/**
 * Moving through the run of orders somebody is working on.
 *
 * Fulfilment is a queue: open the oldest one that needs packing, deal with it,
 * take the next. Before this the only way to the next one was back to the list
 * and down the page, which on a busy morning is most of the work.
 *
 * The run is whatever the list was showing — the same search, the same filters,
 * the same order — so this reads what that list remembered rather than working
 * it out again. An order reached by a link rather than from a list is in no run
 * and is offered no arrows, which is right: there is nothing to be in the
 * middle of.
 *
 * @param {Object} context View context.
 * @param {Object} order   The order being looked at.
 *
 * @return {Node|null} Navigation, or nothing.
 */
function queueNav( context, order ) {
	const { strings, router } = context;
	const place = placeInQueue( order.id );

	if ( ! place ) {
		return null;
	}

	const step = ( id, label, iconName, atStart ) => {
		if ( ! id ) {
			const spent = button( { label, variant: 'ghost', size: 'sm', iconName, disabled: true } );

			return spent;
		}

		return button( {
			label,
			variant: 'ghost',
			size: 'sm',
			iconName,
			href: router.href( `/orders/${ id }` ),
			path: `/orders/${ id }`,
		} );
	};

	return el(
		'div',
		{ class: 'kzsm-orderbar__queue' },
		el(
			'span',
			{ class: 'kzsm-table__meta', role: 'status' },
			sprintf( strings.orderQueuePosition, String( place.position ), String( place.total ), place.label )
		),
		step( place.previous, strings.orderQueuePrevious, 'chevron-left', true ),
		step( place.next, strings.orderQueueNext, 'chevron-right', false )
	);
}

/**
 * Printing the order.
 *
 * The print stylesheet already drops the navigation, the account menu and every
 * control, so an order prints as a packing slip. What was missing was any way to
 * ask for it: somebody packing an order had to know their browser's print
 * shortcut, which is exactly the kind of knowledge a portal exists to not
 * require.
 *
 * @param {Object} context View context.
 *
 * @return {Node} Button.
 */
function printButton( context ) {
	const { strings } = context;

	return button( {
		label: strings.printOrder,
		variant: 'secondary',
		size: 'sm',
		iconName: 'printer',
		onClick: () => window.print(),
	} );
}

function itemsCard( context, order ) {
	const { strings, formatter } = context;

	const totals = [
		[ strings.subtotal, order.totals.subtotal ],
		[ strings.discount, -order.totals.discount ],
		[ strings.shipping, order.totals.shipping ],
		[ strings.tax, order.totals.tax ],
	].filter( ( [ , value ] ) => value !== 0 );

	return card( {
		title: strings.whatWasBought,
		flush: true,
		body: el(
			'div',
			{},
			table( {
				caption: strings.whatWasBought,
				cards: true,
				cardIndent: 'calc(40px + var(--kzsm-space-3))',
				columns: [
					{
						key: 'name',
						label: strings.columnProduct,
						wide: true,
						priority: 'primary',
						render: ( item ) =>
							el(
								'div',
								{ class: 'kzsm-media-cell' },
								thumbnail( item.image ? item.image.url : '', item.image ? item.image.alt : '' ),
								el(
									'div',
									{ class: 'kzsm-media-cell__text' },
									el( 'span', { class: 'kzsm-table__primary' }, item.name ),
									item.sku ? el( 'span', { class: 'kzsm-table__meta kzsm-table__meta--code' }, `${ strings.sku }: ${ item.sku }` ) : null
								)
							),
					},
					{
						key: 'quantity',
						label: strings.columnQuantity,
						numeric: true,
						nowrap: true,
						cardLabel: true,
						render: ( item ) => String( item.quantity ),
					},
					{
						key: 'total',
						label: strings.columnTotal,
						numeric: true,
						nowrap: true,
						priority: 'end',
						render: ( item ) => formatter.money( item.total ),
					},
				],
				rows: order.items,
			} ),
			el(
				'div',
				{ class: 'kzsm-totals' },
				totals.map( ( [ label, value ] ) =>
					el( 'p', { class: 'kzsm-totals__line' }, el( 'span', {}, label ), el( 'span', {}, formatter.money( value ) ) )
				),
				el(
					'p',
					{ class: 'kzsm-totals__line kzsm-totals__line--grand' },
					el( 'span', {}, strings.columnTotal ),
					el( 'span', {}, formatter.money( order.totals.total ) )
				),
				order.totals.refunded > 0
					? el(
						'p',
						{ class: 'kzsm-totals__line' },
						el( 'span', {}, strings.refunded ),
						el( 'span', {}, formatter.money( -order.totals.refunded ) )
					)
					: null
			)
		),
	} );
}

/**
 * A labelled value in a side card, or nothing when there is no value.
 *
 * @param {string} label Label.
 * @param {string} value Value, kept as written (an address keeps its lines).
 *
 * @return {Node|null} Block.
 */
function detail( label, value ) {
	return value
		? el( 'div', { class: 'kzsm-detail' }, el( 'span', { class: 'kzsm-detail__label' }, label ), el( 'p', { class: 'kzsm-address' }, value ) )
		: null;
}

/**
 * Who placed the order and how to reach them.
 *
 * @param {Object} context View context.
 * @param {Object} order   Order record.
 *
 * @return {Node} Card.
 */
function customerCard( context, order ) {
	const { strings } = context;

	return card( {
		title: strings.customerTitle,
		body: el(
			'div',
			{ class: 'kzsm-details' },
			order.customer ? el( 'p', { class: 'kzsm-table__primary' }, order.customer ) : null,
			detail( strings.emailAddress, order.email ),
			detail( strings.phone, order.phone ),
			order.customerNote ? detail( strings.customerNote, order.customerNote ) : null
		),
	} );
}

/**
 * How the order was paid for. The portal takes no payments and changes none:
 * this only says what WooCommerce recorded.
 *
 * @param {Object} context View context.
 * @param {Object} order   Order record.
 *
 * @return {Node} Card.
 */
function paymentCard( context, order ) {
	const { strings } = context;

	return card( {
		title: strings.paymentTitle,
		actions: order.isPaid ? badge( strings.paid, 'success', true ) : badge( strings.awaitingPayment, 'warning', true ),
		body: el( 'p', { class: 'kzsm-address' }, order.paymentMethod || strings.noPaymentMethod ),
	} );
}

/**
 * Where the order is going, and who is billed.
 *
 * @param {Object} context View context.
 * @param {Object} order   Order record.
 *
 * @return {Node|null} Card, or nothing when neither address was given.
 */
function addressCard( context, order ) {
	const { strings } = context;

	if ( ! order.shipping.formatted && ! order.billing.formatted ) {
		return null;
	}

	return card( {
		title: strings.addressesTitle,
		body: el(
			'div',
			{ class: 'kzsm-details' },
			detail( strings.shippingAddress, order.shipping.formatted ),
			detail( strings.billingAddress, order.billing.formatted )
		),
	} );
}
