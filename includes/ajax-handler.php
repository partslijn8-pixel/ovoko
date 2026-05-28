<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * AJAX Handler for Ovoko API - Two-Step Import Workflow
 *
 * Step 1: POST to /crm/importCar  -> save car_id to product meta
 * Step 2: POST to /crm/importPart -> save part_id to product meta
 *
 * All requests use application/x-www-form-urlencoded (WordPress default when
 * 'body' is an associative array). Credentials are embedded in every request body.
 */

add_action( 'wp_ajax_ovoko_push_product_demo', 'ovoko_ajax_push_product_demo' );
function ovoko_ajax_push_product_demo() {

    // --- Security ---
    check_ajax_referer( 'ovoko_push_demo_nonce', '_ajax_nonce' );

    if ( ! current_user_can( 'edit_posts' ) ) {
        wp_send_json_error( __( 'Permission denied.', 'ovoko-integration' ) );
    }

    $post_id = isset( $_POST['post_id'] ) ? intval( $_POST['post_id'] ) : 0;
    if ( ! $post_id ) {
        wp_send_json_error( __( 'Invalid product ID.', 'ovoko-integration' ) );
    }

    $product = wc_get_product( $post_id );
    if ( ! $product ) {
        wp_send_json_error( __( 'Product not found.', 'ovoko-integration' ) );
    }

    // Call central push logic
    $result = ovoko_execute_product_push( $post_id );

    if ( ! $result['success'] ) {
        if ( function_exists( 'ovoko_add_sync_failure' ) ) {
            ovoko_add_sync_failure( $post_id, implode( ' | ', $result['messages'] ) );
        }
        wp_send_json_error( implode( ' | ', $result['messages'] ) );
    }

    if ( function_exists( 'ovoko_remove_sync_failure' ) ) {
        ovoko_remove_sync_failure( $post_id );
    }

    wp_send_json_success( implode( ' | ', $result['messages'] ) );
}

// =============================================================================
// Dashboard Product Push: Trigger product push directly from the Admin Dashboard Grid.
// =============================================================================
add_action( 'wp_ajax_ovoko_dashboard_push_product', 'ovoko_dashboard_push_product' );
function ovoko_dashboard_push_product() {

    // --- Security ---
    check_ajax_referer( 'nonce_dashboard_push', '_ajax_nonce' );

    if ( ! current_user_can( 'edit_posts' ) ) {
        wp_send_json_error( __( 'Permission denied.', 'ovoko-integration' ) );
    }

    $product_id = isset( $_POST['product_id'] ) ? intval( $_POST['product_id'] ) : 0;
    if ( ! $product_id ) {
        wp_send_json_error( __( 'Invalid product ID.', 'ovoko-integration' ) );
    }

    $result = ovoko_execute_product_push( $product_id );

    if ( ! $result['success'] ) {
        if ( function_exists( 'ovoko_add_sync_failure' ) ) {
            ovoko_add_sync_failure( $product_id, implode( ' | ', $result['messages'] ) );
        }
        wp_send_json_error( implode( ' | ', $result['messages'] ) );
    }

    if ( function_exists( 'ovoko_remove_sync_failure' ) ) {
        ovoko_remove_sync_failure( $product_id );
    }

    wp_send_json_success( array(
        'message' => implode( ' | ', $result['messages'] ),
        'part_id' => isset( $result['part_id'] ) ? $result['part_id'] : '',
        'status'  => get_post_meta( $product_id, '_ovoko_sync_status', true )
    ) );
}

