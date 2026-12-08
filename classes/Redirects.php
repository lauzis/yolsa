<?php

namespace SeoAudit;

/**
 * Redirects: a list of old address -> new address, kept in a table of its own.
 *
 * Two ways in:
 * - by hand, on the Redirects page (YoLSA -> Redirects);
 * - by itself, when a published post's address changes (its slug, or a parent
 *   page's slug). A first publish, or a save that keeps the address, adds
 *   nothing. Child pages of a renamed page get theirs too.
 *
 * Addresses are stored as paths on this site ("/en/old-post"), decoded and in
 * lower case, without a trailing slash and without the query string, so the
 * same page written two ways is still one row. The query string of a request
 * is passed on to the target.
 *
 * Checked on every front-end request, before WordPress's own canonical and
 * old-slug redirects. One indexed lookup, cached in the object cache.
 *
 * Each redirect counts its hits and remembers the last one, so redirects
 * nobody ever follows can be found and removed. Visits by a logged-in editor
 * or admin are redirected but not counted: those are tests.
 */
class Redirects
{
    /** Bump when the table's columns change; the next admin request runs dbDelta. */
    const DB_VERSION = 1;
    const DB_VERSION_OPTION = 'yolsa_redirects_db';

    /** Part of every cache key; bumped on any change, so old entries are never read. */
    const GENERATION_OPTION = 'yolsa_redirects_generation';
    const CACHE_GROUP = 'yolsa_redirects';

    const STATUSES = [301, 302, 307, 308, 410];

    public static function init(): void
    {
        add_action('admin_init', [self::class, 'maybeInstall']);
        // Before redirect_canonical and wp_old_slug_redirect, both at 10.
        add_action('template_redirect', [self::class, 'handleRequest'], 1);
        add_action('post_updated', [self::class, 'onPostUpdated'], 10, 3);
        add_action('transition_post_status', [self::class, 'onPublish'], 10, 3);
    }

    public static function table(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'yolsa_redirects';
    }

    public static function maybeInstall(): void
    {
        if ((int) get_option(self::DB_VERSION_OPTION, 0) >= self::DB_VERSION) {
            return;
        }

        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $table = self::table();
        $charset = $wpdb->get_charset_collate();

        dbDelta("CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  source text NOT NULL,
  source_hash char(32) NOT NULL,
  target text NOT NULL,
  status smallint(5) unsigned NOT NULL DEFAULT 301,
  origin varchar(10) NOT NULL DEFAULT 'manual',
  post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  hits bigint(20) unsigned NOT NULL DEFAULT 0,
  last_hit datetime DEFAULT NULL,
  created datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY source_hash (source_hash),
  KEY post_id (post_id)
) {$charset};");

        update_option(self::DB_VERSION_OPTION, self::DB_VERSION, true);
    }

    private static function installed(): bool
    {
        return (int) get_option(self::DB_VERSION_OPTION, 0) >= 1;
    }

    /* ------------------------------------------------------------------
     * Addresses
     * ------------------------------------------------------------------ */

    /**
     * The form an address is stored and looked up in: a path on this site,
     * decoded, lower case, one leading slash, no trailing one ("/" stays "/"),
     * no query string or fragment.
     *
     * Accepts a path ("old-post", "/old-post/") or a full URL; a URL on another
     * host gives null, since only this site's addresses can be redirected here.
     *
     * @param string      $url
     * @param string|null $homeHost Host of this site; null skips the check.
     */
    public static function normalize(string $url, ?string $homeHost = null): ?string
    {
        $url = trim($url);

        if ('' === $url) {
            return null;
        }

        // "//a/b" is a path with a doubled slash here (a request can look like
        // that), not a protocol-relative address on host "a".
        if (0 === strpos($url, '//')) {
            $url = '/' . ltrim($url, '/');
        }

        $parts = parse_url($url);

        if (false === $parts) {
            return null;
        }

        if (isset($parts['host'])) {
            if (null !== $homeHost && strtolower($parts['host']) !== strtolower($homeHost)) {
                return null;
            }
        } elseif (isset($parts['scheme'])) {
            return null; // mailto:, javascript: and the like.
        }

        $path = rawurldecode($parts['path'] ?? '/');
        $path = '/' . ltrim($path, '/');
        $path = preg_replace('#/{2,}#', '/', $path);
        $path = mb_strtolower($path, 'UTF-8');

        if ('/' !== $path) {
            $path = rtrim($path, '/');
        }

        return $path;
    }

