/**
 * The run of orders somebody is working through.
 *
 * Fulfilment is a queue, not a set of unrelated records: somebody opens the
 * oldest order that still needs packing, deals with it, and wants the next one.
 * Before this, the only way to the next one was back to the list and down the
 * page, which on a busy morning is most of the work.
 *
 * What counts as "the next one" is whatever the list was showing — the same
 * search, the same filters, the same order — so the queue is remembered when
 * the list is drawn rather than worked out again from the order itself. An
 * order reached by a link rather than from a list has no queue and is offered
 * no arrows, which is correct: there is no run to be in the middle of.
 *
 * Kept deliberately small. It holds ids and the page they came from, never the
 * orders themselves, so nothing here can go stale in a way that matters.
 */

/** The remembered run, or nothing. */
let queue = { ids: [], label: '' };

/**
 * Remember the run a list is currently showing.
 *
 * @param {Array<number>} ids   Ids in the order they are listed.
 * @param {string}        label What this run is, in words, for the screen to say.
 */
export function rememberQueue( ids, label = '' ) {
	queue = { ids: ids.filter( ( id ) => Number.isInteger( id ) && id > 0 ), label };
}

/** Forget the run. */
export function forgetQueue() {
	queue = { ids: [], label: '' };
}

/**
 * Where one id sits in the remembered run.
 *
 * @param {number} id The id being looked at.
 *
 * @return {{previous: number, next: number, position: number, total: number, label: string}|null}
 *         Its place, or null when it is not part of a remembered run.
 */
export function placeInQueue( id ) {
	const at = queue.ids.indexOf( Number( id ) );

	if ( at < 0 || queue.ids.length < 2 ) {
		return null;
	}

	return {
		previous: at > 0 ? queue.ids[ at - 1 ] : 0,
		next: at < queue.ids.length - 1 ? queue.ids[ at + 1 ] : 0,
		position: at + 1,
		total: queue.ids.length,
		label: queue.label,
	};
}
