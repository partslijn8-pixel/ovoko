<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Enqueue Admin Scripts
 */
add_action( 'admin_enqueue_scripts', 'ovoko_admin_enqueue_scripts' );
function ovoko_admin_enqueue_scripts( $hook ) {
    wp_enqueue_script( 'ovoko-admin-script', plugin_dir_url( __FILE__ ) . '../assets/js/admin-script.js', array( 'jquery' ), filemtime( plugin_dir_path( __FILE__ ) . '../assets/js/admin-script.js' ), true );
    wp_localize_script( 'ovoko-admin-script', 'ovoko_ajax_obj', array(
        'ajaxurl'        => admin_url( 'admin-ajax.php' ),
        'nonce'          => wp_create_nonce( 'ovoko_push_demo_nonce' ),
        'nonce_autofill' => wp_create_nonce( 'nonce_smart_autofill' )
    ) );
}

/**
 * 1. Product Meta Box (Product Level)
 * Adds a custom meta box to the WooCommerce product edit screen.
 */

// Add the meta box
add_action( 'add_meta_boxes', 'ovoko_add_product_meta_box' );
function ovoko_add_product_meta_box() {
    add_meta_box(
        'ovoko_api_integration_meta_box', // ID
        __( 'Ovoko API Integration', 'ovoko-integration' ), // Title
        'ovoko_product_meta_box_html', // Callback
        'product', // Post type
        'normal', // Context
        'high' // Priority
    );
}

