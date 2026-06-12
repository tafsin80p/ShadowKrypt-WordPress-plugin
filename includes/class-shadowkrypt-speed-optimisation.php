<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ShadowKrypt_Speed_Optimisation {
    private static $instance = null;
    private $admin_hook = '';
    private $cache_ttl = 43200;
    private $buffer_started = false;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_menu', array( $this, 'add_menu' ), 23 );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_action( 'wp_ajax_scwp_save_speed_settings', array( $this, 'ajax_save_settings' ) );
        add_action( 'wp_ajax_scwp_speed_apply_recommended', array( $this, 'ajax_apply_recommended' ) );
        add_action( 'wp_ajax_scwp_speed_ultra_fast', array( $this, 'ajax_ultra_fast' ) );
        add_action( 'wp_ajax_scwp_speed_run_audit', array( $this, 'ajax_run_audit' ) );
        add_action( 'wp_ajax_scwp_speed_clear_cache', array( $this, 'ajax_clear_cache' ) );
        add_action( 'wp_ajax_scwp_speed_preloader_seen', array( $this, 'ajax_mark_preloader_seen' ) );
        $this->register_enabled_optimizations();
        $this->register_cache_invalidation();
    }

    public static function activate() {
        foreach ( self::get_optimization_keys() as $key ) {
            $option = self::get_option_name( $key );
            if ( false === get_option( $option ) ) {
                update_option( $option, 0 );
            }
        }

        if ( false === get_option( 'scwp_speed_revision_limit' ) ) {
            update_option( 'scwp_speed_revision_limit', 5 );
        }

        if ( false === get_option( 'scwp_speed_last_audit' ) ) {
            update_option( 'scwp_speed_last_audit', array() );
        }

        if ( false === get_option( 'scwp_speed_psi_results' ) ) {
            update_option( 'scwp_speed_psi_results', array() );
        }

        delete_option( 'scwp_speed_psi_api_key' );

        update_option( 'scwp_speed_preloader_seen', 0 );

        self::ensure_cache_directory();
    }

    public static function deactivate( $cleanup = false ) {
        self::purge_cache_directory();

        if ( ! $cleanup ) {
            return;
        }

        foreach ( self::get_optimization_keys() as $key ) {
            delete_option( self::get_option_name( $key ) );
        }

        delete_option( 'scwp_speed_revision_limit' );
        delete_option( 'scwp_speed_last_audit' );
        delete_option( 'scwp_speed_psi_results' );
        delete_option( 'scwp_speed_psi_api_key' );
        delete_option( 'scwp_speed_browser_cache_installed' );
        delete_option( 'scwp_speed_preloader_seen' );

        $instance = self::get_instance();
        $instance->remove_browser_cache_rules();
    }

    public function add_menu() {
        $this->admin_hook = add_submenu_page(
            'shadowkrypt-settings',
            'Speed Optimisation',
            'Speed Optimisation',
            'manage_options',
            'shadowkrypt-speed-optimisation',
            array( $this, 'render_page' )
        );
    }

    public function enqueue_assets( $hook ) {
        if ( $hook !== $this->admin_hook ) {
            return;
        }

        wp_enqueue_style( 'scwp-admin', SCWP_PLUGIN_URL . 'assets/css/admin.css', array(), SCWP_VERSION );
        wp_enqueue_style( 'scwp-speed', SCWP_PLUGIN_URL . 'assets/css/speed-optimisation.css', array( 'scwp-admin' ), SCWP_VERSION );
        wp_enqueue_script( 'scwp-admin', SCWP_PLUGIN_URL . 'assets/js/admin.js', array( 'jquery' ), SCWP_VERSION, true );
        wp_localize_script( 'scwp-admin', 'scwpData', array(
            'ajaxUrl'            => admin_url( 'admin-ajax.php' ),
            'nonce'              => wp_create_nonce( 'scwp_save_nonce' ),
            'speedPreloaderSeen' => (bool) get_option( 'scwp_speed_preloader_seen', 0 ),
        ) );
    }

    public function ajax_mark_preloader_seen() {
        check_ajax_referer( 'scwp_save_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }

        update_option( 'scwp_speed_preloader_seen', 1 );

        wp_send_json_success();
    }

    public function ajax_save_settings() {
        check_ajax_referer( 'scwp_save_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }

        $previous = $this->get_enabled_optimizations();
        $enabled  = $this->sanitize_enabled_from_request();
        $this->save_enabled_settings( $enabled );

        $revision_limit = isset( $_POST['revision_limit'] ) ? absint( wp_unslash( $_POST['revision_limit'] ) ) : 5;
        update_option( 'scwp_speed_revision_limit', min( 50, max( 1, $revision_limit ) ) );

        if ( in_array( 'page_cache', $previous, true ) && ! in_array( 'page_cache', $enabled, true ) ) {
            self::purge_cache_directory();
        }

        if ( in_array( 'browser_cache_headers', $previous, true ) && ! in_array( 'browser_cache_headers', $enabled, true ) ) {
            $this->remove_browser_cache_rules();
        } elseif ( ! in_array( 'browser_cache_headers', $previous, true ) && in_array( 'browser_cache_headers', $enabled, true ) ) {
            $this->install_browser_cache_rules();
        }

        wp_send_json_success( array(
            'message' => 'Speed optimisation settings saved successfully!',
            'stats'   => $this->get_stats(),
        ) );
    }

    public function ajax_apply_recommended() {
        check_ajax_referer( 'scwp_save_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }

        $recommended = self::get_recommended_keys();
        $this->save_enabled_settings( $recommended );
        update_option( 'scwp_speed_revision_limit', 5 );
        self::purge_cache_directory();

        wp_send_json_success( array(
            'message' => 'Recommended speed optimisations applied.',
            'stats'   => $this->get_stats(),
            'enabled' => $recommended,
        ) );
    }

    public function ajax_ultra_fast() {
        check_ajax_referer( 'scwp_save_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }

        $enabled = self::get_ultra_fast_keys();
        $this->save_enabled_settings( $enabled );
        update_option( 'scwp_speed_revision_limit', 5 );
        self::purge_cache_directory();

        wp_send_json_success( array(
            'message' => 'Ultra Fast mode enabled. Run PageSpeed Audit to fetch live Google scores.',
            'stats'   => $this->get_stats(),
            'enabled' => $enabled,
        ) );
    }

    public function ajax_run_audit() {
        check_ajax_referer( 'scwp_save_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }

        if ( function_exists( 'set_time_limit' ) ) {
            @set_time_limit( 180 );
        }

        $audit = $this->run_speed_audit();

        if ( 'failed' === $audit['status'] ) {
            wp_send_json_error( array(
                'message' => isset( $audit['message'] ) ? $audit['message'] : 'PageSpeed audit failed.',
                'html'    => $this->render_audit_summary( $audit ),
            ) );
        }

        wp_send_json_success( array(
            'message' => $audit['message'],
            'stats'   => $this->get_stats(),
            'audit'   => $audit,
            'html'    => $this->render_audit_summary( $audit ),
        ) );
    }

    public function ajax_clear_cache() {
        check_ajax_referer( 'scwp_save_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }

        $removed = self::purge_cache_directory();

        wp_send_json_success( array(
            'message' => $removed . ' cached page(s) cleared.',
            'stats'   => $this->get_stats(),
        ) );
    }

    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $definitions    = self::get_optimization_definitions();
        $enabled        = $this->get_enabled_optimizations();
        $stats          = $this->get_stats();
        $audit          = get_option( 'scwp_speed_last_audit', array() );
        $revision_limit = (int) get_option( 'scwp_speed_revision_limit', 5 );
        $groups         = self::get_optimization_groups();
        $score_value    = null !== $stats['score'] ? (int) $stats['score'] : 0;
        $desktop_value  = null !== $stats['cwv_score'] ? (int) $stats['cwv_score'] : 0;
        $status_class   = ! empty( $stats['has_psi'] ) && $score_value >= 90 ? 'is-ultra' : ( ! empty( $stats['has_psi'] ) && $score_value >= 60 ? '' : 'is-default' );
        $preloader_seen = (bool) get_option( 'scwp_speed_preloader_seen', 0 );
        $shell_class    = 'scwp-speed-shell' . ( $preloader_seen ? ' scwp-speed-loaded' : ' scwp-speed-shell--loading' );
        $tab_icons      = array(
            'caching' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg>',
            'assets'  => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>',
            'images'  => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></svg>',
            'system'  => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>',
        );
        ?>
        <div class="<?php echo esc_attr( $shell_class ); ?>">
            <svg width="0" height="0" aria-hidden="true" focusable="false" style="position:absolute;">
                <defs>
                    <linearGradient id="scwpSpeedRingGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                        <stop offset="0%" stop-color="#38bdf8"/>
                        <stop offset="100%" stop-color="#818cf8"/>
                    </linearGradient>
                    <linearGradient id="scwpSpeedRingGradHigh" x1="0%" y1="0%" x2="100%" y2="100%">
                        <stop offset="0%" stop-color="#34d399"/>
                        <stop offset="100%" stop-color="#38bdf8"/>
                    </linearGradient>
                    <linearGradient id="scwpSpeedRingGradMid" x1="0%" y1="0%" x2="100%" y2="100%">
                        <stop offset="0%" stop-color="#fbbf24"/>
                        <stop offset="100%" stop-color="#f97316"/>
                    </linearGradient>
                    <linearGradient id="scwpSpeedRingGradLow" x1="0%" y1="0%" x2="100%" y2="100%">
                        <stop offset="0%" stop-color="#f87171"/>
                        <stop offset="100%" stop-color="#fb7185"/>
                    </linearGradient>
                    <linearGradient id="scwpSpeedRocketGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                        <stop offset="0%" stop-color="#38bdf8"/>
                        <stop offset="100%" stop-color="#818cf8"/>
                    </linearGradient>
                </defs>
            </svg>

            <?php if ( ! $preloader_seen ) : ?>
            <div class="scwp-speed-preloader" id="scwp-speed-preloader" aria-live="polite">
                <div class="scwp-speed-preloader-stars" aria-hidden="true"></div>
                <div class="scwp-speed-preloader-inner">
                    <p class="scwp-speed-preloader-kicker">ShadowKrypt Speed Lab</p>
                    <h2 class="scwp-speed-preloader-title">Ignite Your Site</h2>
                    <p class="scwp-speed-preloader-sub">Flip the switch once — the rocket launches and your speed dashboard opens.</p>

                    <div class="scwp-speed-rocket-stage">
                        <div class="scwp-speed-speedlines" aria-hidden="true">
                            <span></span><span></span><span></span><span></span><span></span>
                        </div>
                        <div class="scwp-speed-rocket" id="scwp-speed-rocket" aria-hidden="true">
                            <svg width="72" height="72" viewBox="0 0 72 72" fill="none">
                                <path d="M36 8c8 10 12 22 12 34 0 4-1.5 8-4 11l-8-6-8 6c-2.5-3-4-7-4-11 0-12 4-24 12-34z" fill="url(#scwpSpeedRocketGrad)" stroke="#e2e8f0" stroke-width="1.5"/>
                                <circle cx="36" cy="30" r="5" fill="#0b1220" stroke="#22d3ee" stroke-width="1.5"/>
                                <path d="M28 48l-6 10 8-2 6-8M44 48l6 10-8-2-6-8" fill="#818cf8" stroke="#c4b5fd" stroke-width="1"/>
                            </svg>
                            <div class="scwp-speed-rocket-flame">
                                <span></span><span></span><span></span>
                            </div>
                        </div>
                    </div>

                    <label class="scwp-speed-ignite-switch">
                        <input type="checkbox" id="scwp-speed-ignite" autocomplete="off">
                        <span class="scwp-speed-ignite-track">
                            <span class="scwp-speed-ignite-thumb"></span>
                        </span>
                        <span class="scwp-speed-ignite-label">Launch Speed Engine</span>
                    </label>
                    <p class="scwp-speed-preloader-status" id="scwp-speed-preloader-status">Ready for launch</p>
                </div>
            </div>
            <?php endif; ?>

            <div class="scwp-speed-main<?php echo $preloader_seen ? ' is-visible' : ''; ?>" id="scwp-speed-main" aria-hidden="<?php echo $preloader_seen ? 'false' : 'true'; ?>">
            <div class="scwp-speed-topbar">
                <nav class="scwp-speed-breadcrumb" aria-label="Breadcrumb">
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=shadowkrypt-settings' ) ); ?>">ShadowKrypt</a>
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m9 18 6-6-6-6"/></svg>
                    <span>Speed Optimisation</span>
                </nav>
                <div class="scwp-speed-status-pill <?php echo esc_attr( $status_class ); ?>" id="scwp-speed-status-pill">
                    <span class="scwp-speed-status-dot"></span>
                    <?php echo esc_html( $stats['status_label'] ); ?>
                </div>
            </div>

            <div class="scwp-speed-hero-grid">
                <div class="scwp-speed-hero-copy">
                    <h1>Ultra Fast <span>Performance Engine</span></h1>
                    <p>One-click caching, asset tuning, and image optimisation with real Google PageSpeed Insights scores for mobile and desktop.</p>
                    <div class="scwp-speed-hero-actions">
                        <button type="button" class="scwp-speed-btn scwp-speed-btn-primary" id="scwp-ultra-fast-mode">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg>
                            Ultra Fast Mode
                        </button>
                        <button type="button" class="scwp-speed-btn scwp-speed-btn-ghost" id="scwp-apply-speed-recommended">Recommended</button>
                        <button type="button" class="scwp-speed-btn scwp-speed-btn-ghost" id="scwp-run-speed-audit">Run PageSpeed Audit</button>
                        <button type="button" class="scwp-speed-btn scwp-speed-btn-ghost" id="scwp-clear-speed-cache">Clear Cache</button>
                    </div>
                </div>

                <div class="scwp-speed-gauge-panel">
                    <div class="scwp-speed-gauge-card">
                        <div class="scwp-speed-gauge" id="scwp-speed-gauge-performance" data-score="<?php echo esc_attr( $score_value ); ?>">
                            <div class="scwp-speed-ring">
                                <svg viewBox="0 0 100 100" aria-hidden="true" focusable="false">
                                    <circle class="scwp-speed-ring-bg" cx="50" cy="50" r="42"/>
                                    <circle class="scwp-speed-ring-fill" cx="50" cy="50" r="42"/>
                                </svg>
                                <div class="scwp-speed-ring-center">
                                    <span class="scwp-speed-ring-value" id="scwp-speed-score"><?php echo esc_html( $stats['score_label'] ); ?></span>
                                </div>
                            </div>
                            <span class="scwp-speed-gauge-label">Mobile PageSpeed</span>
                        </div>
                    </div>
                    <div class="scwp-speed-gauge-card">
                        <div class="scwp-speed-gauge" id="scwp-speed-gauge-cwv" data-score="<?php echo esc_attr( $desktop_value ); ?>">
                            <div class="scwp-speed-ring">
                                <svg viewBox="0 0 100 100" aria-hidden="true" focusable="false">
                                    <circle class="scwp-speed-ring-bg" cx="50" cy="50" r="42"/>
                                    <circle class="scwp-speed-ring-fill" cx="50" cy="50" r="42"/>
                                </svg>
                                <div class="scwp-speed-ring-center">
                                    <span class="scwp-speed-ring-value" id="scwp-speed-cwv-score"><?php echo esc_html( $stats['cwv_label'] ); ?></span>
                                </div>
                            </div>
                            <span class="scwp-speed-gauge-label">Desktop PageSpeed</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="scwp-toast" id="scwp-toast"></div>

            <div class="scwp-speed-metrics">
                <div class="scwp-speed-metric">
                    <span class="scwp-speed-metric-value" id="scwp-speed-active-count"><?php echo esc_html( $stats['active_count'] ); ?></span>
                    <span class="scwp-speed-metric-label">Active Tweaks</span>
                </div>
                <div class="scwp-speed-metric">
                    <span class="scwp-speed-metric-value"><?php echo esc_html( $stats['total_count'] ); ?></span>
                    <span class="scwp-speed-metric-label">Available</span>
                </div>
                <div class="scwp-speed-metric">
                    <span class="scwp-speed-metric-value" id="scwp-speed-cache-count"><?php echo esc_html( $stats['cache_files'] ); ?></span>
                    <span class="scwp-speed-metric-label">Cached Pages</span>
                </div>
                <div class="scwp-speed-metric">
                    <span class="scwp-speed-metric-value"><?php echo esc_html( isset( $audit['duration_ms'] ) ? (int) $audit['duration_ms'] . 'ms' : '—' ); ?></span>
                    <span class="scwp-speed-metric-label">Last Response</span>
                </div>
            </div>

            <div class="scwp-speed-audit-panel">
                <div class="scwp-speed-audit-head">
                    <h3>PageSpeed Insights Telemetry</h3>
                    <span><?php echo esc_html( isset( $audit['time'] ) ? $audit['time'] : 'Run PageSpeed Audit to fetch live scores' ); ?></span>
                </div>
                <div class="scwp-speed-audit-results" id="scwp-speed-audit-results">
                    <?php echo $this->render_audit_summary( $audit ); ?>
                </div>
            </div>

            <div class="scwp-speed-tabs" role="tablist">
                <?php
                $first_tab = true;
                foreach ( $groups as $group_key => $group ) :
                    $active_in_group = count( array_intersect( $group['items'], $enabled ) );
                ?>
                <button type="button" class="scwp-speed-tab <?php echo $first_tab ? 'active' : ''; ?>" data-speed-tab="<?php echo esc_attr( $group_key ); ?>" role="tab">
                    <?php echo $tab_icons[ $group_key ]; ?>
                    <?php echo esc_html( $group['label'] ); ?>
                    <span class="scwp-speed-tab-count"><?php echo esc_html( $active_in_group ); ?></span>
                </button>
                <?php
                    $first_tab = false;
                endforeach;
                ?>
                <button type="button" class="scwp-speed-tab" data-speed-tab="system" role="tab">
                    <?php echo $tab_icons['system']; ?>
                    System
                </button>
            </div>

            <?php
            $first_panel = true;
            foreach ( $groups as $group_key => $group ) :
            ?>
            <div class="scwp-speed-panel <?php echo $first_panel ? 'active' : ''; ?>" id="scwp-speed-panel-<?php echo esc_attr( $group_key ); ?>" role="tabpanel">
                <p class="scwp-speed-panel-intro"><?php echo esc_html( $group['description'] ); ?></p>
                <div class="scwp-speed-features">
                    <?php foreach ( $group['items'] as $key ) :
                        if ( ! isset( $definitions[ $key ] ) ) {
                            continue;
                        }
                        $definition = $definitions[ $key ];
                        $is_enabled = in_array( $key, $enabled, true );
                        echo $this->render_feature_card( $key, $definition, $is_enabled );
                    endforeach; ?>
                </div>
            </div>
            <?php
                $first_panel = false;
            endforeach;
            ?>

            <div class="scwp-speed-panel" id="scwp-speed-panel-system" role="tabpanel">
                <p class="scwp-speed-panel-intro">Fine-tune database-related optimisations and revision storage limits.</p>
                <div class="scwp-speed-settings-box">
                    <h4>Revision Limit</h4>
                    <p>Used when Limit Post Revisions is enabled. Keeps fewer stored revisions to reduce database size.</p>
                    <label>
                        <span>Maximum revisions per post</span>
                        <input type="number" min="1" max="50" id="scwp-speed-revision-limit" value="<?php echo esc_attr( $revision_limit ); ?>">
                    </label>
                </div>
            </div>

            <div class="scwp-speed-footer">
                <p class="scwp-speed-footer-note">
                    <strong id="scwp-speed-footer-count"><?php echo esc_html( $stats['active_count'] ); ?></strong> optimisations active
                    · <span id="scwp-speed-save-status">Auto-save enabled</span>
                    · Changes apply on next page load
                </p>
            </div>
            </div>
        </div>
        <?php
    }

    private function render_feature_card( $key, $definition, $is_enabled ) {
        ob_start();
        ?>
        <div class="scwp-card scwp-speed-feature <?php echo $is_enabled ? 'is-active speed-active-item' : ''; ?>" data-speed-key="<?php echo esc_attr( $key ); ?>">
            <div class="scwp-card-status">
                <span class="scwp-badge <?php echo $is_enabled ? 'active' : 'inactive'; ?>">
                    <?php echo $is_enabled ? 'Active' : 'Inactive'; ?>
                </span>
                <?php if ( $is_enabled ) : ?>
                    <span class="scwp-badge stealth">Enabled</span>
                <?php endif; ?>
            </div>

            <div class="scwp-speed-feature-icon" aria-hidden="true"><?php echo $this->get_feature_icon( $key ); ?></div>
            <div class="scwp-speed-feature-body">
                <h4><?php echo esc_html( $definition['label'] ); ?></h4>
                <p><?php echo esc_html( $definition['description'] ); ?></p>
                <?php if ( ! empty( $definition['note'] ) ) : ?>
                    <p class="scwp-speed-feature-note"><?php echo esc_html( $definition['note'] ); ?></p>
                <?php endif; ?>
            </div>

            <label class="scwp-toggle">
                <input type="checkbox" name="speed_optimizations[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $is_enabled ); ?>>
                <span class="scwp-slider"></span>
                <span
                    class="scwp-toggle-label"
                    data-on-label="Enabled"
                    data-off-label="Disabled"
                    data-active-class="is-active"
                    data-badge-class="stealth"
                    data-badge-text="Enabled"
                ><?php echo $is_enabled ? 'Enabled' : 'Disabled'; ?></span>
            </label>
        </div>
        <?php
        return ob_get_clean();
    }

    private function get_feature_icon( $key ) {
        $icons = array(
            'page_cache'                 => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg>',
            'html_minify'                => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m7 8-4 4 4 4"/><path d="m17 8 4 4-4 4"/><path d="M14 4 10 20"/></svg>',
            'gzip_output'                => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3v12"/><path d="m8 11 4 4 4-4"/><path d="M4 19h16"/></svg>',
            'defer_stylesheets'          => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18"/></svg>',
            'defer_scripts'              => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>',
            'lazy_load_images'           => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></svg>',
            'add_image_dimensions'       => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="4" width="16" height="16" rx="2"/><path d="M9 9h6v6H9z"/></svg>',
            'remove_query_strings'       => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>',
            'disable_emojis'             => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M8 14s1.5 2 4 2 4-2 4-2"/><line x1="9" y1="9" x2="9.01" y2="9"/><line x1="15" y1="9" x2="15.01" y2="9"/></svg>',
            'disable_embeds'             => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="15" rx="2"/><path d="M17 2 7 7"/></svg>',
            'cleanup_head'               => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/></svg>',
            'disable_heartbeat_frontend' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.42 4.58a5.4 5.4 0 0 0-7.65 0L12 5.17l-.77-.77a5.4 5.4 0 0 0-7.65 7.65l.77.77L12 21.23l7.65-7.65.77-.77a5.4 5.4 0 0 0 0-7.65z"/></svg>',
            'disable_dashicons_frontend' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M8 12h8"/></svg>',
            'limit_revisions'            => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v14a9 3 0 0 0 18 0V5"/><path d="M3 12a9 3 0 0 0 18 0"/></svg>',
            'disable_xmlrpc'             => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>',
            'disable_jquery_migrate'     => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>',
            'preload_fonts'              => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 7V4h16v3"/><path d="M9 20h6"/><path d="M12 4v16"/></svg>',
            'dns_prefetch'               => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>',
            'disable_block_css'          => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>',
        );

        return isset( $icons[ $key ] ) ? $icons[ $key ] : '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/></svg>';
    }

    private function register_enabled_optimizations() {
        $enabled = $this->get_enabled_optimizations();

        if ( in_array( 'page_cache', $enabled, true ) ) {
            add_action( 'plugins_loaded', array( $this, 'maybe_serve_page_cache' ), 0 );
        }

        if ( $this->needs_html_output_buffer( $enabled ) ) {
            add_action( 'template_redirect', array( $this, 'start_page_cache_buffer' ), 0 );
        }

        if ( in_array( 'gzip_output', $enabled, true ) && ! is_admin() ) {
            add_action( 'init', array( $this, 'maybe_enable_gzip' ), 0 );
        }

        if ( in_array( 'disable_emojis', $enabled, true ) ) {
            $this->disable_emojis();
        }
        if ( in_array( 'disable_embeds', $enabled, true ) ) {
            $this->disable_embeds();
        }
        if ( in_array( 'disable_xmlrpc', $enabled, true ) ) {
            $this->disable_xmlrpc();
        }
        if ( in_array( 'remove_query_strings', $enabled, true ) ) {
            add_filter( 'script_loader_src', array( $this, 'remove_query_strings' ), 15 );
            add_filter( 'style_loader_src', array( $this, 'remove_query_strings' ), 15 );
        }
        if ( in_array( 'disable_heartbeat_frontend', $enabled, true ) ) {
            add_action( 'init', array( $this, 'disable_heartbeat_frontend' ), 1 );
        }
        if ( in_array( 'disable_dashicons_frontend', $enabled, true ) ) {
            add_action( 'wp_enqueue_scripts', array( $this, 'disable_dashicons_frontend' ) );
        }
        if ( in_array( 'cleanup_head', $enabled, true ) ) {
            add_action( 'init', array( $this, 'cleanup_head' ), 9999 );
        }
        if ( in_array( 'limit_revisions', $enabled, true ) ) {
            add_filter( 'wp_revisions_to_keep', array( $this, 'limit_post_revisions' ), 10, 2 );
        }
        if ( in_array( 'disable_jquery_migrate', $enabled, true ) ) {
            add_action( 'wp_default_scripts', array( $this, 'disable_jquery_migrate' ) );
        }
        if ( in_array( 'defer_scripts', $enabled, true ) ) {
            add_filter( 'script_loader_tag', array( $this, 'defer_non_critical_scripts' ), 10, 3 );
        }
        if ( in_array( 'defer_stylesheets', $enabled, true ) ) {
            add_filter( 'style_loader_tag', array( $this, 'defer_stylesheets' ), 10, 4 );
        }
        if ( in_array( 'lazy_load_images', $enabled, true ) ) {
            add_filter( 'wp_get_attachment_image_attributes', array( $this, 'add_lazy_image_attributes' ), 10, 3 );
            add_filter( 'the_content', array( $this, 'lazy_load_content_images' ), 999 );
            add_filter( 'post_thumbnail_html', array( $this, 'lazy_load_content_images' ), 999 );
        }
        if ( in_array( 'add_image_dimensions', $enabled, true ) ) {
            add_filter( 'wp_get_attachment_image_attributes', array( $this, 'ensure_image_dimensions' ), 20, 3 );
        }
        if ( in_array( 'reduce_unused_css', $enabled, true ) ) {
            add_action( 'wp_enqueue_scripts', array( $this, 'reduce_unused_css' ), 999 );
        }
        if ( in_array( 'minimize_main_thread', $enabled, true ) ) {
            add_action( 'wp_enqueue_scripts', array( $this, 'minimize_main_thread_assets' ), 999 );
            add_action( 'wp_footer', array( $this, 'output_delayed_script_loader' ), 999 );
        }
        if ( in_array( 'reduce_network_payload', $enabled, true ) ) {
            add_action( 'wp_enqueue_scripts', array( $this, 'reduce_network_payload_assets' ), 999 );
        }
        if ( in_array( 'preload_fonts', $enabled, true ) ) {
            add_action( 'wp_head', array( $this, 'output_font_resource_hints' ), 1 );
        }
        if ( in_array( 'disable_block_css', $enabled, true ) ) {
            add_action( 'wp_enqueue_scripts', array( $this, 'disable_block_library_css' ), 100 );
        }
        if ( in_array( 'dns_prefetch', $enabled, true ) ) {
            add_action( 'wp_head', array( $this, 'output_dns_prefetch_hints' ), 1 );
        }
        if ( in_array( 'browser_cache_headers', $enabled, true ) ) {
            add_action( 'init', array( $this, 'ensure_browser_cache_rules' ), 1 );
        }
        if ( in_array( 'font_display_swap', $enabled, true ) ) {
            add_filter( 'style_loader_src', array( $this, 'append_font_display_swap' ), 20 );
            add_action( 'wp_head', array( $this, 'output_font_display_swap_css' ), 5 );
        }
        if ( in_array( 'lcp_image_boost', $enabled, true ) ) {
            add_action( 'wp_head', array( $this, 'preload_lcp_image' ), 2 );
        }
        if ( in_array( 'optimize_image_delivery', $enabled, true ) ) {
            add_filter( 'jpeg_quality', array( $this, 'set_jpeg_quality' ) );
            add_filter( 'wp_editor_set_quality', array( $this, 'set_jpeg_quality' ) );
            add_filter( 'big_image_size_threshold', array( $this, 'set_big_image_threshold' ) );
        }
        if ( in_array( 'reduce_legacy_js', $enabled, true ) ) {
            add_action( 'wp_enqueue_scripts', array( $this, 'reduce_legacy_scripts' ), 100 );
        }
        if ( in_array( 'preload_main_stylesheet', $enabled, true ) ) {
            add_action( 'wp_head', array( $this, 'preload_main_stylesheet' ), 2 );
        }
    }

    private function register_cache_invalidation() {
        $hooks = array(
            'save_post',
            'deleted_post',
            'trashed_post',
            'comment_post',
            'edit_comment',
            'switch_theme',
            'customize_save_after',
            'activated_plugin',
            'deactivated_plugin',
        );

        foreach ( $hooks as $hook ) {
            add_action( $hook, array( __CLASS__, 'purge_cache_directory' ) );
        }
    }

    public function maybe_serve_page_cache() {
        if ( ! $this->can_cache_request() ) {
            return;
        }

        $file = $this->get_cache_file_path();
        if ( ! $file || ! is_readable( $file ) ) {
            return;
        }

        if ( ( time() - filemtime( $file ) ) > $this->cache_ttl ) {
            wp_delete_file( $file );
            return;
        }

        $html = file_get_contents( $file );
        if ( ! is_string( $html ) || '' === $html ) {
            return;
        }

        if ( ! headers_sent() ) {
            header( 'Content-Type: text/html; charset=UTF-8' );
            header( 'X-ShadowKrypt-Cache: HIT' );
            header( 'Cache-Control: public, max-age=' . (int) $this->cache_ttl );
        }

        echo $html;
        exit;
    }

    public function start_page_cache_buffer() {
        if ( $this->buffer_started || ! $this->can_buffer_html_output() ) {
            return;
        }

        $this->buffer_started = true;
        ob_start( array( $this, 'process_page_output' ) );
    }

    private function can_buffer_html_output() {
        if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
            return false;
        }

        if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
            return false;
        }

        if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'GET' !== strtoupper( $_SERVER['REQUEST_METHOD'] ) ) {
            return false;
        }

        return true;
    }

    public function process_page_output( $html ) {
        if ( ! is_string( $html ) || '' === $html ) {
            return $html;
        }

        $enabled = $this->get_enabled_optimizations();

        if ( in_array( 'lazy_load_images', $enabled, true ) ) {
            $html = $this->lazy_load_content_images( $html );
        }

        if ( in_array( 'lcp_image_boost', $enabled, true ) ) {
            $html = $this->boost_lcp_image_html( $html );
        }

        if ( in_array( 'optimize_image_delivery', $enabled, true ) ) {
            $html = $this->optimize_image_delivery_html( $html );
        }

        if ( in_array( 'fix_layout_shift', $enabled, true ) ) {
            $html = $this->fix_layout_shift_html( $html );
        }

        if ( in_array( 'add_image_dimensions', $enabled, true ) ) {
            $html = $this->inject_content_image_dimensions_html( $html );
        }

        if ( in_array( 'minify_javascript', $enabled, true ) ) {
            $html = $this->minify_javascript_html( $html );
        }

        if ( in_array( 'minimize_main_thread', $enabled, true ) ) {
            $html = $this->delay_third_party_scripts_html( $html );
        }

        if ( in_array( 'reduce_network_payload', $enabled, true ) ) {
            $html = $this->reduce_network_payload_html( $html );
        }

        if ( in_array( 'font_display_swap', $enabled, true ) ) {
            $html = $this->apply_font_display_swap_html( $html );
        }

        if ( in_array( 'html_minify', $enabled, true ) ) {
            $html = $this->minify_html( $html );
        }

        if ( in_array( 'page_cache', $enabled, true ) && $this->can_cache_request() ) {
            $this->write_cache_file( $html );
            if ( ! headers_sent() ) {
                header( 'X-ShadowKrypt-Cache: MISS' );
            }
        }

        return $html;
    }

    private function needs_html_output_buffer( $enabled = null ) {
        if ( null === $enabled ) {
            $enabled = $this->get_enabled_optimizations();
        }

        $html_keys = array(
            'page_cache',
            'html_minify',
            'lazy_load_images',
            'lcp_image_boost',
            'optimize_image_delivery',
            'fix_layout_shift',
            'add_image_dimensions',
            'minify_javascript',
            'minimize_main_thread',
            'reduce_network_payload',
            'font_display_swap',
        );

        return (bool) array_intersect( $html_keys, $enabled );
    }

    public function maybe_enable_gzip() {
        if ( headers_sent() || ! function_exists( 'ob_gzhandler' ) ) {
            return;
        }

        if ( isset( $_SERVER['HTTP_ACCEPT_ENCODING'] ) && false !== strpos( $_SERVER['HTTP_ACCEPT_ENCODING'], 'gzip' ) ) {
            ob_start( 'ob_gzhandler' );
        }
    }

    private function can_cache_request() {
        if ( is_admin() || is_user_logged_in() || wp_doing_ajax() || wp_doing_cron() ) {
            return false;
        }

        if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
            return false;
        }

        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return false;
        }

        if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'GET' !== strtoupper( $_SERVER['REQUEST_METHOD'] ) ) {
            return false;
        }

        if ( is_search() || is_404() || is_feed() || is_preview() || is_trackback() || is_customize_preview() ) {
            return false;
        }

        if ( ! empty( $_GET ) ) {
            $allowed = array( 'p', 'page_id', 'preview' );
            foreach ( array_keys( $_GET ) as $key ) {
                if ( ! in_array( $key, $allowed, true ) ) {
                    return false;
                }
            }
        }

        return true;
    }

    private function get_cache_file_path() {
        self::ensure_cache_directory();
        $key = $this->get_cache_key();

        return self::get_cache_directory() . $key . '.html';
    }

    private function get_cache_key() {
        $host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : 'localhost';
        $uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
        $uri  = strtok( $uri, '?' );

        return md5( ( is_ssl() ? 'https://' : 'http://' ) . $host . $uri );
    }

    private function write_cache_file( $html ) {
        $file = $this->get_cache_file_path();
        if ( ! $file ) {
            return;
        }

        global $wp_filesystem;
        if ( ! $wp_filesystem ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            WP_Filesystem();
        }

        if ( $wp_filesystem ) {
            $wp_filesystem->put_contents( $file, $html, FS_CHMOD_FILE );
            return;
        }

        file_put_contents( $file, $html );
    }

    public static function get_cache_directory() {
        return trailingslashit( WP_CONTENT_DIR ) . 'cache/shadowkrypt/';
    }

    public static function ensure_cache_directory() {
        $dir = self::get_cache_directory();
        if ( ! wp_mkdir_p( $dir ) ) {
            return false;
        }

        $index = $dir . 'index.php';
        if ( ! file_exists( $index ) ) {
            file_put_contents( $index, "<?php\n// Silence is golden.\n" );
        }

        return true;
    }

    public static function purge_cache_directory() {
        self::ensure_cache_directory();
        $dir = self::get_cache_directory();
        $count = 0;

        if ( ! is_dir( $dir ) ) {
            return 0;
        }

        $files = glob( $dir . '*.html' );
        if ( ! is_array( $files ) ) {
            return 0;
        }

        foreach ( $files as $file ) {
            if ( is_file( $file ) && wp_delete_file( $file ) ) {
                $count++;
            }
        }

        return $count;
    }

    private function minify_html( $html ) {
        if ( false !== strpos( $html, '<pre' ) || false !== strpos( $html, '<textarea' ) ) {
            return $html;
        }

        $html = preg_replace( '/<!--(?!\s*(?:\[if [^\]]+]|<!|>))(?:(?!-->).)*-->/s', '', $html );
        $html = preg_replace( '/\s{2,}/', ' ', $html );
        $html = preg_replace( '/>\s+</', '><', $html );

        return trim( $html );
    }

    public function lazy_load_content_images( $html ) {
        if ( ! is_string( $html ) || false === stripos( $html, '<img' ) ) {
            return $html;
        }

        $skip_first = in_array( 'lcp_image_boost', $this->get_enabled_optimizations(), true );
        $first      = true;

        return preg_replace_callback(
            '/<img\b[^>]*>/i',
            function( $matches ) use ( &$first, $skip_first ) {
                $tag = $matches[0];

                if ( $skip_first && $first ) {
                    $first = false;
                    return $tag;
                }

                $first = false;

                if ( false !== stripos( $tag, 'loading=' ) ) {
                    return $tag;
                }
                if ( false !== stripos( $tag, 'fetchpriority="high"' ) ) {
                    return $tag;
                }
                return str_replace( '<img', '<img loading="lazy" decoding="async"', $tag );
            },
            $html
        );
    }

    public function add_lazy_image_attributes( $attr, $attachment, $size ) {
        unset( $attachment, $size );
        if ( empty( $attr['loading'] ) ) {
            $attr['loading'] = 'lazy';
        }
        if ( empty( $attr['decoding'] ) ) {
            $attr['decoding'] = 'async';
        }
        return $attr;
    }

    public function ensure_image_dimensions( $attr, $attachment, $size ) {
        if ( ! empty( $attr['width'] ) && ! empty( $attr['height'] ) ) {
            return $attr;
        }

        $meta = wp_get_attachment_metadata( $attachment->ID );
        if ( empty( $meta['width'] ) || empty( $meta['height'] ) ) {
            return $attr;
        }

        $width  = (int) $meta['width'];
        $height = (int) $meta['height'];

        if ( is_string( $size ) && ! empty( $meta['sizes'][ $size ]['width'] ) && ! empty( $meta['sizes'][ $size ]['height'] ) ) {
            $width  = (int) $meta['sizes'][ $size ]['width'];
            $height = (int) $meta['sizes'][ $size ]['height'];
        } elseif ( is_array( $size ) && ! empty( $size['width'] ) && ! empty( $size['height'] ) ) {
            $width  = (int) $size['width'];
            $height = (int) $size['height'];
        }

        if ( empty( $attr['width'] ) ) {
            $attr['width'] = $width;
        }
        if ( empty( $attr['height'] ) ) {
            $attr['height'] = $height;
        }

        return $attr;
    }

    public function inject_content_image_dimensions_html( $html ) {
        if ( ! is_string( $html ) || false === stripos( $html, '<img' ) ) {
            return $html;
        }

        return preg_replace_callback(
            '/<img\b[^>]*>/i',
            function( $matches ) {
                $tag = $matches[0];

                if ( preg_match( '/\bwidth=["\']?\d+/i', $tag ) && preg_match( '/\bheight=["\']?\d+/i', $tag ) ) {
                    return $tag;
                }

                $attachment_id = 0;
                if ( preg_match( '/\bclass=["\'][^"\']*wp-image-(\d+)/i', $tag, $class_match ) ) {
                    $attachment_id = (int) $class_match[1];
                } elseif ( preg_match( '/\bdata-attachment-id=["\']?(\d+)/i', $tag, $data_match ) ) {
                    $attachment_id = (int) $data_match[1];
                } elseif ( preg_match( '/\bsrc=(["\'])([^"\']+)\1/i', $tag, $src_match ) ) {
                    $attachment_id = (int) attachment_url_to_postid( $src_match[2] );
                }

                if ( ! $attachment_id ) {
                    return $tag;
                }

                $meta = wp_get_attachment_metadata( $attachment_id );
                if ( empty( $meta['width'] ) || empty( $meta['height'] ) ) {
                    return $tag;
                }

                $width  = (int) $meta['width'];
                $height = (int) $meta['height'];

                if ( preg_match( '/\bsrc=(["\'])([^"\']+)\1/i', $tag, $src_match ) ) {
                    $dims = $this->get_image_dimensions_from_src( $src_match[2], $meta );
                    if ( $dims ) {
                        $width  = $dims['width'];
                        $height = $dims['height'];
                    }
                }

                if ( ! preg_match( '/\bwidth=/i', $tag ) ) {
                    $tag = str_replace( '<img', '<img width="' . $width . '"', $tag );
                }
                if ( ! preg_match( '/\bheight=/i', $tag ) ) {
                    $tag = str_replace( '<img', '<img height="' . $height . '"', $tag );
                }

                return $tag;
            },
            $html
        );
    }

    private function get_image_dimensions_from_src( $src, $meta ) {
        if ( preg_match( '/-(\d+)x(\d+)\.(jpe?g|png|gif|webp|avif)$/i', $src, $match ) ) {
            return array(
                'width'  => (int) $match[1],
                'height' => (int) $match[2],
            );
        }

        if ( empty( $meta['sizes'] ) || ! is_array( $meta['sizes'] ) ) {
            return null;
        }

        $path = wp_parse_url( $src, PHP_URL_PATH );
        if ( ! $path ) {
            return null;
        }

        foreach ( $meta['sizes'] as $size ) {
            if ( ! empty( $size['file'] ) && false !== strpos( $path, $size['file'] ) ) {
                return array(
                    'width'  => (int) $size['width'],
                    'height' => (int) $size['height'],
                );
            }
        }

        return null;
    }

    public function reduce_unused_css() {
        if ( is_admin() ) {
            return;
        }

        if ( function_exists( 'is_woocommerce' ) && ! is_woocommerce() && ! is_cart() && ! is_checkout() && ! is_account_page() ) {
            wp_dequeue_style( 'woocommerce-general' );
            wp_dequeue_style( 'woocommerce-layout' );
            wp_dequeue_style( 'woocommerce-smallscreen' );
            wp_dequeue_style( 'wc-blocks-style' );
            wp_dequeue_style( 'wc-blocks-vendors-style' );
        }

        if ( ! $this->page_has_shortcode( array( 'contact-form-7' ) ) ) {
            wp_dequeue_style( 'contact-form-7' );
        }

        wp_dequeue_style( 'classic-theme-styles' );

        if ( ! $this->page_uses_blocks() ) {
            wp_dequeue_style( 'wp-block-library' );
            wp_dequeue_style( 'wp-block-library-theme' );
        }
    }

    public function minify_javascript_html( $html ) {
        if ( ! is_string( $html ) || false === stripos( $html, '<script' ) ) {
            return $html;
        }

        return preg_replace_callback(
            '/<script\b([^>]*)>([\s\S]*?)<\/script>/i',
            function( $matches ) {
                $attrs = $matches[1];
                $body  = $matches[2];

                if ( false !== stripos( $attrs, 'src=' ) || '' === trim( $body ) ) {
                    return $matches[0];
                }

                if ( false !== stripos( $attrs, 'type=' ) && false === stripos( $attrs, 'javascript' ) && false === stripos( $attrs, 'module' ) ) {
                    return $matches[0];
                }

                if ( false !== stripos( $attrs, 'application/ld+json' ) ) {
                    return $matches[0];
                }

                $minified = $this->minify_js_snippet( $body );
                return '<script' . $attrs . '>' . $minified . '</script>';
            },
            $html
        );
    }

    private function minify_js_snippet( $js ) {
        if ( strlen( $js ) < 80 ) {
            return $js;
        }

        $js = preg_replace( '/\/\*[\s\S]*?\*\//', '', $js );
        $js = preg_replace( '/\s+/', ' ', $js );
        $js = preg_replace( '/;\s*/', ';', $js );

        return trim( $js );
    }

    public function minimize_main_thread_assets() {
        if ( is_admin() ) {
            return;
        }

        global $wp_scripts;

        if ( $wp_scripts instanceof WP_Scripts ) {
            foreach ( array( 'jquery', 'jquery-core', 'jquery-migrate' ) as $handle ) {
                if ( isset( $wp_scripts->registered[ $handle ] ) ) {
                    $wp_scripts->add_data( $handle, 'group', 1 );
                }
            }
        }

        if ( function_exists( 'is_woocommerce' ) && ! is_cart() && ! is_checkout() && ! is_account_page() ) {
            wp_dequeue_script( 'wc-cart-fragments' );
        }

        if ( function_exists( 'is_woocommerce' ) && ! is_woocommerce() && ! is_cart() && ! is_checkout() && ! is_account_page() ) {
            wp_dequeue_script( 'woocommerce' );
            wp_dequeue_script( 'wc-add-to-cart' );
            wp_dequeue_script( 'js-cookie' );
        }

        if ( ! $this->page_has_shortcode( array( 'contact-form-7' ) ) ) {
            wp_dequeue_script( 'contact-form-7' );
            wp_dequeue_script( 'swv' );
        }
    }

    public function delay_third_party_scripts_html( $html ) {
        if ( ! is_string( $html ) || false === stripos( $html, '<script' ) ) {
            return $html;
        }

        $hosts = array(
            'googletagmanager.com',
            'google-analytics.com',
            'googleadservices.com',
            'facebook.net',
            'connect.facebook.net',
            'hotjar.com',
            'clarity.ms',
            'tiktok.com',
            'doubleclick.net',
        );

        return preg_replace_callback(
            '/<script\b([^>]*\bsrc=(["\'])([^"\']+)\2[^>]*)>\s*<\/script>/i',
            function( $matches ) use ( $hosts ) {
                $src = $matches[3];
                foreach ( $hosts as $host ) {
                    if ( false === strpos( $src, $host ) ) {
                        continue;
                    }

                    if ( false !== strpos( $matches[0], 'data-scwp-delay' ) ) {
                        return $matches[0];
                    }

                    $attrs = preg_replace( '/\ssrc=(["\']).*?\1/i', '', $matches[1] );
                    return '<script' . $attrs . ' type="text/plain" data-scwp-delay="' . esc_attr( $src ) . '"></script>';
                }

                return $matches[0];
            },
            $html
        );
    }

    public function output_delayed_script_loader() {
        echo "<script>(function(){function scwpLoadDelayed(){document.querySelectorAll('script[data-scwp-delay]').forEach(function(node){var script=document.createElement('script');script.src=node.getAttribute('data-scwp-delay');script.async=true;document.body.appendChild(script);node.remove();});}var events=['scroll','mousemove','touchstart','keydown'];events.forEach(function(name){window.addEventListener(name,scwpLoadDelayed,{once:true,passive:true});});window.addEventListener('load',function(){setTimeout(scwpLoadDelayed,4000);});})();</script>\n";
    }

    public function reduce_network_payload_assets() {
        if ( is_admin() ) {
            return;
        }

        remove_action( 'wp_head', 'feed_links', 2 );
        remove_action( 'wp_head', 'feed_links_extra', 3 );

        if ( function_exists( 'is_woocommerce' ) && ! is_woocommerce() && ! is_cart() && ! is_checkout() ) {
            wp_dequeue_script( 'wc-cart-fragments' );
            wp_dequeue_script( 'woocommerce' );
        }

        if ( ! $this->page_has_shortcode( array( 'contact-form-7' ) ) ) {
            wp_dequeue_script( 'contact-form-7' );
        }
    }

    public function reduce_network_payload_html( $html ) {
        if ( ! is_string( $html ) ) {
            return $html;
        }

        if ( false !== stripos( $html, '<iframe' ) ) {
            $html = preg_replace_callback(
                '/<iframe\b[^>]*>/i',
                function( $matches ) {
                    $tag = $matches[0];
                    if ( false === stripos( $tag, 'loading=' ) ) {
                        $tag = str_replace( '<iframe', '<iframe loading="lazy"', $tag );
                    }
                    return $tag;
                },
                $html
            );
        }

        if ( false !== stripos( $html, '<video' ) ) {
            $html = preg_replace_callback(
                '/<video\b[^>]*>/i',
                function( $matches ) {
                    $tag = $matches[0];
                    if ( false === stripos( $tag, 'preload=' ) ) {
                        $tag = str_replace( '<video', '<video preload="none"', $tag );
                    }
                    return $tag;
                },
                $html
            );
        }

        if ( false !== stripos( $html, '<source' ) ) {
            $html = preg_replace_callback(
                '/<source\b[^>]*>/i',
                function( $matches ) {
                    $tag = $matches[0];
                    if ( false !== stripos( $tag, 'srcset=' ) && false === stripos( $tag, 'sizes=' ) ) {
                        $tag = str_replace( '<source', '<source sizes="100vw"', $tag );
                    }
                    return $tag;
                },
                $html
            );
        }

        return $html;
    }

    private function page_has_shortcode( $tags ) {
        if ( ! is_singular() ) {
            return false;
        }

        $post = get_post();
        if ( ! $post instanceof WP_Post ) {
            return false;
        }

        foreach ( (array) $tags as $tag ) {
            if ( has_shortcode( $post->post_content, $tag ) ) {
                return true;
            }
        }

        return false;
    }

    private function page_uses_blocks() {
        if ( ! is_singular() ) {
            return true;
        }

        $post = get_post();
        if ( ! $post instanceof WP_Post ) {
            return false;
        }

        return function_exists( 'has_blocks' ) && has_blocks( $post );
    }

    public function defer_stylesheets( $html, $handle, $href, $media ) {
        unset( $href );
        if ( is_admin() ) {
            return $html;
        }

        $skip = array( 'admin-bar', 'dashicons' );
        if ( in_array( $handle, $skip, true ) ) {
            return $html;
        }

        if ( false !== strpos( $html, ' onload=' ) ) {
            return $html;
        }

        $safe_media = $media ? $media : 'all';
        return str_replace(
            "media='{$safe_media}'",
            "media='print' onload=\"this.media='{$safe_media}'\"",
            str_replace(
                'media="' . $safe_media . '"',
                'media="print" onload="this.media=\'' . $safe_media . '\'"',
                $html
            )
        );
    }

    public function ensure_browser_cache_rules() {
        if ( (int) get_option( 'scwp_speed_browser_cache_installed', 0 ) ) {
            return;
        }

        $this->install_browser_cache_rules();
    }

    public function install_browser_cache_rules() {
        if ( ! function_exists( 'insert_with_markers' ) ) {
            require_once ABSPATH . 'wp-admin/includes/misc.php';
        }

        $rules = array(
            '<IfModule mod_expires.c>',
            'ExpiresActive On',
            'ExpiresByType image/jpeg "access plus 1 year"',
            'ExpiresByType image/png "access plus 1 year"',
            'ExpiresByType image/gif "access plus 1 year"',
            'ExpiresByType image/webp "access plus 1 year"',
            'ExpiresByType image/avif "access plus 1 year"',
            'ExpiresByType image/svg+xml "access plus 1 year"',
            'ExpiresByType text/css "access plus 1 year"',
            'ExpiresByType application/javascript "access plus 1 year"',
            'ExpiresByType application/x-javascript "access plus 1 year"',
            'ExpiresByType font/woff2 "access plus 1 year"',
            'ExpiresByType font/woff "access plus 1 year"',
            'ExpiresByType application/font-woff2 "access plus 1 year"',
            '</IfModule>',
            '<IfModule mod_headers.c>',
            '<FilesMatch "\.(js|css|woff2?|jpg|jpeg|png|gif|webp|avif|svg|ico)$">',
            'Header set Cache-Control "public, max-age=31536000, immutable"',
            '</FilesMatch>',
            '</IfModule>',
        );

        $file = trailingslashit( WP_CONTENT_DIR ) . '.htaccess';
        insert_with_markers( $file, 'ShadowKryptBrowserCache', $rules );
        update_option( 'scwp_speed_browser_cache_installed', 1 );
    }

    public function remove_browser_cache_rules() {
        if ( ! function_exists( 'insert_with_markers' ) ) {
            require_once ABSPATH . 'wp-admin/includes/misc.php';
        }

        $file = trailingslashit( WP_CONTENT_DIR ) . '.htaccess';
        insert_with_markers( $file, 'ShadowKryptBrowserCache', array() );
        delete_option( 'scwp_speed_browser_cache_installed' );
    }

    public function append_font_display_swap( $src ) {
        if ( ! is_string( $src ) || false === strpos( $src, 'fonts.googleapis.com' ) ) {
            return $src;
        }

        if ( false !== strpos( $src, 'display=' ) ) {
            return $src;
        }

        return add_query_arg( 'display', 'swap', $src );
    }

    public function output_font_display_swap_css() {
        echo "<style id=\"scwp-font-display-swap\">@font-face{font-display:swap;}</style>\n";
    }

    public function apply_font_display_swap_html( $html ) {
        if ( ! is_string( $html ) || false === stripos( $html, 'fonts.googleapis.com' ) ) {
            return $html;
        }

        return preg_replace_callback(
            '/href=(["\'])([^"\']*fonts\.googleapis\.com[^"\']*)\1/i',
            function( $matches ) {
                $url = $matches[2];
                if ( false !== strpos( $url, 'display=' ) ) {
                    return $matches[0];
                }
                $url = add_query_arg( 'display', 'swap', $url );
                return 'href="' . esc_url( $url ) . '"';
            },
            $html
        );
    }

    public function preload_lcp_image() {
        if ( is_admin() || ! is_singular() ) {
            return;
        }

        $thumb_id = get_post_thumbnail_id();
        if ( ! $thumb_id ) {
            return;
        }

        $url = wp_get_attachment_image_url( $thumb_id, 'large' );
        if ( ! $url ) {
            return;
        }

        echo '<link rel="preload" as="image" href="' . esc_url( $url ) . '" fetchpriority="high">' . "\n";
    }

    public function boost_lcp_image_html( $html ) {
        if ( ! is_string( $html ) || false === stripos( $html, '<img' ) ) {
            return $html;
        }

        $boosted = false;

        return preg_replace_callback(
            '/<img\b[^>]*>/i',
            function( $matches ) use ( &$boosted ) {
                if ( $boosted ) {
                    return $matches[0];
                }

                $tag = $matches[0];
                if ( preg_match( '/\bwidth=["\']?(\d+)/i', $tag, $width_match ) ) {
                    if ( (int) $width_match[1] < 120 ) {
                        return $tag;
                    }
                }

                $boosted = true;
                $tag     = preg_replace( '/\sloading=(["\'])lazy\1/i', '', $tag );

                if ( false === stripos( $tag, 'fetchpriority=' ) ) {
                    $tag = str_replace( '<img', '<img fetchpriority="high"', $tag );
                }

                if ( false === stripos( $tag, 'decoding=' ) ) {
                    $tag = str_replace( '<img', '<img decoding="async"', $tag );
                }

                return $tag;
            },
            $html,
            1
        );
    }

    public function set_jpeg_quality() {
        return 82;
    }

    public function set_big_image_threshold() {
        return 1920;
    }

    public function optimize_image_delivery_html( $html ) {
        if ( ! is_string( $html ) || false === stripos( $html, '<img' ) ) {
            return $html;
        }

        return preg_replace_callback(
            '/<img\b[^>]*>/i',
            function( $matches ) {
                $tag = $matches[0];

                if ( false === stripos( $tag, 'sizes=' ) && false !== stripos( $tag, 'srcset=' ) ) {
                    $tag = str_replace( '<img', '<img sizes="(max-width: 768px) 100vw, (max-width: 1200px) 50vw, 33vw"', $tag );
                }

                if ( false !== stripos( $tag, 'sizes=' ) || false === stripos( $tag, 'src=' ) ) {
                    return $tag;
                }

                return str_replace( '<img', '<img sizes="(max-width: 768px) 100vw, 1200px"', $tag );
            },
            $html
        );
    }

    public function fix_layout_shift_html( $html ) {
        if ( ! is_string( $html ) ) {
            return $html;
        }

        if ( false !== stripos( $html, '<img' ) ) {
            $html = preg_replace_callback(
                '/<img\b[^>]*>/i',
                function( $matches ) {
                    $tag = $matches[0];
                    if ( false !== stripos( $tag, 'aspect-ratio' ) || false === preg_match( '/\bwidth=["\']?(\d+)["\']?/i', $tag, $w ) || false === preg_match( '/\bheight=["\']?(\d+)["\']?/i', $tag, $h ) ) {
                        return $tag;
                    }

                    $width  = (int) $w[1];
                    $height = (int) $h[1];
                    if ( $width < 1 || $height < 1 ) {
                        return $tag;
                    }

                    $style = 'aspect-ratio:' . $width . '/' . $height . ';height:auto;max-width:100%;';
                    if ( preg_match( '/\sstyle=(["\'])(.*?)\1/i', $tag, $style_match ) ) {
                        $tag = str_replace( $style_match[0], 'style="' . esc_attr( $style_match[2] . $style ) . '"', $tag );
                    } else {
                        $tag = str_replace( '<img', '<img style="' . esc_attr( $style ) . '"', $tag );
                    }

                    return $tag;
                },
                $html
            );
        }

        if ( false !== stripos( $html, '<iframe' ) ) {
            $html = preg_replace_callback(
                '/<iframe\b[^>]*>/i',
                function( $matches ) {
                    $tag = $matches[0];
                    if ( false === stripos( $tag, 'loading=' ) ) {
                        $tag = str_replace( '<iframe', '<iframe loading="lazy"', $tag );
                    }
                    if ( false === stripos( $tag, 'style=' ) && false === stripos( $tag, 'aspect-ratio' ) ) {
                        $tag = str_replace( '<iframe', '<iframe style="aspect-ratio:16/9;width:100%;height:auto;"', $tag );
                    }
                    return $tag;
                },
                $html
            );
        }

        return $html;
    }

    public function reduce_legacy_scripts() {
        if ( is_admin() ) {
            return;
        }

        wp_dequeue_script( 'wp-polyfill' );
        wp_dequeue_script( 'regenerator-runtime' );

        if ( ! is_singular() || ! comments_open() || ! get_option( 'thread_comments' ) ) {
            wp_dequeue_script( 'comment-reply' );
        }
    }

    public function preload_main_stylesheet() {
        global $wp_styles;

        if ( ! $wp_styles instanceof WP_Styles || empty( $wp_styles->queue ) ) {
            return;
        }

        $skip = array( 'admin-bar', 'dashicons', 'wp-block-library', 'wp-block-library-theme', 'classic-theme-styles' );

        foreach ( $wp_styles->queue as $handle ) {
            if ( in_array( $handle, $skip, true ) || empty( $wp_styles->registered[ $handle ]->src ) ) {
                continue;
            }

            $href = $this->normalize_asset_url( $wp_styles->registered[ $handle ]->src );
            if ( ! $href ) {
                continue;
            }

            echo '<link rel="preload" as="style" href="' . esc_url( $href ) . '">' . "\n";
            break;
        }
    }

    private function normalize_asset_url( $src ) {
        if ( ! is_string( $src ) || '' === $src ) {
            return '';
        }

        if ( 0 === strpos( $src, '//' ) ) {
            return ( is_ssl() ? 'https:' : 'http:' ) . $src;
        }

        if ( 0 === strpos( $src, 'http' ) ) {
            return $src;
        }

        return site_url( $src );
    }

    public function output_font_resource_hints() {
        echo '<link rel="preconnect" href="https://fonts.googleapis.com" crossorigin>' . "\n";
        echo '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . "\n";
    }

    public function output_dns_prefetch_hints() {
        $hosts = array(
            '//fonts.googleapis.com',
            '//fonts.gstatic.com',
            '//www.google-analytics.com',
            '//www.googletagmanager.com',
        );

        foreach ( $hosts as $host ) {
            echo '<link rel="dns-prefetch" href="' . esc_url( $host ) . '">' . "\n";
        }
    }

    public function disable_block_library_css() {
        wp_dequeue_style( 'wp-block-library' );
        wp_dequeue_style( 'wp-block-library-theme' );
        wp_dequeue_style( 'wc-blocks-style' );
        wp_dequeue_style( 'classic-theme-styles' );
    }

    private function disable_emojis() {
        remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
        remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
        remove_action( 'wp_print_styles', 'print_emoji_styles' );
        remove_action( 'admin_print_styles', 'print_emoji_styles' );
        remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
        remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
        remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
        add_filter( 'tiny_mce_plugins', array( $this, 'disable_emojis_tinymce' ) );
        add_filter( 'wp_resource_hints', array( $this, 'disable_emojis_dns_prefetch' ), 10, 2 );
    }

    public function disable_emojis_tinymce( $plugins ) {
        return is_array( $plugins ) ? array_diff( $plugins, array( 'wpemoji' ) ) : $plugins;
    }

    public function disable_emojis_dns_prefetch( $urls, $relation_type ) {
        if ( 'dns-prefetch' !== $relation_type || ! is_array( $urls ) ) {
            return $urls;
        }

        return array_filter(
            $urls,
            function( $url ) {
                return false === strpos( $url, 'https://s.w.org/images/core/emoji/' );
            }
        );
    }

    private function disable_embeds() {
        add_action( 'wp_footer', array( $this, 'dequeue_embed_script' ) );
        add_action( 'init', array( $this, 'remove_embed_discovery' ), 9999 );
    }

    public function dequeue_embed_script() {
        wp_dequeue_script( 'wp-embed' );
    }

    public function remove_embed_discovery() {
        remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
        remove_action( 'wp_head', 'wp_oembed_add_host_js' );
        remove_action( 'rest_api_init', 'wp_oembed_register_route' );
        add_filter( 'embed_oembed_discover', '__return_false' );
    }

    private function disable_xmlrpc() {
        add_filter( 'xmlrpc_enabled', '__return_false' );
        add_filter( 'wp_headers', array( $this, 'remove_pingback_header' ) );
    }

    public function remove_pingback_header( $headers ) {
        if ( isset( $headers['X-Pingback'] ) ) {
            unset( $headers['X-Pingback'] );
        }
        return $headers;
    }

    public function remove_query_strings( $src ) {
        if ( ! is_string( $src ) || false === strpos( $src, '?ver=' ) ) {
            return $src;
        }
        return remove_query_arg( 'ver', $src );
    }

    public function disable_heartbeat_frontend() {
        if ( ! is_admin() ) {
            wp_deregister_script( 'heartbeat' );
        }
    }

    public function disable_dashicons_frontend() {
        if ( ! is_user_logged_in() ) {
            wp_deregister_style( 'dashicons' );
        }
    }

    public function cleanup_head() {
        remove_action( 'wp_head', 'rsd_link' );
        remove_action( 'wp_head', 'wlwmanifest_link' );
        remove_action( 'wp_head', 'wp_generator' );
        remove_action( 'wp_head', 'wp_shortlink_wp_head' );
        remove_action( 'wp_head', 'rest_output_link_wp_head', 10 );
        remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
        remove_action( 'wp_head', 'wp_oembed_add_host_js' );
        remove_action( 'template_redirect', 'rest_output_link_header', 11 );
        add_filter( 'the_generator', '__return_empty_string' );
    }

    public function limit_post_revisions( $num, $post ) {
        unset( $post );
        return (int) get_option( 'scwp_speed_revision_limit', 5 );
    }

    public function disable_jquery_migrate( $scripts ) {
        if ( is_admin() || ! $scripts instanceof WP_Scripts || ! isset( $scripts->registered['jquery'] ) ) {
            return;
        }

        $script = $scripts->registered['jquery'];
        if ( ! empty( $script->deps ) && is_array( $script->deps ) ) {
            $script->deps = array_diff( $script->deps, array( 'jquery-migrate' ) );
        }
    }

    public function defer_non_critical_scripts( $tag, $handle, $src ) {
        unset( $src );
        if ( is_admin() ) {
            return $tag;
        }

        $skip = array( 'jquery', 'jquery-core', 'jquery-migrate', 'wp-polyfill', 'wp-hooks' );
        if ( in_array( $handle, $skip, true ) ) {
            return $tag;
        }

        if ( false !== strpos( $tag, ' defer' ) || false !== strpos( $tag, ' async' ) ) {
            return $tag;
        }

        return str_replace( ' src', ' defer src', $tag );
    }

    private function run_speed_audit() {
        $url = home_url( '/' );

        $audit = array(
            'time'       => current_time( 'mysql' ),
            'url'        => $url,
            'status'     => 'failed',
            'message'    => 'PageSpeed audit could not complete.',
            'mobile'     => array(),
            'desktop'    => array(),
            'score'      => null,
            'cwv_score'  => null,
        );

        if ( ! $this->is_publicly_accessible_url( $url ) ) {
            $audit['message'] = 'PageSpeed Insights requires a publicly accessible URL. Localhost and private networks cannot be tested by Google.';
            update_option( 'scwp_speed_last_audit', $audit );
            return $audit;
        }

        $mobile = $this->fetch_pagespeed_insights( $url, 'mobile' );
        if ( is_wp_error( $mobile ) ) {
            $audit['message'] = $mobile->get_error_message();
            update_option( 'scwp_speed_last_audit', $audit );
            return $audit;
        }

        $desktop = $this->fetch_pagespeed_insights( $url, 'desktop' );
        if ( is_wp_error( $desktop ) ) {
            $audit['message'] = $desktop->get_error_message();
            $audit['mobile']  = $mobile;
            update_option( 'scwp_speed_last_audit', $audit );
            return $audit;
        }

        $psi_results = array(
            'time'    => current_time( 'mysql' ),
            'url'     => $url,
            'mobile'  => $mobile,
            'desktop' => $desktop,
        );
        update_option( 'scwp_speed_psi_results', $psi_results );

        $audit['mobile']     = $mobile;
        $audit['desktop']    = $desktop;
        $audit['score']      = $mobile['score'];
        $audit['cwv_score']  = $desktop['score'];
        $audit['status']     = 'success';
        $audit['message']    = sprintf(
            'Google PageSpeed Insights: Mobile %d, Desktop %d.',
            $mobile['score'],
            $desktop['score']
        );

        update_option( 'scwp_speed_last_audit', $audit );
        return $audit;
    }

    private function is_publicly_accessible_url( $url ) {
        $host = wp_parse_url( $url, PHP_URL_HOST );
        if ( ! $host ) {
            return false;
        }

        $host = strtolower( $host );
        if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) ) {
            return false;
        }

        if ( preg_match( '/\.(local|test|internal|localhost)$/', $host ) ) {
            return false;
        }

        if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
            if ( ! filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
                return false;
            }
        }

        return true;
    }

    private function fetch_pagespeed_insights( $url, $strategy = 'mobile' ) {
        $strategy = 'desktop' === $strategy ? 'desktop' : 'mobile';
        $api_key  = self::get_psi_api_key();
        $endpoint = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';

        $query = array(
            'url'      => $url,
            'strategy' => $strategy,
            'category' => 'PERFORMANCE',
        );

        if ( $api_key ) {
            $query['key'] = $api_key;
        }

        $request_url = add_query_arg( $query, $endpoint );
        $response    = wp_remote_get(
            $request_url,
            array(
                'timeout' => 120,
                'headers' => array(
                    'Accept' => 'application/json',
                ),
            )
        );

        if ( is_wp_error( $response ) ) {
            return new WP_Error(
                'scwp_psi_request_failed',
                sprintf(
                    'PageSpeed %s request failed: %s',
                    $strategy,
                    $response->get_error_message()
                )
            );
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        $body = (string) wp_remote_retrieve_body( $response );
        $data = json_decode( $body, true );

        if ( 200 !== $code ) {
            $error_message = 'Unknown API error.';
            if ( is_array( $data ) && ! empty( $data['error']['message'] ) ) {
                $error_message = $data['error']['message'];
            }

            if ( 429 === $code ) {
                $error_message = 'Google PageSpeed API rate limit reached. Please try again later.';
            } elseif ( 403 === $code ) {
                $error_message = 'Google PageSpeed API access denied. Check the backend API key configuration.';
            }

            return new WP_Error(
                'scwp_psi_http_error',
                sprintf( 'PageSpeed %s error (%d): %s', $strategy, $code, $error_message )
            );
        }

        if ( ! is_array( $data ) || ! isset( $data['lighthouseResult']['categories']['performance']['score'] ) ) {
            return new WP_Error(
                'scwp_psi_invalid_response',
                sprintf( 'PageSpeed %s returned an invalid response.', $strategy )
            );
        }

        return $this->parse_psi_response( $data, $strategy );
    }

    private static function get_psi_api_key() {
        if ( defined( 'SCWP_PSI_API_KEY' ) ) {
            $key = trim( (string) SCWP_PSI_API_KEY );
            if ( '' !== $key ) {
                return apply_filters( 'scwp_psi_api_key', $key );
            }
        }

        static $config = null;
        if ( null === $config ) {
            $file   = SCWP_PLUGIN_DIR . 'includes/scwp-psi-config.php';
            $loaded = file_exists( $file ) ? include $file : array();
            $config = is_array( $loaded ) ? $loaded : array();
        }

        $key = isset( $config['pagespeed_api_key'] ) ? trim( (string) $config['pagespeed_api_key'] ) : '';
        if ( '' !== $key ) {
            return apply_filters( 'scwp_psi_api_key', $key );
        }

        require_once SCWP_PLUGIN_DIR . 'includes/scwp-psi-key.php';

        return apply_filters( 'scwp_psi_api_key', scwp_get_builtin_psi_api_key() );
    }

    private function parse_psi_response( $data, $strategy ) {
        $performance = $data['lighthouseResult']['categories']['performance'];
        $audits      = isset( $data['lighthouseResult']['audits'] ) ? $data['lighthouseResult']['audits'] : array();
        $score       = (int) round( (float) $performance['score'] * 100 );

        $metric_keys = array(
            'lcp' => 'largest-contentful-paint',
            'fcp' => 'first-contentful-paint',
            'cls' => 'cumulative-layout-shift',
            'tbt' => 'total-blocking-time',
            'si'  => 'speed-index',
        );

        $metrics = array();
        foreach ( $metric_keys as $key => $audit_key ) {
            $metrics[ $key ] = isset( $audits[ $audit_key ]['displayValue'] )
                ? (string) $audits[ $audit_key ]['displayValue']
                : '—';
        }

        $psi_url = 'https://pagespeed.web.dev/analysis?url=' . rawurlencode( isset( $data['id'] ) ? $data['id'] : '' ) . '&form_factor=' . ( 'desktop' === $strategy ? 'desktop' : 'mobile' );

        return array(
            'strategy'    => $strategy,
            'score'       => $score,
            'lcp'         => $metrics['lcp'],
            'fcp'         => $metrics['fcp'],
            'cls'         => $metrics['cls'],
            'tbt'         => $metrics['tbt'],
            'speed_index' => $metrics['si'],
            'psi_url'     => $psi_url,
        );
    }

    private function render_audit_summary( $audit ) {
        if ( empty( $audit ) || ! is_array( $audit ) ) {
            return '<div class="scwp-speed-audit-empty">Run PageSpeed Audit to fetch live Google PageSpeed Insights scores for mobile and desktop.</div>';
        }

        if ( 'failed' === ( $audit['status'] ?? '' ) ) {
            $message = isset( $audit['message'] ) ? $audit['message'] : 'Audit failed.';
            return '<div class="scwp-speed-audit-empty">' . esc_html( $message ) . '</div>';
        }

        $mobile  = isset( $audit['mobile'] ) ? $audit['mobile'] : array();
        $desktop = isset( $audit['desktop'] ) ? $audit['desktop'] : array();
        $url     = isset( $audit['url'] ) ? $audit['url'] : home_url( '/' );

        $html  = '<div class="scwp-speed-audit-grid">';
        $html .= $this->render_audit_chip( isset( $mobile['score'] ) ? $mobile['score'] . '%' : '—', 'Mobile PageSpeed' );
        $html .= $this->render_audit_chip( isset( $desktop['score'] ) ? $desktop['score'] . '%' : '—', 'Desktop PageSpeed' );
        $html .= $this->render_audit_chip( isset( $mobile['lcp'] ) ? $mobile['lcp'] : '—', 'Mobile LCP' );
        $html .= $this->render_audit_chip( isset( $mobile['cls'] ) ? $mobile['cls'] : '—', 'Mobile CLS' );
        $html .= '</div>';

        $html .= '<p class="scwp-speed-audit-message">' . esc_html( isset( $audit['message'] ) ? $audit['message'] : 'Audit complete.' );
        $html .= ' · Same scores as ';
        $html .= '<a href="' . esc_url( 'https://pagespeed.web.dev/analysis?url=' . rawurlencode( $url ) ) . '" target="_blank" rel="noopener noreferrer">PageSpeed Insights</a>';
        $html .= '</p>';

        return $html;
    }

    private function render_audit_chip( $value, $label ) {
        return '<div class="scwp-speed-audit-chip"><strong>' . esc_html( $value ) . '</strong><span>' . esc_html( $label ) . '</span></div>';
    }

    private function get_enabled_optimizations() {
        $enabled = array();
        foreach ( self::get_optimization_keys() as $key ) {
            if ( (int) get_option( self::get_option_name( $key ), 0 ) ) {
                $enabled[] = $key;
            }
        }
        return $enabled;
    }

    private function save_enabled_settings( $enabled ) {
        foreach ( self::get_optimization_keys() as $key ) {
            update_option( self::get_option_name( $key ), in_array( $key, $enabled, true ) ? 1 : 0 );
        }
    }

    private function sanitize_enabled_from_request() {
        if ( ! isset( $_POST['speed_optimizations'] ) || ! is_array( $_POST['speed_optimizations'] ) ) {
            return array();
        }

        $values = wp_unslash( $_POST['speed_optimizations'] );
        $values = array_filter( $values, 'is_scalar' );
        $values = array_map( 'sanitize_key', $values );

        return array_values( array_intersect( $values, self::get_optimization_keys() ) );
    }

    private function get_stats() {
        $enabled = $this->get_enabled_optimizations();
        $psi     = get_option( 'scwp_speed_psi_results', array() );

        $mobile_score  = null;
        $desktop_score = null;

        if ( ! empty( $psi['mobile'] ) && isset( $psi['mobile']['score'] ) ) {
            $mobile_score = (int) $psi['mobile']['score'];
        }

        if ( ! empty( $psi['desktop'] ) && isset( $psi['desktop']['score'] ) ) {
            $desktop_score = (int) $psi['desktop']['score'];
        }

        $has_psi     = null !== $mobile_score;
        $score_label = null !== $mobile_score ? $mobile_score . '%' : '—';
        $cwv_label   = null !== $desktop_score ? $desktop_score . '%' : '—';

        if ( null !== $mobile_score ) {
            $status_label = $mobile_score >= 90 ? 'Ultra Fast' : ( $mobile_score >= 60 ? 'Optimised' : 'Needs Work' );
        } else {
            $status_label = 'Run PageSpeed Audit';
        }

        $cache_files = 0;
        $files = glob( self::get_cache_directory() . '*.html' );
        if ( is_array( $files ) ) {
            $cache_files = count( $files );
        }

        return array(
            'active_count'  => count( $enabled ),
            'total_count'   => count( self::get_optimization_keys() ),
            'score'         => $mobile_score,
            'score_label'   => $score_label,
            'cwv_score'     => $desktop_score,
            'cwv_label'     => $cwv_label,
            'has_psi'       => $has_psi,
            'status_label'  => $status_label,
            'cache_files'   => $cache_files,
            'psi_time'      => isset( $psi['time'] ) ? $psi['time'] : '',
        );
    }

    private static function get_option_name( $key ) {
        return 'scwp_speed_' . $key;
    }

    public static function get_optimization_keys() {
        return array_keys( self::get_optimization_definitions() );
    }

    public static function get_recommended_keys() {
        return array(
            'page_cache',
            'html_minify',
            'browser_cache_headers',
            'lazy_load_images',
            'add_image_dimensions',
            'optimize_image_delivery',
            'lcp_image_boost',
            'fix_layout_shift',
            'reduce_unused_css',
            'minify_javascript',
            'minimize_main_thread',
            'reduce_network_payload',
            'defer_stylesheets',
            'preload_main_stylesheet',
            'font_display_swap',
            'disable_emojis',
            'disable_embeds',
            'cleanup_head',
            'disable_heartbeat_frontend',
            'disable_dashicons_frontend',
            'remove_query_strings',
            'limit_revisions',
            'preload_fonts',
            'dns_prefetch',
        );
    }

    public static function get_ultra_fast_keys() {
        return array_merge(
            self::get_recommended_keys(),
            array(
                'defer_scripts',
                'gzip_output',
                'disable_xmlrpc',
                'disable_block_css',
                'disable_jquery_migrate',
                'reduce_legacy_js',
            )
        );
    }

    public static function get_score_weights() {
        return array(
            'page_cache'                 => 22,
            'html_minify'                => 10,
            'lazy_load_images'           => 12,
            'add_image_dimensions'       => 8,
            'defer_stylesheets'          => 12,
            'defer_scripts'              => 8,
            'gzip_output'                => 6,
            'remove_query_strings'       => 4,
            'disable_emojis'             => 4,
            'disable_embeds'             => 4,
            'cleanup_head'               => 4,
            'disable_heartbeat_frontend' => 4,
            'disable_dashicons_frontend' => 3,
            'limit_revisions'            => 2,
            'disable_xmlrpc'             => 2,
            'disable_jquery_migrate'     => 3,
            'preload_fonts'              => 4,
            'dns_prefetch'               => 3,
            'disable_block_css'          => 5,
        );
    }

    public static function get_optimization_groups() {
        return array(
            'caching' => array(
                'label'       => 'Integrated Caching Stack',
                'description' => 'Page cache, HTML compression, and long-lived browser cache headers for static assets.',
                'items'       => array( 'page_cache', 'html_minify', 'gzip_output', 'browser_cache_headers' ),
            ),
            'assets' => array(
                'label'       => 'Asset Optimization',
                'description' => 'Fix render-blocking requests, unused CSS, JavaScript minification, and main-thread work.',
                'items'       => array( 'defer_stylesheets', 'defer_scripts', 'preload_main_stylesheet', 'font_display_swap', 'reduce_unused_css', 'minify_javascript', 'minimize_main_thread', 'reduce_network_payload', 'reduce_legacy_js', 'remove_query_strings', 'disable_emojis', 'disable_embeds', 'cleanup_head', 'disable_heartbeat_frontend', 'disable_dashicons_frontend', 'disable_jquery_migrate', 'disable_block_css', 'preload_fonts', 'dns_prefetch', 'disable_xmlrpc', 'limit_revisions' ),
            ),
            'images' => array(
                'label'       => 'Image & Core Web Vitals Suite',
                'description' => 'Explicit image dimensions, delivery, LCP discovery, and layout shift fixes.',
                'items'       => array( 'lazy_load_images', 'add_image_dimensions', 'optimize_image_delivery', 'lcp_image_boost', 'fix_layout_shift' ),
            ),
        );
    }

    public static function get_optimization_definitions() {
        return array(
            'page_cache' => array(
                'label'       => 'Full Page Cache',
                'description' => 'Creates and serves a static HTML version of pages for logged-out visitors.',
            ),
            'html_minify' => array(
                'label'       => 'HTML Minification',
                'description' => 'Compresses page HTML output by removing extra whitespace and comments.',
            ),
            'gzip_output' => array(
                'label'       => 'GZIP Compression',
                'description' => 'Compresses page output when the server supports gzip encoding.',
            ),
            'defer_stylesheets' => array(
                'label'       => 'Defer CSS Loading',
                'description' => 'Loads stylesheets in a non-blocking way to improve First Contentful Paint.',
            ),
            'defer_scripts' => array(
                'label'       => 'Defer Non-Critical Scripts',
                'description' => 'Adds defer to frontend scripts except core jQuery files.',
                'note'        => 'Disable if JavaScript-dependent layouts break.',
            ),
            'lazy_load_images' => array(
                'label'       => 'Lazy Load Images',
                'description' => 'Adds loading="lazy" and decoding="async" to images for faster initial paint.',
            ),
            'add_image_dimensions' => array(
                'label'       => 'Explicit Image Width & Height',
                'description' => 'Adds width and height to media library and content images so PSI stops flagging missing dimensions.',
                'note'        => 'Fixes “Image elements do not have explicit width and height”.',
            ),
            'remove_query_strings' => array(
                'label'       => 'Remove Query Strings',
                'description' => 'Strips ?ver= parameters from enqueued CSS and JavaScript file URLs.',
            ),
            'disable_emojis' => array(
                'label'       => 'Disable Emoji Scripts',
                'description' => 'Removes WordPress emoji detection scripts and styles.',
            ),
            'disable_embeds' => array(
                'label'       => 'Disable oEmbed / Embeds',
                'description' => 'Stops embed scripts and discovery links to reduce HTTP requests.',
            ),
            'cleanup_head' => array(
                'label'       => 'Clean Up HTML Head',
                'description' => 'Removes RSD, wlwmanifest, generator, shortlink, and REST discovery tags.',
            ),
            'disable_heartbeat_frontend' => array(
                'label'       => 'Disable Heartbeat on Frontend',
                'description' => 'Unloads Heartbeat on public pages to reduce background AJAX.',
            ),
            'disable_dashicons_frontend' => array(
                'label'       => 'Disable Dashicons for Visitors',
                'description' => 'Stops dashicons for logged-out visitors.',
            ),
            'limit_revisions' => array(
                'label'       => 'Limit Post Revisions',
                'description' => 'Keeps fewer post revisions to reduce database bloat.',
            ),
            'disable_xmlrpc' => array(
                'label'       => 'Disable XML-RPC',
                'description' => 'Turns off XML-RPC when remote publishing is not needed.',
            ),
            'disable_jquery_migrate' => array(
                'label'       => 'Disable jQuery Migrate',
                'description' => 'Removes jquery-migrate from the frontend jQuery bundle.',
                'note'        => 'Test your theme after enabling.',
            ),
            'preload_fonts' => array(
                'label'       => 'Preconnect Google Fonts',
                'description' => 'Adds preconnect hints for faster Google Font loading.',
            ),
            'dns_prefetch' => array(
                'label'       => 'DNS Prefetch Hints',
                'description' => 'Adds DNS prefetch hints for common third-party hosts.',
            ),
            'disable_block_css' => array(
                'label'       => 'Disable Block Library CSS',
                'description' => 'Removes block library CSS on the frontend when blocks are not used.',
                'note'        => 'Disable on block-based themes if styling breaks.',
            ),
            'browser_cache_headers' => array(
                'label'       => 'Browser Cache Headers',
                'description' => 'Adds long cache lifetimes for CSS, JS, fonts, and images in wp-content/.htaccess.',
                'note'        => 'Fixes PageSpeed “Use efficient cache lifetimes”. Requires Apache with mod_expires/mod_headers.',
            ),
            'font_display_swap' => array(
                'label'       => 'Font Display Swap',
                'description' => 'Adds font-display: swap to Google Fonts and theme fonts to prevent invisible text.',
                'note'        => 'Fixes PageSpeed “Font display” audits.',
            ),
            'lcp_image_boost' => array(
                'label'       => 'LCP Image Boost',
                'description' => 'Preloads the hero image, sets fetchpriority=high, and skips lazy-load on the LCP candidate.',
                'note'        => 'Fixes LCP breakdown and LCP request discovery issues.',
            ),
            'optimize_image_delivery' => array(
                'label'       => 'Improve Image Delivery',
                'description' => 'Compresses JPEG uploads, limits oversized uploads, and adds responsive sizes attributes.',
                'note'        => 'Fixes PageSpeed “Improve image delivery”. Re-upload images for full compression benefit.',
            ),
            'fix_layout_shift' => array(
                'label'       => 'Fix Layout Shift (CLS)',
                'description' => 'Adds aspect-ratio reserves on images and iframes to stop layout shift culprits.',
                'note'        => 'Works best with Stable Image Dimensions enabled.',
            ),
            'reduce_legacy_js' => array(
                'label'       => 'Reduce Legacy JavaScript',
                'description' => 'Removes wp-polyfill, regenerator-runtime, and unused comment-reply scripts.',
                'note'        => 'Fixes “Legacy JavaScript” and forced reflow warnings. Test block themes after enabling.',
            ),
            'preload_main_stylesheet' => array(
                'label'       => 'Preload Main Stylesheet',
                'description' => 'Preloads the primary theme CSS file to reduce render-blocking and dependency chain delays.',
                'note'        => 'Fixes “Render blocking requests” and network dependency tree hints.',
            ),
            'reduce_unused_css' => array(
                'label'       => 'Reduce Unused CSS',
                'description' => 'Unloads WooCommerce, Contact Form 7, block library, and classic theme CSS on pages that do not use them.',
                'note'        => 'Fixes PageSpeed “Reduce unused CSS”. Test shop and form pages after enabling.',
            ),
            'minify_javascript' => array(
                'label'       => 'Minify Inline JavaScript',
                'description' => 'Compresses inline script blocks in page HTML to reduce JavaScript payload size.',
                'note'        => 'Fixes PageSpeed “Minify JavaScript” for inline scripts.',
            ),
            'minimize_main_thread' => array(
                'label'       => 'Minimize Main-Thread Work',
                'description' => 'Moves jQuery to the footer, removes heavy WooCommerce fragments, and delays analytics scripts until interaction.',
                'note'        => 'Fixes “Minimize main-thread work”. Test checkout and tracking after enabling.',
            ),
            'reduce_network_payload' => array(
                'label'       => 'Reduce Network Payload',
                'description' => 'Removes feed links, unloads unused scripts, and lazy-loads iframes and videos to shrink total page weight.',
                'note'        => 'Fixes “Avoid enormous network payloads”.',
            ),
        );
    }
}
