<?php
class Maljani_Admin_Menu {
    // Direct URLs for logo and favicon from the live TIC-Kenya site
    private const FAVICON_URL = 'https://mtj.ivk.mybluehost.me/website_e48ea083/wp-content/uploads/2026/03/cropped-logo-type.png';
    private const LOGO_URL    = 'https://mtj.ivk.mybluehost.me/website_e48ea083/wp-content/uploads/2026/03/logo-type.png';

    public function __construct() {
        add_action( 'admin_menu', [ $this, 'register_menu' ] );
        // Runs after every other class has added its submenu items (CRM, chat, claims, CPTs).
        add_action( 'admin_menu', [ $this, 'organize_menu' ], 999 );
        add_action( 'admin_head', [ $this, 'menu_heading_css' ] );
        add_action( 'admin_head', [ $this, 'inject_favicon_and_menu_icon_css' ] );
        add_action( 'login_head', [ $this, 'inject_favicon_and_menu_icon_css' ] );
        add_action( 'wp_head',    [ $this, 'inject_frontend_favicon' ], 1 );
    }

    /** Returns the absolute URL for the TIC-Kenya favicon */
    private function favicon_url(): string {
        return self::FAVICON_URL;
    }

    /** Returns the absolute URL for the TIC-Kenya site logo */
    private function logo_url(): string {
        return self::LOGO_URL;
    }

