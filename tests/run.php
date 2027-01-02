<?php
/**
 * The plugin's tests, without WordPress: the functions it calls are stood in
 * for below, with a small site — posts, pages, a product, categories and
 * tags — and every command the plugin would run is recorded instead of run.
 *
 *   php tests/run.php
 */

declare(strict_types=1);

namespace {
    define('ABSPATH', __DIR__ . '/');
    define('EP_ALL_ARCHIVES', 3644);

    // ── a small site ──────────────────────────────────────────────
    $GLOBALS['wp'] = [
        'home' => 'https://blog.example.com',
        'multisite' => false,
        'options' => ['show_on_front' => 'posts', 'page_for_posts' => 0],
        'meta' => [],
        'actions' => [],
        'filters' => [],
        'posts' => [],
        'terms' => [],
        'post_terms' => [],
    ];

    class WP_Post
    {
        public int $ID = 0;
        public string $post_type = 'post';
        public string $post_status = 'publish';
        public string $post_name = '';
        public string $post_date = '2026-11-27 10:00:00';
        public int $post_author = 1;
        public int $post_parent = 0;
        public string $post_password = '';
        public string $post_title = '';
        public string $post_content = '';

        public function __construct(array $f)
        {
            foreach ($f as $k => $v) {
                $this->$k = $v;
            }
        }
    }

    class WP_Term
    {
        public int $term_id = 0;
        public int $term_taxonomy_id = 0;
        public string $taxonomy = 'category';
        public string $slug = '';
        public string $name = '';
        public int $parent = 0;

        public function __construct(array $f)
        {
            foreach ($f as $k => $v) {
                $this->$k = $v;
            }
            $this->term_taxonomy_id = $this->term_taxonomy_id ?: $this->term_id;
        }
    }

    function home_url(string $path = ''): string { return $GLOBALS['wp']['home'] . $path; }
    function is_multisite(): bool { return $GLOBALS['wp']['multisite']; }
    function get_current_blog_id(): int { return $GLOBALS['wp']['blog_id'] ?? 1; }
    // Site 2 is under /two/: its pages are its own, the posts and terms are the same ones.
    function switch_to_blog(int $id): bool { $GLOBALS['wp']['blogs'][] = get_current_blog_id(); $GLOBALS['wp']['blog_id'] = $id; $GLOBALS['wp']['home'] = 'https://blog.example.com' . ($id === 2 ? '/two' : ''); do_action('switch_blog', $id); return true; }
    function restore_current_blog(): bool { switch_to_blog(array_pop($GLOBALS['wp']['blogs'])); array_pop($GLOBALS['wp']['blogs']); return true; }
    // WordPress says it with WP_DEBUG on only; here it is kept.
    function wp_trigger_error(string $function, string $message, int $level = E_USER_NOTICE): void { $GLOBALS['wp']['notices'][] = ($function === '' ? '' : "{$function}(): ") . $message; }
    function get_option(string $k, $d = false) { return $GLOBALS['wp']['options'][$k] ?? $d; }
    function update_option(string $k, $v, $autoload = null): bool { $GLOBALS['wp']['options'][$k] = $v; return true; }
    function get_site_option(string $k, $d = false) { return $GLOBALS['wp']['network'][$k] ?? $d; }
    function did_action(string $hook): int { return $GLOBALS['wp']['did'][$hook] ?? 0; }
    function wp_installing(): bool { return $GLOBALS['wp']['installing'] ?? false; }
    function get_post($id) { return $GLOBALS['wp']['posts'][is_object($id) ? $id->ID : (int) $id] ?? null; }
    function get_post_meta(int $id, string $k, bool $single = false) { return $GLOBALS['wp']['meta'][$id][$k] ?? ''; }
    function update_post_meta(int $id, string $k, $v): bool { $GLOBALS['wp']['meta'][$id][$k] = $v; return true; }
    function delete_post_meta(int $id, string $k): bool { unset($GLOBALS['wp']['meta'][$id][$k]); return true; }
    // Published posts: those of post__in (as in WordPress, an empty one is every post), and those with a meta value LIKE another.
    function get_posts(array $args): array
    {
        $ids = ($args['post__in'] ?? []) ?: array_keys($GLOBALS['wp']['posts']);
        $found = array_filter($ids, fn ($id) => ($p = get_post($id)) !== null && $p->post_status === $args['post_status'] && in_array($p->post_type, (array) $args['post_type'], true));
        if ([$q] = $args['meta_query'] ?? [null]) {
            $found = $q === null ? $found : array_filter($found, fn ($id) => str_contains(serialize(get_post_meta($id, $q['key'], true)), $q['value']));
        }
        $found = ($args['fields'] ?? '') === 'ids' ? $found : array_map('get_post', $found);

        return array_slice(array_values($found), 0, $args['numberposts'] ?? null);
    }
    function get_permalink($post)
    {
        $p = get_post($post);
        if (! $p) {
            return false;
        }
        apply_filters('post_link', '', $p);
        if (isset($GLOBALS['wp']['links'][$p->ID])) {
            $link = $GLOBALS['wp']['links'][$p->ID];
            // As WordPress with /%category%/%postname%/: of its categories, the one with the lowest id.
            $cats = get_the_terms($p, 'category') ?: [new WP_Term(['slug' => 'uncategorized'])];
            usort($cats, fn ($a, $b) => $a->term_id <=> $b->term_id);
            return home_url(str_replace('%category%', $cats[0]->slug, $link));
        }
        return match ($p->post_type) {
            'page' => home_url('/' . ($p->post_parent ? get_post($p->post_parent)->post_name . '/' : '') . $p->post_name . '/'),
            'product' => home_url(product_path($p)),
            'portfolio' => home_url('/portfolio/' . $p->post_name . '/'),
            default => home_url('/' . $p->post_name . '/'),
        };
    }
    function get_post_type_object(string $type)
    {
        $types = [
            'post' => (object) ['public' => true, 'publicly_queryable' => true, '_builtin' => true, 'has_archive' => false],
            'page' => (object) ['public' => true, 'publicly_queryable' => false, '_builtin' => true, 'has_archive' => false],
            'product' => (object) ['public' => true, 'has_archive' => 'shop'],
            'secret' => (object) ['public' => false, 'has_archive' => false],
            // Not public, but its pages are on the site: publicly_queryable, with an archive.
            'portfolio' => (object) ['public' => false, 'publicly_queryable' => true, 'has_archive' => 'work'],
            // As WooCommerce's orders: neither.
            'shop_order' => (object) ['public' => false, 'publicly_queryable' => false, 'has_archive' => false],
            // Public, not queryable: no page of its own, but listed in the archives of its terms.
            'listed' => (object) ['public' => true, 'publicly_queryable' => false, 'has_archive' => false],
            // As WooCommerce's block emails: queryable only for their preview in wp-admin.
            'woo_email' => (object) ['public' => false, 'publicly_queryable' => true, 'has_archive' => true],
        ];
        return $types[$type] ?? null;
    }
    function get_post_type_archive_link(string $type) { return ['product' => home_url('/shop/'), 'portfolio' => home_url('/work/')][$type] ?? false; }
    function get_object_taxonomies(string $type): array { return ['post' => ['category', 'post_tag', 'post_format'], 'product' => ['product_cat', 'product_visibility'], 'portfolio' => ['genre']][$type] ?? []; }
    function get_taxonomy(string $t)
    {
        return in_array($t, ['category', 'post_tag', 'product_cat'], true) ? (object) ['public' => true, 'publicly_queryable' => true, 'object_type' => [$t === 'product_cat' ? 'product' : 'post']]
            : ($t === 'post_format' ? (object) ['public' => false, 'publicly_queryable' => false]
            : ($t === 'genre' ? (object) ['public' => false, 'publicly_queryable' => true, 'object_type' => ['portfolio', 'secret']]
            : ($t === 'product_visibility' ? (object) ['public' => false, 'publicly_queryable' => false, 'object_type' => ['product']] : false)));
    }
    // As WordPress: publicly_queryable, or public for a built-in type (page is not publicly_queryable).
    function is_post_type_viewable($type): bool { return ! empty($type->publicly_queryable) || (! empty($type->_builtin) && ! empty($type->public)); }
    function is_taxonomy_viewable($tax): bool { return ! empty($tax->publicly_queryable); }
    function get_the_terms($post, string $tax) { return $GLOBALS['wp']['post_terms'][$post->ID][$tax] ?? false; }
    function get_term(int $id, string $tax = '') { return $GLOBALS['wp']['terms'][$id] ?? null; }
    function get_term_by(string $field, $value, string $tax = '') { $t = $GLOBALS['wp']['terms'][(int) $value] ?? null; return $field === 'term_taxonomy_id' && $t && $t->taxonomy === $tax ? $t : false; }
    // As WordPress: the events before and after each write, and none for a term the post has already.
    function wp_set_object_terms(int $id, array $ids, string $tax, bool $append = false): void
    {
        $has = $GLOBALS['wp']['post_terms'][$id][$tax] ?? [];
        $old = array_column($has, 'term_id');
        foreach (array_diff($ids, $old) as $t) {
            do_action('add_term_relationship', $id, $t, $tax);
            $GLOBALS['wp']['post_terms'][$id][$tax][] = $GLOBALS['wp']['terms'][$t];
            do_action('added_term_relationship', $id, $t, $tax);
        }
        if (! $append && array_diff($old, $ids) !== []) {
            wp_remove_object_terms($id, array_values(array_diff($old, $ids)), $tax);
        }
        do_action('set_object_terms', $id, $ids, $ids, $tax, $append, $old);
    }
    function wp_remove_object_terms(int $id, array $ids, string $tax): void
    {
        do_action('delete_term_relationships', $id, $ids, $tax);
        $GLOBALS['wp']['post_terms'][$id][$tax] = array_values(array_filter($GLOBALS['wp']['post_terms'][$id][$tax] ?? [], fn ($t) => ! in_array($t->term_id, $ids, true)));
        do_action('deleted_term_relationships', $id, $ids, $tax);
    }
    function is_object_in_taxonomy(string $type, string $tax): bool { return in_array($tax, get_object_taxonomies($type), true); }
    function get_terms(array $args): array { return array_keys(array_filter($GLOBALS['wp']['terms'], fn ($t) => $t->parent === $args['parent'] && $t->taxonomy === $args['taxonomy'])); }
    function _prime_post_caches(array $ids, bool $terms = true, bool $meta = true): void { $GLOBALS['wp']['loaded'] = [...($GLOBALS['wp']['loaded'] ?? []), ...$ids]; }
    function get_ancestors(int $id, string $tax, string $kind = ''): array
    {
        $out = [];
        $t = $GLOBALS['wp']['terms'][$id] ?? null;
        while ($t && $t->parent) {
            $out[] = $t->parent;
            $t = $GLOBALS['wp']['terms'][$t->parent] ?? null;
        }
        return $out;
    }
    function get_term_link($term)
    {
        $base = ['category' => $GLOBALS['wp']['category_base'] ?? '/category/', 'post_tag' => '/tag/', 'product_cat' => '/product-category/', 'genre' => '/genre/', 'post_format' => '/type/'][$term->taxonomy];
        $slugs = [];
        $t = $term;
        while ($t) {
            array_unshift($slugs, $t->slug);
            $t = $t->parent ? $GLOBALS['wp']['terms'][$t->parent] : null;
        }
        return home_url($base . implode('/', $slugs) . '/');
    }
    if (! function_exists('get_current_blog_id')) {
        function get_current_blog_id(): int { return $GLOBALS['wp']['blog_id'] ?? 1; }
    }
    // The arguments the plugin gives, as WP_Site_Query reads them; one it does not know is an error.
    function get_sites(array $args): array
    {
        $known = ['domain__in', 'search', 'search_columns', 'site__not_in', 'archived', 'deleted', 'spam', 'number', 'update_site_meta_cache'];
        if (array_diff(array_keys($args), $known) !== [] || $args['search_columns'] !== ['path']) {
            throw new RuntimeException('get_sites(): ' . implode(', ', array_keys($args)));
        }
        $found = array_filter($GLOBALS['wp']['sites'] ?? [], fn ($s) => in_array($s->domain, $args['domain__in'], true) && str_contains($s->path, $args['search'])
            && ! in_array($s->blog_id, $args['site__not_in'], true) && $s->archived === $args['archived'] && $s->deleted === $args['deleted'] && $s->spam === $args['spam']);

        return array_slice(array_values($found), 0, $args['number']);
    }
    function post_type_supports(string $type, string $f): bool { return $type === 'post'; }
    function get_author_posts_url(int $id): string { return home_url($id === 2 ? '/author/bea/' : '/author/andrea/'); }
    function get_year_link(int $y): string { return home_url("/{$y}/"); }
    function get_month_link(int $y, int $m): string { return home_url(sprintf('/%d/%02d/', $y, $m)); }
    function get_day_link(int $y, int $m, int $d): string { return home_url(sprintf('/%d/%02d/%02d/', $y, $m, $d)); }
    function is_post_type_hierarchical(string $type): bool { return $type === 'page'; }
    function get_post_ancestors($post): array { return $post->post_parent ? [$post->post_parent] : []; }
    function wc_get_permalink_structure(): array { return ['product_rewrite_slug' => $GLOBALS['wp']['product_base'] ?? '/product']; }
    function wc_get_page_id(string $p): int { return $p === 'shop' ? 50 : -1; }
    /** As WooCommerce does: with /shop/%product_cat%, the deepest category of the product, the first it is given of two as deep, unless a filter takes another. */
    function product_path($p): string
    {
        $base = $GLOBALS['wp']['product_base'] ?? '/product';
        if (str_contains($base, '%product_cat%') && $p->post_status === 'publish') {
            $terms = get_the_terms($p, 'product_cat') ?: [];
            $up = fn ($term) => get_ancestors($term->term_id, 'product_cat');
            $deepest = $terms[0] ?? null;
            foreach ($terms as $term) {
                $deepest = count($up($term)) > count($up($deepest)) ? $term : $deepest;
            }
            $term = $terms ? apply_filters('wc_product_post_type_link_product_cat', $deepest, $terms, $p) : null;
            $slugs = $term ? array_map(fn ($id) => get_term($id)->slug, array_reverse([$term->term_id, ...$up($term)])) : ['uncategorized'];
            $base = str_replace('%product_cat%', implode('/', $slugs), $base);
        }

        return $base . '/' . $p->post_name . '/';
    }
    function apply_filters(string $hook, $value, ...$args) { foreach ($GLOBALS['wp']['filters'][$hook] ?? [] as $cb) { $value = $cb($value, ...$args); } return $value; }
    function remove_filter(string $hook, $cb, int $p = 10): void { $GLOBALS['wp']['filters'][$hook] = array_values(array_filter($GLOBALS['wp']['filters'][$hook] ?? [], fn ($f) => $f !== $cb)); }
    function add_filter(string $hook, $cb, int $p = 10, int $n = 1): void { $GLOBALS['wp']['filters'][$hook][] = $cb; $GLOBALS['wp']['filter_args'][$hook][] = $n; }
    function add_action(string $hook, $cb, int $p = 10, int $n = 1): void { $GLOBALS['wp']['actions'][$hook][] = $cb; $GLOBALS['wp']['action_args'][$hook][] = $n; }
    function do_action(string $hook, ...$args): void { foreach ($GLOBALS['wp']['actions'][$hook] ?? [] as $cb) { $cb(...$args); } }
    function wp_is_post_revision($p): bool { return $p->post_type === 'revision'; }
    function wp_is_post_autosave($p): bool { return false; }
    // The templates of the theme: its files, and those edited on the site.
    function get_block_templates(array $query = [], string $type = 'wp_template'): array { return array_map(fn (string $c) => (object) ['content' => $c], $GLOBALS['wp']['templates'][$type] ?? []); }
    // As the database answers Patterns: the published posts whose content matches.
    $GLOBALS['wpdb'] = new class {
        public string $posts = 'wp_posts';
        public int $reads = 0;
        public string $last_error = '';
        /** The search that fails: 1, the first after $reads = 0. */
        public int $fails = 0;
        public function prepare(string $sql, ...$args): array { return [$sql, ...$args]; }
        public function get_results(array $query): array
        {
            $this->reads++;
            if ($this->reads === $this->fails) {
                $this->last_error = 'Timeout exceeded in regular expression match.';

                return [];
            }

            return array_values(array_map(fn ($p) => (object) ['ID' => (string) $p->ID, 'post_type' => $p->post_type], array_filter($GLOBALS['wp']['posts'], fn ($p) => $p->post_status === 'publish' && preg_match('/' . $query[1] . '/', $p->post_content))));
        }
    };
    function get_comment(int $id) { return (object) ['comment_post_ID' => 10, 'comment_approved' => $GLOBALS['wp']['comments'][$id] ?? '1', 'comment_type' => $GLOBALS['wp']['comment_types'][$id] ?? 'comment']; }
    // How many approved replies a comment has: all the plugin asks for.
    function get_comments(array $args): int
    {
        return $args === ['parent' => $args['parent'], 'status' => 'approve', 'count' => true]
            ? count(array_filter($GLOBALS['wp']['replies'][$args['parent']] ?? [], fn (string $approved) => $approved === '1')) : -1;
    }
    function wp_date(string $f, int $t): string { return gmdate($f, $t); }
    class WP_Error
    {
        public function __construct(public string $code = '', public string $message = '', public $data = null) {}
    }
    final class WP_REST_Request
    {
        public function __construct(private array $params = [], private string $method = 'POST', private string $route = '') {}
        public function get_param(string $key) { return $this->params[$key] ?? null; }
        public function has_param(string $key): bool { return array_key_exists($key, $this->params); }
        public function get_method(): string { return $this->method; }
        public function get_route(): string { return $this->route; }
    }
    function wp_generate_password(int $length = 12, bool $special = true): string { return substr(str_repeat('abcdefgh', 4), 0, $length); }
    function esc_html(string $t): string { return htmlspecialchars($t, ENT_QUOTES); }
    function esc_url(string $u): string { return $u; }
    function admin_url(string $p = ''): string { return home_url('/wp-admin/' . $p); }
    function rest_url(string $p = ''): string { return home_url('/wp-json/' . $p); }
    function register_rest_route(string $ns, string $route, array $args): bool { $GLOBALS['wp']['routes'][$ns . $route] = $args; return true; }
    function current_user_can(string $cap): bool { return in_array($cap, $GLOBALS['wp']['caps'] ?? [], true); }

    // A link of the toolbar or of a list of posts, clicked: admin-post.php, then back where the click was.
    final class Redirected extends \Exception {}
    function wp_die($message = '', $code = 0): void { throw new Redirected('wp_die: ' . $message); }
    function check_admin_referer(string $action) { return 1; }
    function sanitize_key(string $key): string { return (string) preg_replace('/[^a-z0-9_\-]/', '', strtolower($key)); }
    function wp_unslash($value) { return is_string($value) ? stripslashes($value) : $value; }
    function get_current_user_id(): int { return 1; }
    function set_transient(string $key, $value, int $expiration = 0): bool { $GLOBALS['wp']['transients'][$key] = $value; return true; }
    function get_transient(string $key) { return $GLOBALS['wp']['transients'][$key] ?? false; }
    function delete_transient(string $key): bool { unset($GLOBALS['wp']['transients'][$key]); return true; }
    function plugin_basename(string $file): string { return basename(dirname($file)) . '/' . basename($file); }
    // The screen of wp-admin: null before there is one, as in WordPress.
    function get_current_screen() { $editor = $GLOBALS['wp']['block_editor'] ?? null; return $editor === null ? null : new class($editor, $GLOBALS['wp']['screen'] ?? 'post') { public function __construct(private bool $editor, public string $id) {} public function is_block_editor(): bool { return $this->editor; } }; }
    function is_admin(): bool { return $GLOBALS['wp']['is_admin'] ?? false; }
    function is_admin_bar_showing(): bool { return $GLOBALS['wp']['toolbar'] ?? true; }
    function nocache_headers(): void { $GLOBALS['wp']['nocache'] = ($GLOBALS['wp']['nocache'] ?? 0) + 1; }
    function wp_add_inline_style(string $handle, string $css): bool { $GLOBALS['wp']['css'] = ($GLOBALS['wp']['css'] ?? '') . $css; return true; }
    function wp_add_inline_script(string $handle, string $js): bool { $GLOBALS['wp']['js'][$handle] = $js; return ! ($GLOBALS['wp']['no_script'] ?? false); }
    function plugin_dir_url(string $file): string { return 'https://blog.example.com/wp-content/plugins/cipi-cache/'; }
    function wp_enqueue_style(string $handle, ...$more): void {}
    function wp_style_add_data(string $handle, ...$more): void {}
    function wp_enqueue_script(string $handle, ...$more): void {}
    function wp_json_encode($value, int $flags = 0) { return json_encode($value, $flags); }
    function wp_get_referer() { return false; }
    // As wp-admin gives it: escaped, or in words when there is none.
    function _draft_or_post_title($post): string { return $post->post_title === '' ? '(no title)' : esc_html($post->post_title); }
    function wp_nonce_url(string $url, $action = -1): string { return $url . '&_wpnonce=x'; }
    function sanitize_text_field(string $text): string { return trim(strip_tags($text)); }
    function esc_attr(string $text): string { return htmlspecialchars($text, ENT_QUOTES); }
    // Not exit, as WordPress's handler goes on to: the test goes on.
    function wp_safe_redirect(string $location): void { throw new Redirected($location); }
    function set_url_scheme(string $url): string { return (string) preg_replace('#^https?:#', 'https:', $url); }

    // WP-CLI: what a command prints, kept; error() stops it, as its exit does.
    final class CommandStopped extends \RuntimeException {}
    class WP_CLI
    {
        /** @var list<string> */
        public static array $lines = [];
        public static function line(string $m = ''): void { self::$lines[] = $m; }
        public static function success(string $m): void { self::$lines[] = "Success: {$m}"; }
        public static function error(string $m): void { self::$lines[] = "Error: {$m}"; throw new CommandStopped($m); }
    }

    // The plugin's own file: its constants, cipi_cache_purge() and cipi_cache_purge_network().
    require_once __DIR__ . '/../cipi-cache.php';

    // The object cache: a folder of its own stands for wp-content and the folder of wp-config.php.
    $GLOBALS['wp']['ext_object_cache'] = false;
    define('WP_CONTENT_DIR', sys_get_temp_dir() . '/cipi-cache-tests-' . getmypid() . '/wp-content');
    function wp_is_file_mod_allowed(string $context): bool { return $context === 'object_cache_dropin' && ! ($GLOBALS['wp']['no_file_mods'] ?? false); }
    function wp_using_ext_object_cache($using = null): bool { return $GLOBALS['wp']['ext_object_cache']; }
    function get_file_data(string $file, array $headers): array
    {
        $text = (string) file_get_contents($file, false, null, 0, 8192);
        $out = [];
        foreach ($headers as $key => $name) {
            $out[$key] = preg_match('/^[ \t\/*#@]*' . preg_quote($name, '/') . ':(.*)$/mi', $text, $m) ? trim($m[1]) : '';
        }
        return $out;
    }
}

namespace Cipi\Cache {
    /** A PHP that may not run commands, when a test asks for one: disable_functions is only read at the start. */
    function ini_get(string $name): string|false
    {
        return $name === 'disable_functions' && isset($GLOBALS['wp']['disabled']) ? $GLOBALS['wp']['disabled'] : \ini_get($name);
    }

    // An SEO plugin is known by its constant, and a constant cannot be undone.
    function defined(string $name): bool { return in_array($name, $GLOBALS['wp']['defined'] ?? [], true) || \defined($name); }
}

namespace Cipi\Cache\Tests {
    use Cipi\Cache\Admin;
    use Cipi\Cache\Api;
    use Cipi\Cache\Command;
    use Cipi\Cache\Health;
    use Cipi\Cache\Hooks;
    use Cipi\Cache\NoCache;
    use Cipi\Cache\ObjectCache;
    use Cipi\Cache\PageCacheTest;
    use Cipi\Cache\Purger;
    use Cipi\Cache\Reason;
    use Cipi\Cache\Rules;
    use Cipi\Cache\Settings;
    use Cipi\Cache\Status;

    if (! is_readable(__DIR__ . '/../vendor/autoload.php')) {
        fwrite(STDERR, "Run composer dump-autoload first: it writes the autoloader the classes are loaded by.\n");
        exit(1);
    }
    require __DIR__ . '/../vendor/autoload.php';

    $pass = 0;
    $fail = 0;
    $ok = function (bool $cond, string $what) use (&$pass, &$fail): void {
        if ($cond) {
            $pass++;
            echo "  OK: {$what}\n";
        } else {
            $fail++;
            echo "  FAIL: {$what}\n";
        }
    };

    // The site: two posts, a page under a parent, a product, categories with a parent, a tag.
    $w = &$GLOBALS['wp'];
    $w['terms'] = [
        1 => new \WP_Term(['term_id' => 1, 'taxonomy' => 'category', 'slug' => 'news']),
        2 => new \WP_Term(['term_id' => 2, 'taxonomy' => 'category', 'slug' => 'tech', 'parent' => 1]),
        3 => new \WP_Term(['term_id' => 3, 'taxonomy' => 'post_tag', 'slug' => 'php']),
        4 => new \WP_Term(['term_id' => 4, 'taxonomy' => 'product_cat', 'slug' => 'shoes']),
    ];
    $w['posts'] = [
        10 => new \WP_Post(['ID' => 10, 'post_name' => 'hello-world']),
        11 => new \WP_Post(['ID' => 11, 'post_name' => 'draft-one', 'post_status' => 'draft']),
        20 => new \WP_Post(['ID' => 20, 'post_type' => 'page', 'post_name' => 'about']),
        21 => new \WP_Post(['ID' => 21, 'post_type' => 'page', 'post_name' => 'team', 'post_parent' => 20]),
        30 => new \WP_Post(['ID' => 30, 'post_type' => 'product', 'post_name' => 'red-shoes']),
        40 => new \WP_Post(['ID' => 40, 'post_type' => 'secret', 'post_name' => 'internal']),
        41 => new \WP_Post(['ID' => 41, 'post_type' => 'revision', 'post_name' => '10-revision-v1']),
        50 => new \WP_Post(['ID' => 50, 'post_type' => 'page', 'post_name' => 'shop']),
    ];
    $w['post_terms'] = [10 => ['category' => [$w['terms'][2]], 'post_tag' => [$w['terms'][3]], 'post_format' => [new \WP_Term(['term_id' => 9, 'taxonomy' => 'post_format', 'slug' => 'post-format-aside'])]], 30 => ['product_cat' => [$w['terms'][4]]]];

    echo "--- which pages a change touches\n";
    $pages = Rules::forPost($w['posts'][10]);
    $ok($pages[0] === '/hello-world/*', 'a post: its own page first, as a prefix (comment pages, its feed, AMP)');
    foreach (['/', '/page/*', '/feed', '/feed/*', '/comments/feed', '/comments/feed/*', '/wp-sitemap*', '/sitemap*', '/category/news/*', '/tag/php/*', '/author/andrea/*', '/2026/*'] as $p) {
        $ok(in_array($p, $pages, true), "a post: {$p}");
    }
    $ok(! in_array('/2026/11/*', $pages, true) && ! in_array('/2026/11/27/*', $pages, true), 'the year covers its months and days: they are not sent again');
    $ok(! in_array('/category/news/tech/*', $pages, true), 'a parent category covers its child: /category/news/* is enough');
    $ok(! preg_grep('#post-format#', $pages), 'a taxonomy that is not public (post formats) is left out');
    $ok(! in_array('/*', $pages, true) && ! in_array('*', $pages, true), 'never every page by accident: the home page is exact, its pagination a prefix');

    $page = Rules::forPost($w['posts'][21]);
    $ok($page[0] === '/about/team/*' && in_array('/about/', $page, true) && ! in_array('/about/*', $page, true), 'a child page: its own, and its parent\'s page exact — not every sibling with it');
    $ok(in_array('/about/*', Rules::unique(['/about/*', '/about/team/*']), true) && ! in_array('/about/team/*', Rules::unique(['/about/*', '/about/team/*']), true), 'unique: a prefix covers what is under it');
    $ok(! preg_grep('#/author/|/20\d\d/#', $page), 'a page has no author archive and no dates');

    $prod = Rules::forPost($w['posts'][30]);
    $ok($prod[0] === '/product/red-shoes/*' && in_array('/shop/*', $prod, true) && in_array('/product-category/shoes/*', $prod, true), 'a product: its page, its category, the shop');

    // WooCommerce's grouped products show the price and the stock of the ones in them.
    $w['posts'][32] = new \WP_Post(['ID' => 32, 'post_type' => 'product', 'post_name' => 'shoe-set']);
    $w['posts'][33] = new \WP_Post(['ID' => 33, 'post_type' => 'product', 'post_name' => 'draft-set', 'post_status' => 'draft']);
    $w['posts'][1] = new \WP_Post(['ID' => 1, 'post_type' => 'product', 'post_name' => 'laces']);
    $w['terms'][8] = new \WP_Term(['term_id' => 8, 'taxonomy' => 'product_cat', 'slug' => 'sets']);
    $w['post_terms'][32] = ['product_cat' => [$w['terms'][8]]];
    $w['meta'][32]['_children'] = [30, 31];
    $w['meta'][33]['_children'] = [30];
    $prod = Rules::forPost($w['posts'][30]);
    $ok($prod[0] === '/product/red-shoes/*' && in_array('/product/shoe-set/*', $prod, true) && in_array('/product-category/sets/*', $prod, true), 'a product in a grouped product: the group\'s page and its categories too');
    $ok(! in_array('/product/draft-set/*', $prod, true), '…not a group that is not published');
    $ok(! in_array('/product/shoe-set/*', Rules::forPost($w['posts'][1]), true), '…nor a group whose list only has that number as a position (i:1;)');
    $w['meta'][30]['_children'] = [32];
    $ok(! in_array('/product/red-shoes/*', Rules::forPost($w['posts'][32]), true) && ! in_array('/product/shoe-set/*', Rules::forPost($w['posts'][30]), true), '…two groups that name each other: each its own pages, and it ends');
    unset($w['posts'][32], $w['posts'][33], $w['posts'][1], $w['terms'][8], $w['post_terms'][32], $w['meta'][30], $w['meta'][32], $w['meta'][33]);

    $w['options'] = ['show_on_front' => 'page', 'page_for_posts' => 20];
    $ok(in_array('/about/*', Rules::listings(), true), 'a static front page: the blog page is a listing too');
    $w['options'] = ['show_on_front' => 'posts', 'page_for_posts' => 0];

    $front = new \WP_Post(['ID' => 60, 'post_type' => 'page', 'post_name' => '']);
    $w['posts'][60] = $front;
    $ok(Rules::under('https://blog.example.com/') === ['/'] && Rules::under('https://blog.example.com') === ['/'], 'the home page is never a prefix (that would be every page)');
    $w['home'] = 'https://blog.example.com/site';
    $ok(Rules::under('https://blog.example.com/site/') === ['/site/'] && Rules::under('https://blog.example.com/site/a/') === ['/site/a/*'], '…nor is it in a folder');
    $w['home'] = 'https://blog.example.com';
    $ok(Rules::under('https://blog.example.com/a') === ['/a', '/a/*'], 'an address without a slash at its end: the page and what is under it, not /about');
    $ok(Rules::prefix('https://blog.example.com/a/') === '/a/*' && Rules::prefix('https://blog.example.com/') === '/', 'prefix(), what under() was called: still there for code that calls it, one target as before');

    // Posts whose address starts as an archive's: the archive, not every post.
    $has = fn (array $pages, array $in, array $out) => array_diff($in, $pages) === [] && array_intersect($out, $pages) === [];
    $w['links'] = [10 => '/2026/11/27/hello-world/'];
    $ok($has(Rules::forPost($w['posts'][10]), ['/2026/11/27/hello-world/*', '/2026/', '/2026/page/*', '/2026/feed', '/2026/feed/*', '/2026/11/', '/2026/11/feed', '/2026/11/27/feed', '/2026/11/27/', '/category/news/*'], ['/2026/*', '/2026/11/*', '/2026/11/27/*']), 'permalinks by day: the archives of its year, month and day, not the other posts under them');
    $w['links'] = [10 => '/2026/hello-world/'];
    $ok($has(Rules::forPost($w['posts'][10]), ['/2026/', '/2026/page/*', '/2026/11/*'], ['/2026/*']), 'permalinks by year: the year\'s own pages; its months have no post under them, and go whole');
    $w['links'] = [30 => '/shop/red-shoes/'];
    $ok($has(Rules::forPost($w['posts'][30]), ['/shop/red-shoes/*', '/shop/', '/shop/page/*', '/shop/feed/*', '/product-category/shoes/*'], ['/shop/*']), 'products under the shop: the shop\'s own pages, not the other products');
    // /shop/%product_cat%/, a product in two categories: WordPress gives them by name to a page, WooCommerce in the order
    // they were dragged in to a save. The address of the save is not the page's.
    unset($w['links']);
    $w['product_base'] = '/shop/%product_cat%';
    $w['terms'][8] = new \WP_Term(['term_id' => 8, 'taxonomy' => 'product_cat', 'slug' => 'boots']);
    $w['post_terms'][30]['product_cat'][] = $w['terms'][8];
    $ok(get_permalink(30) === 'https://blog.example.com/shop/shoes/red-shoes/' && $has(Rules::forPost($w['posts'][30]), ['/shop/shoes/red-shoes/*', '/shop/boots/red-shoes/*', '/shop/'], ['/shop/*', '/shop/shoes/*', '/shop/boots/*']), 'a product in two categories, with its category in its address: its page under each, and not the other products');
    $ok(get_permalink(30) === 'https://blog.example.com/shop/shoes/red-shoes/' && ($w['filters']['wc_product_post_type_link_product_cat'] ?? []) === [], '…its address is as before for the rest of the request');
    $w['multisite'] = true;
    $w['home'] = 'https://example.com/team';
    $ok(Rules::pagesOf($w['posts'][30]) === ['https://example.com/team/shop/shoes/red-shoes/*', 'https://example.com/team/shop/boots/red-shoes/*'], '…a site of a network in a folder: under its folder');
    $w['multisite'] = false;
    $w['home'] = 'https://blog.example.com';
    array_pop($w['post_terms'][30]['product_cat']);
    $ok(Rules::pagesOf($w['posts'][30]) === ['/shop/shoes/red-shoes/*'], '…in one category: its page');
    // In Shoes and in Shoes > Red shoes, a category with the product's own slug: under Shoes alone it would be that whole category.
    $w['terms'][9] = new \WP_Term(['term_id' => 9, 'taxonomy' => 'product_cat', 'slug' => 'red-shoes', 'parent' => 4]);
    $w['post_terms'][30]['product_cat'] = [$w['terms'][4], $w['terms'][9]];
    $ok(Rules::pagesOf($w['posts'][30]) === ['/shop/shoes/red-shoes/red-shoes/*'], '…in a category and in the one above it: under the deepest alone, as WooCommerce has it, not every product of a category with its slug');
    $w['terms'][10] = new \WP_Term(['term_id' => 10, 'taxonomy' => 'product_cat', 'slug' => 'sale', 'parent' => 8]);
    $w['post_terms'][30]['product_cat'][] = $w['terms'][10];
    $ok(Rules::pagesOf($w['posts'][30]) === ['/shop/shoes/red-shoes/red-shoes/*', '/shop/boots/sale/red-shoes/*'], '…and in another as deep: under both');
    unset($w['terms'][9], $w['terms'][10]);
    $w['post_terms'][30]['product_cat'] = [$w['terms'][4], $w['terms'][8]];
    unset($w['product_base']);
    $asked = 0;
    $w['filters']['wc_product_post_type_link_product_cat'] = [function ($term) use (&$asked) { $asked++; return $term; }];
    $ok(Rules::pagesOf($w['posts'][30]) === ['/product/red-shoes/*'] && Rules::pagesOf($w['posts'][10]) === ['/hello-world/*'] && $asked === 0, '…no category in the address, or a post: its page');
    unset($w['filters']['wc_product_post_type_link_product_cat'], $w['terms'][8]);
    array_pop($w['post_terms'][30]['product_cat']);
    $w['category_base'] = '/';
    $w['links'] = [10 => '/news/tech/hello-world/'];
    $w['terms'][6] = new \WP_Term(['term_id' => 6, 'taxonomy' => 'category', 'slug' => 'events']);
    $w['post_terms'][10]['category'][] = $w['terms'][6];
    $ok($has(Rules::forPost($w['posts'][10]), ['/news/', '/news/page/*', '/news/tech/', '/news/tech/feed/*', '/events/', '/events/page/*', '/tag/php/*'], ['/news/*', '/news/tech/*', '/events/*']), 'posts under their category: each category\'s own pages, its parent\'s, and those of a category not in the address');
    array_pop($w['post_terms'][10]['category']);
    unset($w['category_base'], $w['terms'][6]);
    // Unpublished, a post has lost its address: the old one says it.
    $w['links'] = [10 => '/?p=10'];
    $w['meta'][10]['_cipi_cache_old_link'] = home_url('/2026/11/27/hello-world/');
    $ok($has(Rules::forPost($w['posts'][10]), ['/2026/11/27/hello-world/*', '/2026/'], ['/2026/*']), 'a post unpublished: told by its old address');
    unset($w['meta'][10], $w['links']);

