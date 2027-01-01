import apiFetch from '@wordpress/api-fetch';
import { TabPanel, VisuallyHidden } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { addQueryArgs } from '@wordpress/url';

import Header from './Header';
import Log from './Log';
import Notices, { useMessage } from './Notices';
import Overview from './Overview';
import Server from './Server';
import Settings from './Settings';

const TABS = [
	{ name: 'overview', title: 'Overview' },
	{ name: 'settings', title: 'Settings' },
	{ name: 'log', title: 'Log' },
	{ name: 'server', title: 'Server' },
];

/**
 * The Cipi Cache page, one tab at a time: the overview (how things stand, at
 * a glance, and a path to purge), the settings, the log, and the server (how
 * Cipi caches the site, with its commands). The tab is in the address
 * (?tab=), so a reload or a link opens the same one. Check and purge go
 * through cipi-cache/v1 and answer in place.
 *
 * @param {Object} props
 * @param {Object} props.boot what the page opened with (window.cipiCache)
 */
export default function App( { boot } ) {
	const [ tab, setTab ] = useState( boot.tab );
	// Changed only when the page itself moves to a tab: TabPanel starts again on it.
	const [ jumps, setJumps ] = useState( 0 );
	const [ saved, setSaved ] = useState( boot.settings );
	const [ neverPurged, setNeverPurged ] = useState( boot.neverPurged );
	const [ log, setLog ] = useState( boot.log );
	const [ cache, setCache ] = useState( boot.cache );
	const [ summary, setSummary ] = useState( boot.summary );
	const [ connection, setConnection ] = useState( boot.connection );
	const [ checking, setChecking ] = useState( false );
	// What is being purged: 'all', 'path', or nothing.
	const [ purging, setPurging ] = useState( null );
	const tabs = useRef();
	const { say, clear } = useMessage();
	const failed = ( err ) =>
		say( 'error', err.message || 'The request failed.' );

	const select = ( name ) => {
		setTab( name );
		// WordPress's menu marks the entry of the tab: ?tab=, none for the overview.
		document
			.querySelectorAll( '#toplevel_page_cipi-cache .wp-submenu a' )
			.forEach( ( link ) => {
				const current =
					( new URL( link.href ).searchParams.get( 'tab' ) ||
						'overview' ) === name;
				link.classList.toggle( 'current', current );
				link.parentElement.classList.toggle( 'current', current );
			} );
		window.history.replaceState(
			null,
			'',
			name === 'overview'
				? boot.pageUrl
				: addQueryArgs( boot.pageUrl, { tab: name } )
		);
	};

	const goTo = ( name ) => {
		select( name );
		setJumps( ( n ) => n + 1 );
	};

	// After the page moved to a tab, the focus goes to it, as if it had been clicked.
	useEffect( () => {
		if ( jumps > 0 ) {
			tabs.current?.querySelector( '[aria-selected="true"]' )?.focus();
		}
	}, [ jumps ] );

	/**
	 * Asks Cipi again.
	 *
	 * @return {Promise<boolean>} whether WordPress answered, and the page is up to date
	 */
	const check = () => {
		clear();
		setChecking( true );
		return apiFetch( { path: '/cipi-cache/v1/check', method: 'POST' } )
			.then( ( res ) => {
				setConnection( res );
				setCache( res.cache );
				setSummary( res.summary );
				return true;
			} )
			.catch( ( err ) => {
				// WordPress did not answer: of Cipi nothing new is known.
				failed( err );
				return false;
			} )
			.finally( () => setChecking( false ) );
	};

	/**
	 * Purges every page, or one path.
	 *
	 * @param {string} [path] a path, a prefix (/x/*) or a URL of this site
	 * @return {Promise<boolean>} whether Cipi purged it
	 */
	const purge = ( path ) => {
		// One purge at a time: the other button waits for its answer.
		if ( purging ) {
			return Promise.resolve( false );
		}
		clear();
		setPurging( path ? 'path' : 'all' );
		return apiFetch( {
			path: '/cipi-cache/v1/purge',
			method: 'POST',
			data: path ? { path } : {},
		} )
			.then( ( res ) => {
				setLog( res.log );
				// What the cache holds has changed: the overview and the server tab say it.
				setConnection( res.connection );
				setCache( res.cache );
				setSummary( res.summary );
				// An error stays, and so does a cache that is off: neither is done and gone.
				say( res.tone, res.text, {
					type: res.tone === 'success' ? 'snackbar' : 'default',
					// Not in a snackbar: WordPress's closes on Enter, and its button does nothing.
					actions:
						res.ok || tab === 'log'
							? []
							: [
									{
										label: 'See the log',
										onClick: () => goTo( 'log' ),
									},
								],
				} );
				return res.ok;
			} )
			.catch( ( err ) => {
				failed( err );
				return false;
			} )
			.finally( () => setPurging( null ) );
	};

	const content = ( name ) => {
		switch ( name ) {
			case 'settings':
				return (
					<Settings
						saved={ saved }
						neverPurged={ neverPurged }
						groups={ boot.siteWide }
						onSaved={ ( settings, never ) => {
							setSaved( settings );
							setNeverPurged( never );
						} }
					/>
				);
			case 'log':
				return <Log rows={ log } />;
			case 'server':
				return (
					<Server
						boot={ boot }
						rows={ cache }
						state={ summary.state }
					/>
				);
			default:
				return (
					<Overview
						boot={ boot }
						summary={ summary }
						connection={ connection }
						checking={ checking }
						onCheck={ check }
						log={ log }
						cache={ cache }
						purging={ purging }
						onPurge={ purge }
						goTo={ goTo }
					/>
				);
		}
	};

	return (
		<div className="cipi-app" ref={ tabs }>
			<Header
				version={ boot.version }
				purging={ purging === 'all' }
				canPurge={ ! purging }
				onPurge={ () => purge() }
			/>
			{ /* Always there, so what comes into it is said. The answer is a message, which says itself. */ }
			<VisuallyHidden role="status">
				{ purging && 'Purging…' }
			</VisuallyHidden>
			<TabPanel
				key={ jumps }
				className="cipi-tabs"
				tabs={ TABS }
				initialTabName={ tab }
				onSelect={ select }
			>
				{ ( current ) => (
					<div className="cipi-body">
						<Notices />
						{ content( current.name ) }
					</div>
				) }
			</TabPanel>
		</div>
	);
}
