<?php
/**
 * The version of Cipi Cache comes from CHANGELOG.md: its last entry,
 * `## [1.2.3] — date`, is the latest version. This puts it where WordPress
 * reads it, so that a release needs nothing but that entry and its tag.
 *
 *   php scripts/version.php latest [changelog]
 *       the version of the changelog's last entry
 *   php scripts/version.php notes <version> [changelog]
 *       that version's entry (the release notes); fails when there is none
 *   php scripts/version.php stamp <version> <plugin dir> [changelog]
 *       cipi-cache.php (the header and CIPI_CACHE_VERSION) and readme.txt
 *       (Stable tag) say <version>, and readme.txt's changelog gets an
 *       entry made from the changelog's when it has none
 *
 * The changelog is <plugin dir>/CHANGELOG.md, or the repository's.
 */

declare(strict_types=1);

namespace Cipi\Cache\Release;

const VERSION = '/^\d+\.\d+\.\d+$/';

final class Failure extends \RuntimeException
{
}

/** @return array<string, string> each entry's text, by version, newest first */
function entries(string $changelog): array
{
    $entries = [];
    $version = null;
    foreach (preg_split('/\R/', $changelog) as $line) {
        if (preg_match('/^## \[(\d+\.\d+\.\d+)\]/', $line, $m)) {
            $version = $m[1];
            $entries[$version] = '';
            continue;
        }
        if (str_starts_with($line, '## ')) {
            $version = null; // [Unreleased], or another heading
            continue;
        }
        // Link references at the bottom ("[1.2.3]: https://…") are not notes.
        if ($version !== null && ! preg_match('/^\[[^\]]+\]:\s/', $line)) {
            $entries[$version] .= $line . "\n";
        }
    }

    return array_map('trim', $entries);
}

function latest(string $changelog): string
{
    $versions = array_keys(entries($changelog));
    if ($versions === []) {
        throw new Failure('CHANGELOG.md has no entry like "## [1.2.3] — 2026-01-31"');
    }

    return (string) $versions[0];
}

function notes(string $changelog, string $version): string
{
    $entries = entries($changelog);
    if (! isset($entries[$version]) || $entries[$version] === '') {
        throw new Failure("CHANGELOG.md has no entry for {$version}: add \"## [{$version}] — " . date('Y-m-d') . '" with what changes');
    }

    return $entries[$version];
}

/** Markdown of the changelog → plain text for readme.txt. */
function plain(string $text): string
{
    $text = preg_replace('/\[([^\]]+)\]\([^)]+\)/', '$1', $text);   // [text](url) → text
    $text = str_replace(['**', '__'], '', $text);
    $text = preg_replace('/\s+/', ' ', $text);

    return trim($text);
}

/**
 * readme.txt's entry for a changelog entry: its list, item by item — or,
 * without one, its first paragraph.
 */
function readmeEntry(string $notes): string
{
    $items = [];
    $current = null;
    foreach (preg_split('/\R/', $notes) as $line) {
        if (preg_match('/^[-*] (.*)$/', $line, $m)) {
            if ($current !== null) {
                $items[] = $current;
            }
            $current = $m[1];
        } elseif ($current !== null && trim($line) !== '' && preg_match('/^\s/', $line)) {
            $current .= ' ' . trim($line); // a list item that goes on, indented
        } elseif ($current !== null) {
            $items[] = $current;
            $current = null;
        }
    }
    if ($current !== null) {
        $items[] = $current;
    }
    if ($items === []) {
        // No list: its first paragraph, the one that says what the version is.
        $items = [preg_split('/\R\s*\R/', trim($notes))[0]];
    }
    $items = array_filter(array_map(__NAMESPACE__ . '\plain', $items), fn ($i) => $i !== '');

    return implode("\n", array_map(fn ($i) => '* ' . $i, $items));
}

