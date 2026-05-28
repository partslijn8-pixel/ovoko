<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Admin Dashboard for Ovoko Integration
 *
 * Registers a top-level admin menu page ("Ovoko Integration") and renders:
 *   - Category Auto-Mapping tool (Phase 1)
 *   - Product Data Management grid with inline editing & Smart Extract (Phase 2)
 */

// ---------------------------------------------------------------------------
// 1. Register top-level admin menu & submenu pages
// ---------------------------------------------------------------------------
add_action( 'admin_menu', 'ovoko_register_admin_menu' );
function ovoko_register_admin_menu() {
    // Main top-level menu page
    add_menu_page(
        __( 'Ovoko Integration', 'ovoko-integration' ),
        __( 'Ovoko Integration', 'ovoko-integration' ),
        'manage_options',
        'ovoko-integration',
        'ovoko_render_overview_page',
        'dashicons-car',
        56
    );

    // Submenu 1: Overview & Global Sync
    add_submenu_page(
        'ovoko-integration',
        __( 'Overview & Sync', 'ovoko-integration' ),
        __( 'Overview & Sync', 'ovoko-integration' ),
        'manage_options',
        'ovoko-integration',
        'ovoko_render_overview_page'
    );

    // Submenu 2: Category Mapping
    add_submenu_page(
        'ovoko-integration',
        __( 'Category Mapping', 'ovoko-integration' ),
        __( 'Category Mapping', 'ovoko-integration' ),
        'manage_options',
        'ovoko-categories',
        'ovoko_render_categories_page'
    );

    // Submenu 3: Product Manager
    add_submenu_page(
        'ovoko-integration',
        __( 'Product Manager', 'ovoko-integration' ),
        __( 'Product Manager', 'ovoko-integration' ),
        'manage_options',
        'ovoko-products',
        'ovoko_render_products_page'
    );

    // Submenu 4: Sync Failure Log
    add_submenu_page(
        'ovoko-integration',
        __( 'Sync Failure Log', 'ovoko-integration' ),
        __( 'Sync Failure Log', 'ovoko-integration' ),
        'manage_options',
        'ovoko-sync-failures',
        'ovoko_render_failures_page'
    );
}

// ---------------------------------------------------------------------------
// 2. Enqueue dashboard-specific script (only on Ovoko integration pages)
// ---------------------------------------------------------------------------
add_action( 'admin_enqueue_scripts', 'ovoko_dashboard_enqueue_scripts' );
function ovoko_dashboard_enqueue_scripts( $hook ) {
    $allowed_hooks = array(
        'toplevel_page_ovoko-integration',
        'ovoko-integration_page_ovoko-categories',
        'ovoko-integration_page_ovoko-products',
        'ovoko-integration_page_ovoko-sync-failures',
    );
    if ( ! in_array( $hook, $allowed_hooks, true ) ) {
        return;
    }

    wp_enqueue_script(
        'ovoko-dashboard-script',
        plugin_dir_url( __FILE__ ) . '../assets/js/dashboard-script.js',
        array( 'jquery' ),
        filemtime( plugin_dir_path( __FILE__ ) . '../assets/js/dashboard-script.js' ),
        true
    );

    // Localised object carries ajaxurl + nonces.
    wp_localize_script( 'ovoko-dashboard-script', 'ovoko_dashboard_ajax', array(
        'ajaxurl'              => admin_url( 'admin-ajax.php' ),
        'nonce_auto_map'       => wp_create_nonce( 'ovoko_auto_map_nonce' ),
        'nonce_inline_save'    => wp_create_nonce( 'ovoko_inline_save_nonce' ),
        'nonce_inline_save_cat'=> wp_create_nonce( 'ovoko_inline_save_cat_nonce' ),
        'nonce_extract'        => wp_create_nonce( 'ovoko_extract_year_nonce' ),
        'nonce_dashboard_push' => wp_create_nonce( 'nonce_dashboard_push' ),
        'nonce_smart_autofill' => wp_create_nonce( 'nonce_smart_autofill' ),
        'nonce_global_action'  => wp_create_nonce( 'nonce_global_action' ),
        'nonce_clear_failures' => wp_create_nonce( 'nonce_clear_failures' ),
    ) );
}

// ---------------------------------------------------------------------------
// 3. Render the dashboard page HTML
// ---------------------------------------------------------------------------
// ---------------------------------------------------------------------------
// 3. Render Shared Premium Styles, Navigation, and Pages
// ---------------------------------------------------------------------------

/**
 * Render shared CSS styles across all subpages.
 */
