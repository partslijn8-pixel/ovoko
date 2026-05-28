jQuery(document).ready(function($) {
    // 1. Push to Ovoko Demo Button
    $('#ovoko_push_demo_btn').on('click', function(e) {
        e.preventDefault();
        var btn = $(this);
        var postId = btn.data('post-id');
        var spinner = $('#ovoko_push_spinner');
        var responseDiv = $('#ovoko_push_response');
        
        spinner.addClass('is-active');
        btn.prop('disabled', true);
        responseDiv.html('');

        $.post(ovoko_ajax_obj.ajaxurl, {
            action: 'ovoko_push_product_demo',
            post_id: postId,
            _ajax_nonce: ovoko_ajax_obj.nonce
        }, function(response) {
            spinner.removeClass('is-active');
            btn.prop('disabled', false);
            
            if (response.success) {
                responseDiv.html('<div class="notice notice-success inline" style="margin: 0; padding: 10px;"><p>' + response.data + '</p></div>');
            } else {
                responseDiv.html('<div class="notice notice-error inline" style="margin: 0; padding: 10px;"><p>' + response.data + '</p></div>');
            }
        }).fail(function() {
            spinner.removeClass('is-active');
            btn.prop('disabled', false);
            responseDiv.html('<div class="notice notice-error inline" style="margin: 0; padding: 10px;"><p>AJAX request failed.</p></div>');
        });
    });

    // 2. Smart Auto-Fill Button
    $('#ovoko_autofill_btn').on('click', function(e) {
        e.preventDefault();
        var btn = $(this);
        var postId = btn.data('post-id');
        var spinner = $('#ovoko_push_spinner');
        var responseDiv = $('#ovoko_push_response');
        
        spinner.addClass('is-active');
        btn.prop('disabled', true);
        responseDiv.html('');

        $.post(ovoko_ajax_obj.ajaxurl, {
            action: 'ovoko_smart_autofill_product_data',
            product_id: postId,
            _ajax_nonce: ovoko_ajax_obj.nonce_autofill
        }, function(response) {
            spinner.removeClass('is-active');
            btn.prop('disabled', false);
            
            // Populate inputs dynamically if returned (even if success is false)
            if (response.data) {
                if (response.data.category_id) {
                    $('#ovoko_category_id').val(response.data.category_id);
                }
                if (response.data.year) {
                    $('#ovoko_car_years').val(response.data.year);
                }
            }

            if (response.success) {
                responseDiv.html('<div class="notice notice-success inline" style="margin: 0; padding: 10px;"><p>Smart Auto-Fill completed successfully!</p></div>');
            } else {
                responseDiv.html('<div class="notice notice-error inline" style="margin: 0; padding: 10px;"><p>' + (response.data && response.data.message ? response.data.message : response.data) + '</p></div>');
            }
        }).fail(function() {
            spinner.removeClass('is-active');
            btn.prop('disabled', false);
            responseDiv.html('<div class="notice notice-error inline" style="margin: 0; padding: 10px;"><p>AJAX request failed.</p></div>');
        });
    });
});
