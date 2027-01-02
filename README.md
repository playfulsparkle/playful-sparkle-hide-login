# Playful Sparkle Hide Login

[GitHub repository](https://github.com/playfulsparkle/playful-sparkle-hide-login)

Change the public WordPress login URL and choose where visitors are sent when they try to access the default login page or protected administration pages while logged out.

**Requirements:** WordPress 4.1 or later · PHP 7.0 or later  
**Version:** 1.0.3  
**License:** GPL-2.0-or-later

## Features

- Opt in to a private login URL. New installations receive a randomly generated URL, but the standard login remains available until rewriting is enabled.
- Send logged-out visitors who access the default login page or protected administration pages to the homepage or a separate custom destination.
- Keep supported WordPress login, logout, password recovery, registration and account-confirmation workflows working.
- Use the plugin with WordPress Multisite, with network-wide defaults and individual site settings.
- Check login routing, search for public links that reveal the login URL, and review possible caching issues with the built-in diagnostics.
- Deactivate the plugin to restore the standard WordPress login route without deleting your settings. Uninstalling the plugin removes its saved settings.
- Keep the private login path out of WordPress privacy-request confirmation emails.
- Include German, Hungarian and Slovak translations for the plugin interface.

The plugin does not rename or modify WordPress core files and does not require rewrite rules.

## Installation and setup

1. Upload the plugin ZIP through **Plugins → Add New Plugin → Upload Plugin**.
2. Activate **Playful Sparkle Hide Login**.
3. Open **Settings → Playful Sparkle Hide Login**.
4. Review the generated login URL. You can keep it or generate a new one.
5. Choose whether blocked requests should go to the homepage or a custom destination. The custom destination must be different from the login path.
6. Bookmark the complete login URL, check **Enable login URL rewriting for this site**, and save your settings.

Rewriting is off after activation or reactivation. Disabling the checkbox restores the standard WordPress login route. Existing active installations keep their behavior when upgrading.

Keep the login URL somewhere safe. Exclude it from page caching at every layer, including cache plugins, hosting or server caches, reverse proxies and CDNs. WP Rocket does not automatically exclude custom login URLs; add the current path under **Cache → Never Cache URL(s)**.

## Diagnostics

Open **Diagnostics** from the plugin's action links on the Installed Plugins screen. On a network-activated installation, open it from **Network Admin → Plugins**. Each check starts only when an administrator selects **Scan**.

- **Login Route Health Check:** Checks the private login page, the default WordPress login page, administration access, password recovery and logout routing. It also reports possible conflicts between configured paths.
- **Login URL Exposure Scanner:** Searches published content, navigation menus and supported widgets for links to the default or private login URL. You can optionally check the rendered homepage and a sample of public pages. A result is a potential exposure that may need review, not necessarily a security problem.
- **Cache Diagnostics:** Checks whether the private login page may be affected by page caching and identifies supported active caching plugins. It does not change cache settings.

Results use clear **Passed**, **Warning**, **Failed** and **Inconclusive** statuses. The dashboard has labelled controls and status messages for accessible use.

Diagnostics are manual and read-only. They do not run in the background, submit login or password-recovery forms, send password-reset emails, or log out the current administrator. Results appear in the dashboard and are not saved as diagnostic history or sent to external services.

## Login behaviour and compatibility

Requests to the default `wp-login.php` page and protected administration pages are handled according to the **Redirection URL** setting:

- **Homepage:** sends blocked requests to the site's homepage.
- **Custom:** sends blocked requests to the separate destination you configure.

The private login URL continues to use WordPress's normal authentication process. Integrations that use WordPress's login URL functions and standard authentication hooks can continue to work. A theme or plugin that hard-codes a direct `wp-login.php` link may bypass those URL functions; such links may need to be updated.

Public login links in blocks, widgets, themes, plugins or front-end redirects can reveal the private URL to visitors. Review any login links that appear on the public site. The plugin does not change XML-RPC or REST API authentication.

WordPress privacy-request confirmation emails do not contain the private login path directly. When a recipient opens a valid export or erasure confirmation link, the plugin routes the confirmation through the configured private login URL.

## Multisite

Network activation or reactivation starts with rewriting disabled on every site. In **Network Admin → Settings**, enable rewriting for the network and configure the login and redirection URLs. Sites inherit the enabled network setting unless they save a site-specific choice. Disabling the network switch restores the standard login for every site while retaining site choices; those choices take effect again if the network switch is enabled. New-site welcome emails use the relevant site's active login URL.

## Security notes

Changing the login URL is an additional obscurity measure. It is not a replacement for strong unique passwords, multi-factor authentication, timely updates, backups or other server-level security controls.

Keep the private login URL and custom redirection path different. The plugin checks custom paths and rejects invalid or conflicting values.

## Recovery

If you lose the private login URL, deactivate the plugin with WP-CLI from the WordPress installation directory. Deactivation restores the standard WordPress login and administration routes and keeps the saved settings.

For a normally activated plugin:

```sh
wp plugin deactivate playful-sparkle-hide-login
```

For a network-activated Multisite installation:

```sh
wp plugin deactivate playful-sparkle-hide-login --network
```

If WP-CLI cannot load the plugin, try:

```sh
wp --skip-plugins=playful-sparkle-hide-login plugin deactivate playful-sparkle-hide-login
```

After deactivation, sign in through `/wp-login.php` or `/wp-admin/`. Do not uninstall the plugin to recover access, because uninstalling removes its saved settings.

See the [WP-CLI plugin deactivate command](https://developer.wordpress.org/cli/commands/plugin/deactivate/) for more information.

## Support

For plugin support, bug reports or security concerns, contact [Playful Sparkle](https://playfulsparkle.com/) at [hello@playfulsparkle.com](mailto:hello@playfulsparkle.com).

Please report exploitable security issues privately rather than posting them in a public forum.

## License

GPL-2.0-or-later.
