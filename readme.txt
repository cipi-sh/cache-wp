=== Cipi Cache ===
Contributors: cipi
Tags: cache, nginx, purge, page cache, cipi
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 8.1
Stable tag: 1.1.0
License: MIT
License URI: https://opensource.org/licenses/MIT

Purges the pages of Cipi's nginx page cache that a change touches — the post, its archives, the home page, the feeds — and leaves the rest warm.

== Description ==

On a Cipi server (https://cipi.sh), `cipi cache <app> on` has nginx keep the pages WordPress makes and answer visitors without running PHP. This plugin purges, when something changes, the pages that change touches:

* a post: its page, its categories, tags and terms, its author, its year, its type's archive, the home page, the blog page, the feeds, the sitemaps — and its old address after a change of slug;
* a comment: its post and the comments feed;
* a term: itself, its parents and the listings;
* WooCommerce stock: the product, its categories, the shop;
* a menu, widgets, the theme, block templates, the site's settings, an update, a plugin activated or deactivated: every page.

Everything a request changes is sent to Cipi once, at its end. Tools → Cipi Cache shows the connection, the settings and the last purges; the toolbar has Purge this page and Purge every page; WP-CLI has `wp cipi-cache purge` and `wp cipi-cache status`.

== Installation ==

1. On the server, turn the page cache on: `sudo cipi cache <app> on` (or from the Cipi panel).
2. Install and activate the plugin: `wp plugin install https://github.com/cipi-sh/cache-wp/releases/latest/download/cipi-cache.zip --activate`, or upload the zip under Plugins → Add New.
3. Tools → Cipi Cache → Check the connection.

== Changelog ==

= 1.1.0 =
* A plugin activated or deactivated purges every page, as an update of one already did. The log says which plugin; several at once are one call to Cipi.
* Notices and the log count pages as English does: "1 page purged", "3 pages purged".

= 1.0.0 =
* First release.
