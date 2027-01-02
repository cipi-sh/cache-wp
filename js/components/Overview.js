import {
	Button,
	Card,
	CardBody,
	CardFooter,
	CardHeader,
	Notice,
	VisuallyHidden,
} from '@wordpress/components';
import { useState } from '@wordpress/element';

import CheckPage from './CheckPage';
import CopyCommand from './CopyCommand';
import { ago, bytes, copies } from './format';
import { nothingYet } from './Log';
import PurgePath from './PurgePath';

/**
 * One figure of the summary: its name, a dot and a word or two, and a line
 * under them.
 *
 * @param {Object}                                props
 * @param {string}                                props.label
 * @param {'success'|'warning'|'error'|'neutral'} [props.tone]
 * @param {Element}                               props.value
 * @param {Element}                               [props.detail]
 * @param {boolean}                               [props.long]     the line can be a long one: three lines at most
 * @param {Element}                               [props.children] under the line: a meter, a button
 */
function Figure( { label, tone, value, detail, long, children } ) {
	return (
		<div className="cipi-figure">
			<dt className="cipi-figure__label">{ label }</dt>
			<dd>
				<span className="cipi-figure__value">
					{ tone && <span className={ `cipi-dot is-${ tone }` } /> }
					{ value }
				</span>
				{ detail && (
					<span
						className={ `cipi-figure__detail${
							long ? ' is-long' : ''
						}` }
					>
						{ detail }
					</span>
				) }
				{ children }
			</dd>
		</div>
	);
}

/**
 * Why a purge was made. Before it, in words and not with the dot alone, that
 * it failed or that nothing left the cache. A screen reader hears the rest of
 * what came of it too; to the eye, it is in the log.
 *
 * @param {Object} props
 * @param {Object} props.row a line of the log
 */
function Why( { row } ) {
	return (
		<>
			{ ! row.ok && <strong>Failed. </strong> }
			{ row.nothing && 'Nothing purged. ' }
			{ row.why }
			{ row.ok && (
				<VisuallyHidden as="span">. { row.result }.</VisuallyHidden>
			) }
		</>
	);
}

// No purge yet, by Purge when content changes.
const NEVER = {
	on: 'It starts with the next change',
	off: '“Purge when content changes” is off in Settings',
};

const CACHE = {
	on: [ 'success', 'On' ],
	off: [ 'warning', 'Off', 'PHP makes every page' ],
	suspended: [ 'warning', 'Suspended', 'The app serves no page' ],
	inactive: [ 'warning', 'Not caching', 'On in Cipi, not in nginx' ],
	unsupported: [ 'neutral', 'Not available', 'Not for this kind of app' ],
	unknown: [ 'neutral', 'Unknown', 'Cipi did not say' ],
};

/**
 * What needs a look, in the notice: what it is, and the command that changes
 * it, to copy from here. Where the notice has words of its own, all of them,
 * in order; else the others, when there are more, are in the server's tab.
 *
 * @param {Object} props
 * @param {Object} props.row a line of Status::rows()
 */
function Look( { row } ) {
	return (
		<div className="cipi-look__row">
			{ row.notice ? (
				<>
					<p className="cipi-look__title">
						<strong>{ row.notice.title }</strong>
					</p>
					<p>{ row.notice.text }</p>
				</>
			) : (
				<p>
					<strong>{ row.label }:</strong> { row.value }
				</p>
			) }
			{ row.notice?.said && (
				<p>
					<code>{ row.notice.said }</code>
				</p>
			) }
			{ row.hint && <p>{ row.hint }</p> }
			{ row.commands
				.slice( 0, row.notice ? undefined : 1 )
				.map( ( command ) => (
					<CopyCommand key={ command } command={ command } />
				) ) }
		</div>
	);
}

