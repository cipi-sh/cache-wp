<?php
/**
 * Tools → Cipi Cache — the connection, how Cipi caches the site, the
 * plugin's settings, the last purges — the toolbar menu, and the purge
 * buttons.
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
            $bar->add_node(['parent' => 'cipi-cache', 'id' => 'cipi-cache-this', 'title' => 'Purge this page', 'href' => self::purgeUrl('page', $path)]);
        }
        $bar->add_node(['parent' => 'cipi-cache', 'id' => 'cipi-cache-all', 'title' => 'Purge every page', 'href' => self::purgeUrl('all')]);
    }

    /** @param  array<string, string>  $actions */
    public function rowAction(array $actions, \WP_Post $post): array
    {
        if (current_user_can(self::CAP) && $post->post_status === 'publish') {
            $actions['cipi_cache'] = '<a href="' . esc_url(self::purgeUrl('post', (string) $post->ID)) . '">Purge from cache</a>';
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
            wp_die('You are not allowed to do this.', 403);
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
            wp_die('You are not allowed to do this.', 403);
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
            $text = $result['ok']
                ? (str_contains($result['output'], 'is off') ? 'Cipi answers, and the page cache of this app is off: turn it on with sudo cipi cache ' . $this->purger->app() . ' on (or from the Cipi panel).' : 'Cipi answers: this site can purge its pages.')
                : 'Cipi could not be reached: ' . $result['output'];
        } elseif ($result['ok']) {
            $text = $result['everything'] ? 'Every cached page was purged.'
                : (($result['sites'] ?? []) !== [] && count($result['pages']) === count($result['sites']) ? 'Every cached page of this site was purged.' : self::pages(count($result['pages'])) . ' purged from the cache.');
        } else {
            $text = 'The cache could not be purged: ' . $result['output'];
        }
        echo '<div class="notice ' . esc_attr($class) . ' is-dismissible"><p><strong>Cipi Cache.</strong> ' . esc_html($text) . '</p></div>';
    }

    public function page(): void
    {
        $s = $this->settings->all();
        $app = $this->purger->app();
        $canRun = Purger::canRun();
        ?>
        <div class="wrap">
            <h1>Cipi Cache</h1>
            <p>This site's pages are kept by nginx on the Cipi server, and visitors get them without PHP running. When something changes in WordPress, this plugin purges <em>the pages that change touches</em> — the post, its categories and tags, its author, its archives, the home page, the feeds, the sitemaps — and leaves the rest of the cache warm.</p>

            <table class="widefat striped" style="max-width:820px">
                <tbody>
                <tr><th style="width:220px">Cipi app</th><td><code><?php echo esc_html($app); ?></code><?php if (! Purger::validApp($app)) { ?> — <strong>not an app name</strong>: define <code>CIPI_CACHE_APP</code> in wp-config.php<?php } ?></td></tr>
                <tr><th>Command</th><td><code>sudo <?php echo esc_html(Purger::HELPER . ' ' . $app); ?> &lt;page&gt;…</code></td></tr>
                <tr><th>PHP may run it</th><td><?php echo $canRun ? 'yes' : '<strong>no</strong> — proc_open and exec are disabled for this site'; ?></td></tr>
                </tbody>
            </table>
            <p>
                <a class="button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=cipi_cache_check'), 'cipi_cache_check')); ?>">Check the connection</a>
                <a class="button" href="<?php echo esc_url(self::purgeUrl('all')); ?>">Purge every page</a>
            </p>

            <h2>The page cache</h2>
            <p>How Cipi caches this site. None of it is set in WordPress: each line is changed on the server, with the command next to it, or from the Cipi panel.</p>
            <table class="widefat striped" style="max-width:1100px">
                <thead><tr><th style="width:180px"></th><th>Now</th><th style="width:420px">To change it, on the server</th></tr></thead>
                <tbody>
                <?php foreach ($this->purger->status()->rows($app) as $row) { ?>
                    <tr>
                        <th><?php echo esc_html($row['label']); ?></th>
                        <td><?php echo $row['attention'] ? '<strong>' . esc_html($row['value']) . '</strong>' : esc_html($row['value']); ?></td>
                        <td><?php foreach ($row['commands'] as $command) { ?><code style="white-space:nowrap"><?php echo esc_html($command); ?></code><br><?php } ?><?php if ($row['hint'] !== '') { ?><span class="description"><?php echo esc_html($row['hint']); ?></span><?php } ?></td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>

            <form method="post" action="options.php">
                <?php settings_fields('cipi_cache'); ?>
                <h2>Settings</h2>
                <table class="form-table" role="presentation">
                    <tr><th scope="row">Purge on changes</th><td><label><input type="checkbox" name="<?php echo esc_attr(Settings::OPTION); ?>[enabled]" value="1" <?php checked($s['enabled']); ?>> Purge when content changes</label></td></tr>
                    <tr><th scope="row">What to purge</th><td>
                        <label><input type="radio" name="<?php echo esc_attr(Settings::OPTION); ?>[mode]" value="smart" <?php checked($s['mode'], 'smart'); ?>> The pages a change touches <span class="description">(recommended)</span></label><br>
                        <label><input type="radio" name="<?php echo esc_attr(Settings::OPTION); ?>[mode]" value="all" <?php checked($s['mode'], 'all'); ?>> Every page, on any change <span class="description">(simple; for a small site)</span></label>
                    </td></tr>
                    <tr><th scope="row"><label for="cipi-always">Also purge, every time</label></th><td>
                        <textarea id="cipi-always" name="<?php echo esc_attr(Settings::OPTION); ?>[always]" rows="4" cols="60" class="code" placeholder="/shop/&#10;/events/*"><?php echo esc_textarea(implode("\n", $s['always'])); ?></textarea>
                        <p class="description">One per line: a path (<code>/shop/</code>), every page under one (<code>/events/*</code>). For pages that show content from elsewhere — a block of latest posts on a landing page.</p>
                    </td></tr>
                </table>
                <?php submit_button(); ?>
            </form>

            <h2>Last purges</h2>
            <?php $log = $this->settings->log(); if ($log === []) { ?>
                <p>Nothing purged yet.</p>
            <?php } else { ?>
                <table class="widefat striped" style="max-width:1100px">
                    <thead><tr><th>When</th><th>Why</th><th>Purged</th><th>Cipi said</th></tr></thead>
                    <tbody>
                    <?php foreach ($log as $row) { ?>
                        <tr>
                            <td><?php echo esc_html(wp_date('Y-m-d H:i:s', (int) $row['time'])); ?></td>
                            <td><?php echo esc_html(Reason::labels((array) $row['reasons'])); ?></td>
                            <td><?php echo esc_html($row['everything'] ? 'every page' : (! empty($row['sites']) && (int) $row['sites'] === (int) $row['count'] ? 'every page of this site' : self::loggedPages($row))); ?></td>
                            <td><?php echo ($row['ok'] ? '' : '<strong>failed:</strong> ') . esc_html((string) $row['output']); ?></td>
                        </tr>
                    <?php } ?>
                    </tbody>
                </table>
            <?php } ?>
        </div>
        <?php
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
        $shown = implode(' ', array_slice((array) $row['pages'], 0, 6)) . ($count > 6 ? ' …' : '');

        return self::pages($count) . ': ' . $shown;
    }
}
