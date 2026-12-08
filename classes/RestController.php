<?php

namespace SeoAudit;

/**
 * REST routes under /wp-json/yolsa/v1 for what the YoLSA screens do: read and
 * change a post's SEO fields, run an audit, ask for a meta description, and
 * manage the redirects. The MCP server (mcp/server.js) is a thin layer over
 * these, so an agent runs the same code as the admin.
 *
 * Authentication is WordPress's own (an Application Password from a script or
 * the MCP server), and the capabilities are the editor's ones the screens use:
 * - edit_posts to look (status, the post list);
 * - edit_post for the post a route reads or changes;
 * - edit_others_posts for the redirects, which affect every visitor.
 *
 * The older seo-audit/v1 routes stay as they are: the audit screen's
 * JavaScript calls them.
 */
class RestController
{
    const NS = 'yolsa/v1';

    /** The fields POST /posts/{id} can set: request key => how it is stored. */
    const FIELDS = ['meta_title', 'meta_description', 'og_title', 'og_description', 'robots'];

    public static function init(): void
    {
        add_action('rest_api_init', [self::class, 'registerRoutes']);
    }

    public static function registerRoutes(): void
    {
        $post = '/posts/(?P<post_id>\d+)';

        $routes = [
            '/status'                               => ['GET', 'status', 'canView'],
            '/posts'                                => ['GET', 'listPosts', 'canView'],
            $post                                   => [['GET', 'getPost', 'canEditPost'], ['POST', 'updatePost', 'canEditPost']],
            "$post/audit"                           => ['POST', 'audit', 'canEditPost'],
            "$post/meta-description/generate"       => ['POST', 'generateMetaDescription', 'canEditPost'],
            '/redirects'                            => [['GET', 'listRedirects', 'canRedirect'], ['POST', 'addRedirect', 'canRedirect']],
            '/redirects/(?P<id>\d+)'                => ['DELETE', 'deleteRedirect', 'canRedirect'],
            '/redirects/delete-unused'              => ['POST', 'deleteUnusedRedirects', 'canRedirect'],
            '/redirects/resolve'                    => ['GET', 'resolveRedirect', 'canRedirect'],
        ];

        foreach ($routes as $route => $handlers) {
            $handlers = is_array($handlers[0]) ? $handlers : [$handlers];
            $args = [];

            foreach ($handlers as [$method, $callback, $permission]) {
                $args[] = [
                    'methods'             => $method,
                    'callback'            => [self::class, $callback],
                    'permission_callback' => [self::class, $permission],
                ];
            }

            register_rest_route(self::NS, $route, $args);
        }
    }

    /* ------------------------------------------------------------------
     * Permissions
     * ------------------------------------------------------------------ */

    public static function canView(): bool
    {
        return current_user_can('edit_posts');
    }

    /** edit_post for the post; for an ID with no post edit_posts, so the answer is 404 rather than 403. */
    public static function canEditPost(\WP_REST_Request $request): bool
    {
        $id = (int) $request['post_id'];

        return get_post($id) ? current_user_can('edit_post', $id) : current_user_can('edit_posts');
    }

    public static function canRedirect(): bool
    {
        return current_user_can('edit_others_posts');
    }

    /* ------------------------------------------------------------------
     * Status
     * ------------------------------------------------------------------ */

    public static function status(): array
    {
        $reports = is_dir(YOLSA_REPORT_DIR) ? count(glob(YOLSA_REPORT_DIR . '/*.json') ?: []) : 0;

        return [
            'version'            => YOLSA_VERSION,
            'site'               => home_url('/'),
            'outputs_meta_tags'  => SeoMeta::shouldOutput(),
            'other_seo_plugin'   => SeoMeta::isHandledElsewhere(),
            'indexing'           => [
                'hidden_post_types'  => array_values((array) Indexing::get('noindex_post_types', [])),
                'hidden_taxonomies'  => array_values((array) Indexing::get('noindex_taxonomies', [])),
                'hide_author_archives' => (bool) Indexing::get('noindex_author_archives', false),
                'hide_search'        => (bool) Indexing::get('noindex_search', false),
                'sitemap'            => home_url('/' . Sitemap::indexName()),
            ],
            'audit_reports'      => $reports,
            'redirects'          => Redirects::counts(),
            'post_types'         => array_values(self::postTypes()),
        ];
    }

