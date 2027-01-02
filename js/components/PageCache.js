import {
	Card,
	CardBody,
	CardHeader,
	VisuallyHidden,
} from '@wordpress/components';

import CopyCommand from './CopyCommand';

/**
 * How Cipi caches this site, as Cipi says it (Status::rows() on the server):
 * on or off, how long a page is kept, the size, on disk or in memory, the
 * paths never cached — each with the command that changes it. Only the
 * object cache takes a step in WordPress too. What needs a look is in bold.
 *
 * @param {Object}   props
 * @param {Object[]} props.rows { key, label, value, commands, hint, attention }
 */
export default function PageCache( { rows } ) {
	return (
		<Card className="cipi-card cipi-page-cache">
			<CardHeader>
				<h3>The page cache</h3>
			</CardHeader>
			<CardBody>
				<p className="cipi-card__intro">
					How Cipi caches this site. It is set on the server, not in
					WordPress: each line with the command next to it, or from
					the Cipi panel. Only the object cache takes a step in
					WordPress too.
				</p>
			</CardBody>
			<div className="cipi-table-wrap">
				<table className="cipi-table cipi-table--cache">
					<thead>
						<tr>
							<th scope="col">
								<VisuallyHidden>Setting</VisuallyHidden>
							</th>
							<th scope="col">Now</th>
							<th scope="col">To change it, on the server</th>
						</tr>
					</thead>
					<tbody>
						{ rows.map( ( row ) => (
							<tr key={ row.key }>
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
										<CopyCommand
											key={ command }
											command={ command }
										/>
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
