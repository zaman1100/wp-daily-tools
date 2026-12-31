=== Simple Login Lockout ===
Contributors: zaman1100
Tags: security, login, brute force, lockout
Requires at least: 5.8
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Limits repeated failed WordPress logins using per-account and per-IP counters. Account/IP pairs have an individual threshold, while a higher aggregate IP threshold helps reduce collateral lockouts on shared networks.

== Description ==

Bots constantly try to guess WordPress passwords. Simple Login Lockout counts failed logins for each account from an IP address and tracks the total failures from that IP. Reaching the account threshold locks only that account/IP pair. Reaching the higher IP threshold temporarily blocks attempts from the whole IP.

* Works with WordPress login and XML-RPC authentication flows that use WordPress authentication hooks
* Configure the per-account threshold, aggregate IP threshold, and lockout duration
* No external service or email
* Attempt counters are expiring WordPress transients; settings are stored in one plugin option
* Developer filter for deployments with correctly configured trusted proxies

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/` or install the zip from Plugins > Add New.
2. Activate it.
3. Go to Settings > Login Lockout to configure thresholds (defaults: 5 failures per account/IP, 25 failures per IP across accounts, 15-minute lockout).

== Frequently Asked Questions ==

= I locked myself out. What do I do? =

Wait for the lockout to end (15 minutes by default). A correct password will not bypass an active lock. If you need immediate access, rename the plugin folder over FTP or your hosting file manager to deactivate it.

= Why are there two attempt limits? =

The per-account/IP limit slows repeated guessing against one account. The higher IP-wide limit catches attempts spread across many accounts while allowing a few mistakes on shared office, school, or household networks. Both thresholds use the configured sliding window and lockout duration. A successful login clears that account/IP counter; it does not clear the aggregate IP counter.

= How does the attempt window work? =

It is a sliding window: each new failed login restarts the counter expiration. For example, with a 15-minute window, another failed attempt after 10 minutes keeps earlier attempts active for 15 minutes after the newest failure.

= My site is behind Cloudflare or another proxy. What should I do? =

By default the plugin uses the connecting address in `REMOTE_ADDR`. Do not read `HTTP_CF_CONNECTING_IP`, `X-Forwarded-For`, or another forwarded header directly in the plugin filter unless the origin verifies that the request came from a trusted proxy.

Prefer configuring the web server to accept forwarded client addresses only from the proxy's published IP ranges and then set the validated client address as `REMOTE_ADDR`. The plugin validates the result and skips lockout checks if no valid IP is available. Check your host or proxy provider's current trusted-proxy instructions.

The `wpdt006_client_ip` filter may return a different address, but its callback must enforce the same trust boundary. The filter does not make an untrusted header safe by itself.

= Why are login failures not being counted? =

Open Settings > Login Lockout as an administrator. The page shows the IP WordPress sees. If the address is unavailable or invalid, the plugin skips IP-based checks and displays a warning.

= Are attempts logged or stored permanently? =

No login history is kept. Attempt counts and lockout timestamps are stored as expiring WordPress transients. Depending on the site's object-cache setup, WordPress may store transients in the database temporarily. The only permanent plugin setting is the `wpdt006_settings` option. Counter updates use a short-lived option lock. Stale locks are removed only if the stored lock value still matches the stale value observed by the request. If a counter update cannot be saved, the plugin exposes a `wpdt006_counter_update_failed` action and shows administrators a warning for 15 minutes.

== Hooks ==

* `wpdt006_client_ip` — filter the validated client IP. Only return an address derived from a trusted proxy configuration.
* `wpdt006_locked_out` — action fired when a lockout starts; receives the IP as its first argument and the username as its second argument.
* `wpdt006_counter_update_failed` — action fired when a counter update cannot be saved; receives `ip` or `account_ip` as its argument.

== Changelog ==

= 1.1.1 =
* Clamp saved settings when reading them as well as when saving them.
* Remove stale mutex rows conditionally to avoid deleting a replacement lock.
* Show an administrator warning and expose a hook when counter updates fail.

= 1.1.0 =
* Add per-account/IP counters alongside a higher per-IP threshold.
* Validate client addresses and skip checks when no valid address is available.
* Serialize simultaneous counter increments and explain trusted-proxy setup.
* Clarify sliding-window behavior and transient storage.

= 1.0.0 =
* First release.
