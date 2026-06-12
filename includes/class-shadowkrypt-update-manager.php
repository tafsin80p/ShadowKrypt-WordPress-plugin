<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ShadowKrypt_Update_Manager {
    private static $instance = null;
    private $admin_hook = '';

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_menu', array( $this, 'add_menu' ), 21 );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_action( 'wp_ajax_scwp_save_update_settings', array( $this, 'ajax_save_update_settings' ) );

        // Add admin notices for blocked updates (non-invasive approach)
        add_action( 'admin_notices', array( $this, 'show_blocked_update_notice' ) );
        add_action( 'network_admin_notices', array( $this, 'show_blocked_update_notice' ) );

        $this->register_update_blocking_hooks();
    }

    private function register_update_blocking_hooks() {
        require_once SCWP_PLUGIN_DIR . 'includes/class-shadowkrypt-update-blocker.php';
        ShadowKrypt_Update_Blocker::register( $this );
    }

    private function is_plugin_update_blocked( $plugin ) {
        if ( ! is_string( $plugin ) || '' === $plugin ) {
            return false;
        }

        if ( (bool) get_option( 'scwp_block_all_plugin_updates', 0 ) ) {
            return true;
        }

        $blocked_plugins = get_option( 'scwp_blocked_plugin_updates', array() );

        return in_array( $plugin, $blocked_plugins, true );
    }

    private function is_theme_update_blocked( $theme ) {
        if ( ! is_string( $theme ) || '' === $theme ) {
            return false;
        }

        if ( (bool) get_option( 'scwp_block_all_theme_updates', 0 ) ) {
            return true;
        }

        $blocked_themes = get_option( 'scwp_blocked_theme_updates', array() );

        return in_array( $theme, $blocked_themes, true );
    }

    private function clear_update_caches() {
        require_once SCWP_PLUGIN_DIR . 'includes/class-shadowkrypt-update-blocker.php';
        ShadowKrypt_Update_Blocker::clear_cached_updates( 'plugins' );
        ShadowKrypt_Update_Blocker::clear_cached_updates( 'themes' );

        if ( function_exists( 'wp_clean_update_cache' ) ) {
            wp_clean_update_cache();
        }
    }

    public static function activate() {
        if ( false === get_option( 'scwp_blocked_plugin_updates' ) ) {
            update_option( 'scwp_blocked_plugin_updates', array() );
        }
        if ( false === get_option( 'scwp_blocked_theme_updates' ) ) {
            update_option( 'scwp_blocked_theme_updates', array() );
        }
        if ( false === get_option( 'scwp_block_all_plugin_updates' ) ) {
            update_option( 'scwp_block_all_plugin_updates', 0 );
        }
        if ( false === get_option( 'scwp_block_all_theme_updates' ) ) {
            update_option( 'scwp_block_all_theme_updates', 0 );
        }
    }

    public static function deactivate( $cleanup = false ) {
        if ( ! $cleanup ) {
            return;
        }

        delete_option( 'scwp_blocked_plugin_updates' );
        delete_option( 'scwp_blocked_theme_updates' );
        delete_option( 'scwp_block_all_plugin_updates' );
        delete_option( 'scwp_block_all_theme_updates' );
    }

    public function add_menu() {
        $this->admin_hook = add_submenu_page(
            'shadowkrypt-settings',
            'Update Manager',
            'Update Manager',
            'manage_options',
            'shadowkrypt-update-manager',
            array( $this, 'render_page' )
        );
    }

    public function enqueue_assets( $hook ) {
        if ( $hook !== $this->admin_hook ) {
            return;
        }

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

    public function ajax_save_update_settings() {
        check_ajax_referer( 'scwp_save_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized' );

        $valid_plugins = array_keys( get_plugins() );
        $valid_themes  = array_keys( wp_get_themes() );
        $block_all_plugins = isset( $_POST['block_all_plugin_updates'] ) ? absint( wp_unslash( $_POST['block_all_plugin_updates'] ) ) : 0;
        $block_all_themes  = isset( $_POST['block_all_theme_updates'] ) ? absint( wp_unslash( $_POST['block_all_theme_updates'] ) ) : 0;

        if ( $block_all_plugins ) {
            $blocked_plugins = $valid_plugins;
        } else {
            $blocked_plugins = array_values( array_intersect( $this->sanitize_posted_list( 'blocked_plugin_updates' ), $valid_plugins ) );
        }

        if ( $block_all_themes ) {
            $blocked_themes = $valid_themes;
        } else {
            $blocked_themes = array_values( array_intersect( $this->sanitize_posted_list( 'blocked_theme_updates' ), $valid_themes ) );
        }

        update_option( 'scwp_blocked_plugin_updates', $blocked_plugins );
        update_option( 'scwp_blocked_theme_updates', $blocked_themes );
        update_option( 'scwp_block_all_plugin_updates', min( 1, $block_all_plugins ) );
        update_option( 'scwp_block_all_theme_updates', min( 1, $block_all_themes ) );

        $this->clear_update_caches();

        wp_send_json_success( array( 'message' => 'Update settings saved successfully!' ) );
    }

    public function filter_plugin_updates( $transient ) {
        if ( ! is_object( $transient ) || empty( $transient->response ) || ! is_array( $transient->response ) ) {
            return $transient;
        }

        foreach ( array_keys( $transient->response ) as $plugin ) {
            if ( $this->is_plugin_update_blocked( $plugin ) ) {
                unset( $transient->response[ $plugin ] );
            }
        }

        return $transient;
    }

    public function filter_theme_updates( $transient ) {
        if ( ! is_object( $transient ) || empty( $transient->response ) || ! is_array( $transient->response ) ) {
            return $transient;
        }

        foreach ( array_keys( $transient->response ) as $theme ) {
            if ( $this->is_theme_update_blocked( $theme ) ) {
                unset( $transient->response[ $theme ] );
            }
        }

        return $transient;
    }

    public function show_blocked_update_notice() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $block_all_plugins = (bool) get_option( 'scwp_block_all_plugin_updates', 0 );
        $block_all_themes = (bool) get_option( 'scwp_block_all_theme_updates', 0 );
        $blocked_plugins = get_option( 'scwp_blocked_plugin_updates', array() );
        $blocked_themes = get_option( 'scwp_blocked_theme_updates', array() );

        if ( ! $block_all_plugins && ! $block_all_themes && empty( $blocked_plugins ) && empty( $blocked_themes ) ) {
            return;
        }

        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'themes', 'plugins-network' ), true ) ) {
            return;
        }

        $message = esc_html__( 'ShadowKrypt: Updates are managed for selected items. Visit Update Manager for details.', 'shadowkrypt' );
        ?>
        <div class="notice notice-info is-dismissible">
            <p><?php echo wp_kses_post( $message ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=shadowkrypt-update-manager' ) ); ?>"><?php esc_html_e( 'View Settings', 'shadowkrypt' ); ?></a></p>
        </div>
        <?php
    }

    public function block_plugin_autoupdate( $update, $item ) {
        $plugin = is_object( $item ) && isset( $item->plugin ) ? $item->plugin : $item;

        if ( $this->is_plugin_update_blocked( $plugin ) ) {
            return false;
        }

        return $update;
    }

    public function block_theme_autoupdate( $update, $item ) {
        $theme = is_object( $item ) && isset( $item->theme ) ? $item->theme : $item;

        if ( $this->is_theme_update_blocked( $theme ) ) {
            return false;
        }

        return $update;
    }

    public function block_upgrade_install( $return, $hook_extra ) {
        if ( is_wp_error( $return ) ) {
            return $return;
        }

        if ( ! empty( $hook_extra['plugin'] ) && $this->is_plugin_update_blocked( $hook_extra['plugin'] ) ) {
            return new WP_Error(
                'scwp_update_blocked',
                __( 'Updates for this plugin are blocked by ShadowKrypt.', 'shadowkrypt' )
            );
        }

        if ( ! empty( $hook_extra['theme'] ) && $this->is_theme_update_blocked( $hook_extra['theme'] ) ) {
            return new WP_Error(
                'scwp_update_blocked',
                __( 'Updates for this theme are blocked by ShadowKrypt.', 'shadowkrypt' )
            );
        }

        return $return;
    }

    public function block_direct_upgrade_request() {
        if ( ! isset( $_GET['action'] ) ) {
            return;
        }

        $action = sanitize_key( wp_unslash( $_GET['action'] ) );

        if ( 'upgrade-plugin' === $action && isset( $_GET['plugin'] ) ) {
            $plugin = sanitize_text_field( wp_unslash( $_GET['plugin'] ) );

            if ( $this->is_plugin_update_blocked( $plugin ) ) {
                wp_die( esc_html__( 'Updates for this plugin are blocked by ShadowKrypt.', 'shadowkrypt' ) );
            }
        } elseif ( 'upgrade-theme' === $action && isset( $_GET['theme'] ) ) {
            $theme = sanitize_text_field( wp_unslash( $_GET['theme'] ) );

            if ( $this->is_theme_update_blocked( $theme ) ) {
                wp_die( esc_html__( 'Updates for this theme are blocked by ShadowKrypt.', 'shadowkrypt' ) );
            }
        }
    }

    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) return;

        $all_plugins = get_plugins();
        $all_themes = wp_get_themes();
        $blocked_plugins = get_option( 'scwp_blocked_plugin_updates', array() );
        $blocked_themes = get_option( 'scwp_blocked_theme_updates', array() );
        $block_all_plugins = (bool) get_option( 'scwp_block_all_plugin_updates', 0 );
        $block_all_themes = (bool) get_option( 'scwp_block_all_theme_updates', 0 );
        ?>
        <div class="scwp-wrap">
            <div class="scwp-header">
                <div class="scwp-logo">
                    <svg width="32" height="32" viewBox="0 0 32 32" fill="none"><path d="M16 2a14 14 0 1 1 0 28 14 14 0 0 1 0-28z" stroke="url(#g1)" stroke-width="2"/><path d="M16 8v8l6 3.5" stroke="#f97316" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><defs><linearGradient id="g1" x1="0" y1="0" x2="32" y2="32"><stop stop-color="#f97316"/><stop offset="1" stop-color="#ea580c"/></linearGradient></defs></svg>
                    <h1>Update <span>Manager</span></h1>
                </div>
                <p class="scwp-tagline">Block plugin and theme updates individually or globally</p>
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
            </div>

            <div class="scwp-tab-panels">
            <!-- PLUGINS TAB -->
            <div class="scwp-panel active" id="panel-plugins">
                <div class="scwp-update-section scwp-update-section--master<?php echo $block_all_plugins ? ' is-active' : ''; ?>" data-scope="plugins">
                    <div class="scwp-update-section-icon" aria-hidden="true">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m4.5 9.5 5 5M9.5 9.5l-5 5"/></svg>
                    </div>
                    <div class="scwp-update-section-copy">
                        <h3><?php esc_html_e( 'Block All Plugin Updates', 'shadowkrypt' ); ?></h3>
                        <p><?php esc_html_e( 'Prevent every installed plugin from showing update notifications in the dashboard.', 'shadowkrypt' ); ?></p>
                    </div>
                    <div class="scwp-update-section-action">
                        <label class="scwp-toggle scwp-toggle--panel">
                            <input type="checkbox" name="block_all_plugin_updates" <?php checked( $block_all_plugins ); ?>>
                            <span class="scwp-slider"></span>
                            <span class="scwp-toggle-label" data-on-label="<?php esc_attr_e( 'All Blocked', 'shadowkrypt' ); ?>" data-off-label="<?php esc_attr_e( 'Block All', 'shadowkrypt' ); ?>"><?php echo $block_all_plugins ? esc_html__( 'All Blocked', 'shadowkrypt' ) : esc_html__( 'Block All', 'shadowkrypt' ); ?></span>
                        </label>
                    </div>
                </div>

                <div class="scwp-update-section scwp-update-section--list">
                    <div class="scwp-update-section-head">
                        <div class="scwp-update-section-copy">
                            <h3><?php esc_html_e( 'Block Individual Plugin Updates', 'shadowkrypt' ); ?></h3>
                            <p><?php esc_html_e( 'Pick specific plugins to block while leaving the rest allowed.', 'shadowkrypt' ); ?></p>
                        </div>
                        <div class="scwp-search-bar scwp-search-bar--inline">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                            <input type="text" id="scwp-search-plugins" placeholder="<?php esc_attr_e( 'Search plugins...', 'shadowkrypt' ); ?>">
                        </div>
                    </div>
                <div class="scwp-grid" id="scwp-plugins-grid">
                    <?php foreach ( $all_plugins as $path => $data ) :
                        $is_blocked = $block_all_plugins || in_array( $path, $blocked_plugins, true );
                        $is_active = is_plugin_active( $path );
                    ?>
                    <div class="scwp-card <?php echo $is_blocked ? 'update-blocked-item' : ''; ?>" data-name="<?php echo esc_attr( strtolower( $data['Name'] ) ); ?>">
                        <div class="scwp-card-status">
                            <span class="scwp-badge <?php echo $is_active ? 'active' : 'inactive'; ?>">
                                <?php echo $is_active ? 'Active' : 'Inactive'; ?>
                            </span>
                            <?php if ( $is_blocked ) : ?>
                                <span class="scwp-badge update-blocked"><?php esc_html_e( 'Updates Blocked', 'shadowkrypt' ); ?></span>
                            <?php endif; ?>
                        </div>
                        <h3><?php echo esc_html( $data['Name'] ); ?></h3>
                        <p class="scwp-version">v<?php echo esc_html( $data['Version'] ); ?></p>
                        <p class="scwp-desc"><?php echo esc_html( wp_trim_words( $data['Description'], 12 ) ); ?></p>
                        <label class="scwp-toggle">
                            <input type="checkbox" name="blocked_plugin_updates[]" value="<?php echo esc_attr( $path ); ?>" <?php checked( $is_blocked ); ?>>
                            <span class="scwp-slider"></span>
                            <span class="scwp-toggle-label" data-on-label="<?php esc_attr_e( 'Blocked', 'shadowkrypt' ); ?>" data-off-label="<?php esc_attr_e( 'Allowed', 'shadowkrypt' ); ?>" data-active-class="update-blocked-item" data-badge-class="update-blocked" data-badge-text="<?php esc_attr_e( 'Updates Blocked', 'shadowkrypt' ); ?>"><?php echo $is_blocked ? esc_html__( 'Blocked', 'shadowkrypt' ) : esc_html__( 'Allowed', 'shadowkrypt' ); ?></span>
                        </label>
                    </div>
                    <?php endforeach; ?>
                </div>
                </div>
            </div>

            <!-- THEMES TAB -->
            <div class="scwp-panel" id="panel-themes">
                <div class="scwp-update-section scwp-update-section--master<?php echo $block_all_themes ? ' is-active' : ''; ?>" data-scope="themes">
                    <div class="scwp-update-section-icon" aria-hidden="true">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="m4.5 9.5 5 5M9.5 9.5l-5 5"/></svg>
                    </div>
                    <div class="scwp-update-section-copy">
                        <h3><?php esc_html_e( 'Block All Theme Updates', 'shadowkrypt' ); ?></h3>
                        <p><?php esc_html_e( 'Prevent every installed theme from showing update notifications in the dashboard.', 'shadowkrypt' ); ?></p>
                    </div>
                    <div class="scwp-update-section-action">
                        <label class="scwp-toggle scwp-toggle--panel">
                            <input type="checkbox" name="block_all_theme_updates" <?php checked( $block_all_themes ); ?>>
                            <span class="scwp-slider"></span>
                            <span class="scwp-toggle-label" data-on-label="<?php esc_attr_e( 'All Blocked', 'shadowkrypt' ); ?>" data-off-label="<?php esc_attr_e( 'Block All', 'shadowkrypt' ); ?>"><?php echo $block_all_themes ? esc_html__( 'All Blocked', 'shadowkrypt' ) : esc_html__( 'Block All', 'shadowkrypt' ); ?></span>
                        </label>
                    </div>
                </div>

                <div class="scwp-update-section scwp-update-section--list">
                    <div class="scwp-update-section-head">
                        <div class="scwp-update-section-copy">
                            <h3><?php esc_html_e( 'Block Individual Theme Updates', 'shadowkrypt' ); ?></h3>
                            <p><?php esc_html_e( 'Pick specific themes to block while leaving the rest allowed.', 'shadowkrypt' ); ?></p>
                        </div>
                        <div class="scwp-search-bar scwp-search-bar--inline">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                            <input type="text" id="scwp-search-themes" placeholder="<?php esc_attr_e( 'Search themes...', 'shadowkrypt' ); ?>">
                        </div>
                    </div>
                <div class="scwp-grid" id="scwp-themes-grid">
                    <?php foreach ( $all_themes as $slug => $theme ) :
                        $is_blocked = $block_all_themes || in_array( $slug, $blocked_themes, true );
                        $is_active_theme = ( get_stylesheet() === $slug );
                        $screenshot = $theme->get_screenshot();
                    ?>
                    <div class="scwp-card theme-card <?php echo $is_blocked ? 'update-blocked-item' : ''; ?>" data-name="<?php echo esc_attr( strtolower( $theme->get('Name') ) ); ?>">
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
                                <?php if ( $is_blocked ) : ?>
                                    <span class="scwp-badge update-blocked"><?php esc_html_e( 'Updates Blocked', 'shadowkrypt' ); ?></span>
                                <?php endif; ?>
                            </div>
                            <h3><?php echo esc_html( $theme->get('Name') ); ?></h3>
                            <p class="scwp-version">v<?php echo esc_html( $theme->get('Version') ); ?></p>
                            <label class="scwp-toggle">
                                <input type="checkbox" name="blocked_theme_updates[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( $is_blocked ); ?>>
                                <span class="scwp-slider"></span>
                                <span class="scwp-toggle-label" data-on-label="<?php esc_attr_e( 'Blocked', 'shadowkrypt' ); ?>" data-off-label="<?php esc_attr_e( 'Allowed', 'shadowkrypt' ); ?>" data-active-class="update-blocked-item" data-badge-class="update-blocked" data-badge-text="<?php esc_attr_e( 'Updates Blocked', 'shadowkrypt' ); ?>"><?php echo $is_blocked ? esc_html__( 'Blocked', 'shadowkrypt' ) : esc_html__( 'Allowed', 'shadowkrypt' ); ?></span>
                            </label>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                </div>
            </div>
            </div>
        </div>
        <?php
    }
}
