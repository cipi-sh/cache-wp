<?php
/**
 * The events of WordPress that change what a visitor sees, and the pages
 * each one touches. Everything is collected during the request and purged
 * once, at `shutdown`, in one call to Cipi.
 *
 * | Event                                         | Purged                                        |
 * | --------------------------------------------- | --------------------------------------------- |
 * | A post published, updated, unpublished        | the post, its archives, the listings          |
 * | …its terms saved after it (the block editor)  | the archives of the terms it has now          |
 * | Its slug, parent, terms, author, date changed | the old address and the old archives too      |
 * | A term given or taken alone (WooCommerce, CLI) | the same as an update, with the archives and  |
 * |                                               | the address it leaves                        |
 * | A post trashed or deleted                     | the same, from before it went                 |
 * | A comment approved, edited, removed           | the post (its comment pages and feed)          |
 * | A term edited or deleted                      | the term, its parents, the listings           |
 * | …its slug in the address of its posts         | its posts, when it moves or is deleted        |
 * | Stock or price of a WooCommerce product       | the product, its categories, the shop, the    |
 * |                                               | grouped products it is in                     |
 * | A synced pattern edited, trashed, deleted     | the posts it is in; every page, if a template |
 * |                                               | or a widget has it, or the search fails       |
 * | A menu, a widget, the theme, the Customizer,  | every page (they are on every page)           |
 * | a block template, the site's title, logo or   |                                               |
 * | permalinks, an update, Elementor's CSS files  |                                               |
 * | cleared                                       |                                               |
 *
 * Drafts, revisions, autosaves and private content are never public pages:
 * changing them purges nothing. Nor does a comment visitors do not see.
 */

namespace Cipi\Cache;

// Asked for by its address: nothing. Not exit: Composer's autoloader can load
// this file before WordPress (Bedrock), and exit would end that process.
if (! defined('ABSPATH')) {
    return;
}

final class Hooks
{
    /** Options whose change shows on every page. */
    public const SITE_OPTIONS = [
        'blogname', 'blogdescription', 'permalink_structure', 'category_base', 'tag_base',
        'show_on_front', 'page_on_front', 'page_for_posts', 'posts_per_page',
        'posts_per_rss', 'rss_use_excerpt', 'sidebars_widgets',
        'site_icon', 'site_logo', 'blog_public', 'date_format', 'time_format', 'WPLANG', 'theme_mods_',
    ];

    /**
     * By site and post: what a change of its terms left behind, until its pages are worked out, which
     * a save does at its end, and flush() for the rest.
     *
     * @var array<int, array<int, array{link?: string, terms: array<string, list<int>>}>>
     */
    private array $termsOf = [];

    /** @var array<int, list<string>> by term, while it is edited: where its posts are, when its slug is in their address */
    private array $postsUnder = [];

    /** @var array<int, array{int, string}> by term, while it is edited: its parent and its name, which choose a product's category */
    private array $placeOf = [];

    /** @var array<int, list<int>> by term, while it is deleted: the terms under it, when its slug is in the address of its posts */
    private array $childrenOf = [];

    public function __construct(private Purger $purger, private Settings $settings) {}