    $w['options'] = ['show_on_front' => 'page', 'page_for_posts' => 20, 'permalink_structure' => '/about/%postname%/'];
    $ok($has(Rules::listings(), ['/about/', '/about/page/*', '/about/feed/*'], ['/about/*']), 'posts under the blog page (/blog/%postname%/): its own pages, not every post');
    $GLOBALS['wp_rewrite'] = (object) ['pagination_base' => 'pagina', 'feed_base' => 'feed', 'endpoints' => [[8191, 'amp', 'amp'], [4096, 'orders', 'orders']]];
    $ok($has(Rules::listings(), ['/about/pagina/*', '/about/amp/*'], ['/about/page/*', '/about/orders/*']), '…with the site\'s own word for a page, and what a plugin adds to every archive, not to pages only');
    unset($GLOBALS['wp_rewrite']);
    $w['links'] = [20 => '/about'];
    $w['options']['permalink_structure'] = '/about/%postname%';
    $ok($has(Rules::listings(), ['/about', '/about/page/*', '/about/feed', '/about/feed/*'], ['/about*', '/about/*']), '…and without a slash at the end');
    unset($w['links']);
    $ok($has(Rules::forTerm($w['terms'][3]), ['/about/*'], []), '…a term edited or deleted: the posts too, which show its name');
    $w['options']['permalink_structure'] = '/%postname%/';
    $ok(in_array('/about/*', Rules::listings(), true), 'posts elsewhere: the blog page with everything under it, as before');
    $w['options'] = ['show_on_front' => 'posts', 'page_for_posts' => 0];

    // The maps an SEO plugin's index sends to: /sitemap* does not reach them.
    $maps = function (array $pages): array {
        $maps = array_values(array_filter($pages, fn ($p) => ! str_ends_with($p, '/wp-sitemap*') && ! str_ends_with($p, '/sitemap*') && preg_match('#sitemap|\.xml#', $p)));
        sort($maps);

        return $maps;
    };
    $ok($maps(Rules::forPost($w['posts'][10])) === [] && $maps(Rules::forTerm($w['terms'][3])) === [], 'without an SEO plugin: /wp-sitemap* and /sitemap*, as before');
    foreach (['WPSEO_VERSION' => 'Yoast SEO', 'SEOPRESS_VERSION' => 'SEOPress', 'AIOSEO_VERSION' => 'All in One SEO'] as $constant => $name) {
        $w['defined'] = [$constant];
        $ok($has($maps(Rules::forPost($w['posts'][10])), ['/post-sitemap*', '/category-sitemap*', '/post_tag-sitemap*', '/author-sitemap*'], ['/page-sitemap*', $constant === 'SEOPRESS_VERSION' ? '' : '/author.xml*']), "{$name}, a post: the maps of its type, its public taxonomies, the authors; no other type's");
        $ok($maps(Rules::forTerm($w['terms'][3])) === ['/post-sitemap*', '/post_tag-sitemap*'], "{$name}, a term: the map of its taxonomy, and of the posts that can have it in their address");
    }
    $w['defined'] = ['WPSEO_VERSION'];
    $ok($maps(Rules::forPost($w['posts'][30])) === ['/product-sitemap*', '/product_cat-sitemap*'], 'a product: no map for a taxonomy WooCommerce keeps to itself, nor for the authors its type does not have');
    $ok($maps(Rules::forTerm(new \WP_Term(['term_id' => 8, 'taxonomy' => 'genre', 'slug' => 'jazz']))) === ['/genre-sitemap*', '/portfolio-sitemap*'], 'a term of two types: not the map of a type with no pages on the site');
    $w['home'] = 'https://blog.example.com/site';
    $ok($maps(Rules::forPost($w['posts'][30])) === ['/site/product-sitemap*', '/site/product_cat-sitemap*'], 'a site in a folder: its maps are there');
    $w['multisite'] = true;
    $ok($maps(Rules::forPost($w['posts'][30])) === ['https://blog.example.com/site/product-sitemap*', 'https://blog.example.com/site/product_cat-sitemap*'], '…and on a multisite they are that site\'s');
    $w['multisite'] = false;
    $w['home'] = 'https://blog.example.com';
    $w['defined'] = ['SEOPRESS_VERSION'];
    $ok(in_array('/author.xml*', Rules::forPost($w['posts'][10]), true) && $maps(Rules::forPost($w['posts'][30])) === ['/product-sitemap*', '/product_cat-sitemap*'], 'SEOPress: /author.xml too, where the type has authors; a prefix, which Cipi does not warm');
    $w['defined'] = ['AIOSEO_VERSION'];
    $ok($maps(Rules::forPost($w['posts'][30])) === ['/addl-sitemap*', '/date-sitemap*', '/post-archive-sitemap*', '/product-sitemap*', '/product_cat-sitemap*'], 'All in One SEO: its maps of the home page, the dates and the archives too');
    $w['defined'] = ['RANK_MATH_VERSION'];
    $ok($maps(Rules::forPost($w['posts'][10])) === [], 'Rank Math: nothing more, its maps are never in the cache');
    unset($w['defined']);

    $w['filters']['cipi_cache_post_pages'][] = fn (array $p, $post) => array_merge($p, ['/landing/']);
    $ok(in_array('/landing/', Rules::forPost($w['posts'][10]), true), 'cipi_cache_post_pages adds pages');
    $w['filters'] = [];

    // What the two filters add, on a multisite: a bare path would be that path on every site.
    $filters = [
        'cipi_cache_post_pages' => fn (): array => Rules::forPost($w['posts'][10]),
        'cipi_cache_term_pages' => fn (): array => Rules::forTerm($w['terms'][3]),
    ];
    foreach ($filters as $filter => $pagesOf) {
        $added = function (array $more) use ($filter, $pagesOf, &$w): array {
            $w['filters'] = [];
            $w['notices'] = [];
            $own = $pagesOf();
            $w['filters'][$filter][] = fn (array $pages): array => array_merge($pages, $more);
            $all = $pagesOf();
            $w['filters'] = [];

            return [array_slice($all, 0, count($own)) === $own, array_slice($all, count($own))];
        };
        $urls = ['https://shop.example.com/x/', 'http://BLOG.example.com/y/'];
        $ok($added(['/calendar/*', '/a b/', ...$urls]) === [true, ['/calendar/*', '/a b/', ...$urls]] && $w['notices'] === [], "{$filter}, a single site: what it adds goes as it is");
        $w['multisite'] = true;
        $ok($added(['/calendar/*', ' /a b/?x=1']) === [true, ['https://blog.example.com/calendar/*', 'https://blog.example.com/a%20b/']] && $w['notices'] === [], '…on a multisite, a path is this site\'s, and the plugin\'s own pages are the same');
        $ok($added($urls) === [true, $urls] && $w['notices'] === [], '…a whole URL goes as it is, one of another site too');
        $w['home'] = 'https://example.com/team';
        $ok($added(['/calendar/*', '/*', '/teams/', '/team/calendar/*', home_url('/x/'), 'https://example.com/']) === [true, ['https://example.com/team/calendar/*', 'https://example.com/team/x/', 'https://example.com/']], '…a site in a folder: a path outside it is left out, the main site\'s URL is not');
        $ok(count($w['notices']) === 3 && str_starts_with($w['notices'][0], 'Not a page of this site: /calendar/*.') && str_contains($w['notices'][0], $filter), '…and a notice says which, and which filter added it');
        $added(['/calendar/*', '/calendar/x/', '/calendar/*']);
        $ok(count($w['notices']) === 1 && str_contains($w['notices'][0], ': /calendar/x/.'), '…once in a request: the same page again is not said again, another one is');
        $w['home'] = 'https://example.com/shop';
        $added(['/calendar/*']);
        $ok(count($w['notices']) === 1 && str_contains($w['notices'][0], 'https://example.com/shop/'), '…and the same page is, when it is left out on another site');
        $w['home'] = 'https://example.com';
        $ok($added(['/team/x/']) === [true, ['https://example.com/team/x/']] && $w['notices'] === [], '…the main site: every path is under it, a folder of another site too');
        $w['filters'][$filter][] = fn (array $pages): array => array_merge($pages, ['/*']);
        $ok($pagesOf() === ['https://example.com/*'], '…/* is every page of this site, not of the network');
        $w['filters'] = [];
        $w['home'] = 'https://blog.example.com';
        $w['multisite'] = false;
    }

    $w['multisite'] = true;
    $ok(Rules::forPost($w['posts'][10])[0] === 'https://blog.example.com/hello-world/*' && Rules::path('https://blog.example.com/x/') === 'https://blog.example.com/x/', 'multisite: whole URLs, so another site of the app is not purged');
    $ok(Rules::under('https://blog.example.com/') === ['https://blog.example.com/'], 'multisite: its home page is exact too');
    $w['home'] = 'https://example.com/team';
    $w['links'] = [10 => '/2026/11/27/hello-world/'];
    $ok(Rules::under('https://example.com/team/') === ['https://example.com/team/'] && $has(Rules::forPost($w['posts'][10]), ['https://example.com/team/2026/', 'https://example.com/team/2026/page/*'], ['https://example.com/team/2026/*']), '…and of a site in a folder; its archives too');
    $ok($has(Rules::listings(), ['https://example.com/team/feed', 'https://example.com/team/feed/*', 'https://example.com/team/comments/feed'], ['https://example.com/feed']), '…and its feeds, with and without a last slash');
    $w['home'] = 'https://blog.example.com';
    unset($w['links']);
    $w['multisite'] = false;

    echo "--- pages as the helper takes them\n";
    $n = fn (string $p) => Purger::normalize($p);
    $ok($n('/hello/?utm_source=x#top') === '/hello/' && $n('  /a//b/ ') === '/a/b/' && $n('/news/*') === '/news/*' && $n('/news/**') === '/news/*', 'query strings and fragments go (the path purges those variants); doubled slashes and stars too');
    $ok($n('/caffè latte/') === '/caff%C3%A8%20latte/' && $n('/caff%C3%A8/') === '/caff%C3%A8/', 'what a browser encodes is encoded; what is encoded stays');
    $ok($n('HTTPS://Blog.Example.com/X/') === 'https://blog.example.com/X/' && $n('https://blog.example.com') === 'https://blog.example.com/', 'a URL: scheme and host in lower case, the path as it is');
    $ok($n('') === null && $n('hello') === null && $n('https://bad_host/x') === null && $n('/' . str_repeat('a', 2100)) === null, 'not a page: empty, no leading /, a bad host, too long');
    $ok(Purger::normalize("/x'; rm -rf \$(id) /") === "/x%27;%20rm%20-rf%20%24%28id%29%20/", 'quotes, spaces, $( ) become what a browser would send (a ; is a path character); and no shell reads them anyway');

    echo "--- one call to Cipi, at the end of the request\n";
    $ran = [];
    $runner = function (array $argv) use (&$ran): array { $ran[] = $argv; return [0, count($argv) === 4 ? "Page cache of 'blog' emptied — 7 page(s)" : "Page cache of 'blog': 7 file(s) purged for " . (count($argv) - 4) . ' page(s)']; };
    $purger = new Purger('blog', $runner);
    $settings = new Settings();
    $w['actions'] = [];
    (new Hooks($purger, $settings))->register();

    do_action('transition_post_status', 'publish', 'publish', $w['posts'][10]);
    do_action('post_updated', 10, $w['posts'][10], $w['posts'][10]);
    $ok($ran === [], 'nothing runs while the request is going on');
    do_action('shutdown');
    $ok(count($ran) === 1 && array_slice($ran[0], 0, 4) === ['sudo', '-n', '/usr/local/bin/cipi-cache-clear', 'blog'] && in_array('/hello-world/*', $ran[0], true), 'at shutdown: one sudo -n call, the app, then the pages');
    $ok(count($ran[0]) === count(array_unique($ran[0])), 'each page once, though two hooks named it');
    $log = $settings->log();
    $ok($log[0]['ok'] === true && $log[0]['count'] === count($ran[0]) - 4 && $log[0]['reasons'] === [['post_updated', 'post', 'hello-world']], 'the purge is in the log, with why: a code, once though two hooks gave it');
    $ok(Reason::labels($log[0]['reasons']) === 'Updated: Post “hello-world”', 'why is put into words when shown, with the name of the post type');

    $ran = [];
    do_action('transition_post_status', 'draft', 'draft', $w['posts'][11]);
    do_action('transition_post_status', 'publish', 'publish', $w['posts'][41]);
    do_action('transition_post_status', 'publish', 'publish', $w['posts'][40]);
    do_action('shutdown');
    $ok($ran === [], 'a draft, a revision, a type that is not public: nothing to purge, nothing runs');

    $ran = [];
    do_action('transition_post_status', 'draft', 'publish', $w['posts'][10]);
    do_action('shutdown');
    $ok(count($ran) === 1 && in_array('/hello-world/*', $ran[0], true), 'unpublished: its page and its listings go');

    // A change of slug: the old address is purged too.
    $ran = [];
    do_action('pre_post_update', 10);
    $w['posts'][10]->post_name = 'hello-again';
    do_action('post_updated', 10, $w['posts'][10], $w['posts'][10]);
    do_action('shutdown');
    $ok(in_array('/hello-world/*', $ran[0], true) && in_array('/hello-again/*', $ran[0], true) && ! isset($w['meta'][10]['_cipi_cache_old_link']), 'a new slug: the old address and the new one, and the note of the old one is gone');
    $w['posts'][10]->post_name = 'hello-world';

    // Quick Edit, the classic editor, wp_update_post(): the terms, the author and the date are saved before transition_post_status.
    $ran = [];
    $before = clone $w['posts'][10];
    $w['terms'][5] = new \WP_Term(['term_id' => 5, 'taxonomy' => 'category', 'slug' => 'events']);
    do_action('pre_post_update', 10);
    $w['post_terms'][10]['category'] = [$w['terms'][5]];
    $w['posts'][10]->post_author = 2;
    $w['posts'][10]->post_date = '2025-03-01 10:00:00';
    do_action('transition_post_status', 'publish', 'publish', $w['posts'][10]);
    do_action('post_updated', 10, $w['posts'][10], $before);
    do_action('shutdown');
    $ok(in_array('/category/news/*', $ran[0], true) && in_array('/category/events/*', $ran[0], true), 'another category in Quick Edit: the archive of the old one and of the new one');
    $ok(in_array('/author/andrea/*', $ran[0], true) && in_array('/author/bea/*', $ran[0], true) && in_array('/2026/*', $ran[0], true) && in_array('/2025/*', $ran[0], true), 'another author and another year: both archives of each');
    $ok(count($ran) === 1 && count($ran[0]) === count(array_unique($ran[0])) && $settings->log()[0]['reasons'] === [['post_updated', 'post', 'hello-world']], '…in one call, each page once, one reason');
    $w['posts'][10] = $before;
    $w['post_terms'][10]['category'] = [$w['terms'][2]];
    unset($w['terms'][5]);
    $ran = [];
    do_action('pre_post_update', 11);
    do_action('pre_post_update', 40);
    do_action('pre_post_update', 41);
    do_action('shutdown');
    $ok($ran === [], 'before the update of a draft, a private type, a revision: nothing');

    // The same where posts live under their archives: the old month, though the year is the same.
    $ran = [];
    $w['links'] = [10 => '/2026/hello-world/'];
    do_action('pre_post_update', 10);
    $w['posts'][10]->post_date = '2026-03-01 10:00:00';
    do_action('post_updated', 10, $w['posts'][10], $w['posts'][10]);
    do_action('shutdown');
    $ok(in_array('/2026/11/*', $ran[0], true) && in_array('/2026/03/*', $ran[0], true) && in_array('/2026/', $ran[0], true) && ! in_array('/2026/*', $ran[0], true), 'another month, permalinks by year: the old month and the new one, not the year\'s other posts');
    $w['posts'][10]->post_date = '2026-11-27 10:00:00';
    unset($w['links']);

    // The block editor: the terms are saved after transition_post_status and post_updated.
    $ran = [];
    $before = clone $w['posts'][10];
    do_action('transition_post_status', 'publish', 'publish', $w['posts'][10]);
    do_action('post_updated', 10, $w['posts'][10], $before);
    $w['terms'][5] = new \WP_Term(['term_id' => 5, 'taxonomy' => 'category', 'slug' => 'events']);
    $w['post_terms'][10]['category'] = [$w['terms'][5]];
    do_action('wp_after_insert_post', 10, $w['posts'][10], true, $before);
    do_action('shutdown');
    $ok(in_array('/category/news/*', $ran[0], true) && in_array('/category/events/*', $ran[0], true) && count($ran[0]) === count(array_unique($ran[0])),
        'moved to another category in the block editor: the archive of the old one (tech, under news) and of the new one, each page once');
    $ok($settings->log()[0]['reasons'] === [['post_updated', 'post', 'hello-world']], '…one reason in the log');
    $w['post_terms'][10]['category'] = [$w['terms'][2]];

    $ran = [];
    $draft = new \WP_Post(['ID' => 12, 'post_name' => 'fresh', 'post_status' => 'draft']);
    $w['posts'][12] = $fresh = new \WP_Post(['ID' => 12, 'post_name' => 'fresh']);
    do_action('transition_post_status', 'publish', 'draft', $fresh);
    $w['post_terms'][12] = ['category' => [$w['terms'][5]]];
    do_action('wp_after_insert_post', 12, $fresh, true, $draft);
    do_action('shutdown');
    $ok(in_array('/category/events/*', $ran[0], true) && $settings->log()[0]['reasons'] === [['post_published', 'post', 'fresh']],
        'published in the block editor with its category in the same request: that category\'s archive too');

    $ran = [];
    do_action('wp_after_insert_post', 11, $w['posts'][11], true, $w['posts'][11]);
    do_action('wp_after_insert_post', 41, $w['posts'][41], true, null);
    do_action('shutdown');
    $ok($ran === [], 'a draft or a revision saved: still nothing');
    unset($w['posts'][12], $w['post_terms'][12], $w['terms'][5]);

    // The terms set alone: WooCommerce's REST API, an import, wp_set_post_terms(), `wp post term`.
    $w['terms'][5] = new \WP_Term(['term_id' => 5, 'taxonomy' => 'category', 'slug' => 'events']);
    $w['terms'][6] = new \WP_Term(['term_id' => 6, 'taxonomy' => 'category', 'slug' => 'music']);
    $its = $w['post_terms'][10];
    // What the plugin asks Cipi for after $change, as paths, sorted.
    $asked = function (callable $change) use (&$ran): array {
        $ran = [];
        $change();
        do_action('shutdown');
        $all = $ran === [] ? [] : array_slice($ran[0], 4);
        sort($all);

        return $all;
    };
    $all = $asked(fn () => wp_set_object_terms(10, [5], 'category'));
    $ok(count($ran) === 1 && in_array('/category/news/*', $all, true) && in_array('/category/events/*', $all, true) && in_array('/hello-world/*', $all, true) && in_array('/', $all, true) && count($all) === count(array_unique($all)),
        'its category set alone: the post, the archive it leaves (and its parent\'s), the one it joins, each page once');
    $ok($settings->log()[0]['reasons'] === [['post_terms', 'post', 'hello-world']], '…the log: its terms changed, once');
    $all = $asked(fn () => wp_remove_object_terms(10, [5], 'category'));
    $ok(in_array('/category/events/*', $all, true) && in_array('/hello-world/*', $all, true), 'its last term taken alone (`wp post term remove`): the post and the archive it leaves');
    $w['post_terms'][10]['category'] = [$w['terms'][2]];
    $all = $asked(function (): void {
        do_action('add_term_relationship', '10', '5', 'category');
        do_action('delete_term_relationships', '10', '2', 'category');
    });
    $ok(in_array('/category/events/*', $all, true), 'ids as strings, one id for a list: taken as WordPress means them');
    $ok($asked(fn () => wp_set_object_terms(10, [2], 'category')) === [], 'the same terms set again: nothing');
    $all = $asked(function () use ($purger): void {
        wp_set_object_terms(10, [5], 'category');
        $purger->flush();
        $purger->add('/other/');
        wp_set_object_terms(10, [6], 'category');
    });
    $ok(in_array('/other/', $all, true) && in_array('/hello-world/*', $all, true) && in_array('/category/events/*', $all, true) && in_array('/category/music/*', $all, true),
        'purged meanwhile (a button, WP-CLI) and another page asked for, then another term: the post and every archive it left or joined, at the end');
    $w['post_terms'][10]['category'] = [$w['terms'][2]];

    $counted = 0;
    $w['filters']['cipi_cache_post_pages'][] = function (array $pages) use (&$counted): array { $counted++; return $pages; };
    $asked(function (): void {
        wp_set_object_terms(10, [5], 'category');
        wp_set_object_terms(10, [6], 'category');
        wp_set_object_terms(10, [], 'post_tag');
    });
    $ok($counted === 1, 'several changes of a post\'s terms: its pages are worked out once');
    $counted = 0;
    $asked(function () use ($purger): void {
        $purger->everything();
        wp_set_object_terms(10, [2], 'category');
    });
    $ok($counted === 0, 'every page purged already: nothing more is worked out');
    array_pop($w['filters']['cipi_cache_post_pages']);
    $w['post_terms'][10] = $its;

    $ok($asked(function (): void {
        do_action('add_term_relationship', 11, 5, 'category');
        do_action('add_term_relationship', 40, 5, 'category');
        do_action('add_term_relationship', 10, 9, 'post_format');
        do_action('add_term_relationship', 10, 7, 'link_category');
        do_action('add_term_relationship', 30, 5, 'category');
    }) === [], 'a draft, a private type, a taxonomy that is not public here, an id of another kind of object, a taxonomy the type does not have: nothing');

    // Which taxonomies have archives: the plugin's own rule, not only `public`.
    $w['terms'][8] = new \WP_Term(['term_id' => 8, 'taxonomy' => 'genre', 'slug' => 'jazz']);
    $w['posts'][60] = new \WP_Post(['ID' => 60, 'post_type' => 'portfolio', 'post_name' => 'poster']);
    $all = $asked(fn () => wp_set_object_terms(60, [8], 'genre'));
    $ok(in_array('/genre/jazz/*', $all, true) && in_array('/portfolio/poster/*', $all, true), 'a taxonomy that is not public but queryable from the site (genre): purged');
    $w['filters']['cipi_cache_taxonomy_public'] = [fn (bool $public, string $tax): bool => $tax !== 'category' && $public];
    $ok($asked(fn () => wp_set_object_terms(10, [5], 'category')) === [], 'a taxonomy the site left out (cipi_cache_taxonomy_public): nothing');
    unset($w['filters']['cipi_cache_taxonomy_public'], $w['posts'][60], $w['post_terms'][60], $w['terms'][8]);
    $w['post_terms'][10]['category'] = [$w['terms'][2]];

    // An ordinary save sets the terms too. What it purges, and the log, are what they were with the save's own events.
    $publish = function (array $ids, ?string $link = null) use (&$w): void {
        $w['posts'][13] = $new = new \WP_Post(['ID' => 13, 'post_name' => 'brand-new']);
        $w['links'][13] = $link ?? '/brand-new/';
        wp_set_object_terms(13, $ids, 'category');
        do_action('transition_post_status', 'publish', 'new', $new);
        do_action('wp_after_insert_post', 13, $new, false, null);
    };
    $blog = [$w['options'], $w['posts'][51] = new \WP_Post(['ID' => 51, 'post_type' => 'page', 'post_name' => 'blog'])];
    $w['options'] = ['show_on_front' => 'page', 'page_for_posts' => 51, 'permalink_structure' => '/blog/%postname%/'] + $w['options'];
    $all = $asked(fn () => $publish([5], '/blog/brand-new/'));
    $ok(in_array('/blog/brand-new/*', $all, true) && in_array('/category/events/*', $all, true) && in_array('/blog/', $all, true) && ! in_array('/blog/*', $all, true),
        'published in a category, posts under the blog page (/blog/%postname%/): not the other posts');
    $ok($settings->log()[0]['reasons'] === [['post_published', 'post', 'brand-new']], '…the log says it was published, not that its terms changed');
    unset($w['post_terms'][13]);
    $w['links'][10] = '/blog/hello-world/';
    $all = $asked(fn () => wp_set_object_terms(10, [5], 'category'));
    $ok(in_array('/category/news/*', $all, true) && in_array('/category/events/*', $all, true) && ! in_array('/blog/*', $all, true), 'a category set alone, posts under the blog page: not the other posts');
    $w['options'] = $blog[0];
    $w['post_terms'][10]['category'] = [$w['terms'][2]];

    // The category in the address of its posts.
    $w['links'][10] = '/%category%/hello-world/';
    $all = $asked(fn () => wp_set_object_terms(10, [5], 'category'));
    $ok(in_array('/tech/hello-world/*', $all, true) && in_array('/events/hello-world/*', $all, true), 'its category is in its address (/%category%/%postname%/): the old address and the new one');
    $ok(! preg_grep('#^/uncategorized/#', $asked(fn () => $publish([5], '/%category%/brand-new/'))), 'a new post: not the address it would have had without its category');
    unset($w['post_terms'][13], $w['posts'][13], $w['links'][13], $w['posts'][51]);
    $w['category_base'] = '/c/';
    $w['links'][10] = '/c/%category%/hello-world/';
    $all = $asked(fn () => wp_set_object_terms(10, [6], 'category'));
    $ok(in_array('/c/events/', $all, true) && in_array('/c/events/page/*', $all, true) && in_array('/c/music/', $all, true) && in_array('/c/events/hello-world/*', $all, true) && in_array('/c/music/hello-world/*', $all, true)
        && ! in_array('/c/events/*', $all, true) && ! in_array('/c/music/*', $all, true), 'posts under the archive of their category (/c/%category%/): the two archives and the post, not the other posts');
    $all = $asked(fn () => wp_remove_object_terms(10, [6], 'category'));
    $ok(in_array('/c/music/', $all, true) && in_array('/c/music/hello-world/*', $all, true) && ! in_array('/c/music/*', $all, true), '…its last category taken: its old address is what says that posts are under that archive');
    unset($w['category_base']);
    $w['links'][10] = '/hello-world/';

    // A product in two categories: what it leaves is its page under each, not the one address this request gives it.
    $w['product_base'] = '/shop/%product_cat%';
    $w['terms'][9] = new \WP_Term(['term_id' => 9, 'taxonomy' => 'product_cat', 'slug' => 'boots']);
    $w['post_terms'][30]['product_cat'] = [$w['terms'][4], $w['terms'][9]];
    $all = $asked(fn () => wp_remove_object_terms(30, [9], 'product_cat'));
    $ok(in_array('/shop/shoes/red-shoes/*', $all, true) && in_array('/shop/boots/red-shoes/*', $all, true), 'a product in two categories loses the one its address does not show here: its page under it too');
    $w['post_terms'][30]['product_cat'] = [$w['terms'][4]];
    $all = $asked(function () use (&$w): void {
        wp_set_object_terms(30, [9], 'product_cat');
        do_action('transition_post_status', 'publish', 'draft', $w['posts'][30]);
    });
    $ok(in_array('/shop/boots/red-shoes/*', $all, true) && ! in_array('/shop/shoes/red-shoes/*', $all, true), '…a new product: not the address it would have had before');
    $w['post_terms'][30]['product_cat'] = [$w['terms'][4]];
    unset($w['product_base'], $w['terms'][9]);

    // The terms alone, then a save or a deletion in the same request: what they left goes with it.
    $w['post_terms'][10]['category'] = [$w['terms'][5]];
    $post = $w['posts'][10];
    $all = $asked(function (): void {
        wp_set_object_terms(10, [6], 'category');
        do_action('before_delete_post', 10);
        wp_remove_object_terms(10, [6], 'category');
        unset($GLOBALS['wp']['posts'][10]);
    });
    $w['posts'][10] = $post;
    $ok(in_array('/category/events/*', $all, true) && in_array('/category/music/*', $all, true) && $settings->log()[0]['reasons'] === [['post_removed', 'post', 'hello-world']],
        'its terms set alone, then the post deleted: the archive it had left too');
    unset($w['links']);

    // Code of the site that throws: the terms are written, and the rest of the request is purged all the same.
    defined('WP_DEBUG') || define('WP_DEBUG', true);
    $phpLog = (string) tempnam(sys_get_temp_dir(), 'cipi');
    $phpLogWas = ini_set('error_log', $phpLog);
    $throws = function (string $hook, int $id, bool $now = true) use (&$w, &$throwing): void {
        $throwing = $now;
        $w['filters'][$hook][] = function ($value, $post) use ($id, &$throwing) {
            return $throwing && $post->ID === $id ? throw new \RuntimeException('private: /home/blog/secret') : $value;
        };
    };
    $w['posts'][14] = new \WP_Post(['ID' => 14, 'post_name' => 'another']);
    // A product saved, post 10 moved from events to music, post 14 given a tag.
    $three = function () use (&$w, &$throwing): void {
        $w['post_terms'][10]['category'] = [$w['terms'][5]];
        unset($w['post_terms'][14]);
        do_action('transition_post_status', 'publish', 'publish', $w['posts'][30]);
        wp_set_object_terms(10, [6], 'category');
        wp_set_object_terms(14, [3], 'post_tag');
        $throwing = true;
    };
    $throws('cipi_cache_post_pages', 10);
    $all = $asked($three);
    $ok(count($ran) === 1 && in_array('/product/red-shoes/*', $all, true) && in_array('/another/*', $all, true), 'a filter of the site throws for a post (cipi_cache_post_pages): the other posts of the request are purged');
    $ok(array_diff(['/hello-world/*', '/category/events/', '/category/events/page/*', '/category/music/', '/'], $all) === [],
        '…and of that post its address, the archive it leaves, the one it joins, the listings');
    $said = (string) file_get_contents($phpLog);
    $ok(substr_count($said, 'Cipi Cache:') === 1 && str_contains($said, 'of post 10 could be worked out: RuntimeException in run.php, line ') && ! str_contains($said, 'private') && ! str_contains($said, 'hello-world') && ! str_contains($said, __DIR__),
        '…and PHP\'s log says which post and what threw, with WP_DEBUG: not its message, no address, no path');
    array_pop($w['filters']['cipi_cache_post_pages']);

    $throws('post_link', 10, false);
    $all = $asked($three);
    $ok(in_array('/product/red-shoes/*', $all, true) && in_array('/another/*', $all, true) && in_array('/hello-world/*', $all, true), 'the address of a post throws at the end of the request (post_link): the address it had is purged');
    $all = $asked($three); // it throws from the start
    $ok($w['post_terms'][10]['category'] === [$w['terms'][6]] && in_array('/product/red-shoes/*', $all, true) && in_array('/category/events/', $all, true) && in_array('/category/music/', $all, true) && ! in_array('/category/events/*', $all, true),
        '…and when the terms are set: they are set all the same, and both archives go, each with its own pages alone');
    array_pop($w['filters']['post_link']);

    // A save that throws goes on throwing, as it did. The archive the post left is not forgotten.
    $w['post_terms'][10]['category'] = [$w['terms'][5]];
    $throws('cipi_cache_post_pages', 10);
    $threw = false;
    $all = $asked(function () use (&$w, &$threw): void {
        wp_set_object_terms(10, [6], 'category');
        try {
            do_action('transition_post_status', 'publish', 'publish', $w['posts'][10]);
        } catch (\RuntimeException) {
            $threw = true;
        }
    });
    $ok($threw && in_array('/category/events/', $all, true) && in_array('/hello-world/*', $all, true), 'a save that throws: the same exception as before, and the post is purged at the end of the request');
    array_pop($w['filters']['cipi_cache_post_pages']);

    // Past Purger::CLEAR_ABOVE posts, every page: not one call per post.
    $many = function () use (&$w, &$counted): void {
        foreach (range(1001, 1001 + Purger::CLEAR_ABOVE) as $id) {
            $w['posts'][$id] = new \WP_Post(['ID' => $id, 'post_name' => "p{$id}"]);
            wp_set_object_terms($id, [6], 'category');
        }
    };
    $counted = 0;
    $w['filters']['cipi_cache_post_pages'][] = function (array $pages) use (&$counted): array { $counted++; return $pages; };
    $ok($asked($many) === [] && count($ran) === 1 && $counted === 0, 'the terms of more than 1,500 posts at once (a category deleted): one clear, no page worked out');

    // A multisite: post 10 of site 2 is another post, and "every page" is every page of one site.
    $actions = $w['actions'];
    $w['multisite'] = true;
    $w['actions'] = [];
    $net = new Purger('blog', $runner, fn (): string => Rules::path(home_url('/')) . '*');
    (new Hooks($net, $settings))->register();
    foreach (range(1001, 1001 + Purger::CLEAR_ABOVE) as $id) {
        unset($w['post_terms'][$id]);
    }
    $w['post_terms'][10]['category'] = [$w['terms'][5]];
    $all = $asked(function () use (&$w): void {
        wp_set_object_terms(10, [6], 'category');
        switch_to_blog(2);
        $w['post_terms'][10]['category'] = [$w['terms'][5]];
        wp_set_object_terms(10, [6], 'category');
        restore_current_blog();
    });
    $ok(in_array('https://blog.example.com/hello-world/*', $all, true) && in_array('https://blog.example.com/two/hello-world/*', $all, true) && in_array('https://blog.example.com/two/category/events/*', $all, true)
        && home_url() === 'https://blog.example.com' && get_current_blog_id() === 1, 'on a multisite, the same post id on two sites (switch_to_blog): each on its own site, and back where it was');
    foreach (['post_link', 'cipi_cache_post_pages'] as $hook) {
        $w['post_terms'][10]['category'] = $w['post_terms'][14]['category'] = [$w['terms'][5]];
        $throws($hook, 10, false);
        $all = $asked(function () use (&$throwing): void {
            switch_to_blog(2);
            wp_set_object_terms(10, [6], 'category');
            restore_current_blog();
            wp_set_object_terms(14, [6], 'category');
            $throwing = true;
        });
        $ok(in_array('https://blog.example.com/two/hello-world/*', $all, true) && in_array('https://blog.example.com/two/category/events/', $all, true) && in_array('https://blog.example.com/another/*', $all, true)
            && home_url() === 'https://blog.example.com' && get_current_blog_id() === 1, "on a multisite, {$hook} throws for a post of another site: its address and its archives there, the posts of this one, and back where it was");
        array_pop($w['filters'][$hook]);
    }
    $throwing = false;
    add_action('switch_blog', function ($id) use (&$throwing): void { if ($throwing && $id === 2) { throw new \RuntimeException('no'); } });
    $all = $asked(function () use (&$w, &$throwing): void {
        do_action('transition_post_status', 'publish', 'publish', $w['posts'][30]);
        switch_to_blog(2);
        wp_set_object_terms(10, [5], 'category');
        restore_current_blog();
        $throwing = true;
    });
    $ok(in_array('https://blog.example.com/product/red-shoes/*', $all, true) && home_url() === 'https://blog.example.com', '…and when the move to the other site throws: what was queued goes, and back where it was');
    array_pop($w['actions']['switch_blog']);
    ini_set('error_log', (string) $phpLogWas);
    unlink($phpLog);
    unset($w['posts'][14], $w['post_terms'][14]);
    $w['post_terms'][10]['category'] = [$w['terms'][6]];
    $counted = 0;
    $looked = 0;
    $w['filters']['cipi_cache_post_type_public'] = [function (bool $public) use (&$looked): bool { $looked++; return $public; }];
    switch_to_blog(2);
    $all = $asked(function () use ($net, &$w): void {
        $net->everything();
        wp_set_object_terms(10, [5], 'category');
    });
    unset($w['filters']['cipi_cache_post_type_public']);
    $ok($all === ['https://blog.example.com/two/*'] && $counted === 0 && $looked === 0, 'on a multisite, every page of the site purged already: nothing more is worked out');
    $ran = [];
    $net->everything();
    restore_current_blog();
    wp_set_object_terms(10, [6], 'category');
    do_action('shutdown');
    $ok($counted === 1 && in_array('https://blog.example.com/hello-world/*', $ran[0], true), '…but every page of another site is not this one');
    switch_to_blog(2);
    $many();
    restore_current_blog();
    $ran = [];
    do_action('shutdown');
    $ok($counted === 1 && array_slice($ran[0], 4) === ['https://blog.example.com/two/*'], 'on a multisite, the terms of more than 1,500 posts of a site: that site whole, not the one the request ends on');
    switch_to_blog(2);
    $net->addMany(array_map(fn (int $i): string => "https://blog.example.com/two/x{$i}/", range(0, Purger::CLEAR_ABOVE)));
    $whole = $net->wantsSite();
    restore_current_blog();
    $ran = [];
    $elsewhere = $net->wantsSite();
    do_action('shutdown');
    $ok($whole && ! $elsewhere && array_slice($ran[0], 4) === ['https://blog.example.com/two/*'], 'more than 1,500 pages of a site: that site goes whole, from whichever site the request ends on');

