/**
 * What the overview says of a page it asked for (js/visit.js), from the
 * headers nginx answers with. No dependency: npm run test:js.
 */
import assert from 'node:assert/strict';
import { test } from 'node:test';

import { addressOf, answerAfterPurge, ask, commandFor, explain } from '../js/visit.js';

const HOME = 'https://example.com/';
const PAGE = 'https://example.com/hello-world/';

// An answer, as fetch() gives it.
const answer = (
	headers = {},
	status = 200,
	url = PAGE,
	redirected = false
) => ( {
	status,
	url,
	redirected,
	type: 'basic',
	headers: new Headers( headers ),
	arrayBuffer: async () => new ArrayBuffer( 0 ),
} );

// fetch(), giving these answers one after the other; `asked` has what it was asked.
const giving = ( ...answers ) => {
	const asked = [];
	const request = async ( url, options ) => {
		asked.push( [ url, options ] );
		const next = answers[ asked.length - 1 ];
		if ( next instanceof Error ) {
			throw next;
		}
		return next;
	};
	return { request, asked };
};

const about = { url: PAGE, app: 'blog', state: 'on' };
const said = async ( answers, more = {} ) => {
	const { request, asked } = giving( ...answers );
	return {
		...explain( await ask( PAGE, request ), { ...about, ...more } ),
		times: asked.length,
	};
};
const status = ( value, more = {} ) => ( { 'X-Cache-Status': value, ...more } );
const twice = ( headers, http ) => [
	answer( headers, http ),
	answer( headers, http ),
];

test( 'an address of this site, and of no other', () => {
	const url = ( typed, home = HOME ) => addressOf( typed, home ).url;
	assert.equal( url( '/hello-world/' ), PAGE );
	assert.equal( url( ' https://example.com/hello-world/#top ' ), PAGE );
	assert.equal(
		url( 'http://EXAMPLE.com/hello-world/' ),
		PAGE,
		'the scheme of the site'
	);
	assert.equal( url( '/?color=red' ), 'https://example.com/?color=red' );
	for ( const typed of [
		'',
		'hello-world',
		'javascript:alert(1)',
		'//evil.example/',
		'/\\evil.example/',
		'https://evil.example/',
		'https://example.com.evil.example/',
		'https://example.com:8443/',
		'https://me:secret@example.com/',
		'https://',
		'/blog/*',
		'/a b/',
	] ) {
		assert.ok( addressOf( typed, HOME ).error, typed );
		assert.equal( url( typed ), undefined, typed );
	}
} );

test( 'a site in a folder of a network: the pages under it', () => {
	const home = 'https://example.com/shop/';
	const url = ( typed ) => addressOf( typed, home ).url;
	assert.equal( url( '/shop/x/' ), 'https://example.com/shop/x/' );
	assert.equal( url( '/shop' ), 'https://example.com/shop' );
	for ( const typed of [
		'/',
		'/x/',
		'/shopping/',
		'/shop/../x/',
		'/shop/%2e%2e/x/',
	] ) {
		assert.match(
			addressOf( typed, home ).error,
			/^Not a page of this site/
		);
	}
} );

test( 'the command: the address in quotes, whatever is in it', () => {
	assert.equal(
		commandFor( "https://example.com/it's/?a=1&b=2" ),
		"curl -s -o /dev/null -D - 'https://example.com/it%27s/?a=1&b=2'"
	);
} );

test( 'asked as a visitor does: no cookies, no copy of the browser, every time', async () => {
	const blocked = new TypeError( 'Failed to fetch' );
	for ( const [ times, ...answers ] of [
		[ 1, answer( status( 'HIT' ) ) ],
		[ 2, ...twice( status( 'MISS' ) ) ],
		[ 2, blocked, { type: 'opaqueredirect' } ],
		[ 3, answer( status( 'MISS' ) ), blocked, blocked ],
	] ) {
		const { request, asked } = giving( ...answers );
		await ask( PAGE, request );
		assert.equal( asked.length, times );
		for ( const [ url, options ] of asked ) {
			assert.equal( url, PAGE );
			assert.equal( options.credentials, 'omit' );
			assert.equal( options.cache, 'no-store' );
		}
	}
} );

test( 'every request has 30 seconds, its page included', async ( t ) => {
	const { signal } = new AbortController();
	const timeout = t.mock.method( AbortSignal, 'timeout', () => signal );
	const blocked = new TypeError( 'Failed to fetch' );
	const { request, asked } = giving(
		answer( status( 'MISS' ) ),
		blocked,
		blocked
	);
	await ask( PAGE, request );
	assert.deepEqual(
		timeout.mock.calls.map( ( call ) => call.arguments ),
		[ [ 30000 ], [ 30000 ], [ 30000 ] ]
	);
	for ( const [ , options ] of asked ) {
		assert.equal( options.signal, signal );
	}
	const late = Object.assign( new Error( 'x' ), { name: 'TimeoutError' } );
	const slow = {
		...answer( status( 'HIT' ) ),
		arrayBuffer: async () => {
			throw late;
		},
	};
	assert.match( ( await said( [ slow ] ) ).title, /30 seconds/ );
} );

