<?php

namespace SeoAudit;

/**
 * "Download MCP server" on the Help page: a zip of the plugin's mcp/ folder
 * (without node_modules), a README with this site's setup commands, and a
 * config template with this site's address. The password is left empty: an
 * Application Password never goes into a download.
 *
 * The same idea as Splecheh's download, so the two servers are set up alike.
 */
class McpDownload
{
    const ACTION = 'yolsa_download_mcp';

    /** Files of mcp/ that go into the zip. */
    const FILES = ['server.js', 'package.json', 'package-lock.json'];

    public static function init(): void
    {
        add_action('admin_post_' . self::ACTION, [self::class, 'handle']);
    }

    public static function url(): string
    {
        return wp_nonce_url(admin_url('admin-post.php?action=' . self::ACTION), self::ACTION);
    }

    /** File name of the config for this site, e.g. "gudlenieks.lv.json". */
    public static function configName(): string
    {
        $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);

        return sanitize_file_name('' !== $host ? $host : 'site') . '.json';
    }

    /** Where the README and Help page suggest keeping the config. */
    public static function configPath(): string
    {
        return '~/.config/yolsa-mcp/' . self::configName();
    }

    /** admin-post handler: sends the zip. */
    public static function handle(): void
    {
        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('You are not allowed to download the MCP server.', 'yolsa'), 403);
        }

        check_admin_referer(self::ACTION);

        $zipPath = self::build();

        if (is_wp_error($zipPath)) {
            wp_die(esc_html($zipPath->get_error_message()), 500);
        }

        nocache_headers();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="yolsa-mcp-' . YOLSA_VERSION . '.zip"');
        header('Content-Length: ' . filesize($zipPath));
        readfile($zipPath);
        wp_delete_file($zipPath);
        exit;
    }

    /**
     * Builds the zip in a temporary file and returns its path.
     *
     * @return string|\WP_Error
     */
    public static function build()
    {
        if (!class_exists('ZipArchive')) {
            return new \WP_Error('yolsa_no_zip', __('The PHP zip extension is not installed on this server, so the MCP server cannot be packed. Copy the mcp/ folder of the plugin instead.', 'yolsa'));
        }

        $path = wp_tempnam('yolsa-mcp.zip');
        $zip = new \ZipArchive();

        if (true !== $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE)) {
            return new \WP_Error('yolsa_zip_failed', __('Could not create the zip file.', 'yolsa'));
        }

        foreach (self::FILES as $file) {
            $source = YOLSA_PLUGIN_DIR . 'mcp/' . $file;

            if (!is_readable($source)) {
                $zip->close();
                wp_delete_file($path);

                /* translators: %s: file name */
                return new \WP_Error('yolsa_zip_failed', sprintf(__('mcp/%s is missing from the plugin.', 'yolsa'), $file));
            }

            $zip->addFile($source, 'yolsa-mcp/' . $file);
        }

        $zip->addFromString('yolsa-mcp/README.md', self::readme());
        $zip->addFromString('yolsa-mcp/' . self::configName() . '.example', self::configTemplate());
        $zip->close();

        return $path;
    }

    /** The config file, with this site's address and the login left to fill in. */
    public static function configTemplate(): string
    {
        return (string) wp_json_encode(
            ['url' => home_url(), 'username' => '', 'password' => ''],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
        ) . "\n";
    }

    /** Setup steps with this site's address and file names filled in. */
    public static function readme(): string
    {
        $site = home_url();
        $config = self::configName();
        $configPath = self::configPath();
        $help = admin_url('admin.php?page=yolsa-help#rest-api-and-mcp');
        $version = YOLSA_VERSION;

        return <<<MD
# YoLSA MCP server

Lets an AI agent (Claude Code, Claude Desktop or any other MCP client) use YoLSA on
{$site}: find posts without a meta description, read and set SEO titles, descriptions
and robots, audit pages, and manage redirects.

Downloaded from YoLSA {$version}. The full guide, including which user and role to use,
is on the site's YoLSA Help page: {$help}

## Setup

1. On the site, create a user for the agent with the **Editor** role, and under
   **Application Passwords** in its profile add one. Copy it: it is shown once.
   (A Splecheh bot user works too: one user can have a password for each.)

2. Install the dependencies (Node 18 or newer), from this folder:

   ```bash
   npm install
   ```

3. Fill in the config and put it where only you can read it:

   ```bash
   mkdir -p ~/.config/yolsa-mcp
   cp {$config}.example {$configPath}
   chmod 600 {$configPath}
   ```

   Then edit `{$configPath}`: `username` is the user's login, `password` the
   Application Password. Keep it out of git.

4. Register the server with the client. For Claude Code, from this folder:

   ```bash
   claude mcp add yolsa -e YOLSA_CONFIG={$configPath} -- node "\$(pwd)/server.js"
   ```

   Other clients: command `node`, argument the full path to `server.js`, environment
   variable `YOLSA_CONFIG` as above.

5. Ask the agent for the YoLSA status. `HTTP 401`: wrong username or password.
   `HTTP 403`: the user's role may not do that.

After the plugin is updated, download the server again, run `npm install`, and restart
it in the client (Claude Code: `/mcp`, then reconnect).

MD;
    }
}