    /** Post types with an address of their own, except media. */
    private static function postTypes(): array
    {
        $types = array_filter(get_post_types(['public' => true]), 'is_post_type_viewable');
        unset($types['attachment']);

        return $types;
    }

    /* ------------------------------------------------------------------
     * Posts
     * ------------------------------------------------------------------ */

    /**
     * GET /posts: published posts with their SEO fields.
     *
     * missing=description|title|both lists the ones without (YoLSA's own value
     * or the Yoast one it falls back to), the job most often given to an agent.
     */
    public static function listPosts(\WP_REST_Request $request): \WP_REST_Response
    {
        $types = self::postTypes();
        $type = (string) $request->get_param('post_type');
        $missing = (string) $request->get_param('missing');
        $perPage = min(200, max(1, (int) ($request->get_param('per_page') ?: 20)));
        $page = max(1, (int) ($request->get_param('page') ?: 1));

        $query = [
            'post_type'      => '' !== $type && isset($types[$type]) ? $type : array_keys($types),
            'post_status'    => 'publish',
            'orderby'        => 'date',
            'order'          => 'DESC',
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'posts_per_page' => -1,
            'lang'           => '', // Polylang: every language, not the current one.
            'suppress_filters' => false,
        ];

        $search = trim((string) $request->get_param('search'));
        if ('' !== $search) {
            $query['s'] = $search;
        }

        $ids = array_map('intval', (new \WP_Query($query))->posts);
        update_meta_cache('post', $ids);

        if (in_array($missing, ['description', 'title', 'both'], true)) {
            $ids = array_values(array_filter($ids, static function (int $id) use ($missing): bool {
                $noDescription = '' === SeoMeta::getMetaDescription($id);
                $noTitle = '' === SeoMeta::getMetaTitle($id);

                return 'description' === $missing ? $noDescription : ('title' === $missing ? $noTitle : $noDescription && $noTitle);
            }));
        }

        $total = count($ids);
        $items = array_map([self::class, 'postSummary'], array_slice($ids, ($page - 1) * $perPage, $perPage));

        $response = new \WP_REST_Response([
            'total'    => $total,
            'page'     => $page,
            'per_page' => $perPage,
            'posts'    => $items,
        ]);
        $response->header('X-WP-Total', (string) $total);

        return $response;
    }

    private static function postSummary(int $id): array
    {
        $description = SeoMeta::getMetaDescription($id);

        return [
            'id'                 => $id,
            'title'              => html_entity_decode(get_the_title($id), ENT_QUOTES, 'UTF-8'),
            'type'               => get_post_type($id),
            'url'                => get_permalink($id),
            'language'           => self::language($id),
            'meta_title'         => SeoMeta::getMetaTitle($id),
            'meta_description'   => $description,
            'description_length' => mb_strlen($description, 'UTF-8'),
            'noindex'            => SeoMeta::isNoIndex($id),
        ];
    }

    private static function language(int $id): ?string
    {
        if (!class_exists('\\Lauzis\\WpPackages\\I18n\\Language')) {
            return null;
        }

        $code = \Lauzis\WpPackages\I18n\Language::for_post($id, false);

        return '' === $code ? null : $code;
    }

    /** GET /posts/{id}: the SEO fields, the robots choice, keywords and the last audit. */
    public static function getPost(\WP_REST_Request $request)
    {
        $id = (int) $request['post_id'];
        $post = get_post($id);

        if (!$post) {
            return new \WP_Error('yolsa_no_post', __('No such post.', 'yolsa'), ['status' => 404]);
        }

        $url = get_permalink($id);
        $report = Helpers::get_report($url);

        return self::postSummary($id) + [
            'status'         => $post->post_status,
            'og_title'       => SeoMeta::getOgTitle($id),
            'og_description' => SeoMeta::getOgDescription($id),
            'robots'         => self::robotsChoice($id),
            'keywords'       => Helpers::get_keywords($id),
            'audit'          => $report ? self::trimReport($report) : null,
        ];
    }