    // With --except=: the main site of a network in sub-folders has /two/ under its prefix, and /two/ stays.
    $w['sites'] = array_map(fn (int $id, string $path): object => (object) ['blog_id' => $id, 'domain' => 'blog.example.com', 'path' => $path, 'archived' => 0, 'deleted' => 0, 'spam' => 0], [1, 2], ['/', '/two/']);
    $w['blog_id'] = 1;
    $w['home'] = 'https://blog.example.com';
    $sub = fn (): Purger => new Purger('blog', $runner, fn (): string => Rules::path(home_url('/')) . '*', fn (string $scope, int $max): array => Rules::sitesUnder($scope, get_current_blog_id(), $max));
    $mainCall = ['https://blog.example.com/*', '--except=https://blog.example.com/two/*'];

    $p = $sub();
    $p->everything();
    switch_to_blog(2);
    $child = $p->wantsSite();
    restore_current_blog();
    $ok(! $child, 'every page of the main site queued: a site under it stays in the cache, so its own pages are still worked out');

    $p = $sub();
    $told = [];
    $w['actions']['cipi_cache_purged'] = [function (array $pages) use (&$told): void { $told[] = $pages; }];
    $ran = [];
    $p->everything();
    $p->flush();
    unset($w['actions']['cipi_cache_purged']);
    $ok($told === [['https://blog.example.com/*']] && array_slice($ran[0], 4) === $mainCall, 'only the main site, but the others: cipi_cache_purged is fired');

    // Past CLEAR_ABOVE pages in one request, asked by wantsSite(): the main site's and one of /two/.
    $p = $sub();
    $p->addMany(array_map(fn (int $i): string => "https://blog.example.com/x{$i}/", range(0, Purger::CLEAR_ABOVE)));
    $p->add('https://blog.example.com/two/changed/');
    $whole = $p->wantsSite();
    $ran = [];
    $done = $p->flush();
    $sent = array_map(fn (array $call): array => array_slice($call, 4), $ran);
    $ok($whole && $done['ok'] && ($sent === [['https://blog.example.com/*']] || $sent === [$mainCall, ['https://blog.example.com/two/changed/']]), 'past 1,500 pages of the main site: no error, and the changed page of the other site is purged, one way or another');
    $ok($sent === [$mainCall, ['https://blog.example.com/two/changed/']], '…and the other sites stay');

    $p = $sub();
    $p->everything();
    $ok($p->wantsSite(), 'every page of the main site queued: nothing more of the main site is worked out');
    $w['sites'] = [];
    foreach (range(1001, 1001 + Purger::CLEAR_ABOVE) as $id) {
        unset($w['posts'][$id], $w['post_terms'][$id]);
    }
    unset($w['blog_id'], $w['blogs']);
    $w['multisite'] = false;
    $w['actions'] = $actions;
    array_pop($w['filters']['cipi_cache_post_pages']);
    $w['post_terms'][10] = $its;
    unset($w['terms'][5], $w['terms'][6]);

    $ran = [];
    do_action('wp_trash_post', 10);
    do_action('shutdown');
    $ok(count($ran) === 1 && in_array('/category/news/*', $ran[0], true) && in_array('/hello-world/*', $ran[0], true), 'trashed: purged from before it went');

    $ran = [];
    $w['product_base'] = '/shop/%product_cat%';
    $w['terms'][8] = new \WP_Term(['term_id' => 8, 'taxonomy' => 'product_cat', 'slug' => 'boots']);
    $w['post_terms'][30]['product_cat'][] = $w['terms'][8];
    do_action('wp_insert_comment', 4, (object) ['comment_post_ID' => 30, 'comment_approved' => '1']);
    do_action('shutdown');
    $ok($has($ran[0], ['/shop/shoes/red-shoes/*', '/shop/boots/red-shoes/*'], []), 'a review of a product in two categories, with its category in its address: its page under each');
    unset($w['product_base'], $w['terms'][8]);
    array_pop($w['post_terms'][30]['product_cat']);
    $ran = [];
    do_action('wp_insert_comment', 5, (object) ['comment_post_ID' => 10, 'comment_approved' => '1']);
    do_action('wp_insert_comment', 6, (object) ['comment_post_ID' => 10, 'comment_approved' => '0']);
    do_action('shutdown');
    $ok(count($ran) === 1 && array_slice($ran[0], 4) === ['/comments/feed', '/comments/feed/*', '/hello-world/*'], 'an approved comment: the post and the comments feed only, with and without its last slash; one waiting for moderation, nothing');

    // WordPress fires these with the comment as it was before (deleted) or as it is now (edited, trashed).
    foreach (['spam' => 'spam', '0' => 'waiting for moderation', 'trash' => 'in the trash', 'post-trashed' => 'of a post in the trash'] as $state => $what) {
        $state = (string) $state;
        $w['comments'][7] = $state;
        $ran = [];
        foreach (['edit_comment', 'trashed_comment', 'deleted_comment'] as $hook) {
            do_action($hook, 7);
        }
        do_action('transition_comment_status', 'delete', $state === '0' ? 'unapproved' : $state, (object) ['comment_post_ID' => 10]);
        do_action('shutdown');
        $ok($ran === [], "a comment {$what}, edited, trashed or deleted: nothing");
    }
    $w['comments'][7] = '1';
    foreach (['edit_comment' => 'edited', 'deleted_comment' => 'deleted'] as $hook => $what) {
        $ran = [];
        do_action($hook, 7);
        do_action('shutdown');
        $ok(in_array('/hello-world/*', $ran[0] ?? [], true), "an approved comment {$what}: its post");
    }
    // Deleted for good, with replies: WordPress moves them up a level, and the approved ones are on the page again.
    $deleted = function ($id, string $state) use (&$ran, &$w): array {
        $w['comments'][7] = $state;
        $ran = [];
        do_action('delete_comment', $id, get_comment(7));
        do_action('deleted_comment', 7, get_comment(7));
        do_action('transition_comment_status', 'delete', $state === '1' ? 'approved' : $state, get_comment(7));
        do_action('shutdown');

        return array_slice($ran[0] ?? [], 4);
    };
    foreach (['trash' => 'in the trash', 'spam' => 'that is spam', '0' => 'waiting for moderation'] as $state => $what) {
        $w['replies'][7] = ['1', '0'];
        $ok(in_array('/hello-world/*', $deleted('7', (string) $state), true), "a comment {$what}, deleted for good, with an approved reply: its post, for the reply is on the page again");
        $w['replies'][7] = ['0', 'spam', 'trash'];
        $ok($deleted('7', (string) $state) === [], '…with replies nobody sees: nothing');
    }
    $ok(in_array('/hello-world/*', $deleted('7', '1'), true), '…an approved one: its post, as before');
    $w['replies'][7] = ['1'];
    $ok($deleted(['7', '8'], 'spam') === [], '…deleted by a plugin that fires delete_comment with a list: no error');
    unset($w['replies']);

    // The block editor's notes, and the reactions to them, are approved comments no visitor sees.
    foreach (['note', 'reaction'] as $type) {
        $w['comments'][7] = '1';
        $w['comment_types'][7] = $type;
        $ran = [];
        foreach (['wp_insert_comment', 'edit_comment', 'delete_comment', 'deleted_comment', 'trashed_comment'] as $hook) {
            do_action($hook, 7, get_comment(7));
        }
        do_action('transition_comment_status', 'approved', 'unapproved', get_comment(7));
        do_action('transition_comment_status', 'trash', 'approved', get_comment(7));
        do_action('shutdown');
        $ok($ran === [], "a {$type} of the block editor, written, edited, resolved, trashed, deleted: nothing");
    }
    unset($w['comment_types']);

    foreach (['trash', 'spam', 'delete', 'unapproved'] as $to) {
        $w['comments'][7] = $to;
        $ran = [];
        do_action('transition_comment_status', $to, 'approved', (object) ['comment_post_ID' => 10]);
        do_action('shutdown');
        $ok(in_array('/hello-world/*', $ran[0] ?? [], true), "an approved comment that leaves the page ({$to}): its post");
    }
    unset($w['comments']);

    $ran = [];
    do_action('edited_term', 2, 2, 'category');
    do_action('shutdown');
    $ok(in_array('/category/news/*', $ran[0], true) && in_array('/', $ran[0], true), 'a term: itself, under its parent\'s prefix, and the listings');
    $ok($settings->log()[0]['reasons'] === [['term_edited', 'category', 'tech']], 'the log: the term was edited');

    $ran = [];
    do_action('edit_terms', 3, 'post_tag');
    $w['terms'][3]->slug = 'php-8';
    do_action('edited_term', 3, 3, 'post_tag');
    do_action('shutdown');
    $ok(in_array('/tag/php/*', $ran[0], true) && in_array('/tag/php-8/*', $ran[0], true) && $settings->log()[0]['reasons'] === [['term_edited', 'post_tag', 'php-8']], 'a term with a new slug: its old address and the new one, one reason');
    $w['terms'][3]->slug = 'php';

    $ran = [];
    do_action('pre_delete_term', 3, 'post_tag');
    do_action('shutdown');
    $ok(in_array('/tag/php/*', $ran[0], true) && $settings->log()[0]['reasons'] === [['term_deleted', 'post_tag', 'php']] && Reason::labels($settings->log()[0]['reasons']) === 'Deleted: Tag “php”', 'a term deleted: its pages, and the log says deleted — not edited');

    // A category in the address of its posts: /news/tech/hello-world/.
    $edit = function (int $id, string $taxonomy, callable $change) use (&$ran, &$w): array {
        $ran = [];
        do_action('edit_terms', $id, $taxonomy);
        $change($w['terms'][$id]);
        do_action('edited_term', $id, $id, $taxonomy);
        do_action('shutdown');

        return $ran[0];
    };
    $slug = fn (string $slug) => function (\WP_Term $t) use ($slug): void { $t->slug = $slug; };
    $w['options']['permalink_structure'] = '/%category%/%postname%/';
    $ok($has($edit(2, 'category', $slug('it')), ['/news/tech/*', '/news/it/*', '/category/news/*'], ['/news/*']), 'posts under their category, its slug changed: the posts at their old address, and at the new one');
    $ok($has($edit(1, 'category', $slug('events')), ['/news/*', '/events/*'], []), '…a parent category: with the posts of the categories under it');
    $ok($has($edit(2, 'category', function (\WP_Term $t): void { $t->parent = 0; }), ['/events/it/*', '/it/*'], ['/events/*']), '…moved under another parent, or under none');
    $w['terms'][2]->parent = 1;
    $w['terms'][2]->slug = 'tech';
    $w['terms'][1]->slug = 'news';
    $ok(! array_intersect(['/news/*', '/news/tech/*'], $edit(2, 'category', fn () => null)), '…only its name or description: not its posts');
    $ran = [];
    do_action('edited_term', 2, 2, 'category');
    do_action('shutdown');
    $ok(! in_array('/news/tech/*', $ran[0], true), '…edited, by code that does not say what it was before: not its posts');
    $ran = [];
    do_action('pre_delete_term', 2, 'category');
    do_action('shutdown');
    $ok($has($ran[0], ['/news/tech/*'], ['/news/*']), '…deleted: its posts, which move to another');
    // Deleted, with a category under it and posts of its own: all have a new address, where a redirect may have been kept.
    $delete = function (int $id, string $taxonomy, array $objects) use (&$ran, &$w): array {
        $ran = [];
        do_action('pre_delete_term', $id, $taxonomy);
        $gone = $w['terms'][$id];
        foreach ($w['terms'] as $t) {
            $t->parent = $t->parent === $id ? $gone->parent : $t->parent;
        }
        unset($w['terms'][$id]);
        do_action('delete_term', $id, $id, $taxonomy, $gone, $objects);
        do_action('shutdown');
        $w['terms'][$id] = $gone;
        ksort($w['terms']);

        return $ran[0];
    };
    $w['links'] = [10 => '/uncategorized/hello-world/', 12 => '/uncategorized/a-draft/'];
    $w['posts'][12] = new \WP_Post(['ID' => 12, 'post_type' => 'post', 'post_name' => 'a-draft', 'post_status' => 'draft']);
    $sent = $delete(1, 'category', ['10', '12', '999']);
    $ok($has($sent, ['/news/*', '/tech/*'], []), '…a parent category deleted: the posts of the one under it too, at the address they have now');
    $ok($has($sent, ['/uncategorized/hello-world/*'], ['/uncategorized/a-draft/*', '/uncategorized/*']), '…and its own posts that are published, one by one: not the others of the category they go to');
    $w['terms'][2]->parent = 1;
    $w['loaded'] = [];
    $ok(! in_array('/uncategorized/hello-world/*', $delete(2, 'category', []), true) && $w['loaded'] === [], '…with no posts: no post');
    $w['options']['permalink_structure'] = '/%postname%/';
    $ok(! array_intersect(['/tech/*', '/uncategorized/hello-world/*'], $delete(1, 'category', ['10'])), '…with no category in the address of posts: not its posts, which stay where they are');
    $w['terms'][2]->parent = 1;
    $w['options']['permalink_structure'] = '/%category%/%postname%/';
    unset($w['links'], $w['posts'][12]);
    $ok(Rules::postsUnder($w['terms'][3]) === [], '…a tag is not in their address');
    foreach (['/blog/%category%/%postname%/' => ['/blog/news/tech/*'], '/%category%/%postname%' => ['/news/tech/*'], '/%year%/%category%/%postname%/' => [], '/%postname%/' => [], '' => []] as $structure => $under) {
        $w['options']['permalink_structure'] = $structure;
        $ok(Rules::postsUnder($w['terms'][2]) === $under, '…permalinks ' . ($structure === '' ? 'plain' : $structure) . ': ' . ($under === [] ? 'no prefix' : $under[0]));
    }
    $w['options']['permalink_structure'] = '/blog/%category%/%postname%/';
    $ok($has($edit(2, 'category', function (\WP_Term $t): void { $t->parent = 0; }), ['/blog/news/tech/*', '/blog/tech/*'], ['/blog/*']), '…its parent changed: its own posts, not those of every category');
    $w['terms'][2]->parent = 1;
    $w['options']['permalink_structure'] = '/%category%/%postname%/';
    $w['multisite'] = true;
    $w['home'] = 'https://example.com/team';
    $ok(Rules::postsUnder($w['terms'][2]) === ['https://example.com/team/news/tech/*'], '…a site of a network in a folder: under its folder');
    $w['home'] = 'https://blog.example.com';
    $w['multisite'] = false;
    unset($w['options']['permalink_structure']);
    $ok($has($edit(4, 'product_cat', $slug('boots')), ['/product-category/shoes/*'], ['/shop/shoes/*']), 'products not under their category: its archive');
    $w['product_base'] = '/shop/%product_cat%';
    $ok($has($edit(4, 'product_cat', $slug('shoes')), ['/shop/boots/*', '/shop/shoes/*'], ['/shop/*']), 'products under their category (WooCommerce), its slug changed: the products too');
    // Product 30 is in Shoes and in Sale > Summer, one deeper: its address is /shop/sale/summer/red-shoes/, until one of them moves.
    $w['terms'][5] = new \WP_Term(['term_id' => 5, 'taxonomy' => 'product_cat', 'slug' => 'sale']);
    $w['terms'][6] = new \WP_Term(['term_id' => 6, 'taxonomy' => 'product_cat', 'slug' => 'summer', 'name' => 'Summer', 'parent' => 5]);
    $parent = fn (int $parent) => function (\WP_Term $t) use ($parent): void { $t->parent = $parent; };
    $ok($has($edit(6, 'product_cat', $parent(0)), ['/shop/*'], []), '…its parent changed: every product, as one in two categories may now be under the other (/shop/shoes/)');
    $w['terms'][6]->parent = 5;
    $ok($has($edit(6, 'product_cat', $slug('winter')), ['/shop/sale/summer/*', '/shop/sale/winter/*'], ['/shop/*']), '…the slug alone, which moves no product to another category: not every product');
    $ok(! preg_grep('~^/shop/.*\*$~', array_diff($edit(6, 'product_cat', fn () => null), ['/shop/page/*', '/shop/feed/*'])), '…its description: no product');
    // Of two categories as deep, WooCommerce takes the first by name.
    $ok($has($edit(6, 'product_cat', function (\WP_Term $t): void { $t->name = 'Winter'; }), ['/shop/*'], []), '…its name: every product, as one in two categories as deep may now be under the other');
    $ok($has($edit(6, 'product_cat', function (\WP_Term $t): void { $t->name = 'Autumn'; $t->slug = 'autumn'; }), ['/shop/*'], []), '…its name and its slug, a category renamed: every product');
    $w['loaded'] = [];
    $ok($has($delete(6, 'product_cat', ['30']), ['/shop/*'], []) && $w['loaded'] === [], '…deleted: every product, and none is loaded to know its address');
    $w['multisite'] = true;
    $w['home'] = 'https://example.com/team';
    $ok($has($edit(6, 'product_cat', $parent(0)), ['https://example.com/team/shop/*'], ['https://example.com/shop/*', 'https://example.com/team/*']), '…a site of a network in a folder: the products of that site');
    $w['multisite'] = false;
    $w['home'] = 'https://example.com/wp';
    $ok(Rules::productsUnder($w['terms'][6]) === ['/wp/shop/*'], '…WordPress in a folder: under its folder');
    $w['home'] = 'https://blog.example.com';
    foreach (['/product' => [], '/%author%/%product_cat%' => [], '/%product_cat%' => [], 'store/%product_cat%/' => ['/store/*']] as $base => $under) {
        $w['product_base'] = $base;
        $ok(Rules::productsUnder($w['terms'][6]) === $under, '…products at ' . $base . ': ' . ($under === [] ? 'no prefix for them all' : $under[0]));
    }
    $w['product_base'] = '/product';
    $w['terms'][6]->parent = 5;
    $ok(! preg_grep('~^/(product|shop)/\*$~', [...$edit(6, 'product_cat', $parent(0)), ...$delete(6, 'product_cat', ['30'])]), '…no category in their address: a new parent or a deletion moves no product');
    unset($w['product_base'], $w['terms'][5], $w['terms'][6]);
    // More posts than the plugin names in one request.
    $w['options']['permalink_structure'] = '/%category%/%postname%/';
    $many = range(5001, 5001 + Purger::CLEAR_ABOVE);
    foreach ($many as $id) {
        $w['posts'][$id] = new \WP_Post(['ID' => $id, 'post_type' => 'post', 'post_name' => "p$id", 'post_status' => 'publish']);
    }
    $w['loaded'] = [];
    $ok(count($delete(2, 'category', $many)) === 4 && $w['loaded'] === [], 'a category of more posts than the plugin names, deleted: every page, and the posts are not loaded');
    foreach ($many as $id) {
        $w['posts'][$id]->post_status = $id > 5002 ? 'draft' : 'publish';
    }
    $ok($has($delete(2, 'category', $many), ['/news/tech/*', '/p5001/*', '/p5002/*'], ['/p5003/*']) && $w['loaded'] === [5001, 5002], '…most of them drafts: the two published, and only they are loaded');
    foreach ($many as $id) {
        unset($w['posts'][$id]);
    }
    unset($w['options']['permalink_structure'], $w['loaded']);

    echo "--- which types and taxonomies have pages\n";
    $w['terms'][7] = new \WP_Term(['term_id' => 7, 'taxonomy' => 'genre', 'slug' => 'jazz']);
    $w['posts'][70] = new \WP_Post(['ID' => 70, 'post_type' => 'portfolio', 'post_name' => 'blue-note']);
    $w['posts'][71] = new \WP_Post(['ID' => 71, 'post_type' => 'shop_order', 'post_name' => 'order-71']);
    $w['posts'][72] = new \WP_Post(['ID' => 72, 'post_type' => 'listed', 'post_name' => 'listed-72']);
    $w['post_terms'][70] = ['genre' => [$w['terms'][7]]];

    $ran = [];
    do_action('transition_post_status', 'publish', 'draft', $w['posts'][70]);
    do_action('shutdown');
    $ok(count($ran) === 1 && in_array('/portfolio/blue-note/*', $ran[0], true) && in_array('/work/*', $ran[0], true), 'a type that is not public but publicly queryable: its page and its archive');
    $ok(in_array('/genre/jazz/*', $ran[0] ?? [], true), '…and the archive of its term, in a taxonomy that is not public but publicly queryable');

    $ran = [];
    do_action('edited_term', 7, 7, 'genre');
    do_action('shutdown');
    $ok(count($ran) === 1 && in_array('/genre/jazz/*', $ran[0], true), 'a term of a taxonomy that is not public but publicly queryable: its archive');

    $ran = [];
    do_action('edit_terms', 7, 'genre');
    $w['terms'][7]->slug = 'bebop';
    do_action('edited_term', 7, 7, 'genre');
    do_action('shutdown');
    $ok(count($ran) === 1 && in_array('/genre/jazz/*', $ran[0], true) && in_array('/genre/bebop/*', $ran[0], true), '…with a new slug: its old address too, as for a public taxonomy');
    $w['terms'][7]->slug = 'jazz';

    $ran = [];
    do_action('transition_post_status', 'publish', 'publish', $w['posts'][71]);
    do_action('shutdown');
    $ok($ran === [], 'neither public nor publicly queryable (an order): nothing');

    $ran = [];
    do_action('transition_post_status', 'publish', 'publish', $w['posts'][72]);
    do_action('shutdown');
    $ok(count($ran) === 1, 'public but not publicly queryable: purged as before (its posts are in the archives of its terms)');

    $ran = [];
    $w['posts'][73] = new \WP_Post(['ID' => 73, 'post_type' => 'woo_email', 'post_name' => 'customer-note']);
    do_action('transition_post_status', 'publish', 'publish', $w['posts'][73]);
    do_action('shutdown');
    $ok($ran === [], "WooCommerce's emails, queryable only for their preview: nothing");
    unset($w['posts'][73]);

    $ran = [];
    $w['filters']['cipi_cache_post_type_public'][] = fn (bool $public, string $type) => $type === 'portfolio' ? false : ($type === 'shop_order' ? true : $public);
    do_action('transition_post_status', 'publish', 'publish', $w['posts'][70]);
    do_action('shutdown');
    $ok($ran === [], 'cipi_cache_post_type_public: a type left out');
    do_action('transition_post_status', 'publish', 'publish', $w['posts'][71]);
    do_action('shutdown');
    $ok(count($ran) === 1 && in_array('/order-71/*', $ran[0], true), 'cipi_cache_post_type_public: a type let in');
    $w['filters'] = [];

    $ran = [];
    $w['filters']['cipi_cache_post_type_public'][] = fn (bool $public, string $type) => $type !== 'product' && $public;
    do_action('woocommerce_product_set_stock', 30);
    do_action('shutdown');
    $ok($ran === [], 'cipi_cache_post_type_public: products left out, their stock too');
    $w['filters'] = [];

    $ran = [];
    $w['filters']['cipi_cache_taxonomy_public'][] = fn (bool $public, string $tax) => $tax === 'genre' ? false : ($tax === 'post_format' ? true : $public);
    do_action('edited_term', 7, 7, 'genre');
    do_action('shutdown');
    $ok($ran === [] && ! in_array('/genre/jazz/*', Rules::forPost($w['posts'][70]), true), 'cipi_cache_taxonomy_public: a taxonomy left out, of a term and of a post');
    $ok(in_array('/type/post-format-aside/*', Rules::forPost($w['posts'][10]), true), 'cipi_cache_taxonomy_public: a taxonomy let in');
    $w['filters'] = [];
    unset($w['posts'][70], $w['posts'][71], $w['posts'][72], $w['post_terms'][70], $w['terms'][7]);

    // A post is on twenty pages and its reason comes with each: kept once, the others of the request have room.
    $ran = [];
    do_action('transition_post_status', 'publish', 'publish', $w['posts'][10]);
    do_action('edited_term', 2, 2, 'category');
    do_action('wp_insert_comment', 5, (object) ['comment_post_ID' => 10, 'comment_approved' => '1']);
    do_action('shutdown');
    $ok($settings->log()[0]['reasons'] === [['post_updated', 'post', 'hello-world'], ['term_edited', 'category', 'tech'], ['comment', 'hello-world']], 'each reason once in the log, and every one of the request');
    $many = new Purger('blog', $runner);
    for ($i = 0; $i < 30; $i++) {
        $many->add("/a{$i}/", 'thirty pages, one reason');
    }
    $many->everything('and the menu');
    $many->everything('and the menu');
    $ok($many->flush()['reasons'] === ['thirty pages, one reason', 'and the menu'], 'thirty pages with one reason do not push the next one out');

    $ran = [];
    do_action('wp_update_nav_menu', 3);
    do_action('transition_post_status', 'publish', 'publish', $w['posts'][10]);
    do_action('shutdown');
    $ok(count($ran) === 1 && count($ran[0]) === 4, 'a menu: every page — one call with no page, the posts of the same request inside it');

    $ran = [];
    do_action('updated_option', 'blogname');
    do_action('updated_option', 'widget_text');
    do_action('updated_option', 'theme_mods_twentytwentyfive');
    do_action('updated_option', '_transient_x');
    do_action('shutdown');
    $ok(count($ran) === 1 && count($ran[0]) === 4, 'the title, a widget, the theme\'s settings: every page; a transient: nothing');
    $ran = [];
    do_action('updated_option', '_transient_x');
    do_action('shutdown');
    $ok($ran === [], 'an option nobody sees changes nothing');

    // What is on every page, by group (Settings::SITE_WIDE): each purges every page unless the site turned it off.
    $fires = [
        'menus' => [['wp_update_nav_menu', 3], ['wp_delete_nav_menu', 3]],
        'widgets' => [['update_option_sidebars_widgets'], ['updated_option', 'sidebars_widgets'], ['updated_option', 'widget_text'], ['added_option', 'widget_text', [2 => ['text' => 'x'], '_multiwidget' => 1]], ['added_option', 'sidebars_widgets', ['sidebar-1' => ['text-2']]]],
        'theme' => [['switch_theme'], ['customize_save_after'], ['updated_option', 'theme_mods_twentytwentyfive'], ['added_option', 'theme_mods_twentytwentyfive', ['show_author' => false]], ['added_option', 'theme_mods_twentytwentyfive', ['custom_css_post_id' => 12]], ['save_post_custom_css']],
        'templates' => [['save_post_wp_template'], ['save_post_wp_template_part'], ['save_post_wp_global_styles'], ['save_post_wp_navigation', 70, new \WP_Post(['ID' => 70, 'post_type' => 'wp_navigation']), false], ...array_map(fn (string $type) => ["delete_post_{$type}", 70, new \WP_Post(['ID' => 70, 'post_type' => $type])], ['wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation']),
            ['elementor/core/files/clear_cache'], ['elementor/global_classes/update', 'frontend', []]],
        'settings' => [['updated_option', 'blogname'], ['updated_option', 'permalink_structure'], ['updated_option', 'posts_per_page'], ['updated_option', 'blog_public'], ['updated_option', 'site_logo'], ['updated_option', 'posts_per_rss'], ['updated_option', 'rss_use_excerpt'], ['added_option', 'site_logo', 7], ['added_option', 'WPLANG', 'it_IT']],
        'updates' => [['upgrader_process_complete'], ['upgrader_process_complete', null, ['action' => 'update', 'type' => 'plugin']], ['upgrader_process_complete', null, ['type' => 'core']]],
        'translations' => [['upgrader_process_complete', null, ['action' => 'update', 'type' => 'translation', 'bulk' => true]]],
        'plugins' => [['activated_plugin', 'seo/seo.php'], ['deactivated_plugin', 'seo/seo.php', false]],
    ];
    $w['options']['stylesheet'] = 'twentytwentyfive';
    $ok(array_keys($fires) === array_keys(Settings::SITE_WIDE), 'every group of the settings has its events here');
    $fired = function (array $event) use (&$ran): bool {
        $ran = [];
        do_action(...$event);
        do_action('shutdown');

        return count($ran) === 1 && count($ran[0]) === 4;
    };
    $on = 0;
    $off = 0;
    $others = 0;
    foreach ($fires as $group => $events) {
        $w['options'][Settings::OPTION] = ['enabled' => true, 'mode' => 'smart'];
        foreach ($events as $event) {
            $on += $fired($event) ? 0 : 1;
        }
        $w['options'][Settings::OPTION] = ['enabled' => true, 'mode' => 'smart', 'site_wide' => [$group => false]];
        foreach ($events as $event) {
            $off += $fired($event) ? 1 : 0;
        }
        foreach ($fires as $other => $theirs) {
            $others += $other === $group || $fired($theirs[0]) ? 0 : 1;
        }
    }
    $ok($on === 0, 'each of them purges every page, as it always did');
    $ok($off === 0, 'a group turned off: its events purge nothing');
    $ok($others === 0, '…and the other groups still purge every page');
    $w['options'][Settings::OPTION] = ['enabled' => true, 'mode' => 'smart', 'site_wide' => ['menus' => false, 'translations' => false]];
    $ran = [];
    do_action('wp_update_nav_menu', 3);
    do_action('transition_post_status', 'publish', 'publish', $w['posts'][10]);
    do_action('shutdown');
    $ok(count($ran) === 1 && in_array('/hello-world/*', $ran[0], true) && ! in_array('/*', $ran[0], true) && $settings->log()[0]['everything'] === false, 'menus off: a post saved in the same request still purges its pages, not every page');
    $ran = [];
    do_action('upgrader_process_complete', null, ['type' => 'translation']);
    do_action('upgrader_process_complete', null, ['type' => 'plugin']);
    do_action('shutdown');
    $ok(count($ran) === 1 && count($ran[0]) === 4 && Reason::labels($settings->log()[0]['reasons']) === 'WordPress, a plugin or a theme was updated', 'translations off: the update of the plugin they came with purges every page, and the log names it alone');
    $w['options'][Settings::OPTION] = ['enabled' => true, 'mode' => 'smart'];
    $ran = [];
    do_action('upgrader_process_complete', null, ['type' => 'translation']);
    do_action('shutdown');
    $ok(count($ran) === 1 && count($ran[0]) === 4 && Reason::labels($settings->log()[0]['reasons']) === 'Translations were updated', 'translations updated: every page, and the log says translations');
    $w['options'][Settings::OPTION] = ['enabled' => true, 'mode' => 'all', 'site_wide' => array_fill_keys(array_keys(Settings::SITE_WIDE), false)];
    $ran = [];
    do_action('transition_post_status', 'publish', 'publish', $w['posts'][10]);
    do_action('shutdown');
    $ok(count($ran) === 1 && count($ran[0]) === 4, '"every page on any change" is not one of the groups: with them all off, a saved post still purges every page');
    $ok(Hooks::optionGroup('widget_text') === 'widgets' && Hooks::optionGroup('sidebars_widgets') === 'widgets' && Hooks::optionGroup('theme_mods_x') === 'theme' && Hooks::optionGroup('blogname') === 'settings', 'an option\'s group: widgets, the theme, or the site\'s settings');
    $w['options'][Settings::OPTION] = ['enabled' => true, 'mode' => 'smart'];

    echo "--- an option added, or deleted\n";
    $quiet = function (array ...$events) use (&$ran): bool {
        $ran = [];
        foreach ($events as $event) {
            do_action(...$event);
        }
        do_action('shutdown');

        return $ran === [];
    };
    $ok($quiet(['added_option', 'widget_text', ['_multiwidget' => 1]], ['added_option', 'widget_text', []]), "a widget's option with no widget, which WordPress adds at a visitor's request: nothing");
    $ok($quiet(['added_option', 'theme_mods_twentytwentyfive', ['custom_css_post_id' => -1]], ['added_option', 'theme_mods_twentytwentyfive', [false]], ['added_option', 'theme_mods_twentytwentyfive', ['nav_menu_locations' => []]]), "the theme's, with nothing but \"no custom CSS\", as the first visit adds it: nothing");
    $ok($quiet(['added_option', 'theme_mods_other', ['color' => 'red']]), "another theme's: nothing");
    $ok($quiet(['added_option', 'sidebars_widgets', ['wp_inactive_widgets' => ['text-2'], 'sidebar-1' => [], 'array_version' => 3]], ['added_option', 'site_icon', 0], ['added_option', 'category_base', ''], ['added_option', 'blog_public', '0']), 'sidebars with no widget in them, no icon, an empty base, hidden from search engines as without the option: nothing');
    $ok($quiet(['added_option', 'cipi_cache_log', [1]], ['added_option', '_transient_x', 1], ['added_option', '_site_transient_x', 1], ['delete_option', '_transient_x']), 'a transient, an option nobody sees: nothing');
    $ok($quiet(['added_option', 'WPLANG', '']) && ! $quiet(['added_option', 'WPLANG', 'it_IT']), 'the language, the first time it is saved: every page; left English: nothing');
    $w['multisite'] = true;
    $w['network']['WPLANG'] = 'it_IT';
    $ok(! $quiet(['added_option', 'WPLANG', '']) && $quiet(['added_option', 'WPLANG', 'it_IT']), "…on a multisite, against the network's language");
    $w['multisite'] = false;
    unset($w['network']);
    $w['installing'] = true;
    $ok($quiet(['added_option', 'widget_block', [2 => ['content' => 'x']]], ['added_option', 'site_logo', 7]), 'a site being made (an installation, a new site of a network): nothing');
    unset($w['installing']);
    $w['options']['site_logo'] = 7;
    $w['options']['widget_text'] = ['_multiwidget' => 1];
    $ok(! $quiet(['delete_option', 'site_logo']) && Reason::labels($settings->log()[0]['reasons']) === 'Setting changed: Site logo', 'the logo removed, which deletes the option: every page, and the log says the logo');
    $ok($quiet(['delete_option', 'widget_text']), '…an option deleted that showed nothing: nothing');
    unset($w['options']['site_logo'], $w['options']['widget_text']);
    $ok(! $quiet(['added_option', 'site_logo', 7], ['updated_option', 'theme_mods_twentytwentyfive'], ['customize_save_after']) && count($ran) === 1, 'a logo set in the Customizer, three events: one call');
    $w['options']['widget_text'] = [2 => ['text' => 'x'], '_multiwidget' => 1];
    $w['options']['theme_mods_twentytwentyfive'] = ['color' => 'red'];
    $ok(! $quiet(['delete_option', 'widget_text']) && ! $quiet(['delete_option', 'theme_mods_twentytwentyfive']), "widgets that were shown, or the theme's changes, deleted: every page");
    unset($w['options']['widget_text'], $w['options']['theme_mods_twentytwentyfive']);
    // WordPress gives an event's callback the arguments it asks for: one short is a fatal error, at each option a visitor's request adds.
    $ok(array_unique($w['action_args']['added_option']) === [2] && array_unique($w['action_args']['delete_option']) === [1], 'the value of an option added is asked for with its name');

