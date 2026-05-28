<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * API Handler - Ovoko Integration
 *
 * Authentication note: Ovoko's demo API does not use a separate login endpoint.
 * Every request must include the credentials inline as form-encoded POST fields.
 * No Bearer token or JSON body is used.
 */

/**
 * Returns the standard credential fields required in every Ovoko API request body.
 * All requests must be sent as application/x-www-form-urlencoded (WordPress default
 * when 'body' is an associative array).
 *
 * @return array
 */
function ovoko_api_get_credentials() {
    return array(
        'username'   => 'demoapi',
        'password'   => 'XbsUi56RDjRDGAa5',
        'user_token' => '697066d11a17b3e7bee9cab53a485cfa',
    );
}

/**
 * Fetch the complete car models list from the Ovoko API.
 *
 * Endpoint: POST https://api.rrr.lt/get/car_models
 * The {brand_id} parameter is NOT required — omitting it returns all models.
 *
 * Results are cached as a WordPress transient for 24 hours to prevent
 * redundant API calls during repeated auto-mapping runs.
 *
 * @param bool $force_refresh  Set true to bypass the cache and re-fetch.
 * @return array|WP_Error  Array of model rows on success, WP_Error on failure.
 *                          Each row is an associative array from the API response,
 *                          guaranteed to have at least 'id' and 'name' keys.
 */
function ovoko_api_get_car_models( $force_refresh = false ) {
    $transient_key = 'ovoko_car_models_cache';

    // --- Return cached data if available ---
    if ( ! $force_refresh ) {
        $cached = get_transient( $transient_key );
        if ( false !== $cached ) {
            return $cached;
        }
    }

    // --- Fetch from API ---
    $response = wp_remote_post(
        'https://api.rrr.lt/get/car_models',
        array(
            'body'    => ovoko_api_get_credentials(),
            'timeout' => 30,
        )
    );

    if ( is_wp_error( $response ) ) {
        return new WP_Error(
            'ovoko_api_request_failed',
            sprintf(
                /* translators: %s: error message from wp_remote_post */
                __( 'API request to /get/car_models failed: %s', 'ovoko-integration' ),
                $response->get_error_message()
            )
        );
    }

    $http_code = wp_remote_retrieve_response_code( $response );
    $body_raw  = wp_remote_retrieve_body( $response );
    $data      = json_decode( $body_raw, true );

    // Expect HTTP 200 and a valid JSON body.
    if ( 200 !== (int) $http_code || ! is_array( $data ) ) {
        return new WP_Error(
            'ovoko_api_bad_response',
            sprintf(
                /* translators: 1: HTTP status code, 2: raw response body */
                __( 'Unexpected response from /get/car_models (HTTP %1$s): %2$s', 'ovoko-integration' ),
                esc_html( (string) $http_code ),
                esc_html( wp_trim_words( $body_raw, 30 ) )
            )
        );
    }

    // The API may wrap results in a top-level key; normalise to a flat list.
    // Try common wrapper keys first, fall back to the root array.
    $models = array();
    if ( isset( $data['list'] ) && is_array( $data['list'] ) ) {
        $models = $data['list'];
    } elseif ( isset( $data['data'] ) && is_array( $data['data'] ) ) {
        $models = $data['data'];
    } elseif ( isset( $data['models'] ) && is_array( $data['models'] ) ) {
        $models = $data['models'];
    } elseif ( isset( $data[0] ) ) {
        // Root-level numeric array — use directly.
        $models = $data;
    }

    if ( empty( $models ) ) {
        return new WP_Error(
            'ovoko_api_empty_response',
            __( 'API returned no car models. The response may be empty or in an unexpected format.', 'ovoko-integration' )
        );
    }

    // --- Cache for 24 hours ---
    set_transient( $transient_key, $models, DAY_IN_SECONDS );

    return $models;
}

/**
 * Fetch the complete car brands list from the Ovoko API.
 *
 * Endpoint: POST https://api.rrr.lt/get/car_brands
 *
 * Results are cached as a WordPress transient for 24 hours to prevent
 * redundant API calls.
 *
 * @param bool $force_refresh  Set true to bypass the cache and re-fetch.
 * @return array|WP_Error  Array of brand rows on success, WP_Error on failure.
 *                          Each row is an associative array with 'id' and 'name' keys.
 */
function ovoko_api_get_car_brands( $force_refresh = false ) {
    $transient_key = 'ovoko_car_brands_cache';

    // --- Return cached data if available ---
    if ( ! $force_refresh ) {
        $cached = get_transient( $transient_key );
        if ( false !== $cached ) {
            return $cached;
        }
    }

    // --- Fetch from API ---
    $response = wp_remote_post(
        'https://api.rrr.lt/get/car_brands',
        array(
            'body'    => ovoko_api_get_credentials(),
            'timeout' => 30,
        )
    );

    if ( is_wp_error( $response ) ) {
        return new WP_Error(
            'ovoko_api_brands_failed',
            sprintf(
                /* translators: %s: error message from wp_remote_post */
                __( 'API request to /get/car_brands failed: %s', 'ovoko-integration' ),
                $response->get_error_message()
            )
        );
    }

    $http_code = wp_remote_retrieve_response_code( $response );
    $body_raw  = wp_remote_retrieve_body( $response );
    $data      = json_decode( $body_raw, true );

    // Expect HTTP 200 and a valid JSON body.
    if ( 200 !== (int) $http_code || ! is_array( $data ) ) {
        return new WP_Error(
            'ovoko_api_brands_bad_response',
            sprintf(
                /* translators: 1: HTTP status code, 2: raw response body */
                __( 'Unexpected response from /get/car_brands (HTTP %1$s): %2$s', 'ovoko-integration' ),
                esc_html( (string) $http_code ),
                esc_html( wp_trim_words( $body_raw, 30 ) )
            )
        );
    }

    $brands = array();
    if ( isset( $data['list'] ) && is_array( $data['list'] ) ) {
        $brands = $data['list'];
    } elseif ( isset( $data['data'] ) && is_array( $data['data'] ) ) {
        $brands = $data['data'];
    } elseif ( isset( $data['brands'] ) && is_array( $data['brands'] ) ) {
        $brands = $data['brands'];
    } elseif ( isset( $data[0] ) ) {
        $brands = $data;
    }

    if ( empty( $brands ) ) {
        return new WP_Error(
            'ovoko_api_brands_empty_response',
            __( 'API returned no car brands.', 'ovoko-integration' )
        );
    }

    // --- Cache for 24 hours ---
    set_transient( $transient_key, $brands, DAY_IN_SECONDS );

    return $brands;
}

