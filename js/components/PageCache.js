import { Card, CardBody, CardHeader } from '@wordpress/components';
import { Fragment } from '@wordpress/element';

// On a phone a command goes to the next line between its words, never inside one (--no-deploy-clear).
const words = ( command ) =>
	command.split( ' ' ).map( ( word, i ) => (
		<Fragment key={ i }>
			{ i > 0 && ' ' }
			<span className="cipi-nobr">{ word }</span>
		</Fragment>
	) );

/**
 * How Cipi caches this site, as Cipi says it (Status::rows() on the server):
 * on or off, how long a page is kept, the size, on disk or in memory, the
 * paths never cached — each with the command that changes it. None of it is
 * set in WordPress. What needs a look is in bold.
 *
 * @param {Object}   props
 * @param {Object[]} props.rows { label, value, commands, hint, attention }
 */
export default function PageCache( { rows } ) {
	return (
		<Card className="cipi-card cipi-page-cache">
			<CardHeader>
				<h3>The page cache</h3>
			</CardHeader>
			<CardBody>
				<p className="cipi-card__intro">
					How Cipi caches this site. None of it is set in WordPress:
					each line is changed on the server, with the command next to
					it, or from the Cipi panel.
				</p>
			</CardBody>
			<div className="cipi-table-wrap">
				<table className="cipi-table cipi-table--cache">
					<thead>
						<tr>
							<th scope="col"></th>
							<th scope="col">Now</th>
							<th scope="col">To change it, on the server</th>
						</tr>
					</thead>
					<tbody>
						{ rows.map( ( row ) => (
							<tr key={ row.label }>
								<th scope="row">{ row.label }</th>
								<td data-label="Now">
									{ row.attention ? (
										<strong>{ row.value }</strong>
									) : (
										row.value
									) }
								</td>
								<td
									className="cipi-table__commands"
									data-label="To change it, on the server"
								>
									{ row.commands.map( ( command ) => (
										<code key={ command }>
											{ words( command ) }
										</code>
									) ) }
									{ row.hint && (
										<span className="cipi-hint">
											{ row.hint }
										</span>
									) }
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			</div>
		</Card>
	);
}
