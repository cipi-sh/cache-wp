<?php
/**
 * Which pages a change touches.
 *
 * A post is on more pages than its own: the home page and the blog page list
 * it, so do its categories, tags and other terms, its author's page, the
 * archives of its year, month and day, the archive of its post type, the
 * feeds and the sitemaps. Each is purged as a prefix, so its pagination
 * (/page/2/), its feed (/feed/) and its AMP version go with it — unless posts
 * have their address under it: then these go by name, and the posts stay.
 *
 * The lists are filterable: `cipi_cache_post_pages` (for a post),
 * `cipi_cache_term_pages` (for a term), `cipi_cache_pages` (everything, last).
 * On a multisite, a path added there is this site's; a URL may be of any site.
 * Which post types and taxonomies have pages: `cipi_cache_post_type_public`,
 * `cipi_cache_taxonomy_public`.
 */

namespace Cipi\Cache;

// Asked for by its address: nothing. Not exit: Composer's autoloader can load
// this file before WordPress (Bedrock), and exit would end that process.
if (! defined('ABSPATH')) {
    return;
}

final class Rules
{
    /**
     * @param  string  $was  its address before its terms changed (it can have a category in it)
     * @param  array<string, list<int>>  $changed  by taxonomy, the terms it was given or lost (term_taxonomy_ids)
     * @return list<string> the pages a post is on — its own first
     */
    public static function forPost(\WP_Post $post, string $was = '', array $changed = []): array
    {
        $link = get_permalink($post);
        // The post, its comment pages, its feed, its AMP page.
        $pages = self::pagesOf($post);
        // Where it was before a change of slug or status (set by Hooks).
        $old = get_post_meta($post->ID, '_cipi_cache_old_link', true);
        if (is_string($old) && $old !== '' && $old !== $link) {
            $pages = array_merge($pages, self::under($old));
        }
        if ($was !== '' && $was !== $link && $was !== $old) {
            $pages = array_merge($pages, self::under($was));
        }
        // An archive's address can be the start of its posts' own: /2026/ of /2026/11/27/hello/, /shop/ of
        // /shop/red-shoes/. (The old link too: a post unpublished has lost its own.)
        $own = [self::path((string) $link), self::path((string) $old), self::path($was)];

        $pages = array_merge($pages, self::listings());

        $type = get_post_type_object($post->post_type);
        if ($type !== null && ! empty($type->has_archive)) {
            $archive = get_post_type_archive_link($post->post_type);
            if (is_string($archive) && $archive !== '') {
                $pages = array_merge($pages, self::archives([$archive], $own));
            }
        }

        foreach (get_object_taxonomies($post->post_type) as $taxonomy) {
            if (! self::publicTaxonomy($taxonomy)) {
                continue;
            }
            $terms = get_the_terms($post, $taxonomy);
            $terms = is_array($terms) ? $terms : [];
            // The archives it left. Together with the ones it is in: posts under one of them are under each.
            foreach (array_diff(array_unique($changed[$taxonomy] ?? []), array_column($terms, 'term_taxonomy_id')) as $ttId) {
                $term = get_term_by('term_taxonomy_id', $ttId, $taxonomy);
                if ($term instanceof \WP_Term) {
                    $terms[] = $term;
                }
            }
            $links = [];
            foreach ($terms as $term) {
                foreach (self::termAndParents($term) as $t) {
                    $links[] = get_term_link($t);
                }
            }
            $pages = array_merge($pages, self::archives($links, $own));
        }

        if (post_type_supports($post->post_type, 'author')) {
            $author = get_author_posts_url((int) $post->post_author);
            if (is_string($author) && $author !== '') {
                $pages = array_merge($pages, self::archives([$author], $own));
            }
        }

        if ($post->post_type === 'post') {
            $time = strtotime((string) $post->post_date);
            if ($time !== false) {
                [$y, $m, $d] = [(int) gmdate('Y', $time), (int) gmdate('m', $time), (int) gmdate('d', $time)];
                foreach ([get_year_link($y), get_month_link($y, $m), get_day_link($y, $m, $d)] as $l) {
                    $pages = array_merge($pages, self::archives([$l], $own));
                }
            }
        }

        // A page's parents list it in their menus and children blocks: their own
        // page, exact — as a prefix a parent would take every sibling with it.
        if (is_post_type_hierarchical($post->post_type)) {
            foreach (get_post_ancestors($post) as $ancestor) {
                $l = get_permalink($ancestor);
                if (is_string($l)) {
                    $pages[] = self::path($l);
                }
            }
        }

        if ($post->post_type === 'product' && function_exists('wc_get_page_id')) {
            $shop = wc_get_page_id('shop');
            if ($shop > 0) {
                $pages = array_merge($pages, self::archives([get_permalink($shop)], $own));
            }
            foreach (self::groupsOf($post->ID) as $group) {
                $pages = array_merge($pages, self::forPost($group));
            }
        }

        $pages = array_merge($pages, self::seoSitemaps([$post->post_type], get_object_taxonomies($post->post_type), true));

        $pages = apply_filters('cipi_cache_post_pages', $pages, $post);

        return self::unique(self::ofThisSite($pages, 'cipi_cache_post_pages'));
    }

