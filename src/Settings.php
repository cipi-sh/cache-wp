<?php
/**
 * The plugin's settings (one option, `cipi_cache`) and the log of the last
 * purges, shown on the Cipi Cache page.
 */

namespace Cipi\Cache;

// Asked for by its address: nothing. Not exit: Composer's autoloader can load
// this file before WordPress (Bedrock), and exit would end that process.
if (! defined('ABSPATH')) {
    return;
}

final class Settings
{
    public const OPTION = 'cipi_cache';

    public const LOG_OPTION = 'cipi_cache_log';

    /** Purge the pages a change touches. */
    public const MODE_SMART = 'smart';

    /** Purge every page on any change: simple, and right for a small site. */
    public const MODE_ALL = 'all';

    public const LOG_SIZE = 20;

    /** The pages of "Also purge, every time" kept at most: each goes to Cipi with every change. As many of "Never cache these pages". */
    public const ALWAYS_MAX = 50;

    /**
     * The changes that are on every page, by group, as the settings page names
     * them. Each purges every page unless its group is turned off: a site where
     * one of them is frequent and changes nothing a visitor sees — translations
     * updated by WordPress on its own, a plugin that saves a widget at every
     * request — keeps its cache warm through it. All on by default.
     */
    public const SITE_WIDE = [
        'menus' => 'Menus',
        'widgets' => 'Widgets',
        'theme' => 'The theme and the Customizer',
        'templates' => 'Block themes: templates, styles and navigation',
        'settings' => 'Site settings: title, tagline, logo, language, permalinks, reading',
        'updates' => 'Updates of WordPress, of plugins and of themes',
        'translations' => 'Updates of translations',
        'plugins' => 'Plugins activated or deactivated',
    ];

    /** @return array{enabled: bool, mode: string, always: list<string>, never: list<string>, site_wide: array<string, bool>} */
    public function all(): array
    {
        $stored = get_option(self::OPTION, []);
        $stored = is_array($stored) ? $stored : [];

        return [
            'enabled' => (bool) ($stored['enabled'] ?? true),
            'mode' => in_array($stored['mode'] ?? '', [self::MODE_SMART, self::MODE_ALL], true) ? $stored['mode'] : self::MODE_SMART,
            'always' => self::lines($stored['always'] ?? [])['kept'],
            'never' => self::lines($stored['never'] ?? [])['kept'],
            'site_wide' => self::groups($stored['site_wide'] ?? null),
        ];
    }

    /**
     * Each group of SITE_WIDE, on unless it was turned off: a site that never
     * saved them, or saved them before a group existed, purges as it always did.
     *
     * @param  mixed  $stored
     * @return array<string, bool>
     */
    public static function groups($stored): array
    {
        $stored = is_array($stored) ? $stored : [];
        $groups = [];
        foreach (array_keys(self::SITE_WIDE) as $group) {
            $groups[$group] = ! array_key_exists($group, $stored) || ! empty($stored[$group]);
        }

        return $groups;
    }

    /** Whether a change of this group purges every page. A group this does not know does. */
    public function siteWide(string $group): bool
    {
        return $this->all()['site_wide'][$group] ?? true;
    }

    public function enabled(): bool
    {
        return $this->all()['enabled'];
    }

    public function mode(): string
    {
        return $this->all()['mode'];
    }

    /** @return list<string> pages purged with every change, as typed in the settings */
    public function alwaysPurge(): array
    {
        return $this->all()['always'];
    }

    /** @return list<string> pages WordPress asks nobody to keep (see NoCache), as typed in the settings */
    public function neverCache(): array
    {
        return $this->all()['never'];
    }

    /**
     * The option as the REST API shows and takes it (`/wp/v2/settings`), for the settings page.
     *
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'enabled' => ['type' => 'boolean'],
                'mode' => ['type' => 'string', 'enum' => [self::MODE_SMART, self::MODE_ALL]],
                'always' => ['type' => 'array', 'items' => ['type' => 'string']],
                'never' => ['type' => 'array', 'items' => ['type' => 'string']],
                'site_wide' => [
                    'type' => 'object',
                    'properties' => array_fill_keys(array_keys(self::SITE_WIDE), ['type' => 'boolean']),
                    'additionalProperties' => false,
                ],
            ],
            'additionalProperties' => false,
        ];
    }

    /**
     * The option of a site that never saved it.
     *
     * @return array{enabled: bool, mode: string, always: list<string>, never: list<string>, site_wide: array<string, bool>}
     */
    public static function defaults(): array
    {
        return ['enabled' => true, 'mode' => self::MODE_SMART, 'always' => [], 'never' => [], 'site_wide' => self::groups(null)];
    }

