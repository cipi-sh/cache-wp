<?php
/**
 * Collects the pages to purge during a request and asks Cipi to purge them
 * once, at the end of it.
 *
 * Cipi keeps the pages of an app in nginx's cache, as files that belong to
 * nginx. The app's own user may ask root for one thing about them, without a
 * password: `sudo /usr/local/bin/cipi-cache-clear <app> [<page>…]`. That is
 * what this class runs — with every page of the request in one call. The
 * same command with `--status` says how the cache is set up, and only reads.
 *
 * A page is a path (`/hello-world/`: every domain of the app, http and https,
 * with its `?utm_…` variants), a prefix (`/category/news/*`), or a full URL
 * (`https://shop.example.com/x/`: that host only — the multisite case).
 *
 * `--except=<page>` keeps what it names. The main site of a network in
 * sub-folders is `https://example.com/*`, and so are the other sites: they are
 * its exceptions. An older Cipi refuses the whole call and purges nothing, and
 * the site is asked for again without them.
 */

namespace Cipi\Cache;

// Asked for by its address: nothing. Not exit: Composer's autoloader can load
// this file before WordPress (Bedrock), and exit would end that process.
if (! defined('ABSPATH')) {
    return;
}

final class Purger
{
    public const HELPER = '/usr/local/bin/cipi-cache-clear';

    /** What the helper takes at once. */
    public const MAX_PER_CALL = 500;

    /** Past this, one clear of everything is cheaper and as correct. */
    public const CLEAR_ABOVE = 1500;

    /** What stands for Cipi's answer when the command failed and printed nothing. */
    public const NO_ANSWER = 'the command failed, and the server said nothing';

    /** @var array<string, true> */
    private array $pages = [];

    private bool $everything = false;

    /** @var array<string, true> on a multisite: the sites whose every page goes, each as one prefix */
    private array $sites = [];

    /**
     * Apart from $sites, which go whole: a site with other sites under its
     * prefix, which stay. Every page of it, and not of them.
     *
     * @var array<string, list<string>> the site's prefix => theirs
     */
    private array $spared = [];

    /** @var list<string|list<string>> why, for the log: a string, or a code and what it is about (see Reason) */
    private array $reasons = [];

    /** @var callable(list<string>): array{0: int, 1: string} runs the command: [exit code, output] */
    private $runner;

    /** @var (callable(): ?string)|null on a multisite: every page of the site a change is on, as one prefix */
    private $site;

    /** @var (callable(string, int): list<string>)|null on a multisite: the other sites under a prefix, no more than so many */
    private $others;

    /**
     * @param  string  $app  the app's name on the server (its Linux user)
     * @param  callable|null  $runner  for tests; the default runs the command with proc_open or exec
     * @param  callable|null  $site  on a multisite: gives `https://shop.example.com/*`, every page of the
     *                               site WordPress is on when it is called (the sites share one Cipi app,
     *                               and one cache); null on a single site
     * @param  callable|null  $others  on a multisite: given that prefix and a number, the other sites whose
     *                                 pages are under it (`https://example.com/shop/*`), at most so many
     */
    public function __construct(private string $app, ?callable $runner = null, ?callable $site = null, ?callable $others = null)
    {
        $this->runner = $runner ?? [self::class, 'run'];
        $this->site = $site;
        $this->others = $others;
    }

    public function app(): string
    {
        return $this->app;
    }

    /**
     * One page, a prefix, or a URL; anything else is dropped.
     *
     * @param  string|list<string>  $reason  a string, or Reason::of(…)
     */
    public function add(string $page, string|array $reason = ''): void
    {
        $page = self::normalize($page);
        if ($page === null) {
            return;
        }
        $this->pages[$page] = true;
        // "/*" of the main site is not the sites under it. Known now: the request may end on another site.
        if ($page === $this->siteScope() && ! isset($this->spared[$page]) && ($others = $this->othersUnder($page)) !== []) {
            $this->spared[$page] = $others;
        }
        $this->remember($reason);
    }

    /**
     * @param  iterable<string>  $pages
     * @param  string|list<string>  $reason  a string, or Reason::of(…)
     */
    public function addMany(iterable $pages, string|array $reason = ''): void
    {
        foreach ($pages as $page) {
            $this->add((string) $page, $reason);
        }
    }

