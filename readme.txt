=== Playful Sparkle Hide Login ===
Contributors: playfulsparkle
Tags: login url, hide login, login security, multisite, wp-cli
Requires at least: 4.1
Tested up to: 7.2
Requires PHP: 7.0
Stable tag: 1.0.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Change the public WordPress login URL and redirect logged-out visitors away from default login and admin routes.

== Description ==

Playful Sparkle Hide Login replaces the public WordPress login URL with a private path. New installations receive a path with a cryptographically generated 128-bit random suffix. Rewriting remains disabled until enabled in Settings > General; the path can be regenerated from the settings screen.

Logged-out visitors who request wp-login.php or protected administration pages can be sent to the homepage or a separate custom path on the same site. The custom destination is not an external URL. The private route loads the normal WordPress login process, and standard WordPress login URL functions are filtered to use it.

The plugin supports login, logout and password-recovery URL flows; WordPress Multisite network defaults and individual site choices; supported My Sites and site-management links; and new-site welcome email URLs. It also protects privacy-request confirmation email links from directly exposing the private login path and blocks unauthenticated Customizer access while rewriting is enabled.

On single-site installations, wp-signup.php and wp-activate.php are blocked by default while rewriting is enabled. Developers can allow these endpoints with the playful_sparkle_hide_login_signup_enable filter. Multisite signup behaviour depends on network registration settings.

The plugin does not modify WordPress core files, require rewrite-rule changes or change XML-RPC/REST API authentication. While rewriting is enabled, it removes WordPress's asynchronous loopback-request Site Health test and provides its own bounded, on-demand diagnostics.

Changing the login URL is an additional obscurity measure, not a replacement for strong passwords, multi-factor authentication, updates, backups or server-level security controls. Public login links can still reveal the private URL. Deactivation restores standard login and administration routes without deleting settings; uninstalling removes the plugin's settings.

== Features ==

* Cryptographically generated private login path with an option to generate a replacement.
* Independent enable/disable control and homepage or same-site custom destination for blocked requests.
* Integration with WordPress login URL functions and supported redirects.
* Login, logout, password recovery, privacy confirmation and Multisite URL handling.
* Single-site signup/activation restrictions and unauthenticated Customizer protection.
* Multisite network defaults, site overrides, My Sites links, site-management links and welcome email URLs.
* Conflict detection for Rename wp-login.php, with automatic self-deactivation and an administrator notice.
* On-demand Login Route Health Check, Login URL Exposure Scanner and Cache Diagnostics.
* Reserved/conflicting path validation and German, Hungarian and Slovak translations.

== Installation ==

1. Upload the plugin ZIP through Plugins > Add New Plugin > Upload Plugin.
2. Activate Playful Sparkle Hide Login.
3. Open Settings > General and find the Playful Sparkle Hide Login section, or use the plugin's Settings action link.
4. Review the generated Login URL or select Generate secure suffix.
5. Choose the Redirection URL destination: Homepage or Custom. Custom uses a separate same-site path; the default is /404/.
6. Bookmark the complete private login URL.
7. Select Enable login URL rewriting for this site and save.

Rewriting is disabled after activation or reactivation. Existing active installations retain their saved enabled state when upgraded. Disabling rewriting restores the standard WordPress login URL. The login and custom redirection paths must be different and cannot use reserved or conflicting path values.

Exclude the private login path from page caching in cache plugins, hosting/server caches, reverse proxies and CDNs. The plugin displays the path in its settings notice. In WP Rocket, add it under Cache > Never Cache URL(s).

== Login Behaviour and Compatibility ==

The Homepage destination sends blocked requests to the homepage. Custom uses a separate path on the same site. Hard-coded wp-login.php links in themes or plugins may bypass WordPress URL functions; public links in pages, menus and widgets can also reveal the private URL. XML-RPC and REST API authentication are unchanged.

On single-site installations, wp-signup.php and wp-activate.php return 403 by default while rewriting is enabled. Developers can allow them by returning true from the playful_sparkle_hide_login_signup_enable filter. On Multisite, signup behaviour follows network registration settings; when site registration is limited to logged-in users, logged-out wp-signup.php requests go to the configured destination.

