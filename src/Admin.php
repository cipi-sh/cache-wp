<?php
/**
 * The Cipi Cache page (its own menu, a React page made of WordPress's own
 * components: the connection, how Cipi caches the site, the settings, the
 * last purges), the toolbar menu, and the purge links in the lists of posts.
 */

namespace Cipi\Cache;

// Asked for by its address: nothing. Not exit: Composer's autoloader can load
// this file before WordPress (Bedrock), and exit would end that process.
if (! defined('ABSPATH')) {
    return;
}

final class Admin
{
    public const CAP = 'manage_options';

    public const SLUG = 'cipi-cache';

    /** The log's address before it was a tab: it leads to the tab now. */
    public const LOG_SLUG = 'cipi-cache-log';

    /** The tabs of the page, as ?tab= names them. */
    public const TABS = ['overview', 'settings', 'log', 'server'];

    /** The page's hook, as WordPress names it. */
    public const HOOK = 'toplevel_page_cipi-cache';

    /**
     * Cipi's mark (cipi.sh) in one colour: four squares, the top right one with its prompt (>_) cut out.
     * One path, so WordPress paints it in the colours of the admin menu.
     */
    public const MARK = 'M2 2h28v28H2zM2 34h28v28H2zM34 34h28v28H34zM34 2h28v28H34zM41.41 7.59 49.83 16 41.41 24.41 38.59 21.59 44.17 16 38.59 10.41zM49 20h8v4h-8z';

    /**
     * The answer to a purge asked from the toolbar, on the site: under the toolbar, over the page, so the
     * theme's layout stays as it is. `all: revert` keeps the theme's own rules for a dialog, a button or a
     * paragraph out of it. The height of the toolbar is WordPress's variable: 32px, 46px on a phone. In high
     * contrast the background goes: the border and the dot stay.
     */
    private const ANSWER_STYLE = '#cipi-cache-answer,#cipi-cache-answer :is(p,form,button){all:revert;box-sizing:border-box}'
        . '#cipi-cache-answer{position:fixed;top:calc(var(--wp-admin--admin-bar--height,32px) + 8px);bottom:auto;inset-inline:0;z-index:99998;width:fit-content;max-width:min(480px,calc(100% - 16px));max-height:50vh;margin:0 auto;padding-block:7px;padding-inline:15px 7px;overflow:auto;border:1px solid rgba(255,255,255,.3);border-radius:8px;background:#1e1e1e;color:#fff;box-shadow:0 8px 24px rgba(0,0,0,.2);font:400 13px/20px -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Oxygen-Sans,Ubuntu,Cantarell,"Helvetica Neue",sans-serif;letter-spacing:normal;text-align:start;text-transform:none}'
        . '#cipi-cache-answer[open]{display:flex;gap:8px;align-items:flex-start}'
        . '#cipi-cache-answer p{position:relative;flex:1;min-width:0;margin:0;padding-block:6px;padding-inline:16px 0;outline:0;overflow-wrap:anywhere}'
        . '#cipi-cache-answer p::before{content:"";position:absolute;top:12px;inset-inline-start:0;width:8px;height:8px;border-radius:50%;background:#00a32a;forced-color-adjust:none}'
        . '#cipi-cache-answer.is-warning p::before{background:#dba617}'
        . '#cipi-cache-answer.is-error p::before{background:#f86368}'
        . '#cipi-cache-answer form{flex:none;margin:0}'
        . '#cipi-cache-answer button{display:block;width:32px;height:32px;margin:0;padding:8px;border:0;border-radius:4px;background:none;color:#fff;cursor:pointer}'
        . '#cipi-cache-answer button:hover{background:rgba(255,255,255,.1)}'
        . '#cipi-cache-answer button:focus-visible{outline:2px solid #fff;outline-offset:-2px}'
        . '#cipi-cache-answer svg{display:block;width:16px;height:16px;margin:0}'
        . '@media print{#cipi-cache-answer[open]{display:none}}';

    public function __construct(private Purger $purger, private Settings $settings) {}