    $made = fn (bool $update): array => ['save_post_wp_navigation', 70, new \WP_Post(['ID' => 70, 'post_type' => 'wp_navigation']), $update];
    $w['did'] = ['template_redirect' => 1];
    $ok($quiet($made(false)) && ! $quiet($made(true)) && array_unique($w['action_args']['save_post_wp_navigation']) === [3], 'a menu WordPress makes while it makes a page for a visitor, on a site with none: nothing; one saved then: every page');
    unset($w['did']);

    echo "--- a template deleted: the theme's own is back\n";
    foreach (['wp_template' => 'A template was reset or deleted', 'wp_template_part' => 'A template part was reset or deleted', 'wp_global_styles' => 'The global styles were reset or deleted', 'wp_navigation' => 'A navigation menu was deleted'] as $type => $words) {
        $event = fn (string $status): array => ["delete_post_{$type}", 70, new \WP_Post(['ID' => 70, 'post_type' => $type, 'post_status' => $status])];
        $ok(! $quiet($event('publish')) && Reason::labels($settings->log()[0]['reasons']) === $words, "{$type}: every page, and the log says it");
        $ok($quiet($event('trash')) && $quiet($event('draft')) && array_unique($w['action_args']["delete_post_{$type}"]) === [2], '…from the trash, which WordPress empties by itself, or a draft: nothing');
    }
    unset($w['options']['stylesheet']);

    echo "--- synced patterns\n";
    $kept = $w['posts'];
    $block = fn (int $id) => "<p>a</p><!-- wp:block {\"ref\":{$id}} /--><p>b</p>";
    $w['posts'][80] = new \WP_Post(['ID' => 80, 'post_type' => 'wp_block', 'post_name' => 'cta-2', 'post_title' => 'Call us &amp; write', 'post_content' => 'Call us']);
    $w['posts'][81] = new \WP_Post(['ID' => 81, 'post_type' => 'wp_block', 'post_name' => 'box', 'post_content' => $block(80)]);
    $w['posts'][82] = new \WP_Post(['ID' => 82, 'post_type' => 'wp_block', 'post_name' => 'copied', 'post_content' => 'Not synced']);
    $w['posts'][90] = new \WP_Post(['ID' => 90, 'post_type' => 'page', 'post_name' => 'uses', 'post_content' => $block(80)]);
    $w['posts'][91] = new \WP_Post(['ID' => 91, 'post_type' => 'page', 'post_name' => 'nested', 'post_content' => '<!-- wp:block {"ref":81,"content":{"x":{"content":"y"}}} /-->']);
    $w['posts'][92] = new \WP_Post(['ID' => 92, 'post_type' => 'page', 'post_name' => 'longer', 'post_content' => $block(801)]);
    $w['posts'][93] = new \WP_Post(['ID' => 93, 'post_type' => 'page', 'post_name' => 'unfinished', 'post_status' => 'draft', 'post_content' => $block(80)]);
    $w['posts'][94] = new \WP_Post(['ID' => 94, 'post_type' => 'secret', 'post_name' => 'hidden', 'post_content' => $block(80)]);
    // As WordPress saves it: the post as it is now, and as it was.
    $save = function (int $id, array $change) use (&$w, &$ran): void {
        $before = clone $w['posts'][$id];
        foreach ($change as $field => $value) {
            $w['posts'][$id]->$field = $value;
        }
        $ran = [];
        do_action('wp_after_insert_post', $id, $w['posts'][$id], true, $before);
        do_action('shutdown');
    };
    $everyPage = function () use (&$ran): bool { return count($ran) === 1 && count($ran[0]) === 4; };
    $save(80, ['post_content' => 'Write to us']);
    $ok(count($ran) === 1 && $has($ran[0], ['/uses/*', '/nested/*', '/', '/feed/*'], ['/longer/*', '/unfinished/*', '/hidden/*']) && ! $everyPage(), 'edited: the pages it is in, those of a pattern it is in, their listings; not pattern 801, a draft, a type with no pages');
    $ok(Reason::labels($settings->log()[0]['reasons']) === 'Synced pattern changed: “Call us & write”', '…and the log says which pattern, by its title');
    $save(80, ['post_name' => 'call-to-action', 'post_title' => 'Call to action']);
    $ok($ran === [], 'renamed: nothing');
    foreach (['{"ref": 80}', '{ "ref" : 80 , "x":1}'] as $spaces) {
        $w['posts'][90]->post_content = "<!-- wp:block {$spaces} /-->";
        $save(80, ['post_content' => "Spaces {$spaces}"]);
        $ok(in_array('/uses/*', $ran[0] ?? [], true), "in a content written by a program, {$spaces}: the page too, as WordPress shows it there");
    }
    $w['posts'][90]->post_content = $block(80);
    $save(80, ['post_password' => 'secret']);
    $ok(in_array('/uses/*', $ran[0] ?? [], true), 'given a password, which takes it off the pages: the pages it was in');
    $save(80, ['post_content' => 'Behind a password']);
    $ok($ran === [], '…and edited while it has it: nothing');
    $save(80, ['post_password' => '']);
    $save(82, ['post_content' => 'Not synced, edited']);
    $ok($ran === [], 'one that is not synced, copied where it is inserted: nothing');
    $save(80, ['post_status' => 'draft']);
    $ok(count($ran) === 1 && in_array('/uses/*', $ran[0], true), 'back to a draft: the pages lose it');
    $save(80, ['post_content' => 'Not ready']);
    $ok($ran === [], '…and the draft edited: nothing');
    $save(80, ['post_status' => 'publish']);
    $ok(count($ran) === 1 && in_array('/uses/*', $ran[0], true), '…published: they have it again');
    $save(80, ['post_status' => 'trash', 'post_name' => 'call-to-action__trashed']);
    $ok(count($ran) === 1 && in_array('/uses/*', $ran[0] ?? [], true) && Reason::labels($settings->log()[0]['reasons']) === 'Synced pattern trashed or deleted: “Call to action”', 'trashed: the pages it was in, and the log says it');
    $ok($quiet(['before_delete_post', 80]), '…then deleted from the trash: nothing');
    $w['posts'][80]->post_status = 'publish';
    $ok(! $quiet(['before_delete_post', 80]) && in_array('/uses/*', $ran[0], true), 'deleted without the trash: the pages it was in');
    $w['posts'][41]->post_content = 'Call';
    $ok($quiet(['wp_after_insert_post', 41, $w['posts'][41], false, null], ['wp_after_insert_post', 80, $w['posts'][80], true, clone $w['posts'][80]]), 'an autosave or a revision of it, or saved as it was: nothing');
    $w['posts'][80]->post_content = $block(81);
    $save(81, ['post_content' => $block(80) . 'x']);
    $ok(count($ran) === 1 && $has($ran[0], ['/uses/*', '/nested/*'], []), 'two patterns, one in the other: looked for once each');
    $GLOBALS['wpdb']->reads = 0;
    $save(92, ['post_content' => 'A page, edited']);
    $ok($GLOBALS['wpdb']->reads === 0, 'a page saved, not a pattern: no search');
    do_action('before_delete_post', 92);
    do_action('shutdown');
    $ok($GLOBALS['wpdb']->reads === 0, '…nor when it is deleted');
    $w['posts'][92]->post_content = $block(801);
    // Each search reads the content of every published post: one for the pattern, one for all those that have it.
    for ($i = 0; $i < 30; $i++) {
        $w['posts'][300 + $i] = new \WP_Post(['ID' => 300 + $i, 'post_type' => 'wp_block', 'post_content' => $block(82)]);
        $w['posts'][400 + $i] = new \WP_Post(['ID' => 400 + $i, 'post_type' => 'page', 'post_name' => "through-{$i}", 'post_content' => $block(300 + $i)]);
    }
    $GLOBALS['wpdb']->reads = 0;
    $save(82, ['post_content' => 'In 30 patterns']);
    $ok($GLOBALS['wpdb']->reads === 2 && $has($ran[0], ['/through-0/*', '/through-29/*'], []), 'in 30 patterns, each on a page: every page found, in two searches, not 31');
    for ($i = 0; $i < 30; $i++) {
        unset($w['posts'][300 + $i], $w['posts'][400 + $i]);
    }

    // The database answers an error as it answers "none": an empty list.
    $db = $GLOBALS['wpdb'];
    $search = function (int $id, int $fails, string $content) use ($db, $save): void {
        [$db->reads, $db->fails] = [0, $fails];
        $save($id, ['post_content' => $content]);
        $db->fails = 0;
    };
    $search(80, 1, 'The search fails');
    $ok($everyPage() && Reason::labels($settings->log()[0]['reasons']) === 'Every page: the search for those with the synced pattern “Call to action” failed', 'the search for its pages fails: every page, and the log says why');
    $ok($db->last_error !== '', '…(the error is still there)');
    $search(80, 0, 'It works again');
    $ok(! $everyPage() && in_array('/uses/*', $ran[0] ?? [], true), "…the next one works: the pages it is in, whatever an earlier query's error was");
    $db->last_error = 'Of another query';
    $search(82, 0, 'On no page');
    $ok($db->reads === 1 && $ran === [], '…or none, for a pattern no page has: an empty answer is not an error');
    $search(80, 2, 'The search fails for the pattern it is in');
    $ok($db->reads === 2 && $everyPage(), '…fails for the patterns it is in, a level further: every page too');
    $w['options'][Settings::OPTION] = ['enabled' => true, 'mode' => 'smart', 'site_wide' => ['templates' => false, 'widgets' => false]];
    $search(80, 1, 'Fails with those groups off');
    $ok($everyPage(), '…with the groups of the templates and the widgets off: every page, as the posts are not known');
    $w['options'][Settings::OPTION] = ['enabled' => true, 'mode' => 'smart'];

    $w['posts'][80]->post_name = 'call-to-action';
    $w['templates'] = ['wp_template_part' => [$block(81)]];
    $save(80, ['post_content' => 'In the footer']);
    $ok($everyPage() && Reason::labels($settings->log()[0]['reasons']) === 'Synced pattern changed: “Call to action”', 'in a template part, inside another pattern: every page');
    $w['options'][Settings::OPTION] = ['enabled' => true, 'mode' => 'smart', 'site_wide' => ['templates' => false]];
    $save(80, ['post_content' => 'Templates off']);
    $ok(! $everyPage() && in_array('/uses/*', $ran[0] ?? [], true), '…templates off: the pages it is in, as before');
    $w['options'][Settings::OPTION] = ['enabled' => true, 'mode' => 'smart'];
    $w['templates'] = ['wp_template' => [str_replace('80', ' 80 ', $block(80))]];
    $save(80, ['post_content' => 'In a template']);
    $ok($everyPage(), '…in a template, with spaces: every page');
    $w['templates'] = ['wp_template' => [$block(801)]];
    $save(80, ['post_content' => 'Another pattern']);
    $ok(! $everyPage(), '…a template with pattern 801 is not one with 80');
    $w['templates'] = [];
    $w['posts'][95] = new \WP_Post(['ID' => 95, 'post_type' => 'wp_template', 'post_name' => 'old-theme', 'post_content' => $block(80)]);
    $save(80, ['post_content' => 'The theme before']);
    $ok(! $everyPage() && in_array('/uses/*', $ran[0], true), '…a template of a theme used before: not every page');
    $w['posts'][96] = new \WP_Post(['ID' => 96, 'post_type' => 'wp_navigation', 'post_name' => 'menu', 'post_content' => $block(80)]);
    $save(80, ['post_content' => 'In the menu']);
    $ok($everyPage(), 'in a navigation menu: every page');
    unset($w['posts'][95], $w['posts'][96]);
    $w['options']['widget_block'] = [2 => ['content' => $block(80)], '_multiwidget' => 1];
    $w['options']['sidebars_widgets'] = ['wp_inactive_widgets' => ['block-2'], 'sidebar-1' => ['text-2'], 'array_version' => 3];
    $save(80, ['post_content' => 'An inactive widget']);
    $ok(! $everyPage(), 'in an inactive widget: not every page');
    $w['options']['sidebars_widgets']['sidebar-1'][] = 'block-2';
    $save(80, ['post_content' => 'A widget']);
    $ok($everyPage(), '…in one of a sidebar: every page');
    $w['options'][Settings::OPTION] = ['enabled' => true, 'mode' => 'smart', 'site_wide' => ['widgets' => false]];
    $save(80, ['post_content' => 'Widgets off']);
    $ok(! $everyPage() && in_array('/uses/*', $ran[0] ?? [], true), '…widgets off: the pages it is in');
    unset($w['options']['widget_block'], $w['options']['sidebars_widgets']);
    $w['options'][Settings::OPTION] = ['enabled' => true, 'mode' => 'all'];
    $save(80, ['post_content' => 'Every page on any change']);
    $ok($everyPage(), '"every page on any change": every page');
    $save(82, ['post_content' => 'Not synced, again']);
    $ok($ran === [], '…but not for a pattern no page has');
    $w['options'][Settings::OPTION] = ['enabled' => true, 'mode' => 'smart'];
    for ($i = 0; $i <= Purger::CLEAR_ABOVE; $i++) {
        $w['posts'][1000 + $i] = new \WP_Post(['ID' => 1000 + $i, 'post_name' => "many-{$i}", 'post_content' => $block(80)]);
    }
    $counted = 0;
    $w['filters']['cipi_cache_post_pages'][] = function (array $pages) use (&$counted): array { $counted++; return $pages; };
    $save(80, ['post_content' => 'On every post']);
    $ok($everyPage() && $counted === 0, 'in more posts than a purge names: every page, without working out each');
    $w['filters'] = [];
    $w['posts'] = $kept;
    // WordPress gives an event's callback the arguments it asks for: one short is a fatal error, at each post saved.
    $ok(array_unique($w['action_args']['wp_after_insert_post']) === [4], 'the pattern as it was before is asked for with it as it is');

    $ran = [];
    do_action('woocommerce_product_set_stock', new class {
        public function get_id(): int { return 31; }
        public function get_parent_id(): int { return 30; }
    });
    do_action('shutdown');
    $ok(count($ran) === 1 && in_array('/product/red-shoes/*', $ran[0], true) && in_array('/shop/*', $ran[0], true), 'stock of a variation: its product, the shop');

    // WooCommerce gives these the id first: of a variation, its own.
    $w['posts'][31] = new \WP_Post(['ID' => 31, 'post_type' => 'product_variation', 'post_name' => 'red-shoes-42', 'post_parent' => 30]);
    foreach (['woocommerce_variation_set_stock_status' => 'post_stock', 'woocommerce_update_product_variation' => 'post_updated'] as $hook => $why) {
        $ran = [];
        do_action($hook, 31);
        do_action('shutdown');
        $ok(count($ran) === 1 && in_array('/product/red-shoes/*', $ran[0], true) && in_array('/shop/*', $ran[0], true) && $settings->log()[0]['reasons'] === [[$why, 'product', 'red-shoes']], "{$hook} with the id of a variation: its product, the shop");
    }
    $ran = [];
    do_action('woocommerce_update_product', 30);
    do_action('shutdown');
    $ok(count($ran) === 1 && in_array('/product/red-shoes/*', $ran[0], true) && in_array('/product-category/shoes/*', $ran[0], true), 'a price changed through WooCommerce (REST API, scheduled sale): the product, its category, the shop');
    $w['posts'][30]->post_status = 'draft';
    $ran = [];
    do_action('woocommerce_update_product', 30);
    do_action('woocommerce_update_product_variation', 31);
    do_action('shutdown');
    $ok($ran === [], 'a draft product, a variation of one: nothing');
    $w['posts'][30]->post_status = 'publish';
    unset($w['posts'][31]);

    $ran = [];
    do_action('activated_plugin', 'contact-form/contact-form.php');
    do_action('activated_plugin', 'seo/seo.php');
    do_action('deactivated_plugin', 'old-slider/old-slider.php');
    do_action('shutdown');
    $log = $settings->log();
    $ok(count($ran) === 1 && count($ran[0]) === 4, 'plugins activated or deactivated: every page, once for all of them');
    $ok($log[0]['reasons'] === [['plugin_activated', 'contact-form/contact-form.php'], ['plugin_activated', 'seo/seo.php'], ['plugin_deactivated', 'old-slider/old-slider.php']], 'the log says which plugins, and whether on or off');
    $ok(Reason::labels($log[0]['reasons']) === 'Plugin activated: contact-form/contact-form.php; Plugin activated: seo/seo.php; Plugin deactivated: old-slider/old-slider.php', 'in words');

    $ran = [];
    do_action('elementor/core/files/clear_cache');
    do_action('shutdown');
    $log = $settings->log();
    $ok(count($ran) === 1 && count($ran[0]) === 4 && $log[0]['everything'] === true, 'Elementor cleared its CSS files: every page, which links the files it deleted');
    $ok($log[0]['reasons'] === [['elementor_css_cleared']] && Reason::labels($log[0]['reasons']) === 'Elementor cleared its CSS files', 'the log says Elementor cleared its CSS files');
    $ran = [];
    do_action('elementor/global_classes/update', 'preview', []);
    do_action('shutdown');
    $ok($ran === [], 'a draft of its global classes: nothing');
    do_action('elementor/global_classes/update', 'frontend', []);
    do_action('shutdown');
    $ok(count($ran) === 1 && count($ran[0]) === 4 && $settings->log()[0]['reasons'] === [['elementor_css_cleared']], 'its global classes published: every page');
    $ran = [];
    do_action('elementor/global_classes/update');
    do_action('shutdown');
    $ok(count($ran) === 1 && count($ran[0]) === 4, '…and in Elementor 3.28, which does not say if they are published: there they always are');

    echo "--- settings\n";
    $w['options'][Settings::OPTION] = ['enabled' => true, 'mode' => 'all', 'always' => ['/landing/']];
    $ran = [];
    do_action('transition_post_status', 'publish', 'publish', $w['posts'][10]);
    do_action('shutdown');
    $ok(count($ran) === 1 && count($ran[0]) === 4, '"every page on any change": one clear');
    $w['options'][Settings::OPTION] = ['enabled' => true, 'mode' => 'smart', 'always' => ['/landing/']];
    $ran = [];
    do_action('transition_post_status', 'publish', 'publish', $w['posts'][20]);
    do_action('shutdown');
    $ok(in_array('/landing/', $ran[0], true), 'the pages to purge every time are added');
    // Cipi refuses a whole call for one URL on a domain the app does not have.
    $w['options'][Settings::OPTION] = ['enabled' => true, 'mode' => 'smart', 'always' => ['https://old.example.org/landing/', 'https://blog.example.com/events/*']];
    $ran = [];
    do_action('transition_post_status', 'publish', 'publish', $w['posts'][20]);
    do_action('shutdown');
    $ok(in_array('/landing/', $ran[0], true) && in_array('/events/*', $ran[0], true) && ! preg_grep('#^https?://#', $ran[0]), 'a URL among them goes as its path: one of an old domain does not stop the rest');
    $every = function (string $page) use (&$ran, &$w): bool {
        $w['options'][Settings::OPTION] = ['enabled' => true, 'mode' => 'smart', 'always' => [$page]];
        $ran = [];
        do_action('transition_post_status', 'publish', 'publish', $w['posts'][20]);
        do_action('shutdown');

        return in_array('/*', $ran[0], true);
    };
    $ok(! $every('https://old.example.org/*') && ! $every('https://old.example.org//*'), '…every page of another domain: left out, not every page of every domain');
    $ok($every('/*') && $every($w['home'] . '/*') && $every(str_replace('://', '://www.', $w['home']) . '/*'), '…every page of this site, as a path or a URL, with www or not: every page');
    $s = Settings::sanitize(['enabled' => '1', 'mode' => 'weird', 'always' => "/a/\n\n /b/* \nnot a page\n/a/"]);
    $ok($s === ['enabled' => true, 'mode' => 'smart', 'always' => ['/a/', '/b/*'], 'never' => [], 'site_wide' => Settings::groups(null)], 'the form: pages cleaned, once, a mode it knows');
    // The first save of a site that never saved: WordPress adds the option, and add_option() sanitizes again
    // what the first pass returned — `always` as a list. It came back empty, with "Array to string conversion".
    $warnings = [];
    set_error_handler(static function (int $no, string $message) use (&$warnings): bool { $warnings[] = $message; return true; });
    $twice = Settings::sanitize($s);
    restore_error_handler();
    $ok($twice === $s && $warnings === [], 'sanitized again, as at the first save of a site: the pages kept, no warning' . ($warnings === [] ? '' : ': ' . implode(' ', $warnings)));
    $ok(Settings::sanitize(['always' => ['/a/', ' /b/* ', 'not a page', '/a/', ['x'], 3]])['always'] === ['/a/', '/b/*'], 'the pages as a list: cleaned the same way, what is not a page left out');

    $w['options'][Settings::OPTION] = ['enabled' => false];
    $w['actions'] = [];
    $ran = [];
    (new Hooks($purger, $settings))->register();
    do_action('transition_post_status', 'publish', 'publish', $w['posts'][10]);
    [$GLOBALS['wpdb']->reads, $GLOBALS['wpdb']->fails] = [0, 1];
    do_action('wp_after_insert_post', 84, new \WP_Post(['ID' => 84, 'post_type' => 'wp_block', 'post_content' => 'Events off']), false, null);
    $ok($GLOBALS['wpdb']->reads === 0, 'events off: no search for a synced pattern');
    $GLOBALS['wpdb']->fails = 0;
    $purger->add('/by-code/');
    do_action('shutdown');
    $ok(count($ran) === 1 && array_slice($ran[0], 4) === ['/by-code/'], 'events off: changes purge nothing, what code asks for is still purged');
    $w['options'][Settings::OPTION] = [];

    echo "--- many pages, a failure, a wrong app\n";
    $ran = [];
    $p = new Purger('blog', $runner);
    for ($i = 0; $i < 1200; $i++) {
        $p->add("/p{$i}/");
    }
    $r = $p->flush();
    $ok(count($ran) === 3 && count($ran[0]) === 504 && count($ran[2]) === 204 && $r['ok'], '1200 pages: three calls of 500 at most');
    $ran = [];
    for ($i = 0; $i < 1600; $i++) {
        $p->add("/p{$i}/");
    }
    $r = $p->flush();
    $ok(count($ran) === 1 && count($ran[0]) === 4 && $r['everything'], 'past 1500 pages: one clear of everything is cheaper');

    $bad = new Purger('blog', fn (array $a) => [1, 'sudo: a password is required']);
    $bad->add('/x/');
    $r = $bad->flush();
    $ok($r['ok'] === false && $r['output'] === 'sudo: a password is required', 'a failure is reported with what sudo said');
    $ran = [];
    $wrong = new Purger('www-data', $runner);
    $wrong->add('/x/');
    $r = $wrong->flush();
    $ok($ran === [] && $r['ok'] === false && str_contains($r['output'], 'Not an app name'), 'a user that is not a Cipi app name: nothing runs');
    $me = posix_geteuid();
    $ok(Purger::detectApp() === (Purger::appOf($me, ABSPATH) ?? get_current_user()), 'the app is the user PHP runs as, unless CIPI_CACHE_APP says otherwise');
    // A folder of a user with a name, whoever runs the tests: as root, one it gives away.
    $folder = sys_get_temp_dir() . '/cipi-cache-' . getmypid();
    mkdir($folder);
    $user = posix_getpwuid($me === 0 ? 1 : $me);
    if ($me === 0) {
        chown($folder, 1);
    }
    $ok(is_array($user) && Purger::appOf(0, $folder) === $user['name'], 'as root (wp --allow-root): the user WordPress\'s folder belongs to, not root');
    rmdir($folder);
    $ok(Purger::appOf(0, '/') === '' && Purger::appOf(0, '/no/such/folder') === '', '…never root: Cipi would answer that its cache is off, and nothing would say that nothing was purged');
    $ok(Purger::appOf((int) $user['uid'], '/') === $user['name'], '…any other user: that user, whoever the folder belongs to');
    $says = Purger::notAnApp('', true);
    $ok(str_contains($says, 'as root') && str_contains($says, '(' . ABSPATH . ')') && str_contains($says, 'sudo -u <app> wp') && str_contains($says, 'CIPI_CACHE_APP'), '…with no app found, the answer names root and the folder, and says what to do');
    $ok(str_starts_with(Purger::notAnApp('www-data', true), "Not an app name: 'www-data'. ") && str_contains(Purger::notAnApp('www-data', false), 'CIPI_CACHE_APP'), 'a user that is not an app: which, and what to do');
    $ran = [];
    $r = (new Purger('', $runner))->flush();
    $ok($ran === [] && ! $r['ok'] && str_contains($r['output'], 'CIPI_CACHE_APP'), 'no app: nothing runs, and the answer says what to do');

    echo "--- a multisite: every page is every page of this site\n";
    // The sites of a multisite share the app and its cache. cipi-cache.php gives the purger this:
    $siteOf = fn (): string => Rules::path(home_url('/')) . '*';
    $under = fn (string $scope, int $max): array => Rules::sitesUnder($scope, get_current_blog_id(), $max);
    $w['multisite'] = true;
    $ran = [];
    $net = new Purger('blog', $runner, $siteOf);
    $net->everything(Reason::of('menu_updated'));
    $ok($net->pending() && ! $net->wantsEverything(), 'a menu saved on a site of a multisite: something to purge, and not the whole app');
    $r = $net->flush();
    $ok(count($ran) === 1 && array_slice($ran[0], 4) === ['https://blog.example.com/*'] && $r['everything'] === false && $r['sites'] === ['https://blog.example.com/*'] && $r['pages'] === ['https://blog.example.com/*'], '…every page of that site, as one prefix on its own host: the other sites keep their cache');
    $ran = [];
    $net->everything('a');
    $net->add('https://blog.example.com/hello/');          // under a site that goes whole
    $w['home'] = 'https://shop.example.com';               // the request moves to another site (switch_to_blog)
    $net->everything('b');
    $net->add('https://other.example.com/y/');
    $r = $net->flush();
    $w['home'] = 'https://blog.example.com';
    $ok(array_slice($ran[0], 4) === ['https://blog.example.com/*', 'https://shop.example.com/*', 'https://other.example.com/y/'] && $r['sites'] === ['https://blog.example.com/*', 'https://shop.example.com/*'], 'two sites changed in one request: each whole, asked when the change happened; a page under one of them is not sent again');
    $w['home'] = 'https://example.com/team';               // a network in sub-folders
    $ran = [];
    $net->everything('x');
    $net->flush();
    $w['home'] = 'https://blog.example.com';
    $ok(array_slice($ran[0], 4) === ['https://example.com/team/*'], 'a site in a sub-folder: the pages under its folder');
    $ran = [];
    $net->everything(Reason::of('upgrade'), true);
    $r = $net->flush();
    $ok(count($ran) === 1 && count($ran[0]) === 4 && $r['everything'] === true && $r['sites'] === [], 'what changes every site (an update): the whole app');
    $ran = [];
    $net->everything('a menu');
    $net->everything('an update', true);
    $r = $net->flush();
    $ok(count($ran[0]) === 4 && $r['everything'] === true && $r['sites'] === [] && $r['pages'] === [], 'a site and the network in one request: the whole app, once');
    $ran = [];
    for ($i = 0; $i < 1600; $i++) {
        $net->add("https://blog.example.com/p{$i}/");
    }
    $r = $net->flush();
    $ok(count($ran) === 1 && array_slice($ran[0], 4) === ['https://blog.example.com/*'] && ! $r['everything'], 'past 1500 pages on a multisite: one clear of this site, not of the app');
    // The events: a site's, or the network's.
    $w['options'][Settings::OPTION] = ['enabled' => true];
    $w['actions'] = [];
    (new Hooks($net, $settings))->register();
    $ran = [];
    do_action('wp_update_nav_menu', 3);
    do_action('activated_plugin', 'seo/seo.php', false);
    do_action('shutdown');
    $ok(count($ran) === 1 && array_slice($ran[0], 4) === ['https://blog.example.com/*'], 'a menu, a plugin activated for one site: that site');
    $log = $settings->log();
    $ok($log[0]['everything'] === false && $log[0]['sites'] === 1 && $log[0]['count'] === 1, '…and the log knows the site went whole');
    [$GLOBALS['wpdb']->reads, $GLOBALS['wpdb']->fails] = [0, 1];
    $ran = [];
    do_action('wp_after_insert_post', 84, new \WP_Post(['ID' => 84, 'post_type' => 'wp_block', 'post_content' => 'New']), false, null);
    do_action('shutdown');
    $GLOBALS['wpdb']->fails = 0;
    $ok(count($ran) === 1 && array_slice($ran[0], 4) === ['https://blog.example.com/*'], 'the search for a synced pattern fails on one site: every page of that site');
    $ran = [];
    do_action('elementor/core/files/clear_cache');
    do_action('shutdown');
    $ok(count($ran) === 1 && array_slice($ran[0], 4) === ['https://blog.example.com/*'] && $settings->log()[0]['reasons'] === [['elementor_css_cleared']], 'Elementor cleared the CSS files of one site: that site, not the network');
    $ran = [];
    do_action('elementor/core/files/clear_cache');
    $w['home'] = 'https://shop.example.com';               // `wp elementor flush-css --network`: switch_to_blog
    do_action('elementor/core/files/clear_cache');
    $w['home'] = 'https://blog.example.com';
    do_action('shutdown');
    $ok(count($ran) === 1 && array_slice($ran[0], 4) === ['https://blog.example.com/*', 'https://shop.example.com/*'], 'Elementor cleared two sites in one request: each one whole, not the network');
    $ran = [];
    do_action('activated_plugin', 'seo/seo.php', true);
    do_action('shutdown');
    $ok(count($ran) === 1 && count($ran[0]) === 4, 'a plugin activated for the network: every site');
    $ran = [];
    do_action('deactivated_plugin', 'seo/seo.php', true);
    do_action('shutdown');
    $ok(count($ran) === 1 && count($ran[0]) === 4, '…deactivated for the network: every site');
    $ran = [];
    do_action('upgrader_process_complete');
    do_action('shutdown');
    $ok(count($ran) === 1 && count($ran[0]) === 4 && $settings->log()[0]['everything'] === true, 'an update of WordPress, a plugin or a theme: every site runs those files');
    $w['options'][Settings::OPTION] = ['enabled' => true, 'mode' => 'all'];
    $ran = [];
    do_action('transition_post_status', 'publish', 'publish', $w['posts'][10]);
    do_action('shutdown');
    $ok(count($ran) === 1 && array_slice($ran[0], 4) === ['https://blog.example.com/*'], '"every page on any change" on a multisite: every page of this site');
    // "Also purge, every time": of this site.
    $always = function (array $pages) use (&$ran, &$w): array {
        $w['options'][Settings::OPTION] = ['enabled' => true, 'mode' => 'smart', 'always' => $pages];
        $ran = [];
        do_action('wp_insert_comment', 5, (object) ['comment_post_ID' => 10, 'comment_approved' => '1']);
        do_action('shutdown');

        return array_values(array_diff(array_slice($ran[0], 4), [$w['home'] . '/hello-world/*', $w['home'] . '/comments/feed', $w['home'] . '/comments/feed/*']));
    };
    $ok($always(['/landing/', 'https://blog.example.com/events/*']) === ['https://blog.example.com/events/*', 'https://blog.example.com/landing/'], 'pages to purge every time, on a multisite: on this site');
    $ok($always(['/*']) === ['https://blog.example.com/*'], '…every page: of this site, not of the network');
    $ok($always(['https://shop.example.com/*', 'https://shop.example.com/x/']) === [], '…of another site: nothing');
    $w['home'] = 'https://example.com/team';
    $ok($always(['/*', '/about/', '/team/about/']) === ['https://example.com/team/about/'], '…a site in a sub-folder: the pages under its folder only');
    $w['home'] = 'https://blog.example.com';
    $w['options'][Settings::OPTION] = [];
    // A scope that is not a prefix on a host is not trusted with "every page of this site".
    foreach (['/*', '*', '', 'https://blog.example.com/', 'not a url*'] as $bad) {
        $ran = [];
        $odd = new Purger('blog', $runner, fn () => $bad);
        $odd->everything('x');
        $odd->flush();
        $ok(count($ran) === 1 && count($ran[0]) === 4, 'a site prefix that is not one (' . ($bad === '' ? 'empty' : $bad) . '): the whole app, as on a single site');
    }

    echo "--- a network in sub-folders: the main site's every page is not the other sites'\n";
    // The network's table, as get_sites() reads it: id, domain, path.
    $site = fn (int $id, string $domain, string $path): object => (object) ['blog_id' => $id, 'domain' => $domain, 'path' => $path, 'archived' => 0, 'deleted' => 0, 'spam' => 0];
    $w['sites'] = [$site(1, 'example.com', '/'), $site(2, 'example.com', '/shop/'), $site(3, 'example.com', '/news/'), $site(4, 'mapped.org', '/')];
    foreach (['archived', 'deleted', 'spam'] as $i => $flag) {
        $gone = $site(5 + $i, 'example.com', "/{$flag}/");
        $gone->$flag = 1;
        $w['sites'][] = $gone;
    }
    $w['home'] = 'https://example.com';
    $w['blog_id'] = 1;
    $othersOf = fn (string $scope, int $max): array => Rules::sitesUnder($scope, get_current_blog_id(), $max);
    $ok(Rules::sitesUnder('https://example.com/*', 1, 499) === ['https://example.com/shop/*', 'https://example.com/news/*'], 'the sites under the main one: not itself, not one on its own domain, not an archived, deleted or spam one');
    $ok(Rules::sitesUnder('https://example.com/shop/*', 2, 499) === [] && Rules::sitesUnder('https://mapped.org/*', 4, 499) === [], '…a site in a folder, a site on its own domain: none');
    $ok(Rules::sitesUnder('https://www.example.com/*', 1, 499) === ['https://www.example.com/shop/*', 'https://www.example.com/news/*'], '…asked for with www., as WordPress finds them');
    $ok(Rules::sitesUnder('https://example.com/*', 1, 1) === ['https://example.com/shop/*'], '…no more than asked');
    $ok(Rules::sitesUnder('/*', 1, 499) === [], '…a prefix that is not on a host: none');
    // A network installed in a folder, and a main site whose address is not where the table has it.
    $wasSites = $w['sites'];
    $w['sites'] = [$site(1, 'example.com', '/wp/'), $site(2, 'example.com', '/wp/shop/'), $site(3, 'example.com', '/wpress/')];
    $ok(Rules::sitesUnder('https://example.com/wp/*', 1, 499) === ['https://example.com/wp/shop/*'], 'a network in a folder: the sites under it, not a folder that starts the same');
    $ok(! in_array('https://example.com/wp/*', Rules::sitesUnder('https://example.com/*', 1, 499), true), '…its main site at the root: never an exception to itself');
    $w['sites'] = $wasSites;

