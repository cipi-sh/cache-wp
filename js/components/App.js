import apiFetch from '@wordpress/api-fetch';
import { TabPanel, VisuallyHidden } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { addQueryArgs } from '@wordpress/url';

import { checks } from '../answers';
import Header from './Header';
import Log from './Log';
import Notices, { useMessage } from './Notices';
import Overview from './Overview';
import Server from './Server';
import Settings from './Settings';
import UnsavedBar from './UnsavedBar';
import useSettings from './useSettings';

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
 * (?tab=), so a reload or a link opens the same one, and Back goes to the one
 * before. What is changed in the settings and not saved yet stays whichever tab
 * is open, with the bar that saves it. Check and purge go through cipi-cache/v1
 * and answer in place.
 *
 * @param {Object} props
 * @param {Object} props.boot what the page opened with (window.cipiCache)
 */
export default function App( { boot } ) {
	const [ tab, setTab ] = useState( boot.tab );
	// Changed only when the page itself moves to a tab: TabPanel starts again on it.
	const [ jumps, setJumps ] = useState( 0 );
	const [ log, setLog ] = useState( boot.log );
	const [ cache, setCache ] = useState( boot.cache );
	const [ summary, setSummary ] = useState( boot.summary );
	const [ connection, setConnection ] = useState( boot.connection );
	const [ checking, setChecking ] = useState( false );
	// What is being purged: 'all', 'path', or nothing.
	const [ purging, setPurging ] = useState( null );
	// What the log is searched for: it stays after a look at another tab.
	const [ search, setSearch ] = useState( '' );
	const [ onlyFailed, setOnlyFailed ] = useState( false );
	const tabs = useRef();
	// Which check still says how things stand.
	const [ order ] = useState( checks );
	const { say, clear } = useMessage();
	const failed = ( err ) =>
		say( 'error', err.message || 'The request failed.' );

	// The tab shown now: an answer can come when it is no longer the one it was asked from.
	const shown = useRef( boot.tab );

	const select = ( name ) => {
		// Going to another tab is a step to come back from; opening the page on its own is not.
		const step = name !== shown.current ? 'pushState' : 'replaceState';
		shown.current = name;
		setTab( name );
		// WordPress's menu marks the entry of the tab: ?tab=, none for the overview.
		document
			.querySelectorAll( '#toplevel_page_cipi-cache .wp-submenu a' )
			.forEach( ( link ) => {
				const current =
					( new URL( link.href ).searchParams.get( 'tab' ) ||
						'overview' ) === name;
				link.classList.toggle( 'current', current );
				if ( current ) {
					link.setAttribute( 'aria-current', 'page' );
				} else {
					link.removeAttribute( 'aria-current' );
				}
				link.parentElement.classList.toggle( 'current', current );
			} );
		window.history[ step ](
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

	// Back and Forward: the address has changed already, the page follows it.
	useEffect( () => {
		const follow = () => {
			const name =
				new URL( window.location.href ).searchParams.get( 'tab' ) ||
				'overview';
			// Not for a link inside the page (#…), which comes here too.
			if (
				name !== shown.current &&
				TABS.some( ( one ) => one.name === name )
			) {
				shown.current = name;
				setTab( name );
				setJumps( ( n ) => n + 1 );
			}
		};
		window.addEventListener( 'popstate', follow );
		return () => window.removeEventListener( 'popstate', follow );
	}, [] );

	// After the page moved to a tab, the focus goes to it, as if it had been clicked.
	useEffect( () => {
		if ( jumps > 0 ) {
			tabs.current?.querySelector( '[aria-selected="true"]' )?.focus();
		}
	}, [ jumps ] );

	const settings = useSettings(
		boot,
		() => shown.current === 'settings',
		() => goTo( 'settings' )
	);

	// The bar goes away with the button that was pressed. In Settings the focus
	// goes back to the setting; in another tab, to the tab, if nothing has it.
	const wasUnsaved = useRef( false );
	const { unsaved, byPointer } = settings;
	useEffect( () => {
		const doc = tabs.current.ownerDocument;
		if (
			wasUnsaved.current &&
			! unsaved &&
			( ! doc.activeElement || doc.activeElement === doc.body )
		) {
			tabs.current
				.querySelector( '[aria-selected="true"]' )
				?.focus( { preventScroll: byPointer.current } );
		}
		wasUnsaved.current = unsaved;
	}, [ unsaved, byPointer ] );

	/**
	 * Asks Cipi again.
	 *
	 * @return {Promise<boolean>} whether WordPress answered, and the page is up to date
	 */
	const check = () => {
		clear();
		setChecking( true );
		const holds = order.ask();
		return apiFetch( { path: '/cipi-cache/v1/check', method: 'POST' } )
			.then( ( res ) => {
				if ( holds() ) {
					setConnection( res );
					setCache( res.cache );
					setSummary( res.summary );
				}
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
	 * @return {Promise<{purged: boolean, refused: boolean, row?: Object}>} whether Cipi purged it; whether it is no path of this site; its line of the log
	 */
	const purge = ( path ) => {
		// One purge at a time: the other button waits for its answer.
		if ( purging ) {
			return Promise.resolve( { purged: false, refused: false } );
		}
		clear();
		setPurging( path ? 'path' : 'all' );
		return apiFetch( {
			path: '/cipi-cache/v1/purge',
			method: 'POST',
			data: path ? { path } : {},
		} )
			.then( ( res ) => {
				order.purged();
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
										onClick: () => {
											// An old search could hide the purge this is about.
											setSearch( '' );
											setOnlyFailed( false );
											goTo( 'log' );
										},
									},
								],
				} );
				return { purged: res.ok, refused: false, row: res.log[ 0 ] };
			} )
			.catch( ( err ) => {
				failed( err );
				return { purged: false, refused: err.data?.status === 400 };
			} )
			.finally( () => setPurging( null ) );
	};

	const content = ( name ) => {
		switch ( name ) {
			case 'settings':
				return (
					<Settings settings={ settings } groups={ boot.siteWide } />
				);
			case 'log':
				return (
					<Log
						rows={ log }
						enabled={ settings.enabled }
						search={ search }
						onSearch={ setSearch }
						onlyFailed={ onlyFailed }
						onOnlyFailed={ setOnlyFailed }
					/>
				);
			case 'server':
				return <Server boot={ boot } rows={ cache } />;
			default:
				return (
					<Overview
						boot={ boot }
						summary={ summary }
						connection={ connection }
						checking={ checking }
						onCheck={ check }
						log={ log }
						enabled={ settings.enabled }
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
				boot={ boot }
				takesExceptions={ summary.takesExceptions }
				purging={ purging === 'all' }
				canPurge={ ! purging }
				onPurge={ () => purge() }
			/>
			{ /* Always there, so what comes into it is said. The answer is a message, which says itself. */ }
			<VisuallyHidden role="status">
				{ purging && 'Purging…' }
			</VisuallyHidden>
			<VisuallyHidden role="status">
				{ unsaved &&
					'Unsaved changes. Undo and Save changes are at the end of the page.' }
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
			{ unsaved && (
				<UnsavedBar
					saving={ settings.saving }
					onUndo={ settings.undo }
					onSave={ settings.save }
				/>
			) }
		</div>
	);
}
