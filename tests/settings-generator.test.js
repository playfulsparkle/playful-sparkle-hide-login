'use strict';

const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const vm = require( 'node:vm' );

/**
 * Minimal classList implementation for settings-generator unit tests.
 */
class FakeClassList {
	constructor() {
		this.values = new Set();
	}

	add( ...values ) {
		values.forEach( ( value ) => this.values.add( value ) );
	}

	remove( ...values ) {
		values.forEach( ( value ) => this.values.delete( value ) );
	}

	contains( value ) {
		return this.values.has( value );
	}
}

/**
 * Minimal DOM element implementation for settings-generator unit tests.
 */
class FakeElement {
	constructor() {
		this.attributes = {};
		this.listeners = {};
		this.classList = new FakeClassList();
		this.value = '';
		this.disabled = false;
		this.hidden = false;
		this.children = [];
		this.textContent = '';
		this.parent = null;
		this.paragraph = null;
	}

	setAttribute( name, value ) {
		this.attributes[ name ] = String( value );
	}

	getAttribute( name ) {
		return Object.prototype.hasOwnProperty.call( this.attributes, name )
			? this.attributes[ name ]
			: null;
	}

	removeAttribute( name ) {
		delete this.attributes[ name ];
	}

	addEventListener( name, callback ) {
		this.listeners[ name ] = callback;
	}

	appendChild( child ) {
		this.children.push( child );
		child.parent = this;
		return child;
	}

	querySelector( selector ) {
		if ( 'p' === selector ) {
			return this.paragraph;
		}

		return null;
	}

	closest( selector ) {
		if ( '.playful-sparkle-hide-login-generate-slug' === selector ) {
			return this.isGeneratorButton ? this : null;
		}

		if ( '.playful-sparkle-hide-login-login-url-field' === selector ) {
			return this.container || null;
		}

		return null;
	}

	dispatchEvent( event ) {
		this.lastEvent = event;
		return true;
	}

	focus() {
		document.activeElement = this;
	}
}

const button = new FakeElement();
button.isGeneratorButton = true;
button.setAttribute( 'data-target', 'playful-sparkle-hide-login-login-slug' );

const input = new FakeElement();
input.value = 'custom-login';

const spinner = new FakeElement();
const notice = new FakeElement();
const liveRegion = new FakeElement();
liveRegion.setAttribute( 'role', 'status' );
liveRegion.setAttribute( 'aria-live', 'polite' );

const paragraph = new FakeElement();
notice.paragraph = paragraph;
notice.appendChild( liveRegion );
liveRegion.appendChild( paragraph );

const container = new FakeElement();
container.querySelector = ( selector ) => {
	if ( '.playful-sparkle-hide-login-spinner' === selector ) {
		return spinner;
	}

	if ( '.playful-sparkle-hide-login-generator-message' === selector ) {
		return notice;
	}

	return null;
};
button.container = container;

const documentListeners = {};
const document = {
	addEventListener( name, callback ) {
		documentListeners[ name ] = callback;
	},
	getElementById( id ) {
		return 'playful-sparkle-hide-login-login-slug' === id ? input : null;
	},
	createElement() {
		return new FakeElement();
	},
};

const settings = {
	ajaxUrl: 'https://example.test/wp-admin/admin-ajax.php',
	action: 'playful_sparkle_hide_login_generate_slug',
	nonce: 'test-nonce',
	successText: 'A new login suffix was generated.',
	genericErrorText: 'The URL could not be generated.',
	invalidResponseText: 'The server returned an invalid response.',
};

let nextResponse;
const fetchCalls = [];

/**
 * Provide a minimal Fetch implementation for settings-generator unit tests.
 *
 * @param {string} url     Requested URL.
 * @param {Object} options Fetch options.
 * @return {Promise<Object>} Promise resolving to the configured mock response.
 */
function fakeFetch( url, options ) {
	fetchCalls.push( { url, options } );
	return Promise.resolve( nextResponse );
}

/**
 * Minimal browser Event substitute used to exercise settings JavaScript.
 */
class FakeEvent {
	/**
	 * Create an event with type and bubble metadata.
	 *
	 * @param {string} type    Event type.
	 * @param {Object} options Event options.
	 */
	constructor( type, options ) {
		this.type = type;
		this.bubbles = Boolean( options && options.bubbles );
	}
}

