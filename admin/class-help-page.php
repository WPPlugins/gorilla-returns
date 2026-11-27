<?php
/**
 * Help page — Lite edition.
 *
 * Embedded docs covering the Lite-specific workflow. No support-contact
 * form (that's a Pro feature); points to wordpress.org support forum
 * for free users and gorillapublic.com for Pro upsell.
 *
 * @package GorillaReturnsLite
 */

namespace GR_Lite\Admin;

defined( 'ABSPATH' ) || exit;

class Help_Page {

    const PAGE_SLUG = 'grlite-help';

    public static function boot() : void {
        add_action( 'admin_menu', [ __CLASS__, 'register_page' ], 30 );
    }

    public static function register_page() : void {
        add_submenu_page(
            'grlite-rmas',
            __( 'Help', 'gorilla-returns' ),
            __( 'Help', 'gorilla-returns' ),
            'manage_woocommerce',
            self::PAGE_SLUG,
            [ __CLASS__, 'render' ]
        );
    }

    public static function render() : void {
        if ( ! current_user_can( 'manage_woocommerce' ) ) wp_die( 'Insufficient permissions.' );

        echo '<div class="wrap">';
        Admin_UI::header( __( 'Help & docs', 'gorilla-returns' ), 'Gorilla Returns' );

        Admin_UI::upsell_panel();

        echo '<div class="grlite-card">';
        echo '<h2 style="margin-top:0">' . esc_html__( 'Getting around', 'gorilla-returns' ) . '</h2>';
        echo '<p>' . esc_html__( 'Short answers to the common how-tos.', 'gorilla-returns' ) . '</p>';

        foreach ( self::sections() as $section ) {
            echo '<details style="border:1px solid #e2e8f0;border-radius:10px;margin-bottom:10px;overflow:hidden;background:#fff">';
            printf(
                '<summary style="cursor:pointer;padding:16px 20px;font-weight:600;list-style:none">%s</summary>',
                esc_html( $section['title'] )
            );
            echo '<div style="padding:0 20px 20px;line-height:1.6">' . wp_kses_post( $section['body'] ) . '</div>';
            echo '</details>';
        }

        echo '<hr style="border:0;border-top:1px solid #e2e8f0;margin:28px 0 20px">';
        echo '<h3>' . esc_html__( 'Need more help?', 'gorilla-returns' ) . '</h3>';
        echo '<p>' . wp_kses(
            sprintf(
                /* translators: %s: wordpress.org support URL */
                __( 'For questions and bug reports, the <a href="%s" target="_blank" rel="noopener">WordPress.org support forum</a> is the best place to reach us.', 'gorilla-returns' ),
                'https://wordpress.org/support/plugin/gorilla-returns/'
            ),
            [ 'a' => [ 'href' => [], 'target' => [], 'rel' => [] ] ]
        ) . '</p>';
        echo '</div>';
        echo '</div>';
    }

    private static function sections() : array {
        return [
            [
                'title' => __( 'Setting up your return policy', 'gorilla-returns' ),
                'body'  => __( '<p>Go to <strong>Returns → Settings</strong> to set your return window, reasons list, and eligible order statuses. Every field has a sensible default — you only need to touch what you want to customize.</p><p><strong>Return window:</strong> How many days after purchase a customer can file a return. Default 30.</p><p><strong>Return reasons:</strong> One per line in the format <code>slug | Label | 1</code>. A <code>1</code> in the third column forces the customer to add a note when selecting that reason.</p>', 'gorilla-returns' ),
            ],
            [
                'title' => __( 'Approving a return', 'gorilla-returns' ),
                'body'  => __( '<p>Open the RMA from <strong>Returns</strong>. Review the items, reason, and customer notes. Click <strong>Approve</strong> to notify the customer their request is accepted.</p><p>Follow up by email with shipping instructions — the customer\'s email is a <code>mailto:</code> link in the Customer & order panel.</p><p>Once the physical return arrives and you\'ve issued the refund through WooCommerce, click <strong>Mark completed</strong>.</p>', 'gorilla-returns' ),
            ],
            [
                'title' => __( 'Eligible order statuses', 'gorilla-returns' ),
                'body'  => __( '<p>Only orders in one of your allowed statuses can be returned. Defaults: <code>completed</code>, <code>processing</code>, <code>delivered</code>, <code>shipped</code>.</p><p>If you use a shipping-tracker plugin that sets a custom status, check that status\'s box at <strong>Returns → Settings → Eligible order statuses</strong> — otherwise customers with those orders will see a "not eligible" message.</p>', 'gorilla-returns' ),
            ],
            [
                'title' => __( 'The /returns/ portal page', 'gorilla-returns' ),
                'body'  => __( '<p>On activation the plugin auto-creates a WordPress page at <code>/returns/</code> containing the <code>[gorilla_returns]</code> shortcode. This is where customers go to file a return.</p><p>You can also drop the shortcode on any other page you already have (Customer Service, FAQ, etc.) and the portal will render inline.</p><p>If you ever delete the page, the plugin recreates it silently on the next visit to <code>/returns/</code>.</p>', 'gorilla-returns' ),
            ],
            [
                'title' => __( 'Issuing the refund', 'gorilla-returns' ),
                'body'  => __( '<p>Gorilla Returns (free) tracks the RMA but doesn\'t issue the refund automatically. Once you have the return in hand and approve it:</p><ol><li>Open the original order in WooCommerce</li><li>Click "Refund" and process it through your gateway</li><li>Come back to the RMA and click <strong>Mark completed</strong></li></ol><p>The customer gets an email confirming the refund is processed.</p>', 'gorilla-returns' ),
            ],
            [
                'title' => __( 'What Pro adds', 'gorilla-returns' ),
                'body'  => __( '<p>Gorilla Returns Pro adds automation to every part of the flow: prepaid USPS return labels via EasyPost (attached as PNGs to the approval email), automatic variant exchanges with reserved replacement orders, store credit with a configurable bonus multiplier, per-RMA return shipping fees, editable customer email templates with placeholder tokens, customer photo uploads on the portal, serial-returner protection, built-in analytics, and more.</p><p><a href="https://gorillapublic.com/products/gorilla-returns-portal/" target="_blank" rel="noopener">See all Pro features →</a></p>', 'gorilla-returns' ),
            ],
        ];
    }
}
