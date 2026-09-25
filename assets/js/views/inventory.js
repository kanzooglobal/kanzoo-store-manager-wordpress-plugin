/**
 * Stock.
 *
 * This is the screen somebody uses with a tablet in one hand while walking the
 * shelves, so it is built for correcting numbers rather than for browsing. Lines
 * edit in place and are saved together, and nothing else about the product is
 * reachable from here — the endpoint accepts four stock fields and discards the
 * rest, and this screen offers exactly those four.
 *
 * Saving is one press for the whole screen rather than one press per line. A
 * stock take is thirty corrections, and a line that saves itself turns that into
 * thirty presses — which is the same work done twice, and the second half is the
 * half people abandon halfway down a shelf. Edited lines are collected and sent
 * together; the server still checks each one's permission and version on its
 * own, so a line somebody else changed in the meantime is refused by itself and
 * the rest of the shelf still saves.
 *
 * A variable product's stock usually lives on its variations, so its line opens
 * to show them. Showing only products would show nothing useful for exactly the
 * products whose stock is hardest to keep track of. Which line holds a number is
 * the server's answer, not this screen's: a product with variations can count
 * its stock itself, and then its own line holds the number.
 */

import { el, icon, replaceChildren } from '../core/dom.js';
import { sprintf } from '../core/format.js';
import {
	alert,
	badge,
	button,
	card,
	emptyState,
	failureCard,
	hiddenLabel,
	input,
	pageHeader,
	pagination,
	searchInput,
	select,
	setBusy,
	setFilterCount,
	skeleton,
	thumbnail,
	toolbar,
} from '../ui/components.js';
import { confirmDialog } from '../ui/modal.js';

/**
 * The lines typed into but not yet saved on the screen that is showing, for
 * the page-unload warning. Module scope, as in the product editor, so the
 * warning needs no listener registered and removed on every render.
 */
let unsaved = null;

window.addEventListener( 'beforeunload', ( event ) => {
	if ( ! unsaved || unsaved.size === 0 ) {
		return;
	}

	// The browser shows its own wording; assigning returnValue is what asks.
	event.preventDefault();
	event.returnValue = '';
} );

/**
 * The most lines one save request carries. The server refuses a larger batch
 * outright, and a stock take whose counts are kept from one search to the
 * next passes a hundred lines easily, so a save is sent in requests of this
 * size one after another.
 */
const BATCH_LIMIT = 100;

/**
 * The lines the last save stored, so each can say so when the list is drawn
 * again: a number that changed is confirmed where the person is looking, not
 * only in a toast in the corner.
 */
let justSaved = new Set();

/**
 * Screen state, kept in module scope so returning from a product comes back to
 * the same filter and page rather than to the top of the list.
 */
const state = {
	page: 1,
	perPage: 20,
	search: '',
	filter: 'all',
	orderby: 'title',
	order: 'asc',
};

