<?php
/**
 * Tools → Cipi Cache, the toolbar menu, and the purge buttons.
 */

namespace Cipi\Cache;

final class Admin
{
    public const CAP = 'manage_options';

    public function __construct(private Purger $purger, private Settings $settings) {}

    public function register(): void
    {
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_init', [$this, 'settings']);
        add_action('admin_bar_menu', [$this, 'toolbar'], 100);
        add_action('admin_post_cipi_cache_purge', [$this, 'handlePurge']);
        add_action('admin_post_cipi_cache_check', [$this, 'handleCheck']);
        add_filter('post_row_actions', [$this, 'rowAction'], 10, 2);
        add_filter('page_row_actions', [$this, 'rowAction'], 10, 2);
        add_action('admin_notices', [$this, 'notice']);
    }

    public function menu(): void
    {
        add_management_page('Cipi Cache', 'Cipi Cache', self::CAP, 'cipi-cache', [$this, 'page']);
    }

    public function settings(): void
    {
        register_setting('cipi_cache', Settings::OPTION, ['type' => 'array', 'sanitize_callback' => [Settings::class, 'sanitize']]);
    }

    /** @param  \WP_Admin_Bar  $bar */
    public function toolbar($bar): void
    {
        if (! current_user_can(self::CAP)) {
            return;
        }
        $bar->add_node(['id' => 'cipi-cache', 'title' => 'Cipi Cache', 'href' => admin_url('tools.php?page=cipi-cache')]);
        if (! is_admin()) {
            $host = sanitize_text_field(wp_unslash((string) ($_SERVER['HTTP_HOST'] ?? '')));
            $uri = wp_unslash((string) ($_SERVER['REQUEST_URI'] ?? '/'));
            $path = Rules::path(set_url_scheme('http://' . $host . $uri));
            $bar->add_node(['parent' => 'cipi-cache', 'id' => 'cipi-cache-this', 'title' => esc_html__('Purge this page', 'cipi-cache'), 'href' => self::purgeUrl('page', $path)]);
        }
        $bar->add_node(['parent' => 'cipi-cache', 'id' => 'cipi-cache-all', 'title' => esc_html__('Purge every page', 'cipi-cache'), 'href' => self::purgeUrl('all')]);
    }

    /** @param  array<string, string>  $actions */
    public function rowAction(array $actions, \WP_Post $post): array
    {
        if (current_user_can(self::CAP) && $post->post_status === 'publish') {
            $actions['cipi_cache'] = '<a href="' . esc_url(self::purgeUrl('post', (string) $post->ID)) . '">' . esc_html__('Purge from cache', 'cipi-cache') . '</a>';
        }

        return $actions;
    }

    public static function purgeUrl(string $what, string $target = ''): string
    {
        return wp_nonce_url(admin_url('admin-post.php?action=cipi_cache_purge&what=' . rawurlencode($what) . '&target=' . rawurlencode($target)), 'cipi_cache_purge');
    }

    public function handlePurge(): void
    {
        if (! current_user_can(self::CAP)) {
            wp_die(esc_html__('You are not allowed to do this.', 'cipi-cache'), 403);
        }
        check_admin_referer('cipi_cache_purge');
        $what = sanitize_key((string) ($_GET['what'] ?? ''));
        $target = wp_unslash((string) ($_GET['target'] ?? ''));
        switch ($what) {
            case 'all':
                $this->purger->everything(Reason::of('by_hand'));
                break;
            case 'post':
                $post = get_post((int) $target);
                if ($post instanceof \WP_Post) {
                    $this->purger->addMany(Rules::forPost($post), Reason::of('by_hand_post', $post->post_name));
                }
                break;
            case 'page':
                $this->purger->add($target, Reason::of('by_hand'));
                break;
        }
        $result = $this->purger->flush();
        $this->settings->record($result);
        set_transient('cipi_cache_notice_' . get_current_user_id(), $result, 60);
        wp_safe_redirect(wp_get_referer() ?: admin_url('tools.php?page=cipi-cache'));
        exit;
    }

