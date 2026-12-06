import apiFetch from '@wordpress/api-fetch';
import { useDispatch } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { store as noticesStore } from '@wordpress/notices';

import Header from './Header';
import Log from './Log';
import NeverCached from './NeverCached';
import Notices from './Notices';
import PageCache from './PageCache';
import Settings from './Settings';
import Status from './Status';

/**
 * Both pages of Cipi Cache, as boot.view says: the settings (with the status,
 * how Cipi caches the site and what it never caches) or the log. Check and purge go through
 * cipi-cache/v1 and answer in place.
 *
 * @param {Object} props
 * @param {Object} props.boot what the page opened with (window.cipiCache)
 */
export default function App( { boot } ) {
	const [ saved, setSaved ] = useState( boot.settings );
	const [ log, setLog ] = useState( boot.log );
	const [ cache, setCache ] = useState( boot.cache );
	const [ connection, setConnection ] = useState( null );
	const [ checking, setChecking ] = useState( false );
	const [ purging, setPurging ] = useState( false );
	const { createNotice } = useDispatch( noticesStore );
	const failed = ( err ) =>
		createNotice( 'error', err.message || 'The request failed.' );

	const check = () => {
		setChecking( true );
		apiFetch( { path: '/cipi-cache/v1/check', method: 'POST' } )
			.then( ( res ) => {
				setConnection( res );
				setCache( res.cache );
				const status =
					{ ok: 'success', off: 'warning' }[ res.state ] || 'error';
				createNotice( status, res.text, {
					type: res.state === 'ok' ? 'snackbar' : 'default',
				} );
			} )
			.catch( failed )
			.finally( () => setChecking( false ) );
	};

	const purge = () => {
		setPurging( true );
		apiFetch( { path: '/cipi-cache/v1/purge', method: 'POST' } )
			.then( ( res ) => {
				setLog( res.log );
				// On the settings page the log is not in sight: the notice leads to it.
				const actions =
					boot.view === 'log'
						? []
						: [ { label: 'See the log', url: boot.logUrl } ];
				createNotice( res.ok ? 'success' : 'error', res.text, {
					type: res.ok ? 'snackbar' : 'default',
					actions,
				} );
			} )
			.catch( failed )
			.finally( () => setPurging( false ) );
	};

	return (
		<div className="cipi-app">
			<Header
				version={ boot.version }
				checking={ checking }
				purging={ purging }
				onCheck={ check }
				onPurge={ purge }
			/>
			<div className="cipi-body">
				<Notices />
				{ boot.view === 'log' ? (
					<Log rows={ log } />
				) : (
					<>
						<p className="cipi-intro">
							This site&apos;s pages are kept by nginx on the Cipi
							server, and visitors get them without PHP running.
							When something changes in WordPress, this plugin
							purges <em>the pages that change touches</em> — the
							post, its categories and tags, its author, its
							archives, the home page, the feeds, the sitemaps —
							and leaves the rest of the cache warm.
						</p>
						<div className="cipi-grid">
							<Status boot={ boot } connection={ connection } />
							<Settings saved={ saved } onSaved={ setSaved } />
						</div>
						<PageCache rows={ cache } />
						<NeverCached app={ boot.app } />
					</>
				) }
			</div>
		</div>
	);
}
