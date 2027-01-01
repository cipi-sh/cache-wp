import {
	Button,
	Card,
	CardBody,
	CardHeader,
	TextControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';

import { afterPurge } from '../answers';

/**
 * Purges one path by hand: a page, every page under one, or a URL of this
 * site. The server checks it; what it does not take, it says why.
 *
 * @param {Object}                            props
 * @param {boolean}                           props.busy     this path is being purged
 * @param {boolean}                           props.canPurge nothing is being purged
 * @param {(path: string) => Promise<Object>} props.onPurge
 */
export default function PurgePath( { busy, canPurge, onPurge } ) {
	// `invalid`: the server did not take it for a path of this site, until it changes.
	const [ field, setField ] = useState( { text: '', invalid: false } );
	const path = field.text;

	// The button is aria-disabled, not disabled, so it keeps the focus: this is what stops it.
	const submit = ( event ) => {
		event.preventDefault();
		if ( path.trim() === '' || ! canPurge ) {
			return;
		}
		onPurge( path.trim() ).then( ( answer ) =>
			setField( ( now ) => afterPurge( now, path, answer ) )
		);
	};

	return (
		<Card className="cipi-card">
			<CardHeader>
				<h3>Purge a path</h3>
			</CardHeader>
			<CardBody>
				<form className="cipi-purge-path" onSubmit={ submit }>
					<div className="cipi-purge-path__row">
						<TextControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label="Path"
							placeholder="/hello-world/"
							value={ path }
							onChange={ ( text ) =>
								setField( { text, invalid: false } )
							}
							aria-invalid={ field.invalid || undefined }
							autoComplete="off"
							spellCheck={ false }
							aria-describedby="cipi-purge-path-help"
						/>
						<Button
							__next40pxDefaultSize
							type="submit"
							variant="secondary"
							isBusy={ busy }
							aria-disabled={ ! canPurge || path.trim() === '' }
						>
							Purge
						</Button>
					</div>
					{ /* Below the row, so the button lines up with the field, not with its help. */ }
					<p
						id="cipi-purge-path-help"
						className="components-base-control__help"
					>
						A page (<code>/hello-world/</code>), every page under
						one (<code>/blog/*</code>), or a URL of this site.
					</p>
				</form>
			</CardBody>
		</Card>
	);
}
