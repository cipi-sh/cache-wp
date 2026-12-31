<?php
/**
 * Whether WordPress keeps its objects — options, posts, terms, transients —
 * in a persistent object cache, as WordPress itself knows it:
 *
 *   - wp_using_ext_object_cache(): a drop-in, wp-content/object-cache.php,
 *     was loaded;
 *   - the drop-in's name, from its header;
 *   - connected or not, when the drop-in says: Redis Object Cache's
 *     redis_status(), the answer of the connection it made at this request;
 *   - whether Cipi set it up: `sudo cipi cache <app> object on` writes the
 *     WP_REDIS_* constants into wp-config.php between two lines of its own
 *     ("BEGIN Cipi object cache" … "END Cipi object cache"), for Redis
 *     Object Cache's drop-in, on a Valkey of the app's own. On Bedrock and
 *     Radicle, into the .env (below).
 *
 * Cipi's `cipi-cache-clear --status` does not say it: it is about the page
 * cache. Nothing here asks the network: only what the drop-in already did at
 * this request is read. wp-config.php, or the .env, is read for Cipi's lines,
 * and for WP_REDIS_* lines of the site's own; no value of theirs is kept or
 * shown.
 *
 * Bedrock and Radicle keep their configuration in Git, in an application.php
 * wp-config.php only loads: lines of Cipi's there would be gone at the next
 * deploy. From 6.0.0 Cipi writes them into the .env the project reads, and the
 * project has to turn them into constants, once, in that application.php. A
 * Cipi before 6.0.0 refuses `object on` there.
 */

namespace Cipi\Cache;

// Asked for by its address: nothing. Not exit: Composer's autoloader can load
// this file before WordPress (Bedrock), and exit would end that process.
if (! defined('ABSPATH')) {
    return;
}

final class ObjectCache
{
    /** Cipi's lines in wp-config.php, as lib/object-cache.sh writes them. */
    private const BEGIN = '/* BEGIN Cipi object cache';

    private const END = '/* END Cipi object cache */';

    /** The first Cipi with an object cache for Bedrock and Radicle. */
    public const ROOTS_FROM = '6.0.0';

    /**
     * @param  bool  $used  WordPress loaded a drop-in
     * @param  string  $name  the drop-in's name, '' with none
     * @param  bool  $redisCache  the drop-in is Redis Object Cache's, the one Cipi's lines are for
     * @param  ?bool  $connected  what the drop-in says, null when it does not
     * @param  bool  $cipi  Cipi's lines are in wp-config.php (the .env, on Bedrock and Radicle), on
     * @param  bool  $own  WP_REDIS_* lines of the site's own are there: Cipi refuses `object on`
     * @param  bool  $elsewhere  wp-config.php is not where Cipi looks for it: the folder served, or the one above
     * @param  string  $project  on Bedrock and Radicle, the file in Git that reads the .env; '' on classic WordPress
     * @param  bool  $env  the project's .env is there to read
     * @param  bool  $wired  the project turns the .env's WP_REDIS_* into constants
     * @param  string  $dropin  the drop-in's path in the repository, to commit it
     */
    public function __construct(
        private bool $used,
        private string $name,
        private bool $redisCache,
        private ?bool $connected,
        private bool $cipi,
        private bool $own,
        private bool $elsewhere,
        private string $project = '',
        private bool $env = true,
        private bool $wired = true,
        private string $dropin = 'wp-content/object-cache.php',
    ) {}

    /** As this request of WordPress has it. */
    public static function now(): self
    {
        return self::read(WP_CONTENT_DIR, ABSPATH, $GLOBALS['wp_object_cache'] ?? null);
    }