// =============================================================================
// Auto-Mapping: Match WooCommerce product categories to Ovoko car model IDs.
// Data source: live Ovoko API (/get/car_models), cached via WordPress transient.
// =============================================================================
add_action( 'wp_ajax_ovoko_auto_map_categories', 'ovoko_auto_map_categories' );
function ovoko_auto_map_categories() {

    // --- Security ---
    check_ajax_referer( 'ovoko_auto_map_nonce', '_ajax_nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( __( 'Permission denied.', 'ovoko-integration' ) );
    }

    // --- Fetch car brands from API (or transient cache) ---
    $brands_data = ovoko_api_get_car_brands();
    $brands_map  = array();
    if ( ! is_wp_error( $brands_data ) && is_array( $brands_data ) ) {
        foreach ( $brands_data as $brand ) {
            $b_id   = isset( $brand['id'] )   ? trim( (string) $brand['id'] ) : '';
            $b_name = isset( $brand['name'] ) ? strtolower( trim( $brand['name'] ) ) : '';
            if ( ! empty( $b_id ) && ! empty( $b_name ) ) {
                $brands_map[ $b_id ] = $b_name;
            }
        }
    }

    if ( is_wp_error( $brands_data ) ) {
        wp_send_json_error(
            sprintf(
                /* translators: %s: WP_Error message */
                __( 'Failed to retrieve car brands: %s', 'ovoko-integration' ),
                $brands_data->get_error_message()
            )
        );
    }

    // --- Fetch car models from API (or transient cache) ---
    $models = ovoko_api_get_car_models();

    if ( is_wp_error( $models ) ) {
        wp_send_json_error(
            sprintf(
                /* translators: %s: WP_Error message */
                __( 'Failed to retrieve car models: %s', 'ovoko-integration' ),
                $models->get_error_message()
            )
        );
    }

    // --- Build lookup maps from API data ---
    // Priority 1: composite "manufacturer_name + name" key (e.g. "volkswagen golf").
    // Priority 2: "name" alone.
    // Both sides are lowercased and trimmed before comparison.
    $api_by_composite = array();
    $api_by_name      = array();
    $api_models_list  = array();

    foreach ( $models as $model ) {
        $model_id   = isset( $model['id'] )   ? trim( (string) $model['id'] ) : '';
        $model_name = isset( $model['name'] ) ? strtolower( trim( $model['name'] ) ) : '';
        
        // Resolve manufacturer name using the brand map if possible.
        $brand_val          = isset( $model['brand'] ) ? trim( (string) $model['brand'] ) : '';
        $model_manufacturer = '';
        if ( isset( $brands_map[ $brand_val ] ) ) {
            $model_manufacturer = $brands_map[ $brand_val ];
        } else {
            $model_manufacturer = isset( $model['manufacturer_name'] ) ? strtolower( trim( $model['manufacturer_name'] ) ) : '';
            if ( empty( $model_manufacturer ) ) {
                $model_manufacturer = isset( $model['brand_name'] ) ? strtolower( trim( $model['brand_name'] ) ) : '';
            }
            if ( empty( $model_manufacturer ) && ! empty( $brand_val ) && ! is_numeric( $brand_val ) ) {
                $model_manufacturer = strtolower( $brand_val );
            }
        }

        if ( empty( $model_id ) || empty( $model_name ) ) {
            continue;
        }

        // Keep a list for smart keyword matching
        $api_models_list[] = array(
            'id'           => $model_id,
            'name'         => $model_name,
            'manufacturer' => $model_manufacturer,
        );

        // Composite key
        if ( ! empty( $model_manufacturer ) ) {
            $composite_key = $model_manufacturer . ' ' . $model_name;
            if ( ! isset( $api_by_composite[ $composite_key ] ) ) {
                $api_by_composite[ $composite_key ] = $model_id;
            }
        }

        // Name-only key
        if ( ! isset( $api_by_name[ $model_name ] ) ) {
            $api_by_name[ $model_name ] = $model_id;
        }
    }

    // --- Retrieve all WooCommerce product categories ---
    $categories = get_terms( array(
        'taxonomy'   => 'product_cat',
        'hide_empty' => false,
        'fields'     => 'all',
    ) );

    if ( is_wp_error( $categories ) || empty( $categories ) ) {
        wp_send_json_error( __( 'No WooCommerce product categories found.', 'ovoko-integration' ) );
    }

    $matched = 0;
    $empty   = 0;

    foreach ( $categories as $term ) {
        $category_name_lower = strtolower( trim( $term->name ) );
        $matched_id          = '';

        // Determine full name path by checking the parent category
        $full_category_name = $category_name_lower;
        if ( $term->parent ) {
            $parent_term = get_term( $term->parent, 'product_cat' );
            if ( $parent_term && ! is_wp_error( $parent_term ) ) {
                $full_category_name = strtolower( trim( $parent_term->name ) ) . ' ' . $category_name_lower;
            }
        }

        // Priority 1: Exact composite match using hierarchical full category name
        if ( isset( $api_by_composite[ $full_category_name ] ) ) {
            $matched_id = $api_by_composite[ $full_category_name ];
        }

        // Priority 2: Exact composite match using category name only
        if ( empty( $matched_id ) && isset( $api_by_composite[ $category_name_lower ] ) ) {
            $matched_id = $api_by_composite[ $category_name_lower ];
        }

        // Priority 3: Name-only match using category name only
        if ( empty( $matched_id ) && isset( $api_by_name[ $category_name_lower ] ) ) {
            $matched_id = $api_by_name[ $category_name_lower ];
        }

        // Priority 4: Smart match by extracting the brand from the category name
        if ( empty( $matched_id ) ) {
            foreach ( $brands_map as $b_id => $b_name ) {
                if ( empty( $b_name ) ) {
                    continue;
                }

                // Clean brand name and category name for detection (strip spaces/hyphens)
                $b_name_clean        = str_replace( array( '-', ' ' ), '', $b_name );
                $full_category_clean = str_replace( array( '-', ' ' ), '', $full_category_name );

                // Check if cleaned category name starts with cleaned brand name
                if ( 0 === strpos( $full_category_clean, $b_name_clean ) ) {
                    // Extract the model remainder by stripping the brand name from full category name
                    $remainder = trim( str_replace( $b_name, '', $full_category_name ) );
                    if ( 0 === strpos( $remainder, $b_name ) ) {
                        $remainder = trim( substr( $remainder, strlen( $b_name ) ) );
                    }

                    if ( empty( $remainder ) ) {
                        continue;
                    }

                    foreach ( $api_models_list as $api_model ) {
                        if ( $api_model['manufacturer'] === $b_name ) {
                            $m_name = $api_model['name'];
                            if ( $m_name === $remainder || 0 === strpos( $m_name, $remainder . ' ' ) || 0 === strpos( $remainder, $m_name . ' ' ) ) {
                                $matched_id = $api_model['id'];
                                break 2;
                            }
                        }
                    }
                }
            }
        }

        if ( ! empty( $matched_id ) ) {
            update_term_meta( $term->term_id, 'ovoko_car_model_id', sanitize_text_field( $matched_id ) );
            $matched++;
        } else {
            // No match found — leave the existing meta value untouched.
            $empty++;
        }
    }

    // --- Return statistics ---
    wp_send_json_success(
        sprintf(
            /* translators: 1: matched count, 2: unmatched count, 3: total models fetched */
            __( 'Process complete. %1$d categories matched successfully. %2$d categories left empty. (API returned %3$d car models.)', 'ovoko-integration' ),
            $matched,
            $empty,
            count( $models )
        )
    );
}

