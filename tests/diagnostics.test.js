'use strict';

const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const vm = require( 'node:vm' );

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
		force ? this.values.add( value ) : this.values.delete( value );
	}
}

class FakeElement {
	constructor() {
		this.classList = new FakeClassList();
		this.disabled = false;
		this.hidden = false;
		this.checked = false;
		this.attributes = {};
		this.children = [];
		this.tBodies = [ { replaceChildren: () => {}, appendChild: () => {} } ];
	}
	setAttribute( name, value ) {
		this.attributes[ name ] = String( value );
	}
	removeAttribute( name ) {
		delete this.attributes[ name ];
	}
	className = '';
	textContent = '';
	querySelector() {
		return { textContent: '' };
	}
	appendChild( child ) {
		this.children.push( child );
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

const document = {
	getElementById( id ) {
		return elements[ id ] || null;
	},
	createElement() {
		return new FakeElement();
	},
	addEventListener() {},
	body: { ownerDocument: null },
};
document.body.ownerDocument = document;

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
	fetch: () => Promise.resolve(),
	FormData,
} );

test( 'diagnostics script initializes without framework dependencies', () => {
	assert.ok( elements[ 'pshl-health-scan' ] );
	assert.equal( elements[ 'pshl-health-scan' ].disabled, false );
} );

test( 'exposure scan uses a single async loop and clears controller state', () => {
	assert.match( source, /while \( ! exposureCancelled \)/ );
	assert.match( source, /exposureController = null/ );
	assert.match( source, /createDocumentFragment/ );
	assert.doesNotMatch( source, /await next\(\)/ );
} );
