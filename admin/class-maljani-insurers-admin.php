<?php
/**
 * Maljani Insurers Admin — Custom List + 5-Tab Add / Edit Form for Insurer Profiles.
 *
 * Tabs:
 *   1. Basic Info & Media (Name, Description, Logo, Feature Image, Blank Claim Form)
 *   2. Portal & Links (Split-Screen CRM Portal URL, Login ID, Hints, Website, LinkedIn)
 *   3. Client Requirements (Repeater for wp_tick_insurer_requirements: text, long_text, number, address, file_upload)
 *   4. Plans & Rate Cards (Filtered linked plans + day-bracket rate cards + Age Bands pricing rules)
 *   5. Settlements & Commissions (Net remittance %, credit cycle, payout method/details, FX rate)
 */

if (!defined('ABSPATH')) {
    exit;
}

class Maljani_Insurers_Admin {

    const PAGE_SLUG = 'maljani_insurers_admin';

    public static function init() {
        static $instance = null;
        if ($instance === null) {
            $instance = new self();
        }
        return $instance;
    }

    public function __construct() {
        add_action('admin_init', [$this, 'handle_actions']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);

        // Redirect default WP CPT screens to our custom form
        add_action('load-edit.php', [$this, 'maybe_redirect_list_screen']);
        add_action('load-post-new.php', [$this, 'maybe_redirect_new_screen']);
        add_action('load-post.php', [$this, 'maybe_redirect_edit_screen']);

        // Rewrite all get_edit_post_link() URLs for insurer_profile to the custom form
        add_filter('get_edit_post_link', [$this, 'filter_edit_post_link'], 10, 3);
    }

    public static function list_url(array $args = []) {
        return add_query_arg(array_merge(['page' => self::PAGE_SLUG], $args), admin_url('admin.php'));
    }

    public static function new_url() {
        return self::list_url(['action' => 'new']);
    }

    public static function edit_url(int $insurer_id, string $tab = '') {
        $args = ['action' => 'edit', 'insurer_id' => $insurer_id];
        if ($tab !== '') {
            $args['tab'] = $tab;
        }
        return self::list_url($args);
    }

    public function enqueue_assets($hook) {
        if (!isset($_GET['page']) || $_GET['page'] !== self::PAGE_SLUG) {
            return;
        }
        wp_enqueue_media();
    }

    public function filter_edit_post_link($link, $post_id, $context) {
        $post = get_post($post_id);
        if (!$post || $post->post_type !== 'insurer_profile') {
            return $link;
        }
        $url = self::edit_url((int) $post_id);
        return $context === 'display' ? esc_url($url) : $url;
    }

    public function maybe_redirect_list_screen() {
        if (!isset($_GET['post_type']) || $_GET['post_type'] !== 'insurer_profile') {
            return;
        }
        if (!empty($_GET['action']) && $_GET['action'] !== '-1') {
            return;
        }
        if (isset($_GET['post_status']) && $_GET['post_status'] === 'trash') {
            wp_safe_redirect(self::list_url(['status' => 'trash']));
            exit;
        }
        wp_safe_redirect(self::list_url());
        exit;
    }

    public function maybe_redirect_new_screen() {
        if (isset($_GET['post_type']) && $_GET['post_type'] === 'insurer_profile') {
            wp_safe_redirect(self::new_url());
            exit;
        }
    }

    public function maybe_redirect_edit_screen() {
        $action = isset($_GET['action']) ? sanitize_key($_GET['action']) : '';
        if ($action !== 'edit') {
            return;
        }
        $post_id = isset($_GET['post']) ? absint($_GET['post']) : 0;
        if (!$post_id) {
            return;
        }
        $post = get_post($post_id);
        if ($post && $post->post_type === 'insurer_profile') {
            wp_safe_redirect(self::edit_url($post_id));
            exit;
        }
    }

