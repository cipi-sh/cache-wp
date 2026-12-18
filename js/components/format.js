/**
 * Numbers and times as the page says them.
 */

/**
 * 241172480 → "230.0 MB", as Status::bytes() on the server.
 *
 * @param {number} value
 * @return {string} the size in words
 */
export function bytes( value ) {
	if ( value >= 1073741824 ) {
		return `${ ( value / 1073741824 ).toFixed( 1 ) } GB`;
	}
	if ( value >= 1048576 ) {
		return `${ ( value / 1048576 ).toFixed( 1 ) } MB`;
	}
	if ( value >= 1024 ) {
		return `${ Math.round( value / 1024 ) } KB`;
	}
	return `${ Math.max( 0, value ) } B`;
}

const plural = ( n, word ) => `${ n } ${ word }${ n === 1 ? '' : 's' }`;

/**
 * How long ago a time was: "just now", "4 minutes ago", "2 days ago".
 *
 * @param {number} time a Unix time, in seconds
 * @return {string} the time in words
 */
export function ago( time ) {
	const seconds = Math.max( 0, Math.floor( Date.now() / 1000 ) - time );
	if ( seconds < 60 ) {
		return 'just now';
	}
	if ( seconds < 3600 ) {
		return `${ plural( Math.floor( seconds / 60 ), 'minute' ) } ago`;
	}
	if ( seconds < 86400 ) {
		return `${ plural( Math.floor( seconds / 3600 ), 'hour' ) } ago`;
	}
	return `${ plural( Math.floor( seconds / 86400 ), 'day' ) } ago`;
}

/**
 * 4127 → "4,127 pages".
 *
 * @param {number} n
 * @return {string} the pages in words
 */
export function pages( n ) {
	return `${ n.toLocaleString( 'en' ) } page${ n === 1 ? '' : 's' }`;
}
