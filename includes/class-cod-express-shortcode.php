<?php
/**
 * Shortcode handler class.
 *
 * @package COD_Express_Checkout
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shortcode handler class.
 *
 * Allows placing the express checkout form anywhere via shortcode.
 *
 * @since 1.0.0
 */
class COD_Express_Shortcode {

	/**
	 * Track if we've enqueued assets for shortcode.
	 *
	 * @var bool
	 */
	private $assets_enqueued = false;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_shortcode( 'cod_express_checkout', array( $this, 'render_shortcode' ) );
	}

	/**
	 * Render the shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string Rendered HTML.
	 */
	public function render_shortcode( $atts ) {
		// Parse attributes with defaults.
		$atts = shortcode_atts(
			array(
				'product_id'  => 0,
				'button_text' => '',
			),
			$atts,
			'cod_express_checkout'
		);

		// Get plugin instance.
		$plugin = COD_Express_Checkout::instance();

		// Check if plugin is enabled.
		if ( ! $plugin->is_enabled() ) {
			return '<!-- COD Express Checkout: Plugin is disabled -->';
		}

		// Check if COD is enabled.
		if ( ! $plugin->frontend->is_cod_enabled() ) {
			return '<!-- COD Express Checkout: COD payment not enabled -->';
		}

		// Get product.
		$product = $this->get_product( $atts['product_id'] );

		if ( ! $product ) {
			return '<!-- COD Express Checkout: Product not found -->';
		}

		// Check if product type is supported.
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
			return '<!-- COD Express Checkout: Product type not supported -->';
		}

		// Check if product is purchasable and in stock.
		if ( ! $product->is_purchasable() ) {
			return '<!-- COD Express Checkout: Product not purchasable -->';
		}

		if ( ! $product->is_in_stock() ) {
			return '<!-- COD Express Checkout: Product out of stock -->';
		}

		// Enqueue assets if not already done.
		$this->maybe_enqueue_assets( $product );

		// Prepare overrides.
		$overrides = array();
		if ( ! empty( $atts['button_text'] ) ) {
			$overrides['button_text'] = sanitize_text_field( $atts['button_text'] );
		}

		// Render form using output buffering.
		ob_start();
		$plugin->frontend->render_form_for_product( $product, $overrides );
		
		return ob_get_clean();
	}

	/**
	 * Get product from ID or current context.
	 *
	 * @param int $product_id Product ID from shortcode attribute.
	 * @return WC_Product|false Product object or false if not found.
	 */
	private function get_product( $product_id ) {
		$product_id = absint( $product_id );

		// If product_id provided, use it.
		if ( $product_id > 0 ) {
			$product = wc_get_product( $product_id );
			if ( $product ) {
				return $product;
			}
		}

		// Try to get from current page context (if on product page).
		global $product;
		if ( $product && is_a( $product, 'WC_Product' ) ) {
			return $product;
		}

		// Try from post ID.
		global $post;
		if ( $post && 'product' === $post->post_type ) {
			return wc_get_product( $post->ID );
		}

		return false;
	}

	/**
	 * Enqueue assets for shortcode usage.
	 *
	 * @param WC_Product $product Product object.
	 */
	private function maybe_enqueue_assets( $product ) {
		// Only enqueue once.
		if ( $this->assets_enqueued ) {
			return;
		}

		$plugin = COD_Express_Checkout::instance();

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

		// Enqueue scripts.
		wp_enqueue_script(
			'cod-express-checkout',
			COD_EXPRESS_CHECKOUT_URL . 'assets/js/frontend.js',
			array( 'jquery' ),
			COD_EXPRESS_CHECKOUT_VERSION,
			true
		);

		// Localize script - product_id will be set per form via data attribute.
		wp_localize_script(
			'cod-express-checkout',
			'codExpressCheckout',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'cod_express_checkout' ),
				'productId' => $product->get_id(),
				'i18n'      => array(
					'processing'    => __( 'Processing...', 'cod-express-checkout' ),
					'error'         => __( 'An error occurred. Please try again.', 'cod-express-checkout' ),
					'requiredField' => __( 'This field is required.', 'cod-express-checkout' ),
					'invalidEmail'  => __( 'Please enter a valid email address.', 'cod-express-checkout' ),
					'invalidPhone'  => __( 'Please enter a valid phone number.', 'cod-express-checkout' ),
					'viewOrder'     => __( 'View Order', 'cod-express-checkout' ),
					/* translators: %s: Order number */
					'orderNumber'   => __( 'Order #%s', 'cod-express-checkout' ),
				),
			)
		);

		$this->assets_enqueued = true;
	}
}
