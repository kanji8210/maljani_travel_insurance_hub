<?php
// insurer profile as CPT
class Insurer_Profile_CPT {
    public function register_Insurer(){
        $labels = array(
            'name'               => 'Insurer Profiles',
            'singular_name'      => 'Insurer Profile',
            'menu_name'          => 'Insurer Profiles',
            'name_admin_bar'     => 'Insurer Profile',
            'add_new'            => 'Add New',
            'add_new_item'       => 'Add New Insurer Profile',
            'new_item'           => 'New Insurer Profile',
            'edit_item'          => 'Edit Insurer Profile',
            'view_item'          => 'View Insurer Profile',
            'all_items'          => 'All Insurer Profiles',
            'search_items'       => 'Search Insurer Profiles',
            'not_found'          => 'No insurer profiles found.',
            'not_found_in_trash' => 'No insurer profiles found in Trash.'
        );
        $args = array(
            'labels'              => $labels,
            'public'              => true,
            'has_archive'         => true,
            'rewrite'             => array('slug' => 'insurer-profile'),
            'supports'            => array('title', 'editor', 'thumbnail', 'custom-fields'),
            'show_in_rest'        => true,
            'show_in_menu'        => false,
            'show_in_graphql'     => true,
            'graphql_single_name' => 'Insurer',
            'graphql_plural_name' => 'Insurers',
        );
        //add wp function
        register_post_type('insurer_profile', $args);

        add_action('add_meta_boxes', array($this, 'add_meta_boxes'));
        add_action('save_post', array($this, 'save_meta_boxes'));
    }

    public function add_meta_boxes() {
        add_meta_box(
            'insurer_profile_details',
            'Insurer Details',
            array($this, 'render_meta_box'),
            'insurer_profile',
            'normal',
            'default'
        );
    }

