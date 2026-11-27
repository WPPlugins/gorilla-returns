<?php
/**
 * RMA model — Lite edition.
 *
 * Thin wrapper around a DB row with the helpers the admin and
 * portal need. Lite always resolves to refund so there's no
 * resolution-picker logic; the full state machine is just:
 *
 *   draft → submitted → approved → completed
 *   draft → (abandoned)
 *   submitted → rejected
 *   any → cancelled
 *
 * @package GorillaReturnsLite
 */

namespace GR_Lite;

defined( 'ABSPATH' ) || exit;

class RMA {

    const STATUSES = [
        'submitted' => 'Submitted',
        'approved'  => 'Approved',
        'completed' => 'Completed',
        'rejected'  => 'Rejected',
        'cancelled' => 'Cancelled',
    ];

    public $row;

    public function __construct( $row ) {
        $this->row = $row;
    }

    public static function from_token( string $token ) : ?self {
        $row = RMA_Database::find_by_token( $token );
        return $row ? new self( $row ) : null;
    }

    public function id() : int               { return (int) $this->row->id; }
    public function token() : string         { return (string) $this->row->token; }
    public function order_id() : int         { return (int) $this->row->order_id; }
    public function email() : string         { return (string) $this->row->customer_email; }
    public function status() : string        { return (string) $this->row->status; }
    public function status_label() : string  { return self::STATUSES[ $this->status() ] ?? ucfirst( $this->status() ); }

    public function order() {
        return wc_get_order( $this->order_id() );
    }

    public function items() : array {
        $raw = $this->row->items_json ?? '';
        $decoded = $raw ? json_decode( $raw, true ) : [];
        return is_array( $decoded ) ? $decoded : [];
    }

    public function set_items( array $items ) : void {
        RMA_Database::update( $this->id(), [ 'items_json' => wp_json_encode( $items ) ] );
        $this->refresh();
    }

    public function transition( string $to_status ) : void {
        $fields = [ 'status' => $to_status ];
        $now    = current_time( 'mysql' );
        if ( $to_status === 'submitted' && empty( $this->row->submitted_at ) ) {
            $fields['submitted_at'] = $now;
        }
        if ( $to_status === 'approved' && empty( $this->row->approved_at ) ) {
            $fields['approved_at'] = $now;
        }
        if ( $to_status === 'completed' && empty( $this->row->completed_at ) ) {
            $fields['completed_at'] = $now;
        }
        RMA_Database::update( $this->id(), $fields );
        $this->refresh();

        // Invalidate pending count cache so the admin badge updates.
        delete_transient( 'grlite_pending_count' );

        do_action( 'grlite_rma_status_changed', $this, $to_status );
    }

    public function total_value() : float {
        $total = 0;
        foreach ( $this->items() as $item ) {
            $total += (float) ( $item['price'] ?? 0 ) * (int) ( $item['quantity'] ?? 1 );
        }
        return round( $total, 2 );
    }

    public function refresh() : void {
        $this->row = RMA_Database::find( $this->id() );
    }

    public function portal_url( string $step = '' ) : string {
        $base = Portal_Shortcode::base_url();
        $args = [ 'rma' => $this->token() ];
        if ( $step ) $args['step'] = $step;
        return add_query_arg( $args, $base );
    }
}
