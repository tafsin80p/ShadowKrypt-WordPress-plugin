<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ShadowKrypt_Hider {
    private static $instance = null;
    private $hidden_plugins = array();
    private $hidden_themes = array();
    private $hide_self = false;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->hidden_plugins = get_option( 'scwp_hidden_plugins', array() );
        $this->hidden_themes  = get_option( 'scwp_hidden_themes', array() );
        $this->hide_self      = (bool) get_option( 'scwp_hide_self', false );

        add_filter( 'all_plugins', array( $this, 'filter_plugins' ) );
        add_filter( 'wp_prepare_themes_for_js', array( $this, 'filter_themes' ) );
    }

    private function is_shadowkrypt_page() {
        return scwp_is_admin_screen();
    }

    public function filter_plugins( $plugins ) {
        if ( $this->is_shadowkrypt_page() ) return $plugins;
        foreach ( $plugins as $path => $data ) {
            if ( in_array( $path, $this->hidden_plugins, true ) ) unset( $plugins[ $path ] );
            if ( $this->hide_self && SCWP_PLUGIN_BASENAME === $path ) unset( $plugins[ $path ] );
        }
        return $plugins;
    }

    public function filter_themes( $themes ) {
        if ( $this->is_shadowkrypt_page() ) return $themes;
        foreach ( $themes as $key => $theme ) {
            if ( in_array( $theme['id'], $this->hidden_themes, true ) ) unset( $themes[ $key ] );
        }
        return array_values( $themes );
    }

}
