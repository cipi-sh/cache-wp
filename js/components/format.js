/**
 * Numbers and times as the page says them.
 */

/**
 * 241172480 → "230 MB", 9175040 → "8.8 MB".
 *
 * @param {number} value
 * @return {string} the size in words
 */
export function bytes( value ) {
	const one = ( n ) => n.toFixed( 1 ).replace( '.0', '' );
	if ( value >= 1073741824 ) {
		return `${ one( value / 1073741824 ) } GB`;
	}
	if ( value >= 1048576 ) {
		return `${ one( value / 1048576 ) } MB`;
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
 * 4127 → "4,127 copies". Cipi counts files, and a page can have more than one:
 * the same word as after a purge.
 *
 * @param {number} n
 * @return {string} the copies in words
 */
export function copies( n ) {
	return `${ n.toLocaleString( 'en' ) } ${ n === 1 ? 'copy' : 'copies' }`;
}

/**
 * What to copy of a command: up to what is still to be written, with the space
 * before it. Pasted whole, "exclude add <path>" is a syntax error to a shell,
 * which does not say that a path is missing.
 *
 * @param {string} command
 * @return {string} the command, or its beginning
 */
export const toCopy = ( command ) => command.replace( /<[^<>]+>$/, '' );
