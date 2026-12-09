<?php

namespace SeoAudit;

use Lauzis\WpPackages\I18n\Language;

/**
 * The XML sitemap.
 *
 * Built on WordPress' own sitemap provider rather than a second implementation
 * of one. Core has paginated, cached-by-the-browser sitemaps since 5.5; what it
 * does not have is any idea which pages this site wants hidden. That is the
 * part worth writing, and it is three filters.
 *
 * Every SEO plugin switches core's sitemaps off so its own can serve
 * `/sitemap_index.xml`. YoLSA does the opposite: while another plugin owns SEO
 * it keeps out of the way entirely, and when it owns SEO it puts core's back.
 */
class Sitemap
{
    /** How long the list of hidden posts is trusted for. */
    const CACHE_TTL = DAY_IN_SECONDS;

    /** Transient holding the hidden ids for one post type. */
    const CACHE_PREFIX = 'yolsa_sitemap_hidden_';

    /** Transient holding one assembled, all-languages url list. */
    const URLS_PREFIX = 'yolsa_sitemap_urls_';

    /** The daily rebuild. */
    const CRON_HOOK = 'yolsa_sitemap_rebuild';

    /** WordPress' own name for the index, and the one used when none is set. */
    const DEFAULT_INDEX = 'wp-sitemap.xml';

    /** The index name the rewrite rules were last flushed for. */
    const RULES_OPTION = 'yolsa_sitemap_rules';

    /** Hooks the sitemap. */
    public static function init(): void
    {
        add_filter('wp_sitemaps_enabled', [self::class, 'enabled'], 20);
        add_filter('wp_sitemaps_post_types', [self::class, 'filterPostTypes'], 20);
        add_filter('wp_sitemaps_taxonomies', [self::class, 'filterTaxonomies'], 20);

        // Hidden author archives should not be advertised either — a sitemap
        // inviting a crawler to a page whose own robots tag turns it away is
        // the site arguing with itself.
        add_filter('wp_sitemaps_add_provider', [self::class, 'filterProviders'], 20, 2);
        add_filter('wp_sitemaps_posts_query_args', [self::class, 'excludeHiddenPosts'], 20, 2);

        // Multilingual sites: core builds one sitemap in one language, and
        // WordPress has no language-prefixed sitemap route — /en/wp-sitemap.xml
        // is a 404. Left alone, three languages out of four would have no
        // sitemap at all, so the lists are assembled across every language and
        // paginated here instead. The `_pre_` filters: they replace core's own
        // one-language list (core has no plain `..._url_list` filter, which is
        // what this hooked until 1.18.1, so the lists were built and unused).
        add_filter('wp_sitemaps_posts_pre_url_list', [self::class, 'postUrlList'], 20, 3);
        add_filter('wp_sitemaps_posts_pre_max_num_pages', [self::class, 'postMaxPages'], 20, 2);
        add_filter('wp_sitemaps_taxonomies_pre_url_list', [self::class, 'taxonomyUrlList'], 20, 3);
        add_filter('wp_sitemaps_taxonomies_pre_max_num_pages', [self::class, 'taxonomyMaxPages'], 20, 2);

        // A post that has just been hidden should leave the sitemap now, not
        // tomorrow — and one just published should appear.
        add_action('save_post', [self::class, 'flush']);
        add_action('deleted_post', [self::class, 'flush']);
        add_action('edited_term', [self::class, 'flush']);
        add_action('delete_term', [self::class, 'flush']);
        add_action('carbon_fields_theme_options_container_saved', [self::class, 'flushAfterSettingsSaved']);

        // The daily pass is the backstop rather than the mechanism: it catches
        // what changes a sitemap without anybody saving a post — a scheduled
        // publication going live, a bulk delete, an import.
        add_action(self::CRON_HOOK, [self::class, 'rebuild']);
        add_action('init', [self::class, 'scheduleRebuild']);

        // A sitemap under another name: the same core sitemaps, reached by a
        // second set of rewrite rules, linked to under the new names, and the
        // old index sent on to the new one.
        add_action('init', [self::class, 'addRewrites'], 11);
        add_filter('wp_sitemaps_index_entry', [self::class, 'renameEntry'], 20);
        add_filter('robots_txt', [self::class, 'renameInRobots'], 1);
        add_filter('redirect_canonical', [self::class, 'renameRedirect'], 20);
        add_action('template_redirect', [self::class, 'redirectOldNames'], 0);
    }

