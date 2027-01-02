<?php
/**
 * The REST routes of the Cipi Cache page (`cipi-cache/v1`): purge every page
 * or one path, check the connection. The settings go through WordPress's own
 * `/wp/v2/settings`. Only who may manage options gets in; the REST nonce
 * that comes with every request of the page is checked by WordPress.
 */

namespace Cipi\Cache;

// Asked for by its address: nothing. Not exit: Composer's autoloader can load
// this file before WordPress (Bedrock), and exit would end that process.
if (! defined('ABSPATH')) {
    return;
}

final class Api
{
    public const REST_NAMESPACE = 'cipi-cache/v1';

    public function __construct(private Purger $purger, private Settings $settings) {}

    public function register(): void
    {
        add_action('rest_api_init', [$this, 'routes']);
        add_filter('rest_request_after_callbacks', [$this, 'saved'], 10, 3);
    }

    /**
     * The settings are saved through WordPress's `/wp/v2/settings`, which
     * answers with what is kept and says nothing of the rest. A save that sends
     * "Also purge, every time" gets back, each with why, the lines that are not
     * saved (`cipi_cache_not_saved`) and those saved that are never purged on
     * this site (`cipi_cache_never_purged`): beside `cipi_cache`, not inside it,
     * so the settings it answers with can be sent back as they are. The same
     * for "Never cache these pages": `cipi_cache_never_not_saved`, and those
     * that are no page of this site, `cipi_cache_never_elsewhere`.
     *
     * @param  mixed  $response  the settings, or a WP_Error
     * @param  mixed  $handler
     * @param  \WP_REST_Request  $request
     * @return mixed
     */
    public function saved($response, $handler, $request)
    {
        if (! is_array($response) || $request->get_route() !== '/wp/v2/settings' || $request->get_method() === 'GET') {
            return $response;
        }
        $sent = $request->get_param(Settings::OPTION);
        $said = [];
        foreach (['always' => ['cipi_cache_not_saved', 'cipi_cache_never_purged'], 'never' => ['cipi_cache_never_not_saved', 'cipi_cache_never_elsewhere']] as $list => [$lost, $idle]) {
            if (is_array($sent) && array_key_exists($list, $sent)) {
                $lines = Settings::lines($sent[$list]);
                $said += [$lost => $lines['not_saved'], $idle => Settings::neverPurged($lines['kept'])];
            }
        }

        return $response + array_filter($said);
    }

    public function routes(): void
    {
        $allowed = static fn (): bool => current_user_can(Admin::CAP);
        register_rest_route(self::REST_NAMESPACE, '/purge', [
            'methods' => 'POST',
            'callback' => [$this, 'purge'],
            'permission_callback' => $allowed,
            'args' => ['path' => ['type' => 'string', 'description' => 'A path (/x/), every page under one (/x/*), or a URL of this site. Every page when left out; refused when empty.']],
        ]);
        register_rest_route(self::REST_NAMESPACE, '/check', ['methods' => 'POST', 'callback' => [$this, 'check'], 'permission_callback' => $allowed]);
    }

