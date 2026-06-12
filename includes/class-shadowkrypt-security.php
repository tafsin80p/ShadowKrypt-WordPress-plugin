<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ShadowKrypt_Security {
    private static $instance = null;
    private $admin_hook = '';
    private $file_limit = 5000;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_menu', array( $this, 'add_menu' ), 20 );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_action( 'wp_ajax_scwp_save_security_settings', array( $this, 'ajax_save_security_settings' ) );
        add_action( 'wp_ajax_scwp_security_scan_files', array( $this, 'ajax_scan_files' ) );
        add_action( 'wp_ajax_scwp_security_reset_baseline', array( $this, 'ajax_reset_baseline' ) );
        add_action( 'init', array( $this, 'handle_custom_admin_access_request' ) );
        add_action( 'login_init', array( $this, 'protect_login_access' ) );
        add_action( 'wp_login', array( $this, 'set_admin_access_cookie' ), 10, 2 );
        add_action( 'wp_logout', array( $this, 'clear_admin_access_cookie' ) );
        add_action( 'admin_init', array( $this, 'protect_admin_access' ) );
        add_filter( 'authenticate', array( $this, 'block_locked_login' ), 5, 3 );
        add_action( 'wp_login_failed', array( $this, 'record_failed_login' ) );
        add_action( 'wp_login', array( $this, 'clear_failed_login' ), 10, 2 );
        add_action( 'set_user_role', array( $this, 'record_admin_role_change' ), 10, 3 );
        add_action( 'scwp_security_daily_scan', array( $this, 'run_scheduled_scan' ) );
        $this->sync_schedule();
    }

    public static function activate() {
        $defaults = array(
            'scwp_security_file_monitor_enabled' => 0,
            'scwp_security_admin_alerts_enabled' => 1,
            'scwp_security_login_limiter_enabled' => 0,
            'scwp_security_max_login_attempts' => 5,
            'scwp_security_lockout_minutes' => 15,
            'scwp_security_last_scan' => array(),
            'scwp_security_events' => array(),
        );

        foreach ( $defaults as $option => $value ) {
            if ( false === get_option( $option ) ) {
                update_option( $option, $value );
            }
        }

        if ( false === get_option( 'scwp_security_file_baseline' ) ) {
            add_option( 'scwp_security_file_baseline', array(), '', 'no' );
        }
    }

    public static function deactivate( $cleanup = false ) {
        $timestamp = wp_next_scheduled( 'scwp_security_daily_scan' );
        if ( $timestamp ) {
            wp_unschedule_event( $timestamp, 'scwp_security_daily_scan' );
        }

        if ( ! $cleanup ) {
            return;
        }

        delete_option( 'scwp_security_file_monitor_enabled' );
        delete_option( 'scwp_security_admin_alerts_enabled' );
        delete_option( 'scwp_security_login_limiter_enabled' );
        delete_option( 'scwp_security_max_login_attempts' );
        delete_option( 'scwp_security_lockout_minutes' );
        delete_option( 'scwp_security_last_scan' );
        delete_option( 'scwp_security_events' );
        delete_option( 'scwp_security_file_baseline' );
    }

    public function add_menu() {
        $this->admin_hook = add_submenu_page(
            'shadowkrypt-settings',
            'Security',
            'Security',
            'manage_options',
            'shadowkrypt-security',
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

    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) return;

        $file_monitor = (int) get_option( 'scwp_security_file_monitor_enabled', 0 );
        $admin_alerts = (int) get_option( 'scwp_security_admin_alerts_enabled', 1 );
        $login_limiter = (int) get_option( 'scwp_security_login_limiter_enabled', 0 );
        $max_attempts = (int) get_option( 'scwp_security_max_login_attempts', 5 );
        $lockout_minutes = (int) get_option( 'scwp_security_lockout_minutes', 15 );
        $custom_admin_enabled = (int) get_option( 'scwp_security_admin_path_enabled', 0 );
        $custom_admin_slug = get_option( 'scwp_security_admin_path_slug', '' );
        $baseline = get_option( 'scwp_security_file_baseline', array() );
        $last_scan = get_option( 'scwp_security_last_scan', array() );
        $events = get_option( 'scwp_security_events', array() );
        $admin_users = $this->get_admin_user_alerts();
        $last_scan_total = isset( $last_scan['total_changes'] ) ? (int) $last_scan['total_changes'] : 0;
        ?>
        <div class="scwp-wrap">
            <div class="scwp-header">
                <div class="scwp-logo">
                    <svg width="32" height="32" viewBox="0 0 32 32" fill="none"><path d="M16 3l11 5v8c0 7-5 11-11 13C10 27 5 23 5 16V8l11-5z" stroke="url(#g1)" stroke-width="2" stroke-linejoin="round"/><path d="M11 16l3 3 7-8" stroke="#7c3aed" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><defs><linearGradient id="g1" x1="0" y1="0" x2="32" y2="32"><stop stop-color="#7c3aed"/><stop offset="1" stop-color="#059669"/></linearGradient></defs></svg>
                    <h1>Security</h1>
                </div>
                <p class="scwp-tagline">Monitor file changes, admin accounts, and login attempts</p>
            </div>

            <div class="scwp-toast" id="scwp-toast"></div>

            <div class="scwp-stats scwp-security-stats">
                <div class="scwp-stat">
                    <span class="scwp-stat-num"><?php echo esc_html( count( $baseline ) ); ?></span>
                    <span class="scwp-stat-label">Baseline Files</span>
                </div>
                <div class="scwp-stat">
                    <span class="scwp-stat-num"><?php echo esc_html( $last_scan_total ); ?></span>
                    <span class="scwp-stat-label">Last File Changes</span>
                </div>
                <div class="scwp-stat">
                    <span class="scwp-stat-num"><?php echo esc_html( count( $admin_users ) ); ?></span>
                    <span class="scwp-stat-label">Admin Users</span>
                </div>
                <div class="scwp-stat">
                    <span class="scwp-stat-num"><?php echo esc_html( count( $events ) ); ?></span>
                    <span class="scwp-stat-label">Security Events</span>
                </div>
            </div>

            <div class="scwp-settings-card">
                <h3>Security Controls</h3>
                <p>Enable the protections you want ShadowKrypt to watch for.</p>
                <div class="scwp-security-controls">
                    <label class="scwp-toggle">
                        <input type="checkbox" id="scwp-file-monitor-enabled" value="1" <?php checked( $file_monitor, 1 ); ?>>
                        <span class="scwp-slider"></span>
                        <span class="scwp-toggle-label" data-on-label="File Monitor On" data-off-label="File Monitor Off"><?php echo $file_monitor ? 'File Monitor On' : 'File Monitor Off'; ?></span>
                    </label>
                    <label class="scwp-toggle">
                        <input type="checkbox" id="scwp-admin-alerts-enabled" value="1" <?php checked( $admin_alerts, 1 ); ?>>
                        <span class="scwp-slider"></span>
                        <span class="scwp-toggle-label" data-on-label="Admin Alerts On" data-off-label="Admin Alerts Off"><?php echo $admin_alerts ? 'Admin Alerts On' : 'Admin Alerts Off'; ?></span>
                    </label>
                    <label class="scwp-toggle">
                        <input type="checkbox" id="scwp-login-limiter-enabled" value="1" <?php checked( $login_limiter, 1 ); ?>>
                        <span class="scwp-slider"></span>
                        <span class="scwp-toggle-label" data-on-label="Login Limiter On" data-off-label="Login Limiter Off"><?php echo $login_limiter ? 'Login Limiter On' : 'Login Limiter Off'; ?></span>
                    </label>
                    <label class="scwp-toggle">
                        <input type="checkbox" id="scwp-admin-path-enabled" value="1" <?php checked( $custom_admin_enabled, 1 ); ?>>
                        <span class="scwp-slider"></span>
                        <span class="scwp-toggle-label" data-on-label="Custom Path On" data-off-label="Custom Path Off"><?php echo $custom_admin_enabled ? 'Custom Path On' : 'Custom Path Off'; ?></span>
                    </label>
                </div>
                <div class="scwp-security-inputs">
                    <label>
                        <span>Max failed attempts</span>
                        <input type="number" min="2" max="20" id="scwp-login-max-attempts" value="<?php echo esc_attr( $max_attempts ); ?>">
                    </label>
                    <label>
                        <span>Lockout minutes</span>
                        <input type="number" min="5" max="1440" id="scwp-login-lockout-minutes" value="<?php echo esc_attr( $lockout_minutes ); ?>">
                    </label>
                    <label class="scwp-admin-path-label">
                        <span>Custom Admin Access Slug</span>
                        <input type="text" id="scwp-admin-access-slug" value="<?php echo esc_attr( $custom_admin_slug ); ?>" placeholder="secret-admin" <?php echo $custom_admin_enabled ? '' : 'disabled'; ?> >
                    </label>
                </div>
                <p class="scwp-security-note">Use a custom path like <code><?php echo esc_url( home_url( '/' . ( $custom_admin_slug ? $custom_admin_slug : 'your-secret-admin' ) . '/' ) ); ?></code> to access the admin area. Leave blank to disable.</p>
            </div>

            <div class="scwp-security-grid">
                <div class="scwp-settings-card">
                    <h3>File Change Monitor</h3>
                    <p>Scan plugin and theme files for added, modified, or deleted files. The first scan creates a baseline.</p>
                    <div class="scwp-security-actions">
                        <button class="scwp-save-btn" id="scwp-scan-files">Scan Files</button>
                        <button class="scwp-secondary-link scwp-button-link" id="scwp-reset-baseline">Reset Baseline</button>
                    </div>
                    <div class="scwp-security-results" id="scwp-security-scan-results">
                        <?php echo $this->render_scan_summary( $last_scan ); ?>
                    </div>
                </div>

                <div class="scwp-settings-card">
                    <h3>Suspicious Admin User Alert</h3>
                    <p>Review administrator accounts and recent role changes.</p>
                    <div class="scwp-security-list">
                        <?php foreach ( $admin_users as $admin_user ) : ?>
                            <div class="scwp-security-row">
                                <div>
                                    <strong><?php echo esc_html( $admin_user['name'] ); ?></strong>
                                    <span><?php echo esc_html( $admin_user['email'] ); ?></span>
                                </div>
                                <div class="scwp-security-badges">
                                    <?php foreach ( $admin_user['flags'] as $flag ) : ?>
                                        <span class="scwp-badge <?php echo esc_attr( $flag['class'] ); ?>"><?php echo esc_html( $flag['label'] ); ?></span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="scwp-settings-card">
                <h3>Recent Security Events</h3>
                <div class="scwp-security-list">
                    <?php if ( empty( $events ) ) : ?>
                        <div class="scwp-empty-state">No security events yet.</div>
                    <?php else : ?>
                        <?php foreach ( array_slice( $events, 0, 8 ) as $event ) : ?>
                            <div class="scwp-security-row">
                                <div>
                                    <strong><?php echo esc_html( $event['message'] ); ?></strong>
                                    <span><?php echo esc_html( $event['time'] ); ?></span>
                                </div>
                                <span class="scwp-badge <?php echo esc_attr( $this->get_event_badge_class( $event['type'] ) ); ?>"><?php echo esc_html( $event['type'] ); ?></span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php
    }

    public function ajax_save_security_settings() {
        check_ajax_referer( 'scwp_save_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized' );

        $file_monitor = isset( $_POST['file_monitor'] ) ? min( 1, absint( wp_unslash( $_POST['file_monitor'] ) ) ) : 0;
        $admin_alerts = isset( $_POST['admin_alerts'] ) ? min( 1, absint( wp_unslash( $_POST['admin_alerts'] ) ) ) : 0;
        $login_limiter = isset( $_POST['login_limiter'] ) ? min( 1, absint( wp_unslash( $_POST['login_limiter'] ) ) ) : 0;
        $max_attempts = isset( $_POST['max_attempts'] ) ? absint( wp_unslash( $_POST['max_attempts'] ) ) : 5;
        $lockout_minutes = isset( $_POST['lockout_minutes'] ) ? absint( wp_unslash( $_POST['lockout_minutes'] ) ) : 15;
        $admin_path_slug = isset( $_POST['admin_path_slug'] ) ? sanitize_title( wp_unslash( $_POST['admin_path_slug'] ) ) : '';
        $admin_path_enabled = isset( $_POST['admin_path_enabled'] ) ? min( 1, absint( wp_unslash( $_POST['admin_path_enabled'] ) ) ) : 0;

        update_option( 'scwp_security_file_monitor_enabled', $file_monitor );
        update_option( 'scwp_security_admin_alerts_enabled', $admin_alerts );
        update_option( 'scwp_security_login_limiter_enabled', $login_limiter );
        update_option( 'scwp_security_max_login_attempts', min( 20, max( 2, $max_attempts ) ) );
        update_option( 'scwp_security_lockout_minutes', min( 1440, max( 5, $lockout_minutes ) ) );
        update_option( 'scwp_security_admin_path_slug', $admin_path_slug );
        update_option( 'scwp_security_admin_path_enabled', $admin_path_enabled );

        $this->sync_schedule();

        wp_send_json_success( array( 'message' => 'Security settings saved successfully!' ) );
    }

    public function handle_custom_admin_access_request() {
        if ( ! $this->is_custom_admin_path_request() ) {
            return;
        }

        $slug = $this->get_custom_admin_path_slug();
        if ( ! $slug ) {
            return;
        }

        if ( is_user_logged_in() ) {
            setcookie( 'scwp_admin_access', '1', time() + DAY_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN ? COOKIE_DOMAIN : '', is_ssl(), true );
            $_COOKIE['scwp_admin_access'] = '1';
            wp_redirect( admin_url() );
            exit;
        }

        setcookie( 'scwp_admin_access_request', '1', time() + MINUTE_IN_SECONDS * 5, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN ? COOKIE_DOMAIN : '', is_ssl(), true );
        wp_redirect( wp_login_url( home_url( '/' . $slug . '/' ) ) );
        exit;
    }

    public function protect_login_access() {
        if ( ! $this->get_custom_admin_path_slug() || is_user_logged_in() ) {
            return;
        }

        if ( isset( $_COOKIE['scwp_admin_access_request'] ) && '1' === $_COOKIE['scwp_admin_access_request'] ) {
            return;
        }

        if ( isset( $_SERVER['SCRIPT_NAME'] ) && false !== strpos( $_SERVER['SCRIPT_NAME'], 'wp-login.php' ) ) {
            wp_redirect( home_url() );
            exit;
        }
    }

    public function set_admin_access_cookie( $user_login, $user ) {
        if ( ! $this->get_custom_admin_path_slug() ) {
            return;
        }

        if ( isset( $_COOKIE['scwp_admin_access_request'] ) && '1' === $_COOKIE['scwp_admin_access_request'] ) {
            setcookie( 'scwp_admin_access', '1', time() + DAY_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN ? COOKIE_DOMAIN : '', is_ssl(), true );
            setcookie( 'scwp_admin_access_request', '', time() - HOUR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN ? COOKIE_DOMAIN : '' );
            $_COOKIE['scwp_admin_access'] = '1';
            unset( $_COOKIE['scwp_admin_access_request'] );
        }
    }

    public function clear_admin_access_cookie() {
        if ( isset( $_COOKIE['scwp_admin_access'] ) ) {
            setcookie( 'scwp_admin_access', '', time() - HOUR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN ? COOKIE_DOMAIN : '' );
            unset( $_COOKIE['scwp_admin_access'] );
        }
    }

    public function protect_admin_access() {
        if ( ! is_admin() || ! $this->get_custom_admin_path_slug() ) {
            return;
        }

        if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
            return;
        }

        if ( ! is_user_logged_in() ) {
            return;
        }

        if ( isset( $_COOKIE['scwp_admin_access'] ) && '1' === $_COOKIE['scwp_admin_access'] ) {
            return;
        }

        wp_redirect( home_url() );
        exit;
    }

    private function get_request_path() {
        if ( empty( $_SERVER['REQUEST_URI'] ) ) {
            return '';
        }

        $path = wp_unslash( $_SERVER['REQUEST_URI'] );
        $path = parse_url( $path, PHP_URL_PATH );

        return trim( $path, '/' );
    }

    private function get_custom_admin_path_slug() {
        $enabled = (int) get_option( 'scwp_security_admin_path_enabled', 0 );
        if ( ! $enabled ) {
            return '';
        }

        $slug = get_option( 'scwp_security_admin_path_slug', '' );
        if ( ! is_string( $slug ) ) {
            return '';
        }

        return trim( sanitize_title( $slug ), '/' );
    }

    private function is_custom_admin_path_request() {
        $slug = $this->get_custom_admin_path_slug();
        return $slug && $this->get_request_path() === $slug;
    }

    public function ajax_scan_files() {
        check_ajax_referer( 'scwp_save_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized' );

        $result = $this->scan_files();
        wp_send_json_success( array(
            'message' => $result['message'],
            'html'    => $this->render_scan_summary( $result ),
        ) );
    }

    public function ajax_reset_baseline() {
        check_ajax_referer( 'scwp_save_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized' );

        $files = $this->collect_files();
        update_option( 'scwp_security_file_baseline', $files, false );

        $result = array(
            'time'          => current_time( 'mysql' ),
            'total_files'   => count( $files ),
            'total_changes' => 0,
            'added'         => array(),
            'modified'      => array(),
            'deleted'       => array(),
            'limit_reached' => count( $files ) >= $this->file_limit,
            'message'       => 'Baseline reset successfully.',
        );
        update_option( 'scwp_security_last_scan', $result );

        wp_send_json_success( array(
            'message' => $result['message'],
            'html'    => $this->render_scan_summary( $result ),
        ) );
    }

    public function block_locked_login( $user, $username, $password ) {
        if ( ! get_option( 'scwp_security_login_limiter_enabled', 0 ) ) {
            return $user;
        }

        $lock = get_transient( $this->get_lockout_key() );
        if ( ! $lock ) {
            return $user;
        }

        return new WP_Error(
            'scwp_login_locked',
            sprintf(
                'Too many failed login attempts. Try again in %d minutes.',
                max( 1, (int) ceil( ( $lock - time() ) / MINUTE_IN_SECONDS ) )
            )
        );
    }

    public function record_failed_login( $username ) {
        if ( ! get_option( 'scwp_security_login_limiter_enabled', 0 ) ) {
            return;
        }

        $attempt_key = $this->get_attempt_key();
        $attempts = (int) get_transient( $attempt_key );
        $attempts++;

        $max_attempts = (int) get_option( 'scwp_security_max_login_attempts', 5 );
        $lockout_minutes = (int) get_option( 'scwp_security_lockout_minutes', 15 );

        set_transient( $attempt_key, $attempts, HOUR_IN_SECONDS );

        if ( $attempts >= $max_attempts ) {
            $until = time() + ( $lockout_minutes * MINUTE_IN_SECONDS );
            set_transient( $this->get_lockout_key(), $until, $lockout_minutes * MINUTE_IN_SECONDS );
            $this->log_event( 'login_lockout', 'Login temporarily locked for IP ' . $this->get_ip_address() . ' after failed attempts.' );
        }
    }

    public function clear_failed_login( $user_login, $user ) {
        delete_transient( $this->get_attempt_key() );
        delete_transient( $this->get_lockout_key() );
    }

    public function record_admin_role_change( $user_id, $role, $old_roles ) {
        if ( 'administrator' !== $role || ! get_option( 'scwp_security_admin_alerts_enabled', 1 ) ) {
            return;
        }

        $user = get_userdata( $user_id );
        if ( ! $user ) {
            return;
        }

        $this->log_event( 'admin_alert', 'Administrator role granted to ' . $user->user_login . '.' );
    }

    public function run_scheduled_scan() {
        if ( ! get_option( 'scwp_security_file_monitor_enabled', 0 ) ) {
            return;
        }

        $result = $this->scan_files();
        if ( ! empty( $result['total_changes'] ) ) {
            $this->log_event( 'file_change', 'File monitor detected ' . $result['total_changes'] . ' change(s).' );
        }
    }

    private function sync_schedule() {
        $enabled = (bool) get_option( 'scwp_security_file_monitor_enabled', 0 );
        $timestamp = wp_next_scheduled( 'scwp_security_daily_scan' );

        if ( $enabled && ! $timestamp ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'scwp_security_daily_scan' );
        } elseif ( ! $enabled && $timestamp ) {
            wp_unschedule_event( $timestamp, 'scwp_security_daily_scan' );
        }
    }

    private function scan_files() {
        $baseline = get_option( 'scwp_security_file_baseline', array() );
        $current = $this->collect_files();

        if ( empty( $baseline ) ) {
            update_option( 'scwp_security_file_baseline', $current, false );
            $result = array(
                'time'          => current_time( 'mysql' ),
                'total_files'   => count( $current ),
                'total_changes' => 0,
                'added'         => array(),
                'modified'      => array(),
                'deleted'       => array(),
                'limit_reached' => count( $current ) >= $this->file_limit,
                'message'       => 'Baseline created successfully.',
            );
            update_option( 'scwp_security_last_scan', $result );
            return $result;
        }

        $added = array_values( array_diff( array_keys( $current ), array_keys( $baseline ) ) );
        $deleted = array_values( array_diff( array_keys( $baseline ), array_keys( $current ) ) );
        $modified = array();

        foreach ( $current as $file => $hash ) {
            if ( isset( $baseline[ $file ] ) && $baseline[ $file ] !== $hash ) {
                $modified[] = $file;
            }
        }

        $result = array(
            'time'          => current_time( 'mysql' ),
            'total_files'   => count( $current ),
            'total_changes' => count( $added ) + count( $modified ) + count( $deleted ),
            'added'         => array_slice( $added, 0, 20 ),
            'modified'      => array_slice( $modified, 0, 20 ),
            'deleted'       => array_slice( $deleted, 0, 20 ),
            'limit_reached' => count( $current ) >= $this->file_limit,
            'message'       => 'File scan completed.',
        );

        update_option( 'scwp_security_last_scan', $result );
        return $result;
    }

    private function collect_files() {
        $files = array();
        $roots = array(
            'plugins' => WP_PLUGIN_DIR,
            'themes'  => get_theme_root(),
        );

        foreach ( $roots as $label => $path ) {
            $real_path = realpath( $path );
            if ( ! $real_path || ! is_readable( $real_path ) ) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator( $real_path, RecursiveDirectoryIterator::SKIP_DOTS )
            );

            foreach ( $iterator as $file ) {
                if ( count( $files ) >= $this->file_limit ) {
                    break 2;
                }

                if ( ! $file->isFile() || ! is_readable( $file->getPathname() ) || $this->should_skip_file( $file->getFilename() ) ) {
                    continue;
                }

                $relative = $label . '/' . ltrim( substr( $file->getPathname(), strlen( $real_path ) ), DIRECTORY_SEPARATOR );
                $relative = str_replace( DIRECTORY_SEPARATOR, '/', $relative );
                $files[ $relative ] = hash_file( 'sha256', $file->getPathname() );
            }
        }

        ksort( $files );
        return $files;
    }

    private function should_skip_file( $filename ) {
        $extension = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
        $skip = array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'zip', 'gz', 'tar', 'mp4', 'mp3', 'log', 'cache' );

        return in_array( $extension, $skip, true );
    }

    private function get_admin_user_alerts() {
        $users = get_users( array( 'role' => 'administrator' ) );
        $rows = array();
        $seven_days_ago = time() - ( 7 * DAY_IN_SECONDS );
        $current_user_id = get_current_user_id();

        foreach ( $users as $user ) {
            $registered = strtotime( $user->user_registered );
            $flags = array(
                array( 'label' => 'Admin', 'class' => 'active' ),
            );

            if ( $registered && $registered >= $seven_days_ago ) {
                $flags[] = array( 'label' => 'New', 'class' => 'update' );
            }

            if ( (int) $user->ID === (int) $current_user_id ) {
                $flags[] = array( 'label' => 'You', 'class' => 'stealth' );
            }

            $rows[] = array(
                'name'  => $user->display_name ? $user->display_name : $user->user_login,
                'email' => $user->user_email,
                'flags' => $flags,
            );
        }

        return $rows;
    }

    private function render_scan_summary( $scan ) {
        if ( empty( $scan ) ) {
            return '<div class="scwp-empty-state">No file scan has run yet.</div>';
        }

        $html = '<div class="scwp-scan-summary">';
        $html .= '<strong>' . esc_html( isset( $scan['message'] ) ? $scan['message'] : 'Last scan summary' ) . '</strong>';
        $html .= '<span>' . esc_html( isset( $scan['time'] ) ? $scan['time'] : '' ) . '</span>';
        $html .= '<p>' . esc_html( (int) $scan['total_changes'] ) . ' change(s) across ' . esc_html( (int) $scan['total_files'] ) . ' scanned files.</p>';

        foreach ( array( 'added' => 'Added', 'modified' => 'Modified', 'deleted' => 'Deleted' ) as $key => $label ) {
            if ( empty( $scan[ $key ] ) ) {
                continue;
            }

            $html .= '<div class="scwp-scan-group"><b>' . esc_html( $label ) . '</b><ul>';
            foreach ( $scan[ $key ] as $file ) {
                $html .= '<li>' . esc_html( $file ) . '</li>';
            }
            $html .= '</ul></div>';
        }

        if ( ! empty( $scan['limit_reached'] ) ) {
            $html .= '<p class="scwp-security-note">Scan limit reached. Some files may not be included.</p>';
        }

        $html .= '</div>';
        return $html;
    }

    private function get_event_badge_class( $type ) {
        if ( 'login_lockout' === $type ) {
            return 'update-blocked';
        }

        if ( 'file_change' === $type ) {
            return 'update';
        }

        return 'stealth';
    }

    private function log_event( $type, $message ) {
        $events = get_option( 'scwp_security_events', array() );
        array_unshift( $events, array(
            'type'    => sanitize_key( $type ),
            'message' => sanitize_text_field( $message ),
            'time'    => current_time( 'mysql' ),
        ) );

        update_option( 'scwp_security_events', array_slice( $events, 0, 50 ) );
    }

    private function get_ip_address() {
        $ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
        return $ip ? $ip : 'unknown';
    }

    private function get_attempt_key() {
        return 'scwp_login_attempts_' . md5( $this->get_ip_address() );
    }

    private function get_lockout_key() {
        return 'scwp_login_lock_' . md5( $this->get_ip_address() );
    }
}
