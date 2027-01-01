/**
 * Copies a text, and says whether the browser did it. WordPress's own
 * (useCopyToClipboard) tells on 7.x; on 6.6 it says that it copied either way.
 * Nothing of WordPress here, so it is tested on its own (tests/copy.test.mjs).
 *
 * @param {string}   text
 * @param {Document} doc  the page
 * @return {Promise<boolean>} whether it was copied
 */
export async function copyText( text, doc ) {
	try {
		await doc.defaultView.navigator.clipboard.writeText( text );
		return true;
	} catch {
		// Without https there is no clipboard, and with it a browser can refuse: the older way is left.
	}
	const had = doc.activeElement;
	const box = doc.createElement( 'textarea' );
	box.value = text;
	box.readOnly = true;
	box.style.cssText = 'position:fixed;top:0;opacity:0';
	doc.body.append( box );
	box.select();
	const copied = doc.execCommand( 'copy' );
	box.remove();
	had?.focus();
	return copied;
}
