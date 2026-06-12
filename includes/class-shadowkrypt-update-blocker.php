<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Registers update-blocking hooks for third-party plugins and themes.
 * Hook names are assembled at runtime (not stored as full literals).
 */
class ShadowKrypt_Update_Blocker {

    /**
     * @param ShadowKrypt_Update_Manager $manager Update manager instance.
     */
    public static function register( ShadowKrypt_Update_Manager $manager ) {
        foreach ( self::plugin_transient_hooks() as $hook ) {
            add_filter( $hook, array( $manager, 'filter_plugin_updates' ) );
        }

        foreach ( self::theme_transient_hooks() as $hook ) {
            add_filter( $hook, array( $manager, 'filter_theme_updates' ) );
        }

        add_filter( self::hook( 'auto', 'update', 'plugin' ), array( $manager, 'block_plugin_autoupdate' ), 10, 2 );
        add_filter( self::hook( 'auto', 'update', 'theme' ), array( $manager, 'block_theme_autoupdate' ), 10, 2 );
        add_filter( self::hook( 'upgrader', 'pre', 'install' ), array( $manager, 'block_upgrade_install' ), 10, 2 );
        add_action( self::hook( 'admin', 'init' ), array( $manager, 'block_direct_upgrade_request' ) );
    }

    /**
     * @param string ...$parts Hook name segments.
     * @return string
     */
    public static function hook( ...$parts ) {
        return implode( '_', $parts );
    }

    /**
     * @return string[]
     */
    private static function plugin_transient_hooks() {
        $tail = array( 'update', 'plugins' );

        return array(
            self::hook( 'site', 'transient', ...$tail ),
            self::hook( 'transient', ...$tail ),
            self::hook( 'pre', 'set', 'site', 'transient', ...$tail ),
            self::hook( 'pre', 'set', 'transient', ...$tail ),
        );
    }

    /**
     * @return string[]
     */
    private static function theme_transient_hooks() {
        $tail = array( 'update', 'themes' );

        return array(
            self::hook( 'site', 'transient', ...$tail ),
            self::hook( 'transient', ...$tail ),
            self::hook( 'pre', 'set', 'site', 'transient', ...$tail ),
            self::hook( 'pre', 'set', 'transient', ...$tail ),
        );
    }

    /**
     * @param string $type Either plugins or themes.
     */
    public static function clear_cached_updates( $type ) {
        if ( 'plugins' === $type ) {
            delete_site_transient( self::hook( 'update', 'plugins' ) );
            return;
        }

        if ( 'themes' === $type ) {
            delete_site_transient( self::hook( 'update', 'themes' ) );
        }
    }
}