export default {
	/**
	 * The page title.
	 *
	 * @param {Object} strings Translated text.
	 *
	 * @return {string} Title.
	 */
	title( strings ) {
		return strings.inventoryTitle;
	},

	/**
	 * Build the page.
	 *
	 * @param {Object} context View context.
	 *
	 * @return {Promise<Node>} Page content.
	 */
	async render( context ) {
		const { api, strings, signal } = context;
		const options = await api.get( 'inventory/options', {}, { signal } );

		const region = el( 'div', { class: 'kzsm-stack' } );
		let bar = buildToolbar( context, options, ( next ) => refresh( next ) );

		/**
		 * Lines edited but not yet saved, keyed by the id of the thing counted.
		 *
		 * Kept when the rows are rebuilt for a new search, filter, sort or
		 * page. A stock take is done by searching for one code after another,
		 * and emptying this on every search threw away each count as soon as
		 * the next item was looked up. A line that comes back into view shows
		 * what was typed into it, and the save bar counts every line waiting,
		 * shown or not. Only Discard and a completed save empty it.
		 */
		const pending = new Map();

		unsaved = pending;

		/**
		 * Every line on screen that holds stock, keyed by the same id, so a
		 * save can hand each one what the server now holds for it. Rebuilt
		 * with the rows, for the same reason as `pending`.
		 */
		const lines = new Map();

		const savebar = buildSaveBar( context, pending, lines, ( settings ) => refresh( settings ) );

		// Leaving the screen asks first while anything is waiting.
		context.router.setGuard( async () => {
			if ( pending.size === 0 ) {
				unsaved = null;

				return true;
			}

			const leave = await confirmDialog( {
				title: strings.leaveWithoutSavingTitle,
				text: strings.leaveWithoutSavingText,
				confirmLabel: strings.leaveWithoutSaving,
				cancelLabel: strings.keepEditing,
				destructive: true,
			} );

			if ( leave ) {
				unsaved = null;
			}

			return leave;
		} );
		const page = el(
			'div',
			{ class: 'kzsm-page' },
			pageHeader( { title: strings.inventoryTitle, subtitle: strings.inventorySubtitle } ),
			bar,
			region,
			savebar.element
		);

		// The newest request wins, as on the products list and for the same
		// reason: a slower earlier response must not overwrite a newer one.
		let current = null;

		/**
		 * Reload the rows.
		 *
		 * @param {Object} settings `rebuildToolbar` to re-render the controls,
		 *                          `discard` to forget every line waiting.
		 */
		async function refresh( settings = {} ) {
			if ( current ) {
				current.abort();
			}

			const controller = new AbortController();
			const leave = () => controller.abort();

			current = controller;

			if ( signal ) {
				if ( signal.aborted ) {
					leave();
				} else {
					signal.addEventListener( 'abort', leave, { once: true } );
				}
			}

			if ( settings.rebuildToolbar ) {
				const rebuilt = buildToolbar( context, options, ( next ) => refresh( next ) );

				page.replaceChild( rebuilt, bar );
				bar = rebuilt;
			} else {
				setFilterCount( bar, state.filter !== 'all' ? 1 : 0, strings );
			}

			if ( settings.discard ) {
				pending.clear();
			}

			lines.clear();
			savebar.sync();

			region.setAttribute( 'aria-busy', 'true' );

			if ( region.childNodes.length === 0 ) {
				replaceChildren( region, skeleton( { rows: 8 } ) );
			}

			try {
				const { data, meta } = await api.request( 'inventory', {
					method: 'GET',
					params: {
						page: state.page,
						per_page: state.perPage,
						search: state.search,
						filter: state.filter,
						orderby: state.orderby,
						order: state.order,
					},
					signal: controller.signal,
					envelope: true,
				} );

				const paging = ( meta && meta.pagination ) || { page: state.page, perPage: state.perPage, total: data.length };

				// Adopt the page the server served, which may not be the one
				// asked for when rows were removed from the last page.
				state.page = paging.page;

				replaceChildren(
					region,
					buildRows( context, options, data, refresh, pending, lines, savebar ),
					pagination( {
						page: paging.page,
						perPage: paging.perPage,
						total: paging.total,
						strings,
						onChange: ( next ) => {
							state.page = next;
							refresh();
							context.shell.focusPage();
						},
					} )
				);
			} catch ( error ) {
				if ( error && error.name === 'AbortError' ) {
					return;
				}

				replaceChildren( region, failureCard( { context, error, onRetry: () => refresh() } ) );
			} finally {
				if ( signal ) {
					signal.removeEventListener( 'abort', leave );
				}

				if ( current === controller ) {
					current = null;
					region.removeAttribute( 'aria-busy' );
				}
			}
		}

		await refresh();

		return page;
	},
};

/**
 * The search box and filters.
 *
 * @param {Object}   context View context.
 * @param {Object}   options Stock vocabulary.
 * @param {Function} refresh Reloads the rows.
 *
 * @return {Node} Toolbar.
 */