function ovoko_render_shared_styles() {
    ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        /* Modern Fonts & Base Styles */
        #ovoko-dashboard-wrap {
            font-family: 'Plus Jakarta Sans', 'Outfit', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            color: #1e293b;
            padding: 20px 20px 20px 0;
            max-width: 1400px;
        }
        
        #ovoko-dashboard-wrap h1, 
        #ovoko-dashboard-wrap h2, 
        #ovoko-dashboard-wrap h3, 
        #ovoko-dashboard-wrap h4 {
            font-family: 'Outfit', sans-serif;
            font-weight: 700;
            color: #0f172a;
            margin-top: 0;
        }

        /* Glassmorphism & Cards */
        .ovoko-card {
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid rgba(226, 232, 240, 0.8);
            border-radius: 16px;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.03), 0 8px 10px -6px rgba(0, 0, 0, 0.03);
            padding: 28px;
            margin-bottom: 24px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        .ovoko-card:hover {
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.05), 0 10px 10px -5px rgba(0, 0, 0, 0.03);
            border-color: rgba(203, 213, 225, 0.9);
        }

        /* Premium Nav Tabs */
        .ovoko-nav-tabs {
            display: flex;
            gap: 8px;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 10px;
            margin-bottom: 30px;
            overflow-x: auto;
        }
        
        .ovoko-nav-tab {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 20px;
            font-size: 14px;
            font-weight: 600;
            color: #64748b;
            text-decoration: none;
            border-radius: 12px;
            background: transparent;
            transition: all 0.2s ease;
            white-space: nowrap;
            border: 1px solid transparent;
        }
        
        .ovoko-nav-tab:hover {
            color: #0f172a;
            background: #f1f5f9;
        }
        
        .ovoko-nav-tab.active {
            color: #3b82f6;
            background: #eff6ff;
            border-color: rgba(59, 130, 246, 0.15);
            box-shadow: inset 0 -2px 0 #3b82f6;
        }
        
        .ovoko-nav-tab .dashicons {
            font-size: 18px;
            width: 18px;
            height: 18px;
        }

        /* Tab Failure Badge */
        .ovoko-fail-badge {
            background: #ef4444;
            color: #ffffff;
            font-size: 11px;
            font-weight: 700;
            padding: 2px 8px;
            border-radius: 9999px;
            line-height: 14px;
            min-width: 14px;
            text-align: center;
            animation: pulse-badge 2s infinite;
        }

        @keyframes pulse-badge {
            0% {
                box-shadow: 0 0 0 0 rgba(239, 68, 68, 0.7);
            }
            70% {
                box-shadow: 0 0 0 6px rgba(239, 68, 68, 0);
            }
            100% {
                box-shadow: 0 0 0 0 rgba(239, 68, 68, 0);
            }
        }

        /* Stats Grid */
        .ovoko-stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .ovoko-stat-card {
            background: #ffffff;
            border: 1px solid #f1f5f9;
            border-radius: 16px;
            padding: 20px;
            display: flex;
            align-items: center;
            gap: 16px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.02);
            transition: transform 0.2s ease;
        }
        
        .ovoko-stat-card:hover {
            transform: translateY(-2px);
        }
        
        .ovoko-stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .ovoko-stat-icon.primary { background: #eff6ff; color: #3b82f6; }
        .ovoko-stat-icon.success { background: #ecfdf5; color: #10b981; }
        .ovoko-stat-icon.warning { background: #fffbeb; color: #f59e0b; }
        .ovoko-stat-icon.danger { background: #fef2f2; color: #ef4444; }
        
        .ovoko-stat-icon .dashicons {
            font-size: 24px;
            width: 24px;
            height: 24px;
        }
        
        .ovoko-stat-content h3 {
            margin: 0;
            font-size: 12px;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .ovoko-stat-number {
            font-size: 24px;
            font-weight: 800;
            color: #0f172a;
            margin-top: 4px;
            line-height: 1;
        }

        /* Banner Header */
        .ovoko-header {
            margin-bottom: 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 16px;
        }
        
        .ovoko-header-title h1 {
            margin: 0;
            font-size: 28px;
            letter-spacing: -0.5px;
            background: linear-gradient(135deg, #1e293b 0%, #0f172a 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        
        .ovoko-header-title p {
            margin: 4px 0 0 0;
            color: #64748b;
            font-size: 14px;
        }
        
        .ovoko-badge-premium {
            background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);
            color: white;
            font-size: 11px;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 9999px;
            text-transform: uppercase;
            letter-spacing: 1px;
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.25);
        }

        /* Premium Buttons Styling */
        .ovoko-btn {
            font-family: inherit !important;
            font-weight: 600 !important;
            border-radius: 10px !important;
            padding: 8px 18px !important;
            height: auto !important;
            line-height: inherit !important;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s ease !important;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
            cursor: pointer;
        }
        
        .ovoko-btn-primary {
            background: #3b82f6 !important;
            border-color: #3b82f6 !important;
            color: #ffffff !important;
        }
        .ovoko-btn-primary:hover {
            background: #2563eb !important;
            border-color: #2563eb !important;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.2);
        }
        
        .ovoko-btn-secondary {
            background: #ffffff !important;
            border-color: #cbd5e1 !important;
            color: #334155 !important;
        }
        .ovoko-btn-secondary:hover {
            background: #f8fafc !important;
            border-color: #94a3b8 !important;
            color: #0f172a !important;
            transform: translateY(-1px);
        }

        .ovoko-btn-danger {
            background: #ef4444 !important;
            border-color: #ef4444 !important;
            color: #ffffff !important;
        }
        .ovoko-btn-danger:hover {
            background: #dc2626 !important;
            border-color: #dc2626 !important;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(239, 68, 68, 0.2);
        }

        /* Input Styles */
        .ovoko-inline-input {
            transition: all 0.2s ease;
        }
        .ovoko-inline-input:hover {
            border-color: #94a3b8 !important;
        }
        .ovoko-inline-input:focus {
            border-color: #3b82f6 !important;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15) !important;
            outline: none !important;
        }

        /* Excel spreadsheet input style */
        .ovoko-excel-input {
            width: 100%;
            box-sizing: border-box;
            background: transparent;
            border: 1px solid transparent;
            padding: 8px 12px;
            font-size: 13px;
            border-radius: 4px;
            font-family: inherit;
            color: inherit;
            transition: all 0.1s ease;
        }
        .ovoko-excel-input:hover {
            border-color: #cbd5e1;
            background: #f8fafc;
        }
        .ovoko-excel-input:focus {
            border-color: #3b82f6 !important;
            background: #ffffff !important;
            outline: none !important;
            box-shadow: inset 0 0 0 1px #3b82f6, 0 0 0 3px rgba(59, 130, 246, 0.15) !important;
        }
        .ovoko-excel-input.saved {
            background: #ecfdf5 !important;
            border-color: #10b981 !important;
        }

        /* Excel product table styling */
        #ovoko-product-table {
            border-collapse: collapse;
            width: 100%;
            font-size: 13px;
            background: #ffffff;
        }
        #ovoko-product-table thead th {
            background: #0f172a;
            color: #ffffff;
            font-weight: 600;
            padding: 12px 14px;
            border: 1px solid #334155;
            text-align: left;
            position: sticky;
            top: 0;
            z-index: 10;
        }
        #ovoko-product-table td {
            padding: 8px 12px;
            border: 1px solid #e2e8f0;
            vertical-align: middle;
            color: #334155;
        }
        #ovoko-product-table tbody tr:nth-child(even) {
            background: #f8fafc;
        }
        #ovoko-product-table tbody tr:hover {
            background: #f1f5f9;
        }

        /* Status Badges */
        .ovoko-status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 12px;
            border-radius: 9999px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border: 1px solid transparent;
        }
        .ovoko-status-badge .ovoko-status-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            display: inline-block;
        }
        .ovoko-status-badge.synced {
            background: #ecfdf5;
            color: #065f46;
            border-color: #a7f3d0;
        }
        .ovoko-status-badge.synced .ovoko-status-dot {
            background: #10b981;
        }
        .ovoko-status-badge.modified {
            background: #fffbeb;
            color: #92400e;
            border-color: #fde68a;
        }
        .ovoko-status-badge.modified .ovoko-status-dot {
            background: #f59e0b;
        }
        .ovoko-status-badge.unsynced {
            background: #f1f5f9;
            color: #475569;
            border-color: #cbd5e1;
        }
        .ovoko-status-badge.unsynced .ovoko-status-dot {
            background: #94a3b8;
        }

        /* General Badge for categories status */
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border: 1px solid transparent;
        }

        /* Bulk bar styles */
        .ovoko-bulk-bar {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 16px 20px;
            margin-bottom: 20px;
            display: flex;
            gap: 16px;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 1px 3px rgba(0,0,0,0.02);
            flex-wrap: wrap;
        }
        .ovoko-bulk-left {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 14px;
            color: #475569;
        }
        .ovoko-bulk-right {
            display: flex;
            gap: 12px;
        }

        /* Scrollable wrappers */
        .ovoko-excel-wrapper {
            max-height: 600px;
            overflow-y: auto;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
            background: #ffffff;
        }
        .ovoko-scrollable-table-wrap {
            max-height: 450px;
            overflow-y: auto;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
            background: #ffffff;
        }

        .ovoko-save-indicator {
            display: inline-block;
            margin-left: 6px;
            font-size: 16px;
            color: #10b981;
            opacity: 0;
            transition: opacity 0.3s ease;
            vertical-align: middle;
        }
        .ovoko-save-indicator.visible {
            opacity: 1;
        }

        /* Custom notifications notice */
        .ovoko-notice-premium {
            background: #f8fafc;
            border-left: 4px solid #3b82f6;
            border-radius: 0 12px 12px 0;
            padding: 16px;
            margin-bottom: 24px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.02);
        }
        .ovoko-notice-premium.success {
            border-left-color: #10b981;
            background: #f0fdf4;
        }
        .ovoko-notice-premium.error {
            border-left-color: #ef4444;
            background: #fdf2f2;
        }

        @keyframes progress-bar-stripes {
            0% { background-position: 1rem 0; }
            100% { background-position: 0 0; }
        }
    </style>
    <?php
}

