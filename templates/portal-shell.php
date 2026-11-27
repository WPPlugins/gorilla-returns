<?php
/**
 * Portal shell — Lite edition.
 *
 * Wraps each step's content with a minimal brand strip + container.
 * Vars in scope: $step, $rma, $errors, $settings
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="grlite-portal">
    <?php if ( ! empty( $settings['wl_brand_name'] ) || ( $rma && $rma->order() ) ) : ?>
        <div class="grlite-portal-strip">
            <?php $store_url = $rma && $rma->order() ? home_url( '/' ) : home_url( '/' ); ?>
            <a href="<?php echo esc_url( $store_url ); ?>" class="grlite-portal-back">
                <?php echo esc_html( get_bloginfo( 'name' ) ); ?> <span>← Back to store</span>
            </a>
        </div>
    <?php endif; ?>

    <div class="grlite-portal-shell">
        <?php
        $step = $step ?? 'lookup';
        $template = GRLITE_PLUGIN_DIR . 'templates/portal-step-' . $step . '.php';
        if ( file_exists( $template ) ) {
            require $template;
        }
        ?>
    </div>

    <p class="grlite-portal-footer">
        <?php
        $support_email = ! empty( $settings['support_email'] ) ? $settings['support_email'] : '';
        if ( $support_email ) {
            printf(
                /* translators: %s: support email address */
                esc_html__( 'Need help? Contact us at %s.', 'gorilla-returns' ),
                '<a href="mailto:' . esc_attr( $support_email ) . '">' . esc_html( $support_email ) . '</a>'
            );
        }
        ?>
    </p>
</div>
