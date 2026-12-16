<?php

namespace SeoAudit;

class SeoMeta
{
    const META_DESCRIPTION = '_yolsa_meta_description';
    const META_TITLE       = '_yolsa_meta_title';
    const OG_TITLE         = '_yolsa_og_title';
    const OG_DESCRIPTION   = '_yolsa_og_description';

    /** Yoast's equivalents, read as a fallback so older values keep working. */
    const ROBOTS_INDEX = '_yolsa_robots_index';
    const OG_TYPE      = '_yolsa_og_type';

    // Copies of the rest of Yoast's per-post fields, filled by the Yoast backup
    // page. Nothing renders them yet; they are kept so the values survive Yoast
    // being removed.
    const FOCUS_KEYWORD       = '_yolsa_focus_keyword';
    const CANONICAL           = '_yolsa_canonical';
    const ROBOTS_NOINDEX      = '_yolsa_meta_robots_noindex';
    const ROBOTS_NOFOLLOW     = '_yolsa_meta_robots_nofollow';
    const ROBOTS_ADV          = '_yolsa_meta_robots_adv';
    const BREADCRUMB_TITLE    = '_yolsa_bctitle';
    const OG_IMAGE            = '_yolsa_og_image';
    const OG_IMAGE_ID         = '_yolsa_og_image_id';
    const TWITTER_TITLE       = '_yolsa_twitter_title';
    const TWITTER_DESCRIPTION = '_yolsa_twitter_description';
    const TWITTER_IMAGE       = '_yolsa_twitter_image';
    const TWITTER_IMAGE_ID    = '_yolsa_twitter_image_id';
    const IS_CORNERSTONE      = '_yolsa_is_cornerstone';
    const SCHEMA_PAGE_TYPE    = '_yolsa_schema_page_type';
    const SCHEMA_ARTICLE_TYPE = '_yolsa_schema_article_type';

    const YOAST_META_DESCRIPTION = '_yoast_wpseo_metadesc';
    const YOAST_META_TITLE       = '_yoast_wpseo_title';
    const YOAST_OG_TITLE         = '_yoast_wpseo_opengraph-title';
    const YOAST_OG_DESCRIPTION   = '_yoast_wpseo_opengraph-description';

    // Yoast's own three states, stored as strings: 1 hides the post, 2 shows it
    // explicitly, absent or 0 means "whatever the site says".
    const YOAST_NOINDEX = '_yoast_wpseo_meta-robots-noindex';

    /**
     * Plugins that emit their own title and description tags.
     *
     * YoLSA stays out of the head whenever one of these is active, because two
     * plugins each writing a meta description is worse than neither doing it.
     */
    const SEO_PLUGINS = [
        'wordpress-seo/wp-seo.php',                 // Yoast
        'wordpress-seo-premium/wp-seo-premium.php',
        'seo-by-rank-math/rank-math.php',
        'wp-seopress/seopress.php',
        'all-in-one-seo-pack/all_in_one_seo_pack.php',
        'autodescription/autodescription.php',      // The SEO Framework
        'slim-seo/slim-seo.php',
    ];

