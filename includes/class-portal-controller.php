<?php
/**
 * Portal controller — Lite edition.
 *
 * Step flow:
 *   lookup → items → reasons → confirmation
 *
 * No resolution-picker step — Lite always resolves to refund.
 * The confirmation page tells the customer "we'll review and
 * follow up by email" — no automatic label; the merchant
 * handles shipping instructions manually.
 *
 * @package GorillaReturnsLite
 */

namespace GR_Lite;

defined( 'ABSPATH' ) || exit;

class Portal_Controller {

    const NONCE_ACTION = 'grlite_portal';

    public static function dispatch() : void {
        $rma  = self::resolve_rma();
        $step = self::resolve_step( $rma );

        if ( $_SERVER['REQUEST_METHOD'] === 'POST' ) {
            self::handle_post( $step, $rma );
            return;
        }
        self::render_step_inline( $step, $rma );
    }

    public static function dispatch_inline() : void {
        $rma  = self::resolve_rma();
        $step = self::resolve_step( $rma );
        self::render_step_inline( $step, $rma );
    }

    private static function resolve_rma() : ?RMA {
        $token = isset( $_GET['rma'] ) ? sanitize_text_field( wp_unslash( $_GET['rma'] ) ) : '';
        if ( ! $token ) return null;
        return RMA::from_token( $token );
    }

    private static function resolve_step( ?RMA $rma ) : string {
        $explicit = isset( $_GET['step'] ) ? sanitize_key( $_GET['step'] ) : '';
        $valid    = [ 'lookup', 'items', 'reasons', 'confirmation' ];

        if ( $explicit && in_array( $explicit, $valid, true ) ) {
            return $explicit;
        }
        if ( ! $rma ) return 'lookup';
        if ( in_array( $rma->status(), [ 'submitted', 'approved', 'completed' ], true ) ) {
            return 'confirmation';
        }
        if ( ! $rma->items() ) return 'items';
        if ( ! self::all_items_have_reasons( $rma ) ) return 'reasons';
        return 'confirmation';
    }

    private static function all_items_have_reasons( RMA $rma ) : bool {
        foreach ( $rma->items() as $item ) {
            if ( empty( $item['reason'] ) ) return false;
        }
        return true;
    }

    private static function handle_post( string $step, ?RMA $rma ) : void {
        $nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
        if ( ! $nonce || ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
            self::redirect( 'lookup', null, [ 'error' => 'security' ] );
        }
        switch ( $step ) {
            case 'lookup':  self::post_lookup();        break;
            case 'items':   self::post_items( $rma );   break;
            case 'reasons': self::post_reasons( $rma ); break;
            default:        self::redirect( 'lookup', null );
        }
    }

    private static function post_lookup() : void {
        $order_number = isset( $_POST['order_number'] ) ? sanitize_text_field( wp_unslash( $_POST['order_number'] ) ) : '';
        $email        = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';

        if ( ! $order_number || ! $email ) {
            self::redirect( 'lookup', null, [ 'error' => 'required' ] );
        }

        $order = self::find_order( $order_number, $email );
        if ( ! $order ) {
            self::redirect( 'lookup', null, [ 'error' => 'not_found' ] );
        }

        if ( ! Settings::order_eligible_status( $order ) ) {
            $status = $order->get_status();
            if ( in_array( $status, [ 'refunded', 'cancelled', 'failed' ], true ) ) {
                self::redirect( 'lookup', null, [ 'error' => 'status_' . $status ] );
            }
            self::redirect( 'lookup', null, [ 'error' => 'status_not_eligible', 'grl_status' => sanitize_key( $status ) ] );
        }
        if ( ! Settings::order_within_window( $order ) ) {
            self::redirect( 'lookup', null, [ 'error' => 'outside_window' ] );
        }

        // Re-use a draft RMA if one exists for this order + email.
        $existing = RMA_Database::find_open_for_order( $order->get_id() );
        foreach ( $existing as $row ) {
            if ( $row->status === 'draft' && strtolower( $row->customer_email ) === strtolower( $email ) ) {
                self::redirect( 'items', new RMA( $row ) );
            }
        }

        $rma = new RMA( RMA_Database::create( $order->get_id(), $email ) );
        self::redirect( 'items', $rma );
    }