    /**
     * The least a change of a post's terms touches, for when code of the site
     * throws in forPost(): the address it had, the one it has, the listings,
     * the archives of the terms it was given or lost. Each on its own, without
     * those that throw too. An archive goes with its own pages alone: whether
     * posts are under it may not be known.
     *
     * @param  string  $was  as for forPost()
     * @param  array<string, list<int>>  $changed  as for forPost()
     * @return list<string>
     */
    public static function leastFor(int $postId, string $was, array $changed): array
    {
        $parts = [
            static fn (): array => $was !== '' ? self::under($was) : [],
            static fn (): array => self::under((string) get_permalink($postId)),
            static fn (): array => self::listings(),
        ];
        foreach ($changed as $taxonomy => $ttIds) {
            foreach (array_unique($ttIds) as $ttId) {
                $parts[] = static function () use ($taxonomy, $ttId): array {
                    $term = get_term_by('term_taxonomy_id', $ttId, $taxonomy);
                    $links = $term instanceof \WP_Term ? array_filter(array_map(static fn (\WP_Term $t) => get_term_link($t), self::termAndParents($term)), 'is_string') : [];

                    return self::archives($links, array_map(static fn (string $link): string => rtrim(self::path($link), '/') . '/', $links));
                };
            }
        }
        $pages = [];
        foreach ($parts as $part) {
            try {
                $pages = array_merge($pages, $part());
            } catch (\Throwable) {
                // Hooks says what threw first.
            }
        }

        return self::unique($pages);
    }

    /**
     * The grouped products of WooCommerce a product is in: their page shows its
     * name, price and stock, and the listings they are in, a price made from
     * it. WooCommerce keeps the list on the group alone (_children).
     *
     * @return list<\WP_Post>
     */
    private static function groupsOf(int $productId): array
    {
        // A group is not looked for in other groups: two that name each other would never end.
        if (get_post_meta($productId, '_children', true)) {
            return [];
        }
        $groups = get_posts([
            'post_type' => 'product',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'no_found_rows' => true,
            // As WooCommerce stores it, serialized: a:1:{i:0;i:123;}. The key of an entry looks the same: checked below.
            'meta_query' => [['key' => '_children', 'value' => "i:{$productId};", 'compare' => 'LIKE']],
        ]);

        return array_values(array_filter($groups, static fn ($group): bool => in_array($productId, array_map('intval', (array) get_post_meta($group->ID, '_children', true)), true)));
    }

