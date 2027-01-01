<?php
/**
 * How Cipi has the app's page cache set up, as the app itself may read it:
 *
 *   sudo /usr/local/bin/cipi-cache-clear <app> --status
 *
 * answers with one line of JSON — on or off, how long a page is kept, the
 * size, on disk or in memory, the paths kept out, the pages held now — and
 * changes nothing. This class reads that answer and puts it into words, for
 * Cipi Cache → Settings and `wp cipi-cache status`. Nothing here is a setting
 * of the plugin: each one is changed on the server, with the `cipi cache`
 * command shown next to it (or from the Cipi panel).
 *
 * A Cipi from before `--status` takes it for a page to purge and refuses it
 * ("not a page of …"), or, with the cache off, has nothing to empty: that is
 * a server to update (`sudo cipi self-update`), not an error.
 */

namespace Cipi\Cache;

// Asked for by its address: nothing. Not exit: Composer's autoloader can load
// this file before WordPress (Bedrock), and exit would end that process.
if (! defined('ABSPATH')) {
    return;
}

final class Status
{
    /** Cipi answered: data() is how the cache is set up. */
    public const OK = 'ok';

    /** A Cipi from before it could say: only on or off is known. */
    public const OLDER = 'older';

    /** Cipi was not reached, or what it said is not an answer. */
    public const FAILED = 'failed';

    /** It ran, and printed nothing. */
    private const NOTHING = 'the server said nothing';

    /** The Cipi that warms after a purge from the site too, not only after a deploy or a purge on the server. */
    public const WARMS_FROM = '6.1.0';

    /** @param  array<string, mixed>  $data */
    private function __construct(private string $state, private array $data, private string $output) {}

