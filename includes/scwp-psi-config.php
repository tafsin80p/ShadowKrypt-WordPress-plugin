<?php
/**
 * ShadowKrypt PageSpeed Insights — optional override.
 * Leave empty to use the built-in key (works automatically on activation).
 *
 * To use your own key instead, set pagespeed_api_key below or in wp-config.php:
 * define( 'SCWP_PSI_API_KEY', 'your-api-key-here' );
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return array(
    'pagespeed_api_key' => '',
);
