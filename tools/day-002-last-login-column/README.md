# Day 002 – Last Login Column

Adds a sortable **Last Login** column to **Users → All Users**. Shows a relative time (for example, “3 hours ago”), with the exact date available in the column’s accessible text and as a mouse tooltip. Users without a recorded login show a dash.

## Install

Copy `last-login-column.php` into `wp-content/plugins/last-login-column/` and activate it, or upload the plugin zip.

## Notes

- Tracking starts on activation. Existing users show no recorded login until WordPress emits `wp_login` after a successful `wp_signon()` login. Authentication flows that do not use that WordPress login flow may not update the timestamp.
- Stored in user meta key `wpdt002_last_login` as a Unix timestamp. Invalid or future values are ignored.
- On **Settings → Last Login Column**, enable **Delete saved timestamps when uninstalling this plugin** to remove the metadata when uninstalling. If left unchecked, timestamps remain in user meta after uninstall.
- Sorting uses user metadata. Benchmark the Users screen on sites with very large user directories, where metadata-based sorting may add query cost.
- The plugin includes WordPress personal data export and erasure callbacks for the saved timestamp.
