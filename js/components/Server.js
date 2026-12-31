import { Card, CardBody, CardHeader } from '@wordpress/components';

import Badge from './Badge';
import CheckPage from './CheckPage';
import NeverCached from './NeverCached';
import PageCache from './PageCache';

/**
 * The server's tab: how Cipi caches this site, with the commands that change
 * it; whether a page is cached; what Cipi never caches; how WordPress reaches
 * Cipi. All of it is set on the server, none of it in WordPress.
 *
 * @param {Object}   props
 * @param {Object}   props.boot
 * @param {Object[]} props.rows  Status::rows()
 * @param {string}   props.state the page cache, as Status::summary() has it
 */
export default function Server( { boot, rows, state } ) {
	const facts = [
		[
			'Cipi app',
			<>
				<code>{ boot.app }</code>
				{ ! boot.validApp && (
					<p className="cipi-warning">
						<strong>not an app name</strong>: define{ ' ' }
						<code>CIPI_CACHE_APP</code> in wp-config.php
					</p>
				) }
			</>,
		],
		[ 'Command', <code key="command">{ boot.command }</code> ],
		[
			'PHP may run it',
			boot.canRun ? (
				<Badge tone="success">yes</Badge>
			) : (
				<Badge tone="error">
					<strong>no</strong> — proc_open and exec are disabled for
					this site
				</Badge>
			),
		],
	];

	return (
		<>
			<PageCache rows={ rows } />
			{ /* With the cache off, no page is cached: nothing to check. Unknown is a Cipi that did not answer. */ }
			{ [ 'on', 'unknown' ].includes( state ) && (
				<CheckPage
					home={ boot.home }
					app={ boot.app }
					state={ state }
				/>
			) }
			<NeverCached app={ boot.app } />
			<Card className="cipi-card cipi-reach">
				<CardHeader>
					<h3>How WordPress reaches Cipi</h3>
				</CardHeader>
				<CardBody>
					<dl className="cipi-facts">
						{ facts.map( ( [ term, value ] ) => (
							<div key={ term } className="cipi-facts__row">
								<dt>{ term }</dt>
								<dd>{ value }</dd>
							</div>
						) ) }
					</dl>
				</CardBody>
			</Card>
		</>
	);
}
