<?php
/**
 * YoLSA → Help. The screens, the redirects, and the REST API and MCP server,
 * laid out like Splecheh's Help page so the two read alike.
 */

if (!defined('ABSPATH')) {
    exit;
}

$yolsaPre = 'background:#1e1e1e;color:#d4d4d4;padding:1em;border-radius:4px;font-size:13px;overflow:auto;';
$yolsaRest = rest_url('yolsa/v1');
$yolsaCfg = \SeoAudit\McpDownload::configPath();
$yolsaList = 'list-style:disc;padding-left:1.5em;';
?>
<h1><?php esc_html_e('Help', 'yolsa'); ?></h1>

<h2><?php esc_html_e('Table of Contents', 'yolsa'); ?></h2>
<ul style="<?php echo esc_attr($yolsaList); ?>">
    <li><a href="#screens"><?php esc_html_e('The Screens', 'yolsa'); ?></a></li>
    <li>
        <a href="#redirects"><?php esc_html_e('Redirects', 'yolsa'); ?></a>
        <ul style="list-style:circle;padding-left:1.5em;">
            <li><a href="#redirects-auto"><?php esc_html_e('Added by Themselves', 'yolsa'); ?></a></li>
            <li><a href="#redirects-matching"><?php esc_html_e('How Addresses Are Matched', 'yolsa'); ?></a></li>
            <li><a href="#redirects-hits"><?php esc_html_e('Hits and Cleaning Up', 'yolsa'); ?></a></li>
            <li><a href="#redirects-wordpress"><?php esc_html_e('WordPress\'s Own Old-Slug Redirects', 'yolsa'); ?></a></li>
        </ul>
    </li>
    <li>
        <a href="#rest-api-and-mcp"><?php esc_html_e('REST API and MCP Server', 'yolsa'); ?></a>
        <ul style="list-style:circle;padding-left:1.5em;">
            <li><a href="#mcp-how-it-works"><?php esc_html_e('How It Works', 'yolsa'); ?></a></li>
            <li><a href="#mcp-user-and-role"><?php esc_html_e('Which User and Role', 'yolsa'); ?></a></li>
            <li><a href="#mcp-setup"><?php esc_html_e('Setup', 'yolsa'); ?></a></li>
            <li><a href="#mcp-tools"><?php esc_html_e('Tools', 'yolsa'); ?></a></li>
            <li><a href="#mcp-rest-routes"><?php esc_html_e('REST Routes', 'yolsa'); ?></a></li>
        </ul>
    </li>
</ul>

<h2 id="screens"><?php esc_html_e('The Screens', 'yolsa'); ?></h2>
<ul style="<?php echo esc_attr($yolsaList); ?>">
    <li><?php esc_html_e('YoLSA (SEO Audit) — every page and post with its audit: title, meta description, headings, images without alt text, links, and where the keywords appear, with a penalty score. The meta description can be edited there, or written by the AI configured in Settings.', 'yolsa'); ?></li>
    <li><?php esc_html_e('Keyword Audit — how often each keyword is used, and on which pages.', 'yolsa'); ?></li>
    <li><?php esc_html_e('Keyword list — the keywords every audit is measured against, each with its variations.', 'yolsa'); ?></li>
    <li><?php esc_html_e('Indexing — whole kinds of page kept out of search results (media pages, tag, author and date archives, search results, any post type), and the sitemap\'s address.', 'yolsa'); ?></li>
    <li><?php esc_html_e('Redirects — old address → new address; see below.', 'yolsa'); ?></li>
    <li><?php esc_html_e('Settings — the AI provider and its instructions, whether YoLSA writes the title and description tags itself (it stays out when another SEO plugin is active), the delay between crawl requests, and logging.', 'yolsa'); ?></li>
    <li><?php esc_html_e('Self test and Logs — checks that the audit logic works, and what YoLSA recorded (when logging is on).', 'yolsa'); ?></li>
</ul>
<p><?php esc_html_e('Each post also has a YoLSA box in the editor: SEO title, meta description, Open Graph title and description, and whether search engines may index it.', 'yolsa'); ?></p>

<h2 id="redirects"><?php esc_html_e('Redirects', 'yolsa'); ?></h2>
<p>
    <?php esc_html_e('A redirect sends a visitor (and a search engine) from an old address to a new one. Add one under YoLSA → Redirects: the old address as a path ("/old-post/") or the full address, the new one as a path on this site or any http(s) address, and the type.', 'yolsa'); ?>