function buildToolbar( context, options, refresh ) {
	const { strings } = context;

	return toolbar( {
		strings,
		active: state.filter !== 'all' ? 1 : 0,
		search: searchInput( {
			id: 'kzsm-inventory-search',
			label: strings.searchStock,
			placeholder: strings.searchStockPlaceholder,
			value: state.search,
			onInput: ( value ) => {
				if ( value === state.search ) {
					return;
				}

				state.search = value;
				state.page = 1;
				refresh();
			},
		} ),
		filters: [
			el(
				'div',
				{},
				hiddenLabel( strings.filterStock, 'kzsm-inventory-filter' ),
				select( {
					id: 'kzsm-inventory-filter',
					value: state.filter,
					choices: options.filters,
					onChange: ( value ) => {
						state.filter = value;
						state.page = 1;
						refresh();
					},
				} )
			),
			el(
				'div',
				{},
				hiddenLabel( strings.sortBy, 'kzsm-inventory-sort' ),
				select( {
					id: 'kzsm-inventory-sort',
					value: `${ state.orderby }:${ state.order }`,
					choices: [
						{ value: 'title:asc', label: strings.sortByName },
						{ value: 'stock:asc', label: strings.sortByStockLowest },
						{ value: 'stock:desc', label: strings.sortByStockHighest },
						{ value: 'modified:desc', label: strings.sortByUpdated },
					],
					onChange: ( value ) => {
						const [ orderby, order ] = value.split( ':' );

						state.orderby = orderby;
						state.order = order;
						state.page = 1;
						refresh();
					},
				} )
			),
		],
	} );
}

/**
 * The rows, or an empty state.
 *
 * @param {Object}   context View context.
 * @param {Object}   options Stock vocabulary.
 * @param {Array}    rows     Stock rows.
 * @param {Function} refresh  Reloads the rows.
 * @param {Map}      pending  Edited-but-unsaved lines.
 * @param {Map}      lines    Every line holding stock, by id.
 * @param {Object}   savebar  The save bar, told whenever a line changes.
 *
 * @return {Node} Rows.
 */
function buildRows( context, options, rows, refresh, pending, lines, savebar ) {
	const { strings } = context;

	if ( rows.length === 0 ) {
		const filtered = state.search !== '' || state.filter !== 'all';

		return card( {
			body: emptyState( {
				iconName: filtered ? 'search' : 'inventory',
				title: filtered ? strings.noStockMatchesTitle : strings.noStockTitle,
				text: filtered ? strings.noStockMatchesText : strings.noStockText,
				action: filtered
					? button( {
						label: strings.clearFilters,
						variant: 'secondary',
						onClick: () => {
							state.search = '';
							state.filter = 'all';
							state.page = 1;
							refresh( { rebuildToolbar: true } );
						},
					} )
					: null,
			} ),
		} );
	}

	// One list in one surface: a stock take reads down a shelf, not across boxes.
	return card( {
		flush: true,
		body: el(
			'div',
			{ class: 'kzsm-stock-list' },
			rows.map( ( row ) => buildRow( context, options, row, refresh, pending, lines, savebar ) )
		),
	} );
}

/**
 * One product's line, with its variations when it has any.
 *
 * @param {Object}   context View context.
 * @param {Object}   options Stock vocabulary.
 * @param {Object}   row      Stock row.
 * @param {Function} refresh  Reloads the rows.
 * @param {Map}      pending  Edited-but-unsaved lines.
 * @param {Map}      lines    Every line holding stock, by id.
 * @param {Object}   savebar  The save bar, told whenever a line changes.
 *
 * @return {Node} Card.
 */
