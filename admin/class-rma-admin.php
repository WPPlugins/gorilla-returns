<?php
/**
 * RMA admin — Lite edition.
 *
 * Handles the Returns menu item, the RMA list table, the detail
 * view, and the approve/reject/complete action handlers.
 *
 * @package GorillaReturnsLite
 */

namespace GR_Lite\Admin;

use GR_Lite\RMA;
use GR_Lite\RMA_Database;

defined( 'ABSPATH' ) || exit;

class RMA_Admin {

    const PAGE_SLUG = 'grlite-rmas';

    public static function boot() : void {
        add_action( 'admin_menu',    [ __CLASS__, 'register_page' ] );
        add_action( 'admin_notices', [ __CLASS__, 'render_pending_notice' ] );
        add_action( 'admin_post_grlite_rma_approve',       [ __CLASS__, 'handle_approve' ] );
        add_action( 'admin_post_grlite_rma_reject',        [ __CLASS__, 'handle_reject' ] );
        add_action( 'admin_post_grlite_rma_complete',      [ __CLASS__, 'handle_complete' ] );
        add_action( 'admin_post_grlite_rma_save_notes',    [ __CLASS__, 'handle_save_notes' ] );
        add_action( 'admin_post_grlite_dismiss_notice',    [ __CLASS__, 'handle_dismiss_notice' ] );
    }

    public static function register_page() : void {
        $pending = self::pending_count();
        $label   = __( 'Returns', 'gorilla-returns' );
        if ( $pending > 0 ) {
            $label .= sprintf( ' <span class="awaiting-mod">%d</span>', $pending );
        }
        add_menu_page(
            __( 'Returns', 'gorilla-returns' ),
            $label,
            'manage_woocommerce',
            self::PAGE_SLUG,
            [ __CLASS__, 'render' ],
            'dashicons-image-rotate',
            56
        );
    }

    public static function pending_count() : int {
        $cached = get_transient( 'grlite_pending_count' );
        if ( $cached !== false ) return (int) $cached;
        $count = RMA_Database::count_for_admin( [ 'status' => 'submitted' ] );
        set_transient( 'grlite_pending_count', $count, 30 );
        return $count;
    }

    public static function render_pending_notice() : void {
        if ( ! current_user_can( 'manage_woocommerce' ) ) return;
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( $screen && strpos( (string) $screen->id, self::PAGE_SLUG ) !== false ) return;

        $dismiss_key = 'grlite_dismiss_' . get_current_user_id();
        if ( get_transient( $dismiss_key ) ) return;

        $count = self::pending_count();
        if ( $count < 1 ) return;

        $list_url = add_query_arg( [ 'page' => self::PAGE_SLUG, 'status' => 'submitted' ], admin_url( 'admin.php' ) );
        $dismiss_url = wp_nonce_url(
            add_query_arg( [ 'action' => 'grlite_dismiss_notice' ], admin_url( 'admin-post.php' ) ),
            'grlite_dismiss_notice'
        );

        printf(
            '<div class="notice notice-info is-dismissible" style="border-left-color:#2563eb"><p><strong>%s</strong>&nbsp;&nbsp;<a href="%s" class="button button-primary button-small">%s</a><a href="%s" style="margin-left:12px;font-size:12px;color:#6b7280;text-decoration:none">%s</a></p></div>',
            esc_html( sprintf(
                /* translators: %d: number of pending returns */
                _n( '%d new return request needs your review', '%d new return requests need your review', $count, 'gorilla-returns' ),
                $count
            ) ),
            esc_url( $list_url ),
            esc_html__( 'Review returns', 'gorilla-returns' ),
            esc_url( $dismiss_url ),
            esc_html__( 'Dismiss for 1 hour', 'gorilla-returns' )
        );
    }

