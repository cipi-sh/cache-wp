import { Notice } from '@wordpress/components';

const FIELD = '“Also purge, every time”';

const linesOf = ( { length } ) =>
	`${ length } ${ length === 1 ? 'line' : 'lines' } of ${ FIELD }`;

const spoken = ( title, lines ) =>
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
 * site, as long as they are there. A screen reader is told in one message,
 * because of two sent together it says the last.
 *
 * @param {Object}     props
 * @param {Array}      props.notSaved    { line, why } each
 * @param {Array}      props.neverPurged { line, why } each
 * @param {() => void} props.onClose     the lines not saved were read
 */
export default function AlwaysNotices( { notSaved, neverPurged, onClose } ) {
	const lost = `Settings saved, but for ${ linesOf( notSaved ) }`;
	const idle = `${ linesOf( neverPurged ) } ${
		neverPurged.length === 1 ? 'is' : 'are'
	} saved, but never purged on this site`;
	const idleSpoken = neverPurged.length ? spoken( idle, neverPurged ) : '';

	return (
		<>
			{ notSaved.length > 0 && (
				<Notice
					status="warning"
					onRemove={ onClose }
					spokenMessage={ `${ spoken(
						lost,
						notSaved
					) } ${ idleSpoken }`.trim() }
				>
					<Lines title={ lost } lines={ notSaved } />
				</Notice>
			) }
			{ neverPurged.length > 0 && (
				<Notice
					status="warning"
					isDismissible={ false }
					spokenMessage={ notSaved.length ? '' : idleSpoken }
				>
					<Lines title={ idle } lines={ neverPurged } />
				</Notice>
			) }
		</>
	);
}
