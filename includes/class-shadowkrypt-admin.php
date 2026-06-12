<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ShadowKrypt_Admin {
    private static $instance = null;
    private $admin_hooks = array();

    public static function get_instance() {
        if ( null === self::$instance ) self::$instance = new self();
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_menu', array( $this, 'add_menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_action( 'wp_ajax_scwp_save_settings', array( $this, 'ajax_save' ) );
        add_action( 'admin_init', array( $this, 'suppress_foreign_admin_notices' ), 999 );
        add_action( 'admin_head', array( $this, 'print_notice_shield_styles' ), 999 );
    }

    public function suppress_foreign_admin_notices() {
        if ( ! scwp_is_admin_screen() ) {
            return;
        }

        global $wp_filter;
        $hooks = array( 'admin_notices', 'all_admin_notices', 'network_admin_notices', 'user_admin_notices' );

        foreach ( $hooks as $hook ) {
            if ( empty( $wp_filter[ $hook ] ) || ! $wp_filter[ $hook ] instanceof WP_Hook ) {
                continue;
            }

            foreach ( $wp_filter[ $hook ]->callbacks as $priority => $callbacks ) {
                foreach ( $callbacks as $id => $callback ) {
                    if ( $this->is_shadowkrypt_notice_callback( $callback ) ) {
                        continue;
                    }
                    unset( $wp_filter[ $hook ]->callbacks[ $priority ][ $id ] );
                }
            }
        }
    }

    private function is_shadowkrypt_notice_callback( $callback ) {
        if ( ! is_array( $callback ) || empty( $callback['function'] ) ) {
            return false;
        }

        $function = $callback['function'];

        if ( is_string( $function ) ) {
            return 0 === strpos( $function, 'scwp_' ) || 0 === strpos( $function, 'ShadowKrypt_' );
        }

        if ( is_array( $function ) ) {
            if ( is_object( $function[0] ) ) {
                return 0 === strpos( get_class( $function[0] ), 'ShadowKrypt_' );
            }
            if ( is_string( $function[0] ) ) {
                return 0 === strpos( $function[0], 'ShadowKrypt_' );
            }
        }

        return false;
    }

    public function print_notice_shield_styles() {
        if ( ! scwp_is_admin_screen() ) {
            return;
        }

        echo "<style id=\"scwp-notice-shield\">
            body.scwp-admin-screen #wpbody-content > .scwp-admin-topbar {
                display: flex;
            }
            body.scwp-admin-screen #wpbody-content > .notice,
            body.scwp-admin-screen #wpbody-content > .update-nag,
            body.scwp-admin-screen #wpbody-content > div.updated,
            body.scwp-admin-screen #wpbody-content > div.error,
            body.scwp-admin-screen #wpbody-content > .is-dismissible,
            body.scwp-admin-screen .wrap ~ .notice,
            body.scwp-admin-screen .wrap ~ .update-nag,
            body.scwp-admin-screen #wpbody-content > .woocommerce-message,
            body.scwp-admin-screen #wpbody-content > .jp-notice {
                display: none;
            }
        </style>\n";
    }

    public function add_menu() {
        $this->admin_hooks[] = add_menu_page(
            'ShadowKrypt',
            'ShadowKrypt',
            'manage_options',
            'shadowkrypt-settings',
            array( $this, 'render_dashboard_page' ),
            'dashicons-hidden',
            65
        );

        $this->admin_hooks[] = add_submenu_page(
            'shadowkrypt-settings',
            'ShadowKrypt',
            'ShadowKrypt',
            'manage_options',
            'shadowkrypt-settings',
            array( $this, 'render_dashboard_page' )
        );

        $this->admin_hooks[] = add_submenu_page(
            'shadowkrypt-settings',
            'Hide Theme Plugin',
            'Hide Theme Plugin',
            'manage_options',
            'shadowkrypt-hide-manager',
            array( $this, 'render_page' )
        );

    }

    public function enqueue_assets( $hook ) {
        if ( ! in_array( $hook, $this->admin_hooks, true ) ) return;
        wp_enqueue_style( 'scwp-admin', SCWP_PLUGIN_URL . 'assets/css/admin.css', array(), SCWP_VERSION );
        wp_enqueue_script( 'scwp-admin', SCWP_PLUGIN_URL . 'assets/js/admin.js', array( 'jquery' ), SCWP_VERSION, true );
        wp_localize_script( 'scwp-admin', 'scwpData', array(
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'scwp_save_nonce' ),
        ) );
    }

    private function sanitize_posted_list( $key ) {
        if ( ! isset( $_POST[ $key ] ) || ! is_array( $_POST[ $key ] ) ) {
            return array();
        }

        $values = wp_unslash( $_POST[ $key ] );
        $values = array_filter( $values, 'is_scalar' );
        $values = array_map( 'sanitize_text_field', $values );
        $values = array_filter( $values, 'strlen' );

        return array_values( array_unique( $values ) );
    }

    public function ajax_save() {
        check_ajax_referer( 'scwp_save_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized' );

        $valid_plugins = array_keys( get_plugins() );
        $valid_themes  = array_keys( wp_get_themes() );
        $plugins       = array_values( array_diff( array_intersect( $this->sanitize_posted_list( 'hidden_plugins' ), $valid_plugins ), array( SCWP_PLUGIN_BASENAME ) ) );
        $themes        = array_values( array_intersect( $this->sanitize_posted_list( 'hidden_themes' ), $valid_themes ) );
        $self          = isset( $_POST['hide_self'] ) ? absint( wp_unslash( $_POST['hide_self'] ) ) : 0;
        $cleanup       = isset( $_POST['cleanup_on_deactivation'] ) ? absint( wp_unslash( $_POST['cleanup_on_deactivation'] ) ) : 0;

        update_option( 'scwp_hidden_plugins', $plugins );
        update_option( 'scwp_hidden_themes', $themes );
        update_option( 'scwp_hide_self', $self );
        update_option( 'scwp_cleanup_on_deactivation', min( 1, $cleanup ) );

        wp_send_json_success( array( 'message' => 'Settings saved successfully!' ) );
    }

    public function render_dashboard_page() {
        if ( ! current_user_can( 'manage_options' ) ) return;

        $all_plugins        = get_plugins();
        $all_themes         = wp_get_themes();
        $hidden_plugins     = get_option( 'scwp_hidden_plugins', array() );
        $hidden_themes      = get_option( 'scwp_hidden_themes', array() );
        $hide_self          = (bool) get_option( 'scwp_hide_self', 0 );
        $cleanup            = (int) get_option( 'scwp_cleanup_on_deactivation', 0 );
        $smtp_status        = $this->get_smtp_status();
        $blocked_updates    = count( get_option( 'scwp_blocked_plugin_updates', array() ) ) + count( get_option( 'scwp_blocked_theme_updates', array() ) );
        $security_summary   = $this->get_dashboard_security_summary();
        $performance        = $this->get_dashboard_performance_summary();
        $speed              = $this->get_dashboard_speed_summary();
        $snapshot           = $this->get_dashboard_site_snapshot( $all_plugins, $all_themes );
        $activity_items     = $this->get_dashboard_activity_items();
        $smtp_logs          = get_option( 'scwp_smtp_failed_logs', array() );
        ?>
        <div class="scwp-wrap scwp-dashboard-modern">
            <div class="scwp-dashboard-header">
                <div class="scwp-dashboard-intro">
                    <div class="scwp-dashboard-intro-content">
                        <p class="scwp-dashboard-greeting">
                            <span class="scwp-dashboard-greeting-label"><?php esc_html_e( 'Hello,', 'shadowkrypt' ); ?></span>
                            <span class="scwp-dashboard-greeting-name"><?php echo esc_html( wp_get_current_user()->display_name ); ?></span>
                        </p>
                        <div class="scwp-dashboard-meta-chips" aria-label="<?php esc_attr_e( 'Site overview', 'shadowkrypt' ); ?>">
                            <span class="scwp-dashboard-meta-chip">
                                <span class="scwp-dashboard-meta-chip__label"><?php esc_html_e( 'Site', 'shadowkrypt' ); ?></span>
                                <span class="scwp-dashboard-meta-chip__value"><?php echo esc_html( $snapshot['site_name'] ); ?></span>
                            </span>
                            <span class="scwp-dashboard-meta-chip scwp-dashboard-meta-chip--accent">
                                <span class="scwp-dashboard-meta-chip__label">ShadowKrypt</span>
                                <span class="scwp-dashboard-meta-chip__value"><?php echo esc_html( SCWP_VERSION ); ?></span>
                            </span>
                            <span class="scwp-dashboard-meta-chip">
                                <span class="scwp-dashboard-meta-chip__label">WordPress</span>
                                <span class="scwp-dashboard-meta-chip__value"><?php echo esc_html( $snapshot['wp_version'] ); ?></span>
                            </span>
                        </div>
                    </div>
                    <div class="scwp-dashboard-logo">
                        <img src="<?php echo esc_url( SCWP_PLUGIN_URL . 'assets/shadowkrypt_logo.svg' ); ?>" width="160" height="61" alt="<?php esc_attr_e( 'ShadowKrypt', 'shadowkrypt' ); ?>" decoding="async">
                    </div>
                </div>
            </div>

            <div class="scwp-stats-grid scwp-stats-grid--extended">
                <div class="scwp-stat-card">
                    <div class="scwp-stat-header">
                        <span class="scwp-stat-title">Security Status</span>
                        <span class="scwp-badge-small <?php echo esc_attr( $security_summary['badge_class'] ); ?>"><?php echo esc_html( $security_summary['badge_label'] ); ?></span>
                    </div>
                    <div class="scwp-stat-icon secure">
                        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
                    </div>
                    <p class="scwp-stat-text"><?php echo esc_html( $security_summary['summary'] ); ?></p>
                </div>

                <div class="scwp-stat-card">
                    <div class="scwp-stat-header">
                        <span class="scwp-stat-title">Hidden Items</span>
                    </div>
                    <div class="scwp-stat-number"><?php echo esc_html( count( $hidden_plugins ) + count( $hidden_themes ) ); ?></div>
                    <p class="scwp-stat-breakdown">Themes: <?php echo esc_html( count( $hidden_themes ) ); ?> · Plugins: <?php echo esc_html( count( $hidden_plugins ) ); ?></p>
                    <p class="scwp-stat-label"><?php echo $hide_self ? 'ShadowKrypt is hidden from lists' : 'ShadowKrypt visible in lists'; ?></p>
                </div>

                <div class="scwp-stat-card">
                    <div class="scwp-stat-header">
                        <span class="scwp-stat-title">SMTP Status</span>
                        <span class="scwp-badge-small <?php echo $smtp_status['valid'] ? 'green' : 'orange'; ?>"><?php echo esc_html( $smtp_status['label'] ); ?></span>
                    </div>
                    <div class="scwp-stat-icon smtp">
                        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                    </div>
                    <p class="scwp-stat-text"><?php echo esc_html( count( $smtp_logs ) ); ?> failed delivery log<?php echo 1 === count( $smtp_logs ) ? '' : 's'; ?> recorded</p>
                </div>

                <div class="scwp-stat-card">
                    <div class="scwp-stat-header">
                        <span class="scwp-stat-title">Update Management</span>
                    </div>
                    <div class="scwp-stat-number scwp-stat-number--orange"><?php echo esc_html( $blocked_updates ); ?></div>
                    <p class="scwp-stat-breakdown">Plugin + theme updates blocked</p>
                    <p class="scwp-stat-label"><a class="scwp-dashboard-link" href="<?php echo esc_url( admin_url( 'admin.php?page=shadowkrypt-update-manager' ) ); ?>">Manage Updates →</a></p>
                </div>

                <div class="scwp-stat-card">
                    <div class="scwp-stat-header">
                        <span class="scwp-stat-title">Performance Score</span>
                    </div>
                    <div class="scwp-stat-number"><?php echo esc_html( $performance['score_label'] ); ?></div>
                    <p class="scwp-stat-breakdown"><?php echo esc_html( $performance['heavy_label'] ); ?></p>
                    <p class="scwp-stat-label"><a class="scwp-dashboard-link" href="<?php echo esc_url( admin_url( 'admin.php?page=shadowkrypt-performance' ) ); ?>">Open Performance →</a></p>
                </div>

                <div class="scwp-stat-card">
                    <div class="scwp-stat-header">
                        <span class="scwp-stat-title">PageSpeed (Mobile)</span>
                        <span class="scwp-badge-small <?php echo esc_attr( $speed['badge_class'] ); ?>"><?php echo esc_html( $speed['badge_label'] ); ?></span>
                    </div>
                    <div class="scwp-stat-number"><?php echo esc_html( $speed['mobile_label'] ); ?></div>
                    <p class="scwp-stat-breakdown">Desktop: <?php echo esc_html( $speed['desktop_label'] ); ?> · <?php echo esc_html( $speed['active_label'] ); ?></p>
                    <p class="scwp-stat-label"><a class="scwp-dashboard-link" href="<?php echo esc_url( admin_url( 'admin.php?page=shadowkrypt-speed-optimisation' ) ); ?>">Speed Optimisation →</a></p>
                </div>
            </div>

            <div class="scwp-dashboard-snapshot">
                <?php foreach ( $snapshot['items'] as $item ) : ?>
                    <div class="scwp-snapshot-chip">
                        <span class="scwp-snapshot-label"><?php echo esc_html( $item['label'] ); ?></span>
                        <strong><?php echo esc_html( $item['value'] ); ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="scwp-dashboard-content scwp-dashboard-content--extended">
                <!-- SECURITY OVERVIEW -->
                <div class="scwp-overview-section scwp-overview-section--wide">
                    <div class="scwp-section-title">
                        <h3>Security Overview</h3>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=shadowkrypt-security' ) ); ?>">View All</a>
                    </div>
                    <div class="scwp-overview-list">
                        <?php foreach ( $security_summary['features'] as $feature ) : ?>
                            <div class="scwp-overview-item">
                                <span class="scwp-check-icon"><?php echo $feature['enabled'] ? '✓' : '–'; ?></span>
                                <span class="scwp-overview-label"><?php echo esc_html( $feature['label'] ); ?></span>
                                <span class="scwp-overview-status"><?php echo esc_html( $feature['status'] ); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="scwp-overview-section">
                    <div class="scwp-section-title">
                        <h3>Performance &amp; Health</h3>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=shadowkrypt-performance' ) ); ?>">View All</a>
                    </div>
                    <div class="scwp-overview-list">
                        <div class="scwp-overview-item">
                            <span class="scwp-check-icon">✓</span>
                            <span class="scwp-overview-label">Plugin performance score</span>
                            <span class="scwp-overview-status"><?php echo esc_html( $performance['score_label'] ); ?></span>
                        </div>
                        <div class="scwp-overview-item">
                            <span class="scwp-check-icon">✓</span>
                            <span class="scwp-overview-label">Site Health score</span>
                            <span class="scwp-overview-status"><?php echo esc_html( $performance['health_label'] ); ?></span>
                        </div>
                        <div class="scwp-overview-item">
                            <span class="scwp-check-icon">✓</span>
                            <span class="scwp-overview-label">Heavy plugins detected</span>
                            <span class="scwp-overview-status"><?php echo esc_html( $performance['heavy_count'] ); ?></span>
                        </div>
                        <div class="scwp-overview-item">
                            <span class="scwp-check-icon">✓</span>
                            <span class="scwp-overview-label">Last plugin scan</span>
                            <span class="scwp-overview-status"><?php echo esc_html( $performance['scan_time'] ); ?></span>
                        </div>
                        <div class="scwp-overview-item">
                            <span class="scwp-check-icon">✓</span>
                            <span class="scwp-overview-label">Speed optimisations active</span>
                            <span class="scwp-overview-status"><?php echo esc_html( $speed['active_label'] ); ?></span>
                        </div>
                        <div class="scwp-overview-item">
                            <span class="scwp-check-icon">✓</span>
                            <span class="scwp-overview-label">Page cache files</span>
                            <span class="scwp-overview-status"><?php echo esc_html( $speed['cache_files'] ); ?></span>
                        </div>
                        <div class="scwp-overview-item">
                            <span class="scwp-check-icon">✓</span>
                            <span class="scwp-overview-label">Last PageSpeed audit</span>
                            <span class="scwp-overview-status"><?php echo esc_html( $speed['audit_time'] ); ?></span>
                        </div>
                    </div>
                </div>

                <div class="scwp-overview-section">
                    <div class="scwp-section-title">
                        <h3>Hide Manager &amp; Modules</h3>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=shadowkrypt-hide-manager' ) ); ?>">Manage</a>
                    </div>
                    <div class="scwp-overview-list">
                        <div class="scwp-overview-item">
                            <span class="scwp-check-icon">✓</span>
                            <span class="scwp-overview-label">Installed plugins</span>
                            <span class="scwp-overview-status"><?php echo esc_html( $snapshot['active_plugins'] ); ?> active / <?php echo esc_html( $snapshot['total_plugins'] ); ?> total</span>
                        </div>
                        <div class="scwp-overview-item">
                            <span class="scwp-check-icon">✓</span>
                            <span class="scwp-overview-label">Installed themes</span>
                            <span class="scwp-overview-status"><?php echo esc_html( $snapshot['total_themes'] ); ?></span>
                        </div>
                        <div class="scwp-overview-item">
                            <span class="scwp-check-icon">✓</span>
                            <span class="scwp-overview-label">Hidden plugins</span>
                            <span class="scwp-overview-status"><?php echo esc_html( count( $hidden_plugins ) ); ?></span>
                        </div>
                        <div class="scwp-overview-item">
                            <span class="scwp-check-icon">✓</span>
                            <span class="scwp-overview-label">Hidden themes</span>
                            <span class="scwp-overview-status"><?php echo esc_html( count( $hidden_themes ) ); ?></span>
                        </div>
                        <div class="scwp-overview-item">
                            <span class="scwp-check-icon">✓</span>
                            <span class="scwp-overview-label">Hide ShadowKrypt plugin</span>
                            <span class="scwp-overview-status"><?php echo $hide_self ? 'Enabled' : 'Disabled'; ?></span>
                        </div>
                        <div class="scwp-overview-item">
                            <span class="scwp-check-icon">✓</span>
                            <span class="scwp-overview-label">Cleanup on deactivation</span>
                            <span class="scwp-overview-status"><?php echo $cleanup ? 'Enabled' : 'Disabled'; ?></span>
                        </div>
                        <div class="scwp-overview-item">
                            <span class="scwp-check-icon">✓</span>
                            <span class="scwp-overview-label">Blocked updates</span>
                            <span class="scwp-overview-status"><?php echo esc_html( $blocked_updates ); ?></span>
                        </div>
                    </div>
                </div>

                <div class="scwp-overview-section">
                    <div class="scwp-section-title">
                        <h3>Recent Activity</h3>
                    </div>
                    <div class="scwp-activity-list">
                        <?php if ( empty( $activity_items ) ) : ?>
                            <div class="scwp-dashboard-empty">No recent ShadowKrypt activity yet. Run a security scan, performance scan, or SMTP test to populate this feed.</div>
                        <?php else : ?>
                            <?php foreach ( $activity_items as $activity ) : ?>
                                <div class="scwp-activity-item">
                                    <span class="scwp-activity-icon <?php echo esc_attr( $activity['icon'] ); ?>" aria-hidden="true"></span>
                                    <div class="scwp-activity-details">
                                        <p class="scwp-activity-title"><?php echo esc_html( $activity['title'] ); ?></p>
                                        <p class="scwp-activity-time"><?php echo esc_html( $activity['time'] ); ?></p>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- QUICK ACTIONS -->
                <div class="scwp-overview-section">
                    <div class="scwp-section-title">
                        <h3>Quick Actions</h3>
                    </div>
                    <div class="scwp-actions-grid">
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=shadowkrypt-hide-manager' ) ); ?>" class="scwp-quick-action">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                            Hide Theme Plugin
                        </a>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=shadowkrypt-security' ) ); ?>" class="scwp-quick-action">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
                            Run Security Scan
                        </a>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=shadowkrypt-smtp-checker' ) ); ?>" class="scwp-quick-action">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                            Check SMTP
                        </a>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=shadowkrypt-update-manager' ) ); ?>" class="scwp-quick-action">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 2a14 14 0 1 1 0 28 14 14 0 0 1 0-28z"/><path d="M12 8v8l6 3.5"/></svg>
                            Manage Updates
                        </a>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=shadowkrypt-performance' ) ); ?>" class="scwp-quick-action">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19a8 8 0 1 1 16 0"/><path d="M12 19l4-8"/><path d="M8 19h8"/></svg>
                            View Performance
                        </a>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=shadowkrypt-speed-optimisation' ) ); ?>" class="scwp-quick-action">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 20l4-8 6 4 10-14"/><path d="M6 26h20"/></svg>
                            Speed Optimisation
                        </a>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=shadowkrypt-security' ) ); ?>" class="scwp-quick-action">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20v-2m0-4v-2M4 20h16M3 3h18a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z"/></svg>
                            View Logs
                        </a>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    private function get_dashboard_site_snapshot( $all_plugins, $all_themes ) {
        $active_plugins = (array) get_option( 'active_plugins', array() );
        $theme          = wp_get_theme();
        $is_ssl         = is_ssl();

        return array(
            'site_name'       => get_bloginfo( 'name' ),
            'wp_version'      => get_bloginfo( 'version' ),
            'active_plugins'  => count( $active_plugins ),
            'total_plugins'   => count( $all_plugins ),
            'total_themes'    => count( $all_themes ),
            'items'           => array(
                array(
                    'label' => 'Active theme',
                    'value' => $theme->get( 'Name' ),
                ),
                array(
                    'label' => 'PHP version',
                    'value' => PHP_VERSION,
                ),
                array(
                    'label' => 'Active plugins',
                    'value' => count( $active_plugins ) . ' / ' . count( $all_plugins ),
                ),
                array(
                    'label' => 'Site URL',
                    'value' => wp_parse_url( home_url(), PHP_URL_HOST ),
                ),
                array(
                    'label' => 'SSL',
                    'value' => $is_ssl ? 'Enabled' : 'Not detected',
                ),
                array(
                    'label' => 'Memory limit',
                    'value' => ini_get( 'memory_limit' ),
                ),
            ),
        );
    }

    private function get_dashboard_security_summary() {
        $file_monitor      = (bool) get_option( 'scwp_security_file_monitor_enabled', 0 );
        $login_limiter     = (bool) get_option( 'scwp_security_login_limiter_enabled', 0 );
        $admin_alerts      = (bool) get_option( 'scwp_security_admin_alerts_enabled', 0 );
        $custom_admin      = (bool) get_option( 'scwp_security_admin_path_enabled', 0 );
        $max_attempts      = (int) get_option( 'scwp_security_max_login_attempts', 5 );
        $lockout_minutes   = (int) get_option( 'scwp_security_lockout_minutes', 15 );
        $last_scan         = get_option( 'scwp_security_last_scan', array() );
        $baseline_count    = count( (array) get_option( 'scwp_security_file_baseline', array() ) );
        $last_scan_changes = isset( $last_scan['total_changes'] ) ? (int) $last_scan['total_changes'] : 0;
        $last_scan_time    = ! empty( $last_scan['time'] ) ? $last_scan['time'] : 'Never';

        $enabled_count = 0;
        if ( $file_monitor ) {
            $enabled_count++;
        }
        if ( $login_limiter ) {
            $enabled_count++;
        }
        if ( $admin_alerts ) {
            $enabled_count++;
        }
        if ( $custom_admin ) {
            $enabled_count++;
        }

        if ( $enabled_count >= 3 ) {
            $badge_class = 'green';
            $badge_label = 'Strong';
            $summary     = $enabled_count . ' security modules active';
        } elseif ( $enabled_count > 0 ) {
            $badge_class = 'orange';
            $badge_label = 'Partial';
            $summary     = $enabled_count . ' of 4 core security modules active';
        } else {
            $badge_class = 'orange';
            $badge_label = 'Review';
            $summary     = 'Enable security modules to protect your site';
        }

        return array(
            'badge_class' => $badge_class,
            'badge_label' => $badge_label,
            'summary'     => $summary,
            'features'    => array(
                array(
                    'label'   => 'Login protection',
                    'enabled' => $login_limiter,
                    'status'  => $login_limiter ? $max_attempts . ' attempts / ' . $lockout_minutes . ' min lockout' : 'Disabled',
                ),
                array(
                    'label'   => 'File monitoring',
                    'enabled' => $file_monitor,
                    'status'  => $file_monitor ? 'Baseline files: ' . $baseline_count : 'Disabled',
                ),
                array(
                    'label'   => 'Admin alerts',
                    'enabled' => $admin_alerts,
                    'status'  => $admin_alerts ? 'Enabled' : 'Disabled',
                ),
                array(
                    'label'   => 'Custom admin path',
                    'enabled' => $custom_admin,
                    'status'  => $custom_admin ? '/' . get_option( 'scwp_security_admin_path_slug', 'secure-login' ) : 'Disabled',
                ),
                array(
                    'label'   => 'Last security scan',
                    'enabled' => ! empty( $last_scan ),
                    'status'  => $last_scan_time . ( $last_scan_changes ? ' · ' . $last_scan_changes . ' changes' : '' ),
                ),
            ),
        );
    }

    private function get_dashboard_performance_summary() {
        $scan         = get_option( 'scwp_performance_last_scan', array() );
        $site_health  = get_option( 'scwp_performance_site_health', array() );
        $heavy_count  = isset( $scan['heavy_count'] ) ? (int) $scan['heavy_count'] : 0;
        $score_label  = 'Run scan';
        $health_label = 'Run check';

        if ( ! empty( $scan ) && isset( $scan['performance_score'] ) ) {
            $score_label = (int) $scan['performance_score'] . '%';
        } elseif ( ! empty( $scan['plugins'] ) ) {
            $score_label = $heavy_count > 0 ? 'Review' : 'Good';
        }

        if ( ! empty( $site_health['health_score'] ) ) {
            $health_label = (int) $site_health['health_score'] . '%';
        } elseif ( ! empty( $site_health['counts'] ) ) {
            $good       = isset( $site_health['counts']['good'] ) ? (int) $site_health['counts']['good'] : 0;
            $critical   = isset( $site_health['counts']['critical'] ) ? (int) $site_health['counts']['critical'] : 0;
            $health_label = $good . ' good · ' . $critical . ' critical';
        }

        return array(
            'score_label'  => $score_label,
            'health_label' => $health_label,
            'heavy_count'  => ! empty( $scan ) ? (string) $heavy_count : '—',
            'heavy_label'  => ! empty( $scan ) ? $heavy_count . ' heavy plugin(s)' : 'Run plugin scan',
            'scan_time'    => ! empty( $scan['time'] ) ? $scan['time'] : 'Never',
        );
    }

    private function get_dashboard_speed_summary() {
        $psi           = get_option( 'scwp_speed_psi_results', array() );
        $audit         = get_option( 'scwp_speed_last_audit', array() );
        $enabled_count = 0;
        $total_count   = 0;

        if ( class_exists( 'ShadowKrypt_Speed_Optimisation' ) ) {
            $keys        = ShadowKrypt_Speed_Optimisation::get_optimization_keys();
            $total_count = count( $keys );
            foreach ( $keys as $key ) {
                if ( (int) get_option( 'scwp_speed_' . $key, 0 ) ) {
                    $enabled_count++;
                }
            }
        }

        $mobile_score  = isset( $psi['mobile']['score'] ) ? (int) $psi['mobile']['score'] : null;
        $desktop_score = isset( $psi['desktop']['score'] ) ? (int) $psi['desktop']['score'] : null;
        $mobile_label  = null !== $mobile_score ? $mobile_score . '%' : '—';
        $desktop_label = null !== $desktop_score ? $desktop_score . '%' : '—';

        if ( null !== $mobile_score && $mobile_score >= 90 ) {
            $badge_class = 'green';
            $badge_label = 'Ultra Fast';
        } elseif ( null !== $mobile_score && $mobile_score >= 60 ) {
            $badge_class = 'green';
            $badge_label = 'Good';
        } elseif ( null !== $mobile_score ) {
            $badge_class = 'orange';
            $badge_label = 'Needs work';
        } else {
            $badge_class = 'orange';
            $badge_label = 'No audit';
        }

        $cache_files = 0;
        if ( class_exists( 'ShadowKrypt_Speed_Optimisation' ) ) {
            $files = glob( ShadowKrypt_Speed_Optimisation::get_cache_directory() . '*.html' );
            if ( is_array( $files ) ) {
                $cache_files = count( $files );
            }
        }

        return array(
            'mobile_label'  => $mobile_label,
            'desktop_label' => $desktop_label,
            'badge_class'   => $badge_class,
            'badge_label'   => $badge_label,
            'active_label'  => $total_count ? $enabled_count . ' / ' . $total_count . ' active' : '0 active',
            'cache_files'   => (string) $cache_files,
            'audit_time'    => ! empty( $audit['time'] ) ? $audit['time'] : ( ! empty( $psi['time'] ) ? $psi['time'] : 'Never' ),
        );
    }

    private function get_dashboard_activity_items() {
        $items = array();

        $events = get_option( 'scwp_security_events', array() );
        foreach ( array_slice( (array) $events, 0, 6 ) as $event ) {
            if ( empty( $event['message'] ) ) {
                continue;
            }

            $items[] = array(
                'icon'  => 'security',
                'title' => $event['message'],
                'time'  => $this->format_dashboard_time( isset( $event['time'] ) ? $event['time'] : '' ),
                'sort'  => isset( $event['time'] ) ? strtotime( $event['time'] ) : 0,
            );
        }

        $last_scan = get_option( 'scwp_security_last_scan', array() );
        if ( ! empty( $last_scan['time'] ) ) {
            $changes = isset( $last_scan['total_changes'] ) ? (int) $last_scan['total_changes'] : 0;
            $items[] = array(
                'icon'  => 'security',
                'title' => 'Security file scan completed (' . $changes . ' changes)',
                'time'  => $this->format_dashboard_time( $last_scan['time'] ),
                'sort'  => strtotime( $last_scan['time'] ),
            );
        }

        $perf_scan = get_option( 'scwp_performance_last_scan', array() );
        if ( ! empty( $perf_scan['time'] ) ) {
            $items[] = array(
                'icon'  => 'performance',
                'title' => 'Plugin performance scan completed',
                'time'  => $this->format_dashboard_time( $perf_scan['time'] ),
                'sort'  => strtotime( $perf_scan['time'] ),
            );
        }

        $site_health = get_option( 'scwp_performance_site_health', array() );
        if ( ! empty( $site_health['time'] ) ) {
            $items[] = array(
                'icon'  => 'performance',
                'title' => 'Site Health check completed',
                'time'  => $this->format_dashboard_time( $site_health['time'] ),
                'sort'  => strtotime( $site_health['time'] ),
            );
        }

        $speed_audit = get_option( 'scwp_speed_last_audit', array() );
        if ( ! empty( $speed_audit['time'] ) ) {
            $score = isset( $speed_audit['score'] ) ? (int) $speed_audit['score'] : 0;
            $items[] = array(
                'icon'  => 'speed',
                'title' => 'PageSpeed audit completed' . ( $score ? ' · Mobile ' . $score . '%' : '' ),
                'time'  => $this->format_dashboard_time( $speed_audit['time'] ),
                'sort'  => strtotime( $speed_audit['time'] ),
            );
        }

        $smtp_test = get_option( 'scwp_smtp_last_test', array() );
        if ( ! empty( $smtp_test['time'] ) ) {
            $items[] = array(
                'icon'  => 'smtp',
                'title' => ! empty( $smtp_test['success'] ) ? 'SMTP test email sent successfully' : 'SMTP test email failed',
                'time'  => $this->format_dashboard_time( $smtp_test['time'] ),
                'sort'  => strtotime( $smtp_test['time'] ),
            );
        }

        usort(
            $items,
            function ( $a, $b ) {
                return (int) $b['sort'] - (int) $a['sort'];
            }
        );

        $formatted = array();
        foreach ( array_slice( $items, 0, 8 ) as $item ) {
            unset( $item['sort'] );
            $formatted[] = $item;
        }

        return $formatted;
    }

    private function format_dashboard_time( $time ) {
        if ( empty( $time ) ) {
            return 'Unknown time';
        }

        $timestamp = strtotime( $time );
        if ( ! $timestamp ) {
            return $time;
        }

        return sprintf(
            '%s (%s ago)',
            mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ),
            human_time_diff( $timestamp, current_time( 'timestamp' ) )
        );
    }

    private function get_smtp_status() {
        $logs = get_option( 'scwp_smtp_failed_logs', array() );
        return array(
            'valid' => count( $logs ) === 0,
            'label' => count( $logs ) === 0 ? 'Valid' : 'Issues',
        );
    }

    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) return;

        $all_plugins    = get_plugins();
        $hidden_plugins = get_option( 'scwp_hidden_plugins', array() );
        $hidden_themes  = get_option( 'scwp_hidden_themes', array() );
        $hide_self      = get_option( 'scwp_hide_self', 0 );
        $cleanup        = get_option( 'scwp_cleanup_on_deactivation', 0 );
        $all_themes     = wp_get_themes();
        ?>
        <div class="scwp-wrap">
            <div class="scwp-header">
                <div class="scwp-logo">
                    <svg width="32" height="32" viewBox="0 0 32 32" fill="none"><circle cx="16" cy="16" r="15" stroke="url(#g1)" stroke-width="2"/><path d="M10 16c0-3.3 2.7-6 6-6s6 2.7 6 6" stroke="url(#g1)" stroke-width="2" stroke-linecap="round"/><circle cx="16" cy="16" r="2" fill="#a78bfa"/><path d="M16 18v4" stroke="#a78bfa" stroke-width="2" stroke-linecap="round"/><defs><linearGradient id="g1" x1="0" y1="0" x2="32" y2="32"><stop stop-color="#a78bfa"/><stop offset="1" stop-color="#6d28d9"/></linearGradient></defs></svg>
	                    <h1>Hide Theme <span>Plugin</span></h1>
	                </div>
	                <p class="scwp-tagline">Choose which plugins and themes stay hidden from dashboard lists</p>
            </div>

            <div class="scwp-toast" id="scwp-toast"></div>

            <div class="scwp-tabs">
                <button class="scwp-tab active" data-tab="plugins">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>
                    Plugins
                </button>
                <button class="scwp-tab" data-tab="themes">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="9" y1="21" x2="9" y2="9"/></svg>
                    Themes
                </button>
                <button class="scwp-tab" data-tab="settings">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                    Settings
                </button>
            </div>

            <div class="scwp-tab-panels">
            <!-- PLUGINS TAB -->
            <div class="scwp-panel active" id="panel-plugins">
                <div class="scwp-search-bar">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    <input type="text" id="scwp-search-plugins" placeholder="Search plugins...">
                </div>
                <div class="scwp-grid" id="scwp-plugins-grid">
                    <?php foreach ( $all_plugins as $path => $data ) :
                        if ( $path === SCWP_PLUGIN_BASENAME ) continue;
                        $is_hidden = in_array( $path, $hidden_plugins, true );
                        $is_active = is_plugin_active( $path );
                    ?>
                    <div class="scwp-card <?php echo $is_hidden ? 'hidden-item' : ''; ?>" data-name="<?php echo esc_attr( strtolower( $data['Name'] ) ); ?>">
                        <div class="scwp-card-status">
                            <span class="scwp-badge <?php echo $is_active ? 'active' : 'inactive'; ?>">
                                <?php echo $is_active ? 'Active' : 'Inactive'; ?>
                            </span>
                            <?php if ( $is_hidden ) : ?>
                                <span class="scwp-badge stealth">Hidden</span>
                            <?php endif; ?>
                        </div>
                        <h3><?php echo esc_html( $data['Name'] ); ?></h3>
                        <p class="scwp-version">v<?php echo esc_html( $data['Version'] ); ?></p>
                        <p class="scwp-desc"><?php echo esc_html( wp_trim_words( $data['Description'], 12 ) ); ?></p>
                        <label class="scwp-toggle">
                            <input type="checkbox" name="hidden_plugins[]" value="<?php echo esc_attr( $path ); ?>" <?php checked( $is_hidden ); ?>>
                            <span class="scwp-slider"></span>
                            <span class="scwp-toggle-label"><?php echo $is_hidden ? 'Hidden' : 'Visible'; ?></span>
                        </label>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- THEMES TAB -->
            <div class="scwp-panel" id="panel-themes">
                <div class="scwp-search-bar">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    <input type="text" id="scwp-search-themes" placeholder="Search themes...">
                </div>
                <div class="scwp-grid" id="scwp-themes-grid">
                    <?php foreach ( $all_themes as $slug => $theme ) :
                        $is_hidden = in_array( $slug, $hidden_themes, true );
                        $is_active_theme = ( get_stylesheet() === $slug );
                        $screenshot = $theme->get_screenshot();
                    ?>
                    <div class="scwp-card theme-card <?php echo $is_hidden ? 'hidden-item' : ''; ?>" data-name="<?php echo esc_attr( strtolower( $theme->get('Name') ) ); ?>">
                        <?php if ( $screenshot ) : ?>
                            <div class="scwp-theme-thumb" style="background-image:url(<?php echo esc_url( $screenshot ); ?>)"></div>
                        <?php else : ?>
                            <div class="scwp-theme-thumb scwp-no-thumb">
                                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                            </div>
                        <?php endif; ?>
                        <div class="scwp-card-body">
                            <div class="scwp-card-status">
                                <span class="scwp-badge <?php echo $is_active_theme ? 'active' : 'inactive'; ?>">
                                    <?php echo $is_active_theme ? 'Active' : 'Inactive'; ?>
                                </span>
                                <?php if ( $is_hidden ) : ?>
                                    <span class="scwp-badge stealth">Hidden</span>
                                <?php endif; ?>
                            </div>
                            <h3><?php echo esc_html( $theme->get('Name') ); ?></h3>
                            <p class="scwp-version">v<?php echo esc_html( $theme->get('Version') ); ?></p>
                            <label class="scwp-toggle">
                                <input type="checkbox" name="hidden_themes[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( $is_hidden ); ?>>
                                <span class="scwp-slider"></span>
                                <span class="scwp-toggle-label"><?php echo $is_hidden ? 'Hidden' : 'Visible'; ?></span>
                            </label>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- SETTINGS TAB -->
            <div class="scwp-panel" id="panel-settings">
                <div class="scwp-settings-card">
                    <h3>Self-Hiding Mode</h3>
	                    <p>Hide ShadowKrypt itself from the plugins list. Access it via <code><?php echo esc_url( admin_url( 'admin.php?page=shadowkrypt-hide-manager' ) ); ?></code></p>
                    <label class="scwp-toggle">
                        <input type="checkbox" id="scwp-hide-self" value="1" <?php checked( $hide_self, 1 ); ?>>
                        <span class="scwp-slider"></span>
                        <span class="scwp-toggle-label"><?php echo $hide_self ? 'Hidden' : 'Visible'; ?></span>
	                    </label>
	                </div>
	                <div class="scwp-settings-card">
	                    <h3>After Deactivation</h3>
	                    <p>Clear all hidden plugin and hidden theme rules when ShadowKrypt is deactivated.</p>
	                    <label class="scwp-toggle">
	                        <input type="checkbox" id="scwp-cleanup-on-deactivation" value="1" <?php checked( $cleanup, 1 ); ?>>
	                        <span class="scwp-slider"></span>
	                        <span class="scwp-toggle-label" data-on-label="Cleanup Enabled" data-off-label="Keep Settings"><?php echo $cleanup ? 'Cleanup Enabled' : 'Keep Settings'; ?></span>
	                    </label>
	                </div>
	                <div class="scwp-settings-card">
	                    <h3>Quick Stats</h3>
                    <div class="scwp-stats">
                        <div class="scwp-stat">
                            <span class="scwp-stat-num"><?php echo count( $hidden_plugins ); ?></span>
                            <span class="scwp-stat-label">Hidden Plugins</span>
                        </div>
                        <div class="scwp-stat">
                            <span class="scwp-stat-num"><?php echo count( $hidden_themes ); ?></span>
                            <span class="scwp-stat-label">Hidden Themes</span>
                        </div>
                        <div class="scwp-stat">
                            <span class="scwp-stat-num"><?php echo count( $all_plugins ) - 1; ?></span>
                            <span class="scwp-stat-label">Total Plugins</span>
                        </div>
                        <div class="scwp-stat">
                            <span class="scwp-stat-num"><?php echo count( $all_themes ); ?></span>
                            <span class="scwp-stat-label">Total Themes</span>
                        </div>
                    </div>
                </div>
            </div>
            </div>
        </div>
        <?php
    }

}