/**
 * Render subpage header and tab buttons.
 *
 * @param string $active_tab
 */
function ovoko_render_tabs( $active_tab ) {
    $failures = function_exists( 'ovoko_get_sync_failures' ) ? ovoko_get_sync_failures() : array();
    $fail_count = is_array( $failures ) ? count( $failures ) : 0;
    ?>
    <div class="ovoko-header">
        <div class="ovoko-header-title">
            <h1><?php esc_html_e( 'Ovoko Integration', 'ovoko-integration' ); ?></h1>
            <p><?php esc_html_e( 'Sync products, manage car model IDs, and track API status', 'ovoko-integration' ); ?></p>
        </div>
        <div>
            <span class="ovoko-badge-premium"><?php esc_html_e( 'Enterprise V2.1', 'ovoko-integration' ); ?></span>
        </div>
    </div>

    <div class="ovoko-nav-tabs">
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=ovoko-integration' ) ); ?>" class="ovoko-nav-tab <?php echo 'overview' === $active_tab ? 'active' : ''; ?>">
            <span class="dashicons dashicons-dashboard"></span>
            <?php esc_html_e( 'Overview & Sync', 'ovoko-integration' ); ?>
        </a>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=ovoko-categories' ) ); ?>" class="ovoko-nav-tab <?php echo 'categories' === $active_tab ? 'active' : ''; ?>">
            <span class="dashicons dashicons-category"></span>
            <?php esc_html_e( 'Category Mapping', 'ovoko-integration' ); ?>
        </a>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=ovoko-products' ) ); ?>" class="ovoko-nav-tab <?php echo 'products' === $active_tab ? 'active' : ''; ?>">
            <span class="dashicons dashicons-spreadsheet"></span>
            <?php esc_html_e( 'Product Manager', 'ovoko-integration' ); ?>
        </a>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=ovoko-sync-failures' ) ); ?>" class="ovoko-nav-tab <?php echo 'failures' === $active_tab ? 'active' : ''; ?>">
            <span class="dashicons dashicons-warning"></span>
            <?php esc_html_e( 'Sync Failure Log', 'ovoko-integration' ); ?>
            <?php if ( $fail_count > 0 ) : ?>
                <span class="ovoko-fail-badge"><?php echo esc_html( $fail_count ); ?></span>
            <?php endif; ?>
        </a>
    </div>
    <?php
}

/**
 * SUBMENU 1: Overview & Global Background Sync page
 */
function ovoko_render_overview_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    // Dynamic stats computation via optimized database querying
    global $wpdb;
    $total_products = (int) $wpdb->get_var( "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish'" );
    $synced_products = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(post_id) FROM {$wpdb->postmeta} WHERE meta_key = '_ovoko_sync_status' AND meta_value = %s", 'synced' ) );
    $modified_products = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(post_id) FROM {$wpdb->postmeta} WHERE meta_key = '_ovoko_sync_status' AND meta_value = %s", 'modified' ) );
    $unsynced_products = $total_products - $synced_products - $modified_products;
    $pending_products = $modified_products + $unsynced_products;

    $failures = function_exists( 'ovoko_get_sync_failures' ) ? ovoko_get_sync_failures() : array();
    $failed_count = count( $failures );

    echo '<div class="wrap" id="ovoko-dashboard-wrap">';
    ovoko_render_shared_styles();
    ovoko_render_tabs( 'overview' );

    ?>
    <!-- Premium Stats Grid -->
    <div class="ovoko-stats-grid">
        <div class="ovoko-stat-card">
            <div class="ovoko-stat-icon primary">
                <span class="dashicons dashicons-cart"></span>
            </div>
            <div class="ovoko-stat-content">
                <h3><?php esc_html_e( 'Total Products', 'ovoko-integration' ); ?></h3>
                <div class="ovoko-stat-number"><?php echo esc_html( $total_products ); ?></div>
            </div>
        </div>
        <div class="ovoko-stat-card">
            <div class="ovoko-stat-icon success">
                <span class="dashicons dashicons-yes-alt"></span>
            </div>
            <div class="ovoko-stat-content">
                <h3><?php esc_html_e( 'Synced', 'ovoko-integration' ); ?></h3>
                <div class="ovoko-stat-number"><?php echo esc_html( $synced_products ); ?></div>
            </div>
        </div>
        <div class="ovoko-stat-card">
            <div class="ovoko-stat-icon warning">
                <span class="dashicons dashicons-update"></span>
            </div>
            <div class="ovoko-stat-content">
                <h3><?php esc_html_e( 'Sync Pending', 'ovoko-integration' ); ?></h3>
                <div class="ovoko-stat-number"><?php echo esc_html( $pending_products ); ?></div>
            </div>
        </div>
        <div class="ovoko-stat-card">
            <div class="ovoko-stat-icon danger">
                <span class="dashicons dashicons-warning"></span>
            </div>
            <div class="ovoko-stat-content">
                <h3><?php esc_html_e( 'Logged Failures', 'ovoko-integration' ); ?></h3>
                <div class="ovoko-stat-number"><?php echo esc_html( $failed_count ); ?></div>
            </div>
        </div>
    </div>

    <!-- Catalog-Wide Background Operations Card -->
    <div class="ovoko-card">
        <h2><?php esc_html_e( 'Catalog-Wide Global Operations', 'ovoko-integration' ); ?></h2>
        <p style="color: #64748b; margin-bottom: 24px; font-size: 14px; line-height: 1.6;">
            <?php esc_html_e( 'Perform heavy operations across your entire WooCommerce catalog. These operations run sequentially in the background via lightweight sequential AJAX workers to prevent server memory or execution timeouts and respect Ovoko API rate limits.', 'ovoko-integration' ); ?>
        </p>

        <!-- Global Action Buttons -->
        <div style="margin-bottom: 24px; display: flex; gap: 12px; align-items: center; flex-wrap: wrap;">
            <button type="button" id="ovoko-global-autofill-btn" class="button button-secondary ovoko-btn ovoko-btn-secondary">
                <span class="dashicons dashicons-wand2"></span>
                <?php esc_html_e( 'Global Smart Auto-Fill (All Catalog)', 'ovoko-integration' ); ?>
            </button>
            <button type="button" id="ovoko-global-push-btn" class="button button-primary ovoko-btn ovoko-btn-primary">
                <span class="dashicons dashicons-cloud-upload"></span>
                <?php esc_html_e( 'Global Sync All Pending (All Catalog)', 'ovoko-integration' ); ?>
            </button>
        </div>

        <!-- Animated Progress Bar Widget -->
        <div id="ovoko-global-progress-wrap" style="display: none; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 12px; padding: 20px; margin-bottom: 20px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                <span style="font-weight: 600; font-size: 14px; color: #334155; display: inline-flex; align-items: center; gap: 8px;">
                    <span class="spinner is-active" style="float: none; margin: 0; vertical-align: middle;"></span>
                    <span id="ovoko-global-progress-title"><?php esc_html_e( 'Processing...', 'ovoko-integration' ); ?></span>
                </span>
                <span id="ovoko-global-progress-percent" style="font-weight: 700; font-size: 14px; color: #0f172a;">0%</span>
            </div>

            <!-- Progress bar track -->
            <div style="width: 100%; height: 16px; background: #e2e8f0; border-radius: 8px; overflow: hidden; margin-bottom: 12px; position: relative; border: 1px solid rgba(0,0,0,0.03);">
                <div id="ovoko-global-progress-bar" style="width: 0%; height: 100%; background: #10b981; background-image: linear-gradient(45deg, rgba(255, 255, 255, 0.15) 25%, transparent 25%, transparent 50%, rgba(255, 255, 255, 0.15) 50%, rgba(255, 255, 255, 0.15) 75%, transparent 75%, transparent); background-size: 1rem 1rem; animation: progress-bar-stripes 1s linear infinite; transition: width 0.3s ease; border-radius: 8px;"></div>
            </div>

            <!-- Stats & Cancel -->
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <span id="ovoko-global-progress-stats" style="font-size: 13px; color: #64748b; font-weight: 600;">
                    <?php esc_html_e( 'Processed: 0 | Success: 0 | Failed: 0', 'ovoko-integration' ); ?>
                </span>
                <button type="button" id="ovoko-global-cancel-btn" class="button button-link-delete ovoko-btn ovoko-btn-danger" style="font-size: 12px; padding: 4px 12px !important;">
                    <span class="dashicons dashicons-no-alt"></span>
                    <?php esc_html_e( 'Cancel Sync', 'ovoko-integration' ); ?>
                </button>
            </div>
        </div>

        <!-- Failure & Error Log Table Panel (Session-specific) -->
        <div id="ovoko-global-error-wrap" style="display: none; border: 1px solid #fca5a5; border-radius: 12px; background: #fff5f5; padding: 20px; margin-top: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.02);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; border-bottom: 1px solid #fee2e2; padding-bottom: 10px;">
                <span style="font-weight: 700; font-size: 14px; color: #991b1b; display: inline-flex; align-items: center; gap: 8px;">
                    <span class="dashicons dashicons-warning" style="color: #dc2626; font-size: 20px; width: 20px; height: 20px;"></span>
                    <?php esc_html_e( 'Active Session Synchronization Errors', 'ovoko-integration' ); ?>
                </span>
                <button type="button" id="ovoko-global-open-failed-btn" class="button button-small ovoko-btn ovoko-btn-secondary" style="font-size: 11px; border-color: #fca5a5; color: #b91c1c;">
                    <span class="dashicons dashicons-external"></span>
                    <?php esc_html_e( 'Open All in New Tabs', 'ovoko-integration' ); ?>
                </button>
            </div>

            <div style="max-height: 250px; overflow-y: auto; border: 1px solid #fecaca; border-radius: 8px; background: #fff;">
                <table class="widefat fixed striped" style="border: none; border-collapse: collapse; width: 100%;">
                    <thead>
                        <tr style="background: #fef2f2; position: sticky; top: 0; z-index: 5;">
                            <th style="width: 80px; padding: 10px; font-weight: 600; color: #991b1b; border-bottom: 1px solid #fee2e2;"><?php esc_html_e( 'ID', 'ovoko-integration' ); ?></th>
                            <th style="padding: 10px; font-weight: 600; color: #991b1b; border-bottom: 1px solid #fee2e2;"><?php esc_html_e( 'Product Name', 'ovoko-integration' ); ?></th>
                            <th style="width: 120px; padding: 10px; font-weight: 600; color: #991b1b; border-bottom: 1px solid #fee2e2;"><?php esc_html_e( 'SKU', 'ovoko-integration' ); ?></th>
                            <th style="padding: 10px; font-weight: 600; color: #991b1b; border-bottom: 1px solid #fee2e2;"><?php esc_html_e( 'Error Reason', 'ovoko-integration' ); ?></th>
                        </tr>
                    </thead>
                    <tbody id="ovoko-global-error-tbody">
                        <!-- Appended dynamically -->
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php

    echo '</div>'; // wrap
}