function buildRow( context, options, row, refresh, pending, lines, savebar ) {
	const { strings, router } = context;

	const body = el(
		'div',
		{ class: 'kzsm-stock' },
		el(
			'div',
			{ class: 'kzsm-stock__product' },
			thumbnail( row.image ? row.image.url : '', row.image ? row.image.alt : '' ),
			el(
				'div',
				{},
				el(
					'a',
					{
						class: 'kzsm-table__primary',
						href: router.href( `/products/${ row.id }` ),
						dataset: { path: `/products/${ row.id }` },
					},
					row.name
				),
				el(
					'p',
					{ class: 'kzsm-table__meta' },
					row.sku ? `${ strings.sku }: ${ row.sku }` : row.typeLabel
				)
			)
		),
		row.holdsStock
			? stockControls( context, options, row, pending, lines, savebar )
			: el( 'p', { class: 'kzsm-help' }, stockNote( strings, row.stockNote ) )
	);

	const variations = ( row.variations || [] ).map( ( variation ) =>
		el(
			'div',
			{ class: 'kzsm-stock kzsm-stock--child' },
			el(
				'div',
				{ class: 'kzsm-stock__product' },
				el(
					'div',
					{},
					el( 'p', { class: 'kzsm-table__primary' }, variation.name || strings.anyCombination ),
					el(
						'p',
						{ class: 'kzsm-table__meta' },
						[
							variation.sku ? `${ strings.sku }: ${ variation.sku }` : '',
							variation.enabled ? '' : strings.unavailable,
						]
							.filter( Boolean )
							.join( ' · ' )
					)
				)
			),
			variation.holdsStock
				? stockControls( context, options, variation, pending, lines, savebar, row )
				: el( 'p', { class: 'kzsm-help' }, strings.stockCountedOnProduct )
		)
	);

	return el( 'div', { class: 'kzsm-stock-group' }, body, variations );
}

/**
 * Where a product line without controls keeps its stock, in words.
 *
 * @param {Object} strings Translated text.
 * @param {string} note    The reason the server gave.
 *
 * @return {string} Text.
 */
function stockNote( strings, note ) {
	switch ( note ) {
		case 'variations':
			return strings.stockLivesOnVariations;
		case 'noVariations':
			return strings.stockNoVariations;
		case 'external':
			return strings.stockSoldElsewhere;
		case 'grouped':
			return strings.stockOnGroupedProducts;
		default:
			return strings.stockNotKept;
	}
}

/**
 * The editable part of a line.
 *
 * Records what was typed rather than sending it. The screen saves as a whole,
 * so a line's job here is to say what it would like changed and to have
 * somewhere to show what happened to it.
 *
 * @param {Object}      context View context.
 * @param {Object}      options Stock vocabulary.
 * @param {Object}      record  Product or variation stock row.
 * @param {Map}         pending Edited-but-unsaved lines.
 * @param {Map}         lines   Every line holding stock, by id.
 * @param {Object}      savebar The save bar, told whenever this line changes.
 * @param {Object|null} owner   The product, when the line is one of its variations.
 *
 * @return {Node} Controls.
 */
