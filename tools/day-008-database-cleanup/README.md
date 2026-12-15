# Day 008 – Database Cleanup

Review common WordPress database cleanup candidates and remove them in bounded batches from **Tools → Database Cleanup**.

| Item | What is counted and removed |
|---|---|
| Old post revisions | Revisions older than 30 days by default. Newer revisions are kept. |
| Auto-drafts | Drafts older than 7 days by default, only when title is blank or WordPress's default placeholder and content, excerpt, and filtered content are blank. |
| Trashed posts and pages | Trashed `post` and `page` records by default. Attachments and custom post types are excluded unless enabled with a filter. |
| Spam comments | Comments marked as spam. |
| Trashed comments | Comments in the comment trash. |
| Expired transients | Expired database-backed transients. On a multisite network's main site, the count and cleanup also include network-wide site transients. |
| Orphaned post meta | Post metadata whose post no longer exists. |

## Install

Copy `database-cleanup.php` into `wp-content/plugins/database-cleanup/` and activate it, or upload the plugin zip.

## Notes

- Back up first. Deleted posts, comments, and metadata cannot be restored.
- Each cleanup is bounded by the batch-size setting. It defaults to 500 rows, has a minimum of 50 and a maximum of 1,000. Orphaned metadata and expired transients also use this limit.
- **Clean everything above** runs one batch for each category in a single request. Repeat it while the remaining counts are nonzero.
- Every individual cleanup and the bulk cleanup ask for confirmation before deleting.
- Post and comment records are removed with WordPress's delete functions. Orphaned post metadata is deleted directly in a bounded SQL batch.
- The auto-draft cleanup preserves records with a non-default title or any content, excerpt, or filtered content.
- By default, trash cleanup only includes posts and pages. Use the `wpdt008_trash_post_types` filter to include other post types, such as attachments or custom post types.
- The plugin requires the `manage_options` capability. Every cleanup action is nonce-protected.
- Database query errors are reported in the admin screen; affected counts are shown as unavailable rather than zero.
- Counts are recalculated on page load and may take longer on very large databases.
- The plugin stores no settings, so there is nothing to uninstall.

## Hooks

| Hook | Type | Purpose |
|---|---|---|
| `wpdt008_revision_days` | filter | Remove revisions older than this many days (default 30; use 0 for all). |
| `wpdt008_autodraft_days` | filter | Remove eligible blank auto-drafts older than this many days (default 7; minimum 1). |
| `wpdt008_batch_size` | filter | Set rows processed per cleanup action (default 500; minimum 50; maximum 1,000). |
| `wpdt008_trash_post_types` | filter | Set post types included in the trash cleanup (defaults to `post` and `page`). |
