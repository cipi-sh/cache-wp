import apiFetch from '@wordpress/api-fetch';
import {
	BaseControl,
	Card,
	CardBody,
	CardHeader,
	CheckboxControl,
	RadioControl,
	TextareaControl,
	ToggleControl,
	VisuallyHidden,
} from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';

import AlwaysNotices, { idleTitle, lostTitle, spoken } from './AlwaysNotices';
import { useMessage } from './Notices';
import UnsavedBar from './UnsavedBar';

const linesOf = ( text ) =>
	text
		.split( /\r?\n/ )
		.map( ( line ) => line.trim() )
		.filter( Boolean );

const same = ( a, b ) => JSON.stringify( a ) === JSON.stringify( b );

/**
 * The settings, saved through WordPress's own /wp/v2/settings: the server
 * cleans the pages, what it kept is shown back, and the lines it did not keep,
 * or that are never purged on this site, are listed under the box, with why. A
 * change brings up the bar that saves it or undoes it (UnsavedBar).
 *
 * @param {Object}                                   props
 * @param {Object}                                   props.saved       the settings as stored: { enabled, mode, always, site_wide }
 * @param {Array}                                    props.neverPurged the pages of `always` never purged on this site: { line, why } each
 * @param {Array}                                    props.groups      what is on every page, by group: [ id, label ] each
 * @param {(settings: Object, never: Array) => void} props.onSaved     takes the settings as stored, and what of them is never purged
 */
