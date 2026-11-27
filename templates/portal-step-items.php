<?php
/**
 * Portal step — items.
 * Vars: $rma, $errors, $settings
 */
defined( 'ABSPATH' ) || exit;

if ( ! $rma ) { \GR_Lite\Portal_Controller::redirect( 'lookup', null ); return; }

$order = $rma->order();
if ( ! $order ) {
    echo '<p>' . esc_html__( "We couldn't find your order. Please contact support.", 'gorilla-returns' ) . '</p>';
    return;
}

$error_messages = [
    'no_items' => __( 'Please pick at least one item to return.', 'gorilla-returns' ),
];
foreach ( (array) $errors as $key ) {
    if ( ! isset( $error_messages[ $key ] ) ) continue;
    printf( '<div class="grlite-portal-alert grlite-portal-alert-error">%s</div>', esc_html( $error_messages[ $key ] ) );
}
?>

<h2><?php esc_html_e( 'Choose items to return', 'gorilla-returns' ); ?></h2>
<p class="grlite-portal-intro">
    <?php
    printf(
        /* translators: 1: order number, 2: order date */
        esc_html__( 'Order #%1$s placed %2$s. Select the items you\'d like to return.', 'gorilla-returns' ),
        esc_html( $order->get_order_number() ),
        esc_html( wp_date( get_option( 'date_format' ), $order->get_date_created()->getTimestamp() ) )
    );
    ?>
</p>

<form method="post" class="grlite-portal-form" action="<?php echo esc_url( $rma->portal_url( 'items' ) ); ?>">
    <?php wp_nonce_field( \GR_Lite\Portal_Controller::NONCE_ACTION ); ?>

    <ul class="grlite-portal-item-list">
        <?php foreach ( $order->get_items() as $item_id => $order_item ) :
            $product = $order_item->get_product();
            if ( ! $product ) continue;
            $img = $product->get_image( [ 70, 70 ] );
            ?>
            <li>
                <label>
                    <input type="checkbox" name="items[]" value="<?php echo (int) $item_id; ?>">
                    <?php echo wp_kses_post( $img ); ?>
                    <span class="grlite-portal-item-name">
                        <strong><?php echo esc_html( $order_item->get_name() ); ?></strong>
                        <?php if ( $order_item->get_quantity() > 1 ) : ?>
                            <span class="grlite-portal-tag"><?php
                                /* translators: %d: quantity number */
                                printf( esc_html__( 'Qty %d', 'gorilla-returns' ), (int) $order_item->get_quantity() );
                            ?></span>
                        <?php endif; ?>
                        <br>
                        <span class="grlite-portal-item-price"><?php echo wp_kses_post( wc_price( $order_item->get_total() ) ); ?></span>
                    </span>
                </label>
            </li>
        <?php endforeach; ?>
    </ul>

    <div class="grlite-portal-actions">
        <a href="<?php echo esc_url( \GR_Lite\Portal_Shortcode::base_url() ); ?>" class="grlite-portal-btn grlite-portal-btn-link"><?php esc_html_e( 'Cancel', 'gorilla-returns' ); ?></a>
        <button type="submit" class="grlite-portal-btn grlite-portal-btn-primary"><?php esc_html_e( 'Continue', 'gorilla-returns' ); ?></button>
    </div>
</form>