/**
 * The first tab: how things stand, at a glance — the cache, the connection,
 * how full it is, the last purge —, what needs a look, a path to purge, whether
 * a page is cached, and the last purges. The details are in the other tabs, a click away.
 *
 * @param {Object}                            props
 * @param {Object}                            props.boot
 * @param {Object}                            props.summary    Status::summary()
 * @param {Object}                            props.connection the last check
 * @param {boolean}                           props.checking
 * @param {() => Promise<boolean>}            props.onCheck    whether there was an answer
 * @param {Object[]}                          props.log
 * @param {boolean}                           props.enabled    Purge when content changes is on
 * @param {Object[]}                          props.cache      Status::rows()
 * @param {string|null}                       props.purging
 * @param {(path: string) => Promise<Object>} props.onPurge
 * @param {(tab: string) => void}             props.goTo
 */
export default function Overview( {
	boot,
	summary,
	connection,
	checking,
	onCheck,
	log,
	enabled,
	cache,
	purging,
	onPurge,
	goTo,
} ) {
	const [ cacheTone, cacheWord, cacheDetail ] =
		CACHE[ summary.state ] || CACHE.unknown;
	// When it is nearly full, the notice of its own says so: not the line of the table again.
	const look = cache.filter(
		( row ) =>
			row.attention && ! ( summary.nearlyFull && row.key === 'holds' )
	);
	const seeServer = {
		label: 'See it in Server',
		onClick: () => goTo( 'server' ),
	};
	// Cipi did not say: it is not reached.
	const lost = summary.state === 'unknown';
	const room = cache.find( ( row ) => row.key === 'holds' )?.commands || [];
	// With the cache off no page is cached: nothing to check. Unknown is a Cipi that did not answer.
	const checks = [ 'on', 'unknown' ].includes( summary.state );
	const last = log[ 0 ];
	// Off, the size is the one it had: there is nothing to measure.
	const off = summary.state === 'off';
	const max = off ? 0 : summary.max;
	const empty = off ? 'Nothing is kept' : undefined;
	const share = max ? Math.min( 100, ( summary.used / max ) * 100 ) : 0;

	// Check again was pressed: what it finds is said to a screen reader, the same answer too.
	const [ asked, setAsked ] = useState( false );

	let connectionFigure;
	if ( ! boot.validApp || ! boot.canRun ) {
		connectionFigure = (
			<Figure
				label="Connection"
				tone="error"
				value="Blocked"
				detail={
					boot.validApp
						? 'PHP may not run commands here'
						: 'Not a Cipi app name'
				}
			/>
		);
	} else {
		// With the page cache off too, Cipi answers: that it is off is said beside.
		const reached = connection.state !== 'error';
		const word = reached ? 'Connected' : 'Not reached';
		let detail = 'This site can purge its pages';
		if ( ! reached ) {
			detail = lost ? 'See below how to fix it' : connection.text;
		}
		connectionFigure = (
			<Figure
				label="Connection"
				tone={ reached ? 'success' : 'error' }
				value={ word }
				detail={ detail }
			>
				<Button
					variant="link"
					className="cipi-figure__action"
					onClick={ () => {
						if ( ! checking ) {
							setAsked( true );
							// No answer: an error says so, and there is nothing to say here.
							onCheck().then( setAsked );
						}
					} }
					aria-disabled={ checking }
				>
					{ checking ? 'Checking…' : 'Check again' }
				</Button>
				<VisuallyHidden role="status">
					{ asked &&
						( checking ? 'Checking…' : `${ word }. ${ detail }` ) }
				</VisuallyHidden>
			</Figure>
		);
	}

	return (
		<>
			<Card className="cipi-card cipi-summary">
				<dl className="cipi-summary__grid">
					<Figure
						label="Page cache"
						tone={ cacheTone }
						value={ cacheWord }
						detail={
							summary.state === 'on' && summary.ttl
								? `A page is kept ${ summary.ttl }`
								: cacheDetail
						}
					/>
					{ connectionFigure }
					<Figure
						// The sites of a network have one cache. Short: on a phone it stays on a line.
						label={
							boot.multisite ? 'Space, all sites' : 'Space used'
						}
						tone={ summary.nearlyFull ? 'warning' : undefined }
						value={ max ? bytes( summary.used ) : '—' }
						detail={
							max
								? `of ${ bytes( max ) } · ${ copies(
										summary.pages
									) }`
								: empty
						}
					>
						{ max > 0 && (
							<span
								className={ `cipi-meter${
									summary.nearlyFull ? ' is-warning' : ''
								}` }
								role="meter"
								aria-label={
									boot.multisite
										? 'Space used by all the sites'
										: 'Space used'
								}
								aria-valuemin={ 0 }
								aria-valuemax={ 100 }
								aria-valuenow={ Math.round( share ) }
								aria-valuetext={ `${ bytes(
									summary.used
								) } of ${ bytes( max ) }` }
							>
								<span style={ { width: `${ share }%` } } />
							</span>
						) }
					</Figure>
					<Figure
						label="Last purge"
						tone={ last?.tone }
						value={ last ? ago( last.time ) : 'Never' }
						detail={
							last ? (
								<Why row={ last } />
							) : (
								NEVER[ enabled ? 'on' : 'off' ]
							)
						}
						long
					/>
				</dl>
			</Card>

			{ /*
			 * These two say how things stand, and only to the eye (spokenMessage): they come up with
			 * the answer to a purge, and the last message sent to a screen reader erases the others.
			 */ }
			{ summary.nearlyFull && (
				// At the largest size Cipi takes there is nothing to change: the notice says what happens, no action.
				<Notice
					status={ summary.canGrow ? 'warning' : 'info' }
					isDismissible={ false }
					className="cipi-look"
					spokenMessage=""
					actions={
						summary.canGrow && room.length > 1 ? [ seeServer ] : []
					}
				>
					<p className="cipi-look__title">
						<strong>The cache is nearly full</strong>
					</p>
					<p>
						{ bytes( summary.used ) } of { bytes( summary.max ) }.
						To make room, nginx deletes the pages asked for least
						recently, and their next visitors wait for WordPress to
						make them again.{ ' ' }
						{ summary.canGrow
							? 'A larger cache keeps them. On the server:'
							: 'It is already the largest cache Cipi takes: the pages visitors ask for most stay in it.' }
					</p>
					{ summary.canGrow && room.length > 0 && (
						<CopyCommand command={ room[ 0 ] } />
					) }
				</Notice>
			) }

			{ look.length > 0 && (
				<Notice
					status={ lost ? 'error' : 'warning' }
					isDismissible={ false }
					className="cipi-look"
					spokenMessage=""
					actions={
						look.some(
							( row ) => ! row.notice && row.commands.length > 1
						)
							? [ seeServer ]
							: []
					}
				>
					{ look.map( ( row ) => (
						<Look key={ row.key } row={ row } />
					) ) }
				</Notice>
			) }

			<div className="cipi-grid">
				<div className="cipi-column">
					<PurgePath
						busy={ purging === 'path' }
						canPurge={ ! purging }
						onPurge={ onPurge }
					/>
					{ checks && (
						<CheckPage
							home={ boot.home }
							app={ boot.app }
							state={ summary.state }
							purging={ purging }
							onPurge={ onPurge }
						/>
					) }
				</div>
				<Card className="cipi-card cipi-recent">
					<CardHeader>
						<h3>Last purges</h3>
					</CardHeader>
					{ log.length === 0 ? (
						<CardBody>
							<p className="cipi-empty">
								{ nothingYet( enabled ) }
							</p>
						</CardBody>
					) : (
						<ul className="cipi-recent__list">
							{ log
								.slice( 0, checks ? 8 : 4 )
								.map( ( row, i ) => (
									<li key={ `${ row.time }-${ i }` }>
										<span
											className={ `cipi-dot is-${ row.tone }` }
										/>
										<span className="cipi-recent__why">
											<Why row={ row } />
										</span>
										<time
											className="cipi-recent__when"
											dateTime={ new Date(
												row.time * 1000
											).toISOString() }
											title={ row.when }
										>
											{ ago( row.time ) }
										</time>
									</li>
								) ) }
						</ul>
					) }
					{ log.length > 0 && (
						<CardFooter>
							<Button
								variant="link"
								onClick={ () => goTo( 'log' ) }
							>
								See the whole log
							</Button>
						</CardFooter>
					) }
				</Card>
			</div>
		</>
	);
}
