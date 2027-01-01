import { Button } from '@wordpress/components';
import { createPortal, useEffect } from '@wordpress/element';

/**
 * The bar that comes up as soon as a setting changes: what is not saved yet,
 * and the two ways out. While it is there, leaving the page asks first.
 * While it saves, the buttons are aria-disabled, not disabled: a disabled one
 * loses the focus, and the next Tab starts from the top of the page. What they
 * call does nothing then. It is out of the page's own element, whose language
 * it does not take: it says its own.
 *
 * @param {Object}                      props
 * @param {boolean}                     props.saving
 * @param {(event: MouseEvent) => void} props.onUndo
 * @param {(event: MouseEvent) => void} props.onSave
 */
export default function UnsavedBar( { saving, onUndo, onSave } ) {
	useEffect( () => {
		const ask = ( event ) => {
			event.preventDefault();
			// Older browsers show the dialog only when a value is returned.
			event.returnValue = '';
		};
		window.addEventListener( 'beforeunload', ask );
		return () => window.removeEventListener( 'beforeunload', ask );
	}, [] );

	return createPortal(
		<div
			className="cipi-unsaved"
			lang="en"
			role="region"
			aria-label={ 'Unsaved changes' }
		>
			<span className="cipi-unsaved__text">
				<span className="cipi-unsaved__dot" aria-hidden="true" />
				{ 'Unsaved changes' }
			</span>
			<div className="cipi-unsaved__actions">
				<Button
					__next40pxDefaultSize
					variant="tertiary"
					className="cipi-unsaved__undo"
					onClick={ onUndo }
					aria-disabled={ saving }
				>
					{ 'Undo' }
				</Button>
				<Button
					__next40pxDefaultSize
					variant="primary"
					onClick={ onSave }
					isBusy={ saving }
					aria-disabled={ saving }
				>
					{ 'Save changes' }
				</Button>
			</div>
		</div>,
		document.body
	);
}
