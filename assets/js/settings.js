/**
 * Initialize private-login settings controls and secure slug generation.
 *
 * Uses WordPress-localized AJAX settings and updates custom-decoy input state.
 *
 * @return {void}
 */
( function () {
	'use strict';

	const settings = window.playfulSparkleHideLoginSettings || {};

	const slugPattern = /^[a-z0-9][a-z0-9_-]*-[a-f0-9]{32}$/;

	/**
	 * Display an accessible WordPress-style notice beside the generator.
	 *
	 * @param {HTMLElement} notice  Notice container.
	 * @param {string}      type    Notice type: success or error.
	 * @param {string}      message Message displayed to the administrator.
	 * @return {void}
	 */
	function showNotice( notice, type, message ) {
		if ( ! notice ) {
			return;
		}

		let paragraph = notice.querySelector( 'p' );

		if ( ! paragraph ) {
			paragraph = document.createElement( 'p' );

			notice.appendChild( paragraph );
		}

		paragraph.textContent = message;

		notice.classList.remove( 'notice-error', 'notice-success' );
		notice.classList.add( 'notice', 'notice-' + type );
	}

	/**
	 * Parse the WordPress AJAX response without exposing raw parser errors.
	 *
	 * @param {Response} response Fetch response.
	 * @return {Promise<Object>} Parsed JSON response.
	 */
	function parseResponse( response ) {
		return response.text().then( function ( body ) {
			if ( ! body || ! body.trim() ) {
				throw new Error(
					settings.invalidResponseText ||
						settings.genericErrorText ||
						'The server returned an empty response. Please reload the page and try again.'
				);
			}

			try {
				return JSON.parse( body );
			} catch {
				throw new Error(
					settings.invalidResponseText ||
						settings.genericErrorText ||
						'The server returned an invalid response. Please reload the page and try again.'
				);
			}
		} );
	}

	/**
	 * Generate a new login slug through the authenticated WordPress AJAX action.
	 *
	 * @param {MouseEvent} event Click event.
	 * @return {void}
	 */
	function handleGenerateClick( event ) {
		const button = event.target.closest(
			'.playful-sparkle-hide-login-generate-slug'
		);

		if ( ! button ) {
			return;
		}

		event.preventDefault();

		if (
			button.disabled ||
			'true' === button.getAttribute( 'aria-disabled' )
		) {
			return;
		}

		const targetId = button.getAttribute( 'data-target' );

		const input = targetId ? document.getElementById( targetId ) : null;

		const container = button.closest(
			'.playful-sparkle-hide-login-login-url-field'
		);

		const spinner = container
			? container.querySelector( '.playful-sparkle-hide-login-spinner' )
			: null;

		const notice = container
			? container.querySelector(
					'.playful-sparkle-hide-login-generator-message'
				)
			: null;

		if (
			! input ||
			! settings.ajaxUrl ||
			! settings.action ||
			! settings.nonce
		) {
			showNotice(
				notice,
				'error',
				settings.genericErrorText ||
					'The URL could not be generated. Please reload the page and try again.'
			);
			return;
		}

		let baseSlug = String( input.value || '' )
			.trim()
			.replace( /-[a-f0-9]{32}$/i, '' );

		if ( ! baseSlug ) {
			baseSlug = 'login';
		}

		const formData = new URLSearchParams();
		formData.set( 'action', settings.action );
		formData.set( 'nonce', settings.nonce );
		formData.set( 'base_slug', baseSlug );

		if ( settings.network ) {
			formData.set( 'network', '1' );
		}

		button.setAttribute( 'aria-disabled', 'true' );
		button.setAttribute( 'aria-busy', 'true' );

		if ( spinner ) {
			spinner.classList.add( 'is-active' );
		}

		if ( notice ) {
			const paragraph = notice.querySelector( 'p' );

			if ( paragraph ) {
				paragraph.textContent = '';
			}
			notice.classList.remove(
				'notice',
				'notice-error',
				'notice-success'
			);
		}

		fetch( settings.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			cache: 'no-store',
			headers: {
				Accept: 'application/json',
				'Content-Type':
					'application/x-www-form-urlencoded; charset=UTF-8',
			},
			body: formData.toString(),
		} )
			.then( function ( response ) {
				return parseResponse( response ).then( function ( payload ) {
					if (
						! response.ok ||
						! payload ||
						true !== payload.success
					) {
						const serverMessage =
							payload &&
							payload.data &&
							'string' === typeof payload.data.message
								? payload.data.message
								: settings.genericErrorText;

						throw new Error(
							serverMessage ||
								'The URL could not be generated. Please try again.'
						);
					}

					if (
						! payload.data ||
						'string' !== typeof payload.data.slug ||
						! slugPattern.test( payload.data.slug )
					) {
						throw new Error(
							settings.invalidResponseText ||
								settings.genericErrorText ||
								'The server returned an invalid login URL.'
						);
					}

					input.value = payload.data.slug;

					input.dispatchEvent(
						new Event( 'input', { bubbles: true } )
					);
					input.dispatchEvent(
						new Event( 'change', { bubbles: true } )
					);

					showNotice(
						notice,
						'success',
						settings.successText ||
							'New login suffix generated. Save the settings to apply it.'
					);
				} );
			} )
			.catch( function ( error ) {
				showNotice(
					notice,
					'error',
					error && error.message
						? error.message
						: settings.genericErrorText ||
								'The URL could not be generated. Please try again.'
				);
			} )
			.finally( function () {
				button.removeAttribute( 'aria-disabled' );
				button.removeAttribute( 'aria-busy' );

				if ( spinner ) {
					spinner.classList.remove( 'is-active' );
				}
			} );
	}

	document.addEventListener( 'click', handleGenerateClick );

	if ( 'function' !== typeof document.querySelectorAll ) {
		return;
	}

	document
		.querySelectorAll( '[data-redirect-destination]' )
		.forEach( function ( fieldset ) {
			const radios = fieldset.querySelectorAll(
				'input[name][type="radio"]'
			);
			const customInput = fieldset.querySelector(
				'[data-redirect-custom-input]'
			);

			/**
			 * Enable or disable the custom decoy slug input based on radio state.
			 *
			 * @return {void}
			 */
			function updateCustomInput() {
				if ( ! customInput ) {
					return;
				}

				const customRadio = Array.from( radios ).find(
					function ( radio ) {
						return 'custom' === radio.value;
					}
				);
				customInput.disabled = ! customRadio || ! customRadio.checked;
			}

			radios.forEach( function ( radio ) {
				radio.addEventListener( 'change', updateCustomInput );
			} );

			updateCustomInput();
		} );
} )();
