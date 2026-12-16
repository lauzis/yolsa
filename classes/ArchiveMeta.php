<?php

namespace SeoAudit;

/**
 * Category, tag and other listing pages: their title, description, canonical
 * address and social tags.
 *
 * Nothing new is stored for a term. What somebody wrote for one in Yoast — a
 * title, a description — stays in Yoast's option when Yoast is switched off,
 * and is read from there, so it keeps working. Where nothing was written the
 * term's own description is used, and after that the `yolsa_meta_description`
 * filter, where a theme can say something better than nothing.
 */
class ArchiveMeta
{
    /** Where Yoast keeps everything written for a term. */
    const YOAST_TERM_OPTION = 'wpseo_taxonomy_meta';

    /** Hooks the title. The head tags are printed from SeoMeta::renderHead(). */
    public static function init(): void
    {
        add_filter('pre_get_document_title', [self::class, 'filterTitle'], 20);
    }

    /** Whether this request is a listing rather than a single page. */
    public static function applies(): bool
    {
        return is_archive() || is_search() || (is_home() && !is_front_page());
    }

    /**
     * One of Yoast's fields for a term, or ''.
     */
    private static function yoastTermValue(\WP_Term $term, string $key): string
    {
        static $option = null;

        if (null === $option) {
            $option = (array) get_option(self::YOAST_TERM_OPTION, []);
        }

        return trim((string) ($option[$term->taxonomy][$term->term_id][$key] ?? ''));
    }

    /** The title written for a term in Yoast, filled in, or ''. */
    public static function termTitle(\WP_Term $term): string
    {
        $title = self::yoastTermValue($term, 'wpseo_title');

        return '' === $title ? '' : Variables::replace($title, null, $term);
    }

    /** The description written for a term in Yoast, or else the term's own. */
    public static function termDescription(\WP_Term $term): string
    {
        $description = self::yoastTermValue($term, 'wpseo_desc');

        if ('' !== $description) {
            return Variables::replace($description, null, $term);
        }

        return Variables::tidy(wp_strip_all_tags($term->description), '');
    }

    /**
     * A term's written title, whole: it already names the site.
     *
     * @param string $title
     * @return string
     */
    public static function filterTitle($title)
    {
        if (!(is_category() || is_tag() || is_tax()) || !SeoMeta::shouldOutput()) {
            return $title;
        }

        $term = get_queried_object();
        $written = $term instanceof \WP_Term ? self::termTitle($term) : '';

        // Escaped the way WordPress escapes the titles it builds: the <title>
        // tag prints whatever this returns as it is.
        return '' !== $written ? esc_html(convert_chars(wptexturize($written))) : $title;
    }

    /** The listing's description, before the theme's filter. */
    public static function description(): string
    {
        $term = get_queried_object();

        return $term instanceof \WP_Term ? self::termDescription($term) : '';
    }

    /**
     * The address this page of the listing is known by.
     *
     * A page beyond the first is its own address, not the first page's: it
     * lists different posts, and pointing it at page one tells a search engine
     * those posts are not reachable. Query strings are left off — a sorting
     * or tracking parameter does not make a different listing. Search results
     * have none: there is no one address for every query.
     */
    public static function canonical(): string
    {
        if (is_search()) {
            return '';
        }

        $paged = max(1, (int) get_query_var('paged'));
        $term = get_queried_object();

        if ($term instanceof \WP_Term) {
            $base = get_term_link($term);

            if (is_wp_error($base)) {
                return '';
            }

            return $paged > 1 ? user_trailingslashit(trailingslashit($base) . 'page/' . $paged, 'paged') : $base;
        }

        return strtok(get_pagenum_link($paged), '?');
    }

    /**
     * The neighbouring pages of the listing, where there are any.
     *
     * @return array{prev: string, next: string}
     */
    public static function neighbours(): array
    {
        global $wp_query;

        $paged = max(1, (int) get_query_var('paged'));
        $max = (int) ($wp_query->max_num_pages ?? 1);
        $out = ['prev' => '', 'next' => ''];

        if (is_search() || '' === self::canonical()) {
            return $out;
        }

        if ($paged > 1) {
            $out['prev'] = strtok(get_pagenum_link($paged - 1), '?');
        }

        if ($paged < $max) {
            $out['next'] = strtok(get_pagenum_link($paged + 1), '?');
        }

        return $out;
    }

    /**
     * The picture for a listing: the featured image of the first post on it
     * that has one. A listing has no picture of its own, and the first post's
     * is the one a visitor sees at the top.
     *
     * @return array{url:string,width:int,height:int,alt:string}|null
     */
    public static function image(): ?array
    {
        global $wp_query;

        $found = null;

        foreach ((array) ($wp_query->posts ?? []) as $post) {
            $image = $post instanceof \WP_Post ? SeoMeta::getOgImage($post->ID) : null;

            if ($image) {
                $found = $image;
                break;
            }
        }

        /**
         * The picture for a listing, or null for none.
         *
         * The first post's is a guess: on a category it is whatever was
         * published last. A site that keeps a picture per category can give
         * that one instead (SeoMeta::imageFromAttachment() builds the array).
         *
         * @param array|null $found  The first post's picture, or null.
         * @param mixed      $object The queried object (a WP_Term on a category or tag).
         */
        $image = apply_filters('yolsa_archive_image', $found, get_queried_object());

        return is_array($image) && !empty($image['url']) ? $image : null;
    }
}
