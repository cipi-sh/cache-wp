/**
 * Cipi's mark, as cipi.sh draws it: four squares, the top right one the
 * signal, with a prompt.
 */
export default function Logo() {
	return (
		<svg
			className="cipi-header__logo"
			viewBox="0 0 64 64"
			aria-hidden="true"
			focusable="false"
		>
			<rect x="2" y="2" width="28" height="28" className="is-ink" />
			<rect x="34" y="2" width="28" height="28" className="is-signal" />
			<rect x="2" y="34" width="28" height="28" className="is-ink" />
			<rect x="34" y="34" width="28" height="28" className="is-ink" />
			<path
				d="M40 9l7 7-7 7"
				fill="none"
				strokeWidth="4"
				className="is-prompt"
			/>
			<rect
				x="49"
				y="20"
				width="8"
				height="4"
				className="is-prompt-fill"
			/>
		</svg>
	);
}
