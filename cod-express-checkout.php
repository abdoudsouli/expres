<?php
/**
 * Plugin Name: COD Express Checkout
 * Description: Add a customizable one-click COD checkout form to product pages. Skip cart, skip checkout, more sales.
 * Version: 1.0.0
 * Author: oughoudane
 * Author URI: https://vizify.ca
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: cod-express-checkout
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * WC requires at least: 8.0
 * WC tested up to: 9.0
 *
 * @package COD_Express_Checkout
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin version.
 */
define( 'COD_EXPRESS_CHECKOUT_VERSION', '1.0.0' );

/**
 * Plugin file path.
 */
define( 'COD_EXPRESS_CHECKOUT_FILE', __FILE__ );

/**
 * Plugin directory path.
 */
define( 'COD_EXPRESS_CHECKOUT_PATH', plugin_dir_path( __FILE__ ) );

/**
 * Plugin directory URL.
 */
define( 'COD_EXPRESS_CHECKOUT_URL', plugin_dir_url( __FILE__ ) );

/**
 * Plugin basename.
 */
define( 'COD_EXPRESS_CHECKOUT_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Minimum WooCommerce version required.
 */
define( 'COD_EXPRESS_CHECKOUT_MIN_WC_VERSION', '8.0' );

/**
 * Check if WooCommerce is active.
 *
 * @return bool
 */
function cod_express_checkout_is_woocommerce_active() {
	return class_exists( 'WooCommerce' );
}

/**
 * Check plugin dependencies.
 *
 * @return array Array of error messages.
 */
function cod_express_checkout_check_dependencies() {
	$errors = array();

	// Check WordPress version.
	global $wp_version;
	if ( version_compare( $wp_version, '6.0', '<' ) ) {
		$errors[] = sprintf(
			/* translators: %s: Minimum WordPress version required */
			__( 'COD Express Checkout requires WordPress %s or higher.', 'cod-express-checkout' ),
			'6.0'
		);
	}

	// Check WooCommerce.
	if ( ! cod_express_checkout_is_woocommerce_active() ) {
		$errors[] = __( 'COD Express Checkout requires WooCommerce to be installed and activated.', 'cod-express-checkout' );
	} elseif ( defined( 'WC_VERSION' ) && version_compare( WC_VERSION, COD_EXPRESS_CHECKOUT_MIN_WC_VERSION, '<' ) ) {
		$errors[] = sprintf(
			/* translators: %s: Minimum WooCommerce version required */
			__( 'COD Express Checkout requires WooCommerce %s or higher.', 'cod-express-checkout' ),
			COD_EXPRESS_CHECKOUT_MIN_WC_VERSION
		);
	}

	// Check PHP version.
	if ( version_compare( phpversion(), '7.4', '<' ) ) {
		$errors[] = sprintf(
			/* translators: %s: Minimum PHP version required */
			__( 'COD Express Checkout requires PHP %s or higher.', 'cod-express-checkout' ),
			'7.4'
		);
	}

	return $errors;
}

/**
 * Display admin notices for dependency errors.
 */
function cod_express_checkout_admin_notices() {
	$errors = cod_express_checkout_check_dependencies();

	if ( ! empty( $errors ) ) {
		foreach ( $errors as $error ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $error ) . '</p></div>';
		}
	}
}
add_action( 'admin_notices', 'cod_express_checkout_admin_notices' );

/**
 * Autoload plugin classes.
 *
 * @param string $class_name The class name to load.
 */
function cod_express_checkout_autoloader( $class_name ) {
	// Check if the class belongs to our plugin.
	if ( strpos( $class_name, 'COD_Express_' ) !== 0 ) {
		return;
	}

	// Convert class name to file name.
	$file_name = 'class-' . strtolower( str_replace( '_', '-', $class_name ) ) . '.php';
	$file_path = COD_EXPRESS_CHECKOUT_PATH . 'includes/' . $file_name;

	if ( file_exists( $file_path ) ) {
		require_once $file_path;
	}
}
spl_autoload_register( 'cod_express_checkout_autoloader' );

