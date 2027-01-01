import {
	Card,
	CardBody,
	CardHeader,
	SearchControl,
	ToggleControl,
	VisuallyHidden,
} from '@wordpress/components';
import { useState } from '@wordpress/element';

export const NOTHING_YET =
	'Nothing purged yet. Publish or edit something, and its pages show up here.';

/**
 * The last purges, put into words by the server: when, what came of it, why,
 * and which pages. A search over them, and the failed ones alone. On a phone
 * each row reads as a list (see page.css).
 *
 * @param {Object}   props
 * @param {Object[]} props.rows
 */
export default function Log( { rows } ) {
	const when = 'When';
	const result = 'Result';
	const why = 'Why';
	// What Cipi was asked for: whether it was in the cache is in the result.
	const pages = 'Pages';
	const [ search, setSearch ] = useState( '' );
	const [ onlyFailed, setOnlyFailed ] = useState( false );
	const needle = search.trim().toLowerCase();
	const shown = rows.filter(
		( row ) =>
			( ! onlyFailed || ! row.ok ) &&
			( needle === '' ||
				`${ row.why } ${ row.purged } ${ row.result }`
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
					<VisuallyHidden role="status">
						{ ( needle !== '' || onlyFailed ) &&
							`${ shown.length } of ${ rows.length } purges shown` }
					</VisuallyHidden>
				</CardBody>
			) }
			{ shown.length === 0 ? (
				<CardBody>
					<p className="cipi-empty">
						{ rows.length === 0
							? NOTHING_YET
							: 'No purge matches.' }
					</p>
				</CardBody>
			) : (
				<div className="cipi-table-wrap">
					<table className="cipi-table cipi-table--log">
						<thead>
							<tr>
								<th scope="col">{ when }</th>
								<th scope="col">{ result }</th>
								<th scope="col">{ why }</th>
								<th scope="col">{ pages }</th>
							</tr>
						</thead>
						<tbody>
							{ shown.map( ( row, i ) => (
								<tr key={ `${ row.time }-${ i }` }>
									<td
										className="cipi-table__when"
										data-label={ when }
									>
										<time
											dateTime={ new Date(
												row.time * 1000
											).toISOString() }
											title={ row.when }
											// The month is in wp-admin's language, not in the page's.
											lang={
												document.documentElement.lang
											}
										>
											{ row.date }
										</time>
									</td>
									<td data-label={ result }>
										<span className="cipi-table__result">
											<span
												className={ `cipi-dot is-${ row.tone }` }
											/>
											{ ! row.ok && (
												<strong>Failed: </strong>
											) }
											{ row.result }
										</span>
									</td>
									<td data-label={ why }>{ row.why }</td>
									<td
										className="cipi-table__pages"
										data-label={ pages }
									>
										{ row.purged }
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