    public function register(): void
    {
        // What code asks for (cipi_cache_purge(), a button) is purged even with the events off.
        add_action('shutdown', [$this, 'flush'], 100);
        if (! $this->settings->enabled()) {
            return;
        }

        add_action('transition_post_status', [$this, 'onTransition'], 10, 3);
        add_action('pre_post_update', [$this, 'rememberLink'], 10, 1);
        add_action('post_updated', [$this, 'onUpdated'], 10, 3);
        add_action('wp_after_insert_post', [$this, 'onSaved'], 10, 4);
        // Before the terms are written, not after: the post is still at its old address (/%category%/%postname%/).
        add_action('add_term_relationship', [$this, 'onTerms'], 10, 3);
        add_action('delete_term_relationships', [$this, 'onTerms'], 10, 3);
        add_action('wp_trash_post', [$this, 'onRemove'], 10, 1);
        add_action('before_delete_post', [$this, 'onRemove'], 10, 1);

        add_action('wp_insert_comment', [$this, 'onComment'], 10, 2);
        add_action('edit_comment', [$this, 'onCommentId'], 10, 1);
        add_action('transition_comment_status', [$this, 'onCommentStatus'], 10, 3);
        add_action('delete_comment', [$this, 'onCommentDeleting'], 10, 1);
        add_action('deleted_comment', [$this, 'onCommentId'], 10, 1);
        add_action('trashed_comment', [$this, 'onCommentId'], 10, 1);

        add_action('edit_terms', [$this, 'onTermEditing'], 10, 2);
        add_action('edited_term', [$this, 'onTerm'], 10, 3);
        add_action('pre_delete_term', [$this, 'onTermGoing'], 10, 2);
        add_action('delete_term', [$this, 'onTermGone'], 10, 5);
        add_action('update_term_meta', [$this, 'onTermOrdering'], 10, 4);
        add_action('added_term_meta', [$this, 'onTermOrder'], 10, 3);
        add_action('deleted_term_meta', [$this, 'onTermOrder'], 10, 3);

        add_action('wp_after_insert_post', [$this, 'onPattern'], 10, 4);
        add_action('before_delete_post', [$this, 'onPatternGoing'], 10, 1);

        // What is on every page, with its group in the settings (Settings::SITE_WIDE): every page
        // goes, unless the site turned that group off.
        $everywhere = [
            'wp_update_nav_menu' => ['menu_updated', 'menus'],
            'wp_delete_nav_menu' => ['menu_deleted', 'menus'],
            'switch_theme' => ['theme_switched', 'theme'],
            'customize_save_after' => ['customizer_saved', 'theme'],
            'update_option_sidebars_widgets' => ['widgets_changed', 'widgets'],
            // Block themes: templates, template parts, global styles and navigation are on every page.
            'save_post_wp_template' => ['template_saved', 'templates'],
            'save_post_wp_template_part' => ['template_part_saved', 'templates'],
            'save_post_wp_global_styles' => ['global_styles_saved', 'templates'],
            // Elementor deleted its CSS files (Tools → Clear Files & Data, its Site Settings, a CSS setting,
            // `wp elementor flush-css`). It writes them again when PHP makes a page, which a cached page
            // never does: until it expired, it linked files that were gone. Per site, as Elementor clears them.
            'elementor/core/files/clear_cache' => ['elementor_css_cleared', 'templates'],
            // Additional CSS, saved by a plugin or a script: the Customizer has its own event.
            'save_post_custom_css' => ['custom_css_saved', 'theme'],
        ];
        foreach ($everywhere as $hook => [$code, $group]) {
            add_action($hook, fn () => $this->everywhere($group, Reason::of($code)));
        }
        // Not the menu WordPress makes by itself, the first time a visitor opens a page of a site with none:
        // that page is made with it, and no other was made without.
        add_action('save_post_wp_navigation', function (int $postId, \WP_Post $post, bool $update): void {
            if ($update || ! did_action('template_redirect')) {
                $this->everywhere('templates', Reason::of('navigation_saved'));
            }
        }, 10, 3);
        // Deleted, as "Reset" in the site editor does: the theme's own is on the pages again. Not one that
        // was in the trash, which WordPress empties by itself, at a visitor's request: it was on no page.
        foreach (['wp_template' => 'template_deleted', 'wp_template_part' => 'template_part_deleted', 'wp_global_styles' => 'global_styles_deleted', 'wp_navigation' => 'navigation_deleted'] as $type => $code) {
            add_action("delete_post_{$type}", function (int $postId, \WP_Post $post) use ($code): void {
                if ($post->post_status === 'publish') {
                    $this->everywhere('templates', Reason::of($code));
                }
            }, 10, 2);
        }
        // Elementor's global classes, published: it deletes the CSS file of each page that uses them, without
        // the event above. 'preview' is a draft of them: no visitor sees it. Elementor 3.28 has no drafts of
        // them, and does not say.
        add_action('elementor/global_classes/update', function ($context = ''): void {
            if ($context !== 'preview') {
                $this->everywhere('templates', Reason::of('elementor_css_cleared'));
            }
        }, 10, 1);
        // The files of WordPress, of a plugin or of a theme: on a multisite every site runs them.
        // Translations too, which WordPress also updates on its own: a group of their own.
        add_action('upgrader_process_complete', [$this, 'onUpgrade'], 10, 2);
        add_action('updated_option', [$this, 'onOption'], 10, 1);
        // The first time an option is saved WordPress adds it, and says so with another event; a logo
        // removed is an option deleted. Before it goes, not after: its value says if it was seen.
        add_action('added_option', [$this, 'onOptionAdded'], 10, 2);
        add_action('delete_option', [$this, 'onOptionGoing'], 10, 1);
        // A plugin turned on or off can change every page: its scripts, styles, widgets, shortcodes.
        // For one site of a multisite, that site; for the network, every site.
        add_action('activated_plugin', fn (string $plugin, $network = false) => $this->everywhere('plugins', Reason::of('plugin_activated', $plugin), (bool) $network), 10, 2);
        add_action('deactivated_plugin', fn (string $plugin, $network = false) => $this->everywhere('plugins', Reason::of('plugin_deactivated', $plugin), (bool) $network), 10, 2);

        // WooCommerce: stock and price change without the product being saved.
        foreach (['woocommerce_product_set_stock', 'woocommerce_variation_set_stock', 'woocommerce_product_set_stock_status', 'woocommerce_variation_set_stock_status'] as $hook) {
            add_action($hook, [$this, 'onProduct'], 10, 1);
        }
        // A product saved through WooCommerce itself (its REST API, a scheduled sale, a variation): with only
        // a price changed it writes the row directly, and none of WordPress's events for a post fires.
        foreach (['woocommerce_update_product', 'woocommerce_update_product_variation'] as $hook) {
            add_action($hook, fn ($product) => $this->onProduct($product, 'updated'), 10, 1);
        }
    }