    /**
     * Every page, or the one path the request names (`path`). A path that is
     * there and empty is refused: a script whose variable is empty meant one
     * page, not all of them.
     *
     * The answer has the lines and the figures of the page too, read after the
     * purge: how many pages the cache holds has just changed.
     *
     * @param  \WP_REST_Request|null  $request
     * @return array{ok: bool, tone: 'success'|'warning'|'error', text: string, log: list<array<string, mixed>>, connection: array{state: string, text: string}, cache: list<array<string, mixed>>, summary: array<string, mixed>}|\WP_Error
     */
    public function purge($request = null)
    {
        // `page` is what 1.1.2 called it: still taken, so a page left open across the update purges that path, not everything.
        $key = $request ? ($request->has_param('path') ? 'path' : ($request->has_param('page') ? 'page' : null)) : null;
        if ($key === null) {
            $this->purger->everything(Reason::of('by_hand'));
        } else {
            $typed = $request->get_param($key);
            $typed = is_string($typed) ? trim($typed) : '';
            if ($typed === '') {
                return new \WP_Error('cipi_cache_empty_path', "No path in `{$key}`: nothing was purged. Send a path (/hello-world/), or leave `{$key}` out to purge every page.", ['status' => 400]);
            }
            $page = Purger::normalize($typed);
            if ($page === null) {
                return new \WP_Error('cipi_cache_not_a_path', "Not a path to purge: {$typed}. Type a path (/hello-world/), every page under one (/blog/*), or a URL of this site.", ['status' => 400]);
            }
            $page = self::onThisSite($page);
            if ($page === null) {
                return new \WP_Error('cipi_cache_not_this_site', self::notThisSite($typed), ['status' => 400]);
            }
            $this->purger->add($page, Reason::of('by_hand_page', $page));
        }
        $result = $this->purger->flush();
        $this->settings->record($result);

        $status = $this->purger->status();

        // As the notices of wp-admin: the page cache off is not an error, and nothing was purged.
        $tone = $result['ok'] ? (Purger::found($result['output'])['off'] ? 'warning' : 'success') : 'error';

        // A URL Cipi refused for its domain: only Cipi knows the aliases of the app, so it was asked.
        $host = $result['ok'] ? '' : Admin::foreignHost($result['output']);
        $text = $host !== '' ? "Not a page of this site: {$result['pages'][0]}. Its pages are under " . home_url('/') . ", and {$host} is not a domain of the app." : Admin::purged($result);

        return ['ok' => $result['ok'], 'tone' => $tone, 'text' => $text, 'log' => Admin::logRows($this->settings), 'connection' => Admin::answered($status, $this->purger->app())] + Admin::standing($status, $this->purger->app());
    }

    /**
     * A page someone typed (normalized), as a page of this site — or null.
     *
     * On a single site, as it is: a path is every domain of the app, and Cipi
     * refuses a URL on a domain that is not one of the app's. On a multisite
     * the sites are one app with one cache, and a bare path would be that path
     * on every site: it is taken as this site's, on its host (in its folder,
     * for a site in a folder), and a URL must be of this site — as for every
     * page, the administrator of one site does not purge the others'.
     */
    public static function onThisSite(string $page): ?string
    {
        if (! is_multisite()) {
            return $page;
        }
        // This site: https://shop.example.com/, or https://example.com/shop/ for a site in a folder.
        $home = Purger::normalize(Rules::path(home_url('/')));
        if ($home === null || ! preg_match('#^(https?)://([^/]+)(/.*)$#', $home, $site)) {
            return null;
        }
        [, $scheme, $host, $base] = $site;
        if ($page[0] === '/') {
            $path = $page;
        } elseif (preg_match('#^https?://([^/]+)(/.*)$#', $page, $url) && $url[1] === $host) {
            $path = $url[2];
        } else {
            return null;
        }
        if ($base !== '/' && ! str_starts_with($path, $base) && $path !== rtrim($base, '/')) {
            return null;
        }

        return "{$scheme}://{$host}{$path}";
    }

    /** Why a page of another site is refused: here, and for the toolbar's Purge this page. */
    public static function notThisSite(string $typed): string
    {
        return "Not a page of this site: {$typed}. The sites of a multisite share one cache, and each purges its own pages: those under " . home_url('/') . '.';
    }

    /**
     * Says, with WP_DEBUG on, that code named a page of another site and it was
     * left out. Once in a request for the same page, site and place: an import
     * can name it at every post.
     */
    public static function leftOut(string $typed, string $what, string $function = ''): void
    {
        static $said = [];
        $message = self::notThisSite($typed) . ' ' . $what;
        if (! isset($said[$function][$message])) {
            $said[$function][$message] = true;
            wp_trigger_error($function, $message);
        }
    }

    /**
     * Whether Cipi answers, and how it caches the site now.
     *
     * @return array{ok: bool, state: string, text: string, cache: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    public function check(): array
    {
        $result = $this->purger->probe();

        return ['ok' => $result['ok']] + Admin::checked($result, $this->purger->app()) + Admin::standing($this->purger->status(), $this->purger->app());
    }
}
