<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ShadowKrypt_SMTP_Checker {
    private static $instance = null;
    private $admin_hook = '';
    private $log_limit = 50;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_menu', array( $this, 'add_menu' ), 22 );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_action( 'wp_ajax_scwp_smtp_send_test', array( $this, 'ajax_send_test_email' ) );
        add_action( 'wp_ajax_scwp_smtp_clear_log', array( $this, 'ajax_clear_failed_log' ) );
        add_action( 'wp_mail_failed', array( $this, 'record_failed_email' ), 10, 1 );
    }

    public static function activate() {
        if ( false === get_option( 'scwp_smtp_failed_logs' ) ) {
            update_option( 'scwp_smtp_failed_logs', array() );
        }

        if ( false === get_option( 'scwp_smtp_last_test' ) ) {
            update_option( 'scwp_smtp_last_test', array() );
        }
    }

    public static function deactivate( $cleanup = false ) {
        if ( ! $cleanup ) {
            return;
        }

        delete_option( 'scwp_smtp_failed_logs' );
        delete_option( 'scwp_smtp_last_test' );
    }

    public function add_menu() {
        $this->admin_hook = add_submenu_page(
            'shadowkrypt-settings',
            'SMTP Setup Checker',
            'SMTP Setup Checker',
            'manage_options',
            'shadowkrypt-smtp-checker',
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

        $diagnostics = $this->get_diagnostics();
        $logs        = get_option( 'scwp_smtp_failed_logs', array() );
        $last_test   = get_option( 'scwp_smtp_last_test', array() );
        $default_to  = wp_get_current_user()->user_email ? wp_get_current_user()->user_email : get_option( 'admin_email' );
        ?>
        <div class="scwp-wrap">
            <div class="scwp-header">
                <div class="scwp-logo">
                    <svg width="32" height="32" viewBox="0 0 32 32" fill="none"><rect x="4" y="7" width="24" height="18" rx="3" stroke="url(#g1)" stroke-width="2"/><path d="M6 10l10 8 10-8" stroke="#0ea5e9" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M11 21h10" stroke="#7c3aed" stroke-width="2" stroke-linecap="round"/><defs><linearGradient id="g1" x1="0" y1="0" x2="32" y2="32"><stop stop-color="#0ea5e9"/><stop offset="1" stop-color="#7c3aed"/></linearGradient></defs></svg>
                    <h1>SMTP Setup <span>Checker</span></h1>
                </div>
                <p class="scwp-tagline">Check mail setup, send a test email, and review failed email logs</p>
            </div>

            <div class="scwp-toast" id="scwp-toast"></div>

            <div class="scwp-stats scwp-smtp-stats">
                <div class="scwp-stat">
                    <span class="scwp-stat-num"><?php echo esc_html( $diagnostics['status_short'] ); ?></span>
                    <span class="scwp-stat-label">Mail Setup</span>
                </div>
                <div class="scwp-stat">
                    <span class="scwp-stat-num"><?php echo esc_html( $diagnostics['hook_count'] ); ?></span>
                    <span class="scwp-stat-label">Mailer Hooks</span>
                </div>
                <div class="scwp-stat">
                    <span class="scwp-stat-num"><?php echo esc_html( count( $logs ) ); ?></span>
                    <span class="scwp-stat-label">Failed Emails</span>
                </div>
                <div class="scwp-stat">
                    <span class="scwp-stat-num"><?php echo esc_html( $this->get_last_test_label( $last_test ) ); ?></span>
                    <span class="scwp-stat-label">Last Test</span>
                </div>
            </div>

            <div class="scwp-settings-card">
                <h3>SMTP Setup Checker</h3>
                <p>Review the current WordPress mail setup before sending a test email.</p>
                <div class="scwp-security-list">
                    <?php echo $this->render_diagnostic_row( 'SMTP status', $diagnostics['status_note'], $diagnostics['status_label'], $diagnostics['status_class'] ); ?>
                    <?php echo $this->render_diagnostic_row( 'Detected mail plugin', $diagnostics['detected_plugins_label'], $diagnostics['plugin_badge'], $diagnostics['plugin_badge_class'] ); ?>
                    <?php echo $this->render_diagnostic_row( 'PHPMailer setup hook', $diagnostics['hook_note'], $diagnostics['hook_badge'], $diagnostics['hook_badge_class'] ); ?>
                    <?php echo $this->render_diagnostic_row( 'From email', $diagnostics['from_email'], 'Sender', 'stealth' ); ?>
                    <?php echo $this->render_diagnostic_row( 'From name', $diagnostics['from_name'], 'Name', 'inactive' ); ?>
                </div>
            </div>

            <div class="scwp-smtp-grid">
                <div class="scwp-settings-card">
                    <h3>Send Test Email</h3>
                    <p>Send a real email through WordPress and confirm whether the current mail setup works.</p>
                    <div class="scwp-smtp-form">
                        <label>
                            <span>Recipient email</span>
                            <input type="email" id="scwp-smtp-test-recipient" value="<?php echo esc_attr( $default_to ); ?>">
                        </label>
                        <label>
                            <span>Subject</span>
                            <input type="text" id="scwp-smtp-test-subject" value="ShadowKrypt SMTP test email">
                        </label>
                        <label>
                            <span>Message</span>
                            <textarea id="scwp-smtp-test-message" rows="5">This is a test email from ShadowKrypt SMTP Setup Checker.</textarea>
                        </label>
                    </div>
                    <div class="scwp-smtp-actions">
                        <button class="scwp-save-btn" id="scwp-send-smtp-test">Send Test Email</button>
                    </div>
                    <div class="scwp-smtp-result" id="scwp-smtp-test-result">
                        <?php echo $this->render_test_result( $last_test ); ?>
                    </div>
                </div>

                <div class="scwp-settings-card">
                    <h3>Failed Email Log</h3>
                    <p>Failed WordPress email sends are stored here with recipient, subject, time, and error message.</p>
                    <div class="scwp-smtp-actions">
                        <button class="scwp-secondary-link scwp-button-link" id="scwp-clear-smtp-log">Clear Log</button>
                    </div>
                    <div class="scwp-security-list" id="scwp-smtp-failed-log">
                        <?php echo $this->render_failed_logs( $logs ); ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    public function ajax_send_test_email() {
        check_ajax_referer( 'scwp_save_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized' );

        $recipient = isset( $_POST['recipient'] ) ? sanitize_email( wp_unslash( $_POST['recipient'] ) ) : '';
        $subject   = isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '';
        $message   = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';

        if ( ! is_email( $recipient ) ) {
            wp_send_json_error( array( 'message' => 'Please enter a valid recipient email.' ) );
        }

        if ( '' === $subject ) {
            $subject = 'ShadowKrypt SMTP test email';
        }

        if ( '' === $message ) {
            $message = 'This is a test email from ShadowKrypt SMTP Setup Checker.';
        }

        $before_logs = get_option( 'scwp_smtp_failed_logs', array() );
        $before_id   = isset( $before_logs[0]['id'] ) ? $before_logs[0]['id'] : '';
        $sent        = wp_mail( $recipient, $subject, $message, array( 'Content-Type: text/plain; charset=UTF-8' ) );

        if ( ! $sent ) {
            $after_logs = get_option( 'scwp_smtp_failed_logs', array() );
            $after_id   = isset( $after_logs[0]['id'] ) ? $after_logs[0]['id'] : '';

            if ( $before_id === $after_id ) {
                $this->add_failed_log( 'WordPress could not send the test email.', $recipient, $subject );
            }
        }

        $last_test = array(
            'status'    => $sent ? 'success' : 'failed',
            'recipient' => $recipient,
            'subject'   => $subject,
            'time'      => current_time( 'mysql' ),
            'message'   => $sent ? 'Test email sent successfully.' : 'Test email failed. Check the failed email log.',
        );
        update_option( 'scwp_smtp_last_test', $last_test );

        $payload = array(
            'message'   => $last_test['message'],
            'html'      => $this->render_test_result( $last_test ),
            'logs_html' => $this->render_failed_logs( get_option( 'scwp_smtp_failed_logs', array() ) ),
        );

        if ( $sent ) {
            wp_send_json_success( $payload );
        }

        wp_send_json_error( $payload );
    }

    public function ajax_clear_failed_log() {
        check_ajax_referer( 'scwp_save_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized' );

        update_option( 'scwp_smtp_failed_logs', array() );

        wp_send_json_success( array(
            'message' => 'Failed email log cleared.',
            'html'    => $this->render_failed_logs( array() ),
        ) );
    }

    public function record_failed_email( $error ) {
        if ( ! $error instanceof WP_Error ) {
            return;
        }

        $data = $error->get_error_data();
        $mail_data = is_array( $data ) ? $data : array();

        if ( isset( $mail_data['mail_data'] ) && is_array( $mail_data['mail_data'] ) ) {
            $mail_data = $mail_data['mail_data'];
        }

        $to      = isset( $mail_data['to'] ) ? $this->format_recipients( $mail_data['to'] ) : 'Unknown recipient';
        $subject = isset( $mail_data['subject'] ) ? sanitize_text_field( $mail_data['subject'] ) : 'Unknown subject';

        $this->add_failed_log( $error->get_error_message(), $to, $subject );
    }

    private function get_diagnostics() {
        $detected_plugins = $this->get_detected_mail_plugins();
        $hook_count       = $this->count_filter_callbacks( 'phpmailer_init' );
        $from_email       = apply_filters( 'wp_mail_from', get_option( 'admin_email' ) );
        $from_name        = apply_filters( 'wp_mail_from_name', wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ) );
        $has_smtp_signal  = ! empty( $detected_plugins ) || $hook_count > 0;

        return array(
            'status_short'           => $has_smtp_signal ? 'Ready' : 'Basic',
            'status_label'           => $has_smtp_signal ? 'Detected' : 'Default',
            'status_class'           => $has_smtp_signal ? 'active' : 'update',
            'status_note'            => $has_smtp_signal ? 'SMTP-related setup was detected.' : 'No SMTP plugin or PHPMailer setup hook was detected.',
            'detected_plugins_label' => ! empty( $detected_plugins ) ? implode( ', ', $detected_plugins ) : 'No known SMTP plugin detected.',
            'plugin_badge'           => ! empty( $detected_plugins ) ? 'Found' : 'None',
            'plugin_badge_class'     => ! empty( $detected_plugins ) ? 'active' : 'inactive',
            'hook_count'             => $hook_count,
            'hook_note'              => $hook_count ? $hook_count . ' callback(s) attached to phpmailer_init.' : 'No phpmailer_init callbacks detected.',
            'hook_badge'             => $hook_count ? 'Hooked' : 'None',
            'hook_badge_class'       => $hook_count ? 'active' : 'inactive',
            'from_email'             => $from_email ? $from_email : 'Not set',
            'from_name'              => $from_name ? $from_name : 'Not set',
        );
    }

    private function get_detected_mail_plugins() {
        $known_plugins = array(
            'wp-mail-smtp/wp_mail_smtp.php'   => 'WP Mail SMTP',
            'post-smtp/postman-smtp.php'      => 'Post SMTP',
            'fluent-smtp/fluent-smtp.php'     => 'FluentSMTP',
            'easy-wp-smtp/easy-wp-smtp.php'   => 'Easy WP SMTP',
            'smtp-mailer/main.php'            => 'SMTP Mailer',
            'gmail-smtp/main.php'             => 'Gmail SMTP',
            'wp-smtp/wp-smtp.php'             => 'WP SMTP',
            'mail-bank/mail-bank.php'         => 'Mail Bank',
        );
        $active_plugins  = (array) get_option( 'active_plugins', array() );
        $network_plugins = is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) : array();
        $active_plugins  = array_merge( $active_plugins, $network_plugins );
        $detected        = array();

        foreach ( $known_plugins as $plugin_file => $plugin_name ) {
            if ( in_array( $plugin_file, $active_plugins, true ) ) {
                $detected[] = $plugin_name;
            }
        }

        return $detected;
    }

    private function count_filter_callbacks( $tag ) {
        global $wp_filter;

        if ( empty( $wp_filter[ $tag ] ) || ! isset( $wp_filter[ $tag ]->callbacks ) || ! is_array( $wp_filter[ $tag ]->callbacks ) ) {
            return 0;
        }

        $count = 0;
        foreach ( $wp_filter[ $tag ]->callbacks as $callbacks ) {
            $count += is_array( $callbacks ) ? count( $callbacks ) : 0;
        }

        return $count;
    }

    private function render_diagnostic_row( $label, $value, $badge, $badge_class ) {
        return sprintf(
            '<div class="scwp-security-row"><div><strong>%s</strong><span class="scwp-row-value">%s</span></div><span class="scwp-badge %s">%s</span></div>',
            esc_html( $label ),
            esc_html( $value ),
            esc_attr( $badge_class ),
            esc_html( $badge )
        );
    }

    private function render_test_result( $last_test ) {
        if ( empty( $last_test ) ) {
            return '<div class="scwp-empty-state">No test email has been sent yet.</div>';
        }

        $status = isset( $last_test['status'] ) ? $last_test['status'] : 'failed';
        $badge_class = 'success' === $status ? 'active' : 'update-blocked';
        $badge = 'success' === $status ? 'Sent' : 'Failed';

        $html  = '<div class="scwp-scan-summary">';
        $html .= '<div class="scwp-smtp-result-top"><strong>' . esc_html( isset( $last_test['message'] ) ? $last_test['message'] : 'Last test result' ) . '</strong><span class="scwp-badge ' . esc_attr( $badge_class ) . '">' . esc_html( $badge ) . '</span></div>';
        $html .= '<span>' . esc_html( isset( $last_test['time'] ) ? $last_test['time'] : '' ) . '</span>';
        $html .= '<p>Recipient: ' . esc_html( isset( $last_test['recipient'] ) ? $last_test['recipient'] : '' ) . '</p>';
        $html .= '<p>Subject: ' . esc_html( isset( $last_test['subject'] ) ? $last_test['subject'] : '' ) . '</p>';
        $html .= '</div>';

        return $html;
    }

    private function render_failed_logs( $logs ) {
        if ( empty( $logs ) ) {
            return '<div class="scwp-empty-state">No failed email logs yet.</div>';
        }

        $html = '';
        foreach ( array_slice( $logs, 0, $this->log_limit ) as $log ) {
            $html .= '<div class="scwp-security-row scwp-mail-log-row">';
            $html .= '<div>';
            $html .= '<strong>' . esc_html( isset( $log['subject'] ) ? $log['subject'] : 'Unknown subject' ) . '</strong>';
            $html .= '<span>To: ' . esc_html( isset( $log['recipient'] ) ? $log['recipient'] : 'Unknown recipient' ) . '</span>';
            $html .= '<span>' . esc_html( isset( $log['time'] ) ? $log['time'] : '' ) . '</span>';
            $html .= '<span class="scwp-mail-error">' . esc_html( isset( $log['error'] ) ? $log['error'] : 'Unknown error' ) . '</span>';
            $html .= '</div>';
            $html .= '<span class="scwp-badge update-blocked">Failed</span>';
            $html .= '</div>';
        }

        return $html;
    }

    private function get_last_test_label( $last_test ) {
        if ( empty( $last_test['status'] ) ) {
            return 'Never';
        }

        return 'success' === $last_test['status'] ? 'Sent' : 'Failed';
    }

    private function add_failed_log( $error, $recipient, $subject ) {
        $logs = get_option( 'scwp_smtp_failed_logs', array() );
        array_unshift( $logs, array(
            'id'        => wp_generate_uuid4(),
            'recipient' => sanitize_text_field( $recipient ),
            'subject'   => sanitize_text_field( $subject ),
            'error'     => sanitize_text_field( $error ),
            'time'      => current_time( 'mysql' ),
        ) );

        update_option( 'scwp_smtp_failed_logs', array_slice( $logs, 0, $this->log_limit ) );
    }

    private function format_recipients( $recipients ) {
        if ( is_array( $recipients ) ) {
            $recipients = implode( ', ', array_map( 'sanitize_text_field', $recipients ) );
        }

        return sanitize_text_field( (string) $recipients );
    }
}
