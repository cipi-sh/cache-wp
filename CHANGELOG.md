# Changelog

## [1.1.0] — 2026-11-29

- A plugin activated or deactivated purges every page, as an update of one already did: the scripts and styles it adds, its widgets, its shortcodes can be on any page, and the cached ones kept showing the site as it was until they expired. The log says which plugin, and whether on or off; several at once (a bulk action) are one call to Cipi. Off with *Purge on changes*, as the other events.
- Notices and the log count pages as English does — *1 page purged from the cache*, *3 pages: /a/ /b/ /c/* — in place of *page(s)*.
- A purge or a connection check asked by a user who may not manage the site is refused with *You are not allowed to do this.*

## [1.0.0] — 2026-11-28

First release.

- Purges the pages a change touches, at the end of the request, in one call to Cipi (`sudo /usr/local/bin/cipi-cache-clear <app> <page>…`): a post published, updated, unpublished, trashed or deleted — its page, its categories, tags and other public terms (with their parents), its author, its year, the archive of its type, the home page and its pagination, the blog page, the feeds, the sitemaps. A new slug purges the old address too.
- Comments: an approved, edited or removed comment purges its post and the comments feed.
- Terms: an edited or deleted term purges itself, its parents and the listings.
- WooCommerce: a change of stock or stock status purges the product (the parent of a variation), its categories and the shop.
- Every page when what changed is on every page: a menu, widgets, the theme and the Customizer, block templates and global styles, the site's title, tagline, permalinks or reading settings, an update of WordPress, a plugin or a theme.
- Tools → Cipi Cache: the app, a connection check, *Purge every page*, the settings (on or off; the pages a change touches, or every page on any change; pages purged every time) and the last 20 purges with what Cipi answered.
- The toolbar: *Purge this page*, *Purge every page*. The list of posts and pages: *Purge from cache*.
- WP-CLI: `wp cipi-cache purge <page>…`, `--post=<id>`, `--all`; `wp cipi-cache status`.
- For themes and plugins: `cipi_cache_purge(['/landing/', '/events/*'])`; filters `cipi_cache_post_pages`, `cipi_cache_term_pages`, `cipi_cache_app`.
- Multisite: each site's pages as whole URLs, so another site of the same app keeps its cache.