test( 'each page is read to its end before the next request', async () => {
	const done = [];
	const read = ( n ) => ( {
		...answer( status( 'MISS' ) ),
		arrayBuffer: async () => done.push( `read ${ n }` ),
	} );
	const { request } = giving( read( 1 ), read( 2 ) );
	await ask( PAGE, ( ...args ) => {
		done.push( 'ask' );
		return request( ...args );
	} );
	assert.deepEqual( done, [ 'ask', 'read 1', 'ask', 'read 2' ] );
} );

test( 'HIT: cached, and asked once', async () => {
	const it = await said( [ answer( status( 'HIT' ) ) ] );
	assert.equal( it.status, 'success' );
	assert.equal( it.title, 'Cached' );
	assert.equal( it.times, 1 );
	assert.equal( it.said, '/hello-world/ · X-Cache-Status: HIT · HTTP 200' );
	assert.match( it.todo, /old version, purge it/ );
	assert.equal( it.purge, PAGE );
} );

test( 'MISS, then HIT: cached, and the first MISS is normal', async () => {
	const it = await said( [
		answer( status( 'MISS' ) ),
		answer( status( 'HIT' ) ),
	] );
	assert.equal( it.status, 'success' );
	assert.match( it.why, /not in the cache at the first visit/ );
	assert.equal(
		it.said,
		'/hello-world/ · X-Cache-Status: MISS, then HIT · HTTP 200'
	);
	assert.equal( it.purge, undefined, 'made a moment ago: nothing to purge' );
} );

test( 'HIT on a page that does not exist', async () => {
	const it = await said( [ answer( status( 'HIT' ), 404 ) ] );
	assert.equal( it.status, 'warning' );
	assert.equal( it.purge, undefined );
	assert.match( it.title, /404/ );
} );

test( 'HIT, in a copy a CDN keeps', async () => {
	for ( const more of [ { 'CF-Cache-Status': 'HIT' }, { Age: '120' } ] ) {
		assert.match(
			( await said( [ answer( status( 'HIT', more ) ) ] ) ).title,
			/CDN/
		);
		assert.match(
			( await said( twice( status( 'MISS', more ) ) ) ).title,
			/CDN/,
			'nor is its MISS of now'
		);
	}
	const it = await said( [
		answer( status( 'HIT', { 'CF-Cache-Status': 'DYNAMIC' } ) ),
	] );
	assert.equal(
		it.title,
		'Cached',
		'passed on by the CDN: the answer is of now'
	);
} );

test( 'MISS twice: why, as the answer says it', async () => {
	for ( const [ headers, http, why ] of [
		[ {}, 200, /sets a cookie/ ],
		[
			{
				'X-Cipi-Cache': 'not cached (DONOTCACHEPAGE)',
				'Cache-Control': 'no-store',
			},
			200,
			/DONOTCACHEPAGE/,
		],
		[
			{
				'X-Cipi-Cache': 'not cached (settings)',
				'Cache-Control': 'no-store',
			},
			200,
			/“Never cache these pages”/,
		],
		[
			{ 'Cache-Control': 'no-cache, private' },
			200,
			/Cache-Control: no-cache, private/,
		],
		[
			{ 'Cache-Control': 'max-age=0' },
			200,
			/at once: Cache-Control: max-age=0/,
		],
		[
			{ 'Cache-Control': 's-maxage=600, max-age=0' },
			200,
			/sets a cookie/,
		],
		[
			{ Expires: 'Wed, 11 Jan 1984 05:00:00 GMT' },
			200,
			/already expired/,
		],
		[ { Expires: '0' }, 200, /already expired/ ],
		[ { Vary: '*' }, 200, /Vary: \*/ ],
		[ {}, 403, /refuses this visitor \(403\)/ ],
		[ {}, 401, /refuses this visitor \(401\)/ ],
		[ { 'Cache-Control': 'no-store' }, 404, /no such page/ ],
		[ {}, 410, /only 200, 301 and 404/ ],
		[ {}, 500, /error \(500\)/ ],
	] ) {
		const it = await said( twice( status( 'MISS', headers ), http ) );
		assert.equal( it.title, 'Not cached' );
		assert.match( it.why, why );
		assert.equal( it.times, 2 );
		assert.equal( it.status, http === 500 ? 'error' : 'warning' );
	}
	assert.match(
		( await said( twice( status( 'MISS' ) ) ) ).link.href,
		/#bedrock-and-radicle$/
	);
	assert.equal(
		( await said( twice( status( 'EXPIRED' ) ) ) ).title,
		'Not cached'
	);
} );

