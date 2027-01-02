import apiFetch from '@wordpress/api-fetch';
import { useRef, useState } from '@wordpress/element';

import {
	afterSave,
	idleTitle,
	LISTS,
	lostTitle,
	same,
	toFields,
	toSettings,
} from '../settings';
import { spoken } from './LineNotices';
import { useMessage } from './Notices';

const NAMES = Object.keys( LISTS );

// By list, what `of` gives for it.
const byList = ( of ) =>
	Object.fromEntries( NAMES.map( ( list ) => [ list, of( list ) ] ) );

/**
 * The settings, and what is changed and not saved yet. It is the page's, not
 * the tab's: what was typed is still there after a look at another tab, and is
 * saved or undone from any of them (UnsavedBar).
 *
 * They are saved through WordPress's own /wp/v2/settings: the server cleans
 * the pages, what it kept is shown back, and the lines it did not keep, or
 * that are of no use on this site, are listed under their box, with why.
 *
 * @param {Object}        boot   what the page opened with
 * @param {() => boolean} isOpen whether the Settings tab is the one shown
 * @param {() => void}    open   goes to the Settings tab
 */
export default function useSettings( boot, isOpen, open ) {
	const [ saved, setSaved ] = useState( boot.settings );
	const [ fields, setFields ] = useState( () => toFields( boot.settings ) );
	const [ saving, setSaving ] = useState( false );
	// By list, the lines saved that are of no use on this site, and those the last save did not keep: { line, why } each.
	const [ idle, setIdle ] = useState( {
		always: boot.neverPurged,
		never: boot.neverElsewhere,
	} );
	const [ notSaved, setNotSaved ] = useState( () => byList( () => [] ) );
	// What a screen reader is told of them, in a region of its own.
	const [ said, setSaid ] = useState( '' );
	// The save said something new about the lines of this list: the tab brings it into view.
	const news = useRef( '' );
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
		setNotSaved( byList( () => [] ) );
		setSaving( true );
		apiFetch( {
			path: '/wp/v2/settings',
			method: 'POST',
			data: { cipi_cache: toSettings( fields ) },
		} )
			.then( ( res ) => {
				const lost = byList(
					( list ) => res[ LISTS[ list ].lostIn ] || []
				);
				const now = byList(
					( list ) => res[ LISTS[ list ].idleIn ] || []
				);
				const isLost = ( list ) => lost[ list ].length > 0;
				const isNew = ( list ) =>
					now[ list ].length > 0 &&
					! same( now[ list ], idle[ list ] );
				news.current =
					NAMES.find( ( list ) => isLost( list ) || isNew( list ) ) ||
					'';
				setSaved( res.cipi_cache );
				setFields( ( form ) =>
					afterSave( form, fields, res.cipi_cache )
				);
				setNotSaved( lost );
				setIdle( now );
				if ( news.current && ! isOpen() ) {
					say(
						'warning',
						`${
							NAMES.some( isLost )
								? lostTitle( lost )
								: idleTitle( news.current, now[ news.current ] )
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
						NAMES.flatMap( ( list ) => [
							isLost( list ) &&
								spoken(
									lostTitle( { [ list ]: lost[ list ] } ),
									lost[ list ]
								),
							now[ list ].length > 0 &&
								spoken(
									idleTitle( list, now[ list ] ),
									now[ list ]
								),
						] )
							.filter( Boolean )
							.join( ' ' )
					);
				}
				// The notice of the lines not saved says that the rest is.
				if ( ! NAMES.some( isLost ) ) {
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
		forget: ( list ) =>
			setNotSaved( ( now ) => ( { ...now, [ list ]: [] } ) ),
		idle,
		said,
		news,
		byPointer,
	};
}
