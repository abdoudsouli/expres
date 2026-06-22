<?php
/**
 * Main COD Express Checkout class.
 *
 * @package COD_Express_Checkout
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main COD Express Checkout class.
 *
 * Orchestrates all plugin components.
 *
 * @since 1.0.0
 */
class COD_Express_Checkout {

	/**
	 * Single instance of the class.
	 *
	 * @var COD_Express_Checkout|null
	 */
	private static $instance = null;

	/**
	 * Admin instance.
	 *
	 * @var COD_Express_Admin|null
	 */
	public $admin = null;

	/**
	 * Frontend instance.
	 *
	 * @var COD_Express_Frontend|null
	 */
	public $frontend = null;

	/**
	 * AJAX instance.
	 *
	 * @var COD_Express_Ajax|null
	 */
	public $ajax = null;

	/**
	 * Order instance.
	 *
	 * @var COD_Express_Order|null
	 */
	public $order = null;

	/**
	 * Shortcode instance.
	 *
	 * @var COD_Express_Shortcode|null
	 */
	public $shortcode = null;

	/**
	 * Plugin settings.
	 *
	 * @var array
	 */
	private $settings = array();

	/**
	 * Get single instance of the class.
	 *
	 * @return COD_Express_Checkout
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->load_settings();
		$this->init_components();
		$this->init_hooks();
	}

	/**
	 * Prevent cloning.
	 */
	private function __clone() {}

	/**
	 * Prevent unserializing.
	 *
	 * @throws Exception If attempting to unserialize.
	 */
	public function __wakeup() {
		throw new Exception( 'Cannot unserialize singleton' );
	}

	/**
	 * Load plugin settings.
	 */
	private function load_settings() {
		$defaults = array(
			'enabled'           => '1',
			'button_text'       => __( 'Order Now - Pay on Delivery', 'cod-express-checkout' ),
			'form_title'        => __( 'Express COD Checkout', 'cod-express-checkout' ),
			'primary_color'     => '#0073aa',
			'color_scheme'      => 'auto',
			'hide_add_to_cart'  => '0',
			'fields'            => array(),
			'field_order'       => array(),
		);

		$this->settings = wp_parse_args(
			get_option( 'cod_express_checkout_settings', array() ),
			$defaults
		);
	}

	/**
	 * Get settings (alias for backwards compatibility).
	 *
	 * @return array All settings.
	 */
	public function get_settings() {
		return $this->settings;
	}

	/**
	 * Initialize plugin components.
	 */
	private function init_components() {
		// Load required files.
		$this->load_dependencies();

		// Initialize components.
		$this->order = new COD_Express_Order();
		$this->ajax  = new COD_Express_Ajax( $this->order );

		// Initialize admin on admin pages.
		if ( is_admin() ) {
			$this->admin = new COD_Express_Admin();
		}

		// Initialize frontend.
		$this->frontend = new COD_Express_Frontend();

		// Initialize shortcode.
		$this->shortcode = new COD_Express_Shortcode();
	}

	/**
	 * Load required dependencies.
	 */
	private function load_dependencies() {
		$includes_path = COD_EXPRESS_CHECKOUT_PATH . 'includes/';

		require_once $includes_path . 'class-cod-express-admin.php';
		require_once $includes_path . 'class-cod-express-frontend.php';
		require_once $includes_path . 'class-cod-express-ajax.php';
		require_once $includes_path . 'class-cod-express-order.php';
		require_once $includes_path . 'class-cod-express-shortcode.php';
	}

	/**
	 * Initialize hooks.
	 */
	private function init_hooks() {
		// Add custom action hooks for extensibility.
		add_action( 'init', array( $this, 'register_custom_hooks' ) );
	}

	/**
	 * Register custom hooks for developers.
	 */
	public function register_custom_hooks() {
		/**
		 * Fires after COD Express Checkout is fully loaded.
		 *
		 * @since 1.0.0
		 * @param COD_Express_Checkout $this Main plugin instance.
		 */
		do_action( 'cod_express_checkout_loaded', $this );
	}