The plugin is incompatible with Rename wp-login.php. If that plugin is active, Playful Sparkle Hide Login deactivates itself and displays an administrator notice.

While rewriting is enabled, the standard asynchronous loopback Site Health test is removed. Use the plugin's bounded Login Route Health Check instead.

== Diagnostics ==

Open Diagnostics from the plugin action link on the Installed Plugins screen, or from Network Admin > Plugins when network-activated. Checks run only when an administrator selects Scan.

= Login Route Health Check =

Checks whether rewriting is enabled; the private login and default login endpoints; unauthenticated administration routing; password-recovery endpoint availability; same-origin logout URL generation; and repeated route values that may indicate a redirect loop. It does not submit login or password-reset forms, send emails or execute logout. Loopback failures are reported as inconclusive.

= Login URL Exposure Scanner =

Searches published content across public post types (excluding attachments), navigation menus and active Text, Custom HTML, Navigation Menu and Block widgets for default or private login URL references. Optionally checks the rendered homepage and up to 24 published public URLs in bounded batches; the scan can be cancelled. Findings are potential references, not proof of an exploitable exposure. It does not inspect arbitrary theme/plugin files, external services or every custom database table.

= Cache Diagnostics =

Makes two bounded, unauthenticated requests to the private login URL and compares cache-related response headers. It recognizes active LiteSpeed Cache, WP Rocket, W3 Total Cache, WP Super Cache and WP Fastest Cache installations. Detection does not prove that the private route is cached, and missing headers do not prove it is not cached. The diagnostic does not change cache settings.

Diagnostics are manual, administrator-only and read-only. AJAX requests are nonce- and capability-checked. Results are displayed in the dashboard, are not stored as history or sent externally, and use Passed, Warning, Failed or Inconclusive statuses. Local HTTP restrictions or hosting firewalls can prevent loopback requests.

== Multisite ==

When network-activated, rewriting starts disabled. A super administrator can set network defaults and enable it in Network Admin > Settings. Individual sites can disable rewriting or save their own login URL settings. Disabling the network switch restores the standard login route on every site while retaining site choices. Supported My Sites toolbar links, site-management dashboard links and new-site welcome email URLs use each site's active login URL.

When using WP-CLI for a specific site, supply its URL with --url=https://site.example.

== Recovery ==

= I lost my private login URL. =

Deactivate the plugin with WP-CLI from the WordPress installation directory. Deactivation restores the standard login and administration routes without deleting saved settings.

For a normally activated plugin:

`wp plugin deactivate playful-sparkle-hide-login`

For a network-activated Multisite installation:

`wp plugin deactivate playful-sparkle-hide-login --network`

If WP-CLI cannot load the plugin, try:

`wp --skip-plugins=playful-sparkle-hide-login plugin deactivate playful-sparkle-hide-login`

After deactivation, sign in through /wp-login.php or /wp-admin/. Do not uninstall the plugin to recover access; uninstalling removes its saved settings. See https://developer.wordpress.org/cli/commands/plugin/deactivate/.

== Frequently Asked Questions ==

= Does the plugin change WordPress core files? =

No. It uses WordPress hooks and does not modify core files or require rewrite-rule changes.

= Is hiding the login URL a complete security solution? =

No. It is an additional obscurity measure. Continue to use strong passwords, multi-factor authentication, updates and other security controls.

= Does Cache Diagnostics configure my caching plugin? =

No. It checks response headers and identifies selected active cache plugins. Exclude the private login path in your cache, proxy, hosting and CDN settings.

== Changelog ==

= 1.0.3 =
* Reduced login URL disclosure in WordPress privacy-request confirmation emails.
* Improved Multisite settings, welcome email links, login and password-recovery routing, custom path validation and uninstall cleanup.
* Improved diagnostics accuracy and accessibility.
* Updated German, Hungarian and Slovak translations.

== Support ==

For support and bug reports, use the GitHub issue tracker:
https://github.com/playfulsparkle/playful-sparkle-hide-login/issues

For other enquiries, contact hello@playfulsparkle.com. Please report exploitable security vulnerabilities privately rather than posting exploit details in a public issue.

== License ==

GPL-2.0-or-later.
