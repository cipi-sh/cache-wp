<?php
/**
 * DONOTCACHEPAGE: the constant WooCommerce and many other plugins define to
 * say "do not cache this page". Page cache plugins read it in PHP; nginx
 * cannot, so on Cipi it meant nothing and the page was cached all the same.
 *
 * Cipi never keeps a response that says Cache-Control: no-store. So the page
 * is held in a buffer from template_redirect, and if the constant is defined
 * by the time it is sent — a shortcode or a template may define it while the
 * page is being made — the no-cache headers go out with it.
 *
 * The same for the pages an administrator of the site lists in "Never cache
 * these pages": for who cannot run `cipi cache <app> exclude` on the server.
 * nginx decides before PHP there; here the page itself says it, to browsers
 * and to a CDN too.
 */

namespace Cipi\Cache;

// Asked for by its address: nothing. Not exit: Composer's autoloader can load
// this file before WordPress (Bedrock), and exit would end that process.
if (! defined('ABSPATH')) {
    return;
}

final class NoCache
{
    /** What X-Cipi-Cache gives as the reason for a page of the settings' list; js/visit.js reads it. */
    public const LISTED = 'settings';

    /** @var callable(string): void */
    private $send;

    /** Whether the page being made is in the list of the settings. */
    private bool $listed = false;

    /** Whether DONOTCACHEPAGE counts on it. */
    private bool $constant = true;

    /** @param  (callable(string): void)|null  $send  sends the headers, with the reason; tests record it instead */
    public function __construct(?callable $send = null, private ?Settings $settings = null)
    {
        $this->send = $send ?? static function (string $why): void {
            if (headers_sent()) {
                return;   // something flushed the page early: too late for headers
            }
            // nginx would take X-Accel-Expires before Cache-Control.
            header_remove('X-Accel-Expires');
            nocache_headers();
            // Seen in the headers of the page: why it is never a HIT.
            header("X-Cipi-Cache: not cached ({$why})");
        };
    }

    public function register(): void
    {
        add_action('template_redirect', [$this, 'watch'], 0);
    }

    /** From template_redirect: the front end only, after the theme's functions.php. */
    public function watch(): void
    {
        /**
         * Return false to cache a page even when a plugin defines DONOTCACHEPAGE.
         */
        $this->constant = (bool) apply_filters('cipi_cache_donotcachepage', true);
        $this->listed = $this->settings !== null && self::lists($this->settings->neverCache(), (string) wp_unslash($_SERVER['REQUEST_URI'] ?? ''));
        if ($this->listed) {
            // At once, for a page that something sends before its end; and at its end, for one that sends its own.
            ($this->send)(self::LISTED);
        }
        if ($this->listed || $this->constant) {
            ob_start([$this, 'check']);
        }
    }

    /** The page's output, as it is sent: unchanged, with the headers if asked. */
    public function check(string $buffer): string
    {
        if ($this->listed) {
            ($this->send)(self::LISTED);
        } elseif ($this->constant && self::asked()) {
            ($this->send)('DONOTCACHEPAGE');
        }

        return $buffer;
    }

    public static function asked(): bool
    {
        return defined('DONOTCACHEPAGE') && (bool) constant('DONOTCACHEPAGE');
    }

    /**
     * Whether an address is one of these pages, or under one that ends in *.
     *
     * WordPress answers /Quote, /quote/ and /%71uote/ with the same page, and
     * nginx would keep each: so without the case, the last slash and the codes.
     * The query string does not count: /landing/ is /landing/?gclid=… too.
     *
     * @param  list<string>  $pages  as Settings::neverCache() gives them
     * @param  string  $address  REQUEST_URI
     */
    public static function lists(array $pages, string $address): bool
    {
        if ($pages === [] || $address === '') {
            return false;
        }
        $plain = static fn (string $path): string => strtolower((string) preg_replace('#/{2,}#', '/', rawurldecode($path)));
        $path = $plain((string) preg_replace('/[?#].*$/s', '', $address));
        foreach ($pages as $page) {
            $page = Hooks::always($page);
            if ($page === null) {
                // Of another site.
                continue;
            }
            $page = $plain((string) preg_replace('#^https?://[^/]+#', '', $page));
            if (rtrim($path, '/') === rtrim($page, '/*') || (str_ends_with($page, '*') && str_starts_with($path, substr($page, 0, -1)))) {
                return true;
            }
        }

        return false;
    }

    /**
     * What a page just put in the list can have in the cache: itself, with and
     * without its last slash.
     *
     * @param  string  $page  as Hooks::always() gives it
     * @return list<string>
     */
    public static function copies(string $page): array
    {
        $path = (string) preg_replace('#^https?://[^/]+#', '', $page);
        $other = match (true) {
            in_array($path, ['/', '/*'], true) => null,
            str_ends_with($path, '/*') => substr($page, 0, -2),
            str_ends_with($path, '*') => null,
            str_ends_with($path, '/') => substr($page, 0, -1),
            default => $page . '/',
        };

        return $other === null ? [$page] : [$page, $other];
    }
}
