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
		const isError = 'error' === type;
		notice.setAttribute( 'role', isError ? 'alert' : 'status' );
		notice.setAttribute( 'aria-live', isError ? 'assertive' : 'polite' );
		if ( paragraph ) {
			paragraph.textContent = message;
		}
		notice.classList.remove(
			'notice-error',
			'notice-success',
			'notice-warning',
			'notice-info'
		);
		notice.classList.add( 'notice', 'notice-' + type );
		notice.hidden = false;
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
			button.disabled = running;
			if ( running ) {
				button.setAttribute( 'aria-busy', 'true' );
			} else {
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
			throw new Error(
				settings.genericErrorText ||
					'The diagnostic could not be completed.'
			);
		}
		let payload;
		try {
			payload = JSON.parse( body );
		} catch {
			throw new Error(
				settings.invalidText ||
					'The server returned an invalid response.'
			);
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
			status.textContent = result.status;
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
			status.textContent = result.status;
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
		let action = document.createElement( 'span' );
		action.textContent = '—';
		if ( finding.action ) {
			const link = document.createElement( 'a' );
			link.href = finding.action;
			link.textContent = 'Inspect';
			link.className = 'button button-secondary';
			action = link;
		}
		appendRow( body, [
			finding.location,
			finding.type,
			finding.finding,
			finding.details,
			action,
		] );
	}

	/**
	 * Run the login-route health check and render its result.
	 *
	 * @return {void}
	 */
	function runHealth() {
		const button = document.getElementById( 'pshl-health-scan' );
		if ( ! button || button.disabled ) {
			return;
		}
		setRunning( 'pshl-health-scan', 'pshl-health-spinner', true );
		clearTableBody( 'pshl-health-results' );
		postDiagnostic( settings.healthAction, settings.healthNonce, {} )
			.then( function ( data ) {
				renderHealth(
					Array.isArray( data.results ) ? data.results : []
				);
				setNotice(
					'pshl-health-status',
					'success',
					'Health check complete.'
				);
			} )
			.catch( function ( error ) {
				setNotice( 'pshl-health-status', 'error', error.message );
			} )
			.finally( function () {
				setRunning( 'pshl-health-scan', 'pshl-health-spinner', false );
			} );
	}

	/**
	 * Run cache-header diagnostics and render its findings.
	 *
	 * @return {void}
	 */
	function runCache() {
		const button = document.getElementById( 'pshl-cache-scan' );
		if ( ! button || button.disabled ) {
			return;
		}
		setRunning( 'pshl-cache-scan', 'pshl-cache-spinner', true );
		clearTableBody( 'pshl-cache-results' );
		postDiagnostic( settings.cacheAction, settings.cacheNonce, {} )
			.then( function ( data ) {
				renderCache(
					Array.isArray( data.results ) ? data.results : []
				);
				setNotice(
					'pshl-cache-status',
					'success',
					'Cache diagnostic complete.'
				);
			} )
			.catch( function ( error ) {
				setNotice( 'pshl-cache-status', 'error', error.message );
			} )
			.finally( function () {
				setRunning( 'pshl-cache-scan', 'pshl-cache-spinner', false );
			} );
	}

	let exposureCancelled = false;
	let exposureController = null;
	let exposureRunning = false;

	/**
	 * Request one exposure-scanner batch.
	 *
	 * @param {string}                stage    Scanner stage.
	 * @param {number}                cursor   Stage cursor.
	 * @param {boolean}               rendered Whether rendered HTML should be scanned.
	 * @param {AbortSignal|undefined} signal   Optional cancellation signal.
	 * @return {Promise<Object>} Batched exposure response data.
	 */
	async function runExposureBatch( stage, cursor, rendered, signal ) {
		return postDiagnostic(
			settings.exposureAction,
			settings.exposureNonce,
			{
				stage,
				cursor,
				batch: 25,
				rendered: rendered ? 1 : 0,
			},
			signal
		);
	}

	/**
	 * Restore the exposure table to its empty-state placeholder.
	 *
	 * @return {void}
	 */
	function resetExposureTable() {
		const body = clearTableBody( 'pshl-exposure-results' );
		if ( ! body ) {
			return;
		}
		const row = body.ownerDocument.createElement( 'tr' );
		const cell = body.ownerDocument.createElement( 'td' );
		cell.colSpan = 5;
		cell.textContent = settings.emptyTableText || 'No scan has been run.';
		row.appendChild( cell );
		body.appendChild( row );
	}

	/**
	 * Cancel the active exposure scan and abort its fetch request.
	 *
	 * @return {void}
	 */
	function cancelExposure() {
		if ( ! exposureCancelled ) {
			exposureCancelled = true;
			if ( exposureController ) {
				exposureController.abort();
			}
		}
		setRunning( 'pshl-exposure-scan', 'pshl-exposure-spinner', false );
		const cancel = document.getElementById( 'pshl-exposure-cancel' );
		if ( cancel ) {
			cancel.hidden = true;
		}
		exposureRunning = false;
		exposureController = null;
		resetExposureTable();
		setNotice( 'pshl-exposure-status', 'warning', settings.cancelText );
	}

	/**
	 * Finish an exposure scan and restore dashboard controls.
	 *
	 * @param {number} findingCount Number of findings rendered.
	 * @return {void}
	 */
	function finishExposure( findingCount ) {
		setRunning( 'pshl-exposure-scan', 'pshl-exposure-spinner', false );
		const cancel = document.getElementById( 'pshl-exposure-cancel' );
		if ( cancel ) {
			cancel.hidden = true;
		}
		exposureRunning = false;
		exposureController = null;
		setNotice(
			'pshl-exposure-status',
			findingCount ? 'warning' : 'success',
			findingCount
				? findingCount + ' potential reference(s) found.'
				: settings.emptyText
		);
	}

	/**
	 * Run the exposure scan across its server-side batches.
	 *
	 * The operation can be cancelled with AbortController and will continue until
	 * the server reports completion or a fetch error occurs.
	 *
	 * @return {Promise<void>}
	 */
	async function runExposure() {
		const button = document.getElementById( 'pshl-exposure-scan' );
		if ( ! button || button.disabled || exposureRunning ) {
			return;
		}
		exposureRunning = true;
		const cancel = document.getElementById( 'pshl-exposure-cancel' );
		const rendered = document.getElementById(
			'pshl-exposure-rendered'
		).checked;
		exposureCancelled = false;
		exposureController =
			typeof AbortController === 'function'
				? new AbortController()
				: null;
		setRunning( 'pshl-exposure-scan', 'pshl-exposure-spinner', true );
		if ( cancel ) {
			cancel.hidden = false;
		}
		const body = clearTableBody( 'pshl-exposure-results' );
		if ( ! body ) {
			exposureRunning = false;
			exposureController = null;
			setRunning( 'pshl-exposure-scan', 'pshl-exposure-spinner', false );
			return;
		}
		let stage = 'posts';
		let cursor = 0;
		let findingCount = 0;

		try {
			while ( ! exposureCancelled ) {
				const data = await runExposureBatch(
					stage,
					cursor,
					rendered,
					exposureController ? exposureController.signal : undefined
				);

				// Cancellation must win even if the response arrived at the same time.
				if ( exposureCancelled ) {
					cancelExposure();
					return;
				}

				if ( Array.isArray( data.findings ) && data.findings.length ) {
					const fragment =
						typeof body.ownerDocument.createDocumentFragment ===
						'function'
							? body.ownerDocument.createDocumentFragment()
							: null;
					data.findings.forEach( function ( finding ) {
						if ( fragment ) {
							renderFinding( fragment, finding );
						} else {
							renderFinding( body, finding );
						}
						findingCount++;
					} );
					if ( fragment ) {
						body.appendChild( fragment );
					}
				}

				if ( data.done ) {
					finishExposure( findingCount );
					return;
				}
				stage = data.stage;
				cursor = data.cursor;
			}
		} catch ( error ) {
			if ( exposureCancelled || error.name === 'AbortError' ) {
				cancelExposure();
				return;
			}
			setNotice( 'pshl-exposure-status', 'error', error.message );
			setRunning( 'pshl-exposure-scan', 'pshl-exposure-spinner', false );
			if ( cancel ) {
				cancel.hidden = true;
			}
			exposureRunning = false;
			exposureController = null;
		} finally {
			if ( exposureCancelled ) {
				cancelExposure();
			}
		}
	}

	document.addEventListener( 'click', function ( event ) {
		if (
			event.target.closest &&
			event.target.closest( '#pshl-health-scan' )
		) {
			runHealth();
		}
		if (
			event.target.closest &&
			event.target.closest( '#pshl-cache-scan' )
		) {
			runCache();
		}
		if (
			event.target.closest &&
			event.target.closest( '#pshl-exposure-scan' )
		) {
			runExposure();
		}
		if (
			event.target.closest &&
			event.target.closest( '#pshl-exposure-cancel' )
		) {
			cancelExposure();
		}
	} );
} )();
