# Cipi Cache for WordPress

Purges the pages of [Cipi](https://cipi.sh)'s nginx page cache that a change in WordPress touches — the post, its categories and tags, its author, its archives, the home page, the feeds, the sitemaps — and leaves the rest of the cache warm.

On a Cipi server, `cipi cache <app> on` has nginx keep the pages WordPress makes and answer the next visitors without running PHP ([Page cache](https://cipi.sh/docs/page-cache)). A page then stays the old one until it expires. This plugin makes an edit show up at once, without emptying every page of the site.

## Install

The app has to be a Cipi app with the page cache on:

```bash
sudo cipi cache blog on            # on the server — or the app's Page cache tab in the Cipi panel
```

Then, as the app's user (`ssh blog@your-server`), with WP-CLI:

```bash
cd ~/htdocs
wp plugin install https://github.com/cipi-sh/cache-wp/releases/latest/download/cipi-cache.zip --activate
wp cipi-cache status               # Cipi: … file(s) purged — the connection works
```

Or without WP-CLI: download [`cipi-cache.zip`](https://github.com/cipi-sh/cache-wp/releases/latest/download/cipi-cache.zip), then **Plugins → Add New → Upload Plugin**, and activate it. With Composer (Bedrock, Radicle): [below](#bedrock-and-radicle).

**Cipi Cache** (its own menu in wp-admin, or the toolbar) opens on **Overview**: whether the cache is on, whether the site reaches Cipi, how full the cache is, the last purges, and, for a page you type, whether it is cached. **Check again** asks Cipi once more, with a purge of a page that does not exist. That is all: there is nothing to configure.

## What is purged, and when

| Change | Purged |
| --- | --- |
| A post published, updated or unpublished | The post (with its comment pages, its feed, its AMP page), its categories, tags and other terms with archives on the site (public or publicly queryable taxonomies) with their parents (those it had and those it has once saved: moved to another category, both archives go), its author, its year, the archive of its type, the home page and its pagination, the blog page, the feeds, the sitemaps |
| Its slug, parent, categories, tags, author or date changed | The old address and the archives it leaves, too |
| A category, tag or other term given or taken alone: WooCommerce (its REST API, an import, a sync), `wp post term`, `wp_set_post_terms()` | The same as when the post is updated, with the archives it leaves and, where its category is in its address, the old address |
| A post trashed or deleted | The same, from before it went |
| A comment approved, edited, removed | The post and the comments feed |
| A category, tag or other term edited or deleted | The term (at its old address too, when its slug or its parent changed), its parents, the listings; deleted, each post that had it too (past about 1,500 pages, every page of the site). Where posts have their category in their address (`/%category%/%postname%/`, or WooCommerce's products under theirs), a new slug, a new parent or a deletion takes the posts under it too, at the old address and at the new one. A new name, a new parent or a deletion of a product category takes every product: one in several categories may now be under another |
| WooCommerce: price, stock or stock status of a product or a variation, also from its REST API or a scheduled sale | The product, its categories, the shop, and the grouped products it is in with their archives |
| A synced pattern edited, trashed or deleted | The posts and pages it is in, also inside another pattern, with their archives, as if each was edited; every page when a template, a template part, a navigation menu or a widget has it, and, whatever the checkboxes say, when more than 1,500 pages would go or the search for them in the database fails |
| A menu, widgets, the theme, the Customizer, additional CSS, block templates or global styles (saved, reset or deleted), the site's title, tagline, logo, language, permalinks or reading settings, an update of WordPress, a plugin, a theme or translations, a plugin activated or deactivated | Every page — they are on every page (each group can be turned off in the [settings](#settings)) |
| Elementor clearing its CSS files: *Clear Files & Data* in its Tools, its Site Settings (each save, and each autosave while they are being edited), its global variables, its global classes when they are published, a setting of how it prints CSS, `wp elementor flush-css` | Every page — they link the files it deleted (in the group of the templates and global styles, in the [settings](#settings)) |
| A draft, a revision, an autosave, a new name for a synced pattern, a pattern that is not synced (WordPress copies it where it is inserted), a type with no pages on the site (neither public nor publicly queryable: WooCommerce's orders, coupons and variations) | Nothing |
| A comment that is spam or waiting for moderation: written, edited, trashed, deleted (with approved replies, deleted for good: the post and the comments feed, for the replies are on the page again). A note of the block editor | Nothing |

Every change of a request is gathered and sent to Cipi **once, at its end**: saving a post with ten categories is one call.

An archive goes with everything under it (`/category/news/*`), unless posts have their address there (`/2026/11/27/hello/`, `/blog/hello/`, a product under `/shop/`): then its own page, its pagination and its feed (`/2026/`, `/2026/page/*`, `/2026/feed/*`), and the other posts stay in the cache.

The sitemaps are WordPress's own, and those of Yoast SEO, SEOPress, All in One SEO and The SEO Framework. Where a plugin has one map for each type (`/post-sitemap.xml`, `/category-sitemap.xml`), only the maps a change touches are purged. Rank Math asks for its sitemaps never to be cached. If you changed the name of the maps in your plugin's settings, add them to *Also purge, every time*.

A page is purged on **every domain and alias of the app**, over http and https, with its `?utm_…` variants. A page with a `*` is every page under it: `/category/news/*` takes `/category/news/page/2/` and its feed along.

## How it purges

Cipi keeps the cached pages as files that belong to nginx; the app's user cannot delete them. It may ask root for exactly one thing about them, without a password, and only for its own app:

```bash
sudo /usr/local/bin/cipi-cache-clear blog                                   # every page
sudo /usr/local/bin/cipi-cache-clear blog /hello-world/ '/category/news/*'  # those pages
```

That is what the plugin runs, with `proc_open` (no shell) or, where that is disabled, `exec` with each argument quoted. Cipi checks every page before it deletes anything: a path, a `*` at its end, or a URL on one of the app's own domains.

The app is the Linux user PHP runs as — on Cipi, the app's name. Define `CIPI_CACHE_APP` in `wp-config.php` if it is another. WP-CLI run as root (`--allow-root`) takes the user WordPress's folder belongs to; better, run it as the app: `sudo -u blog wp …`.

## How the cache is set up

**Cipi Cache → Server** shows how Cipi caches the site: on or off, how long a page is kept, the size, on disk or in memory, how many copies it holds now (a page can have more than one), whether a deploy empties it, whether Cipi asks for the pages again, the paths never cached, the site's own cookies and tracking parameters — each with the `cipi cache` command that changes it, and a button that copies it. When the cache is off or nearly full, or the site does not reach Cipi, **Overview** says so, with the command to run.

Its **Object cache** line says whether WordPress keeps its options, posts and transients in a persistent object cache, as WordPress knows it: off, or on with the drop-in's name, and connected or not when the drop-in says (Redis Object Cache does). `sudo cipi cache <app> object on` gives the app a Valkey of its own and writes its `WP_REDIS_*` constants into `wp-config.php`; what is left to do is in WordPress, with the plugin Redis Object Cache, and the line says it. On an app deployed from Git, commit the plugin and its `wp-content/object-cache.php`: a deploy keeps only what Git has. The command is shown only where Cipi takes it: not where `wp-config.php` has `WP_REDIS_*` lines of its own, nor for a WordPress in a subfolder of the site, where Cipi does not look. On [Bedrock and Radicle](#the-object-cache-on-bedrock-and-radicle) Cipi writes into the `.env`.

Below it, **What Cipi never caches** lists what Cipi keeps out of every site, whatever its settings: signed-in visitors and carts, wp-admin and the login page, anything but GET and HEAD, query strings (tracking ones apart), a response that sets a cookie or says `private`, `no-cache` or `no-store`. Those rules are Cipi's, in nginx, and always on; a site adds its own paths with `sudo cipi cache <app> exclude add <path>`.

### Cookies and tracking parameters of the site's own

Two lines of that tab, from Cipi 6.0.0 (on an older Cipi they are not there). They are read only: the commands are for the server.

- **Cookies that skip it** — a visitor who sends one of them is answered by PHP, and the others keep the cached page. For a currency or a language chosen through a cookie, which makes another page: `sudo cipi cache blog cookies add wmc_current_currency`, or `'wmc_*'`, in quotes, for every name that starts so. Never a cookie every visitor gets, such as one of an analytics tool, or of a plugin that writes the language on every page: nobody would have a cached page any more. Cipi knows the cookies of a login, a comment, a cart and a session by itself.
- **Tracking parameters** — a link with only these is cached, one copy for all of them as long as their values are plain (letters, digits, common punctuation), as Cipi already does with `utm_*`, `fbclid`, `gclid` and the like: `sudo cipi cache blog params add aff_id`. Never one the page reads (a language, a page number): every visitor would get the first one's page. Nor one an affiliate plugin of this site reads in PHP: it would not see the click.

### Why a page is never a HIT

**Is a page cached?**, on **Cipi Cache → Overview**, asks for any page of this site and says how the page cache answered, why, and what to do. Your browser asks, when you press **Check** and never by itself, without your cookies: as a new visitor does. If the first answer is not a copy it asks once more, since a page just purged is a `MISS` at its first visit.

What it cannot see:

- **A cookie the page sets.** A browser does not show `Set-Cookie` to a page: when nothing else says why, that is the most likely reason, and the command below shows it.
- **A visitor who has cookies**: signed in, with a cart, with a session the site opened. For them the page comes from PHP, even when it is cached for the others.
- **The redirect it follows**: it says which page answered. Not where a redirect to another site leads.
- **Anything, when wp-admin is on another address than the site** (another domain, `www` or not): the browser may not read the answer, and the card has only the command.

From a terminal, twice, reading the second answer:

```bash
curl -s -o /dev/null -D - 'https://example.com/hello-world/'
```

Keep the quotes: `?` and `&` mean something to a shell. Without a terminal: a private window, with the developer tools on *Network*; load the page twice and click its first line.

| `X-Cache-Status` | Meaning |
| --- | --- |
| `HIT` | The answer is cached. With a 301 on the first line, it is the redirect that is: ask for the address in `Location` |
| `BYPASS` | A rule kept the request out, and `X-Cache-Skip` says which (Cipi 6.0.5 and later; below) |
| `MISS`, every time | Most often the page itself asks not to be kept, and the same answer says how: a `Set-Cookie`, a `Cache-Control` with `private`, `no-cache`, `no-store` or `max-age=0`, an `Expires` in the past, `Vary: *`, or [`X-Cipi-Cache`](#pages-that-ask-not-to-be-cached). Or its first line is not 200, 301 or 404: Cipi keeps no other answer, a 302 included |
| `STALE`, more than once | The copy has expired and no new one could be kept: PHP answers with an error, or the page now asks not to be kept. Purge its path and ask again |
| Not there | The page cache is off, the app is suspended (503), the site asks for a password (401), or nginx answered without it: a file, a form sent. Or something in front of the site answered, such as a CDN |

| `X-Cache-Skip` | The request has |
| --- | --- |
| `auth` | An `Authorization` header: a token, or the password of a site behind basic auth |
| `cookie` | The cookie of a login, a comment, a cart or a session, or one of the site's own |
| `uri` | An address of wp-admin, the login page, the REST API or WordPress's cron |
| `exclude` | One of the site's own paths kept out (*Never cached*) |
| `args` | A query string that is not made of tracking parameters only, with plain values |

- **One word, the first that applies, in this order.** When it no longer does, the next one shows.
- **Not in the browser you work in**: signed in to WordPress, every page is a `BYPASS`, for `cookie`.
- **Not with `curl -I`**: it asks for the headers alone, and nginx keeps that answer apart. WordPress makes no page for it, so a page that defines `DONOTCACHEPAGE` in a shortcode can be a `HIT` there and never for a visitor.
- **Behind a CDN that keeps pages**, the headers can be from when it made its copy: ask again after emptying it.
- **`MISS` every time from a terminal, `BYPASS` for `cookie` in a private window, on every page**: the site gives each visitor a session. On Sage, Bedrock and Radicle it can be Acorn's, with `withRouting(wordpress: true)`: [how to leave it out](#bedrock-and-radicle).

Tools → Site Health looks at the home page of a production site, from the server.

### Pages ready before the next visitor

After a purge, the first visitor of each page waits for PHP. Cipi can ask for the pages first — off by default, one command on the server:

```bash
sudo cipi cache blog warm on             # up to 30 pages; --max=100 for more, 200 at most
sudo cipi cache blog warm off
```

- **After a purge from WordPress** (Cipi 6.1.0 and later): the pages purged, and of a section (`/category/news/*`) the page it starts at. After *Purge every page*: the home page and the pages of the sitemap.
- **After a deploy**, or `cipi cache blog clear` on the server (Cipi 6.0.0 and later): the home page and the pages of the sitemap.

It is Cipi that asks, in the background, one page at a time with a pause, never the request that purged. The plugin has no setting for it and does not need WP-Cron. Pages purged again while they wait are asked for once.

None of it is set in WordPress, the object cache's plugin apart. It is the server's, and the plugin only reads it, with the command it purges with:

```bash
sudo /usr/local/bin/cipi-cache-clear blog --status     # one line of JSON; nothing is deleted
```

What needs a look is in bold: the cache off, memory asked for and not mounted, the app suspended, a cache nearly full (80% of its size or more), with the command that gives it more room. A Cipi from before `--status` says on or off and nothing more: the plugin shows that, and `sudo cipi self-update`.

## Pages that ask not to be cached

WooCommerce and many plugins define `DONOTCACHEPAGE` on a page that must not be cached: a form with a one-time token, a page made for one visitor. Page cache plugins read it in PHP; nginx cannot. So the plugin holds the page from `template_redirect` and, if the constant is defined by the time it is sent — even by a shortcode or the footer — sends WordPress's no-cache headers with it (`Cache-Control: no-store, private…`). Cipi never keeps such a response: the page is made by PHP for every visitor. To turn it off: `add_filter('cipi_cache_donotcachepage', '__return_false');`

Such a page says so, in a header of its own: `curl -s -o /dev/null -D - https://example.com/page/ | grep -i x-cipi-cache` → `X-Cipi-Cache: not cached (DONOTCACHEPAGE)`. When every page of a site says it, a plugin defines the constant everywhere, and the cache is off without anything having turned it off: that header is where it shows.

The constant is one way to keep a page out. What nginx cannot know is that a page differs from visitor to visitor without a cookie it has heard of — a price by country, a language by browser, an A/B test, a cookie of your own: such a page, cached, is one visitor's version given to the others. Name it in **Cipi Cache → Settings → Never cache these pages**, define `DONOTCACHEPAGE` on it, send `Cache-Control: private` (`nocache_headers()`), or keep its path out on the server: `sudo cipi cache blog exclude add '/pricing*'`. The same for a landing page that reads `utm_…` or `gclid` in PHP: a link with tracking parameters shares one cached copy, made for the first click.

## Settings

**Cipi Cache → Settings**, in its own menu of wp-admin:

- **Purge on changes** — off, and only what you purge by hand (or code asks for) is purged.
- **What to purge** — the pages a change touches (default), or every page on any change: simpler, and fine for a small site.
- **Also purge, every time** — pages that show content from elsewhere: a landing page with the latest posts (`/`, `/events/*`). On a multisite, pages of this site only, as for *Purge a path*; one of another site is never purged, nor a path outside the folder of a site in a folder (`/landing/` for `/shop/landing/`). On a single site, a URL goes as its path, on every domain of the app; every page of another domain (`https://old.example.com/*`) is never purged. These lines stay in the box, because they can be right for the address the site had, or for the site this one is a copy of; the tab says which they are. Up to 50 pages, one for each line: a line that is not a path or a full URL, or past the 50th page, is not saved, and the tab lists it under the box with why.
- **Never cache these pages** — for who has no access to the server, where `cipi cache blog exclude add '/quote/'` does the same before PHP: a page whose prices change by the minute, one made for each visitor, a landing page that writes the `gclid` in a hidden field of its form. One for each line, up to 50, as in the box above: a path (`/quote/`), or every page under one (`/members/*`, with `/members/` itself). Only the path counts: `/quote/` is `/quote/?gclid=…` too, and the case, the last slash and the way the letters are encoded make no difference. WordPress sends these pages with its no-cache headers, so Cipi does not keep them, nor does a browser or a CDN, and with `X-Cipi-Cache: not cached (settings)`. What is added is purged when it is saved. Which cookies and which parameters skip the cache cannot be set here: nginx decides on those before WordPress runs (`cipi cache blog cookies`, `params`).
- **Purge every page when these change** — what is on every page, one checkbox for each: menus; widgets; the theme and the Customizer; templates, template parts, global styles and navigation, and the synced patterns in them, with Elementor's CSS files; the site's settings (title, tagline, logo, language, permalinks, reading — the feeds and *Discourage search engines* with it); updates of WordPress, of plugins and of themes; updates of translations; plugins activated or deactivated. All on until you turn one off. Turn one off when it changes often on your site and shows nothing new to a visitor — translations, which WordPress also updates on its own, are the usual one: the pages in the cache then wait for the time a page is kept. Shown with *the pages a change touches*; *every page on any change* is not one of them. A synced pattern in a widget goes with the widgets; the pages that have one in their content are purged whatever the checkboxes say, as when a post is edited — and every page is, when they are more than 1,500 or the search for them fails.

**Purge a path**, on **Overview**, purges one path by hand — a page behind a login, a listing, a section — and leaves the rest of the cache warm: a page (`/hello-world/`), every page under one (`/blog/*`), or a URL of this site. Query strings go, as everywhere; what is not a path, or is a URL on a domain the app does not have, is refused, with why, and nothing is purged. The log says which path.

After a purge, the page and the notices in wp-admin say what Cipi answered: what left the cache, that nothing asked for was in it, or that the page cache is off. The last two are not errors: there was nothing to purge. A number is of cached copies, as Cipi counts them: a page can have one for each domain, for http and https, and one more for its links with `?utm_…`.

**Cipi Cache → Log** shows the last purges: when, what came of each, why, and which pages Cipi was asked for, with a search and the failed ones alone. The result is in words: *24 copies purged*, *Not in the cache*, *The page cache was off*, or *Failed:* and why, as the server said it. Addresses in another alphabet are shown in letters, and a page of this site by its path; Cipi gets them as they are.

**Purge every page**, at the top of every tab, asks before it purges.

The four tabs — **Overview**, **Settings**, **Log**, **Server** — are one page, each with its address (`admin.php?page=cipi-cache&tab=log`) and its entry in the menu; the old address of the log leads to its tab. The toolbar has **Cipi Cache**, on every page of the admin and of the site, with **Overview**, **Purge this page** (on the site), **Settings**, **Log**, **Server** and **Purge every page**; the lists of posts and pages have **Purge from cache**. Used on the site, the two purges answer there, under the toolbar. In wp-admin the answer is a notice, and in the block editor a message of the editor's own.

The page is React with WordPress's own components (`@wordpress/components`). It saves the settings through `/wp/v2/settings`, and purges and checks through `/wp-json/cipi-cache/v1/`, for who may manage options only: `POST …/purge` purges every page, or one with `{"path": "/hello-world/"}` (a `400` when it is not a path, or is empty: only a request without `path` purges every page); `POST …/check` checks the connection. A save through `/wp/v2/settings` may send only what changes (`{"cipi_cache": {"mode": "all"}}`): what it leaves out stays as saved, and `always` or `never` sent empty is emptied. A save that sends `always` gets back, beside `cipi_cache`, the lines that are not saved (`cipi_cache_not_saved`) and those saved but never purged on this site (`cipi_cache_never_purged`), each with `line` and `why`; one that sends `never`, those not saved (`cipi_cache_never_not_saved`) and those of no page of this site (`cipi_cache_never_elsewhere`). When there are none, the field is not there.

## WP-CLI

```bash
wp cipi-cache purge /hello-world/ '/category/news/*'
wp cipi-cache purge --post=123          # the pages that post is on
wp cipi-cache purge --all               # every page of the site
wp cipi-cache purge --network           # a multisite: every page of every site
wp cipi-cache purge /x/ --network       # a multisite: that path on every domain
wp cipi-cache status                    # the app, whether Cipi answers, how the cache is set up, the last purges
```

On a multisite the command is on one site: the one `--url=https://shop.example.com` names, the main one without it. The paths and `--all` are that site's; a page of another site is an error, and nothing is purged.

```
$ wp cipi-cache status
App:      blog
Enabled:  yes
Mode:     the pages a change touches
Cipi:     Page cache of 'blog': 0 file(s) purged for 1 page(s)
Cache:    on — a page is kept 10 minutes, up to 256 MB on disk; now 412 pages, 8.8 MB
Excluded: /cart* /feed
Cookies:  wmc_*
Params:   aff_id
Warmed:   after a purge or a deploy, Cipi asks for the pages again in the background
```

## From a theme or a plugin

```php
cipi_cache_purge(['/landing/', '/events/*']);   // purged with the rest, at the end of the request
cipi_cache_purge(true);                          // every page (of this site, on a multisite)
cipi_cache_purge_network(['/landing/']);         // a multisite: that path on every domain (true: every page of every site)

// More pages for a post: a custom listing that shows it
add_filter('cipi_cache_post_pages', function (array $pages, WP_Post $post) {
    if ($post->post_type === 'event') {
        $pages[] = '/calendar/*';   // in a network in sub-folders: home_url('/calendar/*')
    }
    return $pages;
}, 10, 2);
```

On a multisite, `cipi_cache_purge()` is for the site WordPress is on when it is called — after `switch_to_blog()`, that one ([Multisite](#multisite)). A page of another site is left out; with `WP_DEBUG` on, a notice says which.

Filters: `cipi_cache_post_pages` (`$pages, $post`), `cipi_cache_term_pages` (`$pages, $term`), `cipi_cache_sites_kept` (`$sites, $scope`: see [Multisite](#multisite)), `cipi_cache_app` (the app's name), `cipi_cache_donotcachepage` (`false`: cache a page even when it defines `DONOTCACHEPAGE`), `cipi_cache_post_type_public` and `cipi_cache_taxonomy_public` (`$public, $name`: whether a post type's or a taxonomy's changes purge its pages; by default, when it is public or publicly queryable — never for WordPress's own blocks, templates and menus).

On a multisite, a path that `cipi_cache_post_pages` or `cipi_cache_term_pages` adds is this site's, like the plugin's own pages. In a network in sub-folders it has to be under the site's folder, as `home_url('/calendar/*')` gives it: one that is not is left out, with the same notice. A whole URL goes as it is, also one of another site.

After Cipi purged, the action `cipi_cache_purged` runs once for each purge, after Cipi answered without an error: at the end of the request, from *Purge every page*, *Purge a path*, the toolbar, the row action in the lists of posts and `wp cipi-cache purge`. Use it to purge a CDN in front of the site, or to load the pages again.

```php
add_action('cipi_cache_purged', function (array $pages, array $result) {
    if ($result['everything']) {
        my_cdn_purge_all();   // every page of the app: on a multisite, of every site
        return;
    }
    // A path is the whole path of the URL (/blog/x/ for a site in a folder): add the scheme and host.
    // On a multisite the pages are already URLs of the site.
    $origin = preg_replace('#^(https?://[^/]+).*$#', '$1', home_url());
    my_cdn_purge(array_map(fn (string $page) => $page[0] === '/' ? $origin . $page : $page, $pages));
}, 10, 2);
```

`$pages` are the pages as Cipi got them: paths, prefixes ending in `*`, and on a multisite URLs of the site (`https://shop.example.com/x/`, `https://shop.example.com/*` for every page of it). When every page of the app went, `$pages` is `['/*']` and `$result['everything']` is true: on a multisite, that is every site. `$result` is what the log keeps: `everything`, `sites`, `pages`, `reasons`, `output` (what Cipi said). A page ending in `*` is a prefix: your CDN call has to take it as one, or purge without the `*`. On a multisite, a bare path (from `cipi_cache_purge_network()` or `wp cipi-cache purge <page> --network`) is purged by Cipi on every domain of the network; the example sends it to this site's host only. In a network on sub-domains, send it to each site's host if the CDN caches them apart. What wp-admin sends (*Also purge, every time*, *Purge a path*) is always a URL of the site.

It runs only when Cipi purged everything it was asked. It does not run when there was nothing to purge, or when Cipi could not be asked or answered a call with an error: old pages are then still in its cache, and a CDN would fetch them again from there. Nor for *Check the connection*, `wp cipi-cache status` or Site Health: they purge nothing. Do not call `cipi_cache_purge()` from this action: pages queued here at the end of the request are not sent. With the page cache off on the server it does run: Cipi answers that there is nothing to empty, and a CDN may still hold the pages. If a callback throws, the purge still counts and the log shows what it threw, but the callbacks after it do not run: catch your own errors. Keep tokens out of what you throw: the site's administrators see it. The log is written after the callbacks: give a call to a CDN a short timeout, and do not `exit`.

## Multisite

The sites of a network are one Cipi app, with one cache. Each site's pages are sent as whole URLs (`https://shop.example.com/x/`), so a change on one site leaves the cache of the others — and so does what is on every page of one site: a menu, its theme, its widgets, *Purge every page*, `cipi_cache_purge(true)` purge **every page of that site** (`https://shop.example.com/*`), not of the network. A site's administrator cannot empty the cache of the others.

The same for **Purge a path**, and for the toolbar's **Purge this page**: a path is this site's (`/hello-world/` is `https://shop.example.com/hello-world/`, `/*` every page of this site), and a URL of another site of the network is refused. In a network in sub-folders, a site's paths are under its folder (`/shop/…`); the main site's are every path, its children's folders too.

And for `cipi_cache_purge()` and `wp cipi-cache purge <page>`: a page of another site is left out by the function and an error in the shell. On a site in a folder, name the page with the folder (`/shop/landing/`), or as `home_url('/landing/')`, which is right on every site.

Every site is purged by what changes them all: an update of WordPress, of a plugin or of a theme, a plugin activated or deactivated for the network, `wp cipi-cache purge --network`, `cipi_cache_purge_network(true)`. With pages, those two purge the pages alone (`--network` with `--all` or `--post`: still every page of every site): a path on every domain of the network (`/landing/`; in a network in sub-folders that is the main site's, and another site's is `/shop/landing/`), or a URL of any site.

Every site's domain has to be a domain or an alias of the same Cipi app. In a network in sub-folders the main site's prefix, `https://example.com/*`, holds the other sites too. Its *every page* leaves them out:

```bash
sudo cipi-cache-clear <app> 'https://example.com/*' '--except=https://example.com/shop/*' …
```

- It needs a Cipi whose `cipi-cache-clear` takes `--except=`: `sudo /usr/local/bin/cipi-cache-clear <app> --status` says `"purge_except": true`. With one that does not, all the sites go along.
- The plugin adds the exceptions by itself, from the network's list of sites. An archived, deleted or spam site is not one: what is left of it in the cache goes with the main site's pages.
- One purge takes 499 of them. In a larger network the other sites go along with the main one.
- If the other sites show something of the main one, such as its menu, a change there no longer empties their cache. Run `wp cipi-cache purge --network` after it, or have all the sites go along again:

```php
add_filter('cipi_cache_sites_kept', '__return_empty_array');
```

The filter gets the sites that stay (`$sites`, as `https://example.com/shop/*`) and the prefix that is purged (`$scope`). Take a site out of the list and it goes along. An answer that is not a list keeps none.

## Bedrock and Radicle

The plugin works the same on [Bedrock](https://roots.io/bedrock/) and [Radicle](https://roots.io/radicle/), with WordPress in `/wp/` and the content folder moved: pages are purged as visitors ask for them (`/hello-world/`, never `/wp/…`), and the page in wp-admin finds its files wherever Composer put the plugin.

**On Cipi**, both are WordPress apps, told by the folder they are served from:

```bash
sudo cipi app create --wordpress --docroot=web      # Bedrock (Cipi 5.23.0 and later)
sudo cipi app create --wordpress --docroot=public   # Radicle (Cipi 5.27.0 and later)
```

Each deploy runs `composer install`, shares the `.env` and the uploads between releases (on Radicle, Acorn's logs and sessions too, and `acorn optimize` before the release goes live), and empties the page cache once the new release is live (unless it was turned on with `cipi cache <app> on --no-deploy-clear`). WordPress's cron and WP-CLI point at `/wp`: with WP-CLI installed (`sudo cipi package install wp-cli`), `wp cipi-cache status` works from any folder.

**The plugin** is [`cipi/cache-wp`](https://packagist.org/packages/cipi/cache-wp) on Packagist:

```bash
composer require cipi/cache-wp
```

Commit `composer.json` and `composer.lock`, deploy, then `wp plugin activate cipi-cache`. It goes to `web/app/plugins/` (Bedrock) or `public/content/plugins/` (Radicle), and its classes are loaded by the project's autoloader. As a must-use plugin, add `cipi/cache-wp` to the `installer-paths` of `mu-plugins`: Bedrock's autoloader loads it, there is nothing to activate. If it was installed as a plugin before, delete that folder first (`web/app/plugins/cipi-cache`, or `public/content/plugins/cipi-cache`), then run `composer update --lock` and `composer install`: Composer leaves the old copy there, and two copies stop the site with an error.

**Installed as `cipi-sh/cache-wp`**, from the GitHub repository? That was its name before it was on Packagist. `composer install` goes on working from your `composer.lock`; `composer update` no longer finds the old name. Change it once:

```bash
composer remove cipi-sh/cache-wp
composer config --unset repositories.cipi-cache
composer require cipi/cache-wp
```

The folder is the same (`cipi-cache`) and so are the settings, and the plugin stays active. As a must-use plugin, change the name in `installer-paths` too, before the last command.

- **Releases of your own** (a Deployer recipe of yours, a custom app): serve `current/web` (or `current/public`), run `composer install` in the deploy, and end it with `wp cipi-cache purge --all` (`--network` on a multisite). A deploy Cipi does not run itself does not empty the cache.
- **Acorn's routes** (`routes/web.php`) are not WordPress pages: the plugin does not know them, and Cipi does not cache them. They are in Acorn's `web` group, which starts a session: every response sets its cookie, and Cipi caches no response that sets one; it also says `Cache-Control: no-cache, private` unless the route says otherwise. A route to cache needs both: no session (`->withoutMiddleware([\Illuminate\Session\Middleware\StartSession::class, \Illuminate\View\Middleware\ShareErrorsFromSession::class])`) and a public `Cache-Control` (`->middleware('cache.headers:public;max_age=600')`). It is then kept for its `max-age`: purge it from code with `cipi_cache_purge(['/route', '/route/'])`: Acorn answers at both addresses, and each is a page of its own in the cache. The session cookie counts for the whole site: a visitor who has been on one of these routes, even by a request in JavaScript, sends it with every page, and Cipi then skips the cache for that visitor until it expires (two hours by default). Leave the session out of the routes every visitor calls.
- **Acorn handling WordPress's requests** (`withRouting(wordpress: true)`, as Livewire asks): every page then sets a session cookie, and Cipi caches no page that sets one — the site works, nothing is cached, and nothing says so. Radicle does not turn it on: its WordPress pages are cached as they are. Check with `curl -s -o /dev/null -D - https://example.com/ | grep -i set-cookie`. Unless the WordPress pages need the session (Livewire forms on them), leave it out of them in the `withMiddleware` Radicle's boot file already calls, with an empty function (`public/content/mu-plugins/00-acorn-boot.php`; a second `withMiddleware` would replace the first). The class must be Acorn's own `StartSession` (Acorn 5.1 and later):

  ```php
  ->withMiddleware(function (Middleware $middleware): void {
      $middleware->wordpress(remove: [
          \Roots\Acorn\Session\Middleware\StartSession::class,
          \Illuminate\View\Middleware\ShareErrorsFromSession::class,
      ]);
  })
  ```

  Acorn's own routes keep their session. A page that does need it is never cached, whatever the plugin does.

### The object cache on Bedrock and Radicle

From Cipi 6.0.0, `sudo cipi cache <app> object on` works here too. `wp-config.php` is in Git, so Cipi writes the host, the port and the password into the `.env`, and the project turns them into constants. Once, in `config/application.php` (Bedrock) or `bedrock/application.php` (Radicle), with its other `Config::define` lines:

```php
Config::define('WP_REDIS_HOST', env('WP_REDIS_HOST'));
Config::define('WP_REDIS_PORT', env('WP_REDIS_PORT'));
Config::define('WP_REDIS_PASSWORD', env('WP_REDIS_PASSWORD'));
Config::define('WP_REDIS_DISABLED', env('WP_REDIS_DISABLED') ?? false);
```

Then the plugin: `composer require wp-plugin/redis-cache`, or `wpackagist-plugin/redis-cache` in a project whose `composer.json` still has WPackagist (`wpackagist.org`) as its repository. Commit, deploy, and as the app's user `wp plugin activate redis-cache` and `wp redis enable`. That writes the drop-in, `web/app/object-cache.php` (Bedrock) or `public/content/object-cache.php` (Radicle), into the release that is live: commit it too, or the next deploy drops it. The **Object cache** line says which of these steps is left. On an older Cipi it says to update.

## Troubleshooting

**Tools → Site Health** asks Cipi too: it shows a critical issue when the site cannot reach Cipi, and a recommendation when the page cache of the app is off or *Purge when content changes* is off — each with what to do.

| It says | Meaning |
| --- | --- |
| `sudo: a password is required` | Sudo has no rule that lets the site reach the app's cache: it can happen to an app that `cipi sync` brought from another server. `sudo cipi cache blog off`, then `sudo cipi cache blog on`, usually add it: the cache is emptied, its settings stay. On a Cipi older than 5.18.0, `sudo cipi self-update` after them |
| `The page cache of 'blog' is off` | Turn it on: `sudo cipi cache blog on`, or from the panel |
| `Not a page of 'blog'` | A URL on a domain that is not the app's: add it as an alias (`cipi alias add`) |
| `proc_open and exec are disabled` | This PHP may not run commands; the plugin cannot reach Cipi. Not the case on a Cipi app |
| `Cipi on this server is too old to tell the site` | The page cache's settings are read from a current Cipi: `sudo cipi self-update` on the server. Purging works all the same |
| A page is never a `HIT` | **Is a page cached?**, on **Cipi Cache → Overview**, says why, and [what it means](#why-a-page-is-never-a-hit) |
| Site Health: *Page cache is not detected* | WordPress reads `X-Cache-Status`, the header Cipi answers with, from 7.0; the plugin adds it before. The test asks for the home page: with the cache on, a `MISS` there (just purged) turns into `HIT` at the next visit |

## Requirements

WordPress 6.6+, PHP 8.1+, on a Cipi server whose apps can purge by page — a current Cipi (`sudo cipi self-update`).

The plugin is in English, as the rest of Cipi, whatever the language of the site.

## The page in wp-admin

Its source is in `js/`: React components with JSX, built with [`@wordpress/scripts`](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-scripts/), as WordPress's guides do it. The `@wordpress/*` packages are not bundled: they are the scripts WordPress already has, listed by the build in `assets/page.asset.php`.

```bash
npm ci
npm start                          # builds again on every change
npm run build                      # js/ → assets/
npm run lint:js && npm run lint:css
npm run test:js                    # what the page says of a page it asked for, the settings it sends, the numbers
```

`assets/` is committed, built: a Composer install, and the release zip, take it as it is. CI checks that it is what `js/` builds to.

## Tests

```bash
composer dump-autoload    # once, and after adding a class: the classes in src/ are loaded by it
php tests/run.php
```

WordPress is stood in for, and every command the plugin would run is recorded instead.

A class goes in `src/`, one per file, named as the file (`Cipi\Cache\NoCache` → `src/NoCache.php`): nothing else lists it. The plugin has no dependencies; Composer only writes the autoloader, kept out of git (`vendor/`) and put in the zip.

## Releasing

A release is a pull request into `main`. In it, write the version's entry in `CHANGELOG.md` — `## [1.2.3] — 2026-01-31` and what changes — and run `scripts/bump-version.sh`: it puts the version in `cipi-cache.php` (the header and `CIPI_CACHE_VERSION`) and `readme.txt` (`Stable tag`, and an entry made from `CHANGELOG.md`'s when it has none). Commit both. Merging it is all:

- The **`tests`** workflow fails a pull request whose `cipi-cache.php` and `readme.txt` do not say the version of `CHANGELOG.md`'s last entry, and says which command to run. Its `zip` job builds what the release would; the zip is in the run's artifacts.
- The **`release`** workflow, on the merge into `main`, sees a version that `CHANGELOG.md` did not have before and that has no tag: it builds `cipi-cache.zip`, then makes the release on the merge commit — the tag `1.2.3`, the entry as its notes, the zip attached. A version that was already in `CHANGELOG.md` is never tagged by a later push.
- A tag pushed by hand (`1.2.3` or `v1.2.3`, with git or from GitHub's release page) still works: the workflow builds the zip from the tag and attaches it to the release, which it creates (with the entry as its notes) when there is none. The zip says the tag's version whatever `cipi-cache.php` and `readme.txt` said at that commit: `scripts/build-zip.sh` stamps it (`scripts/version.php`). The only thing a release refuses is a version without its entry.
- A release left without its zip is built again by the next push to `main`, if it is the latest, or by **Actions → release → Run workflow**, with its tag.

## License

MIT