/**
 * SUBMENU 2: Category Mapping UI
 */
function ovoko_render_categories_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    echo '<div class="wrap" id="ovoko-dashboard-wrap">';
    ovoko_render_shared_styles();
    ovoko_render_tabs( 'categories' );

    ?>
    <!-- Auto-Mapping Control -->
    <div class="ovoko-card" id="ovoko-auto-map-section" style="max-width: 800px;">
        <h2><?php esc_html_e( 'Category Auto-Mapping Tool', 'ovoko-integration' ); ?></h2>
        <p style="color: #64748b; margin-bottom: 20px; font-size: 14px; line-height: 1.5;">
            <?php esc_html_e(
                'Automatically matches WooCommerce product categories to Ovoko car model IDs using live data from the Ovoko API. Each matched category will have its "Ovoko Car Model ID" term meta updated automatically.',
                'ovoko-integration'
            ); ?>
        </p>

        <div class="ovoko-notice-premium" style="border-left-color: #3b82f6; background: #eff6ff;">
            <p style="margin: 0; font-size: 13px; line-height: 1.5; color: #1e3a8a;">
                <strong><?php esc_html_e( 'Brand-Only Categories Supported:', 'ovoko-integration' ); ?></strong><br>
                <?php esc_html_e( 'If your WooCommerce categories represent car brands (e.g., "Audi", "BMW") rather than specific models (e.g., "A4"), it is completely normal for categories to remain unmatched here.', 'ovoko-integration' ); ?>
                <br>
                <?php esc_html_e( 'The integration will automatically and dynamically extract the specific car model (e.g., "A4") from the product title when pushing the product to Ovoko!', 'ovoko-integration' ); ?>
            </p>
        </div>

        <div style="display: flex; align-items: center; gap: 12px; margin-top: 10px;">
            <button
                type="button"
                id="ovoko-run-auto-map-btn"
                class="button button-primary ovoko-btn ovoko-btn-primary"
            >
                <?php esc_html_e( 'Run Auto-Mapping', 'ovoko-integration' ); ?>
            </button>

            <span
                class="spinner"
                id="ovoko-auto-map-spinner"
                style="float: none; margin: 0; vertical-align: middle;"
            ></span>
        </div>

        <div id="ovoko-auto-map-response" style="margin-top: 16px;"></div>
    </div>

    <!-- Category Mapping Table Card -->
    <div class="ovoko-card" id="ovoko-category-status-section">
        <h2><?php esc_html_e( 'Category Mapping Status & Inline Editing', 'ovoko-integration' ); ?></h2>
        <p style="color: #64748b; margin-bottom: 20px; font-size: 14px;">
            <?php esc_html_e( 'Review and map all WooCommerce product categories. Green rows are mapped directly. Blue rows are brand categories that use dynamic title matching. Yellow rows are unmatched.', 'ovoko-integration' ); ?>
        </p>

        <?php
        // Fetch categories
        $categories_list = get_terms( array(
            'taxonomy'   => 'product_cat',
            'hide_empty' => false,
            'fields'     => 'all',
        ) );

        // Fetch brands & models
        $brands_list = function_exists( 'ovoko_api_get_car_brands' ) ? ovoko_api_get_car_brands() : array();
        $models_list = function_exists( 'ovoko_api_get_car_models' ) ? ovoko_api_get_car_models() : array();

        $brands_map = array();
        if ( ! is_wp_error( $brands_list ) && is_array( $brands_list ) ) {
            foreach ( $brands_list as $brand ) {
                $b_id   = isset( $brand['id'] )   ? trim( (string) $brand['id'] ) : '';
                $b_name = isset( $brand['name'] ) ? trim( $brand['name'] ) : '';
                if ( ! empty( $b_id ) && ! empty( $b_name ) ) {
                    $brands_map[ $b_id ] = $b_name;
                }
            }
        }

        $models_map = array();
        if ( ! is_wp_error( $models_list ) && is_array( $models_list ) ) {
            foreach ( $models_list as $model ) {
                $m_id   = isset( $model['id'] )   ? trim( (string) $model['id'] ) : '';
                $m_name = isset( $model['name'] ) ? trim( $model['name'] ) : '';
                if ( ! empty( $m_id ) && ! empty( $m_name ) ) {
                    $models_map[ $m_id ] = $m_name;
                }
            }
        }

        if ( ! empty( $categories_list ) && ! is_wp_error( $categories_list ) ) :
        ?>
        <div class="ovoko-scrollable-table-wrap">
            <table class="widefat fixed striped" style="border: none; border-collapse: collapse; width: 100%;">
                <thead>
                    <tr style="position: sticky; top: 0; z-index: 10; background: #0f172a;">
                        <th style="width: 80px; padding: 12px; font-weight: 600; color: #ffffff;"><?php esc_html_e( 'Term ID', 'ovoko-integration' ); ?></th>
                        <th style="padding: 12px; font-weight: 600; color: #ffffff;"><?php esc_html_e( 'Category Path', 'ovoko-integration' ); ?></th>
                        <th style="width: 160px; padding: 12px; font-weight: 600; color: #ffffff;"><?php esc_html_e( 'Ovoko Car Model ID', 'ovoko-integration' ); ?></th>
                        <th style="width: 150px; padding: 12px; font-weight: 600; color: #ffffff;"><?php esc_html_e( 'Status', 'ovoko-integration' ); ?></th>
                        <th style="padding: 12px; font-weight: 600; color: #ffffff;"><?php esc_html_e( 'Details & Action Reason', 'ovoko-integration' ); ?></th>
                        <th style="width: 110px; padding: 12px; font-weight: 600; color: #ffffff;"><?php esc_html_e( 'Actions', 'ovoko-integration' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php
                foreach ( $categories_list as $term ) :
                    $term_id            = $term->term_id;
                    $ovoko_car_model_id = get_term_meta( $term_id, 'ovoko_car_model_id', true );

                    // Hierarchy
                    $category_display_name = esc_html( $term->name );
                    if ( $term->parent ) {
                        $parent_term = get_term( $term->parent, 'product_cat' );
                        if ( $parent_term && ! is_wp_error( $parent_term ) ) {
                            $category_display_name = esc_html( $parent_term->name ) . ' &gt; ' . $category_display_name;
                        }
                    }

                    $status_badge = '';
                    $details      = '';
                    $row_bg       = '';

                    if ( ! empty( $ovoko_car_model_id ) ) {
                        $model_name   = isset( $models_map[ $ovoko_car_model_id ] ) ? $models_map[ $ovoko_car_model_id ] : __( 'Unknown Model ID', 'ovoko-integration' );
                        $status_badge = '<span class="badge" style="background:#ecfdf5; color:#065f46; border-color:#a7f3d0;">' . esc_html__( 'Directly Mapped', 'ovoko-integration' ) . '</span>';
                        $details      = sprintf( esc_html__( 'Mapped to: %s', 'ovoko-integration' ), '<strong>' . esc_html( $model_name ) . ' (ID: ' . esc_html( $ovoko_car_model_id ) . ')</strong>' );
                        $row_bg       = 'background-color: rgba(16, 185, 129, 0.04);';
                    } else {
                        // Check if this category represents a brand
                        $is_brand           = false;
                        $matched_brand_name = '';
                        $category_name_lower = strtolower( trim( $term->name ) );
                        $category_name_clean = str_replace( array( '-', ' ' ), '', $category_name_lower );

                        foreach ( $brands_map as $b_id => $b_name ) {
                            $b_name_lower = strtolower( $b_name );
                            $b_name_clean = str_replace( array( '-', ' ' ), '', $b_name_lower );
                            
                            if ( ! empty( $b_name_clean ) && ( $category_name_clean === $b_name_clean || 0 === strpos( $category_name_clean, $b_name_clean ) ) ) {
                                $is_brand           = true;
                                $matched_brand_name = $b_name;
                                break;
                            }
                        }

                        if ( $is_brand ) {
                            $status_badge = '<span class="badge" style="background:#eff6ff; color:#1e40af; border-color:#bfdbfe;">' . esc_html__( 'Brand (Dynamic)', 'ovoko-integration' ) . '</span>';
                            $details      = sprintf( esc_html__( 'Represented Brand: %s. Specific models (e.g. "A4") are dynamically matched from product titles on product push.', 'ovoko-integration' ), '<strong>' . esc_html( $matched_brand_name ) . '</strong>' );
                            $row_bg       = 'background-color: rgba(59, 130, 246, 0.04);';
                        } else {
                            $status_badge = '<span class="badge" style="background:#fffbeb; color:#92400e; border-color:#fde68a;">' . esc_html__( 'Unmatched', 'ovoko-integration' ) . '</span>';
                            $details      = esc_html__( 'No brand or model matched. Product push will fail unless mapped manually.', 'ovoko-integration' );
                            $row_bg       = '';
                        }
                    }
                    ?>
                    <tr style="<?php echo esc_attr( $row_bg ); ?>">
                        <!-- Term ID -->
                        <td style="padding: 12px; border-bottom: 1px solid #e2e8f0;"><?php echo esc_html( $term_id ); ?></td>

                        <!-- Category Path -->
                        <td style="padding: 12px; border-bottom: 1px solid #e2e8f0;">
                            <strong><?php echo wp_kses_post( $category_display_name ); ?></strong>
                        </td>

                        <!-- Ovoko Car Model ID (inline editable) -->
                        <td style="padding: 8px 12px; border-bottom: 1px solid #e2e8f0; white-space: nowrap;">
                            <div style="display: flex; align-items: center; gap: 4px;">
                                <input
                                    type="text"
                                    class="ovoko-inline-input ovoko-cat-model-id-input"
                                    data-category-id="<?php echo esc_attr( $term_id ); ?>"
                                    data-meta-key="ovoko_car_model_id"
                                    data-original-value="<?php echo esc_attr( $ovoko_car_model_id ); ?>"
                                    value="<?php echo esc_attr( $ovoko_car_model_id ); ?>"
                                    placeholder="<?php esc_attr_e( 'e.g. 123', 'ovoko-integration' ); ?>"
                                    style="width: 100px; padding: 6px 10px; border: 1px solid #cbd5e1; border-radius: 6px;"
                                />
                                <span class="ovoko-save-indicator dashicons dashicons-yes-alt" aria-hidden="true" style="vertical-align: middle;"></span>
                            </div>
                        </td>

                        <!-- Status Badge -->
                        <td style="padding: 12px; border-bottom: 1px solid #e2e8f0;">
                            <?php echo wp_kses_post( $status_badge ); ?>
                        </td>

                        <!-- Details & Reason -->
                        <td style="padding: 12px; border-bottom: 1px solid #e2e8f0; font-size: 13px; color: #475569; line-height: 1.5;">
                            <?php echo wp_kses_post( $details ); ?>
                        </td>

                        <!-- Actions -->
                        <td style="padding: 12px; border-bottom: 1px solid #e2e8f0;">
                            <a
                                href="<?php echo esc_url( get_edit_term_link( $term_id, 'product_cat' ) ); ?>"
                                class="button button-secondary button-small"
                                target="_blank"
                            >
                                <?php esc_html_e( 'Edit Category', 'ovoko-integration' ); ?>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else : ?>
            <p><?php esc_html_e( 'No categories found.', 'ovoko-integration' ); ?></p>
        <?php endif; ?>
    </div>
    <?php

    echo '</div>'; // wrap
}