// =============================================================================
// Inline Save: update a single product meta field from the Product Grid.
// Allowed meta keys: _ovoko_category_id, _ovoko_car_years
// =============================================================================
add_action( 'wp_ajax_ovoko_inline_save_product_meta', 'ovoko_inline_save_product_meta' );
function ovoko_inline_save_product_meta() {

    // --- Security ---
    check_ajax_referer( 'ovoko_inline_save_nonce', '_ajax_nonce' );

    if ( ! current_user_can( 'edit_posts' ) ) {
        wp_send_json_error( __( 'Permission denied.', 'ovoko-integration' ) );
    }

    $product_id = isset( $_POST['product_id'] ) ? intval( $_POST['product_id'] ) : 0;
    if ( ! $product_id ) {
        wp_send_json_error( __( 'Invalid product ID.', 'ovoko-integration' ) );
    }

    // Only permit these two keys — anything else is rejected.
    $allowed_keys = array( '_ovoko_category_id', '_ovoko_car_years' );
    $meta_key     = isset( $_POST['meta_key'] ) ? sanitize_key( wp_unslash( $_POST['meta_key'] ) ) : '';

    if ( ! in_array( $meta_key, $allowed_keys, true ) ) {
        wp_send_json_error(
            sprintf(
                __( 'Meta key "%s" is not allowed.', 'ovoko-integration' ),
                esc_html( $meta_key )
            )
        );
    }

    $meta_value = isset( $_POST['meta_value'] ) ? sanitize_text_field( wp_unslash( $_POST['meta_value'] ) ) : '';

    if ( '_ovoko_car_years' === $meta_key ) {
        if ( function_exists( 'ovoko_normalize_car_year' ) ) {
            $meta_value = ovoko_normalize_car_year( $meta_value );
        }
    }

    update_post_meta( $product_id, $meta_key, $meta_value );

    // Recalculate sync status based on changes
    if ( function_exists( 'ovoko_calculate_product_sync_hash' ) ) {
        $saved_hash   = get_post_meta( $product_id, '_ovoko_last_sync_hash', true );
        $current_hash = ovoko_calculate_product_sync_hash( $product_id );
        if ( ! empty( $saved_hash ) ) {
            if ( $saved_hash !== $current_hash ) {
                update_post_meta( $product_id, '_ovoko_sync_status', 'modified' );
            } else {
                update_post_meta( $product_id, '_ovoko_sync_status', 'synced' );
            }
        } else {
            update_post_meta( $product_id, '_ovoko_sync_status', 'unsynced' );
        }
    }

    wp_send_json_success( array(
        'message' => sprintf(
            __( 'Saved "%1$s" for product #%2$d.', 'ovoko-integration' ),
            esc_html( $meta_key ),
            $product_id
        ),
        'status'  => get_post_meta( $product_id, '_ovoko_sync_status', true ),
        'value'   => $meta_value
    ) );
}

