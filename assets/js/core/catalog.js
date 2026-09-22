/**
 * Shared catalogue reference data.
 *
 * Statuses, product types, categories and the stock vocabulary are the same on
 * every screen and change rarely, so they are fetched once per page load and
 * shared. Without this the list and the editor would each request them, and the
 * editor would request them again on every product opened.
 */

let cache = null;
let inFlight = null;

/**
 * An abort rejection for a caller that gave up on the shared request.
 *
 * @param {AbortSignal} signal The signal that aborted.
 *
 * @return {*} Rejection reason.
 */
function abortReason( signal ) {
	if ( signal && signal.reason ) {
		return signal.reason;
	}

	if ( typeof DOMException === 'function' ) {
		return new DOMException( 'Aborted', 'AbortError' );
	}

	const error = new Error( 'Aborted' );
	error.name = 'AbortError';

	return error;
}

/**
 * Give one caller its own view of the shared request.
 *
 * The caller's signal rejects the promise it is holding without touching the
 * request itself, so giving up does not cancel the fetch for anybody else.
 *
 * @param {Promise}     request Shared request.
 * @param {AbortSignal} signal  This caller's signal.
 *
 * @return {Promise} Promise for this caller alone.
 */
function forCaller( request, signal ) {
	if ( ! signal ) {
		return request;
	}

	if ( signal.aborted ) {
		return Promise.reject( abortReason( signal ) );
	}

	return new Promise( ( resolve, reject ) => {
		const onAbort = () => reject( abortReason( signal ) );

		signal.addEventListener( 'abort', onAbort, { once: true } );

		request.then( resolve, reject ).then( () => {
			signal.removeEventListener( 'abort', onAbort );
		} );
	} );
}

/**
 * The catalogue options, fetching them the first time they are needed.
 *
 * Concurrent callers share one request rather than racing.
 *
 * @param {Object}      api    REST client.
 * @param {AbortSignal} signal Optional abort signal.
 *
 * @return {Promise<Object>} Options payload.
 */
export async function getCatalogOptions( api, signal ) {
	if ( cache ) {
		return cache;
	}

	if ( ! inFlight ) {
		/*
		 * The shared request deliberately carries no signal. Every screen
		 * waits on the same promise, so honouring the first caller's signal
		 * would cancel the fetch for all of them: leaving a screen while its
		 * options load would abort the request the next screen is already
		 * waiting on, and that screen would sit on its loading skeleton until
		 * the document was reloaded. Each caller gets its own rejection
		 * through forCaller() instead.
		 */
		const request = api.get( 'products/options', {} ).then( ( options ) => {
			cache = options;
			inFlight = null;

			return options;
		} );

		/*
		 * Clear the slot on failure too, so a request that failed once does
		 * not hand the same rejection to every later caller. This is a second
		 * branch off the same promise rather than a `finally` on the returned
		 * one, so callers still see the original rejection.
		 */
		request.catch( () => {
			inFlight = null;
		} );

		inFlight = request;
	}

	return forCaller( inFlight, signal );
}

/**
 * Forget the cached options.
 *
 * Called after a save that could have created a term, so the next screen sees
 * it rather than a stale list.
 */
export function invalidateCatalogOptions() {
	cache = null;
}
