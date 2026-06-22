<?php
/**
 * Frontend display class.
 *
 * @package COD_Express_Checkout
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Frontend display class.
 *
 * Handles the checkout form display on product pages.
 *
 * @since 1.0.0
 */
class COD_Express_Frontend {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		// Priority 35: After Add to Cart (30), so variations are selected first.
		add_action( 'woocommerce_single_product_summary', array( $this, 'render_checkout_form' ), 35 );
	}

	/**
	 * Check if COD payment gateway is enabled.
	 *
	 * @return bool Whether COD is enabled.
	 */
	public function is_cod_enabled() {
		// Static cache for single request performance.
		static $is_enabled = null;

		if ( null !== $is_enabled ) {
			return apply_filters( 'cod_express_checkout_cod_enabled', $is_enabled );
		}

		$is_enabled = false;

		// Check if WooCommerce is available.
		if ( ! function_exists( 'WC' ) ) {
			return apply_filters( 'cod_express_checkout_cod_enabled', false );
		}

		// Method 1: Check payment gateways directly (most reliable).
		$payment_gateways = WC()->payment_gateways();
		if ( $payment_gateways ) {
			$gateways = $payment_gateways->payment_gateways();
			if ( isset( $gateways['cod'] ) ) {
				$cod_gateway = $gateways['cod'];
				// Check if enabled setting is 'yes'.
				if ( isset( $cod_gateway->enabled ) && 'yes' === $cod_gateway->enabled ) {
					$is_enabled = true;
				}
				// Also check settings array as fallback.
				if ( ! $is_enabled && isset( $cod_gateway->settings['enabled'] ) && 'yes' === $cod_gateway->settings['enabled'] ) {
					$is_enabled = true;
				}
			}
		}

		// Method 2: Check option directly as fallback.
		if ( ! $is_enabled ) {
			$cod_settings = get_option( 'woocommerce_cod_settings', array() );
			if ( isset( $cod_settings['enabled'] ) && 'yes' === $cod_settings['enabled'] ) {
				$is_enabled = true;
			}
		}

		/**
		 * Filter whether COD is considered enabled.
		 *
		 * @since 1.0.0
		 * @param bool $is_enabled Whether COD is enabled.
		 */
		return apply_filters( 'cod_express_checkout_cod_enabled', $is_enabled );
	}

	/**
	 * Enqueue frontend assets.
	 */
	public function enqueue_assets() {
		// Only load on single product pages.
		if ( ! is_product() ) {
			return;
		}

		// Check if plugin is enabled.
		$plugin = COD_Express_Checkout::instance();
		if ( ! $plugin->is_enabled() ) {
			return;
		}

		// Check if COD is available.
		if ( ! $this->is_cod_enabled() ) {
			return;
		}

		// Enqueue styles.
		wp_enqueue_style(
			'cod-express-checkout',
			COD_EXPRESS_CHECKOUT_URL . 'assets/css/frontend.css',
			array(),
			COD_EXPRESS_CHECKOUT_VERSION
		);

		// Add inline styles for primary color only if not using theme default.
		if ( ! $plugin->use_theme_color() ) {
			$primary_color = sanitize_hex_color( $plugin->get_primary_color() );
			// Only add custom CSS if we have a valid color.
			if ( $primary_color ) {
				$custom_css    = "
					.cod-express-checkout-form .cod-express-submit-btn {
						background-color: {$primary_color};
						border-color: {$primary_color};
					}
					.cod-express-checkout-form .cod-express-submit-btn:hover {
						background-color: {$primary_color};
						filter: brightness(90%);
					}
				";
				wp_add_inline_style( 'cod-express-checkout', $custom_css );
			}
		}

		// Add CSS for hiding Add to Cart if enabled.
		if ( $plugin->should_hide_add_to_cart() ) {
			$hide_css = '
				.single-product form.cart .single_add_to_cart_button,
				.single-product form.cart .quantity,
				.single-product form.cart button[type="submit"] {
					display: none !important;
				}
			';
			wp_add_inline_style( 'cod-express-checkout', $hide_css );
		}

		// Always add CSS for variable products to keep variation selection visible.
		$variable_css = '
			.single-product form.variations_form .variations,
			.single-product form.variations_form .variations select {
				display: block !important;
			}
		';
		wp_add_inline_style( 'cod-express-checkout', $variable_css );

		// Enqueue scripts.
		wp_enqueue_script(
			'cod-express-checkout',
			COD_EXPRESS_CHECKOUT_URL . 'assets/js/frontend.js',
			array( 'jquery' ),
			COD_EXPRESS_CHECKOUT_VERSION,
			true
		);

		// Get product information.
		global $product;
		$cod_express_current_product = $product;

		// Ensure we have a WC_Product object.
		if ( ! $cod_express_current_product || ! is_a( $cod_express_current_product, 'WC_Product' ) ) {
			$cod_express_current_product = wc_get_product( get_the_ID() );
		}

		$product_id = ( $cod_express_current_product && is_a( $cod_express_current_product, 'WC_Product' ) ) ? $cod_express_current_product->get_id() : 0;

		// Localize script.
		wp_localize_script(
			'cod-express-checkout',
			'codExpressCheckout',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'cod_express_checkout' ),
				'productId' => $product_id,
				'i18n'      => array(
					'processing'     => __( 'Processing...', 'cod-express-checkout' ),
					'error'          => __( 'An error occurred. Please try again.', 'cod-express-checkout' ),
					'requiredField'  => __( 'This field is required.', 'cod-express-checkout' ),
					'invalidEmail'   => __( 'Please enter a valid email address.', 'cod-express-checkout' ),
					'invalidPhone'   => __( 'Please enter a valid phone number.', 'cod-express-checkout' ),
					'viewOrder'      => __( 'View Order', 'cod-express-checkout' ),
					/* translators: %s: Order number */
					'orderNumber'    => __( 'Order #%s', 'cod-express-checkout' ),
				),
			)
		);
	}

	/**
	 * Render the express checkout form.
	 */
	public function render_checkout_form() {
		// Check if plugin is enabled.
		$plugin = COD_Express_Checkout::instance();
		if ( ! $plugin->is_enabled() ) {
			return;
		}

		// Check if COD is available.
		if ( ! $this->is_cod_enabled() ) {
			return;
		}

		// Get current product.
		global $product;

		if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
			return;
		}

		// Support for simple and variable products.
		// For variable products, the variation will be captured from the page when submitting.
		$supported_types = array( 'simple', 'variable' );

		/**
		 * Filter supported product types for express checkout.
		 *
		 * @since 1.0.0
		 * @param array      $supported_types Supported product types.
		 * @param WC_Product $product         The product object.
		 */
		$supported_types = apply_filters( 'cod_express_checkout_supported_product_types', $supported_types, $product );

		if ( ! in_array( $product->get_type(), $supported_types, true ) ) {
			return;
		}

		// Check if product is purchasable and in stock.
		if ( ! $product->is_purchasable() || ! $product->is_in_stock() ) {
			return;
		}

		// Load the template.
		$this->load_template( 'express-checkout-form.php', array( 'product' => $product ) );
	}

	/**
	 * Render the checkout form for a specific product.
	 *
	 * Used by shortcode to render form for any product.
	 *
	 * @param WC_Product $product   Product object.
	 * @param array      $overrides Optional setting overrides.
	 */
	public function render_form_for_product( $product, $overrides = array() ) {
		if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
			return;
		}

		// Load the template with overrides.
		$this->load_template(
			'express-checkout-form.php',
			array(
				'product'   => $product,
				'overrides' => $overrides,
			)
		);
	}

	/**
	 * Load a template file.
	 *
	 * Looks for template in theme first, then falls back to plugin template.
	 *
	 * @param string $template_name Template file name.
	 * @param array  $args          Template arguments.
	 */
	private function load_template( $template_name, $args = array() ) {
		// Look for template in theme.
		$template = locate_template(
			array(
				'cod-express-checkout/' . $template_name,
				$template_name,
			)
		);

		// Fall back to plugin template.
		if ( ! $template ) {
			$template = COD_EXPRESS_CHECKOUT_PATH . 'templates/' . $template_name;
		}

		/**
		 * Filter the template path.
		 *
		 * @since 1.0.0
		 * @param string $template      Template path.
		 * @param string $template_name Template name.
		 * @param array  $args          Template arguments.
		 */
		$template = apply_filters( 'cod_express_checkout_template', $template, $template_name, $args );

		if ( file_exists( $template ) ) {
			// Make $args available in template scope.
			include $template;
		}
	}

	/**
	 * Get the checkout form fields.
	 *
	 * @return array Enabled checkout fields.
	 */
	public function get_checkout_fields() {
		$plugin = COD_Express_Checkout::instance();
		$fields = $plugin->get_enabled_fields();

		// Add field type information.
		$field_types = array(
			'billing_first_name' => 'text',
			'billing_phone'      => 'tel',
			'billing_email'      => 'email',
			'billing_address_1'  => 'textarea',
			'billing_city'       => 'text',
			'billing_state'      => 'text',
			'billing_postcode'   => 'text',
			'order_notes'        => 'textarea',
		);

		foreach ( $fields as $field_key => &$field_config ) {
			$field_config['type'] = isset( $field_types[ $field_key ] ) ? $field_types[ $field_key ] : 'text';
			$field_config['id']   = $field_key;
			$field_config['name'] = $field_key;
		}

		return $fields;
	}

	/**
	 * Render a form field.
	 *
	 * @param string $field_key    Field key/ID.
	 * @param array  $field_config Field configuration.
	 */
	public function render_field( $field_key, $field_config ) {
		$type        = isset( $field_config['type'] ) ? $field_config['type'] : 'text';
		$label       = isset( $field_config['label'] ) ? $field_config['label'] : '';
		$required    = isset( $field_config['required'] ) && $field_config['required'];
		$placeholder = $label;

		$field_id    = 'cod_express_' . $field_key;
		$field_name  = $field_key;
		$field_class = 'cod-express-field cod-express-field-' . $type;
		$error_id    = $field_id . '_error';

		// Autocomplete attribute mapping for better form autofill.
		$autocomplete_map = array(
			'billing_first_name' => 'name',
			'billing_phone'      => 'tel',
			'billing_email'      => 'email',
			'billing_address_1'  => 'street-address',
			'billing_city'       => 'address-level2',
			'billing_state'      => 'address-level1',
			'billing_postcode'   => 'postal-code',
		);
		$autocomplete = isset( $autocomplete_map[ $field_key ] ) ? $autocomplete_map[ $field_key ] : 'off';

		if ( $required ) {
			$field_class .= ' cod-express-field-required';
		}
		?>
		<div class="<?php echo esc_attr( $field_class ); ?>">
			<label for="<?php echo esc_attr( $field_id ); ?>">
				<?php echo esc_html( $label ); ?>
				<?php if ( $required ) : ?>
					<span class="required" aria-hidden="true">*</span>
					<span class="screen-reader-text"><?php esc_html_e( '(required)', 'cod-express-checkout' ); ?></span>
				<?php endif; ?>
			</label>

			<?php if ( 'textarea' === $type ) : ?>
				<textarea 
					id="<?php echo esc_attr( $field_id ); ?>"
					name="<?php echo esc_attr( $field_name ); ?>"
					placeholder="<?php echo esc_attr( $placeholder ); ?>"
					rows="3"
					autocomplete="<?php echo esc_attr( $autocomplete ); ?>"
					aria-describedby="<?php echo esc_attr( $error_id ); ?>"
					<?php echo $required ? 'required aria-required="true"' : ''; ?>
					aria-invalid="false"
				></textarea>
			<?php else : ?>
				<input 
					type="<?php echo esc_attr( $type ); ?>"
					id="<?php echo esc_attr( $field_id ); ?>"
					name="<?php echo esc_attr( $field_name ); ?>"
					placeholder="<?php echo esc_attr( $placeholder ); ?>"
					autocomplete="<?php echo esc_attr( $autocomplete ); ?>"
					aria-describedby="<?php echo esc_attr( $error_id ); ?>"
					<?php echo $required ? 'required aria-required="true"' : ''; ?>
					aria-invalid="false"
				<?php if ( 'tel' === $type ) : ?>
					inputmode="tel"
				<?php endif; ?>
					<?php if ( 'email' === $type ) : ?>
						inputmode="email"
					<?php endif; ?>
				>
			<?php endif; ?>

			<span id="<?php echo esc_attr( $error_id ); ?>" class="cod-express-field-error" role="alert"></span>
		</div>
		<?php
	}

	/**
	 * Get the WooCommerce default country.
	 *
	 * @return string Country code.
	 */
	public function get_default_country() {
		$default_location = wc_get_customer_default_location();
		return isset( $default_location['country'] ) ? $default_location['country'] : '';
	}

	/**
	 * Get states for a country.
	 *
	 * @param string $country Country code.
	 * @return array States array.
	 */
	public function get_states( $country ) {
		$states = WC()->countries->get_states( $country );
		return is_array( $states ) ? $states : array();
	}
}
