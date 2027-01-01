import apiFetch from '@wordpress/api-fetch';
import { useRef, useState } from '@wordpress/element';

import { afterSave, same, toFields, toSettings } from '../settings';
import { idleTitle, lostTitle, spoken } from './AlwaysNotices';
import { useMessage } from './Notices';

/**
 * The settings, and what is changed and not saved yet. It is the page's, not
 * the tab's: what was typed is still there after a look at another tab, and is
 * saved or undone from any of them (UnsavedBar).
 *
 * They are saved through WordPress's own /wp/v2/settings: the server cleans
 * the pages, what it kept is shown back, and the lines it did not keep, or
 * that are never purged on this site, are listed under the box, with why.
 *
 * @param {Object}        boot   what the page opened with
 * @param {() => boolean} isOpen whether the Settings tab is the one shown
 * @param {() => void}    open   goes to the Settings tab
 */
export default function useSettings( boot, isOpen, open ) {
	const [ saved, setSaved ] = useState( boot.settings );
	const [ fields, setFields ] = useState( () => toFields( boot.settings ) );
	const [ saving, setSaving ] = useState( false );
	// The lines of "Also purge" never purged on this site, and those the last save did not keep: { line, why } each.
	const [ neverPurged, setNeverPurged ] = useState( boot.neverPurged );
	const [ notSaved, setNotSaved ] = useState( [] );
	// What a screen reader is told of them, in a region of its own.
	const [ said, setSaid ] = useState( '' );
	// The save said something new about those lines: the tab brings them into view.
	const news = useRef( false );
	// The bar was pressed with a mouse or a finger, not with the keyboard.
	const byPointer = useRef( false );
	const { say, clear } = useMessage();
	const unsaved = saving || ! same( toSettings( fields ), saved );

	const undo = ( event ) => {
		if ( saving ) {
			return;
		}
		byPointer.current = event.detail > 0;
		setFields( toFields( saved ) );
	};

	const save = ( event ) => {
		if ( saving ) {
			return;
		}
		byPointer.current = event.detail > 0;
		clear();
		setSaid( '' );
		setNotSaved( [] );
		setSaving( true );
		apiFetch( {
			path: '/wp/v2/settings',
			method: 'POST',
			data: { cipi_cache: toSettings( fields ) },
		} )
			.then( ( res ) => {
				const lost = res.cipi_cache_not_saved || [];
				const idle = res.cipi_cache_never_purged || [];
				news.current =
					lost.length > 0 ||
					( idle.length > 0 && ! same( idle, neverPurged ) );
				setSaved( res.cipi_cache );
				setFields( ( now ) =>
					afterSave( now, fields, res.cipi_cache )
				);
				setNotSaved( lost );
				setNeverPurged( idle );
				if ( news.current && ! isOpen() ) {
					say(
						'warning',
						`${
							lost.length ? lostTitle( lost ) : idleTitle( idle )
						}.`,
						{
							actions: [
								{
									label: 'See why in Settings',
									onClick: () => {
										clear();
										open();
									},
								},
							],
						}
					);
					return;
				}
				if ( news.current ) {
					setSaid(
						[
							lost.length && spoken( lostTitle( lost ), lost ),
							idle.length && spoken( idleTitle( idle ), idle ),
						]
							.filter( Boolean )
							.join( ' ' )
					);
				}
				// The notice of the lines not saved says that the rest is.
				if ( lost.length === 0 ) {
					say( 'success', 'Settings saved.', { type: 'snackbar' } );
				}
			} )
			.catch( ( err ) =>
				say(
					'error',
					err.message || 'The settings could not be saved.'
				)
			)
			.finally( () => setSaving( false ) );
	};

	return {
		fields,
		change: ( changed ) =>
			setFields( ( now ) => ( { ...now, ...changed } ) ),
		saving,
		unsaved,
		// As saved, which is what WordPress goes by: not what is typed.
		enabled: saved.enabled,
		undo,
		save,
		notSaved,
		forget: () => setNotSaved( [] ),
		neverPurged,
		said,
		news,
		byPointer,
	};
}
