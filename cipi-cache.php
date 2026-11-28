<?php
/**
 * Plugin Name:       Cipi Cache
 * Plugin URI:        https://github.com/cipi-sh/cache-wp
 * Description:       Purges the pages of Cipi's nginx page cache that a change touches — the post, its archives, the home page, the feeds — and leaves the rest warm.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.1
 * Author:            Cipi
 * Author URI:        https://cipi.sh
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       cipi-cache
 * Domain Path:       /languages
 */

if (! defined('ABSPATH')) {
    exit;
}

define('CIPI_CACHE_VERSION', '1.0.0');

require_once __DIR__ . '/src/Purger.php';
require_once __DIR__ . '/src/Reason.php';
require_once __DIR__ . '/src/Rules.php';
require_once __DIR__ . '/src/Settings.php';
require_once __DIR__ . '/src/Hooks.php';
require_once __DIR__ . '/src/Admin.php';
require_once __DIR__ . '/src/Command.php';

// The plugin's translations, from languages/ — those in wp-content/languages/plugins/ come first.
add_action('init', static function (): void {
    load_plugin_textdomain('cipi-cache', false, dirname(plugin_basename(__FILE__)) . '/languages');
});

add_action('plugins_loaded', static function (): void {
    $app = (string) apply_filters('cipi_cache_app', Cipi\Cache\Purger::detectApp());
    $purger = new Cipi\Cache\Purger($app);
    $settings = new Cipi\Cache\Settings();

    (new Cipi\Cache\Hooks($purger, $settings))->register();
    (new Cipi\Cache\Admin($purger, $settings))->register();
    if (defined('WP_CLI') && WP_CLI) {
        WP_CLI::add_command('cipi-cache', new Cipi\Cache\Command($purger, $settings));
    }

    /**
     * For a theme or another plugin: cipi_cache_purge(['/landing/', '/events/*']);
     * Purged with everything else of the request, at its end.
     */
    $GLOBALS['cipi_cache_purger'] = $purger;
});

/**
 * Purge pages from code: paths (/x/), prefixes (/x/*) or URLs of the site.
 * Pass true to purge every page.
 *
 * @param  list<string>|string|true  $pages
 */
function cipi_cache_purge($pages): void
{
    $purger = $GLOBALS['cipi_cache_purger'] ?? null;
    if (! $purger instanceof Cipi\Cache\Purger) {
        return;
    }
    if ($pages === true) {
        $purger->everything('cipi_cache_purge(true)');

        return;
    }
    $purger->addMany((array) $pages, 'cipi_cache_purge()');
}