</p>
<ul style="<?php echo esc_attr($yolsaList); ?>">
    <li><?php esc_html_e('301 — moved for good. The usual choice: search engines move the old address\'s ranking to the new one.', 'yolsa'); ?></li>
    <li><?php esc_html_e('302 / 307 — moved for now; search engines keep the old address.', 'yolsa'); ?></li>
    <li><?php esc_html_e('308 — like 301, and the browser keeps a form\'s POST.', 'yolsa'); ?></li>
    <li><?php esc_html_e('410 — gone, with no new address: search engines drop it faster than a 404.', 'yolsa'); ?></li>
</ul>
<p><?php esc_html_e('Saving an old address that is already listed replaces that redirect. The home page cannot be redirected.', 'yolsa'); ?></p>

<h3 id="redirects-auto"><?php esc_html_e('Added by Themselves', 'yolsa'); ?></h3>
<ul style="<?php echo esc_attr($yolsaList); ?>">
    <li><?php esc_html_e('When a published post or page gets a new address — a new slug, or a page moved under another parent — a 301 from the old address is added, marked "auto" and linked to the post. A renamed page\'s child pages get theirs too.', 'yolsa'); ?></li>
    <li><?php esc_html_e('Only posts and pages. Other content types (products, custom types) get their redirects added by hand above; a developer can add types with the yolsa_redirect_post_types filter.', 'yolsa'); ?></li>
    <li><?php esc_html_e('A first publish, or a save that keeps the address, adds nothing.', 'yolsa'); ?></li>
    <li><?php esc_html_e('No chains: redirects that pointed at the old address are moved on to the new one (a → b, then b → c gives a → c and b → c).', 'yolsa'); ?></li>
    <li><?php esc_html_e('No loops: a post renamed back to an old name takes that name back, and the redirect away from it is removed. The same happens when a new post is published at an address that has a redirect.', 'yolsa'); ?></li>
</ul>

<h3 id="redirects-matching"><?php esc_html_e('How Addresses Are Matched', 'yolsa'); ?></h3>
<p>
    <?php esc_html_e('Addresses are stored as paths on this site, decoded and in lower case, without the trailing slash and without the query string: "/Old-Post/", "/old-post" and "https://this-site/old-post/?utm_source=x" are the same old address, and Latvian letters match whether written as "ā" or "%C4%81". The language prefix is part of the address ("/en/colours" is not "/colours"). A visitor\'s query string is passed on to the new address. Redirects are checked before WordPress\'s own redirects, on every front-end request, with one indexed lookup cached in the object cache.', 'yolsa'); ?>
</p>

<h3 id="redirects-hits"><?php esc_html_e('Hits and Cleaning Up', 'yolsa'); ?></h3>
<p>
    <?php esc_html_e('Every redirect shows when it was created, how often it was followed and when last. Logged-in editors and administrators are redirected but not counted: that is testing. "Never used" lists the redirects nobody has followed; "Delete unused" removes those older than the number of days you give (180 by default). The list can be searched, filtered by how it was added and by type, and sorted by any column.', 'yolsa'); ?>
</p>

<h3 id="redirects-wordpress"><?php esc_html_e('WordPress\'s Own Old-Slug Redirects', 'yolsa'); ?></h3>
<p>
    <?php esc_html_e('WordPress itself remembers a post\'s old slugs and redirects them, invisibly and without counting. It does that for posts only, not for pages or a page moved under another parent, and it cannot redirect an address of your choosing. YoLSA\'s redirects are checked first; WordPress\'s stay as a fallback.', 'yolsa'); ?>
</p>

<h2 id="rest-api-and-mcp"><?php esc_html_e('REST API and MCP Server', 'yolsa'); ?></h2>
<p>
    <?php esc_html_e('What these screens do can also be done from outside the admin: through the REST API at the address below, or by an AI agent (Claude Code, Claude Desktop or any other MCP client) through the MCP server that comes with the plugin. A typical job: "Find the posts without a meta description and write one for each."', 'yolsa'); ?>
</p>
<pre style="<?php echo esc_attr($yolsaPre); ?>"><?php echo esc_html($yolsaRest); ?></pre>

