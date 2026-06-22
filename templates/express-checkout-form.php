<?php
/**
 * Express Checkout Form Template
 *
 * This template can be overridden by copying it to:
 * yourtheme/cod-express-checkout/express-checkout-form.php
 *
 * @package COD_Express_Checkout
 * @version 1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Get plugin instance.
$cod_express_plugin = COD_Express_Checkout::instance();

// Get frontend instance.
$cod_express_frontend = $cod_express_plugin->frontend;

// Get form configuration.
$cod_express_fields      = $cod_express_frontend->get_checkout_fields();
$cod_express_button_text = $cod_express_plugin->get_button_text();

// Get product information - use args passed from load_template or fall back to global.
$cod_express_product = isset( $args['product'] ) ? $args['product'] : null;
if ( ! $cod_express_product ) {
	global $product;
	$cod_express_product = $product;
}
$cod_express_product_id = ( $cod_express_product && is_a( $cod_express_product, 'WC_Product' ) ) ? $cod_express_product->get_id() : 0;

// Check for overrides from shortcode.
$cod_express_overrides = isset( $args['overrides'] ) ? $args['overrides'] : array();
if ( ! empty( $cod_express_overrides['button_text'] ) ) {
	$cod_express_button_text = $cod_express_overrides['button_text'];
}

// Get color scheme.
$cod_express_color_scheme = $cod_express_plugin->get_color_scheme();
$cod_express_form_classes = array( 'cod-express-checkout-form' );

// Add color scheme class.
if ( 'light' === $cod_express_color_scheme ) {
	$cod_express_form_classes[] = 'cod-express-scheme-light';
} elseif ( 'dark' === $cod_express_color_scheme ) {
	$cod_express_form_classes[] = 'cod-express-scheme-dark';
}
// 'auto' doesn't need a class - CSS media query handles it

/**
 * Fires before the express checkout form.
 *
 * @since 1.0.0
 * @param WC_Product $cod_express_product Current product.
 */
do_action( 'cod_express_checkout_before_form', $cod_express_product );
?>

<div class="cod-express-checkout-wrapper">
<form id="cod-express-checkout-form-<?php echo esc_attr( $cod_express_product_id ); ?>" 
		  class="<?php echo esc_attr( implode( ' ', $cod_express_form_classes ) ); ?>" 
		  method="post"
		  action=""
		  role="form"
		  data-product-id="<?php echo esc_attr( $cod_express_product_id ); ?>"
		  data-ajax-url="<?php echo esc_attr( admin_url( 'admin-ajax.php' ) ); ?>"
		  data-nonce="<?php echo esc_attr( wp_create_nonce( 'cod_express_checkout' ) ); ?>"
		  aria-label="<?php esc_attr_e( 'Express Checkout Form', 'cod-express-checkout' ); ?>">
		
		<?php
		/**
		 * Fires at the start of the form.
		 *
		 * @since 1.0.0
		 */
		do_action( 'cod_express_checkout_form_start' );
		?>

		<!-- Message Container with ARIA live region for accessibility -->
		<div class="cod-express-message hidden" 
			 role="alert" 
			 aria-live="polite" 
			 aria-atomic="true"></div>

		<!-- Honeypot field for spam protection - hidden from users -->
		<div class="cod-express-hp-wrapper" aria-hidden="true">
			<input type="text" 
				   name="cod_express_hp" 
				   class="cod-express-hp-field"
				   tabindex="-1" 
				   autocomplete="off">
		</div>

		<!-- Form Fields -->
		<div class="cod-express-fields">
			<?php
			/**
			 * Fires before the form fields.
			 *
			 * @since 1.0.0
			 */
			do_action( 'cod_express_checkout_before_fields' );

			// Render each enabled field.
			foreach ( $cod_express_fields as $cod_express_field_key => $cod_express_field_config ) :
				$cod_express_frontend->render_field( $cod_express_field_key, $cod_express_field_config );
			endforeach;

			/**
			 * Fires after the form fields.
			 *
			 * @since 1.0.0
			 */
			do_action( 'cod_express_checkout_after_fields' );
			?>

			<?php
			/**
			 * Filter whether to show quantity field.
			 *
			 * @since 1.0.0
			 * @param bool $cod_express_show_quantity Whether to show quantity field.
			 */
			$cod_express_show_quantity = apply_filters( 'cod_express_checkout_show_quantity', false );

			if ( $cod_express_show_quantity ) :
			?>
			<div class="cod-express-field cod-express-field-quantity">
				<label for="cod_express_quantity">
					<?php esc_html_e( 'Quantity', 'cod-express-checkout' ); ?>
				</label>
				<input 
					type="number" 
					id="cod_express_quantity"
					name="quantity" 
					value="1" 
					min="1" 
					max="<?php echo esc_attr( $cod_express_product->get_max_purchase_quantity() ); ?>"
					step="1"
				>
			</div>
			<?php endif; ?>

			<!-- Hidden quantity field (default) -->
			<?php if ( ! $cod_express_show_quantity ) : ?>
			<input type="hidden" name="quantity" value="1">
			<?php endif; ?>

			<!-- Hidden country field (use WooCommerce default) -->
			<input type="hidden" name="billing_country" value="<?php echo esc_attr( $cod_express_frontend->get_default_country() ); ?>">
		</div>

		<?php
		/**
		 * Fires before the submit button.
		 *
		 * @since 1.0.0
		 */
		do_action( 'cod_express_checkout_before_button' );
		?>

		<!-- Submit Button -->
		<button type="submit" class="cod-express-submit-btn">
			<?php echo esc_html( $cod_express_button_text ); ?>
		</button>

		<?php
		/**
		 * Fires after the submit button.
		 *
		 * @since 1.0.0
		 */
		do_action( 'cod_express_checkout_after_button' );
		?>

		<?php
		/**
		 * Fires at the end of the form.
		 *
		 * @since 1.0.0
		 */
		do_action( 'cod_express_checkout_form_end' );
		?>

	</form>
</div>

<?php
/**
 * Fires after the express checkout form.
 *
 * @since 1.0.0
 * @param WC_Product $cod_express_product Current product.
 */
do_action( 'cod_express_checkout_after_form', $cod_express_product );
?>
