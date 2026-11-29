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

Or without WP-CLI: download [`cipi-cache.zip`](https://github.com/cipi-sh/cache-wp/releases/latest/download/cipi-cache.zip), then **Plugins → Add New → Upload Plugin**, and activate it. With Composer (Bedrock): `composer require cipi-sh/cache-wp`.

**Tools → Cipi Cache → Check the connection** says whether the site reaches Cipi. That is all: there is nothing to configure.

## What is purged, and when

| Change | Purged |
| --- | --- |
| A post published, updated or unpublished | The post (with its comment pages, its feed, its AMP page), its categories, tags and other public terms with their parents, its author, its year, the archive of its type, the home page and its pagination, the blog page, the feeds, the sitemaps |
| Its slug or its parent changed | The old address too |
| A post trashed or deleted | The same, from before it went |
| A comment approved, edited, removed | The post and the comments feed |
| A category, tag or other term edited or deleted | The term, its parents, the listings |
| WooCommerce: stock or stock status of a product or a variation | The product, its categories, the shop |
| A menu, widgets, the theme, the Customizer, block templates or global styles, the site's title, tagline, permalinks or reading settings, an update of WordPress, a plugin or a theme, a plugin activated or deactivated | Every page — they are on every page |
| A draft, a revision, an autosave, a type that is not public | Nothing |

Every change of a request is gathered and sent to Cipi **once, at its end**: saving a post with ten categories is one call.

A page is purged on **every domain and alias of the app**, over http and https, with its `?utm_…` variants. A page with a `*` is every page under it: `/category/news/*` takes `/category/news/page/2/` and its feed along.

## How it purges

Cipi keeps the cached pages as files that belong to nginx; the app's user cannot delete them. It may ask root for exactly one thing about them, without a password, and only for its own app:

```bash
sudo /usr/local/bin/cipi-cache-clear blog                                   # every page
sudo /usr/local/bin/cipi-cache-clear blog /hello-world/ '/category/news/*'  # those pages
```

That is what the plugin runs, with `proc_open` (no shell) or, where that is disabled, `exec` with each argument quoted. Cipi checks every page before it deletes anything: a path, a `*` at its end, or a URL on one of the app's own domains.

The app is the Linux user PHP runs as — on Cipi, the app's name. Define `CIPI_CACHE_APP` in `wp-config.php` if it is another.

## Settings

**Tools → Cipi Cache**:

- **Purge on changes** — off, and only what you purge by hand (or code asks for) is purged.
- **What to purge** — the pages a change touches (default), or every page on any change: simpler, and fine for a small site.
- **Also purge, every time** — pages that show content from elsewhere: a landing page with the latest posts (`/`, `/events/*`).
- **Last purges** — when, why, what, and what Cipi answered.

The toolbar has **Purge this page** and **Purge every page**; the lists of posts and pages have **Purge from cache**.

## WP-CLI

```bash
wp cipi-cache purge /hello-world/ '/category/news/*'
wp cipi-cache purge --post=123          # the pages that post is on
wp cipi-cache purge --all
wp cipi-cache status
```

## From a theme or a plugin

```php
cipi_cache_purge(['/landing/', '/events/*']);   // purged with the rest, at the end of the request
cipi_cache_purge(true);                          // every page

// More pages for a post: a custom listing that shows it
add_filter('cipi_cache_post_pages', function (array $pages, WP_Post $post) {
    if ($post->post_type === 'event') {
        $pages[] = '/calendar/*';
    }
    return $pages;
}, 10, 2);
```

Filters: `cipi_cache_post_pages` (`$pages, $post`), `cipi_cache_term_pages` (`$pages, $term`), `cipi_cache_app` (the app's name).

## Multisite

Each site's pages are sent as whole URLs (`https://shop.example.com/x/`), so a change on one site leaves the cache of the others. Every site's domain has to be a domain or an alias of the same Cipi app.

## Troubleshooting

| It says | Meaning |
| --- | --- |
| `sudo: a password is required` | The app was created before purging by page existed: `sudo cipi self-update` on the server adds the rule |
| `The page cache of 'blog' is off` | Turn it on: `sudo cipi cache blog on`, or from the panel |
| `Not a page of 'blog'` | A URL on a domain that is not the app's: add it as an alias (`cipi alias add`) |
| `proc_open and exec are disabled` | This PHP may not run commands; the plugin cannot reach Cipi. Not the case on a Cipi app |

## Requirements

WordPress 6.0+, PHP 8.1+, on a Cipi server whose apps can purge by page — a current Cipi (`sudo cipi self-update`).

## Translations

The plugin speaks the site's language where a translation exists: Italian comes with it, in `languages/`. A translation in `wp-content/languages/plugins/` (`cipi-cache-<locale>.mo`) takes the place of the one in the plugin.

For another language, start from `languages/cipi-cache.pot`. After a string changes in the code, make it again, then the files WordPress reads:

```bash
wp i18n make-pot . languages/cipi-cache.pot --exclude=tests,scripts,build
wp i18n update-po languages/cipi-cache.pot languages/
wp i18n make-mo languages && wp i18n make-php languages
```

## Tests

```bash
php tests/run.php
```

WordPress is stood in for, and every command the plugin would run is recorded instead.

## Releasing

Set the version in `cipi-cache.php` (the header and `CIPI_CACHE_VERSION`), `readme.txt` (`Stable tag`) and `CHANGELOG.md`, then push a tag with that version — `1.2.3`, or `v1.2.3`. The `release` workflow builds `cipi-cache.zip` (`scripts/build-zip.sh`: the plugin in a `cipi-cache/` folder, every file linted) and attaches it to the release of that tag, which it creates when there is none. For a tag already pushed: **Actions → release → Run workflow**, with the tag.

## License

MIT
