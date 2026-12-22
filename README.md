<p align="center">
  <a href="https://wordpress.org/plugins/mudrava-admin-tweaks/">
    <img src=".wordpress-org/banner-1544x500.png" alt="MUDRAVA Admin Tweaks - 30+ admin tweaks for WordPress" />
  </a>
</p>

<h1 align="center">MUDRAVA Admin Tweaks</h1>

<p align="center">
  30+ individually toggleable admin-area tweaks for WordPress - branding, list-table columns, media handling, security hardening, notification control and cleanup. One lightweight plugin instead of a dozen micro-plugins.
</p>

<p align="center">
  <a href="https://wordpress.org/plugins/mudrava-admin-tweaks/"><img src="https://img.shields.io/wordpress/plugin/v/mudrava-admin-tweaks" alt="WordPress plugin version"></a>
  <a href="https://wordpress.org/plugins/mudrava-admin-tweaks/"><img src="https://img.shields.io/wordpress/plugin/dt/mudrava-admin-tweaks" alt="WordPress plugin downloads"></a>
  <a href="https://wordpress.org/plugins/mudrava-admin-tweaks/"><img src="https://img.shields.io/badge/WordPress-6.6%2B-blue?logo=wordpress&logoColor=white" alt="WordPress 6.6+"></a>
  <img src="https://img.shields.io/badge/Tested%20up%20to-WordPress%207.2-21759B?logo=wordpress&logoColor=white" alt="Tested up to WordPress 7.2">
  <a href="https://www.php.net/"><img src="https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white" alt="PHP 8.2+"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-GPLv2-green" alt="GPL-2.0-or-later"></a>
  <a href="https://mudrava.com/en/"><img src="https://img.shields.io/badge/by-MUDRAVA-021D69" alt="MUDRAVA"></a>
</p>

---

## Why MUDRAVA Admin Tweaks?

Small admin fixes usually mean installing another micro-plugin - for one column, one redirect, one logo swap. Ten of those later your site is slow, bloated and full of abandoned code.

**MUDRAVA Admin Tweaks** bundles every one of those little fixes into a single, dependency-free plugin. Each tweak is an independent toggle: enabled tweaks register their hooks, while disabled tweak hooks are not registered. The base admin page, assets and AJAX handlers remain available.

| Micro-plugin zoo | MUDRAVA Admin Tweaks |
|---|---|
| 10+ plugins, 10+ update streams | 1 plugin, 1 update |
| Unknown, stale codebases | One maintained codebase |
| Duplicated options pages | Single tabbed dashboard |
| Hooks always loaded | Zero overhead when toggled off |

## Features

### General

- **Custom login / logout redirects** - send users anywhere after login or logout
- **Change admin & user email without confirmation** - skip the verify step
- **Allow username changes** - unlock the username field on profile pages (WP 6.7+)
- **Disable fullscreen block editor** - keep Gutenberg out of fullscreen

### Branding

- **Custom footer text & logo** - replace "Thank you for creating with WordPress" with your agency credit
- **Custom admin bar logo** - swap the WordPress logo for your own, with a custom target URL
- **Hide WP logo from admin bar** - or remove the icon entirely
- **"Visit Site" in a new tab**

### Columns

- **ID column** - sortable, on post types *and* the Media Library
- **Featured image column** - thumbnail preview for selected post types
- **Modified date column** - sortable "Last Modified" that matches core styling

### Media

- **Disable big-image scaling** - keep originals above 2560 px untouched
- **Disable year/month folders** - flat uploads directory
- **Randomize upload filenames** - privacy-friendly renaming
- **Rename file to post slug** - automatic, on upload
- **Disable Gravatars** - stop calling external avatar servers

### Security

- **Hide WordPress version** - generator tag, query strings and admin footer
- **Disable file editor** - hard-lock Theme/Plugin file editors
- **Block `/wp-json/wp/v2/users`** - stop username enumeration
- **Remove REST API link header**, **remove X-Pingback**
- **Disable front-end search** - reversible 302 on `?s=`

