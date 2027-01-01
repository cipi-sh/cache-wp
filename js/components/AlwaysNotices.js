import { Button, Notice } from '@wordpress/components';
import { useState } from '@wordpress/element';

import { byReason } from '../settings';

const FIELD = '“Also purge, every time”';

// As many lines as are read at a glance, of those with one reason.
const FEW = 5;

const linesOf = ( { length } ) =>
	`${ length } ${ length === 1 ? 'line' : 'lines' } of ${ FIELD }`;

export const lostTitle = ( lines ) =>
	`Settings saved, but for ${ linesOf( lines ) }`;

export const idleTitle = ( lines ) =>
	`${ linesOf( lines ) } ${
		lines.length === 1 ? 'is' : 'are'
	} saved, but never purged on this site`;

export const spoken = ( title, lines ) =>
	`${ title }. ${ byReason( lines )
		.map( ( { why, lines: all } ) => {
			const more = all.length - FEW;
			return `${ all.slice( 0, FEW ).join( ', ' ) }${
				more > 0 ? ` and ${ more } more` : ''
			}: ${ why }.`;
		} )
		.join( ' ' ) }`;

/**
 * The lines with one reason, then the reason. Of many, the first: one button
 * shows the rest and takes them away, so it keeps the focus.
 *
 * @param {Object}   props
 * @param {string}   props.why
 * @param {string[]} props.lines
 */
function Group( { why, lines } ) {
	const [ all, setAll ] = useState( false );
	return (
		<li>
			{ ( all ? lines : lines.slice( 0, FEW ) ).map( ( line ) => (
				<code key={ line }>{ line }</code>
			) ) }
			{ lines.length > FEW && (
				<Button
					variant="link"
					aria-expanded={ all }
					onClick={ () => setAll( ! all ) }
				>
					{ all ? 'Show fewer' : `Show all ${ lines.length }` }
				</Button>
			) }
			<span>{ why }</span>
		</li>
	);
}

function Lines( { title, lines } ) {
	return (
		<>
			<p>
				<strong>{ title }</strong>
			</p>
			<ul>
				{ byReason( lines ).map( ( group ) => (
					<Group key={ group.why } { ...group } />
				) ) }
			</ul>
		</>
	);
}

/**
 * Under the box of "Also purge, every time": the lines the last save did not
 * keep, until they are read, and those that are saved but never purged on this
 * site, as long as they are there. Neither speaks to a screen reader by itself
 * (spokenMessage): it would erase "Settings saved.", and say the lines again
 * with every save. Settings says them, once, when they are new.
 *
 * @param {Object}     props
 * @param {Array}      props.notSaved    { line, why } each
 * @param {Array}      props.neverPurged { line, why } each
 * @param {() => void} props.onClose     the lines not saved were read
 */
export default function AlwaysNotices( { notSaved, neverPurged, onClose } ) {
	return (
		<>
			{ notSaved.length > 0 && (
				<Notice status="warning" onRemove={ onClose } spokenMessage="">
					<Lines title={ lostTitle( notSaved ) } lines={ notSaved } />
				</Notice>
			) }
			{ neverPurged.length > 0 && (
				<Notice
					status="warning"
					isDismissible={ false }
					spokenMessage=""
				>
					<Lines
						title={ idleTitle( neverPurged ) }
						lines={ neverPurged }
					/>
				</Notice>
			) }
		</>
	);
}
