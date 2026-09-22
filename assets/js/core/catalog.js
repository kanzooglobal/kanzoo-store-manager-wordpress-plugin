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
		inFlight = api
			.get( 'products/options', {}, { signal } )
			.then( ( options ) => {
				cache = options;

				return options;
			} )
			.finally( () => {
				inFlight = null;
			} );
	}

	return inFlight;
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