<h3 id="mcp-how-it-works"><?php esc_html_e('How It Works', 'yolsa'); ?></h3>
<ol style="padding-left:1.5em;">
    <li><?php esc_html_e('The MCP server is a small Node program in the plugin\'s mcp/ folder. It does not run on the website: the AI client starts it on the computer the agent works on and talks to it over standard input and output.', 'yolsa'); ?></li>
    <li><?php esc_html_e('The agent never logs in. The MCP server does, on its behalf: every tool call becomes a REST request to this site, signed with the username and Application Password from the server\'s config file.', 'yolsa'); ?></li>
    <li><?php esc_html_e('WordPress treats those requests like that user working in the admin: the same permission checks apply, and the same code runs as on these screens.', 'yolsa'); ?></li>
</ol>
<p><?php esc_html_e('So the agent can do exactly what that user can do — no more. To stop it, revoke the Application Password (or delete the user).', 'yolsa'); ?></p>

<h3 id="mcp-user-and-role"><?php esc_html_e('Which User and Role', 'yolsa'); ?></h3>
<p><?php esc_html_e('Create a separate user for the agent (for example "seo-bot") rather than using your own account, so its changes carry its name and it can be switched off on its own. The same user can serve Splecheh\'s MCP server too, with an Application Password for each.', 'yolsa'); ?></p>
<table class="widefat striped" style="max-width:900px;">
    <thead>
    <tr>
        <th><?php esc_html_e('Role', 'yolsa'); ?></th>
        <th><?php esc_html_e('What the agent can do', 'yolsa'); ?></th>
    </tr>
    </thead>
    <tbody>
    <tr>
        <td><strong><?php esc_html_e('Editor (recommended)', 'yolsa'); ?></strong></td>
        <td><?php esc_html_e('Everything the tools offer: read and change any post\'s SEO fields, audit pages, ask for meta descriptions, and manage the redirects.', 'yolsa'); ?></td>
    </tr>
    <tr>
        <td><?php esc_html_e('Administrator', 'yolsa'); ?></td>
        <td><?php esc_html_e('The same — and an administrator\'s Application Password can change anything on the site through the REST API (users, plugins, settings), so prefer Editor.', 'yolsa'); ?></td>
    </tr>
    <tr>
        <td><?php esc_html_e('Author / Contributor', 'yolsa'); ?></td>
        <td><?php esc_html_e('Not suitable: they can only change their own posts and cannot touch redirects.', 'yolsa'); ?></td>
    </tr>
    </tbody>
</table>
<p><?php esc_html_e('Changes the agent makes go live straight away, as when you save the YoLSA box. generate_meta_description only suggests; nothing is saved until update_post_seo is called.', 'yolsa'); ?></p>

<h3 id="mcp-setup"><?php esc_html_e('Setup', 'yolsa'); ?></h3>
<ol style="padding-left:1.5em;">
    <li><?php esc_html_e('Create the user (Users → Add New) with the Editor role, or use the one you already have for Splecheh.', 'yolsa'); ?></li>
    <li><?php esc_html_e('Edit that user\'s profile and, under "Application Passwords", add one named e.g. "YoLSA MCP". Copy the password: WordPress shows it only once. Application Passwords only work over HTTPS (or on a site whose environment type is "local").', 'yolsa'); ?></li>
    <li>
        <?php esc_html_e('Download the MCP server to the computer the agent runs on and unzip it, for example into your home folder. The zip holds the server, a README with these steps, and a config template with this site\'s address filled in (never a password).', 'yolsa'); ?>
        <p><a class="button button-primary" href="<?php echo esc_url(\SeoAudit\McpDownload::url()); ?>"><?php esc_html_e('Download MCP server', 'yolsa'); ?></a></p>
        <?php esc_html_e('Then install its dependencies once (Node 18 or newer):', 'yolsa'); ?>
        <pre style="<?php echo esc_attr($yolsaPre); ?>">cd ~/yolsa-mcp &amp;&amp; npm install</pre>
    </li>
    <li>
        <?php esc_html_e('Copy the config template to a place only you can read, then fill in the user\'s login as "username" and the Application Password as "password":', 'yolsa'); ?>
        <pre style="<?php echo esc_attr($yolsaPre); ?>">mkdir -p ~/.config/yolsa-mcp
cp ~/yolsa-mcp/<?php echo esc_html(\SeoAudit\McpDownload::configName()); ?>.example <?php echo esc_html($yolsaCfg); ?>

