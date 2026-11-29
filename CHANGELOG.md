# Changelog

## [1.1.0] — 2026-11-29

- **How the cache is set up**, under Tools → Cipi Cache → *The page cache*: on or off, how long a page is kept, the size, on disk or in memory, the pages it holds now, whether a deploy empties it, the paths never cached — each with the `cipi cache` command that changes it on the server. None of it is set in WordPress: the plugin reads it from Cipi, with the command it purges with (`sudo /usr/local/bin/cipi-cache-clear <app> --status`, one line of JSON, nothing deleted).
  - What needs a look is in bold: the cache off, memory asked for and not mounted, the app suspended, the cache on in Cipi's settings and not in nginx.
  - `wp cipi-cache status` says it in one line (`Cache:`), and the paths never cached in another (`Excluded:`).
  - A Cipi from before `--status` says on or off and nothing more: the plugin shows that, and `sudo cipi self-update`. Purging is the same on both.
  - What Cipi answers is shown as text, each field only when it is what it should be — a time, a size, a path, a number.
- A plugin activated or deactivated purges every page, as an update of one already did: the scripts and styles it adds, its widgets, its shortcodes can be on any page, and the cached ones kept showing the site as it was until they expired. The log says which plugin, and whether on or off; several at once (a bulk action) are one call to Cipi. Off with *Purge on changes*, as the other events.
- **The log says why in words**: *Updated: Post “hello-world”*, *Deleted: Category “news”*, *Plugin activated: akismet/akismet.php*, *Setting changed: blogname*, *Purged by hand*. A reason is saved as a code and what it is about, and put into words when it is shown; a command (`wp cipi-cache purge --all`), `cipi_cache_purge()` and the rows logged before this are shown as they were.
  - Each reason once. A post is on twenty pages and its reason came with each of them: the twenty places for reasons filled with the same one, and what else the request changed was not said.
  - A deleted term says *Deleted*, not *edited*.
- Notices and the log count pages as English does — *1 page purged from the cache*, *3 pages: /a/ /b/ /c/* — in place of *page(s)*.
- The notice of a connection check, with the cache off, names the command as it is run: `sudo cipi cache <app> on`.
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
