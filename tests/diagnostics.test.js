'use strict';

const fs = require( 'node:fs' );
const path = require( 'node:path' );
const vm = require( 'node:vm' );

/**
 * Minimal classList implementation for diagnostics unit tests.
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
	toggle( value, force ) {
		if ( force ) {
			this.values.add( value );
		} else {
			this.values.delete( value );
		}
	}
}

/**
 * Minimal DOM element implementation for diagnostics unit tests.
 */
class FakeElement {
	constructor() {
		this.classList = new FakeClassList();
		this.disabled = false;
		this.hidden = false;
		this.checked = false;
		this.attributes = {};
		this.children = [];
		this.paragraph = null;
		this.tBodies = [ { replaceChildren: () => {}, appendChild: () => {} } ];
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
	className = '';
	textContent = '';
	querySelector( selector ) {
		return 'p' === selector ? this.paragraph : null;
	}
	appendChild( child ) {
		this.children.push( child );
		if ( 'P' === child.tagName ) {
			this.paragraph = child;
		}
	}
}

const elements = {};
[
	'pshl-health-scan',
	'pshl-health-spinner',
	'pshl-health-status',
	'pshl-health-results',
	'pshl-cache-scan',
	'pshl-cache-spinner',
	'pshl-cache-status',
	'pshl-cache-results',
	'pshl-exposure-scan',
	'pshl-exposure-cancel',
	'pshl-exposure-spinner',
	'pshl-exposure-status',
	'pshl-exposure-results',
	'pshl-exposure-rendered',
].forEach( ( id ) => {
	elements[ id ] = new FakeElement();
} );

const documentListeners = {};
const document = {
	getElementById( id ) {
		return elements[ id ] || null;
	},
	createElement( tagName ) {
		const element = new FakeElement();
		element.tagName = tagName.toUpperCase();
		return element;
	},
	addEventListener( name, callback ) {
		documentListeners[ name ] = callback;
	},
	body: { ownerDocument: null },
};
document.body.ownerDocument = document;

let nextResponse;
const source = fs.readFileSync(
	path.join( __dirname, '..', 'assets', 'js', 'diagnostics.js' ),
	'utf8'
);

vm.runInNewContext( source, {
	window: {
		playfulSparkleHideLoginDiagnostics: {
			ajaxUrl: 'https://example.test/wp-admin/admin-ajax.php',
			healthAction: 'health',
			healthNonce: 'health-nonce',
			exposureAction: 'exposure',
			exposureNonce: 'exposure-nonce',
			cacheAction: 'cache',
			cacheNonce: 'cache-nonce',
			runningText: 'Running',
			genericErrorText: 'Error',
			invalidText: 'Invalid',
			cancelText: 'Cancelled',
			emptyText: 'Empty',
		},
	},
	document,
	fetch: () => Promise.resolve( nextResponse ),
	FormData,
} );

test( 'diagnostics script initializes without framework dependencies', () => {
	expect( elements[ 'pshl-health-scan' ] ).toBeTruthy();
	expect( elements[ 'pshl-health-scan' ].disabled ).toBe( false );
} );

test( 'diagnostic notices announce errors assertively and other results politely', async () => {
	nextResponse = {
		ok: true,
		text: () =>
			Promise.resolve(
				JSON.stringify( {
					success: false,
					data: { message: 'The check failed.' },
				} )
			),
	};
	documentListeners.click( {
		target: {
			closest: ( selector ) =>
				'#pshl-health-scan' === selector
					? elements[ selector.slice( 1 ) ]
					: null,
		},
	} );
	await new Promise( ( resolve ) => setTimeout( resolve, 0 ) );

	const notice = elements[ 'pshl-health-status' ];
	expect( notice.getAttribute( 'role' ) ).toBe( 'alert' );
	expect( notice.getAttribute( 'aria-live' ) ).toBe( 'assertive' );
	expect( notice.paragraph.textContent ).toBe( 'The check failed.' );

	nextResponse = {
		ok: true,
		text: () =>
			Promise.resolve(
				JSON.stringify( { success: true, data: { results: [] } } )
			),
	};
	documentListeners.click( {
		target: {
			closest: ( selector ) =>
				'#pshl-health-scan' === selector
					? elements[ selector.slice( 1 ) ]
					: null,
		},
	} );
	await new Promise( ( resolve ) => setTimeout( resolve, 0 ) );

	expect( notice.getAttribute( 'role' ) ).toBe( 'status' );
	expect( notice.getAttribute( 'aria-live' ) ).toBe( 'polite' );
} );