/**
 * Initialize the plugin.
 */
function cod_express_checkout_init() {
	// Check dependencies.
	$errors = cod_express_checkout_check_dependencies();
	if ( ! empty( $errors ) ) {
		return;
	}

	// Initialize main plugin class.
	COD_Express_Checkout::instance();
}
add_action( 'plugins_loaded', 'cod_express_checkout_init' );

/**
 * Plugin activation hook.
 */
function cod_express_checkout_activate() {
	// Check dependencies.
	$errors = cod_express_checkout_check_dependencies();
	if ( ! empty( $errors ) ) {
		wp_die(
			esc_html( implode( '<br>', $errors ) ),
			esc_html__( 'Plugin Activation Error', 'cod-express-checkout' ),
			array( 'back_link' => true )
		);
	}

	// Set default options.
	$default_options = array(
		'enabled'           => '1',
		'button_text'       => __( 'Order Now - Pay on Delivery', 'cod-express-checkout' ),
		'form_title'        => __( 'Express COD Checkout', 'cod-express-checkout' ),
		'primary_color'     => '#0073aa',
		'fields'            => array(
			'billing_first_name' => array(
				'enabled'  => true,
				'required' => true,
				'label'    => __( 'Full Name', 'cod-express-checkout' ),
			),
			'billing_phone'      => array(
				'enabled'  => true,
				'required' => true,
				'label'    => __( 'Phone Number', 'cod-express-checkout' ),
			),
			'billing_email'      => array(
				'enabled'  => false,
				'required' => false,
				'label'    => __( 'Email Address', 'cod-express-checkout' ),
			),
			'billing_address_1'  => array(
				'enabled'  => true,
				'required' => true,
				'label'    => __( 'Address', 'cod-express-checkout' ),
			),
			'billing_city'       => array(
				'enabled'  => true,
				'required' => true,
				'label'    => __( 'City', 'cod-express-checkout' ),
			),
			'billing_state'      => array(
				'enabled'  => true,
				'required' => false,
				'label'    => __( 'State / Province', 'cod-express-checkout' ),
			),
			'billing_postcode'   => array(
				'enabled'  => true,
				'required' => false,
				'label'    => __( 'Postcode / ZIP', 'cod-express-checkout' ),
			),
			'order_notes'        => array(
				'enabled'  => false,
				'required' => false,
				'label'    => __( 'Order Notes', 'cod-express-checkout' ),
			),
		),
		'field_order'       => array(
			'billing_first_name',
			'billing_phone',
			'billing_email',
			'billing_address_1',
			'billing_city',
			'billing_state',
			'billing_postcode',
			'order_notes',
		),
	);

	// Only set defaults if options don't exist.
	if ( false === get_option( 'cod_express_checkout_settings' ) ) {
		add_option( 'cod_express_checkout_settings', $default_options );
	}

	// Store plugin version.
	update_option( 'cod_express_checkout_version', COD_EXPRESS_CHECKOUT_VERSION );

	// Flush rewrite rules.
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'cod_express_checkout_activate' );

/**
 * Plugin deactivation hook.
 */
function cod_express_checkout_deactivate() {
	// Clear any transients.
	delete_transient( 'cod_express_checkout_cod_enabled' );

	// Flush rewrite rules.
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'cod_express_checkout_deactivate' );

/**
 * Declare HPOS compatibility.
 */
add_action(
	'before_woocommerce_init',
	function() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

/**
 * Add settings link on plugin page.
 *
 * @param array $links Existing plugin links.
 * @return array Modified plugin links.
 */
function cod_express_checkout_plugin_links( $links ) {
	$settings_link = sprintf(
		'<a href="%s">%s</a>',
		admin_url( 'admin.php?page=cod-express-checkout' ),
		__( 'Settings', 'cod-express-checkout' )
	);

	array_unshift( $links, $settings_link );

	return $links;
}
add_filter( 'plugin_action_links_' . COD_EXPRESS_CHECKOUT_BASENAME, 'cod_express_checkout_plugin_links' );
