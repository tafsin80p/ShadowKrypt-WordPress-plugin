<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ShadowKrypt_Downloader {
    private static $instance = null;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_filter( 'plugin_action_links', array( $this, 'add_plugin_download_link' ), 10, 4 );
        add_filter( 'network_admin_plugin_action_links', array( $this, 'add_plugin_download_link' ), 10, 4 );
        add_filter( 'wp_prepare_themes_for_js', array( $this, 'add_theme_download_links' ), 20 );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_native_assets' ) );
        add_action( 'admin_post_scwp_download_package', array( $this, 'download_package' ) );
    }

    public function add_plugin_download_link( $actions, $plugin_file, $plugin_data, $context ) {
        if ( ! $this->can_download_plugins() ) {
            return $actions;
        }

        $plugins = get_plugins();
        if ( ! isset( $plugins[ $plugin_file ] ) ) {
            return $actions;
        }

        $plugin_name = isset( $plugin_data['Name'] ) ? $plugin_data['Name'] : $plugin_file;
        $actions['scwp_download'] = sprintf(
            '<a class="scwp-download-plugin" href="%s" aria-label="%s">%s</a>',
            esc_url( $this->get_download_url( 'plugin', $plugin_file ) ),
            esc_attr( sprintf( 'Download %s', wp_strip_all_tags( $plugin_name ) ) ),
            esc_html__( 'Download', 'shadowkrypt' )
        );

        return $actions;
    }

    public function add_theme_download_links( $themes ) {
        if ( ! $this->can_download_themes() ) {
            return $themes;
        }

        foreach ( $themes as $key => $theme ) {
            if ( empty( $theme['id'] ) ) {
                continue;
            }

            if ( ! isset( $themes[ $key ]['actions'] ) || ! is_array( $themes[ $key ]['actions'] ) ) {
                $themes[ $key ]['actions'] = array();
            }

            $themes[ $key ]['actions']['download'] = $this->get_download_url( 'theme', $theme['id'] );
        }

        return $themes;
    }

    public function enqueue_native_assets( $hook ) {
        $screen    = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        $screen_id = $screen ? $screen->id : '';
        $is_plugin_screen = in_array( $hook, array( 'plugins.php', 'plugins-network' ), true ) || in_array( $screen_id, array( 'plugins', 'plugins-network' ), true );
        $is_theme_screen  = ( 'themes.php' === $hook || 'themes' === $screen_id );

        if ( ! $is_plugin_screen && ! $is_theme_screen ) {
            return;
        }

        wp_enqueue_style( 'scwp-native-downloads', SCWP_PLUGIN_URL . 'assets/css/native-downloads.css', array(), SCWP_VERSION );

        if ( $is_theme_screen ) {
            wp_enqueue_script( 'scwp-native-downloads', SCWP_PLUGIN_URL . 'assets/js/native-downloads.js', array( 'jquery' ), SCWP_VERSION, true );
        }
    }

    public function download_package() {
        if ( empty( $_GET['type'] ) || empty( $_GET['item'] ) ) {
            wp_die( esc_html__( 'Invalid download request.', 'shadowkrypt' ) );
        }

        $type = sanitize_key( wp_unslash( $_GET['type'] ) );
        $item = sanitize_text_field( wp_unslash( $_GET['item'] ) );

        check_admin_referer( $this->get_nonce_action( $type, $item ) );

        if ( ! class_exists( 'ZipArchive' ) ) {
            wp_die( esc_html__( 'The PHP Zip extension is required to download packages.', 'shadowkrypt' ) );
        }

        if ( 'plugin' === $type ) {
            $package = $this->get_plugin_package( $item );
        } elseif ( 'theme' === $type ) {
            $package = $this->get_theme_package( $item );
        } else {
            wp_die( esc_html__( 'Invalid package type.', 'shadowkrypt' ) );
        }

        if ( is_wp_error( $package ) ) {
            wp_die( esc_html( $package->get_error_message() ) );
        }

        $zip_path = $this->create_zip( $package['path'], $package['root_name'] );
        if ( is_wp_error( $zip_path ) ) {
            wp_die( esc_html( $zip_path->get_error_message() ) );
        }

        $filename = sanitize_file_name( $package['root_name'] . '.zip' );

        while ( ob_get_level() ) {
            ob_end_clean();
        }

        nocache_headers();
        header( 'Content-Type: application/zip' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        header( 'Content-Length: ' . filesize( $zip_path ) );
        header( 'X-Content-Type-Options: nosniff' );

        readfile( $zip_path );
        wp_delete_file( $zip_path );
        exit;
    }

    private function get_download_url( $type, $item ) {
        return wp_nonce_url(
            add_query_arg(
                array(
                    'action' => 'scwp_download_package',
                    'type'   => $type,
                    'item'   => $item,
                ),
                self_admin_url( 'admin-post.php' )
            ),
            $this->get_nonce_action( $type, $item )
        );
    }

    private function get_nonce_action( $type, $item ) {
        return 'scwp_download_' . $type . '_' . $item;
    }

    private function can_download_plugins() {
        return current_user_can( 'install_plugins' ) || current_user_can( 'manage_network_plugins' );
    }

    private function can_download_themes() {
        return current_user_can( 'install_themes' ) || current_user_can( 'manage_network_themes' );
    }

    private function get_plugin_package( $plugin_file ) {
        if ( ! $this->can_download_plugins() ) {
            return new WP_Error( 'scwp_forbidden', __( 'You are not allowed to download plugins.', 'shadowkrypt' ) );
        }

        if ( validate_file( $plugin_file ) ) {
            return new WP_Error( 'scwp_invalid_plugin', __( 'Invalid plugin path.', 'shadowkrypt' ) );
        }

        $plugins = get_plugins();
        if ( ! isset( $plugins[ $plugin_file ] ) ) {
            return new WP_Error( 'scwp_missing_plugin', __( 'Plugin not found.', 'shadowkrypt' ) );
        }

        $plugin_dir = dirname( $plugin_file );
        $path       = '.' === $plugin_dir ? WP_PLUGIN_DIR . '/' . $plugin_file : WP_PLUGIN_DIR . '/' . $plugin_dir;
        $root_name  = '.' === $plugin_dir ? basename( $plugin_file, '.php' ) : basename( $plugin_dir );

        return $this->validate_package_path( $path, WP_PLUGIN_DIR, $root_name );
    }

    private function get_theme_package( $stylesheet ) {
        if ( ! $this->can_download_themes() ) {
            return new WP_Error( 'scwp_forbidden', __( 'You are not allowed to download themes.', 'shadowkrypt' ) );
        }

        if ( validate_file( $stylesheet ) ) {
            return new WP_Error( 'scwp_invalid_theme', __( 'Invalid theme path.', 'shadowkrypt' ) );
        }

        $themes = wp_get_themes();
        if ( ! isset( $themes[ $stylesheet ] ) ) {
            return new WP_Error( 'scwp_missing_theme', __( 'Theme not found.', 'shadowkrypt' ) );
        }

        return $this->validate_package_path( $themes[ $stylesheet ]->get_stylesheet_directory(), get_theme_root( $stylesheet ), $stylesheet );
    }

    private function validate_package_path( $path, $base_dir, $root_name ) {
        $real_path = realpath( $path );
        $real_base = realpath( $base_dir );

        if ( ! $real_path || ! $real_base || 0 !== strpos( $real_path, $real_base ) || ! is_readable( $real_path ) ) {
            return new WP_Error( 'scwp_invalid_path', __( 'Package path is not readable.', 'shadowkrypt' ) );
        }

        return array(
            'path'      => $real_path,
            'root_name' => sanitize_file_name( $root_name ),
        );
    }

    private function create_zip( $source_path, $root_name ) {
        $zip_path = wp_tempnam( $root_name . '.zip' );
        if ( ! $zip_path ) {
            return new WP_Error( 'scwp_temp_failed', __( 'Could not create a temporary zip file.', 'shadowkrypt' ) );
        }

        $zip = new ZipArchive();
        if ( true !== $zip->open( $zip_path, ZipArchive::OVERWRITE ) ) {
            wp_delete_file( $zip_path );
            return new WP_Error( 'scwp_zip_failed', __( 'Could not open the zip file.', 'shadowkrypt' ) );
        }

        if ( is_file( $source_path ) ) {
            $zip->addFile( $source_path, $root_name . '/' . basename( $source_path ) );
        } else {
            $this->add_directory_to_zip( $zip, $source_path, $root_name );
        }

        $zip->close();

        return $zip_path;
    }

    private function add_directory_to_zip( ZipArchive $zip, $source_path, $root_name ) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator( $source_path, RecursiveDirectoryIterator::SKIP_DOTS ),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ( $iterator as $file ) {
            $file_path     = $file->getPathname();
            $relative_path = $root_name . '/' . ltrim( substr( $file_path, strlen( $source_path ) ), DIRECTORY_SEPARATOR );
            $relative_path = str_replace( DIRECTORY_SEPARATOR, '/', $relative_path );

            if ( $file->isDir() ) {
                $zip->addEmptyDir( $relative_path );
            } elseif ( $file->isFile() && is_readable( $file_path ) ) {
                $zip->addFile( $file_path, $relative_path );
            }
        }
    }
}
