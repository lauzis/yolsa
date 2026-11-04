<?php

namespace SeoAudit;

/**
 * Yoast's placeholders, filled in.
 *
 * A title written in Yoast is often a template — "%%title%% %%page%% %%sep%%
 * %%sitename%%" — that Yoast filled in as it printed it. The template stays in
 * the database when Yoast goes, and printed as it is, it reads to a visitor
 * and a search engine as exactly that. So the placeholders a title or a
 * description can sensibly hold are filled in here; any other is dropped
 * rather than shown.
 */
class Variables
{
    /**
     * @param string        $text
     * @param \WP_Post|null $post The post the text belongs to, if any.
     * @param \WP_Term|null $term The term the text belongs to, if any.
     * @return string
     */
    public static function replace(string $text, ?\WP_Post $post = null, ?\WP_Term $term = null): string
    {
        if (false === strpos($text, '%%')) {
            return self::tidy($text, '');
        }

        $paged = max(1, (int) get_query_var('paged'), (int) get_query_var('page'));
        $separator = (string) apply_filters('document_title_separator', '–');
        $category = $post ? Breadcrumbs::category($post->ID) : null;

        $values = [
            '%%sitename%%' => get_bloginfo('name', 'display'),
            '%%sitedesc%%' => get_bloginfo('description', 'display'),
            '%%sep%%'      => $separator,
            /* translators: %s: page number. */
            '%%page%%'     => $paged > 1 ? sprintf(__('Page %s', 'yolsa'), $paged) : '',
        ];

        if ($post) {
            $values += [
                '%%title%%'            => get_the_title($post),
                '%%excerpt%%'          => wp_strip_all_tags((string) $post->post_excerpt),
                '%%category%%'         => $category ? $category->name : '',
                '%%primary_category%%' => $category ? $category->name : '',
            ];
        }

        if ($term) {
            $values += [
                '%%term_title%%'       => $term->name,
                '%%category%%'         => $term->name,
                '%%tag%%'              => $term->name,
                '%%term_description%%' => wp_strip_all_tags($term->description),
            ];
        }

        $text = strtr($text, $values);
        $text = (string) preg_replace('/%%[a-z_0-9]+%%/', '', $text);

        return self::tidy($text, $separator);
    }

    /**
     * Single spaces, and no separator left hanging at either end — an empty
     * %%page%% leaves two spaces, a missing value a separator with nothing
     * after it.
     *
     * Not trim(): it would take the separator apart byte by byte. It is one
     * character but three bytes, two of them shared with other dashes.
     */
    public static function tidy(string $text, string $separator): string
    {
        $text = (string) preg_replace('/\s+/u', ' ', $text);

        if ('' !== $separator) {
            // A dash typed before %%sep%% ("Body parts - %%page%% %%sep%%"),
            // or two %%sep%% with an empty %%page%% between: one separator,
            // as Yoast printed it.
            $dash = '(?:[-–—|]|' . preg_quote($separator, '/') . ')';
            $text = (string) preg_replace('/ ' . $dash . '(?: ' . $dash . ')+ /u', ' ' . $separator . ' ', $text);
        }

        $edge = '[\s' . ('' === $separator ? '' : preg_quote($separator, '/')) . ']+';

        return (string) preg_replace('/^' . $edge . '|' . $edge . '$/u', '', $text);
    }
}
