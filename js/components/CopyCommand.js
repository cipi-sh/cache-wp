import { Button, VisuallyHidden } from '@wordpress/components';
import { Fragment, useEffect, useRef, useState } from '@wordpress/element';
import { check, copy } from '@wordpress/icons';

import { copyText } from '../copy';
import { toCopy } from './format';

// On a phone a command goes to the next line between its words, never inside one (--no-deploy-clear).
const words = ( command ) =>
	command.split( ' ' ).map( ( word, i ) => (
		<Fragment key={ i }>
			{ i > 0 && ' ' }
			<span className="cipi-nobr">{ word }</span>
		</Fragment>
	) );

const REFUSED = 'The browser did not copy it. It is selected: copy it by hand.';

/**
 * A command to run on the server, and a button that copies it: a tick says
 * it was copied, for two seconds, and so does a region for a screen reader.
 * Many are on one page, so each button has its command in its name; the
 * tooltip stays short, or it covers the command above it. One with
 * something to write at its end (<path>) is copied up to there. When the
 * browser refuses, it says so, and the command is selected, to copy by hand.
 *
 * @param {Object} props
 * @param {string} props.command
 */
export default function CopyCommand( { command } ) {
	// What came of it: 'copied', 'refused', or nothing yet.
	const [ state, setState ] = useState( '' );
	const copied = state === 'copied';
	const refused = state === 'refused';
	const code = useRef();
	const text = toCopy( command );
	const name = text === command ? 'Copy' : 'Copy, to complete';

	useEffect( () => {
		if ( ! copied ) {
			return;
		}
		const timer = setTimeout( () => setState( '' ), 2000 );
		return () => clearTimeout( timer );
	}, [ copied ] );

	const onClick = async () => {
		const { current } = code;
		const doc = current.ownerDocument;
		// The same words again would not be said to a screen reader.
		setState( '' );
		if ( await copyText( text, doc ) ) {
			setState( 'copied' );
			return;
		}
		setState( 'refused' );
		// Without what is still to be written, its last word.
		doc.getSelection().setBaseAndExtent(
			current,
			0,
			current,
			current.childNodes.length - ( text === command ? 0 : 1 )
		);
	};

	return (
		<span className={ `cipi-command${ refused ? ' is-refused' : '' }` }>
			<code ref={ code }>{ words( command ) }</code>
			<Button
				onClick={ onClick }
				// Another command can be selected now.
				onBlur={ () => refused && setState( '' ) }
				size="small"
				icon={ copied ? check : copy }
				label={ copied ? 'Copied' : name }
				aria-label={ copied ? 'Copied' : `${ name }: ${ command }` }
				className="cipi-command__copy"
			/>
			<VisuallyHidden as="span" role="status">
				{ copied && 'Copied' }
				{ refused && REFUSED }
			</VisuallyHidden>
			{ refused && (
				<span className="cipi-command__refused" aria-hidden="true">
					{ REFUSED }
				</span>
			) }
		</span>
	);
}
