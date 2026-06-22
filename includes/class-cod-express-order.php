<?php
/**
 * Order creation class.
 *
 * @package COD_Express_Checkout
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Order creation class.
 *
 * Handles WooCommerce order creation for express checkout.
 *
 * @since 1.0.0
 */
class COD_Express_Order {

	/**
	 * Create a new order.
	 *
	 * @param array      $data    Checkout data.
	 * @param WC_Product $product Product to add to order.
	 * @return WC_Order|WP_Error Order object or error.
	 */
	public function create_order( $data, $product ) {
		try {
			// Create new order.
			$order = wc_create_order();

			if ( is_wp_error( $order ) ) {
				return $order;
			}

			// Add product to order (handles both simple and variable products).
			$variation_data = isset( $data['variation_data'] ) ? $data['variation_data'] : array();
			$this->add_product( $order, $product, $data['quantity'], $variation_data );

			// Set billing address.
			$this->set_billing_address( $order, $data );

			// Set shipping address (same as billing for COD).
			$this->set_shipping_address( $order, $data );

			// Set payment method to COD.
			$this->set_payment_method( $order );

			// Set customer.
			$this->set_customer( $order, $data );

			// Add order notes if provided.
			if ( ! empty( $data['order_notes'] ) ) {
				$order->add_order_note( $data['order_notes'], true );
			}

			// Add meta to identify express checkout orders.
			$order->add_meta_data( '_cod_express_order', '1', true );
			$order->add_meta_data( '_cod_express_checkout_version', COD_EXPRESS_CHECKOUT_VERSION, true );

			// Calculate totals.
			$order->calculate_totals();

			// Set order status.
			$this->set_order_status( $order );

			// Save order.
			$order->save();

			// Trigger WooCommerce new order actions.
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core hook for compatibility.
			do_action( 'woocommerce_checkout_order_processed', $order->get_id(), $data, $order );

			// Reduce stock levels.
			wc_reduce_stock_levels( $order->get_id() );

			// Send order emails.
			$this->send_order_emails( $order );

			return $order;

		} catch ( Exception $e ) {
			return new WP_Error( 'order_creation_failed', $e->getMessage() );
		}
	}

	/**
	 * Add product to order.
	 *
	 * Supports both simple products and variations.
	 * For variations, pass the variation product and its attributes.
	 *
	 * @param WC_Order   $order          Order object.
	 * @param WC_Product $product        Product to add (can be variation).
	 * @param int        $quantity       Quantity to add.
	 * @param array      $variation_data Variation attributes (for variable products).
	 * @throws Exception If product cannot be added.
	 */
	private function add_product( $order, $product, $quantity, $variation_data = array() ) {
		// Build arguments for add_product.
		$args = array();

		// If this is a variation, include variation data.
		if ( $product->is_type( 'variation' ) ) {
			$args['variation'] = $variation_data;
		}

		// Add product to order.
		// WooCommerce's add_product handles variations correctly when passed a variation product.
		$item_id = $order->add_product( $product, $quantity, $args );

		if ( ! $item_id ) {
			throw new Exception( esc_html__( 'Failed to add product to order.', 'cod-express-checkout' ) );
		}

		/**
		 * Fires after product is added to order.
		 *
		 * @since 1.0.0
		 * @param WC_Order   $order          Order object.
		 * @param WC_Product $product        Product added.
		 * @param int        $quantity       Quantity added.
		 * @param int        $item_id        Order item ID.
		 * @param array      $variation_data Variation attributes.
		 */
		do_action( 'cod_express_checkout_product_added', $order, $product, $quantity, $item_id, $variation_data );
	}

	/**
	 * Set billing address on order.
	 *
	 * @param WC_Order $order Order object.
	 * @param array    $data  Checkout data.
	 */
	private function set_billing_address( $order, $data ) {
		$billing_address = array(
			'first_name' => $data['billing_first_name'],
			'last_name'  => $data['billing_last_name'] ?? '',
			'company'    => '',
			'address_1'  => $data['billing_address_1'],
			'address_2'  => $data['billing_address_2'] ?? '',
			'city'       => $data['billing_city'],
			'state'      => $data['billing_state'],
			'postcode'   => $data['billing_postcode'],
			'country'    => $data['billing_country'],
			'email'      => $data['billing_email'],
			'phone'      => $data['billing_phone'],
		);

		/**
		 * Filter billing address before setting.
		 *
		 * @since 1.0.0
		 * @param array    $billing_address Billing address data.
		 * @param array    $data            Original checkout data.
		 * @param WC_Order $order           Order object.
		 */
		$billing_address = apply_filters( 'cod_express_checkout_billing_address', $billing_address, $data, $order );

		$order->set_address( $billing_address, 'billing' );
	}

	/**
	 * Set shipping address on order.
	 *
	 * @param WC_Order $order Order object.
	 * @param array    $data  Checkout data.
	 */
	private function set_shipping_address( $order, $data ) {
		// Use billing address as shipping address for COD.
		$shipping_address = array(
			'first_name' => $data['billing_first_name'],
			'last_name'  => $data['billing_last_name'] ?? '',
			'company'    => '',
			'address_1'  => $data['billing_address_1'],
			'address_2'  => $data['billing_address_2'] ?? '',
			'city'       => $data['billing_city'],
			'state'      => $data['billing_state'],
			'postcode'   => $data['billing_postcode'],
			'country'    => $data['billing_country'],
		);

		/**
		 * Filter shipping address before setting.
		 *
		 * @since 1.0.0
		 * @param array    $shipping_address Shipping address data.
		 * @param array    $data             Original checkout data.
		 * @param WC_Order $order            Order object.
		 */
		$shipping_address = apply_filters( 'cod_express_checkout_shipping_address', $shipping_address, $data, $order );

		$order->set_address( $shipping_address, 'shipping' );
	}

