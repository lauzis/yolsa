#!/usr/bin/env node
// MCP server for YoLSA. It talks to a WordPress site through the plugin's
// REST routes (/wp-json/yolsa/v1/*), so every tool runs the same code as the
// YoLSA screens in the admin. Configure with either
//   YOLSA_CONFIG=/path/to/site.json   ({"url", "username", "password"})
// or YOLSA_URL, YOLSA_USERNAME and YOLSA_APP_PASSWORD
// (an Application Password of an Editor, see the plugin's Help page).
import { readFileSync } from 'node:fs';
import { homedir } from 'node:os';
import { McpServer } from '@modelcontextprotocol/sdk/server/mcp.js';
import { StdioServerTransport } from '@modelcontextprotocol/sdk/server/stdio.js';
import { z } from 'zod';

function loadConfig() {
  let cfg = {};
  // A config path written in a client's JSON settings reaches us with ~ unexpanded.
  const file = (process.env.YOLSA_CONFIG || '').replace(/^~(?=\/|$)/, homedir());
  if (file) cfg = JSON.parse(readFileSync(file, 'utf8'));
  const url = process.env.YOLSA_URL || cfg.url;
  const username = process.env.YOLSA_USERNAME || cfg.username;
  const password = process.env.YOLSA_APP_PASSWORD || cfg.password;
  if (!url || !username || !password) {
    throw new Error('Set YOLSA_CONFIG, or YOLSA_URL + YOLSA_USERNAME + YOLSA_APP_PASSWORD.');
  }
  return { base: url.replace(/\/+$/, '') + '/wp-json/yolsa/v1', auth: 'Basic ' + Buffer.from(`${username}:${password}`).toString('base64') };
}

const cfg = loadConfig();

async function call(method, path, { query, body } = {}) {
  const url = new URL(cfg.base + path);
  for (const [k, v] of Object.entries(query || {})) {
    if (v !== undefined && v !== null && v !== '') url.searchParams.set(k, String(v));
  }
  let res;
  try {
    res = await fetch(url, {
      method,
      headers: { Authorization: cfg.auth, Accept: 'application/json', ...(body ? { 'Content-Type': 'application/json' } : {}) },
      body: body ? JSON.stringify(body) : undefined,
      // An audit crawls the page; a meta description asks an AI. Seconds to a minute or two.
      signal: AbortSignal.timeout(Number(process.env.YOLSA_TIMEOUT_MS || 180000)),
    });
  } catch (e) {
    return { content: [{ type: 'text', text: `Request failed: ${e.message}` }], isError: true };
  }
  const text = await res.text();
  let data;
  try { data = JSON.parse(text); } catch { data = text; }
  if (!res.ok) {
    const msg = data && data.message ? data.message : String(text).slice(0, 500);
    return { content: [{ type: 'text', text: `HTTP ${res.status}: ${msg}` }], isError: true };
  }
  return { content: [{ type: 'text', text: JSON.stringify(data, null, 2) }] };
}

const server = new McpServer({ name: 'yolsa', version: '0.1.0' });

const postId = z.number().int().positive().describe('WordPress post ID');
const redirectStatus = z.union([z.literal(301), z.literal(302), z.literal(307), z.literal(308), z.literal(410)]);
const ro = { readOnlyHint: true };

server.registerTool('yolsa_status', {
  description: 'YoLSA version and settings: whether it writes the SEO tags (or another SEO plugin does), which post types, taxonomies and archives are hidden from search engines, the sitemap address, how many audit reports exist, and redirect counts.',
  annotations: ro,
}, () => call('GET', '/status'));

server.registerTool('list_posts', {
  description: 'Published posts and pages (every language) with their SEO title, meta description (and its length) and whether they are hidden from search engines. missing="description" lists the ones without a meta description, "title" without an SEO title, "both" without either. Newest first.',
  inputSchema: {
    missing: z.enum(['description', 'title', 'both']).optional(),
    search: z.string().optional().describe('Words in the title or content'),
    post_type: z.string().optional().describe('e.g. "post" or "page"; default every type with its own address'),
    per_page: z.number().int().min(1).max(200).default(20),
    page: z.number().int().min(1).default(1),
  },
  annotations: ro,
}, (a) => call('GET', '/posts', { query: a }));

server.registerTool('get_post', {
  description: 'One post\'s SEO fields: SEO title, meta description, Open Graph title and description, robots choice (index / noindex / default), its keywords and the last audit report (null when never audited). An SEO title may hold Yoast-style placeholders such as %%sep%% and %%sitename%%, which YoLSA fills in.',
  inputSchema: { post_id: postId },
  annotations: ro,
}, ({ post_id }) => call('GET', `/posts/${post_id}`));

