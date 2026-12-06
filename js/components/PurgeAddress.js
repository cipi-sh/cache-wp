import {
	Button,
	Card,
	CardBody,
	CardHeader,
	TextControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';

/**
 * Purges one address by hand: a page, every page under one, or a URL of the
 * site. The server checks it; what it does not take, it says why.
 *
 * @param {Object}                             props
 * @param {boolean}                            props.busy
 * @param {(page: string) => Promise<boolean>} props.onPurge
 */
export default function PurgeAddress( { busy, onPurge } ) {
	const [ page, setPage ] = useState( '' );

	const submit = ( event ) => {
		event.preventDefault();
		if ( page.trim() === '' || busy ) {
			return;
		}
		onPurge( page.trim() ).then( ( purged ) => purged && setPage( '' ) );
	};

	return (
		<Card className="cipi-card">
			<CardHeader>
				<h3>Purge an address</h3>
			</CardHeader>
			<CardBody>
				<form className="cipi-purge-address" onSubmit={ submit }>
					<div className="cipi-purge-address__row">
						<TextControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label="Address"
							placeholder="/hello-world/"
							value={ page }
							onChange={ setPage }
							autoComplete="off"
							spellCheck={ false }
							aria-describedby="cipi-purge-address-help"
						/>
						<Button
							__next40pxDefaultSize
							type="submit"
							variant="secondary"
							isBusy={ busy }
							disabled={ busy || page.trim() === '' }
						>
							Purge
						</Button>
					</div>
					{ /* Below the row, so the button lines up with the field, not with its help. */ }
					<p
						id="cipi-purge-address-help"
						className="components-base-control__help"
					>
						A page (<code>/hello-world/</code>), every page under
						one (<code>/blog/*</code>), or a URL of the site.
					</p>
				</form>
			</CardBody>
		</Card>
	);
}
