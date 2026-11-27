<?php
/**
 * Uninstall handler for Gorilla Returns (Lite).
 *
 * Runs when the plugin is deleted from the WordPress admin. Cleans up:
 *   - The RMA database table
 *   - All plugin options (settings, state, dismissals)
 *   - All plugin transients (pending counts, redirect flags)
 *
 * Does NOT run on deactivation — only on delete. Preserves data across
 * plugin updates and reactivations.
 *
 * Merchants can opt out of the DB table drop by defining
 * GRLITE_PRESERVE_DATA_ON_UNINSTALL in wp-config.php before deleting
 * the plugin. Useful when reinstalling or migrating between versions.
 *
 * @package GorillaReturnsLite
 */

// Fired only by WordPress core when the user deletes the plugin.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// Opt-out for preserving data (set in wp-config.php before delete).
$preserve = defined( 'GRLITE_PRESERVE_DATA_ON_UNINSTALL' ) && GRLITE_PRESERVE_DATA_ON_UNINSTALL;

if ( ! $preserve ) {
    global $wpdb;

    // Drop the RMA table.
    $table = $wpdb->prefix . 'grlite_rmas';
    $wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

    // Delete plugin options.
    $options = [
        'grlite_settings',
        'grlite_rma_db_version',
        'grlite_portal_page_id',
        'grlite_setup_state',
        'grlite_upsell_dismissed',
    ];
    foreach ( $options as $option ) {
        delete_option( $option );
    }

    // Delete transients. We don't know which user IDs had dismissal
    // transients so we clean those by prefix via a direct DB query.
    delete_transient( 'grlite_pending_count' );
    delete_transient( 'grlite_setup_redirect' );
    $wpdb->query(
        "DELETE FROM {$wpdb->options}
         WHERE option_name LIKE '\\_transient\\_grlite\\_dismiss\\_%'
            OR option_name LIKE '\\_transient\\_timeout\\_grlite\\_dismiss\\_%'"
    );
}
