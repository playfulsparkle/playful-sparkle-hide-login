/**
 * Initialize the on-demand login-route diagnostics dashboard.
 *
 * Sends nonce-authenticated WordPress AJAX requests and renders health, exposure,
 * and cache findings. Exposure scans support cancellation and batched pagination.
 *
 * @return {void}
 */
( function () {
	'use strict';

	const settings = window.playfulSparkleHideLoginDiagnostics || {};

	/**
	 * Update a diagnostics status notice.
	 *
	 * @param {string} id      Notice element ID.
	 * @param {string} type    Notice style and role type.
	 * @param {string} message Status message.
	 * @return {void}
	 */
	function setNotice( id, type, message ) {
		const notice = document.getElementById( id );

		if ( ! notice ) {
			return;
		}

		let paragraph = notice.querySelector( 'p' );

		if ( ! paragraph ) {
			paragraph = document.createElement( 'p' );

			notice.appendChild( paragraph );
		}

		if ( paragraph ) {
			paragraph.textContent = message;
		}

		const wrapper = notice.parentElement;

		wrapper.classList.remove(
			'notice-error',
			'notice-success',
			'notice-warning',
			'notice-info'
		);

		wrapper.classList.add( 'notice', 'notice-' + type );
	}

	/**
	 * Set the disabled, aria-busy, and spinner state for a diagnostics action.
	 *
	 * @param {string}  buttonId  Scan button element ID.
	 * @param {string}  spinnerId Spinner element ID.
	 * @param {boolean} running   Whether the operation is running.
	 * @return {void}
	 */
	function setRunning( buttonId, spinnerId, running ) {
		const button = document.getElementById( buttonId );
		const spinner = document.getElementById( spinnerId );

		if ( button ) {
			if ( running ) {
				button.setAttribute( 'aria-disabled', 'true' );
				button.setAttribute( 'aria-busy', 'true' );
			} else {
				button.removeAttribute( 'aria-disabled' );
				button.removeAttribute( 'aria-busy' );
			}
		}

		if ( spinner ) {
			spinner.classList.toggle( 'is-active', running );
		}
	}

	/**
	 * Read and parse a WordPress JSON diagnostic response.
	 *
	 * @param {Response} response Fetch response.
	 * @return {Promise<{response: Response, payload: Object}>} Parsed response pair.
	 * @throws {Error} When the response is empty or contains invalid JSON.
	 */
	async function parseResponse( response ) {
		const body = await response.text();

		if ( ! body || ! body.trim() ) {
			throw new Error( settings.genericErrorText );
		}

		let payload;

		try {
			payload = JSON.parse( body );
		} catch {
			throw new Error( settings.invalidText );
		}

		return { response, payload };
	}

	/**
	 * Submit one nonce-authenticated diagnostics AJAX request.
	 *
	 * @param {string}                        action WordPress AJAX action.
	 * @param {string}                        nonce  Action nonce.
	 * @param {Object<string, string|number>} extra  Additional form fields.
	 * @param {AbortSignal|undefined}         signal Optional fetch cancellation signal.
	 * @return {Promise<Object>} Resolved diagnostic data.
	 * @throws {Error} On HTTP failure, invalid JSON, or WordPress AJAX failure.
	 */
	async function postDiagnostic( action, nonce, extra, signal ) {
		const form = new FormData();
		form.set( 'action', action );
		form.set( 'nonce', nonce );

		if ( settings.network ) {
			form.set( 'network', '1' );
		}

		Object.keys( extra || {} ).forEach( function ( key ) {
			form.set( key, String( extra[ key ] ) );
		} );

		const result = await fetch( settings.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			cache: 'no-store',
			headers: { Accept: 'application/json' },
			body: form,
			signal,
		} );

		const parsed = await parseResponse( result );

		if (
			! result.ok ||
			! parsed.payload ||
			true !== parsed.payload.success
		) {
			const message =
				parsed.payload &&
				parsed.payload.data &&
				typeof parsed.payload.data.message === 'string'
					? parsed.payload.data.message
					: settings.genericErrorText;

			throw new Error( message );
		}

		return parsed.payload.data || {};
	}

	/**
	 * Map a diagnostic status label to its CSS state class.
	 *
	 * @param {string} status Diagnostic status.
	 * @return {string} CSS class name.
	 */
	function statusClass( status ) {
		switch ( status ) {
			case 'Passed':
				return 'pshl-status-success';
			case 'Warning':
				return 'pshl-status-warning';
			case 'Failed':
				return 'pshl-status-error';
			default:
				return 'pshl-status-info';
		}
	}

	function statusLabel( status ) {
		const labels = {
			Passed: settings.statusPassedText,
			Warning: settings.statusWarningText,
			Failed: settings.statusFailedText,
			Inconclusive: settings.statusInconclusiveText,
		};

		return labels[ status ] || status;
	}

	/**
	 * Clear and return the tbody element for a diagnostics table.
	 *
	 * @param {string} tableId Table element ID.
	 * @return {HTMLTableSectionElement|null} Cleared body or null.
	 */
	function clearTableBody( tableId ) {
		const table = document.getElementById( tableId );
		const body = table ? table.tBodies[ 0 ] : null;

		if ( body ) {
			body.replaceChildren();
		}

		return body;
	}

	/**
	 * Append a row of text or DOM values to a diagnostics table body.
	 *
	 * @param {HTMLTableSectionElement} body   Table body.
	 * @param {Array<string|Node>}      values Cell values.
	 * @return {void}
	 */
	function appendRow( body, values ) {
		const row = document.body.ownerDocument.createElement( 'tr' );

		values.forEach( function ( value ) {
			const cell = row.ownerDocument.createElement( 'td' );

			if ( value && typeof value === 'object' && value.nodeType ) {
				cell.appendChild( value );
			} else {
				cell.textContent = String(
					value === null || value === undefined ? '' : value
				);
			}

			row.appendChild( cell );
		} );

		body.appendChild( row );
	}

	/**
	 * Render login-route health check rows.
	 *
	 * @param {Object[]} results Health result objects.
	 * @return {void}
	 */
	function renderHealth( results ) {
		const body = clearTableBody( 'pshl-health-results' );

		if ( ! body ) {
			return;
		}

		results.forEach( function ( result ) {
			const status = document.createElement( 'strong' );
			status.className = statusClass( result.status );
			status.textContent = statusLabel( result.status );

			appendRow( body, [
				result.check,
				status,
				result.result,
				result.details,
			] );
		} );
	}

	/**
	 * Render cache-diagnostic result rows.
	 *
	 * @param {Object[]} results Cache result objects.
	 * @return {void}
	 */
	function renderCache( results ) {
		const body = clearTableBody( 'pshl-cache-results' );

		if ( ! body ) {
			return;
		}

		results.forEach( function ( result ) {
			const status = document.createElement( 'strong' );
			status.className = statusClass( result.status );
			status.textContent = statusLabel( result.status );

			appendRow( body, [
				result.endpoint,
				result.indicator,
				status,
				result.recommendation,
			] );
		} );
	}

	/**
	 * Render one exposed login-reference finding.
	 *
	 * @param {HTMLTableSectionElement|DocumentFragment} body    Table target.
	 * @param {Object}                                   finding Finding data.
	 * @return {void}
	 */
	function renderFinding( body, finding ) {
		const types = {
			Page: settings.typePageText,
			Post: settings.typePostText,
			Menu: settings.typeMenuText,
			Widget: settings.typeWidgetText,
			'Rendered HTML': settings.typeRenderedText,
		};

		const findings = {
			'Default endpoint': settings.findingDefaultText,
			'Private URL reference': settings.findingPrivateText,
			'Not inspected': settings.findingUncheckedText,
		};

		let action = document.createElement( 'span' );

		action.textContent = '—';

		if ( finding.action ) {
			const link = document.createElement( 'a' );
			link.href = finding.action;
			link.textContent = settings.inspectText;

			const context = document.createElement( 'span' );
			context.className = 'screen-reader-text';
			context.textContent = ' ' + finding.location;

			link.appendChild( context );
			link.className = 'button button-secondary';

			action = link;
		}

		appendRow( body, [
			finding.location,
			types[ finding.type ] || finding.type,
			findings[ finding.finding ] || finding.finding,
			finding.details,
			action,
		] );
	}

	/**
	 * Run a single-request check (health or cache) and render its rows.
	 *
	 * @param {string}   name         Element ID part, "health" or "cache".
	 * @param {Function} render       Row renderer.
	 * @param {string}   completeText Completion message.
	 * @return {void}
	 */
	function runCheck( name, render, completeText ) {
		const buttonId = `pshl-${ name }-scan`;
		const spinnerId = `pshl-${ name }-spinner`;
		const noticeId = `pshl-${ name }-status`;
		const button = document.getElementById( buttonId );

		if ( ! button || 'true' === button.getAttribute( 'aria-disabled' ) ) {
			return;
		}

		setRunning( buttonId, spinnerId, true );

		clearTableBody( `pshl-${ name }-results` );

		postDiagnostic(
			settings[ `${ name }Action` ],
			settings[ `${ name }Nonce` ],
			{}
		)
			.then( function ( data ) {
				render( Array.isArray( data.results ) ? data.results : [] );

				setNotice( noticeId, 'success', completeText );
			} )
			.catch( function ( error ) {
				setNotice( noticeId, 'error', error.message );
			} )
			.finally( function () {
				setRunning( buttonId, spinnerId, false );
			} );
	}

	let exposureController = null;

	/**
	 * Run the exposure scan across its server-side stages and batches.
	 *
	 * Findings already shown are kept when the scan is cancelled or fails.
	 *
	 * @return {Promise<void>}
	 */
	async function runExposure() {
		if ( exposureController ) {
			return;
		}

		const body = clearTableBody( 'pshl-exposure-results' );

		if ( ! body ) {
			return;
		}

		const cancel = document.getElementById( 'pshl-exposure-cancel' );
		const rendered = document.getElementById(
			'pshl-exposure-rendered'
		).checked;

		exposureController = new AbortController();

		setRunning( 'pshl-exposure-scan', 'pshl-exposure-spinner', true );

		cancel.hidden = false;

		let data = { stage: 'posts', cursor: 0 };
		let found = 0;
		let unchecked = 0;

		try {
			do {
				data = await postDiagnostic(
					settings.exposureAction,
					settings.exposureNonce,
					{
						stage: data.stage,
						cursor: data.cursor,
						rendered: rendered ? 1 : 0,
					},
					exposureController.signal
				);

				( data.findings || [] ).forEach( function ( finding ) {
					renderFinding( body, finding );
					found++;
				} );

				( data.inconclusive || [] ).forEach( function ( item ) {
					renderFinding( body, {
						...item,
						type: 'Rendered HTML',
						finding: 'Not inspected',
					} );
					unchecked++;
				} );
			} while ( ! data.done );

			let message = found
				? settings.findingCountText.replace( '%d', found )
				: settings.emptyText;

			if ( unchecked ) {
				message +=
					' ' +
					settings.uncheckedCountText.replace( '%d', unchecked );
			}

			setNotice(
				'pshl-exposure-status',
				found || unchecked ? 'warning' : 'success',
				message
			);
		} catch ( error ) {
			const cancelled = 'AbortError' === error.name;

			setNotice(
				'pshl-exposure-status',
				cancelled ? 'warning' : 'error',
				cancelled ? settings.cancelText : error.message
			);
		} finally {
			setRunning( 'pshl-exposure-scan', 'pshl-exposure-spinner', false );

			cancel.hidden = true;

			exposureController = null;
		}
	}

	document.addEventListener( 'click', function ( event ) {
		const clicked = ( id ) =>
			event.target.closest && event.target.closest( `#${ id }` );

		if ( clicked( 'pshl-health-scan' ) ) {
			runCheck( 'health', renderHealth, settings.healthCompleteText );
		}

		if ( clicked( 'pshl-cache-scan' ) ) {
			runCheck( 'cache', renderCache, settings.cacheCompleteText );
		}

		if ( clicked( 'pshl-exposure-scan' ) ) {
			runExposure();
		}

		if ( clicked( 'pshl-exposure-cancel' ) && exposureController ) {
			exposureController.abort();
		}
	} );
} )();
