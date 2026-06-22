<?php
/**
 * Admin settings class.
 *
 * @package COD_Express_Checkout
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin settings class.
 *
 * Handles the plugin settings page in WordPress admin.
 *
 * @since 1.0.0
 */
class COD_Express_Admin {

	/**
	 * Settings option name.
	 *
	 * @var string
	 */
	private $option_name = 'cod_express_checkout_settings';

	/**
	 * Settings page slug.
	 *
	 * @var string
	 */
	private $page_slug = 'cod-express-checkout';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Add settings page to WooCommerce menu.
	 */
	public function add_settings_page() {
		add_submenu_page(
			'woocommerce',
			__( 'COD Express Checkout', 'cod-express-checkout' ),
			__( 'COD Express', 'cod-express-checkout' ),
			'manage_woocommerce',
			$this->page_slug,
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Register settings.
	 */
	public function register_settings() {
		register_setting(
			'cod_express_checkout_settings_group',
			$this->option_name,
			array( $this, 'sanitize_settings' )
		);

		// General Settings Section.
		add_settings_section(
			'cod_express_general',
			__( 'General Settings', 'cod-express-checkout' ),
			array( $this, 'render_general_section' ),
			$this->page_slug
		);

		add_settings_field(
			'enabled',
			__( 'Enable Plugin', 'cod-express-checkout' ),
			array( $this, 'render_checkbox_field' ),
			$this->page_slug,
			'cod_express_general',
			array(
				'id'          => 'enabled',
				'description' => __( 'Enable the express checkout form on product pages.', 'cod-express-checkout' ),
			)
		);

		add_settings_field(
			'button_text',
			__( 'Button Text', 'cod-express-checkout' ),
			array( $this, 'render_text_field' ),
			$this->page_slug,
			'cod_express_general',
			array(
				'id'          => 'button_text',
				'description' => __( 'Text displayed on the express checkout button.', 'cod-express-checkout' ),
				'placeholder' => __( 'Express Checkout', 'cod-express-checkout' ),
			)
		);

		add_settings_field(
			'color_scheme',
			__( 'Color Scheme', 'cod-express-checkout' ),
			array( $this, 'render_select_field' ),
			$this->page_slug,
			'cod_express_general',
			array(
				'id'          => 'color_scheme',
				'description' => __( 'Choose the form color scheme.', 'cod-express-checkout' ),
				'options'     => array(
					'auto'   => __( 'Auto (inherit from theme)', 'cod-express-checkout' ),
					'light'  => __( 'Always Light', 'cod-express-checkout' ),
					'dark'   => __( 'Always Dark', 'cod-express-checkout' ),
				),
			)
		);

		add_settings_field(
			'use_theme_color',
			__( 'Button Color', 'cod-express-checkout' ),
			array( $this, 'render_color_with_theme_option' ),
			$this->page_slug,
			'cod_express_general',
			array(
				'id'          => 'use_theme_color',
				'description' => __( 'Choose button color styling.', 'cod-express-checkout' ),
			)
		);

		add_settings_field(
			'hide_add_to_cart',
			__( 'Hide Add to Cart Button', 'cod-express-checkout' ),
			array( $this, 'render_checkbox_field' ),
			$this->page_slug,
			'cod_express_general',
			array(
				'id'          => 'hide_add_to_cart',
				'description' => __( 'Hide the default WooCommerce "Add to Cart" button when express checkout is shown.', 'cod-express-checkout' ),
			)
		);

		// Fields Configuration Section.
		add_settings_section(
			'cod_express_fields',
			__( 'Checkout Fields', 'cod-express-checkout' ),
			array( $this, 'render_fields_section' ),
			$this->page_slug
		);

		add_settings_field(
			'fields_config',
			__( 'Configure Fields', 'cod-express-checkout' ),
			array( $this, 'render_fields_config' ),
			$this->page_slug,
			'cod_express_fields'
		);
	}

	/**
	 * Sanitize settings before saving.
	 *
	 * @param array $input Raw settings input.
	 * @return array Sanitized settings.
	 */
	public function sanitize_settings( $input ) {
		$sanitized = array();

		// Checkbox fields.
		$sanitized['enabled']           = isset( $input['enabled'] ) ? '1' : '0';
		$sanitized['hide_add_to_cart']  = isset( $input['hide_add_to_cart'] ) ? '1' : '0';

		// Text fields.
		$sanitized['form_title']      = sanitize_text_field( $input['form_title'] ?? '' );
		$sanitized['button_text']     = sanitize_text_field( $input['button_text'] ?? '' );

		// Button color settings - check the actual value, not just if it's set.
		// Radio buttons always submit a value, so we need to check if it equals '1'.
		$sanitized['use_theme_color'] = ( isset( $input['use_theme_color'] ) && '1' === $input['use_theme_color'] ) ? '1' : '0';
		$sanitized['primary_color']   = sanitize_hex_color( $input['primary_color'] ?? '#0073aa' );
		if ( empty( $sanitized['primary_color'] ) ) {
			$sanitized['primary_color'] = '#0073aa';
		}

		// Select field - Color scheme.
		$allowed_schemes = array( 'auto', 'light', 'dark' );
		$color_scheme    = sanitize_key( $input['color_scheme'] ?? 'auto' );
		$sanitized['color_scheme'] = in_array( $color_scheme, $allowed_schemes, true ) ? $color_scheme : 'auto';

		// Fields configuration.
		$sanitized['fields']      = $this->sanitize_fields_config( $input['fields'] ?? array() );
		$sanitized['field_order'] = $this->sanitize_field_order( $input['field_order'] ?? array() );

		return $sanitized;
	}

	/**
	 * Sanitize fields configuration.
	 *
	 * @param array $fields Raw fields configuration.
	 * @return array Sanitized fields configuration.
	 */
	private function sanitize_fields_config( $fields ) {
		$allowed_fields = $this->get_available_fields();
		$sanitized      = array();

		foreach ( $allowed_fields as $field_key => $field_data ) {
			if ( isset( $fields[ $field_key ] ) ) {
				$sanitized[ $field_key ] = array(
					'enabled'  => isset( $fields[ $field_key ]['enabled'] ) ? (bool) $fields[ $field_key ]['enabled'] : false,
					'required' => isset( $fields[ $field_key ]['required'] ) ? (bool) $fields[ $field_key ]['required'] : false,
					'label'    => sanitize_text_field( $fields[ $field_key ]['label'] ?? $field_data['label'] ),
				);
			} else {
				$sanitized[ $field_key ] = array(
					'enabled'  => false,
					'required' => false,
					'label'    => $field_data['label'],
				);
			}
		}

		return $sanitized;
	}

	/**
	 * Sanitize field order.
	 *
	 * @param array $order Raw field order.
	 * @return array Sanitized field order.
	 */
	private function sanitize_field_order( $order ) {
		$allowed_fields = array_keys( $this->get_available_fields() );
		$sanitized      = array();

		if ( is_array( $order ) ) {
			foreach ( $order as $field_key ) {
				$field_key = sanitize_key( $field_key );
				if ( in_array( $field_key, $allowed_fields, true ) && ! in_array( $field_key, $sanitized, true ) ) {
					$sanitized[] = $field_key;
				}
			}
		}

		// Add any missing fields at the end.
		foreach ( $allowed_fields as $field_key ) {
			if ( ! in_array( $field_key, $sanitized, true ) ) {
				$sanitized[] = $field_key;
			}
		}

		return $sanitized;
	}

	/**
	 * Get available checkout fields.
	 *
	 * @return array Available fields with default configuration.
	 */
	public function get_available_fields() {
		$fields = array(
			'billing_first_name' => array(
				'label'    => __( 'Full Name', 'cod-express-checkout' ),
				'type'     => 'text',
				'default'  => true,
				'required' => true,
			),
			'billing_phone'      => array(
				'label'    => __( 'Phone Number', 'cod-express-checkout' ),
				'type'     => 'tel',
				'default'  => true,
				'required' => true,
			),
			'billing_email'      => array(
				'label'    => __( 'Email Address', 'cod-express-checkout' ),
				'type'     => 'email',
				'default'  => false,
				'required' => false,
			),
			'billing_address_1'  => array(
				'label'    => __( 'Address', 'cod-express-checkout' ),
				'type'     => 'textarea',
				'default'  => true,
				'required' => true,
			),
			'billing_city'       => array(
				'label'    => __( 'City', 'cod-express-checkout' ),
				'type'     => 'text',
				'default'  => true,
				'required' => true,
			),
			'billing_state'      => array(
				'label'    => __( 'State / Province', 'cod-express-checkout' ),
				'type'     => 'text',
				'default'  => true,
				'required' => false,
			),
			'billing_postcode'   => array(
				'label'    => __( 'Postcode / ZIP', 'cod-express-checkout' ),
				'type'     => 'text',
				'default'  => true,
				'required' => false,
			),
			'order_notes'        => array(
				'label'    => __( 'Order Notes', 'cod-express-checkout' ),
				'type'     => 'textarea',
				'default'  => false,
				'required' => false,
			),
		);

		/**
		 * Filter available checkout fields.
		 *
		 * @since 1.0.0
		 * @param array $fields Available fields configuration.
		 */
		return apply_filters( 'cod_express_checkout_available_fields', $fields );
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_assets( $hook ) {
		if ( 'woocommerce_page_' . $this->page_slug !== $hook ) {
			return;
		}

		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'jquery-ui-sortable' );

		wp_enqueue_style(
			'cod-express-checkout-admin',
			COD_EXPRESS_CHECKOUT_URL . 'assets/css/admin.css',
			array(),
			COD_EXPRESS_CHECKOUT_VERSION
		);

		wp_enqueue_script(
			'cod-express-checkout-admin',
			COD_EXPRESS_CHECKOUT_URL . 'assets/js/admin.js',
			array( 'jquery', 'wp-color-picker', 'jquery-ui-sortable' ),
			COD_EXPRESS_CHECKOUT_VERSION,
			true
		);

		wp_localize_script(
			'cod-express-checkout-admin',
			'codExpressAdmin',
			array(
				'i18n' => array(
					'dragToReorder' => __( 'Drag to reorder fields', 'cod-express-checkout' ),
				),
			)
		);
	}

	/**
	 * Render the settings page.
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'cod-express-checkout' ) );
		}

		$cod_enabled = $this->is_cod_gateway_enabled();
		?>
		<div class="wrap cod-express-checkout-settings">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<?php if ( ! $cod_enabled ) : ?>
				<div class="notice notice-warning">
					<p>
						<strong><?php esc_html_e( 'Notice:', 'cod-express-checkout' ); ?></strong>
						<?php esc_html_e( 'Cash on Delivery payment method is not enabled. The express checkout form will not appear until COD is activated.', 'cod-express-checkout' ); ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout&section=cod' ) ); ?>">
							<?php esc_html_e( 'Enable COD', 'cod-express-checkout' ); ?>
						</a>
					</p>
				</div>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php
				settings_fields( 'cod_express_checkout_settings_group' );
				do_settings_sections( $this->page_slug );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render general settings section description.
	 */
	public function render_general_section() {
		echo '<p>' . esc_html__( 'Configure the general settings for the express checkout form.', 'cod-express-checkout' ) . '</p>';
	}

	/**
	 * Render fields settings section description.
	 */
	public function render_fields_section() {
		echo '<p>' . esc_html__( 'Configure which fields to show in the express checkout form. Drag to reorder.', 'cod-express-checkout' ) . '</p>';
	}

	/**
	 * Render checkbox field.
	 *
	 * @param array $args Field arguments.
	 */
	public function render_checkbox_field( $args ) {
		$options = get_option( $this->option_name, array() );
		$value   = isset( $options[ $args['id'] ] ) ? $options[ $args['id'] ] : '0';
		?>
		<label>
			<input type="checkbox" 
				   name="<?php echo esc_attr( $this->option_name . '[' . $args['id'] . ']' ); ?>" 
				   value="1" 
				   <?php checked( '1', $value ); ?>>
			<?php echo esc_html( $args['description'] ); ?>
		</label>
		<?php
	}

	/**
	 * Render text field.
	 *
	 * @param array $args Field arguments.
	 */
	public function render_text_field( $args ) {
		$options     = get_option( $this->option_name, array() );
		$value       = isset( $options[ $args['id'] ] ) ? $options[ $args['id'] ] : '';
		$placeholder = isset( $args['placeholder'] ) ? $args['placeholder'] : '';
		?>
		<input type="text" 
			   name="<?php echo esc_attr( $this->option_name . '[' . $args['id'] . ']' ); ?>" 
			   value="<?php echo esc_attr( $value ); ?>"
			   placeholder="<?php echo esc_attr( $placeholder ); ?>"
			   class="regular-text">
		<?php if ( ! empty( $args['description'] ) ) : ?>
			<p class="description"><?php echo esc_html( $args['description'] ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Render textarea field.
	 *
	 * @param array $args Field arguments.
	 */
	public function render_textarea_field( $args ) {
		$options     = get_option( $this->option_name, array() );
		$value       = isset( $options[ $args['id'] ] ) ? $options[ $args['id'] ] : '';
		$placeholder = isset( $args['placeholder'] ) ? $args['placeholder'] : '';
		?>
		<textarea name="<?php echo esc_attr( $this->option_name . '[' . $args['id'] . ']' ); ?>" 
				  rows="3" 
				  class="large-text"
				  placeholder="<?php echo esc_attr( $placeholder ); ?>"><?php echo esc_textarea( $value ); ?></textarea>
		<?php if ( ! empty( $args['description'] ) ) : ?>
			<p class="description"><?php echo esc_html( $args['description'] ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Render color field.
	 *
	 * @param array $args Field arguments.
	 */
	public function render_color_field( $args ) {
		$options = get_option( $this->option_name, array() );
		$value   = isset( $options[ $args['id'] ] ) ? $options[ $args['id'] ] : '#0073aa';
		?>
		<input type="text" 
			   name="<?php echo esc_attr( $this->option_name . '[' . $args['id'] . ']' ); ?>" 
			   value="<?php echo esc_attr( $value ); ?>"
			   class="cod-express-color-picker"
			   data-default-color="#0073aa">
		<?php if ( ! empty( $args['description'] ) ) : ?>
			<p class="description"><?php echo esc_html( $args['description'] ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Render select field.
	 *
	 * @param array $args Field arguments.
	 */
	public function render_select_field( $args ) {
		$options      = get_option( $this->option_name, array() );
		$value        = isset( $options[ $args['id'] ] ) ? $options[ $args['id'] ] : '';
		$field_options = isset( $args['options'] ) ? $args['options'] : array();
		?>
		<select name="<?php echo esc_attr( $this->option_name . '[' . $args['id'] . ']' ); ?>">
			<?php foreach ( $field_options as $option_value => $option_label ) : ?>
				<option value="<?php echo esc_attr( $option_value ); ?>" <?php selected( $value, $option_value ); ?>>
					<?php echo esc_html( $option_label ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<?php if ( ! empty( $args['description'] ) ) : ?>
			<p class="description"><?php echo esc_html( $args['description'] ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Render color field with theme option.
	 *
	 * @param array $args Field arguments.
	 */
	public function render_color_with_theme_option( $args ) {
		$options        = get_option( $this->option_name, array() );
		$use_theme      = isset( $options['use_theme_color'] ) ? $options['use_theme_color'] : '1';
		$primary_color  = isset( $options['primary_color'] ) ? $options['primary_color'] : '#0073aa';
		?>
		<fieldset>
			<label>
				<input type="radio" 
					   name="<?php echo esc_attr( $this->option_name . '[use_theme_color]' ); ?>" 
					   value="1" 
					   class="cod-color-option-radio"
					   <?php checked( '1', $use_theme ); ?>>
				<?php esc_html_e( 'Use theme default button style', 'cod-express-checkout' ); ?>
			</label>
			<br><br>
			<label>
				<input type="radio" 
					   name="<?php echo esc_attr( $this->option_name . '[use_theme_color]' ); ?>" 
					   value="0" 
					   class="cod-color-option-radio"
					   <?php checked( '0', $use_theme ); ?>>
				<?php esc_html_e( 'Use custom color:', 'cod-express-checkout' ); ?>
			</label>
			<input type="text" 
				   name="<?php echo esc_attr( $this->option_name . '[primary_color]' ); ?>" 
				   value="<?php echo esc_attr( $primary_color ); ?>"
				   class="cod-express-color-picker"
				   data-default-color="#0073aa"
				   id="cod-primary-color-picker">
		</fieldset>
		<p class="description"><?php esc_html_e( 'Choose whether to inherit button styles from your theme or use a custom color.', 'cod-express-checkout' ); ?></p>
		<?php
	}

	/**
	 * Render fields configuration.
	 */
	public function render_fields_config() {
		$options         = get_option( $this->option_name, array() );
		$saved_fields    = isset( $options['fields'] ) ? $options['fields'] : array();
		$field_order     = isset( $options['field_order'] ) ? $options['field_order'] : array();
		$available_fields = $this->get_available_fields();

		// Order fields based on saved order.
		$ordered_fields = array();
		foreach ( $field_order as $field_key ) {
			if ( isset( $available_fields[ $field_key ] ) ) {
				$ordered_fields[ $field_key ] = $available_fields[ $field_key ];
			}
		}
		// Add any missing fields.
		foreach ( $available_fields as $field_key => $field_data ) {
			if ( ! isset( $ordered_fields[ $field_key ] ) ) {
				$ordered_fields[ $field_key ] = $field_data;
			}
		}
		?>
		<div class="cod-express-fields-config">
			<ul id="cod-express-sortable-fields" class="sortable-fields">
				<?php foreach ( $ordered_fields as $field_key => $field_data ) : ?>
					<?php
					$saved_config = isset( $saved_fields[ $field_key ] ) ? $saved_fields[ $field_key ] : array();
					$is_enabled   = isset( $saved_config['enabled'] ) ? $saved_config['enabled'] : $field_data['default'];
					$is_required  = isset( $saved_config['required'] ) ? $saved_config['required'] : $field_data['required'];
					$label        = isset( $saved_config['label'] ) ? $saved_config['label'] : $field_data['label'];
					?>
					<li class="field-item" data-field="<?php echo esc_attr( $field_key ); ?>">
						<input type="hidden" 
							   name="<?php echo esc_attr( $this->option_name . '[field_order][]' ); ?>" 
							   value="<?php echo esc_attr( $field_key ); ?>">
						
						<span class="dashicons dashicons-menu field-handle"></span>
						
						<label class="field-enabled">
							<input type="checkbox" 
								   name="<?php echo esc_attr( $this->option_name . '[fields][' . $field_key . '][enabled]' ); ?>" 
								   value="1" 
								   <?php checked( $is_enabled ); ?>>
							<span class="field-name"><?php echo esc_html( $field_data['label'] ); ?></span>
						</label>
						
						<div class="field-options">
							<label class="field-required">
								<input type="checkbox" 
									   name="<?php echo esc_attr( $this->option_name . '[fields][' . $field_key . '][required]' ); ?>" 
									   value="1" 
									   <?php checked( $is_required ); ?>>
								<?php esc_html_e( 'Required', 'cod-express-checkout' ); ?>
							</label>
							
							<label class="field-label">
								<span><?php esc_html_e( 'Label:', 'cod-express-checkout' ); ?></span>
								<input type="text" 
									   name="<?php echo esc_attr( $this->option_name . '[fields][' . $field_key . '][label]' ); ?>" 
									   value="<?php echo esc_attr( $label ); ?>"
									   class="small-text">
							</label>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
			<p class="description">
				<?php esc_html_e( 'Drag fields to reorder. Check to enable, configure required status and custom labels.', 'cod-express-checkout' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Check if COD gateway is enabled.
	 *
	 * @return bool
	 */
	private function is_cod_gateway_enabled() {
		$gateways = WC()->payment_gateways()->get_available_payment_gateways();
		return isset( $gateways['cod'] ) && 'yes' === $gateways['cod']->enabled;
	}
}
