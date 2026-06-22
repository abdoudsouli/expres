/**
 * COD Express Checkout - Admin JavaScript
 *
 * Handles admin settings page functionality.
 *
 * @package COD_Express_Checkout
 */

(function($) {
    'use strict';

    /**
     * Initialize admin functionality on document ready
     */
    $(document).ready(function() {
        initColorPicker();
        initSortableFields();
        initFieldToggles();
        initColorOptionToggle();
    });

    /**
     * Initialize WordPress color picker
     */
    function initColorPicker() {
        $('.cod-express-color-picker').wpColorPicker();
    }

    /**
     * Initialize color option radio toggle
     */
    function initColorOptionToggle() {
        var $radios = $('.cod-color-option-radio');
        var $colorPicker = $('#cod-primary-color-picker');
        
        if (!$radios.length) {
            return;
        }

        // Handle radio button change
        $radios.on('change', function() {
            var useTheme = $(this).val() === '1';
            
            if (useTheme) {
                // Visually dim color picker when using theme default, but DON'T disable it
                // (disabled inputs are not submitted with the form)
                $colorPicker.closest('.wp-picker-container').addClass('disabled').css('opacity', '0.5');
                $colorPicker.closest('.wp-picker-container').find('button').css('pointer-events', 'none');
            } else {
                // Enable color picker when using custom color
                $colorPicker.closest('.wp-picker-container').removeClass('disabled').css('opacity', '1');
                $colorPicker.closest('.wp-picker-container').find('button').css('pointer-events', 'auto');
            }
        });

        // Trigger change on page load to set initial state
        $radios.filter(':checked').trigger('change');
    }

    /**
     * Initialize sortable fields
     */
    function initSortableFields() {
        var $sortable = $('#cod-express-sortable-fields');

        if (!$sortable.length) {
            return;
        }

        $sortable.sortable({
            handle: '.field-handle',
            cursor: 'move',
            opacity: 0.7,
            placeholder: 'field-item-placeholder',
            tolerance: 'pointer'
        });

        $sortable.disableSelection();
    }

    /**
     * Initialize field enable/disable toggles
     */
    function initFieldToggles() {
        // Toggle field options visibility based on enabled state
        $('.field-enabled input[type="checkbox"]').on('change', function() {
            var $fieldItem = $(this).closest('.field-item');
            var $options = $fieldItem.find('.field-options');

            if ($(this).is(':checked')) {
                $options.slideDown();
                $fieldItem.removeClass('disabled');
            } else {
                $options.slideUp();
                $fieldItem.addClass('disabled');
            }
        });

        // Initialize state on load
        $('.field-enabled input[type="checkbox"]').each(function() {
            var $fieldItem = $(this).closest('.field-item');
            var $options = $fieldItem.find('.field-options');

            if (!$(this).is(':checked')) {
                $options.hide();
                $fieldItem.addClass('disabled');
            }
        });

        // Required checkbox logic
        $('.field-required input[type="checkbox"]').on('change', function() {
            var $enabledCheckbox = $(this).closest('.field-item').find('.field-enabled input');
            
            // If marking as required, ensure field is enabled
            if ($(this).is(':checked') && !$enabledCheckbox.is(':checked')) {
                $enabledCheckbox.prop('checked', true).trigger('change');
            }
        });
    }

})(jQuery);
