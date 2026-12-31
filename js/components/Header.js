import { Button, Flex, Modal } from '@wordpress/components';
import { useState } from '@wordpress/element';

import Logo from './Logo';

/**
 * The band at the top of the page: the name, the version, and the one thing
 * that can be done from any tab — purging every page, asked once more first.
 * While it purges, the button is aria-disabled: a disabled one loses the focus.
 *
 * @param {Object}     props
 * @param {string}     props.version
 * @param {boolean}    props.purging  every page is being purged
 * @param {boolean}    props.canPurge nothing is being purged
 * @param {() => void} props.onPurge
 */
export default function Header( { version, purging, canPurge, onPurge } ) {
	const [ asking, setAsking ] = useState( false );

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
					onClick={ () => canPurge && setAsking( true ) }
					isBusy={ purging }
					aria-disabled={ ! canPurge }
				>
					Purge every page
				</Button>
			</div>
			{ asking && (
				<Modal
					title="Purge every page?"
					size="medium"
					onRequestClose={ () => setAsking( false ) }
				>
					<p className="cipi-modal__text">
						Every page leaves the cache. Visitors get each one again
						as soon as WordPress makes it, so for a few minutes the
						site is slower. To refresh one page, purge its path
						instead.
					</p>
					<Flex justify="flex-end" gap={ 2 }>
						<Button
							__next40pxDefaultSize
							variant="tertiary"
							onClick={ () => setAsking( false ) }
						>
							Cancel
						</Button>
						<Button
							__next40pxDefaultSize
							variant="primary"
							onClick={ () => {
								setAsking( false );
								onPurge();
							} }
						>
							Purge every page
						</Button>
					</Flex>
				</Modal>
			) }
		</div>
	);
}
