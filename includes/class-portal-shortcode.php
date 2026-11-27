<?php
/**
 * Portal shortcode — Lite edition.
 *
 * The [gorilla_returns] shortcode is the only way the portal renders
 * on the public site. Lite drops Pro's `[gorilla_returns_portal]` tag
 * in favor of a shorter one, and offers a compatibility alias so sites
 * that later upgrade to Pro and switch back don't lose the shortcode.
 *
 * @package GorillaReturnsLite
 */

namespace GR_Lite;

defined( 'ABSPATH' ) || exit;

class Portal_Shortcode {

    const TAG = 'gorilla_returns';

    protected static $base_url = null;

    public static function boot() : void {
        add_shortcode( self::TAG, [ __CLASS__, 'render' ] );
        add_action( 'template_redirect', [ __CLASS__, 'maybe_handle_post' ], 5 );
    }

    public static function render( $atts = [] ) : string {
        if ( ! Settings::get( 'portal_enabled', true ) ) {
            return '';
        }

        wp_enqueue_style( 'grlite-portal' );

        self::$base_url = get_permalink();

        ob_start();
        Portal_Controller::dispatch_inline();
        $html = ob_get_clean();

        self::$base_url = null;
        return $html;
    }

    public static function base_url() : string {
        if ( self::$base_url ) return self::$base_url;
        $page_id = (int) get_option( Portal_Router::PAGE_OPTION_KEY, 0 );
        return $page_id ? (string) get_permalink( $page_id ) : home_url( '/returns/' );
    }

    /**
     * Intercept POST submissions to the portal page before the shortcode
     * renders — can't issue redirects once output has started.
     */
    public static function maybe_handle_post() : void {
        if ( $_SERVER['REQUEST_METHOD'] !== 'POST' ) return;
        if ( is_admin() || wp_doing_ajax() ) return;
        if ( ! is_singular() ) return;

        $post = get_queried_object();
        if ( ! $post instanceof \WP_Post ) return;

        $canonical = (int) get_option( Portal_Router::PAGE_OPTION_KEY, 0 );
        $is_canonical = $canonical > 0 && (int) $post->ID === $canonical;
        $has_shortcode = has_shortcode( (string) $post->post_content, self::TAG );

        if ( ! $is_canonical && ! $has_shortcode ) return;
        if ( ! Settings::get( 'portal_enabled', true ) ) return;

        self::$base_url = get_permalink( $post );

        try {
            Portal_Controller::dispatch();
        } catch ( \Throwable $e ) {
            self::$base_url = null;
            if ( function_exists( 'error_log' ) ) {
                error_log( '[Gorilla Returns Lite] Portal POST error: ' . $e->getMessage() );
            }
            wp_safe_redirect( add_query_arg( [ 'error' => 'server_error' ], self::base_url() ) );
            exit;
        }
    }
}