    /**
     * The file name of the sitemap index, as set on the Indexing page.
     *
     * Anything that is not a plain file name ending in .xml falls back to
     * WordPress' own: a rewrite rule built from a slash or a space would match
     * something nobody meant.
     */
    public static function indexName(): string
    {
        $name = trim((string) Indexing::get('sitemap_index_name', self::DEFAULT_INDEX));

        return preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*\.xml$/', $name) ? $name : self::DEFAULT_INDEX;
    }

    /**
     * What the sections are named after: the index without `.xml`, and
     * without an `_index` or `-index` ending, so sitemap_index.xml lists
     * sitemap-posts-post-1.xml rather than sitemap_index-posts-post-1.xml.
     */
    public static function sectionPrefix(): string
    {
        return preg_replace('/[_-]index$/', '', substr(self::indexName(), 0, -4)) ?: 'wp-sitemap';
    }

    /** Whether the sitemap goes by a name of its own, and YoLSA serves it. */
    private static function isRenamed(): bool
    {
        return self::DEFAULT_INDEX !== self::indexName() && !SeoMeta::isHandledElsewhere();
    }

    /**
     * The rules for the new names, pointing at core's own query variables.
     *
     * Rewrite rules are stored, so a changed name means a flush. That is
     * checked here rather than when the setting is saved: a deploy, a restored
     * database or a setting changed in code all end up with the right rules
     * on the next request, and the check is one autoloaded option.
     */
    public static function addRewrites(): void
    {
        $wanted = self::isRenamed() ? self::indexName() : '';

        if ($wanted) {
            $prefix = preg_quote(self::sectionPrefix(), '/');
            add_rewrite_rule('^' . preg_quote($wanted, '/') . '$', 'index.php?sitemap=index', 'top');
            add_rewrite_rule('^' . $prefix . '-([a-z]+?)-([a-z\d_-]+?)-(\d+?)\.xml$', 'index.php?sitemap=$matches[1]&sitemap-subtype=$matches[2]&paged=$matches[3]', 'top');
            add_rewrite_rule('^' . $prefix . '-([a-z]+?)-(\d+?)\.xml$', 'index.php?sitemap=$matches[1]&paged=$matches[2]', 'top');
        }

        if (get_option(self::RULES_OPTION, '') !== $wanted) {
            update_option(self::RULES_OPTION, $wanted, true);
            flush_rewrite_rules(false);
        }
    }

    /**
     * A core sitemap URL under the new names: wp-sitemap.xml becomes the
     * index name, wp-sitemap-posts-post-1.xml the prefix's section.
     */
    private static function renameUrl(string $url): string
    {
        $url = preg_replace('#/' . preg_quote(self::DEFAULT_INDEX, '#') . '$#', '/' . self::indexName(), $url);

        return preg_replace('#/wp-sitemap-([^/]+\.xml)$#', '/' . self::sectionPrefix() . '-$1', $url);
    }

    /**
     * Links each section in the index under its new name.
     *
     * @param array $entry `loc` and maybe `lastmod`.
     * @return array
     */
    public static function renameEntry($entry)
    {
        if (self::isRenamed() && !empty($entry['loc'])) {
            $entry['loc'] = self::renameUrl((string) $entry['loc']);
        }

        return $entry;
    }

    /**
     * Sends the old names on to the new ones, for whatever still holds them:
     * a search console, another site's link. Core's canonical redirect does
     * not, because to core the old name is already the right one.
     */
    public static function redirectOldNames(): void
    {
        $path = (string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);

        // A language-prefixed sitemap, as Polylang used to list them: one
        // sitemap holds every language now, so send it there.
        if (!SeoMeta::isHandledElsewhere() && Language::is_multilingual()) {
            $unprefixed = self::unprefixedSitemapPath($path, (array) Language::available(), self::indexName(), self::sectionPrefix());

            if (null !== $unprefixed) {
                $home = wp_parse_url(home_url('/'));
                $target = self::isRenamed() ? self::renameUrl($unprefixed) : $unprefixed;
                wp_safe_redirect($home['scheme'] . '://' . $home['host'] . (isset($home['port']) ? ':' . $home['port'] : '') . $target, 301);
                exit;
            }
        }

        if (!self::isRenamed() || !get_query_var('sitemap')) {
            return;
        }

        $renamed = self::renameUrl($path);

        if ($renamed !== $path) {
            // The path already carries any language prefix; home_url() would
            // add it a second time.
            $home = wp_parse_url(home_url('/'));
            wp_safe_redirect($home['scheme'] . '://' . $home['host'] . (isset($home['port']) ? ':' . $home['port'] : '') . $renamed, 301);
            exit;
        }
    }

