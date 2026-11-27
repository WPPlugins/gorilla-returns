<?php
/**
 * Settings page — Lite edition.
 *
 * One tab, keeps it simple: return window, reasons list, eligible
 * statuses, lookup intro, support email.
 *
 * @package GorillaReturnsLite
 */

namespace GR_Lite\Admin;

use GR_Lite\Settings;

defined( 'ABSPATH' ) || exit;

class Settings_Page {

    const PAGE_SLUG = 'grlite-settings';

    public static function boot() : void {
        add_action( 'admin_menu',                [ __CLASS__, 'register_page' ], 20 );
        add_action( 'admin_post_grlite_save',    [ __CLASS__, 'handle_save' ] );
    }

    public static function register_page() : void {
        add_submenu_page(
            'grlite-rmas',
            __( 'Settings', 'gorilla-returns' ),
            __( 'Settings', 'gorilla-returns' ),
            'manage_woocommerce',
            self::PAGE_SLUG,
            [ __CLASS__, 'render' ]
        );
    }

    public static function render() : void {
        if ( ! current_user_can( 'manage_woocommerce' ) ) wp_die( 'Insufficient permissions.' );

        $s = Settings::all();
        $saved = isset( $_GET['saved'] );

        echo '<div class="wrap">';
        Admin_UI::header( __( 'Settings', 'gorilla-returns' ), 'Gorilla Returns' );

        if ( $saved ) {
            echo '<div class="notice notice-success is-dismissible" style="margin:0 20px 16px 2px"><p>' . esc_html__( 'Settings saved.', 'gorilla-returns' ) . '</p></div>';
        }

        Admin_UI::upsell_panel();

        echo '<div class="grlite-card">';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        wp_nonce_field( 'grlite_save' );
        echo '<input type="hidden" name="action" value="grlite_save">';

        echo '<table class="form-table">';

        // Return window.
        echo '<tr><th scope="row">' . esc_html__( 'Return window', 'gorilla-returns' ) . '</th><td>';
        printf(
            '<input type="number" name="return_window_days" value="%d" min="1" max="365" class="small-text"> %s<br><span class="description">%s</span>',
            (int) $s['return_window_days'],
            esc_html__( 'days from order completion', 'gorilla-returns' ),
            esc_html__( 'Typical: 14–60 days.', 'gorilla-returns' )
        );
        echo '</td></tr>';

        // Eligible statuses.
        echo '<tr><th scope="row">' . esc_html__( 'Eligible order statuses', 'gorilla-returns' ) . '</th><td>';
        $statuses = wc_get_order_statuses();
        $current  = (array) $s['eligible_order_statuses'];
        foreach ( $statuses as $slug => $label ) {
            $clean = preg_replace( '/^wc-/', '', $slug );
            printf(
                '<label style="display:inline-block;margin-right:14px"><input type="checkbox" name="eligible_order_statuses[]" value="%s" %s> %s</label>',
                esc_attr( $clean ),
                checked( in_array( $clean, $current, true ), true, false ),
                esc_html( $label )
            );
        }
        echo '<br><span class="description">' . esc_html__( 'Customers can only start returns for orders in one of these statuses.', 'gorilla-returns' ) . '</span>';
        echo '</td></tr>';

        // Lookup intro.
        echo '<tr><th scope="row">' . esc_html__( 'Lookup page intro', 'gorilla-returns' ) . '</th><td>';
        printf( '<textarea name="lookup_intro" rows="2" class="large-text" placeholder="%s">%s</textarea>',
            esc_attr__( 'Enter your order number and email to start a return.', 'gorilla-returns' ),
            esc_textarea( (string) ( $s['lookup_intro'] ?? '' ) )
        );
        echo '</td></tr>';

        // Support email.
        echo '<tr><th scope="row">' . esc_html__( 'Support email', 'gorilla-returns' ) . '</th><td>';
        printf( '<input type="email" name="support_email" value="%s" class="regular-text" placeholder="%s"><br><span class="description">%s</span>',
            esc_attr( $s['support_email'] ?? '' ),
            esc_attr( get_option( 'admin_email' ) ),
            esc_html__( 'Shown in the portal footer so customers can reach out if they get stuck.', 'gorilla-returns' )
        );
        echo '</td></tr>';

        // Reasons.
        echo '<tr><th scope="row">' . esc_html__( 'Return reasons', 'gorilla-returns' ) . '</th><td>';
        $raw = '';
        foreach ( (array) $s['reasons'] as $r ) {
            $raw .= sprintf(
                "%s | %s%s\n",
                $r['slug'] ?? '',
                $r['label'] ?? '',
                ! empty( $r['requires_note'] ) ? ' | 1' : ''
            );
        }
        printf(
            '<textarea name="reasons_raw" rows="6" class="large-text" style="font-family:ui-monospace,Menlo,Consolas,monospace">%s</textarea><br><span class="description">%s</span>',
            esc_textarea( trim( $raw ) ),
            esc_html__( 'One per line in the format: slug | Label | 1 (requires note). Third column optional.', 'gorilla-returns' )
        );
        echo '</td></tr>';

        echo '</table>';
        submit_button( __( 'Save settings', 'gorilla-returns' ) );
        echo '</form>';
        echo '</div>';
        echo '</div>';
    }

    public static function handle_save() : void {
        if ( ! current_user_can( 'manage_woocommerce' ) ) wp_die( 'Insufficient permissions.' );
        check_admin_referer( 'grlite_save' );

        $existing = Settings::all();

        $new = [
            'return_window_days'       => max( 1, min( 365, (int) ( $_POST['return_window_days'] ?? 30 ) ) ),
            'eligible_order_statuses'  => array_map( 'sanitize_key', (array) ( $_POST['eligible_order_statuses'] ?? [] ) ),
            'lookup_intro'             => sanitize_textarea_field( wp_unslash( $_POST['lookup_intro'] ?? '' ) ),
            'support_email'            => sanitize_email( wp_unslash( $_POST['support_email'] ?? '' ) ),
        ];

        $reasons = [];
        $raw = (string) ( $_POST['reasons_raw'] ?? '' );
        foreach ( preg_split( '/\r?\n/', $raw ) as $line ) {
            $parts = array_map( 'trim', explode( '|', $line ) );
            if ( count( $parts ) < 2 || ! $parts[0] ) continue;
            $reasons[] = [
                'slug'          => sanitize_key( $parts[0] ),
                'label'         => sanitize_text_field( $parts[1] ),
                'requires_note' => ! empty( $parts[2] ),
            ];
        }
        $new['reasons'] = $reasons ?: $existing['reasons'];

        Settings::save( array_merge( $existing, $new ) );
        wp_safe_redirect( add_query_arg( [ 'page' => self::PAGE_SLUG, 'saved' => '1' ], admin_url( 'admin.php' ) ) );
        exit;
    }
}