	/**
	 * Get plugin setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed Setting value.
	 */
	public function get_setting( $key, $default = '' ) {
		if ( isset( $this->settings[ $key ] ) ) {
			return $this->settings[ $key ];
		}
		return $default;
	}

	/**
	 * Get all settings.
	 *
	 * @return array All settings.
	 */
	public function get_all_settings() {
		return $this->settings;
	}

	/**
	 * Check if the plugin is enabled.
	 *
	 * @return bool
	 */
	public function is_enabled() {
		return '1' === $this->get_setting( 'enabled', '1' );
	}

	/**
	 * Get enabled checkout fields.
	 *
	 * @return array Enabled fields configuration.
	 */
	public function get_enabled_fields() {
		$fields      = $this->get_setting( 'fields', array() );
		$field_order = $this->get_setting( 'field_order', array() );

		$enabled_fields = array();

		// Use field order to maintain proper sequence.
		foreach ( $field_order as $field_key ) {
			if ( isset( $fields[ $field_key ] ) && ! empty( $fields[ $field_key ]['enabled'] ) ) {
				$enabled_fields[ $field_key ] = $fields[ $field_key ];
			}
		}

		// Add any fields not in the order (backwards compatibility).
		foreach ( $fields as $field_key => $field_config ) {
			if ( ! isset( $enabled_fields[ $field_key ] ) && ! empty( $field_config['enabled'] ) ) {
				$enabled_fields[ $field_key ] = $field_config;
			}
		}

		return apply_filters( 'cod_express_checkout_enabled_fields', $enabled_fields );
	}

	/**
	 * Get the button text.
	 *
	 * @return string Button text.
	 */
	public function get_button_text() {
		$text = $this->get_setting( 'button_text', __( 'Order Now - Pay on Delivery', 'cod-express-checkout' ) );
		return apply_filters( 'cod_express_checkout_button_text', $text );
	}

	/**
	 * Get the form title.
	 *
	 * @return string Form title.
	 */
	public function get_form_title() {
		$title = $this->get_setting( 'form_title', __( 'Express COD Checkout', 'cod-express-checkout' ) );
		return apply_filters( 'cod_express_checkout_form_title', $title );
	}

	/**
	 * Get primary color.
	 *
	 * @return string Primary color hex code.
	 */
	public function get_primary_color() {
		$color = $this->get_setting( 'primary_color', '#0073aa' );
		return $color ? $color : '#0073aa';
	}

	/**
	 * Check if using theme default button color.
	 *
	 * @return bool Whether to use theme default button styles.
	 */
	public function use_theme_color() {
		return '1' === $this->get_setting( 'use_theme_color', '1' );
	}

	/**
	 * Get color scheme setting.
	 *
	 * @return string Color scheme (auto, light, dark).
	 */
	public function get_color_scheme() {
		return $this->get_setting( 'color_scheme', 'auto' );
	}

	/**
	 * Check if Add to Cart button should be hidden.
	 *
	 * @return bool Whether to hide Add to Cart button.
	 */
	public function should_hide_add_to_cart() {
		return '1' === $this->get_setting( 'hide_add_to_cart', '0' );
	}

	/**
	 * Log debug message using WooCommerce logger when available.
	 *
	 * @param string $message Message to log.
	 * @param mixed  $data    Optional data to log.
	 * @param string $level   Log level (debug, info, notice, warning, error).
	 */
	public static function log( $message, $data = null, $level = 'debug' ) {
		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
			return;
		}

		// Prepare context for logging.
		$context = array( 'source' => 'cod-express-checkout' );

		if ( null !== $data ) {
			$context['data'] = $data;
		}

		// Use WooCommerce logger if available.
		if ( function_exists( 'wc_get_logger' ) ) {
			$logger = wc_get_logger();
			$logger->log( $level, $message, $context );
		} else {
			// Fallback to error_log.
			$log_message = '[COD Express Checkout] ' . $message;
			if ( null !== $data ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r
				$log_message .= ' - Data: ' . print_r( $data, true );
			}
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( $log_message );
		}
	}
}
