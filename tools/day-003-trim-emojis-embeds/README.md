# Day 003 – Trim Emojis & Embeds

Removes small bits of front-end bloat WordPress loads by default:

- Emoji detection script, emoji styles and the `s.w.org` DNS prefetch
- The `wp-embed` script and oEmbed discovery links in `<head>`

Embedding YouTube, Vimeo and other providers in your content keeps working. Emoji typed into posts still display normally, since modern browsers render them natively.

## Install

Copy `trim-emojis-embeds.php` into `wp-content/plugins/trim-emojis-embeds/` and activate it, or upload the plugin zip.

## Hooks

| Hook | Type | Purpose |
|---|---|---|
| `wpdt003_disable_emojis` | filter | Return `false` to keep WordPress emoji handling enabled |
| `wpdt003_disable_embeds` | filter | Legacy master default for both embed features; return `false` to keep both enabled |
| `wpdt003_disable_oembed_discovery` | filter | Control discovery links independently; return `false` to keep them |
| `wpdt003_disable_embed_script` | filter | Control the front-end `wp-embed` script independently; return `false` to keep it |

The two specific embed filters use `wpdt003_disable_embeds` as their default. For example, to keep discovery links while still removing the script:

```php
add_filter( 'wpdt003_disable_oembed_discovery', '__return_false' );
```

To keep the script but still remove discovery links:

```php
add_filter( 'wpdt003_disable_embed_script', '__return_false' );
```

These filters run when the relevant WordPress hooks fire. Embed discovery controls the front-end oEmbed discovery links and discovery behavior; the script filter controls only the front-end script.