    /** index, noindex, or default (follows the post type's setting). */
    private static function robotsChoice(int $id): string
    {
        $own = trim((string) get_post_meta($id, SeoMeta::ROBOTS_INDEX, true));

        return in_array($own, ['index', 'noindex'], true) ? $own : 'default';
    }

    /** A report without the page's HTML and the full keyword list, which the post already carries. */
    private static function trimReport(array $report): array
    {
        unset($report['html'], $report['keywords']);

        if (isset($report['timestamp'])) {
            $report['audited_at'] = gmdate('c', (int) $report['timestamp']);
        }

        return $report;
    }

    /**
     * POST /posts/{id}: sets the fields given, leaves the others. An empty
     * string clears a field. robots: index, noindex or default.
     */
    public static function updatePost(\WP_REST_Request $request)
    {
        $id = (int) $request['post_id'];

        if (!get_post($id)) {
            return new \WP_Error('yolsa_no_post', __('No such post.', 'yolsa'), ['status' => 404]);
        }

        $body = (array) $request->get_json_params();
        $changed = [];

        foreach (self::FIELDS as $field) {
            if (!array_key_exists($field, $body)) {
                continue;
            }

            $value = trim(sanitize_text_field((string) $body[$field]));

            switch ($field) {
                case 'meta_title':
                    SeoMeta::setMetaTitle($id, $value);
                    break;
                case 'meta_description':
                    SeoMeta::setMetaDescription($id, $value);
                    break;
                case 'og_title':
                    update_post_meta($id, SeoMeta::getOgTitleKey(), $value);
                    break;
                case 'og_description':
                    update_post_meta($id, SeoMeta::getOgDescriptionKey(), $value);
                    break;
                case 'robots':
                    if (!in_array($value, ['index', 'noindex', 'default'], true)) {
                        return new \WP_Error('yolsa_bad_robots', __('robots must be index, noindex or default.', 'yolsa'), ['status' => 400]);
                    }
                    if ('default' === $value) {
                        delete_post_meta($id, SeoMeta::ROBOTS_INDEX);
                    } else {
                        update_post_meta($id, SeoMeta::ROBOTS_INDEX, $value);
                    }
                    break;
            }

            $changed[] = $field;
        }

        if (!$changed) {
            return new \WP_Error('yolsa_nothing_to_change', sprintf(
                /* translators: %s: field names */
                __('Give at least one of: %s.', 'yolsa'),
                implode(', ', self::FIELDS)
            ), ['status' => 400]);
        }

        Logs::add('rest', 'SEO fields changed over REST.', ['id' => $id, 'fields' => $changed, 'user' => get_current_user_id()]);

        return ['changed' => $changed] + self::getPost($request);
    }

    /** POST /posts/{id}/audit: crawls the page and audits it. force=true ignores the stored report. */
    public static function audit(\WP_REST_Request $request)
    {
        $id = (int) $request['post_id'];

        if (!get_post($id)) {
            return new \WP_Error('yolsa_no_post', __('No such post.', 'yolsa'), ['status' => 404]);
        }

        if ($request->get_param('force')) {
            Helpers::remove_report(get_permalink($id));
        }

        $result = Audit::audit_item((string) $id);

        return [
            'id'     => $id,
            'url'    => get_permalink($id),
            'report' => self::trimReport((array) ($result['report'] ?? [])),
        ];
    }

    /**
     * POST /posts/{id}/meta-description/generate: asks the configured AI for a
     * meta description. Only suggests: save it with POST /posts/{id}.
     */
    public static function generateMetaDescription(\WP_REST_Request $request)
    {
        $id = (int) $request['post_id'];

        if (!get_post($id)) {
            return new \WP_Error('yolsa_no_post', __('No such post.', 'yolsa'), ['status' => 404]);
        }

        $keywords = array_values(array_filter(array_map('strval', (array) $request->get_param('keywords'))));
        $force = (bool) $request->get_param('force_keyword');
        $report = Helpers::get_report(get_permalink($id));
        $locale = RestRoutes::postLocale($id, (string) ($report['lang'] ?? ''));
        $content = Helpers::clean_html(apply_filters('the_content', get_the_content(null, false, $id)));

        $result = MetaDescription::generate($content, $keywords, $force, $locale);

        if (is_wp_error($result)) {
            return new \WP_Error('yolsa_ai_failed', $result->get_error_message(), ['status' => 502]);
        }

        if (!$result) {
            return new \WP_Error('yolsa_ai_empty', __('The AI provider returned an empty response. Check the provider settings.', 'yolsa'), ['status' => 502]);
        }

        $suggestion = trim((string) $result);

        return [
            'id'         => $id,
            'locale'     => $locale,
            'keywords'   => $keywords,
            'suggestion' => $suggestion,
            'length'     => mb_strlen($suggestion, 'UTF-8'),
            'current'    => SeoMeta::getMetaDescription($id),
        ];
    }