    $sub = new Purger('blog', $runner, $siteOf, $othersOf);
    $main = ['https://example.com/*', '--except=https://example.com/shop/*', '--except=https://example.com/news/*'];
    $ran = [];
    $sub->everything(Reason::of('menu_updated'));
    $r = $sub->flush();
    $ok(count($ran) === 1 && array_slice($ran[0], 4) === $main && $r['ok'] && $r['sites'] === ['https://example.com/*'] && $r['pages'] === ['https://example.com/*'], 'a menu on the main site: its pages, but the other sites\'');
    $ran = [];
    $sub->add('https://example.com/*');                     // what Purge a path makes of it
    $r = $sub->flush();
    $ok(count($ran) === 1 && array_slice($ran[0], 4) === $main && $r['pages'] === ['https://example.com/*'], '…"/*" typed by hand on the main site: the same');
    $ran = [];
    $sub->everything('x');
    foreach (['https://example.com/blog/hello/', 'https://example.com/shopping/', 'https://example.com/shop', 'https://example.com/archived/x/'] as $page) {
        $sub->add($page);                                  // the main site's own: they go with it
    }
    foreach (['https://example.com/shop/cart/', 'https://example.com/ne*', 'https://mapped.org/y/'] as $page) {
        $sub->add($page);                                  // of another site, or partly: sent
    }
    $r = $sub->flush();
    $ok(count($ran) === 2 && array_slice($ran[0], 4) === $main && array_slice($ran[1], 4) === ['https://example.com/ne*', 'https://example.com/shop/cart/', 'https://mapped.org/y/'], 'with pages of the other sites in the same request: those are purged, in a call without exceptions; /blog/ is the main site\'s');
    $ran = [];
    $sub->everything('main');
    $w['home'] = 'https://example.com/shop';
    $w['blog_id'] = 2;
    $sub->everything('shop');
    $sub->add('https://example.com/shop/cart/');           // the shop goes whole: not sent again
    $r = $sub->flush();
    $w['home'] = 'https://example.com';
    $w['blog_id'] = 1;
    $ok(count($ran) === 2 && array_slice($ran[0], 4) === $main && array_slice($ran[1], 4) === ['https://example.com/shop/*'] && count($r['sites']) === 2, 'the main site and another in one request: both whole');
    $ran = [];
    for ($i = 0; $i < 1600; $i++) {
        $sub->add("https://example.com/p{$i}/");
    }
    $sub->add('https://example.com/shop/x/');
    $r = $sub->flush();
    $ok(count($ran) === 2 && array_slice($ran[0], 4) === $main && array_slice($ran[1], 4) === ['https://example.com/shop/x/'], 'past 1500 pages of the main site: every page of it, and the one of the shop');
    $ran = [];
    $sub->everything('x');
    $sub->everything('an update', true);
    $sub->flush();
    $ok(count($ran) === 1 && count($ran[0]) === 4, 'an update: the whole app, no exceptions');
    $w['home'] = 'https://example.com/shop';
    $w['blog_id'] = 2;
    $ran = [];
    $sub->everything('x');
    $sub->flush();
    $ok(count($ran) === 1 && array_slice($ran[0], 4) === ['https://example.com/shop/*'], 'a site in a folder: as before');
    $w['home'] = 'https://example.com';
    $w['blog_id'] = 1;

    // A Cipi from before --except=: its words, as the helper of 6.3.0 answers.
    $old = function (array $argv) use (&$ran): array {
        $ran[] = $argv;
        foreach (array_slice($argv, 4) as $a) {
            if ($a[0] === '-') {
                return [2, "cipi-cache-clear: not a page of 'blog': {$a}"];
            }
        }

        return [0, "Page cache of 'blog': 9 file(s) purged for 1 page(s)"];
    };
    $ran = [];
    $before = new Purger('blog', $old, $siteOf, $othersOf);
    $before->everything('x');
    $r = $before->flush();
    $ok(count($ran) === 2 && array_slice($ran[1], 4) === ['https://example.com/*'] && $r['ok'] && $r['output'] === "Page cache of 'blog': 9 file(s) purged for 1 page(s)", 'a Cipi from before the option refuses it: the site again without it, as it was');
    $ran = [];
    $refused = new Purger('blog', function (array $argv) use (&$ran): array { $ran[] = $argv; return [1, 'sudo: a password is required']; }, $siteOf, $othersOf);
    $refused->everything('x');
    $r = $refused->flush();
    $ok(count($ran) === 1 && $r['ok'] === false && $r['output'] === 'sudo: a password is required', '…any other failure: said, not tried again');

    // cipi_cache_sites_kept: a site whose pages show something of the main one can go along with it.
    $kept = function (callable $filter) use (&$ran, &$w, $sub): array {
        $w['filters']['cipi_cache_sites_kept'] = [$filter];
        $ran = [];
        $sub->everything(Reason::of('menu_updated'));
        $sub->add('https://example.com/shop/cart/');
        $r = $sub->flush();
        unset($w['filters']['cipi_cache_sites_kept']);

        return [array_map(fn (array $call): array => array_slice($call, 4), $ran), $r];
    };
    $given = [];
    [$calls] = $kept(function (array $sites, string $scope) use (&$given): array { $given = [$sites, $scope]; return $sites; });
    $ok($given === [['https://example.com/shop/*', 'https://example.com/news/*'], 'https://example.com/*'] && $calls === [$main, ['https://example.com/shop/cart/']], 'cipi_cache_sites_kept: given the sites and the prefix; as they are, nothing changes');
    [$calls, $r] = $kept(fn () => []);                     // __return_empty_array
    $ok($calls === [['https://example.com/*']] && $r['pages'] === ['https://example.com/*'] && $r['sites'] === ['https://example.com/*'], '…an empty array: as before, one call, no exceptions, the shop\'s page along with the rest');
    [$calls] = $kept(fn (array $sites): array => array_diff($sites, ['https://example.com/shop/*']));
    $ok($calls === [['https://example.com/*', '--except=https://example.com/news/*']], '…a site taken out goes along, its pages not sent again');
    foreach (['null' => null, 'false' => false, 'a string' => 'https://example.com/shop/*', 'a number' => 3] as $what => $value) {
        [$calls] = $kept(fn () => $value);
        $ok($calls === [['https://example.com/*']], "…{$what} instead of a list: every site goes, none stays stale");
    }
    [$calls] = $kept(fn (array $sites): array => [new \stdClass(), ['x'], 7, null, 'https://evil.test/*', 'https://example.com/*', $sites[1]]);
    $ok($calls === [['https://example.com/*', '--except=https://example.com/news/*']], '…what is not a site of the list is dropped: a filter only takes sites out');

    // Menu saved, then "/*" as a page and more than one call of pages: the order of the queue changes nothing.
    $ran = [];
    $sub->add('https://example.com/*');
    $sub->everything('x');
    $sub->everything('again');
    $r = $sub->flush();
    $ok(count($ran) === 1 && array_slice($ran[0], 4) === $main && $r['sites'] === ['https://example.com/*'] && $r['pages'] === ['https://example.com/*'], '…"/*" and every page in one request: one call');
    $ran = [];
    $sub->everything('x');
    $ok($sub->pending(), '…queued like that, the purge is pending');
    $sub->flush();
    $ran = [];
    $r = $sub->flush();
    $ok($ran === [] && $r['sites'] === [], '…and forgotten once sent');

    // More sites than one call takes.
    $w['sites'] = [$site(1, 'example.com', '/')];
    for ($i = 2; $i < 700; $i++) {
        $w['sites'][] = $site($i, 'example.com', "/s{$i}/");
    }
    $ran = [];
    $sub->everything('x');
    $sub->flush();
    $ok(count($ran) === 1 && count($ran[0]) === 4 + Purger::MAX_PER_CALL && $ran[0][4] === 'https://example.com/*', '700 sites: one call, with as many as it takes');
    // A network on sub-domains.
    $w['sites'] = [$site(1, 'example.com', '/'), $site(2, 'shop.example.com', '/')];
    $ran = [];
    $sub->everything('x');
    $sub->flush();
    $ok(count($ran) === 1 && array_slice($ran[0], 4) === ['https://example.com/*'], 'a network on sub-domains: as before');
    $w['sites'] = [];
    $w['home'] = 'https://blog.example.com';

    $w['multisite'] = false;
    $w['actions'] = [];
    $ran = [];
    $one = new Purger('blog', $runner, null);
    $one->everything('x');
    $r = $one->flush();
    $ok(count($ran[0]) === 4 && $r['everything'] === true && $r['sites'] === [], 'a single site: every page is the whole app, as before');

    echo "--- how the cache is set up\n";
    $answer = '{"app":"blog","cipi":"5.20.1","supported":true,"kind":"fastcgi","enabled":true,"active":true,"ttl":"10m","ttl_seconds":600,"size":"256m","storage":"disk","in_memory":false,"clear_on_deploy":true,"exclude":["/cart*","/feed"],"exclude_max":50,"files":412,"bytes":9175040,"suspended":false}';
    $asked = [];
    $cipi = function (int $code, string $out) use (&$asked): Purger {
        return new Purger('blog', function (array $argv) use (&$asked, $code, $out) { $asked[] = $argv; return [$code, $out]; });
    };
    $find = function (array $rows, string $label): array {
        foreach ($rows as $row) {
            if ($row['label'] === $label) {
                return $row;
            }
        }
        return ['label' => '', 'value' => '', 'commands' => [], 'hint' => '', 'attention' => false];
    };

    $st = $cipi(0, $answer)->status();
    $ok($asked === [['sudo', '-n', '/usr/local/bin/cipi-cache-clear', 'blog', '--status']], 'one call: sudo -n cipi-cache-clear <app> --status, and nothing else');
    $ok($st->state() === Status::OK && $st->data() === ['enabled' => true, 'active' => true, 'supported' => true, 'suspended' => false, 'ttl' => '10m', 'size' => '256m', 'storage' => 'disk', 'in_memory' => false, 'clear_on_deploy' => true, 'warm' => null, 'exclude' => ['/cart*', '/feed'], 'cookies' => null, 'params' => null, 'files' => 412, 'bytes' => 9175040, 'cipi' => '5.20.1', 'purge_except' => false], 'the answer of Cipi is read: on, the time, the size, on disk, its paths, the pages it holds');
    $rows = $st->rows('blog');
    $ok(array_column($rows, 'label') === ['Page cache', 'A page is kept', 'Size', 'Where', 'It holds', 'After a deploy', 'Never cached', 'Cipi'], 'shown: on or off, the time, the size, where, what it holds, after a deploy, what is never cached, Cipi');
    $ok(array_column($rows, 'key') === ['cache', 'ttl', 'size', 'where', 'holds', 'deploy', 'exclude', 'cipi'], '…each line with a key that does not change with its words');
    $ok($find($rows, 'A page is kept')['value'] === '10 minutes' && $find($rows, 'Size')['value'] === 'up to 256 MB' && $find($rows, 'Where')['value'] === 'on disk' && $find($rows, 'It holds')['value'] === '412 copies, 8.8 MB' && $find($rows, 'After a deploy')['value'] === 'emptied' && $find($rows, 'Cipi')['value'] === '5.20.1', '…in words: 10 minutes, up to 256 MB, on disk, 412 pages, 8.8 MB');
    $ok(str_starts_with($find($rows, 'Never cached')['value'], '/cart* /feed — and what Cipi never caches'), '…the paths of its own, and what Cipi keeps out for every app');
    $ok($find($rows, 'Page cache')['commands'] === ['sudo cipi cache blog off'] && $find($rows, 'A page is kept')['commands'] === ['sudo cipi cache blog ttl <time>'] && $find($rows, 'Size')['commands'] === ['sudo cipi cache blog size <size>']
        && $find($rows, 'Where')['commands'] === ['sudo cipi cache blog storage memory'] && $find($rows, 'After a deploy')['commands'] === ['sudo cipi cache blog on --no-deploy-clear']
        && $find($rows, 'Never cached')['commands'] === ['sudo cipi cache blog exclude add <path>', 'sudo cipi cache blog exclude remove <path>'] && $find($rows, 'It holds')['commands'] === [], 'each with the cipi cache command that changes it, on the server');
    $ok(! array_filter(array_column($rows, 'attention')), 'nothing to look at when everything is as asked');
    $ok($st->line() === 'on — a page is kept 10 minutes, up to 256 MB on disk; now 412 pages, 8.8 MB', 'wp cipi-cache status: the same in one line');

    $with = fn (array $change) => $cipi(0, (string) json_encode(array_merge(json_decode($answer, true), $change)))->status();
    $rows = $with(['storage' => 'memory', 'in_memory' => true, 'exclude' => [], 'clear_on_deploy' => false, 'ttl' => '1h', 'size' => '2g', 'files' => 1])->rows('blog');
    $ok(str_starts_with($find($rows, 'Where')['value'], 'in memory') && $find($rows, 'Where')['commands'] === ['sudo cipi cache blog storage disk'] && $find($rows, 'A page is kept')['value'] === '1 hour' && $find($rows, 'Size')['value'] === 'up to 2 GB'
        && $find($rows, 'After a deploy')['value'] === 'not emptied' && $find($rows, 'After a deploy')['commands'] === ['sudo cipi cache blog on --deploy-clear'] && str_starts_with($find($rows, 'Never cached')['value'], "no path of this site's own") && str_starts_with($find($rows, 'It holds')['value'], '1 copy,'), 'in memory, an hour, 2 GB, not emptied after a deploy, no path of its own');

    // Warming is Cipi's (#26): said when Cipi says it, with the command that changes it.
    $rows = $with(['warm' => false, 'cipi' => '6.1.0'])->rows('blog');
    $ok(array_column($rows, 'key') === ['cache', 'ttl', 'size', 'where', 'holds', 'deploy', 'warm', 'exclude', 'cipi'] && str_starts_with($find($rows, 'Warmed')['value'], 'no — ') && $find($rows, 'Warmed')['commands'] === ['sudo cipi cache blog warm on'] && ! $find($rows, 'Warmed')['attention'], 'not warmed: said, with the command that turns it on, and nothing to worry about');
    $row = $find($with(['warm' => true, 'cipi' => '6.1.0'])->rows('blog'), 'Warmed');
    $ok(str_starts_with($row['value'], 'after a purge or a deploy') && $row['commands'] === ['sudo cipi cache blog warm off'] && ! $row['attention'], 'warmed: after a purge or a deploy, and the command that stops it');
    $ok($find($with(['warm' => true, 'cipi' => '6.10.0'])->rows('blog'), 'Warmed')['commands'] === ['sudo cipi cache blog warm off'] && $find($with(['warm' => true, 'cipi' => 7])->rows('blog'), 'Warmed')['commands'] === ['sudo cipi cache blog warm off'], '…on 6.10.0, which is later than 6.1.0, and where the version is not said');
    $row = $find($with(['warm' => true, 'cipi' => '6.0.5'])->rows('blog'), 'Warmed');
    $ok($row['attention'] && str_contains($row['value'], 'not after a purge from WordPress') && $row['commands'] === ['sudo cipi self-update'], 'asked for on a Cipi before 6.1.0, which does not warm after a purge of the site: said, and update Cipi');
    $ok(! in_array('warm', array_column($with(['warm' => 'yes'])->rows('blog'), 'key'), true) && ! in_array('warm', array_column($with(['warm' => true, 'enabled' => false])->rows('blog'), 'key'), true), 'no line where Cipi does not say it, nor with the cache off');

    // The site's own cookies and tracking parameters: said from Cipi 6.0.0, with their commands.
    $rows = $with(['cookies' => ['wmc_current_currency', 'pll_*'], 'params' => ['aff_id'], 'cipi' => '6.3.0'])->rows('blog');
    $ok(array_slice(array_column($rows, 'key'), -4) === ['exclude', 'cookies', 'params', 'cipi'], 'the cookies and the parameters: after the paths, before the version of Cipi');
    $ok(str_starts_with($find($rows, 'Cookies that skip it')['value'], 'wmc_current_currency pll_* — ') && $find($rows, 'Cookies that skip it')['commands'] === ['sudo cipi cache blog cookies add <name>', 'sudo cipi cache blog cookies remove <name>'], 'the cookies that skip the cache, and the commands that add and remove one');
    $ok(str_starts_with($find($rows, 'Tracking parameters')['value'], 'aff_id — ') && $find($rows, 'Tracking parameters')['commands'] === ['sudo cipi cache blog params add <name>', 'sudo cipi cache blog params remove <name>'], 'the parameters that do not change a page, and theirs');
    $rows = $with(['cookies' => [], 'params' => []])->rows('blog');
    $ok(str_starts_with($find($rows, 'Cookies that skip it')['value'], "none of this site's own") && $find($rows, 'Cookies that skip it')['commands'] === ['sudo cipi cache blog cookies add <name>'] && str_starts_with($find($rows, 'Tracking parameters')['value'], "none of this site's own") && $find($rows, 'Tracking parameters')['commands'] === ['sudo cipi cache blog params add <name>'] && ! array_filter(array_column($rows, 'attention')), '…none: said, with the command that adds one and none to remove, and nothing to worry about');
    $keys = array_column($with(['cookies' => ['pll_*']])->rows('blog'), 'key');
    $ok(in_array('cookies', $keys, true) && ! in_array('params', $keys, true), 'Cipi says one and not the other: one line');
    $ok(! array_intersect(['cookies', 'params'], array_column($with([])->rows('blog'), 'key')) && ! array_intersect(['cookies', 'params'], array_column($with(['cookies' => 'pll_*', 'params' => null])->rows('blog'), 'key')) && ! array_intersect(['cookies', 'params'], array_column($with(['cookies' => ['a'], 'params' => ['b'], 'enabled' => false])->rows('blog'), 'key')), 'no line on a Cipi before 6.0.0, for what is not a list, nor with the cache off');
    $st = $with(['cookies' => ['ok_1', 'pll_*', '*', 'a*b', 'a b', '<b>', "x\n", str_repeat('a', 65), 7, ['x']], 'params' => ['aff_id', '9x', 'a*', 'a=b', "y\n", null]]);
    $ok($st->data()['cookies'] === ['ok_1', 'pll_*'] && $st->data()['params'] === ['aff_id'], 'only what Cipi takes as a name is read: no *, no space, no tag, no line end');

    // wp cipi-cache status: a line for each list that has something in it.
    \WP_CLI::$lines = [];
    $settings = new Settings();
    (new \Cipi\Cache\Command(new Purger('blog', fn (array $argv) => [0, in_array('--status', $argv, true) ? (string) json_encode(['cookies' => ['wmc_current_currency', 'pll_*'], 'params' => ['aff_id']] + json_decode($answer, true)) : 'ok']), $settings))->status([], []);
    $ok(in_array('Excluded: /cart* /feed', \WP_CLI::$lines, true) && in_array('Cookies:  wmc_current_currency pll_*', \WP_CLI::$lines, true) && in_array('Params:   aff_id', \WP_CLI::$lines, true), 'wp cipi-cache status: the paths, the cookies and the parameters of the site');
    \WP_CLI::$lines = [];
    (new \Cipi\Cache\Command(new Purger('blog', fn (array $argv) => [0, in_array('--status', $argv, true) ? (string) json_encode(['cookies' => [], 'params' => []] + json_decode($answer, true)) : 'ok']), $settings))->status([], []);
    $ok(! preg_grep('/^(Cookies|Params):/', \WP_CLI::$lines), '…and no line for an empty one');

    // Nearly full: 80% of the size or more, with the command that gives it twice the room.
    $holds = fn (array $change) => $find($with($change)->rows('blog'), 'It holds');
    $ok($holds(['files' => 4127, 'bytes' => 10485760])['value'] === '4,127 copies, 10 MB', 'copies, as after a purge, and a round size without its .0');
    $ok(! $holds(['bytes' => 214748364])['attention'] && $holds(['bytes' => 214748364])['commands'] === [], 'under 80% of 256 MB: what it holds, nothing to do');
    $row = $holds(['bytes' => 214748365]);
    $ok($row['attention'] && str_contains($row['value'], 'nearly full') && $row['commands'] === ['sudo cipi cache blog size 512m'], '80% of 256 MB: nearly full, and the command for 512m');
    $ok($holds(['size' => '512m', 'bytes' => 500 * 1048576])['commands'] === ['sudo cipi cache blog size 1g'] && $holds(['size' => '60g', 'bytes' => 60 * 1073741824])['commands'] === ['sudo cipi cache blog size 100g'], 'twice the size as Cipi takes it: 512m → 1g, and 100g at most');
    $row = $holds(['size' => '100g', 'bytes' => 100 * 1073741824]);
    $ok($row['attention'] && $row['commands'] === [] && str_contains($row['value'], 'largest size'), 'at 100g already: nearly full, and no larger size to ask for');
    $ok(! $holds(['size' => '<b>big</b>', 'bytes' => 1073741824 * 50])['attention'], 'a size that is not one: never nearly full');
    $row = $holds(['storage' => 'memory', 'in_memory' => true, 'bytes' => 250 * 1048576]);
    $ok($row['attention'] && $row['commands'] === ['sudo cipi cache blog size 512m', 'sudo cipi cache blog storage disk'], 'in memory: twice the size, or on disk (a larger size may not fit in the RAM Cipi gives the caches)');
    $row = $holds(['storage' => 'memory', 'in_memory' => false, 'bytes' => 250 * 1048576]);
    $ok($row['attention'] && $row['commands'] === ['sudo cipi cache blog size 512m', 'sudo cipi cache blog storage disk'], 'memory asked for and not mounted: on disk too, as Cipi may refuse the larger size');
    $ok(! $holds(['active' => false, 'bytes' => 250 * 1048576])['attention'] && ! $holds(['suspended' => true, 'bytes' => 250 * 1048576])['attention'], 'nginx not caching, the app suspended: full or not is not what to look at');
    $ok(str_ends_with($with(['bytes' => 250 * 1048576])->line(), '250.0 MB — nearly full') && ! str_contains($with([])->line(), 'nearly full'), 'wp cipi-cache status: nearly full in its line too');
    $ok(Status::larger('256m') === '512m' && Status::larger('768m') === '1536m' && Status::larger('2g') === '4g' && Status::larger('100g') === '' && Status::larger('') === '', 'larger: twice, in m or g, nothing past 100g');
    $row = $find($with(['storage' => 'memory', 'in_memory' => false])->rows('blog'), 'Where');
    $ok($row['attention'] && str_contains($row['value'], 'not mounted') && $row['commands'] === ['sudo cipi cache blog storage memory'], 'memory asked for and not mounted: said, with what to run');
    $rows = $with(['enabled' => false, 'active' => false, 'files' => 0, 'bytes' => 0])->rows('blog');
    $ok(array_column($rows, 'label') === ['Page cache', 'Cipi'] && $rows[0]['attention'] && str_starts_with($rows[0]['value'], 'off') && $rows[0]['commands'] === ['sudo cipi cache blog on'], 'the cache off: said first, with the command that turns it on — and no setting of a cache that is not there');
    $ok($with(['enabled' => false])->line() === 'off', '…in one line: off');
    $row = $with(['suspended' => true, 'active' => false])->rows('blog')[0];
    $ok($row['attention'] && str_contains($row['value'], 'suspended') && $row['commands'] === ['sudo cipi app unsuspend blog'], 'a suspended app: no page is served, and how to bring it back');
    $row = $with(['active' => false])->rows('blog')[0];
    $ok($row['attention'] && str_contains($row['value'], 'nginx is not caching') && $row['commands'] === ['sudo cipi cache blog on'], 'on in the settings and not in nginx: said');

    // What Cipi says is shown as text of the kind it should be, and nothing else of it.
    $st = $with(['ttl' => '10m; rm -rf /', 'size' => '<b>big</b>', 'exclude' => ['/ok*', '<script>', "/x'y", 7, '/feed'], 'files' => '12', 'bytes' => -5, 'cipi' => '5.20.1 <i>', 'storage' => 'tape', 'extra' => 'x']);
    $ok($st->state() === Status::OK && $st->data()['ttl'] === '' && $st->data()['size'] === '' && $st->data()['exclude'] === ['/ok*', '/feed'] && $st->data()['files'] === 0 && $st->data()['bytes'] === 0 && $st->data()['cipi'] === '' && $st->data()['storage'] === 'disk' && ! isset($st->data()['extra']), 'a field that is not what it should be is left out: a time, a size, a path, a number, a version');
    $ok(array_column($st->rows('blog'), 'label') === ['Page cache', 'Where', 'It holds', 'After a deploy', 'Never cached'], '…and so is its line');
    $st = $cipi(0, "sudo: unable to resolve host box\n{$answer}")->status();
    $ok($st->state() === Status::OK && $st->data()['files'] === 412, 'a warning of sudo next to the answer does not hide it');
    $json = '{"enabled":true,"active":true,"size":"256m","cipi":"9.9.9"%s}';
    $plain = Status::fromAnswer(0, sprintf($json, ''));
    $takes = Status::fromAnswer(0, sprintf($json, ',"purge_except":true'));
    $ok($takes->summary()['takesExceptions'] === true && $plain->summary()['takesExceptions'] === false && Status::fromAnswer(0, sprintf($json, ',"purge_except":"yes"'))->summary()['takesExceptions'] === false && Status::fromAnswer(1, '')->summary()['takesExceptions'] === false, 'whether Cipi can leave other sites out of a purge, for the question before it');
    $ok($takes->rows('blog') === $plain->rows('blog') && $takes->line() === $plain->line(), '…no other line changes: the table, WP-CLI, Site Health');

    // A Cipi from before --status: a page it does not know, or nothing to empty.
    $st = $cipi(2, "cipi-cache-clear: not a page of 'blog': --status")->status();
    $rows = $st->rows('blog');
    $ok($st->state() === Status::OLDER && $rows[0]['value'] === 'on' && $rows[1]['commands'] === ['sudo cipi self-update'] && $rows[1]['attention'] && count($rows) === 2, 'an older Cipi, the cache on: on, and update Cipi to see the rest');
    $st = $cipi(0, "The page cache of 'blog' is off — nothing to empty (cipi cache blog on)")->status();
    $rows = $st->rows('blog');
    $ok($st->state() === Status::OLDER && str_starts_with($rows[0]['value'], 'off') && $rows[0]['commands'] === ['sudo cipi cache blog on'] && $rows[1]['commands'] === ['sudo cipi self-update'], 'an older Cipi, the cache off: off, how to turn it on, and update Cipi');
    $ok(! preg_grep('/[0-9]+\.[0-9]+/', array_merge(array_column($rows, 'value'), [$st->line()])), '…without naming a version to update to');
    $st = $cipi(1, 'sudo: a password is required')->status();
    $ok($st->state() === Status::FAILED && $st->rows('blog')[0]['attention'] && str_contains($st->rows('blog')[0]['value'], 'sudo: a password is required') && str_contains($st->line(), 'unknown'), 'Cipi not reached: what sudo said, and nothing made up');
    $row = $st->rows('blog')[0];
    $ok($row['commands'] === ['sudo cipi cache blog off', 'sudo cipi cache blog on', 'sudo cipi self-update'] && $row['notice']['title'] === 'This site cannot reach Cipi: sudo asks for a password' && str_ends_with($row['notice']['text'], 'On the server, one at a time:') && $row['notice']['said'] === '', '…and the commands that put it right, in order: an update alone does nothing on a Cipi that is up to date');
    $ok(str_contains($row['notice']['text'], 'of the app blog.') && str_contains($row['notice']['text'], 'empties the cache') && str_contains($row['notice']['text'], 'older than 5.18.0') && ! str_contains($row['notice']['text'], 'created before'), '…what happens meanwhile, and which Cipi the last one is for; not why the rule is missing, which the site cannot know');
    $row = $cipi(1, '')->status()->rows('blog')[0];
    $ok($row['commands'] === ['sudo -n ' . Purger::HELPER . ' blog --status'] && str_starts_with($row['notice']['text'], 'The command failed, and the server said nothing.'), '…no answer at all: the command to run by hand, to see why');
    $ok(str_starts_with($cipi(0, '')->status()->rows('blog')[0]['notice']['text'], 'The command went through, and'), '…one that did not fail is not said to have failed');
    $row = $cipi(1, "sudo: cipi-cache-clear: command not found\n")->status()->rows('blog')[0];
    $ok($row['commands'] === [] && $row['notice']['said'] === 'sudo: cipi-cache-clear: command not found', '…any other answer: as it is, and no command made up');
    $ok((new Purger('www-data', fn (array $a): array => [0, '']))->status()->rows('www-data')[0]['commands'] === ["define('CIPI_CACHE_APP', 'blog');"], '…not an app name: the line for wp-config.php');
    foreach (['{"enabled":false}', "The page cache of 'blog' is off — nothing to empty"] as $said) {
        $row = $cipi(0, $said)->status()->rows('blog')[0];
        $ok($row['notice']['title'] === 'The page cache is off' && $row['commands'] === ['sudo cipi cache blog on'], 'the page cache off: the notice, and the command that turns it on');
    }
    $st = $cipi(0, '{"enabled":"yes"}')->status();
    $ok($st->state() === Status::FAILED, 'an answer that is not one: not read as a status');
    $st = $cipi(1, $answer)->status();
    $ok($st->state() === Status::FAILED, 'a command that failed is not believed, whatever it printed');

    echo "--- the object cache, as WordPress has it\n";
    $root = dirname(WP_CONTENT_DIR);
    @mkdir(WP_CONTENT_DIR, 0777, true);
    $dropin = WP_CONTENT_DIR . '/object-cache.php';
    $roc = "<?php\n/**\n * Plugin Name: Redis Object Cache Drop-In\n * Version: 3.1.1\n */\n";
    $cipiLines = "/* BEGIN Cipi object cache — managed by `sudo cipi cache blog object`, do not edit */\ndefine( 'WP_REDIS_HOST', '127.0.0.1' );\ndefine( 'WP_REDIS_PORT', 6381 );\ndefine( 'WP_REDIS_PASSWORD', 'secretsecretsecret' );\n/* END Cipi object cache */\n";
    $disabled = "/* BEGIN Cipi object cache — managed by `sudo cipi cache blog object`, do not edit */\ndefine( 'WP_REDIS_DISABLED', true ); // off — on again: sudo cipi cache blog object on\n/* END Cipi object cache */\n";
    // A site: its wp-config.php, its drop-in or none, what the drop-in says.
    $site = function (string $config, ?string $header, mixed $cache = null) use ($root, $dropin): ObjectCache {
        file_put_contents($root . '/wp-config.php', "<?php\n{$config}require_once ABSPATH . 'wp-settings.php';\n");
        $header === null ? @unlink($dropin) : file_put_contents($dropin, $header);
        $GLOBALS['wp']['ext_object_cache'] = $header !== null;
        return ObjectCache::read(WP_CONTENT_DIR, $root . '/', $cache);
    };
    $redis = fn (bool $up) => new class ($up) {
        public function __construct(private bool $up) {}
        public function redis_status(): bool { return $this->up; }
    };
    $on = ['sudo cipi cache blog object on'];
    $off = ['sudo cipi cache blog object off'];
    $row = $site('', null)->row('blog');
    $ok($row === ['key' => 'object', 'label' => 'Object cache', 'value' => 'off — WordPress asks the database every time', 'commands' => $on, 'hint' => '', 'attention' => false], 'no drop-in: off, and the command that turns it on');
    $own = "define( 'WP_REDIS_HOST', 'redis.example.com' );\n";
    $row = $site($own, null)->row('blog');
    $ok($row['commands'] === [] && str_contains($row['hint'], 'WP_REDIS_* lines of its own'), "WP_REDIS_* lines of the site's own: no object on, Cipi refuses it");
    $ok($site("// {$own} # define('WP_REDIS_PORT', 1);\n", null)->row('blog')['commands'] === $on, '…a commented one does not count, as for Cipi');
    // With WP_REDIS_DISABLED, Redis Object Cache's drop-in defines nothing: WordPress does not use it.
    $site($disabled, $roc);
    $GLOBALS['wp']['ext_object_cache'] = false;
    $row = ObjectCache::read(WP_CONTENT_DIR, $root . '/', null)->row('blog');
    $ok($row['value'] === 'off — WordPress asks the database every time' && $row['commands'] === $on, 'Cipi turned it off (WP_REDIS_DISABLED, the drop-in left quiet): off, and on again');
    $row = $site($cipiLines, $roc, $redis(true))->row('blog');
    $ok($row === ['key' => 'object', 'label' => 'Object cache', 'value' => 'on — Redis Object Cache, connected', 'commands' => $off, 'hint' => '', 'attention' => false], "Cipi's lines and Redis Object Cache's drop-in, connected: on, and the command that turns it off");
    $ok(! str_contains((string) json_encode($row), 'secret'), '…and the password is not shown');
    mkdir($root . '/wp');
    $ok(ObjectCache::read(WP_CONTENT_DIR, $root . '/wp/', $redis(true))->row('blog')['commands'] === $off, '…wp-config.php in the folder above, where WordPress looks too');
    touch($root . '/wp-settings.php');
    $ok(ObjectCache::read(WP_CONTENT_DIR, $root . '/wp/', $redis(true))->row('blog')['hint'] === 'Not set up by Cipi', "…but not another WordPress's");
    unlink($root . '/wp-settings.php');
    rmdir($root . '/wp');
    $row = $site($cipiLines, $roc, $redis(false))->row('blog');
    $ok($row['value'] === 'on — Redis Object Cache, not connected' && $row['attention'] && $row['commands'] === ['sudo cipi cache blog object'], 'not connected: in bold, and the command that says what is wrong, not one that drops the cache');
    $row = $site($cipiLines, $roc, new \stdClass())->row('blog');
    $ok($row['value'] === 'on — Redis Object Cache' && $row['commands'] === $off, 'a drop-in that does not say whether it is connected: nothing made up');
    // Where Cipi looks for wp-config.php: the folder served, or the one above.
    $served = $_SERVER['DOCUMENT_ROOT'] ?? null;
    $_SERVER['DOCUMENT_ROOT'] = $root;
    $ok($site('', null)->row('blog')['commands'] === $on, 'wp-config.php in the folder served: object on');
    $_SERVER['DOCUMENT_ROOT'] = WP_CONTENT_DIR;
    $ok($site('', null)->row('blog')['commands'] === $on, '…or in the one above');
    $_SERVER['DOCUMENT_ROOT'] = dirname($root);
    $row = $site('', null)->row('blog');
    $ok($row['commands'] === [] && str_contains($row['hint'], 'this one is elsewhere'), "a WordPress in a subfolder of the site: no object on, Cipi does not find it");
    $_SERVER['DOCUMENT_ROOT'] = $served;
    if ($served === null) {
        unset($_SERVER['DOCUMENT_ROOT']);
    }
    $row = $site($cipiLines . "define( 'WP_REDIS_DISABLED', true );\n", null)->row('blog');
    $ok($row['attention'] && $row['commands'] === [] && str_contains($row['value'], 'lines of its own too') && str_contains($row['hint'], 'Remove those'), "Cipi's lines, and the site's own that win over them: say so, not 'install the plugin'");
    $ok($site('', "<?php\n/*\nPlugin Name: Foo – Drop-In\n*/\n")->row('blog')['value'] === 'on — Foo' && $site('', "<?php\n/*\nPlugin Name: Foo — drop-in\n*/\n")->row('blog')['value'] === 'on — Foo', "a drop-in's name, with a dash before Drop-In");
    $broken = new class {
        public function redis_status(): bool { throw new \RuntimeException('gone'); }
    };
    $ok($site($cipiLines, $roc, $broken)->row('blog')['value'] === 'on — Redis Object Cache', '…and one that fails when asked: the page goes on');
    $row = $site($cipiLines, null)->row('blog');
    $ok(str_starts_with($row['value'], 'off — Cipi set it up') && $row['attention'] && $row['commands'] === [] && str_contains($row['hint'], 'install and activate Redis Object Cache, then Settings → Redis → Enable Object Cache'), "Cipi's lines and no drop-in: what is left to do in WordPress");
    $w['multisite'] = true;
    $ok(str_contains($site($cipiLines, null)->row('blog')['hint'], 'Network Admin → Settings → Redis'), '…on a multisite, in Network Admin');
    $w['multisite'] = false;
    $w['no_file_mods'] = true;
    $row = $site($cipiLines, null)->row('blog');
    $ok($row['attention'] && $row['commands'] === ['wp redis enable'] && ! str_contains($row['hint'], 'Settings') && str_contains($row['hint'], 'commit the plugin and wp-content/object-cache.php'), '…with DISALLOW_FILE_MODS, where that button is greyed out: WP-CLI');
    unset($w['no_file_mods']);
    $row = $site($cipiLines, "<?php\n/*\nPlugin Name: Object Cache Pro (Drop-in)\n*/\n")->row('blog');
    $ok($row['value'] === "on — Object Cache Pro: it does not read Cipi's lines" && $row['attention'] && $row['commands'] === $off, "Cipi's lines and another drop-in: it does not read them");
    $row = $site('', "<?php\n/*\nPlugin Name: Memcached <b>Drop-In</b>\n*/\n")->row('blog');
    $ok($row['value'] === 'on — Memcached' && $row['commands'] === [] && $row['hint'] === 'Not set up by Cipi' && ! $row['attention'], "a drop-in of the site's own: on, its name, no command of Cipi's");
    $row = $site($own, $roc, $redis(true))->row('blog');
    $ok($row['value'] === 'on — Redis Object Cache, connected' && $row['commands'] === [] && $row['hint'] === 'Not set up by Cipi' && ! $row['attention'], "Redis Object Cache on the site's own Redis: connected, not set up by Cipi");
    $row = $site('', $roc, $redis(false))->row('blog');
    $ok($row['value'] === 'on — Redis Object Cache, not connected' && $row['attention'] && $row['commands'] === $on, "Redis Object Cache not connected, with no WP_REDIS_* lines: Cipi can give it a Valkey");
    $row = $site($own, $roc, $redis(false))->row('blog');
    $ok($row['attention'] && $row['commands'] === [] && str_contains($row['hint'], 'WP_REDIS_* lines of its own'), '…and with lines of its own, which Cipi does not write over: no command');
    foreach ([[$own . $cipiLines, true], [$cipiLines . $own, false]] as [$both, $connects]) {
        $row = $site($both, $roc, $redis($connects))->row('blog');
        $ok($row['attention'] && $row['commands'] === [] && str_contains($row['value'], ($connects ? ', connected' : ', not connected') . ': wp-config.php has WP_REDIS_* lines of its own beside Cipi') && str_contains($row['hint'], 'Remove those'),
            "the site's own lines beside Cipi's, on and " . ($connects ? '' : 'not ') . "connected: not said to be fine, it can be the site's Redis");
    }
    $row = $site('', "<?php\n// no header\n")->row('blog');
    $ok($row['value'] === 'on — object-cache.php', 'a drop-in without a name: its file');

