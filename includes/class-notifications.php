<?php
/**
 * Email notifications — Lite edition.
 *
 * Fixed plain-text templates. Pro has an editable templating system
 * with placeholder tokens; Lite keeps it simple.
 *
 * @package GorillaReturnsLite
 */

namespace GR_Lite;

defined( 'ABSPATH' ) || exit;

class Notifications {

    public static function boot() : void {
        add_action( 'grlite_rma_submitted',        [ __CLASS__, 'on_submitted' ],   10, 1 );
        add_action( 'grlite_rma_status_changed',   [ __CLASS__, 'on_status_change'], 10, 2 );
    }

    public static function on_submitted( RMA $rma ) : void {
        $site = get_bloginfo( 'name' );

        // Customer.
        $body = sprintf(
            /* translators: 1: RMA token, 2: resolution */
            "Hi,\n\n" .
            "Thanks — we've received your return request.\n\n" .
            "Confirmation: %s\n\n" .
            "We'll review your request and follow up by email with next steps, usually within 1 business day.\n\n" .
            "Thanks,\n%s",
            $rma->token(),
            $site
        );
        self::send( $rma->email(), sprintf( 'Your return request was received — %s', $site ), $body );

        // Merchant.
        $merchant = get_option( 'admin_email' );
        $admin_url = admin_url( 'admin.php?page=grlite-rmas&view=detail&rma=' . $rma->token() );
        self::send( $merchant,
            sprintf( '[%s] New return request: %s', $site, $rma->token() ),
            sprintf(
                "A new return request was submitted.\n\nRMA: %s\nOrder: #%d\nCustomer: %s\nValue: %s\n\nReview: %s",
                $rma->token(),
                $rma->order_id(),
                $rma->email(),
                wp_strip_all_tags( wc_price( $rma->total_value() ) ),
                $admin_url
            )
        );
    }

    public static function on_status_change( RMA $rma, string $status ) : void {
        $site = get_bloginfo( 'name' );

        if ( $status === 'approved' ) {
            $body = sprintf(
                "Hi,\n\nYour return %s has been approved.\n\n" .
                "We'll follow up shortly with shipping instructions and any additional info you'll need to send your return back to us.\n\nThanks,\n%s",
                $rma->token(),
                $site
            );
            self::send( $rma->email(), sprintf( 'Your return is approved — %s', $site ), $body );
        } elseif ( $status === 'rejected' ) {
            $body = sprintf(
                "Hi,\n\nWe've reviewed your return request %s and are unable to process it at this time. " .
                "Please reply to this email if you have questions.\n\nThanks,\n%s",
                $rma->token(),
                $site
            );
            self::send( $rma->email(), sprintf( 'About your return request — %s', $site ), $body );
        } elseif ( $status === 'completed' ) {
            $body = sprintf(
                "Hi,\n\nYour return %s is complete. Your refund has been processed and should appear on your statement within 3–5 business days.\n\nThanks,\n%s",
                $rma->token(),
                $site
            );
            self::send( $rma->email(), sprintf( 'Your return is complete — %s', $site ), $body );
        }
    }

    private static function send( string $to, string $subject, string $body ) : void {
        $headers = [ 'From: ' . get_bloginfo( 'name' ) . ' <' . get_option( 'admin_email' ) . '>' ];
        wp_mail( $to, $subject, $body, $headers );
    }
}