    public static function handle_dismiss_notice() : void {
        if ( ! current_user_can( 'manage_woocommerce' ) ) wp_die( 'Insufficient permissions.' );
        check_admin_referer( 'grlite_dismiss_notice' );
        set_transient( 'grlite_dismiss_' . get_current_user_id(), 1, HOUR_IN_SECONDS );
        wp_safe_redirect( wp_get_referer() ?: admin_url() );
        exit;
    }

    public static function render() : void {
        if ( ! current_user_can( 'manage_woocommerce' ) ) wp_die( 'Insufficient permissions.' );

        $view = isset( $_GET['view'] ) ? sanitize_key( $_GET['view'] ) : 'list';
        if ( $view === 'detail' && isset( $_GET['rma'] ) ) {
            $rma = RMA::from_token( sanitize_text_field( wp_unslash( $_GET['rma'] ) ) );
            if ( $rma ) {
                self::render_detail( $rma );
                return;
            }
        }
        self::render_list();
    }

    /* ─────────────── List ─────────────── */

    private static function render_list() : void {
        $status   = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : '';
        $search   = isset( $_GET['s'] )      ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
        $page     = max( 1, isset( $_GET['paged'] ) ? (int) $_GET['paged'] : 1 );
        $per_page = 25;
        $offset   = ( $page - 1 ) * $per_page;

        $rows  = RMA_Database::list_for_admin( compact( 'status', 'search', 'per_page', 'offset' ) );
        $total = RMA_Database::count_for_admin( compact( 'status', 'search' ) );

        echo '<div class="wrap">';
        Admin_UI::header(
            __( 'Return requests', 'gorilla-returns' ),
            'Gorilla Returns',
            [
                [ 'label' => __( 'Help', 'gorilla-returns' ),     'url' => admin_url( 'admin.php?page=grlite-help' ),     'icon' => 'dashicons-sos' ],
                [ 'label' => __( 'Settings', 'gorilla-returns' ), 'url' => admin_url( 'admin.php?page=grlite-settings' ), 'icon' => 'dashicons-admin-settings', 'primary' => true ],
            ]
        );

        self::render_stats_strip();
        Admin_UI::upsell_panel();

        // Flash-message read from redirect params. No nonce needed here —
        // this is display-only state from our own redirect, not a data
        // mutation. Capability gate on this screen is manage_woocommerce.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( ! empty( $_GET['grlite_msg'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $type = ! empty( $_GET['grlite_err'] ) ? 'error' : 'success';
            printf( '<div class="notice notice-%s is-dismissible" style="margin:0 20px 16px 2px"><p>%s</p></div>',
                esc_attr( $type ),
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                esc_html( sanitize_text_field( wp_unslash( $_GET['grlite_msg'] ) ) )
            );
        }

        echo '<div class="grlite-card">';
        echo '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;gap:12px;flex-wrap:wrap">';
        echo '<h2 style="margin:0">' . esc_html__( 'All return requests', 'gorilla-returns' ) . '</h2>';
        echo '<form method="get" style="margin:0"><input type="hidden" name="page" value="' . esc_attr( self::PAGE_SLUG ) . '">';
        printf(
            '<input type="search" name="s" value="%s" placeholder="%s" style="min-width:240px">',
            esc_attr( $search ),
            esc_attr__( 'Search email, token, order #', 'gorilla-returns' )
        );
        submit_button( __( 'Search', 'gorilla-returns' ), 'secondary', '', false );
        echo '</form>';
        echo '</div>';

        $statuses = [ '' => __( 'All', 'gorilla-returns' ) ] + RMA::STATUSES;
        echo '<ul class="subsubsub" style="margin-top:0;margin-bottom:12px">';
        $first = true;
        foreach ( $statuses as $slug => $label ) {
            $url = add_query_arg( array_filter( [ 'page' => self::PAGE_SLUG, 'status' => $slug ?: null ] ), admin_url( 'admin.php' ) );
            $is_current = ( $status === $slug );
            $sep = $first ? '' : ' | ';
            printf(
                '<li>%s<a href="%s"%s>%s</a></li>',
                esc_html( $sep ),
                esc_url( $url ),
                $is_current ? ' class="current"' : '',
                esc_html( $label )
            );
            $first = false;
        }
        echo '</ul>';

