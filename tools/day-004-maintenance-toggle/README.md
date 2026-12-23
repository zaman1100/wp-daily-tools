# Day 004 – Maintenance Toggle

Turn maintenance mode on or off from the admin bar or the Maintenance Mode settings page.

- **ON:** front-end visitors who cannot bypass maintenance receive a 503 response with a `Retry-After` header.
- **OFF:** the site behaves as usual.
- Users with the `manage_options` capability can always browse. Other roles can be granted access in Settings → Maintenance Mode. If no additional roles are selected, only users with `manage_options` can bypass maintenance.
- The admin bar item turns red while maintenance mode is on.

## Install

Copy `maintenance-toggle.php` into `wp-content/plugins/maintenance-toggle/` and activate it, or upload the plugin zip.

## Configure

Open **Settings → Maintenance Mode** to set the visitor message and choose additional roles that may bypass maintenance. The plugin always lets users with `manage_options` through. If you clear every role checkbox, all other signed-in users receive the maintenance response too.

The admin bar link opens the same settings page. Changing the mode uses a nonce-protected POST action; merely visiting a link cannot switch it.

## Notes

- `wp-login.php`, `wp-admin`, AJAX, cron and the REST API are not blocked.
- Full-page caches, reverse proxies and CDNs may serve a cached response or bypass WordPress entirely. Purge their caches after changing modes and configure them to respect the origin's 503 response.
- State is stored in `wpdt004_maintenance_on`; the message and bypass roles use `wpdt004_message` and `wpdt004_allowed_roles`.
- On uninstall, `uninstall.php` removes these three options.
- The visitor message is plain text and keeps line breaks. Messages supplied by the `wpdt004_message` filter are sanitized as post content before display.
- The `Retry-After` filter defaults to 3600 seconds and is clamped to 60–86400 seconds.

## Quick verification

1. Enable maintenance mode and request a front-end page while logged out; confirm the response is 503 and includes `Retry-After`.
2. Confirm a user with `manage_options` can still browse. If another role is selected as a bypass role, confirm that role can browse too.
3. Confirm the settings page requires `manage_options`, and mode changes only occur through the nonce-protected form.
4. Disable maintenance mode and confirm normal front-end responses return.
5. If a page cache, reverse proxy or CDN is active, purge it and repeat the visitor check.

## Hooks

| Hook | Type | Purpose |
|---|---|---|
| `wpdt004_message` | filter | Programmatically change the visitor message |
| `wpdt004_retry_after` | filter | Change the retry delay before it is clamped to 60–86400 seconds |
