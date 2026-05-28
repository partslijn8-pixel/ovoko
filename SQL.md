# Database Structural Changes

This document tracks the database structural changes and specific meta keys used for the Ovoko API integration.

## 1. Product Meta Data (`wp_postmeta`)

The following custom fields are stored as post meta for WooCommerce products (post type: `product`):

*   **`_ovoko_category_id`**: Stores the Ovoko Category ID (`level_id_3`). It maps a specific WooCommerce product to a category in the Ovoko system.
*   **`_ovoko_part_number`**: Stores the Ovoko Part Number / `manufacturer_code`. If left empty in the UI, the input field dynamically pulls the product's SKU (`$product->get_sku()`), but once saved, the value is explicitly stored under this meta key.
*   **`_ovoko_car_years`**: Stores the car production year range as a string (e.g. `2015-2020`). Sent as `car_years` in the `importCar` payload.
*   **`_ovoko_quality`**: Stores the part quality: `1` = Used (default), `2` = New. Sent as `quality` in the `importPart` payload.
*   **`_ovoko_status`**: Stores the listing status: `0` = Active / Selling (default). Sent as `status` in the `importPart` payload.
*   **`_ovoko_car_id`**: Read-only. Populated automatically after a successful `importCar` API call. Stores the `car_id` returned by the Ovoko API.
*   **`_ovoko_part_id`**: Read-only. Populated automatically after a successful `importPart` API call. Stores the `part_id` returned by the Ovoko API.

## 2. Taxonomy Meta Data (`wp_termmeta`)

The following custom field is stored as term meta for WooCommerce Product Categories (taxonomy: `product_cat`):

*   **`ovoko_car_model_id`**: Stores the Ovoko Car Model ID. This allows mapping an entire WooCommerce product category directly to an Ovoko car model.

## 2026-05-09
Code refactoring phase: No changes made to the database schema.

## 2026-05-12
**Auto-Mapping Script — Bulk Updates to `wp_termmeta`**

The `ovoko_auto_map_categories` AJAX handler (added in `includes/ajax-handler.php`) performs bulk updates to the `wp_termmeta` table. Specifically:

*   **Meta Key:** `ovoko_car_model_id`
*   **Taxonomy:** `product_cat`
*   **Operation:** For every WooCommerce product category whose name (or `manufacturer_name + name` composite) matches a row in `data/Car_model_tree.csv`, the handler calls `update_term_meta( $term_id, 'ovoko_car_model_id', $csv_id )`, writing the matched CSV `id` value to `wp_termmeta`.
*   **Non-matching categories:** Left untouched — no `delete_term_meta` is called, so any manually-set `ovoko_car_model_id` values are preserved.
*   **Trigger:** Initiated manually from the Ovoko Integration admin dashboard ("Run Auto-Mapping" button). No automated/scheduled execution.

## 2026-05-12 (Phase 4)
**Centralizing Logic:** No database schema changes were made during the Phase 4 logic centralization.
