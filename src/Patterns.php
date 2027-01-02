<?php
/**
 * Where a synced pattern is used.
 *
 * A synced pattern (a post of type `wp_block`) is not copied where it is
 * inserted: the page keeps `<!-- wp:block {"ref":123} /-->`, and WordPress puts
 * the pattern in its place each time PHP makes the page. So the pages it is on
 * are the ones whose content names it — a post, a template, a block widget, or
 * another pattern that one of them names. A pattern that is not synced is
 * copied: no content names it, and nothing is found. (Its meta,
 * `wp_pattern_sync_status`, is not asked: WordPress does not ask it either
 * when it shows a pattern.)
 */

namespace Cipi\Cache;

// Asked for by its address: nothing. Not exit: Composer's autoloader can load
// this file before WordPress (Bedrock), and exit would end that process.
if (! defined('ABSPATH')) {
    return;
}

final class Patterns
{
    /**
     * `posts`: the published posts whose content has the pattern. `templates`:
     * whether a template, a template part or a navigation menu has it.
     * `widgets`: whether a block widget in a sidebar has it. Null when a search
     * failed: where the pattern is, is not known.
     *
     * @return array{posts: list<int>, templates: bool, widgets: bool}|null
     */
    public static function uses(int $pattern): ?array
    {
        $posts = [];
        $templates = false;
        $patterns = $level = [$pattern];
        // A level at a time: the patterns that have it, those that have them. Each looked for once,
        // and those of a level together: each search reads the content of every published post.
        while ($level !== []) {
            $found = self::postsWith($level);
            if ($found === null) {
                return null;
            }
            $next = [];
            foreach ($found as $post) {
                if ($post->post_type === 'wp_block') {
                    $next[] = (int) $post->ID;
                } elseif ($post->post_type === 'wp_navigation') {
                    $templates = true;
                } elseif (! in_array($post->post_type, ['wp_template', 'wp_template_part'], true)) {
                    // Templates are asked for below: the database has those of the themes used before, too.
                    $posts[(int) $post->ID] = true;
                }
            }
            $level = array_values(array_diff($next, $patterns));
            $patterns = [...$patterns, ...$level];
        }

        return [
            'posts' => array_keys($posts),
            'templates' => $templates || self::in(self::templates(), $patterns),
            'widgets' => self::in(self::widgets(), $patterns),
        ];
    }

    /**
     * How a content names one of these patterns, for MySQL, MariaDB and PHP
     * alike: `"ref":12}` or `"ref":12,`, not the 12 of 123. The editor writes
     * no space; a content written by hand or by a program can have them.
     *
     * @param  list<int>  $patterns
     */
    private static function reference(array $patterns): string
    {
        return '"ref"[[:space:]]*:[[:space:]]*(' . implode('|', $patterns) . ')[[:space:]]*[,}]';
    }

    /**
     * The published posts whose content names one of these patterns. Null when
     * the database gives an error, which get_results() answers as it does "none":
     * MySQL stops the whole search when one content takes it too many steps.
     *
     * @param  list<int>  $patterns
     * @return list<object>|null
     */
    private static function postsWith(array $patterns): ?array
    {
        global $wpdb;

        // Not the error of an earlier query.
        $wpdb->last_error = '';
        $posts = $wpdb->get_results($wpdb->prepare(
            "SELECT ID, post_type FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_content REGEXP %s",
            self::reference($patterns)
        ));

        return $wpdb->last_error === '' ? (array) $posts : null;
    }

    /** @return list<string> the templates and template parts the theme uses now: its files, and those edited on the site */
    private static function templates(): array
    {
        return array_map(static fn ($t): string => (string) $t->content, [...get_block_templates([], 'wp_template'), ...get_block_templates([], 'wp_template_part')]);
    }

    /** @return list<string> the block widgets in a sidebar, not the inactive ones */
    private static function widgets(): array
    {
        $sidebars = array_filter((array) get_option('sidebars_widgets', []), 'is_array');
        unset($sidebars['wp_inactive_widgets']);
        $shown = array_merge([], ...array_values($sidebars));
        $contents = [];
        foreach ((array) get_option('widget_block', []) as $number => $widget) {
            if (in_array("block-{$number}", $shown, true)) {
                $contents[] = (string) ($widget['content'] ?? '');
            }
        }

        return $contents;
    }

    /**
     * @param  list<string>  $contents
     * @param  list<int>  $patterns
     */
    private static function in(array $contents, array $patterns): bool
    {
        return preg_grep('/' . self::reference($patterns) . '/', $contents) !== [];
    }
}