    /** @return list<string> a term's own pages, its parents', and the listings */
    public static function forTerm(\WP_Term $term): array
    {
        $pages = [];
        foreach (self::termAndParents($term) as $t) {
            $l = get_term_link($t);
            if (is_string($l)) {
                $pages = array_merge($pages, self::under($l));
            }
        }
        // Its name is on its posts: with them under the blog page, they go with it.
        $pages = array_merge($pages, self::listings(true));
        // Its slug can be in the address of its posts: their maps too.
        $taxonomy = get_taxonomy($term->taxonomy);
        $types = $taxonomy === false ? [] : array_filter((array) $taxonomy->object_type, [self::class, 'publicType']);
        $pages = array_merge($pages, self::seoSitemaps($types, [$term->taxonomy]));
        $pages = apply_filters('cipi_cache_term_pages', $pages, $term);

        return self::unique(self::ofThisSite($pages, 'cipi_cache_term_pages'));
    }

    /**
     * The addresses that have a category in them: with /%category%/%postname%/,
     * /news/* for the posts of News and of the categories under it. The same for
     * WooCommerce's products under their category. None when posts have no
     * category in their address, or have another part before it (/%year%/%category%/):
     * that is not one prefix.
     *
     * @return list<string>
     */
    public static function postsUnder(\WP_Term $term): array
    {
        $front = self::beforeCategory($term);
        if ($front === null) {
            return [];
        }
        $slugs = array_map(static fn (\WP_Term $t): string => $t->slug, array_reverse(self::termAndParents($term)));

        return self::under(home_url($front . '/' . implode('/', $slugs) . '/'));
    }

    /**
     * Every product, where they have their category in their address: /shop/*
     * with /shop/%product_cat%/. None for the other taxonomies, nor when
     * nothing is before the category: that would be the whole site.
     *
     * @return list<string>
     */
    public static function productsUnder(\WP_Term $term): array
    {
        $front = $term->taxonomy === 'product_cat' ? self::beforeCategory($term) : null;

        return $front === null || $front === '' ? [] : self::under(home_url($front . '/'));
    }

    /** What is before the category in the address of its posts: /shop, or nothing. Null when it is not one prefix. */
    private static function beforeCategory(\WP_Term $term): ?string
    {
        $structure = match (true) {
            $term->taxonomy === 'category' => (string) get_option('permalink_structure'),
            $term->taxonomy === 'product_cat' && function_exists('wc_get_permalink_structure') => (string) (wc_get_permalink_structure()['product_rewrite_slug'] ?? ''),
            default => '',
        };
        $front = strstr('/' . ltrim($structure, '/') . '/', "/%{$term->taxonomy}%/", true);

        return $front === false || str_contains($front, '%') ? null : $front;
    }

    /**
     * The pages that list the latest content: the home page and its
     * pagination, the blog page when the front page is static, the feeds,
     * the sitemaps.
     *
     * @param  bool  $posts  the posts under the blog page too, where they have their address there
     * @return list<string>
     */
    public static function listings(bool $posts = false): array
    {
        $home = home_url('/');
        $pages = [self::path($home), self::path(home_url('/page/')) . '*'];
        $blog = (int) get_option('page_for_posts');
        if (get_option('show_on_front') === 'page' && $blog > 0) {
            // Where posts are, whatever changed: /blog/ of /blog/%postname%/.
            $front = strstr((string) get_option('permalink_structure'), '%', true);
            $pages = array_merge($pages, self::archives([get_permalink($blog)], $posts ? [] : [self::path(home_url(is_string($front) ? $front : '/'))]));
        }
        // At /feed where permalinks have no last slash, at /feed/ where they do: the other is a redirect to it.
        $pages = array_merge($pages, self::under(home_url('/feed')), self::under(home_url('/comments/feed')));
        // WordPress's own sitemaps, and an SEO plugin's index: /sitemap_index.xml,
        // /sitemaps.xml, /sitemap.xml. The maps that index sends to: seoSitemaps().
        $pages[] = self::path(home_url('/wp-sitemap')) . '*';
        $pages[] = self::path(home_url('/sitemap')) . '*';

        return $pages;
    }

