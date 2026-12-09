<?php
/**
 * Plugin Name: YoLSA - Your Local SEO Auditor
 * Plugin URI:
 * Description: Local SEO auditing tool with keyword tracking and AI-generated meta descriptions.
 * Version: 1.20.0
 * Author:
 * Text Domain: yolsa
 * Requires at least: 6.0
 * Requires PHP: 8.0
 */

if (!defined('ABSPATH')) {
    exit;
}

define('YOLSA_VERSION', '1.20.0');
define('YOLSA_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('YOLSA_PLUGIN_URL', plugin_dir_url(__FILE__));
define('YOLSA_UPLOAD_DIR', WP_CONTENT_DIR . '/uploads/yolsa');
define('YOLSA_REPORT_DIR', WP_CONTENT_DIR . '/uploads/yolsa');
define('YOLSA_REPORT_URL', WP_CONTENT_URL . '/uploads/yolsa');

if (!defined('YOLSA_LOG_PATH')) {
    // Under uploads/, never inside the plugin directory: WordPress deletes and
    // re-extracts that folder on every update, which would take the logs with it.
    $yolsa_uploads = wp_upload_dir();
    define('YOLSA_LOG_PATH', str_replace('\\', '/', $yolsa_uploads['basedir']) . '/yolsa-logs/');
    unset($yolsa_uploads);
}

$autoload = YOLSA_PLUGIN_DIR . 'vendor/autoload.php';
if (!file_exists($autoload)) {
    add_action('admin_notices', function () {
        echo '<div class="notice notice-error"><p><strong>YoLSA:</strong> Run <code>composer install</code> in the plugin directory before activating.</p></div>';
    });
    return;
}

require_once $autoload;
// Required explicitly: Composer's files autoload runs only one copy of this
// package per request, so the version gate would never see the others.
require_once YOLSA_PLUGIN_DIR . 'vendor/lauzis/wp-plugin-packages/bootstrap.php';

add_action('after_setup_theme', function () {
    \Carbon_Fields\Carbon_Fields::boot();
});

// Carbon Fields fires this on `init` at priority 0, so the callback has to be
// attached before `init` runs — not from inside an `init` callback.
// Registration order is menu order: Carbon appends each container's page as it
// is declared. Settings goes last on purpose — it is the screen a person needs
// least often, and the working screens should not be below it.
// Nothing left booked behind us.
register_deactivation_hook(__FILE__, ['\SeoAudit\Sitemap', 'unscheduleRebuild']);

add_action('carbon_fields_register_fields', ['\SeoAudit\KeywordList', 'register']);
add_action('carbon_fields_register_fields', ['\SeoAudit\Indexing', 'register']);
add_action('admin_init', ['\SeoAudit\Indexing', 'seedDefaults']);
add_action('carbon_fields_register_fields', ['\SeoAudit\Settings', 'register']);
add_action('carbon_fields_register_fields', ['\SeoAudit\SeoMetaBox', 'register']);
add_action('carbon_fields_register_fields', ['\SeoAudit\TermSeoBox', 'register']);
add_action('carbon_fields_register_fields', ['\SeoAudit\KeywordList', 'registerPostMeta']);

// The Slack test button answers over admin-ajax, which never renders the
// settings page, so its endpoint is registered on every admin request.
if (is_admin()) {
    add_action('admin_init', static function (): void {
        $tester = \SeoAudit\Logs::slackTester();

        if ($tester) {
            $tester->boot();
        }
    });
}

add_action('plugins_loaded', function () {
    $init = new \SeoAudit\Init();
    add_action('init', [$init, 'init']);
    // Not from Init::init: core builds its sitemaps on `init` at the same
    // priority, before that runs, so the filters deciding which sections exist
    // (the author one, whether sitemaps are on at all) would come too late.
    \SeoAudit\Sitemap::init();
    // Its hooks fire on save_post and template_redirect, after init.
    \SeoAudit\Redirects::init();
    \SeoAudit\RestController::init();
    \SeoAudit\McpDownload::init();
    add_filter(
        'plugin_action_links_' . plugin_basename(__FILE__),
        ['\SeoAudit\Init', 'add_settings_link_to_plugin_list']
    );
});

register_activation_hook(__FILE__, function () {
    wp_mkdir_p(YOLSA_UPLOAD_DIR);
    \SeoAudit\Redirects::maybeInstall();
});

// The plugin's version in the admin footer, beside WordPress's own — the first
// thing worth knowing about a page misbehaving is which version drew it.
add_action( 'admin_init', static function () {
    if ( ! class_exists( '\\Lauzis\\WpPackages\\Admin\\Footer' ) ) {
        return;
    }

    \Lauzis\WpPackages\Admin\Footer::show(
        'yolsa',
        array(
            'name'    => 'YoLSA',
            'version' => defined( 'YOLSA_VERSION' ) ? YOLSA_VERSION : '',
        )
    );
} );

/**
 * Prints the breadcrumb trail (\SeoAudit\Breadcrumbs), the way
 * yoast_breadcrumb() does, so a theme can call whichever exists.
 *
 * Nothing at all on the front page, or while another SEO plugin owns the head.
 *
 * @param string $before  Markup before the trail, e.g. an opening <nav>.
 * @param string $after   Markup after it.
 * @param bool   $display False to return the markup instead.
 * @return string
 */
function yolsa_breadcrumb(string $before = '', string $after = '', bool $display = true): string
{
    $trail = \SeoAudit\SeoMeta::shouldOutput() ? \SeoAudit\Breadcrumbs::render() : '';
    $html = '' === $trail ? '' : $before . $trail . $after;

    if ($display) {
        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in render(); $before/$after are the theme's own markup.
    }

    return $html;
}