    /** Host of this site, for normalize(). */
    public static function homeHost(): ?string
    {
        $host = parse_url(home_url('/'), PHP_URL_HOST);

        return $host ? (string) $host : null;
    }

    /**
     * Where a child page used to be, given its parent's move.
     *
     * "/about/team" under a parent moved from "/old-about" to "/about" was at
     * "/old-about/team". Null when the child is not under the new parent path.
     */
    public static function movedChildSource(string $childPath, string $oldParentPath, string $newParentPath): ?string
    {
        $prefix = rtrim($newParentPath, '/') . '/';

        if (0 !== strpos($childPath, $prefix)) {
            return null;
        }

        return rtrim($oldParentPath, '/') . '/' . substr($childPath, strlen($prefix));
    }

    /**
     * The target as stored: a site path normalized like a source (so chains and
     * loops can be found), or a full URL on another site kept as typed.
     */
    public static function normalizeTarget(string $target, ?string $homeHost = null): ?string
    {
        $target = trim($target);

        if ('' === $target) {
            return null;
        }

        $local = self::normalize($target, $homeHost);

        if (null !== $local) {
            return $local;
        }

        return preg_match('#^https?://#i', $target) ? esc_url_raw($target) : null;
    }

    /* ------------------------------------------------------------------
     * Storage
     * ------------------------------------------------------------------ */

    /**
     * Adds a redirect, or replaces the one with the same source.
     *
     * Keeps the list free of chains and loops:
     * - redirects that pointed at the new source now point where it points;
     * - a redirect away from the target is removed, since the target is where
     *   visitors are meant to land (a post renamed back to an old name).
     *
     * @return true|string True, or why not.
     */
    public static function save(string $source, string $target, int $status = 301, string $origin = 'manual', int $postId = 0)
    {
        if (!self::installed()) {
            self::maybeInstall();
        }

        $host = self::homeHost();
        $from = self::normalize($source, $host);

        if (null === $from) {
            return __('The old address must be a path or an address on this site.', 'yolsa');
        }

        if ('/' === $from) {
            return __('The home page cannot be redirected.', 'yolsa');
        }

        if (!in_array($status, self::STATUSES, true)) {
            $status = 301;
        }

        $to = 410 === $status ? '' : self::normalizeTarget($target, $host);

        if (410 !== $status && null === $to) {
            return __('The new address must be a path on this site or a full http(s) address.', 'yolsa');
        }

        if ($to === $from) {
            return __('The old and the new address are the same.', 'yolsa');
        }

        global $wpdb;
        $table = self::table();

        if ('' !== $to && 0 === strpos($to, '/')) {
            // Anything leaving the target would send visitors in a circle.
            $wpdb->delete($table, ['source_hash' => md5($to)]);
        }

        // Anything arriving at the source goes straight on to the target.
        if ('' !== $to) {
            $wpdb->update($table, ['target' => $to], ['target' => $from]);
        }

        $wpdb->replace($table, [
            'source'      => $from,
            'source_hash' => md5($from),
            'target'      => (string) $to,
            'status'      => $status,
            'origin'      => 'auto' === $origin ? 'auto' : 'manual',
            'post_id'     => $postId,
            'hits'        => 0,
            'last_hit'    => null,
            'created'     => current_time('mysql', true),
        ]);

        self::flush();

        Logs::add('redirect', "{$from} -> {$to} ({$status}, {$origin})", ['post_id' => $postId]);

        return true;
    }

    public static function delete(int $id): void
    {
        global $wpdb;

        $wpdb->delete(self::table(), ['id' => $id], ['%d']);
        self::flush();
    }

    /** Columns the list can be sorted by: query value => SQL column. */
    const SORTABLE = [
        'source'   => 'source',
        'target'   => 'target',
        'status'   => 'status',
        'origin'   => 'origin',
        'created'  => 'created',
        'hits'     => 'hits',
        'last_hit' => 'last_hit',
    ];

    const PER_PAGE = [50, 100, 200, 500];