    /** The mark as an SVG, filled with $fill (a colour, or currentColor). */
    public static function markSvg(string $fill): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><path fill="' . $fill . '" fill-rule="evenodd" d="' . self::MARK . '"/></svg>';
    }

    public function register(): void
    {
        add_action('admin_menu', [$this, 'menu']);
        add_action('init', [$this, 'settings']);
        add_action('admin_enqueue_scripts', [$this, 'assets']);
        add_action('admin_bar_menu', [$this, 'toolbar'], 100);
        add_action('wp_enqueue_scripts', [$this, 'toolbarStyle']);
        add_action('admin_enqueue_scripts', [$this, 'toolbarStyle']);
        add_action('admin_init', [$this, 'oldAddress']);
        add_action('admin_post_cipi_cache_purge', [$this, 'handlePurge']);
        add_filter('post_row_actions', [$this, 'rowAction'], 10, 2);
        add_filter('page_row_actions', [$this, 'rowAction'], 10, 2);
        add_filter('plugin_action_links_' . plugin_basename(CIPI_CACHE_FILE), [$this, 'pluginLinks']);
        add_action('admin_notices', [$this, 'notice']);
        add_action('enqueue_block_editor_assets', [$this, 'editorNotice']);
        add_action('template_redirect', [$this, 'answerHeaders']);
        add_action('wp_after_admin_bar_render', [$this, 'siteNotice']);
        add_filter('submenu_file', [$this, 'submenuFile'], 10, 2);
    }

    /**
     * The page is one, its tabs are many: the menu marks the entry of the tab
     * the page opens on (?tab=). The page itself keeps it right after that.
     */
    public function submenuFile(?string $file, string $parent = ''): ?string
    {
        $tab = self::currentTab();
        if ($parent === self::SLUG && ($_GET['page'] ?? '') === self::SLUG && $tab !== 'overview') {
            return self::tabSlug($tab);
        }

        return $file;
    }

    /** The tab the address asks for (?tab=), when it is one of the page's: else the overview. */
    public static function currentTab(): string
    {
        $tab = is_string($_GET['tab'] ?? null) ? sanitize_key(wp_unslash($_GET['tab'])) : '';

        return in_array($tab, self::TABS, true) ? $tab : 'overview';
    }

    public static function pageUrl(string $slug = self::SLUG): string
    {
        return admin_url('admin.php?page=' . $slug);
    }

    /** A tab's address in the menu, as WordPress takes it: relative to wp-admin. */
    public static function tabSlug(string $tab): string
    {
        return 'admin.php?page=' . self::SLUG . '&tab=' . $tab;
    }

    /** A tab's address: the page itself for the overview. */
    public static function tabUrl(string $tab): string
    {
        return $tab === 'overview' ? self::pageUrl() : admin_url(self::tabSlug($tab));
    }

    public function menu(): void
    {
        // The log was a page of its own: a bookmark of it opens its tab. Here, not on admin_init: by then
        // WordPress has turned away a page it does not know.
        global $pagenow;
        if ($pagenow === 'admin.php' && ($_GET['page'] ?? '') === self::LOG_SLUG && current_user_can(self::CAP)) {
            wp_safe_redirect(self::tabUrl('log'));
            exit;
        }
        $icon = 'data:image/svg+xml;base64,' . base64_encode(self::markSvg('#a7aaad'));
        add_menu_page('Cipi Cache', 'Cipi Cache', self::CAP, self::SLUG, [$this, 'page'], $icon, 81);
        add_submenu_page(self::SLUG, 'Cipi Cache', 'Overview', self::CAP, self::SLUG, [$this, 'page']);
        // One entry for each other tab of the page: an address, with no page of its own.
        foreach (['settings' => 'Settings', 'log' => 'Log', 'server' => 'Server'] as $tab => $label) {
            add_submenu_page(self::SLUG, "{$label} ‹ Cipi Cache", $label, self::CAP, self::tabSlug($tab));
        }
    }

    /** Registered on init, not admin_init: the settings page saves through the REST API. */
    public function settings(): void
    {
        register_setting('cipi_cache', Settings::OPTION, [
            'type' => 'object',
            'default' => Settings::defaults(),
            'sanitize_callback' => [Settings::class, 'sanitize'],
            'show_in_rest' => ['schema' => Settings::schema()],
        ]);
    }

    /** The page was under Tools before: a bookmark to it still gets there. */
    public function oldAddress(): void
    {
        global $pagenow;
        if ($pagenow === 'tools.php' && ($_GET['page'] ?? '') === self::SLUG) {
            wp_safe_redirect(self::pageUrl());
            exit;
        }
    }

    /** @param  list<string>|array<string, string>  $links */
    public function pluginLinks(array $links): array
    {
        array_unshift($links, '<a href="' . esc_url(self::tabUrl('settings')) . '">Settings</a>');

        return $links;
    }

    public function assets(string $hook): void
    {
        if ($hook !== self::HOOK) {
            return;
        }
        // Built by `npm run build` (js/ → assets/): page.asset.php lists the scripts of WordPress the page uses.
        $dir = dirname(CIPI_CACHE_FILE) . '/assets/';
        if (! is_file($dir . 'page.asset.php')) {
            return;
        }
        $asset = require $dir . 'page.asset.php';
        $url = plugin_dir_url(CIPI_CACHE_FILE) . 'assets/';
        wp_enqueue_style('cipi-cache-admin', $url . 'page.css', ['wp-components'], $asset['version']);
        wp_style_add_data('cipi-cache-admin', 'rtl', 'replace');
        wp_enqueue_script('cipi-cache-admin', $url . 'page.js', $asset['dependencies'], $asset['version'], true);
        // JSON_HEX_TAG: what the server said, or a title in the log, can neither close the <script> nor keep it open (<!--<script>).
        wp_add_inline_script('cipi-cache-admin', 'window.cipiCache = ' . wp_json_encode($this->boot(), JSON_HEX_TAG) . ';', 'before');
    }

    /**
     * What the page shows when it opens, so it has no loading state.
     *
     * @return array<string, mixed>
     */
    public function boot(): array
    {
        $app = $this->purger->app();
        $status = $this->purger->status();

        return [
            'app' => $app,
            'validApp' => Purger::validApp($app),
            'canRun' => Purger::canRun(),
            'command' => 'sudo ' . Purger::HELPER . ' ' . $app . ' <page>…',
            'settings' => $this->settings->all(),
            // Of "Also purge, every time": saved, and never purged on this site, each with why.
            'neverPurged' => Settings::neverPurged($this->settings->alwaysPurge()),
            // Of "Never cache these pages": saved, and of no page of this site.
            'neverElsewhere' => Settings::neverPurged($this->settings->neverCache()),
            // What is on every page, by group, as the settings name each: [id, label].
            'siteWide' => array_map(null, array_keys(Settings::SITE_WIDE), array_values(Settings::SITE_WIDE)),
            // Whose pages Is a page cached? can check, on the overview. As stored: home_url() is a language's
            // home page (/en/, ?lang=en) with some plugins, and the pages of the others are the site's too.
            'home' => set_url_scheme(rtrim((string) get_option('home'), '/') . '/'),
            'connection' => self::answered($status, $app),
            'log' => self::logRows($this->settings),
            'version' => CIPI_CACHE_VERSION,
            'tab' => self::currentTab(),
            'pageUrl' => self::pageUrl(),
            'multisite' => is_multisite(),
            'sitesUnder' => self::sitesUnder(),
        ] + self::standing($status, $app);
    }

    /**
     * The other sites in folders under this one, which *Purge every page* leaves out with a Cipi that takes
     * exceptions (Status::summary()): none (''), 'kept', or only 'some' of them or none at all ('dropped'), for
     * the filter cipi_cache_sites_kept or for how many one call can name.
     */
    private static function sitesUnder(): string
    {
        $scope = is_multisite() ? Rules::path(home_url('/')) . '*' : '';
        // One more than a call can name: with that many, not all of them are kept.
        $all = Rules::allUnder($scope, get_current_blog_id(), Purger::MAX_PER_CALL);
        if ($all === []) {
            return '';
        }
        $kept = Rules::sitesUnder($scope, get_current_blog_id(), Purger::MAX_PER_CALL - 1);

        return match (count($kept)) {
            0 => 'dropped',
            count($all) => 'kept',
            default => 'some',
        };
    }

    /**
     * How the cache stands: as the page opens, and again after a purge or a
     * check of the connection.
     *
     * @return array{cache: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    public static function standing(Status $status, string $app): array
    {
        return ['cache' => $status->rows($app, ObjectCache::now()), 'summary' => $status->summary()];
    }

    public function page(): void
    {
        ?>
        <div class="wrap cipi-cache-wrap" lang="en">
            <h1 class="screen-reader-text">Cipi Cache</h1>
            <div id="cipi-cache-root"></div>
            <noscript><p>This page needs JavaScript.</p></noscript>
        </div>
        <?php
    }

    /** @param  \WP_Admin_Bar  $bar */
    public function toolbar($bar): void
    {
        if (! current_user_can(self::CAP)) {
            return;
        }
        $bar->add_node([
            'id' => 'cipi-cache',
            'title' => '<span class="ab-icon" aria-hidden="true">' . self::markSvg('currentColor') . '</span><span class="ab-label">Cipi Cache</span>',
            'href' => self::pageUrl(),
            'meta' => ['title' => 'Cipi Cache'],
        ]);
        // From the keyboard, Enter on Cipi Cache opens this menu: without Overview here, the page could not be reached.
        $bar->add_node(['parent' => 'cipi-cache', 'id' => 'cipi-cache-overview', 'title' => 'Overview', 'href' => self::pageUrl()]);
        // The purge used most is near the top; the one that empties the cache is the last, far from it.
        if (! is_admin()) {
            $host = sanitize_text_field(wp_unslash((string) ($_SERVER['HTTP_HOST'] ?? '')));
            $uri = wp_unslash((string) ($_SERVER['REQUEST_URI'] ?? '/'));
            $path = Rules::path(set_url_scheme('http://' . $host . $uri));
            $bar->add_node(['parent' => 'cipi-cache', 'id' => 'cipi-cache-this', 'title' => 'Purge this page', 'href' => self::purgeUrl('page', $path)]);
        }
        $bar->add_node(['parent' => 'cipi-cache', 'id' => 'cipi-cache-settings', 'title' => 'Settings', 'href' => self::tabUrl('settings')]);
        $bar->add_node(['parent' => 'cipi-cache', 'id' => 'cipi-cache-log', 'title' => 'Log', 'href' => self::tabUrl('log')]);
        $bar->add_node(['parent' => 'cipi-cache', 'id' => 'cipi-cache-server', 'title' => 'Server', 'href' => self::tabUrl('server')]);
        $bar->add_node(['parent' => 'cipi-cache', 'id' => 'cipi-cache-all', 'title' => 'Purge every page', 'href' => self::purgeUrl('all')]);
    }

    /** The mark in the toolbar, of the admin and of the site: on a phone it is all the toolbar shows. */
    public function toolbarStyle(): void
    {
        if (! is_admin_bar_showing() || ! current_user_can(self::CAP)) {
            return;
        }
        wp_add_inline_style('admin-bar', '#wpadminbar #wp-admin-bar-cipi-cache>.ab-item .ab-icon{display:inline-flex;align-items:center;height:24px;margin-right:6px}#wpadminbar #wp-admin-bar-cipi-cache>.ab-item .ab-icon svg{width:16px;height:16px}@media screen and (max-width:782px){#wpadminbar #wp-admin-bar-cipi-cache{display:block}#wpadminbar #wp-admin-bar-cipi-cache>.ab-item{width:52px;text-align:center}#wpadminbar #wp-admin-bar-cipi-cache>.ab-item .ab-icon{height:46px;margin:0;padding:0;justify-content:center;width:52px}#wpadminbar #wp-admin-bar-cipi-cache>.ab-item .ab-icon svg{width:26px;height:26px}}');
        // Only on the one page that shows an answer: siteNotice().
        if (! is_admin() && $this->answer() !== null) {
            wp_add_inline_style('admin-bar', self::ANSWER_STYLE);
        }
    }

    /** @param  array<string, string>  $actions */
    public function rowAction(array $actions, \WP_Post $post): array
    {
        if (current_user_can(self::CAP) && $post->post_status === 'publish') {
            $actions['cipi_cache'] = '<a href="' . esc_url(self::purgeUrl('post', (string) $post->ID)) . '" aria-label="' . esc_attr('Purge from cache “' . _draft_or_post_title($post) . '”') . '">Purge from cache</a>';
        }

        return $actions;
    }

    public static function purgeUrl(string $what, string $target = ''): string
    {
        return wp_nonce_url(admin_url('admin-post.php?action=cipi_cache_purge&what=' . rawurlencode($what) . '&target=' . rawurlencode($target)), 'cipi_cache_purge');
    }

    /** The toolbar and the lists of posts: purge, then back where the click was. */
    public function handlePurge(): void
    {
        if (! current_user_can(self::CAP)) {
            wp_die('You are not allowed to do this.', 403);
        }
        check_admin_referer('cipi_cache_purge');
        $what = sanitize_key((string) ($_GET['what'] ?? ''));
        $target = wp_unslash((string) ($_GET['target'] ?? ''));
        $notice = null;
        switch ($what) {
            case 'all':
                $this->purger->everything(Reason::of('by_hand'));
                break;
            case 'post':
                $post = get_post((int) $target);
                if (! $post instanceof \WP_Post) {
                    // Deleted for good since the list was opened.
                    $notice = ['ok' => false, 'text' => 'That post is no longer there. Nothing was purged.'];
                    break;
                }
                $this->purger->addMany(Rules::forPost($post), Reason::of('by_hand_post', $post->post_name));
                break;
            case 'page':
                if (trim($target) === '') {
                    $notice = ['ok' => false, 'text' => 'The link does not say what to purge. Nothing was purged.'];
                    break;
                }
                $page = Purger::normalize($target);
                if ($page === null) {
                    $notice = ['ok' => false, 'text' => "Not a path to purge: {$target}. Nothing was purged."];
                    break;
                }
                // On a multisite, a page of this site only, as on the Cipi Cache page: the sites
                // share one cache, and a link can name another site's page, or a path of them all.
                $page = Api::onThisSite($page);
                if ($page === null) {
                    $notice = ['ok' => false, 'text' => Api::notThisSite($target) . ' Nothing was purged.'];
                    break;
                }
                $this->purger->add($page, Reason::of('by_hand_page', $page));
                break;
            default:
                $notice = ['ok' => false, 'text' => 'The link does not say what to purge. Nothing was purged.'];
        }
        if ($notice === null && ! $this->purger->pending()) {
            // The filter cipi_cache_post_pages left none: Cipi has nothing to be asked.
            $notice = ['ok' => false, 'text' => 'This post has no page to purge. Nothing was purged.'];
        }
        if ($notice === null) {
            $notice = $this->purger->flush();
            $this->settings->record($notice);
        }
        set_transient(self::noticeKey(), $notice, 60);
        wp_safe_redirect(wp_get_referer() ?: self::pageUrl());
        exit;
    }

    public function notice(): void
    {
        // The block editor hides the notices of wp-admin: it has its own, in editorNotice().
        if (get_current_screen()?->is_block_editor()) {
            return;
        }
        $answer = $this->answer();
        if ($answer === null) {
            return;
        }
        delete_transient(self::noticeKey());
        echo '<div class="notice notice-' . esc_attr($answer['tone']) . ' is-dismissible"><p lang="en"><strong>Cipi Cache.</strong> ' . esc_html($answer['text']) . '</p></div>';
    }

    /**
     * The same answer in the block editor, as one of its own messages: a success goes by, the rest stays until
     * it is closed. Only on the page that has an answer, and with the script of WordPress that is there already.
     */
    public function editorNotice(): void
    {
        // The Customizer runs this action too, and has no such messages.
        $screen = get_current_screen();
        if (! $screen?->is_block_editor()) {
            return;
        }
        $answer = $this->answer();
        if ($answer === null) {
            return;
        }
        $how = match (true) {
            $answer['tone'] === 'success' => ['type' => 'snackbar'],
            // The site editor shows the messages at the top only once a template is open.
            $screen->id === 'site-editor' => ['type' => 'snackbar', 'explicitDismiss' => true],
            default => ['type' => 'default'],
        };
        $notice = [$answer['tone'], $answer['text'], ['id' => 'cipi-cache'] + $how];
        // JSON_HEX_TAG: what the server said cannot close the <script>.
        if (wp_add_inline_script('wp-notices', 'wp.data.dispatch("core/notices").createNotice(...' . wp_json_encode($notice, JSON_HEX_TAG) . ');')) {
            delete_transient(self::noticeKey());
        }
    }

    /**
     * The same answer on the site, for a purge asked from the toolbar there: it was shown on the next page of
     * wp-admin only, and the click seemed to do nothing. It comes with the toolbar, so to who has one and may
     * purge; a page without a toolbar leaves it for wp-admin, as before.
     *
     * No script: an open <dialog>, whose form closes it. The focus starts on the words (autofocus), so a
     * screen reader says them and the next Tab is on Close. Escape closes it where the browser knows
     * `closedby`; where it does not, the button does. In English whatever the site's language, and it says so.
     */
    public function siteNotice(): void
    {
        if (is_admin() || ! current_user_can(self::CAP)) {
            return;
        }
        $answer = $this->answer();
        if ($answer === null) {
            return;
        }
        delete_transient(self::noticeKey());
        echo '<dialog open id="cipi-cache-answer" class="is-' . esc_attr($answer['tone']) . '" lang="en" aria-label="Cipi Cache" closedby="closerequest"><p tabindex="-1" autofocus>' . esc_html($answer['text']) . '</p>'
            . '<form method="dialog"><button type="submit" aria-label="Close"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="m3 3 10 10M13 3 3 13" fill="none" stroke="currentColor" stroke-width="1.5"/></svg></button></form></dialog>';
    }

    /** The page with the answer is for one reader, once: no cache keeps it, whatever it does with signed-in visitors. */
    public function answerHeaders(): void
    {
        if (is_admin_bar_showing() && current_user_can(self::CAP) && $this->answer() !== null) {
            nocache_headers();
        }
    }

    /**
     * What the last purge asked from a link answered, if it was not shown yet: a purge's result,
     * or what was refused before anything ran (`text`).
     *
     * @return array{tone: 'success'|'warning'|'error', text: string}|null
     */
    private function answer(): ?array
    {
        $result = get_transient(self::noticeKey());
        if (! is_array($result)) {
            return null;
        }

        // The page cache off: not an error, and nothing was purged.
        $off = $result['ok'] && Purger::found((string) ($result['output'] ?? ''))['off'];

        return ['tone' => $off ? 'warning' : ($result['ok'] ? 'success' : 'error'), 'text' => isset($result['text']) ? (string) $result['text'] : self::purged($result)];
    }

    private static function noticeKey(): string
    {
        return 'cipi_cache_notice_' . get_current_user_id();
    }

    /**
     * What a purge did, in a sentence, from what Cipi answered: with the page
     * cache off, or the pages not in it, nothing was purged, and that is not
     * an error.
     *
     * Cipi counts files, and a page can be more than one (see Purger::found()):
     * a number is of copies, unless it can only be one page.
     *
     * @param  array{ok: bool, everything: bool, pages: list<string>, output: string, sites?: list<string>}  $result
     */
    public static function purged(array $result): string
    {
        if (! $result['ok']) {
            // More than one call, and one of them went through: why is what the others said.
            $some = Purger::found($result['output'])['files'] !== null;
            $why = self::besides($result['output']) ?: Purger::NO_ANSWER;

            return ($some ? 'Some pages could not be purged: ' : 'The cache could not be purged: ') . $why . (str_ends_with($why, Purger::NO_ANSWER) ? '.' : '');
        }
        ['off' => $off, 'files' => $files] = Purger::found($result['output']);
        if ($off) {
            return 'The page cache is off on the server: there was nothing to purge.';
        }
        if ($files === null) {
            return 'Cipi answered without an error, and did not say what it purged.';
        }
        if ($result['everything']) {
            return $files > 0 ? 'Every cached page was purged.' : 'The cache was already empty: there was nothing to purge.';
        }
        $asked = count($result['pages']);
        if (($result['sites'] ?? []) !== [] && $asked === count($result['sites'])) {
            return $files > 0 ? 'Every cached page of this site was purged.' : 'No page of this site was in the cache: there was nothing to purge.';
        }
        $one = $asked === 1 && ! str_ends_with($result['pages'][0], '*');
        if ($files === 0) {
            return $one
                ? 'That page was not in the cache: there was nothing to purge.'
                : 'Nothing to purge: none of the pages asked for was in the cache.';
        }

        return $one || $files === 1 ? '1 page purged from the cache.' : "{$files} cached copies purged: a page can have more than one.";
    }

    /**
     * What is in an answer besides the lines Purger::found() reads: why a call failed, a warning of sudo's, a
     * callback that threw. Each line once: the calls of one purge mostly fail alike.
     */
    private static function besides(string $output): string
    {
        $rest = (string) preg_replace("/^(?:Page cache of '|The page cache of '[^']*' is off).*$/m", '', $output);

        return trim(implode("\n", array_unique(explode("\n", $rest))));
    }

    /**
     * The domain of a URL that Cipi refused because the app does not have it, neither as its own nor as an alias;
     * '' for any other answer. Cipi says only "not a page of": of a path, or of a URL on the site's own domain, that
     * is something else, and its words stay.
     */
    public static function foreignHost(string $output): string
    {
        if (! preg_match("#^cipi-cache-clear: not a page of '[^']*': https?://([^/:\s]+)\S*$#D", self::besides($output), $url)) {
            return '';
        }

        return $url[1] === strtolower((string) parse_url(home_url('/'), PHP_URL_HOST)) ? '' : $url[1];
    }

    /**
     * What a purge in the log came to, in a few words, and the colour of its dot. Green is for copies that left
     * the cache: with none in it, or the page cache off, nothing was purged, and that is not an error.
     *
     * @param  array<string, mixed>  $row
     * `nothing`: Cipi said that no copy left the cache. The overview writes it, and does not take it from the colour:
     * grey is also for an answer that does not say.
     *
     * @return array{tone: 'success'|'neutral'|'warning'|'error', result: string, nothing: bool}
     */
    private static function outcome(array $row): array
    {
        $output = (string) $row['output'];
        ['off' => $off, 'files' => $files] = Purger::found($output);
        $rest = self::besides($output);
        if (! $row['ok']) {
            $host = self::foreignHost($output);
            $rest = $host !== '' ? "{$host} is not a domain of the app" : $rest;

            // A failure logged before the plugin had words for one with no answer.
            return ['tone' => 'error', 'result' => ($files !== null ? 'only some of the pages were purged. ' : '') . ($rest ?: Purger::NO_ANSWER), 'nothing' => false];
        }
        [$tone, $words] = match (true) {
            $off => ['warning', 'The page cache was off'],
            $files === null => ['neutral', $rest === '' ? 'Cipi did not say what it purged' : ''],
            $files === 0 => ['neutral', $row['everything'] ? 'The cache was empty' : 'Not in the cache'],
            (bool) $row['everything'] => ['success', 'Every cached page purged'],
            default => ['success', $files === 1 ? '1 copy purged' : number_format($files) . ' copies purged'],
        };

        return ['tone' => $tone, 'result' => $words . ($words !== '' && $rest !== '' ? '. ' : '') . $rest, 'nothing' => $off || $files === 0];
    }

    /**
     * What a connection check found: `ok`, `off` (Cipi answers, the page cache is off) or `error`, and a sentence.
     *
     * @param  array{ok: bool, output: string}  $result
     * @return array{state: string, text: string}
     */
    public static function checked(array $result, string $app): array
    {
        if (! $result['ok']) {
            return self::connection('error', $app, $result['output']);
        }

        return self::connection(str_contains($result['output'], 'is off') ? 'off' : 'ok', $app);
    }

    /**
     * The connection as the page opens, from what `--status` answered: the
     * command is the one a purge runs, through the same sudo rule, so an
     * answer is enough — the page asks Cipi once, not three times.
     * Check again, on the page, runs a whole check.
     *
     * @return array{state: string, text: string}
     */
    public static function answered(Status $status, string $app): array
    {
        if ($status->state() === Status::FAILED) {
            return self::connection('error', $app, $status->output());
        }

        return self::connection(empty($status->data()['enabled']) ? 'off' : 'ok', $app);
    }

    /** @return array{state: string, text: string} */
    private static function connection(string $state, string $app, string $output = ''): array
    {
        return match ($state) {
            'error' => ['state' => 'error', 'text' => 'Cipi could not be reached: ' . ($output !== '' ? $output : 'the command failed, and the server said nothing.')],
            'off' => ['state' => 'off', 'text' => 'Cipi answers, and the page cache of this app is off: turn it on with sudo cipi cache ' . $app . ' on (or from the Cipi panel).'],
            default => ['state' => 'ok', 'text' => 'Cipi answers: this site can purge its pages.'],
        };
    }

    /**
     * The log, put into words for the reader. `purged` is what Cipi was asked
     * for; `result`, what came of it, and `output`, what Cipi answered, as it
     * is. `when` is to the second; `date`, as the site writes dates.
     *
     * @return list<array{time: int, when: string, date: string, why: string, purged: string, ok: bool, tone: string, result: string, nothing: bool, output: string}>
     */
    public static function logRows(Settings $settings): array
    {
        $rows = [];
        $format = implode(', ', array_filter([(string) get_option('date_format'), (string) get_option('time_format')])) ?: 'Y-m-d H:i';
        foreach ($settings->log() as $row) {
            // What a reason is about can be an address, or a slug. A reason in plain words is shown as it is.
            $reasons = array_map(static fn ($reason) => is_array($reason) ? array_map(static fn ($part) => is_string($part) ? self::readable($part) : $part, $reason) : $reason, (array) $row['reasons']);
            $rows[] = [
                'time' => (int) $row['time'],
                'when' => wp_date('Y-m-d H:i:s', (int) $row['time']),
                'date' => wp_date($format, (int) $row['time']),
                'why' => Reason::labels(array_map([self::class, 'byHand'], $reasons)),
                'purged' => $row['everything'] ? 'every page' : (! empty($row['sites']) && (int) $row['sites'] === (int) $row['count'] ? 'every page of this site' : self::loggedPages($row)),
                'ok' => (bool) $row['ok'],
                // A failure logged before the plugin had words for one with no answer.
                'output' => ! $row['ok'] && (string) $row['output'] === '' ? Purger::NO_ANSWER : (string) $row['output'],
            ] + self::outcome($row);
        }

        return $rows;
    }

    /**
     * "By hand: /x/" on the page, where "Failed." or "Nothing purged." can be right before it. In WP-CLI it is
     * still "Purged by hand: /x/", as Reason has it.
     *
     * @param  mixed  $reason  a reason from the log
     * @return mixed
     */
    private static function byHand($reason)
    {
        return is_array($reason) && str_starts_with((string) ($reason[0] ?? ''), 'by_hand')
            ? ucfirst(substr(Reason::label($reason), strlen('Purged ')))
            : $reason;
    }

    /**
     * An address as a person reads it, to show it only: what the log keeps and what Cipi is sent stay encoded.
     *
     * A page of this site is its path. The letters of other alphabets are letters again, as in the address bar of
     * a browser: `%d0%bc%d0%b8%d1%80` is мир. What is not valid UTF-8, or would not be seen (a space, a mark that
     * turns the text around), stays as it is, and so does all of ASCII: %2F is not a slash of the path.
     */
    private static function readable(string $text): string
    {
        if (preg_match('#^https?://[^/]+#i', home_url('/'), $site) && stripos($text, $site[0] . '/') === 0) {
            $text = substr($text, strlen($site[0]));
        }

        return (string) preg_replace_callback('/(?:%[89a-f][0-9a-f])+/i', static function (array $m): string {
            $letters = rawurldecode($m[0]);

            return preg_match('/^[^\p{C}\p{Z}]+$/u', $letters) === 1 ? $letters : $m[0];
        }, $text);
    }

    /** "1 page", "3 pages". */
    public static function pages(int $count): string
    {
        return $count === 1 ? '1 page' : $count . ' pages';
    }

    /**
     * "3 pages: /a/ /b/ /c/", the first six of a purge in the log.
     *
     * @param  array<string, mixed>  $row
     */
    private static function loggedPages(array $row): string
    {
        $count = (int) $row['count'];
        $shown = implode(' ', array_map([self::class, 'readable'], array_slice((array) $row['pages'], 0, 6))) . ($count > 6 ? ' …' : '');

        return self::pages($count) . ': ' . $shown;
    }
}