    // In the card: before the version of Cipi, whatever Cipi said.
    $objects = $site('', null);
    $ok(array_column($cipi(0, $answer)->status()->rows('blog', $objects), 'label') === ['Page cache', 'A page is kept', 'Size', 'Where', 'It holds', 'After a deploy', 'Never cached', 'Object cache', 'Cipi'], 'the card: the object cache before the version of Cipi');
    $own = substr($answer, 0, -1) . ',"cookies":["wmc_*"],"params":[]}';
    $ok(array_slice(array_column($cipi(0, $own)->status()->rows('blog', $objects), 'label'), -5) === ['Never cached', 'Cookies that skip it', 'Tracking parameters', 'Object cache', 'Cipi'], "…and after the site's own cookies and parameters");
    $ok(array_column($cipi(1, 'sudo: a password is required')->status()->rows('blog', $objects), 'label') === ['Page cache', 'Object cache'], '…and there when Cipi is not reached: WordPress says it');
    $ok($cipi(1, 'sudo: a password is required')->status()->rows('blog', $objects)[1]['commands'] === [], '…without a command: a server Cipi does not answer on may not have one');
    $GLOBALS['wp_object_cache'] = $redis(true);
    $site($cipiLines, $roc);
    $page = new Purger('blog', fn (array $argv) => [0, in_array('--status', $argv, true) ? $answer : 'purged'], fn () => null);
    $shown = array_column((new Admin($page, $settings))->boot()['cache'], 'value', 'label')['Object cache'] ?? '';
    $ok(str_starts_with($shown, 'on — Redis Object Cache, connected'), 'the page shows it when it opens');
    $shown = array_column((new Api($page, $settings))->check()['cache'], 'value', 'label')['Object cache'] ?? '';
    $ok(str_starts_with($shown, 'on — Redis Object Cache, connected'), '…and Check the connection reads it again');
    $shown = array_column((new Api($page, $settings))->purge()['cache'], 'value', 'label')['Object cache'] ?? '';
    $ok(str_starts_with($shown, 'on — Redis Object Cache, connected'), '…and the answer to a purge keeps the line on the page');
    unset($GLOBALS['wp_object_cache']);

    echo "--- the object cache on Bedrock and Radicle: the .env\n";
    // A repository: the folder served, the content folder, the file in Git that reads the .env.
    $layouts = ['Bedrock' => ['web', 'app', 'config/application.php'], 'Radicle' => ['public', 'content', 'bedrock/application.php']];
    $envLines = "# BEGIN Cipi object cache — managed by `sudo cipi cache blog object`, do not edit\nWP_REDIS_HOST='127.0.0.1'\nWP_REDIS_PORT=6381\nWP_REDIS_PASSWORD='secretsecretsecret'\n# END Cipi object cache\n";
    $envOff = "# BEGIN Cipi object cache — managed by `sudo cipi cache blog object`, do not edit\nWP_REDIS_DISABLED=true\n# END Cipi object cache\n";
    $reads = "Config::define('WP_REDIS_HOST', env('WP_REDIS_HOST'));\n";
    $repo = $root . '/repo';
    foreach ($layouts as $name => [$web, $app, $file]) {
        $served = "{$repo}/{$web}";
        $drop = "{$served}/{$app}/object-cache.php";
        mkdir("{$served}/{$app}", 0777, true);
        mkdir("{$served}/wp");
        mkdir(dirname("{$repo}/{$file}"));
        file_put_contents("{$served}/wp-config.php", "<?php\nrequire_once dirname(__DIR__) . '/vendor/autoload.php';\nrequire_once dirname(__DIR__) . '/{$file}';\nrequire_once ABSPATH . 'wp-settings.php';\n");
        $roots = function (?string $env, string $project, ?string $header, mixed $cache = null) use ($repo, $served, $app, $file, $drop): ObjectCache {
            $env === null ? @unlink("{$repo}/.env") : file_put_contents("{$repo}/.env", "WP_ENV='production'\n" . $env);
            file_put_contents("{$repo}/{$file}", "<?php\nuse Roots\\WPConfig\\Config;\n{$project}Config::apply();\n");
            $header === null ? @unlink($drop) : file_put_contents($drop, $header);
            $GLOBALS['wp']['ext_object_cache'] = $header !== null;
            return ObjectCache::read("{$served}/{$app}", "{$served}/wp/", $cache);
        };
        $row = $roots('', '', null)->row('blog', true, '6.0.0');
        $ok($row['value'] === 'off — WordPress asks the database every time' && $row['commands'] === $on && $row['hint'] === '', "{$name}: off, and the command that turns it on");
        foreach (['5.34.0', ''] as $older) {
            $row = $roots('', '', null)->row('blog', true, $older);
            $ok($row['commands'] === ['sudo cipi self-update'] && str_contains($row['hint'], 'from Cipi 6.0.0'), "{$name}, a Cipi " . ($older ?: 'that does not say its version') . ': it refuses object on there — update it');
        }
        $row = $roots('', '', null)->row('blog', false);
        $ok($row['commands'] === [] && $row['hint'] === '', "{$name}, Cipi not reached: no command, no version made up");
        $row = $roots($envLines, '', null)->row('blog', true, '6.0.0');
        $ok($row['attention'] && $row['value'] === 'off — Cipi set it up, and the project does not read it yet' && $row['commands'] === ['sudo cipi cache blog object'] && str_contains($row['hint'], "in {$file}:"), "{$name}, Cipi's lines in the .env and a project that does not read them: which file, and the command that prints the lines");
        $row = $roots($envLines, '', $roc, $redis(true))->row('blog', true, '6.0.0');
        $ok($row['attention'] && str_ends_with($row['value'], "connected: the project does not read Cipi's lines yet"), "{$name}, connected without them: not to the app's own Valkey, so not said to be fine");
        $w['no_file_mods'] = true;
        $row = $roots($envLines, $reads, null)->row('blog', true, '6.0.0');
        $ok($row['attention'] && $row['commands'] === ['wp redis enable'] && str_contains($row['hint'], "Commit {$web}/{$app}/object-cache.php,") && ! str_contains($row['hint'], 'wp-content') && ! str_contains($row['hint'], 'composer require'), "{$name}, the project reads them: WP-CLI, and the drop-in's own path to commit");
        unset($w['no_file_mods']);
        $row = $roots($envLines, $reads, null)->row('blog', true, '6.0.0');
        $ok($row['commands'] === [] && str_contains($row['hint'], 'Enable Object Cache. Commit ') && ! str_contains($row['hint'], 'install and activate'), '…and the button where WordPress may write files');
        $row = $roots($envLines, $reads, $roc, $redis(true))->row('blog', true, '6.0.0');
        $ok($row === ['key' => 'object', 'label' => 'Object cache', 'value' => 'on — Redis Object Cache, connected', 'commands' => $off, 'hint' => '', 'attention' => false], "{$name}: on, connected, and the command that turns it off — no password shown");
        $ok($roots($envLines, $reads, $roc, $redis(false))->row('blog', true, '6.0.0')['commands'] === ['sudo cipi cache blog object'], '…not connected: the command that says what is wrong');
        $ok($roots($envOff, $reads, null)->row('blog', true, '6.0.0')['commands'] === $on, "{$name}, turned off by Cipi (WP_REDIS_DISABLED): on again");
        $row = $roots("export WP_REDIS_HOST=redis.example.com\n", $reads, null)->row('blog', true, '6.0.0');
        $ok($row['commands'] === [] && str_contains($row['hint'], 'the .env has WP_REDIS_* lines of its own'), "{$name}, WP_REDIS_* of the project's own in the .env: no object on, Cipi refuses it");
        $ok($roots("# WP_REDIS_HOST=redis.example.com\n", $reads, null)->row('blog', true, '6.0.0')['commands'] === $on, '…a commented one does not count');
        $row = $roots($envLines . "WP_REDIS_PORT=1\n", $reads, null)->row('blog', true, '6.0.0');
        $ok($row['attention'] && $row['commands'] === [] && str_contains($row['value'], 'the .env has WP_REDIS_* lines of its own too'), "…beside Cipi's: say so");
        $row = $roots("WP_REDIS_HOST=redis.example.com\n" . $envLines, $reads, $roc, $redis(true))->row('blog', true, '6.0.0');
        $ok($row['attention'] && $row['commands'] === [] && str_contains($row['value'], 'connected: the .env has WP_REDIS_* lines of its own'), '…and when it is on, too');
        $row = $roots(null, $reads, null)->row('blog', true, '6.0.0');
        $ok($row['commands'] === [] && str_contains($row['hint'], "the project's .env"), "{$name} without a .env: no object on, Cipi has nowhere to write");
        foreach ([$drop, "{$repo}/{$file}", "{$served}/wp-config.php"] as $f) {
            @unlink($f);
        }
        array_map('rmdir', ["{$served}/{$app}", "{$served}/wp", $served, dirname("{$repo}/{$file}"), $repo]);
    }
    // The version comes from Cipi's answer.
    $oldest = new ObjectCache(false, '', false, null, false, false, false, 'config/application.php');
    $row = array_column($cipi(0, '{"enabled":true,"cipi":"5.34.0"}')->status()->rows('blog', $oldest), null, 'key')['object'];
    $ok($row['commands'] === ['sudo cipi self-update'], 'the card gives the line the version Cipi said');
    eval('namespace Roots\\WPConfig; final class Config {}');
    $ok(str_contains($site('', null)->row('blog', true, '6.0.0')['hint'], "the project's .env"), "Bedrock's configuration class loaded, whatever wp-config.php looks like: the .env is what counts");
    @unlink($dropin);
    @unlink($root . '/wp-config.php');
    @rmdir(WP_CONTENT_DIR);
    @rmdir($root);
    $asked = [];
    $st = (new Purger('www-data', function (array $argv) use (&$asked) { $asked[] = $argv; return [0, '{}']; }))->status();
    $ok($asked === [] && $st->state() === Status::FAILED && str_contains($st->output(), 'Not an app name'), 'a user that is not a Cipi app name: nothing runs');
    $ok(Status::duration('1s') === '1 second' && Status::duration('30s') === '30 seconds' && Status::duration('1d') === '1 day' && Status::duration('7d') === '7 days' && Status::size('16m') === '16 MB'
        && Status::bytes(0) === '0 B' && Status::bytes(2048) === '2 KB' && Status::bytes(1073741824 * 3) === '3.0 GB', 'seconds, days, megabytes, bytes: in words');

    echo "--- cipi_cache_purged: after Cipi purged\n";
    $told = [];
    $listen = function () use (&$told): void {
        $GLOBALS['wp']['actions']['cipi_cache_purged'] = [function (array $pages, array $result) use (&$told): void { $told[] = [$pages, $result]; }];
    };
    $w['actions'] = [];
    $listen();
    $ran = [];
    $p = new Purger('blog', $runner);
    $p->addMany(['/b/*', '/a/'], Reason::of('comment', 'x'));
    $r = $p->flush();
    $ok(count($told) === 1 && $told[0][0] === ['/a/', '/b/*'] && $told[0][1] === $r && $r['ok'] && $r['reasons'] === [['comment', 'x']], 'pages purged: told once, with the pages as Cipi got them and the result the log has');
    $told = [];
    $ran = [];
    for ($i = 0; $i < 600; $i++) {
        $p->add("/p{$i}/");
    }
    $p->flush();
    $ok(count($ran) === 2 && count($told) === 1 && count($told[0][0]) === 600, 'pages sent in two calls: told once, with all of them');
    $told = [];
    $p->add('/a/');
    $p->everything(Reason::of('menu_updated'));
    $p->flush();
    $ok(count($told) === 1 && $told[0][0] === ['/*'] && $told[0][1]['everything'] === true && $told[0][1]['pages'] === [], 'every page: told once, with /* and everything true');
    $told = [];
    $ran = [];
    $p->flush();
    $ok($ran === [] && $told === [], 'nothing collected: nothing runs, nobody is told');
    $failing = new Purger('blog', fn (array $a) => [1, 'sudo: a password is required']);
    $failing->add('/a/');
    $ok(! $failing->flush()['ok'] && $told === [], 'Cipi answered with an error: nobody is told (the page is still in its cache)');
    $calls = 0;
    $half = new Purger('blog', function (array $a) use (&$calls): array { return ++$calls === 1 ? [0, 'ok'] : [1, 'failed']; });
    for ($i = 0; $i < 600; $i++) {
        $half->add("/p{$i}/");
    }
    $ok(! $half->flush()['ok'] && $calls === 2 && $told === [], 'the second of two calls failed: nobody is told, Cipi did not purge everything it was asked');
    $none = new Purger('blog', fn (array $a) => [127, 'PHP may not run commands here (proc_open and exec are disabled)']);
    $none->add('/a/');
    $none->flush();
    $bad = new Purger('Not An App', $runner);
    $bad->add('/a/');
    $bad->flush();
    $ok($told === [] && $ran === [], 'PHP may not run commands, or the app is not one: nobody is told');
    $api = new Api(new Purger('blog', $runner), $settings);
    $api->check();
    $ok($told === [] && $ran !== [], 'a connection check: Cipi is asked, its page does not exist, nobody is told');
    $ran = [];
    (new Purger('blog', $runner))->probe();
    (new Health(new Purger('blog', $runner), $settings))->run();
    $ok($told === [] && count($ran) >= 2, 'a probe, Site Health: Cipi is asked, nobody is told');
    $api->purge(new \WP_REST_Request(['path' => '/hello-world/']));
    $ok(count($told) === 1 && $told[0][0] === ['/hello-world/'], 'a page purged by hand: told');
    $GLOBALS['wp']['actions']['cipi_cache_purged'][] = function (): void { throw new \RuntimeException('CDN timed out'); };
    $phpLog = tempnam(sys_get_temp_dir(), 'cipi');
    $was = ini_set('error_log', $phpLog);
    $r = $api->purge(new \WP_REST_Request(['path' => '/hello-world/']));
    ini_set('error_log', (string) $was);
    $ok(str_contains((string) file_get_contents($phpLog), 'Cipi Cache: After the purge, a cipi_cache_purged callback failed: RuntimeException: CDN timed out'), 'a callback that throws: PHP\'s log says so, with the class of what was thrown');
    unlink($phpLog);
    $ok(is_array($r) && $r['ok'] && $settings->log()[0]['ok'] === true && str_contains($settings->log()[0]['output'], 'cipi_cache_purged callback failed: RuntimeException: CDN timed out') && str_contains($r['log'][0]['output'], 'CDN timed out'),
        '…the purge still answers ok, is logged, and the log says what the callback threw');
    $listen();
    $told = [];
    (new Hooks($p, $settings))->register();
    do_action('transition_post_status', 'publish', 'publish', $w['posts'][10]);
    do_action('post_updated', 10, $w['posts'][10], $w['posts'][10]);
    $ok($told === [], 'while the request is going on: nobody is told yet');
    do_action('shutdown');
    $ok(count($told) === 1 && in_array('/hello-world/*', $told[0][0], true) && $told[0][1]['reasons'] === [['post_updated', 'post', 'hello-world']], 'a post saved: told once, at the end of the request, with why');
    $w['multisite'] = true;
    $w['actions'] = [];
    $listen();
    $told = [];
    $net = new Purger('blog', $runner, $siteOf);
    $net->add(Rules::path(home_url('/hello/')));
    $net->flush();
    $net->everything(Reason::of('menu_updated'));
    $net->flush();
    $net->everything(Reason::of('upgrade'), true);
    $net->flush();
    $ok($told[0][0] === ['https://blog.example.com/hello/'] && $told[1][0] === ['https://blog.example.com/*'] && $told[1][1]['sites'] === ['https://blog.example.com/*'] && ! $told[1][1]['everything'], 'multisite: a page is a URL of the site; every page of the site, its prefix (in sites too)');
    $ok($told[2][0] === ['/*'] && $told[2][1]['everything'] === true, 'multisite: every page of every site is /*, everything true');
    $w['multisite'] = false;
    $w['actions'] = [];
    $ran = [];

    echo "--- the Cipi Cache page\n";
    $s = Settings::sanitize(['enabled' => false, 'mode' => 'all', 'always' => ['/a/', ' /b/* ', 'not a page', '/a/']]);
    $ok($s === ['enabled' => false, 'mode' => 'all', 'always' => ['/a/', '/b/*'], 'never' => [], 'site_wide' => Settings::groups(null)], 'the settings from the REST API: the pages as a list, cleaned the same way');
    $ok(Settings::sanitize(['always' => "/a/\n/b/"])['always'] === ['/a/', '/b/'], '…or as lines of text, as before');
    $ok(Settings::sanitize(null) === Settings::defaults(), 'nothing sent, on a site that never saved: the defaults, not an error');
    $all = array_fill_keys(['menus', 'widgets', 'theme', 'templates', 'settings', 'updates', 'translations', 'plugins'], true);
    $ok(Settings::groups(null) === $all && array_keys(Settings::SITE_WIDE) === array_keys($all) && Settings::defaults()['site_wide'] === $all, 'what is on every page, in groups: all on for a site that never chose');
    $ok(Settings::sanitize(['site_wide' => ['translations' => false, 'menus' => '0', 'widgets' => 1, 'unknown' => false]])['site_wide'] === array_merge($all, ['menus' => false, 'translations' => false])
        && Settings::sanitize(['site_wide' => 'x'])['site_wide'] === $all, '…a group turned off stays off, one left out is on, one this does not know is not kept');
    $schema = Settings::schema()['properties']['site_wide'];
    $ok($schema['type'] === 'object' && array_keys($schema['properties']) === array_keys($all) && $schema['additionalProperties'] === false && $schema['properties']['menus'] === ['type' => 'boolean'], '…and the REST schema takes each group as a boolean, nothing else');
    $ok(Settings::schema()['properties']['mode']['enum'] === ['smart', 'all'] && Settings::schema()['additionalProperties'] === false, 'the REST schema takes the modes it knows, nothing else');

    // A save that names only some settings (REST, update_option, WP-CLI) changes those, and keeps the rest.
    $saved = ['enabled' => true, 'mode' => 'all', 'always' => ['/landing/', '/events/*'], 'never' => ['/quote/'], 'site_wide' => array_merge($all, ['menus' => false])];
    $w['options'][Settings::OPTION] = $saved;
    $ok(Settings::sanitize(['mode' => 'smart']) === array_merge($saved, ['mode' => 'smart']), 'the mode alone: purging stays on, "Also purge" and the groups as they were');
    $ok(Settings::sanitize(['enabled' => false]) === array_merge($saved, ['enabled' => false]), 'purging off alone: the mode, "Also purge" and the groups kept');
    $ok(Settings::sanitize(['always' => ['/shop/']]) === array_merge($saved, ['always' => ['/shop/']]), '"Also purge" alone: the rest kept');
    $ok(Settings::sanitize([]) === $saved && Settings::sanitize(null) === $saved && Settings::sanitize('all') === $saved && Settings::sanitize(false) === $saved, 'nothing named, or not settings at all: nothing changes');
    $ok(Settings::sanitize(['always' => []])['always'] === [] && Settings::sanitize(['always' => ''])['always'] === [] && Settings::sanitize(['always' => null])['always'] === [], '"Also purge" sent empty: emptied');
    $ok(Settings::sanitize(['enabled' => ''])['enabled'] === false && Settings::sanitize(['enabled' => null])['enabled'] === false, 'enabled sent empty: off');
    $ok(Settings::sanitize(['mode' => 'weird'])['mode'] === 'all' && Settings::sanitize(['mode' => ''])['mode'] === 'all', 'a mode it does not know: the saved one stays');
    $ok(Settings::sanitize(['site_wide' => ['widgets' => false]])['site_wide'] === array_merge($all, ['menus' => false, 'widgets' => false]), 'one group alone: the others as saved');
    $ok(Settings::sanitize(['site_wide' => ['menus' => true]])['site_wide'] === $all, '…and a group named on is on again');
    $ok(Settings::sanitize(['site_wide' => []])['site_wide'] === $saved['site_wide'] && Settings::sanitize(['site_wide' => 'x'])['site_wide'] === $saved['site_wide'], 'no group named: the groups as saved');
    // Written past sanitize() (the plugin off, the database by hand): read as it would have been saved.
    $w['options'][Settings::OPTION] = ['always' => "/a/\n/b/"];
    $ok((new Settings())->alwaysPurge() === ['/a/', '/b/'] && Settings::sanitize(['mode' => 'all'])['always'] === ['/a/', '/b/'], '"Also purge" saved as lines of text: the mode alone keeps the two pages, not one made of both');
    $w['options'][Settings::OPTION] = ['always' => ['shop', '/a/', ['/q/'], new \stdClass()]];
    $ok(Settings::sanitize(['mode' => 'all'])['always'] === ['/a/'] && Settings::sanitize(['always' => ['/c/']])['always'] === ['/c/'], '…or as a list with things that are not pages: the page kept, and a save repairs it');
    $w['options'][Settings::OPTION] = $saved;
    $ok(Settings::sanitize(['always' => new \stdClass()])['always'] === [], '"Also purge" sent as an object: no page, not an error');
    $once = Settings::sanitize(['mode' => 'smart']);
    $w['options'][Settings::OPTION] = [];
    $ok(Settings::sanitize($once) === $once, 'sanitized again when the option is created: the same');
    $ok(Settings::sanitize(['mode' => 'all']) === array_merge(Settings::defaults(), ['mode' => 'all']), 'the first save of a site, the mode alone: purging on, as by default');

    // "Also purge": a line that is not kept is said, with why — not dropped in silence.
    $notPage = 'not a path: start it with a slash (/shop/), or type the full URL (https://…)';
    $lines = Settings::lines("/a/\n\n  shop  \nwww.example.com/x/\n/a/\n /b/* \n");
    $ok($lines['kept'] === ['/a/', '/b/*'] && $lines['not_saved'] === [['line' => 'shop', 'why' => $notPage], ['line' => 'www.example.com/x/', 'why' => $notPage]], 'lines that are not pages: not saved and said, trimmed; empty lines and a line typed twice are not');
    $many = array_map(static fn (int $i): string => "/p{$i}/", range(1, 52));
    $lines = Settings::lines(array_merge($many, ['/p1/', '/p52/']));
    $ok($lines['kept'] === array_slice($many, 0, 50) && array_column($lines['not_saved'], 'line') === ['/p51/', '/p52/'] && str_starts_with($lines['not_saved'][0]['why'], 'only 50 pages are kept'), 'past 50 pages: each one not saved is said, once; a repeat of a kept one is not');
    $ok(Settings::lines(['nope', 'nope'])['not_saved'] === [['line' => 'nope', 'why' => $notPage]] && Settings::lines(null) === ['kept' => [], 'not_saved' => []], '…a bad line typed twice is said once; no lines, nothing to say');
    $why = array_column(Settings::lines(['https://exämple.com/x/', '/' . str_repeat('a', 2100)])['not_saved'], 'why');
    $ok($why === ['not an address Cipi can purge: type its path alone (/shop/)', 'too long for a path'], 'a full URL or a path that cannot be purged: not told it is not one');
    $ok(Settings::sanitize(['always' => ['/a/', 'shop']])['always'] === ['/a/'], '…and the good lines are saved, the bad ones do not stop them');

    // Saved, and never purged on this site: kept, and said. What the purge does with each is the measure.
    $never = static fn (array $pages): array => array_column(Settings::neverPurged($pages), 'line');
    $ok($never(['/a/', '/*', 'https://old.example.org/x/', 'https://www.blog.example.com/*', 'https://old.example.org/*']) === ['https://old.example.org/*'], 'a single site: every page of another domain is never purged; a page of one is, as its path');
    $w['multisite'] = true;
    $ok($never(['/a/', '/*', 'https://blog.example.com/x/', 'https://shop.example.com/x/']) === ['https://shop.example.com/x/'], 'a multisite: a page of another site is never purged');
    $w['home'] = 'https://example.com/shop';
    $typed = ['/landing/', '/shop/landing/', 'https://example.com/shop/x/', 'https://example.com/x/'];
    $ok(Settings::neverPurged($typed) === array_map(static fn (string $line): array => ['line' => $line, 'why' => 'not a page of this site, whose pages are under https://example.com/shop/'], ['/landing/', 'https://example.com/x/']), '…of a site in a folder: a path outside the folder too, with where its pages are');
    $ok(Settings::sanitize(['always' => $typed])['always'] === $typed, '…and a save keeps them: a site that changes address, or a copy of it, does not lose its pages');
    $w['options'][Settings::OPTION] = ['always' => $typed];
    $ok(array_column((new Admin(new Purger('blog', $runner), $settings))->boot()['neverPurged'], 'line') === ['/landing/', 'https://example.com/x/'], '…those saved before are said when the page opens, without a save');
    $w['options'][Settings::OPTION] = [];


    // The answer of /wp/v2/settings says them, beside the settings.
    $api = new Api(new Purger('blog', $runner), $settings);
    $w['filters']['rest_request_after_callbacks'] = $w['filter_args']['rest_request_after_callbacks'] = [];
    $api->register();
    $ok(count($w['filters']['rest_request_after_callbacks']) === 1 && $w['filter_args']['rest_request_after_callbacks'] === [3], 'the plugin reads the answer of the REST API, and asks for the request with it: without, every request of the site would fail');
    $answer = ['title' => 'Test', 'cipi_cache' => ['always' => ['/a/', '/shop/a/']]];
    $sent = ['cipi_cache' => ['always' => ['/a/', 'shop', '/shop/a/']]];
    $idle = ['line' => '/a/', 'why' => 'not a page of this site, whose pages are under https://example.com/shop/'];
    $said = $api->saved($answer, [], new \WP_REST_Request($sent, 'POST', '/wp/v2/settings'));
    $ok($said === $answer + ['cipi_cache_not_saved' => [['line' => 'shop', 'why' => $notPage]], 'cipi_cache_never_purged' => [$idle]], 'a save with a line that is not kept and one never purged: the answer is as before, plus each and why');
    $w['home'] = 'https://blog.example.com';
    $w['multisite'] = false;
    $said = $api->saved($answer, [], new \WP_REST_Request($sent, 'POST', '/wp/v2/settings'));
    $ok($said === $answer + ['cipi_cache_not_saved' => [['line' => 'shop', 'why' => $notPage]]], '…one that is not kept alone: that field alone');
    $ok($api->saved($answer, [], new \WP_REST_Request($sent, 'PUT', '/wp/v2/settings')) === $said && $api->saved($answer, [], new \WP_REST_Request($sent, 'PATCH', '/wp/v2/settings')) === $said, '…with PUT and PATCH too');
    $untouched = [
        [$sent, 'GET', '/wp/v2/settings'],
        [$sent, 'POST', '/wp/v2/posts'],
        [['cipi_cache' => ['always' => ['/a/']]], 'POST', '/wp/v2/settings'],
        [['cipi_cache' => ['mode' => 'all']], 'POST', '/wp/v2/settings'],
        [['cipi_cache' => null], 'POST', '/wp/v2/settings'],
        [['title' => 'x'], 'POST', '/wp/v2/settings'],
    ];
    $ok(array_filter($untouched, static fn (array $r): bool => $api->saved($answer, [], new \WP_REST_Request(...$r)) !== $answer) === [], 'nothing to say, another setting, another route or a read: the answer as it was');
    $error = new \WP_Error('rest_invalid_param');
    $ok($api->saved($error, [], new \WP_REST_Request($sent, 'POST', '/wp/v2/settings')) === $error, 'a save refused: the error as it was');

    $ok(Admin::checked(['ok' => true, 'output' => "Page cache of 'blog': 0 file(s) purged"], 'blog')['state'] === 'ok', 'a check: Cipi answers');
    $off = Admin::checked(['ok' => true, 'output' => "The page cache of 'blog' is off"], 'blog');
    $ok($off['state'] === 'off' && str_contains($off['text'], 'sudo cipi cache blog on'), 'a check: the page cache is off, and how to turn it on');
    $ok(Admin::checked(['ok' => false, 'output' => 'sudo: a password is required'], 'blog')['state'] === 'error', 'a check: Cipi not reached');
    $_GET = ['page' => 'cipi-cache', 'tab' => 'log'];
    $ok(Admin::currentTab() === 'log' && (new Admin(new Purger('blog', $runner), $settings))->submenuFile('cipi-cache', 'cipi-cache') === 'admin.php?page=cipi-cache&tab=log', 'the page opens on the tab of its address, and the menu marks its entry');
    $_GET = ['page' => 'cipi-cache', 'tab' => 'nope'];
    $ok(Admin::currentTab() === 'overview' && (new Admin(new Purger('blog', $runner), $settings))->submenuFile('cipi-cache', 'cipi-cache') === 'cipi-cache', '…a tab it does not have: the overview');
    $_GET = ['page' => 'cipi-cache', 'tab' => ['log']];
    $ok(Admin::currentTab() === 'overview', '…?tab[]=: the overview, not an error');
    $_GET = [];
    $ok(Admin::tabUrl('overview') === Admin::pageUrl() && str_ends_with(Admin::tabUrl('server'), '/wp-admin/admin.php?page=cipi-cache&tab=server'), 'a tab\'s address: the page for the overview, ?tab= for the others');
    $on = '{"enabled":true,"active":true,"supported":true,"ttl":"10m","size":"256m","files":4127,"bytes":241172480}';
    $ok(Admin::answered(Status::fromAnswer(0, $on), 'blog')['state'] === 'ok', 'the page opens: Cipi answered --status, so it is connected');
    $ok(Admin::answered(Status::fromAnswer(0, '{"enabled":false}'), 'blog')['state'] === 'off', '…connected, with the page cache off');
    $ok(Admin::answered(Status::fromAnswer(2, "cipi-cache-clear: not a page of 'blog': --status"), 'blog')['state'] === 'ok', '…connected to a Cipi too old to say more');
    $gone = Admin::answered(Status::fromAnswer(1, 'sudo: a password is required'), 'blog');
    $ok($gone['state'] === 'error' && str_contains($gone['text'], 'a password is required'), '…not reached, with what sudo said');
    $sum = Status::fromAnswer(0, $on)->summary();
    $ok($sum['state'] === 'on' && $sum['ttl'] === '10 minutes' && $sum['max'] === 268435456 && $sum['used'] === 241172480 && $sum['pages'] === 4127 && $sum['nearlyFull'], 'at a glance: on, kept 10 minutes, 230 MB of 256 MB, nearly full');
    $ok($sum['canGrow'] && ! Status::fromAnswer(0, '{"enabled":true,"active":true,"size":"100g","bytes":100000000000}')->summary()['canGrow'], '…a larger size is there to take, but not at 100g, the largest Cipi takes');
    $ok(Status::fromAnswer(1, 'nope')->summary()['state'] === 'unknown' && Status::fromAnswer(0, '{"enabled":true,"active":true,"suspended":true}')->summary()['state'] === 'suspended', '…unknown when Cipi did not say; suspended');

    $empty = Admin::checked(['ok' => false, 'output' => ''], 'blog');
    $ok($empty['state'] === 'error' && $empty['text'] === 'Cipi could not be reached: the command failed, and the server said nothing.', 'a check that fails with no answer: says so, not a sentence cut short');

    // wp cipi-cache status asks Cipi with a page of its own: what this request queued stays queued.
    $ran = [];
    $purger->add('/queued-by-a-change/', 'post_updated');
    \WP_CLI::$lines = [];
    (new \Cipi\Cache\Command($purger, $settings))->status([], []);
    $ok(in_array(['sudo', '-n', Purger::HELPER, 'blog', '/cipi-cache-check-abcdefgh/'], $ran, true) && ! in_array('/queued-by-a-change/', array_merge(...$ran), true), 'wp cipi-cache status: one page that does not exist, never the queued ones');
    $ok($purger->pages() === ['/queued-by-a-change/'], '…which are still queued, to be purged and logged at the end of the request');
    $cipiLine = fn (): string => (string) current(array_filter(\WP_CLI::$lines, static fn (string $l): bool => str_starts_with($l, 'Cipi:')));
    $ok(str_starts_with($cipiLine(), "Cipi:     Page cache of 'blog'"), '…and the line says what Cipi answered');
    $purger->flush();
    \WP_CLI::$lines = [];
    (new \Cipi\Cache\Command(new Purger('blog', fn (array $argv): array => [1, '']), $settings))->status([], []);
    $ok($cipiLine() === 'Cipi:     not reached — the command failed, and the server said nothing', 'wp cipi-cache status, no answer at all: says so, not a line cut short');
    $ran = [];
    // What a purge did, from Cipi's own answers (cipi-cache-clear).
    $purged = fn (string $output, array $pages = [], array $sites = [], bool $ok = true): string => Admin::purged(['ok' => $ok, 'everything' => $pages === [], 'sites' => $sites, 'pages' => $pages, 'output' => $output]);
    $files = fn (int $n, int $pages = 1): string => "Page cache of 'blog': {$n} file(s) purged for {$pages} page(s)";
    $isOff = "The page cache of 'blog' is off — nothing to empty (cipi cache blog on)";
    $shop = ['https://shop.example.com/*'];
    $ok($purged("Page cache of 'blog' emptied — 412 page(s)") === 'Every cached page was purged.' && $purged($files(9), $shop, $shop) === 'Every cached page of this site was purged.', 'a purge in a sentence: every page, or every page of this site on a multisite');
    $ok($purged($files(1), ['/a/']) === '1 page purged from the cache.' && $purged($files(4), ['/a/']) === '1 page purged from the cache.', '…one page named is one page, however many files it is (http and https, each domain, ?utm_…)');
    // One page in two copies and one not in the cache, or two pages: Cipi's answer is the same.
    $ok($purged($files(2, 2), ['/a/', '/b/']) === '2 cached copies purged: a page can have more than one.' && $purged($files(4), ['/hello/*']) === '4 cached copies purged: a page can have more than one.', '…more pages, or a prefix: the copies Cipi counted, not called pages');
    $ok($purged($files(1, 2), ['/a/', '/b/']) === '1 page purged from the cache.' && $purged($files(1), ['/blog/*']) === '1 page purged from the cache.', '…one copy can only be one page');
    $ok($purged($isOff) === 'The page cache is off on the server: there was nothing to purge.' && $purged($isOff, ['/a/']) === $purged($isOff) && $purged($isOff, $shop, $shop) === $purged($isOff), '…the page cache off: nothing was purged, and it says so');
    $ok($purged("Page cache of 'blog' emptied — 0 page(s)") === 'The cache was already empty: there was nothing to purge.'
        && $purged($files(0), ['/a/']) === 'That page was not in the cache: there was nothing to purge.'
        && $purged($files(0), ['/blog/*']) === 'Nothing to purge: none of the pages asked for was in the cache.'
        && $purged($files(0, 2), ['/a/', '/b/']) === 'Nothing to purge: none of the pages asked for was in the cache.'
        && $purged($files(0), $shop, $shop) === 'No page of this site was in the cache: there was nothing to purge.', '…pages not in the cache: said in words, and not an error');
    $ok($purged($files(500, 500) . "\n" . $files(0, 20), array_fill(0, 520, '/x/*')) === '500 cached copies purged: a page can have more than one.' && $purged("sudo: unable to resolve host x\n" . $files(2), ['/x/*']) === '2 cached copies purged: a page can have more than one.' && $purged("sudo: unable to resolve host x\n" . $isOff) === $purged($isOff), '…the answers of more than one call are added up; a warning of sudo\'s is not an answer');
    $ok($purged('', ['/a/']) === 'Cipi answered without an error, and did not say what it purged.' && $purged('Done.') === $purged('', ['/a/']), '…an answer it does not know: no number of its own');
    $ok($purged('', ['/a/'], [], false) === 'The cache could not be purged: the command failed, and the server said nothing.' && $purged('sudo: a password is required', ['/a/'], [], false) === 'The cache could not be purged: sudo: a password is required', '…a failure: what the server said, or that it said nothing');
    $ok($purged($files(3, 500) . "\n" . Purger::NO_ANSWER, ['/a/*'], [], false) === 'Some pages could not be purged: the command failed, and the server said nothing.', '…one call of two failed: some pages, and why');