    /**
     * Every page: a menu, a widget, the theme — what is on every page. Of the
     * app; on a multisite, of the site the change is on, unless $network.
     *
     * @param  string|list<string>  $reason  a string, or Reason::of(…)
     */
    public function everything(string|array $reason = '', bool $network = false): void
    {
        // On a multisite the sites share the app's cache: a menu saved on one
        // site is every page of that site, not of the others. $network is for
        // what changes them all — an update, a plugin activated for the network.
        $scope = $network ? null : $this->siteScope();
        if ($scope === null) {
            $this->everything = true;
        } elseif (! isset($this->sites[$scope]) && ! isset($this->spared[$scope])) {
            $others = $this->othersUnder($scope);
            if ($others === []) {
                $this->sites[$scope] = true;
            } else {
                $this->spared[$scope] = $others;
            }
        }
        $this->remember($reason);
    }

    /** Every page of the site WordPress is on now, as one prefix — null on a single site. */
    private function siteScope(): ?string
    {
        if ($this->site === null) {
            return null;
        }
        $scope = ($this->site)();
        $scope = is_string($scope) ? self::normalize($scope) : null;

        // A prefix on a host of its own, or nothing: never a bare "/*", which is every site.
        return $scope !== null && str_ends_with($scope, '*') && preg_match('#^https?://#', $scope) ? $scope : null;
    }

    /**
     * The other sites under the prefix of the site WordPress is on: what its
     * every page is not. One call takes them all or it cannot name them, so a
     * network with more keeps the first ones; the rest go along, as all did.
     *
     * @return list<string>
     */
    private function othersUnder(string $scope): array
    {
        return $this->others === null ? [] : ($this->others)($scope, self::MAX_PER_CALL - 1);
    }

    /**
     * Whether a page, or a prefix, has something in common with one of these prefixes.
     *
     * @param  list<string>  $prefixes
     */
    private static function touches(string $page, array $prefixes): bool
    {
        $start = str_ends_with($page, '*') ? substr($page, 0, -1) : null;
        foreach ($prefixes as $prefix) {
            $prefix = substr($prefix, 0, -1);
            if (str_starts_with($page, $prefix) || ($start !== null && str_starts_with($prefix, $start))) {
                return true;
            }
        }

        return false;
    }

    /** @param  string|list<string>  $reason */
    private function remember(string|array $reason): void
    {
        if ($reason !== '' && $reason !== [] && count($this->reasons) < 20 && ! in_array($reason, $this->reasons, true)) {
            $this->reasons[] = $reason;
        }
    }

    /**
     * How Cipi has this app's cache set up — on or off, how long a page is
     * kept, the size, on disk or in memory, the paths kept out, the pages it
     * holds now: `sudo cipi-cache-clear <app> --status`, which only reads.
     */
    public function status(): Status
    {
        if (! self::validApp($this->app)) {
            return Status::fromAnswer(2, $this->noApp());
        }
        [$code, $out] = ($this->runner)(['sudo', '-n', self::HELPER, $this->app, '--status']);

        return Status::fromAnswer((int) $code, (string) $out);
    }

    public function pending(): bool
    {
        return $this->everything || $this->sites !== [] || $this->spared !== [] || $this->pages !== [];
    }

    /** @return list<string> */
    public function pages(): array
    {
        $pages = array_keys($this->pages);
        sort($pages);

        return $pages;
    }

    /** Whether what was collected is every page of the app. */
    public function wantsEverything(): bool
    {
        return $this->everything || (count($this->pages) > self::CLEAR_ABOVE && $this->siteScope() === null);
    }

    /**
     * Whether every page of the site WordPress is on goes: nothing of it needs
     * to be worked out any more. On a multisite, past CLEAR_ABOVE pages of the
     * site it does from here on: flush() may run on another site, and would
     * send those pages alone.
     */
    public function wantsSite(): bool
    {
        $site = $this->siteScope();
        if ($site === null || $this->everything) {
            return $this->wantsEverything();
        }
        $prefix = substr($site, 0, -1);
        // Every page of it, and not of the sites under it.
        if (isset($this->spared[$site])) {
            return true;
        }
        foreach (array_keys($this->sites) as $whole) {
            if (str_starts_with($prefix, substr($whole, 0, -1))) {
                return true;
            }
        }
        if (count($this->pages) <= self::CLEAR_ABOVE) {
            return false;
        }
        $stay = $this->othersUnder($site);
        $others = array_filter($this->pages, static fn (string $page): bool => ! str_starts_with($page, $prefix) || self::touches($page, $stay), ARRAY_FILTER_USE_KEY);
        if (count($this->pages) - count($others) <= self::CLEAR_ABOVE) {
            return false;
        }
        $this->pages = $others;
        if ($stay === []) {
            $this->sites[$site] = true;
        } else {
            $this->spared[$site] = $stay;
        }

        return true;
    }

