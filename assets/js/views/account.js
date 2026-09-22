/**
 * Account view.
 *
 * A person can change their own name, email and password here, and nothing
 * else. Roles and permissions are not editable from the portal at all.
 */

import { el } from '../core/dom.js';
import { ApiError } from '../core/api.js';
import {
	button,
	card,
	field,
	input,
	section,
	setBusy,
	setFieldError,
} from '../ui/components.js';

/**
 * Clear every error message in a form.
 *
 * @param {HTMLElement} form Form element.
 */
function clearErrors( form ) {
	form.querySelectorAll( '.kzsm-field' ).forEach( ( node ) => setFieldError( node, '' ) );
}

/**
 * Show server-side field errors, and focus the first one.
 *
 * @param {HTMLElement} form   Form element.
 * @param {Object}      fields Field errors keyed by field name.
 */
function applyErrors( form, fields ) {
	let focused = false;

	Object.keys( fields || {} ).forEach( ( key ) => {
		const control = form.querySelector( `[name="${ key }"]` );

		if ( ! control ) {
			return;
		}

		setFieldError( control.closest( '.kzsm-field' ), fields[ key ] );

		if ( ! focused ) {
			control.focus();
			focused = true;
		}
	} );
}

export default {
	/**
	 * Page title.
	 *
	 * @param {Object} strings Translated strings.
	 *
	 * @return {string} Title.
	 */
	title( strings ) {
		return strings.accountTitle;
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
		const profile = await api.get( 'profile', {}, { signal } );

		/*
		 * No page heading here: the top bar already shows "Your account" as the
		 * page's h1, and repeating it immediately below reads as a mistake. The
		 * section headings carry the structure instead.
		 */
		return el(
			'div',
			{ class: 'kzsm-page kzsm-page--narrow' },
			el( 'p', { class: 'kzsm-page__lede' }, strings.accountSubtitle ),
			section( { title: strings.yourDetails, body: this.detailsCard( context, profile ) } ),
			section( { title: strings.password, body: this.passwordCard( context ) } )
		);
	},

	/**
	 * Name and email form.
	 *
	 * @param {Object} context View context.
	 * @param {Object} profile Profile payload.
	 *
	 * @return {Node} Card.
	 */
	detailsCard( context, profile ) {
		const { api, strings, toasts } = context;

		const firstName = input( { id: 'kzsm-first-name', name: 'firstName', value: profile.firstName || '', autocomplete: 'given-name' } );
		const lastName = input( { id: 'kzsm-last-name', name: 'lastName', value: profile.lastName || '', autocomplete: 'family-name' } );
		const displayName = input( { id: 'kzsm-display-name', name: 'displayName', value: profile.displayName || '', required: true } );
		const email = input( { id: 'kzsm-email', name: 'email', type: 'email', value: profile.email || '', autocomplete: 'email', required: true } );
		const currentPassword = input( {
			id: 'kzsm-current-password-email',
			name: 'currentPassword',
			type: 'password',
			autocomplete: 'current-password',
		} );

		const submit = button( { label: strings.saveChanges, variant: 'primary', type: 'submit' } );
		const originalEmail = profile.email || '';

		const passwordField = field( {
			id: 'kzsm-current-password-email',
			label: strings.currentPassword,
			control: currentPassword,
			help: strings.currentPasswordForEmailHelp,
		} );

		passwordField.hidden = true;

		email.addEventListener( 'input', () => {
			passwordField.hidden = email.value.trim().toLowerCase() === originalEmail.toLowerCase();
		} );

		const form = el(
			'form',
			{
				class: 'kzsm-stack',
				novalidate: true,
				onSubmit: async ( event ) => {
					event.preventDefault();
					clearErrors( form );
					setBusy( submit, true );

					try {
						const payload = {
							firstName: firstName.value,
							lastName: lastName.value,
							displayName: displayName.value,
							email: email.value,
						};

						if ( ! passwordField.hidden ) {
							payload.currentPassword = currentPassword.value;
						}

						const updated = await api.patch( 'profile', payload );

						toasts.success( strings.detailsSaved );
						currentPassword.value = '';
						passwordField.hidden = true;
						context.refreshIdentity( updated );
					} catch ( error ) {
						if ( error instanceof ApiError && Object.keys( error.fields ).length > 0 ) {
							applyErrors( form, error.fields );
						} else {
							toasts.error( error.message || strings.genericError );
						}
					} finally {
						setBusy( submit, false );
					}
				},
			},
			el(
				'div',
				{ class: 'kzsm-form-row' },
				field( { id: 'kzsm-first-name', label: strings.firstName, control: firstName } ),
				field( { id: 'kzsm-last-name', label: strings.lastName, control: lastName } )
			),
			field( { id: 'kzsm-display-name', label: strings.displayName, control: displayName, help: strings.displayNameHelp } ),
			field( { id: 'kzsm-email', label: strings.emailAddress, control: email } ),
			passwordField,
			el( 'div', { class: 'kzsm-row' }, submit )
		);

		return card( { body: form } );
	},

	/**
	 * Password change form.
	 *
	 * @param {Object} context View context.
	 *
	 * @return {Node} Card.
	 */
	passwordCard( context ) {
		const { api, strings, toasts } = context;

		const current = input( { id: 'kzsm-current-password', name: 'currentPassword', type: 'password', autocomplete: 'current-password', required: true } );
		const replacement = input( { id: 'kzsm-new-password', name: 'newPassword', type: 'password', autocomplete: 'new-password', required: true } );
		const confirmation = input( { id: 'kzsm-confirm-password', name: 'confirmPassword', type: 'password', autocomplete: 'new-password', required: true } );
		const submit = button( { label: strings.changePassword, variant: 'primary', type: 'submit' } );

		const form = el(
			'form',
			{
				class: 'kzsm-stack',
				novalidate: true,
				onSubmit: async ( event ) => {
					event.preventDefault();
					clearErrors( form );

					if ( replacement.value !== confirmation.value ) {
						setFieldError( confirmation.closest( '.kzsm-field' ), strings.passwordsDoNotMatch );
						confirmation.focus();

						return;
					}

					setBusy( submit, true );

					try {
						const result = await api.post( 'profile/password', {
							currentPassword: current.value,
							newPassword: replacement.value,
						} );

						// Changing a password rotates the session, which
						// invalidates the nonce this tab is holding.
						api.setNonce( result && result.nonce );

						form.reset();
						toasts.success( strings.passwordChanged );
					} catch ( error ) {
						if ( error instanceof ApiError && Object.keys( error.fields ).length > 0 ) {
							applyErrors( form, error.fields );
						} else {
							toasts.error( error.message || strings.genericError );
						}
					} finally {
						setBusy( submit, false );
					}
				},
			},
			field( { id: 'kzsm-current-password', label: strings.currentPassword, control: current } ),
			field( { id: 'kzsm-new-password', label: strings.newPassword, control: replacement, help: strings.newPasswordHelp } ),
			field( { id: 'kzsm-confirm-password', label: strings.confirmPassword, control: confirmation } ),
			el( 'div', { class: 'kzsm-row' }, submit )
		);

		return card( { body: form } );
	},
};
