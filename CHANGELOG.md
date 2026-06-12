# Changelog

## 1.2.0 - 2026-06-12

### Dashboard
- Redesigned welcome dashboard with intro card, ShadowKrypt logo, greeting, and site meta chips.
- Expanded stat cards for security, SMTP, performance, speed, and blocked updates.
- Added site snapshot chips, security overview, performance/hide manager rows, recent activity, and quick actions.
- Improved responsive dashboard layout and removed extra bottom scroll gap.

### Admin UI
- Added rounded admin top bar with highlighted current page title (Dashboard, Security, etc.).
- Added dark mode toggle and theme on all ShadowKrypt admin screens except Speed Optimisation.
- Improved full-width layout, page gutters, and sticky in-panel scrolling.
- Fixed WordPress sidebar menu scroll and removed blank space from `wpfooter` height sync.
- Hidden third-party admin notices on ShadowKrypt pages.
- Added smooth crossfade tab switching on Hide Manager and Update Manager.
- Removed sticky tab bars.

### Auto-Save
- Removed manual save buttons from Hide Manager, Security, and Update Manager.
- Added debounced auto-save for hide rules, security settings, and update blocking settings.

### Update Manager
- Rebuilt Block All and individual block sections with clearer cards and dark-mode text.
- Fixed update blocking hooks so blocked plugins/themes no longer show update notices.
- Block All now checks all individual toggles in the active tab.
- Unchecking one item while Block All is on turns off Block All master toggle.
- Added `class-shadowkrypt-update-blocker.php` for WordPress.org Plugin Check compatibility.

### Assets & Branding
- Fixed dashboard logo rendering with optimised `shadowkrypt_logo.svg` asset.

### WordPress.org Readiness
- Added `readme.txt` with short description, FAQ, changelog, and upgrade notice.
- Removed hidden dotfiles (`.DS_Store`, `.gitignore`, `.distignore`) from plugin package.
- Bumped plugin version to `1.2.0` and updated `SCWP_VERSION`.

## 1.1.0 - 2026-06-08

### Speed Optimisation Module
- Added the **Speed Optimisation** submenu under ShadowKrypt.
- Added a new `class-shadowkrypt-speed-optimisation.php` module and dedicated `speed-optimisation.css` stylesheet.
- Added a dashboard quick action link for Speed Optimisation.

### Caching Stack
- Added full page cache for logged-out visitors with static HTML output.
- Added HTML minification for frontend page output.
- Added GZIP compression when server support is available.
- Added page cache storage in `wp-content/cache/shadowkrypt/`.
- Added automatic cache invalidation on post, comment, theme, and plugin changes.
- Added **Clear Page Cache** control from the speed dashboard.

### Asset Optimisation
- Added defer CSS loading for non-render-blocking stylesheets.
- Added defer non-critical JavaScript on the frontend.
- Added removal of `?ver=` query strings from CSS and JS URLs.
- Added disable emoji scripts.
- Added disable oEmbed/embed scripts and discovery links.
- Added HTML head cleanup (RSD, wlwmanifest, generator, shortlink, REST tags).
- Added disable Heartbeat on the frontend.
- Added disable Dashicons for logged-out visitors.
- Added limit post revisions with configurable revision cap.
- Added disable XML-RPC.
- Added disable jQuery Migrate on the frontend.
- Added preconnect hints for Google Fonts.
- Added DNS prefetch hints for common third-party hosts.
- Added optional disable block library CSS on the frontend.

### Image Optimisation
- Added lazy loading for images in content and attachments.
- Added stable image width/height attributes to reduce CLS.

### One-Click Speed Controls
- Added **Ultra Fast Mode** to enable the full optimisation bundle for 90+ scores.
- Added **Recommended** preset for safe one-click setup.
- Added **Run Speed Audit** to measure homepage response time, HTML size, and cache status.
- Added Performance Score and Core Web Vitals target calculations.