    /**
     * Asks Cipi to purge what was collected, and forgets it.
     *
     * `everything`: every page of the app. `sites`: on a multisite, the sites
     * whose every page went (each a prefix, also in `pages`).
     *
     * @return array{ok: bool, everything: bool, sites: list<string>, pages: list<string>, output: string, reasons: list<string|list<string>>}
     */
    public function flush(): array
    {
        $pages = $this->pages();
        $everything = $this->wantsEverything();
        $scope = $everything ? null : $this->siteScope();
        if ($scope !== null && ! isset($this->sites[$scope]) && ! isset($this->spared[$scope])) {
            // Past that many pages one clear is cheaper: of this site, on a multisite.
            $many = count($pages) > self::CLEAR_ABOVE;
            // "/*" asked for as a page, by hand or every time, is every page of this site too.
            if ($many || isset($this->pages[$scope])) {
                $others = $this->othersUnder($scope);
                if ($others !== []) {
                    $this->spared[$scope] = $others;
                } elseif ($many) {
                    $this->sites[$scope] = true;
                }
            }
        }
        // A site that goes whole has nothing to spare.
        $spared = $everything ? [] : array_diff_key($this->spared, $this->sites);
        $sites = $everything ? [] : array_merge(array_keys($this->sites), array_keys($spared));
        if ($sites !== []) {
            // A site takes its pages along: they are not sent again. Not those of a site spared under it.
            $pages = array_values(array_filter($pages, static function (string $page) use ($sites, $spared): bool {
                foreach ($sites as $site) {
                    if (str_starts_with($page, substr($site, 0, -1)) && ($page === $site || ! self::touches($page, $spared[$site] ?? []))) {
                        return false;
                    }
                }

                return true;
            }));
            $pages = array_merge($sites, $pages);
        }
        $reasons = $this->reasons;
        $this->pages = [];
        $this->sites = [];
        $this->spared = [];
        $this->everything = false;
        $this->reasons = [];

        if (! self::validApp($this->app)) {
            return ['ok' => false, 'everything' => $everything, 'sites' => $sites, 'pages' => $pages, 'output' => $this->noApp(), 'reasons' => $reasons];
        }

        $outputs = [];
        $ok = true;
        // A site with others spared goes in a call of its own: what stays is said for a whole call.
        $calls = [];
        foreach ($spared as $site => $stay) {
            $calls[] = array_merge([$site], array_map(static fn (string $other): string => "--except={$other}", $stay));
        }
        $rest = array_chunk(array_values(array_diff($pages, array_keys($spared))), self::MAX_PER_CALL);
        $calls = $everything ? [[]] : array_merge($calls, $rest);
        foreach ($calls as $chunk) {
            $call = array_merge(['sudo', '-n', self::HELPER, $this->app], $chunk);
            [$code, $out] = ($this->runner)($call);
            if ($code !== 0 && isset($spared[$chunk[0] ?? '']) && str_contains($out, '--except=')) {
                // An older Cipi took it for a page, and purged nothing: as it was, the others go along.
                [$code, $out] = ($this->runner)(array_slice($call, 0, 5));
            }
            $out = trim($out);
            $outputs[] = $out === '' && $code !== 0 ? self::NO_ANSWER : $out;
            $ok = $ok && $code === 0;
        }

        $result = ['ok' => $ok, 'everything' => $everything, 'sites' => $sites, 'pages' => $everything ? [] : $pages, 'output' => implode("\n", array_filter($outputs)), 'reasons' => $reasons];
        if ($ok && $calls !== []) {
            /**
             * Cipi has purged these pages: purge them from a CDN in front of the site, or warm them.
             *
             * Fired once for each purge, only when Cipi purged everything it was asked: every call
             * answered without an error. Not when nothing was collected, not when Cipi could not be
             * asked or a call failed: pages are then still in its cache, and a CDN would fetch them
             * again from there. Not for a connection check either: probe() does not come here.
             *
             * With the page cache off on the server it is fired: Cipi answers that there is nothing to
             * empty, and a CDN may still hold the pages.
             *
             * Do not call cipi_cache_purge() from this action: pages queued here at the end of the
             * request are not sent. A callback that throws does not stop the purge: what it threw
             * is added to `output`, and the log shows it; the callbacks after it do not run. The log
             * is written after this action: a slow callback needs a short timeout.
             *
             * @param  list<string>  $pages  the pages as Cipi was given them: paths (`/hello-world/`,
             *                               the whole path of the URL, `/blog/hello-world/` for a
             *                               site in a folder) and prefixes (`/category/news/*`); on a
             *                               multisite, URLs of the site (`https://shop.example.com/x/`,
             *                               `https://shop.example.com/*` for every page of a site);
             *                               `['/*']` when every page of the app went (on a multisite,
             *                               of every site)
             * @param  array{ok: bool, everything: bool, sites: list<string>, pages: list<string>, output: string, reasons: list<string|list<string>>}  $result
             *                               what flush() returns and the log keeps: `ok` (true),
             *                               `everything` (every page of the app), `sites` (on a
             *                               multisite, the sites whose every page went), `pages`
             *                               (empty when `everything`), `output` (what Cipi said),
             *                               `reasons` (why; Reason::labels() puts them into words)
             */
            try {
                do_action('cipi_cache_purged', $everything ? ['/*'] : $pages, $result);
            } catch (\Throwable $e) {
                $failed = 'After the purge, a cipi_cache_purged callback failed: ' . get_class($e) . ': ' . $e->getMessage();
                error_log("Cipi Cache: {$failed}");
                $result['output'] = trim($result['output'] . "\n" . $failed);
            }
        }

        return $result;
    }