    /**
     * The list's filters, sorting and page, read from a query string ($_GET)
     * and cut down to values the list knows. Anything else falls back to the
     * default: newest first, 100 a page, no filter.
     *
     * @return array{s: string, origin: string, status: int, unused: bool, orderby: string, order: string, paged: int, per_page: int}
     */
    public static function listArgs(array $get): array
    {
        $search = isset($get['s']) && is_string($get['s']) ? trim(strip_tags($get['s'])) : '';
        $origin = isset($get['origin']) && in_array($get['origin'], ['auto', 'manual'], true) ? $get['origin'] : '';
        $status = isset($get['status']) ? (int) $get['status'] : 0;
        $orderby = isset($get['orderby']) && is_string($get['orderby']) && isset(self::SORTABLE[$get['orderby']]) ? $get['orderby'] : 'created';
        $order = isset($get['order']) && is_string($get['order']) && 'asc' === strtolower($get['order']) ? 'asc' : 'desc';
        $perPage = isset($get['per_page']) ? (int) $get['per_page'] : 100;

        return [
            's'        => mb_substr($search, 0, 200),
            'origin'   => $origin,
            'status'   => in_array($status, self::STATUSES, true) ? $status : 0,
            'unused'   => !empty($get['unused']),
            'orderby'  => $orderby,
            'order'    => $order,
            'paged'    => max(1, isset($get['paged']) ? (int) $get['paged'] : 1),
            'per_page' => in_array($perPage, self::PER_PAGE, true) ? $perPage : 100,
        ];
    }

