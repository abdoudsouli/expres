<?php
/**
 * AJAX handler class.
 *
 * @package COD_Express_Checkout
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AJAX handler class.
 *
 * Handles AJAX requests for express checkout.
 *
 * @since 1.0.0
 */
class COD_Express_Ajax {

	/**
	 * Order handler instance.
	 *
	 * @var COD_Express_Order
	 */
	private $order_handler;

	/**
	 * Constructor.
	 *
	 * @param COD_Express_Order $order_handler Order handler instance.
	 */
	public function __construct( COD_Express_Order $order_handler ) {
		$this->order_handler = $order_handler;

		// Register AJAX handlers for logged-in and guest users.
		add_action( 'wp_ajax_cod_express_checkout', array( $this, 'handle_checkout' ) );
		add_action( 'wp_ajax_nopriv_cod_express_checkout', array( $this, 'handle_checkout' ) );
	}

	/**
	 * Handle express checkout AJAX request.
	 */
	public function handle_checkout() {
		// Check honeypot field (spam protection).
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified below.
		if ( ! empty( $_POST['cod_express_hp'] ) ) {
			COD_Express_Checkout::log( 'Honeypot triggered', array( 'ip' => $this->get_client_ip() ) );
			wp_send_json_error(
				array( 'message' => __( 'Security check failed.', 'cod-express-checkout' ) ),
				403
			);
		}

		// Verify nonce.
		if ( ! $this->verify_nonce() ) {
			wp_send_json_error(
				array( 'message' => __( 'Security check failed. Please refresh the page and try again.', 'cod-express-checkout' ) ),
				403
			);
		}

		// Check rate limiting.
		if ( $this->is_rate_limited() ) {
			wp_send_json_error(
				array( 'message' => __( 'Too many requests. Please wait a moment and try again.', 'cod-express-checkout' ) ),
				429
			);
		}

		try {
			// Sanitize and validate input.
			$data = $this->sanitize_input();
			$this->validate_input( $data );

			// Get product.
			$product = wc_get_product( $data['product_id'] );
			if ( ! $product ) {
				throw new Exception( esc_html__( 'Product not found.', 'cod-express-checkout' ) );
			}

			// Handle variable products - get variation details.
			$variation_id   = 0;
			$variation_data = array();
			$product_to_add = $product;

			if ( $product->is_type( 'variable' ) ) {
				// Variation ID is required for variable products.
				$variation_id = isset( $data['variation_id'] ) ? absint( $data['variation_id'] ) : 0;

				if ( ! $variation_id ) {
					throw new Exception( esc_html__( 'Please select a product variation (e.g., size, color).', 'cod-express-checkout' ) );
				}

				// Get the variation product.
				$variation_product = wc_get_product( $variation_id );
				if ( ! $variation_product || ! $variation_product->is_type( 'variation' ) ) {
					throw new Exception( esc_html__( 'Invalid product variation selected.', 'cod-express-checkout' ) );
				}

				// Verify this variation belongs to the parent product.
				if ( $variation_product->get_parent_id() !== $product->get_id() ) {
					throw new Exception( esc_html__( 'Invalid product variation.', 'cod-express-checkout' ) );
				}

				$product_to_add = $variation_product;

				// Collect variation attributes from data.
				foreach ( $data as $key => $value ) {
					if ( strpos( $key, 'attribute_' ) === 0 && ! empty( $value ) ) {
						$variation_data[ $key ] = $value;
					}
				}

				// Store variation info in data for order creation.
				$data['variation_id']   = $variation_id;
				$data['variation_data'] = $variation_data;
			}

			// Check if product is purchasable and in stock.
			if ( ! $product_to_add->is_purchasable() ) {
				throw new Exception( esc_html__( 'This product is not available for purchase.', 'cod-express-checkout' ) );
			}

			if ( ! $product_to_add->is_in_stock() ) {
				throw new Exception( esc_html__( 'This product is currently out of stock.', 'cod-express-checkout' ) );
			}

			// Check stock quantity.
			if ( $product_to_add->managing_stock() ) {
				$stock_quantity = $product_to_add->get_stock_quantity();
				if ( $stock_quantity < $data['quantity'] ) {
					throw new Exception(
						esc_html(
							sprintf(
								/* translators: %d: available stock quantity */
								__( 'Only %d items available in stock.', 'cod-express-checkout' ),
								$stock_quantity
							)
						)
					);
				}
			}

			/**
			 * Fires before order creation.
			 *
			 * @since 1.0.0
			 * @param array      $data           Sanitized checkout data.
			 * @param WC_Product $product        Parent product.
			 * @param WC_Product $product_to_add Product being added (may be variation).
			 */
			do_action( 'cod_express_checkout_before_order_create', $data, $product, $product_to_add );

			// Create the order.
			$order = $this->order_handler->create_order( $data, $product_to_add );

			if ( is_wp_error( $order ) ) {
				throw new Exception( $order->get_error_message() );
			}

			/**
			 * Fires after order creation.
			 *
			 * @since 1.0.0
			 * @param WC_Order   $order          Created order.
			 * @param array      $data           Checkout data.
			 * @param WC_Product $product_to_add Product added to order.
			 */
			do_action( 'cod_express_checkout_after_order_create', $order, $data, $product_to_add );

			// Prepare success response.
			$response = array(
				'success'      => true,
				'order_id'     => $order->get_id(),
				'order_number' => $order->get_order_number(),
				'order_key'    => $order->get_order_key(),
				'redirect_url' => $order->get_checkout_order_received_url(),
			);

			/**
			 * Filter the success response.
			 *
			 * @since 1.0.0
			 * @param array    $response Response data.
			 * @param WC_Order $order    Created order.
			 */
			$response = apply_filters( 'cod_express_checkout_success_response', $response, $order );

			wp_send_json_success( $response );

		} catch ( Exception $e ) {
			COD_Express_Checkout::log( 'Checkout error: ' . $e->getMessage() );

			wp_send_json_error(
				array( 'message' => $e->getMessage() )
			);
		}
	}