    /**
     * The maps the index of an SEO plugin sends to, one for each post type and
     * taxonomy and one for the authors, in numbered parts: /post-sitemap.xml,
     * /post-sitemap2.xml. Only with Yoast SEO, SEOPress or All in One SEO on
     * the site. Rank Math's are never cached (no-store), and The SEO Framework
     * has one map, under /sitemap.
     *
     * @param  array<string>  $types
     * @param  array<string>  $taxonomies  those without archives are left out
     * @param  bool  $post  a post changed: the map of the authors too
     * @return list<string>
     */
    private static function seoSitemaps(array $types, array $taxonomies, bool $post = false): array
    {
        $seopress = defined('SEOPRESS_VERSION');
        $aioseo = defined('AIOSEO_VERSION');
        if (! defined('WPSEO_VERSION') && ! $seopress && ! $aioseo) {
            return [];
        }
        $pages = [];
        $names = array_merge($types, array_filter($taxonomies, [self::class, 'publicTaxonomy']));
        if ($post && array_filter($types, fn ($type) => post_type_supports($type, 'author')) !== []) {
            $names[] = 'author';
            // SEOPress's, when one is enough for every author. A prefix, as the others: not warmed.
            if ($seopress) {
                $pages[] = self::path(home_url('/author.xml')) . '*';
            }
        }
        if ($post && $aioseo) {
            // Its maps of the home page, of the dates and of the archives of post types.
            array_push($names, 'addl', 'date', 'post-archive');
        }
        foreach ($names as $name) {
            $pages[] = self::path(home_url("/{$name}-sitemap")) . '*';
        }

        return $pages;
    }

    /**
     * A post type with pages of its own: public, or queryable from the front
     * end — a type registered with `public => false, publicly_queryable => true`
     * has its pages and its archive all the same. A public type that is not
     * queryable stays in: its posts are listed in the archives of its terms.
     * WooCommerce's orders, coupons and variations are neither. Its emails
     * (`woo_email`) are queryable only for their preview in wp-admin: left
     * out. Filter `cipi_cache_post_type_public` to decide for a type of your own.
     */
    public static function publicType(string $postType): bool
    {
        $type = get_post_type_object($postType);
        if ($type === null) {
            return false;
        }
        $public = $postType !== 'woo_email' && (! empty($type->public) || is_post_type_viewable($type));

        return (bool) apply_filters('cipi_cache_post_type_public', $public, $postType);
    }

    /**
     * A taxonomy with archives of its own: public, or queryable from the front
     * end, as for post types. Filter `cipi_cache_taxonomy_public` to decide.
     */
    public static function publicTaxonomy(string $taxonomy): bool
    {
        $tax = get_taxonomy($taxonomy);
        if ($tax === false) {
            return false;
        }

        return (bool) apply_filters('cipi_cache_taxonomy_public', ! empty($tax->public) || is_taxonomy_viewable($tax), $taxonomy);
    }

    /** @return list<\WP_Term> */
    private static function termAndParents(\WP_Term $term): array
    {
        $out = [$term];
        foreach (get_ancestors($term->term_id, $term->taxonomy, 'taxonomy') as $id) {
            $t = get_term((int) $id, $term->taxonomy);
            if ($t instanceof \WP_Term) {
                $out[] = $t;
            }
        }

        return $out;
    }

    /**
     * The post's own page, and what is under it. A product with its category
     * in its address (/shop/%product_cat%/) has the deepest one there, and of
     * two as deep the first WooCommerce is given: by name for a page, in the
     * order they were dragged in for a save. So it goes under each of those,
     * or a save would purge the address that only redirects. Not under the
     * others: /shop/gifts/gift-card/ can be a category with its own products.
     *
     * @return list<string>
     */
    public static function pagesOf(\WP_Post $post): array
    {
        $link = get_permalink($post);
        $pages = is_string($link) && $link !== '' ? self::under($link) : [];
        if ($post->post_type !== 'product' || ! function_exists('wc_get_permalink_structure')) {
            return $pages;
        }
        if (! str_contains((string) (wc_get_permalink_structure()['product_rewrite_slug'] ?? ''), '%product_cat%')) {
            return $pages;
        }
        $terms = get_the_terms($post, 'product_cat');
        if (! is_array($terms) || count($terms) < 2) {
            return $pages;
        }
        $depths = array_map(static fn (\WP_Term $term): int => count(self::termAndParents($term)), $terms);
        foreach (array_keys($depths, max($depths), true) as $i) {
            $pick = static fn () => $terms[$i];
            add_filter('wc_product_post_type_link_product_cat', $pick, PHP_INT_MAX);
            try {
                $link = get_permalink($post);
            } finally {
                remove_filter('wc_product_post_type_link_product_cat', $pick, PHP_INT_MAX);
            }
            $pages = array_merge($pages, is_string($link) ? self::under($link) : []);
        }

        return array_values(array_unique($pages));
    }