    $ok($purged(Purger::NO_ANSWER . "\n" . Purger::NO_ANSWER, ['/a/'], [], false) === $purged('', ['/a/'], [], false) && $purged("sudo: a\nsudo: b\nsudo: a\nsudo: b", ['/a/'], [], false) === "The cache could not be purged: sudo: a\nsudo: b", '…calls that failed alike: why, once');
    $ok($purged(Purger::NO_ANSWER . "\n" . $files(3, 500) . "\n" . Purger::NO_ANSWER, ['/a/*'], [], false) === 'Some pages could not be purged: the command failed, and the server said nothing.', '…and a call that went through between them leaves no line break at the end');

    // The command failed and printed nothing: every surface says it, in the same words.
    $mute = new Purger('blog', fn (array $argv): array => [1, '']);
    $mute->add('/a/');
    $ok($mute->flush()['output'] === Purger::NO_ANSWER, 'no answer at all: the purge has words for it, for whoever reads its output');
    $ok(Status::fromAnswer(1, '')->output() === Purger::NO_ANSWER && Status::fromAnswer(0, " \n")->output() === 'the server said nothing', '…and so has --status, which did not fail when it exited with 0');
    $w['options'][Settings::LOG_OPTION] = [['time' => 1, 'ok' => false, 'everything' => true, 'pages' => [], 'count' => 0, 'output' => '', 'reasons' => []]];
    $r = (new Api($mute, $settings))->purge();
    $ok(! $r['ok'] && $r['text'] === 'The cache could not be purged: the command failed, and the server said nothing.' && $r['connection'] === ['state' => 'error', 'text' => 'Cipi could not be reached: ' . Purger::NO_ANSWER] && $r['cache'][0]['value'] === 'Cipi did not say: ' . Purger::NO_ANSWER, '…the page says so, and that Cipi is not reached');
    $tone = fn (int $code, string $output): string => (new Api(new Purger('blog', fn (array $argv): array => [$code, $output]), $settings))->purge()['tone'];
    $ok([$r['tone'], $tone(0, $isOff), $tone(0, $files(3)), $tone(0, $files(0))] === ['error', 'warning', 'success', 'success'], '…and how the answer is shown: an error, a warning when the page cache is off, a message that goes by for the rest');
    $w['options'][Settings::LOG_OPTION] = array_slice($w['options'][Settings::LOG_OPTION], -2);
    $ok($r['log'][0]['output'] === Purger::NO_ANSWER && $r['log'][1]['output'] === Purger::NO_ANSWER, '…and the log, for a failure it kept without a word too');
    $cli = function (Purger $p, array $args, array $assoc = []) use ($settings): array {
        \WP_CLI::$lines = [];
        try {
            (new \Cipi\Cache\Command($p, $settings))->purge($args, $assoc);
        } catch (\RuntimeException $e) {
            return ['Error: ' . $e->getMessage()];
        }

        return \WP_CLI::$lines;
    };
    $ok($cli($mute, ['/a/']) === ['Error: The cache could not be purged: the command failed, and the server said nothing.'], '…and wp cipi-cache purge');
    \WP_CLI::$lines = [];
    (new \Cipi\Cache\Command($mute, $settings))->status([], []);
    $ok(count(preg_grep('/^  1970-01-01 00:00  every page   \(failed\)$/', \WP_CLI::$lines)) === 1, 'wp cipi-cache status: a purge that failed is not listed as one that went');
    $says = fn (string $output): Purger => new Purger('blog', fn (array $argv): array => [0, $output]);
    $ok($cli($says($files(3)), ['/a/']) === ['  /a/', 'Success: ' . $files(3)], 'wp cipi-cache purge: the pages, and what Cipi answered, as before');
    $ok($cli($says($files(0)), ['/a/']) === ['  /a/', 'Success: ' . $files(0)], '…a page not in the cache too: still a success');
    $ok($cli($says($isOff), [], ['all' => true]) === ['Success: ' . $isOff], '…the page cache off: Cipi says it, once');
    $ok($cli($says(''), ['/a/']) === ['  /a/', 'Success: Cipi answered without an error, and did not say what it purged.'], '…an exit code of 0 and no answer: not "Purged"');

    $ran = [];
    $w['options'][Settings::LOG_OPTION] = [];
    $api = new Api(new Purger('blog', $runner), $settings);
    $r = $api->check();
    $ok($r['ok'] && $r['state'] === 'ok' && count($ran) === 2 && str_starts_with($ran[0][4], '/cipi-cache-check-') && $ran[1][4] === '--status' && $settings->log() === [], 'the page checks with a page that does not exist, then asks Cipi how it caches the site; the check is not logged');
    $ok(is_array($r['cache']) && $r['cache'] !== [] && isset($r['cache'][0]['label'], $r['cache'][0]['commands']), '…and gets the lines of "The page cache" back, to show them again');
    $ran = [];
    $queued = new Purger('blog', $runner);
    $queued->add('/hello-world/');
    (new Api($queued, $settings))->check();
    $ok($queued->pending() && count($ran) === 2 && ! in_array('/hello-world/', $ran[0], true), 'a check leaves what the request had queued for purging where it was');
    $ran = [];
    $r = (new Purger('www-data', $runner))->probe();
    $ok($r['ok'] === false && str_starts_with($r['output'], "Not an app name: 'www-data'. ") && $ran === [], 'a check with no app name runs nothing');
    $ran = [];
    $r = $api->purge();
    $ok($r['ok'] && count($ran) === 2 && count($ran[0]) === 4 && $r['text'] === 'Every cached page was purged.' && $r['log'][0]['why'] === 'By hand' && $r['log'][0]['purged'] === 'every page', 'the page purges every page, logs it, and gets the log back in words');
    // The cache as Cipi keeps it: what it holds is asked after the purge, not before.
    $held = 412;
    $counting = new Purger('blog', function (array $argv) use (&$held): array {
        if (($argv[4] ?? '') === '--status') {
            return [0, json_encode(['enabled' => true, 'active' => true, 'size' => '256m', 'files' => $held, 'bytes' => $held * 1000])];
        }
        $held -= 12;

        return [0, "Page cache of 'blog': 12 file(s) purged for 1 page(s)"];
    });
    $r = (new Api($counting, $settings))->purge(new \WP_REST_Request(['path' => '/blog/*']));
    $ok($r['summary']['pages'] === 400 && $r['connection']['state'] === 'ok' && str_starts_with(array_column($r['cache'], 'value', 'key')['holds'], '400 copies'), '…and how many pages the cache holds now, for the overview and the server tab');
    $ran = [];
    $r = $api->purge(new \WP_REST_Request(['path' => ' /hello-world/?utm_source=x ']));
    $ok($r['ok'] && count($ran) === 2 && array_slice($ran[0], 4) === ['/hello-world/'] && $r['log'][0]['why'] === 'By hand: /hello-world/' && $r['text'] === '1 page purged from the cache.', 'one path by hand: that page only, cleaned, and the log says which');
    $ran = [];
    $r = $api->purge(new \WP_REST_Request(['path' => '/blog/*']));
    $ok($r['ok'] && array_slice($ran[0], 4) === ['/blog/*'], 'every page under one: the prefix as it is');
    $ran = [];
    $r = $api->purge(new \WP_REST_Request(['path' => 'https://blog.example.com/hello-world/']));
    $ok($r['ok'] && array_slice($ran[0], 4) === ['https://blog.example.com/hello-world/'], 'a URL of the site: that host, as Cipi takes it');
    // The app has an alias: only Cipi knows it, and refuses the other domains.
    $hosts = new Purger('blog', function (array $argv) use (&$ran): array {
        $ran[] = $argv;
        $page = $argv[4] ?? '';
        if (preg_match('#^https?://([^/:]+)#', $page, $url) && ! in_array($url[1], ['blog.example.com', 'alias.example.org'], true)) {
            return [2, "cipi-cache-clear: not a page of 'blog': {$page}\n"];
        }

        return [0, "Page cache of 'blog': 1 file(s) purged for 1 page(s)"];
    });
    $byHost = new Api($hosts, $settings);
    $ran = [];
    $r = $byHost->purge(new \WP_REST_Request(['path' => 'https://alias.example.org/x/']));
    $ok($r['ok'] && array_slice($ran[0], 4) === ['https://alias.example.org/x/'] && $r['text'] === '1 page purged from the cache.', 'a URL on an alias of the app: Cipi is asked, and purges it');
    $r = $byHost->purge(new \WP_REST_Request(['path' => 'https://shop.example.com/x/?a=1']));
    $ok(! $r['ok'] && $r['tone'] === 'error' && $r['text'] === 'Not a page of this site: https://shop.example.com/x/. Its pages are under https://blog.example.com/, and shop.example.com is not a domain of the app.', '…on a domain that Cipi says the app does not have: it says so, and where the pages are');
    $ok(! $r['log'][0]['ok'] && $r['log'][0]['result'] === 'shop.example.com is not a domain of the app' && $r['log'][0]['output'] === "cipi-cache-clear: not a page of 'blog': https://shop.example.com/x/" && $settings->log()[0]['output'] === $r['log'][0]['output'], '…in the log too, which keeps what Cipi answered');
    foreach (['sudo: a password is required', "cipi-cache-clear: not a page of 'blog': /x/", "cipi-cache-clear: not a page of 'blog': https://blog.example.com/x/", "cipi-cache-clear: could not purge the pages of 'blog'", "cipi-cache-clear: not a page of 'blog': https://shop.example.com/x/\nsudo: a password is required"] as $said) {
        $r = (new Api(new Purger('blog', static fn (array $argv): array => [2, $said]), $settings))->purge(new \WP_REST_Request(['path' => 'https://blog.example.com/x/']));
        $ok($r['text'] === "The cache could not be purged: {$said}" && $r['log'][0]['result'] === $said, '…any other failure, in the words of the server: ' . json_encode($said));
    }
    $ran = [];
    $before = count($settings->log());
    $r = $api->purge(new \WP_REST_Request(['path' => 'hello world']));
    $ok($r instanceof \WP_Error && $r->code === 'cipi_cache_not_a_path' && $r->data['status'] === 400 && str_contains($r->message, 'hello world') && $ran === [] && count($settings->log()) === $before, 'not a path: a 400 that says why; nothing runs, nothing is logged');
    $ran = [];
    $before = $settings->log();
    foreach ([['path' => ''], ['path' => '   '], ['path' => null], ['page' => ''], ['page' => ['/x/']], ['path' => '', 'page' => '/x/']] as $sent) {
        $r = $api->purge(new \WP_REST_Request($sent));
        $ok($r instanceof \WP_Error && $r->code === 'cipi_cache_empty_path' && $r->data['status'] === 400 && $ran === [] && $settings->log() === $before, 'a path that is there and empty, ' . json_encode($sent) . ': a 400; never every page');
    }
    $r = $api->purge(new \WP_REST_Request());
    $ok($r['ok'] && count($ran[0]) === 4, 'no path at all: every page, as the button sends it');
    $ran = [];
    $r = $api->purge(new \WP_REST_Request(['page' => '/hello-world/']));
    $ok($r['ok'] && array_slice($ran[0], 4) === ['/hello-world/'], '`page`, as 1.1.2 called it: still that path, not every page');

    // A multisite: the sites share the app's cache, and a typed path is this site's.
    $w['multisite'] = true;
    $ran = [];
    $r = $api->purge(new \WP_REST_Request(['path' => '/hello-world/']));
    $ok($r['ok'] && array_slice($ran[0], 4) === ['https://blog.example.com/hello-world/'] && $r['log'][0]['why'] === 'By hand: /hello-world/' && $settings->log()[0]['reasons'] === [['by_hand_page', 'https://blog.example.com/hello-world/']], 'multisite: a path is this site\'s, on its host — not that path on every site');
    $ran = [];
    $r = $api->purge(new \WP_REST_Request(['path' => '/*']));
    $ok($r['ok'] && array_slice($ran[0], 4) === ['https://blog.example.com/*'], 'multisite: /* is every page of this site, not of the network');
    $ran = [];
    $r = $api->purge(new \WP_REST_Request(['path' => 'http://BLOG.example.com/x/?a=1']));
    $ok($r['ok'] && array_slice($ran[0], 4) === ['https://blog.example.com/x/'], 'multisite: a URL of this site, on its own scheme');
    $ran = [];
    $before = count($settings->log());
    $r = $api->purge(new \WP_REST_Request(['path' => 'https://shop.example.com/x/']));
    $ok($r instanceof \WP_Error && $r->code === 'cipi_cache_not_this_site' && $r->data['status'] === 400 && str_contains($r->message, 'https://blog.example.com/') && $ran === [] && count($settings->log()) === $before, 'multisite: a URL of another site is a 400; nothing runs, nothing is logged');
    $w['home'] = 'https://example.com/shop';
    $ok(Api::onThisSite('/shop/x/') === 'https://example.com/shop/x/' && Api::onThisSite('/shop/*') === 'https://example.com/shop/*' && Api::onThisSite('/shop') === 'https://example.com/shop', 'multisite, a site in a folder: its pages are under it');
    $ok(Api::onThisSite('/x/') === null && Api::onThisSite('/*') === null && Api::onThisSite('/shopping/') === null && Api::onThisSite('/shop*') === null, '…and nothing outside it: not the main site, not every site, not a site whose folder starts the same');
    $w['home'] = 'https://blog.example.com';
    $w['multisite'] = false;

    // The site whose pages the Server tab checks: its own address, not WordPress's folder, nor a language's home page.
    $home = function (string $stored) use ($runner, $settings, &$w): string {
        $w['options']['home'] = $stored;

        return (new Admin(new Purger('blog', $runner), $settings))->boot()['home'];
    };
    $w['options']['siteurl'] = 'https://example.com/wp';
    $w['home'] = 'https://example.com/en';
    $ok($home('https://example.com') === 'https://example.com/' && $home('http://example.com/shop/') === 'https://example.com/shop/', 'the page has the address of the site: with WordPress in /wp/, a plugin that makes home_url() a language, a site in a folder of a network');
    unset($w['options']['siteurl'], $w['options']['home']);
    $w['home'] = 'https://blog.example.com';
    // From code: cipi_cache_purge() and cipi_cache_purge_network(), as cipi-cache.php has them, purged at the end of the request.
    $w['options'][Settings::OPTION] = ['enabled' => true];
    $w['actions'] = [];
    $w['multisite'] = false;
    $fromCode = function (callable $calls) use ($runner, $settings, $siteOf, $under, &$ran, &$w): array {
        $GLOBALS['cipi_cache_purger'] = new Purger('blog', $runner, $w['multisite'] ? $siteOf : null, $w['multisite'] ? $under : null);
        $w['actions'] = [];
        (new Hooks($GLOBALS['cipi_cache_purger'], $settings))->register();
        $ran = [];
        $calls();
        do_action('shutdown');
        unset($GLOBALS['cipi_cache_purger']);

        return array_map(static fn (array $argv): array => array_slice($argv, 4), $ran);
    };
    $ok($fromCode(fn () => cipi_cache_purge(['/landing/?a=1', '/events/*', 'https://www.example.com/x/', 'not a page'])) === [['/events/*', '/landing/', 'https://www.example.com/x/']] && $settings->log()[0]['reasons'] === ['cipi_cache_purge()'], 'cipi_cache_purge(), a single site: the paths and the URLs it names, as before');
    $ok($fromCode(fn () => cipi_cache_purge('/*')) === [['/*']] && $fromCode(fn () => cipi_cache_purge(true)) === [[]], '…a path that is not in a list, and true: every page, as before');
    $ok($fromCode(fn () => cipi_cache_purge_network(['/x/', 'https://www.example.com/x/'])) === [['/x/', 'https://www.example.com/x/']] && $fromCode(fn () => cipi_cache_purge_network(true)) === [[]], 'cipi_cache_purge_network(), a single site: the same as cipi_cache_purge()');
    $w['multisite'] = true;
    $ok($fromCode(fn () => cipi_cache_purge(['/landing/', 'http://BLOG.example.com/events/*'])) === [['https://blog.example.com/events/*', 'https://blog.example.com/landing/']], 'cipi_cache_purge() on a multisite: a path is this site\'s, on its host — not that path on every site');
    $ok($fromCode(fn () => cipi_cache_purge('/*')) === [['https://blog.example.com/*']] && $fromCode(fn () => cipi_cache_purge(true)) === [['https://blog.example.com/*']], '…/* is every page of this site, as true is');
    $ok($fromCode(fn () => cipi_cache_purge(['https://shop.example.com/*', '/landing/'])) === [['https://blog.example.com/landing/']] && $fromCode(fn () => cipi_cache_purge('https://shop.example.com/x/')) === [], '…a page of another site is left out, and the rest is purged');
    $w['notices'] = [];
    $fromCode(fn () => cipi_cache_purge(['https://shop.example.com/n/', '/landing/', '', 'not a page']));
    $ok(count($w['notices']) === 1 && str_starts_with($w['notices'][0], 'cipi_cache_purge(): Not a page of this site: https://shop.example.com/n/.') && str_contains($w['notices'][0], 'cipi_cache_purge_network()'), '…with a notice that says which, and what to call; none for what is not a page');
    $w['notices'] = [];
    $fromCode(function (): void {
        cipi_cache_purge(['https://shop.example.com/n/', 'https://shop.example.com/m/']);
        cipi_cache_purge('https://shop.example.com/m/');
    });
    $ok(count($w['notices']) === 1 && str_contains($w['notices'][0], ': https://shop.example.com/m/.'), '…once in a request for the same page; another page has its own');
    $ok($fromCode(function () use (&$w): void {
        cipi_cache_purge('/a/');
        $w['home'] = 'https://shop.example.com';           // switch_to_blog()
        cipi_cache_purge(['/b/', 'https://shop.example.com/c/']);
        $w['home'] = 'https://blog.example.com';           // restore_current_blog(), before the end of the request
    }) === [['https://blog.example.com/a/', 'https://shop.example.com/b/', 'https://shop.example.com/c/']], '…after switch_to_blog(): the site WordPress is on when it is called, not at the end of the request');
    $w['home'] = 'https://example.com/team';
    $ok($fromCode(fn () => cipi_cache_purge(['/team/x/', '/x/', '/*', '/teams/', 'https://example.com/*', home_url('/y/')])) === [['https://example.com/team/x/', 'https://example.com/team/y/']], '…a site in a folder: the pages under its folder only; home_url() names them');
    $w['home'] = 'https://blog.example.com';
    $ok($fromCode(function (): void {
        add_action('my_import_done', 'cipi_cache_purge', 10, 2);
        do_action('my_import_done', ['/landing/'], true);
        do_action('my_import_done', '', null);
    }) === [['https://blog.example.com/landing/']], '…called by a hook with more arguments: only the first counts, and an empty one is nothing');
    $ok($fromCode(fn () => cipi_cache_purge_network(['/landing/', 'https://shop.example.com/x/'])) === [['/landing/', 'https://shop.example.com/x/']], 'cipi_cache_purge_network(): that path on every domain of the network, and a URL of any site');
    $ok($fromCode(fn () => cipi_cache_purge_network('/*')) === [['/*']] && $fromCode(fn () => cipi_cache_purge_network(true)) === [[]] && $settings->log()[0]['everything'] === true, '…every page of every site');
    $ok($fromCode(fn () => cipi_cache_purge_network('')) === [], '…and nothing for an empty page');
    $toCdn = [];
    $fromCode(function () use (&$toCdn): void {
        add_action('cipi_cache_purged', function (array $pages) use (&$toCdn): void { $toCdn[] = $pages; }, 10, 2);
        cipi_cache_purge('/a/');
        cipi_cache_purge_network('/b/');
    });
    $ok($toCdn === [['/b/', 'https://blog.example.com/a/']], '…and the action cipi_cache_purged gets a bare path from cipi_cache_purge_network() only, as the README says');
    $GLOBALS['cipi_cache_purger'] = null;
    cipi_cache_purge('/x/');
    cipi_cache_purge_network(true);
    $ok(true, 'before the plugin is loaded, both do nothing');

    // The same from the shell: [exit code, what it prints, the pages each command to Cipi names, what is left for the end of the request].
    $cli = function (array $args, array $assoc = []) use ($runner, $settings, $siteOf, $under, &$ran, &$w): array {
        $purger = new Purger('blog', $runner, $w['multisite'] ? $siteOf : null, $w['multisite'] ? $under : null);
        $ran = [];
        \WP_CLI::$lines = [];
        $code = 0;
        try {
            (new Command($purger, $settings))->purge($args, $assoc);
        } catch (\CommandStopped) {
            $code = 1;
        }

        return [$code, \WP_CLI::$lines, array_map(static fn (array $argv): array => array_slice($argv, 4), $ran), $purger->pages()];
    };
    $w['multisite'] = false;
    $said = fn (int $pages): string => "Success: Page cache of 'blog': 7 file(s) purged for {$pages} page(s)";
    $ok($cli(['/hello-world/?a=1', '/category/news/*']) === [0, ['  /category/news/*', '  /hello-world/', $said(2)], [['/category/news/*', '/hello-world/']], []], 'wp cipi-cache purge, a single site: the paths, the same command and the same lines as before');
    $ok($cli(['https://www.example.com/x/', '/*']) === [0, ['  /*', '  https://www.example.com/x/', $said(2)], [['/*', 'https://www.example.com/x/']], []], '…a URL and /* too');
    $whole = [0, ["Success: Page cache of 'blog' emptied — 7 page(s)"], [[]], []];
    $ok($cli([], ['all' => true]) === $whole && $cli([], ['network' => true]) === $whole && $cli(['/x/'], ['network' => true]) === $whole && $cli(['/x/'], ['all' => true]) === $whole, '…--all and --network: every page, with or without a path, as before');
    $r = $cli([], ['post' => '10']);
    $ok($r[0] === 0 && in_array('  /hello-world/*', $r[1], true) && in_array('/hello-world/*', $r[2][0], true), '…--post: the pages of the post');
    $ok($cli(['/x/'], ['all' => false])[2] === [['/x/']] && $cli(['/x/'], ['network' => false])[2] === [['/x/']], '…--no-all and --no-network are not --all and --network');
    $notAPage = [1, ['Error: Not a page: nope — a path (/x/), a prefix (/x/*) or a URL of the site'], [], []];
    $noPost = [1, ['Error: No post 999'], [], []];
    // The purger the command was given, at the end of the request: is anything left to purge?
    $left = function (array $args, array $assoc) use ($runner, $settings, $siteOf, &$w): bool {
        $purger = new Purger('blog', $runner, $w['multisite'] ? $siteOf : null);
        try {
            (new Command($purger, $settings))->purge($args, $assoc);
        } catch (\CommandStopped) {
        }

        return $purger->pending();
    };
    $wrong = [
        [['/a/', 'nope'], [], $notAPage],
        [['nope'], ['all' => true], $notAPage],
        [['/a/', 'nope'], ['network' => true], $notAPage],
        [['nope'], ['post' => '10'], $notAPage],
        [['/a/'], ['post' => '999'], $noPost],
        [[], ['post' => '999', 'all' => true], $noPost],
        [[], ['post' => '999', 'network' => true], $noPost],
        [['nope'], ['post' => '999'], $noPost],
    ];
    foreach ([false, true] as $multisite) {
        $w['multisite'] = $multisite;
        $bad = array_filter($wrong, fn (array $c): bool => $cli($c[0], $c[1]) !== $c[2] || $left($c[0], $c[1]));
        $ok($bad === [], ($multisite ? '…on a multisite too' : '…a page that is not one, or a post that does not exist, with others, --all or --network: the same error, and nothing is purged, then or at the end of the request'));
    }
    $w['multisite'] = false;
    $nothing = [1, ['Error: Nothing to purge: name a page, --post=<id>, --all or --network'], [], []];
    $ok($cli([]) === $nothing && $cli(['hello'])[1] === ['Error: Not a page: hello — a path (/x/), a prefix (/x/*) or a URL of the site'], '…no page, or not a page: the same errors');
    $w['multisite'] = true;
    $ok($cli(['/hello-world/', 'http://BLOG.example.com/events/*']) === [0, ['  https://blog.example.com/events/*', '  https://blog.example.com/hello-world/', $said(2)], [['https://blog.example.com/events/*', 'https://blog.example.com/hello-world/']], []], 'wp cipi-cache purge on a multisite: a path is this site\'s (--url), on its host, and the output says so');
    $ok($cli(['/*'])[2] === [['https://blog.example.com/*']] && $cli([], ['all' => true])[2] === [['https://blog.example.com/*']], '…/* is every page of this site, as --all is');
    $before = count($settings->log());
    foreach ([['https://shop.example.com/x/'], ['/a/', 'https://shop.example.com/x/']] as $args) {
        $r = $cli($args);
        $ok($r[0] === 1 && count($r[1]) === 1 && str_starts_with($r[1][0], 'Error: Not a page of this site: https://shop.example.com/x/.') && str_contains($r[1][0], 'under https://blog.example.com/.') && str_contains($r[1][0], '--url') && str_contains($r[1][0], '--network') && $r[2] === [] && $r[3] === [] && count($settings->log()) === $before, '…a page of another site is an error that says what to do' . (count($args) > 1 ? ', and the page before it is not purged either, then or at the end of the request' : ''));
    }
    $ok($cli(['https://shop.example.com/x/'], ['all' => true])[2] === [], '…with --all too: refused before anything is purged');
    $ok($cli([]) === $nothing, '…no page: the error it was, not every page of the site');
    $ok($cli(['/hello-world/', 'https://shop.example.com/x/'], ['network' => true]) === [0, ['  /hello-world/', '  https://shop.example.com/x/', $said(2)], [['/hello-world/', 'https://shop.example.com/x/']], []] && $settings->log()[0]['reasons'] === ['wp cipi-cache purge --network'], '…--network with a page: that path on every domain, a URL of any site, and not every page');
    $ok($cli([], ['network' => true]) === $whole && $cli(['/x/'], ['network' => true, 'all' => true]) === $whole && $cli([], ['network' => true, 'post' => '10']) === $whole && $cli(['/x/'], ['network' => true, 'post' => '10']) === $whole, '…--network alone, with --all or with --post: every page of every site, as before');
    $ok($cli(['/x/'], ['network' => false])[2] === [['https://blog.example.com/x/']], '…--no-network is not --network');
    $ok($cli(['/x/'], ['network' => true, 'all' => false])[2] === [['/x/']], '…nor is --no-all --all: with --network and a page, that page');
    $w['home'] = 'https://example.com/team';
    $ok($cli(['/team/x/'])[2] === [['https://example.com/team/x/']] && $cli(['/x/'])[0] === 1 && $cli(['/*'])[0] === 1 && $cli(['https://example.com/teams/'])[0] === 1 && $ran === [], '…a site in a folder: the pages under its folder, and nothing outside it');
    $w['home'] = 'https://blog.example.com';

    // The main site of a network in sub-folders: its "/*" is not the other sites', but with --network.
    $w['sites'] = array_map(fn (int $id, string $path): object => (object) ['blog_id' => $id, 'domain' => 'blog.example.com', 'path' => $path, 'archived' => 0, 'deleted' => 0, 'spam' => 0], [1, 2], ['/', '/two/']);
    $w['blog_id'] = 1;
    $mainSite = [['https://blog.example.com/*', '--except=https://blog.example.com/two/*']];
    $ok($cli(['/*'])[2] === $mainSite && $cli([], ['all' => true])[2] === $mainSite && $cli(['https://blog.example.com/*'])[2] === $mainSite, "wp cipi-cache purge '/*' on the main site of a network in sub-folders, as --all: every page of it, and the other sites stay");
    $ok($fromCode(fn () => cipi_cache_purge('/*')) === $mainSite && $fromCode(fn () => cipi_cache_purge(true)) === $mainSite, "…cipi_cache_purge('/*') and cipi_cache_purge(true) too");
    $ok($cli(['/*'], ['network' => true])[2] === [['/*']] && $cli([], ['network' => true])[2] === [[]] && $fromCode(fn () => cipi_cache_purge_network('/*')) === [['/*']] && $fromCode(fn () => cipi_cache_purge_network(true)) === [[]], '…--network and cipi_cache_purge_network(): every page of every site');
    $fromTwo = function (callable $calls) use ($fromCode): array {
        return $fromCode(function () use ($calls): void {
            switch_to_blog(1);
            $GLOBALS['wp']['home'] = 'https://blog.example.com';
            $calls();
            switch_to_blog(2);
        });
    };
    $ok($fromTwo(fn () => cipi_cache_purge(true)) === $mainSite, '…asked for after switch_to_blog(), with the request ending on another site: the other sites stay, with true');
    $ok($fromTwo(fn () => cipi_cache_purge('/*')) === $mainSite, "…and with '/*'");
    $w['blogs'] = [];
    $w['blog_id'] = 1;
    $w['home'] = 'https://blog.example.com';
    $asks = fn (): array => array_intersect_key((new Admin(new Purger('blog', $runner), $settings))->boot(), ['multisite' => 1, 'sitesUnder' => 1]);
    $ok($asks() === ['multisite' => true, 'sitesUnder' => 'kept'], 'the question before Purge every page, on the main site of a network in sub-folders: the others stay, where Cipi can leave them out');
    $w['filters']['cipi_cache_sites_kept'] = [fn (): array => []];
    $ok($asks()['sitesUnder'] === 'dropped', '…where a filter has them all go: none stays');
    $w['sites'][] = (object) ['blog_id' => 3, 'domain' => 'blog.example.com', 'path' => '/three/', 'archived' => 0, 'deleted' => 0, 'spam' => 0];
    $w['filters']['cipi_cache_sites_kept'] = [fn (array $sites): array => array_slice($sites, 1)];
    $ok($asks()['sitesUnder'] === 'some', '…where it has one of them go: some stay');
    array_pop($w['sites']);
    unset($w['filters']['cipi_cache_sites_kept']);
    $w['blog_id'] = 2;
    $w['home'] = 'https://blog.example.com/two';
    $ok($asks() === ['multisite' => true, 'sitesUnder' => ''], '…on a site in a folder: the others keep their pages');
    $w['multisite'] = false;
    $ok($asks() === ['multisite' => false, 'sitesUnder' => ''], '…on a single site: as before');
    $w['multisite'] = true;
    $w['home'] = 'https://blog.example.com';
    $w['blog_id'] = 1;
    $w['sites'] = array_map(fn (int $id): object => (object) ['blog_id' => $id, 'domain' => 'blog.example.com', 'path' => "/s{$id}/", 'archived' => 0, 'deleted' => 0, 'spam' => 0], range(2, 501));
    $ok($asks()['sitesUnder'] === 'some', '…500 sites under it, one more than a call can name: not all of them stay');
    array_pop($w['sites']);
    $ok($asks()['sitesUnder'] === 'kept', '…499: they do');
    $w['multisite'] = true;
    $w['home'] = 'https://blog.example.com';
    $w['blog_id'] = 1;
    $w['home'] = 'https://blog.example.com';
    $w['sites'] = [];
    $w['multisite'] = false;
    $w['actions'] = [];
    $w['options'][Settings::OPTION] = [];

    // The toolbar's Purge this page (and the lists' Purge from cache): a link to admin-post.php,
    // with the page in `target`. The notice is shown on the next page of wp-admin, as a purge's result is.
    $w['caps'] = ['manage_options'];
    $admin = new Admin(new Purger('blog', $runner), $settings);
    $click = function (string $what, string $target) use (&$admin): array {
        $_GET = ['action' => 'cipi_cache_purge', 'what' => $what, 'target' => $target, '_wpnonce' => 'x'];
        try {
            $admin->handlePurge();
        } catch (\Redirected $e) {
        }
        ob_start();
        $admin->notice();
        $html = (string) ob_get_clean();

        return ['notice' => $html, 'redirect' => $e->getMessage()];
    };
    $ran = [];
    $c = $click('page', '/hello-world/');
    $ok($ran === [['sudo', '-n', '/usr/local/bin/cipi-cache-clear', 'blog', '/hello-world/']] && $settings->log()[0]['reasons'] === [['by_hand_page', '/hello-world/']] && str_contains($c['notice'], 'notice-success') && str_contains($c['notice'], '1 page purged from the cache.') && $c['redirect'] === 'https://blog.example.com/wp-admin/admin.php?page=cipi-cache', 'Purge this page, a single site: that path, the same command as before, logged, and a notice');
    $ran = [];
    $click('page', 'https://shop.example.com/x/');
    $click('page', '/*');
    $ok(array_column($ran, 4) === ['https://shop.example.com/x/', '/*'], '…and as before for any page: on a single site the domains are the app\'s, and Cipi refuses one that is not');
    $ran = [];
    $click('post', '10');
    $ok(count($ran) === 1 && $ran[0][4] === '/' && in_array('/hello-world/*', $ran[0], true), 'Purge from cache, in the list of posts: the pages of the post');

