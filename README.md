# Playful Sparkle Hide Login

[GitHub repository](https://github.com/playfulsparkle/playful-sparkle-hide-login) · [Playful Sparkle](https://playfulsparkle.com/)

Playful Sparkle Hide Login gives your WordPress site a private login URL and controls where logged-out visitors are sent when they request the default login or protected administration routes.

**Version:** 1.0.3  
**Requirements declared by the plugin:** WordPress 4.1+ · PHP 7.0+  
**License:** GPL-2.0-or-later

## Features

- **Private login URL:** New installations receive a URL with a cryptographically generated 128-bit random suffix. Rewriting remains disabled until you enable it. You can keep the generated path or generate another secure suffix from the settings screen.
- **Configurable destination for blocked requests:** Send logged-out visitors who request the default `wp-login.php` endpoint or protected administration pages to the site homepage or to a separate same-site path. The custom path is not an arbitrary external URL.
- **WordPress URL integration:** The plugin filters the standard WordPress login URL functions and supported login redirects so integrations that use WordPress APIs can continue to generate the private login URL.
- **Authentication routes:** Supports the normal WordPress login, logout and password-recovery URL flow. It does not submit login or password-recovery forms on behalf of visitors.
- **Multisite:** Supports network-wide settings, per-site choices, site-specific login URLs, My Sites toolbar links, site-management dashboard links and new-site welcome email URLs.
- **Privacy request confirmations:** Removes the private login path from WordPress privacy-request confirmation email links. A valid confirmation request is routed through the private login URL.
- **Registration protections:** On single-site installations, `wp-signup.php` and `wp-activate.php` are blocked by default. An integration can explicitly allow these endpoints with the `playful_sparkle_hide_login_signup_enable` filter. Multisite signup handling follows the network registration configuration.
- **Customizer protection:** Blocks unauthenticated access to `customize.php` while login URL rewriting is enabled.
- **Diagnostics:** Provides an on-demand Login Route Health Check, Login URL Exposure Scanner and Cache Diagnostics dashboard.
- **Conflict handling:** Detects the `Rename wp-login.php` plugin. If that conflicting plugin is active, Playful Sparkle Hide Login deactivates itself and displays an administrator notice.
- **Recovery:** Deactivation restores the standard WordPress login and administration routes without deleting saved settings. Uninstalling removes the plugin's settings.
- **Translations:** German, Hungarian and Slovak translations are included.

The plugin does not rename or modify WordPress core files and does not require rewrite-rule changes. It uses WordPress hooks to handle login URL generation and routing.

## Installation and setup

1. Upload the plugin ZIP through **Plugins → Add New Plugin → Upload Plugin**.
2. Activate **Playful Sparkle Hide Login**.
3. Open **Settings → General** and find the **Playful Sparkle Hide Login** section. The plugin also provides a direct **Settings** link on the Installed Plugins screen.
4. Review the generated **Login URL**. Keep it or select **Generate secure suffix** to create a different path.
5. Choose the **Redirection URL** destination:
   - **Homepage** sends blocked requests to the site homepage.
   - **Custom** sends blocked requests to a separate path on the same site. The default path is `/404/`; you can configure a different path.
6. Bookmark the complete private login URL.
7. Select **Enable login URL rewriting for this site** and save the settings.

Rewriting is disabled after activation or reactivation. Existing active installations retain their saved enabled state when upgraded. Disabling rewriting restores the standard WordPress login URL.

The login and custom redirection paths must be different. The plugin validates path values and rejects reserved or conflicting paths. A custom redirection path is a same-site decoy route; it is not an arbitrary external redirect URL.

## Settings and routing behaviour

When rewriting is enabled:

- WordPress login URL functions are filtered to use the private login path.
- Logged-out requests to the default login endpoint and protected administration pages are handled using the selected redirection destination.
- The private login route loads the standard WordPress login process.
- The plugin adjusts supported login redirects and multisite URLs.
- Unauthenticated Customizer access is blocked.

A theme or plugin that hard-codes a direct `wp-login.php` URL instead of using WordPress login URL functions may bypass URL filtering. Public links in pages, menus, widgets, themes, plugins or front-end redirects can also reveal the private login URL. Review public login links after enabling rewriting.

The plugin does not change XML-RPC or REST API authentication.

### Registration and activation endpoints

On a single-site installation, direct access to `wp-signup.php` and `wp-activate.php` is blocked by default while rewriting is enabled. Developers can opt in to these endpoints with the `playful_sparkle_hide_login_signup_enable` filter. On Multisite, signup behaviour also depends on the network registration setting. When site registration is limited to logged-in users, logged-out requests to `wp-signup.php` are sent to the configured redirection destination to avoid exposing a login link.

### Site Health loopback check

While login rewriting is enabled, the plugin removes WordPress's standard asynchronous loopback-request Site Health test. The plugin provides its own on-demand, bounded loopback diagnostics in the Diagnostics dashboard.

### Caching

Exclude the exact private login URL path from page caching at every layer: WordPress cache plugins, hosting or server caches, reverse proxies and CDNs. The plugin displays the current path in its settings notice. WP Rocket does not automatically exclude custom login URLs; add the path under **Cache → Never Cache URL(s)**. See [WP Rocket: Exclude pages from the cache](https://wp-rocket.me/docs/exclude-pages-from-the-cache/).

## Diagnostics

Open **Diagnostics** using the plugin action link on the Installed Plugins screen. On a network-activated Multisite installation, open it from **Network Admin → Plugins**. Diagnostics are administrator-initiated; they do not run automatically in the background.

### Login Route Health Check

Checks:

- Whether login URL rewriting is enabled.
- Whether the private login endpoint responds with recognizable login-form markup.
- Whether the default `wp-login.php` endpoint is blocked or redirected.
- How an unauthenticated request to the administration endpoint is handled.
- Whether the generated password-recovery endpoint can be requested. It does not submit a recovery form or send an email.
- Whether WordPress can generate a same-origin logout URL. The check does not execute logout or invalidate the current administrator session.
- Whether the configured private, default and redirection routes contain repeated values that could indicate a redirect loop.

The checks use bounded same-origin HTTP requests and do not follow external redirects. A loopback failure is reported as inconclusive rather than proof that a route is broken.

### Login URL Exposure Scanner

Searches for references to the default `wp-login.php` endpoint and the configured private login path in:

- Published content across public post types, excluding attachments.
- Navigation menu items.
- Active Text, Custom HTML, Navigation Menu and Block widgets.

You can optionally inspect the rendered homepage and a bounded sample of up to 24 published public URLs. The rendered-page inspection is performed in small batches with request limits and supports cancellation.

A finding is a potential reference that needs review. It does not automatically prove that a visitor can use the link or that a security incident has occurred. The scan does not inspect every possible source of links, such as arbitrary theme files, plugin source files, external services or every custom database table.

### Cache Diagnostics

Makes two bounded, unauthenticated requests to the private login URL and compares cache-related response headers, including `Cache-Control`, `Age`, `ETag`, `Expires`, `Vary`, `X-Cache`, `X-LiteSpeed-Cache`, `CF-Cache-Status` and `Server-Timing` where present.

It also identifies these recognized active WordPress caching plugins:

- LiteSpeed Cache
- WP Rocket
- W3 Total Cache
- WP Super Cache
- WP Fastest Cache

Detecting a cache plugin does not prove that the private login route is cached. Missing or inconclusive headers do not prove that it is safe from caching. The diagnostic does not change plugin, server, proxy or CDN settings.

### Diagnostics privacy and limits

Diagnostics are manual, administrator-only and read-only. Diagnostic AJAX requests are nonce- and capability-checked. The tools do not submit login or password-reset forms, send password-reset emails, execute logout or follow external redirects. Results are displayed in the dashboard and are not stored as diagnostic history or sent to an external service. Local HTTP restrictions, hosting firewalls or server configuration can prevent loopback requests; in that case, the result may be inconclusive.

Results use **Passed**, **Warning**, **Failed** and **Inconclusive** statuses.

## WordPress Multisite

When network-activated, rewriting starts disabled across the network. A super administrator can configure the network defaults in **Network Admin → Settings** and enable rewriting for the network. Individual sites can disable rewriting or use their own login URL settings while the network feature is enabled.

Disabling the network-wide switch restores the standard login route on every site while retaining site-specific choices. Those choices can take effect again if network rewriting is re-enabled.

The plugin updates supported links in the **My Sites** toolbar menu, site-management dashboard actions and new-site welcome emails to use each site's active login URL.

When using WP-CLI to target a specific site, supply its URL with `--url=https://site.example`.

## Compatibility and known limitations

- The plugin relies on WordPress URL functions and standard authentication hooks. Hard-coded `wp-login.php` links may need to be updated separately.
- XML-RPC and REST API authentication are not changed.
- On single-site installations, signup and activation endpoints are blocked by default while rewriting is enabled. See the registration section above for the opt-in filter.
- The standard WordPress asynchronous loopback Site Health test is removed while rewriting is enabled; use the plugin's bounded Login Route Health Check instead.
- The plugin is incompatible with the separate **Rename wp-login.php** plugin. If that plugin is detected, Playful Sparkle Hide Login deactivates itself and displays an administrator notice.
- The private login path must be excluded from page caches, reverse proxies and CDNs. Plugin detection and response-header checks cannot inspect every hosting-level cache rule.
- Login URL hiding is an additional obscurity measure, not a replacement for strong unique passwords, multi-factor authentication, timely updates, backups or other security controls.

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

After deactivation, sign in through `/wp-login.php` or `/wp-admin/`. Do not uninstall the plugin to recover access: uninstalling removes the saved settings.

See the [WP-CLI plugin deactivate command](https://developer.wordpress.org/cli/commands/plugin/deactivate/).

## Development

The repository includes Composer, Node.js, PHPUnit, JavaScript tests, PHP/JavaScript/CSS linting, translation scripts and ZIP packaging.

**Requirements for the development workflow:**

- PHP and Composer
- Node.js 22.19 or later
- npm 10 or later
- WP-CLI for WordPress translation commands

Install dependencies:

```bash
composer install
npm ci
```

Run checks and tests:

```bash
npm run lint
npm test
composer test
```

Generate or update translations:

```bash
npm run make-pot
npm run update-po
npm run make-mo
```

Build and package the plugin:

```bash
npm run build
```

Or create the distribution ZIP without running the complete build sequence:

```bash
npm run zip
```

The `build` script validates Composer configuration, runs linting and tests, then creates the distribution ZIP. The WordPress integration workflow provisions WordPress and MariaDB, activates the plugin, and exercises selected HTTP routes and password-reset handling.

## Translation maintenance

The translation template is `languages/playful-sparkle-hide-login.pot`. Existing PO files should be updated incrementally after source changes; line-number changes alone do not require retranslating unchanged strings.

The repository includes German (`de_DE`), Hungarian (`hu_HU`) and Slovak (`sk_SK`) PO and MO files. Use the translation commands above to regenerate the POT, merge new strings into existing PO files and compile MO files.

## Support and security reports

For support requests and bug reports, use the [GitHub issue tracker](https://github.com/playfulsparkle/playful-sparkle-hide-login/issues) or contact [Playful Sparkle](https://playfulsparkle.com/) at [hello@playfulsparkle.com](mailto:hello@playfulsparkle.com).

Please report exploitable security vulnerabilities privately by email rather than posting exploit details in a public issue.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