    /**
     * One page of the list, filtered and sorted as listArgs() describes.
     *
     * The search is matched against both addresses, decoded and in lower case
     * as they are stored, so a pasted address with %C4%81 in it is found too.
     *
     * @return array{rows: array, total: int}
     */
    public static function query(array $args): array
    {
        if (!self::installed()) {
            return ['rows' => [], 'total' => 0];
        }

        global $wpdb;
        $table = self::table();
        $where = ['1=1'];
        $values = [];

        if ('' !== $args['s']) {
            $like = '%' . $wpdb->esc_like(mb_strtolower(rawurldecode($args['s']), 'UTF-8')) . '%';
            $where[] = '(source LIKE %s OR target LIKE %s)';
            $values[] = $like;
            $values[] = $like;
        }

        if ('' !== $args['origin']) {
            $where[] = 'origin = %s';
            $values[] = $args['origin'];
        }

        if ($args['status']) {
            $where[] = 'status = %d';
            $values[] = $args['status'];
        }

        if ($args['unused']) {
            $where[] = 'hits = 0';
        }

        $whereSql = implode(' AND ', $where);
        $countSql = "SELECT COUNT(*) FROM {$table} WHERE {$whereSql}";
        $total = (int) $wpdb->get_var($values ? $wpdb->prepare($countSql, ...$values) : $countSql);

        // Both from fixed lists, never from the request as such.
        $column = self::SORTABLE[$args['orderby']] ?? 'created';
        $direction = 'asc' === $args['order'] ? 'ASC' : 'DESC';
        // Never-hit rows last when sorting by last hit, whichever the direction.
        $nulls = 'last_hit' === $column ? 'last_hit IS NULL, ' : '';

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table} WHERE {$whereSql} ORDER BY {$nulls}{$column} {$direction}, id DESC LIMIT %d OFFSET %d",
            ...array_merge($values, [$args['per_page'], ($args['paged'] - 1) * $args['per_page']])
        ), ARRAY_A);

        return ['rows' => $rows ?: [], 'total' => $total];
    }

    /**
     * How many redirects there are of each kind, for the filter links.
     *
     * @return array{all: int, auto: int, manual: int, unused: int}
     */
    public static function counts(): array
    {
        if (!self::installed()) {
            return ['all' => 0, 'auto' => 0, 'manual' => 0, 'unused' => 0];
        }

        global $wpdb;
        $row = $wpdb->get_row(
            "SELECT COUNT(*) AS all_, SUM(origin = 'auto') AS auto, SUM(origin = 'manual') AS manual, SUM(hits = 0) AS unused FROM " . self::table(),
            ARRAY_A
        );

        return [
            'all'    => (int) ($row['all_'] ?? 0),
            'auto'   => (int) ($row['auto'] ?? 0),
            'manual' => (int) ($row['manual'] ?? 0),
            'unused' => (int) ($row['unused'] ?? 0),
        ];
    }

    /**
     * Deletes the redirects nobody has followed, older than $days.
     *
     * @return int How many were deleted.
     */
    public static function deleteUnused(int $days): int
    {
        if (!self::installed()) {
            return 0;
        }

        global $wpdb;
        $before = gmdate('Y-m-d H:i:s', time() - max(0, $days) * DAY_IN_SECONDS);
        $deleted = (int) $wpdb->query($wpdb->prepare(
            'DELETE FROM ' . self::table() . ' WHERE hits = 0 AND created < %s',
            $before
        ));

        if ($deleted) {
            self::flush();
            Logs::add('redirect', "deleted {$deleted} unused redirects older than {$days} days");
        }

        return $deleted;
    }

    /** @return array|null Every column of the redirect from a normalized source. Not cached. */
    public static function row(string $source): ?array
    {
        if (!self::installed()) {
            return null;
        }

        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE source_hash = %s', md5($source)), ARRAY_A);

        return $row ?: null;
    }

    /** @return array|null */
    public static function rowById(int $id): ?array
    {
        if (!self::installed()) {
            return null;
        }

        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE id = %d', $id), ARRAY_A);

        return $row ?: null;
    }

    /** @return array|null The row for a normalized source. */
    public static function find(string $source): ?array
    {
        if (!self::installed()) {
            return null;
        }

        $key = self::generation() . ':' . md5($source);
        $cached = wp_cache_get($key, self::CACHE_GROUP);

        if (false !== $cached) {
            return $cached ?: null;
        }

        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT id, target, status FROM ' . self::table() . ' WHERE source_hash = %s',
            md5($source)
        ), ARRAY_A);

        wp_cache_set($key, $row ?: 0, self::CACHE_GROUP, DAY_IN_SECONDS);

        return $row ?: null;
    }

    private static function generation(): int
    {
        return (int) get_option(self::GENERATION_OPTION, 1);
    }

    private static function flush(): void
    {
        update_option(self::GENERATION_OPTION, self::generation() + 1, true);
    }

    /* ------------------------------------------------------------------
     * Front end
     * ------------------------------------------------------------------ */

    public static function handleRequest(): void
    {
        if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) {
            return;
        }

        $uri = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '';
        $source = self::normalize($uri);

        if (null === $source || '/' === $source) {
            return;
        }

        $row = self::find($source);

        if (!$row) {
            return;
        }

        if (!current_user_can('edit_others_posts')) {
            // An editor or admin following a redirect is testing it.
            global $wpdb;
            $wpdb->query($wpdb->prepare(
                'UPDATE ' . self::table() . ' SET hits = hits + 1, last_hit = %s WHERE id = %d',
                current_time('mysql', true),
                (int) $row['id']
            ));
        }

        $status = (int) $row['status'];

        if (410 === $status) {
            status_header(410);
            nocache_headers();
            exit;
        }

        $target = (string) $row['target'];
        $url = 0 === strpos($target, '/') ? home_url(self::encodePath($target)) : $target;
        $query = (string) parse_url($uri, PHP_URL_QUERY);

        if ('' !== $query && false === strpos($url, '?')) {
            $url .= '?' . $query;
        }

        wp_redirect($url, $status, 'YoLSA');
        exit;
    }

    /** "/ziņas/raksts" -> "/zi%C5%86as/raksts/", as WordPress writes its links. */
    private static function encodePath(string $path): string
    {
        $encoded = implode('/', array_map('rawurlencode', explode('/', $path)));

        return user_trailingslashit($encoded);
    }

    /* ------------------------------------------------------------------
     * Automatic redirects when an address changes
     * ------------------------------------------------------------------ */

    /**
     * Hooked on post_updated. Adds old address -> new address when a post that
     * was published, and still is, now lives somewhere else.
     *
     * @param int      $postId
     * @param \WP_Post $after
     * @param \WP_Post $before
     */
    public static function onPostUpdated($postId, $after, $before): void
    {
        if (!$after instanceof \WP_Post || !$before instanceof \WP_Post) {
            return;
        }

        if ('publish' !== $before->post_status || 'publish' !== $after->post_status) {
            return; // A first publish has no old address; a hidden one needs none.
        }

        if (wp_is_post_revision($postId) || wp_is_post_autosave($postId) || !self::tracksPostType($after->post_type)) {
            return;
        }

        if ($before->post_name === $after->post_name && (int) $before->post_parent === (int) $after->post_parent) {
            return;
        }

        $host = self::homeHost();
        $oldPath = self::normalize((string) get_permalink($before), $host);
        $newPath = self::normalize((string) get_permalink($after), $host);

        if (null === $oldPath || null === $newPath || $oldPath === $newPath || '/' === $oldPath) {
            return;
        }

        self::save($oldPath, $newPath, 301, 'auto', (int) $postId);

        if (!is_post_type_hierarchical($after->post_type)) {
            return;
        }

        $children = get_pages([
            'child_of'    => (int) $postId,
            'post_type'   => $after->post_type,
            'post_status' => 'publish',
        ]);

        foreach ((array) $children as $child) {
            $childPath = self::normalize((string) get_permalink($child), $host);
            $childOld = null === $childPath ? null : self::movedChildSource($childPath, $oldPath, $newPath);

            if (null !== $childOld && $childOld !== $childPath) {
                self::save($childOld, $childPath, 301, 'auto', (int) $child->ID);
            }
        }
    }

    /**
     * The post types whose address changes add a redirect by themselves: posts
     * and pages. Other types get theirs by hand on the Redirects page, or
     * through the `yolsa_redirect_post_types` filter.
     */
    public static function tracksPostType(string $postType): bool
    {
        $types = (array) apply_filters('yolsa_redirect_post_types', ['post', 'page']);

        return in_array($postType, $types, true) && is_post_type_viewable($postType);
    }

    /**
     * Hooked on transition_post_status. A post published for the first time at
     * an address that has a redirect takes the address back: otherwise the
     * redirect would send its visitors away from it.
     *
     * @param string   $new
     * @param string   $old
     * @param \WP_Post $post
     */
    public static function onPublish($new, $old, $post): void
    {
        if ('publish' !== $new || 'publish' === $old || !$post instanceof \WP_Post || !self::installed()) {
            return;
        }

        if (!is_post_type_viewable($post->post_type)) {
            return;
        }

        $path = self::normalize((string) get_permalink($post), self::homeHost());

        if (null === $path || !self::find($path)) {
            return;
        }

        global $wpdb;
        $wpdb->delete(self::table(), ['source_hash' => md5($path)]);
        self::flush();
        Logs::add('redirect', "removed {$path}: a post was published there", ['post_id' => (int) $post->ID]);
    }

    /* ------------------------------------------------------------------
     * Admin page
     * ------------------------------------------------------------------ */

    /**
     * Handles the page's forms. Returns a notice to show, or null.
     *
     * @return array{type: string, text: string}|null
     */
    public static function handleAdminPost(): ?array
    {
        if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '') || !current_user_can('manage_options')) {
            return null;
        }

        $action = isset($_POST['yolsa_redirect_action']) ? sanitize_key(wp_unslash($_POST['yolsa_redirect_action'])) : '';

        if ('add' === $action && check_admin_referer('yolsa_redirect_add')) {
            $result = self::save(
                (string) wp_unslash($_POST['source'] ?? ''),
                (string) wp_unslash($_POST['target'] ?? ''),
                (int) ($_POST['status'] ?? 301)
            );

            return true === $result
                ? ['type' => 'success', 'text' => __('Redirect saved.', 'yolsa')]
                : ['type' => 'error', 'text' => $result];
        }

        if ('delete_unused' === $action && check_admin_referer('yolsa_redirect_delete_unused')) {
            $days = max(0, (int) ($_POST['days'] ?? 90));
            $count = self::deleteUnused($days);

            return ['type' => 'success', 'text' => sprintf(
                /* translators: 1: number of redirects, 2: days */
                _n('%1$d unused redirect older than %2$d days deleted.', '%1$d unused redirects older than %2$d days deleted.', $count, 'yolsa'),
                $count,
                $days
            )];
        }

        if ('delete' === $action && check_admin_referer('yolsa_redirect_delete')) {
            self::delete((int) ($_POST['id'] ?? 0));

            return ['type' => 'success', 'text' => __('Redirect deleted.', 'yolsa')];
        }

        return null;
    }
}
