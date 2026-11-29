import { Notice, SnackbarList } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { store as noticesStore } from '@wordpress/notices';

/**
 * The page's notices: errors and warnings stay on the page, the rest goes by
 * as a snackbar.
 */
export default function Notices() {
	const notices = useSelect(
		( select ) => select( noticesStore ).getNotices(),
		[]
	);
	const { removeNotice } = useDispatch( noticesStore );

	return (
		<>
			{ notices
				.filter( ( notice ) => notice.type !== 'snackbar' )
				.map( ( notice ) => (
					<Notice
						key={ notice.id }
						status={ notice.status }
						actions={ notice.actions }
						onRemove={ () => removeNotice( notice.id ) }
					>
						{ notice.content }
					</Notice>
				) ) }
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
