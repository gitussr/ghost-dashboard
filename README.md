# Ghost Dashboard

A calm, pure-white reimagining of the WordPress admin. The left sidebar is replaced by a floating dock at the bottom of the screen, the home screen is focused, and the type is small and precise: JetBrains Mono for interface text, Newsreader for headings.

![The Ghost Dashboard home screen: a greeting, site stats, dashboard widgets and the floating dock at the bottom](docs/screenshot-dashboard.png)

It is a skin, not a fork. **WordPress core is never touched**: everything is CSS and JavaScript scoped to the admin, and the stock admin is always one step away.

- **Version:** 1.7.1
- **Requires:** WordPress 6.0+, PHP 7.4+
- **License:** GPL-2.0-or-later

## Features

- **Floating dock** in place of the left menu, with submenus, full keyboard navigation (arrow keys, Esc) and an admin search on <kbd>⌘K</kbd> / <kbd>Ctrl K</kbd>.
- **Focused dashboard** with a clean home screen.
- **Quiet visual system:** white canvas, flat hairlines, square corners and a verdigris accent.
- **Self-hosted fonts.** Nothing is loaded from Google or any other CDN.
- **Switchable modules**, all **off by default**.

### Modules

| Module | Tier | What it does |
| --- | --- | --- |
| Maintenance mode | Free | Shows visitors a clean "back soon" or "coming soon" page while you work. Logged-in editors still see the live site. |
| Cleanup & speed | Free | Clears out revisions, spam and expired data, trims front-end bloat, calms the heartbeat and duplicates any post or page in one click. |
| Ghost login screen | Free | Restyles the sign-in page to match the dashboard and shows your site name instead of the WordPress logo. |
| Security | Pro | Stops password guessing, hides the login page behind your own address, turns off XML-RPC and the version tag, and enforces strong admin passwords. |
| Activity log | Pro | A searchable record of logins, failed logins, content, plugin, theme, user and key settings changes, with CSV export. |
| 404s & redirects | Pro | Shows which missing URLs visitors and search engines hit, and sends them to the right page with a 301 in one click. |
| White label | Pro | Puts your brand on the admin: your logo on the login screen and toolbar, your accent colour, your footer, and no WordPress logo, news or welcome panel. |

Turn modules on under **Ghost → Modules** in wp-admin. Pro modules unlock with a licence key entered on the same page.

## Installation

1. Download this repository as a ZIP (**Code → Download ZIP**), or clone it into `wp-content/plugins/`:
   ```sh
   cd wp-content/plugins
   git clone https://github.com/gitussr/ghost-dashboard.git
   ```
2. In wp-admin, go to **Plugins** and activate **Ghost Dashboard**.
3. Open **Ghost → Modules** to switch on any modules you want.

## Getting back to the classic admin

You can always get the stock WordPress admin back:

- **One page:** add `?ghost=off` to any admin URL.
- **Per user:** **Profile → Ghost Dashboard → Admin layout**, then tick *Use the classic WordPress admin*.
- **Everywhere:** deactivate the plugin. Nothing in WordPress core changes, so there is nothing to undo.

## Configuration constants

Add these to `wp-config.php` when you need them:

| Constant | Purpose |
| --- | --- |
| `GHOST_DASHBOARD_SAFE_MODE` | `true` stops every module from running. Use it if a module locks you out, for example after you lose a custom login address set by the Security module. |
| `GHOST_DASHBOARD_DEV_PRO` | `true` unlocks Pro modules for **local development only**. |
| `GHOST_DASHBOARD_LS_STORE_ID` / `GHOST_DASHBOARD_LS_PRODUCT_ID` | Lemon Squeezy store and product IDs used to validate Pro licences. Defaults are in `includes/config.php`. |
| `GHOST_DASHBOARD_BUY_URL` | Where the "get Pro" link points. |

```php
// Locked out? Turn every module off:
define( 'GHOST_DASHBOARD_SAFE_MODE', true );
```

## Project structure

```
ghost-dashboard.php        Plugin bootstrap and the admin skin
includes/
  config.php               Licence store settings
  class-gd-admin.php       Ghost menu and module pages
  class-gd-license.php     Pro licence checks (Lemon Squeezy License API)
  class-gd-module.php      Base class for modules
  class-gd-modules.php     Module registry and safe mode
  modules/                 One file per module
assets/                    Admin, login and dock CSS/JS, plus self-hosted fonts
templates/maintenance.php  Visitor page for maintenance mode
uninstall.php              Cleans up options and tables when the plugin is deleted
```

## License

Ghost Dashboard is free software, released under the [GNU General Public License v2.0 or later](LICENSE.txt).
Copyright © 2026 [Chiranjit Karmakar](https://chiranjitkarmakar.com).

Bundled fonts (JetBrains Mono, Newsreader, Doto) are used under the SIL Open Font License; their licences are in `assets/fonts/`.
