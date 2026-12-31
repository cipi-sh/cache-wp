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
            return Status::fromAnswer(2, "Not an app name: '{$this->app}'");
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
            return ['ok' => false, 'everything' => $everything, 'sites' => $sites, 'pages' => $pages, 'output' => "Not an app name: '{$this->app}'", 'reasons' => $reasons];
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
            $outputs[] = trim($out);
            $ok = $ok && $code === 0;
        }

        return ['ok' => $ok, 'everything' => $everything, 'sites' => $sites, 'pages' => $everything ? [] : $pages, 'output' => implode("\n", array_filter($outputs)), 'reasons' => $reasons];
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
            return ['ok' => false, 'output' => "Not an app name: '{$this->app}'"];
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
     * Linux user PHP runs as (on Cipi, the app's user is the app's name).
     */
    public static function detectApp(): string
    {
        if (defined('CIPI_CACHE_APP') && is_string(CIPI_CACHE_APP)) {
            return CIPI_CACHE_APP;
        }
        if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
            $info = posix_getpwuid(posix_geteuid());
            if (is_array($info) && isset($info['name'])) {
                return (string) $info['name'];
            }
        }

        return (string) get_current_user();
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
