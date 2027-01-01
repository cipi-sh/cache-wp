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
import { useEffect, useRef } from '@wordpress/element';

import AlwaysNotices from './AlwaysNotices';

// What is in a group and its name does not say.
const ALSO = {
	templates: 'Also the synced patterns in them, and Elementor’s CSS files.',
};

/**
 * The form of the settings. What it shows and what it changes is the page's
 * (useSettings): a change brings up the bar that saves it or undoes it.
 *
 * @param {Object} props
 * @param {Object} props.settings as useSettings() gives them
 * @param {Array}  props.groups   what is on every page, by group: [ id, label ] each
 */
export default function Settings( { settings, groups } ) {
	const {
		fields: { enabled, mode, always, site_wide: siteWide },
		change,
		saving,
		unsaved,
		notSaved,
		forget,
		neverPurged,
		said,
		news,
		byPointer,
	} = settings;
	const alwaysBox = useRef();
	const alwaysNotices = useRef();

	// The bar goes away with the button that was pressed: the focus goes back
	// to the setting changed last, or to the title when that one is gone. With
	// a mouse or a finger, to the title: in the box it would open a keyboard.
	const title = useRef();
	const last = useRef();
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
	}, [ unsaved, byPointer ] );

	// Brought into view, if they are not. Last, once the save is over: what
	// moves the focus then has moved it. Or as the tab opens, when they were
	// saved from another one.
	useEffect( () => {
		if ( ! saving && news.current ) {
			news.current = false;
			window.requestAnimationFrame( () =>
				alwaysNotices.current?.firstElementChild?.scrollIntoView( {
					block: 'nearest',
				} )
			);
		}
	}, [ saving, news ] );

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
					When something changes in WordPress, this plugin purges the
					pages that change touches, and leaves the rest of the cache
					as it is.
				</p>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ 'Purge when content changes' }
					checked={ enabled }
					onChange={ ( on ) => change( { enabled: on } ) }
				/>
				<RadioControl
					label={ 'What to purge' }
					help={
						'The pages a change touches: the post, its categories and tags, its author, its archives, the home page, the feeds and the sitemaps.'
					}
					selected={ mode }
					disabled={ ! enabled }
					onChange={ ( to ) => change( { mode: to } ) }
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
					onChange={ ( text ) => change( { always: text } ) }
					// Reached with Tab, a browser brings into view the line of the cursor: here, the whole box.
					onKeyUp={ ( event ) =>
						event.key === 'Tab' &&
						event.target.scrollIntoView( { block: 'nearest' } )
					}
				/>
				{ notSaved.length + neverPurged.length > 0 && (
					<div className="cipi-always-notices" ref={ alwaysNotices }>
						<AlwaysNotices
							notSaved={ notSaved }
							neverPurged={ neverPurged }
							onClose={ () => {
								forget();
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
									help={ ALSO[ id ] }
									onChange={ ( on ) =>
										change( {
											site_wide: {
												...siteWide,
												[ id ]: on,
											},
										} )
									}
								/>
							) ) }
						</fieldset>
					</BaseControl>
				) }
			</CardBody>
			{ /* Always there, so what comes into it is said. */ }
			<VisuallyHidden role="status">{ said }</VisuallyHidden>
		</Card>
	);
}