    public function render_meta_box($post) {
        wp_nonce_field('insurer_profile_meta_box', 'insurer_profile_meta_box_nonce');

        // Récupérer les valeurs existantes
        $logo_id = get_post_meta($post->ID, '_insurer_logo_id', true);
        $logo_url_manual = get_post_meta($post->ID, '_insurer_logo', true);
        $logo_preview_url = $logo_id ? wp_get_attachment_url($logo_id) : $logo_url_manual;

        $name = get_post_meta($post->ID, '_insurer_name', true);
        $profile = get_post_meta($post->ID, '_insurer_profile', true);
        $feature_img_id = get_post_meta($post->ID, '_insurer_feature_img', true);
        $feature_img_url = $feature_img_id ? wp_get_attachment_url($feature_img_id) : '';
        $website = get_post_meta($post->ID, '_insurer_website', true);
        $data_entry_url = get_post_meta($post->ID, '_insurer_data_entry_url', true);
        $portal_username = get_post_meta($post->ID, '_insurer_portal_username', true);
        $portal_notes = get_post_meta($post->ID, '_insurer_portal_notes', true);
        $linkedin = get_post_meta($post->ID, '_insurer_linkedin', true);
        $pesapal_id = get_post_meta($post->ID, '_insurer_pesapal_merchant_id', true);
        $usd_to_ksh_rate = get_post_meta($post->ID, '_insurer_usd_to_ksh_rate', true);
        $claim_form_attachment_id = intval(get_post_meta($post->ID, '_insurer_claim_form_attachment_id', true));
        $claim_form_url = $claim_form_attachment_id ? wp_get_attachment_url($claim_form_attachment_id) : '';
        $claim_form_path = $claim_form_attachment_id ? get_attached_file($claim_form_attachment_id) : '';
        $claim_form_label = $claim_form_path ? wp_basename($claim_form_path) : '';

        ?>
        <style>
            .maljani-admin-tabs {
                display: flex;
                background: #f8fafc;
                border-bottom: 1px solid #e2e8f0;
                margin: -6px -12px 20px -12px;
            }
            .maljani-tab-link {
                padding: 14px 24px;
                cursor: pointer;
                font-weight: 600;
                color: #64748b;
                border-bottom: 2px solid transparent;
                transition: all 0.2s;
                font-size: 13px;
                text-transform: uppercase;
                letter-spacing: 0.5px;
            }
            .maljani-tab-link:hover { color: #4f46e5; background: rgba(79, 70, 229, 0.05); }
            .maljani-tab-link.active {
                color: #4f46e5;
                border-bottom-color: #4f46e5;
                background: white;
            }
            .maljani-tab-content { display: none; padding: 10px 0; }
            .maljani-tab-content.active { display: block; animation: mjFadeIn 0.3s ease; }
            
            .mj-form-group { margin-bottom: 24px; }
            .mj-form-group label { display: block; font-weight: 700; color: #1e293b; margin-bottom: 8px; font-size: 14px; }
            .mj-input { width: 100%; padding: 10px 14px; border: 1px solid #e2e8f0; border-radius: 8px; background: #fff; transition: border-color 0.2s; }
            .mj-input:focus { border-color: #4f46e5; outline: none; box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.1); }
            
            .img-preview-box { 
                width: 120px; height: 120px; background: #f1f5f9; border: 2px dashed #cbd5e1; 
                border-radius: 12px; display: flex; align-items: center; justify-content: center;
                margin-bottom: 15px; overflow: hidden;
            }
            .img-preview-box img { width: 100%; height: 100%; object-fit: cover; }
            .img-preview-box.feature-img { width: 180px; height: 120px; }
            .doc-preview-box {
                display: flex;
                align-items: center;
                gap: 12px;
                min-height: 76px;
                padding: 16px;
                margin-bottom: 15px;
                background: #f8fafc;
                border: 1px dashed #cbd5e1;
                border-radius: 12px;
            }
            .doc-preview-box .doc-icon {
                flex: 0 0 40px;
                width: 40px;
                height: 40px;
                border-radius: 10px;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                background: #dbeafe;
                color: #1d4ed8;
                font-size: 18px;
                font-weight: 700;
            }
            .doc-preview-box .doc-meta {
                display: flex;
                flex-direction: column;
                gap: 4px;
            }
            .doc-preview-box .doc-name {
                font-weight: 600;
                color: #1e293b;
                word-break: break-word;
            }
            .doc-preview-box .doc-link a {
                color: #2563eb;
                text-decoration: none;
            }
             
            .mj-btn { padding: 8px 16px; border-radius: 8px; font-weight: 600; cursor: pointer; border: none; transition: all 0.2s; font-size: 13px; }
            .mj-btn-primary { background: #4f46e5; color: white; }
            .mj-btn-primary:hover { background: #4338ca; transform: translateY(-1px); }
            .mj-btn-secondary { background: #f1f5f9; color: #475569; }
            .mj-btn-secondary:hover { background: #e2e8f0; }

            @keyframes mjFadeIn { from { opacity: 0; transform: translateY(5px); } to { opacity: 1; transform: translateY(0); } }
        </style>

        <div class="maljani-insurer-admin-wrapper">
            <div class="maljani-admin-tabs">
                <div class="maljani-tab-link active" data-tab="basic">Basic Info</div>
                <div class="maljani-tab-link" data-tab="profile">Profile & Media</div>
                <div class="maljani-tab-link" data-tab="claims">Claims</div>
                <div class="maljani-tab-link" data-tab="links">External Links</div>
                <div class="maljani-tab-link" data-tab="api" style="color:#0ea5e9">API & Payment</div>
                <div class="maljani-tab-link" data-tab="plans">Plans</div>
                <div class="maljani-tab-link" data-tab="agebands">Age Bands</div>
            </div>

            <!-- Tab: Basic -->
            <div id="tab-basic" class="maljani-tab-content active">
                <div class="mj-form-group">
                    <label for="insurer_name">Official Insurer Name</label>
                    <input type="text" id="insurer_name" name="insurer_name" value="<?php echo esc_attr($name); ?>" class="mj-input" placeholder="e.g. BlueShield Insurance" />
                </div>
                
                <div class="mj-form-group">
                    <label>Insurer Logo</label>
                    <div class="img-preview-box" id="insurer_logo_preview_container">
                        <?php if ($logo_preview_url) : ?>
                            <img src="<?php echo esc_url($logo_preview_url); ?>" id="insurer_logo_preview">
                        <?php else : ?>
                            <span style="color:#94a3b8; font-size:40px;">🏦</span>
                        <?php endif; ?>
                    </div>
                    <input type="hidden" name="insurer_logo_id" id="insurer_logo_id" value="<?php echo esc_attr($logo_id); ?>">
                    <div class="mj-form-group">
                        <label for="insurer_logo">Or Manual Logo URL</label>
                        <input type="text" id="insurer_logo" name="insurer_logo" value="<?php echo esc_attr($logo_url_manual); ?>" class="mj-input" placeholder="https://..." />
                    </div>
                    <div style="display:flex; gap:10px;">
                        <button type="button" class="mj-btn mj-btn-primary" id="upload_insurer_logo">Upload Logo</button>
                        <button type="button" class="mj-btn mj-btn-secondary" id="remove_insurer_logo" <?php echo !$logo_id ? 'style="display:none;"' : ''; ?>>Remove</button>
                    </div>
                </div>
            </div>

            <!-- Tab: Profile -->
            <div id="tab-profile" class="maljani-tab-content">
                <div class="mj-form-group">
                    <label for="insurer_profile">Insurer Profile (Brief description)</label>
                    <?php
                    wp_editor(
                        $profile,
                        'insurer_profile',
                        array(
                            'textarea_name' => 'insurer_profile',
                            'media_buttons' => false,
                            'textarea_rows' => 8,
                            'teeny' => true
                        )
                    );
                    ?>
                    <p class="description">Recommended: Max 150 words for optimal display.</p>
                </div>

                <div class="mj-form-group">
                    <label>Feature Image (Portrait 6:4)</label>
                    <div class="img-preview-box feature-img" id="insurer_feature_img_preview_container">
                        <?php if ($feature_img_url) : ?>
                            <img src="<?php echo esc_url($feature_img_url); ?>" id="insurer_feature_img_preview">
                        <?php else : ?>
                            <span style="color:#94a3b8; font-size:40px;">🖼️</span>
                        <?php endif; ?>
                    </div>
                    <input type="hidden" id="insurer_feature_img" name="insurer_feature_img" value="<?php echo esc_attr($feature_img_id); ?>" />
                    <div style="display:flex; gap:10px;">
                        <button type="button" class="mj-btn mj-btn-primary" id="upload_insurer_feature_img">Upload Image</button>
                        <button type="button" class="mj-btn mj-btn-secondary" id="remove_insurer_feature_img">Remove</button>
                    </div>
                </div>
            </div>

            <!-- Tab: Claims -->
            <div id="tab-claims" class="maljani-tab-content">
                <div class="mj-form-group">
                    <label>Insurer Claim Form Template</label>
                    <div class="doc-preview-box" id="insurer_claim_form_preview_container">
                        <?php if ($claim_form_url) : ?>
                            <span class="doc-icon">FORM</span>
                            <div class="doc-meta">
                                <span class="doc-name" id="insurer_claim_form_name"><?php echo esc_html($claim_form_label ?: 'Claim form'); ?></span>
                                <span class="doc-link" id="insurer_claim_form_link"><a href="<?php echo esc_url($claim_form_url); ?>" target="_blank" rel="noopener noreferrer">Preview uploaded form</a></span>
                            </div>
                        <?php else : ?>
                            <span class="doc-icon">FORM</span>
                            <div class="doc-meta">
                                <span class="doc-name" id="insurer_claim_form_name">No claim form uploaded yet</span>
                                <span class="doc-link" id="insurer_claim_form_link">Upload the insurer's official blank claim form for clients to download and complete.</span>
                            </div>
                        <?php endif; ?>
                    </div>
                    <input type="hidden" id="insurer_claim_form_attachment_id" name="insurer_claim_form_attachment_id" value="<?php echo esc_attr($claim_form_attachment_id); ?>" />
                    <p class="description">Upload the insurer-specific blank claim form template as PDF, DOC, or DOCX. Clients will download this form, complete it, and upload their filled scan during claims or refund requests.</p>
                    <div style="display:flex; gap:10px;">
                        <button type="button" class="mj-btn mj-btn-primary" id="upload_insurer_claim_form">Upload Claim Form</button>
                        <button type="button" class="mj-btn mj-btn-secondary" id="remove_insurer_claim_form" <?php echo !$claim_form_attachment_id ? 'style="display:none;"' : ''; ?>>Remove</button>
                    </div>
                </div>
            </div>

            <!-- Tab: Links -->
            <div id="tab-links" class="maljani-tab-content">
                <div class="mj-form-group">
                    <label for="insurer_website">Official Website</label>
                    <input type="url" id="insurer_website" name="insurer_website" value="<?php echo esc_attr($website); ?>" class="mj-input" placeholder="https://www.insurer.com" />
                </div>

                <div class="mj-form-group">
                    <label for="insurer_data_entry_url">Data Entry Portal URL (<code>portalUrl</code>)</label>
                    <input type="url" id="insurer_data_entry_url" name="insurer_data_entry_url" value="<?php echo esc_attr($data_entry_url); ?>" class="mj-input" placeholder="https://portal.insurer.com/login" autocomplete="off" />
                    <p class="description">Direct URL opened in the docked split-screen workspace by CRM staff to enter client details. Do not include usernames, passwords, tokens, or customer details in this URL.</p>
                </div>

                <div class="mj-form-group">
                    <label for="insurer_portal_username">Portal Login Email / Agent Code (<code>portalUsername</code>)</label>
                    <input type="text" id="insurer_portal_username" name="insurer_portal_username" value="<?php echo esc_attr($portal_username); ?>" class="mj-input" placeholder="e.g. ops@tick.co.ke or Agent Code TIC-042" autocomplete="off" />
                    <p class="description">Optional login username or intermediary code shown with a one-click Copy button in the split-screen workspace. Never store passwords here.</p>
                </div>

                <div class="mj-form-group">
                    <label for="insurer_portal_notes">Portal Navigation Notes / Login Hints (<code>portalNotes</code>)</label>
                    <textarea id="insurer_portal_notes" name="insurer_portal_notes" rows="3" class="mj-input" placeholder="e.g. Select Travel Cover -> Individual -> Agent Code TIC-042. Never store raw passwords here."><?php echo esc_textarea($portal_notes); ?></textarea>
                    <p class="description">Optional hints shown to CRM staff when launching this insurer's portal (e.g., navigation steps, branch/intermediary code, or required fields).</p>
                </div>

                <div class="mj-form-group">
                    <label for="insurer_linkedin">LinkedIn Page</label>
                    <input type="url" id="insurer_linkedin" name="insurer_linkedin" value="<?php echo esc_attr($linkedin); ?>" class="mj-input" placeholder="https://linkedin.com/company/insurer" />
                </div>
            </div>

            <!-- Tab: API & Payment -->
            <div id="tab-api" class="maljani-tab-content">
                <div class="mj-form-group">
                    <label for="insurer_usd_to_ksh_rate">USD to KSH Exchange Rate</label>
                    <input type="number" id="insurer_usd_to_ksh_rate" name="insurer_usd_to_ksh_rate" value="<?php echo esc_attr($usd_to_ksh_rate); ?>" class="mj-input" placeholder="e.g. 129.50" min="0" step="0.0001" />
                    <p class="description">Set this insurer-specific rate used to convert USD premiums to KSH during quote and checkout calculations.</p>
                </div>

                <div class="mj-form-group">
                    <label for="insurer_pesapal_id">Pesapal Merchant ID (reserved)</label>
                    <input type="text" id="insurer_pesapal_id" name="insurer_pesapal_id" value="<?php echo esc_attr($pesapal_id); ?>" class="mj-input" placeholder="e.g. 5ca... " />
                    <p class="description">Stored for future insurer-facing payment workflows. Current Pesapal checkout collects into TIC-Kenya's configured merchant account.</p>
                </div>
            </div>

            <!-- Tab: Plans (read-only list of plans linked to this insurer) -->
            <div id="tab-plans" class="maljani-tab-content">
                <?php $this->render_plans_tab($post); ?>
            </div>

            <!-- Tab: Age Bands (price modifiers by traveller age, shared by all this insurer's plans) -->
            <div id="tab-agebands" class="maljani-tab-content">
                <?php $this->render_age_bands_tab($post); ?>
            </div>
        </div>

        <script>
        (function( $ ) {
            'use strict';

            $(document).ready(function() {
                // Tab switching logic
                $('.maljani-tab-link').click(function() {
                    var tab = $(this).data('tab');
                    $('.maljani-tab-link').removeClass('active');
                    $(this).addClass('active');
                    $('.maljani-tab-content').removeClass('active');
                    $('#tab-' + tab).addClass('active');
                });

                // Logo Upload logic
                $('#upload_insurer_logo').on('click', function(e){
                    e.preventDefault();
                    var frame = wp.media({
                        title: 'Select Insurer Logo',
                        button: { text: 'Use this logo' },
                        library: { type: 'image' },
                        multiple: false
                    });
                    frame.on('select', function(){
                        var attachment = frame.state().get('selection').first().toJSON();
                        $('#insurer_logo_id').val(attachment.id);
                        if ($('#insurer_logo_preview').length) {
                             $('#insurer_logo_preview').attr('src', attachment.url);
                        } else {
                             $('#insurer_logo_preview_container').html('<img src="' + attachment.url + '" id="insurer_logo_preview">');
                        }
                        $('#remove_insurer_logo').show();
                        $('#insurer_logo').val('');
                    });
                    frame.open();
                });

                $('#remove_insurer_logo').on('click', function(e){
                    e.preventDefault();
                    $('#insurer_logo_id').val('');
                    $('#insurer_logo_preview_container').html('<span style="color:#94a3b8; font-size:40px;">🏦</span>');
                    $(this).hide();
                });

                // Feature Image Upload logic
                $('#upload_insurer_feature_img').on('click', function(e){
                    e.preventDefault();
                    var frame = wp.media({
                        title: 'Select Insurer Feature Image',
                        button: { text: 'Use this image' },
                        library: { type: 'image' },
                        multiple: false
                    });
                    frame.on('select', function(){
                        var attachment = frame.state().get('selection').first().toJSON();
                        $('#insurer_feature_img').val(attachment.id);
                        if ($('#insurer_feature_img_preview').length) {
                            $('#insurer_feature_img_preview').attr('src', attachment.url);
                        } else {
                            $('#insurer_feature_img_preview_container').html('<img src="' + attachment.url + '" id="insurer_feature_img_preview">');
                        }
                        $('#remove_insurer_feature_img').show();
                    });
                    frame.open();
                });

                $('#remove_insurer_feature_img').on('click', function(e){
                    e.preventDefault();
                    $('#insurer_feature_img').val('');
                    $('#insurer_feature_img_preview_container').html('<span style="color:#94a3b8; font-size:40px;">🖼️</span>');
                    $(this).hide();
                });

                // Claim form upload logic
                $('#upload_insurer_claim_form').on('click', function(e){
                    e.preventDefault();
                    var frame = wp.media({
                        title: 'Select Insurer Claim Form',
                        button: { text: 'Use this claim form' },
                        library: {
                            type: [
                                'application/pdf',
                                'application/msword',
                                'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
                            ]
                        },
                        multiple: false
                    });
                    frame.on('select', function(){
                        var attachment = frame.state().get('selection').first().toJSON();
                        $('#insurer_claim_form_attachment_id').val(attachment.id);
                        $('#insurer_claim_form_preview_container').html(
                            '<span class="doc-icon">FORM</span>' +
                            '<div class="doc-meta">' +
                                '<span class="doc-name" id="insurer_claim_form_name">' + attachment.filename + '</span>' +
                                '<span class="doc-link" id="insurer_claim_form_link"><a href="' + attachment.url + '" target="_blank" rel="noopener noreferrer">Preview uploaded form</a></span>' +
                            '</div>'
                        );
                        $('#remove_insurer_claim_form').show();
                    });
                    frame.open();
                });

                $('#remove_insurer_claim_form').on('click', function(e){
                    e.preventDefault();
                    $('#insurer_claim_form_attachment_id').val('');
                    $('#insurer_claim_form_preview_container').html(
                        '<span class="doc-icon">FORM</span>' +
                        '<div class="doc-meta">' +
                            '<span class="doc-name" id="insurer_claim_form_name">No claim form uploaded yet</span>' +
                            '<span class="doc-link" id="insurer_claim_form_link">Upload the insurer\\\'s official blank claim form for clients to download and complete.</span>' +
                        '</div>'
                    );
                    $(this).hide();
                });
            });

        })( jQuery );
        </script>
        <?php
    }

    /**
     * Read-only list of plans (policy posts) whose _policy_insurer points at this insurer.
     * TICK-07 Tab 4. Changes no data.
     */
    private function render_plans_tab($post) {
        if (empty($post->ID) || $post->post_status === 'auto-draft') {
            echo '<p class="description">Save this insurer first, then link plans to it from each plan\'s Insurer field.</p>';
            return;
        }

        $plans = get_posts([
            'post_type'   => 'policy',
            'post_status' => ['publish', 'draft', 'pending', 'private'],
            'numberposts' => -1,
            'orderby'     => 'title',
            'order'       => 'ASC',
            'meta_query'  => [[
                'key'     => '_policy_insurer',
                'value'   => (string) $post->ID,
                'compare' => '=',
            ]],
        ]);

        $add_url = admin_url('post-new.php?post_type=policy');
        echo '<p style="display:flex;justify-content:space-between;align-items:center;margin:0 0 12px;">';
        echo '<span><strong>' . count($plans) . '</strong> plan(s) linked to this insurer.</span>';
        echo '<a class="button" href="' . esc_url($add_url) . '">Add new plan</a>';
        echo '</p>';

        if (empty($plans)) {
            echo '<p class="description">No plans are linked yet. Open a plan and choose this insurer in its Insurer field.</p>';
            return;
        }

        echo '<table class="widefat striped"><thead><tr>';
        echo '<th>Plan</th><th>Status</th><th>Region(s)</th><th>Type</th><th>Price range</th><th>Aggregator comm.</th><th>Agency comm.</th><th></th>';
        echo '</tr></thead><tbody>';

        foreach ($plans as $plan) {
            $regions = wp_get_post_terms($plan->ID, 'policy_region', ['fields' => 'names']);
            $types   = wp_get_post_terms($plan->ID, 'policy_type',   ['fields' => 'names']);
            $currency = get_post_meta($plan->ID, '_policy_currency', true) ?: 'KES';

            $brackets = get_post_meta($plan->ID, '_policy_day_premiums', true);
            $range = '&mdash;';
            if (is_array($brackets) && !empty($brackets)) {
                $amounts = array_filter(array_map(function ($b) {
                    return isset($b['premium']) ? floatval($b['premium']) : null;
                }, $brackets), function ($v) { return $v !== null; });
                if (!empty($amounts)) {
                    $min = min($amounts);
                    $max = max($amounts);
                    $range = esc_html($currency . ' ' . number_format($min, 2));
                    if ($max > $min) {
                        $range .= ' &ndash; ' . esc_html(number_format($max, 2));
                    }
                    $range .= ' <small>(' . count($brackets) . ' brackets)</small>';
                }
            }

            $fmt_comm = function ($type_key, $val_key, $legacy_key) use ($plan) {
                $type = get_post_meta($plan->ID, $type_key, true) ?: 'percent';
                $val  = get_post_meta($plan->ID, $val_key, true);
                if ($val === '') $val = get_post_meta($plan->ID, $legacy_key, true);
                if ($val === '' || $val === false) return '&mdash;';
                return $type === 'fixed'
                    ? esc_html('Fixed ' . number_format(floatval($val), 2))
                    : esc_html(rtrim(rtrim(number_format(floatval($val), 2), '0'), '.') . '%');
            };

            echo '<tr>';
            echo '<td><strong>' . esc_html(get_the_title($plan)) . '</strong></td>';
            echo '<td>' . esc_html(ucfirst($plan->post_status)) . '</td>';
            echo '<td>' . esc_html(is_wp_error($regions) || empty($regions) ? '—' : implode(', ', $regions)) . '</td>';
            echo '<td>' . esc_html(is_wp_error($types) || empty($types) ? '—' : implode(', ', $types)) . '</td>';
            echo '<td>' . $range . '</td>';
            echo '<td>' . $fmt_comm('_policy_aggregator_comm_type', '_policy_aggregator_comm_value', '_policy_aggregator_comm_pct') . '</td>';
            echo '<td>' . $fmt_comm('_policy_agency_comm_type', '_policy_agency_comm_value', '_policy_agency_comm_pct') . '</td>';
            echo '<td><a href="' . esc_url(get_edit_post_link($plan->ID)) . '">Edit</a></td>';
            echo '</tr>';
        }

        echo '</tbody></table>';
    }

    /**
     * Age Bands tab. TICK-07. Each row: age range, price modifier (loading %, discount % or
     * flat KES on top of the plan's day price), which sales it applies to, optional regions,
     * active, and covered. Used by Maljani_Age_Bands when pricing a sale.
     */
    private function render_age_bands_tab($post) {
        if (!class_exists('Maljani_Age_Bands')) {
            echo '<p class="description">Age bands module not loaded.</p>';
            return;
        }
        $bands   = Maljani_Age_Bands::get_bands((int) $post->ID);
        $regions = get_terms(['taxonomy' => 'policy_region', 'hide_empty' => false]);
        if (is_wp_error($regions)) $regions = [];

        $row = function ($i, array $b) use ($regions) {
            $n = 'insurer_age_bands[' . $i . ']';
            ob_start(); ?>
            <tr>
                <td><input type="number" min="0" max="150" style="width:60px" name="<?php echo esc_attr($n); ?>[min]" value="<?php echo esc_attr($b['min'] ?? ''); ?>" />
                    &ndash; <input type="number" min="0" max="150" style="width:60px" name="<?php echo esc_attr($n); ?>[max]" value="<?php echo esc_attr($b['max'] ?? ''); ?>" /></td>
                <td><select name="<?php echo esc_attr($n); ?>[type]">
                        <option value="loading" <?php selected($b['type'] ?? 'loading', 'loading'); ?>>% loading</option>
                        <option value="discount" <?php selected($b['type'] ?? '', 'discount'); ?>>% discount</option>
                        <option value="flat" <?php selected($b['type'] ?? '', 'flat'); ?>>Flat KES add</option>
                    </select>
                    <input type="number" min="0" step="0.01" style="width:80px" name="<?php echo esc_attr($n); ?>[value]" value="<?php echo esc_attr($b['value'] ?? 0); ?>" /></td>
                <td><select name="<?php echo esc_attr($n); ?>[applies_to]">
                        <option value="all" <?php selected($b['applies_to'] ?? 'all', 'all'); ?>>All sales</option>
                        <option value="individual" <?php selected($b['applies_to'] ?? '', 'individual'); ?>>Individual</option>
                        <option value="family" <?php selected($b['applies_to'] ?? '', 'family'); ?>>Family</option>
                    </select></td>
                <td><select multiple size="3" style="min-width:140px" name="<?php echo esc_attr($n); ?>[regions][]">
                        <?php foreach ($regions as $term): ?>
                            <option value="<?php echo (int) $term->term_id; ?>" <?php selected(in_array((int) $term->term_id, $b['regions'] ?? [], true)); ?>><?php echo esc_html($term->name); ?></option>
                        <?php endforeach; ?>
                    </select></td>
                <td style="text-align:center"><input type="checkbox" value="1" name="<?php echo esc_attr($n); ?>[covered]" <?php checked($b['covered'] ?? true); ?> /></td>
                <td style="text-align:center"><input type="checkbox" value="1" name="<?php echo esc_attr($n); ?>[active]" <?php checked($b['active'] ?? true); ?> /></td>
                <td><button type="button" class="button-link-delete mj-age-band-remove">Remove</button></td>
            </tr>
            <?php return ob_get_clean();
        };
        ?>
        <p class="description" style="margin-bottom:12px;">
            Applies to every plan from this insurer. For each traveller, the plan's day price (already set by region and trip length)
            is adjusted by the first active band that matches their age on the departure date, the sale type and the plan's region.
            "Individual" means a one-traveller sale and "Family" means a sale with dependants. Leave Regions empty to cover all regions
            (hold Ctrl to pick several). Untick "Covered" to refuse that age. Ages with no matching band pay the normal price.
            Leave the table empty to keep pricing as it is today.
        </p>
        <input type="hidden" name="insurer_age_bands_present" value="1" />
        <table class="widefat striped" id="mj-age-bands-table">
            <thead><tr>
                <th>Age (from &ndash; to)</th>
                <th>Price modifier</th>
                <th>Applies to</th>
                <th>Regions</th>
                <th>Covered</th>
                <th>Active</th>
                <th></th>
            </tr></thead>
            <tbody>
            <?php foreach ($bands as $i => $band) echo $row($i, $band); ?>
            </tbody>
        </table>
        <p><button type="button" class="button" id="mj-age-band-add">+ Add age band</button></p>
        <p class="description">Example: 0&ndash;17 Family 50% discount; 66&ndash;75 All 50% loading; 76&ndash;80 All 100% loading; 81&ndash;150 not covered.</p>
        <script type="text/template" id="mj-age-band-template"><?php echo $row('__i__', []); ?></script>
        <script>
        (function($){
            var next = <?php echo (int) count($bands); ?>;
            $('#mj-age-band-add').on('click', function(){
                var html = $('#mj-age-band-template').html().replace(/__i__/g, String(next++));
                $('#mj-age-bands-table tbody').append(html);
            });
            $('#mj-age-bands-table').on('click', '.mj-age-band-remove', function(){
                $(this).closest('tr').remove();
            });
        })(jQuery);
        </script>
        <?php
    }

    public function save_meta_boxes($post_id) {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (!isset($_POST['insurer_profile_meta_box_nonce']) || !wp_verify_nonce($_POST['insurer_profile_meta_box_nonce'], 'insurer_profile_meta_box')) return;
        if (!current_user_can('edit_post', $post_id)) return;

        self::save_insurer_meta((int) $post_id, $_POST);
    }

    /**
     * Persist all insurer_profile meta fields (shared by custom admin form and CPT save).
     */
    public static function save_insurer_meta($post_id, array $data) {
        // Save logo ID (attachment)
        if (isset($data['insurer_logo_id'])) {
            update_post_meta($post_id, '_insurer_logo_id', intval($data['insurer_logo_id']));
        }
        
        // Save logo URL (alternative)
        if (isset($data['insurer_logo'])) {
            update_post_meta($post_id, '_insurer_logo', esc_url_raw(wp_unslash($data['insurer_logo'])));
        }
        
        if (isset($data['insurer_name'])) {
            update_post_meta($post_id, '_insurer_name', sanitize_text_field(wp_unslash($data['insurer_name'])));
        }
        if (isset($data['insurer_profile'])) {
            // Limit to 150 words
            $profile = wp_strip_all_tags(wp_unslash($data['insurer_profile']));
            $words = preg_split('/\s+/', trim($profile));
            if (is_array($words) && count($words) > 150) {
                $profile = implode(' ', array_slice($words, 0, 150));
            }
            update_post_meta($post_id, '_insurer_profile', trim($profile));
        }
        if (isset($data['insurer_feature_img'])) {
            update_post_meta($post_id, '_insurer_feature_img', intval($data['insurer_feature_img']));
        }
        if (isset($data['insurer_claim_form_attachment_id'])) {
            $claim_form_attachment_id = intval($data['insurer_claim_form_attachment_id']);
            $allowed_claim_form_mimes = [
                'application/pdf',
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ];
            if ($claim_form_attachment_id > 0 && in_array(get_post_mime_type($claim_form_attachment_id), $allowed_claim_form_mimes, true)) {
                update_post_meta($post_id, '_insurer_claim_form_attachment_id', $claim_form_attachment_id);
            } else {
                delete_post_meta($post_id, '_insurer_claim_form_attachment_id');
            }
        }
        if (isset($data['insurer_website'])) {
            update_post_meta($post_id, '_insurer_website', esc_url_raw(wp_unslash($data['insurer_website'])));
        }
        if (isset($data['insurer_data_entry_url'])) {
            $data_entry_url = esc_url_raw(wp_unslash($data['insurer_data_entry_url']), array('http', 'https'));
            if ($data_entry_url !== '') {
                update_post_meta($post_id, '_insurer_data_entry_url', $data_entry_url);
            } else {
                delete_post_meta($post_id, '_insurer_data_entry_url');
            }
        }
        if (isset($data['insurer_portal_username'])) {
            $portal_username = sanitize_text_field(wp_unslash($data['insurer_portal_username']));
            if ($portal_username !== '') {
                update_post_meta($post_id, '_insurer_portal_username', $portal_username);
            } else {
                delete_post_meta($post_id, '_insurer_portal_username');
            }
        }
        if (isset($data['insurer_portal_notes'])) {
            $portal_notes = sanitize_textarea_field(wp_unslash($data['insurer_portal_notes']));
            if ($portal_notes !== '') {
                update_post_meta($post_id, '_insurer_portal_notes', $portal_notes);
            } else {
                delete_post_meta($post_id, '_insurer_portal_notes');
            }
        }
        if (isset($data['insurer_linkedin'])) {
            update_post_meta($post_id, '_insurer_linkedin', esc_url_raw(wp_unslash($data['insurer_linkedin'])));
        }
        if (isset($data['insurer_pesapal_id'])) {
            update_post_meta($post_id, '_insurer_pesapal_merchant_id', sanitize_text_field(wp_unslash($data['insurer_pesapal_id'])));
        }
        if (isset($data['insurer_usd_to_ksh_rate'])) {
            $rate = floatval($data['insurer_usd_to_ksh_rate']);
            if ($rate > 0) {
                update_post_meta($post_id, '_insurer_usd_to_ksh_rate', $rate);
            } else {
                delete_post_meta($post_id, '_insurer_usd_to_ksh_rate');
            }
        }
        // Age bands (TICK-07). The hidden marker lets an emptied table clear the bands.
        if (isset($data['insurer_age_bands_present']) && class_exists('Maljani_Age_Bands')) {
            $raw = wp_unslash($data['insurer_age_bands'] ?? []);
            if (is_array($raw)) {
                unset($raw['__i__']);
            }
            $bands = Maljani_Age_Bands::sanitize($raw);
            if ($bands) {
                update_post_meta($post_id, Maljani_Age_Bands::META_KEY, $bands);
            } else {
                delete_post_meta($post_id, Maljani_Age_Bands::META_KEY);
            }
        }

        // Client Requirements repeater (wp_tick_insurer_requirements)
        if (isset($data['insurer_requirements_present']) && class_exists('Tick_Insurer_Requirements')) {
            $raw_reqs = wp_unslash($data['insurer_requirements'] ?? []);
            if (!is_array($raw_reqs)) {
                $raw_reqs = [];
            }
            unset($raw_reqs['__i__']);
            Tick_Insurer_Requirements::save_for_insurer((int) $post_id, $raw_reqs);
        }

        // Settlements & Commissions configuration
        if (isset($data['insurer_net_remittance_pct'])) {
            $remit = trim((string) wp_unslash($data['insurer_net_remittance_pct']));
            if ($remit !== '') {
                $pct = max(0.0, min(100.0, round(floatval($remit), 2)));
                update_post_meta($post_id, '_insurer_net_remittance_pct', $pct);
            } else {
                delete_post_meta($post_id, '_insurer_net_remittance_pct');
            }
        }
        if (isset($data['insurer_default_commission_pct'])) {
            $comm = trim((string) wp_unslash($data['insurer_default_commission_pct']));
            if ($comm !== '') {
                $pct = max(0.0, min(100.0, round(floatval($comm), 2)));
                update_post_meta($post_id, '_insurer_default_commission_pct', $pct);
            } else {
                delete_post_meta($post_id, '_insurer_default_commission_pct');
            }
        }
        if (isset($data['insurer_credit_cycle'])) {
            $allowed_cycles = ['instant', 'weekly', 'biweekly', 'monthly_15', 'monthly_30', 'net_45', 'net_60', 'custom'];
            $cycle = sanitize_key(wp_unslash($data['insurer_credit_cycle']));
            if (in_array($cycle, $allowed_cycles, true)) {
                update_post_meta($post_id, '_insurer_credit_cycle', $cycle);
            } else {
                delete_post_meta($post_id, '_insurer_credit_cycle');
            }
        }
        if (isset($data['insurer_credit_cycle_notes'])) {
            $cycle_notes = sanitize_text_field(wp_unslash($data['insurer_credit_cycle_notes']));
            if ($cycle_notes !== '') {
                update_post_meta($post_id, '_insurer_credit_cycle_notes', $cycle_notes);
            } else {
                delete_post_meta($post_id, '_insurer_credit_cycle_notes');
            }
        }
        if (isset($data['insurer_payout_method'])) {
            $allowed_methods = ['bank_transfer', 'mpesa_paybill', 'mpesa_till', 'pesapal', 'cheque'];
            $method = sanitize_key(wp_unslash($data['insurer_payout_method']));
            if (in_array($method, $allowed_methods, true)) {
                update_post_meta($post_id, '_insurer_payout_method', $method);
            } else {
                delete_post_meta($post_id, '_insurer_payout_method');
            }
        }
        $text_settlement_fields = [
            'insurer_payout_bank_name'             => '_insurer_payout_bank_name',
            'insurer_payout_account_name'          => '_insurer_payout_account_name',
            'insurer_payout_account_number'        => '_insurer_payout_account_number',
            'insurer_payout_branch_or_paybill_acc' => '_insurer_payout_branch_or_paybill_acc',
        ];
        foreach ($text_settlement_fields as $post_key => $meta_key) {
            if (isset($data[$post_key])) {
                $val = sanitize_text_field(wp_unslash($data[$post_key]));
                if ($val !== '') {
                    update_post_meta($post_id, $meta_key, $val);
                } else {
                    delete_post_meta($post_id, $meta_key);
                }
            }
        }
        if (isset($data['insurer_payout_details'])) {
            $details = sanitize_textarea_field(wp_unslash($data['insurer_payout_details']));
            if ($details !== '') {
                update_post_meta($post_id, '_insurer_payout_details', $details);
            } else {
                delete_post_meta($post_id, '_insurer_payout_details');
            }
        }
    }
}