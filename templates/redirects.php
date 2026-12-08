<?php
/**
 * Redirects page: add a redirect, list them, clean out the unused ones.
 *
 * @var array|null $notice {type, text} from the last form, or null.
 * @var array      $args   Filters, sorting and page (Redirects::listArgs()).
 * @var array      $rows   This page of redirects.
 * @var int        $total  How many match the filters.
 * @var array      $counts {all, auto, manual, unused} over the whole list.
 */

if (!defined('ABSPATH')) {
    exit;
}

$pageUrl = admin_url('admin.php?page=yolsa-redirects');
$pages = max(1, (int) ceil($total / $args['per_page']));

// The list as it is shown now, without the defaults, so paging, sorting and
// deleting keep the filters.
$defaults = \SeoAudit\Redirects::listArgs([]);
$current = array_filter(
    $args,
    static fn($value, $key) => $value !== $defaults[$key],
    ARRAY_FILTER_USE_BOTH
);
$listUrl = static function (array $change = []) use ($pageUrl, $current, $defaults): string {
    $query = array_merge($current, $change);
    foreach ($query as $key => $value) {
        if (array_key_exists($key, $defaults) && $value === $defaults[$key]) {
            unset($query[$key]);
        }
    }
    if (isset($query['unused'])) {
        $query['unused'] = $query['unused'] ? 1 : null;
    }

    return add_query_arg(array_filter($query, static fn($v) => null !== $v), $pageUrl);
};
$thisListUrl = $listUrl();
$statusLabels = [
    301 => __('301 Moved permanently', 'yolsa'),
    302 => __('302 Found (temporary)', 'yolsa'),
    307 => __('307 Temporary', 'yolsa'),
    308 => __('308 Permanent', 'yolsa'),
    410 => __('410 Gone (no target)', 'yolsa'),
];
?>
<h1><?php esc_html_e('Redirects', 'yolsa'); ?></h1>

<p class="description">
    <?php esc_html_e('Old address → new address. When a published post or page gets a new address, a redirect from the old one is added here by itself (marked "auto"). Visits by logged-in editors and admins are redirected but not counted.', 'yolsa'); ?>
</p>

<?php if ($notice) : ?>
    <div class="notice notice-<?php echo esc_attr($notice['type']); ?> is-dismissible"><p><?php echo esc_html($notice['text']); ?></p></div>
<?php endif; ?>

<h2><?php esc_html_e('Add a redirect', 'yolsa'); ?></h2>
<form method="post" action="<?php echo esc_url($pageUrl); ?>">
    <?php wp_nonce_field('yolsa_redirect_add'); ?>
    <input type="hidden" name="yolsa_redirect_action" value="add">
    <table class="form-table" role="presentation">
        <tr>
            <th scope="row"><label for="yolsa-redirect-source"><?php esc_html_e('Old address', 'yolsa'); ?></label></th>
            <td>
                <input type="text" class="regular-text code" id="yolsa-redirect-source" name="source" required placeholder="/old-post/">
                <p class="description"><?php esc_html_e('A path on this site, or the full address. The query string is ignored.', 'yolsa'); ?></p>
            </td>
        </tr>
        <tr>
            <th scope="row"><label for="yolsa-redirect-target"><?php esc_html_e('New address', 'yolsa'); ?></label></th>
            <td>
                <input type="text" class="regular-text code" id="yolsa-redirect-target" name="target" placeholder="/new-post/">
                <p class="description"><?php esc_html_e('A path on this site or a full http(s) address. Empty for 410.', 'yolsa'); ?></p>
            </td>
        </tr>
        <tr>
            <th scope="row"><label for="yolsa-redirect-status"><?php esc_html_e('Type', 'yolsa'); ?></label></th>
            <td>
                <select id="yolsa-redirect-status" name="status">
                    <?php foreach ($statusLabels as $code => $label) : ?>
                        <option value="<?php echo (int) $code; ?>" <?php selected(301, $code); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="description"><?php esc_html_e('Saving an old address that is already listed replaces that redirect.', 'yolsa'); ?></p>
            </td>
        </tr>
    </table>
    <?php submit_button(__('Save redirect', 'yolsa'), 'primary', 'submit', false); ?>
</form>

<hr>

