# Day 003 – Trim Emojis & Embeds

Removes selected WordPress emoji and embed assets:

- Removes emoji detection scripts and styles from the front end and admin, disables the emoji plugin in TinyMCE, and removes emoji replacements from feeds and email.
- Removes the `s.w.org` DNS prefetch used for emoji assets.
- Removes front-end oEmbed discovery links and the `wp-embed` script when those controls are enabled.

Emoji characters already stored in posts still display in modern browsers. WordPress providers such as YouTube and Vimeo can continue to embed through their registered provider handlers. URLs that require oEmbed HTML discovery may stop embedding when discovery is disabled. Removing `wp-embed` can also affect WordPress-to-WordPress post embeds that rely on its iframe communication or resizing behavior.

## Install

Copy `trim-emojis-embeds.php` into `wp-content/plugins/trim-emojis-embeds/` and activate it, or upload the plugin zip.

## Hooks

| Hook | Type | Purpose |
|---|---|---|
| `wpdt003_disable_emojis` | filter | Return `false` to keep WordPress emoji handling enabled |
| `wpdt003_disable_embeds` | filter | Legacy master default for both embed features; return `false` to keep both enabled |
| `wpdt003_disable_oembed_discovery` | filter | Control discovery links and discovery behavior independently; return `false` to keep them |
| `wpdt003_disable_embed_script` | filter | Control the front-end `wp-embed` script independently; return `false` to keep it |

The two specific embed filters use `wpdt003_disable_embeds` as their default. For example, to keep discovery links while still removing the script:

```php
add_filter( 'wpdt003_disable_oembed_discovery', '__return_false' );
```

To keep the script but still remove discovery links:

```php
add_filter( 'wpdt003_disable_embed_script', '__return_false' );
```

These filters run when the relevant WordPress hooks fire. The discovery control removes the front-end discovery links and stops WordPress inspecting URLs for discoverable oEmbed links; registered providers can still work. The script control only removes the front-end `wp-embed` script.