    $ok(str_contains($c = $click('post', '10')['notice'], 'notice-success') && str_contains($c, '7 cached copies purged: a page can have more than one.'), '…and the notice counts what was in the cache, not the pages asked for');
    $ran = [];
    $before = $settings->log();
    foreach (['post' => ['999', 'That post is no longer there.'], 'page' => ['nope', 'Not a path to purge: nope.'], 'x' => ['', 'The link does not say what to purge.']] as $what => [$target, $why]) {
        $c = $click($what, $target);
        $ok($ran === [] && $settings->log() === $before && str_contains($c['notice'], 'notice-error') && str_contains($c['notice'], "{$why} Nothing was purged."), "a link with nothing to purge ({$what}): an error that says why, not \"0 pages purged\"; nothing is logged");
    }
    foreach (['', '  '] as $target) {
        $c = $click('page', $target);
        $ok($ran === [] && $settings->log() === $before && str_contains($c['notice'], 'The link does not say what to purge. Nothing was purged.'), 'Purge this page, on a link with an empty page: it does not name an empty path');
    }
    $filters = $w['filters'];
    $w['filters']['cipi_cache_post_pages'] = [fn (): array => []];
    $c = $click('post', '10');
    $w['filters'] = $filters;
    $ok($ran === [] && $settings->log() === $before && str_contains($c['notice'], 'notice-error') && str_contains($c['notice'], 'This post has no page to purge. Nothing was purged.'), 'a post a filter leaves no page of: Cipi is not asked, and not said to have answered; nothing is logged');
    $here = $admin;
    foreach ([[0, $isOff, 'notice-warning', 'The page cache is off on the server: there was nothing to purge.'], [0, $files(0), 'notice-success', 'That page was not in the cache: there was nothing to purge.'], [1, '', 'notice-error', 'the command failed, and the server said nothing.']] as [$code, $output, $class, $text]) {
        $admin = new Admin(new Purger('blog', fn (array $argv): array => [$code, $output]), $settings);
        $c = $click('page', '/hello-world/');
        $ok(str_contains($c['notice'], $class) && str_contains($c['notice'], $text), "Purge this page: {$text}");
    }
    $admin = $here;
    // The same click on the site: the answer is on the page it comes back to, with the toolbar.
    $site = function () use ($admin): array {
        $GLOBALS['wp']['nocache'] = 0;
        $GLOBALS['wp']['css'] = '';
        $admin->answerHeaders();
        $admin->toolbarStyle();
        ob_start();
        $admin->siteNotice();

        return ['html' => (string) ob_get_clean(), 'nocache' => $GLOBALS['wp']['nocache'], 'css' => str_contains($GLOBALS['wp']['css'], '#cipi-cache-answer')];
    };
    $actions = $w['actions'];
    $nothing = ['html' => '', 'nocache' => 0, 'css' => false];
    $answer = ['ok' => true, 'everything' => false, 'pages' => ['/hello-world/'], 'output' => $files(1)];
    $key = 'cipi_cache_notice_1';
    $w['actions'] = [];
    $admin->register();
    $ok($w['actions']['wp_after_admin_bar_render'] === [[$admin, 'siteNotice']] && $w['actions']['template_redirect'] === [[$admin, 'answerHeaders']], 'on the site, the answer comes after the toolbar, and its header before the page');
    $w['actions'] = $actions;
    $ok($site() === $nothing, 'on the site, nothing purged: no answer, no style, no header');
    set_transient($key, $answer);
    $c = $site();
    $ok(str_starts_with($c['html'], '<dialog open id="cipi-cache-answer" class="is-success"') && str_contains($c['html'], 'autofocus>1 page purged from the cache.</p>') && str_contains($c['html'], '<form method="dialog">') && ! str_contains($c['html'], '<script'), 'on the site, after a purge: the answer, read first, closed without a script');
    $ok(str_contains($c['html'], ' closedby="closerequest"') && str_contains($c['html'], ' lang="en"'), '…or with Escape; and in English, for a screen reader on a site in another language');
    $ok($c['nocache'] === 1 && $c['css'], '…on a page no cache keeps, with its style');
    $ok($site() === $nothing && get_transient($key) === false, '…once');
    set_transient($key, ['ok' => false, 'text' => 'Not a page of this site: <b>x</b>.']);
    $c = $site();
    $ok(str_contains($c['html'], 'class="is-error"') && str_contains($c['html'], 'Not a page of this site: &lt;b&gt;x&lt;/b&gt;.'), 'on the site, a purge refused: it says why, escaped');
    set_transient($key, ['output' => $isOff] + $answer);
    $c = $site();
    $ok(str_contains($c['html'], 'class="is-warning"') && str_contains($c['html'], 'The page cache is off on the server: there was nothing to purge.'), 'on the site, the page cache off: neither a success nor an error, as in wp-admin');
    set_transient($key, $answer);
    $w['toolbar'] = false;
    $admin->answerHeaders();
    $w['toolbar'] = true;
    $ok($GLOBALS['wp']['nocache'] === 1 && get_transient($key) === $answer, 'a page without a toolbar: no header, and the answer waits for wp-admin');
    $w['caps'] = [];
    $ok($site() === $nothing && get_transient($key) === $answer, 'who may not purge: nothing on the site');
    $w['caps'] = ['manage_options'];
    $w['is_admin'] = true;
    $c = $site();
    $ok($c['html'] === '' && ! $c['css'] && get_transient($key) === $answer, 'in wp-admin: its own notice, not this one');
    $notice = function () use ($admin): string {
        ob_start();
        $admin->notice();

        return (string) ob_get_clean();
    };
    // The block editor hides the notices of wp-admin, and has its own.
    $inEditor = function (array $answer) use ($admin, $key): array {
        $GLOBALS['wp']['js'] = [];
        set_transient($key, $answer);
        $admin->editorNotice();

        return $GLOBALS['wp']['js'];
    };
    $w['block_editor'] = true;
    $ok($notice() === '' && get_transient($key) === $answer, 'in the block editor, which hides notices: not wp-admin\'s own');
    $says = fn (string $tone, string $text, string $type): array => ['wp-notices' => 'wp.data.dispatch("core/notices").createNotice(...' . json_encode([$tone, $text, ['id' => 'cipi-cache', 'type' => $type]]) . ');'];
    $ok($inEditor($answer) === $says('success', '1 page purged from the cache.', 'snackbar') && get_transient($key) === false, '…a message of the editor, once');
    $ok($inEditor(['output' => $isOff] + $answer) === $says('warning', 'The page cache is off on the server: there was nothing to purge.', 'default') && $inEditor(['ok' => false, 'text' => 'No.']) === $says('error', 'No.', 'default'), '…that stays until it is closed, when the page cache is off or the purge failed');
    $w['screen'] = 'site-editor';
    $ok(str_contains($inEditor(['ok' => false, 'text' => 'No.'])['wp-notices'], '["error","No.",{"id":"cipi-cache","type":"snackbar","explicitDismiss":true}]') && $inEditor($answer) === $says('success', '1 page purged from the cache.', 'snackbar'), '…in the site editor, at the bottom: what is at the top shows only once a template is open');
    unset($w['screen']);
    $ok(! str_contains($inEditor(['ok' => false, 'text' => '</script><b>'])['wp-notices'], '<'), '…and what the server said cannot end the script');
    $w['js'] = [];
    $admin->editorNotice();
    $ok($w['js'] === [], '…no answer: no script');
    $w['no_script'] = true;
    $inEditor($answer);
    unset($w['no_script']);
    $ok(get_transient($key) === $answer, '…no script of WordPress to say it with: the answer waits');
    $w['block_editor'] = false;
    set_transient($key, $answer);
    ob_start();
    $admin->page();
    $ok(str_contains((string) ob_get_clean(), ' lang="en">') && str_contains($notice(), '<p lang="en"><strong>Cipi Cache.</strong>'), 'the page and the notice are in English whatever the language of wp-admin, and say so to a screen reader');
    $ok($inEditor($answer) === [] && get_transient($key) === $answer, 'the Customizer, which runs the editor\'s action: the answer waits');
    $ok(str_contains($notice(), '1 page purged from the cache.') && get_transient($key) === false, '…for the next page of wp-admin');
    unset($w['block_editor']);

    // The toolbar's menu: what is used most first, what empties the cache last, and the page itself.
    $menu = function () use ($admin): array {
        $bar = new class { public array $nodes = []; public function add_node(array $n): void { $this->nodes[] = $n['title']; } };
        $admin->toolbar($bar);

        return array_slice($bar->nodes, 1);
    };
    $ok($menu() === ['Overview', 'Settings', 'Log', 'Server', 'Purge every page'], 'the toolbar\'s menu in wp-admin: the tabs, then Purge every page');
    $w['is_admin'] = false;
    $ok($menu() === ['Overview', 'Purge this page', 'Settings', 'Log', 'Server', 'Purge every page'], '…on the site: Purge this page near the top, far from Purge every page');
    $w['is_admin'] = true;
    $row = fn (string $title): string => $admin->rowAction([], new \WP_Post(['ID' => 10, 'post_title' => $title]))['cipi_cache'] ?? '';
    $ok(str_contains($row('Fish & "chips"'), ' aria-label="Purge from cache “Fish &amp;') && ! str_contains($row('a" onclick="x'), ' onclick="x') && str_contains($row(''), 'aria-label="Purge from cache “(no title)”"') && str_ends_with($row('x'), '>Purge from cache</a>'), 'Purge from cache, in the lists: its name for a screen reader says of which post');
    $w['is_admin'] = false;

    $w['multisite'] = true;
    $ran = [];
    $c = $click('page', 'https://blog.example.com/hello-world/');
    $ok(array_slice($ran[0] ?? [], 4) === ['https://blog.example.com/hello-world/'] && str_contains($c['notice'], '1 page purged from the cache.'), 'multisite: Purge this page, on a page of this site, purges it');
    $ran = [];
    $c = $click('page', '/*');
    $ok(array_slice($ran[0] ?? [], 4) === ['https://blog.example.com/*'], 'multisite: a target of /* is every page of this site, not of the network');
    $ran = [];
    $before = count($settings->log());
    $c = $click('page', 'https://shop.example.com/<b>x</b>/');
    $ok($ran === [] && count($settings->log()) === $before && str_contains($c['notice'], 'notice-error') && str_contains($c['notice'], 'Not a page of this site: https://shop.example.com/&lt;b&gt;x&lt;/b&gt;/.') && str_contains($c['notice'], 'those under https://blog.example.com/. Nothing was purged.'), 'multisite: a page of another site is refused with a notice that says why; nothing runs, nothing is logged');
    $ok(get_transient('cipi_cache_notice_1') === false, '…and the notice is shown once');
    $w['home'] = 'https://example.com/shop';
    $ran = [];
    $click('page', 'https://example.com/shop/x/');
    $ok(array_slice($ran[0] ?? [], 4) === ['https://example.com/shop/x/'], 'multisite, a site in a folder: a page under its folder is purged');
    $ran = [];
    $refused = 0;
    foreach (['/*', 'https://example.com/*', 'https://example.com/x/', 'https://example.com/shopping/'] as $target) {
        $refused += str_contains($click('page', $target)['notice'], 'Not a page of this site') ? 1 : 0;
    }
    $ok($ran === [] && $refused === 4, '…and nothing outside it: every site, the main site, a site whose folder starts the same');
    $w['home'] = 'https://blog.example.com';
    $w['multisite'] = false;
    $w['caps'] = [];
    $ran = [];
    $c = $click('page', '/hello-world/');
    $ok($ran === [] && str_starts_with($c['redirect'], 'wp_die'), 'who may not manage options: stopped before anything runs');
    $_GET = [];

    $ok(Admin::MARK !== '' && str_contains(Admin::markSvg('#fff'), 'fill-rule="evenodd"'), "Cipi's mark, one path, for the menu and the toolbar");

    echo "--- the files of the plugin\n";
    $unguarded = [];
    foreach ((array) glob(__DIR__ . '/../src/*.php') as $file) {
        if (! preg_match('/^namespace Cipi\\\\Cache;\n\n(\/\/[^\n]*\n)*if \(! defined\(\'ABSPATH\'\)\) \{\n    return;\n\}\n/m', (string) file_get_contents($file))) {
            $unguarded[] = basename($file);
        }
    }
    $ok($unguarded === [], 'every file of src/ does nothing when it is asked for by its address, outside WordPress' . ($unguarded === [] ? '' : ': ' . implode(' ', $unguarded)));
    // Bedrock loads Composer's autoloader before WordPress: a class asked for there must not end the process.
    $php = escapeshellarg(PHP_BINARY);
    $code = escapeshellarg('require ' . var_export(__DIR__ . '/../vendor/autoload.php', true) . '; foreach (glob(' . var_export(__DIR__ . '/../src/*.php', true) . ') as $f) { if (! class_exists("Cipi\\\\Cache\\\\" . basename($f, ".php"))) { echo "missing ", basename($f), " "; } } echo "alive";');
    $ok(shell_exec("{$php} -r {$code}") === 'alive', 'every class loaded by the autoloader before WordPress: defined, and the process goes on');

    echo "--- the admin's words\n";
    $ok(Admin::pages(1) === '1 page' && Admin::pages(0) === '0 pages' && Admin::pages(3) === '3 pages', 'a number of pages reads as English: 1 page, 3 pages');
    $translated = [];
    foreach (array_merge([__DIR__ . '/../cipi-cache.php'], (array) glob(__DIR__ . '/../src/*.php')) as $file) {
        if (preg_match('/\b(?:__|_e|_n|_x|_ex|_nx|esc_html__|esc_html_e|esc_attr__|esc_attr_e|load_plugin_textdomain)\s*\(/', (string) file_get_contents($file))) {
            $translated[] = basename($file);
        }
    }
    $ok($translated === [] && ! is_dir(__DIR__ . '/../languages'), 'English only: no translation calls in the code, no languages/ in the plugin');

    // Why, in the log.
    $ok(Reason::label('wp cipi-cache purge --all') === 'wp cipi-cache purge --all', 'a reason that is a string (a command, an old log) is shown as it is');
    $ok(Reason::label(['option', 'blogname']) === 'Setting changed: Site title', 'a code with what it is about: a setting by its name in Settings, not blogname');
    $ok(Reason::label(['option', 'WPLANG']) === 'Setting changed: Site language' && Reason::label(['option', 'posts_per_page']) === 'Setting changed: Posts per page', 'every setting that is on every page has a name');
    $ok(Reason::label(['option', 'theme_mods_twentytwentyfive']) === 'Setting changed: Theme customizations “twentytwentyfive”' && Reason::label(['option', 'widget_block']) === 'Setting changed: Widgets “block”', 'the theme\'s customizations and a kind of widget: with the theme and the kind');
    $unnamed = array_filter(Hooks::SITE_OPTIONS, fn (string $o) => Reason::label(['option', $o . (str_ends_with($o, '_') ? 'x' : '')]) === 'Setting changed: ' . $o . (str_ends_with($o, '_') ? 'x' : ''));
    $ok($unnamed === [], 'each option that purges every page has a name to show' . ($unnamed ? ': not ' . implode(', ', $unnamed) : ''));
    $ok(Reason::label(['option', 'my_plugin_option']) === 'Setting changed: my_plugin_option', 'an option it does not know: the name WordPress stores it under');
    $ok(Reason::label(['term_deleted', 'category', 'news']) === 'Deleted: Category “news”', 'a built-in taxonomy is shown in English');
    $ok(Reason::label(['term_deleted', 'custom_taxonomy', 'news']) === 'Deleted: custom_taxonomy “news”', 'a custom taxonomy uses its name');
    $ok(Reason::label(['post_updated', 'gone', 'x']) === 'Updated: gone “x”', 'a post type that is gone: its name');
    $ok(Reason::label(['some_future_code', 'a']) === 'some_future_code a', 'an unknown code: shown as it was saved');
    $ok(Reason::label(['post_updated']) === 'post_updated', 'a code missing what it is about: no error');
    $ok(Reason::label(42) === '' && Reason::labels(['by hand', ['by_hand'], 42]) === 'by hand; Purged by hand', 'anything else: nothing, and the rest of the row is kept');

    // The log, as the page shows it: what came of each purge, and addresses a person can read.
    $logged = $w['options'][Settings::LOG_OPTION];
    $shown = function (array $row) use (&$w, $settings): array {
        $w['options'][Settings::LOG_OPTION] = [$row + ['time' => 1798763335, 'ok' => true, 'everything' => false, 'sites' => 0, 'pages' => ['/a/'], 'count' => 1, 'output' => '', 'reasons' => [['by_hand']]]];

        return Admin::logRows($settings)[0];
    };
    $came = fn (string $output, array $row = []): array => array_intersect_key($shown(['output' => $output] + $row), ['tone' => 1, 'result' => 1]);
    $ok($came($files(1)) === ['tone' => 'success', 'result' => '1 copy purged'] && $came($files(4127, 20)) === ['tone' => 'success', 'result' => '4,127 copies purged'] && $came("Page cache of 'blog' emptied — 412 page(s)", ['everything' => true]) === ['tone' => 'success', 'result' => 'Every cached page purged'], 'the log: copies left the cache, and how many; green');
    $ok($came($files(0)) === ['tone' => 'neutral', 'result' => 'Not in the cache'] && $came("Page cache of 'blog' emptied — 0 page(s)", ['everything' => true]) === ['tone' => 'neutral', 'result' => 'The cache was empty'], '…nothing was in the cache: not green');
    $ok($came($isOff) === ['tone' => 'warning', 'result' => 'The page cache was off'], '…the page cache off: a warning, as in the notices');
    $ok($came('sudo: a password is required', ['ok' => false]) === ['tone' => 'error', 'result' => 'sudo: a password is required'] && $came('', ['ok' => false]) === ['tone' => 'error', 'result' => Purger::NO_ANSWER] && $came($files(3, 500) . "\n" . Purger::NO_ANSWER, ['ok' => false]) === ['tone' => 'error', 'result' => 'only some of the pages were purged. ' . Purger::NO_ANSWER], '…a failure: why, also of one an older version logged with no answer, and when only some pages went');
    $ok($came('Done.') === ['tone' => 'neutral', 'result' => 'Done.'] && $came('') === ['tone' => 'neutral', 'result' => 'Cipi did not say what it purged'], '…an answer it does not know: as Cipi gave it, and no claim of its own');
    $ok($came($files(1) . "\nAfter the purge, a cipi_cache_purged callback failed: Exception: no") === ['tone' => 'success', 'result' => '1 copy purged. After the purge, a cipi_cache_purged callback failed: Exception: no'], '…a callback of cipi_cache_purged that threw is still in the log');
    $ok($shown(['output' => $files(1)])['output'] === $files(1), '…and what Cipi answered is there too, for who reads it from the REST API');
    $nothing = fn (string $output, array $row = []): bool => $shown(['output' => $output] + $row)['nothing'];
    $ok($nothing($isOff) && $nothing($files(0)) && ! $nothing($files(1)) && ! $nothing('Done.') && ! $nothing('') && ! $nothing('', ['ok' => false]), '…that nothing was purged is said only when Cipi said so: not of an answer that does not say, grey too');
    $ok($shown([])['why'] === 'By hand' && $shown(['reasons' => [['by_hand_post', 'news'], ['menu_updated']]])['why'] === 'By hand: “news”; A menu was saved' && Reason::labels([['by_hand'], ['by_hand_post', 'news']]) === 'Purged by hand; Purged by hand: “news”', '…by hand, not "purged by hand": it can follow "Nothing purged."; WP-CLI keeps its words');
    // The same log, in the script of the page: <!--<script> would keep the browser in the script past its end.
    $w['options'][Settings::LOG_OPTION][0]['reasons'] = [['comment', '<!--<script></script>']];
    $w['js'] = [];
    $admin->assets(Admin::HOOK);
    $script = $w['js']['cipi-cache-admin'];
    $ok(! str_contains($script, '<') && json_decode(substr($script, strlen('window.cipiCache = '), -1), true)['log'][0]['why'] === 'Comment on “<!--<script></script>”', 'what the page opens with: a tag in the log cannot end its script, nor keep it open, and reads the same');
    $w['options'] += ['date_format' => 'F j, Y', 'time_format' => 'g:i a'];
    $ok(array_intersect_key($shown([]), ['when' => 1, 'date' => 1]) === ['when' => '2027-01-01 00:28:55', 'date' => 'January 1, 2027, 12:28 am'], 'the log: the date as the site writes it, and to the second as before');
    unset($w['options']['date_format'], $w['options']['time_format']);
    $ok($shown([])['date'] === '2027-01-01 00:28', '…a site with no format of its own: a date all the same');

    $mir = '%d0%bc%d0%b8%d1%80';
    $r = $shown(['pages' => ["/{$mir}/*", '/caf%C3%A9/'], 'count' => 2, 'reasons' => [['post_published', 'post', $mir], ['by_hand_page', "/{$mir}/"]]]);
    $ok($r['why'] === 'Published: Post “мир”; By hand: /мир/' && $r['purged'] === '2 pages: /мир/* /café/', 'the log: a slug in another alphabet, and an address with accents, in letters');
    $kept = $w['options'][Settings::LOG_OPTION][0];
    $ok($kept['pages'][0] === "/{$mir}/*" && $kept['reasons'][0][2] === $mir && Reason::labels($kept['reasons']) === "Published: Post “{$mir}”; Purged by hand: /{$mir}/", '…only there: the log keeps them encoded, and WP-CLI prints them as before');
    $odd = ['/%ff%fe/', '/a%2Fb%20c%0A/', '/%e2%80%ae/', '/%c2%85/', '/100%/', '/%d0/'];
    $ok($shown(['pages' => $odd, 'count' => 6])['purged'] === '6 pages: ' . implode(' ', $odd), '…what is not UTF-8, a slash, a space, a line break, a mark that turns the text around: as it is');
    $ok($shown(['reasons' => ["wp cipi-cache purge {$mir}"]])['why'] === "wp cipi-cache purge {$mir}", '…and so is a reason in plain words');
    $r = $shown(['pages' => ['https://blog.example.com/x/', 'https://shop.example.com/x/', 'https://blog.example.com.evil.test/'], 'count' => 3, 'reasons' => [['by_hand_page', 'https://blog.example.com/x/']]]);
    $ok($r['why'] === 'By hand: /x/' && $r['purged'] === '3 pages: /x/ https://shop.example.com/x/ https://blog.example.com.evil.test/', 'the log of a multisite: a page of this site is its path, one of another keeps its address');
    $w['options'][Settings::LOG_OPTION] = $logged;

    $p = new Purger('blog', fn (array $a) => [0, '']);
    $p->addMany(['/a/', '/b/', '/c/'], Reason::of('comment', 'x'));
    $p->everything(Reason::of('menu_updated'));
    $ok($p->flush()['reasons'] === [['comment', 'x'], ['menu_updated']], 'each reason once, in the order it came');

    echo "--- DONOTCACHEPAGE\n";
    // A page, as WordPress sends it: the buffer opened on template_redirect, closed at the end.
    $page = function (callable $making) use ($w): string {
        $GLOBALS['wp']['actions']['template_redirect'] = [];
        $sent = 0;
        (new NoCache(function () use (&$sent): void { $sent++; }))->register();
        ob_start();
        do_action('template_redirect');
        $making();
        while (ob_get_level() > 1) {
            ob_end_flush();
        }
        return ob_get_clean() . "|{$sent}";
    };
    $ok($page(function (): void { echo '<p>hi</p>'; }) === '<p>hi</p>|0', 'a page without DONOTCACHEPAGE: sent as it is, no headers');
    $ok($page(function (): void { echo '<p>cart</p>'; define('DONOTCACHEPAGE', true); }) === '<p>cart</p>|1', 'DONOTCACHEPAGE defined while the page is made: the no-cache headers, the page unchanged');
    $GLOBALS['wp']['filters']['cipi_cache_donotcachepage'] = [fn () => false];
    $ok($page(function (): void { echo 'x'; }) === 'x|0', 'the filter returns false: the page is not held, no headers');
    $GLOBALS['wp']['filters']['cipi_cache_donotcachepage'] = [];
    $ok(NoCache::asked(), 'DONOTCACHEPAGE true is asked');

    echo "--- Never cache these pages (#64)\n";
    $of = static fn (string $address, array $pages): bool => NoCache::lists($pages, $address);
    $ok($of('/quote/', ['/quote/']) && $of('/quote/?gclid=abc&x=/other/', ['/quote/']) && ! $of('/quotes/', ['/quote/']) && ! $of('/quote/old/', ['/quote/']) && ! $of('/', ['/quote/']) && ! $of('/?x=/quote/', ['/quote/']), 'a page: itself, whatever follows the ?, and no other');
    $ok($of('/quote', ['/quote/']) && $of('/quote/', ['/quote']) && $of('/Quote/', ['/quote/']) && $of('//quote/', ['/quote/']) && $of('/%71uote/', ['/quote/']), '…written any way WordPress answers with the same page');
    $ok($of('/%d0%be%d0%bd%d0%b0/', ['/%D0%BE%D0%BD%D0%B0/']) && $of('/caf%C3%A9/', Settings::lines(['/café/'])['kept']), '…an address in another alphabet, or with an accent');
    $ok($of('/members/', ['/members/*']) && $of('/members', ['/members/*']) && $of('/members/a/b/?x=1', ['/members/*']) && ! $of('/members-area/', ['/members/*']) && $of('/members-area/', ['/members*']), 'every page under one: that page too, not one that starts alike');
    $ok($of('/', ['/']) && ! $of('/a/', ['/']) && $of('/', ['/*']) && $of('/a/', ['/*']) && ! $of('/a/', []) && ! $of('', ['/*']), 'the home page alone; every page; no list, no address: none');
    $w['home'] = 'https://example.com/blog';
    $ok($of('/blog/quote/', ['/blog/quote/']) && $of('/blog/quote/', ['https://example.com/blog/quote/']) && ! $of('/blog/quote/', ['/quote/']), 'WordPress in a folder: the path as the address has it');
    $w['multisite'] = true;
    $w['home'] = 'https://example.com/shop';
    $ok($of('/shop/quote/', ['https://example.com/shop/quote/']) && $of('/shop/quote/', ['/shop/quote/']) && ! $of('/shop/quote/', ['https://other.example.com/shop/quote/']) && ! $of('/quote/', ['/quote/']), 'a multisite: of this site only');
    $ok(NoCache::copies('https://example.com/shop/quote/') === ['https://example.com/shop/quote/', 'https://example.com/shop/quote'] && NoCache::copies('/quote') === ['/quote', '/quote/'] && NoCache::copies('/members/*') === ['/members/*', '/members'] && NoCache::copies('/members*') === ['/members*'] && NoCache::copies('/') === ['/'] && NoCache::copies('/*') === ['/*'], 'what it can have in the cache: with and without the last slash');
    $w['multisite'] = false;
    $w['home'] = 'https://blog.example.com';

    // The page as it is sent. DONOTCACHEPAGE is defined by now, in this process: the filter takes it out.
    $listed = function (string $address, array $never, bool $constant) use (&$w): string {
        $w['actions']['template_redirect'] = [];
        $w['options'][Settings::OPTION] = ['never' => $never];
        $w['filters']['cipi_cache_donotcachepage'] = [fn () => $constant];
        $_SERVER['REQUEST_URI'] = $address;
        $sent = [];
        (new NoCache(function (string $why) use (&$sent): void { $sent[] = $why; }, new Settings()))->register();
        ob_start();
        do_action('template_redirect');
        echo '<p>hi</p>';
        while (ob_get_level() > 1) {
            ob_end_flush();
        }
        unset($_SERVER['REQUEST_URI']);
        $w['filters']['cipi_cache_donotcachepage'] = [];
        $w['options'][Settings::OPTION] = [];
        return ob_get_clean() . '|' . implode(',', $sent);
    };
    $ok($listed('/quote/?gclid=x', ['/quote/'], false) === '<p>hi</p>|settings,settings', 'a page of the list: the no-cache headers as it starts and as it ends, the page unchanged');
    $ok($listed('/quote/', ['/quote/'], true) === '<p>hi</p>|settings,settings', '…with DONOTCACHEPAGE on it too: the reason is the list');
    $ok($listed('/other/', ['/quote/'], false) === '<p>hi</p>|' && $listed('/other/', ['/quote/'], true) === '<p>hi</p>|DONOTCACHEPAGE', 'another page: as before');

    // What is put in the list leaves the cache, with the events off too.
    $put = function (array $before, array $after, bool $enabled = true) use (&$w, $runner, &$ran, $siteOf): array {
        $w['actions'] = $w['action_args'] = [];
        $w['options'][Settings::OPTION] = ['enabled' => $enabled, 'never' => $before];
        $purger = new Purger('blog', $runner, $w['multisite'] ? $siteOf : null);
        (new Hooks($purger, new Settings()))->register();
        $ran = [];
        $w['options'][Settings::OPTION] = ['enabled' => $enabled, 'never' => $after];
        do_action('update_option_' . Settings::OPTION, ['enabled' => $enabled, 'never' => $before], $w['options'][Settings::OPTION]);
        $pages = $purger->pages();
        do_action('shutdown');
        return [$pages, count($ran)];
    };
    $ok($put(['/a/'], ['/a/', '/quote/', '/members/*']) === [['/members', '/members/*', '/quote', '/quote/'], 1], 'pages put in the list: they alone are purged');
    $ok($put([], ['/quote/'], false) === [['/quote', '/quote/'], 1], '…with "Purge when content changes" off too');
    $ok($put(['/a/', '/b/'], ['/b/']) === [[], 0] && $put(['/a/'], ['/a/']) === [[], 0], 'a page taken away, or nothing changed: nothing is purged');
    $ok(Reason::labels((new Settings())->log()[0]['reasons']) === 'Added to “Never cache these pages”', 'the log says why');
    $w['multisite'] = true;
    $ok($put([], ['/quote/', 'https://shop.example.com/x/']) === [['https://blog.example.com/quote', 'https://blog.example.com/quote/'], 1], 'a multisite: of this site, and one of another is left alone');
    $w['multisite'] = false;
    $w['actions'] = $w['action_args'] = [];
    $w['options'][Settings::OPTION] = [];
    $purger2 = new Purger('blog', $runner);
    (new Hooks($purger2, new Settings()))->register();
    do_action('add_option_' . Settings::OPTION, Settings::OPTION, ['never' => ['/quote/']]);
    $ok($purger2->pages() === ['/quote', '/quote/'], 'the first save of a site, which adds the option: the same');
    $purger2->flush();
    $w['actions'] = $w['action_args'] = [];

    $ok(Settings::sanitize(['never' => "/quote/\nquote\n/members/*"])['never'] === ['/quote/', '/members/*'] && Settings::schema()['properties']['never'] === Settings::schema()['properties']['always'], 'saved as "Also purge" is');
    $said = $api->saved(['x' => 1], [], new \WP_REST_Request(['cipi_cache' => ['never' => ['/quote/', 'quote', 'https://old.example.org/*']]], 'POST', '/wp/v2/settings'));
    $ok(array_column($said['cipi_cache_never_not_saved'] ?? [], 'line') === ['quote'] && array_column($said['cipi_cache_never_elsewhere'] ?? [], 'line') === ['https://old.example.org/*'] && ! isset($said['cipi_cache_not_saved']), 'a save says the lines that are not kept, and those of no page of this site');

    echo "--- Site Health's page cache test\n";
    (new PageCacheTest())->register();
    $h = apply_filters('site_status_page_cache_supported_cache_headers', ['cache-control' => null]);
    $hit = $h['x-cache-status'] ?? null;
    $ok(array_key_exists('cache-control', $h) && is_callable($hit), 'WordPress before 7.0: X-Cache-Status is added, the other headers kept');
    $ok($hit('HIT') && $hit('hit') && ! $hit('MISS') && ! $hit('BYPASS') && ! $hit('EXPIRED') && ! $hit('NO-HIT'), 'only HIT says the page came from the cache');
    $own = static fn (string $v): bool => true;
    $ok(PageCacheTest::headers(['x-cache-status' => $own])['x-cache-status'] === $own, 'WordPress 7.0 and later: its own check is kept');

    echo "--- Site Health\n";
    $tests = (new Health(new Purger('blog', $runner), $settings))->tests([]);
    $ok(isset($tests['async']['cipi_cache']) && $tests['async']['cipi_cache']['has_rest'] === true && str_ends_with($tests['async']['cipi_cache']['test'], '/wp-json/cipi-cache/v1/health'), 'an async test, through its REST route: it asks Cipi, so it runs after the page');
    $health = function (string $app, array $answer, array $options = []) use ($settings): array {
        $GLOBALS['wp']['options'][Settings::OPTION] = $options;
        return (new Health(new Purger($app, fn (array $a) => $answer), $settings))->run();
    };
    $r = $health('blog', [0, "Page cache of 'blog': 0 file(s) purged"]);
    $ok($r['status'] === 'good' && $r['test'] === 'cipi_cache' && str_contains($r['actions'], 'admin.php?page=cipi-cache'), 'Cipi answers, the cache is on: good, with a link to the page');
    $r = $health('blog', [0, "The page cache of 'blog' is off"]);
    $ok($r['status'] === 'recommended' && str_contains($r['description'], 'sudo cipi cache blog on'), 'the page cache is off: recommended, with the command that turns it on');
    $r = $health('blog', [1, 'sudo: a password is required']);
    $ok($r['status'] === 'critical' && str_contains($r['description'], 'one at a time:</p><p><code>sudo cipi cache blog off</code></p><p><code>sudo cipi cache blog on</code></p><p><code>sudo cipi self-update</code></p>'), 'sudo asks for a password: critical, with the commands in their order');
    $r = $health('blog', [1, 'sudo: /usr/local/bin/cipi-cache-clear: command not found']);
    $ok($r['status'] === 'critical' && str_contains($r['description'], '<code>sudo: /usr/local/bin/cipi-cache-clear: command not found</code>') && ! str_contains($r['description'], 'could not be reached'), 'another failure: critical, with what the server said as code, not the title again');
    $r = $health('www-data', [0, '']);
    $ok($r['status'] === 'critical' && str_contains($r['description'], 'CIPI_CACHE_APP'), 'not an app name: critical, define CIPI_CACHE_APP');
    $w['disabled'] = 'proc_open, exec';
    $r = $health('blog', [0, '']);
    unset($w['disabled']);
    $ok($r['status'] === 'critical' && str_contains($r['label'], 'PHP may not run commands') && str_ends_with($r['description'], 'On a Cipi app they are not.</p>'), 'PHP may not run commands: critical, and no empty line of code where there is no command');
    $r = $health('blog', [0, 'ok'], ['enabled' => false]);
    $ok($r['status'] === 'recommended' && str_contains($r['label'], 'does not purge'), 'purge on changes off: recommended');
    $r = $health('blog', [1, '']);
    $ok($r['status'] === 'critical' && str_contains($r['description'], 'the server said nothing') && str_contains($r['description'], '<code>sudo -n ' . Purger::HELPER . ' blog --status</code>'), 'a failure with no answer at all: says so, and the command that shows why');
    $r = $health('blog', [0, 'ok'], ['enabled' => false]);
    $ok(str_contains($r['description'], 'Purge when content changes is off'), '…named as the Cipi Cache page names the setting');

    $argv = [];
    $p = new Purger('blog', function (array $a) use (&$argv) { $argv[] = $a; return [0, 'ok']; });
    $p->add('/hello-world/', Reason::of('by_hand_page', '/hello-world/'));
    $GLOBALS['wp']['options'][Settings::OPTION] = [];
    $w['options'][Settings::LOG_OPTION] = [];
    $r = (new Health($p, $settings))->run();
    $ok($r['status'] === 'good' && $argv === [['sudo', '-n', Purger::HELPER, 'blog', '/cipi-cache-check-abcdefgh/']], 'the test asks Cipi once, for one page that does not exist — not every page');
    $ok($p->pending() && $settings->log() === [], 'what the request had queued (the weekly check runs in WP-Cron, beside a scheduled post) stays queued; nothing is logged');
    $argv = [];
    $p->flush();
    $ok($argv === [['sudo', '-n', Purger::HELPER, 'blog', '/hello-world/']], '…and goes at the end of the request, as it would have');

    $GLOBALS['wp']['routes'] = [];
    (new Health(new Purger('blog', $runner), $settings))->route();
    $route = $GLOBALS['wp']['routes']['cipi-cache/v1/health'] ?? [];
    $can = $route['permission_callback'] ?? static fn () => true;
    $GLOBALS['wp']['caps'] = [];
    $none = $can();
    $GLOBALS['wp']['caps'] = ['view_site_health_checks'];
    $view = $can();
    $GLOBALS['wp']['caps'] = ['manage_options'];
    $manage = $can();
    $GLOBALS['wp']['caps'] = ['view_site_health_checks', 'manage_options'];
    $both = $can();
    $GLOBALS['wp']['caps'] = [];
    $ok(($route['methods'] ?? '') === 'GET' && is_callable($route['callback'] ?? null) && ! $none && ! $view && ! $manage && $both, 'the route: GET, only for who may see Site Health and manage the plugin');

    $r = Health::result('critical', 'x', 'a <b> & "c"', "define('X', 'y');");
    $ok(str_contains($r['description'], 'a &lt;b&gt; &amp; &quot;c&quot;') && str_contains($r['description'], '<code>define(&#039;X&#039;, &#039;y&#039;);</code>'), 'what Cipi said is escaped');
    $w['options'][Settings::OPTION] = [];

    echo "\n=== {$pass} passed, {$fail} failed ===\n";
    exit($fail === 0 ? 0 : 1);
}
