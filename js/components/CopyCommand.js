import { Button, VisuallyHidden } from '@wordpress/components';
import { useCopyToClipboard } from '@wordpress/compose';
import { Fragment, useEffect, useState } from '@wordpress/element';
import { check, copy } from '@wordpress/icons';

import { toCopy } from './format';

// On a phone a command goes to the next line between its words, never inside one (--no-deploy-clear).
const words = ( command ) =>
	command.split( ' ' ).map( ( word, i ) => (
		<Fragment key={ i }>
			{ i > 0 && ' ' }
			<span className="cipi-nobr">{ word }</span>
		</Fragment>
	) );

/**
 * A command to run on the server, and a button that copies it: a tick says
 * it was copied, for two seconds, and so does a region for a screen reader.
 * Many are on one page, so each button has its command in its name; the
 * tooltip stays short, or it covers the command above it. One with
 * something to write at its end (<path>) is copied up to there.
 *
 * @param {Object} props
 * @param {string} props.command
 */
export default function CopyCommand( { command } ) {
	const [ copied, setCopied ] = useState( false );
	const text = toCopy( command );
	const ref = useCopyToClipboard( text, () => setCopied( true ) );
	const name = text === command ? 'Copy' : 'Copy, to complete';

	useEffect( () => {
		if ( ! copied ) {
			return;
		}
		const timer = setTimeout( () => setCopied( false ), 2000 );
		return () => clearTimeout( timer );
	}, [ copied ] );

	return (
		<span className="cipi-command">
			<code>{ words( command ) }</code>
			<Button
				ref={ ref }
				size="small"
				icon={ copied ? check : copy }
				label={ copied ? 'Copied' : name }
				aria-label={ copied ? 'Copied' : `${ name }: ${ command }` }
				className="cipi-command__copy"
			/>
			<VisuallyHidden as="span" role="status">
				{ copied && 'Copied' }
			</VisuallyHidden>
		</span>
	);
}
