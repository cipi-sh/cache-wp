import { Notice, SnackbarList } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { useEffect, useRef } from '@wordpress/element';
import { store as noticesStore } from '@wordpress/notices';

/**
 * One message at a time: a new one takes the place of the one before, as a
 * snackbar or as a notice, and what is asked next clears it. Two together
 * could say opposite things: "Settings saved." beside an error.
 *
 * @return {{say: (status: string, text: string, options?: Object) => void, clear: () => void}} `options` as createNotice() takes them
 */
export function useMessage() {
	const { createNotice, removeAllNotices } = useDispatch( noticesStore );
	// Without a type it removes only the notices that stay.
	const clear = () => {
		removeAllNotices();
		removeAllNotices( 'snackbar' );
	};
	const say = ( status, text, options ) => {
		clear();
		createNotice( status, text, options );
	};
	return { say, clear };
}

/**
 * The page's notices: errors and warnings stay on the page, the rest goes by
 * as a snackbar. One that stays is at the top of the tab, and what was pressed
 * can be a screen below, on a phone above all: the page scrolls to it, if it
 * is out of sight. Closed, it takes its button away: the focus goes to the tab
 * just above.
 */
export default function Notices() {
	const notices = useSelect(
		( select ) => select( noticesStore ).getNotices(),
		[]
	);
	const { removeNotice } = useDispatch( noticesStore );
	const staying = notices.filter( ( notice ) => notice.type !== 'snackbar' );
	const newest = staying[ staying.length - 1 ]?.id;
	const list = useRef();
	const byPointer = useRef( false );
	const close = ( id ) => {
		removeNotice( id );
		list.current
			?.closest( '.cipi-tabs' )
			?.querySelector( '[aria-selected="true"]' )
			// Closed with the mouse: the page stays where it is.
			?.focus( { preventScroll: byPointer.current } );
	};

	useEffect( () => {
		if ( newest ) {
			list.current?.lastElementChild?.scrollIntoView( {
				block: 'nearest',
			} );
		}
	}, [ newest ] );

	return (
		<>
			<div
				ref={ list }
				className="cipi-notices"
				onClickCapture={ ( event ) =>
					( byPointer.current = event.detail > 0 )
				}
			>
				{ staying.map( ( notice ) => (
					<Notice
						key={ notice.id }
						status={ notice.status }
						actions={ notice.actions }
						onRemove={ () => close( notice.id ) }
					>
						{ notice.content }
					</Notice>
				) ) }
			</div>
			<SnackbarList
				className="cipi-snackbars"
				notices={ notices.filter(
					( notice ) => notice.type === 'snackbar'
				) }
				onRemove={ removeNotice }
			/>
		</>
	);
}
