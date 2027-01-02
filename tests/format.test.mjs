/**
 * Numbers and commands as the page says them (js/components/format.js). No
 * dependency: npm run test:js.
 */
import assert from 'node:assert/strict';
import { test } from 'node:test';

import { bytes, copies, toCopy } from '../js/components/format.js';

test( 'a size: one decimal, and none when it is round', () => {
	assert.equal( bytes( 256 * 1048576 ), '256 MB' );
	assert.equal( bytes( 101172480 ), '96.5 MB' );
	assert.equal( bytes( 10 * 1048576 ), '10 MB' );
	assert.equal( bytes( 2 * 1073741824 ), '2 GB' );
	assert.equal( bytes( 2048 ), '2 KB' );
	assert.equal( bytes( 0 ), '0 B' );
} );

test( 'copies, not pages: a page can have more than one', () => {
	assert.equal( copies( 1 ), '1 copy' );
	assert.equal( copies( 4127 ), '4,127 copies' );
} );

test( 'a command to complete is copied up to what is missing', () => {
	assert.equal(
		toCopy( 'sudo cipi cache blog exclude add <path>' ),
		'sudo cipi cache blog exclude add '
	);
	assert.equal(
		toCopy( 'sudo cipi cache blog off' ),
		'sudo cipi cache blog off'
	);
} );
