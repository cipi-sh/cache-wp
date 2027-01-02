# Changelog

## [Unreleased]

## [1.4.0] — 2027-01-02

### Added

**Never cache these pages**, in **Cipi Cache → Settings** (#64). Keeping a page out of the cache took someone with access to the server (`cipi cache <app> exclude`), or code. An administrator of the site can now name it: a path (`/quote/`), or every page under one (`/members/*`), one for each line. WordPress sends these pages with its no-cache headers, as it does for `DONOTCACHEPAGE`, and Cipi does not keep them; nor does a browser or a CDN.

- For a page that changes by the minute or from one visitor to the next, and for the landing page whose form reads the `gclid`: cached, every lead would carry the first click's. `/landing/` is `/landing/?gclid=…` too.
- A page is purged when it is added, with *Purge when content changes* off too: the copy in the cache would go on being served.
- *Is a page cached?* says when a page is in the list, and so does the page: `X-Cipi-Cache: not cached (settings)`.
- The list is empty until you write in it. Nothing changes on update, and no newer Cipi is needed. On a multisite, pages of this site only.

**An action after Cipi purged: `cipi_cache_purged`** (`$pages, $result`), to purge the same pages from a CDN in front of the site. It runs once for each purge, only when Cipi answered every call without an error, and not for a connection check. A callback that throws does not undo the purge: the log shows what it threw. The README has an example.

**An *Object cache* line on the Cipi Cache page**: whether WordPress has a persistent object cache, which one, whether it is connected when it says so, and the next command to type. It is read from WordPress, with nothing asked of the network, and no `WP_REDIS_*` value is shown. A command is shown only where Cipi takes it: not for a WordPress in a subfolder of the site, nor where the site has `WP_REDIS_*` lines of its own. Where those are beside Cipi's, it says to remove them, also when it is connected: it can be to the site's Redis.

- **On Bedrock and Radicle** (Cipi 6.0.0 and later) Cipi's lines are in the `.env`, and the line on the page says which step is left: the four lines of the project that read them, the plugin, or its drop-in to commit. On an older Cipi it says to update. The README has the steps.

**The site's own cookies and tracking parameters.** Cipi 6.0.0 lets an app name the cookies that skip its page cache and the parameters that do not change a page. **Cipi Cache → Server** has a line for each, *Cookies that skip it* and *Tracking parameters*, with the `cipi cache` command that changes it, and `wp cipi-cache status` lists them when there are any. A Cipi before 6.0.0 does not say, and the lines are not there. `Status::data()` has `cookies` and `params`: a list, or null when Cipi does not say.

**Is a page cached?**, on **Cipi Cache → Overview**. Type a path, press **Check**: your browser asks for the page without your cookies, as a new visitor does, and the card says how the page cache answered, why, and what to do. The five reasons of `X-Cache-Skip` need Cipi 6.0.5. It asks only when you press the button, and only for pages of this site. A command that asks the same from a terminal is below it; it is all there is when wp-admin is on another address than the site. *What Cipi never caches* has the word of `X-Cache-Skip` next to each rule.

- Nothing changes in what is purged, nor on the server.

### Fixed

**A product moved to another category stayed listed in the old one.** WooCommerce's REST API, an import or a sync, `wp post term` and `wp_set_post_terms()` change a post's terms without saving the post, and the archive it left was not purged; with `wp post term` and `wp_set_post_terms()`, nothing was. They purge now what an update of the post does, once, with the archives it leaves and, where its category is in its address (`/%category%/%postname%/`), the old address. The same terms set again purge nothing. Deleting a term purges each post that had it too; past about 1,500 pages, every page of the site.

**`wp cipi-cache status` purged pages that were waiting.** It checked the connection through the request's own queue: a page another change had queued in the same request was purged with the check, outside the log. The check asks for one page that does not exist, on its own. And a check that failed with no output stopped at *Cipi could not be reached:*; it says that the command failed and the server said nothing.

**A page without its styles after Elementor cleared its CSS files.** *Clear Files & Data*, its Site Settings, its global variables or `wp elementor flush-css` delete the CSS files the cached pages link, and Elementor writes a page's file again only when PHP makes that page: until it expired, a cached page stayed unstyled. Every page is purged then, and when its global classes are published; the log says *Elementor cleared its CSS files*. On a multisite, every page of that site. It is in the group of the templates and global styles, in *Purge every page when these change*: a site that turned that group off keeps its pages here too.

**A line under the first column only, at the end of the *The page cache* table** (**Cipi Cache → Server**). The last row has no line under it, and its name kept one.

**After a purge, the plugin says what Cipi did.** It counted the pages it had asked for: *Every cached page was purged* with the page cache off, *1 page purged from the cache* for a page that was not in it. It now reads Cipi's answer, on the Cipi Cache page, in the notices of the toolbar and of *Purge from cache*, and in the `text` of the REST API. A page that was not in the cache, or a page cache that is off, is not an error: there was nothing to purge.

- **Purge from cache**, in the lists of posts, says how many cached copies went, not how many pages it asked for. Copies, because that is what Cipi counts: one for each domain, for http and https, and one more for a page's links with `?utm_…`. For a post deleted for good in the meantime, or one with no page to purge, it says so, and logs nothing.
- **A purge that failed with no output** stopped at *The cache could not be purged:*, and at *Error:* in WP-CLI. It says that the command failed and the server said nothing; so do the log and the connection, as the page opens and after a purge, which said *exit code 1*. Several calls that failed for one reason give it once.
- **What the cache holds**, on **Overview** and **Server**, is read again after each purge, and a *Check again* that was slower no longer puts back what it was before. Before, it changed only with *Check again* or a reload. For this, a purge from the page or the REST API asks Cipi once more, and the answer of `POST …/purge` also has `connection`, `cache` and `summary`.
- In the log, the column *Purged* is *Pages*: what Cipi was asked for, even when nothing was purged. `wp cipi-cache status` marks the purges that failed. An error of `wp cipi-cache purge` now says first that the cache, or some pages, could not be purged.
- **`POST …/purge` with an empty path** (`{"path": ""}`) purged every page: a script whose variable was empty emptied the cache. It is a `400` now, and nothing is purged. Without `path`, it purges every page as before.

**Purge this page and Purge every page answer on the site.** From the toolbar on the site they purged and said nothing: the answer waited for the next page of wp-admin. It is now under the toolbar, once, with a button that closes it. Visitors never see it. A page without a toolbar leaves it for wp-admin, as before.

- From the block editor, which hides the notices of wp-admin, the answer to **Purge every page** was lost. It is a message of the editor now: one that stays until you close it when it failed or the page cache is off.

**A save that sends only some settings keeps the others.** `{"cipi_cache": {"mode": "all"}}` through `/wp/v2/settings`, or the same from `update_option()` or `wp option update`, also turned purging off and emptied *Also purge, every time*. A setting left out now keeps its saved value; *Also purge, every time* sent empty is emptied. The groups of *Purge every page when these change* are kept one by one. The Cipi Cache page sends every setting and works as before.

- If a script left a setting out to reset it, send the value it should have now: `wp option patch update cipi_cache always ''`, `wp option patch update cipi_cache mode smart`. For the same reason `wp option patch delete cipi_cache always` leaves the value as it is. `wp option delete cipi_cache` still puts every setting back to its default.

**"Also purge, every time" says which lines are not saved, and which are never purged.** A line that is not a path or a full URL (`shop`, `www.example.com/shop/`), and any page past the 50th, disappeared from the box on save with "Settings saved". The other lines are saved as before, and the Settings tab lists the rest under the box, with why.

- A line can also be saved and never purged: on a multisite, a page of another site, or a path outside the folder of a site in a folder (`/landing/` for `/shop/landing/`); on a single site, every page of another domain (`https://old.example.com/*`). What is purged does not change and the lines stay saved, but the tab now says which they are, and why, also for those saved before.
- A save through `/wp/v2/settings` that sends `always` answers with both, in `cipi_cache_not_saved` and `cipi_cache_never_purged`, each with `line` and `why`, beside `cipi_cache`.
- `update_option()` and `wp option update` save the good lines and still say nothing of the others.

**The Cipi Cache page with a keyboard, a screen reader or a phone.**

- After **Save changes** or **Undo** with the keyboard, the focus goes back to the setting changed last. **Purge**, **Purge every page** and **Check again** keep it, and an error that is closed leaves it on the tab. Before, the next Tab started from the top of the page.
- A screen reader says that there are unsaved changes, and where the buttons are, and what **Check again** found.
- The page scrolls to an error that is out of sight.
- **Purge this page**, when it finds the page cache off, leaves the focus on the tab: its card goes away with the cache.
- What is typed in *Purge a path* while another path is being purged stays. It was lost.
- What is changed while the settings are being saved stays, to be saved next. In *Also purge, every time* and in the list of what purges every page, it was lost.
- On a phone, the message at the bottom (*Settings saved.*) no longer goes past the side of the screen, and the last row of the tables in **Server** and **Log** no longer has a line on the edge of the card.

**Multisite: a path purged from code or with `wp cipi-cache purge` is the current site's.** The sites of a network are one Cipi app with one cache, and `cipi_cache_purge()`, the filters `cipi_cache_post_pages` and `cipi_cache_term_pages` and the command sent a path bare: `/hello-world/` was that path on every domain of the network, and `/*` emptied the cache of every site. `/hello-world/` is now `https://shop.example.com/hello-world/`, and `/*` every page of that site, as in *Purge a path*. In a network in sub-folders a site's paths are under its folder (`/shop/…`), and the main site's `/*` leaves the others cached (below, *Multisite in sub-folders*).

- **In code**, the site is the one WordPress is on when `cipi_cache_purge()` is called: after `switch_to_blog()`, that one. A page of another site is left out; with `WP_DEBUG` on, a notice says which.
- **In the two filters**, a path that is not under the site's folder is left out, with the same notice. A whole URL goes as it did, also one of another site. In a network in sub-folders, `home_url('/calendar/*')` names it with the folder.
- **In the shell**, it is the site `--url` names, the main one without it. A page of another site is an error, and nothing is purged.
- **For the network**: `cipi_cache_purge_network()`, new, and `wp cipi-cache purge /hello-world/ --network` purge a path on every domain, or a URL of any site.
- **What to change on a network.** Code that calls `cipi_cache_purge()` for a path on every site, a URL of another site or, from a site in a folder, a page of the main one: call `cipi_cache_purge_network()`. A script that does the same: add `--network`. A filter that adds a page of another site: add its URL; for a path on every domain, call `cipi_cache_purge_network()` in it.
- **`--network` with a page purges that page alone** on a multisite. It emptied the cache of every site. A script that wants that: `wp cipi-cache purge --network`, with no page. With `--all` or `--post` it still empties them all.

**`wp cipi-cache purge` checks every page it is given before it purges any**, on a single site too. When one of them was not a page, or `--post` named no post, the command ended with an error and still purged what it had read so far: with `--all` or `--network`, every page. Now nothing is purged.

**`--no-network` and `--no-all` are no longer `--network` and `--all`**, on a single site too: they purged every page. Nothing else changes on a single site.

**Settings and templates that every visitor sees, and that purged nothing when they changed.** The old pages stayed until they expired. Each now purges every page, with the checkbox of its group.

- **The site's logo**, set or removed in the site editor; ***Discourage search engines***; how many posts a feed has, and full text or excerpt.
- **A setting saved for the first time**: the site's language, the first changes to a theme, a plugin's first widget. WordPress adds the option instead of updating it, and only updates were seen. An option that WordPress adds by itself with nothing in it, when a visitor opens a page, purges nothing; nor does making a new site of a network.
- **A template or a template part reset or deleted** in the site editor, global styles or a navigation menu deleted. One deleted from the trash purges nothing: it was on no page.
- **Additional CSS** saved by a plugin or a script. Saved in the Customizer, it already did.

**The navigation menu that WordPress makes by itself, when a visitor opens a page of a site with none, no longer purges every page.** That page is made with it, and no other was made without.

**A synced pattern that changes purges the pages it is in.** Edited, trashed or deleted, it stayed as it was on those pages until they expired. The posts and pages that have it, also inside another pattern, are purged with their archives, as if each was edited. When a template, a template part, a navigation menu or a widget has it, every page is, with the checkbox of *Templates* or *Widgets*; so is every page, whatever the checkboxes say, when more than 1,500 would go, or when the database gives an error to the search for them (the log says so). A new name, a draft or a pattern that is not synced purges nothing.

- Saving a synced pattern takes longer on a site with many posts, because their content is searched for it: with 10,000 posts, up to 0.6 s with MariaDB and 0.8 s with MySQL, on a laptop.
- A pattern that a theme or a plugin shows from its own code or settings cannot be found: add those pages to *Also purge, every time*.

**The feed at `/feed`, without a slash at its end.** Where permalinks have no slash at their end, the feed is at `/feed`, and it was never purged: new posts reached it only when the page expired. It is now, and so are `/comments/feed` and, where posts have their address under an archive (`/2026/12/31/hello/`), the feed of that archive (`/2026/feed`). The old names nothing links to (`/rss2`, `/atom`) still wait until they expire.

**WP-CLI run as root said *Success* and purged nothing.** The app is the user PHP runs as, and `wp cipi-cache purge --all --allow-root` asked Cipi for an app called `root`: its cache is off, Cipi answered, and that was taken for a purge. Posts saved that way purged nothing either. As root, the app is now the user WordPress's folder belongs to. When that is root as well, the command fails and says what to do: run it as the app's user, or define `CIPI_CACHE_APP`. A user that cannot be an app (`www-data`) gets that advice too.

**A comment visitors never saw no longer purges its post.** One that is spam or waiting for moderation purged its post and the comments feed when it was edited, trashed or deleted: emptying the spam folder purged every post in it. So did the block editor's notes, which WordPress keeps out of the site. They purge nothing now, the pages of *Also purge, every time* included. An approved comment that is edited, trashed, marked as spam or deleted purges its post as before. So does a comment deleted for good that has approved replies: they were hidden with it in the trash or in the spam, and WordPress puts them back on the page.

**A grouped product kept the old price of the products in it.** WooCommerce's grouped product shows the name, the price and the stock of each of its products, and stayed in the cache when one of them changed. Every change of a product now purges the grouped products it is in too: their page and the archives they are in. Not covered: a product shown as an upsell on another product's page.

**The posts of a category whose slug changed, where permalinks have the category.** With `/%category%/%postname%/`, a category's new slug, its new parent or its deletion purges its posts too, at the old address and at the new one: only its archive was purged. The same for WooCommerce's products with their category in their address; a product category renamed, moved under another or deleted purges them all (`/shop/*`). Not covered: permalinks with another part before the category (`/%year%/%category%/`).

**A WooCommerce product's page stayed old after a save, where its category is in its address.** With `/shop/%product_cat%/`, a product can be in two categories as deep as each other, and has one of them in its address. When the categories had been dragged into an order that is not by name, a save purged `/shop/boots/tie/` while the page was `/shop/accessories/tie/`. Both are purged now, when the product is saved, when its price or stock changes, and when a review of it changes.

**Multisite in sub-folders: every page of the main site is no longer every page of the network** (cipi-sh/cipi#675). The main site's pages were purged as `https://example.com/*`, and that is `https://example.com/shop/` and the other sites too: a menu saved on the main site, its theme, *Purge every page* emptied the cache of them all. The plugin now tells Cipi which sites to leave where they are.

- **It starts when the server gets a Cipi whose `cipi-cache-clear` takes `--except=`**, which may be some nights after the plugin is updated: `sudo /usr/local/bin/cipi-cache-clear <app> --status` then says `"purge_except": true`. Until then Cipi refuses the option and purges nothing; the plugin asks again without it, and the other sites go along as before.
- **If the other sites show something of the main one**, such as its menu, a change there no longer empties their cache. To keep it as it was: `add_filter('cipi_cache_sites_kept', '__return_empty_array');`. The same filter can take only some sites out of those that stay.
- An archived, deleted or spam site is not left out: what remains of it in the cache goes with the main site's pages. One purge takes 499 sites; in a larger network the others go along.
- An update, a plugin activated for the network and `wp cipi-cache purge --network` purge every site, as before. Networks on sub-domains, sites on a domain of their own and single sites: nothing changes.

**The sitemaps of Yoast SEO, SEOPress and All in One SEO.** These plugins have an index and one map for each post type and taxonomy. Only the index was purged, so a new post was missing from `/post-sitemap.xml` until the page expired. Now a post or a term purges the maps it can be in, and the maps of other types stay in the cache. Without one of these plugins nothing changes.

**The Cipi Cache page did not open when the log had `<!--<script>` in it**, in a title or in an error of the server. It happened on WordPress 6.6, and nothing of that text was run: the page stayed empty.

**The Cipi Cache page shows one message at a time.** Messages piled up at the bottom for ten seconds each, so *Settings saved.* could stay beside an error that said the opposite. One that goes by now gives its place to the next, and what you do next clears them all.

- **An error stays** until you close it or do something else, also when the settings are saved in the meantime.
- **A purge with the page cache off** answers with a yellow notice that stays, as in the notices of wp-admin, not with the message of a purge that went through. The answer of `POST …/purge` has a `tone` for it: `success`, `warning` or `error`.
- **A screen reader** hears why a purge failed: the notice about the state of the cache came with the answer and erased it. It also hears that a purge, or *Check again*, is under way.
- **See the log** is on errors only. On a message that goes by, Enter closed the message instead of opening the log.
- The message starts where the cards do, and stays above the bar of unsaved changes. In a window from 783 to 960 pixels wide, the bar is in the middle of the page again.

**Cipi not reached, or the page cache off: the command is in the notice, to copy.** When sudo asked for a password, *How to change it* on **Overview** opened a table with no command in it; only Site Health had one. The notice now says what is wrong, and the command to run on the server is under it. So is the one for a cache that is nearly full, and for anything else that needs a look.

- **Fixed: what to do when sudo asks for a password.** The plugin said to update Cipi, in Site Health too, and on a Cipi that is up to date that changes nothing. Turning the page cache off and on again adds the rule of sudo that is missing: the two commands are there, in order, with what happens meanwhile. The update comes last, for a Cipi older than 5.18.0.
- A command that failed without a word comes with the one to run by hand, to see why. Site Health says the same, in the same words.
- **Page cache** is yellow when it is off, as in the notice and in the log: red is for what does not work. **Connection** is green then: Cipi answers. **Space used** no longer shows *0 B of 256.0 MB* then. On a multisite it is **Space, all sites**: the sites share one cache, and the figure is of them all. The lines under the figures are no longer cut short; only the reason of the last purge stops, after three lines.
- *Check again*, when WordPress itself does not answer, shows an error, and no longer says that Cipi was not reached.

**Purge a path: the URL of another site, in clear words.** On a single site it showed Cipi's own error, *cipi-cache-clear: not a page of 'blog'*. It says now that it is not a page of this site, where the site's pages are, and which domain the app does not have; the log says the last too. Cipi is asked as before, because only Cipi knows the aliases of the app: a URL on one of them is purged.

**The log says what came of each purge**, in words: *24 copies purged*, *Not in the cache*, *The page cache was off*, or *Failed:* and why. It repeated Cipi's answer, and the dot was green even when nothing had been purged. Green is now for pages that left the cache, grey for none in it, yellow for a page cache that was off, red for a failure. **Overview** has the same dots, shows all the words on a phone, and writes *Failed.* or *Nothing purged.* before the reason: *Nothing purged. By hand: /menu/*. Until now only the colour said it.

- An address in another alphabet is in letters (`/привет-мир/`), not in codes (`/%d0%bf%d1%80…`). On a multisite, a page of the site is its path, without the address in front. Only what you read changes, not what the log keeps nor what Cipi is sent.
- The date is in the site's format; the seconds are in its tooltip. The search finds a date too, as the line has it: *january 1*, *8:16*.
- On a phone a purge takes 117 pixels instead of 192, nothing goes past the side of the card, and the search is as wide as the card. A screen reader reads each value under its own heading, and hears how many purges a search leaves.
- With nothing purged yet, the page says what to expect, also when *Purge when content changes* is off.
- The search and *Failed only* stay as they are after a look at another tab.
- In the REST API, each line of `log` also has `date`, `tone`, `result` and `nothing`, true when Cipi said that no copy left the cache. `output` is Cipi's answer, as before.
- A purge asked from the page or the toolbar is *By hand: /menu/* on the page and in the REST API, not *Purged by hand: /menu/*: it could be one that purged nothing. WP-CLI prints what it printed, and the log keeps what it kept.

**Settings: what you change stays when you look at another tab.** A change not saved yet was lost, without a question, as soon as **Log** or **Overview** was opened. It stays now, and the bar with **Undo** and **Save changes** is on every tab, as is the question before you leave the page.

- **Back** and **Forward** in the browser go from tab to tab. Back left the page.
- The lines of *Also purge, every time* that are not saved are grouped by reason, five at a time with a button for the rest: thirty lines pasted in one go took 770 pixels, and two screens on a phone. Saved from another tab, a notice leads to them.
- Shorter words: what the pages a change touches are is under *What to purge*, and *Block themes: templates, styles and navigation* fits on one line. What each setting does has not changed.
- What has the focus is no longer under the bar of unsaved changes, in any tab, down to the link in WordPress's footer, also with the page enlarged to 400%: in a window up to 480 pixels high the bar is one line on the bottom edge, and while there is a bar the page ends with as much room as it takes. The focus on its two buttons is easy to see. For a screen reader, the menu of WordPress marks the tab that is open, not the one the page opened with.

**Overview answers the first question: is a page cached?** The card was in **Server**, under a table of twelve lines. It is on **Overview** now, beside *Last purges*, which shows eight instead of four, and the page still fits a laptop's screen.

- It starts with a field and a button. The command for a terminal comes with the answer, and the answer scrolls into view.
- **Purge this page** is in the answer for a cached page, for who still sees an old version of it, and for a copy that has expired. Once purged, the card no longer says *Cached*, but what came of it.
- A screen reader hears that the check is under way, has the name and the value of each figure together, and is told which field was wrong.

**The commands on the Cipi Cache page, and how they are copied.** A command with something to write at its end, such as `exclude add <path>`, was copied whole, and the shell answered with a syntax error. It is copied up to there now, ready to be completed.

- Each copy button has its command in its name for a screen reader, which also hears *Copied*. In **Server** there were fourteen with one name. When the browser refuses to copy, the page says so and selects the command, to copy by hand: it said nothing, or *Copied* on WordPress 6.6.
- **Overview** and **Server** say *4,127 copies* where they said *4127 pages*: Cipi counts files, and a page can have more than one. A round size has no decimals: *256 MB*. The line of `wp cipi-cache status` does not change.

**The toolbar's menu, the lists of posts and the question before *Purge every page*.**

- In the toolbar, **Purge this page** is the second entry and **Purge every page** the last: they were one under the other, and the second asks nothing. **Overview** is in the menu too: with the keyboard, *Cipi Cache* opens the menu and not the page.
- On a phone, Cipi's mark in the toolbar is in line with the other icons.
- A screen reader says of which post each **Purge from cache** is.
- On a multisite, **Purge every page** asks about *every page of this site*, which is what it purges. On a site with others in folders under it, it says whether they keep theirs: that depends on the server's Cipi and on `cipi_cache_sites_kept`.

**The Cipi Cache page, in line and easier to read.**

- On a wide screen **Purge every page** ends where the cards do: at 1,920 pixels it was 496 further out. The text of a notice starts where the text of the cards does, and so do the last purges and the names of the four figures on a phone. In **Settings**, the circle of a choice on two lines is beside the first.
- The example addresses in the help of a field, and the button of an error on WordPress 6.6, are over the contrast that WCAG AA asks for. That button starts where the words above it do.
- In high contrast, the checkboxes of *Purge every page when these change* show their tick (they looked empty), the bar of *Space used* is there, also when the cache is nearly full, and the bar of unsaved changes has an edge.
- Where wp-admin is written from right to left, sizes, dates, paths, titles and the names of the fields are no longer out of order (*MB 96.5*, *?Purge every page*). Where it is in another language, a screen reader knows that this page, its notices and its question are in English.

## [1.3.0] — 2026-12-23

### Added

**The cache warmed after a purge** (#26, proposed by Davide Prevosto). Cipi does it, not the plugin: it also knows when a deploy empties the cache, and it needs no WP-Cron. `sudo cipi cache <app> warm on`, off by default. From Cipi 6.1.0 it works after a purge from WordPress too: the pages purged are asked for again in the background, and after *Purge every page* the home page and the sitemap's.

- **Cipi Cache → Server** and `wp cipi-cache status` have a line for it, *Warmed*, with the command that turns it on or off. On Cipi 6.0, where only a deploy and the server's own commands warm, a site with it on is told so. A Cipi before 6.0.0 has no warming, and the line is not there.
- `Status::data()` has `warm`: true, false, or null when Cipi does not say.

### Changed

**`composer require cipi/cache-wp`** (#27, reported by Davide Prevosto). The package's name is `cipi/cache-wp`, the one it has on Packagist: no repository to add by hand. It was `cipi-sh/cache-wp`, which was never there, so the command failed on Bedrock and Radicle. The versions already released install under the new name as well.

- **If you added the GitHub repository and required `cipi-sh/cache-wp`**: `composer install` goes on working from your `composer.lock`, and `composer update` no longer finds the old name. Three commands change it, in the README ([Bedrock and Radicle](README.md#bedrock-and-radicle)). The plugin's folder and its settings are the same. Installed from the zip, nothing changes.

## [1.2.0] — 2026-12-18

Nine pull requests by Davide Prevosto — what a change purges, on a multisite and off — and one new setting.

**An archive that posts live under is purged as its own pages, not with every post** (#34). An archive goes as a prefix, for its pagination and its feed: `/2026/*`, `/shop/*`, `/blog/*`. Where posts have their address under it — permalinks by day or month (`/2026/11/27/hello/`), `/blog/%postname%/` with `/blog/` as the posts page, products under the shop — one edit purged them all: every post of the year, every product at each order that changes a stock. Such an archive now goes as its own page, its pagination, its feed and the endpoints a plugin adds to every archive (`/2026/`, `/2026/page/*`, `/2026/feed/*`, `/2026/amp/*`, with the site's own word for *page*), and the other posts stay in the cache. Elsewhere the prefix stays. A term that is edited still takes everything under it, and the posts under the blog page: its name is on them.

- Permalinks without a slash at their end: the post `a` was `/a*`, which is `/about` too. It is `/a` and `/a/*`.
- WordPress in a folder, or a site of a network in sub-folders, with a static front page: editing that page purged `/site/*`, the whole site. It is `/site/`.
- **What is no longer purged on those sites.** The other posts: what a theme shows on them of the changed one — previous and next links, related products — waits for the time a page is kept, as it already did with `/%postname%/`. What is under the shop or the blog page and is not a listing — a page of your own (`/shop/offers/`), a grouped product: *Also purge, every time* takes such a page. The `/embed/` and `/rss2/` addresses of an archive.
- `Rules::prefix()` gave way to `Rules::under()`, which returns a list (a page without a slash at its end is two targets). `prefix()` is kept, deprecated, with the answers it gave: code that calls it from a `cipi_cache_post_pages` filter goes on working.

**The archives a post or a term leaves** (#32). Moved from one category to another in Quick Edit, the classic editor or WP-CLI, a post stayed in the old category's archive until it expired: there WordPress saves the terms before the events the plugin listened to (1.1.4 fixed the block editor, where the order is the opposite). The same for its old author and its old year, from the block editor too, and for a term given a new slug or a new parent: its old address stayed. The pages a post or a term is on are now collected before the update as well (`pre_post_update`, `edit_terms`). A page named twice is purged once.

**A product whose price changed** (#33). A price changed through WooCommerce itself — its REST API, a scheduled sale, a variation — fired none of WordPress's events for a post, and visitors saw the old price until the page expired. `woocommerce_update_product` and `woocommerce_update_product_variation` now purge the product, its categories and the shop. And `woocommerce_variation_set_stock_status`, which gives the variation's id and not the product, purged the listings but not the product the variation is on: it does now.

**Post types and taxonomies that are publicly queryable but not public** (#28). Registered with `public => false, publicly_queryable => true`, a type has its pages and its archive on the site, and a taxonomy its archives: nothing purged them. A type or a taxonomy now has pages when it is public or when WordPress says it is viewable. WooCommerce's orders, coupons and variations are neither, and still purge nothing; nor do its emails (`woo_email`), queryable only for their preview. Two filters decide for a type or a taxonomy of your own: `cipi_cache_post_type_public` and `cipi_cache_taxonomy_public` (`$public, $name`).

**Multisite: a site purges its own pages, by hand and every time** (#24, #31). The sites of a network are one Cipi app with one cache. The toolbar's *Purge this page* sent the page its link named, and *Also purge, every time* what was typed: with a link changed by hand, or `/*` in the settings, the administrator of one site purged the pages of the others. Both now go through the check *Purge a path* has: a path is this site's (`/*` is every page of this site), a page of another site is refused — the toolbar says why on the next page of wp-admin — or left out.

- On a single site, a URL in *Also purge, every time* on a domain the app does not have (a staging site, an alias removed since) made Cipi refuse the whole call, the pages of the change with it, and only the log said so. A URL there goes as its path, on every domain of the app; every page of another domain (`https://old.example.com/*`) is left out.

**The Cipi Cache page: four tabs, and how things stand at a glance** (#37, by Davide Prevosto). The page was one long column, with the log on a page of its own. It is one page of four tabs, each with its address (`?tab=`) and its entry in the menu: **Overview** — the page cache, the connection, the space used and the last purge side by side, a notice when the cache is nearly full or a line of the server needs a look, a path to purge and the last purges; **Settings** — the settings, *Purge every page when these change* (#25) among them; **Log** — the last purges, with a search and the failed ones alone; **Server** — how Cipi caches the site, each command with a button that copies it, how WordPress reaches Cipi, what Cipi never caches. The connection is known as the page opens, from Cipi's answer to `--status`; *Check again* runs the whole check; *Purge every page* asks first. The old address of the log leads to its tab.

**The page cache says when it is nearly full** (#29). At 80% of its size or more, *It holds* is in bold — *nearly full: nginx deletes the pages asked for least recently to make room* — with the command that gives it twice the room (`sudo cipi cache <app> size 512m`, up to the 100g Cipi takes), and `storage disk` too for a cache in memory. `wp cipi-cache status` ends its line with it. Not while the app is suspended or nginx is not caching.

**Choose which site-wide changes purge every page** (#25). Menus, widgets, the theme and the Customizer, templates and global styles, the site's settings, updates, plugins turned on or off: each purges every page, and the only choice was *Purge on changes*, all or nothing. Each group has a checkbox now, in Cipi Cache → Settings, under *Purge every page when these change* (shown with *the pages a change touches*).

- All on by default, in the same option: a site that never opens the page purges exactly as before.
- **Translations have a group of their own.** WordPress updates language packs by itself, often, and each time every site of a network lost its cache. They still purge every page unless turned off; the log says *Translations were updated*.
- *Every page, on any change* is not one of the groups: with them all off it still purges every page when a post is saved.

**Bedrock and Radicle** (#30): a section of the README — the Cipi app (`--wordpress --docroot=web` or `public`), the plugin with Composer (it is not on Packagist yet: its repository first), as a must-use plugin, releases of your own, Acorn's routes and its session cookie, which keeps a page out of the cache.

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