    /**
     * Before an update: where the post is now, if it is public, and the archives
     * it is on. Quick Edit, the classic editor and wp_update_post() save its
     * terms before transition_post_status, and its author and date are in the
     * database by then too: the archives it leaves are known only here.
     */
    public function rememberLink(int $postId): void
    {
        $post = get_post($postId);
        if ($post instanceof \WP_Post && $post->post_status === 'publish' && self::public($post)) {
            $link = get_permalink($post);
            if (is_string($link)) {
                update_post_meta($postId, '_cipi_cache_old_link', $link);
            }
            $this->purger->addMany(Rules::forPost($post));
        }
    }

    public function onTransition(string $new, string $old, \WP_Post $post): void
    {
        if (! self::public($post) || ($new !== 'publish' && $old !== 'publish')) {
            return;
        }
        if ($old !== 'publish') {
            // Not on the site until now: the address it had before its terms were set was never a page.
            unset($this->termsOf[get_current_blog_id()][$post->ID]['link']);
        }
        $this->post($post, $new === 'publish' ? ($old === 'publish' ? 'updated' : 'published') : 'unpublished');
    }

    public function onUpdated(int $postId, \WP_Post $after, \WP_Post $before): void
    {
        if (! self::public($after) || ($after->post_status !== 'publish' && $before->post_status !== 'publish')) {
            return;
        }
        $this->post($after, 'updated');
        delete_post_meta($postId, '_cipi_cache_old_link');
    }

    /**
     * The block editor saves a post through the REST API, which sets its terms
     * after transition_post_status and post_updated: those saw the terms it had
     * before. A post published in a category, or moved to another, left that
     * category's archive in the cache. wp_after_insert_post comes once the terms
     * are saved: the pages of the ones it has now. The ones it had were purged
     * already; a page named twice is purged once.
     */
    public function onSaved(int $postId, \WP_Post $post, bool $update, ?\WP_Post $before): void
    {
        if ($post->post_status !== 'publish' || ! self::public($post)) {
            return;
        }
        $this->post($post, $before instanceof \WP_Post && $before->post_status === 'publish' ? 'updated' : 'published');
    }

    /**
     * A post is about to be given a term, or to lose some. A save does it, and
     * then its own events purge what is written down here. So do, without a
     * save, wp_set_post_terms(), `wp post term`, WooCommerce saving a product
     * (its REST API, an import, a sync), a plugin: nothing above saw the
     * archive the post left, and a product moved to another category stayed
     * listed in the old one.
     *
     * Terms set again as they were, as every save does, fire nothing. (Taking
     * one the post does not have does: a purge for nothing.) What they touch is
     * worked out later, once per post, when WordPress has its new terms and its
     * new address.
     *
     * Code of the site (a filter of an address) that throws here would stop
     * WordPress before it writes the terms: it is caught.
     *
     * Left untyped: WordPress passes on what its caller gave.
     *
     * @param  mixed  $objectId
     * @param  mixed  $ttIds  a term_taxonomy_id, or a list of them
     * @param  mixed  $taxonomy
     */
    public function onTerms($objectId, $ttIds, $taxonomy): void
    {
        try {
            $this->termsChange((int) $objectId, array_map('intval', (array) $ttIds), (string) $taxonomy);
        } catch (\Throwable $e) {
            self::warn('post ' . (int) $objectId, $e);
        }
    }

