# Progress Log

## [Current Date]
**Feature Implemented:** Ovoko API Integration - Database Structure & UI Mapping

*   **Product Meta Box (Product Level):**
    *   Added custom meta box "Ovoko API Integration" to the WooCommerce product edit screen.
    *   Included input field for "Ovoko Category ID" (saved as `_ovoko_category_id` post meta).
    *   Included input field for "Ovoko Part Number" (saved as `_ovoko_part_number` post meta).
    *   Added logic to dynamically populate the Part Number field with the product's SKU (`$product->get_sku()`) in the UI if it is currently empty.
    *   Implemented proper nonce security and data sanitization for saving post meta.

*   **Taxonomy Custom Field (Category Level):**
    *   Added custom input field "Ovoko Car Model ID" to WooCommerce Product Categories (`product_cat`) add and edit screens.
    *   Saved the field securely as term meta (`ovoko_car_model_id`) in the database.
    *   Added data sanitization for saving term meta upon category creation and updating.

*   **Documentation:**
    *   Created `SQL.md` documenting the new meta keys (`_ovoko_category_id`, `_ovoko_part_number`, `ovoko_car_model_id`) and their respective database tables.

**Feature Implemented:** Ovoko API Integration - Phase 2 (Demo Environment Push)

*   **API Authentication:**
    *   Implemented `ovoko_api_get_token()` to authenticate with the Ovoko test environment using the provided demo credentials.
    *   Added logic to cache the generated JWT token using WordPress transients (`set_transient`, `get_transient`) to prevent redundant authentication requests.
*   **UI Updates:**
    *   Added a "Push to Ovoko Demo" button inside the existing product meta box.
    *   Implemented JavaScript to handle the button click with loading spinners and button disabling to prevent multiple clicks.
