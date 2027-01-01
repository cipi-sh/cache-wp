import { Card, CardBody, CardHeader } from '@wordpress/components';

/**
 * What Cipi never caches, on any site: the rules nginx has for every app,
 * always on, whatever the app's settings (lib/cache.sh in Cipi). Fixed text,
 * so it is there even when Cipi does not say how the cache is set up. The
 * paths and cookies of this site's own are in The page cache, with their
 * commands. Next to each, the word X-Cache-Skip has for it (from Cipi 6.0.5).
 *
 * @param {Object} props
 * @param {string} props.app the Cipi app, for the command
 */
export default function NeverCached( { app } ) {
	const items = [
		[
			'Signed-in visitors',
			'cookie',
			'Anyone logged in, who has left a comment, or who sends a cookie of a cart, a session or this site’s own.',
		],
		[
			'Admin and login',
			'uri',
			'wp-admin, the login page, the REST API and WordPress’s cron.',
		],
		[ 'Forms and orders', '', 'Anything sent rather than read.' ],
		[
			'Tokens and passwords',
			'auth',
			'API calls with a token, and a whole site behind a password (basic auth).',
		],
		[
			'Searches and filters',
			'args',
			'Any address with a query string. Links from ads (utm_, fbclid, gclid) are cached all the same.',
		],
		[
			'Private pages',
			'',
			<>
				Pages that ask not to be kept: they set a cookie, say{ ' ' }
				<span className="cipi-nobr">no-store</span>, or define
				DONOTCACHEPAGE.
			</>,
		],
		[
			'Paths of this site',
			'exclude',
			<>
				Added on the server, listed in <em>The page cache</em>:
				<code>
					sudo cipi cache { app } exclude add{ ' ' }
					<span className="cipi-nobr">&lt;path&gt;</span>
				</code>
			</>,
		],
	];

	return (
		<Card className="cipi-card cipi-never">
			<CardHeader>
				<h3>What Cipi never caches</h3>
			</CardHeader>
			<CardBody>
				<p className="cipi-card__intro">
					On every Cipi site these always reach WordPress. The rules
					are Cipi&apos;s, and always on. Where a name has a word next
					to it, that is what <code>X-Cache-Skip</code> says.
				</p>
				<ul className="cipi-never__list">
					{ items.map( ( [ title, word, text ] ) => (
						<li key={ title }>
							<strong>{ title }</strong>
							{ word && (
								<>
									{ ' ' }
									<code>{ word }</code>
								</>
							) }
							<span>{ text }</span>
						</li>
					) ) }
				</ul>
			</CardBody>
		</Card>
	);
}
