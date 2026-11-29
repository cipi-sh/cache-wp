import { Card, CardBody, CardHeader } from '@wordpress/components';

import Badge from './Badge';

const TONES = { ok: 'success', off: 'warning', error: 'error' };

/**
 * Where the site stands: the app, the command, whether PHP may run it, and
 * what the last check found.
 *
 * @param {Object}      props
 * @param {Object}      props.boot       what the page opened with
 * @param {Object|null} props.connection the last check: { state, text }
 */
export default function Status( { boot, connection } ) {
	const rows = [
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
		[
			'Connection',
			connection ? (
				<div>
					<Badge tone={ TONES[ connection.state ] }>
						{ connection.text }
					</Badge>
				</div>
			) : (
				<Badge tone="neutral">Not checked yet</Badge>
			),
		],
	];

	return (
		<Card className="cipi-card">
			<CardHeader>
				<h3>Status</h3>
			</CardHeader>
			<CardBody>
				<dl className="cipi-facts">
					{ rows.map( ( [ term, value ] ) => (
						<div key={ term } className="cipi-facts__row">
							<dt>{ term }</dt>
							<dd>{ value }</dd>
						</div>
					) ) }
				</dl>
			</CardBody>
		</Card>
	);
}
