<?php
/**
 * The REST routes of the Cipi Cache page (`cipi-cache/v1`): purge every page
 * or one address, check the connection. The settings go through WordPress's own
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
    public const NAMESPACE = 'cipi-cache/v1';

    public function __construct(private Purger $purger, private Settings $settings) {}

    public function register(): void
    {
        add_action('rest_api_init', [$this, 'routes']);
    }

    public function routes(): void
    {
        $allowed = static fn (): bool => current_user_can(Admin::CAP);
        register_rest_route(self::NAMESPACE, '/purge', [
            'methods' => 'POST',
            'callback' => [$this, 'purge'],
            'permission_callback' => $allowed,
            'args' => ['page' => ['type' => 'string', 'description' => 'A path (/x/), every page under one (/x/*), or a URL of the site. Every page when left out.']],
        ]);
        register_rest_route(self::NAMESPACE, '/check', ['methods' => 'POST', 'callback' => [$this, 'check'], 'permission_callback' => $allowed]);
    }

    /**
     * Every page, or the one address the request names (`page`).
     *
     * @param  \WP_REST_Request|null  $request
     * @return array{ok: bool, text: string, log: list<array<string, mixed>>}|\WP_Error
     */
    public function purge($request = null)
    {
        $typed = $request ? trim((string) $request->get_param('page')) : '';
        if ($typed === '') {
            $this->purger->everything(Reason::of('by_hand'));
        } else {
            $page = Purger::normalize($typed);
            if ($page === null) {
                return new \WP_Error('cipi_cache_not_a_page', "Not an address to purge: {$typed}. Type a path (/hello-world/), every page under one (/blog/*), or a URL of the site.", ['status' => 400]);
            }
            $this->purger->add($page, Reason::of('by_hand_page', $page));
        }
        $result = $this->purger->flush();
        $this->settings->record($result);

        return ['ok' => $result['ok'], 'text' => Admin::purged($result), 'log' => Admin::logRows($this->settings)];
    }

    /**
     * Whether Cipi answers, and how it caches the site now.
     *
     * @return array{ok: bool, state: string, text: string, cache: list<array<string, mixed>>}
     */
    public function check(): array
    {
        // A page that does not exist: nothing is deleted, and the answer says whether Cipi was reached.
        $this->purger->add('/cipi-cache-check-' . wp_generate_password(8, false) . '/', Reason::of('connection_check'));
        $result = $this->purger->flush();

        return ['ok' => $result['ok']] + Admin::checked($result, $this->purger->app()) + ['cache' => $this->purger->status()->rows($this->purger->app())];
    }
}
