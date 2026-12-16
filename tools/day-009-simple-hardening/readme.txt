=== Simple Hardening ===
Contributors: zaman1100
Tags: security, hardening, xmlrpc, user enumeration, wordpress version
Requires at least: 5.8
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Three focused hardening controls with on/off switches: remove WordPress generator tags, block selected user enumeration routes, and remove XML-RPC methods.

== Description ==

Simple Hardening closes a few common information leaks and attack doors without a heavy security suite. Each tweak has its own switch under Settings > Hardening.

* **Remove WordPress generator tags** (on by default): removes WordPress generator tags from page and feed output. It does not remove version query strings from enqueued asset URLs.
* **Block selected user enumeration routes** (on by default): removes the public `/wp/v2/users` and `/wp/v2/users/{id}` REST routes for logged-out visitors and returns a non-cacheable 404 for logged-out numeric `?author=ID` requests. Other plugin or custom endpoints and public content may still expose author information. Plain-permalink author archives using `?author=ID` will also return 404 to logged-out visitors.
* **Remove XML-RPC methods** (off by default): removes registered methods exposed through `xmlrpc.php`, including pingback methods. The endpoint may still respond; block it at the web server or firewall if it must be unreachable.

No external services, no tracking, no database tables.

This plugin reduces exposure; it is not a complete security solution. Keep WordPress, themes and plugins updated and use strong passwords.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/` or install the zip from Plugins > Add New.
2. Activate it.
3. Go to Settings > Hardening to review the switches.

== Frequently Asked Questions ==

= Why is XML-RPC off by default? =

Jetpack, the WordPress mobile app and some remote publishing tools need XML-RPC methods. Turn this option on if you rely on any of them. This option removes methods but does not guarantee that the `xmlrpc.php` endpoint itself is unreachable.

= Will blocking the user list break anything? =

Logged-in visitors retain the REST user routes. Some plugins or headless setups rely on public user routes; if something breaks, switch this option off. Numeric `?author=ID` requests from logged-out visitors return 404, and other routes or public content can still disclose author details.

= Does hiding the version make my site secure? =

No. It removes generator tags from page and feed output, but does not strip version query strings from enqueued asset URLs. Updating WordPress is what protects you.

== Changelog ==

= 1.0.0 =
* First release.