export default function Settings( { saved, neverPurged, groups, onSaved } ) {
	const [ enabled, setEnabled ] = useState( saved.enabled );
	const [ mode, setMode ] = useState( saved.mode );
	const [ always, setAlways ] = useState( saved.always.join( '\n' ) );
	const [ siteWide, setSiteWide ] = useState( saved.site_wide );
	const [ saving, setSaving ] = useState( false );
	// The lines of "Also purge" the last save did not keep: { line, why } each.
	const [ notSaved, setNotSaved ] = useState( [] );
	const alwaysBox = useRef();
	const alwaysNotices = useRef();
	// The save said something new about those lines.
	const news = useRef( false );
	// What a screen reader is told of them, in a region of its own.
	const [ said, setSaid ] = useState( '' );
	const { say, clear } = useMessage();
	const value = {
		enabled,
		mode,
		always: linesOf( always ),
		site_wide: siteWide,
	};
	const changed = ! same( value, saved );
	const unsaved = changed || saving;

	// The bar goes away with the button that was pressed: the focus goes back
	// to the setting changed last, or to the title when that one is gone. With
	// a mouse or a finger, to the title: in the box it would open a keyboard.
	const title = useRef();
	const last = useRef();
	const byPointer = useRef( false );
	const wasUnsaved = useRef( false );
	useEffect( () => {
		const doc = title.current.ownerDocument;
		const lost = ! doc.activeElement || doc.activeElement === doc.body;
		if ( wasUnsaved.current && ! unsaved && lost ) {
			if ( ! byPointer.current ) {
				last.current?.focus();
			}
			if ( byPointer.current || doc.activeElement !== last.current ) {
				// Pressed with the mouse: the page stays where it is.
				title.current.focus( { preventScroll: byPointer.current } );
			}
		}
		wasUnsaved.current = unsaved;
	}, [ unsaved ] );

	const undo = ( event ) => {
		if ( saving ) {
			return;
		}
		byPointer.current = event.detail > 0;
		setEnabled( saved.enabled );
		setMode( saved.mode );
		setAlways( saved.always.join( '\n' ) );
		setSiteWide( saved.site_wide );
	};

	// Brought into view, if they are not. Last, once the save is over: what
	// moves the focus then has moved it.
	useEffect( () => {
		if ( ! saving && news.current ) {
			news.current = false;
			alwaysNotices.current?.firstElementChild?.scrollIntoView( {
				block: 'nearest',
			} );
		}
	}, [ saving ] );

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
			data: { cipi_cache: value },
		} )
			.then( ( res ) => {
				const stored = res.cipi_cache;
				// What was changed while it saved stays, not saved yet.
				setAlways( ( now ) =>
					now === always ? stored.always.join( '\n' ) : now
				);
				setSiteWide( ( now ) =>
					now === siteWide ? stored.site_wide : now
				);
				const lost = res.cipi_cache_not_saved || [];
				const idle = res.cipi_cache_never_purged || [];
				news.current =
					lost.length > 0 ||
					( idle.length > 0 && ! same( idle, neverPurged ) );
				setNotSaved( lost );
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
				onSaved( stored, idle );
				// The notice of the lines not saved says that the rest is.
				if ( lost.length === 0 ) {
					say( 'success', 'Settings saved.', {
						type: 'snackbar',
					} );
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

	return (
		<Card className="cipi-card cipi-settings-card">
			<CardHeader>
				<h3 ref={ title } tabIndex={ -1 }>
					{ 'Settings' }
				</h3>
			</CardHeader>
			<CardBody
				className="cipi-settings"
				onChange={ ( event ) => ( last.current = event.target ) }
			>
				<p className="cipi-card__intro">
					This site&apos;s pages are kept by nginx on the Cipi server,
					and visitors get them without PHP running. When something
					changes in WordPress, this plugin purges{ ' ' }
					<em>the pages that change touches</em> — the post, its
					categories and tags, its author, its archives, the home
					page, the feeds, the sitemaps — and leaves the rest of the
					cache warm.
				</p>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ 'Purge when content changes' }
					checked={ enabled }
					onChange={ setEnabled }
				/>
				<RadioControl
					label={ 'What to purge' }
					selected={ mode }
					disabled={ ! enabled }
					onChange={ setMode }
					options={ [
						{
							value: 'smart',
							label: 'The pages a change touches (recommended)',
						},
						{
							value: 'all',
							label: 'Every page, on any change (simple; for a small site)',
						},
					] }
				/>
				<TextareaControl
					__nextHasNoMarginBottom
					ref={ alwaysBox }
					className="cipi-always"
					label={ 'Also purge, every time' }
					help={
						<>
							One per line, up to 50: a path (<code>/shop/</code>
							), every page under one (<code>/events/*</code>), or
							a full URL. For pages that show content from
							elsewhere — a block of latest posts on a landing
							page.
						</>
					}
					placeholder={ '/shop/\n/events/*' }
					rows={ 4 }
					value={ always }
					onChange={ setAlways }
				/>
				{ notSaved.length + neverPurged.length > 0 && (
					<div className="cipi-always-notices" ref={ alwaysNotices }>
						<AlwaysNotices
							notSaved={ notSaved }
							neverPurged={ neverPurged }
							onClose={ () => {
								setNotSaved( [] );
								// The button closed is gone: to the box, where the lines are typed again.
								alwaysBox.current?.focus();
							} }
						/>
					</div>
				) }
				{ mode === 'smart' && (
					<BaseControl
						__nextHasNoMarginBottom
						className="cipi-site-wide"
						help={
							'They are on every page. Turn one off only when it changes often on this site and shows nothing new to a visitor: the pages in the cache then wait for the time a page is kept.'
						}
					>
						<fieldset>
							<BaseControl.VisualLabel as="legend">
								{ 'Purge every page when these change' }
							</BaseControl.VisualLabel>
							{ groups.map( ( [ id, label ] ) => (
								<CheckboxControl
									__nextHasNoMarginBottom
									key={ id }
									label={ label }
									checked={ siteWide[ id ] !== false }
									disabled={ ! enabled }
									onChange={ ( on ) =>
										setSiteWide( {
											...siteWide,
											[ id ]: on,
										} )
									}
								/>
							) ) }
						</fieldset>
					</BaseControl>
				) }
			</CardBody>
			{ /* Always there, so what comes into it is said: the bar is at the end of the document. */ }
			<VisuallyHidden role="status">
				{ unsaved &&
					'Unsaved changes. Undo and Save changes are at the end of the page.' }
			</VisuallyHidden>
			<VisuallyHidden role="status">{ said }</VisuallyHidden>
			{ unsaved && (
				<UnsavedBar saving={ saving } onUndo={ undo } onSave={ save } />
			) }
		</Card>
	);
}