    /* ------------------------------------------------------------------
     * Redirects
     * ------------------------------------------------------------------ */

    /** GET /redirects: the list, with the admin page's filters (s, origin, status, unused, orderby, order, page, per_page). */
    public static function listRedirects(\WP_REST_Request $request): array
    {
        $params = $request->get_query_params();

        if (isset($params['page']) && !isset($params['paged'])) {
            $params['paged'] = $params['page']; // "page" is the admin screen's slug there.
        }

        $args = Redirects::listArgs($params);
        $result = Redirects::query($args);

        return [
            'total'     => $result['total'],
            'page'      => $args['paged'],
            'per_page'  => $args['per_page'],
            'counts'    => Redirects::counts(),
            'redirects' => array_map([self::class, 'redirectOut'], $result['rows']),
        ];
    }

    private static function redirectOut(array $row): array
    {
        $target = (string) $row['target'];

        return [
            'id'       => (int) $row['id'],
            'source'   => $row['source'],
            'target'   => '' === $target ? null : $target,
            'status'   => (int) $row['status'],
            'origin'   => $row['origin'],
            'post_id'  => (int) $row['post_id'] ?: null,
            'hits'     => (int) $row['hits'],
            'last_hit' => $row['last_hit'] ? self::utc($row['last_hit']) : null,
            'created'  => self::utc($row['created']),
        ];
    }

    /** A stored UTC "Y-m-d H:i:s" as ISO 8601 with its offset. */
    private static function utc(string $mysql): string
    {
        return gmdate('c', strtotime($mysql . ' UTC'));
    }

    /** POST /redirects {source, target, status}: adds, or replaces the one with that source. */
    public static function addRedirect(\WP_REST_Request $request)
    {
        $body = (array) $request->get_json_params();
        $result = Redirects::save(
            (string) ($body['source'] ?? ''),
            (string) ($body['target'] ?? ''),
            (int) ($body['status'] ?? 301)
        );

        if (true !== $result) {
            return new \WP_Error('yolsa_bad_redirect', $result, ['status' => 400]);
        }

        $row = Redirects::row((string) Redirects::normalize((string) $body['source'], Redirects::homeHost()));

        return new \WP_REST_Response($row ? self::redirectOut($row) : ['saved' => true], 201);
    }

    /** DELETE /redirects/{id} */
    public static function deleteRedirect(\WP_REST_Request $request)
    {
        $id = (int) $request['id'];

        if (!Redirects::rowById($id)) {
            return new \WP_Error('yolsa_no_redirect', __('No such redirect.', 'yolsa'), ['status' => 404]);
        }

        Redirects::delete($id);

        return ['deleted' => $id];
    }

    /** POST /redirects/delete-unused {days}: deletes the never-used ones older than that (default 180). */
    public static function deleteUnusedRedirects(\WP_REST_Request $request): array
    {
        $body = (array) $request->get_json_params();
        $days = isset($body['days']) ? max(0, (int) $body['days']) : 180;

        return ['deleted' => Redirects::deleteUnused($days), 'days' => $days];
    }

    /**
     * GET /redirects/resolve?url=: which redirect, if any, a visit to that
     * address would follow. Nothing is counted.
     */
    public static function resolveRedirect(\WP_REST_Request $request)
    {
        $source = Redirects::normalize((string) $request->get_param('url'), Redirects::homeHost());

        if (null === $source) {
            return new \WP_Error('yolsa_bad_url', __('Give url: a path or an address on this site.', 'yolsa'), ['status' => 400]);
        }

        $row = Redirects::row($source);

        return [
            'source'   => $source,
            'redirect' => $row ? self::redirectOut($row) : null,
        ];
    }
}