    /**
     * Inject favicon <link> into admin & login <head>.
     * Runs at priority 10, after wp_site_icon() (priority 99) would run — but
     * we use a high-specificity <link> that overrides whatever WP outputs.
     */
    public function inject_favicon_and_menu_icon_css(): void {
        $favicon = esc_url( $this->favicon_url() );
        echo "<link rel='shortcut icon' type='image/png' href='{$favicon}'>\n";
        echo "<link rel='icon' type='image/png' href='{$favicon}'>\n";
        // Make the admin sidebar menu icon show as the favicon image
        echo "<style>
#adminmenu #toplevel_page_maljani_travel .wp-menu-image,
#adminmenu #toplevel_page_maljani_travel .wp-menu-image::before {
    background-image: url('{$favicon}') !important;
    background-size: 20px 20px !important;
    background-position: center center !important;
    background-repeat: no-repeat !important;
}
#adminmenu #toplevel_page_maljani_travel .wp-menu-image::before {
    content: '' !important;
    font-size: 0 !important;
}
</style>\n";
    }

    /**
     * Inject favicon into frontend <head>.
     * Only fires if WP hasn't already set a site icon.
     */
    public function inject_frontend_favicon(): void {
        if ( get_site_icon_url( 32 ) ) {
            return; // WordPress already handles it
        }
        $favicon = esc_url( $this->favicon_url() );
        echo "<link rel='shortcut icon' type='image/png' href='{$favicon}'>\n";
        echo "<link rel='icon' type='image/png' href='{$favicon}'>\n";
    }

    /**
     * Phase A menu clean-up (TICK-03): groups the flat TIC-Kenya submenu under headings
     * removes test pages and Sales Moderation from the menu. Only order, headings and the first item's label change;
     * every page keeps its slug and URL, and capabilities are untouched.
     */
    public function organize_menu() {
        global $submenu;

        // Test / legacy pages removed from the menu (the code stays until a later clean-up).
        remove_submenu_page( 'maljani_travel', 'maljani_diagnostic' );            // old French "Diagnostic Vente"
        remove_submenu_page( 'edit.php?post_type=policy', 'maljani-style-test' ); // "Style Test"
        // Sales Moderation is retired in favour of CRM. Its URL still works as a fallback for
        // manual payment confirmation until that action moves into CRM (Phase B).
        remove_submenu_page( 'maljani_travel', 'maljani_moderation' );

        if ( empty( $submenu['maljani_travel'] ) ) {
            return;
        }

        // Heading => slugs in order. Who sees each page is still decided by that page's own
        // capability (Finance = manage_maljani_payments, which Maljani Editors don't have).
        $groups = [
            ''           => [ 'maljani_travel' ],
            'Operations' => [ 'maljani-crm', 'policy_sales', 'maljani-claims', 'maljani-live-chat' ],
            'Catalog'    => [ 'maljani_insurers_admin', 'edit.php?post_type=policy', 'edit-tags.php?taxonomy=policy_region&post_type=policy', 'edit-tags.php?taxonomy=policy_type&post_type=policy' ],
            'Finance'    => [ 'maljani_payments_admin' ],
            'People'     => [ 'maljani_agencies_admin', 'maljani_users_agencies', 'maljani_clients_admin', 'maljani_users_clients', 'maljani_users_maljani_team', 'maljani_roles_admin' ],
            'System'     => [ 'maljani_settings', 'maljani_pages_admin', 'maljani_diagnostics', 'maljani_database_tools', 'maljani_data_transfer' ],
        ];

        // Index existing items by slug (index 2 of each submenu entry).
        $by_slug = [];
        foreach ( $submenu['maljani_travel'] as $item ) {
            $by_slug[ $item[2] ] = $item;
        }

        // The auto-added first item repeats the top-level label; call it Dashboard.
        if ( isset( $by_slug['maljani_travel'] ) ) {
            $by_slug['maljani_travel'][0] = 'Dashboard';
        }

        $ordered       = [];
        $visible_count = 0; // items this user can open, so a heading is never the first entry
        foreach ( $groups as $heading => $slugs ) {
            $group_items = [];
            $group_visible = 0;
            foreach ( $slugs as $slug ) {
                if ( isset( $by_slug[ $slug ] ) ) {
                    $group_items[] = $by_slug[ $slug ];
                    if ( current_user_can( $by_slug[ $slug ][1] ) ) {
                        $group_visible++;
                    }
                    unset( $by_slug[ $slug ] );
                }
            }
            // Show a heading only when this user can see something under it and it isn't first:
            // WordPress points the top-level link at the first entry the user can open.
            if ( $heading !== '' && $group_visible > 0 && $visible_count > 0 ) {
                // Non-clickable heading row; styled and disabled in menu_heading_css().
                $ordered[] = [ '<span class="mj-menu-heading">' . esc_html( $heading ) . '</span>', 'read', 'mj-heading-' . sanitize_key( $heading ), $heading ];
            }
            $ordered       = array_merge( $ordered, $group_items );
            $visible_count += $group_visible;
        }

        // Anything not listed above (e.g. a page added later) keeps showing, at the end.
        foreach ( $by_slug as $item ) {
            $ordered[] = $item;
        }

        $submenu['maljani_travel'] = array_values( $ordered );
    }

    /** Styles the group headings and makes them non-clickable. */
    public function menu_heading_css(): void {
        echo "<style>
#adminmenu #toplevel_page_maljani_travel .wp-submenu a[href*='page=mj-heading-'] {
    pointer-events: none;
    cursor: default;
    margin-top: 8px;
    padding-top: 6px;
    border-top: 1px solid rgba(255,255,255,0.12);
}
#adminmenu #toplevel_page_maljani_travel .wp-submenu .mj-menu-heading {
    font-size: 10px;
    font-weight: 700;
    letter-spacing: .08em;
    text-transform: uppercase;
    opacity: .6;
}
</style>\n";
    }

    public function register_menu() {
        // Pass 'none' to prevent WordPress from rendering an unstyled <img> tag.
        // The actual logo is injected via background-image CSS in inject_favicon_and_menu_icon_css().
        add_menu_page(
            'Travel Insurance Center-Kenya',
            'TIC-Kenya',
            'manage_options',
            'maljani_travel',
            [$this, 'render_dashboard'],
            'none',
            2
        );

        // Sous-menu Settings
        add_submenu_page(
            'maljani_travel',
            'Settings',
            'Settings',
            'manage_options',
            'maljani_settings',
            [$this, 'render_settings']
        );

        // Sous-menu Page Management
        add_submenu_page(
            'maljani_travel',
            'Page Management',
            '📄 Page Management',
            'manage_options',
            'maljani_pages_admin',
            [$this, 'render_pages_admin']
        );

        // Sous-menu Diagnostics
        add_submenu_page(
            'maljani_travel',
            'Diagnostics',
            '🔍 Diagnostics',
            'manage_options',
            'maljani_diagnostics',
            [$this, 'render_diagnostics']
        );


        add_submenu_page(
            'maljani_travel',
            'Policy Sales',
            'Policy Sales',
            'manage_options',
            'policy_sales',
            [$this, 'render_policy_sales']
        );

        add_submenu_page(
            'maljani_travel',
            'Sales Moderation',
            '🛡️ Sales Moderation',
            'edit_maljani_policies', // Maljani Admin, Editor can access
            'maljani_moderation',
            [$this, 'render_moderation_admin']
        );



        // Sous-menu Database Tools
        add_submenu_page(
            'maljani_travel',
            'Database Tools',
            'Database Tools',
            'manage_options',
            'maljani_database_tools',
            [$this, 'render_database_tools']
        );

        // --- NEW CRM & ROLE MANAGEMENT MENUS ---
        
        add_submenu_page(
            'maljani_travel',
            'Manage Agencies',
            'Manage Agencies',
            'manage_maljani_agencies',
            'maljani_agencies_admin',
            [$this, 'render_agencies_admin']
        );

        add_submenu_page(
            'maljani_travel',
            'Manage Clients',
            'Manage Clients',
            'edit_maljani_policies', // Editors and above can manage clients
            'maljani_clients_admin',
            [$this, 'render_clients_admin']
        );

        add_submenu_page(
            'maljani_travel',
            'Manual Insurer Settlements',
            'Insurer Settlements',
            'manage_maljani_payments',
            'maljani_payments_admin',
            [$this, 'render_payments_admin']
        );

        // --- PER-ROLE USER MANAGEMENT PAGES ---
        add_submenu_page(
            'maljani_travel',
            'TIC-Kenya Team',
            '🛡️ TIC-Kenya Team',
            'manage_options',
            'maljani_users_maljani_team',
            [$this, 'render_users_maljani_team']
        );
        add_submenu_page(
            'maljani_travel',
            'Agencies',
            '🏢 Agencies',
            'manage_options',
            'maljani_users_agencies',
            [$this, 'render_users_agencies']
        );
        add_submenu_page(
            'maljani_travel',
            'Clients',
            '👤 Clients',
            'manage_options',
            'maljani_users_clients',
            [$this, 'render_users_clients']
        );

        add_submenu_page(
            'maljani_travel',
            'Manage Roles',
            'Manage Roles',
            'manage_options', // WP Admins always have this; custom maljani_super_admin gets it too
            'maljani_roles_admin',
            [$this, 'render_roles_admin']
        );

        // Custom Insurer Profiles Manager (List + Custom Add/Edit Form)
        add_submenu_page(
            'maljani_travel',
            'Insurer Profiles',
            '🏦 Insurer Profiles',
            'edit_maljani_policies',
            'maljani_insurers_admin',
            [$this, 'render_insurers_admin']
        );

        // Manage Regions (Taxonomy link)
        add_submenu_page(
            'maljani_travel',
            'Manage Regions',
            '🌍 Manage Regions',
            'manage_options',
            'edit-tags.php?taxonomy=policy_region&post_type=policy'
        );

        // Manage Insurance Types (Taxonomy link)
        add_submenu_page(
            'maljani_travel',
            'Manage Insurance Types',
            '🏷️ Manage Insurance Types',
            'manage_options',
            'edit-tags.php?taxonomy=policy_type&post_type=policy'
        );

        // Export/Import Data
        add_submenu_page(
            'maljani_travel',
            'Export/Import Data',
            '📥 Export/Import',
            'manage_options',
            'maljani_data_transfer',
            [$this, 'render_data_transfer']
        );
    }

    public function render_dashboard() {
        global $wpdb;
        $tbl = $wpdb->prefix . 'policy_sale';
        $today_sales  = $wpdb->get_var("SELECT COUNT(*) FROM $tbl WHERE DATE(created_at)=CURDATE()");
        $month_sales  = $wpdb->get_var("SELECT COUNT(*) FROM $tbl WHERE MONTH(created_at)=MONTH(CURDATE()) AND YEAR(created_at)=YEAR(CURDATE())");
        $tot_prem     = $wpdb->get_var("SELECT SUM(premium) FROM $tbl WHERE policy_status!='archived'");
        $pending_mod  = $wpdb->get_var("SELECT COUNT(*) FROM $tbl WHERE policy_status='unconfirmed'");
        $active_pol   = $wpdb->get_var("SELECT COUNT(*) FROM $tbl WHERE policy_status='active'");
        $disputed     = $wpdb->get_var("SELECT COUNT(*) FROM $tbl WHERE agent_commission_status='disputed'");
        $stats = [
            ['📋', 'Sales Today',         intval($today_sales),         '#ede9fe', admin_url('admin.php?page=policy_sales')],
            ['📅', 'Sales This Month',     intval($month_sales),         '#dbeafe', admin_url('admin.php?page=policy_sales')],
            ['⏳', 'Pending Moderation',  intval($pending_mod),         '#fef9c3', admin_url('admin.php?page=maljani_moderation')],
            ['✅', 'Active Policies',     intval($active_pol),          '#d1fae5', admin_url('admin.php?page=policy_sales&status=active')],
            ['⚠️','Disputed Commissions', intval($disputed),            '#fee2e2', admin_url('admin.php?page=policy_sales')],
            ['💰', 'Total Premium',       'KES '.number_format(floatval($tot_prem),0), '#f0fdf4', admin_url('admin.php?page=policy_sales')],
        ];
        // Resolve site logo — always use the known logo from uploads as primary
        $dash_logo_html = '';
        $logo_url = esc_url( $this->logo_url() );
        if ( $logo_url ) {
            $dash_logo_html = '<img src="' . $logo_url . '" alt="Travel Insurance Center-Kenya" style="max-height:48px;max-width:160px;object-fit:contain;vertical-align:middle;margin-right:12px;">';
        }
        // Also try WP custom logo as a higher-quality override
        $logo_id = get_theme_mod( 'custom_logo' );
        if ( $logo_id ) {
            $logo_src = wp_get_attachment_image_url( $logo_id, [ 160, 50 ] );
            if ( $logo_src ) {
                $dash_logo_html = '<img src="' . esc_url( $logo_src ) . '" alt="Travel Insurance Center-Kenya" style="max-height:48px;max-width:160px;object-fit:contain;vertical-align:middle;margin-right:12px;">';
            }
        }
        echo '<div class="wrap">';
        echo '<h1 style="font-family:Inter,sans-serif;margin-bottom:20px;display:flex;align-items:center">' . $dash_logo_html . '🌍 Travel Insurance Center-Kenya — Admin Overview</h1>';
        echo '<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-bottom:24px">';
        foreach ($stats as [$icon,$label,$val,$bg,$url]) {
            echo "<a href='".esc_url($url)."' style='text-decoration:none;background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:20px;display:flex;align-items:center;gap:14px;box-shadow:0 1px 3px rgba(0,0,0,.06);transition:.15s;'";
            echo " onmouseover='this.style.boxShadow=\"0 4px 12px rgba(79,70,229,.15)\"' onmouseout='this.style.boxShadow=\"0 1px 3px rgba(0,0,0,.06)\"'>";
            echo "<div style='width:48px;height:48px;border-radius:12px;background:{$bg};display:flex;align-items:center;justify-content:center;font-size:22px;flex-shrink:0'>{$icon}</div>";
            echo "<div><div style='font-size:28px;font-weight:800;color:#1e293b;line-height:1'>{$val}</div><div style='font-size:13px;color:#64748b;margin-top:4px'>{$label}</div></div></a>";
        }
        echo '</div>';
        // Quick links
        $links = [
            ['📋 Policy Sales',    admin_url('admin.php?page=policy_sales')],
            ['🛡️ Moderation',      admin_url('admin.php?page=maljani_moderation')],
            ['🏢 Agencies',        admin_url('admin.php?page=maljani_agencies_admin')],
            ['👤 Clients',         admin_url('admin.php?page=maljani_clients_admin')],
            ['⚙️ Settings',        admin_url('admin.php?page=maljani_settings')],
            ['📄 Pages',           admin_url('admin.php?page=maljani_pages_admin')],
        ];
        echo '<div style="display:flex;gap:10px;flex-wrap:wrap">';
        foreach ($links as [$label,$url]) {
            echo "<a href='".esc_url($url)."' style='background:#4f46e5;color:#fff;border-radius:8px;padding:8px 16px;text-decoration:none;font-size:13px;font-weight:600;font-family:Inter,sans-serif'>{$label}</a>";
        }
        echo '</div></div>';
    }

    public function render_settings() {
        //render the settings page
        echo '<h1>TIC-Kenya Settings</h1>';
        Maljani_Settings::render_settings_page();
    }

    public function render_policy_sales() {
        echo '<h1>Policy Sales</h1>';
        // render maljani sales page
        Maljani_Policy_Sales_Admin::render_sales_table();
    }

    public function render_moderation_admin() {
        if (!class_exists('Maljani_Moderation_Admin')) {
            require_once plugin_dir_path(__FILE__) . 'class-maljani-moderation-admin.php';
        }
        Maljani_Moderation_Admin::render_page();
    }

    public function render_database_tools() {
        if (!class_exists('Maljani_Database_Tools')) {
            require_once plugin_dir_path(__FILE__) . 'class-maljani-database-tools.php';
        }
        Maljani_Database_Tools::render_database_tools_page();
    }

    public function render_agencies_admin() {
        if (!class_exists('Maljani_Agencies_Admin')) {
            require_once plugin_dir_path(__FILE__) . 'class-maljani-agencies-admin.php';
        }
        Maljani_Agencies_Admin::render_page();
    }

    public function render_clients_admin() {
        if (!class_exists('Maljani_Clients_Admin')) {
            require_once plugin_dir_path(__FILE__) . 'class-maljani-clients-admin.php';
        }
        Maljani_Clients_Admin::render_page();
    }

    public function render_payments_admin() {
        if (!class_exists('Maljani_Payments_Admin')) {
            require_once plugin_dir_path(__FILE__) . 'class-maljani-payments-admin.php';
        }
        Maljani_Payments_Admin::render_page();
    }

    public function render_roles_admin() {
        if (!class_exists('Maljani_Roles_Admin')) {
            require_once plugin_dir_path(__FILE__) . 'class-maljani-roles-admin.php';
        }
        Maljani_Roles_Admin::render_page();
    }

    private function load_users_admin() {
        if (!class_exists('Maljani_Users_Admin')) {
            require_once plugin_dir_path(__FILE__) . 'class-maljani-users-admin.php';
        }
    }
    public function render_users_maljani_team() {
        $this->load_users_admin();
        Maljani_Users_Admin::render_page('maljani_team');
    }
    public function render_users_agencies() {
        $this->load_users_admin();
        Maljani_Users_Admin::render_page('agencies');
    }
    public function render_users_clients() {
        $this->load_users_admin();
        Maljani_Users_Admin::render_page('clients');
    }

    public function render_pages_admin() {
        if (!class_exists('Maljani_Pages_Admin')) {
            require_once plugin_dir_path(__FILE__) . 'class-maljani-pages-admin.php';
        }
        Maljani_Pages_Admin::render_page();
    }

    public function render_diagnostics() {
        if (!class_exists('Maljani_Diagnostics')) {
            require_once plugin_dir_path(__FILE__) . 'class-maljani-diagnostics.php';
        }
        Maljani_Diagnostics::render_page();
    }

    public function render_insurers_admin() {
        if (!class_exists('Maljani_Insurers_Admin')) {
            require_once plugin_dir_path(__FILE__) . 'class-maljani-insurers-admin.php';
        }
        Maljani_Insurers_Admin::render_page();
    }

    public function render_data_transfer() {
        if (!class_exists('Maljani_Data_Transfer')) {
            require_once plugin_dir_path(__FILE__) . 'class-maljani-data-transfer.php';
        }
        Maljani_Data_Transfer::render_page();
    }
}
new Maljani_Admin_Menu();