chmod 600 <?php echo esc_html($yolsaCfg); ?></pre>
        <pre style="<?php echo esc_attr($yolsaPre); ?>"><?php echo esc_html('{"url": "' . home_url() . '", "username": "seo-bot", "password": "xxxx xxxx xxxx xxxx xxxx xxxx"}'); ?></pre>
        <?php esc_html_e('Instead of a file, the environment variables YOLSA_URL, YOLSA_USERNAME and YOLSA_APP_PASSWORD work too. Keep the password out of git and out of shared settings files.', 'yolsa'); ?>
    </li>
    <li>
        <?php esc_html_e('Register the server with the AI client. For Claude Code:', 'yolsa'); ?>
        <pre style="<?php echo esc_attr($yolsaPre); ?>">claude mcp add yolsa -e YOLSA_CONFIG=<?php echo esc_html($yolsaCfg); ?> -- node ~/yolsa-mcp/server.js</pre>
        <?php esc_html_e('Other MCP clients take the same command and environment variable in their own config. For several sites, register one server per site, each with its own config file and name (e.g. yolsa-gudlenieks).', 'yolsa'); ?>
    </li>
    <li><?php esc_html_e('Check it: ask the agent for the YoLSA status. "HTTP 401" means the username or password is wrong; "HTTP 403" that the user\'s role may not do that.', 'yolsa'); ?></li>
    <li><?php esc_html_e('After updating the plugin, download the server again, run npm install, and restart it in the AI client (Claude Code: /mcp, then reconnect) so the agent sees the new tools.', 'yolsa'); ?></li>
</ol>

<h3 id="mcp-tools"><?php esc_html_e('Tools', 'yolsa'); ?></h3>
<ul style="<?php echo esc_attr($yolsaList); ?>">
    <li><?php esc_html_e('yolsa_status — version, whether YoLSA writes the tags, what is hidden from search engines, the sitemap, redirect counts.', 'yolsa'); ?></li>
    <li><?php esc_html_e('list_posts — published posts with SEO title, meta description and robots; missing=description / title / both finds the gaps.', 'yolsa'); ?></li>
    <li><?php esc_html_e('get_post — one post\'s SEO fields, keywords and last audit.', 'yolsa'); ?></li>
    <li><?php esc_html_e('update_post_seo — sets SEO title, meta description, Open Graph title and description, and robots (index / noindex / default). Changes the post\'s SEO fields, not its content.', 'yolsa'); ?></li>
    <li><?php esc_html_e('audit_post — audits the published page (force=true ignores the stored report).', 'yolsa'); ?></li>
    <li><?php esc_html_e('generate_meta_description — a suggestion from the AI configured in Settings; nothing is saved.', 'yolsa'); ?></li>
    <li><?php esc_html_e('list_redirects, resolve_redirect, add_redirect, delete_redirect, delete_unused_redirects — the Redirects page.', 'yolsa'); ?></li>
</ul>

<h3 id="mcp-rest-routes"><?php esc_html_e('REST Routes', 'yolsa'); ?></h3>
<p><?php esc_html_e('For scripts that use the API directly, with Basic authentication (username and Application Password).', 'yolsa'); ?></p>
<pre style="<?php echo esc_attr($yolsaPre); ?>">GET    /status
GET    /posts?missing=description|title|both&amp;search=&amp;post_type=&amp;per_page=&amp;page=
GET    /posts/{id}
POST   /posts/{id}                          {"meta_title": "…", "meta_description": "…", "og_title": "…", "og_description": "…", "robots": "index|noindex|default"}
POST   /posts/{id}/audit                    {"force": false}
POST   /posts/{id}/meta-description/generate {"keywords": ["…"], "force_keyword": false}
GET    /redirects?s=&amp;origin=auto|manual&amp;status=&amp;unused=1&amp;orderby=source|target|status|origin|created|hits|last_hit&amp;order=asc|desc&amp;page=&amp;per_page=50|100|200|500
POST   /redirects                           {"source": "/old/", "target": "/new/", "status": 301}
DELETE /redirects/{id}
POST   /redirects/delete-unused             {"days": 180}
GET    /redirects/resolve?url=/old/</pre>
<pre style="<?php echo esc_attr($yolsaPre); ?>">curl -u 'seo-bot:xxxx xxxx xxxx xxxx xxxx xxxx' <?php echo esc_html($yolsaRest); ?>/status</pre>
