import { Notice } from '@wordpress/components';

const FIELD = '“Also purge, every time”';

const linesOf = ( { length } ) =>
	`${ length } ${ length === 1 ? 'line' : 'lines' } of ${ FIELD }`;

export const lostTitle = ( lines ) =>
	`Settings saved, but for ${ linesOf( lines ) }`;

export const idleTitle = ( lines ) =>
	`${ linesOf( lines ) } ${
		lines.length === 1 ? 'is' : 'are'
	} saved, but never purged on this site`;

export const spoken = ( title, lines ) =>
	`${ title }. ${ lines
		.map( ( { line, why } ) => `${ line }: ${ why }.` )
		.join( ' ' ) }`;

function Lines( { title, lines } ) {
	return (
		<>
			<p>
				<strong>{ title }</strong>
			</p>
			<ul>
				{ lines.map( ( { line, why } ) => (
					<li key={ line }>
						<code>{ line }</code> — { why }
					</li>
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
