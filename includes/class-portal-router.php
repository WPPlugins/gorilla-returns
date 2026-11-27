<?php
/**
 * Portal router — Lite edition.
 *
 * Ensures a WordPress page exists at /returns/ (slug configurable)
 * with the [gorilla_returns] shortcode on it. Re-creates it silently
 * if the merchant deletes it.
 *
 * @package GorillaReturnsLite
 */

namespace GR_Lite;

defined( 'ABSPATH' ) || exit;

class Portal_Router {

    const PAGE_OPTION_KEY  = 'grlite_portal_page_id';
    const DEFAULT_SLUG     = 'returns';

    public static function boot() : void {
        add_action( 'template_redirect', [ __CLASS__, 'ensure_portal_page_on_request' ], 1 );
    }

    public static function on_activation() : void {
        self::ensure_portal_page();
        flush_rewrite_rules();
    }

    /**
     * Guarantees that a WordPress Page containing the portal shortcode
     * exists, and returns its ID. Self-healing: if the stored page ID
     * no longer points to a published post, we recreate it.
     */
    public static function ensure_portal_page() : int {
        $existing = (int) get_option( self::PAGE_OPTION_KEY, 0 );
        if ( $existing ) {
            $post = get_post( $existing );
            if ( $post && $post->post_status === 'publish' && $post->post_type === 'page' ) {
                return $existing;
            }
        }

        // Look for a page at the default slug first — the merchant might
        // have added our shortcode to an existing page themselves.
        $existing_by_slug = get_page_by_path( self::DEFAULT_SLUG );
        if ( $existing_by_slug && has_shortcode( (string) $existing_by_slug->post_content, Portal_Shortcode::TAG ) ) {
            update_option( self::PAGE_OPTION_KEY, $existing_by_slug->ID, false );
            return (int) $existing_by_slug->ID;
        }

        $page_id = wp_insert_post( [
            'post_title'   => __( 'Returns', 'gorilla-returns' ),
            'post_name'    => self::DEFAULT_SLUG,
            'post_content' => '[' . Portal_Shortcode::TAG . ']',
            'post_status'  => 'publish',
            'post_type'    => 'page',
        ] );

        if ( $page_id && ! is_wp_error( $page_id ) ) {
            update_option( self::PAGE_OPTION_KEY, (int) $page_id, false );
            return (int) $page_id;
        }
        return 0;
    }

    public static function ensure_portal_page_on_request() : void {
        // Only fire when someone hits /returns/ (or whatever the slug is).
        global $wp;
        $request = isset( $wp->request ) ? trim( (string) $wp->request, '/' ) : '';
        if ( $request !== self::DEFAULT_SLUG ) return;

        $id = (int) get_option( self::PAGE_OPTION_KEY, 0 );
        if ( ! $id || get_post_status( $id ) !== 'publish' ) {
            self::ensure_portal_page();
        }
    }
}