    /**
     * Core's canonical redirect sends every sitemap request to the address
     * core would have given it — the new names included, back to the old.
     * Renamed, the redirect goes to the new name instead, which for a request
     * already there means no redirect at all.
     *
     * @param string|false $redirect
     * @return string|false
     */
    public static function renameRedirect($redirect)
    {
        if (!$redirect || !self::isRenamed() || !get_query_var('sitemap')) {
            return $redirect;
        }

        return self::renameUrl((string) $redirect);
    }

    /**
     * Points robots.txt at the new name. Core adds its line at priority 0.
     *
     * @param string $output
     * @return string
     */
    public static function renameInRobots($output)
    {
        if (!self::isRenamed()) {
            return $output;
        }

        return str_replace(home_url('/' . self::DEFAULT_INDEX), home_url('/' . self::indexName()), (string) $output);
    }

    /** Books the daily rebuild if it is not booked already. */
    public static function scheduleRebuild(): void
    {
        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK);
        }
    }

    /** Called on deactivation, so nothing is left booked. */
    public static function unscheduleRebuild(): void
    {
        $next = wp_next_scheduled(self::CRON_HOOK);

        if ($next) {
            wp_unschedule_event($next, self::CRON_HOOK);
        }
    }

    /** Throws the cached lists away. */
    public static function flush(): void
    {
        foreach (array_keys(get_post_types(['public' => true])) as $postType) {
            delete_transient(self::CACHE_PREFIX . $postType);
            delete_transient(self::URLS_PREFIX . 'post_' . $postType);
        }

        foreach (array_keys(get_taxonomies(['public' => true])) as $taxonomy) {
            delete_transient(self::URLS_PREFIX . 'tax_' . $taxonomy);
        }
    }

    /**
     * The same, but said out loud.
     *
     * Hooked to the settings save rather than `flush()` itself, because
     * `save_post` fires on every keystroke of an autosave and a log line per
     * keystroke is a log nobody reads. Changing what the whole site hides is
     * worth a line; editing one post is not.
     */
    public static function flushAfterSettingsSaved(): void
    {
        self::flush();

        Logs::add('sitemap', 'Cleared the hidden-post cache after a settings save.', [
            'post_types' => implode(', ', (array) Indexing::get('noindex_post_types', [])) ?: 'none hidden',
            'taxonomies' => implode(', ', (array) Indexing::get('noindex_taxonomies', [])) ?: 'none hidden',
        ]);
    }

    /** Throws the lists away and builds them again, so no visitor waits for it. */
    public static function rebuild(): void
    {
        $started = microtime(true);

        self::flush();

        $counts = [];

        foreach (array_keys(get_post_types(['public' => true])) as $postType) {
            $counts[$postType] = count(self::hiddenPostIds($postType));
            self::postUrls($postType);
        }

        foreach (array_keys(get_taxonomies(['public' => true])) as $taxonomy) {
            self::taxonomyUrls($taxonomy);
        }

        $parts = [];

        foreach ($counts as $postType => $count) {
            $parts[] = $postType . ': ' . $count;
        }

        Logs::add('sitemap', 'Rebuilt the hidden-post cache.', [
            'hidden'   => implode(', ', $parts),
            'total'    => array_sum($counts),
            'duration' => round((microtime(true) - $started) * 1000) . 'ms',
            'trigger'  => wp_doing_cron() ? 'daily schedule' : 'called directly',
        ]);
    }

    /**
     * The languages to walk, or a single unnamed one on a monolingual site.
     *
     * @return array<int, string|null>
     */
    public static function languages(): array
    {
        // WPML, Polylang or neither: asked of the shared Language class.
        if (!Language::is_multilingual()) {
            return [null];
        }

        return Language::available();
    }

    /**
     * Runs a callback once per language, with that language active, and gives
     * it the language so its queries can name it: Polylang does not narrow a
     * query to the switched language outside a front-end request, WPML does.
     */
    private static function eachLanguage(callable $callback): array
    {
        $collected = [];

        foreach (self::languages() as $language) {
            $switched = null !== $language && Language::switch_to($language);

            try {
                $collected[] = $callback($language);
            } finally {
                if ($switched) {
                    Language::restore();
                }
            }
        }

        return array_merge(...$collected);
    }

    /**
     * Every URL for one post type, in every language.
     *
     * The permalink has to be taken while its own language is active: asked in
     * the wrong one, WordPress returns the address without the language prefix,
     * which is a URL that belongs to a different post.
     *
     * Deduplicated on the way out. An untranslated post answers with the
     * default language's URL in every language, which is how Yoast's sitemap on
     * this site ends up listing 420 entries for 161 distinct addresses.
     *
     * @param string $postType
     * @return array<int, array{loc:string,lastmod:string}>
     */
    public static function postUrls(string $postType): array
    {
        $key = self::URLS_PREFIX . 'post_' . $postType;
        $cached = get_transient($key);

        if (is_array($cached)) {
            return $cached;
        }

        $started = microtime(true);
        $hidden = self::hiddenPostIds($postType);
        $typeHidden = SeoMeta::isNoIndexPostType($postType);

        $entries = self::eachLanguage(function (?string $language) use ($postType, $hidden, $typeHidden) {
            // Core's own arguments, filter included, so anything else hooking
            // wp_sitemaps_posts_query_args still applies — this query stands in
            // for core's, it does not get to ignore what core promised.
            $args = apply_filters(
                'wp_sitemaps_posts_query_args',
                [
                    'orderby'                => 'ID',
                    'order'                  => 'ASC',
                    'post_type'              => $postType,
                    'post_status'            => ['publish'],
                    'no_found_rows'          => true,
                    'update_post_term_cache' => false,
                    'update_post_meta_cache' => false,
                    'ignore_sticky_posts'    => true,
                    // Neither core nor this plugin should advertise a page that
                    // answers with a password form.
                    'has_password'           => false,
                    'posts_per_page'         => 5000,
                    'fields'                 => 'ids',
                ],
                $postType
            );

            if ($typeHidden) {
                // The whole type is hidden, so the sitemap carries only what
                // was put back by hand — the reverse of the usual exclusion.
                $args['meta_query'] = [
                    [
                        'key'   => SeoMeta::ROBOTS_INDEX,
                        'value' => 'index',
                    ],
                ];
            } else {
                $args['post__not_in'] = array_values(array_unique(array_merge(
                    isset($args['post__not_in']) ? (array) $args['post__not_in'] : [],
                    $hidden
                )));
            }

            if (null !== $language) {
                $args['lang'] = $language;
            }

            $query = new \WP_Query($args);

            $found = [];

            foreach ($query->posts as $id) {
                $found[] = [
                    'loc'     => (string) get_permalink($id),
                    'lastmod' => (string) get_post_modified_time('c', true, $id),
                ];
            }

            return $found;
        });

        $unique = [];

        foreach ($entries as $entry) {
            if ('' !== $entry['loc']) {
                $unique[$entry['loc']] = $entry;
            }
        }

        $list = array_values($unique);

        set_transient($key, $list, self::CACHE_TTL);

        Logs::add('sitemap', 'Assembled the url list.', [
            'post_type' => $postType,
            'urls'      => count($list),
            'languages' => count(self::languages()),
            'duplicates_dropped' => count($entries) - count($list),
            'duration'  => round((microtime(true) - $started) * 1000) . 'ms',
        ]);

        return $list;
    }

    /**
     * Every term archive for one taxonomy, in every language.
     *
     * @param string $taxonomy
     * @return array<int, array{loc:string}>
     */
    public static function taxonomyUrls(string $taxonomy): array
    {
        $key = self::URLS_PREFIX . 'tax_' . $taxonomy;
        $cached = get_transient($key);

        if (is_array($cached)) {
            return $cached;
        }

        $entries = self::eachLanguage(function (?string $language) use ($taxonomy) {
            $args = [
                'taxonomy'   => $taxonomy,
                'hide_empty' => true,
            ];

            if (null !== $language) {
                $args['lang'] = $language;
            }

            $terms = get_terms($args);

            $found = [];

            if (is_array($terms)) {
                foreach ($terms as $term) {
                    // One rule for both directions: a hidden taxonomy lists the
                    // terms put back by hand, a visible one lists all but the
                    // terms taken out.
                    if (SeoMeta::isNoIndexTerm((int) $term->term_id, $taxonomy)) {
                        continue;
                    }

                    $link = get_term_link($term);

                    if (!is_wp_error($link)) {
                        $found[] = ['loc' => (string) $link];
                    }
                }
            }

            return $found;
        });

        $unique = [];

        foreach ($entries as $entry) {
            if ('' !== $entry['loc']) {
                $unique[$entry['loc']] = $entry;
            }
        }

        $list = array_values($unique);

        set_transient($key, $list, self::CACHE_TTL);

        return $list;
    }

    /**
     * Hands core the page it asked for, out of the assembled list.
     *
     * @param array  $urlList
     * @param string $postType
     * @param int    $pageNum
     * @return array
     */
    public static function postUrlList($urlList, $postType, $pageNum)
    {
        $all = self::postUrls((string) $postType);
        $perPage = wp_sitemaps_get_max_urls('post');

        return array_slice($all, ((int) $pageNum - 1) * $perPage, $perPage);
    }

    /**
     * @param int|null $pre
     * @param string   $postType
     * @return int
     */
    public static function postMaxPages($pre, $postType)
    {
        $perPage = wp_sitemaps_get_max_urls('post');

        return max(1, (int) ceil(count(self::postUrls((string) $postType)) / $perPage));
    }

    /**
     * @param array  $urlList
     * @param string $taxonomy
     * @param int    $pageNum
     * @return array
     */
    public static function taxonomyUrlList($urlList, $taxonomy, $pageNum)
    {
        $all = self::taxonomyUrls((string) $taxonomy);
        $perPage = wp_sitemaps_get_max_urls('term');

        return array_slice($all, ((int) $pageNum - 1) * $perPage, $perPage);
    }

    /**
     * @param int|null $pre
     * @param string   $taxonomy
     * @return int
     */
    public static function taxonomyMaxPages($pre, $taxonomy)
    {
        $perPage = wp_sitemaps_get_max_urls('term');

        return max(1, (int) ceil(count(self::taxonomyUrls((string) $taxonomy)) / $perPage));
    }

    /**
     * The posts of one type that asked to stay out of search results.
     *
     * One query, cached for a day, rather than a meta_query on the sitemap's
     * own query. Expressing "this meta is absent, or is anything but noindex,
     * unless that other meta says otherwise" in WP_Query means several LEFT
     * JOINs against a postmeta table with hundreds of thousands of rows — the
     * first attempt at this did not finish inside two minutes.
     *
     * @param string $postType
     * @return array<int, int>
     */
    public static function hiddenPostIds(string $postType): array
    {
        $started = microtime(true);
        $key = self::CACHE_PREFIX . $postType;
        $cached = get_transient($key);

        if (is_array($cached)) {
            return $cached;
        }

        global $wpdb;

        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT p.ID
               FROM {$wpdb->posts} p
               LEFT JOIN {$wpdb->postmeta} own
                 ON own.post_id = p.ID AND own.meta_key = %s
               LEFT JOIN {$wpdb->postmeta} yoast
                 ON yoast.post_id = p.ID AND yoast.meta_key = %s
              WHERE p.post_type = %s
                AND p.post_status = 'publish'
                AND (
                      own.meta_value = 'noindex'
                      OR (yoast.meta_value = '1' AND (own.meta_value IS NULL OR own.meta_value = ''))
                    )",
            SeoMeta::ROBOTS_INDEX,
            SeoMeta::YOAST_NOINDEX,
            $postType
        ));

        if ('' !== (string) $wpdb->last_error) {
            // An empty list would quietly put every hidden page back into the
            // sitemap, which is the one outcome worth shouting about.
            Logs::error('sitemap', 'Could not list the hidden posts; nothing will be excluded.', [
                'post_type' => $postType,
                'error'     => $wpdb->last_error,
            ]);

            return [];
        }

        $ids = array_map('intval', (array) $ids);

        set_transient($key, $ids, self::CACHE_TTL);

        Logs::add('sitemap', 'Listed the posts hidden from search.', [
            'post_type' => $postType,
            'hidden'    => count($ids),
            'duration'  => round((microtime(true) - $started) * 1000) . 'ms',
        ]);

        return $ids;
    }

    /**
     * Whether there should be a sitemap at all.
     *
     * Left exactly as it is while another SEO plugin is active — it will have
     * switched core's off to serve its own, and two sitemaps disagreeing about
     * what is on the site is worse than either.
     *
     * @param bool $enabled
     * @return bool
     */
    public static function enabled($enabled)
    {
        if (SeoMeta::isHandledElsewhere()) {
            return $enabled;
        }

        return true;
    }

    /**
     * Drops whole sitemap sections that have been hidden.
     *
     * @param \WP_Sitemaps_Provider|false $provider
     * @param string                      $name
     * @return \WP_Sitemaps_Provider|false
     */
    public static function filterProviders($provider, $name)
    {
        if ('users' === $name && SeoMeta::isNoIndexAuthorArchives()) {
            return false;
        }

        return self::unwrapLanguageProvider($provider);
    }

    /**
     * Takes off Polylang's per-language wrapper.
     *
     * Polylang wraps every provider so the index lists one section per
     * language: /en/wp-sitemap-posts-post-1.xml and so on. YoLSA's sections
     * already hold every language, so those entries would only repeat them,
     * and under a renamed index they have no rewrite rule at all — the index
     * linked to four 404s per section.
     *
     * @param \WP_Sitemaps_Provider|false $provider
     * @return \WP_Sitemaps_Provider|false
     */
    public static function unwrapLanguageProvider($provider)
    {
        if (!is_object($provider) || SeoMeta::isHandledElsewhere()) {
            return $provider;
        }

        // Some wrappers wrap another wrapper.
        while (is_object($provider) && 0 === strpos(get_class($provider), 'PLL_') && property_exists($provider, 'provider')) {
            $inner = (fn() => $this->provider)->call($provider);

            if (!$inner instanceof \WP_Sitemaps_Provider) {
                break;
            }

            $provider = $inner;
        }

        return $provider;
    }

    /**
     * The address without its language prefix when the path is a sitemap
     * under a language prefix (/en/sitemap-posts-post-1.xml), or null.
     */
    public static function unprefixedSitemapPath(string $path, array $languages, string $indexName, string $sectionPrefix): ?string
    {
        $languages = array_filter(array_map('strval', $languages));

        if (!$languages) {
            return null;
        }

        $langs = implode('|', array_map(fn($l) => preg_quote($l, '#'), $languages));
        $names = implode('|', array_unique([
            preg_quote(self::DEFAULT_INDEX, '#'),
            'wp-sitemap-[a-z0-9_-]+\.xml',
            preg_quote($indexName, '#'),
            preg_quote($sectionPrefix, '#') . '-[a-z0-9_-]+\.xml',
        ]));

        if (preg_match('#^/(?:' . $langs . ')/(' . $names . ')$#i', $path, $m)) {
            return '/' . $m[1];
        }

        return null;
    }

    /**
     * Drops the post types with nothing to list: hidden on the Indexing page,
     * or simply empty. Core lists a section for every public type, and an
     * empty one answers 404 — an index linking to a missing file is reported
     * as a broken sitemap.
     *
     * @param array $postTypes Name => object.
     * @return array
     */
    public static function filterPostTypes($postTypes)
    {
        foreach (array_keys((array) $postTypes) as $name) {
            // A hidden type is not dropped outright: a post inside it may have
            // been put back by hand, and an override that does not reach the
            // sitemap is only half an override. The type goes only when it
            // would contribute nothing.
            if (!self::postUrls((string) $name)) {
                unset($postTypes[$name]);
            }
        }

        return $postTypes;
    }

    /**
     * Drops the taxonomies with nothing to list, hidden or empty — post
     * formats on a site that never used one.
     *
     * @param array $taxonomies Name => object.
     * @return array
     */
    public static function filterTaxonomies($taxonomies)
    {
        foreach (array_keys((array) $taxonomies) as $name) {
            // Same as post types: a hidden taxonomy stays if some term of it
            // was deliberately put back, and a visible one goes if it is empty.
            if (!self::taxonomyUrls((string) $name)) {
                unset($taxonomies[$name]);
            }
        }

        return $taxonomies;
    }

    /**
     * Leaves out the individual posts that asked to be hidden.
     *
     * A page telling search engines not to index it, while the sitemap invites
     * them to come and look, is the site contradicting itself. Both the YoLSA
     * setting and the Yoast value it falls back to are honoured, so nothing has
     * to be re-entered before this is correct.
     *
     * @param array  $args     WP_Query arguments.
     * @param string $postType
     * @return array
     */
    public static function excludeHiddenPosts($args, $postType)
    {
        $hidden = self::hiddenPostIds((string) $postType);

        if (!$hidden) {
            return $args;
        }

        $existing = isset($args['post__not_in']) ? (array) $args['post__not_in'] : [];
        $args['post__not_in'] = array_values(array_unique(array_merge($existing, $hidden)));

        return $args;
    }
}
