/**
 * The settings as the form has them, and as they are stored: "Also purge" and
 * "Never cache these pages" are the text of a box in one, a list of pages in
 * the other. Nothing of
 * WordPress here, so it is tested on its own (tests/settings.test.mjs).
 */

const linesOf = ( text ) =>
	text
		.split( /\r?\n/ )
		.map( ( line ) => line.trim() )
		.filter( Boolean );

/**
 * The two boxes of pages, one for each line: what each is called, where the
 * answer to a save has the lines it did not keep and those saved that are of no
 * use on this site, and what is said of these.
 */
export const LISTS = {
	always: {
		name: '“Also purge, every time”',
		lostIn: 'cipi_cache_not_saved',
		idleIn: 'cipi_cache_never_purged',
		idle: 'never purged on this site',
	},
	never: {
		name: '“Never cache these pages”',
		lostIn: 'cipi_cache_never_not_saved',
		idleIn: 'cipi_cache_never_elsewhere',
		idle: 'of no page of this site',
	},
};

export const same = ( a, b ) => JSON.stringify( a ) === JSON.stringify( b );

/**
 * @param {Object} stored { enabled, mode, always, never, site_wide }
 * @return {Object} the same, for the form
 */
export const toFields = ( stored ) => ( {
	...stored,
	always: stored.always.join( '\n' ),
	never: stored.never.join( '\n' ),
} );

/**
 * @param {Object} fields
 * @return {Object} what is sent to be stored
 */
export const toSettings = ( fields ) => ( {
	enabled: fields.enabled,
	mode: fields.mode,
	always: linesOf( fields.always ),
	never: linesOf( fields.never ),
	site_wide: fields.site_wide,
} );

/**
 * The form once a save is over: each field as it was stored, but for what was
 * changed meanwhile, which stays to be saved next.
 *
 * @param {Object} now    the form as it is
 * @param {Object} sent   the form as it was when it was sent
 * @param {Object} stored the settings as the server kept them
 * @return {Object} the form
 */
export function afterSave( now, sent, stored ) {
	const kept = toFields( stored );
	return Object.fromEntries(
		Object.keys( now ).map( ( key ) => [
			key,
			now[ key ] === sent[ key ] ? kept[ key ] : now[ key ],
		] )
	);
}

/**
 * The lines with one reason together, in the order they came: thirty lines
 * pasted in one go mostly fail alike.
 *
 * @param {Array} lines { line, why } each
 * @return {Array} { why, lines } each
 */
export function byReason( lines ) {
	const groups = new Map();
	lines.forEach( ( { line, why } ) =>
		groups.set( why, [ ...( groups.get( why ) || [] ), line ] )
	);
	return [ ...groups ].map( ( [ why, of ] ) => ( { why, lines: of } ) );
}

const counted = ( list, { length } ) =>
	`${ length } ${ length === 1 ? 'line' : 'lines' } of ${ LISTS[ list ].name }`;

/**
 * @param {Object} lost by list, the lines a save did not keep
 * @return {string} the title of what is said of them
 */
export const lostTitle = ( lost ) =>
	`Settings saved, but for ${ Object.keys( LISTS )
		.filter( ( list ) => lost[ list ]?.length > 0 )
		.map( ( list ) => counted( list, lost[ list ] ) )
		.join( ' and ' ) }`;

/**
 * @param {string} list  always, or never
 * @param {Array}  lines saved, and of no use on this site
 * @return {string} the title of what is said of them
 */
export const idleTitle = ( list, lines ) =>
	`${ counted( list, lines ) } ${
		lines.length === 1 ? 'is' : 'are'
	} saved, but ${ LISTS[ list ].idle }`;
