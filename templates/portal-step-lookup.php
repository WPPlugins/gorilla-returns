<?php
/**
 * Portal step — lookup.
 * Vars: $rma (null here), $errors, $settings
 */
defined( 'ABSPATH' ) || exit;

$error_messages = [
    'required'            => __( 'Please enter both your order number and email.', 'gorilla-returns' ),
    'not_found'           => __( 'We couldn\'t find an order matching that order number and email. Double-check both and try again.', 'gorilla-returns' ),
    'status_not_eligible' => __( 'Your order isn\'t eligible for returns yet. If you\'ve received your items and think this is a mistake, please contact us.', 'gorilla-returns' ),
    'status_refunded'     => __( 'This order has already been refunded, so there\'s nothing to return.', 'gorilla-returns' ),
    'status_cancelled'    => __( 'This order was cancelled and can\'t be returned.', 'gorilla-returns' ),
    'status_failed'       => __( 'This order didn\'t complete successfully, so there\'s nothing to return.', 'gorilla-returns' ),
    'outside_window'      => sprintf(
        /* translators: %d: return window in days */
        __( 'This order is outside our %d-day return window.', 'gorilla-returns' ),
        (int) ( $settings['return_window_days'] ?? 30 )
    ),
    'security'            => __( 'Your session expired. Please try again.', 'gorilla-returns' ),
    'server_error'        => __( 'Something went wrong processing your request. Please try again.', 'gorilla-returns' ),
];

foreach ( (array) $errors as $key ) {
    if ( ! isset( $error_messages[ $key ] ) ) continue;
    printf( '<div class="grlite-portal-alert grlite-portal-alert-error">%s</div>', esc_html( $error_messages[ $key ] ) );
}

$intro = ! empty( $settings['lookup_intro'] )
    ? $settings['lookup_intro']
    : __( 'Enter your order number and email to start a return.', 'gorilla-returns' );
?>

<h2><?php esc_html_e( 'Start a return', 'gorilla-returns' ); ?></h2>
<p class="grlite-portal-intro"><?php echo esc_html( $intro ); ?></p>

<form method="post" class="grlite-portal-form" action="<?php echo esc_url( \GR_Lite\Portal_Shortcode::base_url() ); ?>">
    <?php wp_nonce_field( \GR_Lite\Portal_Controller::NONCE_ACTION ); ?>

    <label class="grlite-portal-field">
        <span class="grlite-portal-label"><?php esc_html_e( 'Order number', 'gorilla-returns' ); ?></span>
        <input type="text" name="order_number" required placeholder="e.g. 12345">
    </label>

    <label class="grlite-portal-field">
        <span class="grlite-portal-label"><?php esc_html_e( 'Email address', 'gorilla-returns' ); ?></span>
        <input type="email" name="email" required placeholder="you@example.com">
    </label>

    <div class="grlite-portal-actions">
        <button type="submit" class="grlite-portal-btn grlite-portal-btn-primary">
            <?php esc_html_e( 'Continue', 'gorilla-returns' ); ?>
        </button>
    </div>
</form>