// Render the meta box HTML
function ovoko_product_meta_box_html( $post ) {
    // Add nonce for security
    wp_nonce_field( 'ovoko_save_product_meta_box_data', 'ovoko_product_meta_box_nonce' );

    // Get the WooCommerce product object
    $product = wc_get_product( $post->ID );
    
    // Retrieve current values
    $ovoko_category_id = get_post_meta( $post->ID, '_ovoko_category_id', true );
    $ovoko_part_number = get_post_meta( $post->ID, '_ovoko_part_number', true );
    $ovoko_car_years   = get_post_meta( $post->ID, '_ovoko_car_years', true );
    if ( function_exists( 'ovoko_normalize_car_year' ) ) {
        $ovoko_car_years = ovoko_normalize_car_year( $ovoko_car_years );
    }
    $ovoko_quality     = get_post_meta( $post->ID, '_ovoko_quality', true );
    $ovoko_status      = get_post_meta( $post->ID, '_ovoko_status', true );
    // API-response read-only fields
    $ovoko_car_id      = get_post_meta( $post->ID, '_ovoko_car_id', true );
    $ovoko_part_id     = get_post_meta( $post->ID, '_ovoko_part_id', true );
    $ovoko_issue_note  = get_post_meta( $post->ID, '_ovoko_issue_note', true );
    $ovoko_sync_status = get_post_meta( $post->ID, '_ovoko_sync_status', true );

    // If part number is empty, dynamically populate it with SKU in the UI
    if ( empty( $ovoko_part_number ) && $product ) {
        $ovoko_part_number = $product->get_sku();
    }

    // Defaults
    if ( '' === $ovoko_quality ) { $ovoko_quality = '1'; }
    if ( '' === $ovoko_status )  { $ovoko_status  = '0'; }

    ?>
    <div class="ovoko-meta-box-wrapper" style="padding: 10px 0;">

        <!-- Premium Issue Notice Box -->
        <?php if ( ! empty( $ovoko_issue_note ) ) : ?>
        <div class="ovoko-notice-premium error" style="border-left: 4px solid #ef4444; background: #fdf2f2; padding: 15px; margin-bottom: 20px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.02);">
            <h4 style="margin: 0 0 8px 0; color: #b91c1c; font-weight: 700; display: inline-flex; align-items: center; gap: 6px; font-family: inherit;">
                <span class="dashicons dashicons-warning" style="font-size: 20px; width:20px; height:20px; color: #ef4444;"></span>
                <?php _e( 'Ovoko API Integration Issue Detected', 'ovoko-integration' ); ?>
            </h4>
            <div style="font-size: 13px; line-height: 1.6; color: #7f1d1d; white-space: pre-line;">
                <?php echo esc_html( $ovoko_issue_note ); ?>
            </div>
        </div>
        <?php elseif ( 'synced' === $ovoko_sync_status && ! empty( $ovoko_part_id ) ) : ?>
        <!-- Premium Success Notice Box -->
        <div class="ovoko-notice-premium success" style="border-left: 4px solid #10b981; background: #f0fdf4; padding: 15px; margin-bottom: 20px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.02);">
            <h4 style="margin: 0; color: #065f46; font-weight: 700; display: inline-flex; align-items: center; gap: 6px; font-family: inherit;">
                <span class="dashicons dashicons-yes-alt" style="font-size: 20px; width:20px; height:20px; color: #10b981;"></span>
                <?php _e( 'Product Synced Successfully!', 'ovoko-integration' ); ?>
            </h4>
            <p style="margin: 6px 0 0 0; font-size: 13px; color: #047857;">
                <?php printf( __( 'This product is live on Ovoko under Part ID: %s.', 'ovoko-integration' ), '<strong>' . esc_html( $ovoko_part_id ) . '</strong>' ); ?>
            </p>
        </div>
        <?php endif; ?>

        <!-- Category ID -->
        <p class="form-field">
            <label for="ovoko_category_id" style="display: block; font-weight: bold; margin-bottom: 5px;">
                <?php _e( 'Ovoko Category ID (level_id_3)', 'ovoko-integration' ); ?>
            </label>
            <input type="text" id="ovoko_category_id" name="ovoko_category_id" value="<?php echo esc_attr( $ovoko_category_id ); ?>" style="width: 100%; max-width: 400px;" />
        </p>

        <!-- Part Number -->
        <p class="form-field" style="margin-top: 15px;">
            <label for="ovoko_part_number" style="display: block; font-weight: bold; margin-bottom: 5px;">
                <?php _e( 'Ovoko Part Number (manufacturer_code)', 'ovoko-integration' ); ?>
            </label>
            <input type="text" id="ovoko_part_number" name="ovoko_part_number" value="<?php echo esc_attr( $ovoko_part_number ); ?>" style="width: 100%; max-width: 400px;" />
            <span class="description" style="display: block; color: #666; font-style: italic; margin-top: 5px;">
                <?php _e( 'If empty, dynamically populated with the product\'s SKU.', 'ovoko-integration' ); ?>
            </span>
        </p>

        <!-- Car Years -->
        <p class="form-field" style="margin-top: 15px;">
            <label for="ovoko_car_years" style="display: block; font-weight: bold; margin-bottom: 5px;">
                <?php _e( 'Car Years (e.g. 2015-2020)', 'ovoko-integration' ); ?>
            </label>
            <input type="text" id="ovoko_car_years" name="ovoko_car_years" value="<?php echo esc_attr( $ovoko_car_years ); ?>" style="width: 100%; max-width: 400px;" />
        </p>

        <!-- Quality -->
        <p class="form-field" style="margin-top: 15px;">
            <label for="ovoko_quality" style="display: block; font-weight: bold; margin-bottom: 5px;">
                <?php _e( 'Part Quality', 'ovoko-integration' ); ?>
            </label>
            <select id="ovoko_quality" name="ovoko_quality" style="max-width: 400px;">
                <option value="1" <?php selected( $ovoko_quality, '1' ); ?>><?php _e( 'Used (1)', 'ovoko-integration' ); ?></option>
                <option value="2" <?php selected( $ovoko_quality, '2' ); ?>><?php _e( 'New (2)', 'ovoko-integration' ); ?></option>
            </select>
        </p>

        <!-- Status -->
        <p class="form-field" style="margin-top: 15px;">
            <label for="ovoko_status" style="display: block; font-weight: bold; margin-bottom: 5px;">
                <?php _e( 'Listing Status', 'ovoko-integration' ); ?>
            </label>
            <select id="ovoko_status" name="ovoko_status" style="max-width: 400px;">
                <option value="0" <?php selected( $ovoko_status, '0' ); ?>><?php _e( 'Active / Selling (0)', 'ovoko-integration' ); ?></option>
            </select>
        </p>

        <!-- Read-only: Ovoko API Response IDs -->
        <?php if ( $ovoko_car_id || $ovoko_part_id ) : ?>
        <div style="margin-top: 15px; padding: 10px; background: #f9f9f9; border: 1px solid #ddd;">
            <strong><?php _e( 'Ovoko API Response (read-only)', 'ovoko-integration' ); ?></strong>
            <?php if ( $ovoko_car_id ) : ?>
            <p style="margin: 8px 0 0;">
                <label style="font-weight: bold;"><?php _e( 'Car ID:', 'ovoko-integration' ); ?></label>
                <input type="text" value="<?php echo esc_attr( $ovoko_car_id ); ?>" readonly style="width: 100%; max-width: 300px; background: #eee;" />
            </p>
            <?php endif; ?>
            <?php if ( $ovoko_part_id ) : ?>
            <p style="margin: 8px 0 0;">
                <label style="font-weight: bold;"><?php _e( 'Part ID:', 'ovoko-integration' ); ?></label>
                <input type="text" value="<?php echo esc_attr( $ovoko_part_id ); ?>" readonly style="width: 100%; max-width: 300px; background: #eee;" />
            </p>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Push and Auto-Fill Buttons -->
        <div style="margin-top: 20px; padding-top: 15px; border-top: 1px solid #ccc;">
            <button type="button" class="button button-secondary" id="ovoko_autofill_btn" data-post-id="<?php echo esc_attr( $post->ID ); ?>" style="margin-right: 8px;">
                <?php _e( 'Smart Auto-Fill', 'ovoko-integration' ); ?>
            </button>
            <button type="button" class="button button-primary" id="ovoko_push_demo_btn" data-post-id="<?php echo esc_attr( $post->ID ); ?>">
                <?php _e( 'Push to Ovoko Demo', 'ovoko-integration' ); ?>
            </button>
            <span class="spinner" id="ovoko_push_spinner" style="float: none; margin: 0 10px;"></span>
            <div id="ovoko_push_response" style="margin-top: 15px;"></div>
        </div>
    </div>
    <?php
}