### Notifications & Cleanup

- Silence Site Health, auto-update, email-verification, new-user and password-change emails
- Limit or disable revisions, tune trash intervals, control RSS feeds
- Strip "Category:" / "Tag:" / "Author:" archive title prefixes
- One-click **force-logout** of all sessions and an AJAX **test email**

## Screenshots

> Screenshots are available on the [WordPress.org plugin page](https://wordpress.org/plugins/mudrava-admin-tweaks/).

**Settings Dashboard** - tabbed UI with live search, toggle switches, AJAX saving.

**Branding** - footer text/logo, admin bar logo replacement, "Visit Site" in a new tab.

**Admin Columns** - Posts list with ID, featured-image thumbnail and Modified columns.

**Media Library** - the ID column added to the Media table.

**Security** - version hiding, file-editor lock, REST user-endpoint block and more.

## Requirements

- WordPress 6.6+
- Tested up to WordPress 7.2
- PHP 8.2+

## Installation

1. Upload the `mudrava-admin-tweaks` folder to `/wp-content/plugins/`.
2. Activate **MUDRAVA Admin Tweaks** on the Plugins screen.
3. Open **Admin Tweaks** in the admin menu.
4. Flip the switches you need and click **Save Changes**.

No theme edits required. Every tweak is off until you enable it.

## Architecture

```
mudrava-admin-tweaks.php   # standalone loader (autoloader, activation hooks, bootstrap)
src/Core/                  # shared core: AbstractModule, AdminUI, Icons, Sanitize
src/Modules/AdminTweaks/   # module orchestrator, settings view and assets
src/Modules/AdminTweaks/Hooks/ # domain traits for settings, AJAX and tweak groups
uninstall.php              # complete option cleanup
tools/build-zip.sh         # wp.org release packaging
```

The plugin uses a `manifest()` contract in `AbstractModule` and domain traits for each tweak group. Enabled tweaks register their hooks only when their toggle is enabled. Disabled tweaks do not register tweak-specific hooks.

## Development

```bash
# lint every PHP file
find . -name '*.php' -exec php -l {} \;

# build the wp.org-ready release zip
./tools/build-zip.sh
```

## Security & Privacy

- No telemetry or analytics collection. The test email action uses the configured WordPress mail transport and can make outbound SMTP requests. Other WordPress core features may make requests independently.
- All AJAX endpoints: nonce + `manage_options` capability checks.
- All stored input sanitized (`esc_url_raw`, `wp_kses_post`, allow-lists); all output escaped.
- Sensitive toggles (username edit, force logout) are admin-only and server-side enforced.

## FAQ

**Does it slow down my site?**
Every tweak is off by default. Disabled tweaks do not register tweak-specific hooks. The base plugin still loads its core classes, admin page, assets and AJAX handlers, so runtime cost depends on the enabled features and WordPress configuration.

**Will it conflict with my page builder or WooCommerce?**
Tweaks are scoped to the admin area and to specific screens. Each one is an
independent switch, so if something behaves differently you can turn off the
single tweak responsible instead of deactivating the whole plugin.

**Is it multisite compatible?**
Settings are per-site. Network-wide activation is supported; each site keeps
its own toggles.

**What happens on uninstall?**
`uninstall.php` deletes every option the plugin created. No leftovers.

## Community

- [Contributing guide](CONTRIBUTING.md) - how tweaks are built and tested
- [Security policy](SECURITY.md) - private vulnerability reports
- [Code of Conduct](CODE_OF_CONDUCT.md)
- [Accessibility statement](ACCESSIBILITY.md)
- [Support options](SUPPORT.md)

## License

GPL-2.0-or-later - see [LICENSE](LICENSE).

## Support

[support@mudrava.com](mailto:support@mudrava.com) · [mudrava.com/en/](https://mudrava.com/en/)
