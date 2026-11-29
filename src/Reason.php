<?php
/**
 * Why a purge happened, as the log keeps it: a code and what it is about
 * (`['post_updated', 'post', 'hello-world']`), put into words only when it
 * is shown — in the language of whoever reads it, not of whoever saved.
 *
 * A reason may also be a plain string: a command (`wp cipi-cache purge --all`),
 * a function (`cipi_cache_purge()`), or a log written before reasons had codes.
 * It is shown as it is.
 */

namespace Cipi\Cache;

final class Reason
{
    /**
     * @param  string  ...$about  what the reason is about: a post type and a slug, an option…
     * @return list<string>
     */
    public static function of(string $code, string ...$about): array
    {
        return [$code, ...$about];
    }

    /** @param  mixed  $reason  a reason from the log */
    public static function label($reason): string
    {
        if (is_string($reason)) {
            return $reason;
        }
        if (! is_array($reason) || ! isset($reason[0]) || ! is_string($reason[0])) {
            return '';
        }
        $code = $reason[0];
        $about = array_map('strval', array_slice(array_values($reason), 1));
        if (str_starts_with($code, 'post_') && isset($about[0])) {
            $about[0] = self::postType($about[0]);
        }
        if (str_starts_with($code, 'term_') && isset($about[0])) {
            $about[0] = self::taxonomy($about[0]);
        }
        $words = self::words($code);
        if ($words === null) {
            return trim($code . ' ' . implode(' ', $about));
        }
        try {
            return vsprintf($words, $about);
        } catch (\ValueError) {
            return trim($code . ' ' . implode(' ', $about));
        }
    }

    /** @param  iterable<mixed>  $reasons */
    public static function labels(iterable $reasons): string
    {
        $labels = [];
        foreach ($reasons as $reason) {
            $labels[] = self::label($reason);
        }

        return implode('; ', array_filter($labels));
    }

    private static function words(string $code): ?string
    {
        return match ($code) {
            /* translators: 1: a post type, as "Post" or "Page"; 2: the post's slug. */
            'post_published' => __('Published: %1$s “%2$s”', 'cipi-cache'),
            /* translators: 1: a post type, as "Post" or "Page"; 2: the post's slug. */
            'post_updated' => __('Updated: %1$s “%2$s”', 'cipi-cache'),
            /* translators: 1: a post type, as "Post" or "Page"; 2: the post's slug. */
            'post_unpublished' => __('Unpublished: %1$s “%2$s”', 'cipi-cache'),
            /* translators: 1: a post type, as "Post" or "Page"; 2: the post's slug. */
            'post_removed' => __('Trashed or deleted: %1$s “%2$s”', 'cipi-cache'),
            /* translators: 1: a post type, as "Product"; 2: the product's slug. */
            'post_stock' => __('Stock changed: %1$s “%2$s”', 'cipi-cache'),
            /* translators: %s: the slug of the post the comment is on. */
            'comment' => __('Comment on “%s”', 'cipi-cache'),
            /* translators: 1: a taxonomy, as "Category" or "Tag"; 2: the term's slug. */
            'term_edited' => __('Edited: %1$s “%2$s”', 'cipi-cache'),
            /* translators: 1: a taxonomy, as "Category" or "Tag"; 2: the term's slug. */
            'term_deleted' => __('Deleted: %1$s “%2$s”', 'cipi-cache'),
            'menu_updated' => __('A menu was saved', 'cipi-cache'),
            'menu_deleted' => __('A menu was deleted', 'cipi-cache'),
            'theme_switched' => __('The theme was switched', 'cipi-cache'),
            'customizer_saved' => __('The Customizer was saved', 'cipi-cache'),
            'widgets_changed' => __('The widgets were changed', 'cipi-cache'),
            'template_saved' => __('A template was saved', 'cipi-cache'),
            'template_part_saved' => __('A template part was saved', 'cipi-cache'),
            'global_styles_saved' => __('The global styles were saved', 'cipi-cache'),
            'navigation_saved' => __('A navigation menu was saved', 'cipi-cache'),
            'upgrade' => __('WordPress, a plugin or a theme was updated', 'cipi-cache'),
            /* translators: %s: the plugin's file, as "akismet/akismet.php". */
            'plugin_activated' => __('Plugin activated: %s', 'cipi-cache'),
            /* translators: %s: the plugin's file, as "akismet/akismet.php". */
            'plugin_deactivated' => __('Plugin deactivated: %s', 'cipi-cache'),
            /* translators: %s: the name of the option, as stored by WordPress (blogname, permalink_structure…). */
            'option' => __('Setting changed: %s', 'cipi-cache'),
            'mode_all' => __('Every page on any change, as set in the settings', 'cipi-cache'),
            'by_hand' => __('Purged by hand', 'cipi-cache'),
            /* translators: %s: the slug of the post purged by hand. */
            'by_hand_post' => __('Purged by hand: “%s”', 'cipi-cache'),
            'connection_check' => __('Connection check', 'cipi-cache'),
            default => null,
        };
    }

    /** "Post", "Page", "Product"… in the reader's language; the slug when the type is gone. */
    private static function postType(string $type): string
    {
        $object = function_exists('get_post_type_object') ? get_post_type_object($type) : null;

        return is_object($object) && isset($object->labels->singular_name) ? (string) $object->labels->singular_name : $type;
    }

    /** "Category", "Tag"… in the reader's language; the slug when the taxonomy is gone. */
    private static function taxonomy(string $taxonomy): string
    {
        $object = function_exists('get_taxonomy') ? get_taxonomy($taxonomy) : false;

        return is_object($object) && isset($object->labels->singular_name) ? (string) $object->labels->singular_name : $taxonomy;
    }
}