function stockControls( context, options, record, pending, lines, savebar, owner = null ) {
	const { strings } = context;
	const draft = { ...record.stock };
	const errorSlot = el( 'div' );
	const badgeSlot = el( 'span' );

	const quantity = input( {
		id: `kzsm-stock-${ record.id }`,
		type: 'number',
		step: '1',
		class: 'kzsm-input kzsm-stock__quantity',
		value: draft.quantity,
		disabled: ! record.canEdit,
	} );

	const status = select( {
		id: `kzsm-status-${ record.id }`,
		value: draft.status,
		choices: options.stockStatuses,
		disabled: ! record.canEdit,
	} );

	const counted = draft.managed;
	const field = counted ? quantity : status;
	let original = counted ? String( draft.quantity ) : String( draft.status );

	/*
	 * A line typed into before a search or page change took it off screen
	 * comes back showing what was typed, still waiting. It keeps the version
	 * it was typed against, so a sale in between still stops the save.
	 */
	const waiting = pending.get( record.id );
	const waitingKey = counted ? 'stockQuantity' : 'stockStatus';

	if ( waiting && ( ! record.canEdit || ! ( waitingKey in waiting ) || String( waiting[ waitingKey ] ) === original ) ) {
		/*
		 * What was typed no longer applies to the line as the store now has
		 * it: it may not be changed from here, it has switched between
		 * counting and not counting, or it already holds the typed value.
		 * Sending it again would only be refused, or change nothing, on every
		 * save, so the line shows what the store holds and stops waiting.
		 */
		pending.delete( record.id );
		savebar.sync();
	} else if ( waiting ) {
		field.value = String( waiting[ waitingKey ] );
		field.classList.add( 'is-dirty' );
		waiting.errorSlot = errorSlot;

		if ( waiting.failure ) {
			/*
			 * A refused line says why wherever it is drawn, not only in the
			 * render it had when the answer came. One refused because the
			 * stock changed after it was typed has just been drawn from what
			 * the store holds now, so it says what that is, and its next save
			 * is made against it. Otherwise it would be refused on every save,
			 * with nothing on the screen able to bring it up to date.
			 */
			const conflict = waiting.failure.code === 'kzsm_stock_conflict';
			const held = counted ? draft.quantity : draft.statusLabel || draft.status;

			if ( conflict ) {
				waiting.version = record.version;
			}

			replaceChildren(
				errorSlot,
				refusalNotice( strings, waiting.failure ),
				conflict ? el( 'p', { class: 'kzsm-help' }, sprintf( strings.stockHeldNow, String( held ) || '—' ) ) : null
			);
		}
	}

	/**
	 * Mark the line that needs attention: sold out, on backorder or low.
	 */
	const drawBadge = () => {
		let marker = null;

		// A line chosen from a list already says where it stands; only a counted one needs the word.
		if ( ! draft.managed ) {
			replaceChildren( badgeSlot );

			return;
		}

		if ( 'outofstock' === draft.status ) {
			marker = badge( strings.outOfStock, 'danger', true );
		} else if ( 'onbackorder' === draft.status ) {
			marker = badge( draft.statusLabel || draft.status, 'warning', true );
		} else if ( draft.isLow ) {
			marker = badge( strings.statLowStock, 'warning', true );
		}

		replaceChildren( badgeSlot, marker );
	};

	/*
	 * Saved a moment ago: said beside the number that changed, then gone.
	 */
	const savedNote = justSaved.has( record.id )
		? el( 'span', { class: 'kzsm-stock__saved', role: 'status' }, icon( 'check', 'kzsm-icon--sm' ), strings.lineSaved )
		: null;

	if ( savedNote ) {
		justSaved.delete( record.id );
		window.setTimeout( () => savedNote.remove(), 3000 );
	}

	/**
	 * Remember, or forget, what this line wants changed.
	 */
	const markDirty = () => {
		const changed = String( field.value ) !== original;

		field.classList.toggle( 'is-dirty', changed );

		if ( ! changed || ! record.canEdit ) {
			pending.delete( record.id );
		} else {
			pending.set( record.id, {
				id: record.id,
				version: ( pending.get( record.id ) || record ).version,
				// Variations go after products when a save is split, and a
				// refused one is named with its product.
				parentId: owner ? owner.id : 0,
				name: owner ? `${ owner.name } – ${ record.name || strings.anyCombination }` : record.name || '',
				errorSlot,
				...( draft.managed ? { stockQuantity: field.value } : { stockStatus: field.value } ),
			} );
		}

		replaceChildren( errorSlot );
		savebar.sync();
	};

	quantity.addEventListener( 'input', markDirty );
	status.addEventListener( 'change', markDirty );

	lines.set( record.id, {
		/**
		 * Take on what the server now holds for this line.
		 *
		 * A save moves a line's version on, and saving a variation moves its
		 * product's too. A line left holding the version it was drawn with is
		 * refused as changed by somebody else the next time it is saved, and
		 * one left comparing against its old number drops a change that types
		 * that number back.
		 *
		 * @param {Object} fresh The line as the server now presents it.
		 */
		adopt( fresh ) {
			// A line that has since changed between counting and not counting
			// cannot be brought up to date in place, and keeps its old version
			// so that saving it asks the person to reload.
			if ( ! fresh || ! fresh.stock || fresh.stock.managed !== counted ) {
				return;
			}

			record.version = fresh.version;
			Object.assign( draft, fresh.stock );
			original = counted ? String( draft.quantity ) : String( draft.status );
			drawBadge();

			// Typed into again while its own save was on its way: what was
			// typed since stays, and is compared with what the store now
			// holds rather than with the number it replaced.
			if ( pending.has( record.id ) ) {
				markDirty();

				return;
			}

			field.value = original;
			field.classList.remove( 'is-dirty' );
		},
	} );

	drawBadge();

	return el(
		'div',
		{ class: 'kzsm-stock__controls' },
		savedNote,
		badgeSlot,
		draft.managed
			? el(
				'div',
				{ class: 'kzsm-stock__field' },
				hiddenLabel( sprintf( strings.stockForItem, record.name || '' ), quantity.id ),
				quantity
			)
			: el(
				'div',
				{ class: 'kzsm-stock__field' },
				hiddenLabel( sprintf( strings.availabilityForItem, record.name || '' ), status.id ),
				status
			),
		errorSlot
	);
}