    /** @param  list<int>  $ttIds */
    private function termsChange(int $postId, array $ttIds, string $taxonomy): void
    {
        // Deleting a category moves each of its posts: once every page goes, the rest is work for nothing.
        if ($this->purger->wantsSite() || ! Rules::publicTaxonomy($taxonomy)) {
            return;
        }
        $post = get_post($postId);
        // An id of another kind of object (a link, a user) can be a post's too.
        if (! $post instanceof \WP_Post || $post->post_status !== 'publish' || ! self::public($post) || ! is_object_in_taxonomy($post->post_type, $taxonomy)) {
            return;
        }
        // Post 1 of one site of a multisite is not post 1 of another.
        $site = get_current_blog_id();
        $first = ! isset($this->termsOf[$site][$post->ID]);
        $this->termsOf[$site][$post->ID]['terms'][$taxonomy] = array_merge($this->termsOf[$site][$post->ID]['terms'][$taxonomy] ?? [], $ttIds);
        // Each is a page at least: past that many, one clear of the site.
        if (count($this->termsOf[$site]) > Purger::CLEAR_ABOVE) {
            unset($this->termsOf[$site]);
            $this->purger->everything(Reason::of('post_terms', $post->post_type, $post->post_name));
        } elseif ($first) {
            // Last: if a filter throws, the terms are written down all the same.
            $this->termsOf[$site][$post->ID]['link'] = (string) get_permalink($post);
        }
    }

    /**
     * The posts whose terms changed and that no save has purged since.
     *
     * Code of the site (a filter) that throws for one of them stops neither the
     * others nor what the request has queued already: that post purges the
     * least that is known of it.
     */
    private function postsLeft(): void
    {
        foreach (array_filter($this->termsOf) as $site => $posts) {
            $elsewhere = $site !== get_current_blog_id();
            try {
                if ($elsewhere) {
                    switch_to_blog($site);
                }
                foreach ($posts as $id => $left) {
                    $post = get_post($id);
                    // Gone since, or not public any more: what it was on was purged then.
                    if (! $post instanceof \WP_Post || $post->post_status !== 'publish') {
                        continue;
                    }
                    try {
                        if ($this->purger->wantsSite()) {
                            break;
                        }
                        if (self::public($post)) {
                            $this->post($post, 'terms');
                        }
                    } catch (\Throwable $e) {
                        $this->purger->addMany(Rules::leastFor($id, $left['link'] ?? '', $left['terms']), Reason::of('post_terms', $post->post_type, $post->post_name));
                        self::warn("post {$id}", $e);
                    }
                }
            } finally {
                if ($elsewhere) {
                    restore_current_blog();
                }
            }
        }
        $this->termsOf = [];
    }

    public function onRemove(int $postId): void
    {
        $post = get_post($postId);
        if ($post instanceof \WP_Post && $post->post_status === 'publish' && self::public($post)) {
            $this->post($post, 'removed');
        }
    }

    public function onComment(int $id, $comment): void
    {
        if (self::onThePage($comment)) {
            $this->commentPost((int) $comment->comment_post_ID);
        }
    }

    /**
     * A comment edited, trashed or deleted: only one visitors see changes a page.
     * Emptying the spam purged the post of each comment in it. One that was
     * approved and leaves (trash, spam, deleted) is also onCommentStatus's.
     */
    public function onCommentId(int $id): void
    {
        $comment = get_comment($id);
        if (self::onThePage($comment)) {
            $this->commentPost((int) $comment->comment_post_ID);
        }
    }

    /**
     * Before a comment is deleted for good: WordPress moves its replies up a
     * level. An approved reply to one in the trash or in the spam was hidden
     * with it, and is on the page again. Replies to a reply follow their own.
     *
     * @param  mixed  $id  untyped: plugins that delete comments themselves fire this too, some with a list
     */
    public function onCommentDeleting($id): void
    {
        $comment = is_numeric($id) ? get_comment((int) $id) : null;
        // One that is on the page itself: onCommentId and onCommentStatus.
        if (is_object($comment) && ! self::onThePage($comment) && (int) get_comments(['parent' => (int) $id, 'status' => 'approve', 'count' => true]) > 0) {
            $this->commentPost((int) $comment->comment_post_ID);
        }
    }

