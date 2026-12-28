=== Playful Sparkle Hide Login ===
Plugin URI: https://github.com/playfulsparkle/playful-sparkle-hide-login
Contributors: playfulsparkle
Tags: login url, hide login, login security, multisite, wp-cli
Requires at least: 4.1
Requires PHP: 7.0
Tested up to: 7.2
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Change the WordPress login URL and route unauthenticated requests to default login and protected admin endpoints to the homepage or a decoy URL.

== Description ==

Playful Sparkle Hide Login changes the public URL of the WordPress login form without renaming or modifying WordPress core files and without adding rewrite rules. It uses WordPress request hooks to route the login form through the configured private URL.

Unauthenticated requests to the default wp-login.php and protected administration endpoints can be routed to the homepage or to a separate custom decoy URL. Requests to the configured private login URL continue through WordPress's normal login processing.

New installations receive a login- path followed by a 32-character hexadecimal suffix generated from 128 bits of cryptographically secure randomness. Administrators can generate a replacement suffix from the plugin settings screen.

The plugin preserves supported WordPress login, logout, password recovery, registration, and account-confirmation workflows. It supports multisite network activation, network-wide defaults, and per-site login settings.

Deactivating the plugin restores the standard WordPress login and administration routes without deleting the saved settings. Explicitly uninstalling the plugin removes its settings.

Changing the login URL is an additional obscurity measure, not a replacement for strong passwords, multi-factor authentication, updates, backups or server security. Exclude the private login URL from full-page caching and ensure that CDN, reverse-proxy, firewall, and security rules allow the authentication requests.

== Diagnostics Dashboard ==

Open the plugin's Diagnostics action link on the Installed Plugins screen (Network Admin > Plugins for network activation). Each tab runs independently; no diagnostic executes when the dashboard or a tab loads.

= Login Route Health Check =

The health check makes a limited set of same-origin, unauthenticated requests to verify the private login route, the default wp-login.php route, /wp-admin/, password recovery and logout URL generation. It detects recognizable login form markup, redirects, blocked endpoints, loopback failures and repeated route values. It never submits authentication or recovery forms, executes logout or invalidates the current administrator session.

= Login URL Exposure Scanner =

The exposure scanner searches published content in public, searchable post types (excluding media attachments), navigation-menu item URLs, and active Text, Custom HTML, Navigation Menu and block widgets. An optional rendered-content stage checks the homepage and up to 24 published public content URLs (25 URLs maximum); password-protected entries are excluded. The scan advances through AJAX requests and can be cancelled.

The scanner identifies textual references to wp-login.php or the configured private login path. It is read-only and never rewrites content or changes settings. A finding is a potential exposure, not proof of a vulnerability, and may need manual review.

= Cache Diagnostics =

Cache diagnostics make two bounded, no-cookie GET requests to the private login endpoint. They inspect Cache-Control, Pragma, Expires, Age, Vary, ETag, cache HIT values, LiteSpeed, Cloudflare and other cache headers. Recognized active caching plugins are identified for context only.

A confirmed cache HIT or public cache directive is a cache concern. Missing cache headers, plugin detection or inconsistent headers are warnings or inconclusive evidence. The tool does not modify cache plugin, CDN, server or .htaccess configuration.

= Result Statuses =

Passed means the checked behaviour was consistent with the expected result.
Warning means a result requires review or suggests a possible routing or cache risk.
Failed means a definite blocked, exposed or publicly cacheable concern was detected.
Inconclusive means loopback or response evidence was unavailable, so no security conclusion was drawn.

Loopback requests validate the scheme, host and port against the current WordPress origin. Requests send no authentication cookies, use bounded timeouts and response sizes, and do not follow redirects. Results are returned to the dashboard, not stored in the database or sent to external services.

== Installation ==

1. Upload the plugin ZIP through Plugins > Add New Plugin > Upload Plugin.
2. Activate Playful Sparkle Hide Login.
3. Open Settings > Playful Sparkle Hide Login.
4. Review the generated login URL and choose whether blocked requests go to the homepage or a custom decoy path.
5. Use Generate secure suffix to create a replacement login path when required, then save the settings.
6. Bookmark the complete login URL and exclude it from full-page caching, CDN cache rules, and security rules that would block WordPress authentication requests.

