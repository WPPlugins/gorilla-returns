<?php
/**
 * Upsell notice — Lite edition.
 *
 * A gentle, dismissible "there's a Pro version" notice that only
 * shows once the merchant has approved their first few RMAs — proof
 * of engagement. Shown on the Returns admin pages only, not everywhere.
 *
 * Avoids the wordpress.org "aggressive upsell" review flag by:
 *   - Being fully dismissible (sticky dismissal)
 *   - Only showing on this plugin's own admin pages
 *   - Only showing after real usage (3+ approved RMAs)
 *   - Never inside content people are reading
 *
 * @package GorillaReturnsLite
 */

namespace GR_Lite\Admin;

use GR_Lite\RMA_Database;

defined( 'ABSPATH' ) || exit;

class Upsell_Notice {

    const DISMISS_OPTION = 'grlite_upsell_dismissed';
    const THRESHOLD = 3;

    public static function boot() : void {
        add_action( 'admin_notices', [ __CLASS__, 'maybe_render' ] );
        add_action( 'admin_post_grlite_dismiss_upsell', [ __CLASS__, 'handle_dismiss' ] );
    }

    public static function maybe_render() : void {
        if ( ! current_user_can( 'manage_woocommerce' ) ) return;
        if ( get_option( self::DISMISS_OPTION, false ) ) return;

        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        if ( ! in_array( $page, Admin_UI::PLUGIN_SCREENS, true ) ) return;

        $approved = RMA_Database::count_for_admin( [ 'status' => 'approved' ] );
        $completed = RMA_Database::count_for_admin( [ 'status' => 'completed' ] );
        if ( ( $approved + $completed ) < self::THRESHOLD ) return;

        $dismiss_url = wp_nonce_url(
            add_query_arg( [ 'action' => 'grlite_dismiss_upsell' ], admin_url( 'admin-post.php' ) ),
            'grlite_dismiss_upsell'
        );
        $pro_url = 'https://gorillapublic.com/products/gorilla-returns-portal/';

        echo '<div class="notice notice-info is-dismissible" style="border-left-color:#2d5a4f">';
        echo '<p><strong>' . esc_html__( 'Processing a lot of returns?', 'gorilla-returns' ) . '</strong> ';
        esc_html_e( 'Gorilla Returns Pro automates prepaid USPS labels, variant exchanges, and store credit — the parts you\'re doing by hand right now.', 'gorilla-returns' );
        echo ' <a href="' . esc_url( $pro_url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Learn more →', 'gorilla-returns' ) . '</a>';
        echo ' &nbsp;·&nbsp; ';
        echo '<a href="' . esc_url( $dismiss_url ) . '" style="color:#64748b;text-decoration:none;font-size:13px">' . esc_html__( 'Don\'t show this again', 'gorilla-returns' ) . '</a>';
        echo '</p></div>';
    }

    public static function handle_dismiss() : void {
        if ( ! current_user_can( 'manage_woocommerce' ) ) wp_die( 'Insufficient permissions.' );
        check_admin_referer( 'grlite_dismiss_upsell' );
        update_option( self::DISMISS_OPTION, 1, false );
        wp_safe_redirect( wp_get_referer() ?: admin_url( 'admin.php?page=grlite-rmas' ) );
        exit;
    }
}
