<?php
/**
 * RMA database layer — Lite edition.
 *
 * Simpler schema than Pro: no store-credit columns, no label columns,
 * no photo column, no admin-email history. Just the essentials needed
 * to track a refund-resolution return from submission to completion.
 *
 * Status progression: draft → submitted → approved → completed, with
 * rejected / cancelled as side states.
 *
 * Notes on PHPCS annotations: this file interpolates the table name
 * (prefix + 'grlite_rmas') into SQL strings because WordPress's
 * $wpdb->prepare() doesn't support %i placeholders on all supported
 * versions. Every SQL string is built from constants we control —
 * nothing user-supplied flows into the query structure — but the
 * static scanner can't tell, so we annotate.
 *
 * @package GorillaReturnsLite
 */

namespace GR_Lite;

defined( 'ABSPATH' ) || exit;

class RMA_Database {

    const DB_VERSION = '1.0.0';

    public static function table() : string {
        global $wpdb;
        return $wpdb->prefix . 'grlite_rmas';
    }

    public static function install() : void {
        global $wpdb;
        $table    = self::table();
        $charset  = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            token VARCHAR(32) NOT NULL,
            order_id BIGINT UNSIGNED NOT NULL,
            customer_email VARCHAR(190) NOT NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'draft',
            items_json LONGTEXT DEFAULT NULL,
            internal_notes LONGTEXT DEFAULT NULL,
            submitted_at DATETIME DEFAULT NULL,
            approved_at DATETIME DEFAULT NULL,
            completed_at DATETIME DEFAULT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY token (token),
            KEY order_id (order_id),
            KEY customer_email (customer_email),
            KEY status (status)
        ) {$charset};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
        update_option( 'grlite_rma_db_version', self::DB_VERSION );
    }

    public static function find( int $id ) {
        global $wpdb;
        $table = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );
    }

    public static function find_by_token( string $token ) {
        global $wpdb;
        $table = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE token = %s", $token ) );
    }

    public static function find_open_for_order( int $order_id ) : array {
        global $wpdb;
        $table = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$table} WHERE order_id = %d AND status NOT IN ('cancelled','rejected') ORDER BY id DESC",
            $order_id
        ) );
        return $rows ?: [];
    }

    public static function list_for_admin( array $args = [] ) : array {
        global $wpdb;
        $args = wp_parse_args( $args, [
            'status'   => '',
            'search'   => '',
            'per_page' => 25,
            'offset'   => 0,
        ] );

        $where  = [ '1=1' ];
        $params = [];
        if ( $args['status'] ) {
            $where[]  = 'status = %s';
            $params[] = $args['status'];
        }
        if ( $args['search'] ) {
            $where[]  = '(customer_email LIKE %s OR token LIKE %s OR order_id = %d)';
            $like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = (int) $args['search'];
        }

        $table = self::table();
        $sql   = "SELECT * FROM {$table} WHERE " . implode( ' AND ', $where )
               . ' ORDER BY id DESC LIMIT %d OFFSET %d';
        $params[] = (int) $args['per_page'];
        $params[] = (int) $args['offset'];

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
        return $wpdb->get_results( $wpdb->prepare( $sql, $params ) ) ?: [];
    }

    public static function count_for_admin( array $args = [] ) : int {
        global $wpdb;
        $args = wp_parse_args( $args, [ 'status' => '', 'search' => '' ] );

        $where  = [ '1=1' ];
        $params = [];
        if ( $args['status'] ) {
            $where[]  = 'status = %s';
            $params[] = $args['status'];
        }
        if ( $args['search'] ) {
            $where[]  = '(customer_email LIKE %s OR token LIKE %s OR order_id = %d)';
            $like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = (int) $args['search'];
        }

        $table = self::table();
        $sql   = "SELECT COUNT(*) FROM {$table} WHERE " . implode( ' AND ', $where );
        if ( $params ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
            return (int) $wpdb->get_var( $wpdb->prepare( $sql, $params ) );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $wpdb->get_var( $sql );
    }

    public static function create( int $order_id, string $email ) {
        global $wpdb;
        $now   = current_time( 'mysql' );
        $token = self::generate_token();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->insert( self::table(), [
            'token'          => $token,
            'order_id'       => $order_id,
            'customer_email' => sanitize_email( $email ),
            'status'         => 'draft',
            'items_json'     => wp_json_encode( [] ),
            'created_at'     => $now,
        ] );
        $id = (int) $wpdb->insert_id;
        return self::find( $id );
    }

    public static function update( int $id, array $fields ) : bool {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return (bool) $wpdb->update( self::table(), $fields, [ 'id' => $id ] );
    }

    /**
     * Human-friendly token like GR-A1B2C3D4. Enough entropy to be
     * unguessable in practice without a cookie-like opaque format.
     */
    private static function generate_token() : string {
        global $wpdb;
        $table = self::table();
        do {
            $token = 'GR-' . strtoupper( wp_generate_password( 8, false, false ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $exists = $wpdb->get_var( $wpdb->prepare(
                "SELECT 1 FROM {$table} WHERE token = %s LIMIT 1",
                $token
            ) );
        } while ( $exists );
        return $token;
    }
}