    /**
     * What a purge found, from what Cipi answered (one line for each call):
     *
     *   The page cache of 'blog' is off — nothing to empty (cipi cache blog on)
     *   Page cache of 'blog': 7 file(s) purged for 2 page(s)
     *   Page cache of 'blog' emptied — 412 page(s)
     *
     * `off`: the page cache is off, and Cipi purged nothing. `files`: how many
     * files left the cache, or null when the answer does not say. A page can
     * be more than one file: one for each domain, for http and https, and one
     * more for its links with tracking (?utm_…), whatever their values.
     *
     * @return array{off: bool, files: int|null}
     */
    public static function found(string $output): array
    {
        // At the start of a line: a warning of sudo's may come with the answer.
        $counted = preg_match_all("/^Page cache of '[^']*'(?:: ([0-9]+) file\\(s\\) purged| emptied\\D+([0-9]+) page)/m", $output, $m);

        return [
            'off' => preg_match("/^The page cache of '[^']*' is off/m", $output) === 1,
            'files' => $counted ? array_sum(array_map('intval', array_merge($m[1], $m[2]))) : null,
        ];
    }

    /**
     * Asks Cipi to purge a page that does not exist: nothing is deleted, and
     * the answer says whether Cipi is reached and whether the page cache of
     * the app is on. It runs on its own: what the request has queued stays
     * queued, for flush() — and for the log, at the end of the request.
     *
     * @return array{ok: bool, output: string}
     */
    public function probe(): array
    {
        if (! self::validApp($this->app)) {
            return ['ok' => false, 'output' => $this->noApp()];
        }
        [$code, $out] = ($this->runner)(['sudo', '-n', self::HELPER, $this->app, '/cipi-cache-check-' . wp_generate_password(8, false) . '/']);

        return ['ok' => $code === 0, 'output' => trim($out)];
    }

