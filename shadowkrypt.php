<?php
/**
 * Plugin Name: ShadowKrypt
 * Plugin URI: https://devotafsin.site/shadowkrypt
 * Description: Stealth-hide any plugin or theme from the WordPress dashboard. Hidden items remain fully functional but invisible to all dashboard users.
 * Version: 1.2.0
 * Author: Devo Tafsin
 * Author URI: https://devotafsin.site
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: shadowkrypt
 * Domain Path: /languages
 * Requires at least: 5.6
 * Requires PHP: 7.4
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Plugin constants
define( 'SCWP_VERSION', '1.2.0' );
define( 'SCWP_PLUGIN_FILE', __FILE__ );
define( 'SCWP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SCWP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SCWP_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Whether the current admin screen belongs to ShadowKrypt.
 *
 * @return bool
 */
function scwp_is_admin_screen() {
    if ( ! is_admin() ) {
        return false;
    }

    $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
    if ( '' === $page ) {
        return false;
    }

    static $pages = array(
        'shadowkrypt-settings',
        'shadowkrypt-hide-manager',
        'shadowkrypt-security',
        'shadowkrypt-smtp-checker',
        'shadowkrypt-performance',
        'shadowkrypt-speed-optimisation',
        'shadowkrypt-update-manager',
    );

    return in_array( $page, $pages, true );
}

/**
 * Whether the current admin screen is Speed Optimisation.
 *
 * @return bool
 */
function scwp_is_speed_screen() {
    if ( ! is_admin() ) {
        return false;
    }

    $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';

    return 'shadowkrypt-speed-optimisation' === $page;
}

/**
 * Add body class on ShadowKrypt admin screens for layout scoping.
 *
 * @param string $classes Space-separated admin body classes.
 * @return string
 */
function scwp_admin_body_class( $classes ) {
    if ( scwp_is_admin_screen() ) {
        $classes .= ' scwp-admin-screen';
    }

    if ( scwp_is_speed_screen() ) {
        $classes .= ' scwp-speed-screen';
    }

    return $classes;
}
add_filter( 'admin_body_class', 'scwp_admin_body_class' );

/**
 * Register dark mode for ShadowKrypt admin pages (except Speed Optimisation).
 */
function scwp_register_admin_dark_mode() {
    add_action( 'admin_head', 'scwp_admin_dark_mode_early', 0 );
    add_action( 'admin_notices', 'scwp_admin_dark_mode_toggle', 0 );
}
add_action( 'plugins_loaded', 'scwp_register_admin_dark_mode' );

/**
 * Apply dark mode class before paint to avoid flash between admin pages.
 */
function scwp_admin_dark_mode_early() {
    if ( ! scwp_is_admin_screen() || scwp_is_speed_screen() ) {
        return;
    }

    ?>
    <style id="scwp-dark-mode-critical">
        html.scwp-theme-dark,
        html.scwp-theme-dark body.scwp-admin-screen,
        html.scwp-theme-dark body.scwp-admin-screen #wpcontent,
        html.scwp-theme-dark body.scwp-admin-screen #wpbody-content {
            background-color: #0f1419;
            color-scheme: dark;
        }
    </style>
    <script>
    (function () {
        try {
            if (localStorage.getItem('scwp_admin_dark_mode') !== '1') {
                return;
            }

            var root = document.documentElement;
            root.classList.add('scwp-theme-dark');

            function applyToBody() {
                if (document.body) {
                    document.body.classList.add('scwp-theme-dark');
                }
            }

            if (document.body) {
                applyToBody();
            } else {
                document.addEventListener('DOMContentLoaded', applyToBody, { once: true });
            }
        } catch (e) {}
    })();
    </script>
    <?php
}

/**
 * Current ShadowKrypt admin screen title for the top bar.
 *
 * @return string
 */
function scwp_get_admin_screen_title() {
    $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';

    $titles = array(
        'shadowkrypt-settings'           => __( 'Dashboard', 'shadowkrypt' ),
        'shadowkrypt-hide-manager'       => __( 'Hide Theme Plugin', 'shadowkrypt' ),
        'shadowkrypt-security'           => __( 'Security', 'shadowkrypt' ),
        'shadowkrypt-smtp-checker'       => __( 'SMTP Setup Checker', 'shadowkrypt' ),
        'shadowkrypt-performance'        => __( 'Performance', 'shadowkrypt' ),
        'shadowkrypt-update-manager'     => __( 'Update Manager', 'shadowkrypt' ),
        'shadowkrypt-speed-optimisation' => __( 'Speed Optimisation', 'shadowkrypt' ),
    );

    return isset( $titles[ $page ] ) ? $titles[ $page ] : __( 'ShadowKrypt', 'shadowkrypt' );
}

/**
 * Dark mode toggle bar on ShadowKrypt admin pages (in document flow, no overlap).
 */