server.registerTool('update_post_seo', {
  description: 'CHANGES THE POST\'S SEO FIELDS (not its content). Only the fields given are changed; an empty string clears one. robots: "noindex" hides the post from search engines, "index" always allows it, "default" follows the post type\'s setting. Meta descriptions read best at about 120–160 characters, in the post\'s language.',
  inputSchema: {
    post_id: postId,
    meta_title: z.string().optional(),
    meta_description: z.string().optional(),
    og_title: z.string().optional(),
    og_description: z.string().optional(),
    robots: z.enum(['index', 'noindex', 'default']).optional(),
  },
  annotations: { readOnlyHint: false, destructiveHint: false, idempotentHint: true },
}, ({ post_id, ...body }) => call('POST', `/posts/${post_id}`, { body }));

server.registerTool('audit_post', {
  description: 'Audits the published page: fetches it and counts headings, links, images without alt text, title and description, and where the keywords appear. Uses the stored report when there is one, unless force=true.',
  inputSchema: { post_id: postId, force: z.boolean().default(false) },
  annotations: { readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: true },
}, ({ post_id, force }) => call('POST', `/posts/${post_id}/audit`, { body: { force } }));

server.registerTool('generate_meta_description', {
  description: 'Asks the AI configured in YoLSA\'s settings for a meta description of the post, in its language. Only a suggestion: nothing is saved — use update_post_seo to keep it. You can also write one yourself from get_post and the page.',
  inputSchema: {
    post_id: postId,
    keywords: z.array(z.string()).optional().describe('Words the description should contain'),
    force_keyword: z.boolean().default(false).describe('Insist on the keywords appearing'),
  },
  annotations: { readOnlyHint: true, openWorldHint: true },
}, ({ post_id, ...body }) => call('POST', `/posts/${post_id}/meta-description/generate`, { body }));

server.registerTool('list_redirects', {
  description: 'The redirects (old address → new address) with type, how they were added ("auto" when a published post\'s address changed, "manual" by hand), creation date, hits and last hit. Hits do not count logged-in editors and admins.',
  inputSchema: {
    s: z.string().optional().describe('Search the old and new address'),
    origin: z.enum(['auto', 'manual']).optional(),
    status: redirectStatus.optional(),
    unused: z.boolean().optional().describe('Only redirects nobody has followed'),
    orderby: z.enum(['source', 'target', 'status', 'origin', 'created', 'hits', 'last_hit']).default('created'),
    order: z.enum(['asc', 'desc']).default('desc'),
    per_page: z.union([z.literal(50), z.literal(100), z.literal(200), z.literal(500)]).default(100),
    page: z.number().int().min(1).default(1),
  },
  annotations: ro,
}, (a) => call('GET', '/redirects', { query: { ...a, unused: a.unused ? 1 : undefined } }));

server.registerTool('resolve_redirect', {
  description: 'Which redirect, if any, a visit to an address on this site would follow. Use it before adding one. Not counted as a hit.',
  inputSchema: { url: z.string().describe('A path ("/old-post/") or a full address on this site') },
  annotations: ro,
}, ({ url }) => call('GET', '/redirects/resolve', { query: { url } }));

server.registerTool('add_redirect', {
  description: 'Adds a redirect, or replaces the one with the same old address. source: a path or address on this site (case, trailing slash and query string do not matter). target: a path on this site or a full http(s) address; leave it out for 410 (gone). Redirects that pointed at the old address are moved on to the new one, so no chains form.',
  inputSchema: {
    source: z.string(),
    target: z.string().optional(),
    status: redirectStatus.default(301).describe('301 permanent (default), 302/307 temporary, 308 permanent, 410 gone'),
  },
  annotations: { readOnlyHint: false, destructiveHint: false, idempotentHint: true },
}, (a) => call('POST', '/redirects', { body: a }));

server.registerTool('delete_redirect', {
  description: 'Deletes one redirect by its id (from list_redirects).',
  inputSchema: { id: z.number().int().positive() },
  annotations: { readOnlyHint: false, destructiveHint: true, idempotentHint: true },
}, ({ id }) => call('DELETE', `/redirects/${id}`));

server.registerTool('delete_unused_redirects', {
  description: 'Deletes every redirect that was never followed and is older than the given number of days (default 180). Check list_redirects with unused=true first.',
  inputSchema: { days: z.number().int().min(0).default(180) },
  annotations: { readOnlyHint: false, destructiveHint: true },
}, ({ days }) => call('POST', '/redirects/delete-unused', { body: { days } }));

await server.connect(new StdioServerTransport());