// Save the meta box data
add_action( 'save_post_product', 'ovoko_save_product_meta_box_data' );
function ovoko_save_product_meta_box_data( $post_id ) {
    // Check if our nonce is set.
    if ( ! isset( $_POST['ovoko_product_meta_box_nonce'] ) ) {
        return;
    }

    // Verify that the nonce is valid.
    if ( ! wp_verify_nonce( wp_unslash( $_POST['ovoko_product_meta_box_nonce'] ), 'ovoko_save_product_meta_box_data' ) ) {
        return;
    }

    // If this is an autosave, our form has not been submitted, so we don't want to do anything.
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
        return;
    }

    // Check the user's permissions.
    if ( ! current_user_can( 'edit_post', $post_id ) ) {
        return;
    }

    // Sanitize and save the data
    if ( isset( $_POST['ovoko_category_id'] ) ) {
        update_post_meta( $post_id, '_ovoko_category_id', sanitize_text_field( wp_unslash( $_POST['ovoko_category_id'] ) ) );
    }

    if ( isset( $_POST['ovoko_part_number'] ) ) {
        update_post_meta( $post_id, '_ovoko_part_number', sanitize_text_field( wp_unslash( $_POST['ovoko_part_number'] ) ) );
    }

    if ( isset( $_POST['ovoko_car_years'] ) ) {
        $car_years = sanitize_text_field( wp_unslash( $_POST['ovoko_car_years'] ) );
        if ( function_exists( 'ovoko_normalize_car_year' ) ) {
            $car_years = ovoko_normalize_car_year( $car_years );
        }
        update_post_meta( $post_id, '_ovoko_car_years', $car_years );
    }

    if ( isset( $_POST['ovoko_quality'] ) ) {
        $quality = sanitize_text_field( wp_unslash( $_POST['ovoko_quality'] ) );
        if ( in_array( $quality, array( '1', '2' ), true ) ) {
            update_post_meta( $post_id, '_ovoko_quality', $quality );
        }
    }

    if ( isset( $_POST['ovoko_status'] ) ) {
        $status = sanitize_text_field( wp_unslash( $_POST['ovoko_status'] ) );
        if ( in_array( $status, array( '0' ), true ) ) {
            update_post_meta( $post_id, '_ovoko_status', $status );
        }
    }
}

/**
 * 2. Taxonomy Custom Field (Category Level)
 * Adds custom fields to the WooCommerce Product Categories add/edit screens.
 */

// Add fields to the add category screen
add_action( 'product_cat_add_form_fields', 'ovoko_add_product_cat_fields', 10, 1 );
function ovoko_add_product_cat_fields( $taxonomy ) {
    ?>
    <div class="form-field term-ovoko-model-wrap">
        <label for="ovoko_car_model_id"><?php _e( 'Ovoko Car Model ID', 'ovoko-integration' ); ?></label>
        <input type="text" name="ovoko_car_model_id" id="ovoko_car_model_id" value="" size="40" />
        <p class="description"><?php _e( 'Map this WooCommerce category to an Ovoko car model.', 'ovoko-integration' ); ?></p>
    </div>
    <?php
}

// Add fields to the edit category screen
add_action( 'product_cat_edit_form_fields', 'ovoko_edit_product_cat_fields', 10, 2 );
function ovoko_edit_product_cat_fields( $term, $taxonomy ) {
    // Retrieve current term meta value
    $ovoko_car_model_id = get_term_meta( $term->term_id, 'ovoko_car_model_id', true );
    ?>
    <tr class="form-field term-ovoko-model-wrap">
        <th scope="row"><label for="ovoko_car_model_id"><?php _e( 'Ovoko Car Model ID', 'ovoko-integration' ); ?></label></th>
        <td>
            <input type="text" name="ovoko_car_model_id" id="ovoko_car_model_id" value="<?php echo esc_attr( $ovoko_car_model_id ); ?>" size="40" />
            <p class="description"><?php _e( 'Map this WooCommerce category to an Ovoko car model.', 'ovoko-integration' ); ?></p>
        </td>
    </tr>
    <?php
}

// Save the category fields
add_action( 'created_product_cat', 'ovoko_save_product_cat_fields', 10, 2 );
add_action( 'edited_product_cat', 'ovoko_save_product_cat_fields', 10, 2 );
function ovoko_save_product_cat_fields( $term_id, $tt_id ) {
    if ( isset( $_POST['ovoko_car_model_id'] ) ) {
        // Sanitize and save term meta
        $ovoko_car_model_id = sanitize_text_field( wp_unslash( $_POST['ovoko_car_model_id'] ) );
        update_term_meta( $term_id, 'ovoko_car_model_id', $ovoko_car_model_id );
    }
}