        if ( ! $rows ) {
            echo '<div class="grlite-empty">';
            echo '<span class="dashicons dashicons-image-rotate"></span>';
            echo '<h3>' . esc_html__( 'No return requests yet', 'gorilla-returns' ) . '</h3>';
            echo '<p>' . esc_html__( 'When customers file a return through your portal, it\'ll appear here.', 'gorilla-returns' ) . '</p>';
            $portal_url = get_permalink( (int) get_option( 'grlite_portal_page_id', 0 ) ) ?: home_url( '/returns/' );
            printf( '<p style="margin-top:16px"><a href="%s" target="_blank" class="button">%s</a></p>',
                esc_url( $portal_url ),
                esc_html__( 'View portal', 'gorilla-returns' )
            );
            echo '</div></div></div>';
            return;
        }

        echo '<table class="wp-list-table widefat fixed striped">';
        echo '<thead><tr>';
        echo '<th>' . esc_html__( 'RMA', 'gorilla-returns' ) . '</th>';
        echo '<th>' . esc_html__( 'Order', 'gorilla-returns' ) . '</th>';
        echo '<th>' . esc_html__( 'Customer', 'gorilla-returns' ) . '</th>';
        echo '<th>' . esc_html__( 'Status', 'gorilla-returns' ) . '</th>';
        echo '<th>' . esc_html__( 'Items', 'gorilla-returns' ) . '</th>';
        echo '<th>' . esc_html__( 'Submitted', 'gorilla-returns' ) . '</th>';
        echo '<th></th>';
        echo '</tr></thead><tbody>';

        foreach ( $rows as $row ) {
            $rma   = new RMA( $row );
            $items = $rma->items();
            $url   = add_query_arg( [ 'page' => self::PAGE_SLUG, 'view' => 'detail', 'rma' => $rma->token() ], admin_url( 'admin.php' ) );
            echo '<tr>';
            printf( '<td><code style="font-size:11px">%s</code></td>', esc_html( substr( $rma->token(), 0, 14 ) ) );
            printf( '<td>#%d</td>', (int) $rma->order_id() );
            printf( '<td>%s</td>', esc_html( $rma->email() ) );
            printf( '<td><span class="grlite-status grlite-status-%s">%s</span></td>', esc_attr( $rma->status() ), esc_html( $rma->status_label() ) );
            printf( '<td>%d × items, %s</td>',
                (int) array_sum( array_column( $items, 'quantity' ) ),
                wp_kses_post( wc_price( $rma->total_value() ) )
            );
            printf( '<td>%s</td>', esc_html( $row->submitted_at ?: '—' ) );
            printf( '<td><a class="button button-small" href="%s">%s</a></td>', esc_url( $url ), esc_html__( 'View', 'gorilla-returns' ) );
            echo '</tr>';
        }
        echo '</tbody></table>';

        $total_pages = (int) ceil( $total / $per_page );
        if ( $total_pages > 1 ) {
            $base = add_query_arg( array_filter( [ 'page' => self::PAGE_SLUG, 'status' => $status ?: null, 's' => $search ?: null ] ), admin_url( 'admin.php' ) );
            echo '<div class="tablenav"><div class="tablenav-pages">';
            // paginate_links returns HTML (anchor tags with escaped URLs);
            // allow the full post-tag set so none of the generated markup
            // is stripped.
            echo wp_kses_post( paginate_links( [
                'base'    => $base . '%_%',
                'format'  => '&paged=%#%',
                'current' => $page,
                'total'   => $total_pages,
            ] ) );
            echo '</div></div>';
        }

        // Status-badge styles are enqueued through assets/admin.css
        // (see Admin_UI::enqueue). No inline <style> here.

