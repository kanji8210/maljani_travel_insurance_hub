<?php

class Maljani_CRM_Admin {

    public static function init() {
        return new self();
    }

    public function __construct() {
        add_action('admin_menu', [$this, 'admin_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('wp_ajax_maljani_crm_upload_doc', [$this, 'handle_doc_upload']);
    }

    public function admin_menu() {
        global $wpdb;
        $table = $wpdb->prefix . 'policy_sale';
        
        // Count pending
        $pending = 0;
        if ($wpdb->get_var("SHOW TABLES LIKE '$table'") === $table) {
            $pending = intval($wpdb->get_var("SELECT COUNT(*) FROM $table WHERE workflow_status IN ('pending_review', 'approved')"));
        }
        
        $badge = $pending > 0 ? " <span class='update-plugins count-$pending'><span class='plugin-count'>$pending</span></span>" : '';
        add_submenu_page('maljani_travel', 'CRM Hub', 'CRM Hub' . $badge, 'edit_maljani_policies', 'maljani-crm', [$this, 'render_page']);
    }

    public function enqueue_assets($hook) {
        // CRM Hub is a submenu page, so its hook is "<parent>_page_maljani-crm", never "toplevel_page_...".
        // The old check never matched, so maljaniCrmParams was undefined and every button failed silently.
        if (substr((string) $hook, -strlen('_page_maljani-crm')) !== '_page_maljani-crm') return;
        // admin/css/maljani-crm-admin.css and admin/js/maljani-crm-admin.js do not exist; the page's script is inline.
        // Attach the settings to jQuery, which the inline script already needs.
        wp_enqueue_script('jquery');
        wp_localize_script('jquery', 'maljaniCrmParams', [
            'rest_url' => esc_url_raw(rest_url('maljani-crm/v1')),
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('wp_rest'),
            'upload_nonce' => wp_create_nonce('maljani_doc_upload')
        ]);
    }

    public function render_page() {
        global $wpdb;
        $table = $wpdb->prefix . 'policy_sale';
        $agencies_table = $wpdb->prefix . 'maljani_agencies';
        
        $policies = $wpdb->get_results("
            SELECT p.*, a.agency_name 
            FROM $table p 
            LEFT JOIN $agencies_table a ON p.agency_id = a.id 
            WHERE p.workflow_status != 'draft' 
            ORDER BY p.updated_at DESC LIMIT 50
        ");

        $status_labels = [
            'pending_review'       => 'Pending Review',
            'submitted_to_insurer' => 'Processing',
            'approved'             => 'Issued',
            'active'               => 'Active',
            'verification_ready'   => 'Verification Ready',
        ];
        $counts = array_fill_keys(array_keys($status_labels), 0);
        foreach ((array) $policies as $p) {
            if (isset($counts[$p->workflow_status])) $counts[$p->workflow_status]++;
        }
        $steps = ['pending_review' => 1, 'submitted_to_insurer' => 2, 'approved' => 3, 'active' => 4, 'verification_ready' => 5];
        ?>
        <style>
            .mj-crm { max-width: 1400px; }
            .mj-crm h1 { font-size: 24px; font-weight: 700; color: #0f172a; margin-bottom: 4px; }
            .mj-crm .mj-sub { color: #64748b; margin: 0 0 18px; }
            .mj-crm-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 12px; margin-bottom: 16px; }
            .mj-crm-stat { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px 16px; cursor: pointer; transition: border-color .15s, box-shadow .15s; text-align: left; }
            .mj-crm-stat:hover, .mj-crm-stat.is-active { border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37,99,235,.12); }
            .mj-crm-stat .n { font-size: 26px; font-weight: 700; color: #0f172a; line-height: 1.1; }
            .mj-crm-stat .l { font-size: 12px; color: #64748b; text-transform: uppercase; letter-spacing: .04em; margin-top: 4px; }
            .mj-crm-steps { display: flex; flex-wrap: wrap; gap: 6px; margin: 0 0 16px; padding: 12px 14px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; font-size: 12px; color: #334155; }
            .mj-crm-steps span { background: #fff; border: 1px solid #e2e8f0; border-radius: 999px; padding: 4px 10px; }
            .mj-crm-steps b { color: #2563eb; margin-right: 4px; }
            .mj-crm-toolbar { display: flex; gap: 10px; align-items: center; margin-bottom: 10px; }
            .mj-crm-toolbar input[type=search] { min-width: 280px; border-radius: 8px; padding: 6px 10px; }
            .mj-crm-table-wrap { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; }
            .mj-crm-table { width: 100%; border-collapse: collapse; }
            .mj-crm-table th { background: #f8fafc; text-align: left; font-size: 12px; text-transform: uppercase; letter-spacing: .04em; color: #64748b; padding: 10px 14px; border-bottom: 1px solid #e2e8f0; }
            .mj-crm-table td { padding: 14px; border-bottom: 1px solid #f1f5f9; vertical-align: top; font-size: 13px; color: #0f172a; }
            .mj-crm-table tr:last-child td { border-bottom: 0; }
            .mj-crm-table tr:hover td { background: #fafcff; }
            .mj-crm-muted { color: #64748b; font-size: 12px; }
            .mj-crm-money { display: grid; grid-template-columns: auto auto; gap: 2px 12px; font-size: 12px; }
            .mj-crm-money .k { color: #64748b; }
            .mj-crm-money .v { text-align: right; font-variant-numeric: tabular-nums; }
            .mj-crm-money .total { font-weight: 700; font-size: 13px; color: #0f172a; }
            .mj-pill { display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: 11px; font-weight: 600; white-space: nowrap; }
            .mj-pill-pending_review { background: #fff7ed; color: #c2410c; }
            .mj-pill-submitted_to_insurer { background: #eff6ff; color: #1d4ed8; }
            .mj-pill-approved { background: #f5f3ff; color: #6d28d9; }
            .mj-pill-active { background: #ecfdf5; color: #047857; }
            .mj-pill-verification_ready { background: #f0fdf4; color: #166534; }
            .mj-pill-other { background: #f1f5f9; color: #475569; }
            .mj-crm-progress { display: flex; gap: 3px; margin-top: 8px; }
            .mj-crm-progress i { width: 18px; height: 4px; border-radius: 2px; background: #e2e8f0; }
            .mj-crm-progress i.on { background: #2563eb; }
            .mj-crm-actions { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
            .mj-crm-actions .hint { flex-basis: 100%; font-size: 12px; color: #64748b; }
            .mj-crm-actions input[type=text] { width: 190px; border-radius: 6px; }
            .mj-crm-empty { padding: 40px; text-align: center; color: #64748b; }
            #maljani-doc-modal { display: none; position: fixed; inset: 0; background: rgba(15,23,42,.55); z-index: 99999; }
            #maljani-doc-modal .mj-modal { background: #fff; width: 440px; max-width: calc(100% - 32px); margin: 90px auto; padding: 22px 24px; border-radius: 14px; box-shadow: 0 20px 50px rgba(0,0,0,.25); }
            #maljani-doc-modal h2 { margin-top: 0; }
        </style>
        <div class="wrap maljani-crm-wrap mj-crm">
            <h1>CRM Hub</h1>
            <p class="mj-sub">Review paid requests, enter the customer on the insurer website, record the policy number the insurer issues, then activate the policy.</p>

            <div class="mj-crm-stats">
                <button type="button" class="mj-crm-stat is-active" data-filter="all"><div class="n"><?php echo esc_html(count((array) $policies)); ?></div><div class="l">All in workflow</div></button>
                <?php foreach ($status_labels as $key => $label) : ?>
                    <button type="button" class="mj-crm-stat" data-filter="<?php echo esc_attr($key); ?>"><div class="n"><?php echo esc_html($counts[$key]); ?></div><div class="l"><?php echo esc_html($label); ?></div></button>
                <?php endforeach; ?>
            </div>

            <div class="mj-crm-steps">
                <span><b>1</b>Start Processing</span>
                <span><b>2</b>Enter the customer on the insurer website</span>
                <span><b>3</b>Record the issued policy number</span>
                <span><b>4</b>Mark Issued</span>
                <span><b>5</b>Upload final documents &amp; activate</span>
            </div>

            <div class="mj-crm-toolbar">
                <input type="search" id="mj-crm-search" placeholder="Search by client, email, agency or #ID" aria-label="Search requests">
                <span class="mj-crm-muted">Showing the 50 most recently updated requests.</span>
            </div>

            <div class="mj-crm-table-wrap">
            <table class="mj-crm-table">
                <thead><tr><th>Request</th><th>Client</th><th>Agency</th><th>Settlement</th><th>Status</th><th style="width:34%">Next step</th></tr></thead>
                <tbody>
        <?php
        if (empty($policies)) {
            echo '<tr><td colspan="6" class="mj-crm-empty">No requests in the workflow yet. Paid requests appear here for processing.</td></tr>';
        } else {
            foreach ($policies as $p) {
                $id = (int) $p->id;
                $status = (string) $p->workflow_status;
                $label = $status_labels[$status] ?? ucwords(str_replace('_', ' ', $status));
                $pill = isset($status_labels[$status]) ? $status : 'other';
                $tic_revenue = floatval($p->service_fee_amount ?? 0) + floatval($p->maljani_commission_amount ?? 0);
                $search = strtolower(implode(' ', ['#' . $id, $p->insured_names, $p->insured_email, $p->agency_name ?: 'direct']));

                echo '<tr class="mj-crm-row" data-status="' . esc_attr($status) . '" data-search="' . esc_attr($search) . '">';
                echo '<td><strong>#' . esc_html($id) . '</strong><br><span class="mj-crm-muted">' . esc_html($p->updated_at) . '</span></td>';
                echo '<td><strong>' . esc_html($p->insured_names) . '</strong><br><span class="mj-crm-muted">' . esc_html($p->insured_email) . '</span></td>';
                echo '<td>' . esc_html($p->agency_name ?: 'Direct / System') . '</td>';

                echo '<td><div class="mj-crm-money">';
                echo '<span class="k total">Client paid</span><span class="v total">KES ' . esc_html(number_format(floatval($p->amount_paid ?? 0), 2)) . '</span>';
                echo '<span class="k">Net to insurer</span><span class="v">' . esc_html(number_format(floatval($p->net_to_insurer ?? 0), 2)) . '</span>';
                echo '<span class="k">TIC revenue</span><span class="v">' . esc_html(number_format($tic_revenue, 2)) . '</span>';
                if (floatval($p->agent_commission_amount ?? 0) > 0) {
                    echo '<span class="k">Agency comm.</span><span class="v">' . esc_html(number_format(floatval($p->agent_commission_amount), 2)) . '</span>';
                }
                echo '</div></td>';

                echo '<td><span class="mj-pill mj-pill-' . esc_attr($pill) . '">' . esc_html($label) . '</span>';
                if (isset($steps[$status])) {
                    echo '<div class="mj-crm-progress" title="Step ' . esc_attr($steps[$status]) . ' of 5">';
                    for ($s = 1; $s <= 5; $s++) echo '<i class="' . ($s <= $steps[$status] ? 'on' : '') . '"></i>';
                    echo '</div>';
                }
                echo '</td>';

                echo '<td><div class="mj-crm-actions">';
                if ($status === 'pending_review') {
                    echo "<button class='button button-primary maljani-transition-btn' data-id='{$id}' data-target='submitted_to_insurer'>Start Processing</button>";
                    echo "<button class='button maljani-transition-btn' data-id='{$id}' data-target='draft'>Return to Agency</button>";
                } elseif ($status === 'submitted_to_insurer') {
                    echo "<span class='hint'>Enter the customer on the insurer website, then record the policy number it issues.</span>";
                    echo "<input type='text' class='maljani-issued-policy-number' data-id='{$id}' value='' placeholder='Insurer policy number' aria-label='Insurer-issued policy number'>";
                    echo "<button class='button button-primary maljani-transition-btn' data-id='{$id}' data-target='approved'>Mark Issued</button>";
                    echo "<button class='button maljani-transition-btn' data-id='{$id}' data-target='pending_review'>Needs Clarification</button>";
                } elseif ($status === 'approved') {
                    echo "<button class='button button-primary maljani-doc-upload-btn' data-id='{$id}'>Upload Final Docs &amp; Activate</button>";
                } elseif ($status === 'active') {
                    echo "<button class='button maljani-transition-btn' data-id='{$id}' data-target='verification_ready'>Generate Slips</button>";
                } else {
                    echo "<span class='mj-crm-muted'>Nothing to do</span>";
                }
                echo " <a href='" . esc_url(admin_url('admin.php?page=maljani-live-chat&policy_id=' . $id)) . "' class='button' title='Message Client'>Message</a>";
                echo '</div></td>';
                echo '</tr>';
            }
            echo '<tr class="mj-crm-nomatch" style="display:none"><td colspan="6" class="mj-crm-empty">No requests match this filter.</td></tr>';
        }
        echo '</tbody></table></div>';
        
        // Upload Modal
        ?>
        <div id="maljani-doc-modal">
            <div class="mj-modal">
                <h2>Upload Final Documents</h2>
                <p>The insurer-issued policy number has been recorded. Upload the documents received from the insurer to activate the policy.</p>
                <form id="maljani-doc-form" enctype="multipart/form-data">
                    <input type="hidden" id="maljani-upload-policy-id" name="policy_id" value="">
                    <input type="hidden" name="action" value="maljani_crm_upload_doc">
                    <input type="hidden" name="nonce" value="<?php echo esc_attr(wp_create_nonce('maljani_doc_upload')); ?>">
                    
                    <p><label>Embassy Letter (PDF)</label><br/>
                    <input type="file" name="embassy_letter" accept=".pdf" required></p>
                    
                    <p><label>Official Policy Doc (PDF, Optional)</label><br/>
                    <input type="file" name="policy_doc" accept=".pdf"></p>
                    
                    <button type="submit" class="button button-primary">Upload & Activate</button>
                    <button type="button" class="button" onclick="document.getElementById('maljani-doc-modal').style.display='none'">Cancel</button>
                </form>
            </div>
        </div>
        <script>
        // Inline script for transition buttons (will move to external later if complex)
        jQuery(document).ready(function($) {
            // Status cards filter + search
            var crmFilter = 'all';
            function applyCrmFilter() {
                var q = ($('#mj-crm-search').val() || '').toLowerCase().trim();
                var shown = 0;
                $('.mj-crm-row').each(function() {
                    var ok = (crmFilter === 'all' || $(this).data('status') === crmFilter)
                        && (!q || String($(this).data('search')).indexOf(q) !== -1);
                    $(this).toggle(ok);
                    if (ok) shown++;
                });
                $('.mj-crm-nomatch').toggle(shown === 0);
            }
            $('.mj-crm-stat').on('click', function() {
                crmFilter = $(this).data('filter');
                $('.mj-crm-stat').removeClass('is-active');
                $(this).addClass('is-active');
                applyCrmFilter();
            });
            $('#mj-crm-search').on('input', applyCrmFilter);

            $('.maljani-transition-btn').on('click', function() {
                var id = $(this).data('id');
                var target = $(this).data('target');
                var btn = $(this);
                var policyNumber = '';
                var confirmation = 'Are you sure you want to change this policy status?';

                if (target === 'submitted_to_insurer') {
                    confirmation = 'Start manual processing? You will need to enter the customer details on the insurer website.';
                } else if (target === 'approved') {
                    policyNumber = $('.maljani-issued-policy-number[data-id="' + id + '"]').val().trim();
                    if (!policyNumber) {
                        alert('Enter the policy number issued by the insurer first.');
                        return;
                    }
                    confirmation = 'Confirm that ' + policyNumber + ' is the policy number issued by the insurer?';
                }

                if(!confirm(confirmation)) return;
                btn.prop('disabled', true).text('Working...');
                
                $.ajax({
                    url: maljaniCrmParams.rest_url + '/policies/' + id + '/transition',
                    method: 'POST',
                    beforeSend: function(xhr) { xhr.setRequestHeader('X-WP-Nonce', maljaniCrmParams.nonce); },
                    data: { target_status: target, policy_number: policyNumber, notes: 'Admin manual insurer processing' }
                }).done(function(res) {
                    location.reload();
                }).fail(function(err) {
                    alert('Error: ' + (err.responseJSON ? err.responseJSON.message : 'Unknown'));
                    btn.prop('disabled', false).text('Try Again');
                });
            });

            $('#maljani-doc-modal').on('click', function(e) { if (e.target === this) $(this).hide(); });
            $(document).on('keydown', function(e) { if (e.key === 'Escape') $('#maljani-doc-modal').hide(); });

            $('.maljani-doc-upload-btn').on('click', function() {
                $('#maljani-upload-policy-id').val($(this).data('id'));
                $('#maljani-doc-modal').show();
            });

            $('#maljani-doc-form').on('submit', function(e) {
                e.preventDefault();
                var fd = new FormData(this);
                var btn = $(this).find('button[type="submit"]');
                btn.prop('disabled', true).text('Uploading...');
                
                $.ajax({
                    url: maljaniCrmParams.ajax_url,
                    type: 'POST',
                    data: fd,
                    processData: false,
                    contentType: false,
                    success: function(res) {
                        if(res.success) {
                            alert('Uploaded and Activated!');
                            location.reload();
                        } else {
                            alert('Error: ' + res.data);
                            btn.prop('disabled', false).text('Upload & Activate');
                        }
                    },
                    error: function(xhr) {
                        var message = xhr.responseJSON && xhr.responseJSON.data
                            ? xhr.responseJSON.data
                            : 'The upload request failed. Check the server upload limits and error log.';
                        alert('Error: ' + message);
                        btn.prop('disabled', false).text('Upload & Activate');
                    }
                });
            });
        });
        </script>
        <?php
        echo '</div>'; // .mj-crm
    }

    public function handle_doc_upload() {
        check_ajax_referer('maljani_doc_upload', 'nonce');
        if (!current_user_can('edit_maljani_policies')) wp_send_json_error('Unauthorized');

        $policy_id = intval($_POST['policy_id']);
        if (!$policy_id || empty($_FILES['embassy_letter'])) wp_send_json_error('Missing files');

        require_once(ABSPATH . 'wp-admin/includes/file.php');
        global $wpdb;

        $sale = $wpdb->get_row($wpdb->prepare(
            "SELECT policy_number, workflow_status FROM {$wpdb->prefix}policy_sale WHERE id = %d",
            $policy_id
        ));
        if (!$sale || empty($sale->policy_number)) {
            wp_send_json_error('Enter the insurer-issued policy number and mark the request as issued before activation.');
        }
        if ($sale->workflow_status !== 'approved') {
            wp_send_json_error('Only an issued policy can be activated.');
        }

        $tables = [
            'docs' => $wpdb->prefix . 'maljani_documents',
            'policy' => $wpdb->prefix . 'policy_sale'
        ];
        $stored_documents = [];

        $embassy_document = $this->store_document($_FILES['embassy_letter'], $policy_id, 'embassy_letter', $tables['docs']);
        if (is_wp_error($embassy_document)) {
            wp_send_json_error($embassy_document->get_error_message());
        }
        $stored_documents[] = $embassy_document;

        if (!empty($_FILES['policy_doc']['tmp_name'])) {
            $policy_document = $this->store_document($_FILES['policy_doc'], $policy_id, 'policy_doc', $tables['docs']);
            if (is_wp_error($policy_document)) {
                $this->delete_stored_documents($stored_documents, $tables['docs']);
                wp_send_json_error($policy_document->get_error_message());
            }
            $stored_documents[] = $policy_document;
        }

        $updated = $wpdb->update($tables['policy'], [
            'workflow_status' => 'active',
            'policy_status' => 'active',
        ], ['id' => $policy_id]);
        if ($updated === false) {
            $this->delete_stored_documents($stored_documents, $tables['docs']);
            wp_send_json_error('The documents were uploaded, but the policy could not be activated. Please try again.');
        }

        if (class_exists('Maljani_Workflow')) {
            Maljani_Workflow::log_audit('policy', $policy_id, 'docs_uploaded_active', get_current_user_id(), []);
            $policy = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$tables['policy']} WHERE id = %d", $policy_id));
            do_action('maljani_workflow_transition', $policy_id, 'approved', 'active', $policy, 'Admin uploaded final documents');
        }

        wp_send_json_success(['documents' => array_column($stored_documents, 'url')]);
    }

    private function store_document($file, $policy_id, $type, $documents_table) {
        if (!isset($file['error']) || (int) $file['error'] !== UPLOAD_ERR_OK || empty($file['tmp_name'])) {
            return new WP_Error('maljani_upload_failed', 'The selected document could not be uploaded.');
        }

        $allowed_mimes = ['pdf' => 'application/pdf'];
        $uploaded = wp_handle_upload($file, [
            'test_form' => false,
            'mimes' => $allowed_mimes,
        ]);
        if (!empty($uploaded['error'])) {
            return new WP_Error('maljani_upload_failed', sanitize_text_field($uploaded['error']));
        }
        if (empty($uploaded['file']) || empty($uploaded['url']) || !is_file($uploaded['file'])) {
            return new WP_Error('maljani_upload_location', 'WordPress did not return a valid file location for the uploaded document.');
        }

        global $wpdb;
        $inserted = $wpdb->insert(
            $documents_table,
            [
                'policy_id' => $policy_id,
                'type' => $type,
                'file_path' => esc_url_raw($uploaded['url']),
                'uploaded_by' => get_current_user_id(),
            ],
            ['%d', '%s', '%s', '%d']
        );
        if ($inserted === false) {
            wp_delete_file($uploaded['file']);
            return new WP_Error('maljani_upload_database', 'The file was uploaded, but its location could not be saved. Please check the documents table.');
        }

        return [
            'id' => (int) $wpdb->insert_id,
            'file' => $uploaded['file'],
            'url' => esc_url_raw($uploaded['url']),
        ];
    }

    private function delete_stored_documents($documents, $documents_table) {
        global $wpdb;
        foreach ($documents as $document) {
            $wpdb->delete($documents_table, ['id' => $document['id']], ['%d']);
            wp_delete_file($document['file']);
        }
    }
}

if (defined('ABSPATH')) { Maljani_CRM_Admin::init(); }