### Speed Dashboard UI
- Added rocket launch preloader with ignition switch on menu entry.
- Added futuristic dark speed dashboard shell with grid background and glow effects.
- Added animated performance and Core Web Vitals gauge rings.
- Added tabbed layout for Caching, Assets, Images, and System settings.
- Added live telemetry panel for audit results.
- Added entrance, toggle, tab, ring, and launch animations.
- Added breadcrumb navigation back to the main ShadowKrypt dashboard.

### Auto-Save
- Removed the manual Save Settings button from Speed Optimisation.
- Added auto-save when optimisation toggles change.
- Added auto-save when revision limit changes.
- Added footer save status text (`Auto-save enabled`, `Saving...`, `Saved automatically`).

### Version
- Bumped plugin version from `1.0.0` to `1.1.0`.
- Updated `SCWP_VERSION` constant for asset cache busting.

## 1.0.0 - 2026-06-01

- Renamed the public plugin name and slug to ShadowKrypt for WordPress.org restricted-term compliance.

## 1.0.0 - 2026-06-01

- Removed update-transient filtering and Update Manager controls for WordPress.org compatibility.

## 1.0.0 - 2026-06-01

- Added Performance Score and Health Score stats to the Performance page.
- Updated scan buttons to replace Run placeholders with live results.
- Added score values inside plugin scan and Site Health result summaries.

## 1.0.0 - 2026-06-01

- Added the Performance submenu under ShadowKrypt.
- Added plugin performance scanning.
- Added heavy plugin detection by score, size, files, and callbacks.
- Added WordPress Site Health check results inside ShadowKrypt.

## 1.0.0 - 2026-06-01

- Added the SMTP Setup Checker submenu under ShadowKrypt.
- Added SMTP/mail setup diagnostics.
- Added a test email sender.
- Added failed email logging from WordPress mail errors.

## 1.0.0 - 2026-06-01

- Added the Security submenu under ShadowKrypt.
- Added file change monitoring for plugin and theme files.
- Added suspicious administrator account alerts.
- Added an IP-based failed login attempt limiter.

## 1.0.0 - 2026-06-01

- Adjusted Download button corners to match native WordPress buttons.

## 1.0.0 - 2026-06-01

- Improved native Download button styling on plugin and theme screens.
- Scoped download button assets to native WordPress plugin and theme pages.

## 1.0.0 - 2026-06-01

- Added native Download links for installed plugins on the WordPress Plugins screen.
- Added native Download buttons for installed themes on the WordPress Themes screen.
- Added secure zip generation for plugin and theme package downloads.

## 1.0.0 - 2026-06-01

- Renamed the dashboard submenu to ShadowKrypt.

## 1.0.0 - 2026-06-01

- Renamed the hide submenu from Hide Plugin Theme Name to Hide Theme Plugin.

## 1.0.0 - 2026-06-01

- Added a modern welcome dashboard as the top-level ShadowKrypt page.
- Moved plugin and theme hiding controls into a new Hide Theme Plugin submenu.
- Added dashboard stats and shortcut cards for hide controls, update rules, and cleanup settings.

## 1.0.0 - 2026-06-01

- Added a Settings action link beside Deactivate on the WordPress Plugins screen.

## 1.0.0 - 2026-06-01

- Added an After Deactivation setting.
- Added optional cleanup that clears hidden plugin, hidden theme, and update-block rules on deactivation.

## 1.0.0 - 2026-06-01

- Switched the ShadowKrypt admin interface to light mode.
- Refreshed cards, tabs, badges, shadows, and update manager states for the lighter design.

## 1.0.0 - 2026-06-01

- Added the Update Manager submenu under ShadowKrypt.
- Added plugin update blocking controls.
- Added theme update blocking controls.
- Added global controls for blocking every plugin update or every theme update.
- Added update status badges and matching admin UI styles.
- Added README documentation.

## 1.0.0 - 2026-05-18

- Initial release.
- Added plugin hiding.
- Added theme hiding.
- Added self-hiding mode.
- Added custom admin UI with AJAX saving.