    public function onCommentStatus(string $new, string $old, $comment): void
    {
        if (is_object($comment) && ! self::isNote($comment) && ($new === 'approved' || $old === 'approved')) {
            $this->commentPost((int) $comment->comment_post_ID);
        }
    }

    public function onTerm(int $termId, int $ttId, string $taxonomy, string $why = 'term_edited'): void
    {
        $term = get_term($termId, $taxonomy);
        if (Rules::publicTaxonomy($taxonomy) && $term instanceof \WP_Term) {
            $this->purger->addMany(Rules::forTerm($term), Reason::of($why, $taxonomy, $term->slug));
            // Its posts moved with it (/%category%/%postname%/). Where they were, the old pages; where they are,
            // the redirects to there that nginx may have kept: the two together would be a loop.
            $now = Rules::postsUnder($term);
            $before = $why === 'term_deleted' ? [] : ($this->postsUnder[$termId] ?? $now);
            if ($now !== $before) {
                $this->purger->addMany([...$before, ...$now]);
            }
            $place = [$term->parent, $term->name];
            if ($why === 'term_deleted' || ($this->placeOf[$termId] ?? $place) !== $place) {
                // WooCommerce puts the deepest of a product's categories in its address, and of two as deep
                // the first in their order, then by name: it may be another one now.
                $this->purger->addMany(Rules::productsUnder($term));
            }
            unset($this->postsUnder[$termId], $this->placeOf[$termId]);
        }
    }

    /** Before a term is edited: its address now. A new slug or parent moves it, and the old one stayed in the cache. */
    public function onTermEditing(int $termId, string $taxonomy): void
    {
        $term = get_term($termId, $taxonomy);
        if (Rules::publicTaxonomy($taxonomy) && $term instanceof \WP_Term) {
            $this->purger->addMany(Rules::forTerm($term));
            $this->postsUnder[$termId] = Rules::postsUnder($term);
            $this->placeOf[$termId] = [$term->parent, $term->name];
        }
    }

    /**
     * Before a term's order is written over. WordPress says so for the same
     * number too (3 over '3'): the REST API sent the order a category has, or a
     * category was dragged back to its place. Nothing moved.
     *
     * @param  mixed  $metaId
     * @param  mixed  $termId
     * @param  mixed  $key
     * @param  mixed  $value
     */
    public function onTermOrdering($metaId, $termId, $key, $value): void
    {
        if ($key !== 'order') {
            return;
        }
        $number = static fn ($v): float => is_numeric($v) ? (float) $v : 0.0;
        if ($number($value) !== $number(get_term_meta((int) $termId, 'order', true))) {
            $this->onTermOrder($metaId, $termId, $key);
        }
    }

    /**
     * WooCommerce's order of the categories, dragged in Products > Categories
     * or set by its REST API: it chooses between two as deep, as their name does.
     *
     * @param  mixed  $metaId
     * @param  mixed  $termId
     * @param  mixed  $key
     */
    public function onTermOrder($metaId, $termId, $key): void
    {
        // A category being created has no products yet; one being deleted has had them purged.
        if ($key !== 'order' || doing_action('create_term') || isset($this->childrenOf[(int) $termId])) {
            return;
        }
        $term = get_term((int) $termId, 'product_cat');
        if ($term instanceof \WP_Term && ($products = Rules::productsUnder($term)) !== []) {
            $this->purger->addMany($products, Reason::of('term_order'));
        }
    }

    public function onTermGoing(int $termId, string $taxonomy): void
    {
        $this->onTerm($termId, 0, $taxonomy, 'term_deleted');
        $term = get_term($termId, $taxonomy);
        if (Rules::publicTaxonomy($taxonomy) && $term instanceof \WP_Term && Rules::postsUnder($term) !== []) {
            $children = get_terms(['taxonomy' => $taxonomy, 'parent' => $termId, 'hide_empty' => false, 'fields' => 'ids']);
            $this->childrenOf[$termId] = is_array($children) ? array_map('intval', $children) : [];
        }
    }