function scwp_admin_dark_mode_toggle() {
    if ( ! scwp_is_admin_screen() || scwp_is_speed_screen() ) {
        return;
    }

    ?>
    <div class="scwp-admin-topbar" role="region" aria-label="<?php esc_attr_e( 'ShadowKrypt display options', 'shadowkrypt' ); ?>">
        <span class="scwp-admin-page-title"><?php echo esc_html( scwp_get_admin_screen_title() ); ?></span>
        <button type="button" id="scwp-dark-mode-toggle" class="scwp-dark-mode-toggle" aria-pressed="false" aria-label="<?php esc_attr_e( 'Toggle dark mode', 'shadowkrypt' ); ?>">
            <svg class="scwp-dark-mode-icon scwp-dark-mode-icon--moon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
            <svg class="scwp-dark-mode-icon scwp-dark-mode-icon--sun" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="5"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>
            <span class="scwp-dark-mode-label"><?php esc_html_e( 'Dark mode', 'shadowkrypt' ); ?></span>
        </button>
    </div>
    <?php
}

// Include required files
require_once SCWP_PLUGIN_DIR . 'includes/class-shadowkrypt-hider.php';
require_once SCWP_PLUGIN_DIR . 'includes/class-shadowkrypt-downloader.php';
require_once SCWP_PLUGIN_DIR . 'includes/class-shadowkrypt-security.php';
require_once SCWP_PLUGIN_DIR . 'includes/class-shadowkrypt-smtp-checker.php';
require_once SCWP_PLUGIN_DIR . 'includes/class-shadowkrypt-performance.php';
require_once SCWP_PLUGIN_DIR . 'includes/class-shadowkrypt-speed-optimisation.php';
require_once SCWP_PLUGIN_DIR . 'includes/class-shadowkrypt-update-manager.php';
require_once SCWP_PLUGIN_DIR . 'includes/class-shadowkrypt-admin.php';

/**
 * Initialize the plugin
 */
function scwp_init() {
    // Initialize hider (runs on every page load to filter plugins/themes)
    ShadowKrypt_Hider::get_instance();

    // Add native download buttons for installed plugins and themes.
    ShadowKrypt_Downloader::get_instance();

    // Initialize update manager (blocks plugin and theme updates).
    ShadowKrypt_Update_Manager::get_instance();

    // Initialize security protections and monitoring.
    ShadowKrypt_Security::get_instance();

    // Initialize SMTP setup checker and failed email logging.
    ShadowKrypt_SMTP_Checker::get_instance();

    // Initialize performance scanner and Site Health checks.
    ShadowKrypt_Performance::get_instance();

    // Initialize speed optimisation tweaks.
    ShadowKrypt_Speed_Optimisation::get_instance();

    // Initialize admin (only in admin area)
    if ( is_admin() ) {
        ShadowKrypt_Admin::get_instance();
    }
}
add_action( 'plugins_loaded', 'scwp_init' );

/**
 * Add a Settings link on the WordPress Plugins screen.
 *
 * @param array $links Existing plugin action links.
 * @return array
 */
function scwp_plugin_action_links( $links ) {
    $settings_link = sprintf(
        '<a href="%s">%s</a>',
        esc_url( admin_url( 'admin.php?page=shadowkrypt-hide-manager' ) ),
        esc_html__( 'Settings', 'shadowkrypt' )
    );

    array_unshift( $links, $settings_link );

    return $links;
}
add_filter( 'plugin_action_links_' . SCWP_PLUGIN_BASENAME, 'scwp_plugin_action_links' );

/**
 * Activation hook
 */
function scwp_activate() {
    // Set default options
    if ( false === get_option( 'scwp_hidden_plugins' ) ) {
        update_option( 'scwp_hidden_plugins', array() );
    }
    if ( false === get_option( 'scwp_hidden_themes' ) ) {
        update_option( 'scwp_hidden_themes', array() );
    }
    if ( false === get_option( 'scwp_hide_self' ) ) {
        update_option( 'scwp_hide_self', 0 );
    }
    if ( false === get_option( 'scwp_cleanup_on_deactivation' ) ) {
        update_option( 'scwp_cleanup_on_deactivation', 0 );
    }
    if ( false === get_option( 'scwp_secret_key' ) ) {
        update_option( 'scwp_secret_key', wp_generate_password( 16, false ) );
    }

    ShadowKrypt_Security::activate();
    ShadowKrypt_SMTP_Checker::activate();
    ShadowKrypt_Performance::activate();
    ShadowKrypt_Speed_Optimisation::activate();
    ShadowKrypt_Update_Manager::activate();
}
register_activation_hook( __FILE__, 'scwp_activate' );

/**
 * Deactivation hook
 */
function scwp_deactivate() {
    $cleanup = (bool) get_option( 'scwp_cleanup_on_deactivation', 0 );

    ShadowKrypt_Security::deactivate( $cleanup );
    ShadowKrypt_SMTP_Checker::deactivate( $cleanup );
    ShadowKrypt_Performance::deactivate( $cleanup );
    ShadowKrypt_Speed_Optimisation::deactivate( $cleanup );
    ShadowKrypt_Update_Manager::deactivate( $cleanup );

    if ( ! $cleanup ) {
        return;
    }

    update_option( 'scwp_hidden_plugins', array() );
    update_option( 'scwp_hidden_themes', array() );
    update_option( 'scwp_hide_self', 0 );
    delete_option( 'scwp_blocked_plugin_updates' );
    delete_option( 'scwp_blocked_theme_updates' );
    delete_option( 'scwp_block_all_plugin_updates' );
    delete_option( 'scwp_block_all_theme_updates' );
}
register_deactivation_hook( __FILE__, 'scwp_deactivate' );