    /**
     * The option as it is saved. A setting left out keeps its saved value:
     * `{"mode": "all"}` through the REST API, `update_option()` or WP-CLI
     * changes the mode and nothing else. `always` and `never` sent empty are emptied.
     *
     * @param  mixed  $input  from the settings page: `always` and `never` as a list, or as lines of text
     * @return array{enabled: bool, mode: string, always: list<string>, never: list<string>, site_wide: array<string, bool>}
     */
    public static function sanitize($input): array
    {
        // Read, never written here: WordPress sanitizes before it saves, so this is still what was saved.
        $saved = (new self())->all();
        // Not the settings at all (null, a string): no setting is named, none changes.
        $input = is_array($input) ? $input : [];
        $groups = is_array($input['site_wide'] ?? null) ? $input['site_wide'] : [];

        return [
            'enabled' => array_key_exists('enabled', $input) ? ! empty($input['enabled']) : $saved['enabled'],
            'mode' => in_array($input['mode'] ?? '', [self::MODE_SMART, self::MODE_ALL], true) ? $input['mode'] : $saved['mode'],
            'always' => array_key_exists('always', $input) ? self::lines($input['always'])['kept'] : $saved['always'],
            'never' => array_key_exists('never', $input) ? self::lines($input['never'])['kept'] : $saved['never'],
            'site_wide' => self::groups($groups + $saved['site_wide']),
        ];
    }

    /**
     * The lines of "Also purge, every time", or of "Never cache these pages": those kept, each a page, once, up
     * to ALWAYS_MAX, and those not, each with why. An empty line and a page
     * typed twice are neither: nothing of them is lost. Read this way too, not
     * only saved: an option written past sanitize() (the plugin off, a database
     * edited by hand) can hold lines of text, which a save that leaves them out
     * would keep as one page.
     *
     * @param  mixed  $lines  a list, or lines of text
     * @return array{kept: list<string>, not_saved: list<array{line: string, why: string}>}
     */
    public static function lines($lines): array
    {
        $lines = is_array($lines) ? array_filter($lines, 'is_string') : (preg_split('/\R/', is_scalar($lines) ? (string) $lines : '') ?: []);
        $kept = [];
        $notSaved = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $page = Purger::normalize($line);
            if ($page !== null && in_array($page, $kept, true)) {
                continue;
            }
            if ($page !== null && count($kept) < self::ALWAYS_MAX) {
                $kept[] = $page;

                continue;
            }
            // By line, so one typed twice is said once.
            $notSaved[$line] = ['line' => $line, 'why' => match (true) {
                $page !== null => 'only ' . self::ALWAYS_MAX . ' pages are kept: /events/* counts as one, for every page under it',
                $line[0] === '/' => 'too long for a path',
                // A name with accents, a port that is not one: what follows it may be fine.
                (bool) preg_match('#^https?://#i', $line) => 'not an address Cipi can purge: type its path alone (/shop/)',
                default => 'not a path: start it with a slash (/shop/), or type the full URL (https://…)',
            }];
        }

        return ['kept' => $kept, 'not_saved' => array_values($notSaved)];
    }

    /**
     * Which of these pages are saved and yet never purged on this site (or, of
     * "Never cache these pages", are none of its pages), each with why. They stay: the site they are for can be this one again. A copy
     * of a site for trying things has the addresses of the original, a site can
     * change address and change back, and a save must not lose them meanwhile.
     *
     * @param  list<string>  $pages  as lines() keeps them
     * @return list<array{line: string, why: string}>
     */
    public static function neverPurged(array $pages): array
    {
        $why = 'not a page of this site, whose pages are under ' . home_url('/');
        $never = array_filter($pages, static fn (string $page): bool => Hooks::always($page) === null);

        return array_map(static fn (string $page): array => ['line' => $page, 'why' => $why], array_values($never));
    }

    /** @param  array{ok: bool, everything: bool, pages: list<string>, output: string, reasons: list<string>}  $result */
    public function record(array $result): void
    {
        $log = get_option(self::LOG_OPTION, []);
        $log = is_array($log) ? $log : [];
        array_unshift($log, [
            'time' => time(),
            'ok' => $result['ok'],
            'everything' => $result['everything'],
            'sites' => count($result['sites'] ?? []),
            'pages' => array_slice($result['pages'], 0, 30),
            'count' => count($result['pages']),
            'output' => mb_substr($result['output'], 0, 500),
            'reasons' => array_slice($result['reasons'], 0, 5),
        ]);
        update_option(self::LOG_OPTION, array_slice($log, 0, self::LOG_SIZE), false);
    }

    /** @return list<array<string, mixed>> */
    public function log(): array
    {
        $log = get_option(self::LOG_OPTION, []);

        return is_array($log) ? array_values($log) : [];
    }
}