    /**
     * After a term is deleted, with its slug in the address of its posts: they
     * have a new one, under another category, and so have those of the
     * categories under it. nginx may have kept a redirect there, from the time
     * it led to the address that now redirects back: a loop until it expired.
     *
     * Left untyped: WordPress passes on what its caller gave.
     *
     * @param  mixed  $termId
     * @param  mixed  $ttId
     * @param  mixed  $taxonomy
     * @param  mixed  $term
     * @param  mixed  $objectIds  the posts it was on
     */
    public function onTermGone($termId, $ttId, $taxonomy, $term, $objectIds): void
    {
        $children = $this->childrenOf[(int) $termId] ?? null;
        unset($this->childrenOf[(int) $termId]);
        if ($children === null || ($term instanceof \WP_Term && Rules::productsUnder($term) !== [])) {
            // Nothing to add, or every product already purged by onTermGoing().
            return;
        }
        foreach ($children as $id) {
            $child = get_term($id, (string) $taxonomy);
            if ($child instanceof \WP_Term) {
                $this->purger->addMany(Rules::postsUnder($child));
            }
        }
        $types = array_filter((array) (get_taxonomy((string) $taxonomy)->object_type ?? []), [Rules::class, 'publicType']);
        $ids = array_map('intval', (array) $objectIds);
        // The IDs first: too many to name are never loaded. An empty post__in would be every post.
        $ids = $ids === [] || $types === [] ? [] : get_posts(['post__in' => $ids, 'post_type' => array_values($types), 'post_status' => 'publish', 'numberposts' => Purger::CLEAR_ABOVE + 1, 'orderby' => 'none', 'fields' => 'ids']);
        if (count($ids) > Purger::CLEAR_ABOVE) {
            $this->purger->everything();

            return;
        }
        _prime_post_caches($ids, true, false);
        foreach ($ids as $id) {
            $post = get_post($id);
            $link = $post instanceof \WP_Post && self::public($post) ? get_permalink($post) : false;
            if (is_string($link)) {
                $this->purger->addMany(Rules::under($link));
            }
        }
    }

    /**
     * A synced pattern saved. Only its content is on the pages, and only while
     * it is published without a password: a draft, a new name, a category
     * change nothing. Trashed, it is gone from them.
     */
    public function onPattern(int $postId, \WP_Post $post, bool $update, ?\WP_Post $before): void
    {
        if ($post->post_type !== 'wp_block') {
            return;
        }
        $was = $before instanceof \WP_Post ? self::patternShown($before) : '';
        if ($was !== self::patternShown($post)) {
            $this->pattern($post, $post->post_status === 'trash' ? 'removed' : 'updated');
        }
    }

    public function onPatternGoing(int $postId): void
    {
        $post = get_post($postId);
        if ($post instanceof \WP_Post && $post->post_type === 'wp_block' && self::patternShown($post) !== '') {
            $this->pattern($post, 'removed');
        }
    }

    /** What a page that has this pattern shows of it. */
    private static function patternShown(\WP_Post $pattern): string
    {
        return $pattern->post_status === 'publish' && $pattern->post_password === '' ? $pattern->post_content : '';
    }

    /**
     * The posts a pattern is in, each as if it was edited: its content is also
     * in its archives and its feeds. In a template or a widget it can be on
     * every page, as a template part is — with their groups of the settings.
     */
    private function pattern(\WP_Post $pattern, string $why): void
    {
        // By its title, the name it has in the editor (its slug is seen nowhere): "Q&A", not the "Q&amp;A" in the database.
        $title = html_entity_decode($pattern->post_title, ENT_QUOTES, 'UTF-8');
        $name = $title !== '' ? $title : $pattern->post_name;
        $reason = Reason::of("pattern_{$why}", $name);
        $uses = Patterns::uses($pattern->ID);
        if ($uses === null) {
            // Any page can have it: with none purged, those that do would stay as they were, and nobody would know.
            $this->purger->everything(Reason::of('pattern_not_searched', $name));

            return;
        }
        foreach (['templates', 'widgets'] as $group) {
            if ($uses[$group] && $this->settings->siteWide($group)) {
                $this->everywhere($group, $reason);

                return;
            }
        }
        // Each post is a page at least: past that many the purge is of every page, without working them out.
        if (count($uses['posts']) > Purger::CLEAR_ABOVE) {
            $this->purger->everything($reason);

            return;
        }
        _prime_post_caches($uses['posts']);
        foreach (array_filter(array_map('get_post', $uses['posts'])) as $post) {
            if (self::public($post)) {
                $this->purger->addMany(Rules::forPost($post), $reason);
            }
        }
    }