test( 'BYPASS: each of the five reasons, and the command where there is one', async () => {
	for ( const [ skip, title, command ] of [
		[ 'auth', /password or a token/, undefined ],
		[ 'cookie', /for a cookie/, undefined ],
		[ 'uri', /on any site/, undefined ],
		[
			'exclude',
			/path of this site/,
			'sudo cipi cache blog exclude remove <path>',
		],
		[ 'args', /query string/, 'sudo cipi cache blog params add <name>' ],
	] ) {
		const it = await said( [
			answer( status( 'BYPASS', { 'X-Cache-Skip': skip } ) ),
		] );
		assert.match( it.title, title );
		assert.equal( it.command, command );
		assert.equal( it.times, 1 );
		assert.equal(
			it.said,
			`/hello-world/ · X-Cache-Status: BYPASS · X-Cache-Skip: ${ skip } · HTTP 200`
		);
	}
	for ( const headers of [ {}, { 'X-Cache-Skip': 'constructor' } ] ) {
		const it = await said( [ answer( status( 'BYPASS', headers ) ) ] );
		assert.equal( it.title, 'Not cached, for a rule' );
		assert.match( it.why, /does not say which/ );
		assert.match( it.todo, /^On an older Cipi/ );
		assert.equal( it.command, 'sudo cipi self-update' );
	}
} );

test( 'STALE: an old copy; and once only, a page made again', async () => {
	for ( const word of [ 'STALE', 'UPDATING' ] ) {
		const old = await said( twice( status( word ) ) );
		assert.equal( old.title, 'An old copy, for now' );
		assert.equal( old.purge, PAGE );
	}
	const it = await said( [
		answer( status( 'STALE' ) ),
		answer( status( 'HIT' ) ),
	] );
	assert.equal( it.title, 'Cached' );
	assert.match( it.why, /had expired/ );
	assert.equal( it.purge, undefined );
} );

test( 'after Purge this page the card says what came of it, not "Cached"', async () => {
	const cached = await said( [ answer( status( 'HIT' ) ) ] );
	const after = ( row, now = cached, purged = true ) =>
		answerAfterPurge( now, PAGE, { purged, row } );
	const done = after( { tone: 'success', nothing: false } );
	assert.equal( done.title, 'Purged' );
	assert.match( done.why, /next visitor of \/hello-world\/ gets a new copy/ );
	assert.equal( done.purge, undefined );
	assert.ok( done.purged );
	assert.equal(
		after( { tone: 'neutral', nothing: true } ).title,
		'Nothing to purge'
	);
	assert.match(
		after( { tone: 'neutral', nothing: false } ).title,
		/did not say/
	);
	const failed = { tone: 'error', nothing: false };
	assert.equal( after( failed, cached, false ), cached, 'it failed' );
	const other = { ...cached, purge: 'https://blog.example.com/other/' };
	const gone = { tone: 'success', nothing: false };
	assert.equal( after( gone, other ), other, 'another page is there now' );
	assert.equal( after( gone, null ), null, 'another one is being asked for' );
} );

test( 'a redirect: which page answered', async () => {
	const to = ( url, headers = status( 'HIT' ) ) =>
		said( [ answer( headers, 200, url, true ) ] );
	assert.match(
		( await to( 'https://example.com/it/' ) ).moved,
		/leads to \/it\/, /
	);
	assert.match(
		( await to( 'https://www.example.com/', {} ) ).moved,
		/leads to https:\/\/www\.example\.com\/, /
	);
	assert.equal( ( await said( [ answer( status( 'HIT' ) ) ] ) ).moved, '' );
	assert.equal(
		( await to( 'https://example.com/it/' ) ).url,
		'https://example.com/it/',
		'the command asks for that page'
	);
	assert.match(
		( await to( 'https://example.com/it/?a=1' ) ).said,
		/^\/it\/\?a=1 · /
	);
} );

test( 'no X-Cache-Status: what answered instead', async () => {
	const none = async ( http, headers, state ) =>
		await said( [ answer( headers, http ) ], { state } );
	assert.match( ( await none( 401 ) ).title, /password/ );
	assert.match( ( await none( 403 ) ).title, /403/ );
	assert.match( ( await none( 503 ) ).why, /suspended/ );
	assert.match(
		( await none( 200, { 'CF-Cache-Status': 'HIT' } ) ).title,
		/CDN/
	);
	assert.match( ( await none( 200, {}, 'on' ) ).why, /^For Cipi it is on/ );
	assert.match( ( await none( 200, {}, 'unknown' ) ).why, /not on Cipi/ );
	assert.equal(
		( await none( 200 ) ).said,
		'/hello-world/ · HTTP 200, no X-Cache-Status'
	);
} );

test( 'a word nobody taught it', async () => {
	assert.equal(
		( await said( twice( status( 'SCARCE' ) ) ) ).title,
		'The page cache answered SCARCE'
	);
} );

test( 'no answer: too long, another site, nothing', async () => {
	const late = Object.assign( new Error( 'x' ), { name: 'TimeoutError' } );
	assert.match( ( await said( [ late ] ) ).title, /30 seconds/ );
	assert.equal( ( await said( [ late ] ) ).said, '/hello-world/' );
	const blocked = new TypeError( 'Failed to fetch' );
	assert.match(
		( await said( [ blocked, { type: 'opaqueredirect' } ] ) ).title,
		/cannot follow/
	);
	assert.match(
		( await said( [ blocked, blocked ] ) ).title,
		/could not be asked/
	);
	assert.match(
		( await said( [ answer( status( 'MISS' ) ), blocked, blocked ] ) )
			.title,
		/could not be asked/
	);
} );
