# Changelog

## [1.1.7] — 2026-12-15

**Site Health asks Cipi** (#22, by Davide Prevosto). When a site could not purge — an app created before Cipi could purge by page, the page cache off, a wrong app name — nothing said so, unless someone opened Cipi Cache and pressed *Check the connection*. Tools → Site Health now has a test of its own, *The page cache of Cipi*, under Performance, with a link to Cipi Cache:

- **critical** when the site cannot reach Cipi, with what to do: the app's name is not one (define `CIPI_CACHE_APP` in wp-config.php), PHP may not run commands, sudo asks for a password (`sudo cipi self-update` on the server adds the app's rule) — or anything else, with what the server answered;
- **recommended** when the page cache of the app is off (`sudo cipi cache <app> on`, or the app's Page cache tab in the Cipi panel), or when *Purge when content changes* is off;
- **good** when Cipi answers, the page cache is on and a change purges its pages.

The test asks Cipi through sudo, so it runs after the Site Health page has loaded, through `GET /wp-json/cipi-cache/v1/health` (for users who may see Site Health and manage options); WordPress's weekly check, in WP-Cron, calls it directly. It asks Cipi to purge a page that does not exist: nothing is deleted, nothing is logged. With the page cache off, Site Health can say so twice: WordPress's own page cache test reads the home page's headers, this one says why and what to run.

- *Check the connection* asks the same way, on its own. It used to add its page to the pages the request had queued and purge them all: anything else queued went with it, and was not logged. On the Cipi Cache page nothing else is queued; in WP-Cron, beside a scheduled post going out, there could be.

## [1.1.6] — 2026-12-11

**PHP 8.6.** PHP 8.6 deprecates a class constant called `namespace`, and `Api::NAMESPACE` — the namespace of the plugin's REST routes, `cipi-cache/v1` — was one: every request logged `Declaring class constant called 'namespace' is deprecated`. The constant is `Api::REST_NAMESPACE` now; the routes are the same. CI runs on PHP 8.5 and 8.6 too, and a deprecation found while compiling fails its lint.

## [1.1.5] — 2026-12-08

**Pipeline Fix**

## [1.1.4] — 2026-12-08

**Purge the new category's archive when the block editor saves a post** (#18, by Davide Prevosto).

The block editor saves a post through the REST API, and the REST API sets the post's terms after `wp_insert_post`. So `transition_post_status` and `post_updated`, where Cipi Cache collects the pages of a post, still see the terms it had before:

- a new post published with its category in the same request: that category's archive stays in the cache;
- a post moved from one category to another: the old category's archive is purged, the new one's is not.

The post stays missing from that archive until the page expires (10 minutes by default). It is the same for any taxonomy, custom ones included.

**Fix**. `wp_after_insert_post` (WordPress 5.6+) fires once the terms are saved, in the REST API too. Cipi Cache now collects the post's pages again there, with the terms it has now. The pages from the earlier hooks are still collected: they are the only ones that know the old category. A page named twice is purged once, and the log keeps one reason. Drafts, revisions and private posts still purge nothing.

## [1.1.3] — 2026-12-06

1.1.2's release has no zip: it was tagged with the plugin still at 1.1.1, and the build refused it. This is the first release with the zip of what 1.1.2 brought, and what follows.

- **Purge a path**, not *an address*: everything the card takes is a path (`/hello-world/`, `/blog/*`) or a URL pasted from the browser, the rest of the page already says path (the paths never cached), and so does Cipi's own API (`{"paths": […]}`). In WordPress an address is a whole URL (*Site Address*). The field is *Path*.
- `POST /wp-json/cipi-cache/v1/purge` takes a `path` (`page` is the page number of every REST collection). What is not one is a 400, `cipi_cache_not_a_path`. `page`, as 1.1.2 sent it, is still taken.
- **Multisite: a path is this site's.** 1.1.2 sent a typed path bare: `/hello-world/` was that path on every site of the network, and `/*` emptied them all. Now `/hello-world/` is `https://this-site/hello-world/`, `/*` every page of this site, a URL of another site is a 400 (`cipi_cache_not_this_site`), and in a network in sub-folders a site's paths are under its folder. As for *Purge every page*: the administrator of one site does not purge the others'.
- One purge at a time: while *Purge a path* or *Purge every page* runs, the other waits for its answer.
- CI builds the zip, on every push, as the version of this changelog's last entry, and `build-zip.sh` wants that version in both changelogs: a changelog ahead of `cipi-cache.php` fails on the push, not on the tag.

## [1.1.2] — 2026-12-06

Purging one page meant the toolbar (only for the page you are on) or WP-CLI. Whoever has neither at hand — a page behind a login, a listing, every page under `/blog/` — had *Purge every page* only, which empties the whole cache for one address.

- **Cipi Cache → Settings** has a *Purge an address* card, under the status (#16, by Davide Prevosto): a page (`/hello-world/`), every page under one (`/blog/*`), or a URL of the site. Enter purges it; the field empties when Cipi has purged it.
- `POST /wp-json/cipi-cache/v1/purge` takes a `page`. It is cleaned as everywhere else (`Purger::normalize()`: query strings go, spaces and accents are encoded). What is not an address is a 400 that says why; nothing runs, nothing is logged. Without a `page`, every page, as before.
- The log says which address: *Purged by hand: /hello-world/*. The toolbar's *Purge this page* now says it too; it said *Purged by hand*.
- **What Cipi never caches** (#15, by Davide Prevosto): a card under *The page cache* lists what Cipi keeps out of every site, whatever its settings — signed-in visitors, wp-admin and the login, forms and API calls, query strings (ad links are cached all the same), private responses — and how a site adds paths of its own (`sudo cipi cache <app> exclude add <path>`).
- Each action clears the page's notices of the one before, so only the last answer shows.
- Every button of the page is 40 px high, as WordPress's components are by default from now on, so the *Purge* button and its field are the same height; the two columns of the page end on the same line.

## [1.1.1] — 2026-11-29

- **The first save of the settings kept *Also purge, every time* empty.** On a site that had never saved them, Tools → Cipi Cache → *Save Changes* stored *Purge on changes* and *What to purge*, and left the pages to purge every time out — with `PHP Warning: Array to string conversion` in the log. WordPress adds an option the first time it is saved, and `add_option()` sanitizes it a second time: the pages came back as a list, which `Settings::sanitize()` read as text. It takes both now. From the second save on it worked, and still does; every version before this one had it, 1.0.0 included.
- The settings page is now under Cipi Cache → Settings, and requires WordPress 6.6+. Classes are loaded by Composer's autoloader.

## [1.1.0] — 2026-11-29

- **How the cache is set up**, under Tools → Cipi Cache → *The page cache*: on or off, how long a page is kept, the size, on disk or in memory, the pages it holds now, whether a deploy empties it, the paths never cached — each with the `cipi cache` command that changes it on the server. None of it is set in WordPress: the plugin reads it from Cipi, with the command it purges with (`sudo /usr/local/bin/cipi-cache-clear <app> --status`, one line of JSON, nothing deleted).
  - What needs a look is in bold: the cache off, memory asked for and not mounted, the app suspended, the cache on in Cipi's settings and not in nginx.
  - `wp cipi-cache status` says it in one line (`Cache:`), and the paths never cached in another (`Excluded:`).
  - A Cipi from before `--status` says on or off and nothing more: the plugin shows that, and `sudo cipi self-update`. Purging is the same on both.
  - What Cipi answers is shown as text, each field only when it is what it should be — a time, a size, a path, a number.
- **A page that asks not to be cached is not** (#7, by Davide Prevosto). WooCommerce and many plugins define `DONOTCACHEPAGE` on a page that must not be cached — a form with a one-time token, a page made for one visitor. nginx cannot read a PHP constant, so on Cipi the page was cached all the same, and one visitor's page went to the others. The page is now held from `template_redirect` and, when the constant is defined by the time it is sent (even by a shortcode or the footer), goes out with WordPress's no-cache headers: Cipi never keeps such a response.
  - It says so: `X-Cipi-Cache: not cached (DONOTCACHEPAGE)` in the response, to be seen with `curl -I`. A plugin that defines the constant on every page turns the cache off without a word — this is where it shows.
  - `add_filter('cipi_cache_donotcachepage', '__return_false')` turns it off.
- **Multisite: *every page* is every page of that site.** The sites of a network are one Cipi app with one cache, and what is on every page — a menu, the theme, widgets, a setting, *Purge every page*, `cipi_cache_purge(true)`, *every page on any change* — emptied the cache of every site: the administrator of one site emptied the others'. It now purges `https://that-site/*`, asked for when the change happens (a request can move between sites).
  - What changes every site still purges them all: an update of WordPress, of a plugin or of a theme, a plugin activated or deactivated for the network.
  - `wp cipi-cache purge --all` is the site; `--network` is every site. The log says *every page of this site*.
  - Past 1500 pages in one request, the one clear that replaces them is of the site too.
- **Site Health detects the page cache before WordPress 7.0** (#8, by Davide Prevosto): WordPress learned Cipi's `X-Cache-Status` header in 7.0; the plugin adds it to the test on the versions before.
- A plugin activated or deactivated purges every page, as an update of one already did: the scripts and styles it adds, its widgets, its shortcodes can be on any page, and the cached ones kept showing the site as it was until they expired. The log says which plugin, and whether on or off; several at once (a bulk action) are one call to Cipi. Off with *Purge on changes*, as the other events.
- **The log says why in words**: *Updated: Post “hello-world”*, *Deleted: Category “news”*, *Plugin activated: akismet/akismet.php*, *Setting changed: blogname*, *Purged by hand*. A reason is saved as a code and what it is about, and put into words when it is shown; a command (`wp cipi-cache purge --all`), `cipi_cache_purge()` and the rows logged before this are shown as they were.
  - Each reason once. A post is on twenty pages and its reason came with each of them: the twenty places for reasons filled with the same one, and what else the request changed was not said.
  - A deleted term says *Deleted*, not *edited*.
- Notices and the log count pages as English does — *1 page purged from the cache*, *3 pages: /a/ /b/ /c/* — in place of *page(s)*.
- The notice of a connection check, with the cache off, names the command as it is run: `sudo cipi cache <app> on`.
- A purge or a connection check asked by a user who may not manage the site is refused with *You are not allowed to do this.*
- Every file of `src/` stops at once when it is asked for by its address, outside WordPress (`ABSPATH`). They only declared classes; now they do not even do that.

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
