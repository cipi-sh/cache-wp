<?php
/**
 * wp cipi-cache — purge from the shell, a cron or a deploy script.
 *
 *   wp cipi-cache purge /hello-world/ '/category/news/*'
 *   wp cipi-cache purge --post=123
 *   wp cipi-cache purge --all                 (a multisite: this site; --network: every site)
 *   wp cipi-cache status
 */

namespace Cipi\Cache;

// Asked for by its address: nothing. Not exit: Composer's autoloader can load
// this file before WordPress (Bedrock), and exit would end that process.
if (! defined('ABSPATH')) {
    return;
}

final class Command
{
    public function __construct(private Purger $purger, private Settings $settings) {}

    /**
     * Purge pages of the cache.
     *
     * ## OPTIONS
     *
     * [<page>...]
     * : A path (/hello-world/), a prefix (/category/news/*), or a URL of the site.
     *
     * [--post=<id>]
     * : The pages a post is on: the post, its archives, the listings.
     *
     * [--all]
     * : Every page of the site.
     *
     * [--network]
     * : On a multisite: every page of every site (the whole app).
     *
     * @param  list<string>  $args
     * @param  array<string, string>  $assoc
     */
    public function purge(array $args, array $assoc): void
    {
        if (isset($assoc['network'])) {
            $this->purger->everything('wp cipi-cache purge --network', true);
        } elseif (isset($assoc['all'])) {
            $this->purger->everything('wp cipi-cache purge --all');
        }
        if (isset($assoc['post'])) {
            $post = get_post((int) $assoc['post']);
            if (! $post instanceof \WP_Post) {
                \WP_CLI::error("No post {$assoc['post']}");
            }
            $this->purger->addMany(Rules::forPost($post), "wp cipi-cache purge --post={$post->ID}");
        }
        foreach ($args as $page) {
            if (Purger::normalize($page) === null) {
                \WP_CLI::error("Not a page: {$page} — a path (/x/), a prefix (/x/*) or a URL of the site");
            }
            $this->purger->add($page, 'wp cipi-cache purge');
        }
        if (! $this->purger->pending()) {
            \WP_CLI::error('Nothing to purge: name a page, --post=<id>, --all or --network');
        }
        $pages = $this->purger->pages();
        $result = $this->purger->flush();
        $this->settings->record($result);
        if (! $result['ok']) {
            \WP_CLI::error(Admin::purged($result));
        }
        foreach ($result['everything'] ? [] : $pages as $p) {
            \WP_CLI::line("  {$p}");
        }
        \WP_CLI::success($result['output'] !== '' ? $result['output'] : Admin::purged($result));
    }

    /**
     * Where the plugin stands: the app, whether Cipi answers, how the cache
     * is set up on the server, the last purges.
     *
     * @param  list<string>  $args
     * @param  array<string, string>  $assoc
     */
    public function status(array $args, array $assoc): void
    {
        $s = $this->settings->all();
        \WP_CLI::line('App:      ' . $this->purger->app());
        \WP_CLI::line('Enabled:  ' . ($s['enabled'] ? 'yes' : 'no'));
        \WP_CLI::line('Mode:     ' . ($s['mode'] === Settings::MODE_ALL ? 'every page on any change' : 'the pages a change touches'));
        // A page that does not exist, asked for on its own: the pages queued in
        // this request stay queued, and are purged and logged as their change says.
        $r = $this->purger->probe();
        \WP_CLI::line('Cipi:     ' . ($r['ok'] ? $r['output'] : 'not reached — ' . ($r['output'] !== '' ? $r['output'] : 'the command failed, and the server said nothing')));
        $status = $this->purger->status();
        \WP_CLI::line('Cache:    ' . $status->line());
        if ($status->state() === Status::OK && $status->data()['exclude'] !== []) {
            \WP_CLI::line('Excluded: ' . implode(' ', $status->data()['exclude']));
        }
        if ($status->state() === Status::OK && ! empty($status->data()['cookies'])) {
            \WP_CLI::line('Cookies:  ' . implode(' ', $status->data()['cookies']));
        }
        if ($status->state() === Status::OK && ! empty($status->data()['params'])) {
            \WP_CLI::line('Params:   ' . implode(' ', $status->data()['params']));
        }
        foreach ($status->rows($this->purger->app()) as $row) {
            if ($row['key'] === 'warm') {
                \WP_CLI::line('Warmed:   ' . $row['value']);
            }
        }
        foreach (array_slice($this->settings->log(), 0, 5) as $row) {
            \WP_CLI::line(sprintf('  %s  %s  %s%s', wp_date('Y-m-d H:i', (int) $row['time']), $row['everything'] ? 'every page' : $row['count'] . ' page(s)', Reason::labels((array) $row['reasons']), $row['ok'] ? '' : ' (failed)'));
        }
    }
}