/**
 * SUBMENU 3: Product Manager spreadsheet grid page
 */
function ovoko_render_products_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    // Pagination
    $per_page    = 50;
    $current_page = isset( $_GET['paged'] ) ? max( 1, intval( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification
    $offset      = ( $current_page - 1 ) * $per_page;

    $product_query = new WP_Query( array(
        'post_type'      => 'product',
        'post_status'    => 'publish',
        'posts_per_page' => $per_page,
        'offset'         => $offset,
        'orderby'        => 'title',
        'order'          => 'ASC',
    ) );

    $total_products = (int) $product_query->found_posts;
    $total_pages    = ceil( $total_products / $per_page );

    echo '<div class="wrap" id="ovoko-dashboard-wrap">';
    ovoko_render_shared_styles();
    ovoko_render_tabs( 'products' );

    ?>
    <div class="ovoko-card" id="ovoko-product-grid-section">
        <h2><?php esc_html_e( 'Spreadsheet Product Data Manager', 'ovoko-integration' ); ?></h2>
        <p style="color: #64748b; margin-bottom: 24px; font-size: 14px; line-height: 1.6;">
            <?php
            printf(
                /* translators: 1: total number of products */
                esc_html__( 'Showing %1$d products in total. Focus and edit spreadsheet cell values directly — edits auto-save on blur. Use "Enter" to navigate downwards. Click "Smart Auto-Fill" to automatically extract year ranges and self-learn Category IDs based on other products in the same categories.', 'ovoko-integration' ),
                esc_html( $total_products )
            );
            ?>
        </p>

        <?php if ( $product_query->have_posts() ) : ?>

        <!-- Bulk Excel Macro Buttons Bar -->
        <div class="ovoko-bulk-bar">
            <div class="ovoko-bulk-left">
                <span class="dashicons dashicons-spreadsheet" style="vertical-align: middle; margin-top: -2px; font-size: 20px; width: 20px; height: 20px;"></span>
                <strong><?php esc_html_e( 'Interactive Spreadsheet Grid', 'ovoko-integration' ); ?></strong>
                <span style="color: #cbd5e1;">|</span>
                <span style="font-size: 13px;"><?php esc_html_e( 'Perform bulk actions on all visible products in this page:', 'ovoko-integration' ); ?></span>
            </div>
            <div class="ovoko-bulk-right">
                <button type="button" id="ovoko-bulk-autofill-btn" class="button button-secondary ovoko-btn ovoko-btn-secondary ovoko-macro-btn">
                    <span class="dashicons dashicons-wand2"></span>
                    <?php esc_html_e( 'Smart Auto-Fill Grid', 'ovoko-integration' ); ?>
                </button>
                <button type="button" id="ovoko-bulk-push-btn" class="button button-primary ovoko-btn ovoko-btn-primary ovoko-macro-btn">
                    <span class="dashicons dashicons-cloud-upload"></span>
                    <?php esc_html_e( 'Sync All Pending (Bulk)', 'ovoko-integration' ); ?>
                </button>
            </div>
        </div>

        <div class="ovoko-excel-wrapper">
            <table id="ovoko-product-table">
                <thead>
                    <tr>
                        <th style="width: 140px; text-align: center;"><?php esc_html_e( 'Sync Status', 'ovoko-integration' ); ?></th>
                        <th style="width: 70px; text-align: center;"><?php esc_html_e( 'ID', 'ovoko-integration' ); ?></th>
                        <th><?php esc_html_e( 'Title', 'ovoko-integration' ); ?></th>
                        <th style="width: 110px;"><?php esc_html_e( 'SKU', 'ovoko-integration' ); ?></th>
                        <th style="width: 160px;"><?php esc_html_e( 'Ovoko Category ID', 'ovoko-integration' ); ?></th>
                        <th style="width: 160px;"><?php esc_html_e( 'Ovoko Car Years', 'ovoko-integration' ); ?></th>
                        <th style="width: 110px; text-align: center;"><?php esc_html_e( 'Ovoko Part ID', 'ovoko-integration' ); ?></th>
                        <th style="width: 200px;"><?php esc_html_e( 'Actions', 'ovoko-integration' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php while ( $product_query->have_posts() ) : $product_query->the_post(); ?>
                    <?php
                    $post_id       = get_the_ID();
                    $product       = wc_get_product( $post_id );
                    $sku           = $product ? $product->get_sku() : '—';
                    $category_id   = get_post_meta( $post_id, '_ovoko_category_id', true );
                    $car_years     = get_post_meta( $post_id, '_ovoko_car_years', true );
                    if ( function_exists( 'ovoko_normalize_car_year' ) ) {
                        $car_years = ovoko_normalize_car_year( $car_years );
                    }
                    $part_id       = get_post_meta( $post_id, '_ovoko_part_id', true );
                    $sync_status   = get_post_meta( $post_id, '_ovoko_sync_status', true );

                    // Self-healing: if part ID exists but no sync status, set to synced
                    if ( empty( $sync_status ) ) {
                        if ( ! empty( $part_id ) ) {
                            $sync_status = 'synced';
                            update_post_meta( $post_id, '_ovoko_sync_status', 'synced' );
                            if ( function_exists( 'ovoko_calculate_product_sync_hash' ) ) {
                                $h = ovoko_calculate_product_sync_hash( $post_id );
                                update_post_meta( $post_id, '_ovoko_last_sync_hash', $h );
                            }
                        } else {
                            $sync_status = 'unsynced';
                            update_post_meta( $post_id, '_ovoko_sync_status', 'unsynced' );
                        }
                    }

                    // Dynamic check: in case changes happened outside the hook (double insurance)
                    if ( ! empty( $part_id ) && 'synced' === $sync_status && function_exists( 'ovoko_calculate_product_sync_hash' ) ) {
                        $saved_h = get_post_meta( $post_id, '_ovoko_last_sync_hash', true );
                        $curr_h  = ovoko_calculate_product_sync_hash( $post_id );
                        if ( ! empty( $saved_h ) && $saved_h !== $curr_h ) {
                            $sync_status = 'modified';
                            update_post_meta( $post_id, '_ovoko_sync_status', 'modified' );
                        }
                    }

                    // Badge rendering
                    $badge_html = '';
                    if ( 'synced' === $sync_status ) {
                        $badge_html = '<span class="ovoko-status-badge synced" title="' . esc_attr__( 'Up-to-Date. Synced with Ovoko.', 'ovoko-integration' ) . '"><span class="ovoko-status-dot"></span>' . esc_html__( 'Synced', 'ovoko-integration' ) . '</span>';
                    } elseif ( 'modified' === $sync_status ) {
                        $badge_html = '<span class="ovoko-status-badge modified" title="' . esc_attr__( 'Sync Pending. Modified since last sync.', 'ovoko-integration' ) . '"><span class="ovoko-status-dot"></span>' . esc_html__( 'Pending', 'ovoko-integration' ) . '</span>';
                    } else {
                        $badge_html = '<span class="ovoko-status-badge unsynced" title="' . esc_attr__( 'Unsynced. Never pushed to Ovoko.', 'ovoko-integration' ) . '"><span class="ovoko-status-dot"></span>' . esc_html__( 'Unsynced', 'ovoko-integration' ) . '</span>';
                    }
                    ?>
                    <tr id="ovoko-row-<?php echo esc_attr( $post_id ); ?>" data-product-id="<?php echo esc_attr( $post_id ); ?>" class="ovoko-product-row">

                        <!-- Sync Status -->
                        <td style="text-align: center;" class="ovoko-status-cell">
                            <?php echo wp_kses_post( $badge_html ); ?>
                        </td>

                        <!-- Product ID -->
                        <td style="text-align: center; font-weight: 600; color: #64748b;"><?php echo esc_html( $post_id ); ?></td>

                        <!-- Title -->
                        <td>
                            <strong>
                                <a href="<?php echo esc_url( get_edit_post_link( $post_id ) ); ?>" target="_blank" style="text-decoration: none; color: #0f172a; hover: color: #3b82f6;">
                                    <?php echo esc_html( get_the_title() ); ?>
                                </a>
                            </strong>
                        </td>

                        <!-- SKU -->
                        <td><code><?php echo esc_html( $sku ); ?></code></td>

                        <!-- Ovoko Category ID (inline editable Excel style) -->
                        <td style="padding: 0;">
                            <input
                                type="text"
                                class="ovoko-excel-input ovoko-inline-input ovoko-cat-id-input"
                                data-product-id="<?php echo esc_attr( $post_id ); ?>"
                                data-meta-key="_ovoko_category_id"
                                data-original-value="<?php echo esc_attr( $category_id ); ?>"
                                value="<?php echo esc_attr( $category_id ); ?>"
                                placeholder="<?php esc_attr_e( 'e.g. 1234', 'ovoko-integration' ); ?>"
                            />
                        </td>

                        <!-- Ovoko Car Years (inline editable Excel style) -->
                        <td style="padding: 0;">
                            <input
                                type="text"
                                class="ovoko-excel-input ovoko-inline-input ovoko-car-years-input"
                                data-product-id="<?php echo esc_attr( $post_id ); ?>"
                                data-meta-key="_ovoko_car_years"
                                data-original-value="<?php echo esc_attr( $car_years ); ?>"
                                value="<?php echo esc_attr( $car_years ); ?>"
                                placeholder="<?php esc_attr_e( 'e.g. 2015-2020', 'ovoko-integration' ); ?>"
                            />
                        </td>

                        <!-- Ovoko Part ID (read only) -->
                        <td style="text-align: center; font-weight: 600; color: #475569;" class="ovoko-part-id-cell">
                            <?php echo ! empty( $part_id ) ? esc_html( $part_id ) : '—'; ?>
                        </td>

                        <!-- Actions -->
                        <td>
                            <div style="display: flex; gap: 6px; align-items: center; flex-wrap: wrap;">
                                <button
                                    type="button"
                                    class="button button-secondary ovoko-smart-autofill-btn"
                                    data-product-id="<?php echo esc_attr( $post_id ); ?>"
                                    title="<?php esc_attr_e( 'Extract years & self-learn Category ID', 'ovoko-integration' ); ?>"
                                    style="padding: 4px 8px; display: inline-flex; align-items: center; gap: 4px; border-radius: 6px;"
                                >
                                    <span class="dashicons dashicons-wand" style="font-size: 14px; width: 14px; height: 14px;"></span>
                                    <?php esc_html_e( 'Auto-Fill', 'ovoko-integration' ); ?>
                                </button>
                                <span
                                    class="spinner ovoko-extract-spinner"
                                    style="float: none; margin: 0; vertical-align: middle;"
                                ></span>
                                
                                <?php if ( ! empty( $part_id ) ) : ?>
                                    <button
                                        type="button"
                                        class="button button-primary ovoko-push-btn"
                                        data-product-id="<?php echo esc_attr( $post_id ); ?>"
                                        style="border-radius: 6px; padding: 4px 10px;"
                                    >
                                        <?php esc_html_e( 'Update', 'ovoko-integration' ); ?>
                                    </button>
                                <?php else : ?>
                                    <button
                                        type="button"
                                        class="button button-primary ovoko-push-btn"
                                        data-product-id="<?php echo esc_attr( $post_id ); ?>"
                                        style="border-radius: 6px; padding: 4px 10px;"
                                    >
                                        <?php esc_html_e( 'Push', 'ovoko-integration' ); ?>
                                    </button>
                                <?php endif; ?>
                                <span
                                    class="spinner ovoko-push-spinner"
                                    style="float: none; margin: 0; vertical-align: middle;"
                                ></span>
                                <span class="ovoko-save-indicator dashicons dashicons-yes-alt" aria-hidden="true" style="margin-left: 2px;"></span>
                            </div>
                        </td>

                    </tr>
                <?php endwhile; wp_reset_postdata(); ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php if ( $total_pages > 1 ) : ?>
        <div class="ovoko-pagination">
            <?php
            $base_url = admin_url( 'admin.php?page=ovoko-products' );
            echo wp_kses_post( paginate_links( array(
                'base'    => $base_url . '%_%',
                'format'  => '&paged=%#%',
                'current' => $current_page,
                'total'   => $total_pages,
                'type'    => 'plain',
            ) ) );
            ?>
        </div>
        <?php endif; ?>

        <?php else : ?>
            <p><?php esc_html_e( 'No published products found.', 'ovoko-integration' ); ?></p>
        <?php endif; ?>
    </div>
    <?php

    echo '</div>'; // wrap
}

/**
 * SUBMENU 4: Sync Failure Log permanent report page
 */
function ovoko_render_failures_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    $failures = function_exists( 'ovoko_get_sync_failures' ) ? ovoko_get_sync_failures() : array();

    echo '<div class="wrap" id="ovoko-dashboard-wrap">';
    ovoko_render_shared_styles();
    ovoko_render_tabs( 'failures' );

    ?>
    <div class="ovoko-card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 16px;">
            <div>
                <h2><?php esc_html_e( 'Persistent Sync Failure Log', 'ovoko-integration' ); ?></h2>
                <p style="color: #64748b; margin: 4px 0 0 0; font-size: 14px;">
                    <?php esc_html_e( 'Review all products that are currently failing to synchronize with Ovoko. Resolved products are automatically cleared from this log upon success.', 'ovoko-integration' ); ?>
                </p>
            </div>
            <?php if ( ! empty( $failures ) ) : ?>
                <div style="display: flex; gap: 10px;">
                    <button type="button" id="ovoko-open-failed-btn" class="button button-primary ovoko-btn ovoko-btn-primary">
                        <span class="dashicons dashicons-external"></span>
                        <?php esc_html_e( 'Open All in New Tabs', 'ovoko-integration' ); ?>
                    </button>
                    <button type="button" id="ovoko-clear-failures-btn" class="button button-secondary ovoko-btn ovoko-btn-danger">
                        <span class="dashicons dashicons-trash"></span>
                        <?php esc_html_e( 'Clear Failure Log', 'ovoko-integration' ); ?>
                    </button>
                </div>
            <?php endif; ?>
        </div>

        <?php if ( ! empty( $failures ) ) : ?>
            <div class="ovoko-scrollable-table-wrap">
                <table class="widefat fixed striped" style="border: none; border-collapse: collapse; width: 100%;">
                    <thead>
                        <tr style="position: sticky; top: 0; z-index: 10; background: #0f172a;">
                            <th style="width: 90px; padding: 12px; font-weight: 600; color: #ffffff;"><?php esc_html_e( 'Product ID', 'ovoko-integration' ); ?></th>
                            <th style="width: 250px; padding: 12px; font-weight: 600; color: #ffffff;"><?php esc_html_e( 'Product Name', 'ovoko-integration' ); ?></th>
                            <th style="width: 130px; padding: 12px; font-weight: 600; color: #ffffff;"><?php esc_html_e( 'SKU', 'ovoko-integration' ); ?></th>
                            <th style="padding: 12px; font-weight: 600; color: #ffffff;"><?php esc_html_e( 'Error Reason', 'ovoko-integration' ); ?></th>
                            <th style="width: 160px; padding: 12px; font-weight: 600; color: #ffffff;"><?php esc_html_e( 'Timestamp', 'ovoko-integration' ); ?></th>
                            <th style="width: 120px; padding: 12px; font-weight: 600; color: #ffffff;"><?php esc_html_e( 'Actions', 'ovoko-integration' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php
                    foreach ( $failures as $prod_id => $data ) :
                        $edit_url = admin_url( 'post.php?post=' . $prod_id . '&action=edit' );
                        ?>
                        <tr class="ovoko-failed-row" data-product-id="<?php echo esc_attr( $prod_id ); ?>">
                            <td style="padding: 12px; border-bottom: 1px solid #e2e8f0; font-weight: 600; color: #64748b;"><?php echo esc_html( $prod_id ); ?></td>
                            <td style="padding: 12px; border-bottom: 1px solid #e2e8f0;">
                                <strong>
                                    <a href="<?php echo esc_url( $edit_url ); ?>" target="_blank" style="text-decoration: none; color: #0f172a; hover: color:#3b82f6;">
                                        <?php echo esc_html( $data['name'] ); ?>
                                    </a>
                                </strong>
                            </td>
                            <td style="padding: 12px; border-bottom: 1px solid #e2e8f0;"><code><?php echo esc_html( $data['sku'] ); ?></code></td>
                            <td style="padding: 12px; border-bottom: 1px solid #e2e8f0; line-height: 1.5;">
                                <?php
                                $issue_note = get_post_meta( $prod_id, '_ovoko_issue_note', true );
                                $display_error = ! empty( $issue_note ) ? $issue_note : $data['error'];

                                // Detect specific issues
                                $has_car_model = ( false !== strpos( $display_error, 'car_model' ) || false !== strpos( $display_error, 'automodel' ) || false !== strpos( $display_error, 'نموذج السيارة' ) );
                                $has_car_years = ( false !== strpos( $display_error, 'car_years' ) || false !== strpos( $display_error, 'bouwjaar' ) || false !== strpos( $display_error, 'سنة' ) );
                                $has_cat_id    = ( false !== strpos( $display_error, 'category_id' ) || false !== strpos( $display_error, 'categorie ID' ) || false !== strpos( $display_error, 'تصنيف' ) );

                                if ( $has_car_model || $has_car_years || $has_cat_id ) {
                                    echo '<div style="margin-bottom: 8px; display: flex; gap: 6px; flex-wrap: wrap;">';
                                    if ( $has_car_model ) {
                                        echo '<span class="badge" style="background:#fef2f2; color:#ef4444; border-color:#fca5a5; font-size:11px; padding: 2px 8px; border-radius: 4px; font-weight: 600; border: 1px solid;">🔴 car_model مفقود</span>';
                                    }
                                    if ( $has_car_years ) {
                                        echo '<span class="badge" style="background:#fffbeb; color:#d97706; border-color:#fde68a; font-size:11px; padding: 2px 8px; border-radius: 4px; font-weight: 600; border: 1px solid;">🟡 car_years مفقود</span>';
                                    }
                                    if ( $has_cat_id ) {
                                        echo '<span class="badge" style="background:#fff7ed; color:#ea580c; border-color:#ffedd5; font-size:11px; padding: 2px 8px; border-radius: 4px; font-weight: 600; border: 1px solid;">🟠 category_id مفقود</span>';
                                    }
                                    echo '</div>';
                                }
                                ?>
                                <div style="font-size: 13px; color: #475569; white-space: pre-line; font-weight: 500;">
                                    <?php echo esc_html( $display_error ); ?>
                                </div>
                            </td>
                            <td style="padding: 12px; border-bottom: 1px solid #e2e8f0; color: #64748b; font-size: 12px;">
                                <?php echo esc_html( $data['timestamp'] ); ?>
                            </td>
                            <td style="padding: 12px; border-bottom: 1px solid #e2e8f0;">
                                <a href="<?php echo esc_url( $edit_url ); ?>" class="button button-secondary button-small" target="_blank" style="border-radius: 6px;">
                                    <?php esc_html_e( 'Edit Product', 'ovoko-integration' ); ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else : ?>
            <div class="ovoko-notice-premium success" style="margin: 0; border-radius: 12px;">
                <p style="margin: 0; font-size: 14px; color: #065f46; font-weight: 500; display: inline-flex; align-items: center; gap: 8px;">
                    <span class="dashicons dashicons-yes-alt" style="color: #10b981; font-size: 20px; width: 20px; height: 20px;"></span>
                    <strong><?php esc_html_e( 'No failures logged!', 'ovoko-integration' ); ?></strong>
                    <?php esc_html_e( 'Excellent, your product catalog is completely synchronized without any recorded failures.', 'ovoko-integration' ); ?>
                </p>
            </div>
        <?php endif; ?>
    </div>
    <?php

    echo '</div>'; // wrap
}

