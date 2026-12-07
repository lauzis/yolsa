<?php

namespace SeoAudit;

use Lauzis\WpPackages\I18n\Language;

/**
 * Structured data: one JSON-LD graph per page, saying what the site is, what
 * this page is, and how it is reached.
 *
 *   WebSite + Organization   who publishes it, on every page
 *   WebPage                  or CollectionPage for a listing, SearchResultsPage
 *                            for a search
 *   ImageObject              the page's picture, where it has one
 *   Article                  a post
 *   BreadcrumbList           the trail Breadcrumbs prints
 *
 * The nodes refer to each other by `@id`, and the ids are the ones Yoast used
 * (`/#website`, `/#organization`, `<url>#article`, `<url>#breadcrumb`), so
 * anything else on the page that points at them — a theme's ItemList naming
 * the articles a listing shows — keeps pointing at something.
 *
 * Two filters: `yolsa_schema_article` for the Article of one post, and
 * `yolsa_schema_graph` for the whole graph.
 */
class Schema
{
    /** Hooks the output. */
    public static function init(): void
    {
        add_action('wp_head', [self::class, 'render'], 2);
    }

    /** Prints the graph. */
    public static function render(): void
    {
        if (!SeoMeta::shouldOutput() || is_404()) {
            return;
        }

        $graph = (array) apply_filters('yolsa_schema_graph', self::graph());

        if (!$graph) {
            return;
        }

        printf(
            "<script type=\"application/ld+json\" class=\"yolsa-schema-graph\">%s</script>\n",
            wp_json_encode(['@context' => 'https://schema.org', '@graph' => array_values($graph)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
    }

    /**
     * The home page in the language being viewed ("/en/" on an English page):
     * the site and organization nodes, the search box and the breadcrumbs'
     * first step. WPML put the prefix into home_url(); Polylang does not.
     */
    public static function home(): string
    {
        return Language::home_url(Language::current());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function graph(): array
    {
        $home = self::home();
        $url = self::pageUrl();
        $language = get_bloginfo('language');
        $graph = [self::organization($home), self::website($home, $language)];

        if ('' === $url) {
            return $graph;
        }

        $page = [
            '@type'      => self::pageType(),
            '@id'        => $url,
            'url'        => $url,
            'name'       => self::text(wp_get_document_title()),
            'isPartOf'   => ['@id' => $home . '#website'],
            'inLanguage' => $language,
        ];

        $description = SeoMeta::currentDescription();
        if ('' !== $description) {
            $page['description'] = $description;
        }

        $image = is_singular() ? SeoMeta::getOgImage((int) get_queried_object_id()) : ArchiveMeta::image();
        if ($image) {
            $page['primaryImageOfPage'] = ['@id' => $url . '#primaryimage'];
            $page['image'] = ['@id' => $url . '#primaryimage'];
            $graph[] = self::imageObject($url . '#primaryimage', $image, $language);
        }

        if (is_singular()) {
            $post = get_queried_object();
            $page['datePublished'] = get_post_time('c', true, $post);
            $page['dateModified'] = get_post_modified_time('c', true, $post);
        }

        $trail = Breadcrumbs::trail();
        if ($trail) {
            $page['breadcrumb'] = ['@id' => $url . '#breadcrumb'];
            $graph[] = self::breadcrumbList($url . '#breadcrumb', $trail);
        }

        $graph[] = $page;

        if (is_singular('post')) {
            $graph[] = self::article((int) get_queried_object_id(), $url, $home, $language, (bool) $image);
        }

        return $graph;
    }

    /**
     * The address the graph describes: the permalink, a listing's canonical,
     * or for a search the address searched.
     */
    private static function pageUrl(): string
    {
        if (is_singular()) {
            return (string) get_permalink(get_queried_object_id());
        }

        if (is_search()) {
            return get_search_link(get_search_query(false));
        }

        if (ArchiveMeta::applies()) {
            return ArchiveMeta::canonical();
        }

        return is_front_page() ? self::home() : '';
    }

    private static function pageType(): string
    {
        if (is_search()) {
            return 'SearchResultsPage';
        }

        return ArchiveMeta::applies() ? 'CollectionPage' : 'WebPage';
    }

    /**
     * Who publishes the site. Its logo is the theme's custom logo; a site
     * without one gets Yoast's company logo, if that was set, and otherwise
     * none.
     */
    private static function organization(string $home): array
    {
        $yoast = (array) get_option('wpseo_titles', []);
        $node = [
            '@type' => 'Organization',
            '@id'   => $home . '#organization',
            'name'  => trim((string) ($yoast['company_name'] ?? '')) ?: get_bloginfo('name', 'display'),
            'url'   => $home,
        ];

        $logoId = (int) get_theme_mod('custom_logo');
        $logo = $logoId ? wp_get_attachment_image_src($logoId, 'full') : false;

        if ($logo) {
            $node['logo'] = [
                '@type'      => 'ImageObject',
                '@id'        => $home . '#/schema/logo/image/',
                'url'        => $logo[0],
                'contentUrl' => $logo[0],
                'width'      => (int) $logo[1],
                'height'     => (int) $logo[2],
                'caption'    => $node['name'],
            ];
        } elseif (!empty($yoast['company_logo'])) {
            $node['logo'] = ['@type' => 'ImageObject', 'url' => (string) $yoast['company_logo']];
        }

        if (isset($node['logo'])) {
            $node['image'] = ['@id' => $node['logo']['@id'] ?? $node['logo']['url']];
        }

        return $node;
    }

    /** The site, with the search box a search engine may offer for it. */
    private static function website(string $home, string $language): array
    {
        $node = [
            '@type'      => 'WebSite',
            '@id'        => $home . '#website',
            'url'        => $home,
            'name'       => get_bloginfo('name', 'display'),
            'publisher'  => ['@id' => $home . '#organization'],
            'inLanguage' => $language,
            'potentialAction' => [
                '@type'       => 'SearchAction',
                'target'      => [
                    '@type'       => 'EntryPoint',
                    'urlTemplate' => add_query_arg('s', '{search_term_string}', $home),
                ],
                'query-input' => 'required name=search_term_string',
            ],
        ];

        $tagline = get_bloginfo('description', 'display');
        if ('' !== $tagline) {
            $node['description'] = $tagline;
        }

        return $node;
    }

    /**
     * @param array{url:string,width:int,height:int,alt:string,type:string} $image
     */
    private static function imageObject(string $id, array $image, string $language): array
    {
        $node = [
            '@type'      => 'ImageObject',
            '@id'        => $id,
            'url'        => $image['url'],
            'contentUrl' => $image['url'],
            'inLanguage' => $language,
        ];

        if ($image['width'] && $image['height']) {
            $node['width'] = $image['width'];
            $node['height'] = $image['height'];
        }

        if ('' !== $image['alt']) {
            $node['caption'] = $image['alt'];
        }

        return $node;
    }

    /**
     * Each step with its position; the last, the page itself, without a
     * link, as search engines expect.
     *
     * @param array<int, array{url: string, text: string}> $trail
     */
    private static function breadcrumbList(string $id, array $trail): array
    {
        $items = [];
        $last = count($trail) - 1;

        foreach (array_values($trail) as $i => $crumb) {
            $item = [
                '@type'    => 'ListItem',
                'position' => $i + 1,
                'name'     => self::text((string) $crumb['text']),
            ];

            if ($i !== $last && '' !== (string) $crumb['url']) {
                $item['item'] = (string) $crumb['url'];
            }

            $items[] = $item;
        }

        return ['@type' => 'BreadcrumbList', '@id' => $id, 'itemListElement' => $items];
    }

    /**
     * A post, as an article.
     *
     * The author is named but not linked: the author archive is the page most
     * sites hide, and linking a hidden page from every article undoes that.
     * The publisher is the site's organization.
     */
    private static function article(int $postId, string $url, string $home, string $language, bool $hasImage): array
    {
        $post = get_post($postId);
        $node = [
            '@type'            => 'Article',
            '@id'              => $url . '#article',
            'isPartOf'         => ['@id' => $url],
            'mainEntityOfPage' => ['@id' => $url],
            'headline'         => mb_substr(self::text(get_the_title($postId)), 0, 110),
            'datePublished'    => get_post_time('c', true, $post),
            'dateModified'     => get_post_modified_time('c', true, $post),
            'publisher'        => ['@id' => $home . '#organization'],
            'inLanguage'       => $language,
        ];

        $author = $post ? get_the_author_meta('display_name', (int) $post->post_author) : '';
        if ('' !== $author) {
            $node['author'] = ['@type' => 'Person', 'name' => $author];
        }

        if ($hasImage) {
            $node['image'] = ['@id' => $url . '#primaryimage'];
            $node['thumbnailUrl'] = (string) get_the_post_thumbnail_url($postId, 'full');
        }

        $sections = wp_list_pluck(get_the_category($postId), 'name');
        if ($sections) {
            $node['articleSection'] = array_values($sections);
        }

        return (array) apply_filters('yolsa_schema_article', $node, $postId);
    }

    /** Text as a reader sees it: no tags, no entities. */
    private static function text(string $text): string
    {
        return trim(html_entity_decode(wp_strip_all_tags($text), ENT_QUOTES, get_bloginfo('charset')));
    }
}
