/**
 * A coloured dot and a few words: how a thing stands.
 *
 * @param {Object}                                props
 * @param {'success'|'warning'|'error'|'neutral'} props.tone
 * @param {Element}                               props.children
 */
export default function Badge( { tone, children } ) {
	return <span className={ `cipi-badge is-${ tone }` }>{ children }</span>;
}