    /**
     * @param  string  $content  WP_CONTENT_DIR
     * @param  string  $abspath  ABSPATH: wp-config.php is there or in the folder above
     * @param  mixed  $cache  $GLOBALS['wp_object_cache']
     */
    public static function read(string $content, string $abspath, mixed $cache): self
    {
        $used = function_exists('wp_using_ext_object_cache') && wp_using_ext_object_cache();
        $file = rtrim($content, '/') . '/object-cache.php';
        $name = '';
        if ($used && is_file($file)) {
            $name = self::name((string) (get_file_data($file, ['name' => 'Plugin Name'])['name'] ?? ''));
        }
        $redisCache = stripos($name, 'Redis Object Cache') !== false;
        $connected = null;
        if ($used && is_object($cache) && method_exists($cache, 'redis_status')) {
            try {
                $connected = (bool) $cache->redis_status();
            } catch (\Throwable) {
                // Another drop-in's, that fails: it does not say.
                $connected = null;
            }
        }
        $file = self::file($abspath);
        $config = $file !== '' ? (string) file_get_contents($file, false, null, 0, 1048576) : '';
        $cipi = false;
        $lines = '#' . preg_quote(self::BEGIN, '#') . '\b(.*?)' . preg_quote(self::END, '#') . '#s';
        if (preg_match($lines, $config, $m)) {
            $cipi = ! str_contains($m[1], 'WP_REDIS_DISABLED');
        }
        // As Cipi looks for them: outside its lines, and not in a comment.
        $own = (bool) preg_match('/^(?!\s*(?:\/\/|#|\*|\/\*)).*define\s*\(\s*["\']WP_REDIS_(?:HOST|PORT|PASSWORD|DATABASE|SERVERS|CLUSTER|SHARDS|SENTINEL|SCHEME|PATH|CONFIG|DISABLED)["\']/m', (string) preg_replace($lines, '', $config));
        $name = $name !== '' ? $name : 'object-cache.php';
        $elsewhere = $file !== '' && self::elsewhere(dirname($file));

        // Bedrock's wp-config.php loads config/application.php, Radicle's bedrock/application.php.
        $project = preg_match('#\b(?:config|bedrock)/application\.php#', $config, $m) ? $m[0] : '';
        if ($project === '' && $file !== '' && class_exists('Roots\WPConfig\Config', false)) {
            // A wp-config.php that loads it some other way.
            $project = @is_file(dirname($file, 2) . '/bedrock/application.php') ? 'bedrock/application.php' : 'config/application.php';
        }
        if ($project === '') {
            return new self($used, $name, $redisCache, $connected, $cipi, $own, $elsewhere);
        }

        // The repository's root is the folder above the one served, as for Cipi. @: open_basedir.
        $root = dirname($file, 2);
        $env = @is_readable($root . '/.env') ? (string) @file_get_contents($root . '/.env', false, null, 0, 1048576) : null;
        $lines = '/^# BEGIN Cipi object cache\b(.*?)^# END Cipi object cache[^\n]*\n?/ms';
        $cipi = preg_match($lines, (string) $env, $m) && ! preg_match('/^WP_REDIS_DISABLED=/m', $m[1]);
        $own = (bool) preg_match('/^\s*(?:export\s+)?WP_REDIS_(?:HOST|PORT|PASSWORD|DATABASE|SERVERS|CLUSTER|SHARDS|SENTINEL|SCHEME|PATH|DISABLED)\s*=/m', (string) preg_replace($lines, '', (string) $env));
        // As Cipi tells it: the file names the constant.
        $wired = str_contains((string) @file_get_contents($root . '/' . $project, false, null, 0, 1048576), 'WP_REDIS_HOST');
        // web/app/object-cache.php on Bedrock, public/content/object-cache.php on Radicle.
        [$from, $to] = [(string) @realpath($root), (string) @realpath($content)];
        $dropin = ($from !== '' && str_starts_with($to, $from . '/') ? substr($to, strlen($from) + 1) . '/' : '') . 'object-cache.php';

        return new self($used, $name, $redisCache, $connected, $cipi, $own, $elsewhere, $project, $env !== null, $wired, $dropin);
    }

