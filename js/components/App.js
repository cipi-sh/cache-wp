import apiFetch from '@wordpress/api-fetch';
import { useDispatch } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { store as noticesStore } from '@wordpress/notices';

import Header from './Header';
import Log from './Log';
import NeverCached from './NeverCached';
import Notices from './Notices';
import PageCache from './PageCache';
import PurgePath from './PurgePath';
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
	// What is being purged: 'all', 'path', or nothing.
	const [ purging, setPurging ] = useState( null );
	const { createNotice, removeAllNotices } = useDispatch( noticesStore );
	const failed = ( err ) =>
		createNotice( 'error', err.message || 'The request failed.' );

	const check = () => {
		removeAllNotices();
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
		removeAllNotices();
		setPurging( path ? 'path' : 'all' );
		return apiFetch( {
			path: '/cipi-cache/v1/purge',
			method: 'POST',
			data: path ? { path } : {},
		} )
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
				return res.ok;
			} )
			.catch( ( err ) => {
				failed( err );
				return false;
			} )
			.finally( () => setPurging( null ) );
	};

	return (
		<div className="cipi-app">
			<Header
				version={ boot.version }
				checking={ checking }
				purging={ purging === 'all' }
				canPurge={ ! purging }
				onCheck={ check }
				onPurge={ () => purge() }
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
							<div className="cipi-column">
								<Status
									boot={ boot }
									connection={ connection }
								/>
								<PurgePath
									busy={ purging === 'path' }
									canPurge={ ! purging }
									onPurge={ purge }
								/>
							</div>
							<Settings
								saved={ saved }
								groups={ boot.siteWide }
								onSaved={ setSaved }
							/>
						</div>
						<PageCache rows={ cache } />
						<NeverCached app={ boot.app } />
					</>
				) }
			</div>
		</div>
	);
}