	/**
	 * Verify AJAX nonce.
	 *
	 * @return bool Whether nonce is valid.
	 */
	private function verify_nonce() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		return wp_verify_nonce( $nonce, 'cod_express_checkout' );
	}

	/**
	 * Check if request is rate limited.
	 *
	 * @return bool Whether request should be blocked.
	 */
	private function is_rate_limited() {
		$ip            = $this->get_client_ip();
		$transient_key = 'cod_express_rate_' . md5( $ip );
		$submissions   = get_transient( $transient_key );

		// Higher rate limit for logged-in users (more trusted).
		if ( is_user_logged_in() ) {
			/**
			 * Filter the rate limit for logged-in users (requests per minute).
			 *
			 * @since 1.0.0
			 * @param int $limit Rate limit for logged-in users.
			 */
			$limit = apply_filters( 'cod_express_checkout_rate_limit_logged_in', 20 );
		} else {
			/**
			 * Filter the rate limit for guests (requests per minute).
			 *
			 * @since 1.0.0
			 * @param int $limit Rate limit.
			 */
			$limit = apply_filters( 'cod_express_checkout_rate_limit', 5 );
		}

		if ( false !== $submissions && $submissions >= $limit ) {
			return true;
		}

		// Increment counter.
		$new_count = $submissions ? $submissions + 1 : 1;
		set_transient( $transient_key, $new_count, MINUTE_IN_SECONDS );

		return false;
	}

	/**
	 * Get client IP address.
	 *
	 * @return string IP address.
	 */
	private function get_client_ip() {
		$ip_keys = array(
			'HTTP_CF_CONNECTING_IP', // Cloudflare.
			'HTTP_X_FORWARDED_FOR',
			'HTTP_X_REAL_IP',
			'REMOTE_ADDR',
		);

		foreach ( $ip_keys as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				$ip = sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
				// Handle comma-separated IPs (X-Forwarded-For).
				if ( strpos( $ip, ',' ) !== false ) {
					$ip = trim( explode( ',', $ip )[0] );
				}
				if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
					return $ip;
				}
			}
		}

		return '0.0.0.0';
	}

	/**
	 * Sanitize input data.
	 *
	 * Nonce is verified in handle_checkout() before this method is called.
	 *
	 * @return array Sanitized data.
	 */
	private function sanitize_input() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_checkout().
		$data = array();

		// Product information.
		$data['product_id']   = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$data['variation_id'] = isset( $_POST['variation_id'] ) ? absint( $_POST['variation_id'] ) : 0;
		$data['quantity']     = isset( $_POST['quantity'] ) ? absint( $_POST['quantity'] ) : 1;

		// Ensure quantity is at least 1.
		if ( $data['quantity'] < 1 ) {
			$data['quantity'] = 1;
		}

		// Billing fields.
		$data['billing_first_name'] = isset( $_POST['billing_first_name'] )
			? sanitize_text_field( wp_unslash( $_POST['billing_first_name'] ) )
			: '';

		$data['billing_last_name'] = isset( $_POST['billing_last_name'] )
			? sanitize_text_field( wp_unslash( $_POST['billing_last_name'] ) )
			: '';

		$data['billing_phone'] = isset( $_POST['billing_phone'] )
			? sanitize_text_field( wp_unslash( $_POST['billing_phone'] ) )
			: '';

		$data['billing_email'] = isset( $_POST['billing_email'] )
			? sanitize_email( wp_unslash( $_POST['billing_email'] ) )
			: '';

		$data['billing_address_1'] = isset( $_POST['billing_address_1'] )
			? sanitize_textarea_field( wp_unslash( $_POST['billing_address_1'] ) )
			: '';

		$data['billing_address_2'] = isset( $_POST['billing_address_2'] )
			? sanitize_text_field( wp_unslash( $_POST['billing_address_2'] ) )
			: '';

		$data['billing_city'] = isset( $_POST['billing_city'] )
			? sanitize_text_field( wp_unslash( $_POST['billing_city'] ) )
			: '';

		$data['billing_state'] = isset( $_POST['billing_state'] )
			? sanitize_text_field( wp_unslash( $_POST['billing_state'] ) )
			: '';

		$data['billing_postcode'] = isset( $_POST['billing_postcode'] )
			? sanitize_text_field( wp_unslash( $_POST['billing_postcode'] ) )
			: '';

		$data['billing_country'] = isset( $_POST['billing_country'] )
			? sanitize_text_field( wp_unslash( $_POST['billing_country'] ) )
			: $this->get_default_country();

		// Capture variation attributes.
		foreach ( $_POST as $key => $value ) {
			if ( strpos( $key, 'attribute_' ) === 0 ) {
				$data[ sanitize_key( $key ) ] = sanitize_text_field( wp_unslash( $value ) );
			}
		}

		// Order notes (optional).
		$data['order_notes'] = isset( $_POST['order_notes'] )
			? sanitize_textarea_field( wp_unslash( $_POST['order_notes'] ) )
			: '';

		/**
		 * Filter sanitized input data.
		 *
		 * @since 1.0.0
		 * @param array $data Sanitized data.
		 */
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		return apply_filters( 'cod_express_checkout_sanitized_data', $data );
	}

	/**
	 * Validate input data.
	 *
	 * @param array $data Sanitized data.
	 * @throws Exception If validation fails.
	 */
	private function validate_input( $data ) {
		// Get enabled fields configuration.
		$plugin = COD_Express_Checkout::instance();
		$fields = $plugin->get_enabled_fields();

		// Validate product ID.
		if ( empty( $data['product_id'] ) ) {
			throw new Exception( esc_html__( 'Invalid product.', 'cod-express-checkout' ) );
		}

		// Validate each enabled required field.
		foreach ( $fields as $field_key => $field_config ) {
			if ( ! empty( $field_config['required'] ) && empty( $data[ $field_key ] ) ) {
				$label = isset( $field_config['label'] ) ? $field_config['label'] : $field_key;
				throw new Exception(
					esc_html(
						sprintf(
							/* translators: %s: Field label */
							__( '%s is required.', 'cod-express-checkout' ),
							$label
						)
					)
				);
			}
		}

		// Validate email format if provided.
		if ( ! empty( $data['billing_email'] ) && ! is_email( $data['billing_email'] ) ) {
			throw new Exception( esc_html__( 'Please enter a valid email address.', 'cod-express-checkout' ) );
		}

		// Validate phone format if provided.
		if ( ! empty( $data['billing_phone'] ) && ! $this->is_valid_phone( $data['billing_phone'] ) ) {
			throw new Exception( esc_html__( 'Please enter a valid phone number.', 'cod-express-checkout' ) );
		}

		/**
		 * Fires during input validation.
		 *
		 * Use this hook to add custom validation.
		 *
		 * @since 1.0.0
		 * @param array $data Validated data.
		 * @throws Exception If validation fails.
		 */
		do_action( 'cod_express_checkout_validate_input', $data );
	}

	/**
	 * Validate phone number with enhanced spam detection.
	 *
	 * @param string $phone Phone number.
	 * @return bool Whether the phone is valid.
	 */
	private function is_valid_phone( $phone ) {
		// Remove common formatting characters.
		$cleaned = preg_replace( '/[\s\-\(\)\.]/', '', $phone );

		// Check if it contains only digits and optional leading +.
		if ( ! preg_match( '/^\+?[0-9]{6,20}$/', $cleaned ) ) {
			return false;
		}

		// Remove + prefix for pattern checks.
		$digits_only = ltrim( $cleaned, '+' );

		// Block obvious spam patterns: repeating digits (e.g., 1111111111).
		if ( preg_match( '/^(.)\1{5,}$/', $digits_only ) ) {
			return false;
		}

		// Block sequential ascending patterns (e.g., 123456789).
		if ( preg_match( '/^(012345|123456|234567|345678|456789|567890)/', $digits_only ) ) {
			return false;
		}

		// Block sequential descending patterns (e.g., 987654321).
		if ( preg_match( '/^(987654|876543|765432|654321|543210)/', $digits_only ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Get default country.
	 *
	 * @return string Country code.
	 */
	private function get_default_country() {
		if ( function_exists( 'wc_get_customer_default_location' ) ) {
			$location = wc_get_customer_default_location();
			return isset( $location['country'] ) ? $location['country'] : '';
		}
		return '';
	}
}
