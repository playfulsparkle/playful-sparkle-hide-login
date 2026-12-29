# Playful Sparkle Hide Login

[GitHub repository](https://github.com/playfulsparkle/playful-sparkle-hide-login)

Change the public WordPress login URL and route unauthenticated requests to the default login and protected administration endpoints to a separate decoy URL.

**Requirements:** WordPress 4.1 or later · PHP 7.0 or later
**Version:** 1.0.2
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
- Use lightweight local administration assets without external runtime services, telemetry, or third-party runtime dependencies.
- Provide three separate, on-demand diagnostic tools for login routing, public login URL references, and caching behaviour.

## Diagnostics dashboard

Open **Plugins → Installed Plugins → Playful Sparkle Hide Login → Diagnostics** using the plugin's action link. For a network-activated plugin, use **Network Admin → Plugins → Diagnostics**. The dashboard has three separate tabs. No diagnostic runs when the dashboard or a tab loads; each scan starts only after the administrator clicks its Scan button.

### Login Route Health Check

The health check makes a limited set of same-origin, unauthenticated HTTP requests to inspect the configured private login endpoint, the default `wp-login.php` endpoint, `/wp-admin/`, and the generated password-recovery endpoint. It also checks logout URL generation without executing logout or invalidating the current session. The response inspection looks for recognizable login-form markup, HTTP errors, redirect responses and unavailable loopback requests. A separate route-value check identifies repeated configured login, decoy, administration and homepage URLs that may indicate a routing conflict; it does not follow a live redirect chain.

No login or password-recovery form is submitted, and no password-reset email is sent. Requests have a bounded timeout and response size, send no authentication cookies, and do not follow redirects.

### Login URL Exposure Scanner

The scanner searches published content in public, searchable post types (excluding media attachments), navigation-menu item URLs, and active sidebar widget configurations. Widget checks cover the standard Text, Custom HTML, Navigation Menu and block widgets. It looks for textual references to `wp-login.php` and the configured private login path.

An optional rendered-content stage requests the homepage and a sample of up to 24 published public content URLs, for a maximum of 25 URLs. Password-protected entries are excluded from this rendered sample. Only same-origin URLs are requested, response bodies are size-limited, and redirects are not followed. The scan advances through AJAX requests and can be cancelled.

Findings include the affected content or resource, the type of reference, a short sanitized excerpt where available, and an administration link when one can be provided. The scanner is read-only: it does not rewrite content, change menus or widgets, or modify plugin settings. A reference is a potential exposure, not proof of a vulnerability. The content search is based on text matching and may require manual review to distinguish intentional login links from accidental references.

### Cache Diagnostics

Cache diagnostics make two bounded, unauthenticated GET requests to the configured private login endpoint without cookies or credentials. They inspect `Cache-Control`, `Pragma`, `Expires`, `Age`, `Vary`, `ETag`, and recognizable cache-status headers, including `X-Cache`, `X-LiteSpeed-Cache` and `CF-Cache-Status`. The dashboard also identifies selected active WordPress caching plugins: LiteSpeed Cache, WP Rocket, W3 Total Cache, WP Super Cache and WP Fastest Cache.

A cache HIT indicator or publicly cacheable directive is reported as a cache concern. Positive `Age`, entity tags, varying or ambiguous directives, and cache-plugin detection are treated as warnings or contextual evidence rather than proof that the login page is cached. Missing cache headers do not prove that a response is uncached. The tool does not modify cache-plugin, CDN, proxy, server or `.htaccess` configuration.

### Diagnostic status meanings

- **Passed:** the checked behaviour was consistent with the expected result.
- **Warning:** the result suggests a possible routing or caching issue that should be reviewed.
- **Failed:** the check detected a definite issue, such as a login form exposed at the default endpoint or a clear cache HIT indicator.
- **Inconclusive:** the required loopback or response evidence was unavailable, so no security conclusion was drawn.

Diagnostic HTTP requests accept only the current site's scheme, host and port. They send no authentication cookies, use bounded timeouts and response sizes, and do not follow redirects. Results are returned to the dashboard and are not saved to the database or sent to external services. Diagnostics do not run on frontend requests or in the background.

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

## Changelog

### 1.0.2

- Added bounded, cursor-based exposure scanner pagination and explicit diagnostic stage validation.
- Added per-request and aggregate HTTP time budgets to on-demand diagnostics.
- Added request-local origin and plugin activation caching, versioned legacy settings migration and administration-only diagnostic initialization.
- Improved exposure scan cancellation, DOM batching and completed-controller cleanup.
- Corrected plugin dismissal transient cleanup and split frontend/core origin validation.
- Refined Plugin Check nonce and input-validation handling.

### 1.0.1

- Added a separate, on-demand diagnostics dashboard with Login Route Health Check, Login URL Exposure Scanner and Cache Diagnostics tabs.
- Added same-origin, unauthenticated route checks for the private login URL, default login endpoint, administration endpoint and password-recovery endpoint.
- Added read-only scans for login endpoint references in published public content, navigation menus, active supported widgets and an optional rendered-page sample.
- Added cache-header inspection and detection of selected active WordPress caching plugins.
- Added bounded HTTP requests, external-origin validation, result statuses and cancellable exposure scanning.

### 1.0.0

- Initial release

## License

GPL-2.0-or-later.
