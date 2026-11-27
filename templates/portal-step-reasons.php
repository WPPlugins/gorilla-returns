<?php
/**
 * Portal step — reasons.
 * Vars: $rma, $errors, $settings
 */
defined( 'ABSPATH' ) || exit;

if ( ! $rma ) { \GR_Lite\Portal_Controller::redirect( 'lookup', null ); return; }

$reasons = (array) ( $settings['reasons'] ?? [] );

$error_messages = [
    'reason_required' => __( 'Please pick a reason for each item.', 'gorilla-returns' ),
    'note_required'   => __( 'A short note is required for the reasons you selected.', 'gorilla-returns' ),
];
foreach ( (array) $errors as $key ) {
    if ( ! isset( $error_messages[ $key ] ) ) continue;
    printf( '<div class="grlite-portal-alert grlite-portal-alert-error">%s</div>', esc_html( $error_messages[ $key ] ) );
}
?>

<h2><?php esc_html_e( 'Tell us why', 'gorilla-returns' ); ?></h2>
<p class="grlite-portal-intro"><?php esc_html_e( 'A reason for each item helps us improve and process your return faster.', 'gorilla-returns' ); ?></p>

<form method="post" class="grlite-portal-form" action="<?php echo esc_url( $rma->portal_url( 'reasons' ) ); ?>">
    <?php wp_nonce_field( \GR_Lite\Portal_Controller::NONCE_ACTION ); ?>

    <?php foreach ( $rma->items() as $item ) :
        $oi_id = (int) $item['order_item_id'];
        $cur   = $item['reason'] ?? '';
        $note  = $item['note']   ?? '';
        ?>
        <fieldset class="grlite-portal-reason-block">
            <legend>
                <strong><?php echo esc_html( $item['name'] ); ?></strong>
                <?php if ( ! empty( $item['quantity'] ) && $item['quantity'] > 1 ) : ?>
                    <span class="grlite-portal-tag"><?php
                        /* translators: %d: quantity number */
                        printf( esc_html__( 'Qty %d', 'gorilla-returns' ), (int) $item['quantity'] );
                    ?></span>
                <?php endif; ?>
            </legend>

            <label class="grlite-portal-field">
                <span class="grlite-portal-label"><?php esc_html_e( 'Reason', 'gorilla-returns' ); ?></span>
                <select name="reasons[<?php echo (int) $oi_id; ?>]" required>
                    <option value=""><?php esc_html_e( 'Choose a reason…', 'gorilla-returns' ); ?></option>
                    <?php foreach ( $reasons as $r ) : ?>
                        <option value="<?php echo esc_attr( $r['slug'] ); ?>" <?php selected( $cur, $r['slug'] ); ?>>
                            <?php echo esc_html( $r['label'] ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>

            <label class="grlite-portal-field">
                <span class="grlite-portal-label"><?php esc_html_e( 'Notes (optional unless reason requires)', 'gorilla-returns' ); ?></span>
                <textarea name="notes[<?php echo (int) $oi_id; ?>]" rows="2" placeholder="<?php esc_attr_e( 'Add details if helpful…', 'gorilla-returns' ); ?>"><?php echo esc_textarea( $note ); ?></textarea>
            </label>
        </fieldset>
    <?php endforeach; ?>

    <div class="grlite-portal-actions">
        <a href="<?php echo esc_url( $rma->portal_url( 'items' ) ); ?>" class="grlite-portal-btn grlite-portal-btn-link"><?php esc_html_e( '← Back', 'gorilla-returns' ); ?></a>
        <button type="submit" class="grlite-portal-btn grlite-portal-btn-primary"><?php esc_html_e( 'Submit return', 'gorilla-returns' ); ?></button>
    </div>
</form>