    public static function isYoastActive(): bool
    {
        if (!function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        return is_plugin_active('wordpress-seo/wp-seo.php');
    }

    /**
     * Every Yoast per-post key, paired with the YoLSA key it is backed up to.
     *
     * The keyphrases are not here: they become the post's local keyword list,
     * which is a Carbon Fields complex field rather than a single string.
     *
     * @return array<string, string> Yoast key => YoLSA key.
     */
    public static function getYoastFieldMap(): array
    {
        return [
            self::YOAST_META_TITLE                 => self::META_TITLE,
            self::YOAST_META_DESCRIPTION           => self::META_DESCRIPTION,
            self::YOAST_OG_TITLE                   => self::OG_TITLE,
            self::YOAST_OG_DESCRIPTION             => self::OG_DESCRIPTION,
            '_yoast_wpseo_focuskw'                 => self::FOCUS_KEYWORD,
            '_yoast_wpseo_canonical'               => self::CANONICAL,
            self::YOAST_NOINDEX                    => self::ROBOTS_NOINDEX,
            '_yoast_wpseo_meta-robots-nofollow'    => self::ROBOTS_NOFOLLOW,
            '_yoast_wpseo_meta-robots-adv'         => self::ROBOTS_ADV,
            '_yoast_wpseo_bctitle'                 => self::BREADCRUMB_TITLE,
            '_yoast_wpseo_opengraph-image'         => self::OG_IMAGE,
            '_yoast_wpseo_opengraph-image-id'      => self::OG_IMAGE_ID,
            '_yoast_wpseo_twitter-title'           => self::TWITTER_TITLE,
            '_yoast_wpseo_twitter-description'     => self::TWITTER_DESCRIPTION,
            '_yoast_wpseo_twitter-image'           => self::TWITTER_IMAGE,
            '_yoast_wpseo_twitter-image-id'        => self::TWITTER_IMAGE_ID,
            '_yoast_wpseo_is_cornerstone'          => self::IS_CORNERSTONE,
            '_yoast_wpseo_schema_page_type'        => self::SCHEMA_PAGE_TYPE,
            '_yoast_wpseo_schema_article_type'     => self::SCHEMA_ARTICLE_TYPE,
        ];
    }

    public static function getMetaDescriptionKey(): string
    {
        return self::isYoastActive() ? '_yoast_wpseo_metadesc' : self::META_DESCRIPTION;
    }

    public static function getMetaTitleKey(): string
    {
        return self::isYoastActive() ? '_yoast_wpseo_title' : self::META_TITLE;
    }

    public static function getOgTitleKey(): string
    {
        return self::isYoastActive() ? '_yoast_wpseo_opengraph-title' : self::OG_TITLE;
    }

    public static function getOgDescriptionKey(): string
    {
        return self::isYoastActive() ? '_yoast_wpseo_opengraph-description' : self::OG_DESCRIPTION;
    }

    /**
     * Reads a value, preferring YoLSA's own key and falling back to Yoast's.
     *
     * The two keys are both in play because which one gets written depends on
     * whether Yoast was active at the time. Anything generated while Yoast was
     * installed sits under its key, and would otherwise vanish the moment Yoast
     * was switched off — so the older value is used when ours is empty.
     */
    private static function read(int $postId, string $own, string $yoast): string
    {
        $value = trim((string) get_post_meta($postId, $own, true));

        if ('' !== $value) {
            return $value;
        }

        return trim((string) get_post_meta($postId, $yoast, true));
    }

    public static function getMetaDescription(int $postId): string
    {
        return self::read($postId, self::META_DESCRIPTION, self::YOAST_META_DESCRIPTION);
    }

    public static function getMetaTitle(int $postId): string
    {
        return self::read($postId, self::META_TITLE, self::YOAST_META_TITLE);
    }

    public static function getOgTitle(int $postId): string
    {
        return self::read($postId, self::OG_TITLE, self::YOAST_OG_TITLE);
    }

    public static function getOgDescription(int $postId): string
    {
        return self::read($postId, self::OG_DESCRIPTION, self::YOAST_OG_DESCRIPTION);
    }

    public static function setMetaDescription(int $postId, string $value): void
    {
        update_post_meta($postId, self::getMetaDescriptionKey(), $value);
    }

    public static function setMetaTitle(int $postId, string $value): void
    {
        update_post_meta($postId, self::getMetaTitleKey(), $value);
    }

    /**
     * Whether another plugin is already emitting title and description tags.
     *
     * Filterable, because this list can only ever be a guess — a theme or a
     * plugin not named here may be handling it perfectly well.
     */
    public static function isHandledElsewhere(): bool
    {
        if (!function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $handled = false;

        foreach (self::SEO_PLUGINS as $plugin) {
            if (is_plugin_active($plugin)) {
                $handled = true;
                break;
            }
        }

        return (bool) apply_filters('yolsa_seo_handled_elsewhere', $handled);
    }

    /** True when YoLSA should emit the tags itself. */
    public static function shouldOutput(): bool
    {
        return (bool) Settings::get('output_meta_tags', true) && !self::isHandledElsewhere();
    }

    /** Hooks the front-end output. */
    public static function init(): void
    {
        add_action('wp_head', [self::class, 'renderHead'], 1);
        add_filter('pre_get_document_title', [self::class, 'filterTitle'], 20);
        add_filter('document_title_parts', [self::class, 'frontPageTitleParts'], 20);
        add_filter('wp_robots', [self::class, 'filterRobots'], 20);
        add_filter('wp_robots', [self::class, 'robotsAllowances'], 99);
        add_action('wp', [self::class, 'allowSearchResults']);
        add_action('wp', [self::class, 'dropHiddenCanonical']);
        add_filter('document_title', [self::class, 'tidyTitle'], 20);
        ArchiveMeta::init();
        Schema::init();
    }

    /**
     * The description of whatever is being shown: a post's stored one, or a
     * listing's (ArchiveMeta), then `yolsa_meta_description`, where a theme
     * can fill a gap — an excerpt, a sentence about a category.
     *
     * Asked for by the meta tag, the Open Graph tags and the structured data;
     * worked out once.
     */
    public static function currentDescription(): string
    {
        static $description = null;

        if (null !== $description) {
            return $description;
        }

        $stored = '';

        if (is_singular()) {
            $post = get_queried_object();
            $stored = $post instanceof \WP_Post ? Variables::replace(self::getMetaDescription($post->ID), $post) : '';
        } elseif (ArchiveMeta::applies()) {
            $stored = ArchiveMeta::description();
        }

        $filtered = apply_filters('yolsa_meta_description', $stored);
        $description = is_string($filtered) ? Variables::tidy($filtered, '') : $stored;

        return $description;
    }

    /**
     * One space between words in the <title>: a post titled with two
     * ("Minetest  / Minecraft") reached search results with both. Yoast
     * collapsed them.
     *
     * @param string $title
     * @return string
     */
    public static function tidyTitle($title)
    {
        return self::shouldOutput() ? Variables::tidy((string) $title, '') : $title;
    }

    /**
     * No canonical on a post or page that asks not to be indexed: naming the
     * address to index it under says the opposite. WordPress prints one on
     * every post regardless.
     */
    public static function dropHiddenCanonical(): void
    {
        if (is_singular() && self::shouldOutput() && self::isCurrentNoIndex()) {
            remove_action('wp_head', 'rel_canonical');
        }
    }

    /**
     * Lets search results into search engines, when the setting says so.
     *
     * WordPress hides them itself, with its own `wp_robots` callback, so
     * unticking "Hide search results" has to take that callback away rather
     * than merely not adding ours. On `wp`, when the query is known.
     */
    public static function allowSearchResults(): void
    {
        if (is_search() && self::shouldOutput() && !self::isNoIndexSearch()) {
            remove_filter('wp_robots', 'wp_robots_noindex_search');
        }
    }

    /**
     * The Open Graph types worth offering.
     *
     * A short list on purpose. Open Graph defines a great many more, and the
     * interesting ones (product, book, music) only mean anything alongside
     * properties this plugin does not collect — declaring `product` without a
     * price says less than saying nothing.
     *
     * @return array<string, string> Value => label.
     */
    public static function ogTypes(): array
    {
        return [
            'article' => __('Article — a piece of writing with a publication date', 'yolsa'),
            'website' => __('Website — a landing or overview page', 'yolsa'),
            'profile' => __('Profile — a page about a person', 'yolsa'),
            'video.other' => __('Video', 'yolsa'),
        ];
    }

    /**
     * What kind of thing this page is, in Open Graph's vocabulary.
     *
     * A stored choice wins. With nothing stored the post type decides, which
     * keeps every page written before this field existed declaring what it
     * always declared.
     *
     * @param int $postId
     * @return string
     */
    public static function getOgType(int $postId): string
    {
        $stored = trim((string) get_post_meta($postId, self::OG_TYPE, true));

        if ('' !== $stored && isset(self::ogTypes()[$stored])) {
            return $stored;
        }

        return 'post' === get_post_type($postId) ? 'article' : 'website';
    }

    /**
     * The locale to declare, in Open Graph's underscored form.
     *
     * Taken from the request rather than from the post: with a multilingual
     * plugin the same code renders every translation, and the language being
     * read is the answer.
     *
     * @return string
     */
    public static function getOgLocale(): string
    {
        $locale = get_locale();

        // get_locale() already returns lv_LV; a bare "lv" would be a language
        // without a territory, which Open Graph does not accept.
        if (!preg_match('/^[a-z]{2,3}_[A-Z]{2}$/', $locale)) {
            $locale = str_replace('-', '_', $locale);
        }

        return $locale;
    }

    /**
     * The picture a social network should show for this post.
     *
     * The featured image, and nothing else. There is no separate "social image"
     * field on purpose: a second picture to maintain is a second picture to
     * forget, and the featured image is the one an editor has already chosen
     * and can see. A post without one gets no og:image rather than a stand-in,
     * because a wrong picture travels further than a missing one — the SEO box
     * says so where the editor is looking.
     *
     * @param int $postId
     * @return array{url:string,width:int,height:int,alt:string,type:string}|null
     */
    public static function getOgImage(int $postId): ?array
    {
        $image = self::imageFromAttachment((int) get_post_thumbnail_id($postId));

        /**
         * The picture for a post or page, or null for none.
         *
         * For the cases the featured image does not cover and the site knows
         * the right answer: the translation of a front page that has no
         * featured image of its own, for example.
         *
         * @param array|null $image  url, width, height, alt, type; or null.
         * @param int        $postId
         */
        $image = apply_filters('yolsa_og_image', $image, $postId);

        return is_array($image) && !empty($image['url']) ? $image : null;
    }

    /**
     * The Open Graph picture for an attachment, or null when it has none.
     *
     * @param int $attachmentId
     * @return array{url:string,width:int,height:int,alt:string,type:string}|null
     */
    public static function imageFromAttachment(int $attachmentId): ?array
    {
        if ($attachmentId < 1) {
            return null;
        }

        // Full size: the networks downscale, and their minimums (1200px wide
        // for a large card) are above most of the intermediate sizes.
        $image = wp_get_attachment_image_src($attachmentId, 'full');

        if (!$image || empty($image[0])) {
            return null;
        }

        return [
            'url'    => (string) $image[0],
            'width'  => (int) ($image[1] ?? 0),
            'height' => (int) ($image[2] ?? 0),
            'alt'    => trim((string) get_post_meta($attachmentId, '_wp_attachment_image_alt', true)),
            'type'   => (string) get_post_mime_type($attachmentId),
        ];
    }

    /**
     * Post types offered on the Indexing tab.
     *
     * @return array<string, string> Name => label.
     */
    public static function postTypeOptions(): array
    {
        $options = [];

        foreach (get_post_types(['public' => true], 'objects') as $type) {
            // Attachments are on the list like everything else. They used to be
            // excluded in code, which meant the one post type most sites want
            // hidden was the one nobody could see a setting for.
            $options[$type->name] = 'attachment' === $type->name
                ? __('Media pages (attachments)', 'yolsa')
                : ($type->labels->name ?: $type->name);
        }

        return self::keepStoredOptions($options, 'noindex_post_types');
    }

    /**
     * Taxonomies offered on the Indexing tab.
     *
     * @return array<string, string> Name => label.
     */
    public static function taxonomyOptions(): array
    {
        $options = [];

        foreach (get_taxonomies(['public' => true], 'objects') as $taxonomy) {
            $options[$taxonomy->name] = $taxonomy->labels->name ?: $taxonomy->name;
        }

        return self::keepStoredOptions($options, 'noindex_taxonomies');
    }

    /**
     * Adds anything already saved to a list of choices.
     *
     * These lists are built when the fields are declared, on `init` at priority
     * zero, and plugins register their post types and taxonomies on `init` at
     * priority ten. A choice whose type had not registered yet is a choice the
     * field does not recognise — and a multi-value field drops what it does not
     * recognise when it saves. Somebody would hide a taxonomy, save something
     * unrelated later, and find it quietly unhidden.
     *
     * Whatever is stored therefore stays on the list, even when nothing has
     * claimed the name yet.
     *
     * @param array<string, string> $options
     * @param string                $setting
     * @return array<string, string>
     */
    private static function keepStoredOptions(array $options, string $setting): array
    {
        foreach ((array) Indexing::get($setting, []) as $stored) {
            $stored = (string) $stored;

            if ('' !== $stored && !isset($options[$stored])) {
                $options[$stored] = $stored;
            }
        }

        return $options;
    }

    /**
     * Whether a single term asks to be indexed, hidden, or left to its taxonomy.
     *
     * Same three values as a post, stored in term meta under the same name.
     *
     * @param int $termId
     * @return string '', 'index' or 'noindex'.
     */
    public static function termChoice(int $termId): string
    {
        $value = trim((string) get_term_meta($termId, self::ROBOTS_INDEX, true));

        return in_array($value, ['index', 'noindex'], true) ? $value : '';
    }

    /**
     * Whether a term archive should stay out of search results.
     *
     * The term's own choice first, then its taxonomy's. That ordering is what
     * makes a hidden taxonomy workable: hide every tag archive, then put the
     * handful worth having back by hand.
     *
     * @param int    $termId
     * @param string $taxonomy
     * @return bool
     */
    public static function isNoIndexTerm(int $termId, string $taxonomy): bool
    {
        $choice = self::termChoice($termId);

        if ('noindex' === $choice) {
            return true;
        }

        if ('index' === $choice) {
            return false;
        }

        return self::isNoIndexTaxonomy($taxonomy);
    }

    /**
     * Whether the author archives were told to stay out of search results.
     *
     * @return bool
     */
    public static function isNoIndexAuthorArchives(): bool
    {
        return (bool) Indexing::get('noindex_author_archives', false);
    }

    /**
     * Whether the date archives were told to stay out of search results.
     *
     * @return bool
     */
    public static function isNoIndexDateArchives(): bool
    {
        return (bool) Indexing::get('noindex_date_archives', false);
    }

    /**
     * Whether the site's own search results were told to stay out of search engines.
     *
     * @return bool
     */
    public static function isNoIndexSearch(): bool
    {
        return (bool) Indexing::get('noindex_search', false);
    }

    /**
     * Whether a whole post type was told to stay out of search results.
     *
     * @param string $postType
     * @return bool
     */
    public static function isNoIndexPostType(string $postType): bool
    {
        return in_array($postType, (array) Indexing::get('noindex_post_types', []), true);
    }

    /**
     * Whether a taxonomy's archives were told to stay out of search results.
     *
     * @param string $taxonomy
     * @return bool
     */
    public static function isNoIndexTaxonomy(string $taxonomy): bool
    {
        return in_array($taxonomy, (array) Indexing::get('noindex_taxonomies', []), true);
    }

    /**
     * Whether this post asks to be kept out of search results.
     *
     * Three states rather than a checkbox, because a checkbox cannot say the
     * difference between "leave it to the site" and "definitely index this".
     * That difference matters while Yoast's values are still being inherited:
     * unticking a box would otherwise be indistinguishable from never having
     * touched it, and the old Yoast value would win forever.
     *
     * @param int $postId
     * @return bool
     */
    public static function isNoIndex(int $postId): bool
    {
        // Before anything anybody chose: a search engine reaching a protected
        // post sees the password form, not the article. Indexing that means
        // ranking an empty page, and "Always allow" cannot sensibly overrule
        // it — there is nothing behind it to allow.
        $post = get_post($postId);

        if ($post && '' !== (string) $post->post_password) {
            return true;
        }

        $own = trim((string) get_post_meta($postId, self::ROBOTS_INDEX, true));

        if ('noindex' === $own) {
            return true;
        }

        if ('index' === $own) {
            return false;
        }

        if ('1' === trim((string) get_post_meta($postId, self::YOAST_NOINDEX, true))) {
            return true;
        }

        // The blanket rule comes last: a post that says nothing follows its
        // type, and a post that says "always allow" has already returned above.
        return self::isNoIndexPostType((string) get_post_type($postId));
    }

    /**
     * Adds `noindex` for a post that asked for it.
     *
     * Through `wp_robots` rather than printing a tag: WordPress assembles one
     * robots meta from every contributor, so a second printed tag would be a
     * second, contradictory instruction.
     *
     * @param array $robots
     * @return array
     */
    public static function filterRobots($robots)
    {
        if (!self::shouldOutput() || !self::isCurrentNoIndex()) {
            return $robots;
        }

        // wp_robots_no_robots() is the core helper for exactly this, and it
        // also drops the previews a hidden page has no business advertising.
        return wp_robots_no_robots($robots);
    }

    /**
     * Whether the page being shown was told, by any of YoLSA's rules, to stay
     * out of search results.
     */
    public static function isCurrentNoIndex(): bool
    {
        if (is_singular()) {
            $postId = get_queried_object_id();

            return $postId && self::isNoIndex($postId);
        }

        if (is_category() || is_tag() || is_tax()) {
            $term = get_queried_object();

            return $term instanceof \WP_Term && self::isNoIndexTerm((int) $term->term_id, $term->taxonomy);
        }

        if (is_author()) {
            return self::isNoIndexAuthorArchives();
        }

        if (is_date()) {
            return self::isNoIndexDateArchives();
        }

        if (is_search()) {
            return self::isNoIndexSearch();
        }

        // A missing page says so with its status; saying it in the robots tag
        // as well is what Yoast did, and costs nothing.
        return is_404();
    }

    /**
     * On a page search engines may index, says so, and lets them quote it at
     * any length: no limit on the text snippet or a video preview. Without
     * these a search engine picks its own limits.
     *
     * Last in line, and only where nothing — YoLSA, WordPress, a theme — has
     * already said noindex: "index" beside "noindex" is a contradiction a
     * search engine resolves however it likes.
     *
     * @param array $robots
     * @return array
     */
    public static function robotsAllowances($robots)
    {
        if (!self::shouldOutput() || !empty($robots['noindex']) || !empty($robots['none']) || !get_option('blog_public') || is_404()) {
            return $robots;
        }

        return array_merge(['index' => true, 'follow' => true], $robots, [
            'max-snippet'       => '-1',
            'max-video-preview' => '-1',
        ]);
    }

    /**
     * Emits the description, the social tags and, on listings, the canonical
     * address: everything in the head that is not the title, the robots tag
     * or the structured data.
     */
    public static function renderHead(): void
    {
        if (!self::shouldOutput()) {
            return;
        }

        if (is_singular()) {
            self::renderSingularHead();
        } elseif (ArchiveMeta::applies()) {
            self::renderArchiveHead();
        }
    }

    /** A post or a page. WordPress prints its canonical itself. */
    private static function renderSingularHead(): void
    {
        $postId = get_queried_object_id();

        if (!$postId) {
            return;
        }

        $description = self::currentDescription();
        $ogTitle     = Variables::replace(self::getOgTitle($postId) ?: self::getMetaTitle($postId), get_post($postId));
        $ogDesc      = self::getOgDescription($postId) ?: $description;
        $ogImage     = self::getOgImage($postId);

        // Say nothing at all unless there is something to say for this post.
        // Emitting an og:title derived from the post title alone would add a
        // tag the theme very likely already provides, on every page, whether or
        // not YoLSA has ever been used on it.
        if ('' === $description && '' === $ogTitle && '' === $ogDesc && !$ogImage) {
            return;
        }

        // Only worth a title for social once there is something to accompany it.
        if ('' === $ogTitle) {
            $ogTitle = Variables::tidy((string) get_the_title($postId), '');
        }

        $ogType = is_front_page() ? 'website' : self::getOgType($postId);

        echo "\n<!-- YoLSA -->\n";
        self::tag('name', 'description', $description);
        self::tag('property', 'og:title', $ogTitle);

        // Nothing to store for these: the address is the permalink, the type
        // follows the post type, and the language is whatever the request is
        // being served in — which under a multilingual plugin is the language
        // of the translation being read.
        self::tag('property', 'og:url', (string) get_permalink($postId), true);
        self::tag('property', 'og:type', $ogType);
        self::tag('property', 'og:locale', self::getOgLocale());
        self::tag('property', 'og:site_name', get_bloginfo('name', 'display'));
        self::tag('property', 'og:description', $ogDesc);

        if ('article' === $ogType) {
            self::tag('property', 'article:published_time', (string) get_post_time('c', true, $postId));
            self::tag('property', 'article:modified_time', (string) get_post_modified_time('c', true, $postId));
        }

        self::imageTags($ogImage);
        echo "<!-- /YoLSA -->\n";
    }

    /**
     * A category, a tag, search results, any other listing.
     *
     * WordPress prints no canonical here, and none for a page of a listing
     * beyond the first. A hidden listing gets none either: it asks not to be
     * indexed, and naming the address it should be indexed under says the
     * opposite.
     */
    private static function renderArchiveHead(): void
    {
        $description = self::currentDescription();
        $canonical = self::isCurrentNoIndex() ? '' : ArchiveMeta::canonical();
        $neighbours = ArchiveMeta::neighbours();

        echo "\n<!-- YoLSA -->\n";
        self::tag('name', 'description', $description);

        if ('' !== $canonical) {
            printf('<link rel="canonical" href="%s" />' . "\n", esc_url($canonical));
        }

        foreach ($neighbours as $rel => $url) {
            if ('' !== $url) {
                printf('<link rel="%s" href="%s" />' . "\n", esc_attr($rel), esc_url($url));
            }
        }

        $title = html_entity_decode(wp_get_document_title(), ENT_QUOTES, get_bloginfo('charset'));

        self::tag('property', 'og:title', $title);
        self::tag('property', 'og:url', $canonical, true);
        self::tag('property', 'og:type', 'website');
        self::tag('property', 'og:locale', self::getOgLocale());
        self::tag('property', 'og:site_name', get_bloginfo('name', 'display'));
        self::tag('property', 'og:description', $description);
        self::imageTags(ArchiveMeta::image());
        echo "<!-- /YoLSA -->\n";
    }

    /** One meta tag, or nothing for an empty value. */
    private static function tag(string $attribute, string $name, string $content, bool $isUrl = false): void
    {
        if ('' === $content) {
            return;
        }

        printf(
            '<meta %s="%s" content="%s" />' . "\n",
            $attribute,
            esc_attr($name),
            $isUrl ? esc_url($content) : esc_attr($content)
        );
    }

    /**
     * The picture, and the card that shows it: a large one when there is a
     * picture to fill it, the small summary when there is not.
     *
     * @param array{url:string,width:int,height:int,alt:string,type:string}|null $image
     */
    private static function imageTags(?array $image): void
    {
        self::tag('name', 'twitter:card', $image ? 'summary_large_image' : 'summary');

        if (!$image) {
            return;
        }

        self::tag('property', 'og:image', $image['url'], true);

        // Facebook and the rest lay the card out before the image has loaded
        // when they are told the size, and reflow it when they are not.
        if ($image['width'] && $image['height']) {
            self::tag('property', 'og:image:width', (string) $image['width']);
            self::tag('property', 'og:image:height', (string) $image['height']);
        }

        self::tag('property', 'og:image:type', $image['type']);
        self::tag('property', 'og:image:alt', $image['alt']);
    }

    /**
     * Replaces the document title when one has been stored for this post.
     *
     * pre_get_document_title short-circuits WordPress's own assembly, which is
     * what we want: a stored SEO title is a complete title, not a fragment to
     * be joined with the site name.
     *
     * @param string $title
     * @return string
     */
    public static function filterTitle($title)
    {
        if (!is_singular() || !self::shouldOutput()) {
            return $title;
        }

        $postId = get_queried_object_id();

        if (!$postId) {
            return $title;
        }

        $stored = Variables::replace(self::getMetaTitle($postId), get_post($postId));

        // Escaped the way WordPress escapes the titles it builds: the <title>
        // tag prints whatever this returns as it is.
        return '' !== $stored ? esc_html(convert_chars(wptexturize($stored))) : $title;
    }

    /**
     * Titles a static front page like any other page: its own title, then the
     * site name.
     *
     * WordPress gives a front page the site name and the tagline instead,
     * which is a different title from the one Yoast gave the same page, and
     * one that has to be translated as a setting rather than coming with the
     * page's own translation. A title stored for the page still wins: that
     * short-circuits in filterTitle() before WordPress gets here.
     *
     * @param array $parts `title`, `page`, `tagline`, `site`.
     * @return array
     */
    public static function frontPageTitleParts($parts)
    {
        if (!self::shouldOutput() || !is_front_page() || 'page' !== get_option('show_on_front')) {
            return $parts;
        }

        $postId = get_queried_object_id();

        if (!$postId) {
            return $parts;
        }

        $parts['title'] = get_the_title($postId);
        $parts['site'] = get_bloginfo('name', 'display');
        unset($parts['tagline']);

        return $parts;
    }

    /**
     * Who may write these fields through the REST API.
     *
     * All four keys start with an underscore, which makes them protected meta,
     * and WordPress defaults the auth callback of protected meta to
     * __return_false. Registering them for REST without saying who may write
     * them therefore blocks the block editor from saving *any* post: the editor
     * sends every registered meta field back on save, core cannot skip a field
     * that has no stored row yet, and the capability check then refuses it --
     * for administrators too. Whoever may edit the post may edit its SEO text.
     *
     * @param bool   $allowed Whether the user can add the meta. Ignored.
     * @param string $meta_key
     * @param int    $post_id
     * @return bool
     */
    public static function canEditMeta($allowed, $meta_key, $post_id): bool
    {
        return current_user_can('edit_post', $post_id);
    }

    public static function registerFallbackMeta(): void
    {
        $args = [
            'type'          => 'string',
            'single'        => true,
            'show_in_rest'  => true,
            'auth_callback' => [self::class, 'canEditMeta'],
        ];

        $post_types = get_post_types(['public' => true]);
        foreach ($post_types as $post_type) {
            register_post_meta($post_type, self::META_DESCRIPTION, $args);
            register_post_meta($post_type, self::META_TITLE, $args);
            register_post_meta($post_type, self::OG_TITLE, $args);
            register_post_meta($post_type, self::OG_DESCRIPTION, $args);
            register_post_meta($post_type, self::ROBOTS_INDEX, $args);
            register_post_meta($post_type, self::OG_TYPE, $args);

            // The four above are already registered; this adds the rest of the
            // backup keys the same way.
            foreach (self::getYoastFieldMap() as $own) {
                if (!registered_meta_key_exists('post', $own, $post_type)) {
                    register_post_meta($post_type, $own, $args);
                }
            }
        }
    }
}