    /** From what the command answered: its exit code, and its output. */
    public static function fromAnswer(int $code, string $output): self
    {
        $output = trim($output);
        if ($code === 0) {
            // The answer is a line of JSON; a warning of sudo's may come with it.
            foreach (preg_split('/\R/', $output) ?: [] as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] !== '{') {
                    continue;
                }
                $json = json_decode($line, true);
                if (is_array($json) && is_bool($json['enabled'] ?? null)) {
                    return new self(self::OK, self::clean($json), '');
                }
            }
        }
        if (str_contains($output, 'not a page of')) {
            return new self(self::OLDER, ['enabled' => true], $output);
        }
        if ($code === 0 && str_contains($output, 'nothing to empty')) {
            return new self(self::OLDER, ['enabled' => false], $output);
        }

        return new self(self::FAILED, [], $output !== '' ? $output : ($code === 0 ? self::NOTHING : Purger::NO_ANSWER));
    }

    public function state(): string
    {
        return $this->state;
    }

    /** @return array<string, mixed> */
    public function data(): array
    {
        return $this->data;
    }

    /** What Cipi said, when it was not an answer. */
    public function output(): string
    {
        return $this->output;
    }

    /**
     * What is shown: a label, what it is, and the commands that change it —
     * to run on the server.
     *
     * `key` names the line whatever its words: cache, settings (a Cipi too
     * old to say more), ttl, size, where, holds, deploy, warm, exclude,
     * cookies, params, object, cipi.
     * `attention` is for what the admin should look at; `hint`, the values a
     * command takes, or a word where there is no command.
     *
     * The first line, when Cipi was not reached or the cache is off, has a
     * `notice` too: the same in the words of the notice on the overview, which
     * shows its commands. `said` is what the server answered, as it is.
     *
     * With $objects, the object cache's row too — WordPress says it, not
     * Cipi's answer, so it is there whatever Cipi said. Its commands are not:
     * a Cipi that answers knows them.
     *
     * @return list<array{key: string, label: string, value: string, commands: list<string>, hint: string, attention: bool, notice?: array{title: string, text: string, said?: string}}>
     */
    public function rows(string $app, ?ObjectCache $objects = null): array
    {
        $rows = $this->cacheRows($app);
        if ($objects !== null) {
            // Before the version of Cipi, the last line.
            $at = ($rows !== [] && $rows[count($rows) - 1]['label'] === 'Cipi') ? count($rows) - 1 : count($rows);
            array_splice($rows, $at, 0, [$objects->row($app, $this->state === self::OK, $this->data['cipi'] ?? '')]);
        }

        return $rows;
    }

    /** @return list<array{label: string, value: string, commands: list<string>, hint: string, attention: bool}> */
    private function cacheRows(string $app): array
    {
        $cipi = "sudo cipi cache {$app}";
        $row = static fn (string $key, string $label, string $value, array $commands = [], bool $attention = false, string $hint = ''): array => ['key' => $key, 'label' => $label, 'value' => $value, 'commands' => $commands, 'hint' => $hint, 'attention' => $attention];

        if ($this->state === self::FAILED) {
            $why = self::unreachable($this->output, $app);

            return [$row('cache', 'Page cache', 'Cipi did not say: ' . $this->output, $why['commands'], true) + ['notice' => ['title' => $why['title'], 'text' => $why['text'], 'said' => $why['said']]]];
        }
        $d = $this->data;
        $off = $row('cache', 'Page cache', 'off — PHP makes every page, and there is nothing to purge', ["{$cipi} on"], true)
            + ['notice' => ['title' => 'The page cache is off', 'text' => 'PHP makes every page, and there is nothing to purge. To turn it on, on the server:']];
        if ($this->state === self::OLDER) {
            return [
                $d['enabled'] ? $row('cache', 'Page cache', 'on', ["{$cipi} off"]) : $off,
                $row('settings', 'Its settings', 'Cipi on this server is too old to tell the site: update it', ['sudo cipi self-update'], true),
            ];
        }

        $rows = [];
        if (! $d['supported']) {
            $rows[] = $row('cache', 'Page cache', 'not available for this kind of app', [], true);
        } elseif (! $d['enabled']) {
            $rows[] = $off;
        } elseif ($d['suspended']) {
            $rows[] = $row('cache', 'Page cache', 'on, but the app is suspended: no page is served', ["sudo cipi app unsuspend {$app}"], true);
        } elseif (! $d['active']) {
            $rows[] = $row('cache', 'Page cache', 'on in Cipi\'s settings, but nginx is not caching: turn it on again', ["{$cipi} on"], true);
        } else {
            $rows[] = $row('cache', 'Page cache', 'on — nginx answers visitors with the pages it keeps', ["{$cipi} off"]);
        }
        if ($d['supported'] && $d['enabled']) {
            if ($d['ttl'] !== '') {
                $rows[] = $row('ttl', 'A page is kept', self::duration($d['ttl']), ["{$cipi} ttl <time>"], false, '30s · 10m · 1h · 7d');
            }
            if ($d['size'] !== '') {
                $rows[] = $row('size', 'Size', 'up to ' . self::size($d['size']), ["{$cipi} size <size>"], false, '256m · 2g');
            }
            if ($d['storage'] === 'memory' && ! $d['in_memory']) {
                $rows[] = $row('where', 'Where', 'on disk — memory was asked for, and is not mounted', ["{$cipi} storage memory"], true);
            } elseif ($d['in_memory']) {
                $rows[] = $row('where', 'Where', 'in memory (empty after a restart of the server)', ["{$cipi} storage disk"]);
            } else {
                $rows[] = $row('where', 'Where', 'on disk', ["{$cipi} storage memory"]);
            }
            // Copies, as after a purge: Cipi counts files, and a page can have more than one.
            $holds = number_format($d['files']) . ($d['files'] === 1 ? ' copy, ' : ' copies, ') . str_replace('.0 ', ' ', self::bytes($d['bytes']));
            if (self::nearlyFull($d)) {
                $larger = self::larger($d['size']);
                // In memory — asked for, mounted or not — Cipi refuses a size that does not fit in what it lets
                // the caches take of the RAM: on disk it does.
                $commands = array_merge($larger !== '' ? ["{$cipi} size {$larger}"] : [], $d['storage'] === 'memory' || ! empty($d['in_memory']) ? ["{$cipi} storage disk"] : []);
                $rows[] = $larger !== ''
                    ? $row('holds', 'It holds', "{$holds} — nearly full: nginx deletes the pages asked for least recently to make room", $commands, true)
                    : $row('holds', 'It holds', "{$holds} — nearly full, at the largest size Cipi takes: nginx deletes the pages asked for least recently to make room", $commands, true);
            } else {
                $rows[] = $row('holds', 'It holds', $holds);
            }
            $rows[] = $d['clear_on_deploy']
                ? $row('deploy', 'After a deploy', 'emptied', ["{$cipi} on --no-deploy-clear"])
                : $row('deploy', 'After a deploy', 'not emptied', ["{$cipi} on --deploy-clear"]);
            // Who asks for the pages again: Cipi, never this plugin, so a deploy counts as well (#26).
            if ($d['warm'] === true) {
                $rows[] = $d['cipi'] !== '' && version_compare($d['cipi'], self::WARMS_FROM, '<')
                    ? $row('warm', 'Warmed', 'after a deploy, not after a purge from WordPress: Cipi ' . self::WARMS_FROM . ' does both', ['sudo cipi self-update'], true)
                    : $row('warm', 'Warmed', 'after a purge or a deploy, Cipi asks for the pages again in the background', ["{$cipi} warm off"]);
            } elseif ($d['warm'] === false) {
                $rows[] = $row('warm', 'Warmed', 'no — after a purge, the first visitor of each page waits for PHP', ["{$cipi} warm on"]);
            }
            // Besides what Cipi keeps out for every app, listed on its own on the page.
            $never = 'what Cipi never caches on any site (below)';
            $rows[] = $d['exclude'] === []
                ? $row('exclude', 'Never cached', "no path of this site's own — only {$never}", ["{$cipi} exclude add <path>"], false, "/cart* · /feed")
                : $row('exclude', 'Never cached', implode(' ', $d['exclude']) . " — and {$never}", ["{$cipi} exclude add <path>", "{$cipi} exclude remove <path>"], false, "/cart* · /feed");
            // The site's own, besides the ones Cipi knows for every app: from Cipi 6.0.0, and no line before.
            $known = 'those Cipi knows: a login, a comment, a cart, a session';
            $add = static fn (string $what, array $names): array => $names === [] ? ["{$cipi} {$what} add <name>"] : ["{$cipi} {$what} add <name>", "{$cipi} {$what} remove <name>"];
            if ($d['cookies'] !== null) {
                $rows[] = $row('cookies', 'Cookies that skip it', $d['cookies'] === [] ? "none of this site's own — only {$known}" : implode(' ', $d['cookies']) . " — and {$known}", $add('cookies', $d['cookies']), false, 'wmc_current_currency — never a cookie every visitor gets');
            }
            if ($d['params'] !== null) {
                $tracking = 'utm_*, fbclid, gclid and the like: a link with only these is cached';
                $rows[] = $row('params', 'Tracking parameters', $d['params'] === [] ? "none of this site's own — only {$tracking}" : implode(' ', $d['params']) . " — and {$tracking}", $add('params', $d['params']), false, 'aff_id — only if PHP does not read it');
            }
        }
        if ($d['cipi'] !== '') {
            $rows[] = $row('cipi', 'Cipi', $d['cipi']);
        }

        return $rows;
    }

    /**
     * Why Cipi is not reached, and what to do: for the overview and for Site
     * Health, in the same words.
     *
     * `commands` is what to run, in order, or to write; none when there is
     * nothing to offer. `said`, what the server answered, when that is all
     * there is to go by.
     *
     * Sudo refused: the site cannot read which rule the app lacks, nor why.
     * `cipi cache <app> on` adds it, but only when the cache was off. An update
     * of Cipi adds it once, on the way to 5.18.0: from there on it does not.
     *
     * @param  string  $output  what the command printed
     * @return array{title: string, text: string, commands: list<string>, said: string}
     */
    public static function unreachable(string $output, string $app): array
    {
        $why = static fn (string $title, string $text, array $commands = [], string $said = ''): array => ['title' => $title, 'text' => $text, 'commands' => $commands, 'said' => $said];
        $output = trim($output);

        return match (true) {
            ! Purger::validApp($app) => $why(
                "Cipi Cache does not know the Cipi app of this site ({$app})",
                'The plugin takes the app from the user PHP runs as, and this one is not the name of a Cipi app. Define it in wp-config.php:',
                ["define('CIPI_CACHE_APP', 'blog');"],
            ),
            ! Purger::canRun() => $why(
                'This site cannot reach Cipi: PHP may not run commands',
                'proc_open and exec are disabled for this site, so the plugin cannot ask Cipi to purge pages. On a Cipi app they are not.',
            ),
            str_contains($output, 'password is required') => $why(
                'This site cannot reach Cipi: sudo asks for a password',
                "Sudo has no rule that lets this site reach the cache of the app {$app}. Turning its page cache off and on again usually adds it. That empties the cache, and PHP makes every page until it is on again; its settings stay. The last command is only for a Cipi older than 5.18.0. On the server, one at a time:",
                ["sudo cipi cache {$app} off", "sudo cipi cache {$app} on", 'sudo cipi self-update'],
            ),
            in_array($output, ['', Purger::NO_ANSWER, self::NOTHING], true) => $why(
                'This site cannot reach Cipi',
                ($output === self::NOTHING ? 'The command went through, and the server said nothing.' : 'The command failed, and the server said nothing.') . " To see why, run it on the server as the app's user:",
                ['sudo -n ' . Purger::HELPER . " {$app} --status"],
            ),
            default => $why('This site cannot reach Cipi', 'The server answered:', [], $output),
        };
    }

    /**
     * At a glance, for the top of the Cipi Cache page: how the cache stands
     * in one word, and how full it is. The words of each line are in rows().
     *
     * `state`: on, off, suspended, inactive (nginx not caching), unsupported,
     * unknown (Cipi did not say). `used` and `max` are bytes, 0 when not known.
     * `canGrow`: Cipi takes a larger size than this one (not at 100g already).
     * `takesExceptions`: it can leave other sites of a network out of a purge.
     *
     * @return array{state: string, ttl: string, used: int, max: int, pages: int, nearlyFull: bool, canGrow: bool, takesExceptions: bool}
     */
    public function summary(): array
    {
        $d = $this->data;
        $state = match (true) {
            $this->state === self::FAILED => 'unknown',
            ! ($d['supported'] ?? true) => 'unsupported',
            ! $d['enabled'] => 'off',
            ! empty($d['suspended']) => 'suspended',
            $this->state === self::OK && empty($d['active']) => 'inactive',
            default => 'on',
        };

        return [
            'state' => $state,
            'ttl' => ($d['ttl'] ?? '') !== '' ? self::duration($d['ttl']) : '',
            'used' => (int) ($d['bytes'] ?? 0),
            'max' => self::megabytes($d['size'] ?? '') * 1048576,
            'pages' => (int) ($d['files'] ?? 0),
            'nearlyFull' => $this->state === self::OK && self::nearlyFull($d),
            'canGrow' => self::larger($d['size'] ?? '') !== '',
            'takesExceptions' => ! empty($d['purge_except']),
        ];
    }

    /** One line: "on — a page is kept 10 minutes, up to 256 MB on disk; now 412 pages, 8.8 MB". */
    public function line(): string
    {
        if ($this->state === self::FAILED) {
            return 'unknown — ' . $this->output;
        }
        $d = $this->data;
        if ($this->state === self::OLDER) {
            return ($d['enabled'] ? 'on' : 'off') . ' — this Cipi does not say more: sudo cipi self-update';
        }
        if (! $d['supported']) {
            return 'not available for this kind of app';
        }
        if (! $d['enabled']) {
            return 'off';
        }
        $where = $d['in_memory'] ? 'in memory' : ($d['storage'] === 'memory' ? 'on disk (memory asked for, not mounted)' : 'on disk');
        $line = $d['suspended'] ? 'on, the app suspended' : ($d['active'] ? 'on' : 'on, nginx not caching');
        $line .= $d['ttl'] !== '' ? ' — a page is kept ' . self::duration($d['ttl']) : ' —';
        $line .= $d['size'] !== '' ? ', up to ' . self::size($d['size']) . " {$where}" : ", {$where}";

        return $line . '; now ' . Admin::pages($d['files']) . ', ' . self::bytes($d['bytes']) . (self::nearlyFull($d) ? ' — nearly full' : '');
    }

    /**
     * What it holds is 80% of its size or more. Cipi counts the bytes of the
     * pages, nginx the blocks they take on disk — a little more for each
     * page — so a cache nginx keeps full reads as less than its size here.
     *
     * @param  array<string, mixed>  $d
     */
    private static function nearlyFull(array $d): bool
    {
        $mb = self::megabytes($d['size'] ?? '');

        // Suspended, or nginx not caching: nothing is added to it, and another row says what to do.
        return ! empty($d['active']) && empty($d['suspended']) && $mb > 0 && ($d['bytes'] ?? 0) >= $mb * 1048576 * 0.8;
    }

    /** "256m" → 256, "2g" → 2048; 0 when it is not a size. */
    private static function megabytes(string $size): int
    {
        return preg_match('/^([1-9][0-9]{0,5})([mg])$/', $size, $m) ? (int) $m[1] * ($m[2] === 'g' ? 1024 : 1) : 0;
    }

    /**
     * Twice the size, as `cipi cache <app> size` takes it — "256m" → "512m",
     * "512m" → "1g" — up to the largest it takes, 100g; "" at 100g already.
     */
    public static function larger(string $size): string
    {
        $mb = self::megabytes($size);
        if ($mb === 0 || $mb >= 102400) {
            return '';
        }
        $mb = min($mb * 2, 102400);

        return $mb % 1024 === 0 ? intdiv($mb, 1024) . 'g' : $mb . 'm';
    }

    /** "10m" → "10 minutes", "1h" → "1 hour". */
    public static function duration(string $ttl): string
    {
        if (! preg_match('/^([1-9][0-9]{0,6})([smhd])$/', $ttl, $m)) {
            return $ttl;
        }
        $unit = ['s' => 'second', 'm' => 'minute', 'h' => 'hour', 'd' => 'day'][$m[2]];

        return $m[1] . ' ' . $unit . ($m[1] === '1' ? '' : 's');
    }

    /** "256m" → "256 MB", "2g" → "2 GB". */
    public static function size(string $size): string
    {
        return preg_match('/^([1-9][0-9]{0,5})([mg])$/', $size, $m) ? $m[1] . ($m[2] === 'g' ? ' GB' : ' MB') : $size;
    }

    /** 9175040 → "8.8 MB". */
    public static function bytes(int $bytes): string
    {
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 1, '.', '') . ' GB';
        }
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1, '.', '') . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 0, '.', '') . ' KB';
        }

        return max(0, $bytes) . ' B';
    }

    /**
     * What the plugin shows of the answer, each field of the kind it is said
     * to be — the rest is dropped.
     *
     * @param  array<string, mixed>  $json
     * @return array<string, mixed>
     */
    private static function clean(array $json): array
    {
        $exclude = [];
        foreach (is_array($json['exclude'] ?? null) ? $json['exclude'] : [] as $path) {
            if (is_string($path) && preg_match('#^/[A-Za-z0-9._~%/*-]{0,127}$#', $path) && count($exclude) < 100) {
                $exclude[] = $path;
            }
        }
        // Null: a Cipi from before 6.0.0, which does not say.
        $names = static fn (string $key, string $pattern): ?array => is_array($json[$key] ?? null)
            ? array_slice(array_values(array_filter($json[$key], static fn ($name): bool => is_string($name) && preg_match($pattern, $name) === 1)), 0, 100)
            : null;
        $text = static fn (string $key, string $pattern): string => is_string($json[$key] ?? null) && preg_match($pattern, $json[$key]) ? $json[$key] : '';
        $count = static fn (string $key): int => is_int($json[$key] ?? null) ? max(0, $json[$key]) : 0;

        return [
            'enabled' => $json['enabled'] === true,
            'active' => ($json['active'] ?? null) === true,
            'supported' => ($json['supported'] ?? true) !== false,
            'suspended' => ($json['suspended'] ?? null) === true,
            'ttl' => $text('ttl', '/^[1-9][0-9]{0,6}[smhd]$/'),
            'size' => $text('size', '/^[1-9][0-9]{0,5}[mg]$/'),
            'storage' => ($json['storage'] ?? '') === 'memory' ? 'memory' : 'disk',
            'in_memory' => ($json['in_memory'] ?? null) === true,
            'clear_on_deploy' => ($json['clear_on_deploy'] ?? true) !== false,
            // Null: a Cipi from before 6.0.0, which has no warming and does not say.
            'warm' => is_bool($json['warm'] ?? null) ? $json['warm'] : null,
            'exclude' => $exclude,
            'cookies' => $names('cookies', '/^[A-Za-z0-9_-]{1,64}\*?$/D'),
            'params' => $names('params', '/^[A-Za-z_][A-Za-z0-9_-]{0,63}$/D'),
            'files' => $count('files'),
            'bytes' => $count('bytes'),
            'cipi' => $text('cipi', '/^[0-9]+(\.[0-9]+){1,3}$/'),
            // Not there: a Cipi that does not take --except= when it purges.
            'purge_except' => ($json['purge_except'] ?? null) === true,
        ];
    }
}
