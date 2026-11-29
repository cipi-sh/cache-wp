import { Card, CardBody, CardHeader } from '@wordpress/components';

/**
 * The last purges, put into words by the server: when, why, what, and what
 * Cipi answered. On a phone each row reads as a list (see page.css).
 *
 * @param {Object}   props
 * @param {Object[]} props.rows
 */
export default function Log( { rows } ) {
	const when = 'When';
	const why = 'Why';
	const purged = 'Purged';
	const said = 'Cipi said';
	const failed = 'failed:';

	return (
		<Card className="cipi-card cipi-log">
			<CardHeader>
				<h3>{ 'Last purges' }</h3>
				{ rows.length > 0 && (
					<span className="cipi-count">{ rows.length }</span>
				) }
			</CardHeader>
			{ rows.length === 0 ? (
				<CardBody>
					<p className="cipi-empty">{ 'Nothing purged yet.' }</p>
				</CardBody>
			) : (
				<div className="cipi-table-wrap">
					<table className="cipi-table">
						<thead>
							<tr>
								<th scope="col" aria-hidden="true"></th>
								<th scope="col">{ when }</th>
								<th scope="col">{ why }</th>
								<th scope="col">{ purged }</th>
								<th scope="col">{ said }</th>
							</tr>
						</thead>
						<tbody>
							{ rows.map( ( row, i ) => (
								<tr key={ `${ row.time }-${ i }` }>
									<td className="cipi-table__state">
										<span
											className={ `cipi-dot is-${ row.ok ? 'success' : 'error' }` }
											title={ row.ok ? 'Done' : failed }
										/>
									</td>
									<td
										className="cipi-table__when"
										data-label={ when }
									>
										{ row.when }
									</td>
									<td data-label={ why }>{ row.why }</td>
									<td
										className="cipi-table__pages"
										data-label={ purged }
									>
										{ row.purged }
									</td>
									<td data-label={ said }>
										{ ! row.ok && (
											<strong>{ failed } </strong>
										) }
										{ row.output }
									</td>
								</tr>
							) ) }
						</tbody>
					</table>
				</div>
			) }
		</Card>
	);
}
