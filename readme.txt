=== Cipi Cache ===
Contributors: cipi
Tags: cache, nginx, purge, page cache, cipi
Requires at least: 6.6
Tested up to: 6.8
Requires PHP: 8.1
Stable tag: 1.4.0
License: MIT
License URI: https://opensource.org/licenses/MIT

Purges the pages of Cipi's nginx page cache that a change touches — the post, its archives, the home page, the feeds — and leaves the rest warm.

== Description ==

On a Cipi server (https://cipi.sh), `cipi cache <app> on` has nginx keep the pages WordPress makes and answer visitors without running PHP. This plugin purges, when something changes, the pages that change touches:

* a post: its page, its categories, tags and terms (those it had and those it has once saved), its author, its year, its type's archive, the home page, the blog page, the feeds, the sitemaps — and its old address after a change of slug;
* a comment: its post and the comments feed;
* a term: itself, its parents and the listings - and its posts, when its slug changes and is in their address;
* WooCommerce stock: the product, its categories, the shop, the grouped products it is in;
* a synced pattern: the posts and pages it is in, or every page when a template or a widget has it;
* a menu, widgets, the theme, block templates, the site's settings and logo, an update, a plugin activated or deactivated: every page.
* Elementor clearing its CSS files (Clear Files & Data, its Site Settings, `wp elementor flush-css`): every page, which links the files it deleted.

A page that defines `DONOTCACHEPAGE` (WooCommerce and many plugins do) is sent with no-cache headers, so nginx does not keep it, and says so in a header (`X-Cipi-Cache: not cached (DONOTCACHEPAGE)`). So are the pages listed in Settings, *Never cache these pages*: a path (`/quote/`), or every page under one (`/members/*`).

On a multisite, what is on every page of one site (a menu, its theme, Purge every page) purges every page of that site, not of the network. A path purged by hand, from code (`cipi_cache_purge()`) or with `wp cipi-cache purge` is that site's too; so is a path that a `cipi_cache_post_pages` or `cipi_cache_term_pages` filter adds. `--network` and `cipi_cache_purge_network()` are for the whole network.

In a network in sub-folders, every page of the main site leaves the other sites' pages in the cache. It needs a Cipi whose `cipi-cache-clear` takes `--except=` (its `--status` says `"purge_except": true`); on one that does not, they go along. To have them all go along anyway: `add_filter('cipi_cache_sites_kept', '__return_empty_array');`

Everything a request changes is sent to Cipi once, at its end. Cipi Cache has its own menu, a page of four tabs: Overview (whether the cache is on, the connection, how full it is, the last purge, a path to purge, whether a page of the site is cached, and if not, why), Settings, Log (the last purges), and Server (how Cipi caches the site — on or off, how long a page is kept, the size, on disk or in memory, the paths never cached, the site's own cookies and tracking parameters — each with the `cipi cache` command that changes it on the server; and what Cipi never caches on any site); the toolbar leads there from every page, with Purge this page and Purge every page; WP-CLI has `wp cipi-cache purge` and `wp cipi-cache status`.

The plugin is in English.

== Installation ==

1. On the server, turn the page cache on: `sudo cipi cache <app> on` (or from the Cipi panel).
2. Install and activate the plugin: `wp plugin install https://github.com/cipi-sh/cache-wp/releases/latest/download/cipi-cache.zip --activate`, or upload the zip under Plugins → Add New.
3. Cipi Cache: Overview says whether the site reaches Cipi. Tools → Site Health asks it too, and says what to do when the site cannot reach Cipi.

== Changelog ==

= 1.4.0 =
* Never cache these pages, in Settings: a path (`/quote/`), or every page under one (`/members/*`), for who has no access to the server.
* Is a page cached?, on Overview: the browser asks as a new visitor does, and the card says how the cache answered, why, and what to do.
* Server tab: the site's own cookies and tracking parameters, and an Object cache line.
* `cipi_cache_purged`, an action after Cipi purged, for a CDN in front of the site. `cipi_cache_purge_network()`, for a whole multisite.
* A multisite: a path purged from code or with WP-CLI is the current site's. Code that means every site needs `cipi_cache_purge_network()` or `--network`: see CHANGELOG.md.
* A multisite in sub-folders: every page of the main site leaves the other sites cached (Cipi 6.4.0 and later).
* A product or a post moved to another category without a save (REST API, import, WP-CLI) leaves the old category's page too.
* A synced pattern that changes purges the pages it is in. The site's logo and language, a template that is reset, and Elementor clearing its CSS files purge every page.
* A category's new slug purges its posts, where permalinks have the category. A product purges the grouped products it is in, and its page under each of its deepest categories.
* The maps of Yoast SEO, SEOPress and All in One SEO, and the feed at `/feed` without a slash, are purged too.
* A comment visitors never saw purges nothing.
* WP-CLI run as root purges the site's app. It said Success, and purged nothing.
* Messages say what Cipi purged, not what it was asked for. Purge this page and Purge every page answer on the site, and in the block editor.
* Settings: a save that sends only some settings keeps the others; lines that are not saved, or never purged, are listed with why.
* `POST …/purge` with an empty path is an error. It purged every page.
* The Cipi Cache page with a keyboard, a screen reader, a phone, in high contrast and from right to left.
* The whole list, with what to check on update, is in CHANGELOG.md.

= 1.3.0 =
* Composer: the package is `cipi/cache-wp`, on Packagist. If you had added the GitHub repository and required `cipi-sh/cache-wp`, change the name once: three commands, in the README (Bedrock and Radicle). Installed from the zip, nothing changes.
* The cache warmed after a purge: Cipi asks for the pages again in the background, from Cipi 6.1.0, with `sudo cipi cache <app> warm on`. The Server tab and `wp cipi-cache status` say whether it is on, with the command that changes it.

= 1.2.0 =
* An archive that posts have their address under (permalinks by day or month, posts under the blog page, products under the shop) is purged as its own page, its pagination and its feed: one edit no longer purges every post of the year or every product. Elsewhere, as before.
* The archives a post leaves are purged too: its old category, tag, author and year, from Quick Edit, the classic editor and WP-CLI; and a term's old address when its slug or its parent changes.
* WooCommerce: a price changed through its REST API, a scheduled sale or a variation purges the product, its categories and the shop.
* Post types and taxonomies that are publicly queryable but not public purge their pages. Filters: `cipi_cache_post_type_public`, `cipi_cache_taxonomy_public`.
* Multisite: the toolbar's Purge this page and Also purge, every time purge only pages of this site. On a single site, a URL of another domain in Also purge, every time no longer stops the whole purge.
* The Cipi Cache page is four tabs: Overview (how things stand at a glance), Settings, Log, Server. The old address of the log opens its tab.
* The page cache card says when the cache is nearly full, with the command that gives it more room.
* Settings: Purge every page when these change, a checkbox for each group of site-wide changes (menus, widgets, the theme, templates, settings, updates, translations, plugins). All on by default.
* README: a section for Bedrock and Radicle.

= 1.1.7 =
* Site Health: a test, The page cache of Cipi, under Performance. Critical when the site cannot reach Cipi, recommended when the app's page cache is off or Purge when content changes is off, each with what to do; good otherwise. Check the connection now asks Cipi on its own, apart from the pages the request has queued.

= 1.1.6 =
* PHP 8.6. PHP 8.6 deprecates a class constant called `namespace`, and `Api::NAMESPACE` — the namespace of the plugin's REST routes, `cipi-cache/v1` — was one: every request logged `Declaring class constant called 'namespace' is deprecated`. The constant is `Api::REST_NAMESPACE` now; the routes are the same. CI runs on PHP 8.5 and 8.6 too, and a deprecation found while compiling fails its lint.

= 1.1.5 =
* Pipeline Fix

= 1.1.4 =
* The block editor: a post published with its category, or moved to another one, now purges that category's archive (and any other term's). The editor saves the terms after the post: Cipi Cache now collects the post's pages again once they are saved.

= 1.1.3 =
* Purge a path: the card of 1.1.2, named for what it takes — a page (/hello-world/), every page under one (/blog/*), or a URL of this site. The REST route takes `path` (and still `page`).
* Multisite: a typed path is this site's, no longer that path on every site of the network; a URL of another site is refused.
* 1.1.2's release has no zip: this one has.

= 1.1.2 =
* Cipi Cache → Settings has a card to purge one page, every page under one, or a URL of the site, by hand.
* The log says which page was purged by hand, from the card and from the toolbar's Purge this page.
* What Cipi never caches: a card that lists what Cipi keeps out of every site, whatever its settings, and how to add paths of your own.

= 1.1.1 =
* The first save of the settings, on a site that had never saved them, kept "Also purge, every time" empty, with a PHP warning ("Array to string conversion"). The pages are now kept. Saving again was the way around it.

= 1.1.0 =
* Tools → Cipi Cache shows how Cipi caches the site: on or off, how long a page is kept, the size, on disk or in memory, the pages it holds, the paths never cached — each with the `cipi cache` command that changes it on the server. `wp cipi-cache status` says it in one line. Needs a current Cipi (`sudo cipi self-update`).
* A plugin activated or deactivated purges every page, as an update of one already did. The log says which plugin; several at once are one call to Cipi.
* A page that defines `DONOTCACHEPAGE` is not cached: it is sent with no-cache headers, and a header says why (`X-Cipi-Cache`). Filter `cipi_cache_donotcachepage` to turn it off.
* Multisite: a menu, a theme, widgets, Purge every page purge every page of that site, no longer of every site of the network. `wp cipi-cache purge --network` for all of them.
* Site Health detects the page cache on WordPress before 7.0.
* The log says why in words ("Updated: Post “hello-world”", "Plugin activated: …"), each reason once; a deleted term says Deleted, not edited.
* Notices and the log count pages as English does: "1 page purged", "3 pages purged".

= 1.0.0 =
* First release.
