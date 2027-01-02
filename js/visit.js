/**
 * Asks for a page as a new visitor does, and puts into words how the page
 * cache answered. No DOM and no WordPress in here: the card (CheckPage.js) shows
 * what these return, and tests/visit.test.mjs runs them with Node alone.
 *
 * The browser asks, not the server: from where the visitors are, through what
 * is in front of the site, without this person's cookies — signed in, every
 * page is a BYPASS. fetch() cannot see Set-Cookie, nor a redirect it follows:
 * where that matters, the words say so.
 */

/** What a page answers with when Cipi keeps it (fastcgi_cache_valid): anything else is made every time. */
const KEPT = [ 200, 301, 404 ];

const BEDROCK = {
	href: 'https://github.com/cipi-sh/cache-wp#bedrock-and-radicle',
	label: 'How to leave out Acorn’s session',
};

/** How long the page has to answer, in milliseconds. */
export const TIMEOUT = 30000;

/**
 * The address to ask for: a path, or a URL of this site. The same rules as
 * Purge a path on a multisite: a site in a folder has the pages under it.
 *
 * @param {string} typed
 * @param {string} home  the home page of this site
 * @return {{url: string}|{error: string}} the address, or why not
 */
export function addressOf( typed, home ) {
	const text = typed.trim();
	if ( ! /^(\/|https?:\/\/)/i.test( text ) ) {
		return {
			error: `Not a page: ${
				text || 'nothing typed'
			}. Type a path (/hello-world/) or a URL of this site.`,
		};
	}
	if ( /[*\s]/.test( text ) ) {
		return {
			error: 'One page at a time: an address without * and without spaces.',
		};
	}
	if ( ! URL.canParse( text, home ) ) {
		return { error: `Not an address: ${ text }.` };
	}
	const site = new URL( home );
	const base = site.pathname.replace( /\/*$/, '/' );
	const url = new URL( text, site );
	if (
		url.host !== site.host ||
		url.username ||
		url.password ||
		! `${ url.pathname }/`.startsWith( base )
	) {
		return {
			error: `Not a page of this site: ${ text }. Its pages are under ${ home }.`,
		};
	}
	url.protocol = site.protocol;
	url.hash = '';
	return { url: url.href };
}

/**
 * The same question from a terminal. In quotes: ? and & mean something to a shell.
 *
 * @param {string} url
 * @return {string} the command
 */
export const commandFor = ( url ) =>
	`curl -s -o /dev/null -D - '${ url.replace( /'/g, '%27' ) }'`;

/**
 * Asks once, and keeps what the answer says about the cache.
 *
 * @param {string}       url
 * @param {typeof fetch} request fetch, or its stand-in in the tests
 * @return {Promise<Object>} the answer
 */
async function visit( url, request ) {
	const response = await request( url, {
		credentials: 'omit',
		cache: 'no-store',
		headers: { Accept: 'text/html,application/xhtml+xml,*/*;q=0.8' },
		signal: AbortSignal.timeout( TIMEOUT ),
	} );
	// To its end: nginx keeps a page once it has all of it.
	await response.arrayBuffer();
	const header = ( name ) => ( response.headers.get( name ) || '' ).trim();
	return {
		http: response.status,
		url: response.url || url,
		redirected: response.redirected,
		cache: header( 'X-Cache-Status' ).toUpperCase(),
		skip: header( 'X-Cache-Skip' ).toLowerCase(),
		plugin: header( 'X-Cipi-Cache' ),
		control: header( 'Cache-Control' ).toLowerCase(),
		expires: header( 'Expires' ),
		vary: header( 'Vary' ),
		age: header( 'Age' ),
		cdn: header( 'CF-Cache-Status' ).toUpperCase(),
	};
}

/**
 * Asks for the page, and once more when the first answer settles nothing: a
 * MISS is normal for a page just purged, and it is the second that tells.
 *
 * @param {string}       url
 * @param {typeof fetch} request
 * @return {Promise<{answers: Object[]}|{failed: string}>} what came back; or `timeout`, `elsewhere`, `nothing`
 */
export async function ask( url, request ) {
	const answers = [];
	try {
		answers.push( await visit( url, request ) );
		if ( ! [ '', 'HIT', 'BYPASS' ].includes( answers[ 0 ].cache ) ) {
			answers.push( await visit( url, request ) );
		}
		return { answers };
	} catch ( error ) {
		if ( error.name === 'TimeoutError' ) {
			return { failed: 'timeout' };
		}
	}
	// A redirect to another site fails as no answer does: without following it, the two are told apart.
	try {
		const { type } = await request( url, {
			credentials: 'omit',
			cache: 'no-store',
			redirect: 'manual',
			signal: AbortSignal.timeout( TIMEOUT ),
		} );
		return { failed: type === 'opaqueredirect' ? 'elsewhere' : 'nothing' };
	} catch {
		return { failed: 'nothing' };
	}
}

/**
 * Why nginx did not keep a page it was free to keep, as it reads the headers
 * of the answer: [ the reason, what to do ].
 *
 * @param {Object} answer
 * @return {Array} two sentences, and a link at times
 */
function notKept( answer ) {
	const { http, plugin, control, expires, vary } = answer;
	if ( http >= 500 ) {
		return [
			`PHP answers with an error (${ http }), and Cipi does not keep errors.`,
			'Look at the log of PHP: the cache is not the problem here.',
		];
	}
	if ( http === 401 || http === 403 ) {
		return [
			`The site refuses this visitor (${ http }), and Cipi does not keep a refusal.`,
			'Look for a firewall or a plugin that closes the page, or blocks this browser.',
		];
	}
	if ( http === 404 && control ) {
		// WordPress sends its no-cache headers with a 404 of its own.
		return [
			'There is no such page (404), and WordPress asks not to keep that answer.',
			'Look at the address.',
		];
	}
	if ( ! KEPT.includes( http ) ) {
		return [
			`The page answers ${ http }, and Cipi keeps only 200, 301 and 404.`,
			'',
		];
	}
	if ( plugin.includes( '(settings)' ) ) {
		return [
			'It is one of the pages in Settings, “Never cache these pages”.',
			'To have it cached, take its line away there.',
		];
	}
	if ( plugin ) {
		return [
			'A plugin or the theme defines DONOTCACHEPAGE on it.',
			'It is right for a cart or a form with a one-time token. If every page says so, look for the plugin that does it.',
		];
	}
	// s-maxage counts before max-age, as in nginx.
	const age = ( /s-maxage=(\d+)/.exec( control ) ||
		/max-age=(\d+)/.exec( control ) )?.[ 1 ];
	if ( /(^|[\s,])(private|no-cache|no-store)\b/.test( control ) ) {
		return [
			`The page itself asks not to be kept: Cache-Control: ${ control }.`,
			'A plugin, the theme or a session sends it. On Sage, Bedrock and Radicle, Acorn’s session can, on every page.',
			BEDROCK,
		];
	}
	if ( Number( age ) === 0 ) {
		return [
			`The page says that it expires at once: Cache-Control: ${ control }.`,
			'A plugin or the theme sends that header.',
		];
	}
	if ( expires && ! age && ! ( Date.parse( expires ) > Date.now() ) ) {
		return [
			`The page says that it has already expired: Expires: ${ expires }.`,
			'A plugin or the theme sends that header.',
		];
	}
	if ( vary === '*' ) {
		return [
			'The page says that each visitor gets a different one: Vary: *.',
			'A plugin or the theme sends that header.',
		];
	}
	return [
		'Nothing this browser can read says why. Most often the page sets a cookie, and a browser does not show that to a page like this one.',
		'Run the command below, and look for Set-Cookie. On Sage, Bedrock and Radicle it can be Acorn’s session, on every page.',
		BEDROCK,
	];
}

/**
 * What each word of X-Cache-Skip means for this page: [ title, why, what to do, a command ].
 *
 * @param {string} app
 * @return {Object} by word
 */
const skipped = ( app ) => ( {
	uri: [
		'Never cached, on any site',
		'It is an address of wp-admin, the login page, the REST API or WordPress’s cron.',
		'There is nothing to change.',
	],
	exclude: [
		'Kept out by a path of this site',
		'One of the paths of this site never cached, listed in Server, takes in this address.',
		'To have it cached, take that path away, on the server:',
		`sudo cipi cache ${ app } exclude remove <path>`,
	],
	args: [
		'Not cached, for its query string',
		'What follows the ? can change the page: a search, a filter, a language. Only links with nothing but tracking parameters, with plain values, are cached.',
		'If a parameter is only there to track, and PHP does not read it, name it on the server:',
		`sudo cipi cache ${ app } params add <name>`,
	],
	cookie: [
		'Not cached, for a cookie',
		'This check sends no cookie, so something in front of the site adds one that Cipi takes for a login, a cart or a session.',
		'Look at the proxy or the firewall in front of the site.',
	],
	auth: [
		'Not cached, for a password or a token',
		'This check sends neither, so something in front of the site adds an Authorization header.',
		'Look at the proxy or the firewall in front of the site.',
	],
} );

// An answer with nothing about the page cache in it.
function silent( answer, state ) {
	const { http, cdn, age } = answer;
	if ( http === 401 ) {
		return [
			'The site asks for a password',
			'This check has none. Whoever types it sends it with every page, and Cipi then answers from PHP, always.',
			'For the pages to be cached, the password has to go.',
		];
	}
	if ( http >= 500 ) {
		return [
			`The site answers ${ http }`,
			'It is an error, or the app is suspended in Cipi: then nginx says 503 to everyone.',
			'Look at the app in Cipi first, then at the log of PHP.',
		];
	}
	if ( http === 403 ) {
		return [
			'The site refuses this visitor (403)',
			'The page cache was not asked: nginx, or a firewall in front of it, said no first.',
			'Look for a rule that blocks this address or this browser.',
		];
	}
	if ( cdn || age ) {
		return [
			'A CDN or a proxy answered',
			'It is in front of the site, and says nothing of Cipi’s page cache.',
			'What it keeps is set there. Purging in WordPress does not empty it.',
		];
	}
	return [
		'The answer does not name the page cache',
		state === 'on'
			? 'For Cipi it is on, so something else answered: a CDN or a proxy in front of the site, or nginx with a file (an image, a style sheet).'
			: 'It is off, or the site is not on Cipi, or something in front of it answered.',
		state === 'on'
			? 'If the cache was turned on or off a moment ago, load this page again.'
			: 'On the server, sudo cipi cache says how it is set up.',
	];
}

/**
 * The answer on the card once its page was purged. "Cached" is no longer true
 * then: it says what came of the purge. One that failed changed nothing, and
 * nor does one for a page that is not the one on the card any more.
 *
 * @param {Object|null}                     now    the answer on the card
 * @param {string}                          page   the page that was purged
 * @param {{purged: boolean, row?: Object}} result `row`: its line of the log (Admin::logRows())
 * @return {Object|null} the answer to show; `purged` when it is about the purge
 */
export function answerAfterPurge( now, page, { purged, row } ) {
	if ( ! purged || now?.purge !== page ) {
		return now;
	}
	const { pathname } = new URL( page );
	const say = ( status, title, why ) => ( {
		status,
		title,
		why,
		purged: true,
	} );
	if ( row?.nothing ) {
		return say(
			'info',
			'Nothing to purge',
			`${ pathname } was no longer in the cache. The next visitor gets a new copy.`
		);
	}
	if ( row?.tone !== 'success' ) {
		return say(
			'info',
			'Cipi did not say what it purged',
			`It answered without an error. To see how ${ pathname } stands, check it again.`
		);
	}
	return say(
		'success',
		'Purged',
		`The next visitor of ${ pathname } gets a new copy.`
	);
}

// An address as the card names it: the path, on the site it asked.
function named( address, asked ) {
	const { origin, pathname, search, href } = new URL( address );
	return origin === new URL( asked ).origin ? pathname + search : href;
}

// The page that answered, when it is not the one asked for.
function moved( answer, asked ) {
	if ( ! answer.redirected ) {
		return '';
	}
	return `This address leads to ${ named( answer.url, asked ) }, and that is the page that answered. Whether the redirect itself is cached, this check cannot see.`;
}

const FAILED = {
	timeout: [
		'No answer in 30 seconds',
		'The page takes too long, for a visitor too.',
		'Look at the log of PHP.',
	],
	elsewhere: [
		'This address leads where this check cannot follow',
		'To another site, most often, or to a redirect that never ends.',
		'The command below shows where it goes: Location.',
	],
	nothing: [
		'The page could not be asked for',
		'The connection is down, the site did not answer, or the browser or an extension stopped the request.',
		'Try again, or use the command below.',
	],
};

/**
 * What ask() brought back, in words.
 *
 * @param {{answers?: Object[], failed?: string}} result
 * @param {Object}                                about
 * @param {string}                                about.url   the address asked for
 * @param {string}                                about.app   the Cipi app, for the commands
 * @param {string}                                about.state the page cache, as Status::summary() has it
 * @return {Object} status (of a Notice), title, moved, why, todo, command, link, `url`: the page that answered, `purge`: the page to purge, when that is what to do, and `said`: that page and its headers
 */
export function explain( { answers, failed }, { url, app, state } ) {
	const say = ( status, [ title, why = '', todo = '', command ], rest ) => ( {
		status,
		title,
		why,
		todo,
		command,
		url,
		moved: '',
		said: named( url, url ),
		...rest,
	} );
	if ( failed ) {
		return say( 'error', FAILED[ failed ] );
	}
	const last = answers[ answers.length - 1 ];
	const rest = {
		url: last.url,
		moved: moved( last, url ),
		said: `${ named( last.url, url ) } · ${
			last.cache
				? `X-Cache-Status: ${ answers
						.map( ( { cache } ) => cache || 'none' )
						.join( ', then ' ) }${
						last.skip ? ` · X-Cache-Skip: ${ last.skip }` : ''
					} · HTTP ${ last.http }`
				: `HTTP ${ last.http }, no X-Cache-Status`
		}`,
	};
	if ( last.cache === '' ) {
		return say( 'warning', silent( last, state ), rest );
	}
	// What a CDN keeps has the headers of the moment it was copied, whatever they say.
	if ( last.cdn === 'HIT' || Number( last.age ) > 0 ) {
		return say(
			'warning',
			[
				'A CDN or a proxy answered with its own copy',
				'What it says of Cipi’s page cache is from when it made that copy.',
				'Purging in WordPress does not empty it.',
			],
			rest
		);
	}
	switch ( last.cache ) {
		case 'HIT':
		case 'REVALIDATED': {
			const why = {
				1: 'nginx answers with the copy it keeps, and PHP does not run.',
				2:
					answers[ 0 ].cache === 'MISS'
						? 'It was not in the cache at the first visit, and it was at the second. That is how it goes after a purge.'
						: 'The copy had expired. The first visit had it made again, and the second got the new one.',
			}[ answers.length ];
			if ( last.http === 404 ) {
				return say(
					'warning',
					[
						'Cached, but there is no such page (404)',
						why,
						'Look at the address.',
					],
					rest
				);
			}
			if ( answers.length > 1 ) {
				// Made a moment ago, by this check: there is no old version to purge.
				return say( 'success', [ 'Cached', why ], rest );
			}
			return say(
				'success',
				[ 'Cached', why, 'If visitors see an old version, purge it.' ],
				{ ...rest, purge: last.url }
			);
		}
		case 'BYPASS': {
			const known = skipped( app );
			return say(
				'info',
				Object.hasOwn( known, last.skip )
					? known[ last.skip ]
					: [
							'Not cached, for a rule',
							'The answer does not say which. Cipi says it from 6.0.5, unless something in front of the site takes X-Cache-Skip away.',
							'On an older Cipi, update it, on the server:',
							'sudo cipi self-update',
						],
				rest
			);
		}
		case 'STALE':
		case 'UPDATING':
			return say(
				'warning',
				[
					'An old copy, for now',
					'Its time is over: visitors get it while PHP makes the page again.',
					'Check again in a minute. If it is still so, PHP answers with an error, or the page now asks not to be kept: purge it, and check once more.',
				],
				{ ...rest, purge: last.url }
			);
		case 'MISS':
		case 'EXPIRED': {
			const [ why, todo, link ] = notKept( last );
			return say(
				last.http >= 500 ? 'error' : 'warning',
				[
					'Not cached',
					`PHP made the page both times. ${ why }`,
					todo,
				],
				{ ...rest, link }
			);
		}
		default:
			return say(
				'warning',
				[
					`The page cache answered ${ last.cache }`,
					'This check does not know that word.',
				],
				rest
			);
	}
}