    /**
     * The row of the page cache card: what WordPress uses, and the command
     * that changes it.
     *
     * @param  bool  $answers  Cipi answers: without it, no command of Cipi's
     * @param  string  $version  Cipi's, '' when it does not say (one from before 6.0.0)
     * @return array{key: string, label: string, value: string, commands: list<string>, hint: string, attention: bool}
     */
    public function row(string $app, bool $answers = true, string $version = ''): array
    {
        $row = static fn (string $value, string $command = '', string $hint = '', bool $attention = false): array => ['key' => 'object', 'label' => 'Object cache', 'value' => $value, 'commands' => $command !== '' ? [$command] : [], 'hint' => $hint, 'attention' => $attention];
        $object = $answers ? "sudo cipi cache {$app} object" : '';
        $on = $answers ? "{$object} on" : '';
        $off = $answers ? "{$object} off" : '';
        $roots = $this->project !== '';
        $config = $roots ? 'the .env' : 'wp-config.php';
        // Where Cipi refuses to turn it on, why, in place of the command.
        $refused = match (true) {
            $this->own => "{$config} has WP_REDIS_* lines of its own: Cipi does not write over them",
            $this->elsewhere => 'Cipi looks for wp-config.php in the folder the site is served from, or the one above: this one is elsewhere',
            ! $this->env => "Cipi writes into the project's .env, and WordPress finds none it can read",
            default => '',
        };
        if ($refused !== '') {
            $on = '';
        } elseif ($roots && $answers && version_compare($version, self::ROOTS_FROM, '<')) {
            $on = 'sudo cipi self-update';
            $refused = 'On Bedrock and Radicle, from Cipi ' . self::ROOTS_FROM;
        }
        // Cipi's lines are in the .env, and WordPress never hears of them.
        $unread = $this->cipi && ! $this->wired;
        $wire = "Once, in {$this->project}: the four Config::define lines for WP_REDIS_* that Cipi's status prints. Commit them and deploy";

        if (! $this->used) {
            if ($this->cipi && $this->own) {
                return $row("off — Cipi set it up, but {$config} has WP_REDIS_* lines of its own too", '', $roots ? "Remove those, and keep Cipi's" : "Remove those: they win over Cipi's", true);
            }
            if ($unread) {
                return $row('off — Cipi set it up, and the project does not read it yet', $object, $wire, true);
            }
            if ($this->cipi) {
                // A drop-in is a file: where WordPress may not write files, its button is greyed out.
                $value = 'off — Cipi set it up, and WordPress does not use it yet';

                return wp_is_file_mod_allowed('object_cache_dropin')
                    ? $row($value, '', 'In WordPress: ' . ($roots ? 'activate Redis Object Cache, installed with Composer' : 'install and activate Redis Object Cache') . ', then ' . (is_multisite() ? 'Network Admin → ' : '') . 'Settings → Redis → Enable Object Cache' . ($roots ? ". Commit {$this->dropin}, or the next deploy drops it" : ''), true)
                    : $row($value, 'wp redis enable', "As the app's user, with the plugin Redis Object Cache active" . ($roots
                        ? ", installed with Composer. Commit {$this->dropin}, or the next deploy drops it"
                        : '. Deployed from Git: commit the plugin and wp-content/object-cache.php, or the next deploy drops them'), true);
            }

            return $row('off — WordPress asks the database every time', $on, $refused);
        }

        $value = "on — {$this->name}" . match ($this->connected) {
            true => ', connected',
            false => ', not connected',
            null => '',
        };
        if ($this->cipi && ! $this->redisCache) {
            // Cipi's lines are for Redis Object Cache.
            return $row("{$value}: it does not read Cipi's lines", $off, '', true);
        }
        if ($this->cipi && $this->own) {
            // Connected or not: whichever is read first counts, and it can be the site's own.
            return $row("{$value}: {$config} has WP_REDIS_* lines of its own beside Cipi's", '', "Remove those: with them, WordPress can be on another Redis than the app's own", true);
        }
        if ($unread) {
            // Connected or not, it is not to the app's own Valkey.
            return $row("{$value}: the project does not read Cipi's lines yet", $object, $wire, true);
        }
        if ($this->cipi) {
            // Not connected: Cipi says what is wrong, and the command that repairs it.
            return $this->connected === false ? $row($value, $object, '', true) : $row($value, $off);
        }
        if ($this->connected === false && $this->redisCache) {
            return $row($value, $on, $refused, true);
        }

        return $row($value, '', 'Not set up by Cipi', $this->connected === false);
    }

    /** "Redis Object Cache Drop-In" → "Redis Object Cache": what the admin knows it by. */
    private static function name(string $header): string
    {
        $name = trim(preg_replace('/\s*[(\-–—]?\s*drop-?in\s*\)?\s*$/iu', '', strip_tags($header)) ?? '');

        // 60 characters at most (not mb_substr: WordPress only stands in for it).
        return preg_match('/^.{0,60}/su', $name, $m) ? $m[0] : '';
    }

    /**
     * Whether $folder, wp-config.php's, is neither the folder the site is
     * served from nor the one above: WordPress in a subfolder of it. Cipi does
     * not find it there. False when PHP does not know the folder (WP-CLI).
     */
    private static function elsewhere(string $folder): bool
    {
        $root = (string) ($_SERVER['DOCUMENT_ROOT'] ?? '');
        $served = $root !== '' ? (string) @realpath($root) : '';
        $folder = (string) @realpath($folder);

        return $served !== '' && $folder !== '' && $folder !== $served && $folder !== dirname($served);
    }

    /** wp-config.php, where WordPress looks for it. '' when it is not read. */
    private static function file(string $abspath): string
    {
        $abspath = rtrim($abspath, '/');
        $file = $abspath . '/wp-config.php';
        // @, as WordPress: the folder above may be outside open_basedir.
        if (! @is_file($file)) {
            $above = dirname($abspath);
            $file = @is_file($above . '/wp-config.php') && ! @is_file($above . '/wp-settings.php') ? $above . '/wp-config.php' : '';
        }

        return $file !== '' && is_readable($file) ? $file : '';
    }
}
