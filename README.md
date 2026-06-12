# ShadowKrypt

Tested up to: 7.0

Stable tag: 1.2.0

License: GPL v2 or later

License URI: https://www.gnu.org/licenses/gpl-2.0.html

Hide plugins and themes from the dashboard while keeping them active, plus security, SMTP, performance, update control, and speed tools.

## Features

### Hide Manager
- Hide selected plugins from the Plugins screen.
- Hide selected themes from theme listings.
- Hide ShadowKrypt itself from the Plugins screen.
- Choose whether visibility rules are kept or cleared when the plugin is deactivated.
- Open settings directly from the WordPress Plugins screen.

### Dashboard
- Start from a modern welcome dashboard with quick stats and shortcuts.
- View security, SMTP, performance, and speed status at a glance.

### Downloads
- Download installed plugins and themes as zip files from the native WordPress Plugins and Themes screens.

### Security
- Monitor plugin and theme file changes from the Security menu.
- Review suspicious administrator account activity.
- Limit failed login attempts by IP address.
- Optional custom admin access path.

### SMTP Setup Checker
- Check SMTP/mail setup from the SMTP Setup Checker menu.
- Send a test email through WordPress.
- Keep a failed email log for troubleshooting.

### Performance
- Scan plugin performance signals from the Performance menu.
- Detect heavy plugins by size, file count, callbacks, and score.
- Review WordPress Site Health checks inside ShadowKrypt.
- Show live Performance Score and Health Score after checks run.

### Speed Optimisation (New in 1.1.0)
- Open a futuristic speed dashboard from **ShadowKrypt > Speed Optimisation**.
- Launch the screen with an animated rocket preloader and ignition switch.
- Enable **Ultra Fast Mode** to apply the full optimisation stack for 90+ performance scores.
- Apply a safe **Recommended** preset with one click.
- Run a **Live Speed Audit** to measure homepage response time, HTML size, and cache status.
- Clear generated page cache from the speed dashboard.
- Auto-save every toggle and revision limit change — no manual save button required.

#### Integrated Caching Stack
- Full page cache for logged-out visitors (static HTML).
- HTML minification to reduce page output size.
- GZIP compression when the server supports it.

#### Asset Optimisation
- Defer CSS loading to reduce render-blocking styles.
- Defer non-critical JavaScript on the frontend.
- Remove `?ver=` query strings from CSS and JS URLs.
- Disable emoji scripts and oEmbed/embed discovery.
- Clean up unnecessary tags from the HTML head.
- Disable Heartbeat on the frontend.
- Disable Dashicons for logged-out visitors.
- Limit post revisions to reduce database bloat.
- Disable XML-RPC when not needed.
- Disable jQuery Migrate on the frontend.
- Preconnect Google Fonts and add DNS prefetch hints.
- Optionally disable block library CSS on the frontend.

#### Image Optimisation
- Lazy load images with `loading="lazy"` and `decoding="async"`.
- Add stable width and height attributes to reduce layout shift (CLS).

#### Speed Dashboard UI
- Animated performance and Core Web Vitals score rings.
- Tabbed controls for Caching, Assets, Images, and System settings.
- Live telemetry panel for audit results.
- Futuristic dark UI with entrance, toggle, and launch animations.

## Installation

1. Upload the `shadowkrypt` folder to `wp-content/plugins/`.
2. Activate **ShadowKrypt** from the WordPress Plugins screen.
3. Open **Settings** from the ShadowKrypt row on the WordPress Plugins screen.

## Usage

Use **ShadowKrypt** to view the welcome dashboard.

Use **ShadowKrypt > Hide Theme Plugin** to control plugin and theme visibility.

Use **Settings > After Deactivation** to choose whether visibility rules should be kept or cleared when ShadowKrypt is deactivated.

Use **ShadowKrypt > Security** to monitor file changes, review administrator accounts, and enable login attempt limiting.

Use **ShadowKrypt > SMTP Setup Checker** to check mail setup, send a test email, and review failed email logs.

Use **ShadowKrypt > Performance** to scan plugin performance signals, detect heavy plugins, and review Site Health checks.

Use **ShadowKrypt > Speed Optimisation** to:
1. Flip the launch switch on the rocket preloader screen.
2. Click **Ultra Fast Mode** for the full 90+ optimisation bundle.
3. Fine-tune individual caching, asset, and image options in the tabs.
4. Run **Run Audit** to check homepage speed signals.
5. Use **Clear Cache** after content or design changes.

Use the main WordPress **Plugins** and **Themes** screens to download installed plugins and themes as zip files.

## Version

Current version: `1.2.0`

## Requirements

- WordPress 5.6 or newer
- PHP 7.4 or newer
- PHP Zip extension (for plugin/theme downloads)

## License

GPL v2 or later.