    public function handleCheck(): void
    {
        if (! current_user_can(self::CAP)) {
            wp_die(esc_html__('You are not allowed to do this.', 'cipi-cache'), 403);
        }
        check_admin_referer('cipi_cache_check');
        // A page that does not exist: nothing is deleted, and the answer says whether Cipi was reached.
        $this->purger->add('/cipi-cache-check-' . wp_generate_password(8, false) . '/', Reason::of('connection_check'));
        $result = $this->purger->flush();
        set_transient('cipi_cache_notice_' . get_current_user_id(), $result + ['check' => true], 60);
        wp_safe_redirect(admin_url('tools.php?page=cipi-cache'));
        exit;
    }

    public function notice(): void
    {
        $key = 'cipi_cache_notice_' . get_current_user_id();
        $result = get_transient($key);
        if (! is_array($result)) {
            return;
        }
        delete_transient($key);
        $class = $result['ok'] ? 'notice-success' : 'notice-error';
        if (! empty($result['check'])) {
            if (! $result['ok']) {
                /* translators: %s: the error Cipi or the server returned. */
                $text = sprintf(__('Cipi could not be reached: %s', 'cipi-cache'), $result['output']);
            } elseif (str_contains($result['output'], 'is off')) {
                /* translators: %s: the command that turns the page cache on, e.g. "cipi cache blog on". */
                $text = sprintf(__('Cipi answers, and the page cache of this app is off: turn it on with %s (or from the Cipi panel).', 'cipi-cache'), 'cipi cache ' . $this->purger->app() . ' on');
            } else {
                $text = __('Cipi answers: this site can purge its pages.', 'cipi-cache');
            }
        } elseif ($result['ok']) {
            $text = $result['everything']
                ? __('Every cached page was purged.', 'cipi-cache')
                /* translators: %d: the number of pages purged. */
                : sprintf(_n('%d page purged from the cache.', '%d pages purged from the cache.', count($result['pages']), 'cipi-cache'), count($result['pages']));
        } else {
            /* translators: %s: the error Cipi or the server returned. */
            $text = sprintf(__('The cache could not be purged: %s', 'cipi-cache'), $result['output']);
        }
        echo '<div class="notice ' . esc_attr($class) . ' is-dismissible"><p><strong>Cipi Cache.</strong> ' . esc_html($text) . '</p></div>';
    }