    /**
     * The page and everything under it. Without a slash at its end, the page
     * and what is after a slash: /a* would take /about along.
     *
     * @return list<string>
     */
    public static function under(string $url): array
    {
        $path = rtrim(self::path($url), '*');
        // The home page as a prefix would be every page of the site — in a folder too (/site/).
        if ($path === '' || rtrim($path, '/') === rtrim(self::path(home_url('/')), '/')) {
            return $path === '' ? [] : [$path];
        }

        return str_ends_with($path, '/') ? [$path . '*'] : [$path, $path . '/*'];
    }

    /**
     * What 1.1 called under(), as one target: kept for code that calls it from
     * a filter, with the answers it gave. An address without a slash at its end
     * is two targets, which one string cannot say: use under().
     *
     * @deprecated 1.2.0 use under()
     */
    public static function prefix(string $url): string
    {
        $path = rtrim(self::path($url), '*');
        if ($path === '' || $path === '/' || preg_match('#^https?://[^/]+/$#', $path)) {
            return $path;
        }

        return $path . '*';
    }

    /**
     * Archives of one kind (the categories of a post), each with everything
     * under it. When posts have their address under one of them, as a prefix it
     * would take every one of those posts: then only its own page, its
     * pagination, its feed and what a plugin adds to every archive (/amp/).
     *
     * @param  array<mixed>  $links  as WordPress gives them: what is not an address is left out
     * @param  list<string>  $posts  addresses of posts, as path() gives them
     * @return list<string>
     */
    private static function archives(array $links, array $posts): array
    {
        $links = array_filter($links, fn ($l) => is_string($l) && $l !== '');
        $shared = false;
        foreach ($links as $link) {
            $base = rtrim(self::path($link), '/') . '/';
            foreach ($posts as $post) {
                $shared = $shared || str_starts_with($post, $base);
            }
        }
        $pages = [];
        foreach ($links as $link) {
            $under = self::under($link);
            if ($shared && count($under) > 0 && str_ends_with(end($under), '*')) {
                $path = self::path($link);
                $base = rtrim($path, '/') . '/';
                $slash = str_ends_with($path, '/') ? '/' : '';
                $rewrite = $GLOBALS['wp_rewrite'] ?? null;
                $under = [$path, $base . ($rewrite->pagination_base ?? 'page') . '/*', ...self::under($base . ($rewrite->feed_base ?? 'feed'))];
                // add_rewrite_endpoint(): [where, name, query var].
                foreach ($rewrite->endpoints ?? [] as $endpoint) {
                    if ($endpoint[0] & EP_ALL_ARCHIVES) {
                        $under = array_merge($under, self::under($base . $endpoint[1] . $slash));
                    }
                }
            }
            $pages = array_merge($pages, $under);
        }

        return $pages;
    }

    /**
     * What a filter gave back. On a multisite the plugin's own pages are URLs
     * (see path()), and so may a filter's be, of any site: they stay as they
     * are. A bare path (/calendar/*) would be that path on every site: it is
     * this site's, or left out when it is not under this site's folder.
     *
     * @param  array<mixed>  $pages
     * @return array<mixed>
     */
    private static function ofThisSite(array $pages, string $filter): array
    {
        if (! is_multisite()) {
            return $pages;
        }
        $out = [];
        foreach ($pages as $page) {
            $path = is_string($page) ? Purger::normalize($page) : null;
            if ($path !== null && $path[0] === '/') {
                $typed = $page;
                $page = Api::onThisSite($path);
                if ($page === null) {
                    Api::leftOut($typed, "The filter {$filter} added it, and it was left out: add home_url('/…'), or the URL of a page of another site.");
                    continue;
                }
            }
            $out[] = $page;
        }

        return $out;
    }

