/**
 * Answers that come while something else has happened (js/answers.js). No
 * dependency: npm run test:js.
 */
import assert from 'node:assert/strict';
import { test } from 'node:test';

import { afterPurge, checks, messages } from '../js/answers.js';

// WordPress's notices, as its store keeps them: removeAllNotices() is for one type.
const notices = () => {
	let all = [];
	const store = {
		createNotice: ( status, text, { type = 'default' } = {} ) =>
			all.push( { text, type } ),
		removeAllNotices: ( type = 'default' ) => {
			all = all.filter( ( notice ) => notice.type !== type );
		},
	};
	return { ...messages( store ), shown: () => all.map( ( n ) => n.text ) };
};

test( 'a save that went through leaves the error of a purge where it is', () => {
	const { say, clear, shown } = notices();
	clear(); // Save changes.
	clear(); // Purge every page, before the save is answered.
	say( 'error', 'The cache could not be purged.' );
	say( 'success', 'Settings saved.', { type: 'snackbar' } );
	assert.deepEqual( shown(), [
		'The cache could not be purged.',
		'Settings saved.',
	] );
} );

test( 'a message that goes by gives its place to the next one', () => {
	const { say, shown } = notices();
	say( 'success', '1 page purged.', { type: 'snackbar' } );
	say( 'success', 'Settings saved.', { type: 'snackbar' } );
	assert.deepEqual( shown(), [ 'Settings saved.' ] );
	say( 'error', 'No.' );
	assert.deepEqual( shown(), [ 'No.' ] );
} );

test( 'what is asked next clears every message', () => {
	const { say, clear, shown } = notices();
	say( 'error', 'No.' );
	say( 'success', 'Settings saved.', { type: 'snackbar' } );
	clear();
	assert.deepEqual( shown(), [] );
} );

test( 'a check asked before a purge was answered says how things were', () => {
	const { ask, purged } = checks();
	const holds = ask();
	assert.ok( holds() );
	purged();
	assert.ok( ! holds() );
	assert.ok( ask()(), 'one asked after it says how they are' );
} );

test( 'the field of a path, once its purge is over', () => {
	const sent = { text: '/a/', invalid: false };
	assert.deepEqual( afterPurge( sent, '/a/', { purged: true, refused: false } ), {
		text: '',
		invalid: false,
	} );
	assert.deepEqual(
		afterPurge( sent, '/a/', { purged: false, refused: true } ),
		{ text: '/a/', invalid: true }
	);
	const typed = { text: '/b/', invalid: false };
	for ( const purged of [ true, false ] ) {
		assert.equal(
			afterPurge( typed, '/a/', { purged, refused: ! purged } ),
			typed
		);
	}
} );