    public function page(): void
    {
        $s = $this->settings->all();
        $app = $this->purger->app();
        $canRun = Purger::canRun();
        $inline = ['em' => [], 'strong' => [], 'code' => []];
        ?>
        <div class="wrap">
            <h1>Cipi Cache</h1>
            <p><?php echo wp_kses(__("This site's pages are kept by nginx on the Cipi server, and visitors get them without PHP running. When something changes in WordPress, this plugin purges <em>the pages that change touches</em> — the post, its categories and tags, its author, its archives, the home page, the feeds, the sitemaps — and leaves the rest of the cache warm.", 'cipi-cache'), $inline); ?></p>

            <table class="widefat striped" style="max-width:820px">
                <tbody>
                <tr><th style="width:220px"><?php esc_html_e('Cipi app', 'cipi-cache'); ?></th><td><code><?php echo esc_html($app); ?></code><?php if (! Purger::validApp($app)) { ?> — <?php echo wp_kses(__('<strong>not an app name</strong>: define <code>CIPI_CACHE_APP</code> in wp-config.php', 'cipi-cache'), $inline); ?><?php } ?></td></tr>
                <tr><th><?php esc_html_e('Command', 'cipi-cache'); ?></th><td><code>sudo <?php echo esc_html(Purger::HELPER . ' ' . $app); ?> &lt;page&gt;…</code></td></tr>
                <tr><th><?php esc_html_e('PHP may run it', 'cipi-cache'); ?></th><td><?php echo $canRun ? esc_html__('yes', 'cipi-cache') : wp_kses(__('<strong>no</strong> — proc_open and exec are disabled for this site', 'cipi-cache'), $inline); ?></td></tr>
                </tbody>
            </table>
            <p>
                <a class="button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=cipi_cache_check'), 'cipi_cache_check')); ?>"><?php esc_html_e('Check the connection', 'cipi-cache'); ?></a>
                <a class="button" href="<?php echo esc_url(self::purgeUrl('all')); ?>"><?php esc_html_e('Purge every page', 'cipi-cache'); ?></a>
            </p>

            <form method="post" action="options.php">
                <?php settings_fields('cipi_cache'); ?>
                <h2><?php esc_html_e('Settings', 'cipi-cache'); ?></h2>
                <table class="form-table" role="presentation">
                    <tr><th scope="row"><?php esc_html_e('Purge on changes', 'cipi-cache'); ?></th><td><label><input type="checkbox" name="<?php echo esc_attr(Settings::OPTION); ?>[enabled]" value="1" <?php checked($s['enabled']); ?>> <?php esc_html_e('Purge when content changes', 'cipi-cache'); ?></label></td></tr>
                    <tr><th scope="row"><?php esc_html_e('What to purge', 'cipi-cache'); ?></th><td>
                        <label><input type="radio" name="<?php echo esc_attr(Settings::OPTION); ?>[mode]" value="smart" <?php checked($s['mode'], 'smart'); ?>> <?php esc_html_e('The pages a change touches', 'cipi-cache'); ?> <span class="description"><?php esc_html_e('(recommended)', 'cipi-cache'); ?></span></label><br>
                        <label><input type="radio" name="<?php echo esc_attr(Settings::OPTION); ?>[mode]" value="all" <?php checked($s['mode'], 'all'); ?>> <?php esc_html_e('Every page, on any change', 'cipi-cache'); ?> <span class="description"><?php esc_html_e('(simple; for a small site)', 'cipi-cache'); ?></span></label>
                    </td></tr>
                    <tr><th scope="row"><label for="cipi-always"><?php esc_html_e('Also purge, every time', 'cipi-cache'); ?></label></th><td>
                        <textarea id="cipi-always" name="<?php echo esc_attr(Settings::OPTION); ?>[always]" rows="4" cols="60" class="code" placeholder="/shop/&#10;/events/*"><?php echo esc_textarea(implode("\n", $s['always'])); ?></textarea>
                        <p class="description"><?php echo wp_kses(__('One per line: a path (<code>/shop/</code>), every page under one (<code>/events/*</code>). For pages that show content from elsewhere — a block of latest posts on a landing page.', 'cipi-cache'), $inline); ?></p>
                    </td></tr>
                </table>
                <?php submit_button(); ?>
            </form>

            <h2><?php esc_html_e('Last purges', 'cipi-cache'); ?></h2>
            <?php $log = $this->settings->log(); if ($log === []) { ?>
                <p><?php esc_html_e('Nothing purged yet.', 'cipi-cache'); ?></p>
            <?php } else { ?>
                <table class="widefat striped" style="max-width:1100px">
                    <thead><tr><th><?php esc_html_e('When', 'cipi-cache'); ?></th><th><?php esc_html_e('Why', 'cipi-cache'); ?></th><th><?php esc_html_e('Purged', 'cipi-cache'); ?></th><th><?php esc_html_e('Cipi said', 'cipi-cache'); ?></th></tr></thead>
                    <tbody>
                    <?php foreach ($log as $row) { ?>
                        <tr>
                            <td><?php echo esc_html(wp_date('Y-m-d H:i:s', (int) $row['time'])); ?></td>
                            <td><?php echo esc_html(Reason::labels((array) $row['reasons'])); ?></td>
                            <td><?php echo esc_html($row['everything'] ? __('every page', 'cipi-cache') : self::loggedPages($row)); ?></td>
                            <td><?php echo ($row['ok'] ? '' : '<strong>' . esc_html__('failed:', 'cipi-cache') . '</strong> ') . esc_html((string) $row['output']); ?></td>
                        </tr>
                    <?php } ?>
                    </tbody>
                </table>
            <?php } ?>
        </div>
        <?php
    }

    /**
     * "3 pages: /a/ /b/ /c/", the first six of a purge in the log.
     *
     * @param  array<string, mixed>  $row
     */
    private static function loggedPages(array $row): string
    {
        $count = (int) $row['count'];
        $shown = implode(' ', array_slice((array) $row['pages'], 0, 6)) . ($count > 6 ? ' …' : '');

        /* translators: 1: the number of pages purged, 2: the first of them, separated by spaces. */
        return sprintf(_n('%1$d page: %2$s', '%1$d pages: %2$s', $count, 'cipi-cache'), $count, $shown);
    }
}
