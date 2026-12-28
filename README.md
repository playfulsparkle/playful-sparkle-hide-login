# Playful Sparkle Hide Login

[GitHub repository](https://github.com/playfulsparkle/playful-sparkle-hide-login)

Change the public WordPress login URL and route unauthenticated requests to the default login and protected administration endpoints to a separate decoy URL.

**Requirements:** WordPress 4.1 or later · PHP 7.0 or later
**Version:** 1.0.1
**License:** GPL-2.0-or-later

## Features

- Change the public login URL without renaming or modifying WordPress core files.
- Use WordPress request hooks instead of adding rewrite rules.
- Generate a private login path automatically on new installations. The default path uses `login-` followed by a 32-character hexadecimal suffix generated from 128 bits of cryptographically secure randomness.
- Generate a replacement secure login suffix from the settings screen.
- Configure either the homepage or a separate decoy path for unauthenticated requests to the default login and protected administration endpoints.
- Preserve supported WordPress login, logout, password recovery, registration, and account-confirmation workflows.
- Support network activation, network-wide defaults, and per-site login settings on multisite installations.
- Restore the standard WordPress login route by deactivating the plugin.
- Use lightweight local admin assets without external runtime services, telemetry, or third-party runtime dependencies.
- Run three separate on-demand diagnostics from the plugin's **Diagnostics** action link on the Plugins screen.

## Diagnostics dashboard

Open **Settings → Playful Sparkle Hide Login Diagnostics** to run the tools independently. Diagnostics never execute when the dashboard or a tab loads.

### Login Route Health Check

The health check makes a limited set of same-origin, no-cookie HTTP requests to verify the configured private login route, the default `wp-login.php` route, `wp-admin/`, password recovery and logout URL generation. It detects recognizable login form markup, blocked or redirected endpoints, loopback failures and repeated route values. It never submits a login or recovery form, executes logout, or invalidates the current session.

### Login URL Exposure Scanner

The exposure scanner checks published posts, pages and public custom post types; navigation menu URLs; and currently active text, custom HTML, navigation menu and block widgets. An optional stage requests the homepage and a bounded sample of up to 25 public URLs. It uses bounded batches of 25 records and can be cancelled.

Findings identify references to `wp-login.php` or the configured private path. The scanner never rewrites content or changes settings. A reference is a potential exposure, not proof of a vulnerability. Password-protected content is excluded from the rendered sample.

### Cache Diagnostics

Cache diagnostics make two bounded, unauthenticated GET requests to the private login endpoint with no cookies or credentials. It inspects cache-control, pragma, expires, age, vary, ETag, cache HIT headers and LiteSpeed, Cloudflare and other recognizable cache headers. It also detects recognized active caching plugins.

A cache HIT or public-cache directive is a confirmed or strong cache concern; missing cache headers, varying responses or plugin detection alone are warnings or inconclusive results. Diagnostics do not modify cache plugin, CDN, server or `.htaccess` configuration.

### Result status meanings

- **Passed:** the checked behaviour was consistent with the expected result.
- **Warning:** the result suggests a review or possible caching/routing risk.
- **Failed:** the result indicates a definite blocked, exposed or cacheable concern.
- **Inconclusive:** loopback or response evidence was unavailable, so no security conclusion was drawn.

All loopback requests validate the scheme, host and port against the current site origin. Redirects to external hosts are not followed. Results are kept only in the dashboard response and are not stored in the database or sent to external services.

## Installation

1. Upload the plugin ZIP through **Plugins → Add New Plugin → Upload Plugin**.
2. Activate **Playful Sparkle Hide Login**.
3. Open **Settings → Playful Sparkle Hide Login**.
4. Review the generated login URL and choose whether blocked requests go to the homepage or a custom decoy path.
5. Use **Generate secure suffix** to create a replacement login path when required, then save the settings.
6. Bookmark the complete login URL and exclude it from full-page caching, CDN cache rules, and security rules that would block WordPress authentication requests.

Existing saved login paths are preserved when the plugin is updated. A new installation receives the generated `login-` path automatically.

## Login URL and request handling

The plugin changes the login URL through WordPress request hooks. It does not rename, move, or modify WordPress core files and does not add rewrite rules.

Unauthenticated requests to the default `wp-login.php` and protected administration endpoints use the **Redirection URL** option:

- **Homepage** redirects blocked requests to the WordPress homepage.
- **Custom** redirects blocked requests to the configured decoy path on the site. The login path and custom decoy path must be different.

Requests to the configured private login URL continue through WordPress's normal login processing. The plugin validates custom values and uses safe defaults when stored values are malformed.

## Login integration compatibility

The custom login route continues through WordPress's standard login script and authentication lifecycle. Login integrations that obtain their endpoint through `site_url()`, `network_site_url()`, or `wp_login_url()` and use WordPress's native login and authentication hooks can continue to use their existing integration points.

Themes or extensions that hard-code a direct `wp-login.php` URL bypass WordPress's login URL filters. Those links may lead to the decoy destination and must be updated by their provider or site developer.

On multisite installations, login URLs retain each site's configured WordPress URL, including its domain and subdirectory. Network-wide defaults and per-site overrides remain available.

## Multisite

On multisite installations, network activation provides network-wide login and decoy defaults. Individual sites can use their own login and decoy settings where site-level overrides are available.

Use the network administration settings to manage network defaults. When managing a site-specific activation or configuration with WP-CLI, select the intended site with `--url=https://site.example`.

## Recovery

If the configured login URL is lost, deactivate the plugin with WP-CLI from the WordPress installation directory. Deactivation restores the standard WordPress login and administration routes without deleting the saved plugin settings.

For a normally activated plugin:

```sh
wp plugin deactivate playful-sparkle-hide-login
```

For a network-activated multisite installation:

```sh
wp plugin deactivate playful-sparkle-hide-login --network
```

If WP-CLI cannot load the plugin, retry while skipping it during command bootstrap:

```sh
wp --skip-plugins=playful-sparkle-hide-login plugin deactivate playful-sparkle-hide-login
```

After deactivation, sign in through `/wp-login.php` or `/wp-admin/`. Do not use `wp plugin uninstall` for recovery because uninstalling removes the plugin's saved settings.

See the [WP-CLI plugin deactivate command](https://developer.wordpress.org/cli/commands/plugin/deactivate/) documentation for additional options.

## Important configuration notes

### Keep the login URL accessible

Store the complete private login URL somewhere safe. Exclude its path from page caching at every layer, including cache plugins, hosting or server caches, reverse proxies, and CDNs.

WP Rocket does not automatically exclude custom login URLs. Add the current login path under **Cache → Never Cache URL(s)**. See the [WP Rocket cache-exclusion instructions](https://wp-rocket.me/docs/exclude-pages-from-the-cache/).

### Understand the security boundary

Changing the login URL is an additional obscurity measure. It is not a replacement for strong unique passwords, multi-factor authentication, timely updates, backups, or server-level security controls.

### Keep a custom login and decoy path separate

When the **Custom** redirection option is selected, do not configure the same path for the private login URL and the decoy destination. The plugin validates the pair to prevent conflicting routes and redirect loops. The **Homepage** option does not require a custom decoy path.

## Support

For plugin support, bug reports, or security concerns, contact [Playful Sparkle](https://playfulsparkle.com/) at [hello@playfulsparkle.com](mailto:hello@playfulsparkle.com).

Please report exploitable security issues privately rather than posting them in a public forum.

## License

GPL-2.0-or-later.
