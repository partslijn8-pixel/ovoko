/**
 * dashboard-script.js  (v2.1)
 *
 * Handles admin dashboard operations for Ovoko Integration:
 *  1. Category Auto-Mapping  — sends ovoko_auto_map_categories AJAX request.
 *  2. Inline Auto-Save       — saves _ovoko_category_id / _ovoko_car_years on blur and updates sync badges.
 *  3. Excel-like Nav         — moves cursor down to the same column in the next row when hitting Enter.
 *  4. Smart Auto-Fill        — extracts years and self-learns categories for a product row.
 *  5. Push/Update to Ovoko   — pushes a single product, updating dynamic part ID and sync badges.
 *  6. Bulk Macros            — handles bulk smart auto-fill and bulk push synchronization sequentially.
 */
jQuery(document).ready(function ($) {

    /* ======================================================================
       Helper: show a fleeting green ✓ next to the input that just saved.
    ====================================================================== */
    function showSaveIndicator($input) {
        var $indicator = $input.siblings('.ovoko-save-indicator');
        $input.addClass('saved');
        $indicator.addClass('visible');
        setTimeout(function () {
            $indicator.removeClass('visible');
            $input.removeClass('saved');
        }, 2500);
    }

    /* ======================================================================
       Helper: update the status badge dynamically in a product row.
    ====================================================================== */
    function updateRowStatusBadge($row, status) {
        var badgeHtml = '';
        if (status === 'synced') {
            badgeHtml = '<span class="ovoko-status-badge synced" title="Up-to-Date. Synced with Ovoko."><span class="ovoko-status-dot"></span>Synced</span>';
        } else if (status === 'modified') {
            badgeHtml = '<span class="ovoko-status-badge modified" title="Sync Pending. Modified since last sync."><span class="ovoko-status-dot"></span>Sync Pending</span>';
        } else {
            badgeHtml = '<span class="ovoko-status-badge unsynced" title="Unsynced. Never pushed to Ovoko."><span class="ovoko-status-dot"></span>Unsynced</span>';
        }
        $row.find('.ovoko-status-cell').html(badgeHtml);
    }

    /* ======================================================================
       Excel Keyboard Navigation: Enter moves focus to the same column in the row below
    ====================================================================== */
    $(document).on('keydown', '.ovoko-excel-input', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            $(this).blur(); // Trigger blur to save the value
            var metaKey = $(this).data('meta-key');
            var $nextRow = $(this).closest('tr').next('tr');
            if ($nextRow.length) {
                $nextRow.find('.ovoko-excel-input[data-meta-key="' + metaKey + '"]').focus().select();
            }
        }
    });

    /* ======================================================================
       1. Category Auto-Mapping
    ====================================================================== */
    $('#ovoko-run-auto-map-btn').on('click', function (e) {
        e.preventDefault();

        var btn         = $(this);
        var spinner     = $('#ovoko-auto-map-spinner');
        var responseDiv = $('#ovoko-auto-map-response');

        responseDiv.html('');
        spinner.addClass('is-active');
        btn.prop('disabled', true);

        $.post(
            ovoko_dashboard_ajax.ajaxurl,
            {
                action:      'ovoko_auto_map_categories',
                _ajax_nonce: ovoko_dashboard_ajax.nonce_auto_map
            },
            function (response) {
                spinner.removeClass('is-active');
                btn.prop('disabled', false);

                if (response.success) {
                    responseDiv.html(
                        '<div class="notice notice-success inline" style="margin:0;padding:10px;">' +
                        '<p>' + response.data + '</p></div>'
                    );
                } else {
                    responseDiv.html(
                        '<div class="notice notice-error inline" style="margin:0;padding:10px;">' +
                        '<p>' + response.data + '</p></div>'
                    );
                }
            }
        ).fail(function () {
            spinner.removeClass('is-active');
            btn.prop('disabled', false);
            responseDiv.html(
                '<div class="notice notice-error inline" style="margin:0;padding:10px;">' +
                '<p>AJAX request failed. Please try again.</p></div>'
            );
        });
    });

    /* ======================================================================
       2. Inline Auto-Save
       Fires on blur for both category inputs and product inputs.
       Only sends a request when the value has actually changed.
    ====================================================================== */
    $(document).on('blur', '.ovoko-inline-input', function () {
        var $input       = $(this);
        var currentValue = $input.val();
        var originalValue = $input.data('original-value');

        // Nothing changed — skip the request.
        if (currentValue === String(originalValue)) {
            return;
        }

        var productId  = $input.data('product-id');
        var categoryId = $input.data('category-id');
        var metaKey    = $input.data('meta-key');
        var $row       = productId ? $('#ovoko-row-' + productId) : null;

        // Persist the new value as the "original" so a second blur won't re-save.
        $input.data('original-value', currentValue);

        // If this is a category input, send to the category handler
        if (categoryId) {
            $.post(
                ovoko_dashboard_ajax.ajaxurl,
                {
                    action:      'ovoko_inline_save_category_meta',
                    _ajax_nonce: ovoko_dashboard_ajax.nonce_inline_save_cat,
                    category_id: categoryId,
                    meta_key:    metaKey,
                    meta_value:  currentValue
                },
                function (response) {
                    if (response.success) {
                        showSaveIndicator($input);
                    } else {
                        // Revert to original value on failure
                        $input.val(originalValue);
                        $input.data('original-value', originalValue);
                        alert('Save failed: ' + response.data);
                    }
                }
            ).fail(function () {
                $input.val(originalValue);
                $input.data('original-value', originalValue);
                alert('Auto-save AJAX request failed.');
            });
        } else {
            // Product input auto-save
            $.post(
                ovoko_dashboard_ajax.ajaxurl,
                {
                    action:      'ovoko_inline_save_product_meta',
                    _ajax_nonce: ovoko_dashboard_ajax.nonce_inline_save,
                    product_id:  productId,
                    meta_key:    metaKey,
                    meta_value:  currentValue
                },
                function (response) {
                    if (response.success) {
                        showSaveIndicator($input);
                        if (response.data && typeof response.data.value !== 'undefined') {
                            $input.val(response.data.value);
                            $input.data('original-value', response.data.value);
                        }
                        if ($row && response.data && response.data.status) {
                            updateRowStatusBadge($row, response.data.status);
                        }
                    } else {
                        // Revert to original value on failure
                        $input.val(originalValue);
                        $input.data('original-value', originalValue);
                        alert('Save failed: ' + (response.data && response.data.message ? response.data.message : response.data));
                    }
                }
            ).fail(function () {
                $input.val(originalValue);
                $input.data('original-value', originalValue);
                alert('Auto-save AJAX request failed.');
            });
        }
    });

    /* ======================================================================
       3. Row-Level Smart Auto-Fill
       Triggered by clicking the row "Smart Auto-Fill" button.
       Extracts years and self-learns the Category ID.
    ====================================================================== */
    $(document).on('click', '.ovoko-smart-autofill-btn', function (e) {
        e.preventDefault();

        var btn       = $(this);
        var productId = btn.data('product-id');
        var $row      = $('#ovoko-row-' + productId);
        var $spinner  = btn.siblings('.ovoko-extract-spinner');
        var $catInput = $row.find('.ovoko-cat-id-input');
        var $yearsInput = $row.find('.ovoko-car-years-input');

        btn.prop('disabled', true);
        $spinner.addClass('is-active');

        $.post(
            ovoko_dashboard_ajax.ajaxurl,
            {
                action:      'ovoko_smart_autofill_product_data',
                _ajax_nonce: ovoko_dashboard_ajax.nonce_smart_autofill,
                product_id:  productId
            },
            function (response) {
                $spinner.removeClass('is-active');
                btn.prop('disabled', false);

                // Populate fields if returned in response.data (even if success is false)
                if (response.data) {
                    if (response.data.year) {
                        $yearsInput.val(response.data.year);
                        $yearsInput.data('original-value', response.data.year);
                        showSaveIndicator($yearsInput);
                    }
                    if (response.data.category_id) {
                        $catInput.val(response.data.category_id);
                        $catInput.data('original-value', response.data.category_id);
                        showSaveIndicator($catInput);
                    }
                    if (response.data.status) {
                        updateRowStatusBadge($row, response.data.status);
                    }
                }

                if (!response.success) {
                    var msg = (response.data && response.data.message)
                        ? response.data.message
                        : 'Smart Auto-Fill failed.';
                    alert(msg);
                }
            }
        ).fail(function () {
            $spinner.removeClass('is-active');
            btn.prop('disabled', false);
            alert('Smart Auto-Fill AJAX request failed.');
        });
    });

    /* ======================================================================
       4. Push/Update to Ovoko
       Trigger product push or update from the dashboard.
    ====================================================================== */
    $(document).on('click', '.ovoko-push-btn', function (e) {
        e.preventDefault();

        var btn          = $(this);
        var productId    = btn.data('product-id');
        var $row          = $('#ovoko-row-' + productId);
        var $spinner     = btn.siblings('.ovoko-push-spinner');
        var originalText = btn.text().trim();

        btn.prop('disabled', true).text(originalText === 'Update Ovoko' ? 'Updating...' : 'Pushing...');
        $spinner.addClass('is-active');

        $.post(
            ovoko_dashboard_ajax.ajaxurl,
            {
                action:      'ovoko_dashboard_push_product',
                _ajax_nonce: ovoko_dashboard_ajax.nonce_dashboard_push,
                product_id:  productId
            },
            function (response) {
                $spinner.removeClass('is-active');

                if (response.success) {
                    btn.text('Update Ovoko').prop('disabled', false);
                    if (response.data && response.data.part_id) {
                        $row.find('.ovoko-part-id-cell').text(response.data.part_id);
                    }
                    if (response.data && response.data.status) {
                        updateRowStatusBadge($row, response.data.status);
                    }
                    alert('Success: ' + (response.data.message || response.data));
                } else {
                    btn.text(originalText).prop('disabled', false);
                    alert('Push failed: ' + (response.data || 'Unknown error'));
                }
            }
        ).fail(function () {
            $spinner.removeClass('is-active');
            btn.text(originalText).prop('disabled', false);
            alert('Push AJAX request failed.');
        });
    });

    /* ======================================================================
       5. Bulk Macros
    ====================================================================== */
    // Bulk Smart Auto-Fill Grid
    $('#ovoko-bulk-autofill-btn').on('click', function (e) {
        e.preventDefault();
        var $buttons = $('.ovoko-smart-autofill-btn');
        if ($buttons.length === 0) {
            alert('No products available for auto-fill on this page.');
            return;
        }

        var $btn = $(this);
        $btn.prop('disabled', true).addClass('loading');
        var originalText = $btn.html();
        $btn.html('<span class="spinner is-active" style="float:none; margin:0 6px 0 0; vertical-align:middle;"></span>Processing...');

        var index = 0;

        function processNext() {
            if (index >= $buttons.length) {
                $btn.prop('disabled', false).removeClass('loading').html(originalText);
                alert('Bulk Smart Auto-Fill completed.');
                return;
            }

            var $rowBtn = $($buttons[index]);
            var productId = $rowBtn.data('product-id');
            var $row = $('#ovoko-row-' + productId);
            var $spinner = $rowBtn.siblings('.ovoko-extract-spinner');
            var $catInput = $row.find('.ovoko-cat-id-input');
            var $yearsInput = $row.find('.ovoko-car-years-input');

            $rowBtn.prop('disabled', true);
            $spinner.addClass('is-active');

            $.post(
                ovoko_dashboard_ajax.ajaxurl,
                {
                    action:      'ovoko_smart_autofill_product_data',
                    _ajax_nonce: ovoko_dashboard_ajax.nonce_smart_autofill,
                    product_id:  productId
                },
                function (response) {
                    $spinner.removeClass('is-active');
                    $rowBtn.prop('disabled', false);

                    // Populate fields if returned in response.data (even if success is false)
                    if (response.data) {
                        if (response.data.year) {
                            $yearsInput.val(response.data.year);
                            $yearsInput.data('original-value', response.data.year);
                            showSaveIndicator($yearsInput);
                        }
                        if (response.data.category_id) {
                            $catInput.val(response.data.category_id);
                            $catInput.data('original-value', response.data.category_id);
                            showSaveIndicator($catInput);
                        }
                        if (response.data.status) {
                            updateRowStatusBadge($row, response.data.status);
                        }
                    }

                    index++;
                    processNext();
                }
            ).fail(function () {
                $spinner.removeClass('is-active');
                $rowBtn.prop('disabled', false);
                index++;
                processNext();
            });
        }

        processNext();
    });

    // Bulk Sync All Pending (Bulk Push)
    $('#ovoko-bulk-push-btn').on('click', function (e) {
        e.preventDefault();
        var $rowsToSync = $('.ovoko-product-row').filter(function() {
            return $(this).find('.ovoko-status-badge.modified, .ovoko-status-badge.unsynced').length > 0;
        });

        if ($rowsToSync.length === 0) {
            alert('No pending or unsynced products found on this page.');
            return;
        }

        var $btn = $(this);
        $btn.prop('disabled', true).addClass('loading');
        var originalText = $btn.html();
        $btn.html('<span class="spinner is-active" style="float:none; margin:0 6px 0 0; vertical-align:middle;"></span>Syncing...');

        var index = 0;

        function syncNext() {
            if (index >= $rowsToSync.length) {
                $btn.prop('disabled', false).removeClass('loading').html(originalText);
                alert('Bulk push sync completed.');
                return;
            }

            var $row = $($rowsToSync[index]);
            var productId = $row.data('product-id');
            var $pushBtn = $row.find('.ovoko-push-btn');
            var $spinner = $row.find('.ovoko-push-spinner');
            var originalPushText = $pushBtn.text().trim();

            $pushBtn.prop('disabled', true).text(originalPushText === 'Update Ovoko' ? 'Updating...' : 'Pushing...');
            $spinner.addClass('is-active');

            $.post(
                ovoko_dashboard_ajax.ajaxurl,
                {
                    action:      'ovoko_dashboard_push_product',
                    _ajax_nonce: ovoko_dashboard_ajax.nonce_dashboard_push,
                    product_id:  productId
                },
                function (response) {
                    $spinner.removeClass('is-active');

                    if (response.success) {
                        $pushBtn.text('Update Ovoko').prop('disabled', false);
                        if (response.data && response.data.part_id) {
                            $row.find('.ovoko-part-id-cell').text(response.data.part_id);
                        }
                        if (response.data && response.data.status) {
                            updateRowStatusBadge($row, response.data.status);
                        }
                    } else {
                        $pushBtn.text(originalPushText).prop('disabled', false);
                        console.error('Push failed for product ID ' + productId + ': ' + (response.data || 'Unknown error'));
                    }

                    index++;
                    syncNext();
                }
            ).fail(function () {
                $spinner.removeClass('is-active');
                $pushBtn.prop('disabled', false).text(originalPushText);
                console.error('AJAX push request failed for product ID ' + productId);
                index++;
                syncNext();
            });
        }

        syncNext();
    });

    /* ======================================================================
       6. Catalog-Wide Background Operations & Progress UI
    ====================================================================== */
    var globalQueue = [];
    var globalTotal = 0;
    var globalProcessed = 0;
    var globalSuccess = 0;
    var globalFailed = 0;
    var globalFailedList = [];
    var globalAborted = false;
    var globalType = ''; // 'autofill' or 'sync'

    // Button Click: Global Smart Auto-Fill
    $('#ovoko-global-autofill-btn').on('click', function (e) {
        e.preventDefault();
        initGlobalOperation('autofill');
    });

    // Button Click: Global Sync All Pending
    $('#ovoko-global-push-btn').on('click', function (e) {
        e.preventDefault();
        initGlobalOperation('sync');
    });

    // Button Click: Cancel Operation
    $('#ovoko-global-cancel-btn').on('click', function (e) {
        e.preventDefault();
        globalAborted = true;
        $(this).prop('disabled', true).text('Cancelling...');
    });

    // Button Click: Open All Failed Products in New Tabs
    $('#ovoko-global-open-failed-btn').on('click', function (e) {
        e.preventDefault();
        if (globalFailedList.length === 0) return;
        
        var confirmMsg = 'You are about to open ' + globalFailedList.length + ' tabs in your browser. Do you want to proceed?';
        if (!confirm(confirmMsg)) return;

        globalFailedList.forEach(function (prod) {
            var url = 'post.php?post=' + prod.id + '&action=edit';
            window.open(url, '_blank');
        });
    });

    // Button Click: Open All Persistent Failed Products in New Tabs
    $('#ovoko-open-failed-btn').on('click', function (e) {
        e.preventDefault();
        var $failedRows = $('.ovoko-failed-row');
        if ($failedRows.length === 0) {
            alert('No failed products to open.');
            return;
        }

        var confirmMsg = 'You are about to open ' + $failedRows.length + ' tabs in your browser. Do you want to proceed?';
        if (!confirm(confirmMsg)) return;

        $failedRows.each(function () {
            var id = $(this).data('product-id');
            if (id) {
                var url = 'post.php?post=' + id + '&action=edit';
                window.open(url, '_blank');
            }
        });
    });

    // Button Click: Clear Persistent Failure Log in Database
    $('#ovoko-clear-failures-btn').on('click', function (e) {
        e.preventDefault();
        if (!confirm('Are you sure you want to clear all persistent sync failures from the log? This will empty the report but will not affect product data.')) {
            return;
        }

        var $btn = $(this);
        var originalHtml = $btn.html();
        $btn.prop('disabled', true).html('<span class="spinner is-active" style="float:none; margin:0 6px 0 0; vertical-align:middle;"></span>Clearing...');

        $.post(
            ovoko_dashboard_ajax.ajaxurl,
            {
                action:      'ovoko_clear_persistent_failures',
                _ajax_nonce: ovoko_dashboard_ajax.nonce_clear_failures
            },
            function (response) {
                $btn.prop('disabled', false).html(originalHtml);
                if (response.success) {
                    alert(response.data);
                    location.reload();
                } else {
                    alert('Failed to clear log: ' + response.data);
                }
            }
        ).fail(function () {
            $btn.prop('disabled', false).html(originalHtml);
            alert('Failed to communicate with server to clear log.');
        });
    });

    // Initialize Global Processing Queue
    function initGlobalOperation(type) {
        globalType = type;
        globalQueue = [];
        globalTotal = 0;
        globalProcessed = 0;
        globalSuccess = 0;
        globalFailed = 0;
        globalFailedList = [];
        globalAborted = false;

        // UI Reset
        var $progressWrap = $('#ovoko-global-progress-wrap');
        var $errorWrap = $('#ovoko-global-error-wrap');
        var $errorTbody = $('#ovoko-global-error-tbody');
        var $progressBar = $('#ovoko-global-progress-bar');
        var $progressPercent = $('#ovoko-global-progress-percent');
        var $progressTitle = $('#ovoko-global-progress-title');
        var $progressStats = $('#ovoko-global-progress-stats');
        var $cancelBtn = $('#ovoko-global-cancel-btn');

        $progressWrap.slideDown(300);
        $errorWrap.slideUp(300);
        $errorTbody.html('');
        $progressBar.css('width', '0%');
        $progressPercent.text('0%');
        $progressTitle.text(type === 'autofill' ? 'Preparing Global Smart Auto-Fill...' : 'Preparing Global Sync...');
        $progressStats.text('Fetching pending products list from database...');
        $cancelBtn.prop('disabled', false).html('<span class="dashicons dashicons-no-alt" style="font-size: 14px; width: 14px; height: 14px; vertical-align: middle; margin-top: -2px;"></span> Cancel Operation');

        // Disable all grid and global buttons to avoid double execution
        $('.button, .ovoko-macro-btn, .ovoko-smart-autofill-btn, .ovoko-push-btn').prop('disabled', true);
        $cancelBtn.prop('disabled', false); // Except cancel button

        // Fetch product IDs list
        $.post(
            ovoko_dashboard_ajax.ajaxurl,
            {
                action:      'ovoko_get_global_action_ids',
                _ajax_nonce: ovoko_dashboard_ajax.nonce_global_action,
                type:        type
            },
            function (response) {
                if (response.success) {
                    globalQueue = response.data.products;
                    globalTotal = response.data.count;

                    if (globalTotal === 0) {
                        $progressWrap.slideUp(300);
                        alert(type === 'autofill' ? 'Excellent! All products in your catalog are already mapped.' : 'Excellent! All products are already synced.');
                        enableAllButtons();
                        return;
                    }

                    $progressTitle.text(type === 'autofill' ? 'Running Global Smart Auto-Fill...' : 'Running Global Sync...');
                    updateGlobalProgressUI();
                    processNextGlobalProduct();
                } else {
                    $progressWrap.slideUp(300);
                    alert('Failed to initialize: ' + response.data);
                    enableAllButtons();
                }
            }
        ).fail(function () {
            $progressWrap.slideUp(300);
            alert('Failed to communicate with server to initialize global queue.');
            enableAllButtons();
        });
    }

    // Process sequential items in globalQueue
    function processNextGlobalProduct() {
        if (globalAborted) {
            var titleText = globalType === 'sync' ? 'Sync Paused.' : 'Operation Cancelled.';
            var statsText = globalType === 'sync' 
                ? 'Sync Paused. Synced products are stored. You can safely restart at any time. (Processed: ' + globalProcessed + ' | Success: ' + globalSuccess + ' | Failed: ' + globalFailed + ')'
                : 'Processing aborted by user. (Processed: ' + globalProcessed + ' | Success: ' + globalSuccess + ' | Failed: ' + globalFailed + ')';
            
            $('#ovoko-global-progress-title').text(titleText);
            $('#ovoko-global-progress-stats').text(statsText);
            $('#ovoko-global-progress-wrap').find('.spinner').removeClass('is-active');
            enableAllButtons();
            return;
        }

        if (globalProcessed >= globalTotal) {
            // Process completed!
            $('#ovoko-global-progress-title').text('Operation Completed successfully!');
            $('#ovoko-global-progress-wrap').find('.spinner').removeClass('is-active');
            $('#ovoko-global-cancel-btn').prop('disabled', true);
            
            if (globalFailed > 0) {
                $('#ovoko-global-error-wrap').slideDown(300);
            }
            
            alert(globalType === 'autofill' ? 'Catalog Auto-Fill completed successfully!' : 'Catalog push synchronization completed!');
            enableAllButtons();
            
            // Reload grid page to show the fresh updated states
            location.reload();
            return;
        }

        var currentItem = globalQueue[globalProcessed];
        var productId = currentItem.id;
        var productName = currentItem.name;
        var productSku = currentItem.sku;

        // If product is visible in the active spreadsheet grid table, highlight and spin it!
        var $row = $('#ovoko-row-' + productId);
        var $spinner = null;
        if ($row.length > 0) {
            $row.css('background-color', 'rgba(59, 130, 246, 0.08)');
            $spinner = globalType === 'autofill' ? $row.find('.ovoko-extract-spinner') : $row.find('.ovoko-push-spinner');
            if ($spinner.length > 0) $spinner.addClass('is-active');
        }

        // Prepare POST details
        var ajaxAction = globalType === 'autofill' ? 'ovoko_smart_autofill_product_data' : 'ovoko_dashboard_push_product';
        var ajaxNonce = globalType === 'autofill' ? ovoko_dashboard_ajax.nonce_smart_autofill : ovoko_dashboard_ajax.nonce_dashboard_push;

        $.post(
            ovoko_dashboard_ajax.ajaxurl,
            {
                action:      ajaxAction,
                _ajax_nonce: ajaxNonce,
                product_id:  productId
            },
            function (response) {
                // Clear row highlight and spinner
                if ($row.length > 0) {
                    $row.css('background-color', '');
                    if ($spinner) $spinner.removeClass('is-active');
                }

                if (response.success) {
                    globalSuccess++;
                    
                    // If row is visible, update cell values dynamically
                    if ($row.length > 0) {
                        if (globalType === 'autofill') {
                            if (response.data.year) {
                                var $yearsInput = $row.find('.ovoko-car-years-input');
                                $yearsInput.val(response.data.year).data('original-value', response.data.year);
                                showSaveIndicator($yearsInput);
                            }
                            if (response.data.category_id) {
                                var $catInput = $row.find('.ovoko-cat-id-input');
                                $catInput.val(response.data.category_id).data('original-value', response.data.category_id);
                                showSaveIndicator($catInput);
                            }
                        } else {
                            // sync
                            if (response.data.part_id) {
                                $row.find('.ovoko-part-id-cell').text(response.data.part_id);
                            }
                        }

                        if (response.data.status) {
                            updateRowStatusBadge($row, response.data.status);
                        }
                    }
                } else {
                    globalFailed++;
                    var errorMsg = response.data || 'Unknown mapping/sync error.';
                    if (response.data && response.data.message) {
                        errorMsg = response.data.message;
                    }
                    if (typeof response.data === 'string' && response.data.indexOf('|') !== -1) {
                        // Clean up WP_Error string if piped
                        errorMsg = response.data;
                    }

                    // Add to failed products list
                    var failRecord = { id: productId, name: productName, sku: productSku, error: errorMsg };
                    globalFailedList.push(failRecord);

                    // Add row to report table in real-time
                    appendErrorRow(failRecord);
                    
                    if ($row.length > 0 && globalType === 'sync') {
                        // Mark row with warning red glow
                        $row.css('background-color', 'rgba(239, 68, 68, 0.05)');
                    }
                }

                globalProcessed++;
                updateGlobalProgressUI();
                processNextGlobalProduct();
            }
        ).fail(function () {
            // Clear row highlight and spinner
            if ($row.length > 0) {
                $row.css('background-color', '');
                if ($spinner) $spinner.removeClass('is-active');
            }

            globalFailed++;
            var failRecord = { id: productId, name: productName, sku: productSku, error: 'AJAX network timeout or request failed.' };
            globalFailedList.push(failRecord);
            appendErrorRow(failRecord);

            globalProcessed++;
            updateGlobalProgressUI();
            processNextGlobalProduct();
        });
    }

    // Helper: Append a new row to the UI failure report table
    function appendErrorRow(record) {
        var editUrl = 'post.php?post=' + record.id + '&action=edit';
        var rowHtml = '<tr>' +
            '<td style="padding:6px 10px; border-bottom:1px solid #fee2e2;">' + record.id + '</td>' +
            '<td style="padding:6px 10px; border-bottom:1px solid #fee2e2;">' +
                '<strong><a href="' + editUrl + '" target="_blank" style="text-decoration:none; color:#b91c1c;">' + record.name + '</a></strong>' +
            '</td>' +
            '<td style="padding:6px 10px; border-bottom:1px solid #fee2e2;"><code>' + record.sku + '</code></td>' +
            '<td style="padding:6px 10px; border-bottom:1px solid #fee2e2; color:#b91c1c; font-size:12px; font-weight:500;">' + record.error + '</td>' +
            '</tr>';
        
        $('#ovoko-global-error-tbody').append(rowHtml);
    }

    // Helper: Update progress bar metrics and counts
    function updateGlobalProgressUI() {
        var percent = Math.round((globalProcessed / globalTotal) * 100);
        $('#ovoko-global-progress-bar').css('width', percent + '%');
        $('#ovoko-global-progress-percent').text(percent + '%');
        $('#ovoko-global-progress-stats').text(
            'Processed: ' + globalProcessed + ' / ' + globalTotal + 
            ' | Success: ' + globalSuccess + 
            ' | Failed: ' + globalFailed
        );
    }

    // Helper: Enable all buttons on page
    function enableAllButtons() {
        $('.button, .ovoko-macro-btn, .ovoko-smart-autofill-btn, .ovoko-push-btn').prop('disabled', false);
    }

});
