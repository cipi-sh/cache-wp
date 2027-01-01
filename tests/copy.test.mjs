/**
 * Whether a command was copied (js/copy.js). No dependency: npm run test:js.
 */
import assert from 'node:assert/strict';
import { test } from 'node:test';

import { copyText } from '../js/copy.js';

// A page whose browser takes the text, or refuses it, in each of the two ways.
const page = ( { clipboard, command } ) => {
	const did = [];
	const box = {
		style: {},
		select: () => did.push( `select ${ box.value }` ),
		remove: () => did.push( 'remove' ),
	};
	return {
		did,
		defaultView: { navigator: { clipboard } },
		activeElement: { focus: () => did.push( 'focus' ) },
		createElement: () => box,
		body: { append: () => did.push( 'append' ) },
		execCommand: () => command,
	};
};
const takes = { writeText: async () => {} };
const refuses = { writeText: () => Promise.reject( new Error( 'no' ) ) };

test( 'the clipboard takes it: copied, and nothing else is done', async () => {
	const doc = page( { clipboard: takes, command: false } );
	assert.equal( await copyText( 'x', doc ), true );
	assert.deepEqual( doc.did, [] );
} );

test( 'no clipboard, or one that refuses: the older way, and its answer', async () => {
	for ( const clipboard of [ undefined, refuses ] ) {
		for ( const command of [ true, false ] ) {
			const doc = page( { clipboard, command } );
			assert.equal( await copyText( 'x', doc ), command );
			assert.deepEqual( doc.did, [
				'append',
				'select x',
				'remove',
				'focus',
			] );
		}
	}
} );
