<?php
/**
 * Plugin Name:       Gorilla Returns
 * Plugin URI:        https://gorillapublic.com/products/gorilla-returns-portal/
 * Description:       A self-serve returns portal for WooCommerce. Customers file their own returns, you approve from one admin screen. The free version handles refunds manually; the Pro version adds prepaid USPS labels, exchanges, store credit, and more.
 * Version:           1.0.2
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Gorilla Public
 * Author URI:        https://gorillapublic.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       gorilla-returns
 * Domain Path:       /languages
 * WC requires at least: 7.0
 * WC tested up to:   9.4
 *
 * ---------------------------------------------------------------------------
 *
 * Gorilla Returns — a self-serve returns portal for WooCommerce stores.
 * This is the free edition distributed on wordpress.org. It gives customers
 * a return-request portal and gives merchants an RMA inbox to work from.
 * All resolutions file as refunds you process manually through WooCommerce.
 *
 * Merchants who want prepaid USPS labels via EasyPost, automatic variant
 * exchanges, store credit with bonus multipliers, editable email templates,
 * customer photo uploads, serial-returner protection, analytics, and other
 * commercial features should look at Gorilla Returns Pro:
 *   https://gorillapublic.com/products/gorilla-returns-portal/
 *
 * ---------------------------------------------------------------------------
 *
 * Code is GPLv2 or later. Everything lives under the GR_Lite namespace or
 * the GRLITE_ prefix so this plugin can coexist cleanly with Gorilla Returns
 * Pro on the same install (though if both are active, Pro takes precedence
 * and Lite gracefully stands down).
 *
 * @package GorillaReturnsLite
 */

defined( 'ABSPATH' ) || exit;

define( 'GRLITE_VERSION',    '1.0.1' );
define( 'GRLITE_PLUGIN_FILE', __FILE__ );
define( 'GRLITE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'GRLITE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Autoloader for the GR_Lite\ namespace. Mirrors the kebab-case
 * file-naming convention: GR_Lite\Admin\RMA_Admin lives at
 * admin/class-rma-admin.php.
 */
spl_autoload_register( function ( $class ) {
    $prefix_admin = 'GR_Lite\\Admin\\';
    $prefix_main  = 'GR_Lite\\';

    if ( strpos( $class, $prefix_admin ) === 0 ) {
        $relative = substr( $class, strlen( $prefix_admin ) );
        $file = GRLITE_PLUGIN_DIR . 'admin/class-' . grlite_kebab( $relative ) . '.php';
    } elseif ( strpos( $class, $prefix_main ) === 0 ) {
        $relative = substr( $class, strlen( $prefix_main ) );
        $file = GRLITE_PLUGIN_DIR . 'includes/class-' . grlite_kebab( $relative ) . '.php';
    } else {
        return;
    }

    if ( file_exists( $file ) ) {
        require_once $file;
    }
} );

if ( ! function_exists( 'grlite_kebab' ) ) {
    function grlite_kebab( string $name ) : string {
        return strtolower( str_replace( '_', '-', $name ) );
    }
}

// ─── Coexistence with Gorilla Returns Pro ───────────────────────────────────
// If the Pro plugin is active, stand down entirely — no menus, no hooks,
// no option writes. Pro is a superset of Lite, and running both would
// double up the admin menu and conflict on the portal route.
add_action( 'plugins_loaded', function () {
    if ( defined( 'GR_VERSION' ) || class_exists( '\\GR\\RMA_Database' ) ) {
        // Pro is active. Show a one-time admin notice so the merchant
        // knows they can safely deactivate Lite.
        add_action( 'admin_notices', function () {
            if ( ! current_user_can( 'activate_plugins' ) ) return;
            echo '<div class="notice notice-info is-dismissible"><p>';
            esc_html_e( 'Gorilla Returns Pro is active. You can safely deactivate Gorilla Returns (free) — Pro replaces everything it does, and then some.', 'gorilla-returns' );
            echo '</p></div>';
        } );
        return;
    }

    // Hard dependency guard. Everything downstream (portal lookup, RMA
    // list, approval flow) uses wc_get_order and friends, so booting
    // without WooCommerce present would mean fatal errors the moment
    // anyone touches an admin screen or visits /returns/. Better to
    // just not register our hooks and let the admin_notices banner
    // (see below) explain what's wrong.
    if ( ! class_exists( 'WooCommerce' ) ) {
        return;
    }

    // Normal boot path — Pro is not present and WC is available.
    GR_Lite\Portal_Router::boot();
    GR_Lite\Portal_Shortcode::boot();
    GR_Lite\Notifications::boot();

    if ( is_admin() ) {
        GR_Lite\Admin\Admin_UI::boot();
        GR_Lite\Admin\RMA_Admin::boot();
        GR_Lite\Admin\Settings_Page::boot();
        GR_Lite\Admin\Setup_Wizard::boot();
        GR_Lite\Admin\Help_Page::boot();
        GR_Lite\Admin\Upsell_Notice::boot();
    }
}, 20 );

// ─── WooCommerce dependency guard ───────────────────────────────────────────
add_action( 'admin_notices', function () {
    if ( defined( 'GR_VERSION' ) ) return; // Pro handles its own dependency check
    if ( class_exists( 'WooCommerce' ) ) return;
    if ( ! current_user_can( 'activate_plugins' ) ) return;
    echo '<div class="notice notice-error"><p>';
    esc_html_e( 'Gorilla Returns requires WooCommerce to be installed and active.', 'gorilla-returns' );
    echo '</p></div>';
} );

// ─── HPOS compatibility declaration ─────────────────────────────────────────
add_action( 'before_woocommerce_init', function () {
    if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'custom_order_tables', __FILE__, true
        );
    }
} );

// ─── Portal asset registration ──────────────────────────────────────────────
add_action( 'init', function () {
    wp_register_style(
        'grlite-portal',
        GRLITE_PLUGIN_URL . 'assets/portal.css',
        [],
        GRLITE_VERSION
    );
}, 20 );

// ─── Activation / deactivation ──────────────────────────────────────────────
register_activation_hook( __FILE__, function () {
    require_once __DIR__ . '/includes/class-rma-database.php';
    require_once __DIR__ . '/includes/class-portal-router.php';
    GR_Lite\RMA_Database::install();
    GR_Lite\Portal_Router::on_activation();
    set_transient( 'grlite_setup_redirect', 1, HOUR_IN_SECONDS );
} );

register_deactivation_hook( __FILE__, function () {
    flush_rewrite_rules();
} );
