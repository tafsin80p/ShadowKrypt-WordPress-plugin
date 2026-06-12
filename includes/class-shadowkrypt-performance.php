<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ShadowKrypt_Performance {
    private static $instance = null;
    private $admin_hook = '';
    private $file_scan_limit = 7000;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_menu', array( $this, 'add_menu' ), 24 );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_action( 'wp_ajax_scwp_performance_scan_plugins', array( $this, 'ajax_scan_plugins' ) );
        add_action( 'wp_ajax_scwp_performance_site_health', array( $this, 'ajax_site_health' ) );
    }

    public static function activate() {
        if ( false === get_option( 'scwp_performance_last_scan' ) ) {
            update_option( 'scwp_performance_last_scan', array() );
        }

        if ( false === get_option( 'scwp_performance_site_health' ) ) {
            update_option( 'scwp_performance_site_health', array() );
        }
    }

    public static function deactivate( $cleanup = false ) {
        if ( ! $cleanup ) {
            return;
        }

        delete_option( 'scwp_performance_last_scan' );
        delete_option( 'scwp_performance_site_health' );
    }

    public function add_menu() {
        $this->admin_hook = add_submenu_page(
            'shadowkrypt-settings',
            'Performance',
            'Performance',
            'manage_options',
            'shadowkrypt-performance',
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

        $scan          = get_option( 'scwp_performance_last_scan', array() );
        $site_health   = get_option( 'scwp_performance_site_health', array() );
        $active_count  = $this->get_active_plugin_count();
        $heavy_count   = isset( $scan['heavy_count'] ) ? (int) $scan['heavy_count'] : 0;
        $performance_score = $this->get_performance_score_label( $scan );
        $health_score = $this->get_health_score_label( $site_health );
        $scan_time    = isset( $scan['time'] ) ? $scan['time'] : '';
        $health_time  = isset( $site_health['time'] ) ? $site_health['time'] : '';
        ?>
        <div class="scwp-wrap scwp-performance-page">
            <div class="scwp-header scwp-performance-header">
                <div class="scwp-logo">
                    <svg width="32" height="32" viewBox="0 0 32 32" fill="none"><path d="M5 23a12 12 0 1 1 22 0" stroke="url(#g1)" stroke-width="2" stroke-linecap="round"/><path d="M16 22l6-10" stroke="#059669" stroke-width="2" stroke-linecap="round"/><circle cx="16" cy="23" r="2" fill="#7c3aed"/><defs><linearGradient id="g1" x1="0" y1="0" x2="32" y2="32"><stop stop-color="#059669"/><stop offset="1" stop-color="#7c3aed"/></linearGradient></defs></svg>
                    <h1>Performance</h1>
                </div>
                <p class="scwp-tagline">Monitor plugin load, detect heavy packages, and review WordPress Site Health in one organised workspace.</p>
            </div>

            <div class="scwp-toast" id="scwp-toast"></div>

            <div class="scwp-performance-overview">
                <div class="scwp-perf-metric-card">
                    <span class="scwp-perf-metric-icon" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
                    </span>
                    <div class="scwp-perf-metric-copy">
                        <span class="scwp-perf-metric-value" id="scwp-active-plugin-count"><?php echo esc_html( $active_count ); ?></span>
                        <span class="scwp-perf-metric-label">Active Plugins</span>
                    </div>
                </div>
                <div class="scwp-perf-metric-card is-highlight">
                    <span class="scwp-perf-metric-icon" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/></svg>
                    </span>
                    <div class="scwp-perf-metric-copy">
                        <span class="scwp-perf-metric-value" id="scwp-performance-score"><?php echo esc_html( $performance_score ); ?></span>
                        <span class="scwp-perf-metric-label">Performance Score</span>
                    </div>
                </div>
                <div class="scwp-perf-metric-card">
                    <span class="scwp-perf-metric-icon" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2v4M12 18v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M2 12h4M18 12h4M4.93 19.07l2.83-2.83M16.24 7.76l2.83-2.83"/></svg>
                    </span>
                    <div class="scwp-perf-metric-copy">
                        <span class="scwp-perf-metric-value" id="scwp-heavy-plugin-count"><?php echo esc_html( $heavy_count ); ?></span>
                        <span class="scwp-perf-metric-label">Heavy Plugins</span>
                    </div>
                </div>
                <div class="scwp-perf-metric-card">
                    <span class="scwp-perf-metric-icon" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>
                    </span>
                    <div class="scwp-perf-metric-copy">
                        <span class="scwp-perf-metric-value" id="scwp-site-health-score"><?php echo esc_html( $health_score ); ?></span>
                        <span class="scwp-perf-metric-label">Health Score</span>
                    </div>
                </div>
            </div>

            <div class="scwp-performance-layout">
                <section class="scwp-performance-section">
                    <div class="scwp-performance-section-head">
                        <div class="scwp-performance-section-intro">
                            <h2>Plugin Performance Scanner</h2>
                            <p>Analyse package size, file count, callbacks, and load signals for every installed plugin.</p>
                            <?php if ( $scan_time ) : ?>
                                <span class="scwp-performance-section-meta">Last scan: <?php echo esc_html( $scan_time ); ?></span>
                            <?php endif; ?>
                        </div>
                        <button class="scwp-save-btn" id="scwp-scan-performance" type="button">Scan Plugins</button>
                    </div>
                    <div class="scwp-performance-section-body">
                        <div class="scwp-performance-results" id="scwp-performance-scan-results">
                            <?php echo $this->render_scan_summary( $scan ); ?>
                        </div>
                    </div>
                </section>

                <section class="scwp-performance-section">
                    <div class="scwp-performance-section-head">
                        <div class="scwp-performance-section-intro">
                            <h2>Heavy Plugin Detector</h2>
                            <p>Plugins flagged for large size, high callback usage, or elevated performance risk.</p>
                        </div>
                    </div>
                    <div class="scwp-performance-section-body">
                        <div class="scwp-performance-list" id="scwp-heavy-plugin-list">
                            <?php echo $this->render_heavy_plugins( $scan ); ?>
                        </div>
                    </div>
                </section>
            </div>

            <section class="scwp-performance-section scwp-performance-section--wide">
                <div class="scwp-performance-section-head">
                    <div class="scwp-performance-section-intro">
                        <h2>Site Health Checks</h2>
                        <p>Review good, recommended, and critical WordPress Site Health results without leaving ShadowKrypt.</p>
                        <?php if ( $health_time ) : ?>
                            <span class="scwp-performance-section-meta">Last check: <?php echo esc_html( $health_time ); ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="scwp-performance-section-actions">
                        <button class="scwp-save-btn" id="scwp-refresh-site-health" type="button">Check Site Health</button>
                        <a class="scwp-secondary-link scwp-button-link" href="<?php echo esc_url( admin_url( 'site-health.php' ) ); ?>">Open WP Site Health</a>
                    </div>
                </div>
                <div class="scwp-performance-section-body">
                    <div class="scwp-site-health-results" id="scwp-site-health-results">
                        <?php echo $this->render_site_health( $site_health ); ?>
                    </div>
                </div>
            </section>
        </div>
        <?php
    }

    public function ajax_scan_plugins() {
        check_ajax_referer( 'scwp_save_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized' );

        $scan = $this->scan_plugins();
        update_option( 'scwp_performance_last_scan', $scan );

        wp_send_json_success( array(
            'message'    => 'Plugin performance scan completed.',
            'summary'    => $this->render_scan_summary( $scan ),
            'heavy_html' => $this->render_heavy_plugins( $scan ),
            'stats'      => array(
                'active_count'      => (int) $scan['active_count'],
                'heavy_count'       => (int) $scan['heavy_count'],
                'performance_score' => $this->get_performance_score_label( $scan ),
            ),
        ) );
    }

    public function ajax_site_health() {
        check_ajax_referer( 'scwp_save_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized' );

        $site_health = $this->run_site_health_checks();
        update_option( 'scwp_performance_site_health', $site_health );

        wp_send_json_success( array(
            'message' => 'Site Health checks completed.',
            'html'    => $this->render_site_health( $site_health ),
            'stats'   => array(
                'health_score' => $this->get_health_score_label( $site_health ),
            ),
        ) );
    }

    private function scan_plugins() {
        $this->load_plugin_functions();

        $started        = microtime( true );
        $plugins        = get_plugins();
        $active_plugins = $this->get_active_plugin_files();
        $hook_counts    = $this->count_plugin_hooks( $plugins );
        $rows           = array();
        $total_size     = 0;

        foreach ( $plugins as $plugin_file => $data ) {
            $main_file = WP_PLUGIN_DIR . '/' . $plugin_file;
            $root      = $this->get_plugin_root_path( $plugin_file );
            $package   = $this->inspect_path( $root );
            $main_size = is_readable( $main_file ) ? (int) filesize( $main_file ) : 0;
            $is_active = in_array( $plugin_file, $active_plugins, true );
            $hooks     = isset( $hook_counts[ $plugin_file ] ) ? (int) $hook_counts[ $plugin_file ] : 0;
            $score     = $this->calculate_plugin_score( $is_active, $package['size'], $package['files'], $main_size, $hooks );
            $status    = $this->get_plugin_weight_status( $score );
            $reasons   = $this->get_plugin_weight_reasons( $is_active, $package['size'], $package['files'], $main_size, $hooks );

            $total_size += $package['size'];

            $rows[] = array(
                'name'          => isset( $data['Name'] ) && $data['Name'] ? $data['Name'] : $plugin_file,
                'file'          => $plugin_file,
                'version'       => isset( $data['Version'] ) ? $data['Version'] : '',
                'active'        => $is_active,
                'size'          => $package['size'],
                'size_mb'       => $this->format_mb( $package['size'] ),
                'files'         => $package['files'],
                'main_size'     => $main_size,
                'main_size_mb'  => $this->format_mb( $main_size ),
                'hooks'         => $hooks,
                'score'         => $score,
                'status'        => $status,
                'reasons'       => $reasons,
                'limit_reached' => $package['limit_reached'],
            );
        }

        usort( $rows, array( $this, 'sort_plugins_by_score' ) );

        $heavy = array_values( array_filter( $rows, array( $this, 'is_heavy_plugin_row' ) ) );

        return array(
            'time'          => current_time( 'mysql' ),
            'duration'      => round( microtime( true ) - $started, 2 ),
            'plugin_count'  => count( $rows ),
            'active_count'  => count( array_filter( $rows, array( $this, 'is_active_plugin_row' ) ) ),
            'heavy_count'   => count( $heavy ),
            'performance_score' => $this->calculate_site_performance_score( $rows, count( $heavy ) ),
            'total_size'    => $total_size,
            'total_size_mb' => $this->format_mb( $total_size ),
            'plugins'       => $rows,
            'heavy'         => $heavy,
        );
    }

    private function run_site_health_checks() {
        if ( ! class_exists( 'WP_Site_Health' ) && defined( 'ABSPATH' ) && file_exists( ABSPATH . 'wp-admin/includes/class-wp-site-health.php' ) ) {
            require_once ABSPATH . 'wp-admin/includes/class-wp-site-health.php';
        }

        if ( ! class_exists( 'WP_Site_Health' ) ) {
            return array(
                'time'         => current_time( 'mysql' ),
                'counts'       => array( 'good' => 0, 'recommended' => 0, 'critical' => 1 ),
                'health_score' => 20,
                'results'      => array(
                    array(
                        'label'       => 'Site Health unavailable',
                        'status'      => 'critical',
                        'badge'       => 'Site Health',
                        'description' => 'WordPress Site Health class could not be loaded.',
                        'group'       => 'system',
                    ),
                ),
            );
        }

        $site_health = WP_Site_Health::get_instance();
        $tests       = WP_Site_Health::get_tests();
        $results     = array();

        foreach ( array( 'direct', 'async' ) as $group ) {
            if ( empty( $tests[ $group ] ) || ! is_array( $tests[ $group ] ) ) {
                continue;
            }

            foreach ( $tests[ $group ] as $key => $test ) {
                $callback = $this->get_site_health_callback( $site_health, $group, $key, $test );
                $label    = isset( $test['label'] ) ? $test['label'] : $key;

                if ( ! $callback ) {
                    $results[] = $this->normalize_site_health_result(
                        array(
                            'label'       => $label,
                            'status'      => 'recommended',
                            'badge'       => array( 'label' => 'Site Health' ),
                            'description' => 'This check is available from the native WordPress Site Health screen.',
                        ),
                        $label,
                        $group
                    );
                    continue;
                }

                $results[] = $this->run_site_health_callback( $callback, $label, $group );
            }
        }

        $counts = array( 'good' => 0, 'recommended' => 0, 'critical' => 0 );
        foreach ( $results as $result ) {
            $status = isset( $result['status'] ) ? $result['status'] : 'recommended';
            if ( ! isset( $counts[ $status ] ) ) {
                $status = 'recommended';
            }
            $counts[ $status ]++;
        }

        return array(
            'time'         => current_time( 'mysql' ),
            'counts'       => $counts,
            'health_score' => $this->calculate_health_score( $counts ),
            'results'      => $results,
        );
    }

    private function get_site_health_callback( $site_health, $group, $key, $test ) {
        if ( 'direct' === $group ) {
            if ( isset( $test['test'] ) && is_string( $test['test'] ) ) {
                $method = 'get_test_' . $test['test'];
                return is_callable( array( $site_health, $method ) ) ? array( $site_health, $method ) : false;
            }

            return ( isset( $test['test'] ) && is_callable( $test['test'] ) ) ? $test['test'] : false;
        }

        if ( isset( $test['async_direct_test'] ) && is_callable( $test['async_direct_test'] ) ) {
            return $test['async_direct_test'];
        }

        $method = 'get_test_' . str_replace( '-', '_', $key );
        return is_callable( array( $site_health, $method ) ) ? array( $site_health, $method ) : false;
    }

    private function run_site_health_callback( $callback, $fallback_label, $group ) {
        try {
            $result = call_user_func( $callback );
            if ( ! is_array( $result ) ) {
                $result = array(
                    'label'       => $fallback_label,
                    'status'      => 'recommended',
                    'badge'       => array( 'label' => 'Site Health' ),
                    'description' => 'This check returned no readable result.',
                );
            }
        } catch ( Throwable $e ) {
            $result = array(
                'label'       => $fallback_label,
                'status'      => 'critical',
                'badge'       => array( 'label' => 'Site Health' ),
                'description' => $e->getMessage(),
            );
        }

        $result = apply_filters( 'site_status_test_result', $result );

        return $this->normalize_site_health_result( $result, $fallback_label, $group );
    }

    private function normalize_site_health_result( $result, $fallback_label, $group ) {
        $status = isset( $result['status'] ) ? sanitize_key( $result['status'] ) : 'recommended';
        if ( ! in_array( $status, array( 'good', 'recommended', 'critical' ), true ) ) {
            $status = 'recommended';
        }

        $badge = 'Site Health';
        if ( isset( $result['badge']['label'] ) ) {
            $badge = $result['badge']['label'];
        } elseif ( isset( $result['badge'] ) && is_string( $result['badge'] ) ) {
            $badge = $result['badge'];
        }

        return array(
            'label'       => wp_strip_all_tags( isset( $result['label'] ) ? $result['label'] : $fallback_label ),
            'status'      => $status,
            'badge'       => wp_strip_all_tags( $badge ),
            'description' => wp_trim_words( wp_strip_all_tags( isset( $result['description'] ) ? $result['description'] : '' ), 28 ),
            'group'       => $group,
        );
    }

    private function render_scan_summary( $scan ) {
        if ( empty( $scan ) ) {
            return '<div class="scwp-empty-state">No plugin performance scan has run yet. Click <strong>Scan Plugins</strong> to analyse your installed plugins.</div>';
        }

        $html  = '<div class="scwp-performance-chip-grid">';
        $html .= $this->render_performance_chip( $this->get_performance_score_label( $scan ), 'Performance score' );
        $html .= $this->render_performance_chip( (int) $scan['plugin_count'], 'Total plugins' );
        $html .= $this->render_performance_chip( (int) $scan['active_count'], 'Active plugins' );
        $html .= $this->render_performance_chip( (int) $scan['heavy_count'], 'Heavy plugins' );
        $html .= $this->render_performance_chip( isset( $scan['total_size_mb'] ) ? $scan['total_size_mb'] . ' MB' : '0 MB', 'Total package size' );
        $html .= $this->render_performance_chip( isset( $scan['duration'] ) ? $scan['duration'] . 's' : '0s', 'Scan duration' );
        $html .= '</div>';

        if ( empty( $scan['plugins'] ) ) {
            return $html;
        }

        $html .= '<div class="scwp-performance-list-head">';
        $html .= '<span>Plugin</span>';
        $html .= '<span>Status</span>';
        $html .= '<span>Load signals</span>';
        $html .= '<span>Risk</span>';
        $html .= '</div>';
        $html .= '<div class="scwp-performance-table">';
        foreach ( array_slice( $scan['plugins'], 0, 10 ) as $plugin ) {
            $html .= $this->render_plugin_row( $plugin );
        }
        $html .= '</div>';
        $html .= '<p class="scwp-performance-list-note">Showing top 10 highest-risk plugins from the latest scan.</p>';

        return $html;
    }

    private function render_performance_chip( $value, $label ) {
        return '<div class="scwp-performance-chip"><strong>' . esc_html( $value ) . '</strong><span>' . esc_html( $label ) . '</span></div>';
    }

    private function render_heavy_plugins( $scan ) {
        if ( empty( $scan ) ) {
            return '<div class="scwp-empty-state">Run a plugin performance scan to populate the heavy plugin detector.</div>';
        }

        if ( empty( $scan['heavy'] ) ) {
            return '<div class="scwp-empty-state scwp-empty-state--success">No heavy plugins detected. Your active plugin stack looks lean.</div>';
        }

        $html  = '<div class="scwp-performance-list-head scwp-performance-list-head--compact">';
        $html .= '<span>Plugin</span>';
        $html .= '<span>Signals</span>';
        $html .= '<span>Risk</span>';
        $html .= '</div>';
        $html .= '<div class="scwp-performance-table">';
        foreach ( array_slice( $scan['heavy'], 0, 12 ) as $plugin ) {
            $html .= $this->render_plugin_row( $plugin, true );
        }
        $html .= '</div>';

        return $html;
    }

    private function render_plugin_row( $plugin, $compact = false ) {
        $badge_class = $this->get_plugin_badge_class( isset( $plugin['score'] ) ? (int) $plugin['score'] : 0 );
        $status      = isset( $plugin['status'] ) ? $plugin['status'] : 'Light';
        $reasons     = ! empty( $plugin['reasons'] ) && is_array( $plugin['reasons'] ) ? implode( ', ', $plugin['reasons'] ) : 'No load signal flagged';
        $state_label = ! empty( $plugin['active'] ) ? 'Active' : 'Inactive';

        $html  = '<div class="scwp-performance-row' . ( $compact ? ' is-compact' : '' ) . '">';
        $html .= '<div class="scwp-performance-row-main">';
        $html .= '<strong>' . esc_html( isset( $plugin['name'] ) ? $plugin['name'] : 'Unknown plugin' ) . '</strong>';
        $html .= '</div>';

        if ( $compact ) {
            $html .= '<div class="scwp-performance-row-reason">' . esc_html( $reasons ) . '</div>';
        } else {
            $html .= '<div class="scwp-performance-row-state">' . esc_html( $state_label ) . '</div>';
            $html .= '<div class="scwp-performance-row-signals">';
            $html .= '<div class="scwp-performance-row-meta">';
            $html .= '<span>' . esc_html( isset( $plugin['size_mb'] ) ? $plugin['size_mb'] : '0' ) . ' MB</span>';
            $html .= '<span>' . esc_html( isset( $plugin['files'] ) ? (int) $plugin['files'] : 0 ) . ' files</span>';
            $html .= '<span>' . esc_html( isset( $plugin['hooks'] ) ? (int) $plugin['hooks'] : 0 ) . ' callbacks</span>';
            $html .= '</div>';
            $html .= '<div class="scwp-performance-row-reason">' . esc_html( $reasons ) . '</div>';
            $html .= '</div>';
        }

        $html .= '<span class="scwp-badge ' . esc_attr( $badge_class ) . '">' . esc_html( $status ) . ' ' . esc_html( isset( $plugin['score'] ) ? (int) $plugin['score'] : 0 ) . '</span>';
        $html .= '</div>';

        return $html;
    }

    private function render_site_health( $site_health ) {
        if ( empty( $site_health ) ) {
            return '<div class="scwp-empty-state">No Site Health check has run yet. Click <strong>Check Site Health</strong> to review your site status.</div>';
        }

        $counts = isset( $site_health['counts'] ) && is_array( $site_health['counts'] ) ? $site_health['counts'] : array();
        $good = isset( $counts['good'] ) ? (int) $counts['good'] : 0;
        $recommended = isset( $counts['recommended'] ) ? (int) $counts['recommended'] : 0;
        $critical = isset( $counts['critical'] ) ? (int) $counts['critical'] : 0;

        $html  = '<div class="scwp-performance-chip-grid scwp-performance-chip-grid--health">';
        $html .= $this->render_performance_chip( $this->get_health_score_label( $site_health ), 'Health score' );
        $html .= $this->render_performance_chip( $good, 'Good checks' );
        $html .= $this->render_performance_chip( $recommended, 'Recommended' );
        $html .= $this->render_performance_chip( $critical, 'Critical' );
        $html .= '</div>';

        if ( empty( $site_health['results'] ) ) {
            return $html;
        }

        $html .= '<div class="scwp-performance-list-head scwp-performance-list-head--health">';
        $html .= '<span>Check</span>';
        $html .= '<span>Category</span>';
        $html .= '<span>Details</span>';
        $html .= '<span>Status</span>';
        $html .= '</div>';
        $html .= '<div class="scwp-site-health-list">';
        foreach ( $site_health['results'] as $result ) {
            $status = isset( $result['status'] ) ? $result['status'] : 'recommended';
            $html .= '<div class="scwp-performance-row scwp-site-health-row">';
            $html .= '<div class="scwp-performance-row-main">';
            $html .= '<strong>' . esc_html( isset( $result['label'] ) ? $result['label'] : 'Site Health check' ) . '</strong>';
            $html .= '</div>';
            $html .= '<div class="scwp-performance-row-meta scwp-performance-row-meta--single">';
            $html .= '<span>' . esc_html( isset( $result['badge'] ) ? $result['badge'] : 'Site Health' ) . ' · ' . esc_html( isset( $result['group'] ) ? ucfirst( $result['group'] ) : 'Direct' ) . '</span>';
            $html .= '</div>';
            $html .= '<div class="scwp-performance-row-reason">' . esc_html( ! empty( $result['description'] ) ? $result['description'] : 'No additional details provided.' ) . '</div>';
            $html .= '<span class="scwp-badge ' . esc_attr( $this->get_site_health_badge_class( $status ) ) . '">' . esc_html( $this->get_site_health_status_text( $status ) ) . '</span>';
            $html .= '</div>';
        }
        $html .= '</div>';

        return $html;
    }

    private function load_plugin_functions() {
        if ( ! function_exists( 'get_plugins' ) && defined( 'ABSPATH' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
    }

    private function get_active_plugin_files() {
        $active = (array) get_option( 'active_plugins', array() );
        if ( is_multisite() ) {
            $active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
        }

        return array_values( array_unique( $active ) );
    }

    private function get_active_plugin_count() {
        return count( $this->get_active_plugin_files() );
    }

    private function get_plugin_root_path( $plugin_file ) {
        $directory = dirname( $plugin_file );
        if ( '.' === $directory ) {
            return WP_PLUGIN_DIR . '/' . $plugin_file;
        }

        return WP_PLUGIN_DIR . '/' . $directory;
    }

    private function inspect_path( $path ) {
        $result = array(
            'files'         => 0,
            'size'          => 0,
            'limit_reached' => false,
        );

        if ( is_file( $path ) ) {
            $result['files'] = 1;
            $result['size']  = is_readable( $path ) ? (int) filesize( $path ) : 0;
            return $result;
        }

        if ( ! is_dir( $path ) || ! is_readable( $path ) ) {
            return $result;
        }

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator( $path, RecursiveDirectoryIterator::SKIP_DOTS )
            );

            foreach ( $iterator as $file ) {
                if ( $result['files'] >= $this->file_scan_limit ) {
                    $result['limit_reached'] = true;
                    break;
                }

                if ( ! $file->isFile() ) {
                    continue;
                }

                $result['files']++;
                if ( $file->isReadable() ) {
                    $result['size'] += (int) $file->getSize();
                }
            }
        } catch ( Exception $e ) {
            $result['limit_reached'] = true;
        }

        return $result;
    }

    private function count_plugin_hooks( $plugins ) {
        global $wp_filter;

        $counts = array();
        $roots  = array();

        foreach ( $plugins as $plugin_file => $data ) {
            $counts[ $plugin_file ] = 0;
            $path = realpath( $this->get_plugin_root_path( $plugin_file ) );
            if ( $path ) {
                $roots[ $plugin_file ] = $path;
            }
        }

        if ( empty( $wp_filter ) || ! is_array( $wp_filter ) ) {
            return $counts;
        }

        foreach ( $wp_filter as $hook ) {
            if ( empty( $hook->callbacks ) || ! is_array( $hook->callbacks ) ) {
                continue;
            }

            foreach ( $hook->callbacks as $callbacks ) {
                foreach ( $callbacks as $callback ) {
                    $file = $this->get_callback_file( isset( $callback['function'] ) ? $callback['function'] : null );
                    if ( ! $file ) {
                        continue;
                    }

                    foreach ( $roots as $plugin_file => $root ) {
                        if ( $this->path_belongs_to_plugin( $file, $root ) ) {
                            $counts[ $plugin_file ]++;
                            break;
                        }
                    }
                }
            }
        }

        return $counts;
    }

    private function get_callback_file( $callback ) {
        try {
            if ( $callback instanceof Closure ) {
                $reflection = new ReflectionFunction( $callback );
                return $reflection->getFileName();
            }

            if ( is_string( $callback ) && function_exists( $callback ) ) {
                $reflection = new ReflectionFunction( $callback );
                return $reflection->getFileName();
            }

            if ( is_array( $callback ) && isset( $callback[0], $callback[1] ) ) {
                $reflection = new ReflectionMethod( $callback[0], $callback[1] );
                return $reflection->getFileName();
            }

            if ( is_object( $callback ) && method_exists( $callback, '__invoke' ) ) {
                $reflection = new ReflectionMethod( $callback, '__invoke' );
                return $reflection->getFileName();
            }
        } catch ( Exception $e ) {
            return '';
        }

        return '';
    }

    private function path_belongs_to_plugin( $file, $root ) {
        $real_file = realpath( $file );
        if ( ! $real_file ) {
            return false;
        }

        if ( is_file( $root ) ) {
            return $real_file === $root;
        }

        return 0 === strpos( $real_file, trailingslashit( $root ) );
    }

    private function calculate_plugin_score( $active, $size, $files, $main_size, $hooks ) {
        $size_mb = $size / 1048576;
        $main_mb = $main_size / 1048576;
        $score = $active ? 10 : 0;

        if ( $size_mb >= 50 ) {
            $score += 35;
        } elseif ( $size_mb >= 20 ) {
            $score += 25;
        } elseif ( $size_mb >= 10 ) {
            $score += 15;
        } elseif ( $size_mb >= 5 ) {
            $score += 8;
        }

        if ( $files >= 1500 ) {
            $score += 25;
        } elseif ( $files >= 750 ) {
            $score += 15;
        } elseif ( $files >= 300 ) {
            $score += 8;
        }

        if ( $main_mb >= 1 ) {
            $score += 10;
        } elseif ( $main_mb >= 0.5 ) {
            $score += 5;
        }

        if ( $hooks >= 150 ) {
            $score += 25;
        } elseif ( $hooks >= 75 ) {
            $score += 15;
        } elseif ( $hooks >= 30 ) {
            $score += 8;
        }

        if ( ! $active && $score > 60 ) {
            $score -= 15;
        }

        return min( 100, max( 0, $score ) );
    }

    private function get_plugin_weight_reasons( $active, $size, $files, $main_size, $hooks ) {
        $reasons = array();
        $size_mb = $size / 1048576;
        $main_mb = $main_size / 1048576;

        if ( $active ) {
            $reasons[] = 'active';
        }
        if ( $size_mb >= 10 ) {
            $reasons[] = 'large package';
        }
        if ( $files >= 500 ) {
            $reasons[] = 'many files';
        }
        if ( $main_mb >= 0.5 ) {
            $reasons[] = 'large main file';
        }
        if ( $hooks >= 50 ) {
            $reasons[] = 'many callbacks';
        }

        return $reasons;
    }

    private function get_plugin_weight_status( $score ) {
        if ( $score >= 70 ) {
            return 'Heavy';
        }

        if ( $score >= 40 ) {
            return 'Medium';
        }

        return 'Light';
    }

    private function is_heavy_plugin_row( $row ) {
        if ( ! is_array( $row ) ) {
            return false;
        }

        $score = isset( $row['score'] ) ? (int) $row['score'] : 0;
        $size = isset( $row['size'] ) ? (int) $row['size'] : 0;
        $files = isset( $row['files'] ) ? (int) $row['files'] : 0;
        $hooks = isset( $row['hooks'] ) ? (int) $row['hooks'] : 0;

        return $score >= 60 || $size >= 20971520 || $files >= 1000 || $hooks >= 100;
    }

    private function is_active_plugin_row( $row ) {
        return ! empty( $row['active'] );
    }

    private function sort_plugins_by_score( $a, $b ) {
        $score_a = isset( $a['score'] ) ? (int) $a['score'] : 0;
        $score_b = isset( $b['score'] ) ? (int) $b['score'] : 0;

        if ( $score_a === $score_b ) {
            $size_a = isset( $a['size'] ) ? (int) $a['size'] : 0;
            $size_b = isset( $b['size'] ) ? (int) $b['size'] : 0;
            return $size_b - $size_a;
        }

        return $score_b - $score_a;
    }

    private function get_plugin_badge_class( $score ) {
        if ( $score >= 70 ) {
            return 'update-blocked';
        }

        if ( $score >= 40 ) {
            return 'update';
        }

        return 'active';
    }

    private function get_site_health_badge_class( $status ) {
        if ( 'critical' === $status ) {
            return 'update-blocked';
        }

        if ( 'recommended' === $status ) {
            return 'update';
        }

        return 'active';
    }

    private function get_site_health_status_text( $status ) {
        if ( 'critical' === $status ) {
            return 'Critical';
        }

        if ( 'recommended' === $status ) {
            return 'Recommended';
        }

        return 'Good';
    }

    private function calculate_site_performance_score( $plugins, $heavy_count ) {
        if ( empty( $plugins ) || ! is_array( $plugins ) ) {
            return 100;
        }

        $active_scores = array();
        foreach ( $plugins as $plugin ) {
            if ( ! empty( $plugin['active'] ) ) {
                $active_scores[] = isset( $plugin['score'] ) ? (int) $plugin['score'] : 0;
            }
        }

        $active_count = count( $active_scores );
        $average_active_score = $active_count ? array_sum( $active_scores ) / $active_count : 0;
        $plugin_count_penalty = max( 0, $active_count - 15 ) * 2;
        $heavy_penalty = max( 0, (int) $heavy_count ) * 7;
        $risk = ( $average_active_score * 0.55 ) + $plugin_count_penalty + $heavy_penalty;

        return max( 0, min( 100, (int) round( 100 - $risk ) ) );
    }

    private function calculate_health_score( $counts ) {
        if ( empty( $counts ) || ! is_array( $counts ) ) {
            return 0;
        }

        $good = isset( $counts['good'] ) ? (int) $counts['good'] : 0;
        $recommended = isset( $counts['recommended'] ) ? (int) $counts['recommended'] : 0;
        $critical = isset( $counts['critical'] ) ? (int) $counts['critical'] : 0;
        $total = $good + $recommended + $critical;

        if ( $total <= 0 ) {
            return 0;
        }

        return max( 0, min( 100, (int) round( ( ( $good * 100 ) + ( $recommended * 65 ) + ( $critical * 20 ) ) / $total ) ) );
    }

    private function get_performance_score_label( $scan ) {
        if ( empty( $scan ) || ! is_array( $scan ) ) {
            return 'Run';
        }

        if ( ! isset( $scan['performance_score'] ) && ! empty( $scan['plugins'] ) ) {
            $heavy_count = isset( $scan['heavy_count'] ) ? (int) $scan['heavy_count'] : 0;
            $scan['performance_score'] = $this->calculate_site_performance_score( $scan['plugins'], $heavy_count );
        }

        if ( ! isset( $scan['performance_score'] ) ) {
            return 'Run';
        }

        return (int) $scan['performance_score'] . '%';
    }

    private function get_health_score_label( $site_health ) {
        if ( empty( $site_health ) || ! is_array( $site_health ) ) {
            return 'Run';
        }

        if ( ! isset( $site_health['health_score'] ) && ! empty( $site_health['counts'] ) ) {
            $site_health['health_score'] = $this->calculate_health_score( $site_health['counts'] );
        }

        if ( ! isset( $site_health['health_score'] ) ) {
            return 'Run';
        }

        return (int) $site_health['health_score'] . '%';
    }

    private function get_site_health_status_label( $site_health ) {
        if ( empty( $site_health['counts'] ) || ! is_array( $site_health['counts'] ) ) {
            return 'Run';
        }

        $critical = isset( $site_health['counts']['critical'] ) ? (int) $site_health['counts']['critical'] : 0;
        $recommended = isset( $site_health['counts']['recommended'] ) ? (int) $site_health['counts']['recommended'] : 0;

        if ( $critical > 0 ) {
            return 'Critical';
        }

        if ( $recommended > 0 ) {
            return 'Review';
        }

        return 'Good';
    }

    private function format_mb( $bytes ) {
        return number_format_i18n( $bytes / 1048576, 1 );
    }
}
