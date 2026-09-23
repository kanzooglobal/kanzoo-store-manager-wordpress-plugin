/**
 * REST client.
 *
 * Cookie authentication plus the REST nonce. The nonce is what makes a request
 * from another origin fail even though the browser sends the session cookie, so
 * it goes on every request including reads.
 */

/**
 * An error the interface can show to a person.
 */
export class ApiError extends Error {
	/**
	 * @param {string} message Human-readable message.
	 * @param {Object} details Machine details: `code`, `status`, `fields`.
	 */
	constructor( message, details = {} ) {
		super( message );

		this.name = 'ApiError';
		this.code = details.code || 'kzsm_error';
		this.status = details.status || 0;
		this.fields = details.fields || {};
		// Everything else the server said, such as errors against custom
		// fields or the product a partly failed create left behind.
		this.data = details.data || {};
	}

	/**
	 * Whether the user's session is no longer valid.
	 *
	 * @return {boolean} True when signing in again is the fix.
	 */
	get isAuthError() {
		return this.status === 401 || this.code === 'rest_cookie_invalid_nonce';
	}
}

/**
 * Talks to the portal's own REST namespace.
 */
export class Api {
	/**
	 * @param {Object} config  `restUrl`, `nonce`.
	 * @param {Object} strings Translated message strings.
	 */
	constructor( config, strings ) {
		this.restUrl = config.restUrl.replace( /\/?$/, '/' );
		this.nonce = config.nonce;
		this.strings = strings;
	}

	/**
	 * Replace the nonce, after an operation that rotated the session.
	 *
	 * @param {string} nonce New nonce.
	 */
	setNonce( nonce ) {
		if ( nonce ) {
			this.nonce = nonce;
		}
	}

	/**
	 * Build an absolute endpoint URL.
	 *
	 * @param {string} path   Endpoint path, e.g. `dashboard`.
	 * @param {Object} params Query parameters.
	 *
	 * @return {string} The URL.
	 */
	url( path, params = {} ) {
		const url = new URL( this.restUrl + String( path ).replace( /^\//, '' ), window.location.origin );

		Object.keys( params ).forEach( ( key ) => {
			const value = params[ key ];

			if ( value !== undefined && value !== null && value !== '' ) {
				url.searchParams.set( key, String( value ) );
			}
		} );

		return url.toString();
	}

	/**
	 * Perform a request.
	 *
	 * @param {string} path    Endpoint path.
	 * @param {Object} options `method`, `body`, `params`, `signal`, `envelope`.
	 *
	 * @return {Promise<*>} The unwrapped `data` payload, or `{ data, meta }`
	 *                      when `envelope` is set.
	 */
	async request( path, options = {} ) {
		const { method = 'GET', body, params, signal, envelope = false } = options;

		const init = {
			method,
			credentials: 'same-origin',
			signal,
			headers: {
				Accept: 'application/json',
				'X-WP-Nonce': this.nonce,
			},
		};

		if ( body !== undefined ) {
			/*
			 * A file upload is sent as multipart, and the browser has to set
			 * the Content-Type itself: the header carries the boundary marker
			 * that separates the parts, and a hand-written one would leave the
			 * server unable to find where the file begins.
			 */
			if ( typeof FormData !== 'undefined' && body instanceof FormData ) {
				init.body = body;
			} else {
				init.headers[ 'Content-Type' ] = 'application/json';
				init.body = JSON.stringify( body );
			}
		}

		let response;

		try {
			response = await fetch( this.url( path, params ), init );
		} catch ( error ) {
			if ( error && error.name === 'AbortError' ) {
				throw error;
			}

			throw new ApiError( this.strings.networkError, { code: 'kzsm_network' } );
		}

		let payload = null;

		try {
			payload = await response.json();
		} catch ( error ) {
			payload = null;
		}

		if ( ! response.ok ) {
			throw this.toError( response, payload );
		}

		/*
		 * Every answer from the store is a JSON object. A successful status with
		 * a body that is not one means something else was printed into the
		 * reply, most often a PHP warning shown on screen. For a save that
		 * matters: the change has probably been made, and treating the missing
		 * answer as an empty success leaves the screen to fail on it and invite
		 * the same save again, a second product. So it is an error, and says
		 * the save may have happened.
		 */
		if ( payload === null || typeof payload !== 'object' ) {
			throw new ApiError( method === 'GET' ? this.strings.genericError : this.strings.unreadableResponse, {
				code: 'kzsm_unreadable',
				status: response.status,
			} );
		}

		const hasEnvelope = payload && Object.prototype.hasOwnProperty.call( payload, 'data' );
		const data = hasEnvelope ? payload.data : payload;

		return envelope ? { data, meta: ( payload && payload.meta ) || {} } : data;
	}

	/**
	 * Translate a failed response into an ApiError.
	 *
	 * @param {Response} response Fetch response.
	 * @param {Object}   payload  Parsed body, if any.
	 *
	 * @return {ApiError} The error.
	 */
	toError( response, payload ) {
		const data = payload && payload.data ? payload.data : {};
		const code = payload && typeof payload.code === 'string' ? payload.code : '';

		/*
		 * The portal's own errors are written for the person reading them. A
		 * server error from anywhere else is not: WordPress's answer to a fatal
		 * error is a paragraph of HTML about troubleshooting WordPress, which
		 * would be shown here as tags. So only the portal's words are passed on.
		 */
		const ours = code.indexOf( 'kzsm_' ) === 0;
		const message =
			payload && typeof payload.message === 'string' && payload.message && ( ours || response.status < 500 )
				? payload.message
				: this.strings.genericError;

		return new ApiError( message, {
			code: payload && payload.code ? payload.code : 'kzsm_error',
			status: response.status,
			fields: data.fields || {},
			data,
		} );
	}

	/**
	 * GET.
	 *
	 * @param {string} path    Endpoint path.
	 * @param {Object} params  Query parameters.
	 * @param {Object} options Extra options.
	 *
	 * @return {Promise<*>} Payload.
	 */
	get( path, params = {}, options = {} ) {
		return this.request( path, { ...options, method: 'GET', params } );
	}

	/**
	 * POST.
	 *
	 * @param {string} path    Endpoint path.
	 * @param {Object} body    Request body.
	 * @param {Object} options Extra options.
	 *
	 * @return {Promise<*>} Payload.
	 */
	post( path, body = {}, options = {} ) {
		return this.request( path, { ...options, method: 'POST', body } );
	}

	/**
	 * PATCH.
	 *
	 * @param {string} path    Endpoint path.
	 * @param {Object} body    Request body.
	 * @param {Object} options Extra options.
	 *
	 * @return {Promise<*>} Payload.
	 */
	patch( path, body = {}, options = {} ) {
		return this.request( path, { ...options, method: 'PATCH', body } );
	}
}
