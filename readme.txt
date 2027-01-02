=== Playful Sparkle Hide Login ===
Plugin URI: https://github.com/playfulsparkle/playful-sparkle-hide-login
Contributors: playfulsparkle
Tags: login url, hide login, login security, multisite, wp-cli
Requires at least: 4.1
Requires PHP: 7.0
Tested up to: 7.2
Stable tag: 1.0.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Hide the default WordPress login URL and redirect logged-out visitors to a custom homepage or destination.

== Description ==

Playful Sparkle Hide Login lets you use a private URL for the WordPress login page. New installations receive a randomly generated login URL, but rewriting remains disabled until you enable it. You can keep the URL or generate a replacement from the settings page.

Logged-out visitors who try to access the default wp-login.php page or protected administration pages can be sent to the site homepage or to a separate custom destination. The private login URL continues to use WordPress's normal authentication process.

The plugin supports the standard WordPress login, logout, password recovery, registration and account-confirmation workflows. It also supports WordPress Multisite, including network-wide defaults and individual site settings.

The plugin does not rename or modify WordPress core files and does not require rewrite rules. It keeps the private login path out of WordPress privacy-request confirmation emails. German, Hungarian and Slovak translations are included for the plugin interface.

Changing the login URL is an additional obscurity measure, not a replacement for strong passwords, multi-factor authentication, timely updates, backups or server-level security controls. Public login links can still reveal the private URL. The plugin does not change XML-RPC or REST API authentication.

Deactivating the plugin restores the standard WordPress login and administration routes without deleting saved settings. Uninstalling the plugin removes its saved settings, including settings for sites in a Multisite network.

== Features ==

* Use an automatically generated private login URL or create a replacement from the settings page.
* Redirect logged-out requests to the default login page and protected administration pages to the homepage or a separate custom destination.
* Keep supported WordPress authentication workflows working, including login, logout, password recovery and registration.
* Manage network-wide defaults and individual site settings on Multisite installations.
* Use built-in checks for login routing, public login URL references and possible caching issues.
* Validate custom login and redirection paths to prevent invalid or conflicting settings.

== Installation ==

1. Upload the plugin ZIP through Plugins > Add New Plugin > Upload Plugin.
2. Activate Playful Sparkle Hide Login.
3. Open Settings > Playful Sparkle Hide Login.
4. Review the generated login URL or generate a replacement.
5. Choose whether blocked requests should go to the homepage or a custom destination. The custom destination must be different from the login path.
6. Bookmark the complete login URL, check Enable login URL rewriting for this site, and save your settings.

Rewriting is off after activation or reactivation. Disabling the checkbox restores the standard WordPress login route. Existing active installations keep their behavior when upgrading.

Keep the login URL somewhere safe. Exclude it from page caching at every layer, including cache plugins, hosting or server caches, reverse proxies and CDNs. WP Rocket does not automatically exclude custom login URLs. Add the current path under Cache > Never Cache URL(s):
https://wp-rocket.me/docs/exclude-pages-from-the-cache/

== Login Behaviour and Compatibility ==

The Redirection URL setting controls where logged-out visitors are sent when they request the default wp-login.php page or protected administration pages.

Homepage sends blocked requests to the site's homepage.
Custom sends blocked requests to the separate destination you configure. The custom destination must differ from the private login path.

The private login URL continues through WordPress's normal authentication process. Integrations that use WordPress's login URL functions and standard authentication hooks can continue to work. Themes or plugins that hard-code a direct wp-login.php link may bypass those URL functions and may need to be updated.

Public login links in blocks, widgets, themes, plugins or front-end redirects can reveal the private URL to visitors. Review any login links shown on the public site. The plugin does not change XML-RPC or REST API authentication.

WordPress privacy-request confirmation emails do not contain the private login path directly. When a recipient opens a valid export or erasure confirmation link, the plugin routes the confirmation through the configured private login URL.

== Diagnostics ==

Open Diagnostics from the plugin's action links on the Installed Plugins screen. For network activation, open it from Network Admin > Plugins. Each check starts only when an administrator selects Scan.

= Login Route Health Check =

Checks the private login page, the default WordPress login page, administration access, password recovery and logout routing. It also reports possible conflicts between configured paths.

= Login URL Exposure Scanner =

Searches published content, navigation menus and supported widgets for links to the default or private login URL. You can optionally check the rendered homepage and a sample of public pages. A result is a potential exposure that may need review, not necessarily a security problem.

= Cache Diagnostics =

Checks whether the private login page may be affected by page caching and identifies supported active caching plugins. It does not change cache settings.

Results use Passed, Warning, Failed and Inconclusive statuses. The dashboard has labelled controls and status messages for accessible use.

Diagnostics are manual and read-only. They do not run in the background, submit login or password-recovery forms, send password-reset emails or log out the current administrator. Results appear in the dashboard and are not saved as diagnostic history or sent to external services.

== Multisite ==

Network activation or reactivation starts with rewriting disabled on every site. Enable it in Network Admin > Settings. Sites inherit the enabled network setting unless they save a site-specific choice. Disabling the network switch restores the standard login for every site while retaining site choices, which take effect again if the network switch is enabled. New-site welcome emails use the relevant site's active login URL.

Use the network administration settings to manage network defaults. When managing a site-specific activation or configuration with WP-CLI, select the intended site with --url=https://site.example.

== Recovery ==

= I lost my private login URL. =

Deactivate the plugin with WP-CLI from the WordPress installation directory. Deactivation restores the standard WordPress login and administration routes without deleting saved settings.

For a normally activated plugin:

`wp plugin deactivate playful-sparkle-hide-login`

For a network-activated Multisite installation:

`wp plugin deactivate playful-sparkle-hide-login --network`

If WP-CLI cannot load the plugin, try:

`wp --skip-plugins=playful-sparkle-hide-login plugin deactivate playful-sparkle-hide-login`

After deactivation, sign in through /wp-login.php or /wp-admin/. Do not uninstall the plugin to recover access, because uninstalling removes its saved settings.

See the WP-CLI plugin deactivate command documentation:
https://developer.wordpress.org/cli/commands/plugin/deactivate/

== Changelog ==

= 1.0.3 =
* Privacy-request confirmation emails no longer expose the private login path directly.
* Improved Multisite settings and welcome emails, login and password-recovery handling, custom path validation and uninstall cleanup.
* Improved diagnostic checks and accessibility, and updated the German, Hungarian and Slovak translations.

== Support ==

For plugin support, bug reports or security concerns, contact Playful Sparkle at hello@playfulsparkle.com.

Please report exploitable security issues privately rather than posting them in a public forum.

== License ==

GPL-2.0-or-later.