const sourcePath = path.join( __dirname, '..', 'assets', 'js', 'settings.js' );
const source = fs.readFileSync( sourcePath, 'utf8' );

vm.runInNewContext( source, {
	window: { playfulSparkleHideLoginSettings: settings },
	document,
	fetch: fakeFetch,
	URLSearchParams,
	Event: FakeEvent,
} );

/**
 * Dispatch a synthetic click on the secure slug generator button.
 *
 * @return {void}
 */
function clickGenerator() {
	documentListeners.click( {
		target: button,
		preventDefault() {},
	} );
}

/**
 * Allow promise and timer callbacks to complete before assertions.
 *
 * @return {Promise<void>} Promise resolving on the next timer turn.
 */
async function flushPromises() {
	await new Promise( ( resolve ) => setTimeout( resolve, 0 ) );
}

test( 'generates a secure login slug and reports server responses', async () => {
	expect( typeof documentListeners.click ).toBe( 'function' );
	const generatedSlug = `custom-login-${ 'a'.repeat( 32 ) }`;

	nextResponse = {
		ok: true,
		text: () =>
			Promise.resolve(
				JSON.stringify( {
					success: true,
					data: { slug: generatedSlug },
				} )
			),
	};

	button.focus();
	clickGenerator();

	assert.equal(
		button.getAttribute( 'aria-disabled' ),
		'true',
		'marks the generate button busy while keeping it focusable'
	);
	expect( button.disabled ).toBe( false );
	clickGenerator();
	expect( fetchCalls.length ).toBe( 1 );
	assert.equal(
		spinner.classList.contains( 'is-active' ),
		true,
		'activates the WordPress spinner while the request is pending'
	);

	await flushPromises();

	assert.equal( fetchCalls.length, 1, 'sends one AJAX request' );
	assert.equal(
		fetchCalls[ 0 ].url,
		settings.ajaxUrl,
		'sends the request to the localized WordPress AJAX URL'
	);
	assert.equal(
		fetchCalls[ 0 ].options.credentials,
		'same-origin',
		'keeps the AJAX request same-origin'
	);

	const requestBody = new URLSearchParams( fetchCalls[ 0 ].options.body );
	assert.equal(
		requestBody.get( 'action' ),
		settings.action,
		'sends the expected AJAX action'
	);
	assert.equal(
		requestBody.get( 'nonce' ),
		settings.nonce,
		'sends the localized nonce'
	);
	assert.equal(
		requestBody.get( 'base_slug' ),
		'custom-login',
		'preserves the administrator-entered base path'
	);

	assert.equal(
		input.value,
		generatedSlug,
		'updates the input only after receiving a valid generated slug'
	);
	expect( document.activeElement ).toBe( button );
	assert.equal(
		liveRegion.getAttribute( 'role' ),
		'status',
		'announces successful generation as a status update'
	);
	assert.equal(
		paragraph.textContent,
		settings.successText,
		'uses the localized success message'
	);
	assert.equal(
		button.getAttribute( 'aria-disabled' ),
		null,
		're-enables the button after success'
	);
	assert.equal(
		spinner.classList.contains( 'is-active' ),
		false,
		'stops the spinner after success'
	);

	nextResponse = {
		ok: true,
		text: () => Promise.resolve( '' ),
	};

	clickGenerator();
	await flushPromises();

	assert.equal(
		liveRegion.getAttribute( 'role' ),
		'status',
		'keeps the existing live region when reporting an error'
	);
	assert.equal(
		paragraph.textContent,
		settings.invalidResponseText,
		'uses a safe message for an empty response'
	);
	assert.equal(
		button.getAttribute( 'aria-disabled' ),
		null,
		're-enables the button after a failed request'
	);
	assert.equal(
		spinner.classList.contains( 'is-active' ),
		false,
		'stops the spinner after a failed request'
	);
} );

test( 'sends the network context when generating network settings', async () => {
	settings.network = true;
	nextResponse = {
		ok: true,
		text: () => Promise.resolve( JSON.stringify( {
			success: true,
			data: { slug: `custom-login-${ 'b'.repeat( 32 ) }` },
		} ) ),
	};
	clickGenerator();
	await flushPromises();
	const requestBody = new URLSearchParams( fetchCalls[ fetchCalls.length - 1 ].options.body );
	expect( requestBody.get( 'network' ) ).toBe( '1' );
	delete settings.network;
} );
