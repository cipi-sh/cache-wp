import { Button } from '@wordpress/components';

import Logo from './Logo';

/**
 * The band at the top of both pages: the name, the version, and what can be
 * done at once.
 *
 * @param {Object}     props
 * @param {string}     props.version
 * @param {boolean}    props.checking
 * @param {boolean}    props.purging  every page is being purged
 * @param {boolean}    props.canPurge nothing is being purged
 * @param {() => void} props.onCheck
 * @param {() => void} props.onPurge
 */
export default function Header( {
	version,
	checking,
	purging,
	canPurge,
	onCheck,
	onPurge,
} ) {
	return (
		<div className="cipi-header">
			<div className="cipi-header__title">
				<Logo />
				<h2>Cipi Cache</h2>
				<span className="cipi-header__version">{ version }</span>
			</div>
			<div className="cipi-header__actions">
				<Button
					__next40pxDefaultSize
					variant="secondary"
					onClick={ onCheck }
					isBusy={ checking }
					disabled={ checking }
				>
					{ 'Check the connection' }
				</Button>
				<Button
					__next40pxDefaultSize
					variant="primary"
					onClick={ onPurge }
					isBusy={ purging }
					disabled={ ! canPurge }
				>
					{ 'Purge every page' }
				</Button>
			</div>
		</div>
	);
}
