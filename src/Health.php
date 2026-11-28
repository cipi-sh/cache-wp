<?php
/**
 * A test in Tools → Site Health: does this site reach Cipi, and is the page
 * cache of its app on? When not, it says what to do.
 *
 * The test asks Cipi, through sudo, so the Site Health page runs it after it
 * has loaded, through `cipi-cache/v1/health`; WordPress's weekly check
 * (WP-Cron) calls it directly. It asks Cipi to purge a page that does not
 * exist, on its own (Purger::probe): nothing is deleted, nothing is logged,
 * and pages the request had queued for purging are left as they were.
 */

namespace Cipi\Cache;

// Asked for by its address: nothing. Not exit: Composer's autoloader can load
// this file before WordPress (Bedrock), and exit would end that process.
if (! defined('ABSPATH')) {
    return;
}

final class Health
{
    public const TEST = 'cipi_cache';

    public function __construct(private Purger $purger, private Settings $settings) {}

    public function register(): void
    {
        add_filter('site_status_tests', [$this, 'tests']);
        add_action('rest_api_init', [$this, 'route']);
    }

    /**
     * @param  array<string, array<string, mixed>>  $tests
     * @return array<string, array<string, mixed>>
     */
    public function tests(array $tests): array
    {
        $tests['async'][self::TEST] = [
            'label' => 'The page cache of Cipi',
            'test' => rest_url(Api::REST_NAMESPACE . '/health'),
            'has_rest' => true,
            'async_direct_test' => [$this, 'run'],
        ];

        return $tests;
    }

    public function route(): void
    {
        register_rest_route(Api::REST_NAMESPACE, '/health', [
            'methods' => 'GET',
            'callback' => [$this, 'run'],
            'permission_callback' => static fn (): bool => current_user_can('view_site_health_checks') && current_user_can(Admin::CAP),
        ]);
    }

    /** @return array<string, mixed> the test's result, as Site Health shows it */
    public function run(): array
    {
        $app = $this->purger->app();
        if (! Purger::validApp($app)) {
            return self::result('critical',
                "Cipi Cache does not know the Cipi app of this site ({$app})",
                'The plugin takes the app from the user PHP runs as, and this one is not the name of a Cipi app. Define it in wp-config.php:',
                "define('CIPI_CACHE_APP', 'blog');",
            );
        }
        if (! Purger::canRun()) {
            return self::result('critical',
                'This site cannot reach Cipi: PHP may not run commands',
                'proc_open and exec are disabled for this site, so the plugin cannot ask Cipi to purge pages. On a Cipi app they are not.',
            );
        }

        $result = $this->purger->probe();
        $check = Admin::checked($result, $app);
        if ($check['state'] === 'error') {
            if (str_contains($result['output'], 'password is required')) {
                return self::result('critical',
                    'This site cannot reach Cipi: sudo asks for a password',
                    'Cipi Cache asks Cipi to purge pages with sudo, through a rule that lets the app do it without a password. This app has none: on a Cipi server, it was created before Cipi could purge by page, and updating Cipi adds the rule:',
                    'sudo cipi self-update',
                );
            }

            return $result['output'] === ''
                ? self::result('critical',
                    'This site cannot reach Cipi',
                    'Cipi Cache asked Cipi, with sudo, to purge a page that does not exist: the command failed, and the server said nothing.',
                )
                : self::result('critical',
                    'This site cannot reach Cipi',
                    'Cipi Cache asked Cipi, with sudo, to purge a page that does not exist, and the server answered:',
                    $result['output'],
                );
        }
        if ($check['state'] === 'off') {
            return self::result('recommended',
                'The page cache of this Cipi app is off',
                'Cipi answers, but it does not keep this site\'s pages: every visit runs PHP. Turn the page cache on, on the server or from the app\'s Page cache tab in the Cipi panel:',
                'sudo cipi cache ' . $app . ' on',
            );
        }
        if (! $this->settings->enabled()) {
            return self::result('recommended',
                'Cipi Cache does not purge pages when content changes',
                'Purge when content changes is off: an edit shows up only when its pages expire, or when they are purged by hand.',
            );
        }

        return self::result('good',
            'This site purges its pages on Cipi',
            'Cipi answers, the page cache of this app is on, and a change in WordPress purges its pages at once.',
        );
    }

    /**
     * @param  string  $status  good, recommended or critical
     * @param  string  $command  shown under the description, as code: a command to run, or what the server said
     * @return array<string, mixed>
     */
    public static function result(string $status, string $label, string $description, string $command = ''): array
    {
        return [
            'label' => $label,
            'status' => $status,
            'badge' => ['label' => 'Performance', 'color' => 'blue'],
            'description' => '<p>' . esc_html($description) . '</p>' . ($command !== '' ? '<p><code>' . esc_html($command) . '</code></p>' : ''),
            'actions' => '<p><a href="' . esc_url(Admin::pageUrl()) . '">' . esc_html('Open Cipi Cache') . '</a></p>',
            'test' => self::TEST,
        ];
    }
}