/** @return list<string> what changed, in words */
function stamp(string $version, string $dir, string $changelog): array
{
    $notes = notes($changelog, $version);
    $done = [];

    $file = $dir . '/cipi-cache.php';
    $php = read($file);
    $php = replaceOnce('/^( \* Version:\s+)\S+$/m', '${1}' . $version, $php, 'cipi-cache.php has no " * Version:" line');
    $php = replaceOnce("/define\\('CIPI_CACHE_VERSION', '[^']*'\\);/", "define('CIPI_CACHE_VERSION', '{$version}');", $php, 'cipi-cache.php has no CIPI_CACHE_VERSION');
    if (write($file, $php)) {
        $done[] = "cipi-cache.php says {$version}";
    }

    $file = $dir . '/readme.txt';
    $before = read($file);
    $readme = replaceOnce('/^Stable tag: .*$/m', 'Stable tag: ' . $version, $before, 'readme.txt has no "Stable tag:" line');
    if ($readme !== $before) {
        $done[] = "readme.txt says {$version}";
    }
    if (! preg_match('/^= ' . preg_quote($version, '/') . ' =$/m', $readme)) {
        $readme = addReadmeEntry($readme, $version, readmeEntry($notes));
        $done[] = "readme.txt has a {$version} entry, made from CHANGELOG.md's";
    }
    write($file, $readme);

    return $done;
}

/** In readme.txt's changelog, newest first: before the first older version. */
function addReadmeEntry(string $readme, string $version, string $entry): string
{
    $block = "= {$version} =\n" . ($entry === '' ? '* ' . $version : $entry) . "\n\n";
    $start = strpos($readme, "== Changelog ==");
    if ($start === false) {
        return rtrim($readme) . "\n\n== Changelog ==\n\n" . $block;
    }
    $sectionEnd = preg_match('/^== (?!Changelog)/m', $readme, $m, PREG_OFFSET_CAPTURE, $start + 1) ? $m[0][1] : strlen($readme);
    preg_match_all('/^= (\d+\.\d+\.\d+) =$/m', $readme, $found, PREG_OFFSET_CAPTURE, $start);
    foreach ($found[1] as $i => [$other]) {
        $at = $found[0][$i][1];
        if ($at < $sectionEnd && version_compare($other, $version, '<')) {
            return substr($readme, 0, $at) . $block . substr($readme, $at);
        }
    }
    $before = rtrim(substr($readme, 0, $sectionEnd));

    return $before . "\n\n" . rtrim($block) . "\n" . ($sectionEnd < strlen($readme) ? "\n" . substr($readme, $sectionEnd) : '');
}

function replaceOnce(string $pattern, string $with, string $text, string $missing): string
{
    $out = preg_replace($pattern, $with, $text, -1, $count);
    if ($count !== 1) {
        throw new Failure($count === 0 ? $missing : "{$missing} (found {$count})");
    }

    return $out;
}

function read(string $file): string
{
    $text = @file_get_contents($file);
    if ($text === false) {
        throw new Failure("{$file} is missing");
    }

    return $text;
}

function write(string $file, string $text): bool
{
    if (read($file) === $text) {
        return false;
    }
    file_put_contents($file, $text);

    return true;
}

function main(array $argv): int
{
    $repository = dirname(__DIR__) . '/CHANGELOG.md';
    $command = $argv[1] ?? '';
    try {
        switch ($command) {
            case 'latest':
                echo latest(read($argv[2] ?? $repository)), "\n";
                return 0;
            case 'notes':
                echo notes(read($argv[3] ?? $repository), version($argv[2] ?? '')), "\n";
                return 0;
            case 'stamp':
                $version = version($argv[2] ?? '');
                $dir = rtrim($argv[3] ?? '', '/');
                if ($dir === '' || ! is_dir($dir)) {
                    throw new Failure('usage: php scripts/version.php stamp <version> <plugin dir> [changelog]');
                }
                $changelog = $argv[4] ?? (is_file("{$dir}/CHANGELOG.md") ? "{$dir}/CHANGELOG.md" : $repository);
                $done = stamp($version, $dir, read($changelog));
                echo $done === [] ? "cipi-cache.php and readme.txt already say {$version}\n" : implode("\n", $done) . "\n";
                return 0;
            default:
                fwrite(STDERR, "usage: php scripts/version.php latest | notes <version> | stamp <version> <plugin dir> [changelog]\n");
                return 2;
        }
    } catch (Failure $e) {
        fwrite(STDERR, $e->getMessage() . "\n");
        return 1;
    }
}

/** 1.2.3 or v1.2.3 → 1.2.3 */
function version(string $given): string
{
    $version = ltrim($given, 'v');
    if (! preg_match(VERSION, $version)) {
        throw new Failure("Not a version: \"{$given}\" (1.2.3, or v1.2.3)");
    }

    return $version;
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    exit(main($argv));
}
