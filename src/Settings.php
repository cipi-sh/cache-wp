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
        'templates' => 'Templates, template parts, global styles and navigation (block themes), and the synced patterns in them',
        'settings' => 'Site settings: title, tagline, permalinks, reading',
        'updates' => 'Updates of WordPress, of plugins and of themes',
        'translations' => 'Updates of translations',
        'plugins' => 'Plugins activated or deactivated',
    ];

    /** @return array{enabled: bool, mode: string, always: list<string>, site_wide: array<string, bool>} */
    public function all(): array
    {
        $stored = get_option(self::OPTION, []);
        $stored = is_array($stored) ? $stored : [];

        return [
            'enabled' => (bool) ($stored['enabled'] ?? true),
            'mode' => in_array($stored['mode'] ?? '', [self::MODE_SMART, self::MODE_ALL], true) ? $stored['mode'] : self::MODE_SMART,
            'always' => array_values(array_filter(array_map('strval', (array) ($stored['always'] ?? [])))),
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
     * @return array{enabled: bool, mode: string, always: list<string>, site_wide: array<string, bool>}
     */
    public static function defaults(): array
    {
        return ['enabled' => true, 'mode' => self::MODE_SMART, 'always' => [], 'site_wide' => self::groups(null)];
    }

    /**
     * @param  mixed  $input  from the settings page: `always` as a list, or as lines of text
     * @return array{enabled: bool, mode: string, always: list<string>, site_wide: array<string, bool>}
     */
    public static function sanitize($input): array
    {
        $input = is_array($input) ? $input : [];
        $lines = $input['always'] ?? [];
        $lines = is_array($lines) ? array_filter($lines, 'is_string') : (preg_split('/\R/', (string) $lines) ?: []);
        $always = [];
        foreach ($lines as $line) {
            $page = Purger::normalize($line);
            if ($page !== null && ! in_array($page, $always, true) && count($always) < 50) {
                $always[] = $page;
            }
        }

        return [
            'enabled' => ! empty($input['enabled']),
            'mode' => ($input['mode'] ?? '') === self::MODE_ALL ? self::MODE_ALL : self::MODE_SMART,
            'always' => $always,
            // Left out (a request from before the groups, or one that sends the others only): on.
            'site_wide' => self::groups($input['site_wide'] ?? null),
        ];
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