    /**
     * A page as the helper takes it, or null. Query strings go (a page with
     * one is not cached unless it is only tracking, and the path purges those
     * variants too); fragments go; the characters of a path stay as the
     * browser sends them.
     */
    public static function normalize(string $page): ?string
    {
        $page = trim($page);
        if ($page === '') {
            return null;
        }
        $prefix = str_ends_with($page, '*');
        if ($prefix) {
            $page = rtrim($page, '*');
        }
        $host = '';
        $scheme = '';
        if (preg_match('#^(https?)://([^/?\#]+)(.*)$#i', $page, $m)) {
            $scheme = strtolower($m[1]);
            $host = strtolower($m[2]);
            $page = $m[3] === '' ? '/' : $m[3];
            if (! preg_match('/^[a-z0-9.-]{1,253}(:[0-9]{1,5})?$/', $host)) {
                return null;
            }
        }
        $page = preg_replace('/[?#].*$/s', '', $page) ?? '';
        if ($page === '' || $page[0] !== '/') {
            return null;
        }
        // Encode what a browser would (spaces, accents), keep what it would not.
        $page = preg_replace_callback('#[^A-Za-z0-9._~%:@!,;=+/-]#', fn ($c) => rawurlencode($c[0]), $page) ?? '';
        $page = preg_replace('#/{2,}#', '/', $page) ?? $page;
        if (strlen($page) > 2048) {
            return null;
        }

        return ($host !== '' ? "{$scheme}://{$host}" : '') . $page . ($prefix ? '*' : '');
    }

    public static function validApp(string $app): bool
    {
        return (bool) preg_match('/^[a-z][a-z0-9]{2,31}$/', $app);
    }

    /**
     * The app this WordPress runs as: CIPI_CACHE_APP if defined, else the
     * Linux user PHP runs as (on Cipi, the app's user is the app's name). As
     * root (`wp … --allow-root`), the user WordPress's folder belongs to.
     */
    public static function detectApp(): string
    {
        if (defined('CIPI_CACHE_APP') && is_string(CIPI_CACHE_APP)) {
            return CIPI_CACHE_APP;
        }
        if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
            $app = self::appOf(posix_geteuid(), ABSPATH);
            if ($app !== null) {
                return $app;
            }
        }

        return (string) get_current_user();
    }

    /**
     * The app of a user; as root, of the user WordPress's folder belongs to, or
     * '' when that is root too or has no name. root is a name an app could have,
     * and is none: Cipi answered that the cache of 'root' is off, and WP-CLI
     * said Success with nothing purged.
     *
     * @return string|null  null: a user with no name
     */
    public static function appOf(int $uid, string $folder): ?string
    {
        $asRoot = $uid === 0;
        if ($asRoot) {
            $uid = (int) @fileowner($folder);
        }
        $info = $asRoot && $uid === 0 ? false : posix_getpwuid($uid);

        return is_array($info) && isset($info['name']) ? (string) $info['name'] : ($asRoot ? '' : null);
    }

    /** Why nothing is asked of Cipi, and what to do about it. */
    public static function notAnApp(string $app, bool $asRoot): string
    {
        return $app === '' && $asRoot
            ? "WP-CLI runs as root, and WordPress's folder (" . ABSPATH . ") does not belong to an app's user. Run the command as that user (sudo -u <app> wp …), or define CIPI_CACHE_APP in wp-config.php"
            : "Not an app name: '{$app}'. Define CIPI_CACHE_APP in wp-config.php with the app's name";
    }

    private function noApp(): string
    {
        return self::notAnApp($this->app, function_exists('posix_geteuid') && posix_geteuid() === 0);
    }

    /** Whether PHP may start a command at all (some hosts disable it). */
    public static function canRun(): bool
    {
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));

        return (function_exists('proc_open') && ! in_array('proc_open', $disabled, true))
            || (function_exists('exec') && ! in_array('exec', $disabled, true));
    }

    /**
     * Runs the command without a shell where it can (proc_open with an array),
     * each argument quoted where it cannot.
     *
     * @param  list<string>  $argv
     * @return array{0: int, 1: string}
     */
    public static function run(array $argv): array
    {
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        if (function_exists('proc_open') && ! in_array('proc_open', $disabled, true)) {
            $proc = @proc_open($argv, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            if (is_resource($proc)) {
                $out = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
                fclose($pipes[1]);
                fclose($pipes[2]);

                return [proc_close($proc), $out];
            }
        }
        if (function_exists('exec') && ! in_array('exec', $disabled, true)) {
            $lines = [];
            $code = 1;
            @exec(implode(' ', array_map('escapeshellarg', $argv)) . ' 2>&1', $lines, $code);

            return [$code, implode("\n", $lines)];
        }

        return [127, 'PHP may not run commands here (proc_open and exec are disabled)'];
    }
}
