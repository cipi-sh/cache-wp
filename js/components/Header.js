import { Button, Flex, Modal } from '@wordpress/components';
import { useState } from '@wordpress/element';

import Logo from './Logo';

/**
 * Which pages go, in the words of the question. On a multisite, those of this
 * site; the sites in folders under it stay only with a Cipi that can leave
 * them out.
 *
 * @param {Object}                     boot
 * @param {boolean}                    boot.multisite
 * @param {''|'kept'|'some'|'dropped'} boot.sitesUnder Admin::sitesUnder()
 * @param {boolean}                    takesExceptions Status::summary()
 * @return {string} a sentence or two
 */
function whatGoes( { multisite, sitesUnder }, takesExceptions ) {
	if ( ! multisite ) {
		return 'Every page leaves the cache.';
	}
	if ( ! sitesUnder ) {
		return 'Every page of this site leaves the cache. The other sites of the network keep theirs.';
	}
	if ( ! takesExceptions || sitesUnder === 'dropped' ) {
		return 'Every page of this site leaves the cache. The sites in folders under it lose theirs too.';
	}
	return sitesUnder === 'some'
		? 'Every page of this site leaves the cache. Some of the sites in folders under it lose theirs too.'
		: 'Every page of this site leaves the cache. The sites in folders under it keep theirs.';
}

/**
 * The band at the top of the page: the name, the version, and the one thing
 * that can be done from any tab — purging every page, asked once more first.
 * While it purges, the button is aria-disabled: a disabled one loses the focus.
 *
 * @param {Object}     props
 * @param {Object}     props.boot            what the page opened with
 * @param {boolean}    props.takesExceptions Cipi can leave other sites out of a purge
 * @param {boolean}    props.purging         every page is being purged
 * @param {boolean}    props.canPurge        nothing is being purged
 * @param {() => void} props.onPurge
 */
export default function Header( {
	boot,
	takesExceptions,
	purging,
	canPurge,
	onPurge,
} ) {
	const [ asking, setAsking ] = useState( false );

	return (
		<div className="cipi-header">
			<div className="cipi-header__title">
				<Logo />
				<h2>Cipi Cache</h2>
				<span className="cipi-header__version">{ boot.version }</span>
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
					title={
						<span lang="en">
							{ boot.multisite
								? 'Purge every page of this site?'
								: 'Purge every page?' }
						</span>
					}
					size="medium"
					onRequestClose={ () => setAsking( false ) }
				>
					<p className="cipi-modal__text" lang="en">
						{ whatGoes( boot, takesExceptions ) } Visitors get each
						one again as soon as WordPress makes it, so for a few
						minutes the site is slower. To refresh one page, purge
						its path instead.
					</p>
					<Flex justify="flex-end" gap={ 2 } lang="en">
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
