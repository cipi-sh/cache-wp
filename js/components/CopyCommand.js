import { Button } from '@wordpress/components';
import { useCopyToClipboard } from '@wordpress/compose';
import { Fragment, useEffect, useState } from '@wordpress/element';
import { check, copy } from '@wordpress/icons';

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
 * it was copied, for two seconds.
 *
 * @param {Object} props
 * @param {string} props.command
 */
export default function CopyCommand( { command } ) {
	const [ copied, setCopied ] = useState( false );
	const ref = useCopyToClipboard( command, () => setCopied( true ) );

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
				label={ copied ? 'Copied' : 'Copy the command' }
				className="cipi-command__copy"
			/>
		</span>
	);
}
