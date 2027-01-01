import {
	Card,
	CardBody,
	CardHeader,
	SearchControl,
	ToggleControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';

/**
 * The last purges, put into words by the server: when, why, which pages, and
 * what Cipi answered. A search over why and what, and the failed ones alone. On a
 * phone each row reads as a list (see page.css).
 *
 * @param {Object}   props
 * @param {Object[]} props.rows
 */
export default function Log( { rows } ) {
	const when = 'When';
	const why = 'Why';
	// What Cipi was asked for: whether it was in the cache is in its answer.
	const pages = 'Pages';
	const said = 'Cipi said';
	const failed = 'failed:';
	const [ search, setSearch ] = useState( '' );
	const [ onlyFailed, setOnlyFailed ] = useState( false );
	const needle = search.trim().toLowerCase();
	const shown = rows.filter(
		( row ) =>
			( ! onlyFailed || ! row.ok ) &&
			( needle === '' ||
				`${ row.why } ${ row.purged } ${ row.output }`
					.toLowerCase()
					.includes( needle ) )
	);
	const failures = rows.filter( ( row ) => ! row.ok ).length;

	return (
		<Card className="cipi-card cipi-log">
			<CardHeader>
				<h3>{ 'Last purges' }</h3>
				{ rows.length > 0 && (
					<span className="cipi-count">{ rows.length }</span>
				) }
			</CardHeader>
			{ rows.length > 0 && (
				<CardBody className="cipi-log__tools">
					<SearchControl
						__nextHasNoMarginBottom
						label="Search the log"
						placeholder="A page, a reason…"
						value={ search }
						onChange={ setSearch }
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ `Failed only (${ failures })` }
						checked={ onlyFailed }
						onChange={ setOnlyFailed }
						disabled={ failures === 0 && ! onlyFailed }
					/>
				</CardBody>
			) }
			{ rows.length === 0 || shown.length === 0 ? (
				<CardBody>
					<p className="cipi-empty">
						{ rows.length === 0
							? 'Nothing purged yet.'
							: 'No purge matches.' }
					</p>
				</CardBody>
			) : (
				<div className="cipi-table-wrap">
					<table className="cipi-table">
						<thead>
							<tr>
								<th scope="col" aria-hidden="true"></th>
								<th scope="col">{ when }</th>
								<th scope="col">{ why }</th>
								<th scope="col">{ pages }</th>
								<th scope="col">{ said }</th>
							</tr>
						</thead>
						<tbody>
							{ shown.map( ( row, i ) => (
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
										data-label={ pages }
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