/**
 * Centralized logic to push a product to Ovoko (Import Car -> Import Part).
 *
 * @param int $product_id
 * @return array Array with keys: 'success' (bool), 'messages' (array), 'car_id' (string|null), 'part_id' (string|null)
 */
function ovoko_execute_product_push( $product_id ) {
    $product = wc_get_product( $product_id );
    if ( ! $product ) {
        return array( 'success' => false, 'messages' => array( __( 'Product not found.', 'ovoko-integration' ) ) );
    }

    // --- Collect product data ---
    $price    = $product->get_regular_price();
    $sku      = $product->get_sku();

    $ovoko_category_id = get_post_meta( $product_id, '_ovoko_category_id', true );
    $ovoko_part_number = get_post_meta( $product_id, '_ovoko_part_number', true );
    $ovoko_car_years   = get_post_meta( $product_id, '_ovoko_car_years', true );
    $ovoko_car_years   = ovoko_normalize_car_year( $ovoko_car_years );
    $ovoko_quality     = get_post_meta( $product_id, '_ovoko_quality', true );
    $ovoko_status      = get_post_meta( $product_id, '_ovoko_status', true );

    // Fallback: use SKU as manufacturer code if part number is empty
    if ( empty( $ovoko_part_number ) ) {
        $ovoko_part_number = $sku;
    }

    // Fallback defaults
    if ( '' === $ovoko_quality ) { $ovoko_quality = '1'; }
    if ( '' === $ovoko_status )  { $ovoko_status  = '0'; }

    // --- Auto-match Ovoko part category_id from Partslijn Part Type Taxonomy if empty ---
    if ( empty( $ovoko_category_id ) ) {
        if ( function_exists( 'plt_get_product_ovoko_category_id' ) ) {
            $matched_cat = plt_get_product_ovoko_category_id( $product_id );
        } else {
            $matched_cat = '';
            $terms = wp_get_post_terms( $product_id, 'partslijn_part_type', array( 'fields' => 'ids' ) );
            if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
                foreach ( $terms as $term_id ) {
                    $cat_id = get_term_meta( $term_id, '_ovoko_category_id', true );
                    if ( ! empty( $cat_id ) ) {
                        $matched_cat = $cat_id;
                        break;
                    }
                }
            }
        }
        
        if ( ! empty( $matched_cat ) ) {
            $ovoko_category_id = $matched_cat;
            update_post_meta( $product_id, '_ovoko_category_id', sanitize_text_field( $matched_cat ) );
        }
    }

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
        // 1. Try to find if any assigned category has a manually mapped model ID first
        foreach ( $term_ids as $t_id ) {
            $mapped_id = get_term_meta( $t_id, 'ovoko_car_model_id', true );
            if ( ! empty( $mapped_id ) ) {
                $ovoko_car_model_id = $mapped_id;
                break;
            }
        }
        
        // 2. If no model ID is assigned, dynamically match it by scanning categories to find the brand
        if ( empty( $ovoko_car_model_id ) ) {
            // Fetch brands and models
            $brands_data = ovoko_api_get_car_brands();
            $models_data = ovoko_api_get_car_models();
            
            if ( ! is_wp_error( $brands_data ) && ! is_wp_error( $models_data ) ) {
                $product_title_lower  = strtolower( trim( $product->get_name() ) );
                // Expand chassis codes so e.g. "F30" becomes additional keyword "3 series"
                $chassis_extra_terms  = function_exists( 'ovoko_expand_title_chassis_codes' )
                    ? ovoko_expand_title_chassis_codes( $product->get_name() )
                    : array();
                $target_brand_id      = '';

                // Normalize title: attach letters to following numbers (bmw3 -> bmw 3)
                $product_title_norm = preg_replace( '/([a-zA-Z])([0-9])/', '$1 $2', $product_title_lower );
                $product_title_norm = preg_replace( '/([0-9])([a-zA-Z])/', '$1 $2', $product_title_norm );
                // Remove parentheses: C(W204) -> C W204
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

                // Find if any of the assigned categories represents a car brand in Ovoko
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
                    // Filter models belonging to this brand
                    $candidate_models = array();
                    foreach ( $models_data as $model ) {
                        $m_brand = isset( $model['brand'] ) ? trim( (string) $model['brand'] ) : '';
                        if ( $m_brand === $target_brand_id ) {
                            $candidate_models[] = $model;
                        }
                    }

                    // Sort candidates by name length descending (match more specific first)
                    usort( $candidate_models, function( $a, $b ) {
                        $len_a = isset( $a['name'] ) ? strlen( $a['name'] ) : 0;
                        $len_b = isset( $b['name'] ) ? strlen( $b['name'] ) : 0;
                        return $len_b - $len_a;
                    } );

                    // Stage 1: Match model name in normalised title OR chassis-expanded terms
                    foreach ( $candidate_models as $model ) {
                        $m_name = isset( $model['name'] ) ? strtolower( trim( $model['name'] ) ) : '';
                        if ( empty( $m_name ) ) {
                            continue;
                        }

                        // Check chassis-expanded terms first (high confidence)
                        foreach ( $chassis_extra_terms as $chassis_model ) {
                            if ( false !== strpos( $chassis_model, $m_name ) || false !== strpos( $m_name, $chassis_model ) ) {
                                $ovoko_car_model_id = isset( $model['id'] ) ? trim( (string) $model['id'] ) : '';
                                break 2;
                            }
                        }

                        // Then check in title using our robust matcher
                        if ( empty( $ovoko_car_model_id ) ) {
                            if ( $match_in_title( $m_name ) ) {
                                $ovoko_car_model_id = isset( $model['id'] ) ? trim( (string) $model['id'] ) : '';
                                break;
                            }
                        }
                    }

                    // Stage 2: Fallback — match first word of model name in title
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

    // =========================================================================
    // PRE-PUSH VALIDATION — check required fields before sending to API
    // =========================================================================
    // Only validate for the creation flow (update flow uses part_id, not car_model)
    $existing_part_id_check = get_post_meta( $product_id, '_ovoko_part_id', true );
    if ( empty( $existing_part_id_check ) ) {
        $issues = array(
            'no_car_model'   => empty( $ovoko_car_model_id ),
            'no_car_years'   => empty( $ovoko_car_years ),
            'no_category_id' => empty( $ovoko_category_id ),
        );
        $has_issues = ! empty( $issues['no_car_model'] ) || ! empty( $issues['no_car_years'] ) || ! empty( $issues['no_category_id'] );
        if ( $has_issues && function_exists( 'ovoko_build_diagnostic_note' ) ) {
            $note = ovoko_build_diagnostic_note( $issues );
            ovoko_save_issue_note( $product_id, $note );
            $missing_fields = array();
            if ( $issues['no_car_model'] )   { $missing_fields[] = 'car_model'; }
            if ( $issues['no_car_years'] )   { $missing_fields[] = 'car_years'; }
            if ( $issues['no_category_id'] ) { $missing_fields[] = 'category_id'; }
            return array(
                'success'  => false,
                'messages' => array( sprintf(
                    __( '[Pre-push Validation] Ontbrekende velden: %s. Zie de productpagina voor instructies.', 'ovoko-integration' ),
                    implode( ', ', $missing_fields )
                ) ),
            );
        }
    }

    // Get featured image URL (optional for photo fields)
    $thumbnail_id       = $product->get_image_id();
    $featured_image_url = $thumbnail_id ? wp_get_attachment_url( $thumbnail_id ) : '';

    // Base credentials (included in every request)
    $credentials = ovoko_api_get_credentials();

    // =========================================================================
    // UPDATE FLOW
    // =========================================================================
    $existing_part_id = get_post_meta( $product_id, '_ovoko_part_id', true );

    if ( ! empty( $existing_part_id ) ) {
        $update_body = array_merge( $credentials, array(
            'part_id'           => $existing_part_id,
            'category_id'       => $ovoko_category_id,
            'quality'           => $ovoko_quality,
            'status'            => $ovoko_status,
            'price'             => $price,
            'manufacturer_code' => $ovoko_part_number,
            'external_id'       => (string) $product_id,
        ) );

        // Attach featured image if available
        if ( ! empty( $featured_image_url ) ) {
            $update_body['photo']     = $featured_image_url;
            $update_body['photos[0]'] = $featured_image_url;
        }

        $update_response = wp_remote_post( 'https://api.rrr.lt/crm/updatePart', array(
            'body'    => $update_body,
            'timeout' => 20,
        ) );

        if ( is_wp_error( $update_response ) ) {
            $error_msg = sprintf( __( '[Update Part] HTTP request failed: %s', 'ovoko-integration' ), $update_response->get_error_message() );
            if ( function_exists( 'ovoko_build_diagnostic_note' ) ) {
                $note = ovoko_build_diagnostic_note( array( 'api_error' => true ), $error_msg );
                ovoko_save_issue_note( $product_id, $note );
            }
            return array( 'success' => false, 'messages' => array( $error_msg ) );
        }

        $update_body_raw = wp_remote_retrieve_body( $update_response );
        $update_data     = json_decode( $update_body_raw, true );

        if ( ! isset( $update_data['status_code'] ) || $update_data['status_code'] !== 'R200' ) {
            $update_msg = isset( $update_data['msg'] ) ? $update_data['msg'] : $update_body_raw;
            $error_msg = sprintf( __( '[Update Part Failed] status_code: %s | msg: %s', 'ovoko-integration' ),
                isset( $update_data['status_code'] ) ? $update_data['status_code'] : 'N/A',
                $update_msg
            );
            if ( function_exists( 'ovoko_build_diagnostic_note' ) ) {
                $note = ovoko_build_diagnostic_note( array( 'api_error' => true ), $error_msg );
                ovoko_save_issue_note( $product_id, $note );
            }
            return array( 'success' => false, 'messages' => array( $error_msg ) );
        }

        // Save sync state
        $current_hash = ovoko_calculate_product_sync_hash( $product_id );
        update_post_meta( $product_id, '_ovoko_last_sync_hash', $current_hash );
        update_post_meta( $product_id, '_ovoko_sync_status', 'synced' );
        update_post_meta( $product_id, '_ovoko_last_sync_time', current_time( 'mysql' ) );

        if ( function_exists( 'ovoko_clear_issue_note' ) ) {
            ovoko_clear_issue_note( $product_id );
        }

        return array( 
            'success'  => true, 
            'messages' => array( sprintf( __( 'Successfully Updated Part ID: %s', 'ovoko-integration' ), $existing_part_id ) ),
            'car_id'   => null,
            'part_id'  => $existing_part_id
        );
    }

    // =========================================================================
    // CREATION FLOW (STEP 1: Import Car)
    // =========================================================================
    $car_body = array_merge( $credentials, array(
        'car_model'   => $ovoko_car_model_id,
        'car_years'   => $ovoko_car_years,
        'status'      => '1', // Car status is always '1' per API spec
        'external_id' => (string) $product_id,
    ) );

    $car_response = wp_remote_post( 'https://api.rrr.lt/crm/importCar', array(
        'body'    => $car_body,
        'timeout' => 20,
    ) );

    if ( is_wp_error( $car_response ) ) {
        $error_msg = sprintf( __( '[Step 1 - Car] HTTP request failed: %s', 'ovoko-integration' ), $car_response->get_error_message() );
        if ( function_exists( 'ovoko_build_diagnostic_note' ) ) {
            $note = ovoko_build_diagnostic_note( array( 'api_error' => true ), $error_msg );
            ovoko_save_issue_note( $product_id, $note );
        }
        return array( 'success' => false, 'messages' => array( $error_msg ) );
    }

    $car_body_raw = wp_remote_retrieve_body( $car_response );
    $car_data     = json_decode( $car_body_raw, true );

    $car_id = '';
    if ( ! isset( $car_data['status_code'] ) || $car_data['status_code'] !== 'R200' ) {
        $car_msg = isset( $car_data['msg'] ) ? $car_data['msg'] : $car_body_raw;
        
        // If the car already exists, check if the API returned its existing ID in the body
        if ( isset( $car_data['status_code'] ) && 'R400' === $car_data['status_code'] && 'CAR Exists' === $car_msg ) {
            $car_id = isset( $car_data['car_id'] ) ? $car_data['car_id'] : '';
        }
        
        if ( empty( $car_id ) ) {
            $error_msg = sprintf( __( '[Step 1 - Car Import Failed] status_code: %s | msg: %s', 'ovoko-integration' ),
                isset( $car_data['status_code'] ) ? $car_data['status_code'] : 'N/A',
                $car_msg
            );
            if ( function_exists( 'ovoko_build_diagnostic_note' ) ) {
                $note = ovoko_build_diagnostic_note( array( 'api_error' => true ), $error_msg );
                ovoko_save_issue_note( $product_id, $note );
            }
            return array( 'success' => false, 'messages' => array( $error_msg ) );
        }
    } else {
        $car_id = isset( $car_data['car_id'] ) ? $car_data['car_id'] : '';
    }

    if ( empty( $car_id ) ) {
        $error_msg = __( '[Step 1 - Car] API returned R200 but car_id is missing in response.', 'ovoko-integration' );
        if ( function_exists( 'ovoko_build_diagnostic_note' ) ) {
            $note = ovoko_build_diagnostic_note( array( 'api_error' => true ), $error_msg );
            ovoko_save_issue_note( $product_id, $note );
        }
        return array( 'success' => false, 'messages' => array( $error_msg ) );
    }

    // Persist car_id
    update_post_meta( $product_id, '_ovoko_car_id', sanitize_text_field( $car_id ) );

    // =========================================================================
    // STEP 2: Import Part
    // =========================================================================
    $part_body = array_merge( $credentials, array(
        'category_id'       => $ovoko_category_id,
        'quality'           => $ovoko_quality,
        'car_id'            => $car_id,
        'status'            => $ovoko_status,
        'price'             => $price,
        'manufacturer_code' => $ovoko_part_number,
        'external_id'       => (string) $product_id,
    ) );

    // Attach featured image if available
    if ( ! empty( $featured_image_url ) ) {
        $part_body['photo']     = $featured_image_url;
        $part_body['photos[0]'] = $featured_image_url;
    }

    $part_response = wp_remote_post( 'https://api.rrr.lt/crm/importPart', array(
        'body'    => $part_body,
        'timeout' => 20,
    ) );

    if ( is_wp_error( $part_response ) ) {
        $error_msg = sprintf( __( '[Step 2 - Part] HTTP request failed: %s', 'ovoko-integration' ), $part_response->get_error_message() );
        if ( function_exists( 'ovoko_build_diagnostic_note' ) ) {
            $note = ovoko_build_diagnostic_note( array( 'api_error' => true ), $error_msg );
            ovoko_save_issue_note( $product_id, $note );
        }
        return array( 'success' => false, 'messages' => array( $error_msg ) );
    }

    $part_body_raw = wp_remote_retrieve_body( $part_response );
    $part_data     = json_decode( $part_body_raw, true );

    if ( ! isset( $part_data['status_code'] ) || $part_data['status_code'] !== 'R200' ) {
        $part_msg = isset( $part_data['msg'] ) ? $part_data['msg'] : $part_body_raw;
        $error_msg = sprintf( __( '[Step 2 - Part Import Failed] status_code: %s | msg: %s', 'ovoko-integration' ),
            isset( $part_data['status_code'] ) ? $part_data['status_code'] : 'N/A',
            $part_msg
        );
        if ( function_exists( 'ovoko_build_diagnostic_note' ) ) {
            $note = ovoko_build_diagnostic_note( array( 'api_error' => true ), $error_msg );
            ovoko_save_issue_note( $product_id, $note );
        }
        return array( 'success' => false, 'messages' => array( $error_msg ) );
    }

    $part_id = isset( $part_data['part_id'] ) ? $part_data['part_id'] : '';
    if ( empty( $part_id ) ) {
        $error_msg = __( '[Step 2 - Part] API returned R200 but part_id is missing in response.', 'ovoko-integration' );
        if ( function_exists( 'ovoko_build_diagnostic_note' ) ) {
            $note = ovoko_build_diagnostic_note( array( 'api_error' => true ), $error_msg );
            ovoko_save_issue_note( $product_id, $note );
        }
        return array( 'success' => false, 'messages' => array( $error_msg ) );
    }

    // Persist part_id
    update_post_meta( $product_id, '_ovoko_part_id', sanitize_text_field( $part_id ) );

    // Save sync state
    $current_hash = ovoko_calculate_product_sync_hash( $product_id );
    update_post_meta( $product_id, '_ovoko_last_sync_hash', $current_hash );
    update_post_meta( $product_id, '_ovoko_sync_status', 'synced' );
    update_post_meta( $product_id, '_ovoko_last_sync_time', current_time( 'mysql' ) );

    if ( function_exists( 'ovoko_clear_issue_note' ) ) {
        ovoko_clear_issue_note( $product_id );
    }

    return array( 
        'success'  => true, 
        'messages' => array( sprintf( __( 'Successfully imported! Car ID: %s | Part ID: %s', 'ovoko-integration' ), $car_id, $part_id ) ),
        'car_id'   => $car_id,
        'part_id'  => $part_id
    );
}

/**
 * Calculates a unique MD5 hash for a product's synchronized attributes.
 * This is used to detect changes since the last push to Ovoko.
 *
 * @param int $product_id
 * @return string MD5 hash or empty string on failure.
 */
function ovoko_calculate_product_sync_hash( $product_id ) {
    $product = wc_get_product( $product_id );
    if ( ! $product ) {
        return '';
    }

    $term_ids = $product->get_category_ids();
    sort( $term_ids ); // Ensure order is consistent

    $data_to_hash = array(
        'title'       => $product->get_name(),
        'sku'         => $product->get_sku(),
        'price'       => $product->get_regular_price(),
        'categories'  => implode( ',', $term_ids ),
        'category_id' => get_post_meta( $product_id, '_ovoko_category_id', true ),
        'car_years'   => ovoko_normalize_car_year( get_post_meta( $product_id, '_ovoko_car_years', true ) ),
        'part_number' => get_post_meta( $product_id, '_ovoko_part_number', true ),
        'quality'     => get_post_meta( $product_id, '_ovoko_quality', true ),
        'status'      => get_post_meta( $product_id, '_ovoko_status', true ),
    );

    return md5( serialize( $data_to_hash ) );
}

/**
 * Hooks into WooCommerce product saves to automatically detect if any
 * tracked field was changed, setting the sync status to 'modified'.
 */
add_action( 'woocommerce_update_product', 'ovoko_detect_product_changes_on_save', 20, 1 );
function ovoko_detect_product_changes_on_save( $product_id ) {
    $part_id = get_post_meta( $product_id, '_ovoko_part_id', true );
    if ( empty( $part_id ) ) {
        update_post_meta( $product_id, '_ovoko_sync_status', 'unsynced' );
        return;
    }

    $saved_hash   = get_post_meta( $product_id, '_ovoko_last_sync_hash', true );
    $current_hash = ovoko_calculate_product_sync_hash( $product_id );

    if ( empty( $saved_hash ) ) {
        // If part_id is not empty but no hash exists, it is modified or unsynced state
        update_post_meta( $product_id, '_ovoko_sync_status', 'modified' );
    } elseif ( $saved_hash !== $current_hash ) {
        update_post_meta( $product_id, '_ovoko_sync_status', 'modified' );
    } else {
        update_post_meta( $product_id, '_ovoko_sync_status', 'synced' );
    }
}

/**
 * Add or update a product sync failure in the persistent options log.
 *
 * @param int $product_id
 * @param string $error_msg
 */
function ovoko_add_sync_failure( $product_id, $error_msg ) {
    $failures = get_option( 'ovoko_sync_failures', array() );
    if ( ! is_array( $failures ) ) {
        $failures = array();
    }
    
    $product = wc_get_product( $product_id );
    $sku     = $product ? $product->get_sku() : '—';
    $name    = $product ? $product->get_name() : __( 'Unknown Product', 'ovoko-integration' );
    
    $failures[ $product_id ] = array(
        'id'        => $product_id,
        'name'      => $name,
        'sku'       => ! empty( $sku ) ? $sku : '—',
        'error'     => $error_msg,
        'timestamp' => current_time( 'mysql' ),
    );
    
    update_option( 'ovoko_sync_failures', $failures );
}

/**
 * Remove a product from the persistent sync failures log.
 *
 * @param int $product_id
 */
function ovoko_remove_sync_failure( $product_id ) {
    $failures = get_option( 'ovoko_sync_failures', array() );
    if ( is_array( $failures ) && isset( $failures[ $product_id ] ) ) {
        unset( $failures[ $product_id ] );
        update_option( 'ovoko_sync_failures', $failures );
    }
}

/**
 * Get all logged sync failures.
 *
 * @return array
 */
function ovoko_get_sync_failures() {
    $failures = get_option( 'ovoko_sync_failures', array() );
    return is_array( $failures ) ? $failures : array();
}

/**
 * Clear all sync failures.
 */
function ovoko_clear_all_sync_failures() {
    update_option( 'ovoko_sync_failures', array() );
}

/**
 * Normalize a year string to exactly a 4-digit year.
 * If a range is provided (e.g. "2018-2022" or "2018/2022"), it returns the lowest (start) year.
 *
 * @param string $year_str
 * @return string Exactly a 4-digit year or empty string.
 */
function ovoko_normalize_car_year( $year_str ) {
    if ( empty( $year_str ) ) {
        return '';
    }
    // Extract all 4-digit years between 1900 and 2099
    if ( preg_match_all( '/\b((?:19|20)\d{2})\b/', $year_str, $matches ) ) {
        $years = array_map( 'intval', $matches[1] );
        if ( ! empty( $years ) ) {
            $min_year = min( $years );
            $max_year = max( $years );
            if ( $min_year === $max_year ) {
                return (string) $min_year;
            }
            // Midpoint rounded up with a 0.5 bias
            return (string) (int) ceil( ( ( $min_year + $max_year ) / 2 ) + 0.5 );
        }
    }
    return '';
}

// =============================================================================
// Chassis Code Translation Table
// Maps common manufacturer chassis/body codes to Ovoko model name equivalents.
// =============================================================================

/**
 * Returns the chassis-to-model-name translation map.
 * Keys are uppercased chassis codes; values are lowercase Ovoko model name keywords.
 *
 * @return array
 */
function ovoko_get_chassis_map() {
    return array(
        // BMW
        'E36' => '3 series',  'E46' => '3 series',  'E90' => '3 series',
        'E91' => '3 series',  'E92' => '3 series',  'E93' => '3 series',
        'F30' => '3 series',  'F31' => '3 series',  'F34' => '3 series',
        'F35' => '3 series',  'G20' => '3 series',  'G21' => '3 series',
        'E60' => '5 series',  'E61' => '5 series',
        'F10' => '5 series',  'F11' => '5 series',  'G30' => '5 series',
        'G31' => '5 series',
        'E38' => '7 series',  'E65' => '7 series',  'E66' => '7 series',
        'F01' => '7 series',  'G11' => '7 series',  'G12' => '7 series',
        'E53' => 'X5',        'E70' => 'X5',        'F15' => 'X5',        'G05' => 'X5',
        'E71' => 'X6',        'F16' => 'X6',        'G06' => 'X6',
        'E83' => 'X3',        'F25' => 'X3',        'G01' => 'X3',
        'F26' => 'X4',        'G02' => 'X4',
        'F48' => 'X1',        'F49' => 'X1',        'U11' => 'X1',
        'E87' => '1 series',  'F20' => '1 series',  'F21' => '1 series',
        'F40' => '1 series',
        'E82' => '1 series',  'F22' => '2 series',  'F23' => '2 series',
        'F44' => '2 series',  'G42' => '2 series',
        // Mercedes-Benz
        'W168' => 'A Class',  'W169' => 'A Class',  'W176' => 'A Class',
        'W177' => 'A Class',
        'W245' => 'B Class',  'W246' => 'B Class',  'W247' => 'B Class',
        'W202' => 'C Class',  'W203' => 'C Class',  'W204' => 'C Class',
        'W205' => 'C Class',  'W206' => 'C Class',
        'W210' => 'E Class',  'W211' => 'E Class',  'W212' => 'E Class',
        'W213' => 'E Class',  'W214' => 'E Class',
        'W220' => 'S Class',  'W221' => 'S Class',  'W222' => 'S Class',
        'W223' => 'S Class',
        'W163' => 'ML',       'W164' => 'ML',       'W166' => 'ML',
        'W292' => 'GLE',      'W167' => 'GLE',
        'W461' => 'G Class',  'W463' => 'G Class',  'W464' => 'G Class',
        'W447' => 'Vito',     'W639' => 'Vito',
        'W906' => 'Sprinter', 'W907' => 'Sprinter',
        'W638' => 'Viano',    'W447' => 'Vito',
        'W156' => 'GLA',      'H247' => 'GLA',
        'X253' => 'GLC',      'C253' => 'GLC',
        'X164' => 'GL',       'X166' => 'GL',
        // Volkswagen
        'MK1'  => 'Golf',     'MK2'  => 'Golf',     'MK3'  => 'Golf',
        'MK4'  => 'Golf',     'MK5'  => 'Golf',     'MK6'  => 'Golf',
        'MK7'  => 'Golf',     'MK8'  => 'Golf',
        'TYP1' => 'Golf',
        // Audi
        'B5'   => 'A4',       'B6'   => 'A4',       'B7'   => 'A4',
        'B8'   => 'A4',       'B9'   => 'A4',
        'C5'   => 'A6',       'C6'   => 'A6',       'C7'   => 'A6',
        'C8'   => 'A6',
        // Ford
        'MK6'  => 'Fiesta',   // also used by Ford Fiesta
        // General
        'R60'  => 'Countryman',   // Mini
        'XE20' => 'IS',           // Lexus IS
        'XE30' => 'IS',
    );
}

/**
 * Search a product title for chassis codes and return expanded keywords for model matching.
 * Does NOT modify the original title — returns additional search terms.
 *
 * @param string $title  Product title (original).
 * @return array  Extra model-name keywords to add to the search.
 */
function ovoko_expand_title_chassis_codes( $title ) {
    $extra_terms = array();
    $chassis_map = ovoko_get_chassis_map();
    $title_upper = strtoupper( $title );

    foreach ( $chassis_map as $code => $model_name ) {
        // Match whole word (word boundary) — e.g. F30 but not F300
        if ( preg_match( '/\b' . preg_quote( strtoupper( $code ), '/' ) . '\b/', $title_upper ) ) {
            $extra_terms[] = strtolower( $model_name );
        }
    }

    return array_unique( $extra_terms );
}

// =============================================================================
// Ovoko Part Categories — Fetch & Cache
// =============================================================================

/**
 * Fetch Ovoko part categories list from the API.
 * Falls back gracefully — returns WP_Error on API failure.
 *
 * @param bool $force_refresh
 * @return array|WP_Error
 */
function ovoko_api_get_part_categories( $force_refresh = false ) {
    $transient_key = 'ovoko_part_categories_cache';

    if ( ! $force_refresh ) {
        $cached = get_transient( $transient_key );
        if ( false !== $cached ) {
            return $cached;
        }
    }

    $response = wp_remote_post(
        'https://api.rrr.lt/get/categories',
        array(
            'body'    => ovoko_api_get_credentials(),
            'timeout' => 30,
        )
    );

    if ( is_wp_error( $response ) ) {
        return new WP_Error( 'ovoko_part_categories_failed', $response->get_error_message() );
    }

    $http_code = wp_remote_retrieve_response_code( $response );
    $body_raw  = wp_remote_retrieve_body( $response );
    $data      = json_decode( $body_raw, true );

    if ( 200 !== (int) $http_code || ! is_array( $data ) ) {
        return new WP_Error( 'ovoko_part_categories_bad_response', $body_raw );
    }

    // Normalise: try common wrappers
    $categories = array();
    if ( isset( $data['list'] ) && is_array( $data['list'] ) ) {
        $categories = $data['list'];
    } elseif ( isset( $data['data'] ) && is_array( $data['data'] ) ) {
        $categories = $data['data'];
    } elseif ( isset( $data[0] ) ) {
        $categories = $data;
    }

    if ( ! empty( $categories ) ) {
        set_transient( $transient_key, $categories, DAY_IN_SECONDS );
    }

    return $categories;
}

/**
 * Returns a comprehensive map of Dutch automotive terms to English category keywords.
 *
 * @return array
 */
function ovoko_get_dutch_automotive_keyword_map() {
    return array(
        // Infotainment / Audio / Electronics
        'infotainmentsysteem' => array( 'head unit', 'radio', 'gps' ),
        'infotainment'        => array( 'head unit', 'radio', 'gps' ),
        'head unit'           => array( 'head unit' ),
        'headunit'            => array( 'head unit' ),
        'radio'               => array( 'radio', 'head unit' ),
        'navigatie'           => array( 'gps', 'navigation', 'head unit' ),
        'gps'                 => array( 'gps', 'head unit' ),
        'scherm'              => array( 'display', 'screen', 'monitor' ),
        'display'             => array( 'display', 'screen' ),
        
        // Bumper / Body parts / Exterior
        'voorbumper'          => array( 'front bumper', 'bumper' ),
        'achterbumper'        => array( 'rear bumper', 'bumper' ),
        'bumperbalk'          => array( 'bumper beam', 'bumper reinforcement' ),
        'bumpersteun'         => array( 'bumper bracket', 'bumper support' ),
        'bumperdeel'          => array( 'bumper part', 'bumper' ),
        'bumper'              => array( 'bumper' ),
        'spoiler'             => array( 'spoiler' ),
        'grille'              => array( 'grille', 'grill' ),
        'grill'               => array( 'grille', 'grill' ),
        'motorkap'            => array( 'bonnet', 'hood' ),
        'achterklep'          => array( 'tailgate', 'trunk lid', 'boot lid' ),
        'kofferbak'           => array( 'trunk', 'boot', 'tailgate' ),
        'deur'                => array( 'door' ),
        'portier'             => array( 'door' ),
        'handgreep'           => array( 'door handle' ),
        'spatbord'            => array( 'fender', 'wing', 'mudguard' ),
        'modderkuip'          => array( 'wheel arch liner', 'fender liner' ),
        
        // Lights
        'koplamp'             => array( 'headlight', 'headlamp' ),
        'achterlicht'         => array( 'tail light', 'rear light', 'tail lamp' ),
        'mistlamp'            => array( 'fog light', 'fog lamp' ),
        'knipperlicht'        => array( 'indicator', 'turn signal' ),
        'richtingaanwijzer'   => array( 'indicator', 'turn signal' ),
        'remlicht'            => array( 'brake light' ),
        'kentekenverlichting' => array( 'license plate light', 'number plate light' ),
        
        // Mirrors
        'buitenspiegel'       => array( 'door mirror', 'wing mirror', 'side mirror' ),
        'binnenspiegel'       => array( 'rear view mirror', 'interior mirror' ),
        'spiegel'             => array( 'mirror' ),
        
        // Engine & Parts
        'motorsteun'          => array( 'engine mount' ),
        'versnellingsbak'     => array( 'gearbox', 'transmission' ),
        'koppeling'           => array( 'clutch' ),
        'startmotor'          => array( 'starter motor', 'starter' ),
        'dynamo'              => array( 'alternator', 'generator' ),
        'gasklep'             => array( 'throttle body', 'throttle valve' ),
        'gasklephuis'         => array( 'throttle body', 'throttle valve' ),
        'luchtmassameter'     => array( 'air flow meter', 'maf sensor' ),
        'luchtfilter'         => array( 'air filter' ),
        'oliefilter'          => array( 'oil filter' ),
        'brandstoffilter'     => array( 'fuel filter' ),
        'intercooler'         => array( 'intercooler' ),
        'radiateur'           => array( 'radiator' ),
        'koelventilator'      => array( 'cooling fan', 'radiator fan' ),
        'waterpomp'           => array( 'water pump' ),
        'brandstofpomp'       => array( 'fuel pump' ),
        'stuurbekrachtigingspomp' => array( 'steering pump', 'power steering pump' ),
        'aircopomp'           => array( 'a/c compressor', 'air conditioning compressor' ),
        'airco compressor'    => array( 'a/c compressor', 'air conditioning compressor' ),
        'turbo'               => array( 'turbocharger', 'turbo' ),
        'uitlaat'             => array( 'exhaust' ),
        'uitlaatspruitstuk'   => array( 'exhaust manifold' ),
        'katalysator'         => array( 'catalytic converter' ),
        'roetfilter'          => array( 'dpf', 'particulate filter' ),
        'egr klep'            => array( 'egr valve' ),
        'egr-klep'            => array( 'egr valve' ),
        'egr'                 => array( 'egr' ),
        
        // Brake System
        'abs pomp'            => array( 'abs block', 'abs pump', 'abs module' ),
        'abs-pomp'            => array( 'abs block', 'abs pump', 'abs module' ),
        'abs module'          => array( 'abs block', 'abs pump', 'abs module' ),
        'remklauw'            => array( 'brake caliper' ),
        'remschijf'           => array( 'brake disc' ),
        'remblok'             => array( 'brake pad' ),
        'rembekrachtiger'     => array( 'brake booster' ),
        'hoofdremcilinder'    => array( 'master cylinder' ),
        
        // Suspension & Steering
        'schokdemper'         => array( 'shock absorber' ),
        'veer'                => array( 'coil spring', 'spring' ),
        'draagarm'            => array( 'control arm', 'suspension arm' ),
        'fusee'               => array( 'steering knuckle' ),
        'stuurhuis'           => array( 'steering rack', 'steering box' ),
        
        // Electrical & Interior
        'ruitenwissermotor'   => array( 'wiper motor' ),
        'ruitenwisser'        => array( 'wiper' ),
        'raammechanisme'      => array( 'window regulator' ),
        'schakelaar'          => array( 'switch' ),
        'sensor'              => array( 'sensor' ),
        'kabelboom'           => array( 'wiring harness', 'cable harness' ),
        'zekeringkast'        => array( 'fuse box' ),
        'tellerklok'          => array( 'instrument cluster', 'speedometer' ),
        'dashboard'           => array( 'dashboard' ),
        'stuurwiel'           => array( 'steering wheel' ),
        'stoel'               => array( 'seat' ),
        'gordel'              => array( 'seat belt' ),
    );
}

/**
 * Attempt to find an Ovoko part-category ID by matching a WooCommerce product's
 * category names or product title against the Ovoko category list.
 *
 * @param int $product_id
 * @return string  Matched Ovoko category ID, or empty string if not found.
 */
function ovoko_auto_match_part_category( $product_id ) {
    $product = wc_get_product( $product_id );
    if ( ! $product ) {
        return '';
    }

    $api_categories = ovoko_api_get_part_categories();
    if ( is_wp_error( $api_categories ) || empty( $api_categories ) ) {
        return '';
    }

    // Build standard lookup: lowercase name => id, and a structured array for all categories
    $cat_lookup     = array();
    $cat_structured = array();

    foreach ( $api_categories as $cat ) {
        $c_id    = isset( $cat['id'] ) ? trim( (string) $cat['id'] ) : '';
        
        // Fallback to 'en' key if 'name' key is missing from the API response
        $c_name  = '';
        if ( isset( $cat['name'] ) && '' !== $cat['name'] ) {
            $c_name = $cat['name'];
        } elseif ( isset( $cat['en'] ) && '' !== $cat['en'] ) {
            $c_name = $cat['en'];
        }
        $c_name  = strtolower( trim( $c_name ) );
        $c_level = isset( $cat['level'] ) ? trim( (string) $cat['level'] ) : '';

        if ( $c_id && $c_name ) {
            $cat_lookup[ $c_name ] = $c_id;
            $cat_structured[] = array(
                'id'    => $c_id,
                'name'  => $c_name,
                'level' => $c_level,
            );
        }
    }

    if ( empty( $cat_lookup ) ) {
        return '';
    }

    // --- STEP 1: Attempt to match WooCommerce Category names ---
    $term_ids = $product->get_category_ids();
    foreach ( $product->get_category_ids() as $t_id ) {
        foreach ( get_ancestors( $t_id, 'product_cat' ) as $anc ) {
            $term_ids[] = $anc;
        }
    }
    $term_ids = array_unique( array_map( 'intval', $term_ids ) );

    // Filter out brand categories from category name matching to avoid false matches (e.g. category "Audi" -> "Audio")
    $brand_names = array( 'audi', 'bmw', 'mercedes', 'volvo', 'hyundai', 'peugeot', 'volkswagen', 'vw', 'opel', 'ford', 'renault', 'toyota', 'fiat', 'citroen', 'lexus', 'porsche', 'tesla', 'alfa romeo', 'chevrolet', 'chrysler', 'dacia', 'daewoo', 'dodge', 'honda', 'infiniti', 'isuzu', 'jaguar', 'jeep', 'kia', 'lada', 'lancia', 'land rover', 'mini', 'mitsubishi', 'nissan', 'saab', 'seat', 'skoda', 'smart', 'subaru', 'suzuki' );
    $brands_data = function_exists( 'ovoko_api_get_car_brands' ) ? ovoko_api_get_car_brands() : array();
    if ( ! is_wp_error( $brands_data ) && is_array( $brands_data ) ) {
        foreach ( $brands_data as $brand ) {
            if ( isset( $brand['name'] ) ) {
                $brand_names[] = strtolower( trim( $brand['name'] ) );
            }
        }
    }
    $brand_names = array_unique( $brand_names );

    $filtered_term_ids = array();
    foreach ( $term_ids as $t_id ) {
        $term = get_term( $t_id, 'product_cat' );
        if ( $term && ! is_wp_error( $term ) ) {
            $term_name_lower = strtolower( trim( $term->name ) );
            if ( ! in_array( $term_name_lower, $brand_names, true ) ) {
                $filtered_term_ids[] = $t_id;
            }
        }
    }

    foreach ( $filtered_term_ids as $t_id ) {
        $term = get_term( $t_id, 'product_cat' );
        if ( ! $term || is_wp_error( $term ) ) {
            continue;
        }
        $term_name_lower = strtolower( trim( $term->name ) );

        // Exact match on category name
        if ( isset( $cat_lookup[ $term_name_lower ] ) ) {
            return $cat_lookup[ $term_name_lower ];
        }

        // Substring / partial match on category name
        foreach ( $cat_lookup as $ovoko_name => $ovoko_id ) {
            if (
                false !== strpos( $ovoko_name, $term_name_lower ) ||
                false !== strpos( $term_name_lower, $ovoko_name )
            ) {
                return $ovoko_id;
            }
        }
    }

    // --- STEP 2: Fallback to smart matching using product title and content ---
    $title_lower   = strtolower( trim( $product->get_name() ) );
    $content_lower = strtolower( trim( $product->get_description() ) );
    $keyword_map   = ovoko_get_dutch_automotive_keyword_map();
    $matched_english_keywords = array();

    // Check which Dutch terms exist in the product title (using \b\w* prefix for Dutch compound words like voorspatbord/achterbumper)
    foreach ( $keyword_map as $dutch_term => $english_terms ) {
        if ( preg_match( '/\b\w*' . preg_quote( $dutch_term, '/' ) . '\b/u', $title_lower ) ) {
            $matched_english_keywords = array_merge( $matched_english_keywords, $english_terms );
        }
    }

    // Fallback: search in description if no title match
    if ( empty( $matched_english_keywords ) ) {
        foreach ( $keyword_map as $dutch_term => $english_terms ) {
            if ( preg_match( '/\b\w*' . preg_quote( $dutch_term, '/' ) . '\b/u', $content_lower ) ) {
                $matched_english_keywords = array_merge( $matched_english_keywords, $english_terms );
            }
        }
    }

    $matched_english_keywords = array_unique( $matched_english_keywords );

    if ( ! empty( $matched_english_keywords ) ) {
        // Prioritize leaf/level 3 categories, then level 2, then level 1.
        $candidates = array();

        foreach ( $cat_structured as $cat ) {
            $cat_name = $cat['name'];
            
            foreach ( $matched_english_keywords as $keyword ) {
                // Exact matching or whole-word matching
                if ( preg_match( '/\b' . preg_quote( $keyword, '/' ) . '\b/i', $cat_name ) ) {
                    $candidates[] = array(
                        'id'         => $cat['id'],
                        'name'       => $cat_name,
                        'level'      => (int) $cat['level'],
                        'len'        => strlen( $cat_name ),
                        'exact_word' => 1,
                    );
                    break; // Move to next category
                }
                
                // Partial/substring matching (lower priority)
                if ( false !== strpos( $cat_name, $keyword ) ) {
                    $candidates[] = array(
                        'id'         => $cat['id'],
                        'name'       => $cat_name,
                        'level'      => (int) $cat['level'],
                        'len'        => strlen( $cat_name ),
                        'exact_word' => 0,
                    );
                    break;
                }
            }
        }

        if ( ! empty( $candidates ) ) {
            // Sort criteria:
            // 1. Level descending (prefer level 3 over level 2 over level 1)
            // 2. Exact word boundary match descending (1 over 0)
            // 3. Length ascending (prefer shorter, more specific names)
            usort( $candidates, function( $a, $b ) {
                if ( $a['level'] !== $b['level'] ) {
                    return $b['level'] - $a['level']; // Higher level first (e.g. 3 over 2)
                }
                if ( $a['exact_word'] !== $b['exact_word'] ) {
                    return $b['exact_word'] - $a['exact_word']; // Exact word match first
                }
                return $a['len'] - $b['len']; // Shorter length first
            } );

            return $candidates[0]['id'];
        }
    }

    // --- STEP 3: Last resort direct english title match ---
    // If the product title contains any of the English category names directly
    foreach ( $cat_structured as $cat ) {
        $cat_name = $cat['name'];
        if ( strlen( $cat_name ) >= 5 && (int) $cat['level'] === 3 ) {
            if ( preg_match( '/\b' . preg_quote( $cat_name, '/' ) . '\b/i', $title_lower ) ) {
                return $cat['id'];
            }
        }
    }

    return '';
}

// =============================================================================
// Human-Readable Diagnostic Notes
// =============================================================================

/**
 * Generate a human-readable diagnostic note for a product that cannot be synced.
 * The note explains what is missing and how to fix it.
 *
 * @param array $issues  Associative array of issue keys => bool (true = issue present).
 *                       Keys: 'no_car_model', 'no_car_years', 'no_category_id', 'api_error'
 * @param string $api_message  Raw API error message if applicable.
 * @return string  HTML-safe diagnostic note.
 */
function ovoko_build_diagnostic_note( $issues, $api_message = '' ) {
    $lines = array();

    if ( ! empty( $issues['no_car_model'] ) ) {
        $lines[] = '🚗 car_model ontbreekt: Het systeem kon het automodel niet automatisch bepalen vanuit de producttitel of categorie. '
                 . 'Controleer of de producttitel een herkenbaar model bevat (bv. "BMW 3 Series", "Mercedes C Class"). '
                 . 'Of koppel de categorie handmatig aan een Ovoko Car Model ID via Categorie beheren.';
    }

    if ( ! empty( $issues['no_car_years'] ) ) {
        $lines[] = '📅 car_years ontbreekt: Geen bouwjaar gevonden in de producttitel of het Car Years-veld. '
                 . 'Vul het veld "Car Years" in het metabox handmatig in (bijv. 2015).';
    }

    if ( ! empty( $issues['no_category_id'] ) ) {
        $lines[] = '🏷️ category_id ontbreekt: Er is geen Ovoko-onderdeel categorie ID ingesteld voor dit product. '
                 . 'Klik op "Smart Auto-Fill" of voer het Ovoko Category ID handmatig in het metabox in.';
    }

    if ( ! empty( $issues['api_error'] ) && ! empty( $api_message ) ) {
        $lines[] = '❌ API-fout: ' . esc_html( $api_message );
    }

    if ( empty( $lines ) ) {
        return '';
    }

    return implode( "\n\n", $lines );
}

/**
 * Save a diagnostic note to a product's post meta.
 * Also records a timestamp for when the note was created.
 *
 * @param int    $product_id
 * @param string $note  Plain-text diagnostic note.
 */
function ovoko_save_issue_note( $product_id, $note ) {
    update_post_meta( $product_id, '_ovoko_issue_note', sanitize_textarea_field( $note ) );
    update_post_meta( $product_id, '_ovoko_issue_note_time', current_time( 'mysql' ) );
}

/**
 * Clear a product's diagnostic note (called after a successful sync).
 *
 * @param int $product_id
 */
function ovoko_clear_issue_note( $product_id ) {
    delete_post_meta( $product_id, '_ovoko_issue_note' );
    delete_post_meta( $product_id, '_ovoko_issue_note_time' );
}

