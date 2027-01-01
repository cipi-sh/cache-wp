/**
 * What the page does with an answer that comes while something else has
 * happened: another request was answered first, or more was typed. Nothing of
 * WordPress here, so it is tested on its own (tests/answers.test.mjs).
 */

/**
 * The messages of the page. What a person does next clears them all. An answer
 * takes away only the one that goes by: one that stays came while it was
 * waited for, from something else, and nobody has read it yet.
 *
 * @param {Object}                                                   store                  the actions of WordPress's notices
 * @param {(status: string, text: string, options?: Object) => void} store.createNotice
 * @param {(type?: string) => void}                                  store.removeAllNotices
 * @return {{say: (status: string, text: string, options?: Object) => void, clear: () => void}} `options` as createNotice() takes them
 */
export const messages = ( { createNotice, removeAllNotices } ) => ( {
	say( status, text, options ) {
		removeAllNotices( 'snackbar' );
		createNotice( status, text, options );
	},
	clear() {
		// Without a type it removes only the notices that stay.
		removeAllNotices();
		removeAllNotices( 'snackbar' );
	},
} );

/**
 * Whether a check still says how things stand: not when a purge was answered
 * after it was asked. What the purge answered with was read later.
 *
 * @return {{purged: () => void, ask: () => (() => boolean)}} `ask` as a check starts: what it returns says, at its answer, whether that holds
 */
export function checks() {
	let purges = 0;
	return {
		purged() {
			purges++;
		},
		ask() {
			const before = purges;
			return () => purges === before;
		},
	};
}

/**
 * The field of a path once its purge is over: empty when it was purged, marked
 * when the server refused it. What was typed meanwhile stays as it is.
 *
 * @param {{text: string, invalid: boolean}}    now    the field as it is
 * @param {string}                              sent   its text as it was sent
 * @param {{purged: boolean, refused: boolean}} answer
 * @return {{text: string, invalid: boolean}} the field
 */
export const afterPurge = ( now, sent, { purged, refused } ) =>
	now.text === sent ? { text: purged ? '' : sent, invalid: refused } : now;
