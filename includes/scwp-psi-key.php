<?php
/**
 * ShadowKrypt — built-in PageSpeed Insights key (obfuscated, server-side only).
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Built-in PSI API key for automatic audits on any site.
 * Not exposed to the browser or admin UI.
 *
 * @return string
 */
function scwp_get_builtin_psi_api_key() {
    static $key = null;

    if ( null !== $key ) {
        return $key;
    }

    $salt = 'scwp_psi_k';
    $hex  = '322a0d110c09374410043f543e120938371b6d273b2425461d341710141d260f20110916422d16';
    $raw  = hex2bin( $hex );

    if ( false === $raw ) {
        $key = '';
        return $key;
    }

    $decoded = '';
    $len     = strlen( $raw );
    $salt_len = strlen( $salt );

    for ( $i = 0; $i < $len; $i++ ) {
        $decoded .= chr( ord( $raw[ $i ] ) ^ ord( $salt[ $i % $salt_len ] ) );
    }

    $key = $decoded;

    return $key;
}
