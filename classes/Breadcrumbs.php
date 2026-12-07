<?php

namespace SeoAudit;

/**
 * The trail from the home page to the page being read.
 *
 * One trail, two readers: the theme prints it with yolsa_breadcrumb(), and the
 * structured data describes it as a BreadcrumbList, so what a search engine is
 * told is what a visitor sees.
 *
 * The markup is Yoast's — nested spans, `breadcrumb_last` on the current page —
 * so a theme styled for Yoast's breadcrumbs needs no new CSS.
 */
class Breadcrumbs
{
    /**
     * Each step as `url` and `text`; the last one is the page itself.
     *
     * Filtered through `yolsa_breadcrumb_links`, with the same shape Yoast's
     * `wpseo_breadcrumb_links` has, so a theme's filter can serve both.
     *
     * @return array<int, array{url: string, text: string}>
     */
    public static function trail(): array
    {
        static $trail = null;

        if (null !== $trail) {
            return $trail;
        }

        $crumbs = [['url' => Schema::home(), 'text' => __('Home', 'yolsa')]];

        if (is_front_page()) {
            // Home alone: the page is the first step.
        } elseif (is_singular()) {
            $post = get_queried_object();

            if ($post instanceof \WP_Post) {
                $crumbs = array_merge($crumbs, self::postSteps($post));
            }
        } elseif (is_category() || is_tag() || is_tax()) {
            $term = get_queried_object();

            if ($term instanceof \WP_Term) {
                $crumbs = array_merge($crumbs, self::termSteps($term));
            }
        } elseif (is_search()) {
            /* translators: %s: what was searched for. */
            $crumbs[] = ['url' => '', 'text' => sprintf(__('Search results for "%s"', 'yolsa'), get_search_query(false))];
        } elseif (is_404()) {
            $crumbs[] = ['url' => '', 'text' => __('Page not found', 'yolsa')];
        } elseif (is_author() || is_date() || is_post_type_archive()) {
            $crumbs[] = ['url' => '', 'text' => wp_strip_all_tags(get_the_archive_title())];
        } elseif (is_home()) {
            $crumbs[] = ['url' => '', 'text' => get_the_title((int) get_option('page_for_posts'))];
        }

        $trail = (array) apply_filters('yolsa_breadcrumb_links', $crumbs);

        return $trail;
    }

    /**
     * A post: its category path, then itself. A page: its parents, then itself.
     *
     * @return array<int, array{url: string, text: string}>
     */
    private static function postSteps(\WP_Post $post): array
    {
        $steps = [];

        if ('post' === $post->post_type) {
            $category = self::category($post->ID);

            if ($category) {
                $steps = self::termSteps($category);
            }
        } elseif (is_post_type_hierarchical($post->post_type)) {
            foreach (array_reverse(get_post_ancestors($post)) as $ancestor) {
                $steps[] = ['url' => (string) get_permalink($ancestor), 'text' => get_the_title($ancestor)];
            }
        } elseif ($archive = get_post_type_archive_link($post->post_type)) {
            $type = get_post_type_object($post->post_type);
            $steps[] = ['url' => (string) $archive, 'text' => $type ? $type->labels->name : $post->post_type];
        }

        $steps[] = ['url' => (string) get_permalink($post), 'text' => get_the_title($post)];

        return $steps;
    }

    /**
     * A term's parents, then the term. Each with its link: the last step is
     * left unlinked when printed, not here, because the structured data
     * names its address either way.
     *
     * @return array<int, array{url: string, text: string}>
     */
    private static function termSteps(\WP_Term $term): array
    {
        $steps = [];
        $ids = array_reverse(get_ancestors($term->term_id, $term->taxonomy, 'taxonomy'));
        $ids[] = $term->term_id;

        foreach ($ids as $id) {
            $step = get_term($id, $term->taxonomy);
            $url = $step instanceof \WP_Term ? get_term_link($step) : '';

            if ($step instanceof \WP_Term && !is_wp_error($url)) {
                $steps[] = ['url' => (string) $url, 'text' => $step->name];
            }
        }

        return $steps;
    }

    /**
     * The category a post's trail goes through: its deepest, for the longest
     * path. Of several as deep, the primary one chosen in Yoast — its meta
     * stays behind when Yoast goes, and it is the editor's choice.
     */
    public static function category(int $postId): ?\WP_Term
    {
        $primary = (int) get_post_meta($postId, '_yoast_wpseo_primary_category', true);
        $deepest = null;
        $deepestDepth = -1;

        foreach (get_the_category($postId) as $category) {
            $depth = count(get_ancestors($category->term_id, 'category', 'taxonomy'));

            if ($depth > $deepestDepth || ($depth === $deepestDepth && (int) $category->term_id === $primary)) {
                $deepest = $category;
                $deepestDepth = $depth;
            }
        }

        return $deepest;
    }

    /**
     * The trail as HTML: links, separators, the current page unlinked.
     */
    public static function render(): string
    {
        $trail = self::trail();

        if (count($trail) < 2) {
            return '';
        }

        $last = count($trail) - 1;
        $parts = [];

        foreach ($trail as $i => $crumb) {
            $text = esc_html(wp_strip_all_tags((string) $crumb['text']));

            if ($i === $last) {
                $parts[] = '<span class="breadcrumb_last" aria-current="page">' . $text . '</span>';
            } elseif ('' !== (string) $crumb['url']) {
                $parts[] = '<span><a href="' . esc_url($crumb['url']) . '">' . $text . '</a></span>';
            } else {
                $parts[] = '<span>' . $text . '</span>';
            }
        }

        $separator = ' ' . esc_html((string) apply_filters('yolsa_breadcrumb_separator', '»')) . ' ';

        return '<span>' . implode($separator, $parts) . '</span>';
    }
}