<?php
$views = [
    'all'    => [__('All', 'yolsa'), $counts['all'], ['origin' => '', 'unused' => false]],
    'auto'   => [__('Auto', 'yolsa'), $counts['auto'], ['origin' => 'auto', 'unused' => false]],
    'manual' => [__('By hand', 'yolsa'), $counts['manual'], ['origin' => 'manual', 'unused' => false]],
    'unused' => [__('Never used', 'yolsa'), $counts['unused'], ['origin' => '', 'unused' => true]],
];
$activeView = $args['unused'] && '' === $args['origin'] ? 'unused' : ('' !== $args['origin'] && !$args['unused'] ? $args['origin'] : ('' === $args['origin'] && !$args['unused'] ? 'all' : ''));
?>
<ul class="subsubsub" style="float:none;margin:16px 0 8px;">
    <?php $last = array_key_last($views); ?>
    <?php foreach ($views as $key => [$label, $count, $change]) : ?>
        <li>
            <a href="<?php echo esc_url($listUrl($change + ['paged' => 1])); ?>" <?php echo $key === $activeView ? 'class="current" aria-current="page"' : ''; ?>>
                <?php echo esc_html($label); ?> <span class="count">(<?php echo (int) $count; ?>)</span>
            </a><?php echo $key === $last ? '' : ' |'; ?>
        </li>
    <?php endforeach; ?>
</ul>

<form method="get" class="yolsa-redirect-filters" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:8px 0 12px;">
    <input type="hidden" name="page" value="yolsa-redirects">
    <input type="hidden" name="orderby" value="<?php echo esc_attr($args['orderby']); ?>">
    <input type="hidden" name="order" value="<?php echo esc_attr($args['order']); ?>">

    <label class="screen-reader-text" for="yolsa-redirect-search"><?php esc_html_e('Search redirects', 'yolsa'); ?></label>
    <input type="search" id="yolsa-redirect-search" name="s" value="<?php echo esc_attr($args['s']); ?>" placeholder="<?php esc_attr_e('Search old or new address', 'yolsa'); ?>" style="min-width:260px;">

    <label class="screen-reader-text" for="yolsa-redirect-origin"><?php esc_html_e('Added', 'yolsa'); ?></label>
    <select id="yolsa-redirect-origin" name="origin">
        <option value=""><?php esc_html_e('Added: any', 'yolsa'); ?></option>
        <option value="auto" <?php selected($args['origin'], 'auto'); ?>><?php esc_html_e('Auto', 'yolsa'); ?></option>
        <option value="manual" <?php selected($args['origin'], 'manual'); ?>><?php esc_html_e('By hand', 'yolsa'); ?></option>
    </select>

    <label class="screen-reader-text" for="yolsa-redirect-filter-status"><?php esc_html_e('Type', 'yolsa'); ?></label>
    <select id="yolsa-redirect-filter-status" name="status">
        <option value="0"><?php esc_html_e('Type: any', 'yolsa'); ?></option>
        <?php foreach ($statusLabels as $code => $label) : ?>
            <option value="<?php echo (int) $code; ?>" <?php selected($args['status'], $code); ?>><?php echo esc_html($label); ?></option>
        <?php endforeach; ?>
    </select>

    <label>
        <input type="checkbox" name="unused" value="1" <?php checked($args['unused']); ?>>
        <?php esc_html_e('Only never used', 'yolsa'); ?>
    </label>

    <label for="yolsa-redirect-per-page"><?php esc_html_e('Per page', 'yolsa'); ?></label>
    <select id="yolsa-redirect-per-page" name="per_page">
        <?php foreach (\SeoAudit\Redirects::PER_PAGE as $n) : ?>
            <option value="<?php echo (int) $n; ?>" <?php selected($args['per_page'], $n); ?>><?php echo (int) $n; ?></option>
        <?php endforeach; ?>
    </select>

    <?php submit_button(__('Filter', 'yolsa'), 'secondary', '', false); ?>
    <?php if ($current && array_diff(array_keys($current), ['orderby', 'order', 'per_page'])) : ?>
        <a class="button-link" href="<?php echo esc_url(add_query_arg(array_intersect_key($current, array_flip(['orderby', 'order', 'per_page'])), $pageUrl)); ?>"><?php esc_html_e('Clear filters', 'yolsa'); ?></a>
    <?php endif; ?>
</form>

<p>
    <?php
    printf(
        /* translators: %d: number of redirects */
        esc_html(_n('%d redirect', '%d redirects', $total, 'yolsa')),
        (int) $total
    );
    ?>
</p>

<?php
/**
 * A column heading that sorts the list: first click the column's natural
 * direction (A–Z for addresses, most/newest first for numbers and dates),
 * the next click reverses it.
 */
