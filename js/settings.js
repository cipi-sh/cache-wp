/**
 * The settings as the form has them, and as they are stored: "Also purge" is
 * the text of its box in one, a list of pages in the other. Nothing of
 * WordPress here, so it is tested on its own (tests/settings.test.mjs).
 */

const linesOf = ( text ) =>
	text
		.split( /\r?\n/ )
		.map( ( line ) => line.trim() )
		.filter( Boolean );

export const same = ( a, b ) => JSON.stringify( a ) === JSON.stringify( b );

/**
 * @param {Object} stored { enabled, mode, always, site_wide }
 * @return {Object} the same, for the form
 */
export const toFields = ( stored ) => ( {
	...stored,
	always: stored.always.join( '\n' ),
} );

/**
 * @param {Object} fields
 * @return {Object} what is sent to be stored
 */
export const toSettings = ( fields ) => ( {
	enabled: fields.enabled,
	mode: fields.mode,
	always: linesOf( fields.always ),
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
