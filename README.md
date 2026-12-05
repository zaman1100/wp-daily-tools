# WP Daily Tools

A collection of small, independent WordPress plugins. Each tool lives in its own folder under `tools/`, so you can install only the features you need.

## Tools

| Day | Tool | What it does |
| --- | --- | --- |
| 001 | [Quick Duplicate](tools/day-001-quick-duplicate/) | Create draft copies of posts, pages and supported custom post types |
| 002 | [Last Login Column](tools/day-002-last-login-column/) | Add a sortable last-login column to the Users screen |
| 003 | [Trim Emojis & Embeds](tools/day-003-trim-emojis-embeds/) | Remove WordPress emoji and embed assets from the front end |
| 004 | [Maintenance Toggle](tools/day-004-maintenance-toggle/) | Toggle maintenance mode from the admin bar |
| 005 | [GitHub Repos Shortcode](tools/day-005-github-repos-shortcode/) | Display a GitHub user's public repositories with a shortcode |
| 006 | [Simple Login Lockout](tools/day-006-simple-login-lockout/) | Temporarily block repeated failed login attempts |
| 007 | [Redirects & 404 Log](tools/day-007-redirects-404-log/) | Log 404 requests and create redirects |
| 008 | [Database Cleanup](tools/day-008-database-cleanup/) | Remove selected revisions, trashed content, spam and expired transients |
| 009 | [Simple Hardening](tools/day-009-simple-hardening/) | Apply selected WordPress hardening options |

## Install a tool

1. Open the tool's folder and read its README (or `readme.txt`) for its features, settings and requirements.
2. Download that tool's folder, or copy it into `wp-content/plugins/` on your site.
3. In WordPress, go to **Plugins → Installed Plugins** and activate it.

Each tool is a separate plugin. You do not need to install the whole repository. If you make a ZIP for upload through WordPress, keep the tool's folder as the ZIP's top-level directory.

## Requirements and compatibility

The tools target WordPress 5.8+ and PHP 7.4+, unless a tool's own documentation says otherwise. Compatibility can vary by WordPress setup, theme and other plugins; review the tool instructions and try it on a staging site before using it on a production site.

Tools that change login, maintenance, security or database behavior can affect site access or content. Keep a current backup and make sure you can access the site files before enabling those tools.

## Conventions

- One folder per tool: `tools/day-NNN-slug/`
- Keep each tool independent, with no shared runtime dependency.
- Use the `wpdtNNN_` prefix for functions and hooks.

## License

GPL-2.0-or-later. See [GNU GPL version 2](https://www.gnu.org/licenses/old-licenses/gpl-2.0.html).