    public function onOption(string $option): void
    {
        foreach (self::SITE_OPTIONS as $o) {
            if ($option === $o || (str_ends_with($o, '_') && str_starts_with($option, $o)) || str_starts_with($option, 'widget_')) {
                $this->everywhere(self::optionGroup($option), Reason::of('option', $option));

                return;
            }
        }
    }

    /**
     * An option added (or about to be deleted). Not one that says what WordPress
     * does without it, nor those of a site being made, which has no pages yet.
     *
     * @param  mixed  $option
     * @param  mixed  $value
     */
    public function onOptionAdded($option, $value): void
    {
        if (is_string($option) && ! wp_installing() && self::differs($option, $value)) {
            $this->onOption($option);
        }
    }

    /** @param  mixed  $option */
    public function onOptionGoing($option): void
    {
        // Only those that are asked about: reading each transient that expires would be a query more.
        if (is_string($option) && (in_array($option, self::SITE_OPTIONS, true) || preg_match('/^(theme_mods|widget)_/', $option))) {
            $this->onOptionAdded($option, get_option($option));
        }
    }

    /**
     * Whether a site shows something else with this option than without it.
     * WordPress adds some by itself, at a visitor's request: a widget's with no
     * widget in it, the theme's with nothing but "no custom CSS". Each would be
     * every page purged, for nothing.
     *
     * @param  mixed  $value
     */
    private static function differs(string $option, $value): bool
    {
        if (str_starts_with($option, 'widget_') && is_array($value)) {
            return array_diff_key($value, ['_multiwidget' => 1, '__i__' => 1]) !== [];
        }
        if ($option === 'sidebars_widgets') {
            return array_filter(array_diff_key((array) $value, ['wp_inactive_widgets' => 1, 'array_version' => 1])) !== [];
        }
        if (str_starts_with($option, 'theme_mods_')) {
            // Of another theme: not on the pages. A key that is a number: WordPress's own [false], for none.
            $mods = $option === 'theme_mods_' . get_option('stylesheet') ? array_filter((array) $value, 'is_string', ARRAY_FILTER_USE_KEY) : [];
            if ((int) ($mods['custom_css_post_id'] ?? 0) <= 0) {
                unset($mods['custom_css_post_id']);
            }

            return array_filter($mods, static fn ($mod): bool => $mod !== []) !== [];
        }
        if ($option === 'WPLANG') {
            // Empty is English. Without the option: the network's language, or wp-config.php's.
            $without = is_multisite() ? get_site_option('WPLANG') : false;

            return (string) $value !== (string) ($without !== false ? $without : (defined('WPLANG') ? WPLANG : ''));
        }

        // The logo's takes the place of the theme's own, with none too.
        return $option === 'site_logo' || ! empty($value);
    }

    /** The group of Settings::SITE_WIDE an option is in: widgets, the theme, or the site's settings. */
    public static function optionGroup(string $option): string
    {
        if ($option === 'sidebars_widgets' || str_starts_with($option, 'widget_')) {
            return 'widgets';
        }

        return str_starts_with($option, 'theme_mods_') ? 'theme' : 'settings';
    }

    /**
     * An update is done. WordPress says of what in its second argument (`type`:
     * core, plugin, theme or translation); with none, as from code that fires
     * the event itself, it is taken for an update of files.
     *
     * @param  mixed  $upgrader
     * @param  mixed  $extra
     */
    public function onUpgrade($upgrader = null, $extra = null): void
    {
        $translations = is_array($extra) && ($extra['type'] ?? '') === 'translation';
        $this->everywhere($translations ? 'translations' : 'updates', Reason::of($translations ? 'upgrade_translations' : 'upgrade'), true);
    }

    /**
     * Every page, for a change of one of the groups of Settings::SITE_WIDE —
     * unless the site turned that group off.
     *
     * @param  list<string>  $reason
     */
    private function everywhere(string $group, array $reason, bool $network = false): void
    {
        if ($this->settings->siteWide($group)) {
            $this->purger->everything($reason, $network);
        }
    }

    /** @param  mixed  $product  a WC_Product, or its id */
    public function onProduct($product, string $why = 'stock'): void
    {
        $id = is_object($product) && method_exists($product, 'get_id') ? (int) $product->get_id() : (int) $product;
        if (is_object($product) && method_exists($product, 'get_parent_id') && (int) $product->get_parent_id() > 0) {
            $id = (int) $product->get_parent_id();
        }
        $post = $id > 0 ? get_post($id) : null;
        // WooCommerce gives some events the id alone: a variation is shown on its product's page.
        if ($post instanceof \WP_Post && $post->post_type === 'product_variation') {
            $post = $post->post_parent > 0 ? get_post($post->post_parent) : null;
        }
        if ($post instanceof \WP_Post && $post->post_status === 'publish' && self::public($post)) {
            $this->post($post, $why);
        }
    }

