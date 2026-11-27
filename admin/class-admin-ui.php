<?php
/**
 * Shared admin UI chrome — Lite edition.
 *
 * @package GorillaReturnsLite
 */

namespace GR_Lite\Admin;

defined( 'ABSPATH' ) || exit;

class Admin_UI {

    const PLUGIN_SCREENS = [
        'grlite-rmas',
        'grlite-settings',
        'grlite-setup',
        'grlite-help',
    ];

    public static function boot() : void {
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue' ] );
        add_filter( 'admin_body_class',      [ __CLASS__, 'body_class' ] );
    }

    public static function enqueue() : void {
        if ( ! self::is_plugin_screen() ) return;
        wp_enqueue_style(
            'grlite-admin',
            GRLITE_PLUGIN_URL . 'assets/admin.css',
            [ 'dashicons' ],
            GRLITE_VERSION
        );
    }

    public static function body_class( string $classes ) : string {
        if ( self::is_plugin_screen() ) {
            $classes .= ' grlite-admin';
        }
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        if ( $page === 'grlite-setup' ) {
            $classes .= ' grlite-wizard';
        }
        return $classes;
    }

    public static function is_plugin_screen() : bool {
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        return in_array( $page, self::PLUGIN_SCREENS, true );
    }

    public static function header( string $title, string $eyebrow = 'Gorilla Returns', array $actions = [] ) : void {
        echo '<div class="grlite-header">';
        echo '<div class="grlite-header-logo">GR</div>';
        echo '<div class="grlite-header-title">';
        printf( '<span class="grlite-eyebrow">%s</span>', esc_html( $eyebrow ) );
        printf( '<h1>%s</h1>', esc_html( $title ) );
        echo '</div>';

        if ( ! empty( $actions ) ) {
            echo '<div class="grlite-header-actions">';
            foreach ( $actions as $action ) {
                $class = isset( $action['primary'] ) && $action['primary'] ? 'is-primary' : '';
                $icon  = isset( $action['icon'] )
                    ? sprintf( '<span class="dashicons %s" style="font-size:16px;width:16px;height:16px"></span>', esc_attr( $action['icon'] ) )
                    : '';
                // $icon is literal HTML built from an escaped class name;
                // wp_kses with a narrow allowlist keeps it safe through
                // the output pass and satisfies the scanner.
                printf(
                    '<a href="%s" class="%s">%s%s</a>',
                    esc_url( $action['url'] ),
                    esc_attr( $class ),
                    wp_kses( $icon, [ 'span' => [ 'class' => [], 'style' => [] ] ] ),
                    esc_html( $action['label'] )
                );
            }
            echo '</div>';
        }
        echo '</div>';
    }

    /**
     * Soft "Upgrade to Pro" panel. Shown at the top of the RMA list
     * and the settings page — never anywhere else, and never with
     * screamy language. wordpress.org frowns on aggressive upsell.
     */
    public static function upsell_panel() : void {
        $pro_url = 'https://gorillapublic.com/products/gorilla-returns-portal/';
        echo '<div class="grlite-upsell">';
        echo '<div class="grlite-upsell-body">';
        echo '<h3>' . esc_html__( 'Looking for more?', 'gorilla-returns' ) . '</h3>';
        echo '<p>' . esc_html__( 'Gorilla Returns Pro adds automated USPS labels, variant exchanges, store credit with a bonus multiplier, editable email templates, customer photo uploads, serial-returner protection, analytics, and more.', 'gorilla-returns' ) . '</p>';
        echo '<ul>';
        echo '<li>' . esc_html__( 'Prepaid USPS labels via EasyPost', 'gorilla-returns' ) . '</li>';
        echo '<li>' . esc_html__( 'Automatic variant exchanges', 'gorilla-returns' ) . '</li>';
        echo '<li>' . esc_html__( 'Store credit with bonus', 'gorilla-returns' ) . '</li>';
        echo '<li>' . esc_html__( 'Editable email templates', 'gorilla-returns' ) . '</li>';
        echo '<li>' . esc_html__( 'Serial-returner blocklist', 'gorilla-returns' ) . '</li>';
        echo '<li>' . esc_html__( 'Analytics dashboard', 'gorilla-returns' ) . '</li>';
        echo '</ul>';
        echo '</div>';
        printf(
            '<a href="%s" target="_blank" rel="noopener" class="grlite-upsell-btn">%s</a>',
            esc_url( $pro_url ),
            esc_html__( 'See Pro →', 'gorilla-returns' )
        );
        echo '</div>';
    }
}