// =============================================================================
// Smart Extract: scan the product title for a 4-digit year (1900-2099),
// save it to _ovoko_car_years, and return it in the JSON response.
// =============================================================================
add_action( 'wp_ajax_ovoko_extract_year_from_title', 'ovoko_extract_year_from_title' );
function ovoko_extract_year_from_title() {

    // --- Security ---
    check_ajax_referer( 'ovoko_extract_year_nonce', '_ajax_nonce' );

    if ( ! current_user_can( 'edit_posts' ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied.', 'ovoko-integration' ) ) );
    }

    $product_id = isset( $_POST['product_id'] ) ? intval( $_POST['product_id'] ) : 0;
    if ( ! $product_id ) {
        wp_send_json_error( array( 'message' => __( 'Invalid product ID.', 'ovoko-integration' ) ) );
    }

    $post = get_post( $product_id );
    if ( ! $post || 'product' !== $post->post_type ) {
        wp_send_json_error( array( 'message' => __( 'Product not found.', 'ovoko-integration' ) ) );
    }

    $title = $post->post_title;

    // Match range first (e.g. 2015-2020) or single year.
    $year = '';
    if ( preg_match( '/\b((?:19|20)\d{2})\s*-\s*((?:19|20)\d{2})\b/', $title, $matches ) ) {
        $year = $matches[1] . '-' . $matches[2];
    } elseif ( preg_match( '/\b((?:19|20)\d{2})\b/', $title, $matches ) ) {
        $year = $matches[1];
    }

    if ( ! empty( $year ) && function_exists( 'ovoko_normalize_car_year' ) ) {
        $year = ovoko_normalize_car_year( $year );
    }

    if ( empty( $year ) ) {
        wp_send_json_error(
            array( 'message' => __( 'No year (1900-2099) found in the product title.', 'ovoko-integration' ) )
        );
    }

    // Persist to product meta.
    update_post_meta( $product_id, '_ovoko_car_years', sanitize_text_field( $year ) );

    wp_send_json_success( array( 'year' => $year ) );
}

// =============================================================================
// Category Inline Save: update the ovoko_car_model_id term meta for a category.
// =============================================================================
add_action( 'wp_ajax_ovoko_inline_save_category_meta', 'ovoko_inline_save_category_meta' );
function ovoko_inline_save_category_meta() {

    // --- Security ---
    check_ajax_referer( 'ovoko_inline_save_cat_nonce', '_ajax_nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( __( 'Permission denied.', 'ovoko-integration' ) );
    }

    $category_id = isset( $_POST['category_id'] ) ? intval( $_POST['category_id'] ) : 0;
    if ( ! $category_id ) {
        wp_send_json_error( __( 'Invalid category ID.', 'ovoko-integration' ) );
    }

    $allowed_keys = array( 'ovoko_car_model_id' );
    $meta_key     = isset( $_POST['meta_key'] ) ? sanitize_key( wp_unslash( $_POST['meta_key'] ) ) : '';

    if ( ! in_array( $meta_key, $allowed_keys, true ) ) {
        wp_send_json_error(
            sprintf(
                __( 'Meta key "%s" is not allowed.', 'ovoko-integration' ),
                esc_html( $meta_key )
            )
        );
    }

    $meta_value = isset( $_POST['meta_value'] ) ? sanitize_text_field( wp_unslash( $_POST['meta_value'] ) ) : '';

    update_term_meta( $category_id, $meta_key, $meta_value );

    wp_send_json_success(
        sprintf(
            __( 'Saved "%1$s" for category #%2$d.', 'ovoko-integration' ),
            esc_html( $meta_key ),
            $category_id
        )
    );
}

// =============================================================================
// Smart Auto-Fill: Smart extract years & self-learn category ID
// =============================================================================
add_action( 'wp_ajax_ovoko_smart_autofill_product_data', 'ovoko_smart_autofill_product_data' );
function ovoko_smart_autofill_product_data() {
    check_ajax_referer( 'nonce_smart_autofill', '_ajax_nonce' );

    if ( ! current_user_can( 'edit_posts' ) ) {
        wp_send_json_error( __( 'Permission denied.', 'ovoko-integration' ) );
    }

    $product_id = isset( $_POST['product_id'] ) ? intval( $_POST['product_id'] ) : 0;
    if ( ! $product_id ) {
        wp_send_json_error( __( 'Invalid product ID.', 'ovoko-integration' ) );
    }

    $product = wc_get_product( $product_id );
    if ( ! $product ) {
        wp_send_json_error( __( 'Product not found.', 'ovoko-integration' ) );
    }

    $title = $product->get_name();

    // 1. Smart Year Extraction (Ranges and Single Years)
    $year_extracted = '';
    // Check range first (e.g. 2015-2020 or 2015 - 2020)
    if ( preg_match( '/\b((?:19|20)\d{2})\s*-\s*((?:19|20)\d{2})\b/', $title, $matches ) ) {
        $year_extracted = $matches[1] . '-' . $matches[2];
    } elseif ( preg_match( '/\b((?:19|20)\d{2})\b/', $title, $matches ) ) {
        // Single year
        $year_extracted = $matches[1];
    }

    if ( ! empty( $year_extracted ) && function_exists( 'ovoko_normalize_car_year' ) ) {
        $year_extracted = ovoko_normalize_car_year( $year_extracted );
    }

    // 2. Category ID Mapping: Read strictly from Partslijn Part Type Taxonomy
    $suggested_cat_id = '';
    if ( function_exists( 'plt_get_product_ovoko_category_id' ) ) {
        $suggested_cat_id = plt_get_product_ovoko_category_id( $product_id );
    } else {
        $terms = wp_get_post_terms( $product_id, 'partslijn_part_type', array( 'fields' => 'ids' ) );
        if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
            foreach ( $terms as $term_id ) {
                $cat_id = get_term_meta( $term_id, '_ovoko_category_id', true );
                if ( ! empty( $cat_id ) ) {
                    $suggested_cat_id = $cat_id;
                    break;
                }
            }
        }
    }

    $updated = false;
    $prev_years = get_post_meta( $product_id, '_ovoko_car_years', true );
    $prev_cat   = get_post_meta( $product_id, '_ovoko_category_id', true );

    if ( ! empty( $year_extracted ) && $prev_years !== $year_extracted ) {
        update_post_meta( $product_id, '_ovoko_car_years', $year_extracted );
        $updated = true;
    }
    if ( ! empty( $suggested_cat_id ) && $prev_cat !== $suggested_cat_id ) {
        update_post_meta( $product_id, '_ovoko_category_id', $suggested_cat_id );
        $updated = true;
    }

    // Recalculate sync state if meta changed
    if ( $updated && function_exists( 'ovoko_calculate_product_sync_hash' ) ) {
        $saved_hash   = get_post_meta( $product_id, '_ovoko_last_sync_hash', true );
        $current_hash = ovoko_calculate_product_sync_hash( $product_id );
        if ( ! empty( $saved_hash ) ) {
            if ( $saved_hash !== $current_hash ) {
                update_post_meta( $product_id, '_ovoko_sync_status', 'modified' );
            } else {
                update_post_meta( $product_id, '_ovoko_sync_status', 'synced' );
            }
        } else {
            update_post_meta( $product_id, '_ovoko_sync_status', 'unsynced' );
        }
    }

    // Return the final values to populate on the client side
    $final_year = get_post_meta( $product_id, '_ovoko_car_years', true );
    $final_cat  = get_post_meta( $product_id, '_ovoko_category_id', true );

    // Get car model ID from assigned product categories and their ancestors
    $assigned_term_ids  = $product->get_category_ids();
    $term_ids           = $assigned_term_ids;
    foreach ( $assigned_term_ids as $t_id ) {
        $ancestors = get_ancestors( $t_id, 'product_cat' );
        if ( ! empty( $ancestors ) ) {
            $term_ids = array_merge( $term_ids, $ancestors );
        }
    }
    $term_ids           = array_unique( array_map( 'intval', $term_ids ) );
    $ovoko_car_model_id = '';
    if ( ! empty( $term_ids ) ) {
        // 1. Try to find mapped model ID manually first
        foreach ( $term_ids as $t_id ) {
            $mapped_id = get_term_meta( $t_id, 'ovoko_car_model_id', true );
            if ( ! empty( $mapped_id ) ) {
                $ovoko_car_model_id = $mapped_id;
                break;
            }
        }
        
        // 2. Fallback: match dynamically from title
        if ( empty( $ovoko_car_model_id ) ) {
            $brands_data = ovoko_api_get_car_brands();
            $models_data = ovoko_api_get_car_models();
            
            if ( ! is_wp_error( $brands_data ) && ! is_wp_error( $models_data ) ) {
                $product_title_lower  = strtolower( trim( $product->get_name() ) );
                $chassis_extra_terms  = function_exists( 'ovoko_expand_title_chassis_codes' )
                    ? ovoko_expand_title_chassis_codes( $product->get_name() )
                    : array();
                $target_brand_id      = '';

                $product_title_norm = preg_replace( '/([a-zA-Z])([0-9])/', '$1 $2', $product_title_lower );
                $product_title_norm = preg_replace( '/([0-9])([a-zA-Z])/', '$1 $2', $product_title_norm );
                $product_title_norm = preg_replace( '/[()\[\]{}]/', ' ', $product_title_norm );
                $product_title_norm = preg_replace( '/\s+/', ' ', trim( $product_title_norm ) );

                // Helper for robust whole-word and substring model matching in title
                $match_in_title = function( $search ) use ( $product_title_norm, $product_title_lower ) {
                    $search = strtolower( trim( $search ) );
                    if ( empty( $search ) ) {
                        return false;
                    }
                    // 1. Check as a whole word in normalized title
                    if ( preg_match( '/\b' . preg_quote( $search, '/' ) . '\b/i', $product_title_norm ) ) {
                        return true;
                    }
                    // 2. Check as a whole word in lowercased original title
                    if ( preg_match( '/\b' . preg_quote( $search, '/' ) . '\b/i', $product_title_lower ) ) {
                        return true;
                    }
                    // 3. Normalize search (e.g. "a1" becomes "a 1") and check as a whole word in normalized title
                    $search_norm = preg_replace( '/([a-zA-Z])([0-9])/', '$1 $2', $search );
                    $search_norm = preg_replace( '/([0-9])([a-zA-Z])/', '$1 $2', $search_norm );
                    $search_norm = preg_replace( '/\s+/', ' ', trim( $search_norm ) );
                    if ( $search !== $search_norm ) {
                        if ( preg_match( '/\b' . preg_quote( $search_norm, '/' ) . '\b/i', $product_title_norm ) ) {
                            return true;
                        }
                    }
                    // 4. Substring check as fallback for longer model names (>= 3 chars) to avoid false matches on short letters
                    if ( strlen( $search ) >= 3 ) {
                        if ( false !== strpos( $product_title_norm, $search ) || false !== strpos( $product_title_lower, $search ) ) {
                            return true;
                        }
                    }
                    // 5. Special rule for BMW series (1-8): match 3-digit BMW models (e.g. 320i, 328d, 530, 118)
                    if ( preg_match( '/^[1-8]$/', $search ) && false !== strpos( $product_title_lower, 'bmw' ) ) {
                        if ( preg_match( '/\b' . $search . '\d{2}[a-zA-Z]*\b/i', $product_title_lower ) ) {
                            return true;
                        }
                        if ( preg_match( '/\b' . $search . '\d{2}[a-zA-Z]*\b/i', $product_title_norm ) ) {
                            return true;
                        }
                    }
                    return false;
                };

                foreach ( $term_ids as $t_id ) {
                    $brand_term = get_term( $t_id, 'product_cat' );
                    if ( $brand_term && ! is_wp_error( $brand_term ) ) {
                        $brand_name_lower = strtolower( trim( $brand_term->name ) );
                        foreach ( $brands_data as $brand ) {
                            $b_name = isset( $brand['name'] ) ? strtolower( trim( $brand['name'] ) ) : '';
                            $b_name_clean     = str_replace( array( '-', ' ' ), '', $b_name );
                            $brand_term_clean = str_replace( array( '-', ' ' ), '', $brand_name_lower );

                            if ( ! empty( $b_name_clean ) && (
                                $brand_term_clean === $b_name_clean ||
                                false !== strpos( $brand_term_clean, $b_name_clean ) ||
                                false !== strpos( $b_name_clean, $brand_term_clean )
                            ) ) {
                                $target_brand_id = isset( $brand['id'] ) ? trim( (string) $brand['id'] ) : '';
                                break 2;
                            }
                        }
                    }
                }

                if ( ! empty( $target_brand_id ) ) {
                    $candidate_models = array();
                    foreach ( $models_data as $model ) {
                        $m_brand = isset( $model['brand'] ) ? trim( (string) $model['brand'] ) : '';
                        if ( $m_brand === $target_brand_id ) {
                            $candidate_models[] = $model;
                        }
                    }
                    usort( $candidate_models, function( $a, $b ) {
                        $len_a = isset( $a['name'] ) ? strlen( $a['name'] ) : 0;
                        $len_b = isset( $b['name'] ) ? strlen( $b['name'] ) : 0;
                        return $len_b - $len_a;
                    } );

                    foreach ( $candidate_models as $model ) {
                        $m_name = isset( $model['name'] ) ? strtolower( trim( $model['name'] ) ) : '';
                        if ( empty( $m_name ) ) {
                            continue;
                        }
                        foreach ( $chassis_extra_terms as $chassis_model ) {
                            if ( false !== strpos( $chassis_model, $m_name ) || false !== strpos( $m_name, $chassis_model ) ) {
                                $ovoko_car_model_id = isset( $model['id'] ) ? trim( (string) $model['id'] ) : '';
                                break 2;
                            }
                        }
                        if ( empty( $ovoko_car_model_id ) ) {
                            if ( $match_in_title( $m_name ) ) {
                                $ovoko_car_model_id = isset( $model['id'] ) ? trim( (string) $model['id'] ) : '';
                                break;
                            }
                        }
                    }

                    if ( empty( $ovoko_car_model_id ) ) {
                        foreach ( $candidate_models as $model ) {
                            $m_name = isset( $model['name'] ) ? strtolower( trim( $model['name'] ) ) : '';
                            if ( empty( $m_name ) ) {
                                continue;
                            }
                            $m_words    = explode( ' ', $m_name );
                            $first_word = isset( $m_words[0] ) ? trim( $m_words[0] ) : '';
                            if ( ! empty( $first_word ) && strlen( $first_word ) >= 2 ) {
                                if ( $match_in_title( $first_word ) ) {
                                    $ovoko_car_model_id = isset( $model['id'] ) ? trim( (string) $model['id'] ) : '';
                                    break;
                                }
                            }
                        }
                    }
                }
            }
        }
    }

    $missing = array();
    if ( empty( $final_year ) ) {
        $missing[] = __( 'Car Years (Bouwjaar)', 'ovoko-integration' );
    }
    if ( empty( $final_cat ) ) {
        $missing[] = __( 'Category ID (Categorie ID)', 'ovoko-integration' );
    }
    if ( empty( $ovoko_car_model_id ) ) {
        $missing[] = __( 'Car Model ID (Automodel ID)', 'ovoko-integration' );
    }

    if ( ! empty( $missing ) ) {
        wp_send_json_error( array(
            'message'     => sprintf( __( 'Smart Auto-Fill completed, but required fields are still missing: %s', 'ovoko-integration' ), implode( ', ', $missing ) ),
            'year'        => $final_year,
            'category_id' => $final_cat,
            'status'      => get_post_meta( $product_id, '_ovoko_sync_status', true ),
            'updated'     => $updated
        ) );
    }

    wp_send_json_success( array(
        'year'        => $final_year,
        'category_id' => $final_cat,
        'status'      => get_post_meta( $product_id, '_ovoko_sync_status', true ),
        'updated'     => $updated
    ) );
}

