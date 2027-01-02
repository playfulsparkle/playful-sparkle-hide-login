/**
 * Initialize plugin administration notice dismissal behavior.
 *
 * Reads WordPress-localized AJAX configuration and attaches DOM event handling.
 *
 * @return {void}
 */
( function () {
	'use strict';

	const noticeData = window.playfulSparkleHideLoginDismissibleNotice || {};

	/**
	 * Create the native WordPress dismiss button for plugin notices.
	 *
	 * @param {HTMLElement} notice Notice element.
	 * @return {void}
	 */
	function addDismissButton( notice ) {
		if ( notice.querySelector( '.notice-dismiss' ) ) {
			return;
		}

		const button = document.createElement( 'button' );

		const screenReaderText = document.createElement( 'span' );

		button.type = 'button';
		button.className = 'notice-dismiss';

		screenReaderText.className = 'screen-reader-text';
		screenReaderText.textContent =
			noticeData.dismissText || 'Dismiss this notice.';

		button.appendChild( screenReaderText );

		notice.appendChild( button );
	}

	/**
	 * Persist a notice dismissal through the WordPress AJAX endpoint.
	 *
	 * @param {HTMLElement} notice Notice element.
	 * @return {void}
	 */
	function saveDismissal( notice ) {
		const dismissible = notice.getAttribute( 'data-dismissible' ) || '';

		const parts = dismissible.split( '_' );

		const dismissibleLength = parts.pop();

		const optionName = parts.join( '_' );

		if (
			! noticeData.action ||
			! noticeData.nonce ||
			! window.ajaxurl ||
			! optionName ||
			! dismissibleLength
		) {
			return;
		}

		const body = new URLSearchParams();
		body.set( 'action', noticeData.action );
		body.set( 'option_name', optionName );
		body.set( 'dismissible_length', dismissibleLength );
		body.set( '_ajax_nonce', noticeData.nonce );

		fetch( window.ajaxurl, {
			method: 'POST',
			credentials: 'same-origin',
			cache: 'no-store',
			headers: {
				Accept: 'application/json',
				'Content-Type':
					'application/x-www-form-urlencoded; charset=UTF-8',
			},
			body: body.toString(),
		} ).catch( function () {
			// The notice is dismissed locally even if persistence is temporarily unavailable.
		} );
	}

	/**
	 * Add dismiss controls to all active plugin notices.
	 *
	 * @return {void}
	 */
	function initializeNotices() {
		const notices = document.querySelectorAll(
			'.playful-sparkle-hide-login-updates.is-dismissible'
		);

		notices.forEach( addDismissButton );
	}

	document.addEventListener( 'DOMContentLoaded', initializeNotices );

	/**
	 * Remove a plugin notice and optionally persist its dismissal through AJAX.
	 *
	 * @param {MouseEvent} event Document click event.
	 * @return {void}
	 */
	document.addEventListener( 'click', function ( event ) {
		const button = event.target.closest(
			'.playful-sparkle-hide-login-updates .notice-dismiss'
		);

		if ( ! button ) {
			return;
		}

		const notice = button.closest( '.playful-sparkle-hide-login-updates' );

		if ( ! notice ) {
			return;
		}

		event.preventDefault();

		if ( notice.hasAttribute( 'data-dismissible' ) ) {
			saveDismissal( notice );
		}

		notice.remove();
	} );
} )();
