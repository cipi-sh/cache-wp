<?php
/**
 * scripts/version.php: the version comes from CHANGELOG.md and goes where
 * WordPress reads it.
 *
 *   php tests/version.php
 */

declare(strict_types=1);

require dirname(__DIR__) . '/scripts/version.php';

use Cipi\Cache\Release;

$passed = 0;
$failed = 0;
$ok = function (bool $condition, string $what) use (&$passed, &$failed): void {
    $condition ? $passed++ : $failed++;
    echo ($condition ? '  OK: ' : '  FAIL: ') . $what . "\n";
};
$throws = function (callable $fn, string $needle): bool {
    try {
        $fn();
    } catch (Release\Failure $e) {
        return str_contains($e->getMessage(), $needle);
    }

    return false;
};

$changelog = <<<'MD'
# Changelog

## [Unreleased]

## [1.1.5] — 2026-12-08

**Pipeline Fix**

## [1.1.4] — 2026-12-08

**Purge the new category's archive** when the [block editor](https://example.com) saves a post:

- a new post published with its category: that category's archive stays in the cache;
- a post moved from one category to another: the new one's is not
  purged either.

## [1.1.3] — 2026-12-06

- One

[1.1.3]: https://github.com/cipi-sh/cache-wp/releases/tag/1.1.3
MD;

echo "latest, notes\n";
$ok(Release\latest($changelog) === '1.1.5', 'the latest version is the last entry, not [Unreleased]');
$ok(Release\notes($changelog, '1.1.5') === '**Pipeline Fix**', 'the notes of a version are its entry');
$ok(Release\notes($changelog, '1.1.3') === '- One', 'link references are not notes');
$ok($throws(fn () => Release\notes($changelog, '9.9.9'), 'no entry for 9.9.9'), 'a version without an entry is refused, and says why');
$ok($throws(fn () => Release\latest("# Changelog\n"), 'no entry'), 'a changelog without entries is refused');
$ok($throws(fn () => Release\version('1.2'), 'Not a version'), '1.2 is not a version');
$ok(Release\version('v1.2.3') === '1.2.3', 'v1.2.3 is 1.2.3');

echo "readme.txt's entry\n";
$ok(Release\readmeEntry(Release\notes($changelog, '1.1.4')) === "* a new post published with its category: that category's archive stays in the cache;\n* a post moved from one category to another: the new one's is not purged either.", 'a list: its items, a wrapped one joined');
$ok(Release\readmeEntry(Release\notes($changelog, '1.1.5')) === '* Pipeline Fix', 'no list: the paragraph, without markdown');
$ok(Release\plain('See [the docs](https://x.y) **now**') === 'See the docs now', 'links and bold become text');

echo "stamp\n";
$dir = sys_get_temp_dir() . '/cipi-cache-version-' . getmypid();
@mkdir($dir);
$php = "<?php\n/**\n * Plugin Name:       Cipi Cache\n * Version:           1.1.3\n */\ndefine('CIPI_CACHE_VERSION', '1.1.3');\n";
$readme = "=== Cipi Cache ===\nStable tag: 1.1.3\n\n== Changelog ==\n\n= 1.1.3 =\n* One\n\n= 1.1.2 =\n* Two\n";
file_put_contents("$dir/cipi-cache.php", $php);
file_put_contents("$dir/readme.txt", $readme);

$done = Release\stamp('1.1.5', $dir, $changelog);
$php5 = file_get_contents("$dir/cipi-cache.php");
$readme5 = file_get_contents("$dir/readme.txt");
$ok(str_contains($php5, ' * Version:           1.1.5') && str_contains($php5, "define('CIPI_CACHE_VERSION', '1.1.5');"), 'cipi-cache.php: the header and the constant');
$ok(str_contains($readme5, "Stable tag: 1.1.5\n"), 'readme.txt: the stable tag');
$ok(str_contains($readme5, "== Changelog ==\n\n= 1.1.5 =\n* Pipeline Fix\n\n= 1.1.3 =\n"), 'readme.txt: the entry, made from CHANGELOG.md, first');
$ok(count($done) === 3, 'it says what it changed');

$done = Release\stamp('1.1.5', $dir, $changelog);
$ok($done === [] && file_get_contents("$dir/readme.txt") === $readme5, 'again: nothing changes, nothing is said');

Release\stamp('1.1.4', $dir, $changelog);
$readme4 = file_get_contents("$dir/readme.txt");
$ok(strpos($readme4, '= 1.1.5 =') < strpos($readme4, '= 1.1.4 =') && strpos($readme4, '= 1.1.4 =') < strpos($readme4, '= 1.1.3 ='), 'an older version goes between, newest first');

file_put_contents("$dir/readme.txt", "=== Cipi Cache ===\nStable tag: 1.1.3\n\n== Changelog ==\n\n= 1.1.6 =\n* Later\n\n= 1.1.3 =\n* One\n");
Release\stamp('1.1.5', $dir, $changelog);
$ok(str_contains(file_get_contents("$dir/readme.txt"), "= 1.1.6 =\n* Later\n\n= 1.1.5 =\n* Pipeline Fix\n\n= 1.1.3 ="), 'between a newer and an older one');

file_put_contents("$dir/readme.txt", "=== Cipi Cache ===\nStable tag: 1.1.3\n\n== Changelog ==\n\n= 1.1.3 =\n* One\n\n== Upgrade Notice ==\n\nNone.\n");
Release\stamp('1.1.0', $dir, "## [1.1.0] — 2026-11-29\n\n- Zero\n");
$ok(str_contains(file_get_contents("$dir/readme.txt"), "= 1.1.3 =\n* One\n\n= 1.1.0 =\n* Zero\n\n== Upgrade Notice =="), 'the oldest goes last, inside its section');

$ok($throws(fn () => Release\stamp('9.9.9', $dir, $changelog), 'no entry for 9.9.9'), 'no entry in CHANGELOG.md: nothing is stamped');
file_put_contents("$dir/cipi-cache.php", "<?php\n");
$ok($throws(fn () => Release\stamp('1.1.5', $dir, $changelog), 'no " * Version:" line'), 'a cipi-cache.php without a version line is refused');

array_map('unlink', glob("$dir/*"));
rmdir($dir);

echo "\n=== {$passed} passed, {$failed} failed ===\n";
exit($failed === 0 ? 0 : 1);