$sortHeader = static function (string $column, string $label) use ($args, $listUrl): void {
    $firstDesc = in_array($column, ['created', 'hits', 'last_hit'], true);
    $active = $args['orderby'] === $column;
    $next = $active ? ('asc' === $args['order'] ? 'desc' : 'asc') : ($firstDesc ? 'desc' : 'asc');
    $class = $active ? 'sorted ' . $args['order'] : 'sortable ' . ($firstDesc ? 'asc' : 'desc');
    ?>
    <th scope="col" class="manage-column <?php echo esc_attr($class); ?>" <?php echo $active ? 'aria-sort="' . ('asc' === $args['order'] ? 'ascending' : 'descending') . '"' : ''; ?>>
        <a href="<?php echo esc_url($listUrl(['orderby' => $column, 'order' => $next, 'paged' => 1])); ?>">
            <span><?php echo esc_html($label); ?></span>
            <span class="sorting-indicators"><span class="sorting-indicator asc" aria-hidden="true"></span><span class="sorting-indicator desc" aria-hidden="true"></span></span>
        </a>
    </th>
    <?php
};
?>
<table class="wp-list-table widefat fixed striped">
    <thead>
    <tr>
        <?php $sortHeader('source', __('Old address', 'yolsa')); ?>
        <?php $sortHeader('target', __('New address', 'yolsa')); ?>
        <?php $sortHeader('status', __('Type', 'yolsa')); ?>
        <?php $sortHeader('origin', __('Added', 'yolsa')); ?>
        <?php $sortHeader('created', __('Created', 'yolsa')); ?>
        <?php $sortHeader('hits', __('Hits', 'yolsa')); ?>
        <?php $sortHeader('last_hit', __('Last hit', 'yolsa')); ?>
        <th scope="col" style="width:6em;"></th>
    </tr>
    </thead>
    <tbody>
    <?php if (!$rows) : ?>
        <tr><td colspan="8"><?php esc_html_e('No redirects match.', 'yolsa'); ?></td></tr>
    <?php endif; ?>
    <?php foreach ($rows as $row) : ?>
        <?php
        $target = (string) $row['target'];
        $targetUrl = 0 === strpos($target, '/') ? home_url($target) : $target;
        $postId = (int) $row['post_id'];
        ?>
        <tr>
            <td style="word-break:break-all;"><a href="<?php echo esc_url(home_url($row['source'])); ?>" target="_blank" rel="noopener"><code><?php echo esc_html($row['source']); ?></code></a></td>
            <td style="word-break:break-all;">
                <?php if ('' === $target) : ?>
                    —
                <?php else : ?>
                    <a href="<?php echo esc_url($targetUrl); ?>" target="_blank" rel="noopener"><code><?php echo esc_html($target); ?></code></a>
                <?php endif; ?>
            </td>
            <td><?php echo (int) $row['status']; ?></td>
            <td>
                <?php if ('auto' === $row['origin'] && $postId && get_post($postId)) : ?>
                    <a href="<?php echo esc_url((string) get_edit_post_link($postId)); ?>"><?php esc_html_e('auto', 'yolsa'); ?></a>
                <?php else : ?>
                    <?php echo esc_html('auto' === $row['origin'] ? __('auto', 'yolsa') : __('by hand', 'yolsa')); ?>
                <?php endif; ?>
            </td>
            <td><?php echo esc_html(get_date_from_gmt($row['created'], 'Y-m-d H:i')); ?></td>
            <td><?php echo (int) $row['hits']; ?></td>
            <td><?php echo $row['last_hit'] ? esc_html(get_date_from_gmt($row['last_hit'], 'Y-m-d H:i')) : '—'; ?></td>
            <td>
                <form method="post" action="<?php echo esc_url($thisListUrl); ?>" style="margin:0;">
                    <?php wp_nonce_field('yolsa_redirect_delete'); ?>
                    <input type="hidden" name="yolsa_redirect_action" value="delete">
                    <input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
                    <button type="submit" class="button-link button-link-delete"
                            onclick="return confirm('<?php echo esc_js(__('Delete this redirect?', 'yolsa')); ?>');">
                        <?php esc_html_e('Delete', 'yolsa'); ?>
                    </button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<?php if ($pages > 1) : ?>
    <div class="tablenav bottom"><div class="tablenav-pages">
        <?php
        echo wp_kses_post(paginate_links([
            'base'    => str_replace('99999999', '%#%', $listUrl(['paged' => 99999999])),
            'format'  => '',
            'current' => $args['paged'],
            'total'   => $pages,
        ]));
        ?>
    </div></div>
<?php endif; ?>

<h2><?php esc_html_e('Clean up', 'yolsa'); ?></h2>
<form method="post" action="<?php echo esc_url($pageUrl); ?>">
    <?php wp_nonce_field('yolsa_redirect_delete_unused'); ?>
    <input type="hidden" name="yolsa_redirect_action" value="delete_unused">
    <label>
        <?php esc_html_e('Delete redirects that were never used and are older than', 'yolsa'); ?>
        <input type="number" name="days" value="180" min="0" step="1" style="width:6em;">
        <?php esc_html_e('days', 'yolsa'); ?>
    </label>
    <button type="submit" class="button"
            onclick="return confirm('<?php echo esc_js(__('Delete every unused redirect older than this?', 'yolsa')); ?>');">
        <?php esc_html_e('Delete unused', 'yolsa'); ?>
    </button>
</form>
