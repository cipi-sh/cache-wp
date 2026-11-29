<?php
/**
 * The plugin's settings (one option, `cipi_cache`) and the log of the last
 * purges, shown under Tools → Cipi Cache.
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

    /** @return array{enabled: bool, mode: string, always: list<string>} */
    public function all(): array
    {
        $stored = get_option(self::OPTION, []);
        $stored = is_array($stored) ? $stored : [];

        return [
            'enabled' => (bool) ($stored['enabled'] ?? true),
            'mode' => in_array($stored['mode'] ?? '', [self::MODE_SMART, self::MODE_ALL], true) ? $stored['mode'] : self::MODE_SMART,
            'always' => array_values(array_filter(array_map('strval', (array) ($stored['always'] ?? [])))),
        ];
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
     * @param  array<string, mixed>  $input  from the settings form
     * @return array{enabled: bool, mode: string, always: list<string>}
     */
    public static function sanitize(array $input): array
    {
        $always = [];
        foreach (preg_split('/\R/', (string) ($input['always'] ?? '')) ?: [] as $line) {
            $page = Purger::normalize($line);
            if ($page !== null && ! in_array($page, $always, true) && count($always) < 50) {
                $always[] = $page;
            }
        }

        return [
            'enabled' => ! empty($input['enabled']),
            'mode' => ($input['mode'] ?? '') === self::MODE_ALL ? self::MODE_ALL : self::MODE_SMART,
            'always' => $always,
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
