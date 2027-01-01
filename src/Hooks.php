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
 * | A post trashed or deleted                     | the same, from before it went                 |
 * | A comment approved, edited, removed           | the post (its comment pages and feed)          |
 * | A term edited or deleted                      | the term, its parents, the listings           |
 * | Stock or price of a WooCommerce product       | the product, its categories, the shop         |
 * | A synced pattern edited, trashed, deleted     | the posts it is in; every page, if a template |
 * |                                               | or a widget has it, or the search fails       |
 * | A menu, a widget, the theme, the Customizer,  | every page (they are on every page)           |
 * | the site's title or permalinks, an update     |                                               |
 *
 * Drafts, revisions, autosaves and private content are never public pages:
 * changing them purges nothing.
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
        'show_on_front', 'page_on_front', 'page_for_posts', 'posts_per_page', 'sidebars_widgets',
        'site_icon', 'date_format', 'time_format', 'WPLANG', 'theme_mods_',
    ];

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
        add_action('wp_trash_post', [$this, 'onRemove'], 10, 1);
        add_action('before_delete_post', [$this, 'onRemove'], 10, 1);

        add_action('wp_insert_comment', [$this, 'onComment'], 10, 2);
        add_action('edit_comment', [$this, 'onCommentId'], 10, 1);
        add_action('transition_comment_status', [$this, 'onCommentStatus'], 10, 3);
        add_action('deleted_comment', [$this, 'onCommentId'], 10, 1);
        add_action('trashed_comment', [$this, 'onCommentId'], 10, 1);

        add_action('edit_terms', [$this, 'onTermEditing'], 10, 2);
        add_action('edited_term', [$this, 'onTerm'], 10, 3);
        add_action('pre_delete_term', [$this, 'onTermGoing'], 10, 2);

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
            'save_post_wp_navigation' => ['navigation_saved', 'templates'],
        ];
        foreach ($everywhere as $hook => [$code, $group]) {
            add_action($hook, fn () => $this->everywhere($group, Reason::of($code)));
        }
        // The files of WordPress, of a plugin or of a theme: on a multisite every site runs them.
        // Translations too, which WordPress also updates on its own: a group of their own.
        add_action('upgrader_process_complete', [$this, 'onUpgrade'], 10, 2);
        add_action('updated_option', [$this, 'onOption'], 10, 1);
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

    public function onRemove(int $postId): void
    {
        $post = get_post($postId);
        if ($post instanceof \WP_Post && $post->post_status === 'publish' && self::public($post)) {
            $this->post($post, 'removed');
        }
    }

    public function onComment(int $id, $comment): void
    {
        if (is_object($comment) && (string) ($comment->comment_approved ?? '') === '1') {
            $this->commentPost((int) $comment->comment_post_ID);
        }
    }

    public function onCommentId(int $id): void
    {
        $comment = get_comment($id);
        if ($comment) {
            $this->commentPost((int) $comment->comment_post_ID);
        }
    }

    public function onCommentStatus(string $new, string $old, $comment): void
    {
        if (is_object($comment) && ($new === 'approved' || $old === 'approved')) {
            $this->commentPost((int) $comment->comment_post_ID);
        }
    }

    public function onTerm(int $termId, int $ttId, string $taxonomy, string $why = 'term_edited'): void
    {
        $term = get_term($termId, $taxonomy);
        if (Rules::publicTaxonomy($taxonomy) && $term instanceof \WP_Term) {
            $this->purger->addMany(Rules::forTerm($term), Reason::of($why, $taxonomy, $term->slug));
        }
    }

    /** Before a term is edited: its address now. A new slug or parent moves it, and the old one stayed in the cache. */
    public function onTermEditing(int $termId, string $taxonomy): void
    {
        $term = get_term($termId, $taxonomy);
        if (Rules::publicTaxonomy($taxonomy) && $term instanceof \WP_Term) {
            $this->purger->addMany(Rules::forTerm($term));
        }
    }

    public function onTermGoing(int $termId, string $taxonomy): void
    {
        $this->onTerm($termId, 0, $taxonomy, 'term_deleted');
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
     * change with it. Every page of another domain is left out: as a path it
     * would be every page of every domain, at each change.
     */
    private static function always(string $page): ?string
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
        $this->purger->addMany(Rules::forPost($post), Reason::of("post_{$why}", $post->post_type, $post->post_name));
    }

    private function commentPost(int $postId): void
    {
        $post = get_post($postId);
        if ($post instanceof \WP_Post && $post->post_status === 'publish' && self::public($post)) {
            $link = get_permalink($post);
            if (is_string($link)) {
                $this->purger->addMany(Rules::under($link), Reason::of('comment', $post->post_name));
                $this->purger->add(Rules::path(home_url('/comments/feed/')) . '*');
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