Existing saved login paths are preserved when the plugin is updated. A new installation receives the generated login- path automatically.

== Login URL and Request Handling ==

Unauthenticated requests to the default wp-login.php and protected administration endpoints use the Redirection URL option:

Homepage redirects blocked requests to the WordPress homepage.
Custom redirects blocked requests to the configured decoy path on the site. The login path and custom decoy path must be different.

Requests to the configured private login URL continue through WordPress's normal login processing. The plugin validates custom values and uses safe defaults when stored values are malformed.

== Login Integration Compatibility ==

The custom login route uses WordPress's standard login script and authentication lifecycle. Integrations that obtain login URLs through site_url(), network_site_url() or wp_login_url() and use native authentication hooks can continue to use their existing integration points. Themes or extensions that hard-code wp-login.php bypass WordPress login URL filters; those links may lead to the decoy destination and may need provider or developer changes.

== Multisite ==

On multisite installations, network activation provides network-wide login and decoy defaults. Individual sites can use their own login and decoy settings where site-level overrides are available.

Use the network administration settings to manage network defaults. When managing a site-specific activation or configuration with WP-CLI, select the intended site with --url=https://site.example.

== Recovery ==

= I forgot my login URL. =

Deactivate the plugin with WP-CLI from the WordPress installation directory. Deactivation restores the standard WordPress login and administration routes without deleting the saved plugin settings.

For a normally activated plugin:

`wp plugin deactivate playful-sparkle-hide-login`

For a network-activated multisite installation:

`wp plugin deactivate playful-sparkle-hide-login --network`

If WP-CLI cannot load the plugin, retry while skipping it during command bootstrap:

`wp --skip-plugins=playful-sparkle-hide-login plugin deactivate playful-sparkle-hide-login`

After deactivation, sign in through /wp-login.php or /wp-admin/. Do not use wp plugin uninstall for recovery because uninstalling removes the plugin's saved settings.

See the WP-CLI plugin deactivate command documentation:
https://developer.wordpress.org/cli/commands/plugin/deactivate/

== Important Configuration Notes ==

= Keep the login URL accessible =

Store the complete private login URL somewhere safe. Exclude its path from page caching at every layer, including cache plugins, hosting or server caches, reverse proxies, and CDNs.

WP Rocket does not automatically exclude custom login URLs. Add the current login path under Cache > Never Cache URL(s). See:
https://wp-rocket.me/docs/exclude-pages-from-the-cache/

= Understand the security boundary =

Changing the login URL is an additional obscurity measure, not a replacement for strong passwords, multi-factor authentication, updates, backups or server security.

= Keep a custom login and decoy path separate =

When the Custom redirection option is selected, do not configure the same path for the private login URL and the decoy destination. The plugin validates the pair to prevent conflicting routes and redirect loops. The Homepage option does not require a custom decoy path.

== Known Limitations ==

Anything that prints a WordPress login link publishes the private URL, for example the Login/out block, the Meta widget, or the "Users must be registered and logged in to comment" setting. A visitor holding a valid data export or erasure confirmation link is also sent to it.

== Changelog ==

= 1.0.1 =
* Added a separate, on-demand diagnostics dashboard with Login Route Health Check, Login URL Exposure Scanner and Cache Diagnostics tabs.
* Added same-origin route checks for the private login, default login, administration and password-recovery endpoints, plus logout URL and route-conflict checks.
* Added read-only scans for login references in published public content, navigation menus, supported active widgets and an optional rendered-page sample.
* Added cache-header inspection, selected cache-plugin detection, result statuses and cancellable exposure scanning.

= 1.0.0 =

* Initial release

== Support ==

For plugin support, bug reports, or security concerns, contact Playful Sparkle at hello@playfulsparkle.com.

Please report exploitable security issues privately rather than posting them in a public forum.

== License ==

GPL-2.0-or-later.