        echo '</div>'; // .grlite-card
        echo '</div>'; // .wrap
    }

    private static function render_stats_strip() : void {
        $pending   = RMA_Database::count_for_admin( [ 'status' => 'submitted' ] );
        $approved  = RMA_Database::count_for_admin( [ 'status' => 'approved' ] );
        $completed = RMA_Database::count_for_admin( [ 'status' => 'completed' ] );
        $total     = RMA_Database::count_for_admin( [] );

        $link = function( string $status, string $html ) {
            $url = $status === ''
                ? add_query_arg( [ 'page' => self::PAGE_SLUG ], admin_url( 'admin.php' ) )
                : add_query_arg( [ 'page' => self::PAGE_SLUG, 'status' => $status ], admin_url( 'admin.php' ) );
            return sprintf( '<a href="%s" style="text-decoration:none">%s</a>', esc_url( $url ), $html );
        };

        // Allowed tags for stat-tile markup — nothing user-supplied flows
        // into these strings; they're built from literals and already-
        // escaped values.
        $allowed_tiles = [
            'a'    => [ 'href' => [], 'style' => [] ],
            'div'  => [ 'class' => [], 'style' => [] ],
        ];

        echo '<div class="grlite-stats">';
        echo wp_kses( $link( 'submitted',
            '<div class="grlite-stat is-highlight">'
            . '<div class="grlite-stat-label">' . esc_html__( 'Needs your review', 'gorilla-returns' ) . '</div>'
            . '<div class="grlite-stat-value">' . (int) $pending . '</div>'
            . '<div class="grlite-stat-sub">' . esc_html( sprintf(
                /* translators: %d: number of return requests waiting for review */
                _n( '%d request waiting', '%d requests waiting', $pending, 'gorilla-returns' ),
                $pending
            ) ) . '</div>'
            . '</div>'
        ), $allowed_tiles );
        echo wp_kses( $link( 'approved',
            '<div class="grlite-stat">'
            . '<div class="grlite-stat-label">' . esc_html__( 'In progress', 'gorilla-returns' ) . '</div>'
            . '<div class="grlite-stat-value" style="color:#0369a1">' . (int) $approved . '</div>'
            . '<div class="grlite-stat-sub">' . esc_html__( 'Approved, awaiting return', 'gorilla-returns' ) . '</div>'
            . '</div>'
        ), $allowed_tiles );
        echo wp_kses( $link( 'completed',
            '<div class="grlite-stat">'
            . '<div class="grlite-stat-label">' . esc_html__( 'Completed', 'gorilla-returns' ) . '</div>'
            . '<div class="grlite-stat-value" style="color:#166534">' . (int) $completed . '</div>'
            . '<div class="grlite-stat-sub">' . esc_html__( 'All-time', 'gorilla-returns' ) . '</div>'
            . '</div>'
        ), $allowed_tiles );
        echo wp_kses( $link( '',
            '<div class="grlite-stat">'
            . '<div class="grlite-stat-label">' . esc_html__( 'Total requests', 'gorilla-returns' ) . '</div>'
            . '<div class="grlite-stat-value">' . (int) $total . '</div>'
            . '<div class="grlite-stat-sub">' . esc_html__( 'Across all statuses', 'gorilla-returns' ) . '</div></div>'
        ), $allowed_tiles );
        echo '</div>';
    }

    /* ─────────────── Detail ─────────────── */

    private static function render_detail( RMA $rma ) : void {
        $row    = $rma->row;
        $order  = $rma->order();
        $items  = $rma->items();
        $back_url = add_query_arg( [ 'page' => self::PAGE_SLUG ], admin_url( 'admin.php' ) );

        echo '<div class="wrap">';
        Admin_UI::header( 'RMA ' . $rma->token(), __( 'Return request', 'gorilla-returns' ), [
            [ 'label' => __( 'Back to all returns', 'gorilla-returns' ), 'url' => $back_url, 'icon' => 'dashicons-arrow-left-alt2' ],
        ] );

        // Flash-message read from our own redirect params. Display-only,
        // no data mutation, screen gated by manage_woocommerce.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( ! empty( $_GET['grlite_msg'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $type = ! empty( $_GET['grlite_err'] ) ? 'error' : 'success';
            printf( '<div class="notice notice-%s is-dismissible" style="margin:0 20px 16px 2px"><p>%s</p></div>',
                esc_attr( $type ),
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                esc_html( sanitize_text_field( wp_unslash( $_GET['grlite_msg'] ) ) )
            );
        }

        echo '<div style="display:grid;grid-template-columns:2fr 1fr;gap:20px;margin:0 20px 20px 2px">';

        // Left column.
        echo '<div>';
        self::render_items_card( $rma, $items );
        self::render_actions_card( $rma );
        self::render_notes_card( $rma );
        echo '</div>';

        // Right column.
        echo '<div>';
        self::render_customer_card( $rma, $order );
        self::render_status_card( $rma );
        // No upsell panel on the RMA detail screen — this is a workflow
        // page where the merchant is actively processing a return. The
        // upsell panel appears on the RMA list, Settings, and Help pages
        // instead, which is where a merchant might realistically browse.
        echo '</div>';

        echo '</div>'; // grid
        echo '</div>'; // wrap

        // Status-badge styles are enqueued through assets/admin.css
        // (see Admin_UI::enqueue). No inline <style> here.
    }

    private static function render_items_card( RMA $rma, array $items ) : void {
        echo '<div class="grlite-card" style="margin:0 0 20px">';
        echo '<h2 style="margin-top:0">' . esc_html__( 'Items requested for return', 'gorilla-returns' ) . '</h2>';
        echo '<table class="wp-list-table widefat striped"><thead><tr>';
        echo '<th>' . esc_html__( 'Item', 'gorilla-returns' ) . '</th>';
        echo '<th>' . esc_html__( 'Qty', 'gorilla-returns' ) . '</th>';
        echo '<th>' . esc_html__( 'Reason', 'gorilla-returns' ) . '</th>';
        echo '<th>' . esc_html__( 'Note', 'gorilla-returns' ) . '</th>';
        echo '<th>' . esc_html__( 'Value', 'gorilla-returns' ) . '</th>';
        echo '</tr></thead><tbody>';
        foreach ( $items as $i ) {
            echo '<tr>';
            printf( '<td><strong>%s</strong>%s</td>',
                esc_html( $i['name'] ),
                ! empty( $i['sku'] ) ? '<br><small>SKU: ' . esc_html( $i['sku'] ) . '</small>' : ''
            );
            printf( '<td>%d</td>', (int) $i['quantity'] );
            printf( '<td>%s</td>', esc_html( $i['reason'] ?: '—' ) );
            printf( '<td>%s</td>', esc_html( $i['note']   ?: '—' ) );
            printf( '<td>%s</td>', wp_kses_post( wc_price( (float) ( $i['price'] ?? 0 ) * (int) $i['quantity'] ) ) );
            echo '</tr>';
        }
        echo '</tbody></table>';
        echo '</div>';
    }

    private static function render_actions_card( RMA $rma ) : void {
        $status = $rma->status();
        $admin  = admin_url( 'admin-post.php' );
        $token  = $rma->token();

        $form = function( $action, $button, $class = 'primary', $extra = [] ) use ( $admin, $token ) {
            echo '<form method="post" action="' . esc_url( $admin ) . '" style="display:inline-block;margin-right:8px">';
            wp_nonce_field( 'grlite_rma_action' );
            echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
            echo '<input type="hidden" name="rma" value="' . esc_attr( $token ) . '">';
            submit_button( $button, $class, 'submit', false, $extra );
            echo '</form>';
        };

        echo '<div class="grlite-card" style="margin:0 0 20px">';
        echo '<h2 style="margin-top:0">' . esc_html__( 'Actions', 'gorilla-returns' ) . '</h2>';

        if ( $status === 'submitted' ) {
            $form( 'grlite_rma_approve',  __( 'Approve', 'gorilla-returns' ), 'primary' );
            $form( 'grlite_rma_reject',   __( 'Reject', 'gorilla-returns' ),  'delete', [ 'onclick' => "return confirm('" . esc_js( __( 'Reject this return? The customer will be notified.', 'gorilla-returns' ) ) . "')" ] );
        } elseif ( $status === 'approved' ) {
            $form( 'grlite_rma_complete', __( 'Mark completed', 'gorilla-returns' ), 'primary' );
            echo '<p class="description" style="margin-top:16px">' . esc_html__( 'Mark complete once you\'ve received the physical return and issued the refund in WooCommerce.', 'gorilla-returns' ) . '</p>';
        } elseif ( $status === 'completed' ) {
            echo '<p>' . esc_html__( 'This RMA is complete. No further actions.', 'gorilla-returns' ) . '</p>';
        } else {
            printf( '<p>%s</p>', esc_html( sprintf(
                /* translators: %s: current status label */
                __( 'This RMA was %s.', 'gorilla-returns' ),
                $rma->status_label()
            ) ) );
        }
        echo '</div>';
    }

    private static function render_notes_card( RMA $rma ) : void {
        $row = $rma->row;
        echo '<div class="grlite-card" style="margin:0">';
        echo '<h2 style="margin-top:0">' . esc_html__( 'Internal notes', 'gorilla-returns' ) . '</h2>';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        wp_nonce_field( 'grlite_rma_action' );
        echo '<input type="hidden" name="action" value="grlite_rma_save_notes">';
        echo '<input type="hidden" name="rma" value="' . esc_attr( $rma->token() ) . '">';
        echo '<textarea name="internal_notes" rows="4" style="width:100%" placeholder="' . esc_attr__( 'Notes only visible to you.', 'gorilla-returns' ) . '">' . esc_textarea( (string) ( $row->internal_notes ?? '' ) ) . '</textarea>';
        submit_button( __( 'Save notes', 'gorilla-returns' ), 'secondary', 'submit', false );
        echo '</form>';
        echo '</div>';
    }

    private static function render_customer_card( RMA $rma, $order ) : void {
        echo '<div class="grlite-card" style="margin:0 0 20px">';
        echo '<h2 style="margin-top:0">' . esc_html__( 'Customer & order', 'gorilla-returns' ) . '</h2>';

        if ( $order ) {
            $first = trim( (string) $order->get_billing_first_name() );
            $last  = trim( (string) $order->get_billing_last_name() );
            $name  = trim( $first . ' ' . $last );
            $phone = trim( (string) $order->get_billing_phone() );
            $ship  = trim( $order->get_formatted_shipping_address() );

            if ( $name ) printf( '<p style="margin:0 0 4px"><strong>%s</strong></p>', esc_html( $name ) );
            printf( '<p style="margin:0 0 4px"><a href="mailto:%1$s">%1$s</a></p>', esc_attr( $rma->email() ) );
            if ( $phone ) printf( '<p style="margin:0 0 12px"><a href="tel:%s">%s</a></p>', esc_attr( preg_replace( '/[^\d+]/', '', $phone ) ), esc_html( $phone ) );
            if ( $ship ) {
                echo '<p style="margin:12px 0 4px"><strong>' . esc_html__( 'Ship to', 'gorilla-returns' ) . '</strong></p>';
                printf( '<p style="margin:0 0 12px;line-height:1.5">%s</p>', wp_kses_post( $ship ) );
            }

            echo '<hr style="border:0;border-top:1px solid #e5e7eb;margin:12px 0">';
            printf( '<p style="margin:0 0 4px"><strong>' . esc_html__( 'Order:', 'gorilla-returns' ) . '</strong> <a href="%s">#%s</a></p>',
                esc_url( $order->get_edit_order_url() ),
                esc_html( $order->get_order_number() )
            );
            printf( '<p style="margin:0 0 4px"><strong>' . esc_html__( 'Order total:', 'gorilla-returns' ) . '</strong> %s</p>', wp_kses_post( $order->get_formatted_order_total() ) );
            printf( '<p style="margin:0"><strong>' . esc_html__( 'Return value:', 'gorilla-returns' ) . '</strong> %s</p>', wp_kses_post( wc_price( $rma->total_value() ) ) );
        } else {
            printf( '<p><strong>' . esc_html__( 'Email:', 'gorilla-returns' ) . '</strong> <a href="mailto:%1$s">%1$s</a></p>', esc_attr( $rma->email() ) );
            echo '<p><em>' . esc_html__( 'Original order not found.', 'gorilla-returns' ) . '</em></p>';
        }
        echo '</div>';
    }

    private static function render_status_card( RMA $rma ) : void {
        $row = $rma->row;
        echo '<div class="grlite-card" style="margin:0 0 20px">';
        echo '<h2 style="margin-top:0">' . esc_html__( 'Status', 'gorilla-returns' ) . '</h2>';
        printf( '<p><span class="grlite-status grlite-status-%s">%s</span></p>', esc_attr( $rma->status() ), esc_html( $rma->status_label() ) );
        printf( '<p><strong>' . esc_html__( 'Submitted:', 'gorilla-returns' ) . '</strong> %s</p>', esc_html( $row->submitted_at ?: '—' ) );
        printf( '<p><strong>' . esc_html__( 'Approved:', 'gorilla-returns' ) . '</strong> %s</p>',  esc_html( $row->approved_at  ?: '—' ) );
        printf( '<p><strong>' . esc_html__( 'Completed:', 'gorilla-returns' ) . '</strong> %s</p>', esc_html( $row->completed_at ?: '—' ) );
        echo '</div>';
    }

    /* ─────────────── Handlers ─────────────── */

    private static function verify_action_request() : RMA {
        if ( ! current_user_can( 'manage_woocommerce' ) ) wp_die( 'Insufficient permissions.' );
        check_admin_referer( 'grlite_rma_action' );
        $token = isset( $_POST['rma'] ) ? sanitize_text_field( wp_unslash( $_POST['rma'] ) ) : '';
        $rma   = RMA::from_token( $token );
        if ( ! $rma ) wp_die( 'RMA not found.' );
        return $rma;
    }

    public static function handle_approve() : void {
        $rma = self::verify_action_request();
        $rma->transition( 'approved' );
        self::redirect_to_detail( $rma, __( 'RMA approved. Customer will be notified.', 'gorilla-returns' ), false );
    }

    public static function handle_reject() : void {
        $rma = self::verify_action_request();
        $rma->transition( 'rejected' );
        self::redirect_to_detail( $rma, __( 'RMA rejected. Customer will be notified.', 'gorilla-returns' ), false );
    }

    public static function handle_complete() : void {
        $rma = self::verify_action_request();
        $rma->transition( 'completed' );
        self::redirect_to_detail( $rma, __( 'RMA marked complete. Customer will be notified.', 'gorilla-returns' ), false );
    }

    public static function handle_save_notes() : void {
        $rma = self::verify_action_request();
        $notes = isset( $_POST['internal_notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['internal_notes'] ) ) : '';
        RMA_Database::update( $rma->id(), [ 'internal_notes' => $notes ] );
        self::redirect_to_detail( $rma, __( 'Notes saved.', 'gorilla-returns' ), false );
    }

    private static function redirect_to_detail( RMA $rma, string $msg, bool $is_error ) : void {
        wp_safe_redirect( add_query_arg( [
            'page'       => self::PAGE_SLUG,
            'view'       => 'detail',
            'rma'        => $rma->token(),
            'grlite_msg' => rawurlencode( $msg ),
            'grlite_err' => $is_error ? 1 : 0,
        ], admin_url( 'admin.php' ) ) );
        exit;
    }
}