	/**
	 * Set payment method on order.
	 *
	 * @param WC_Order $order Order object.
	 */
	private function set_payment_method( $order ) {
		$order->set_payment_method( 'cod' );
		$order->set_payment_method_title( __( 'Cash on Delivery', 'cod-express-checkout' ) );

		// Get the COD gateway to get proper title.
		$gateways = WC()->payment_gateways()->get_available_payment_gateways();
		if ( isset( $gateways['cod'] ) ) {
			$order->set_payment_method_title( $gateways['cod']->get_title() );
		}
	}

	/**
	 * Set customer on order.
	 *
	 * @param WC_Order $order Order object.
	 * @param array    $data  Checkout data.
	 */
	private function set_customer( $order, $data ) {
		// If user is logged in, associate order with user.
		if ( is_user_logged_in() ) {
			$order->set_customer_id( get_current_user_id() );
		} else {
			// Guest checkout.
			$order->set_customer_id( 0 );

			// Try to find existing customer by email.
			if ( ! empty( $data['billing_email'] ) ) {
				$user = get_user_by( 'email', $data['billing_email'] );
				if ( $user ) {
					$order->set_customer_id( $user->ID );
				}
			}
		}
	}

	/**
	 * Set order status.
	 *
	 * @param WC_Order $order Order object.
	 */
	private function set_order_status( $order ) {
		/**
		 * Filter the default order status for COD express orders.
		 *
		 * @since 1.0.0
		 * @param string   $status Default status (processing).
		 * @param WC_Order $order  Order object.
		 */
		$status = apply_filters( 'cod_express_checkout_order_status', 'processing', $order );

		$order->set_status( $status, __( 'Order placed via COD Express Checkout.', 'cod-express-checkout' ) );
	}

	/**
	 * Send order notification emails.
	 *
	 * @param WC_Order $order Order object.
	 */
	private function send_order_emails( $order ) {
		// Trigger WooCommerce order emails.
		$mailer = WC()->mailer();

		// New order notification to admin.
		$new_order_email = $mailer->get_emails()['WC_Email_New_Order'];
		if ( $new_order_email ) {
			$new_order_email->trigger( $order->get_id(), $order );
		}

		// Order confirmation to customer.
		if ( ! empty( $order->get_billing_email() ) ) {
			$customer_processing_email = $mailer->get_emails()['WC_Email_Customer_Processing_Order'];
			if ( $customer_processing_email ) {
				$customer_processing_email->trigger( $order->get_id(), $order );
			}
		}

		/**
		 * Fires after order emails are sent.
		 *
		 * @since 1.0.0
		 * @param WC_Order $order Order object.
		 */
		do_action( 'cod_express_checkout_emails_sent', $order );
	}

	/**
	 * Check if an order was created via express checkout.
	 *
	 * @param WC_Order|int $order Order object or ID.
	 * @return bool Whether order is an express checkout order.
	 */
	public static function is_express_order( $order ) {
		if ( is_numeric( $order ) ) {
			$order = wc_get_order( $order );
		}

		if ( ! $order ) {
			return false;
		}

		return '1' === $order->get_meta( '_cod_express_order' );
	}

	/**
	 * Get express checkout orders.
	 *
	 * @param array $args Query arguments.
	 * @return array Array of order IDs or objects.
	 */
	public static function get_express_orders( $args = array() ) {
		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Required for WooCommerce order queries by meta.
		$defaults = array(
			'limit'      => 20,
			'orderby'    => 'date',
			'order'      => 'DESC',
			'meta_key'   => '_cod_express_order',
			'meta_value' => '1',
			'return'     => 'ids',
		);
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value

		$args = wp_parse_args( $args, $defaults );

		return wc_get_orders( $args );
	}

	/**
	 * Get order statistics for express checkout.
	 *
	 * @param string $period Period (day, week, month, year, all).
	 * @return array Statistics array.
	 */
	public static function get_statistics( $period = 'month' ) {
		$date_args = array();

		switch ( $period ) {
			case 'day':
				$date_args['date_created'] = '>' . ( time() - DAY_IN_SECONDS );
				break;
			case 'week':
				$date_args['date_created'] = '>' . ( time() - WEEK_IN_SECONDS );
				break;
			case 'month':
				$date_args['date_created'] = '>' . ( time() - MONTH_IN_SECONDS );
				break;
			case 'year':
				$date_args['date_created'] = '>' . ( time() - YEAR_IN_SECONDS );
				break;
		}

		$orders = self::get_express_orders(
			array_merge(
				array(
					'limit'  => -1,
					'return' => 'objects',
				),
				$date_args
			)
		);

		$stats = array(
			'total_orders'  => 0,
			'total_revenue' => 0,
			'avg_order'     => 0,
		);

		foreach ( $orders as $order ) {
			$stats['total_orders']++;
			$stats['total_revenue'] += $order->get_total();
		}

		if ( $stats['total_orders'] > 0 ) {
			$stats['avg_order'] = $stats['total_revenue'] / $stats['total_orders'];
		}

		return $stats;
	}
}