    public function flush(): void
    {
        try {
            $this->postsLeft();
        } catch (\Throwable $e) {
            // What the request has queued already goes all the same.
            self::warn('the posts whose terms changed', $e);
        }
        if (! $this->purger->pending()) {
            return;
        }
        if ($this->settings->enabled() && $this->settings->mode() === Settings::MODE_ALL) {
            $this->purger->everything(Reason::of('mode_all'));
        }
        $this->purger->addMany(array_filter(array_map([self::class, 'always'], $this->settings->alwaysPurge())));
        $this->settings->record($this->purger->flush());
    }

    /**
     * A page of "Also purge, every time" as Cipi is given it. On a multisite,
     * one of this site, or nothing: its administrator does not purge the
     * others'. On a single site, its path, which Cipi purges on every domain of
     * the app: a URL on a domain the app does not have (a staging site, an
     * alias removed since) made Cipi refuse the whole call, the pages of the
     * change with it. Every page of another domain is nothing: as a path it
     * would be every page of every domain, at each change. What is nothing here
     * stays in the settings, which say so (Settings::neverPurged()).
     */
    public static function always(string $page): ?string
    {
        $page = Purger::normalize($page);
        if ($page === null || is_multisite()) {
            return $page === null ? null : Api::onThisSite($page);
        }

        $path = (string) preg_replace('#^https?://[^/]+#', '', $page);
        if ($path === '/*' && $page !== $path) {
            $host = static fn (string $url): string => (string) preg_replace('#^https?://(www\.)?([^/]+).*$#i', '$2', $url);
            if ($host($page) !== strtolower($host(home_url('/')))) {
                return null;
            }
        }

        return $path;
    }

    private function post(\WP_Post $post, string $why): void
    {
        $site = get_current_blog_id();
        $left = $this->termsOf[$site][$post->ID] ?? [];
        $this->purger->addMany(Rules::forPost($post, $left['link'] ?? '', $left['terms'] ?? []), Reason::of("post_{$why}", $post->post_type, $post->post_name));
        // Not before: if a filter throws, postsLeft() still has them.
        unset($this->termsOf[$site][$post->ID]);
    }

    /**
     * Code of the site threw. In PHP's log, with WP_DEBUG: not a notice of PHP's,
     * which some projects turn into another exception. Not its message, nor a
     * path, which can say what is private: what it is, and where.
     */
    private static function warn(string $what, \Throwable $e): void
    {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log(sprintf('Cipi Cache: not every page of %s could be worked out: %s in %s, line %d', $what, get_debug_type($e), basename($e->getFile()), $e->getLine()));
        }
    }

    /** @param  mixed  $comment */
    private static function onThePage($comment): bool
    {
        return is_object($comment) && (string) ($comment->comment_approved ?? '') === '1' && ! self::isNote($comment);
    }

    /** The block editor's notes, and the reactions to them, are approved comments that WordPress keeps out of every page and feed. */
    private static function isNote(object $comment): bool
    {
        return in_array($comment->comment_type ?? '', ['note', 'reaction'], true);
    }

    private function commentPost(int $postId): void
    {
        $post = get_post($postId);
        if ($post instanceof \WP_Post && $post->post_status === 'publish' && self::public($post)) {
            $link = get_permalink($post);
            if (is_string($link)) {
                $this->purger->addMany(Rules::under($link), Reason::of('comment', $post->post_name));
                $this->purger->addMany(Rules::under(home_url('/comments/feed')));
            }
        }
    }

    /** A post a visitor can see: not a revision, an autosave, a menu item, or a type with no pages. */
    public static function public(\WP_Post $post): bool
    {
        if (wp_is_post_revision($post) || wp_is_post_autosave($post)) {
            return false;
        }
        if (in_array($post->post_type, ['nav_menu_item', 'revision', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_block', 'wp_global_styles', 'wp_navigation', 'wp_template', 'wp_template_part'], true)) {
            // Templates and global styles are on every page: register() sends their saves to everything().
            return false;
        }

        return Rules::publicType($post->post_type);
    }
}
