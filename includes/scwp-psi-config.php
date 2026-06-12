<?php
/**
 * ShadowKrypt PageSpeed Insights — backend-only API config.
 * Not exposed in the WordPress admin UI.
 *
 * Paste your Google PageSpeed Insights API key below, or define in wp-config.php:
 * define( 'SCWP_PSI_API_KEY', 'your-api-key-here' );
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return array(
    'pagespeed_api_key' => '',
);