// =============================================================================
// Get Global Action IDs: Fetch all product IDs that need syncing or auto-filling.
// =============================================================================
add_action( 'wp_ajax_ovoko_get_global_action_ids', 'ovoko_get_global_action_ids' );
function ovoko_get_global_action_ids() {
    check_ajax_referer( 'nonce_global_action', '_ajax_nonce' );

    if ( ! current_user_can( 'edit_posts' ) ) {
        wp_send_json_error( __( 'Permission denied.', 'ovoko-integration' ) );
    }

    $type = isset( $_POST['type'] ) ? sanitize_key( $_POST['type'] ) : '';
    if ( ! in_array( $type, array( 'autofill', 'sync' ), true ) ) {
        wp_send_json_error( __( 'Invalid operation type.', 'ovoko-integration' ) );
    }

    $query_args = array(
        'post_type'      => 'product',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'fields'         => 'ids',
    );

    if ( 'autofill' === $type ) {
        $query_args['meta_query'] = array(
            'relation' => 'OR',
            array(
                'key'     => '_ovoko_category_id',
                'compare' => 'NOT EXISTS',
            ),
            array(
                'key'     => '_ovoko_category_id',
                'value'   => '',
                'compare' => '=',
            ),
            array(
                'key'     => '_ovoko_car_years',
                'compare' => 'NOT EXISTS',
            ),
            array(
                'key'     => '_ovoko_car_years',
                'value'   => '',
                'compare' => '=',
            ),
        );
    } else {
        // sync
        $query_args['meta_query'] = array(
            'relation' => 'OR',
            array(
                'key'     => '_ovoko_sync_status',
                'value'   => 'synced',
                'compare' => '!=',
            ),
            array(
                'key'     => '_ovoko_sync_status',
                'compare' => 'NOT EXISTS',
            ),
        );
    }

    $product_query = new WP_Query( $query_args );
    $product_ids   = $product_query->posts;

    $products_list = array();
    if ( ! empty( $product_ids ) ) {
        foreach ( $product_ids as $pid ) {
            $product = wc_get_product( $pid );
            if ( $product ) {
                $sku = $product->get_sku();
                $products_list[] = array(
                    'id'   => $pid,
                    'name' => $product->get_name(),
                    'sku'  => ! empty( $sku ) ? $sku : '—',
                );
            }
        }
    }

    wp_send_json_success( array(
        'products' => $products_list,
        'count'    => count( $products_list ),
    ) );
}

// =============================================================================
// Clear Persistent Failures: Clears the saved options database for failed pushes.
// =============================================================================
add_action( 'wp_ajax_ovoko_clear_persistent_failures', 'ovoko_clear_persistent_failures' );
function ovoko_clear_persistent_failures() {
    check_ajax_referer( 'nonce_clear_failures', '_ajax_nonce' );

    if ( ! current_user_can( 'edit_posts' ) ) {
        wp_send_json_error( __( 'Permission denied.', 'ovoko-integration' ) );
    }

    if ( function_exists( 'ovoko_clear_all_sync_failures' ) ) {
        ovoko_clear_all_sync_failures();
    }

    wp_send_json_success( __( 'All persistent failures have been successfully cleared.', 'ovoko-integration' ) );
}