'use strict';

const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { spawnSync } = require( 'node:child_process' );

const root = path.resolve( __dirname, '..' );
const excludedDirectories = new Set( [
	'.git',
	'.phpunit.cache',
	'dist',
	'node_modules',
	'vendor',
] );

/**
 * Recursively collect maintained PHP source files for syntax validation.
 *
 * @param {string} directory Directory to inspect.
 * @return {string[]} Absolute PHP file paths.
 */
function findPhpFiles( directory ) {
	const files = [];

	for ( const entry of fs.readdirSync( directory, {
		withFileTypes: true,
	} ) ) {
		if ( entry.isDirectory() && ! excludedDirectories.has( entry.name ) ) {
			files.push( ...findPhpFiles( path.join( directory, entry.name ) ) );
		} else if ( entry.isFile() && entry.name.endsWith( '.php' ) ) {
			files.push( path.join( directory, entry.name ) );
		}
	}

	return files;
}

const phpFiles = findPhpFiles( root ).sort();
let failed = false;

for ( const file of phpFiles ) {
	const result = spawnSync( 'php', [ '-l', file ], {
		cwd: root,
		encoding: 'utf8',
	} );

	if ( result.status !== 0 ) {
		failed = true;
		process.stderr.write( result.stdout || result.stderr || '' );
	}
}

if ( failed ) {
	process.stderr.write( 'PHP syntax validation failed.\n' );
	process.exitCode = 1;
} else {
	process.stdout.write(
		`PHP syntax validation passed (${ phpFiles.length } files).\n`
	);
}
