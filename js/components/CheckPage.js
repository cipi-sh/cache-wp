import {
	Button,
	Card,
	CardBody,
	CardHeader,
	ExternalLink,
	Notice,
	TextControl,
} from '@wordpress/components';
import { useRef, useState } from '@wordpress/element';

import { addressOf, ask, commandFor, explain } from '../visit';
import CopyCommand from './CopyCommand';

// The path of a URL, as a person types it.
const pathOf = ( url ) => new URL( url ).pathname;

/**
 * Whether a page of this site is cached, and if not, why: this browser asks
 * for it without its cookies, when the button is pressed, and never by itself.
 * The words are in ../visit. The answer is a Notice, which says itself once
 * to a screen reader; the focus stays on the button.
 *
 * With wp-admin on another address than the site, a browser may not read the
 * answer: only the command is there.
 *
 * @param {Object} props
 * @param {string} props.home  the home page of this site
 * @param {string} props.app   the Cipi app, for the commands
 * @param {string} props.state the page cache, as Status::summary() has it
 */
export default function CheckPage( { home, app, state } ) {
	const [ typed, setTyped ] = useState( pathOf( home ) );
	const [ asked, setAsked ] = useState( home );
	const [ asking, setAsking ] = useState( false );
	const [ answer, setAnswer ] = useState( null );
	const count = useRef( 0 );
	const readable = new URL( home ).origin === window.location.origin;

	const submit = ( event ) => {
		event.preventDefault();
		// The button is aria-disabled, not disabled, so it keeps the focus: this is what stops it.
		if ( asking ) {
			return;
		}
		count.current++;
		const { url, error } = addressOf( typed, home );
		if ( error ) {
			setAnswer( { status: 'error', title: error } );
			// Nothing was asked: no command of the page before.
			setAsked( '' );
			return;
		}
		setAnswer( null );
		setAsked( url );
		setAsking( true );
		ask( url, window.fetch.bind( window ) ).then( ( result ) => {
			const said = explain( result, { url, app, state } );
			setAnswer( said );
			// The page that answered: after a redirect, its headers are the ones to look at.
			setAsked( said.url );
			setAsking( false );
		} );
	};

	return (
		<Card className="cipi-card cipi-check">
			<CardHeader>
				<h3>Is a page cached?</h3>
			</CardHeader>
			<CardBody>
				<p className="cipi-card__intro">
					{ readable
						? 'Asks for a page of this site as a new visitor does, and says how the page cache answered, and why. In this browser you are signed in, so the pages you open never come from the cache.'
						: 'wp-admin is on another address than the site, so this browser may not read how the page cache answers there. A command can: run it twice, with the address of the page, and read X-Cache-Status in the second answer.' }
				</p>
				{ readable && (
					<form className="cipi-purge-path" onSubmit={ submit }>
						<div className="cipi-purge-path__row">
							<TextControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								label="Page to check"
								placeholder="/hello-world/"
								value={ typed }
								onChange={ setTyped }
								autoComplete="off"
								spellCheck={ false }
								aria-describedby="cipi-check-help"
							/>
							<Button
								__next40pxDefaultSize
								type="submit"
								variant="secondary"
								isBusy={ asking }
								aria-disabled={ asking }
							>
								Check
							</Button>
						</div>
						<p
							id="cipi-check-help"
							className="components-base-control__help"
						>
							A path (<code>/hello-world/</code>) or a URL of this
							site. If the first answer is not a copy, it asks
							once more: a page just purged is made again at the
							first visit.
						</p>
					</form>
				) }
				{ answer && (
					<Notice
						key={ count.current }
						status={ answer.status }
						isDismissible={ false }
						politeness="polite"
						spokenMessage={ [
							answer.title,
							answer.why,
							answer.moved,
							answer.todo,
						]
							.filter( Boolean )
							.map( ( text ) => text.replace( /[^.:]$/, '$&.' ) )
							.join( ' ' ) }
						className="cipi-check__answer"
					>
						<p>
							<strong>{ answer.title }</strong>
						</p>
						{ answer.why && <p>{ answer.why }</p> }
						{ answer.moved && <p>{ answer.moved }</p> }
						{ answer.todo && <p>{ answer.todo }</p> }
						{ answer.command && (
							<CopyCommand command={ answer.command } />
						) }
						{ answer.link && (
							<p>
								<ExternalLink href={ answer.link.href }>
									{ answer.link.label }
								</ExternalLink>
							</p>
						) }
						{ answer.said && (
							<p className="cipi-check__said">{ answer.said }</p>
						) }
					</Notice>
				) }
				{ readable && asked && (
					<p className="cipi-check__more">
						The same question from a terminal, with every header of
						the answer:
					</p>
				) }
				{ asked && <CopyCommand command={ commandFor( asked ) } /> }
				<p className="cipi-check__limits">
					It is the answer for a visitor without cookies. Whoever is
					signed in, has something in the cart or was given a session
					by the site gets the page from PHP, even when it is cached
					for the others.
				</p>
			</CardBody>
		</Card>
	);
}
