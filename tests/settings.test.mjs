/**
 * The settings between the form and the server (js/settings.js). No
 * dependency: npm run test:js.
 */
import assert from 'node:assert/strict';
import { test } from 'node:test';

import {
	afterSave,
	byReason,
	idleTitle,
	lostTitle,
	same,
	toFields,
	toSettings,
} from '../js/settings.js';

const stored = {
	enabled: true,
	mode: 'smart',
	always: [ '/shop/', '/events/*' ],
	never: [ '/quote/' ],
	site_wide: { menus: true, widgets: false },
};

test( 'the form, sent back untouched, is what is stored', () => {
	assert.equal( toFields( stored ).always, '/shop/\n/events/*' );
	assert.ok( same( toSettings( toFields( stored ) ), stored ) );
} );

test( 'an empty line and the spaces around a page are not a change', () => {
	const fields = {
		...toFields( stored ),
		always: ' /shop/ \r\n\n/events/*\n',
	};
	assert.ok( same( toSettings( fields ), stored ) );
} );

test( 'saved: the form shows what the server kept', () => {
	const sent = { ...toFields( stored ), always: '/shop\nnot a page' };
	const form = afterSave( sent, sent, { ...stored, always: [ '/shop' ] } );
	assert.equal( form.always, '/shop' );
	assert.ok( same( toSettings( form ), { ...stored, always: [ '/shop' ] } ) );
} );

test( 'what was changed while it saved stays, to be saved next', () => {
	const sent = { ...toFields( stored ), always: '/a/' };
	const now = { ...sent, always: '/a/\n/b/', mode: 'all' };
	const form = afterSave( now, sent, { ...stored, always: [ '/a/' ] } );
	assert.equal( form.always, '/a/\n/b/' );
	assert.equal( form.mode, 'all' );
	assert.equal( form.enabled, true );
} );

test( 'lines with one reason go together, in the order they came', () => {
	assert.deepEqual(
		byReason( [
			{ line: 'shop', why: 'not a path' },
			{ line: '/a/', why: 'too many' },
			{ line: 'blog', why: 'not a path' },
		] ),
		[
			{ why: 'not a path', lines: [ 'shop', 'blog' ] },
			{ why: 'too many', lines: [ '/a/' ] },
		]
	);
	assert.deepEqual( byReason( [] ), [] );
} );

test( 'the lines of each box that a save did not keep, in one title', () => {
	const line = { line: 'x', why: 'y' };
	assert.equal(
		lostTitle( { always: [ line, line ], never: [] } ),
		'Settings saved, but for 2 lines of “Also purge, every time”'
	);
	assert.equal(
		lostTitle( { always: [ line, line ], never: [ line ] } ),
		'Settings saved, but for 2 lines of “Also purge, every time” and 1 line of “Never cache these pages”'
	);
	assert.equal(
		idleTitle( 'never', [ line ] ),
		'1 line of “Never cache these pages” is saved, but of no page of this site'
	);
	assert.equal(
		idleTitle( 'always', [ line, line ] ),
		'2 lines of “Also purge, every time” are saved, but never purged on this site'
	);
} );
