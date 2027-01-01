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

import { ago, bytes, pages } from './format';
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
 * @param {Element}                               [props.children] under the line: a meter, a button
 */
function Figure( { label, tone, value, detail, children } ) {
	return (
		<div className="cipi-figure">
			<span className="cipi-figure__label">{ label }</span>
			<span className="cipi-figure__value">
				{ tone && <span className={ `cipi-dot is-${ tone }` } /> }
				{ value }
			</span>
			{ detail && (
				<span className="cipi-figure__detail">{ detail }</span>
			) }
			{ children }
		</div>
	);
}

const CACHE = {
	on: [ 'success', 'On' ],
	off: [ 'error', 'Off', 'PHP makes every page' ],
	suspended: [ 'warning', 'Suspended', 'The app serves no page' ],
	inactive: [ 'warning', 'Not caching', 'On in Cipi, not in nginx' ],
	unsupported: [ 'neutral', 'Not available', 'Not for this kind of app' ],
	unknown: [ 'neutral', 'Unknown', 'Cipi did not say' ],
};

/**
 * The first tab: how things stand, at a glance — the cache, the connection,
 * how full it is, the last purge —, what needs a look, a path to purge and
 * the last purges. The details are in the other tabs, a click away.
 *
 * @param {Object}                             props
 * @param {Object}                             props.boot
 * @param {Object}                             props.summary    Status::summary()
 * @param {Object|null}                        props.connection the last check
 * @param {boolean}                            props.checking
 * @param {() => void}                         props.onCheck
 * @param {Object[]}                           props.log
 * @param {Object[]}                           props.cache      Status::rows()
 * @param {string|null}                        props.purging
 * @param {(path: string) => Promise<boolean>} props.onPurge
 * @param {(tab: string) => void}              props.goTo
 */
export default function Overview( {
	boot,
	summary,
	connection,
	checking,
	onCheck,
	log,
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
	const last = log[ 0 ];
	const share = summary.max
		? Math.min( 100, ( summary.used / summary.max ) * 100 )
		: 0;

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
		const tone =
			{ ok: 'success', off: 'warning' }[ connection?.state ] || 'error';
		const word =
			{
				ok: 'Connected',
				off: 'Connected',
				error: 'Not reached',
			}[ connection?.state ] || 'Not checked';
		const detail =
			connection?.state === 'ok'
				? 'This site can purge its pages'
				: connection?.text;
		connectionFigure = (
			<Figure
				label="Connection"
				tone={ connection ? tone : 'neutral' }
				value={ word }
				detail={ detail }
			>
				<Button
					variant="link"
					className="cipi-figure__action"
					onClick={ () => {
						if ( ! checking ) {
							setAsked( true );
							onCheck();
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
				<div className="cipi-summary__grid">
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
						label="Space used"
						tone={ summary.nearlyFull ? 'warning' : undefined }
						value={ summary.max ? bytes( summary.used ) : '—' }
						detail={
							summary.max
								? `of ${ bytes( summary.max ) } · ${ pages(
										summary.pages
									) }`
								: undefined
						}
					>
						{ summary.max > 0 && (
							<span
								className={ `cipi-meter${
									summary.nearlyFull ? ' is-warning' : ''
								}` }
								role="meter"
								aria-label="Space used"
								aria-valuemin={ 0 }
								aria-valuemax={ 100 }
								aria-valuenow={ Math.round( share ) }
							>
								<span style={ { width: `${ share }%` } } />
							</span>
						) }
					</Figure>
					<Figure
						label="Last purge"
						tone={ last && ( last.ok ? 'success' : 'error' ) }
						value={ last ? ago( last.time ) : 'Nothing yet' }
						detail={ last ? last.why : 'No page purged so far' }
					/>
				</div>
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
						summary.canGrow
							? [
									{
										label: 'How to make room',
										onClick: () => goTo( 'server' ),
									},
								]
							: []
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
							? 'A larger cache keeps them.'
							: 'It is already the largest cache Cipi takes: the pages visitors ask for most stay in it.' }
					</p>
				</Notice>
			) }

			{ look.length > 0 && (
				<Notice
					status="warning"
					isDismissible={ false }
					className="cipi-look"
					spokenMessage=""
					actions={ [
						{
							label: 'How to change it',
							onClick: () => goTo( 'server' ),
						},
					] }
				>
					{ look.map( ( row ) => (
						<p key={ row.key }>
							<strong>{ row.label }:</strong> { row.value }
						</p>
					) ) }
				</Notice>
			) }

			<div className="cipi-grid">
				<PurgePath
					busy={ purging === 'path' }
					canPurge={ ! purging }
					onPurge={ onPurge }
				/>
				<Card className="cipi-card cipi-recent">
					<CardHeader>
						<h3>Last purges</h3>
					</CardHeader>
					{ log.length === 0 ? (
						<CardBody>
							<p className="cipi-empty">Nothing purged yet.</p>
						</CardBody>
					) : (
						<ul className="cipi-recent__list">
							{ log.slice( 0, 4 ).map( ( row, i ) => (
								<li key={ `${ row.time }-${ i }` }>
									<span
										className={ `cipi-dot is-${
											row.ok ? 'success' : 'error'
										}` }
									/>
									<span className="cipi-recent__why">
										{ row.why }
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
