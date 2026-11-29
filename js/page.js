/**
 * The Cipi Cache page: React with WordPress's own components.
 *
 * Built with `@wordpress/scripts` (npm run build) into assets/: the
 * `@wordpress/*` packages are not bundled, they are the scripts WordPress
 * already has (wp.element, wp.components…), listed in assets/page.asset.php.
 * What the page needs to open comes in window.cipiCache.
 */
import { createRoot } from '@wordpress/element';

import App from './components/App';
import './page.css';

const root = document.getElementById( 'cipi-cache-root' );
if ( root && window.cipiCache ) {
	createRoot( root ).render( <App boot={ window.cipiCache } /> );
}
