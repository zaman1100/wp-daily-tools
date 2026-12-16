# Day 001 – Quick Duplicate

Adds a **Duplicate** link to eligible posts, pages and custom post types. The copy is created as a draft under the current user's account, with the same content, excerpt, parent, comment settings, custom metadata, featured image and taxonomy terms.

## Install

Copy `quick-duplicate.php` into `wp-content/plugins/quick-duplicate/` and activate **WPDT 001 – Quick Duplicate**, or upload a ZIP containing that folder through **Plugins → Add New → Upload Plugin**.

## Permissions and behavior

- A user must be allowed to edit the original item and create items of that post type. The check is repeated when the action runs.
- The action uses a WordPress nonce. The duplicate is always saved as a draft.
- WooCommerce products, attachments, orders and coupons are excluded by default. WooCommerce has its own product duplicator, which handles variations.
- WordPress editor and trash bookkeeping metadata is always omitted. Other metadata is copied by default; use the filter below to add site-specific keys that should not be duplicated. Review custom post type metadata before enabling duplication for sensitive or integration-managed content.
- If taxonomy assignment or metadata insertion fails, the incomplete draft is deleted and the action reports an error instead of showing a success notice.
- This tool does not copy comments, revisions, or the original publication date.

## Hooks

| Hook | Type | Purpose |
|---|---|---|
| `wpdt001_excluded_post_types` | filter | Set post types that should not show a Duplicate action |
| `wpdt001_skip_meta_keys` | filter | Add site-specific metadata keys to the built-in exclusion list |
| `wpdt001_post_duplicated` | action | Runs after duplication with `$new_id` and `$original_id` |
