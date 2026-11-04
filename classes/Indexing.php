<?php

namespace SeoAudit;

/**
 * The Indexing screen.
 *
 * Its own page rather than a tab inside Settings, because "these pages are not
 * in Google" is not a preference — it is a decision about what the site shows
 * the world, and it should be somewhere a person can find without remembering
 * which tab it was on.
 *
 * The fields are stored exactly as they were when they lived under Settings:
 * unprefixed theme options, read through `carbon_get_theme_option()`. Moving a
 * screen must not move anybody's data.
 */
class Indexing
{
    /**
     * Returns the page, or null when the shared package is absent.
     *
     * @return \Lauzis\WpPackages\Settings\Settings|null
     */
    public static function page()
    {
        if (!class_exists('WpPackages_Registry')) {
            return null;
        }

        return \WpPackages_Registry::settings('yolsa-indexing', [
            'title'       => __('Indexing', 'yolsa'),
            'mode'        => 'flat',
            'page_parent' => 'yolsa-audit',
            'page_file'   => 'yolsa-indexing',
        ]);
    }

    /**
     * How far the defaults below have been applied: 1 = media pages hidden
     * (1.16.0), 2 = search results hidden (1.17.0).
     */
    const SEEDED_OPTION = 'yolsa_indexing_seeded';

    /** The seed level this version brings a site up to. */
    const SEED_LEVEL = 2;

    /**
     * What a site that has never opened this page should already be doing.
     *
     * A new site starts with what most content sites want in search results:
     * pages, posts and categories. Out are media pages (one image and nothing
     * else, competing with the article it belongs to), tag archives (a list of
     * posts already listed by their categories), author archives (on most sites
     * one person, repeating the front page) and search results (an endless
     * supply of pages nobody wrote).
     *
     * An existing site is brought up only by what it would otherwise lose. Media
     * pages used to be hidden in code, and a box that started unticked would
     * have put them all back; search results are hidden by WordPress itself, so
     * the new box starts ticked to keep that. Tags and authors are left as the
     * site saved them: turning a listed page away from search engines is not
     * something an upgrade gets to decide.
     *
     * Each level runs once. After that the settings are whatever somebody last
     * saved, including nothing at all.
     */
    public static function seedDefaults(): void
    {
        $level = (int) get_option(self::SEEDED_OPTION, 0);

        if ($level >= self::SEED_LEVEL) {
            return;
        }

        update_option(self::SEEDED_OPTION, self::SEED_LEVEL, false);

        if (!function_exists('carbon_set_theme_option')) {
            return;
        }

        if ($level < 1) {
            $types = (array) self::get('noindex_post_types', []);

            if (!in_array('attachment', $types, true)) {
                $types[] = 'attachment';
                carbon_set_theme_option('noindex_post_types', array_values($types));
            }
        }

        if (0 === $level) {
            $taxonomies = (array) self::get('noindex_taxonomies', []);

            if (!in_array('post_tag', $taxonomies, true)) {
                $taxonomies[] = 'post_tag';
                carbon_set_theme_option('noindex_taxonomies', array_values($taxonomies));
            }

            carbon_set_theme_option('noindex_author_archives', true);
        }

        if ($level < 2) {
            carbon_set_theme_option('noindex_search', true);
        }
    }

    /** Declares the fields. Hooked on carbon_fields_register_fields. */
    public static function register(): void
    {
        $page = self::page();

        if (!$page) {
            return;
        }

        // The lists are whatever this site has, which a JSON file cannot know.
        $page->callback('yolsa_post_types', [SeoMeta::class, 'postTypeOptions']);
        $page->callback('yolsa_taxonomies', [SeoMeta::class, 'taxonomyOptions']);

        $page->register(YOLSA_PLUGIN_DIR . 'config/indexing.json', [
            'prefix' => '',
            'domain' => 'yolsa',
        ]);

        $page->render();
    }

    /**
     * Reads one of these settings.
     *
     * Straight from the theme option rather than through the page object: the
     * gate runs on front-end requests, where building an admin page to ask it a
     * question would be absurd.
     *
     * @param string $id
     * @param mixed  $default
     * @return mixed
     */
    public static function get(string $id, $default = null)
    {
        if (!function_exists('carbon_get_theme_option')) {
            return $default;
        }

        $value = carbon_get_theme_option($id);

        return (null === $value || '' === $value || [] === $value) ? $default : $value;
    }
}