*   **Data Compilation & AJAX Handler:**
    *   Created the `wp_ajax_ovoko_push_product_demo` AJAX handler in PHP.
    *   The handler dynamically extracts WooCommerce core data (`title`, `price`, `quantity`).
    *   It extracts custom mapping fields (`_ovoko_category_id`, `_ovoko_part_number`, and the first assigned category's `ovoko_car_model_id`).
    *   Constructs a JSON payload and sends it securely via `wp_remote_post` to the Ovoko products endpoint (`/api/v1/products`).
*   **Error Handling & Feedback:**
    *   The script validates nonce and user permissions before executing.
    *   Parses API responses and returns success/error notifications directly to the admin interface via standard WooCommerce/WordPress notice styling.

**Feature Implemented:** Code Refactoring Phase

*   **Plugin Restructuring:**
    *   Refactored `ovoko-integration.php` into a modular architecture.
    *   `ovoko-integration.php`: Main plugin file with headers and requires.
    *   `includes/admin-ui.php`: Meta boxes, taxonomy custom fields, and script enqueuing.
    *   `includes/api-handler.php`: API authentication and token caching logic.
    *   `includes/ajax-handler.php`: AJAX push logic to compile data and send payload.
    *   `assets/js/admin-script.js`: Separated inline JavaScript into an enqueued JS file.

**Fix: Switched to Static Demo Token (Auth Endpoint Bypass)**

*   **Problem:** The plugin was throwing a "Failed to authenticate with Ovoko API" error because the dynamic login request (`/api/v1/auth/login`) was either hitting a wrong endpoint or the demo environment does not support it.
*   **Fix Applied (in `includes/api-handler.php`):**
    *   Replaced the `wp_remote_post` login call and transient caching logic inside `ovoko_api_get_token()` with a direct return of the static token provided by Ovoko for the demo environment.
    *   Static token: `697066d11a17b3e7bee9cab53a485cfa`
    *   The token is passed in requests as `Authorization: Bearer 697066d11a17b3e7bee9cab53a485cfa` (no change needed in `ajax-handler.php`).
*   **Note:** This is a temporary measure for demo/testing. Restore dynamic authentication before production deployment.

**Major Overhaul: Two-Step Import Workflow & Form-Data Payload Correction**

*   **Problem:** The API was returning HTTP 500 errors. Root cause: the integration was sending JSON bodies with `Content-Type: application/json` and a `Authorization: Bearer` header. The Ovoko API strictly requires `application/x-www-form-urlencoded` form data with credentials embedded in every request body — not header-based authentication.

*   **Authentication Change (`includes/api-handler.php`):**
    *   Removed the static Bearer token return.
    *   Replaced with `ovoko_api_get_credentials()`, a helper that returns an associative array of the three required credential fields:
        *   `username` → `demoapi`
        *   `password` → `XbsUi56RDjRDGAa5`
        *   `user_token` → `697066d11a17b3e7bee9cab53a485cfa`
    *   These credentials are merged into every `wp_remote_post` body array. WordPress automatically sends associative `body` arrays as `application/x-www-form-urlencoded`.

*   **Two-Step Workflow (`includes/ajax-handler.php`):**
    *   **Step 1 — `importCar` (`POST https://api.rrr.lt/crm/importCar`):**
        *   Payload: `credentials` + `car_model` (taxonomy meta) + `car_years` (product meta) + `status=1` + `external_id` (WC product ID).
        *   Validates `status_code === 'R200'` in JSON response.
        *   Extracts and saves `car_id` to `_ovoko_car_id` product meta.
        *   Aborts with raw `msg` on failure.
    *   **Step 2 — `importPart` (`POST https://api.rrr.lt/crm/importPart`):**
        *   Payload: `credentials` + `category_id` + `quality` + `car_id` (from Step 1) + `status` + `price` (regular price) + `manufacturer_code` (SKU/part number) + `external_id`.
        *   If featured image exists: also sends `photo` and `photos[0]` fields.
        *   Validates `status_code === 'R200'`.
        *   Extracts and saves `part_id` to `_ovoko_part_id` product meta.
        *   Aborts with raw `msg` on failure.

*   **UI Additions (`includes/admin-ui.php`):**
    *   New editable fields in the product meta box:
        *   `_ovoko_car_years` — free text input for car year range.
        *   `_ovoko_quality` — dropdown: `1` (Used, default) / `2` (New).
        *   `_ovoko_status` — dropdown: `0` (Active/Selling, default).
    *   New read-only display fields (shown only when populated by API):
        *   `_ovoko_car_id` — displays the Ovoko car ID returned from Step 1.
        *   `_ovoko_part_id` — displays the Ovoko part ID returned from Step 2.

---

## 2026-05-12
**Feature Implemented:** Phase 1 — Central Admin Dashboard & Category Auto-Mapping

### Architecture Shift
Plugin architecture is being upgraded from a simple outbound tool to a centralized management system. Phase 1 introduces a dedicated Admin Dashboard and an automated category-mapping utility.

### New Files Created
*   **`includes/admin-dashboard.php`**: Registers the top-level admin menu page "Ovoko Integration" (dashicons-car icon, position 56). Renders the dashboard UI and enqueues the dashboard-specific JS. Script loading is scoped to the dashboard page only (`toplevel_page_ovoko-integration` hook).
*   **`assets/js/dashboard-script.js`**: Handles the "Run Auto-Mapping" button click via AJAX (`ovoko_auto_map_categories` action). Displays a spinner during processing and renders the returned statistics message inline as a WordPress-styled notice.

### Modified Files
*   **`includes/ajax-handler.php`**: Added `ovoko_auto_map_categories` AJAX handler (admin-only, nonce-protected). Logic:
    1.  Reads `data/Car_model_tree.csv` (columns: `id, name, year_start, year_end, category_title, manufacturer_name`).
    2.  Builds two in-memory lookup maps: composite (`manufacturer_name + name`) and name-only.
    3.  Retrieves all `product_cat` terms via `get_terms()`.
    4.  For each category, attempts a composite match first, then a name-only match (both lowercased, trimmed).
    5.  On match: calls `update_term_meta( $term_id, 'ovoko_car_model_id', $csv_id )`.
    6.  On no match: leaves existing meta value untouched, increments the "empty" counter.
    7.  Returns a JSON success response: _"Process complete. X categories matched successfully. Y categories left empty."_
*   **`ovoko-integration.php`**: Added `require_once` for `includes/admin-dashboard.php` as the first included component.

---

## 2026-05-12 (Phase 2)
**Feature Implemented:** Interactive Product Grid & Smart Data Extraction

### Overview
Extended the Central Admin Dashboard with a full product management grid featuring inline editing and an AI-assisted year extraction tool.

### Modified Files

#### `includes/admin-dashboard.php`
*   Added **"Product Data Management"** section below the Auto-Mapping panel.
*   Renders a paginated `WP_Query` (50 products/page, ordered by title) as an HTML `<table>` with columns: **ID, Title, SKU, Ovoko Category ID, Ovoko Car Years, Actions**.
*   Category ID and Car Years columns render inline `<input>` fields with `data-product-id` and `data-meta-key` attributes for AJAX identification.
*   Each row has a **"Smart Extract"** button (`data-product-id`) and its own spinner element.
*   WordPress `paginate_links()` renders page navigation when products exceed 50.
*   Consolidated the `wp_localize_script` object (`ovoko_dashboard_ajax`) to carry three separate nonces: `nonce_auto_map`, `nonce_inline_save`, `nonce_extract`.
*   Added scoped `<style>` block: `.ovoko-inline-input`, `.ovoko-save-indicator` (green ✓ flash), `.ovoko-extract-btn`, `.ovoko-pagination`.

#### `assets/js/dashboard-script.js` (rewritten to v2.0)
*   **Auto-Mapping handler** updated to use `nonce_auto_map` from the new localised object.
*   **Inline Auto-Save** (`blur` event on `.ovoko-inline-input`): compares current value against `data-original-value`; only fires AJAX if changed. On success calls `showSaveIndicator()` which flashes a green dashicon ✓ for 2.5s and adds `.saved` border highlight. On failure reverts the field to its original value.
*   **Smart Extract** (`click` on `.ovoko-extract-btn`): sends product ID, receives `{ year: "YYYY" }` on success, populates the Car Years input in the matching row and triggers the save indicator.

#### `includes/ajax-handler.php`
*   **`ovoko_inline_save_product_meta`** (new): nonce `ovoko_inline_save_nonce`, capability `edit_posts`. Accepts `product_id`, `meta_key` (allowlisted: `_ovoko_category_id` | `_ovoko_car_years`), `meta_value`. Calls `update_post_meta()` and returns a success string.
*   **`ovoko_extract_year_from_title`** (new): nonce `ovoko_extract_year_nonce`, capability `edit_posts`. Loads `get_post()` for the given product ID, runs `preg_match( '/\b((?:19|20)\d{2})\b/', $title, $matches )` to find the first valid year (1900–2099). On match, persists to `_ovoko_car_years` via `update_post_meta()` and returns `{ "year": "YYYY" }`. On no match, returns a descriptive error message.

---

## 2026-05-12 (Phase 3)
**Refactor: Auto-Mapping — CSV File → Live API with Transient Caching**

### Overview
The Category Auto-Mapping tool was refactored to use live data from the Ovoko API instead of the static local `data/Car_model_tree.csv` file. Results are cached using WordPress transients to prevent redundant API calls.

### What Changed

#### `includes/api-handler.php`
*   Added new function **`ovoko_api_get_car_models( $force_refresh = false )`**:
    *   POSTs to `https://api.rrr.lt/get/car_models` with the standard credentials (`username`, `password`, `user_token`) as `application/x-www-form-urlencoded` form data.
    *   Validates the HTTP status code (expects 200) and that the response is a non-empty JSON array.
    *   Normalises the response structure — checks for `data`, `models`, and root-level numeric array wrapper keys to handle potential API variations.
    *   Caches the parsed model list as WordPress transient `ovoko_car_models_cache` for **24 hours** (`DAY_IN_SECONDS`).
    *   Returns a `WP_Error` on network failure, non-200 status, invalid JSON, or empty dataset.
    *   Accepts `$force_refresh = true` to bypass the cache and re-fetch immediately.

#### `includes/ajax-handler.php` — `ovoko_auto_map_categories()`
*   **Removed entirely:** All CSV file logic — `$csv_path`, `file_exists()`, `fopen()`, `fgetcsv()`, `fclose()`, header normalisation, `$csv_rows`, and the old `$csv_by_composite` / `$csv_by_name` build loop that read from the CSV.
*   **Replaced with:** A single call to `ovoko_api_get_car_models()`. If it returns a `WP_Error`, the handler immediately returns a JSON error to the dashboard with the error message.
*   **Matching logic preserved:** The composite-first (`manufacturer_name + name`), name-only-fallback strategy is identical — only the variable names changed (`$csv_*` → `$api_*`).
*   **Additional key aliases added:** The lookup loop also checks `brand_name` and `brand` as fallback manufacturer key names, since the live API response structure may differ from the CSV column names.
*   **Updated success message:** Now includes the total number of car models returned by the API for transparency: _"Process complete. X matched. Y empty. (API returned Z car models.)"_

### Cleanup
*   The `data/Car_model_tree.csv` file is no longer used by any part of the plugin. **You can safely delete it** from the plugin's `data/` directory.

### Caching Notes
*   The transient key `ovoko_car_models_cache` stores the full parsed models array.
*   It expires automatically after 24 hours, at which point the next Auto-Mapping run will re-fetch from the API.
*   To force an immediate refresh without waiting for expiration, delete the transient manually via WP-CLI: `wp transient delete ovoko_car_models_cache`, or pass `$force_refresh = true` when calling `ovoko_api_get_car_models()` programmatically.

---

## 2026-05-12 (Phase 4)
**Feature Implemented:** Enabling Product Push functionality directly from the Dashboard Grid

### Overview
Centralized the API push logic (Import Car -> Import Part) and enabled pushing products to Ovoko directly from the central dashboard.

### Modified Files

#### `includes/api-handler.php`
*   Extracted the core two-step push logic from the old single-product AJAX handler.
*   Created a central helper function: `ovoko_execute_product_push( $product_id )`.
*   **Update Flow Added**: If the product already has `_ovoko_part_id`, it bypasses the car import step and calls the `https://api.rrr.lt/crm/updatePart` endpoint directly with the existing Part ID, updating properties such as price, status, and photos.
*   Handles the API requests, updates post meta (`_ovoko_car_id`, `_ovoko_part_id`), and returns a standardized array with the result.

#### `includes/ajax-handler.php`
*   Refactored `ovoko_ajax_push_product_demo` to call `ovoko_execute_product_push( $post_id )` instead of containing the logic directly.
*   Added `ovoko_dashboard_push_product` to receive the AJAX request from the dashboard grid, verify the nonce `nonce_dashboard_push`, call `ovoko_execute_product_push( $product_id )`, and return the JSON response.

#### `includes/admin-dashboard.php`
*   In the Product Grid "Actions" column, added a new button: "Push to Ovoko" for products missing `_ovoko_part_id`.
*   If products have been pushed, displayed the button as "Update Ovoko" (active and clickable) to allow seamless updating of the listing.
*   Added `nonce_dashboard_push` to the localized script object `ovoko_dashboard_ajax`.

#### `assets/js/dashboard-script.js`
*   Added a click listener for the `.ovoko-push-btn` button.
*   Triggers an AJAX request, showing a loading state (changing button text to "Pushing..." or "Updating...").
*   Handles the JSON response to show an alert notification on the dashboard, and dynamically updates the button text to "Update Ovoko" on success.
