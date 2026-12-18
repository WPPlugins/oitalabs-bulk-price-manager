<?php
/**
 * Eklenti silindiğinde kendi ayarlarını ve toplu işlem kayıtlarını temizler.
 * Ürün fiyatlarına dokunmaz.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

delete_option( 'olbpm_settings' );
delete_option( 'olbpm_settings_configured' );

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time lookup of this plugin's per-user job options during uninstall.
$olbpm_options = $wpdb->get_col(
    $wpdb->prepare(
        "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
        $wpdb->esc_like( 'olbpm_job_' ) . '%'
    )
);
foreach ( $olbpm_options as $olbpm_option ) {
    delete_option( $olbpm_option );
}
