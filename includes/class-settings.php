<?php
/**
 * Plugin settings — Lite edition.
 *
 * Simpler surface than Pro: no store-credit, no email templates,
 * no shipping-fee default, no white-label.
 *
 * @package GorillaReturnsLite
 */

namespace GR_Lite;

defined( 'ABSPATH' ) || exit;

class Settings {

    const OPTION_KEY = 'grlite_settings';

    public static function defaults() : array {
        return [
            // How many days from completion a customer can file a return.
            'return_window_days' => 30,

            // Which Woo order statuses are eligible for returns. Covers
            // the common out-of-the-box Woo + tracker-plugin statuses.
            'eligible_order_statuses' => [ 'completed', 'processing', 'delivered', 'shipped' ],

            // The reasons list the customer picks from. One row per
            // reason: slug / label / requires_note.
            'reasons' => [
                [ 'slug' => 'wrong-size',  'label' => "Doesn't fit",            'requires_note' => false ],
                [ 'slug' => 'defective',   'label' => 'Defective or damaged',   'requires_note' => true  ],
                [ 'slug' => 'wrong-item',  'label' => 'Wrong item shipped',     'requires_note' => true  ],
                [ 'slug' => 'not-as-desc', 'label' => 'Not as described',       'requires_note' => true  ],
                [ 'slug' => 'changed-mind','label' => "Changed my mind",        'requires_note' => false ],
            ],

            // Shown above the lookup form.
            'lookup_intro' => '',

            // Optional support email surfaced in the portal footer.
            'support_email' => '',

            // Enable / disable the portal entirely without deleting the page.
            'portal_enabled' => true,
        ];
    }

    public static function all() : array {
        $stored = get_option( self::OPTION_KEY, [] );
        $defaults = self::defaults();
        return is_array( $stored ) ? array_replace_recursive( $defaults, $stored ) : $defaults;
    }

    public static function get( string $key, $fallback = null ) {
        $all = self::all();
        return $all[ $key ] ?? $fallback;
    }

    public static function set( string $key, $value ) : void {
        $all = self::all();
        $all[ $key ] = $value;
        update_option( self::OPTION_KEY, $all, false );
    }

    public static function save( array $all ) : void {
        update_option( self::OPTION_KEY, $all, false );
    }

    public static function order_eligible_status( \WC_Order $order ) : bool {
        $allowed = self::get( 'eligible_order_statuses', [ 'completed', 'processing', 'delivered', 'shipped' ] );
        return in_array( $order->get_status(), (array) $allowed, true );
    }

    public static function order_within_window( \WC_Order $order ) : bool {
        $window = (int) self::get( 'return_window_days', 30 );
        if ( $window <= 0 ) return true; // unlimited
        $completed = $order->get_date_completed() ?: $order->get_date_created();
        if ( ! $completed ) return true;
        $cutoff = $completed->getTimestamp() + ( $window * DAY_IN_SECONDS );
        return time() <= $cutoff;
    }
}