    /**
     * What the helper is given for a URL of this site: its path — every
     * domain of the app — on a single site; the URL itself on a multisite,
     * where another site is another domain of the same app.
     */
    public static function path(string $url): string
    {
        $parts = parse_url($url);
        if (! is_array($parts)) {
            return '';
        }
        $path = $parts['path'] ?? '/';
        if ($path === '') {
            $path = '/';
        }
        if (function_exists('is_multisite') && is_multisite() && isset($parts['host'])) {
            return ($parts['scheme'] ?? 'https') . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') . $path;
        }

        return $path;
    }

    /**
     * On a multisite, the other sites whose pages are under a prefix, each as
     * its own: under `https://example.com/*`, `https://example.com/shop/*`. In a
     * network in sub-folders the main site's prefix has them all; a site on a
     * domain of its own has none.
     *
     * From the network's table, which is where WordPress looks to know which
     * site an address is of: the pages under these are never of the site itself.
     * An archived, deleted or spam site is not among them: it purges nothing any
     * more, and what is left of it goes with the main site.
     *
     * The filter `cipi_cache_sites_kept` takes sites out of the list: those go
     * along, and with an empty array all of them do.
     *
     * @param  string  $scope  every page of a site, as cipi-cache.php gives it
     * @param  int  $site  that site's id
     * @return list<string>
     */
    public static function sitesUnder(string $scope, int $site, int $max): array
    {
        $under = self::allUnder($scope, $site, $max);
        if ($under === []) {
            return [];
        }
        $kept = apply_filters('cipi_cache_sites_kept', $under, $scope);

        // Only a site of the list can be kept, and an answer that is not a list keeps none: better purged than stale.
        return is_array($kept) ? array_values(array_intersect($under, array_filter($kept, 'is_string'))) : [];
    }

    /**
     * The same, before the filter.
     *
     * @return list<string>
     */
    public static function allUnder(string $scope, int $site, int $max): array
    {
        if (! preg_match('#^(https?://)([^/]+)(/.*)\*$#', $scope, $m)) {
            return [];
        }
        [, $scheme, $host, $path] = $m;
        $found = get_sites([
            // As WordPress does: a site asked for with www. may be in the table without.
            'domain__in' => array_values(array_unique([$host, (string) preg_replace('/^www\./', '', $host)])),
            'search' => $path,
            'search_columns' => ['path'],
            'site__not_in' => [$site],
            'archived' => 0,
            'deleted' => 0,
            'spam' => 0,
            'number' => $max,
            'update_site_meta_cache' => false,
        ]);
        $under = [];
        foreach ($found as $other) {
            $prefix = Purger::normalize($scheme . $host . rtrim((string) $other->path, '/') . '/*');
            if ($prefix !== null && $prefix !== $scope && str_starts_with($prefix, substr($scope, 0, -1))) {
                $under[] = $prefix;
            }
        }

        return array_slice(array_values(array_unique($under)), 0, $max);
    }

    /**
     * @param  array<mixed>  $pages
     * @return list<string>
     */
    public static function unique(array $pages): array
    {
        $out = [];
        foreach ($pages as $page) {
            if (is_string($page) && $page !== '' && $page !== '*' && ! in_array($page, $out, true)) {
                $out[] = $page;
            }
        }
        // A prefix covers its pages: /news/* makes /news/ and /news/page/2/ unneeded.
        $prefixes = array_map(fn ($p) => rtrim($p, '*'), array_filter($out, fn ($p) => str_ends_with($p, '*')));
        $out = array_values(array_filter($out, function ($p) use ($prefixes) {
            foreach ($prefixes as $pre) {
                $self = str_ends_with($p, '*') && rtrim($p, '*') === $pre;
                if (! $self && str_starts_with(rtrim($p, '*'), $pre)) {
                    return false;
                }
            }

            return true;
        }));

        return $out;
    }
}