/**
 * Why a line was not saved, shown on that line.
 *
 * @param {Object} strings Translated text.
 * @param {Object} failure The server's answer for the line: `code` and `message`.
 *
 * @return {Node} Notice.
 */
function refusalNotice( strings, failure ) {
	return alert( { tone: 'warning', title: strings.couldNotSave, text: failure.message } );
}

/**
 * The bar that saves the screen.
 *
 * Stays out of the way until something has been edited, then says how many
 * lines are waiting and saves all of them with one press, a hundred lines to
 * a request. Discarding reloads the rows rather than restoring the typed
 * values, because the point of discarding is to see what the shop actually
 * holds.
 *
 * @param {Object}   context View context.
 * @param {Map}      pending Edited-but-unsaved lines.
 * @param {Map}      lines   Every line holding stock, by id.
 * @param {Function} refresh Reloads the rows.
 *
 * @return {{element: Node, sync: Function}} The bar and the way to update it.
 */
function buildSaveBar( context, pending, lines, refresh ) {
	const { api, strings, toasts } = context;

	const count = el( 'p', { class: 'kzsm-savebar__state' } );
	const problems = el( 'div' );

	const discard = button( {
		label: strings.discardChanges,
		variant: 'ghost',
		onClick: () => {
			replaceChildren( problems );
			refresh( { discard: true } );
		},
	} );

	const save = button( {
		label: strings.saveChanges,
		variant: 'primary',
		onClick: () => commit(),
	} );

	/*
	 * The message sits above the bar rather than inside it: the bar is a row of
	 * controls, and an alert wedged into that row squeezes the buttons off the
	 * end of a phone.
	 */
	const element = el(
		'div',
		{ class: 'kzsm-stock-savebar', hidden: true },
		problems,
		el( 'div', { class: 'kzsm-savebar' }, count, discard, save )
	);

	/**
	 * Show or hide the bar, and say how much is waiting.
	 */
	const sync = () => {
		const waiting = pending.size;

		element.hidden = waiting === 0;

		if ( waiting > 0 ) {
			count.textContent = sprintf(
				waiting === 1 ? strings.stockOneLineWaiting : strings.stockLinesWaiting,
				String( waiting )
			);
		}
	};

	/**
	 * Send every edited line.
	 */
	const commit = async () => {
		const sent = Array.from( pending.values() );

		if ( sent.length === 0 ) {
			return;
		}

		setBusy( save, true );
		replaceChildren( problems );

		/*
		 * Every product line goes before any variation line, across requests
		 * as the server orders them within one. Saving a variation saves its
		 * product too, which moves the product's version on, so a product
		 * counting its own stock sent in a later request than one of its
		 * variations would be refused as changed by somebody else.
		 */
		const ordered = sent.filter( ( line ) => ! line.parentId ).concat( sent.filter( ( line ) => line.parentId ) );

		const saved = [];
		const failed = [];
		const rows = [];
		let stopped = null;

		for ( let start = 0; start < ordered.length; start += BATCH_LIMIT ) {
			try {
				const result = await api.post( 'inventory/batch', {
					items: ordered.slice( start, start + BATCH_LIMIT ).map( ( line ) => {
						const item = { id: line.id, version: line.version };

						if ( 'stockQuantity' in line ) {
							item.stockQuantity = line.stockQuantity;
						} else {
							item.stockStatus = line.stockStatus;
						}

						return item;
					} ),
				} );

				saved.push( ...( result.saved || [] ) );
				failed.push( ...( result.failed || [] ) );
				rows.push( ...( result.rows || [] ) );
			} catch ( error ) {
				// What the earlier requests saved stays saved and is taken off
				// the list below; the lines not yet sent keep waiting.
				stopped = error;
				break;
			}
		}

		try {
			const savedIds = new Set( saved );
			const refused = new Map( failed.map( ( failure ) => [ failure.id, failure ] ) );
			const names = new Map( sent.map( ( line ) => [ line.id, line.name ] ) );

			// What the server said about each line, the latest answer winning:
			// a product comes back again after a later request saves one of
			// its variations.
			const latest = new Map();

			rows.forEach( ( row ) => {
				[ row, ...( row.variations || [] ) ].forEach( ( fresh ) => latest.set( fresh.id, fresh ) );
			} );

			// The lines that saved are no longer waiting. A line typed into
			// again while the save was on its way keeps waiting with what was
			// typed since, on the version the store now holds: the change
			// since it was typed is this save's own, not somebody else's.
			savedIds.forEach( ( id ) => {
				const waiting = pending.get( id );

				if ( ! waiting ) {
					return;
				}

				if ( sent.includes( waiting ) ) {
					pending.delete( id );
				} else if ( latest.has( id ) ) {
					waiting.version = latest.get( id ).version;
				}
			} );

			// The ones that did not save keep their typed value and remember
			// why, so the line says so wherever it is next drawn: most of a
			// stock take is off screen by the time it is saved.
			refused.forEach( ( failure, id ) => {
				const waiting = pending.get( id );

				if ( ! waiting ) {
					return;
				}

				waiting.failure = failure;

				if ( waiting.errorSlot ) {
					replaceChildren( waiting.errorSlot, refusalNotice( strings, failure ) );
				}
			} );

			const savedText = saved.length === 1 ? strings.stockSaved : sprintf( strings.stockLinesSaved, String( saved.length ) );

			if ( ! stopped && failed.length === 0 ) {
				toasts.success( savedText );
				justSaved = new Set( saved );
				await refresh();
				justSaved = new Set();

				return;
			}

			// Stopped part way with nothing refused: what did save is said
			// here, because the message below is about the rest.
			if ( stopped && failed.length === 0 && saved.length > 0 ) {
				toasts.success( savedText );
			}

			replaceChildren(
				problems,
				failed.length > 0
					? alert( {
						tone: 'warning',
						title: strings.stockPartlySavedTitle,
						text: sprintf( strings.stockPartlySavedText, String( saved.length ), String( failed.length ) ),
						// Named, because the refused lines are often not the
						// ones on screen.
						list: failed.map( ( failure ) => `${ names.get( failure.id ) || failure.id }: ${ failure.message }` ),
					} )
					: null,
				stopped
					? alert( {
						tone: 'danger',
						title: strings.couldNotSave,
						text: stopped.message || strings.genericError,
					} )
					: null
			);

			// Every line the server sent back takes on what it now holds, apart
			// from the refused ones, which keep their old version so saving
			// them again still asks the person to look first, and any waiting
			// with something typed that was not part of this save.
			latest.forEach( ( fresh, id ) => {
				const line = lines.get( id );

				if ( line && ! refused.has( id ) && ( savedIds.has( id ) || ! pending.has( id ) ) ) {
					line.adopt( fresh );
				}
			} );

			sync();
		} finally {
			setBusy( save, false );
		}
	};

	return { element, sync };
}
