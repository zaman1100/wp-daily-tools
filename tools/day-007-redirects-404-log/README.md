# Day 007 – Redirects & 404 Log

Find missing front-end URLs visitors request and create redirects from the log.

Open **Tools → Redirects & 404s**.

- **404 Log:** records normalized URL paths from eligible front-end GET and HEAD requests that WordPress resolves to a 404. It stores a hit count, first and last seen times, and the last referrer origin and path. Incoming query strings and fragments are not stored or carried to a destination. A query string or fragment explicitly entered in the destination is kept.
- **Redirects:** add exact redirects with status 301, 302, 307, or 308. A redirect created from a log row removes that exact path from the log.
- **Wildcards:** use a source such as `/old-blog/*` and a destination such as `/news/*`. The longest matching wildcard prefix wins. The wildcard can match the base path and nested paths.
- **Export CSV:** export the stored 404 log.

## Install

Copy the `redirects-404-log` folder into `wp-content/plugins/` and activate it, or upload the plugin zip.

## Notes

- Matching ignores letter case, query strings, and trailing slashes. Incoming query strings are discarded and are not appended to destinations.
- Redirect rules run early in WordPress's front-end request handling, before template output. They can apply to paths that would otherwise display a page.
- Targets can be a path on this site (such as `/new-page`) or a full `http(s)` URL.
- The plugin simulates current exact sources and representative wildcard paths, and rejects new rules when those checks find a loop or a chain over 20 redirects (exactly 20 are allowed). Unusual wildcard-specific cycles and rules changed by the `wpdt007r_redirect_target` filter may not be detected.
- The log does not store IP addresses or user agents. It stores the missing path, counts, dates, and referrer origin and path; referrer query strings and fragments are removed.
- Only front-end GET and HEAD 404 requests are considered. Paths longer than 191 bytes are skipped.
- Retention is a soft limit: the plugin trims old rows periodically to the configured maximum (1,000 by default, minimum 100). The admin page displays up to 300 rows, ordered by hit count.
- Page caching plugins may serve cached content before WordPress checks redirects; clear the cache after adding or changing a rule.
- Deleting the plugin removes its redirect and log tables.

## Hooks

| Hook | Type | Purpose |
| --- | --- | --- |
| `wpdt007r_should_log` | filter | Return `false` to skip logging a path, such as bot or known junk URLs. |
| `wpdt007r_max_log` | filter | Set the soft retention limit (default 1,000; minimum 100). |
| `wpdt007r_redirect_target` | filter | Change the final redirect URL, or return an empty value to cancel the redirect. |
