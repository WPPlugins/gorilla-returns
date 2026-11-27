<?php
/**
 * Setup wizard — Lite edition.
 *
 * 4-step onboarding: welcome → policy → portal page → done.
 * No EasyPost step (Lite has no label generation) and no license
 * step (Lite is free).
 *
 * @package GorillaReturnsLite
 */

namespace GR_Lite\Admin;

use GR_Lite\Settings;
use GR_Lite\Portal_Router;

defined( 'ABSPATH' ) || exit;

class Setup_Wizard {

    const PAGE_SLUG       = 'grlite-setup';
    const OPTION_STATE    = 'grlite_setup_state';

    public static function boot() : void {
        add_action( 'admin_menu', [ __CLASS__, 'register_page' ] );
        add_action( 'admin_init', [ __CLASS__, 'maybe_redirect' ] );
        add_action( 'admin_post_grlite_wizard_save', [ __CLASS__, 'handle_save' ] );
    }

    public static function register_page() : void {
        add_submenu_page(
            null,
            __( 'Setup Gorilla Returns', 'gorilla-returns' ),
            __( 'Setup wizard', 'gorilla-returns' ),
            'manage_woocommerce',
            self::PAGE_SLUG,
            [ __CLASS__, 'render' ]
        );
        add_submenu_page(
            'grlite-rmas',
            __( 'Setup wizard', 'gorilla-returns' ),
            __( 'Setup wizard', 'gorilla-returns' ),
            'manage_woocommerce',
            self::PAGE_SLUG,
            [ __CLASS__, 'render' ]
        );
    }