    private static function post_items( ?RMA $rma ) : void {
        if ( ! $rma ) self::redirect( 'lookup', null );
        $order = $rma->order();
        if ( ! $order ) self::redirect( 'lookup', null, [ 'error' => 'order_missing' ] );

        $picked_ids = isset( $_POST['items'] ) && is_array( $_POST['items'] )
            ? array_map( 'intval', $_POST['items'] )
            : [];

        if ( empty( $picked_ids ) ) {
            self::redirect( 'items', $rma, [ 'error' => 'no_items' ] );
        }

        $items = [];
        foreach ( $order->get_items() as $item_id => $order_item ) {
            if ( ! in_array( $item_id, $picked_ids, true ) ) continue;
            $product = $order_item->get_product();
            if ( ! $product ) continue;

            $items[] = [
                'order_item_id' => (int) $item_id,
                'product_id'    => (int) $order_item->get_product_id(),
                'variation_id'  => (int) $order_item->get_variation_id(),
                'name'          => (string) $order_item->get_name(),
                'quantity'      => (int) $order_item->get_quantity(),
                'price'         => (float) ( $order_item->get_total() / max( 1, $order_item->get_quantity() ) ),
                'sku'           => (string) $product->get_sku(),
                'reason'        => '',
                'note'          => '',
            ];
        }
        if ( empty( $items ) ) self::redirect( 'items', $rma, [ 'error' => 'no_items' ] );

        $rma->set_items( $items );
        self::redirect( 'reasons', $rma );
    }

    private static function post_reasons( ?RMA $rma ) : void {
        if ( ! $rma ) self::redirect( 'lookup', null );

        $reasons = isset( $_POST['reasons'] ) && is_array( $_POST['reasons'] ) ? wp_unslash( $_POST['reasons'] ) : [];
        $notes   = isset( $_POST['notes'] )   && is_array( $_POST['notes'] )   ? wp_unslash( $_POST['notes'] )   : [];
        $valid_slugs = array_column( (array) Settings::get( 'reasons', [] ), 'slug' );
        $items = $rma->items();

        foreach ( $items as &$item ) {
            $key  = (string) $item['order_item_id'];
            $slug = isset( $reasons[ $key ] ) ? sanitize_key( $reasons[ $key ] ) : '';
            $item['reason'] = in_array( $slug, $valid_slugs, true ) ? $slug : '';
            $item['note']   = isset( $notes[ $key ] ) ? sanitize_textarea_field( $notes[ $key ] ) : '';
        }
        unset( $item );

        $reasons_config = (array) Settings::get( 'reasons', [] );
        $reason_lookup  = [];
        foreach ( $reasons_config as $r ) $reason_lookup[ $r['slug'] ] = $r;

        foreach ( $items as $item ) {
            if ( ! $item['reason'] ) {
                $rma->set_items( $items );
                self::redirect( 'reasons', $rma, [ 'error' => 'reason_required' ] );
            }
            if ( ! empty( $reason_lookup[ $item['reason'] ]['requires_note'] ) && ! $item['note'] ) {
                $rma->set_items( $items );
                self::redirect( 'reasons', $rma, [ 'error' => 'note_required' ] );
            }
        }

        $rma->set_items( $items );
        // Jump straight to submission — Lite has no resolution picker.
        $rma->transition( 'submitted' );
        do_action( 'grlite_rma_submitted', $rma );

        self::redirect( 'confirmation', $rma );
    }

    public static function redirect( string $step, ?RMA $rma, array $extra = [] ) : void {
        $args = [ 'step' => $step ];
        if ( $rma ) $args['rma'] = $rma->token();
        $args = array_merge( $args, $extra );
        wp_safe_redirect( add_query_arg( $args, Portal_Shortcode::base_url() ) );
        exit;
    }

    /* ─────── Rendering ─────── */

    private static function render_step_inline( string $step, ?RMA $rma ) : void {
        $errors   = isset( $_GET['error'] ) ? (array) $_GET['error'] : [];
        $errors   = array_map( 'sanitize_key', (array) wp_unslash( $errors ) );
        $settings = Settings::all();
        require GRLITE_PLUGIN_DIR . 'templates/portal-shell.php';
    }

    /* ─────── Helpers ─────── */

    private static function find_order( string $order_number, string $email ) : ?\WC_Order {
        $cleaned = ltrim( trim( $order_number ), '#' );

        $order = null;
        if ( ctype_digit( $cleaned ) ) {
            $order = wc_get_order( (int) $cleaned );
        }
        $order = apply_filters( 'grlite_resolve_order', $order, $cleaned, $email );
        if ( ! $order instanceof \WC_Order ) return null;

        if ( strtolower( (string) $order->get_billing_email() ) !== strtolower( $email ) ) {
            return null;
        }
        return $order;
    }
}
