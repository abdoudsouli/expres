/**
 * COD Express Checkout - Frontend JavaScript
 *
 * Handles form validation and AJAX submission for express checkout.
 *
 * @package COD_Express_Checkout
 */

(function($) {
    'use strict';

    // Debug mode - set to true to see console logs
    var DEBUG = false;

    function log() {
        if (DEBUG && console && console.log) {
            var args = Array.prototype.slice.call(arguments);
            args.unshift('[COD Express]');
            console.log.apply(console, args);
        }
    }

    /**
     * COD Express Checkout Handler
     */
    var CODExpressCheckout = {

        /**
         * Form element
         */
        $form: null,

        /**
         * Submit button element
         */
        $submitBtn: null,

        /**
         * Message container element
         */
        $messageContainer: null,

        /**
         * Original button text
         */
        originalButtonText: '',

        /**
         * Is form currently submitting
         */
        isSubmitting: false,

        /**
         * Initialize the checkout handler
         * Supports multiple forms on the same page via shortcode
         */
        init: function() {
            var self = this;
            
            log('Initializing COD Express Checkout...');
            
            // Find all COD Express checkout forms (supports multiple via shortcode)
            var $forms = $('.cod-express-checkout-form');
            
            log('Found forms:', $forms.length);
            
            if (!$forms.length) {
                log('No forms found, setting up delegated event listener');
                // Set up delegated event listener for dynamically loaded forms
                self.bindDelegatedEvents();
                return;
            }

            // Initialize each form
            $forms.each(function() {
                self.initForm($(this));
            });
            
            // Also set up delegated events as backup
            self.bindDelegatedEvents();
        },

        /**
         * Bind delegated events for dynamically loaded forms
         * This ensures forms work even if loaded after document.ready
         */
        bindDelegatedEvents: function() {
            var self = this;
            
            // Prevent duplicate binding
            if (this.delegatedEventsBound) {
                return;
            }
            this.delegatedEventsBound = true;
            
            log('Setting up delegated event handlers');
            
            // Delegated form submission handler
            $(document).on('submit', '.cod-express-checkout-form', function(e) {
                e.preventDefault();
                e.stopPropagation();
                
                var $form = $(this);
                log('Delegated submit handler triggered for form', $form.attr('id'));
                
                // Check if form has been initialized
                if (!$form.data('cod-express')) {
                    log('Form not initialized, initializing now');
                    self.initForm($form);
                }
                
                self.handleFormSubmit($form);
                return false;
            });
            
            // Delegated button click handler (backup for submit)
            $(document).on('click', '.cod-express-submit-btn', function(e) {
                e.preventDefault();
                e.stopPropagation();
                
                var $btn = $(this);
                var $form = $btn.closest('.cod-express-checkout-form');
                
                log('Button click handler triggered');
                
                if ($form.length) {
                    // Check if form has been initialized
                    if (!$form.data('cod-express')) {
                        log('Form not initialized, initializing now');
                        self.initForm($form);
                    }
                    
                    self.handleFormSubmit($form);
                }
                return false;
            });
        },

        /**
         * Initialize a single form instance
         * 
         * @param {jQuery} $form Form element
         */
        initForm: function($form) {
            var self = this;
            var $submitBtn = $form.find('.cod-express-submit-btn');
            var $messageContainer = $form.find('.cod-express-message');
            var originalButtonText = $submitBtn.text();
            
            // Store form-specific data
            $form.data('cod-express', {
                submitBtn: $submitBtn,
                messageContainer: $messageContainer,
                originalButtonText: originalButtonText,
                isSubmitting: false
            });

            // Bind events for this form
            this.bindFormEvents($form);
        },

        /**
         * Bind event handlers for a specific form
         * 
         * @param {jQuery} $form Form element
         */
        bindFormEvents: function($form) {
            var self = this;

            // Form submission
            $form.on('submit', function(e) {
                e.preventDefault();
                self.handleFormSubmit($(this));
            });

            // Real-time validation on blur
            $form.find('input, textarea').on('blur', function() {
                self.validateField($(this));
            });

            // Clear error on input
            $form.find('input, textarea').on('input', function() {
                self.clearFieldError($(this));
            });

            // Phone number formatting
            $form.find('input[type="tel"]').on('input', function() {
                self.formatPhoneNumber($(this));
            });
        },

        /**
         * Handle form submission for a specific form
         * 
         * @param {jQuery} $form Form element
         */
        handleFormSubmit: function($form) {
            var self = this;
            var formData = $form.data('cod-express');

            log('handleFormSubmit called');
            log('Form data object:', formData);

            // Prevent double submission
            if (formData && formData.isSubmitting) {
                log('Already submitting, returning');
                return;
            }

            // Set current form for legacy method compatibility
            this.$form = $form;
            this.$submitBtn = formData ? formData.submitBtn : $form.find('.cod-express-submit-btn');
            this.$messageContainer = formData ? formData.messageContainer : $form.find('.cod-express-message');
            this.originalButtonText = formData ? formData.originalButtonText : this.$submitBtn.text();

            // Validate form
            log('Validating form...');
            if (!this.validateForm()) {
                log('Form validation failed');
                this.scrollToFirstError();
                return;
            }
            log('Form validation passed');

            // Set submitting state
            if (formData) {
                formData.isSubmitting = true;
                $form.data('cod-express', formData);
            }
            this.setLoadingState(true);
            this.clearMessage();

            // Prepare form data - use product_id from form's data attribute
            var submitData = this.collectFormData();
            
            // Override product_id from form's data attribute if available
            // jQuery converts data-product-id to productId (camelCase)
            var formProductId = $form.data('productId');
            log('Product ID from form data:', formProductId);
            if (formProductId) {
                submitData.product_id = formProductId;
            }

            // Get AJAX URL from config or form data
            // jQuery converts data-ajax-url to ajaxUrl (camelCase)
            var ajaxUrl = this.getConfig('ajaxUrl') || $form.data('ajaxUrl');
            
            log('AJAX URL:', ajaxUrl);
            log('Submit data:', submitData);

            // Validate we have required data
            if (!ajaxUrl) {
                log('ERROR: No AJAX URL found!');
                this.handleError('Configuration error: AJAX URL not found');
                if (formData) {
                    formData.isSubmitting = false;
                    $form.data('cod-express', formData);
                }
                this.setLoadingState(false);
                return;
            }

            if (!submitData.product_id) {
                log('ERROR: No product ID found!');
                this.handleError('Configuration error: Product ID not found');
                if (formData) {
                    formData.isSubmitting = false;
                    $form.data('cod-express', formData);
                }
                this.setLoadingState(false);
                return;
            }

            if (!submitData.nonce) {
                log('ERROR: No nonce found!');
                this.handleError('Configuration error: Security token not found');
                if (formData) {
                    formData.isSubmitting = false;
                    $form.data('cod-express', formData);
                }
                this.setLoadingState(false);
                return;
            }

            log('Sending AJAX request...');

            // Send AJAX request
            $.ajax({
                url: ajaxUrl,
                type: 'POST',
                data: submitData,
                dataType: 'json',
                success: function(response) {
                    log('AJAX success response:', response);
                    self.handleSuccess(response);
                },
                error: function(xhr, status, error) {
                    log('AJAX error:', status, error);
                    log('XHR response:', xhr.responseText);
                    self.handleError(error || 'Server error occurred');
                },
                complete: function() {
                    log('AJAX request complete');
                    if (formData) {
                        formData.isSubmitting = false;
                        $form.data('cod-express', formData);
                    }
                    self.setLoadingState(false);
                }
            });
        },

        /**
         * Legacy init for backwards compatibility
         * Sets up single form reference (first form found)
         */
        initLegacy: function() {
            this.$form = $('.cod-express-checkout-form').first();
            
            if (!this.$form.length) {
                return;
            }

            this.$submitBtn = this.$form.find('.cod-express-submit-btn');
            this.$messageContainer = this.$form.find('.cod-express-message');
            this.originalButtonText = this.$submitBtn.text();

            this.bindEvents();
        },

        /**
         * Bind event handlers (legacy - for single form)
         */
        bindEvents: function() {
            var self = this;

            // Form submission
            this.$form.on('submit', function(e) {
                e.preventDefault();
                self.handleSubmit();
            });

            // Real-time validation on blur
            this.$form.find('input, textarea').on('blur', function() {
                self.validateField($(this));
            });

            // Clear error on input
            this.$form.find('input, textarea').on('input', function() {
                self.clearFieldError($(this));
            });

            // Phone number formatting
            this.$form.find('input[type="tel"]').on('input', function() {
                self.formatPhoneNumber($(this));
            });
        },

        /**
         * Handle form submission
         */
        handleSubmit: function() {
            var self = this;

            // Prevent double submission
            if (this.isSubmitting) {
                return;
            }

            // Validate form
            if (!this.validateForm()) {
                this.scrollToFirstError();
                return;
            }

            // Set submitting state
            this.isSubmitting = true;
            this.setLoadingState(true);
            this.clearMessage();

            // Prepare form data
            var formData = this.collectFormData();

            // Send AJAX request
            $.ajax({
                url: codExpressCheckout.ajaxUrl,
                type: 'POST',
                data: formData,
                dataType: 'json',
                success: function(response) {
                    self.handleSuccess(response);
                },
                error: function(xhr, status, error) {
                    self.handleError(error);
                },
                complete: function() {
                    self.isSubmitting = false;
                    self.setLoadingState(false);
                }
            });
        },

        /**
         * Get config value - reads from global or form data attributes
         *
         * @param {string} key Config key
         * @param {jQuery} $form Form element (optional)
         * @return {mixed} Config value
         */
        getConfig: function(key, $form) {
            $form = $form || this.$form;
            
            // Try global codExpressCheckout first
            if (typeof codExpressCheckout !== 'undefined' && codExpressCheckout[key]) {
                return codExpressCheckout[key];
            }
            
            // Fallback to form data attributes
            // jQuery .data() automatically converts data-kebab-case to camelCase
            // So data-ajax-url is accessed as .data('ajaxUrl')
            if ($form && $form.length) {
                var value = $form.data(key); // Use camelCase key directly
                if (value !== undefined && value !== null && value !== '') {
                    return value;
                }
            }
            
            return null;
        },

        /**
         * Get i18n string - reads from global or returns default
         *
         * @param {string} key i18n key
         * @return {string} Translated string or default
         */
        getI18n: function(key) {
            // Default strings in case codExpressCheckout is not available
            var defaults = {
                processing: 'Processing...',
                error: 'An error occurred. Please try again.',
                requiredField: 'This field is required.',
                invalidEmail: 'Please enter a valid email address.',
                invalidPhone: 'Please enter a valid phone number.',
                viewOrder: 'View Order',
                orderNumber: 'Order #%s'
            };
            
            if (typeof codExpressCheckout !== 'undefined' && codExpressCheckout.i18n && codExpressCheckout.i18n[key]) {
                return codExpressCheckout.i18n[key];
            }
            
            return defaults[key] || key;
        },

        /**
         * Collect form data for submission
         *
         * @return {Object} Form data
         */
        collectFormData: function() {
            log('Collecting form data...');
            
            // jQuery .data() converts data-* attributes to camelCase:
            // data-nonce -> nonce (no change)
            // data-product-id -> productId
            var data = {
                action: 'cod_express_checkout',
                nonce: this.getConfig('nonce') || this.$form.data('nonce'),
                product_id: this.getConfig('productId') || this.$form.data('productId'),
                quantity: this.$form.find('input[name="quantity"]').val() || 1
            };

            log('Initial data:', data);

            // Collect all field values from express checkout form
            this.$form.find('input, textarea, select').each(function() {
                var $field = $(this);
                var name = $field.attr('name');
                
                // Skip honeypot field and quantity (already collected)
                if (name && name !== 'quantity' && name !== 'cod_express_hp') {
                    data[name] = $field.val();
                }
            });

            // For variable products, capture the selected variation
            // WooCommerce stores variation_id in the add-to-cart form
            var $variationInput = $('form.variations_form input[name="variation_id"]');
            if ($variationInput.length && $variationInput.val()) {
                data.variation_id = $variationInput.val();
                log('Found variation ID:', data.variation_id);
                
                // Also capture variation attributes
                $('form.variations_form select[name^="attribute_"]').each(function() {
                    var name = $(this).attr('name');
                    data[name] = $(this).val();
                });
            }

            // Also check for product quantity from WooCommerce quantity input
            var $wcQuantity = $('form.cart input[name="quantity"]');
            if ($wcQuantity.length && $wcQuantity.val()) {
                data.quantity = $wcQuantity.val();
            }

            log('Final collected data:', data);
            return data;
        },

        /**
         * Validate entire form
         *
         * @return {boolean} Whether form is valid
         */
        validateForm: function() {
            var self = this;
            var isValid = true;

            this.$form.find('input, textarea').each(function() {
                var $field = $(this);
                var fieldName = $field.attr('name');
                
                // Skip honeypot field and hidden fields
                if (fieldName === 'cod_express_hp' || $field.attr('type') === 'hidden') {
                    return true; // continue to next iteration
                }
                
                if (!self.validateField($field)) {
                    isValid = false;
                }
            });

            return isValid;
        },

        /**
         * Validate a single field
         *
         * @param {jQuery} $field Field element
         * @return {boolean} Whether field is valid
         */
        validateField: function($field) {
            var value = $field.val().trim();
            var fieldName = $field.attr('name');
            var isRequired = $field.prop('required');
            var type = $field.attr('type');

            // Clear previous errors
            this.clearFieldError($field);

            // Required field validation
            if (isRequired && !value) {
                this.setFieldError($field, this.getI18n('requiredField'));
                return false;
            }

            // Skip further validation if empty and not required
            if (!value) {
                return true;
            }

            // Email validation
            if (type === 'email' && !this.isValidEmail(value)) {
                this.setFieldError($field, this.getI18n('invalidEmail'));
                return false;
            }

            // Phone validation
            if (type === 'tel' && !this.isValidPhone(value)) {
                this.setFieldError($field, this.getI18n('invalidPhone'));
                return false;
            }

            return true;
        },

        /**
         * Validate email format
         *
         * @param {string} email Email address
         * @return {boolean} Whether email is valid
         */
        isValidEmail: function(email) {
            var regex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            return regex.test(email);
        },

        /**
         * Validate phone format
         *
         * @param {string} phone Phone number
         * @return {boolean} Whether phone is valid
         */
        isValidPhone: function(phone) {
            // Remove formatting characters
            var cleaned = phone.replace(/[\s\-\(\)\.]/g, '');
            // Allow optional + prefix and 6-20 digits
            var regex = /^\+?[0-9]{6,20}$/;
            return regex.test(cleaned);
        },

        /**
         * Format phone number as user types
         *
         * @param {jQuery} $field Phone field
         */
        formatPhoneNumber: function($field) {
            var value = $field.val();
            // Remove non-numeric characters except + at start
            var cleaned = value.replace(/[^\d+]/g, '');
            // Only allow + at the beginning
            if (cleaned.indexOf('+') > 0) {
                cleaned = cleaned.replace(/\+/g, '');
            }
            $field.val(cleaned);
        },

        /**
         * Escape HTML to prevent XSS attacks
         *
         * @param {string} text Text to escape
         * @return {string} Escaped text
         */
        escapeHtml: function(text) {
            if (!text) {
                return '';
            }
            var div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        },

        /**
         * Set error on a field
         *
         * @param {jQuery} $field Field element
         * @param {string} message Error message
         */
        setFieldError: function($field, message) {
            var $container = $field.closest('.cod-express-field');
            $container.addClass('has-error').removeClass('has-success');
            $container.find('.cod-express-field-error').text(message);
            
            // Update ARIA attributes for accessibility
            $field.attr('aria-invalid', 'true');
        },

        /**
         * Clear error from a field
         *
         * @param {jQuery} $field Field element
         */
        clearFieldError: function($field) {
            var $container = $field.closest('.cod-express-field');
            $container.removeClass('has-error');
            $container.find('.cod-express-field-error').text('');
            
            // Update ARIA attributes for accessibility
            $field.attr('aria-invalid', 'false');
        },

        /**
         * Set success state on a valid field
         *
         * @param {jQuery} $field Field element
         */
        setFieldSuccess: function($field) {
            var $container = $field.closest('.cod-express-field');
            var value = $field.val().trim();
            
            // Only show success if field has a value
            if (value) {
                $container.addClass('has-success').removeClass('has-error');
            }
            
            // Update ARIA attributes
            $field.attr('aria-invalid', 'false');
        },

        /**
         * Scroll to first error field
         */
        scrollToFirstError: function() {
            var $firstError = this.$form.find('.has-error').first();
            if ($firstError.length) {
                $('html, body').animate({
                    scrollTop: $firstError.offset().top - 100
                }, 300);
                $firstError.find('input, textarea').focus();
            }
        },

        /**
         * Set loading state
         *
         * @param {boolean} loading Whether loading
         */
        setLoadingState: function(loading) {
            if (loading) {
                this.$submitBtn
                    .prop('disabled', true)
                    .addClass('loading')
                    .html('<span class="spinner"></span> ' + this.getI18n('processing'));
                this.$form.addClass('submitting');
            } else {
                this.$submitBtn
                    .prop('disabled', false)
                    .removeClass('loading')
                    .text(this.originalButtonText);
                this.$form.removeClass('submitting');
            }
        },

        /**
         * Handle successful response
         *
         * @param {Object} response Server response
         */
        handleSuccess: function(response) {
            if (response.success && response.data) {
                // Trigger custom event
                $(document).trigger('cod_express_checkout_success', [response.data]);

                // Redirect to Thank You page immediately - FIRST before any popups
                if (response.data.redirect_url) {
                    window.location.href = response.data.redirect_url;
                    return; // Stop execution, page is redirecting
                }

                // Fallback: If no redirect URL, show success message
                this.showMessage('success', response.data.message);
                this.showOrderDetails(response.data);

                // Hide form fields, button and security notice
                this.$form.find('.cod-express-fields').slideUp();
                this.$form.find('.cod-express-submit-btn').slideUp();
                this.$form.find('.cod-express-security-notice').slideUp();
            } else {
                this.handleError(response.data ? response.data.message : this.getI18n('error'));
            }
        },

        /**
         * Handle error response
         *
         * @param {string|Object} error Error message or object
         */
        handleError: function(error) {
            var message = this.getI18n('error');

            if (typeof error === 'string') {
                message = error;
            } else if (error && error.message) {
                message = error.message;
            }

            this.showMessage('error', message);

            // Trigger custom event
            $(document).trigger('cod_express_checkout_error', [message]);
        },

        /**
         * Show message to user
         *
         * @param {string} type Message type (success, error)
         * @param {string} message Message text
         */
        showMessage: function(type, message) {
            var self = this;
            var escapedMessage = this.escapeHtml(message);
            
            this.$messageContainer
                .removeClass('success error hidden')
                .addClass(type)
                .html('<p>' + escapedMessage + '</p>')
                .slideDown(300, function() {
                    // Focus management for accessibility
                    self.$messageContainer.attr('tabindex', '-1').focus();
                });
        },

        /**
         * Clear message
         */
        clearMessage: function() {
            this.$messageContainer
                .removeClass('success error')
                .addClass('hidden')
                .removeAttr('tabindex')
                .empty();
        },

        /**
         * Show order details after successful submission
         *
         * @param {Object} data Order data
         */
        showOrderDetails: function(data) {
            var self = this;
            
            // Escape all user-provided data to prevent XSS
            var escapedMessage = this.escapeHtml(data.message);
            var escapedOrderNumber = this.escapeHtml(data.order_number);
            var orderNumberText = this.getI18n('orderNumber').replace('%s', escapedOrderNumber);
            
            var orderHtml = '<div class="cod-express-order-success" role="status">';
            orderHtml += '<div class="order-icon" aria-hidden="true">✓</div>';
            orderHtml += '<h3>' + escapedMessage + '</h3>';
            orderHtml += '<p class="order-number">' + this.escapeHtml(orderNumberText) + '</p>';
            
            if (data.redirect_url) {
                // Validate URL starts with expected protocol
                var url = data.redirect_url;
                if (url.indexOf('http://') === 0 || url.indexOf('https://') === 0 || url.indexOf('/') === 0) {
                    orderHtml += '<a href="' + this.escapeHtml(url) + '" class="view-order-btn">' + this.escapeHtml(this.getI18n('viewOrder')) + '</a>';
                }
            }
            
            orderHtml += '</div>';

            this.$messageContainer.html(orderHtml);
            
            // Focus on the success message for accessibility
            setTimeout(function() {
                self.$messageContainer.find('.cod-express-order-success').attr('tabindex', '-1').focus();
            }, 100);
        }
    };

    /**
     * Initialize on document ready
     */
    $(document).ready(function() {
        CODExpressCheckout.init();
    });

    /**
     * Expose to global scope for extensibility
     */
    window.CODExpressCheckout = CODExpressCheckout;

})(jQuery);