    /**
     * Handle POST form submissions (create / update) and GET row actions (trash / restore / delete).
     */
    public function handle_actions() {
        if (!isset($_GET['page']) || $_GET['page'] !== self::PAGE_SLUG) {
            return;
        }
        if (!current_user_can('manage_options') && !current_user_can('edit_maljani_policies')) {
            return;
        }

        // 1. Save Insurer Profile (Create or Update)
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['maljani_save_insurer'])) {
            check_admin_referer('maljani_save_insurer_profile', 'maljani_insurer_nonce');

            $insurer_id = isset($_POST['insurer_id']) ? absint($_POST['insurer_id']) : 0;
            $name = sanitize_text_field(wp_unslash($_POST['insurer_name'] ?? ''));
            $post_status = sanitize_key($_POST['insurer_status'] ?? 'publish');
            if (!in_array($post_status, ['publish', 'draft'], true)) {
                $post_status = 'publish';
            }
            $active_tab = sanitize_key($_POST['active_tab'] ?? 'basic');

            if ($name === '') {
                $redirect = $insurer_id > 0
                    ? self::edit_url($insurer_id, $active_tab)
                    : self::new_url();
                wp_safe_redirect(add_query_arg('mj_err', 'name_required', $redirect));
                exit;
            }

            if ($insurer_id > 0) {
                $existing = get_post($insurer_id);
                if (!$existing || $existing->post_type !== 'insurer_profile') {
                    wp_safe_redirect(self::list_url(['mj_err' => 'not_found']));
                    exit;
                }
                wp_update_post([
                    'ID'          => $insurer_id,
                    'post_title'  => $name,
                    'post_status' => $post_status,
                ]);
                $notice = 'updated';
            } else {
                $insurer_id = wp_insert_post([
                    'post_type'   => 'insurer_profile',
                    'post_title'  => $name,
                    'post_status' => $post_status,
                    'post_author' => get_current_user_id(),
                ], true);

                if (is_wp_error($insurer_id) || !$insurer_id) {
                    wp_safe_redirect(add_query_arg('mj_err', 'save_failed', self::new_url()));
                    exit;
                }
                $notice = 'created';
            }

            if (class_exists('Insurer_Profile_CPT') && method_exists('Insurer_Profile_CPT', 'save_insurer_meta')) {
                Insurer_Profile_CPT::save_insurer_meta((int) $insurer_id, $_POST);
            }

            wp_safe_redirect(add_query_arg('mj_msg', $notice, self::edit_url((int) $insurer_id, $active_tab)));
            exit;
        }

        // 2. Trash / Restore / Permanent Delete
        if (isset($_GET['mj_do'], $_GET['insurer_id'])) {
            $do = sanitize_key($_GET['mj_do']);
            $id = absint($_GET['insurer_id']);
            $post = $id ? get_post($id) : null;
            if (!$post || $post->post_type !== 'insurer_profile') {
                return;
            }

            if ($do === 'trash') {
                check_admin_referer('maljani_trash_insurer_' . $id);
                wp_trash_post($id);
                wp_safe_redirect(self::list_url(['mj_msg' => 'trashed']));
                exit;
            }
            if ($do === 'restore') {
                check_admin_referer('maljani_restore_insurer_' . $id);
                wp_untrash_post($id);
                wp_safe_redirect(self::list_url(['mj_msg' => 'restored']));
                exit;
            }
            if ($do === 'delete' && current_user_can('manage_options')) {
                check_admin_referer('maljani_delete_insurer_' . $id);
                wp_delete_post($id, true);
                wp_safe_redirect(self::list_url(['status' => 'trash', 'mj_msg' => 'deleted']));
                exit;
            }
        }
    }

    public static function render_page() {
        if (!current_user_can('manage_options') && !current_user_can('edit_maljani_policies')) {
            wp_die('Unauthorized');
        }

        $action = isset($_GET['action']) ? sanitize_key($_GET['action']) : 'list';
        $insurer_id = isset($_GET['insurer_id']) ? absint($_GET['insurer_id']) : 0;

        self::print_styles();

        if ($action === 'new') {
            self::render_form(null);
            return;
        }
        if ($action === 'edit' && $insurer_id > 0) {
            $post = get_post($insurer_id);
            if ($post && $post->post_type === 'insurer_profile') {
                self::render_form($post);
                return;
            }
        }

        self::render_list();
    }

    private static function render_notices() {
        $msg = isset($_GET['mj_msg']) ? sanitize_key($_GET['mj_msg']) : '';
        $err = isset($_GET['mj_err']) ? sanitize_key($_GET['mj_err']) : '';

        $success_map = [
            'created'  => 'Insurer profile created successfully.',
            'updated'  => 'Insurer profile saved successfully.',
            'trashed'  => 'Insurer profile moved to Trash.',
            'restored' => 'Insurer profile restored.',
            'deleted'  => 'Insurer profile permanently deleted.',
        ];
        $error_map = [
            'name_required' => 'Official Insurer Name is required.',
            'not_found'     => 'Insurer profile not found.',
            'save_failed'   => 'Could not save insurer profile. Please try again.',
        ];

        if ($msg && isset($success_map[$msg])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($success_map[$msg]) . '</p></div>';
        }
        if ($err && isset($error_map[$err])) {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html($error_map[$err]) . '</p></div>';
        }
    }

    /**
     * Render the Insurers List View.
     */
    private static function render_list() {
        $status_filter = isset($_GET['status']) ? sanitize_key($_GET['status']) : 'all';
        $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';

        $all_insurers = get_posts([
            'post_type'      => 'insurer_profile',
            'post_status'    => ['publish', 'draft', 'pending', 'private'],
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
        ]);
        $trashed_count = count(get_posts([
            'post_type'      => 'insurer_profile',
            'post_status'    => 'trash',
            'posts_per_page' => -1,
            'fields'         => 'ids',
        ]));

        $total_active = count($all_insurers);
        $published_count = 0;
        $portals_configured = 0;
        $total_linked_plans = 0;

        foreach ($all_insurers as $ins) {
            if ($ins->post_status === 'publish') $published_count++;
            if (get_post_meta($ins->ID, '_insurer_data_entry_url', true) !== '') $portals_configured++;
            $plans = get_posts([
                'post_type'   => 'policy',
                'post_status' => ['publish', 'draft', 'pending', 'private'],
                'numberposts' => -1,
                'fields'      => 'ids',
                'meta_query'  => [['key' => '_policy_insurer', 'value' => (string) $ins->ID, 'compare' => '=']],
            ]);
            $total_linked_plans += count($plans);
        }

        $query_statuses = ['publish', 'draft', 'pending', 'private'];
        if ($status_filter === 'publish') $query_statuses = ['publish'];
        elseif ($status_filter === 'draft') $query_statuses = ['draft', 'pending', 'private'];
        elseif ($status_filter === 'trash') $query_statuses = ['trash'];

        $query_args = [
            'post_type'      => 'insurer_profile',
            'post_status'    => $query_statuses,
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
        ];
        if ($search !== '') {
            $query_args['s'] = $search;
        }
        $insurers = get_posts($query_args);
        ?>
        <div class="wrap mj-ins-wrap">
            <div class="mj-ins-header">
                <div>
                    <h1 class="mj-ins-title">🏦 Insurer Profiles</h1>
                    <p class="mj-ins-subtitle">Underwriting partners, CRM portal links, dynamic client requirements, rate cards, and settlement terms.</p>
                </div>
                <a href="<?php echo esc_url(self::new_url()); ?>" class="mj-btn mj-btn-primary">+ Add New Insurer Profile</a>
            </div>

            <?php self::render_notices(); ?>

            <div class="mj-ins-stats">
                <div class="mj-ins-stat">
                    <div class="mj-ins-stat-icon" style="background:#ede9fe">🏦</div>
                    <div><div class="mj-ins-stat-val"><?php echo intval($total_active); ?></div><div class="mj-ins-stat-lbl">Total Insurers</div></div>
                </div>
                <div class="mj-ins-stat">
                    <div class="mj-ins-stat-icon" style="background:#d1fae5">✅</div>
                    <div><div class="mj-ins-stat-val"><?php echo intval($published_count); ?></div><div class="mj-ins-stat-lbl">Published</div></div>
                </div>
                <div class="mj-ins-stat">
                    <div class="mj-ins-stat-icon" style="background:#dbeafe">🔗</div>
                    <div><div class="mj-ins-stat-val"><?php echo intval($portals_configured); ?> / <?php echo intval($total_active); ?></div><div class="mj-ins-stat-lbl">Portals Configured</div></div>
                </div>
                <div class="mj-ins-stat">
                    <div class="mj-ins-stat-icon" style="background:#fef3c7">📄</div>
                    <div><div class="mj-ins-stat-val"><?php echo intval($total_linked_plans); ?></div><div class="mj-ins-stat-lbl">Linked Plans</div></div>
                </div>
            </div>

            <div class="mj-ins-toolbar">
                <div class="mj-ins-pills">
                    <a href="<?php echo esc_url(self::list_url(['status' => 'all'])); ?>" class="mj-pill <?php echo $status_filter === 'all' ? 'active' : ''; ?>">All (<?php echo intval($total_active); ?>)</a>
                    <a href="<?php echo esc_url(self::list_url(['status' => 'publish'])); ?>" class="mj-pill <?php echo $status_filter === 'publish' ? 'active' : ''; ?>">Published (<?php echo intval($published_count); ?>)</a>
                    <a href="<?php echo esc_url(self::list_url(['status' => 'draft'])); ?>" class="mj-pill <?php echo $status_filter === 'draft' ? 'active' : ''; ?>">Drafts (<?php echo intval($total_active - $published_count); ?>)</a>
                    <?php if ($trashed_count > 0 || $status_filter === 'trash') : ?>
                        <a href="<?php echo esc_url(self::list_url(['status' => 'trash'])); ?>" class="mj-pill <?php echo $status_filter === 'trash' ? 'active' : ''; ?>">Trash (<?php echo intval($trashed_count); ?>)</a>
                    <?php endif; ?>
                </div>
                <form method="get" class="mj-ins-search">
                    <input type="hidden" name="page" value="<?php echo esc_attr(self::PAGE_SLUG); ?>">
                    <input type="hidden" name="status" value="<?php echo esc_attr($status_filter); ?>">
                    <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="Search insurers…" class="mj-input-sm">
                    <button type="submit" class="mj-btn mj-btn-secondary">Search</button>
                    <?php if ($search !== '') : ?>
                        <a href="<?php echo esc_url(self::list_url(['status' => $status_filter])); ?>" class="mj-btn mj-btn-ghost">Clear</a>
                    <?php endif; ?>
                </form>
            </div>

            <div class="mj-ins-card" style="padding:0; overflow:hidden;">
                <table class="mj-ins-table">
                    <thead>
                        <tr>
                            <th>Insurer</th>
                            <th>Status</th>
                            <th>CRM Portal</th>
                            <th>Requirements</th>
                            <th>Plans &amp; Bands</th>
                            <th>Settlement</th>
                            <th style="text-align:right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($insurers)) : ?>
                            <tr>
                                <td colspan="7" style="text-align:center; padding:44px 20px; color:#64748b;">
                                    No insurer profiles found. <a href="<?php echo esc_url(self::new_url()); ?>">Create your first insurer profile →</a>
                                </td>
                            </tr>
                        <?php else : ?>
                            <?php foreach ($insurers as $ins) :
                                $display_name = get_post_meta($ins->ID, '_insurer_name', true) ?: $ins->post_title;
                                $logo_id = (int) get_post_meta($ins->ID, '_insurer_logo_id', true);
                                $logo_url = $logo_id ? wp_get_attachment_url($logo_id) : get_post_meta($ins->ID, '_insurer_logo', true);
                                $portal_url = (string) get_post_meta($ins->ID, '_insurer_data_entry_url', true);
                                $portal_user = (string) get_post_meta($ins->ID, '_insurer_portal_username', true);
                                $remit_pct = get_post_meta($ins->ID, '_insurer_net_remittance_pct', true);
                                $credit_cycle = (string) get_post_meta($ins->ID, '_insurer_credit_cycle', true);
                                $reqs = class_exists('Tick_Insurer_Requirements') ? Tick_Insurer_Requirements::get_requirements((int) $ins->ID, true) : [];
                                $age_bands = class_exists('Maljani_Age_Bands') ? Maljani_Age_Bands::get_bands((int) $ins->ID) : [];
                                $linked_plans = get_posts([
                                    'post_type'   => 'policy',
                                    'post_status' => ['publish', 'draft', 'pending', 'private'],
                                    'numberposts' => -1,
                                    'fields'      => 'ids',
                                    'meta_query'  => [['key' => '_policy_insurer', 'value' => (string) $ins->ID, 'compare' => '=']],
                                ]);
                                $edit_link = self::edit_url((int) $ins->ID);
                                $trash_link = wp_nonce_url(self::list_url(['mj_do' => 'trash', 'insurer_id' => $ins->ID]), 'maljani_trash_insurer_' . $ins->ID);
                                $restore_link = wp_nonce_url(self::list_url(['mj_do' => 'restore', 'insurer_id' => $ins->ID]), 'maljani_restore_insurer_' . $ins->ID);
                                $delete_link = wp_nonce_url(self::list_url(['mj_do' => 'delete', 'insurer_id' => $ins->ID]), 'maljani_delete_insurer_' . $ins->ID);
                            ?>
                                <tr>
                                    <td>
                                        <div style="display:flex; align-items:center; gap:12px;">
                                            <div class="mj-ins-thumb">
                                                <?php if ($logo_url) : ?>
                                                    <img src="<?php echo esc_url($logo_url); ?>" alt="<?php echo esc_attr($display_name); ?>">
                                                <?php else : ?>
                                                    <span>🏦</span>
                                                <?php endif; ?>
                                            </div>
                                            <div>
                                                <a href="<?php echo esc_url($edit_link); ?>" class="mj-ins-name"><?php echo esc_html($display_name); ?></a>
                                                <div class="mj-ins-meta">ID #<?php echo intval($ins->ID); ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($ins->post_status === 'publish') : ?>
                                            <span class="mj-badge mj-badge-green">Published</span>
                                        <?php elseif ($ins->post_status === 'trash') : ?>
                                            <span class="mj-badge mj-badge-red">Trashed</span>
                                        <?php else : ?>
                                            <span class="mj-badge mj-badge-gray"><?php echo esc_html(ucfirst($ins->post_status)); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($portal_url !== '') : ?>
                                            <span class="mj-badge mj-badge-blue">✓ Configured</span>
                                            <div class="mj-ins-meta" style="margin-top:4px;">
                                                <a href="<?php echo esc_url($portal_url); ?>" target="_blank" rel="noopener noreferrer" style="color:#2563eb; text-decoration:none;"><?php echo esc_html(wp_parse_url($portal_url, PHP_URL_HOST) ?: $portal_url); ?> ↗</a>
                                                <?php if ($portal_user !== '') : ?>
                                                    <br><span>🔑 <?php echo esc_html($portal_user); ?></span>
                                                <?php endif; ?>
                                            </div>
                                        <?php else : ?>
                                            <a href="<?php echo esc_url(self::edit_url((int) $ins->ID, 'links')); ?>" class="mj-badge mj-badge-amber" style="text-decoration:none;">⚠ Add Portal</a>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <a href="<?php echo esc_url(self::edit_url((int) $ins->ID, 'requirements')); ?>" style="text-decoration:none;">
                                            <?php if (!empty($reqs)) : ?>
                                                <span class="mj-badge mj-badge-green"><?php echo count($reqs); ?> active</span>
                                            <?php else : ?>
                                                <span class="mj-badge mj-badge-gray">0 fields</span>
                                            <?php endif; ?>
                                        </a>
                                    </td>
                                    <td>
                                        <a href="<?php echo esc_url(self::edit_url((int) $ins->ID, 'plans')); ?>" style="font-weight:700; color:#4f46e5; text-decoration:none;">
                                            <?php echo count($linked_plans); ?> plan<?php echo count($linked_plans) === 1 ? '' : 's'; ?>
                                        </a>
                                        <div class="mj-ins-meta"><?php echo count($age_bands); ?> age band<?php echo count($age_bands) === 1 ? '' : 's'; ?></div>
                                    </td>
                                    <td>
                                        <?php if ($remit_pct !== '') : ?>
                                            <strong><?php echo esc_html(rtrim(rtrim(number_format(floatval($remit_pct), 2), '0'), '.')); ?>% net</strong>
                                            <?php if ($credit_cycle !== '') : ?>
                                                <div class="mj-ins-meta"><?php echo esc_html(ucwords(str_replace('_', ' ', $credit_cycle))); ?></div>
                                            <?php endif; ?>
                                        <?php else : ?>
                                            <a href="<?php echo esc_url(self::edit_url((int) $ins->ID, 'settlements')); ?>" style="color:#64748b; font-size:12px;">Configure →</a>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align:right; white-space:nowrap;">
                                        <?php if ($ins->post_status === 'trash') : ?>
                                            <a href="<?php echo esc_url($restore_link); ?>" class="mj-btn mj-btn-secondary mj-btn-sm">Restore</a>
                                            <?php if (current_user_can('manage_options')) : ?>
                                                <a href="<?php echo esc_url($delete_link); ?>" class="mj-btn mj-btn-danger mj-btn-sm" onclick="return confirm('Permanently delete this insurer profile?');">Delete</a>
                                            <?php endif; ?>
                                        <?php else : ?>
                                            <a href="<?php echo esc_url($edit_link); ?>" class="mj-btn mj-btn-primary mj-btn-sm">✎ Edit</a>
                                            <?php if ($ins->post_status === 'publish') : ?>
                                                <a href="<?php echo esc_url(get_permalink($ins->ID)); ?>" target="_blank" rel="noopener noreferrer" class="mj-btn mj-btn-secondary mj-btn-sm">View ↗</a>
                                            <?php endif; ?>
                                            <a href="<?php echo esc_url($trash_link); ?>" class="mj-btn mj-btn-danger mj-btn-sm" onclick="return confirm('Move this insurer profile to Trash?');">Trash</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php
    }

    /**
     * Render the Custom 5-Tab Add / Edit Insurer Profile Form.
     * @param WP_Post|null $post
     */
    private static function render_form($post = null) {
        $is_edit = $post instanceof WP_Post;
        $insurer_id = $is_edit ? (int) $post->ID : 0;
        $active_tab = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : 'basic';
        $valid_tabs = ['basic', 'links', 'requirements', 'plans', 'settlements'];
        if (!in_array($active_tab, $valid_tabs, true)) {
            $active_tab = 'basic';
        }

        // Tab 1: Basic Info & Media + Claim Form
        $name = $is_edit ? (get_post_meta($insurer_id, '_insurer_name', true) ?: $post->post_title) : '';
        $status = $is_edit ? $post->post_status : 'publish';
        if (!in_array($status, ['publish', 'draft'], true)) $status = 'publish';
        $profile = $is_edit ? (string) get_post_meta($insurer_id, '_insurer_profile', true) : '';
        $logo_id = $is_edit ? (int) get_post_meta($insurer_id, '_insurer_logo_id', true) : 0;
        $logo_url_manual = $is_edit ? (string) get_post_meta($insurer_id, '_insurer_logo', true) : '';
        $logo_preview_url = $logo_id ? wp_get_attachment_url($logo_id) : $logo_url_manual;
        $feature_img_id = $is_edit ? (int) get_post_meta($insurer_id, '_insurer_feature_img', true) : 0;
        $feature_img_url = $feature_img_id ? wp_get_attachment_url($feature_img_id) : '';
        $claim_form_attachment_id = $is_edit ? (int) get_post_meta($insurer_id, '_insurer_claim_form_attachment_id', true) : 0;
        $claim_form_url = $claim_form_attachment_id ? wp_get_attachment_url($claim_form_attachment_id) : '';
        $claim_form_path = $claim_form_attachment_id ? get_attached_file($claim_form_attachment_id) : '';
        $claim_form_label = $claim_form_path ? wp_basename($claim_form_path) : '';

        // Tab 2: Portal & Links
        $website = $is_edit ? (string) get_post_meta($insurer_id, '_insurer_website', true) : '';
        $data_entry_url = $is_edit ? (string) get_post_meta($insurer_id, '_insurer_data_entry_url', true) : '';
        $portal_username = $is_edit ? (string) get_post_meta($insurer_id, '_insurer_portal_username', true) : '';
        $portal_notes = $is_edit ? (string) get_post_meta($insurer_id, '_insurer_portal_notes', true) : '';
        $linkedin = $is_edit ? (string) get_post_meta($insurer_id, '_insurer_linkedin', true) : '';

        // Tab 3: Requirements (wp_tick_insurer_requirements)
        $requirements = ($is_edit && class_exists('Tick_Insurer_Requirements'))
            ? Tick_Insurer_Requirements::get_requirements($insurer_id, false)
            : [];

        // Tab 4: Linked Plans, Rate Cards & Age Bands
        $linked_plans = $is_edit ? get_posts([
            'post_type'   => 'policy',
            'post_status' => ['publish', 'draft', 'pending', 'private'],
            'numberposts' => -1,
            'orderby'     => 'title',
            'order'       => 'ASC',
            'meta_query'  => [['key' => '_policy_insurer', 'value' => (string) $insurer_id, 'compare' => '=']],
        ]) : [];
        $age_bands = ($is_edit && class_exists('Maljani_Age_Bands')) ? Maljani_Age_Bands::get_bands($insurer_id) : [];
        $regions = get_terms(['taxonomy' => 'policy_region', 'hide_empty' => false]);
        if (is_wp_error($regions)) $regions = [];
        $policy_types = get_terms(['taxonomy' => 'policy_type', 'hide_empty' => false]);
        if (is_wp_error($policy_types)) $policy_types = [];

        // Tab 5: Settlements & Commissions
        $net_remittance_pct = $is_edit ? (string) get_post_meta($insurer_id, '_insurer_net_remittance_pct', true) : '';
        $default_comm_pct = $is_edit ? (string) get_post_meta($insurer_id, '_insurer_default_commission_pct', true) : '';
        $credit_cycle = $is_edit ? (string) get_post_meta($insurer_id, '_insurer_credit_cycle', true) : 'monthly_30';
        $credit_cycle_notes = $is_edit ? (string) get_post_meta($insurer_id, '_insurer_credit_cycle_notes', true) : '';
        $payout_method = $is_edit ? (string) get_post_meta($insurer_id, '_insurer_payout_method', true) : 'bank_transfer';
        $payout_bank_name = $is_edit ? (string) get_post_meta($insurer_id, '_insurer_payout_bank_name', true) : '';
        $payout_account_name = $is_edit ? (string) get_post_meta($insurer_id, '_insurer_payout_account_name', true) : '';
        $payout_account_number = $is_edit ? (string) get_post_meta($insurer_id, '_insurer_payout_account_number', true) : '';
        $payout_branch = $is_edit ? (string) get_post_meta($insurer_id, '_insurer_payout_branch_or_paybill_acc', true) : '';
        $payout_details = $is_edit ? (string) get_post_meta($insurer_id, '_insurer_payout_details', true) : '';
        $usd_to_ksh_rate = $is_edit ? (string) get_post_meta($insurer_id, '_insurer_usd_to_ksh_rate', true) : '';
        $pesapal_id = $is_edit ? (string) get_post_meta($insurer_id, '_insurer_pesapal_merchant_id', true) : '';

        // Live settlement stats across this insurer's linked plans
        $settlement_stats = ['confirmed_count' => 0, 'due_net' => 0.0, 'paid_net' => 0.0, 'total_gross' => 0.0];
        if ($is_edit && !empty($linked_plans)) {
            global $wpdb;
            $sale_table = $wpdb->prefix . 'policy_sale';
            $plan_ids = array_map(function ($p) { return (int) $p->ID; }, $linked_plans);
            $ph = implode(',', array_fill(0, count($plan_ids), '%d'));
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT
                    COUNT(*) AS confirmed_count,
                    COALESCE(SUM(amount_paid), 0) AS total_gross,
                    COALESCE(SUM(CASE WHEN insurer_payment_status = 'paid' THEN net_to_insurer ELSE 0 END), 0) AS paid_net,
                    COALESCE(SUM(CASE WHEN COALESCE(insurer_payment_status, 'due') != 'paid' THEN net_to_insurer ELSE 0 END), 0) AS due_net
                 FROM {$sale_table}
                 WHERE payment_status = 'confirmed' AND policy_id IN ({$ph})",
                ...$plan_ids
            ));
            if ($row) {
                $settlement_stats['confirmed_count'] = (int) $row->confirmed_count;
                $settlement_stats['total_gross']     = (float) $row->total_gross;
                $settlement_stats['paid_net']        = (float) $row->paid_net;
                $settlement_stats['due_net']         = (float) $row->due_net;
            }
        }

        // Helper: render a single Requirement Repeater Row
        $render_req_row = function ($idx, array $req) use ($linked_plans) {
            $n = 'insurer_requirements[' . $idx . ']';
            $dtype = $req['data_type'] ?? 'text';
            $default_cfg = class_exists('Tick_Insurer_Requirements')
                ? wp_json_encode(Tick_Insurer_Requirements::default_config_for_type($dtype))
                : '{}';
            $cfg_json = $req['config_json'] ?? $default_cfg;
            $scoped = isset($req['scoped_plan_ids']) && is_array($req['scoped_plan_ids']) ? $req['scoped_plan_ids'] : [];
            $is_req = array_key_exists('is_required', $req) ? (bool) $req['is_required'] : true;
            $is_act = array_key_exists('is_active', $req) ? (bool) $req['is_active'] : true;
            ob_start(); ?>
            <tr class="mj-req-row">
                <td style="width:68px;">
                    <input type="hidden" name="<?php echo esc_attr($n); ?>[id]" value="<?php echo esc_attr($req['id'] ?? 0); ?>" />
                    <input type="number" name="<?php echo esc_attr($n); ?>[sort_order]" value="<?php echo esc_attr($req['sort_order'] ?? 10); ?>" class="mj-input-xs" style="width:60px;" title="Sort order" />
                </td>
                <td style="min-width:190px;">
                    <input type="text" name="<?php echo esc_attr($n); ?>[label]" value="<?php echo esc_attr($req['label'] ?? ''); ?>" class="mj-input-xs mj-req-label" placeholder="e.g. Residential Address" required />
                    <input type="text" name="<?php echo esc_attr($n); ?>[field_key]" value="<?php echo esc_attr($req['field_key'] ?? ''); ?>" class="mj-input-xs mj-req-key" placeholder="auto_field_key" style="margin-top:5px; font-family:monospace; font-size:11px; color:#475569;" />
                </td>
                <td style="min-width:155px;">
                    <select name="<?php echo esc_attr($n); ?>[data_type]" class="mj-input-xs mj-req-type">
                        <option value="text" <?php selected($dtype, 'text'); ?>>text (Short Text)</option>
                        <option value="long_text" <?php selected($dtype, 'long_text'); ?>>long_text (Paragraph)</option>
                        <option value="number" <?php selected($dtype, 'number'); ?>>number (Numeric)</option>
                        <option value="address" <?php selected($dtype, 'address'); ?>>address (JSON: street/city/postal/country)</option>
                        <option value="file_upload" <?php selected($dtype, 'file_upload'); ?>>file_upload (Private GCS)</option>
                    </select>
                    <div class="mj-req-type-hint" style="font-size:11px; color:#64748b; margin-top:4px;"></div>
                </td>
                <td style="min-width:170px;">
                    <?php if (!empty($linked_plans)) : ?>
                        <select multiple size="3" name="<?php echo esc_attr($n); ?>[scoped_plan_ids][]" class="mj-input-xs" style="min-height:66px;" title="Leave unselected to apply to all plans">
                            <?php foreach ($linked_plans as $pl) : ?>
                                <option value="<?php echo (int) $pl->ID; ?>" <?php selected(in_array((int) $pl->ID, $scoped, true)); ?>>
                                    <?php echo esc_html(get_the_title($pl->ID)); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div style="font-size:10px; color:#64748b; margin-top:3px;">Empty = All plans (Ctrl+click to scope)</div>
                    <?php else : ?>
                        <span style="font-size:11px; color:#94a3b8;">All plans (save &amp; link plans first to scope)</span>
                    <?php endif; ?>
                </td>
                <td style="min-width:210px;">
                    <textarea name="<?php echo esc_attr($n); ?>[config_json]" rows="3" class="mj-input-xs mj-req-config" style="font-family:monospace; font-size:11px;"><?php echo esc_textarea($cfg_json); ?></textarea>
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-top:3px;">
                        <span class="mj-json-status" style="font-size:10px; color:#059669;">✓ Valid JSON</span>
                        <button type="button" class="button-link mj-req-reset-json" style="font-size:11px;">Load type template</button>
                    </div>
                </td>
                <td style="text-align:center; width:70px;">
                    <label style="display:block; margin-bottom:6px; font-size:11px;">
                        <input type="checkbox" value="1" name="<?php echo esc_attr($n); ?>[is_required]" <?php checked($is_req); ?> /> Req
                    </label>
                    <label style="display:block; font-size:11px;">
                        <input type="checkbox" value="1" name="<?php echo esc_attr($n); ?>[is_active]" <?php checked($is_act); ?> /> Active
                    </label>
                </td>
                <td style="width:76px; text-align:right;">
                    <button type="button" class="mj-btn mj-btn-danger mj-btn-sm mj-req-remove">Remove</button>
                </td>
            </tr>
            <?php
            return ob_get_clean();
        };

        // Helper: render an Age Band Row
        $render_band_row = function ($i, array $b) use ($regions) {
            $n = 'insurer_age_bands[' . $i . ']';
            ob_start(); ?>
            <tr>
                <td>
                    <input type="number" min="0" max="150" style="width:62px" name="<?php echo esc_attr($n); ?>[min]" value="<?php echo esc_attr($b['min'] ?? ''); ?>" />
                    &ndash;
                    <input type="number" min="0" max="150" style="width:62px" name="<?php echo esc_attr($n); ?>[max]" value="<?php echo esc_attr($b['max'] ?? ''); ?>" />
                </td>
                <td>
                    <select name="<?php echo esc_attr($n); ?>[type]">
                        <option value="loading" <?php selected($b['type'] ?? 'loading', 'loading'); ?>>% loading</option>
                        <option value="discount" <?php selected($b['type'] ?? '', 'discount'); ?>>% discount</option>
                        <option value="flat" <?php selected($b['type'] ?? '', 'flat'); ?>>Flat KES add</option>
                    </select>
                    <input type="number" min="0" step="0.01" style="width:82px" name="<?php echo esc_attr($n); ?>[value]" value="<?php echo esc_attr($b['value'] ?? 0); ?>" />
                </td>
                <td>
                    <select name="<?php echo esc_attr($n); ?>[applies_to]">
                        <option value="all" <?php selected($b['applies_to'] ?? 'all', 'all'); ?>>All sales</option>
                        <option value="individual" <?php selected($b['applies_to'] ?? '', 'individual'); ?>>Individual</option>
                        <option value="family" <?php selected($b['applies_to'] ?? '', 'family'); ?>>Family</option>
                    </select>
                </td>
                <td>
                    <select multiple size="3" style="min-width:145px" name="<?php echo esc_attr($n); ?>[regions][]">
                        <?php foreach ($regions as $term) : ?>
                            <option value="<?php echo (int) $term->term_id; ?>" <?php selected(in_array((int) $term->term_id, $b['regions'] ?? [], true)); ?>>
                                <?php echo esc_html($term->name); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </td>
                <td style="text-align:center"><input type="checkbox" value="1" name="<?php echo esc_attr($n); ?>[covered]" <?php checked($b['covered'] ?? true); ?> /></td>
                <td style="text-align:center"><input type="checkbox" value="1" name="<?php echo esc_attr($n); ?>[active]" <?php checked($b['active'] ?? true); ?> /></td>
                <td style="text-align:right;"><button type="button" class="mj-btn mj-btn-danger mj-btn-sm mj-age-band-remove">Remove</button></td>
            </tr>
            <?php
            return ob_get_clean();
        };

        $req_endpoint_url = $is_edit ? rest_url('tick/v1/insurers/' . $insurer_id . '/requirements') : '';
        $pricing_endpoint_url = $is_edit ? rest_url('tick/v1/insurers/' . $insurer_id . '/pricing-rules') : '';
        ?>
        <div class="wrap mj-ins-wrap">
            <form method="post" action="<?php echo esc_url(self::list_url()); ?>" id="mj-insurer-custom-form">
                <?php wp_nonce_field('maljani_save_insurer_profile', 'maljani_insurer_nonce'); ?>
                <input type="hidden" name="maljani_save_insurer" value="1">
                <input type="hidden" name="insurer_id" value="<?php echo intval($insurer_id); ?>">
                <input type="hidden" name="active_tab" id="mj_active_tab" value="<?php echo esc_attr($active_tab); ?>">

                <!-- Sticky Header Bar -->
                <div class="mj-ins-form-bar">
                    <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
                        <a href="<?php echo esc_url(self::list_url()); ?>" class="mj-btn mj-btn-secondary">← All Insurers</a>
                        <div>
                            <h1 class="mj-ins-title" style="margin:0; font-size:20px;">
                                <?php echo $is_edit ? 'Edit Insurer: ' . esc_html($name) : 'Add New Insurer Profile'; ?>
                            </h1>
                            <?php if ($is_edit) : ?>
                                <div class="mj-ins-meta">Insurer Profile #<?php echo intval($insurer_id); ?></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                        <select name="insurer_status" class="mj-select-status" aria-label="Publication status">
                            <option value="publish" <?php selected($status, 'publish'); ?>>● Published</option>
                            <option value="draft" <?php selected($status, 'draft'); ?>>○ Draft</option>
                        </select>
                        <?php if ($is_edit && $status === 'publish') : ?>
                            <a href="<?php echo esc_url(get_permalink($insurer_id)); ?>" target="_blank" rel="noopener noreferrer" class="mj-btn mj-btn-secondary">View Profile ↗</a>
                        <?php endif; ?>
                        <button type="submit" class="mj-btn mj-btn-primary">💾 <?php echo $is_edit ? 'Save Changes' : 'Create Insurer Profile'; ?></button>
                    </div>
                </div>

                <?php self::render_notices(); ?>

                <!-- 5-Tab Form Card -->
                <div class="mj-ins-card" style="padding:0; overflow:hidden;">
                    <div class="mj-ins-tabs">
                        <button type="button" class="mj-ins-tab <?php echo $active_tab === 'basic' ? 'active' : ''; ?>" data-tab="basic">1. Basic Info &amp; Media</button>
                        <button type="button" class="mj-ins-tab <?php echo $active_tab === 'links' ? 'active' : ''; ?>" data-tab="links">2. Portal &amp; Links</button>
                        <button type="button" class="mj-ins-tab <?php echo $active_tab === 'requirements' ? 'active' : ''; ?>" data-tab="requirements">3. Requirements (<?php echo count($requirements); ?>)</button>
                        <button type="button" class="mj-ins-tab <?php echo $active_tab === 'plans' ? 'active' : ''; ?>" data-tab="plans">4. Plans &amp; Rate Cards (<?php echo count($linked_plans); ?>)</button>
                        <button type="button" class="mj-ins-tab <?php echo $active_tab === 'settlements' ? 'active' : ''; ?>" data-tab="settlements">5. Settlements &amp; Commissions</button>
                    </div>

                    <div class="mj-ins-tab-body">
                        <!-- ═══════════════════════════════════════════════
                             TAB 1: BASIC INFO, MEDIA & CLAIM FORM
                             ═══════════════════════════════════════════════ -->
                        <div id="mj-tab-basic" class="mj-tab-pane <?php echo $active_tab === 'basic' ? 'active' : ''; ?>">
                            <div class="mj-grid-2">
                                <div>
                                    <div class="mj-field">
                                        <label for="insurer_name">Official Insurer Name <span style="color:#dc2626">*</span></label>
                                        <input type="text" id="insurer_name" name="insurer_name" value="<?php echo esc_attr($name); ?>" class="mj-input" placeholder="e.g. GA Insurance, APA Insurance, Jubilee Allianz" required />
                                        <p class="mj-help">Used across quotes, plans, certificates, and the CRM split-screen workspace.</p>
                                    </div>

                                    <div class="mj-field">
                                        <label for="insurer_profile">Insurer Profile Description</label>
                                        <textarea id="insurer_profile" name="insurer_profile" rows="6" class="mj-input" placeholder="Brief overview of underwriting strength, assistance network, and claims service (max 150 words)."><?php echo esc_textarea($profile); ?></textarea>
                                        <p class="mj-help"><span id="mj-word-count">0</span> / 150 words (capped at 150 words on save).</p>
                                    </div>

                                    <div class="mj-field">
                                        <label>Insurer Blank Claim Form Template</label>
                                        <div class="mj-doc-box" id="insurer_claim_form_preview_container">
                                            <span class="mj-doc-icon">PDF</span>
                                            <div>
                                                <?php if ($claim_form_url) : ?>
                                                    <div style="font-weight:700; color:#1e293b;" id="insurer_claim_form_name"><?php echo esc_html($claim_form_label ?: 'Claim form'); ?></div>
                                                    <div id="insurer_claim_form_link"><a href="<?php echo esc_url($claim_form_url); ?>" target="_blank" rel="noopener noreferrer">Preview uploaded form ↗</a></div>
                                                <?php else : ?>
                                                    <div style="font-weight:700; color:#1e293b;" id="insurer_claim_form_name">No claim form uploaded yet</div>
                                                    <div style="color:#64748b; font-size:12px;" id="insurer_claim_form_link">Upload the insurer's blank PDF, DOC, or DOCX claim form for clients.</div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <input type="hidden" id="insurer_claim_form_attachment_id" name="insurer_claim_form_attachment_id" value="<?php echo esc_attr($claim_form_attachment_id); ?>" />
                                        <div style="display:flex; gap:8px;">
                                            <button type="button" class="mj-btn mj-btn-primary mj-btn-sm" id="upload_insurer_claim_form">Upload Claim Form</button>
                                            <button type="button" class="mj-btn mj-btn-secondary mj-btn-sm" id="remove_insurer_claim_form" <?php echo !$claim_form_attachment_id ? 'style="display:none;"' : ''; ?>>Remove</button>
                                        </div>
                                    </div>
                                </div>

                                <div>
                                    <div class="mj-field">
                                        <label>Insurer Logo</label>
                                        <div class="mj-media-row">
                                            <div class="mj-media-box" id="insurer_logo_preview_container">
                                                <?php if ($logo_preview_url) : ?>
                                                    <img src="<?php echo esc_url($logo_preview_url); ?>" id="insurer_logo_preview" alt="Logo">
                                                <?php else : ?>
                                                    <span style="font-size:34px; color:#94a3b8;">🏦</span>
                                                <?php endif; ?>
                                            </div>
                                            <div style="flex:1;">
                                                <input type="hidden" name="insurer_logo_id" id="insurer_logo_id" value="<?php echo esc_attr($logo_id); ?>">
                                                <div style="display:flex; gap:8px; margin-bottom:10px;">
                                                    <button type="button" class="mj-btn mj-btn-primary mj-btn-sm" id="upload_insurer_logo">Upload Logo</button>
                                                    <button type="button" class="mj-btn mj-btn-secondary mj-btn-sm" id="remove_insurer_logo" <?php echo !$logo_id && !$logo_url_manual ? 'style="display:none;"' : ''; ?>>Remove</button>
                                                </div>
                                                <input type="url" id="insurer_logo" name="insurer_logo" value="<?php echo esc_attr($logo_url_manual); ?>" class="mj-input" placeholder="Or paste manual logo URL (https://...)" />
                                            </div>
                                        </div>
                                    </div>

                                    <div class="mj-field">
                                        <label>Feature Image (Portrait 6:4)</label>
                                        <div class="mj-media-row">
                                            <div class="mj-media-box wide" id="insurer_feature_img_preview_container">
                                                <?php if ($feature_img_url) : ?>
                                                    <img src="<?php echo esc_url($feature_img_url); ?>" id="insurer_feature_img_preview" alt="Feature image">
                                                <?php else : ?>
                                                    <span style="font-size:34px; color:#94a3b8;">🖼️</span>
                                                <?php endif; ?>
                                            </div>
                                            <div style="flex:1;">
                                                <input type="hidden" id="insurer_feature_img" name="insurer_feature_img" value="<?php echo esc_attr($feature_img_id); ?>">
                                                <div style="display:flex; gap:8px;">
                                                    <button type="button" class="mj-btn mj-btn-primary mj-btn-sm" id="upload_insurer_feature_img">Upload Image</button>
                                                    <button type="button" class="mj-btn mj-btn-secondary mj-btn-sm" id="remove_insurer_feature_img" <?php echo !$feature_img_id ? 'style="display:none;"' : ''; ?>>Remove</button>
                                                </div>
                                                <p class="mj-help" style="margin-top:8px;">Displayed on partner profile showcase cards.</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- ═══════════════════════════════════════════════
                             TAB 2: PORTAL & EXTERNAL LINKS
                             ═══════════════════════════════════════════════ -->
                        <div id="mj-tab-links" class="mj-tab-pane <?php echo $active_tab === 'links' ? 'active' : ''; ?>">
                            <div class="mj-callout-blue">
                                <strong>⚡ Split-Screen CRM Portal Configuration</strong>
                                <p>Powers the <strong>Start Processing Split-Screen</strong> workspace in Tick. Operations agents launch this portal on the right half while copying client details from the left. <strong>Never store raw passwords here.</strong></p>
                            </div>

                            <div class="mj-grid-2">
                                <div class="mj-field">
                                    <label for="insurer_data_entry_url">Data Entry Portal URL (<code>portalUrl</code>)</label>
                                    <input type="url" id="insurer_data_entry_url" name="insurer_data_entry_url" value="<?php echo esc_attr($data_entry_url); ?>" class="mj-input" placeholder="https://portal.insurer.com/login" autocomplete="off" />
                                </div>

                                <div class="mj-field">
                                    <label for="insurer_portal_username">Portal Login Email / Agent Code (<code>portalUsername</code>)</label>
                                    <input type="text" id="insurer_portal_username" name="insurer_portal_username" value="<?php echo esc_attr($portal_username); ?>" class="mj-input" placeholder="e.g. ops@tick.co.ke or Agent Code TIC-042" autocomplete="off" />
                                </div>
                            </div>

                            <div class="mj-field">
                                <label for="insurer_portal_notes">Portal Navigation Notes / Login Hints (<code>portalNotes</code>)</label>
                                <textarea id="insurer_portal_notes" name="insurer_portal_notes" rows="3" class="mj-input" placeholder="e.g. Go to Travel Cover → Individual → Select Branch Nairobi West."><?php echo esc_textarea($portal_notes); ?></textarea>
                            </div>

                            <hr class="mj-divider">

                            <div class="mj-grid-2">
                                <div class="mj-field">
                                    <label for="insurer_website">Official Public Website</label>
                                    <input type="url" id="insurer_website" name="insurer_website" value="<?php echo esc_attr($website); ?>" class="mj-input" placeholder="https://www.insurer.co.ke" />
                                </div>
                                <div class="mj-field">
                                    <label for="insurer_linkedin">LinkedIn Page</label>
                                    <input type="url" id="insurer_linkedin" name="insurer_linkedin" value="<?php echo esc_attr($linkedin); ?>" class="mj-input" placeholder="https://linkedin.com/company/insurer" />
                                </div>
                            </div>
                        </div>

                        <!-- ═══════════════════════════════════════════════
                             TAB 3: CLIENT REQUIREMENTS REPEATER
                             (wp_tick_insurer_requirements — exact 5 data types)
                             ═══════════════════════════════════════════════ -->
                        <div id="mj-tab-requirements" class="mj-tab-pane <?php echo $active_tab === 'requirements' ? 'active' : ''; ?>">
                            <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:12px; flex-wrap:wrap; margin-bottom:14px;">
                                <div>
                                    <h3 style="margin:0 0 4px; font-size:16px; color:#0f172a;">Dynamic Client Requirements (<code>wp_tick_insurer_requirements</code>)</h3>
                                    <p class="mj-help" style="margin:0;">
                                        Configure extra insurer-specific fields collected at checkout. Supports 5 data types:
                                        <code>text</code>, <code>long_text</code>, <code>number</code>, <code>address</code> (structured JSON: <code>street/city/postal_code/country</code>), and <code>file_upload</code> (private GCS).
                                    </p>
                                </div>
                                <?php if ($req_endpoint_url) : ?>
                                    <a href="<?php echo esc_url($req_endpoint_url); ?>" target="_blank" rel="noopener noreferrer" class="mj-endpoint-pill">
                                        GET /tick/v1/insurers/<?php echo intval($insurer_id); ?>/requirements ↗
                                    </a>
                                <?php endif; ?>
                            </div>

                            <input type="hidden" name="insurer_requirements_present" value="1" />
                            <div style="overflow-x:auto; border:1px solid #e2e8f0; border-radius:10px;">
                                <table class="mj-ins-table" id="mj-requirements-table">
                                    <thead>
                                        <tr>
                                            <th>Order</th>
                                            <th>Label &amp; Field Key</th>
                                            <th>Data Type</th>
                                            <th>Conditional Plan Scope</th>
                                            <th>Config JSON</th>
                                            <th style="text-align:center;">Flags</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($requirements as $idx => $req) echo $render_req_row($idx, $req); ?>
                                    </tbody>
                                </table>
                            </div>

                            <div style="margin-top:12px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                                <button type="button" class="mj-btn mj-btn-primary mj-btn-sm" id="mj-req-add">+ Add Requirement Field</button>
                                <span class="mj-help" style="margin:0;">Changes are persisted to <code>wp_tick_insurer_requirements</code> when you click <strong>Save Changes</strong>.</span>
                            </div>

                            <script type="text/template" id="mj-req-row-template"><?php echo $render_req_row('__i__', []); ?></script>
                        </div>

                        <!-- ═══════════════════════════════════════════════
                             TAB 4: FILTERED PLANS & RATE CARDS + AGE BANDS
                             ═══════════════════════════════════════════════ -->
                        <div id="mj-tab-plans" class="mj-tab-pane <?php echo $active_tab === 'plans' ? 'active' : ''; ?>">
                            <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:14px;">
                                <div>
                                    <h3 style="margin:0 0 4px; font-size:16px; color:#0f172a;">Filtered Plans &amp; Rate Cards</h3>
                                    <p class="mj-help" style="margin:0;">Inspect day-bracket rate cards, commission tiers, and insurer-wide age band rules.</p>
                                </div>
                                <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                                    <?php if ($pricing_endpoint_url) : ?>
                                        <a href="<?php echo esc_url($pricing_endpoint_url); ?>" target="_blank" rel="noopener noreferrer" class="mj-endpoint-pill">
                                            GET /tick/v1/insurers/<?php echo intval($insurer_id); ?>/pricing-rules ↗
                                        </a>
                                    <?php endif; ?>
                                    <a href="<?php echo esc_url(admin_url('post-new.php?post_type=policy')); ?>" class="mj-btn mj-btn-primary mj-btn-sm">+ Add New Plan</a>
                                </div>
                            </div>

                            <?php if (!$is_edit) : ?>
                                <p class="mj-help">Save this insurer profile first to view linked plans and rate cards.</p>
                            <?php elseif (empty($linked_plans)) : ?>
                                <div class="mj-callout-blue" style="background:#f8fafc; border-color:#e2e8f0; color:#475569;">
                                    No travel plans are linked to this insurer yet. Edit any plan under <strong>Catalog → Policies</strong> and assign this insurer.
                                </div>
                            <?php else : ?>
                                <!-- Interactive Plan Filter Bar -->
                                <div class="mj-plan-filter-bar">
                                    <input type="search" id="mj-plan-search" class="mj-input-sm" placeholder="Filter by plan name…" style="flex:1; min-width:180px;">
                                    <select id="mj-plan-status-filter" class="mj-input-xs" style="width:auto;">
                                        <option value="">All Statuses</option>
                                        <option value="publish">Published</option>
                                        <option value="draft">Draft</option>
                                    </select>
                                    <select id="mj-plan-region-filter" class="mj-input-xs" style="width:auto;">
                                        <option value="">All Regions</option>
                                        <?php foreach ($regions as $r) : ?>
                                            <option value="<?php echo esc_attr(strtolower($r->name)); ?>"><?php echo esc_html($r->name); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <select id="mj-plan-type-filter" class="mj-input-xs" style="width:auto;">
                                        <option value="">All Types</option>
                                        <?php foreach ($policy_types as $pt) : ?>
                                            <option value="<?php echo esc_attr(strtolower($pt->name)); ?>"><?php echo esc_html($pt->name); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <span id="mj-plan-match-count" style="font-size:12px; font-weight:700; color:#4f46e5;">
                                        Showing <?php echo count($linked_plans); ?> of <?php echo count($linked_plans); ?>
                                    </span>
                                </div>

                                <div style="overflow-x:auto; border:1px solid #e2e8f0; border-radius:10px; margin-bottom:24px;">
                                    <table class="mj-ins-table" id="mj-plans-rate-table">
                                        <thead>
                                            <tr>
                                                <th>Plan</th>
                                                <th>Status</th>
                                                <th>Region / Type</th>
                                                <th>Rate Card (Day Brackets)</th>
                                                <th>Commissions</th>
                                                <th style="text-align:right;">Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($linked_plans as $plan) :
                                                $p_regions = wp_get_post_terms($plan->ID, 'policy_region', ['fields' => 'names']);
                                                $p_types   = wp_get_post_terms($plan->ID, 'policy_type', ['fields' => 'names']);
                                                $r_names   = is_wp_error($p_regions) ? [] : $p_regions;
                                                $t_names   = is_wp_error($p_types) ? [] : $p_types;
                                                $currency  = strtoupper((string) get_post_meta($plan->ID, '_policy_currency', true)) ?: 'KES';
                                                $brackets  = get_post_meta($plan->ID, '_policy_day_premiums', true);
                                                $fmt_comm = function ($tk, $vk, $lk) use ($plan) {
                                                    $t = get_post_meta($plan->ID, $tk, true) ?: 'percent';
                                                    $v = get_post_meta($plan->ID, $vk, true);
                                                    if ($v === '') $v = get_post_meta($plan->ID, $lk, true);
                                                    if ($v === '' || $v === false) return '—';
                                                    return $t === 'fixed' ? 'KES ' . number_format(floatval($v), 0) : rtrim(rtrim(number_format(floatval($v), 2), '0'), '.') . '%';
                                                };
                                            ?>
                                                <tr
                                                    class="mj-plan-row"
                                                    data-title="<?php echo esc_attr(strtolower(get_the_title($plan))); ?>"
                                                    data-status="<?php echo esc_attr($plan->post_status); ?>"
                                                    data-regions="<?php echo esc_attr(strtolower(implode('|', $r_names))); ?>"
                                                    data-types="<?php echo esc_attr(strtolower(implode('|', $t_names))); ?>"
                                                >
                                                    <td>
                                                        <strong><?php echo esc_html(get_the_title($plan)); ?></strong>
                                                        <div class="mj-ins-meta">Plan #<?php echo intval($plan->ID); ?> · <?php echo esc_html($currency); ?></div>
                                                    </td>
                                                    <td>
                                                        <span class="mj-badge <?php echo $plan->post_status === 'publish' ? 'mj-badge-green' : 'mj-badge-gray'; ?>">
                                                            <?php echo esc_html(ucfirst($plan->post_status)); ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <div><?php echo esc_html(!empty($r_names) ? implode(', ', $r_names) : '—'); ?></div>
                                                        <div class="mj-ins-meta"><?php echo esc_html(!empty($t_names) ? implode(', ', $t_names) : '—'); ?></div>
                                                    </td>
                                                    <td>
                                                        <?php if (is_array($brackets) && !empty($brackets)) : ?>
                                                            <div style="display:flex; flex-wrap:wrap; gap:4px; max-width:340px;">
                                                                <?php foreach ($brackets as $b) :
                                                                    if (!is_array($b)) continue;
                                                                    $from = intval($b['from'] ?? 0);
                                                                    $to   = intval($b['to'] ?? 0);
                                                                    $prem = floatval($b['premium'] ?? 0);
                                                                ?>
                                                                    <span class="mj-rate-chip"><?php echo $from; ?>&ndash;<?php echo $to; ?>d: <strong><?php echo esc_html($currency . ' ' . number_format($prem, 0)); ?></strong></span>
                                                                <?php endforeach; ?>
                                                            </div>
                                                        <?php else : ?>
                                                            <span style="color:#94a3b8; font-size:12px;">No brackets set</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td style="font-size:12px;">
                                                        <div>Agg: <strong><?php echo esc_html($fmt_comm('_policy_aggregator_comm_type', '_policy_aggregator_comm_value', '_policy_aggregator_comm_pct')); ?></strong></div>
                                                        <div>Agency: <strong><?php echo esc_html($fmt_comm('_policy_agency_comm_type', '_policy_agency_comm_value', '_policy_agency_comm_pct')); ?></strong></div>
                                                    </td>
                                                    <td style="text-align:right;">
                                                        <a href="<?php echo esc_url(get_edit_post_link($plan->ID)); ?>" class="mj-btn mj-btn-secondary mj-btn-sm">Edit Plan</a>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>

                            <hr class="mj-divider">

                            <!-- Age Bands Pricing Rules Repeater -->
                            <h3 style="margin:0 0 6px; font-size:15px; color:#0f172a;">Age Bands Pricing Rules</h3>
                            <?php if (!class_exists('Maljani_Age_Bands')) : ?>
                                <p class="mj-help">Age bands module not loaded.</p>
                            <?php else : ?>
                                <p class="mj-help" style="margin-top:0; margin-bottom:12px;">
                                    Applies across every plan from this insurer and exposed via <code>GET /wp-json/tick/v1/insurers/{id}/pricing-rules</code>.
                                </p>
                                <input type="hidden" name="insurer_age_bands_present" value="1" />
                                <div style="overflow-x:auto; border:1px solid #e2e8f0; border-radius:10px;">
                                    <table class="mj-ins-table" id="mj-age-bands-table">
                                        <thead>
                                            <tr>
                                                <th>Age (from &ndash; to)</th>
                                                <th>Price Modifier</th>
                                                <th>Applies To</th>
                                                <th>Regions</th>
                                                <th style="text-align:center;">Covered</th>
                                                <th style="text-align:center;">Active</th>
                                                <th></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($age_bands as $i => $band) echo $render_band_row($i, $band); ?>
                                        </tbody>
                                    </table>
                                </div>
                                <div style="margin-top:10px;">
                                    <button type="button" class="mj-btn mj-btn-secondary mj-btn-sm" id="mj-age-band-add">+ Add Age Band</button>
                                </div>
                                <script type="text/template" id="mj-age-band-template"><?php echo $render_band_row('__i__', []); ?></script>
                            <?php endif; ?>
                        </div>

                        <!-- ═══════════════════════════════════════════════
                             TAB 5: SETTLEMENTS & COMMISSIONS
                             ═══════════════════════════════════════════════ -->
                        <div id="mj-tab-settlements" class="mj-tab-pane <?php echo $active_tab === 'settlements' ? 'active' : ''; ?>">
                            <?php if ($is_edit) : ?>
                                <div class="mj-ins-stats" style="margin-bottom:20px;">
                                    <div class="mj-ins-stat">
                                        <div class="mj-ins-stat-icon" style="background:#dbeafe">🧾</div>
                                        <div><div class="mj-ins-stat-val"><?php echo intval($settlement_stats['confirmed_count']); ?></div><div class="mj-ins-stat-lbl">Confirmed Sales</div></div>
                                    </div>
                                    <div class="mj-ins-stat">
                                        <div class="mj-ins-stat-icon" style="background:#ede9fe">💵</div>
                                        <div><div class="mj-ins-stat-val">KES <?php echo number_format($settlement_stats['total_gross'], 0); ?></div><div class="mj-ins-stat-lbl">Gross Collected</div></div>
                                    </div>
                                    <div class="mj-ins-stat">
                                        <div class="mj-ins-stat-icon" style="background:#fef3c7">⏳</div>
                                        <div><div class="mj-ins-stat-val">KES <?php echo number_format($settlement_stats['due_net'], 0); ?></div><div class="mj-ins-stat-lbl">Net Due to Insurer</div></div>
                                    </div>
                                    <div class="mj-ins-stat">
                                        <div class="mj-ins-stat-icon" style="background:#d1fae5">✅</div>
                                        <div><div class="mj-ins-stat-val">KES <?php echo number_format($settlement_stats['paid_net'], 0); ?></div><div class="mj-ins-stat-lbl">Net Settled</div></div>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <h3 style="margin:0 0 14px; font-size:15px; color:#0f172a;">Commission &amp; Remittance Terms</h3>
                            <div class="mj-grid-3">
                                <div class="mj-field">
                                    <label for="insurer_net_remittance_pct">Net Remittance % (to Insurer)</label>
                                    <input type="number" id="insurer_net_remittance_pct" name="insurer_net_remittance_pct" value="<?php echo esc_attr($net_remittance_pct); ?>" class="mj-input" placeholder="e.g. 85.00" min="0" max="100" step="0.01" />
                                    <p class="mj-help" id="mj-remit-implied">Percentage of gross premium remitted net to the underwriter.</p>
                                </div>

                                <div class="mj-field">
                                    <label for="insurer_default_commission_pct">Default Aggregator Commission %</label>
                                    <input type="number" id="insurer_default_commission_pct" name="insurer_default_commission_pct" value="<?php echo esc_attr($default_comm_pct); ?>" class="mj-input" placeholder="e.g. 15.00" min="0" max="100" step="0.01" />
                                    <p class="mj-help">Baseline TIC-Kenya commission (can be overridden per plan).</p>
                                </div>

                                <div class="mj-field">
                                    <label for="insurer_usd_to_ksh_rate">USD to KSH Exchange Rate</label>
                                    <input type="number" id="insurer_usd_to_ksh_rate" name="insurer_usd_to_ksh_rate" value="<?php echo esc_attr($usd_to_ksh_rate); ?>" class="mj-input" placeholder="e.g. 129.50" min="0" step="0.0001" />
                                    <p class="mj-help">Converts USD-priced plans to KSH at quote &amp; checkout.</p>
                                </div>
                            </div>

                            <div class="mj-grid-2">
                                <div class="mj-field">
                                    <label for="insurer_credit_cycle">Credit / Remittance Cycle</label>
                                    <select id="insurer_credit_cycle" name="insurer_credit_cycle" class="mj-input">
                                        <option value="instant" <?php selected($credit_cycle, 'instant'); ?>>Pre-Paid / Per-Policy Instant Settlement</option>
                                        <option value="weekly" <?php selected($credit_cycle, 'weekly'); ?>>Weekly Bordereau Settlement</option>
                                        <option value="biweekly" <?php selected($credit_cycle, 'biweekly'); ?>>Bi-Weekly (Every 14 Days)</option>
                                        <option value="monthly_15" <?php selected($credit_cycle, 'monthly_15'); ?>>Monthly (Net 15 Days)</option>
                                        <option value="monthly_30" <?php selected($credit_cycle, 'monthly_30'); ?>>Monthly (Net 30 Days)</option>
                                        <option value="net_45" <?php selected($credit_cycle, 'net_45'); ?>>Credit Facility (Net 45 Days)</option>
                                        <option value="net_60" <?php selected($credit_cycle, 'net_60'); ?>>Credit Facility (Net 60 Days)</option>
                                        <option value="custom" <?php selected($credit_cycle, 'custom'); ?>>Custom Schedule</option>
                                    </select>
                                </div>

                                <div class="mj-field">
                                    <label for="insurer_credit_cycle_notes">Credit Cycle / Bordereau Schedule Notes</label>
                                    <input type="text" id="insurer_credit_cycle_notes" name="insurer_credit_cycle_notes" value="<?php echo esc_attr($credit_cycle_notes); ?>" class="mj-input" placeholder="e.g. Submit monthly bordereau by 5th; settle by 15th" />
                                </div>
                            </div>

                            <hr class="mj-divider">

                            <h3 style="margin:0 0 14px; font-size:15px; color:#0f172a;">Payout Method &amp; Remittance Account Details</h3>
                            <div class="mj-grid-2">
                                <div class="mj-field">
                                    <label for="insurer_payout_method">Primary Payout Method</label>
                                    <select id="insurer_payout_method" name="insurer_payout_method" class="mj-input">
                                        <option value="bank_transfer" <?php selected($payout_method, 'bank_transfer'); ?>>Bank Transfer (EFT / RTGS / PesaLink)</option>
                                        <option value="mpesa_paybill" <?php selected($payout_method, 'mpesa_paybill'); ?>>M-Pesa Paybill</option>
                                        <option value="mpesa_till" <?php selected($payout_method, 'mpesa_till'); ?>>M-Pesa Buy Goods Till</option>
                                        <option value="pesapal" <?php selected($payout_method, 'pesapal'); ?>>PesaPal Merchant Settlement</option>
                                        <option value="cheque" <?php selected($payout_method, 'cheque'); ?>>Banker's Cheque</option>
                                    </select>
                                </div>

                                <div class="mj-field">
                                    <label for="insurer_payout_bank_name">Bank Name / Payment Provider</label>
                                    <input type="text" id="insurer_payout_bank_name" name="insurer_payout_bank_name" value="<?php echo esc_attr($payout_bank_name); ?>" class="mj-input" placeholder="e.g. NCBA Bank Kenya, KCB, Safaricom M-Pesa" />
                                </div>
                            </div>

                            <div class="mj-grid-3">
                                <div class="mj-field">
                                    <label for="insurer_payout_account_name">Account / Beneficiary Name</label>
                                    <input type="text" id="insurer_payout_account_name" name="insurer_payout_account_name" value="<?php echo esc_attr($payout_account_name); ?>" class="mj-input" placeholder="e.g. GA Insurance Limited" />
                                </div>

                                <div class="mj-field">
                                    <label for="insurer_payout_account_number">Account / Paybill / Till Number</label>
                                    <input type="text" id="insurer_payout_account_number" name="insurer_payout_account_number" value="<?php echo esc_attr($payout_account_number); ?>" class="mj-input" placeholder="e.g. 010000123456 or Paybill 522522" />
                                </div>

                                <div class="mj-field">
                                    <label for="insurer_payout_branch_or_paybill_acc">Branch / SWIFT / Paybill Account Ref</label>
                                    <input type="text" id="insurer_payout_branch_or_paybill_acc" name="insurer_payout_branch_or_paybill_acc" value="<?php echo esc_attr($payout_branch); ?>" class="mj-input" placeholder="e.g. Upper Hill Branch / CBAFKENX / Policy Ref" />
                                </div>
                            </div>

                            <div class="mj-grid-2">
                                <div class="mj-field">
                                    <label for="insurer_payout_details">Remittance Instructions &amp; POP Email</label>
                                    <textarea id="insurer_payout_details" name="insurer_payout_details" rows="3" class="mj-input" placeholder="e.g. Email proof of payment and bordereau to finance@insurer.co.ke citing TIC-Kenya agency code."><?php echo esc_textarea($payout_details); ?></textarea>
                                </div>

                                <div class="mj-field">
                                    <label for="insurer_pesapal_id">PesaPal Merchant ID (Reserved)</label>
                                    <input type="text" id="insurer_pesapal_id" name="insurer_pesapal_id" value="<?php echo esc_attr($pesapal_id); ?>" class="mj-input" placeholder="Optional merchant reference" />
                                    <p class="mj-help">Current PesaPal checkout collects into TIC-Kenya's configured merchant account.</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Form Footer -->
                    <div class="mj-ins-form-footer">
                        <a href="<?php echo esc_url(self::list_url()); ?>" class="mj-btn mj-btn-secondary">Cancel</a>
                        <button type="submit" class="mj-btn mj-btn-primary">💾 <?php echo $is_edit ? 'Save Insurer Profile' : 'Create Insurer Profile'; ?></button>
                    </div>
                </div>
            </form>
        </div>

        <script>
        (function($){
            'use strict';

            var REQ_TEMPLATES = {
                text: JSON.stringify({ placeholder: '', max_length: 255, pattern: '' }, null, 2),
                long_text: JSON.stringify({ placeholder: '', rows: 4, max_length: 2000 }, null, 2),
                number: JSON.stringify({ placeholder: '', min: null, max: null, step: 'any', unit: '' }, null, 2),
                address: JSON.stringify({ schema: ['street', 'city', 'postal_code', 'country'], required_subfields: ['street', 'city', 'country'], default_country: 'Kenya' }, null, 2),
                file_upload: JSON.stringify({ storage: 'private_gcs', allowed_mime_types: ['application/pdf', 'image/jpeg', 'image/png'], max_size_mb: 10, gcs_prefix: 'insurer-requirements/' }, null, 2)
            };

            var REQ_HINTS = {
                text: 'Single-line string input.',
                long_text: 'Multi-line textarea input.',
                number: 'Numeric input (min/max/step).',
                address: 'Structured JSON: { street, city, postal_code, country }.',
                file_upload: 'Stored in Private GCS bucket.'
            };

            $(function(){
                // Tab switching
                $('.mj-ins-tab').on('click', function(){
                    var tab = $(this).data('tab');
                    $('.mj-ins-tab').removeClass('active');
                    $(this).addClass('active');
                    $('.mj-tab-pane').removeClass('active');
                    $('#mj-tab-' + tab).addClass('active');
                    $('#mj_active_tab').val(tab);
                });

                // Live word count for profile description
                function updateWordCount() {
                    var txt = ($('#insurer_profile').val() || '').trim();
                    var count = txt ? txt.split(/\s+/).length : 0;
                    $('#mj-word-count').text(count).css('color', count > 150 ? '#dc2626' : '#475569');
                }
                $('#insurer_profile').on('input', updateWordCount);
                updateWordCount();

                // Live implied commission hint for Net Remittance %
                function updateRemitHint() {
                    var val = parseFloat($('#insurer_net_remittance_pct').val());
                    if (!isNaN(val) && val >= 0 && val <= 100) {
                        var comm = Math.max(0, (100 - val)).toFixed(2).replace(/\.00$/, '');
                        $('#mj-remit-implied').html('Insurer receives <strong>' + val + '%</strong> net · Implied gross margin: <strong>' + comm + '%</strong>.');
                    } else {
                        $('#mj-remit-implied').text('Percentage of gross premium remitted net to the underwriter.');
                    }
                }
                $('#insurer_net_remittance_pct').on('input', updateRemitHint);
                updateRemitHint();

                // Media uploaders
                $('#upload_insurer_logo').on('click', function(e){
                    e.preventDefault();
                    var frame = wp.media({ title: 'Select Insurer Logo', button: { text: 'Use this logo' }, library: { type: 'image' }, multiple: false });
                    frame.on('select', function(){
                        var att = frame.state().get('selection').first().toJSON();
                        $('#insurer_logo_id').val(att.id);
                        $('#insurer_logo').val('');
                        $('#insurer_logo_preview_container').html('<img src="' + att.url + '" id="insurer_logo_preview" alt="Logo">');
                        $('#remove_insurer_logo').show();
                    });
                    frame.open();
                });
                $('#remove_insurer_logo').on('click', function(e){
                    e.preventDefault();
                    $('#insurer_logo_id').val('');
                    $('#insurer_logo').val('');
                    $('#insurer_logo_preview_container').html('<span style="font-size:34px;color:#94a3b8;">🏦</span>');
                    $(this).hide();
                });

                $('#upload_insurer_feature_img').on('click', function(e){
                    e.preventDefault();
                    var frame = wp.media({ title: 'Select Feature Image', button: { text: 'Use this image' }, library: { type: 'image' }, multiple: false });
                    frame.on('select', function(){
                        var att = frame.state().get('selection').first().toJSON();
                        $('#insurer_feature_img').val(att.id);
                        $('#insurer_feature_img_preview_container').html('<img src="' + att.url + '" id="insurer_feature_img_preview" alt="Feature">');
                        $('#remove_insurer_feature_img').show();
                    });
                    frame.open();
                });
                $('#remove_insurer_feature_img').on('click', function(e){
                    e.preventDefault();
                    $('#insurer_feature_img').val('');
                    $('#insurer_feature_img_preview_container').html('<span style="font-size:34px;color:#94a3b8;">🖼️</span>');
                    $(this).hide();
                });

                $('#upload_insurer_claim_form').on('click', function(e){
                    e.preventDefault();
                    var frame = wp.media({
                        title: 'Select Insurer Claim Form',
                        button: { text: 'Use this claim form' },
                        library: { type: ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'] },
                        multiple: false
                    });
                    frame.on('select', function(){
                        var att = frame.state().get('selection').first().toJSON();
                        $('#insurer_claim_form_attachment_id').val(att.id);
                        $('#insurer_claim_form_preview_container').html(
                            '<span class="mj-doc-icon">PDF</span><div><div style="font-weight:700;color:#1e293b;">' + att.filename + '</div>' +
                            '<div><a href="' + att.url + '" target="_blank" rel="noopener noreferrer">Preview uploaded form ↗</a></div></div>'
                        );
                        $('#remove_insurer_claim_form').show();
                    });
                    frame.open();
                });
                $('#remove_insurer_claim_form').on('click', function(e){
                    e.preventDefault();
                    $('#insurer_claim_form_attachment_id').val('');
                    $('#insurer_claim_form_preview_container').html(
                        '<span class="mj-doc-icon">PDF</span><div><div style="font-weight:700;color:#1e293b;">No claim form uploaded yet</div>' +
                        '<div style="color:#64748b;font-size:12px;">Upload the insurer\'s blank PDF, DOC, or DOCX claim form for clients.</div></div>'
                    );
                    $(this).hide();
                });

                // ── Requirements Repeater (wp_tick_insurer_requirements) ──
                function refreshReqRow($row) {
                    var type = $row.find('.mj-req-type').val() || 'text';
                    $row.find('.mj-req-type-hint').text(REQ_HINTS[type] || '');
                    validateReqJson($row);
                }
                function validateReqJson($row) {
                    var raw = ($row.find('.mj-req-config').val() || '').trim();
                    var $st = $row.find('.mj-json-status');
                    if (!raw) { $st.text('Default JSON').css('color', '#64748b'); return; }
                    try {
                        JSON.parse(raw);
                        $st.text('✓ Valid JSON').css('color', '#059669');
                    } catch (err) {
                        $st.text('✕ Invalid JSON').css('color', '#dc2626');
                    }
                }
                $('#mj-requirements-table tbody tr').each(function(){ refreshReqRow($(this)); });

                var nextReq = <?php echo (int) count($requirements); ?>;
                $('#mj-req-add').on('click', function(){
                    var tpl = $('#mj-req-row-template').html();
                    if (!tpl) return;
                    var $row = $(tpl.replace(/__i__/g, String(nextReq++)));
                    var nextOrder = ($('#mj-requirements-table tbody tr').length + 1) * 10;
                    $row.find('input[name$="[sort_order]"]').val(nextOrder);
                    $('#mj-requirements-table tbody').append($row);
                    refreshReqRow($row);
                });

                $('#mj-requirements-table')
                    .on('click', '.mj-req-remove', function(){ $(this).closest('tr').remove(); })
                    .on('change', '.mj-req-type', function(){
                        var $row = $(this).closest('tr');
                        var type = $(this).val();
                        $row.find('.mj-req-config').val(REQ_TEMPLATES[type] || '{}');
                        refreshReqRow($row);
                    })
                    .on('click', '.mj-req-reset-json', function(e){
                        e.preventDefault();
                        var $row = $(this).closest('tr');
                        var type = $row.find('.mj-req-type').val();
                        $row.find('.mj-req-config').val(REQ_TEMPLATES[type] || '{}');
                        validateReqJson($row);
                    })
                    .on('input', '.mj-req-config', function(){ validateReqJson($(this).closest('tr')); })
                    .on('blur', '.mj-req-label', function(){
                        var $row = $(this).closest('tr');
                        var $key = $row.find('.mj-req-key');
                        if (!$key.val().trim()) {
                            var slug = $(this).val().toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
                            $key.val(slug);
                        }
                    });

                // ── Tab 4: Live Plans & Rate Cards Filtering ──
                function filterPlans() {
                    var q = ($('#mj-plan-search').val() || '').toLowerCase().trim();
                    var st = $('#mj-plan-status-filter').val() || '';
                    var reg = $('#mj-plan-region-filter').val() || '';
                    var typ = $('#mj-plan-type-filter').val() || '';
                    var total = 0, shown = 0;

                    $('#mj-plans-rate-table tbody tr.mj-plan-row').each(function(){
                        total++;
                        var $r = $(this);
                        var matchQ = !q || ($r.data('title') || '').indexOf(q) !== -1;
                        var matchSt = !st || $r.data('status') === st;
                        var matchReg = !reg || String($r.data('regions') || '').split('|').indexOf(reg) !== -1;
                        var matchTyp = !typ || String($r.data('types') || '').split('|').indexOf(typ) !== -1;
                        var ok = matchQ && matchSt && matchReg && matchTyp;
                        $r.toggle(ok);
                        if (ok) shown++;
                    });
                    $('#mj-plan-match-count').text('Showing ' + shown + ' of ' + total);
                }
                $('#mj-plan-search').on('input', filterPlans);
                $('#mj-plan-status-filter, #mj-plan-region-filter, #mj-plan-type-filter').on('change', filterPlans);

                // ── Tab 4: Age Bands Dynamic Rows ──
                var nextBand = <?php echo (int) count($age_bands); ?>;
                $('#mj-age-band-add').on('click', function(){
                    var tpl = $('#mj-age-band-template').html();
                    if (!tpl) return;
                    $('#mj-age-bands-table tbody').append(tpl.replace(/__i__/g, String(nextBand++)));
                });
                $('#mj-age-bands-table').on('click', '.mj-age-band-remove', function(){
                    $(this).closest('tr').remove();
                });
            });
        })(jQuery);
        </script>
        <?php
    }

    private static function print_styles() {
        ?>
        <style>
            .mj-ins-wrap { font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; max-width: 1320px; margin-top: 16px; }
            .mj-ins-header { display:flex; justify-content:space-between; align-items:center; gap:16px; flex-wrap:wrap; margin-bottom:20px; }
            .mj-ins-title { font-size:24px; font-weight:800; color:#0f172a; margin:0; line-height:1.2; }
            .mj-ins-subtitle { color:#64748b; font-size:13px; margin:4px 0 0; }
            .mj-ins-meta { color:#64748b; font-size:12px; margin-top:2px; }

            .mj-ins-stats { display:grid; grid-template-columns:repeat(4, 1fr); gap:14px; margin-bottom:18px; }
            @media (max-width: 960px) { .mj-ins-stats { grid-template-columns:repeat(2, 1fr); } }
            .mj-ins-stat { background:#fff; border:1px solid #e2e8f0; border-radius:12px; padding:16px 18px; display:flex; align-items:center; gap:14px; box-shadow:0 1px 3px rgba(0,0,0,.04); }
            .mj-ins-stat-icon { width:44px; height:44px; border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:20px; flex-shrink:0; }
            .mj-ins-stat-val { font-size:22px; font-weight:800; color:#0f172a; line-height:1.1; }
            .mj-ins-stat-lbl { font-size:12px; color:#64748b; margin-top:2px; }

            .mj-ins-toolbar { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:14px; }
            .mj-ins-pills { display:flex; gap:6px; flex-wrap:wrap; }
            .mj-pill { padding:6px 12px; border-radius:999px; font-size:12px; font-weight:600; color:#475569; background:#fff; border:1px solid #e2e8f0; text-decoration:none; }
            .mj-pill:hover { border-color:#4f46e5; color:#4f46e5; }
            .mj-pill.active { background:#4f46e5; color:#fff; border-color:#4f46e5; }
            .mj-ins-search { display:flex; gap:6px; align-items:center; }

            .mj-ins-card { background:#fff; border:1px solid #e2e8f0; border-radius:14px; box-shadow:0 2px 6px rgba(15,23,42,.04); }
            .mj-ins-table { width:100%; border-collapse:collapse; }
            .mj-ins-table th { background:#f8fafc; text-align:left; font-size:11px; font-weight:700; color:#64748b; text-transform:uppercase; letter-spacing:.06em; padding:11px 14px; border-bottom:1px solid #e2e8f0; }
            .mj-ins-table td { padding:12px 14px; border-bottom:1px solid #f1f5f9; font-size:13px; vertical-align:top; color:#1e293b; }
            .mj-ins-table tr:last-child td { border-bottom:none; }
            .mj-ins-table tbody tr:hover td { background:#fafbff; }

            .mj-ins-thumb { width:44px; height:44px; border-radius:10px; background:#f8fafc; border:1px solid #e2e8f0; display:flex; align-items:center; justify-content:center; overflow:hidden; flex-shrink:0; font-size:20px; }
            .mj-ins-thumb img { width:100%; height:100%; object-fit:contain; padding:4px; box-sizing:border-box; }
            .mj-ins-name { font-weight:700; font-size:14px; color:#0f172a; text-decoration:none; }
            .mj-ins-name:hover { color:#4f46e5; }

            .mj-badge { display:inline-block; padding:3px 9px; border-radius:999px; font-size:11px; font-weight:700; }
            .mj-badge-green { background:#d1fae5; color:#065f46; }
            .mj-badge-blue  { background:#dbeafe; color:#1e40af; }
            .mj-badge-amber { background:#fef3c7; color:#92400e; }
            .mj-badge-red   { background:#fee2e2; color:#991b1b; }
            .mj-badge-gray  { background:#f1f5f9; color:#475569; }

            .mj-endpoint-pill { display:inline-flex; align-items:center; padding:5px 11px; border-radius:8px; background:#eef2ff; border:1px solid #c7d2fe; color:#3730a3; font-family:monospace; font-size:11px; font-weight:700; text-decoration:none; }
            .mj-endpoint-pill:hover { background:#e0e7ff; color:#1e1b4b; }

            .mj-rate-chip { display:inline-block; padding:2px 7px; border-radius:6px; background:#f1f5f9; border:1px solid #e2e8f0; font-size:11px; color:#334155; white-space:nowrap; }
            .mj-plan-filter-bar { display:flex; gap:10px; align-items:center; flex-wrap:wrap; padding:12px 14px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; margin-bottom:14px; }

            .mj-btn { display:inline-flex; align-items:center; gap:6px; padding:9px 16px; border-radius:8px; font-size:13px; font-weight:700; cursor:pointer; border:1px solid transparent; text-decoration:none; transition:all .15s; line-height:1.2; }
            .mj-btn-sm { padding:5px 11px; font-size:12px; }
            .mj-btn-primary { background:#4f46e5; color:#fff; }
            .mj-btn-primary:hover { background:#4338ca; color:#fff; }
            .mj-btn-secondary { background:#f1f5f9; color:#334155; border-color:#e2e8f0; }
            .mj-btn-secondary:hover { background:#e2e8f0; color:#0f172a; }
            .mj-btn-ghost { background:transparent; color:#64748b; }
            .mj-btn-danger { background:#fee2e2; color:#b91c1c; border-color:#fecaca; }
            .mj-btn-danger:hover { background:#fecaca; color:#7f1d1d; }

            .mj-ins-form-bar { display:flex; justify-content:space-between; align-items:center; gap:14px; flex-wrap:wrap; background:#fff; border:1px solid #e2e8f0; border-radius:14px; padding:14px 20px; margin-bottom:16px; box-shadow:0 2px 6px rgba(15,23,42,.04); }
            .mj-select-status { height:36px; border:1px solid #cbd5e1; border-radius:8px; padding:0 12px; font-weight:700; font-size:13px; color:#0f172a; background:#f8fafc; }

            .mj-ins-tabs { display:flex; flex-wrap:wrap; background:#f8fafc; border-bottom:1px solid #e2e8f0; padding:0 12px; gap:4px; }
            .mj-ins-tab { background:transparent; border:none; border-bottom:3px solid transparent; padding:14px 16px; font-size:13px; font-weight:700; color:#64748b; cursor:pointer; transition:all .15s; }
            .mj-ins-tab:hover { color:#4f46e5; }
            .mj-ins-tab.active { color:#4f46e5; border-bottom-color:#4f46e5; background:#fff; }
            .mj-ins-tab-body { padding:24px; }
            .mj-tab-pane { display:none; }
            .mj-tab-pane.active { display:block; }

            .mj-grid-2 { display:grid; grid-template-columns:repeat(2, minmax(0, 1fr)); gap:20px; }
            .mj-grid-3 { display:grid; grid-template-columns:repeat(3, minmax(0, 1fr)); gap:18px; }
            @media (max-width: 960px) { .mj-grid-2, .mj-grid-3 { grid-template-columns:1fr; } }

            .mj-field { margin-bottom:16px; }
            .mj-field label { display:block; font-weight:700; font-size:13px; color:#1e293b; margin-bottom:6px; }
            .mj-input { width:100%; padding:9px 12px; border:1px solid #cbd5e1; border-radius:8px; font-size:13px; color:#0f172a; background:#fff; box-sizing:border-box; }
            .mj-input:focus, .mj-input-xs:focus { border-color:#4f46e5; outline:none; box-shadow:0 0 0 3px rgba(79,70,229,.12); }
            .mj-input-sm { padding:6px 12px; border:1px solid #cbd5e1; border-radius:8px; font-size:13px; width:210px; }
            .mj-input-xs { width:100%; padding:6px 8px; border:1px solid #cbd5e1; border-radius:6px; font-size:12px; color:#0f172a; background:#fff; box-sizing:border-box; }
            .mj-help { font-size:12px; color:#64748b; margin:5px 0 0; line-height:1.5; }
            .mj-divider { border:none; border-top:1px solid #e2e8f0; margin:22px 0; }

            .mj-media-row { display:flex; align-items:flex-start; gap:16px; }
            .mj-media-box { width:104px; height:104px; border-radius:12px; background:#f8fafc; border:2px dashed #cbd5e1; display:flex; align-items:center; justify-content:center; overflow:hidden; flex-shrink:0; }
            .mj-media-box.wide { width:150px; height:104px; }
            .mj-media-box img { width:100%; height:100%; object-fit:contain; padding:6px; box-sizing:border-box; }

            .mj-doc-box { display:flex; align-items:center; gap:14px; padding:14px 16px; background:#f8fafc; border:1px dashed #cbd5e1; border-radius:12px; margin-bottom:12px; max-width:540px; }
            .mj-doc-icon { width:42px; height:42px; border-radius:10px; background:#dbeafe; color:#1d4ed8; font-weight:800; font-size:12px; display:flex; align-items:center; justify-content:center; flex-shrink:0; }

            .mj-callout-blue { background:#eff6ff; border:1px solid #bfdbfe; border-radius:10px; padding:12px 16px; margin-bottom:18px; font-size:13px; color:#1e3a8a; }
            .mj-callout-blue p { margin:4px 0 0; line-height:1.5; }

            .mj-ins-form-footer { display:flex; justify-content:space-between; align-items:center; padding:16px 24px; background:#f8fafc; border-top:1px solid #e2e8f0; }
        </style>
        <?php
    }
}

Maljani_Insurers_Admin::init();
