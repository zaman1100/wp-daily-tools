# Day 005 – GitHub Repos Shortcode

Show a GitHub user's public repositories in a responsive, accessible card grid on any page or post.

```
[wpdt_github_repos user="zaman1100"]
[wpdt_github_repos user="zaman1100" title="Recent projects" limit="9" columns="3" show_forks="no" hours="6"]
[wpdt_github_repos user="zaman1100" fallback="Projects are temporarily unavailable."]
```

## Install

Copy `github-repos-shortcode.php` into `wp-content/plugins/github-repos-shortcode/` and activate it, or upload the plugin zip. Paste a shortcode into a page or post (use a Shortcode block in the block editor).

## Attributes

| Attribute | Default | Meaning |
|---|---|---|
| `user` | – | GitHub username (required) |
| `title` | empty | Optional heading above the repository grid |
| `limit` | 12 | Number of repositories to show (1–1,000) |
| `columns` | 3 | Maximum columns (1–4); adapts to tablet and phone widths |
| `show_forks` | no | `yes` to include forked repositories |
| `hours` | 6 | Cache duration (1–168 hours) |
| `fallback` | empty | Public-facing text when GitHub cannot be reached and no cached copy exists |
| `empty_message` | empty | Optional text when the account has no matching repositories |

The plugin requests repositories in pages of 100 and stops once it has enough matching results for the shortcode limit. It fetches at most 1,000 repositories. Repository lists are sorted by most recently pushed.

## Design and accessibility

- Cards use semantic article and time elements.
- The grid collapses to two columns on smaller screens and one column on phones.
- Repository links have visible keyboard focus, and card motion is disabled when a visitor requests reduced motion.
- Theme authors can customize the card colors with `--wpdt005-border`, `--wpdt005-card-bg`, and `--wpdt005-accent` CSS variables.

## Notes

- No API key is needed for public repositories.
- Fetched pages are cached per username and reused across shortcode limits and fork settings. Each shortcode's `hours` value determines how old the shared cache may be before it is refreshed; values are clamped to 1–168 hours.
- A last-good copy is kept for up to one week and used if GitHub is unavailable or rate limited.
- A short-lived refresh lock reduces duplicate requests when multiple visitors arrive after a cache expires. Each refresh has a 20-second total time budget, and the shortcode CSS is added only once per page even when several shortcodes are used.
- Only logged-in editors see detailed errors. Public visitors see the optional `fallback` text, or no message when it is omitted.
- For a valid account with no matching repositories, the shortcode stays empty unless `empty_message` is supplied.

## Hooks

| Hook | Type | Purpose |
|---|---|---|
| `wpdt005_request_args` | filter | Change request arguments, for example to add an authorization header |