    public static function maybe_redirect() : void {
        if ( ! get_transient( 'grlite_setup_redirect' ) ) return;
        if ( wp_doing_ajax() || wp_doing_cron() || is_network_admin() ) return;
        $pagenow = $GLOBALS['pagenow'] ?? '';
        if ( ! in_array( $pagenow, [ 'index.php', 'plugins.php' ], true ) ) return;
        if ( ! current_user_can( 'manage_woocommerce' ) ) return;

        delete_transient( 'grlite_setup_redirect' );
        wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) );
        exit;
    }

    private static function state() : array {
        $state = get_option( self::OPTION_STATE, [] );
        return wp_parse_args( is_array( $state ) ? $state : [], [ 'current_step' => 1, 'completed' => false ] );
    }

    private static function set_state( array $patch ) : void {
        update_option( self::OPTION_STATE, array_merge( self::state(), $patch ), false );
    }

    public static function render() : void {
        if ( ! current_user_can( 'manage_woocommerce' ) ) wp_die( 'Insufficient permissions.' );

        $step = isset( $_GET['step'] ) ? max( 1, min( 4, (int) $_GET['step'] ) ) : (int) self::state()['current_step'];

        echo '<div class="grlite-wiz">';
        echo '<div class="grlite-wiz-brand">';
        echo '<div class="grlite-wiz-brand-logo">GR</div>';
        echo '<h1>' . esc_html__( 'Welcome to Gorilla Returns', 'gorilla-returns' ) . '</h1>';
        echo '<p>' . esc_html__( 'Let\'s set up your returns portal — about 3 minutes.', 'gorilla-returns' ) . '</p>';
        echo '</div>';

        echo '<div class="grlite-wiz-progress">';
        for ( $i = 1; $i <= 4; $i++ ) {
            $cls = 'grlite-wiz-progress-step';
            if ( $i < $step )  $cls .= ' is-done';
            if ( $i === $step ) $cls .= ' is-current';
            printf( '<div class="%s"></div>', esc_attr( $cls ) );
        }
        echo '</div>';

        echo '<div class="grlite-wiz-card">';
        switch ( $step ) {
            case 1: self::step_welcome(); break;
            case 2: self::step_policy();  break;
            case 3: self::step_portal();  break;
            case 4: self::step_done();    break;
        }
        echo '</div></div>';
    }

    private static function step_welcome() : void {
        $next = self::step_url( 2 );
        ?>
        <h2><?php esc_html_e( 'Hi there — welcome aboard.', 'gorilla-returns' ); ?></h2>
        <p class="grlite-wiz-lede">
            <?php esc_html_e( 'Gorilla Returns gives your customers a self-serve portal to file returns, and gives you a tidy inbox to review and approve them. Let\'s take a few minutes to set up the basics.', 'gorilla-returns' ); ?>
        </p>
        <p class="grlite-wiz-lede" style="margin-top:0;font-size:14px;color:#64748b">
            <?php esc_html_e( 'This free version handles refunds manually — you review each return and process the refund through WooCommerce. If you want prepaid shipping labels, exchanges, store credit, and more automated features, Gorilla Returns Pro has all that.', 'gorilla-returns' ); ?>
        </p>
        <div class="grlite-wiz-actions">
            <span></span>
            <a class="grlite-wiz-btn grlite-wiz-btn-primary" href="<?php echo esc_url( $next ); ?>">
                <?php esc_html_e( 'Let\'s go →', 'gorilla-returns' ); ?>
            </a>
        </div>
        <?php
    }

    private static function step_policy() : void {
        $s = Settings::all();
        ?>
        <h2><?php esc_html_e( 'Your return policy', 'gorilla-returns' ); ?></h2>
        <p class="grlite-wiz-lede"><?php esc_html_e( 'The basics — you can refine everything later from Returns → Settings.', 'gorilla-returns' ); ?></p>

        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <?php wp_nonce_field( 'grlite_wizard_save' ); ?>
            <input type="hidden" name="action" value="grlite_wizard_save">
            <input type="hidden" name="wizard_step" value="2">

            <div class="grlite-wiz-field">
                <label><?php esc_html_e( 'Return window', 'gorilla-returns' ); ?></label>
                <div style="display:flex;align-items:center;gap:10px">
                    <input type="number" name="return_window_days" value="<?php echo esc_attr( (int) $s['return_window_days'] ); ?>" min="1" max="365" style="width:100px">
                    <span style="color:#64748b"><?php esc_html_e( 'days from order completion', 'gorilla-returns' ); ?></span>
                </div>
            </div>

            <div class="grlite-wiz-field">
                <label><?php esc_html_e( 'Customer support email (optional)', 'gorilla-returns' ); ?></label>
                <input type="email" name="support_email" value="<?php echo esc_attr( $s['support_email'] ?? '' ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>">
                <p class="description"><?php esc_html_e( 'Shown to customers in the portal footer.', 'gorilla-returns' ); ?></p>
            </div>

            <div class="grlite-wiz-actions">
                <a class="grlite-wiz-btn grlite-wiz-btn-skip" href="<?php echo esc_url( self::step_url( 1 ) ); ?>"><?php esc_html_e( '← Back', 'gorilla-returns' ); ?></a>
                <button type="submit" class="grlite-wiz-btn grlite-wiz-btn-primary"><?php esc_html_e( 'Save & continue →', 'gorilla-returns' ); ?></button>
            </div>
        </form>
        <?php
    }

    private static function step_portal() : void {
        $page_id = (int) get_option( Portal_Router::PAGE_OPTION_KEY, 0 );
        $page    = $page_id ? get_post( $page_id ) : null;
        $url     = $page ? get_permalink( $page ) : home_url( '/returns/' );
        $next_url = wp_nonce_url( admin_url( 'admin-post.php?action=grlite_wizard_save&wizard_step=3' ), 'grlite_wizard_save' );
        ?>
        <h2><?php esc_html_e( 'Your return portal', 'gorilla-returns' ); ?></h2>
        <p class="grlite-wiz-lede"><?php esc_html_e( 'We\'ve auto-created a WordPress page for your customer-facing portal. Here it is:', 'gorilla-returns' ); ?></p>

        <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:20px;margin-bottom:20px">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:12px">
                <div>
                    <div style="color:#64748b;font-size:12px;text-transform:uppercase;letter-spacing:.1em;font-weight:600;margin-bottom:4px"><?php esc_html_e( 'Portal URL', 'gorilla-returns' ); ?></div>
                    <div style="font-family:ui-monospace,Menlo,Consolas,monospace;font-size:14px;color:#0f172a"><?php echo esc_html( $url ); ?></div>
                </div>
                <a href="<?php echo esc_url( $url ); ?>" target="_blank" class="button"><?php esc_html_e( 'View portal', 'gorilla-returns' ); ?></a>
            </div>
        </div>

        <p><?php esc_html_e( 'Tell customers to visit this URL to start a return. A few ways to help them find it:', 'gorilla-returns' ); ?></p>
        <ul style="color:#475569;line-height:1.8;padding-left:22px">
            <li><?php esc_html_e( 'Add a "Returns" link to your main navigation menu', 'gorilla-returns' ); ?></li>
            <li><?php esc_html_e( 'Mention it on your order confirmation emails', 'gorilla-returns' ); ?></li>
            <li><?php esc_html_e( 'Link to it from your Customer Service or FAQ page', 'gorilla-returns' ); ?></li>
        </ul>

        <div class="grlite-wiz-actions">
            <a class="grlite-wiz-btn grlite-wiz-btn-skip" href="<?php echo esc_url( self::step_url( 2 ) ); ?>"><?php esc_html_e( '← Back', 'gorilla-returns' ); ?></a>
            <a class="grlite-wiz-btn grlite-wiz-btn-primary" href="<?php echo esc_url( $next_url ); ?>"><?php esc_html_e( 'Looks good →', 'gorilla-returns' ); ?></a>
        </div>
        <?php
    }

    private static function step_done() : void {
        $rma_url = admin_url( 'admin.php?page=grlite-rmas' );
        $pro_url = 'https://gorillapublic.com/products/gorilla-returns-portal/';
        ?>
        <div style="text-align:center;padding:20px 0">
            <div style="width:72px;height:72px;border-radius:50%;background:#dcfce7;display:inline-flex;align-items:center;justify-content:center;margin-bottom:16px">
                <span class="dashicons dashicons-yes" style="font-size:40px;width:40px;height:40px;color:#16a34a"></span>
            </div>
            <h2><?php esc_html_e( 'You\'re all set.', 'gorilla-returns' ); ?></h2>
            <p class="grlite-wiz-lede"><?php esc_html_e( 'Gorilla Returns is live. When the first return request comes in, you\'ll see it at Returns in your admin menu.', 'gorilla-returns' ); ?></p>
        </div>

        <div style="background:linear-gradient(135deg,#2d5a4f 0%,#1e4038 100%);border-radius:14px;padding:20px;color:#fff;margin:20px 0">
            <h3 style="color:#fff;margin:0 0 6px;font-size:16px"><?php esc_html_e( 'Want more automation?', 'gorilla-returns' ); ?></h3>
            <p style="color:#d1e5dd;margin:0 0 12px;font-size:14px"><?php esc_html_e( 'Gorilla Returns Pro adds prepaid USPS labels via EasyPost, automatic variant exchanges, store credit with a bonus multiplier, editable email templates, and more.', 'gorilla-returns' ); ?></p>
            <a href="<?php echo esc_url( $pro_url ); ?>" target="_blank" rel="noopener" style="display:inline-block;padding:9px 18px;background:#fff;color:#1e4038;text-decoration:none;border-radius:8px;font-weight:700;font-size:14px"><?php esc_html_e( 'See Pro features →', 'gorilla-returns' ); ?></a>
        </div>

        <div style="text-align:center">
            <a href="<?php echo esc_url( $rma_url ); ?>" class="grlite-wiz-btn grlite-wiz-btn-primary"><?php esc_html_e( 'Go to Returns dashboard', 'gorilla-returns' ); ?></a>
        </div>
        <?php
    }

    public static function handle_save() : void {
        if ( ! current_user_can( 'manage_woocommerce' ) ) wp_die( 'Insufficient permissions.' );
        check_admin_referer( 'grlite_wizard_save' );

        $step = isset( $_REQUEST['wizard_step'] ) ? (int) $_REQUEST['wizard_step'] : 0;

        switch ( $step ) {
            case 2:
                $all = Settings::all();
                $all['return_window_days'] = max( 1, min( 365, (int) ( $_POST['return_window_days'] ?? 30 ) ) );
                $all['support_email']      = sanitize_email( wp_unslash( $_POST['support_email'] ?? '' ) );
                Settings::save( $all );
                $next = 3;
                break;
            case 3:
                self::set_state( [ 'current_step' => 4, 'completed' => true ] );
                $next = 4;
                break;
            default:
                $next = 1;
        }

        self::set_state( [ 'current_step' => $next ] );
        wp_safe_redirect( self::step_url( $next ) );
        exit;
    }

    private static function step_url( int $step ) : string {
        return admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&step=' . $step );
    }
}
