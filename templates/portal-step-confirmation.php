<?php
/**
 * Portal step — confirmation.
 * Vars: $rma, $errors, $settings
 */
defined( 'ABSPATH' ) || exit;

if ( ! $rma ) { \GR_Lite\Portal_Controller::redirect( 'lookup', null ); return; }
?>

<div class="grlite-portal-confirmation">
    <div class="grlite-portal-confirm-check">
        <span class="dashicons dashicons-yes"></span>
    </div>
    <h2><?php esc_html_e( 'Return submitted', 'gorilla-returns' ); ?></h2>
    <p class="grlite-portal-intro">
        <?php esc_html_e( 'We\'ve received your return request. A confirmation has been emailed to you.', 'gorilla-returns' ); ?>
    </p>

    <div class="grlite-portal-card">
        <h3><?php esc_html_e( 'Confirmation', 'gorilla-returns' ); ?></h3>
        <p><code class="grlite-portal-token"><?php echo esc_html( $rma->token() ); ?></code></p>
        <p style="margin:0"><?php esc_html_e( 'Save this in case you need to reference your return later.', 'gorilla-returns' ); ?></p>
    </div>

    <div class="grlite-portal-card">
        <h3><?php esc_html_e( 'What happens next', 'gorilla-returns' ); ?></h3>
        <p><?php esc_html_e( 'Our team will review your request and follow up by email with shipping instructions and your refund details — typically within 1 business day.', 'gorilla-returns' ); ?></p>
    </div>
</div>
