<?php
/**
 * Maljani API Endpoints
 * Registers REST API routes for Webhooks and Integrations.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Maljani_API_Endpoints {

    public function __construct() {
        add_action('rest_api_init', [$this, 'register_routes']);
    }

    public function register_routes() {
        register_rest_route('maljani/v1', '/pesapal/callback', [
            'methods'             => 'GET',
            'callback'            => [$this, 'handle_pesapal_ipn'],
            'permission_callback' => '__return_true',
        ]);

        // ── Section 15.2: Public policy verification endpoint ─────────────────
        register_rest_route('maljani/v1', '/verify', [
            'methods'             => 'GET',
            'permission_callback' => '__return_true',
            'args'                => [
                'policy_no' => [
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'passport'  => [
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
            'callback'            => [$this, 'verify_policy'],
        ]);
        register_rest_route('maljani/v1', '/verify-certificate', [
            'methods'             => 'GET',
            'permission_callback' => '__return_true',
            'args'                => [
                'sale_id' => [
                    'required'          => true,
                    'validate_callback' => function($value) { return is_numeric($value) && $value > 0; },
                    'sanitize_callback' => 'absint',
                ],
                'token' => [
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
            'callback'            => [$this, 'verify_certificate'],
        ]);
        register_rest_route('maljani/v1', '/my-policies', [
            'methods'             => 'GET',
            'callback'            => [$this, 'get_my_policies'],
            'permission_callback' => function() {
                return is_user_logged_in();
            },
        ]);

        // ── Invoice / Receipt viewer ──────────────────────────────────────────
        register_rest_route('maljani/v1', '/invoice/(?P<sale_id>\d+)', [
            'methods'             => 'GET',
            'callback'            => [$this, 'serve_invoice'],
            'permission_callback' => function() {
                return is_user_logged_in();
            },
            'args' => [
                'sale_id' => [
                    'required'          => true,
                    'validate_callback' => function($v) { return is_numeric($v) && $v > 0; },
                    'sanitize_callback' => 'absint',
                ],
                'doc_type' => [
                    'default'           => 'invoice',
                    'sanitize_callback' => 'sanitize_key',
                ],
            ],
        ]);

        register_rest_route('maljani/v1', '/certificate/(?P<sale_id>\d+)', [
            'methods'             => 'GET',
            'callback'            => [$this, 'serve_certificate'],
            'permission_callback' => function() {
                return is_user_logged_in();
            },
            'args' => [
                'sale_id' => [
                    'required'          => true,
                    'validate_callback' => function($v) { return is_numeric($v) && $v > 0; },
                    'sanitize_callback' => 'absint',
                ],
            ],
        ]);

        register_rest_route('maljani/v1', '/policy-document/(?P<sale_id>\d+)', [
            'methods'             => 'GET',
            'callback'            => [$this, 'serve_policy_document'],
            'permission_callback' => function() {
                return is_user_logged_in();
            },
            'args' => [
                'sale_id' => [
                    'required'          => true,
                    'validate_callback' => function($v) { return is_numeric($v) && $v > 0; },
                    'sanitize_callback' => 'absint',
                ],
            ],
        ]);

        // ── Upload insurer PDF certificate for a sale ─────────────────────────
        register_rest_route('maljani/v1', '/policy-document/upload', [
            'methods'             => 'POST',
            'callback'            => [$this, 'upload_policy_document'],
            'permission_callback' => function() {
                return is_user_logged_in();
            },
        ]);

        // ── Initiate Pesapal payment ──────────────────────────────────────────
        register_rest_route('maljani/v1', '/initiate-payment', [
            'methods'             => 'POST',
            'callback'            => [$this, 'initiate_payment'],
            'permission_callback' => function() {
                return is_user_logged_in();
            },
            'args' => [
                'saleId' => [
                    'required'          => true,
                    'validate_callback' => function($v) { return is_numeric($v) && $v > 0; },
                    'sanitize_callback' => 'absint',
                ],
            ],
        ]);

        register_rest_route('maljani/v1', '/payment-status', [
            'methods'             => 'GET',
            'callback'            => [$this, 'get_payment_status'],
            'permission_callback' => function() {
                return is_user_logged_in();
            },
            'args' => [
                'OrderTrackingId' => [
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'OrderMerchantReference' => [
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ]);

        // Flush once if the route was just added
        if (get_option('maljani_rest_flushed_v2') !== '1') {
            flush_rewrite_rules();
            update_option('maljani_rest_flushed_v2', '1');
        }
    }

    /**
     * Get policies for the current logged-in user.
     */
    public function get_my_policies(WP_REST_Request $request) {
        $user_id = get_current_user_id();
        if (!$user_id) {
            return new WP_REST_Response(['error' => 'Unauthorized'], 401);
        }

        global $wpdb;
        $table = $wpdb->prefix . 'policy_sale';
        
        // We use agent_id for both agents and regular insured users as the owner id
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table WHERE agent_id = %d ORDER BY created_at DESC",
            $user_id
        ));

        $policies = [];
        foreach ($results as $p) {
            $policies[] = [
                'id'            => (int)$p->id,
                'policyId'      => (int)$p->policy_id,
                'policyTitle'   => get_the_title($p->policy_id),
                'policyNumber'  => $p->policy_number,
                'region'        => $p->region,
                'premium'       => (float)$p->premium,
                'days'          => (int)$p->days,
                'departure'     => $p->departure,
                'return'        => $p->return,
                'passengers'    => (int)($p->passengers ?? 1),
                'amountPaid'    => (float)$p->amount_paid,
                'paymentStatus' => $p->payment_status,
                'policyStatus'  => $p->policy_status,
                'createdAt'     => $p->created_at,
            ];
        }

        return new WP_REST_Response(['policies' => $policies], 200);
    }

    /**
     * Public policy verification.
     * GET /wp-json/maljani/v1/verify?policy_no=MAL-1234&passport=AB123456
     */
    public function verify_policy( WP_REST_Request $request ) {
        global $wpdb;
        $table = $wpdb->prefix . 'policy_sale';

        $sale = $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$table} WHERE policy_number = %s AND passport_number = %s LIMIT 1",
            $request->get_param('policy_no'),
            $request->get_param('passport')
        ) );

        if ( ! $sale ) {
            return new WP_REST_Response(
                [ 'valid' => false, 'message' => 'No matching policy found.' ],
                404
            );
        }

        return new WP_REST_Response( [
            'valid'        => true,
            'insuredNames' => $sale->insured_names,
            'departure'    => $sale->departure,
            'return'       => $sale->return,
            'region'       => $sale->region,
            'policyTitle'  => get_the_title( intval( $sale->policy_id ) ),
            'status'       => $sale->policy_status,
        ], 200 );
    }

    /**
     * Verify a certificate QR link using its signed sale token.
     */
    public function verify_certificate( WP_REST_Request $request ) {
        global $wpdb;

        $sale_id = (int) $request->get_param( 'sale_id' );
        $sale = $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}policy_sale WHERE id = %d LIMIT 1",
            $sale_id
        ) );

        if ( ! $sale ) {
            return new WP_REST_Response( [ 'valid' => false, 'message' => 'Certificate not found.' ], 404 );
        }

        if ( ! class_exists( 'Maljani_PDF_Generator' ) ) {
            require_once plugin_dir_path( dirname( __FILE__ ) ) . 'class-maljani-pdf.php';
        }

        $expected = Maljani_PDF_Generator::generate_verification_hash(
            $sale->id,
            $sale->policy_number,
            $sale->passport_number
        );
        $token = (string) $request->get_param( 'token' );
        if ( ! hash_equals( $expected, $token ) ) {
            return new WP_REST_Response( [ 'valid' => false, 'message' => 'Invalid certificate verification token.' ], 403 );
        }

        $insurer_name = get_post_meta( $sale->policy_id, '_policy_insurer_name', true );
        if ( ! $insurer_name ) {
            $insurer_id = get_post_meta( $sale->policy_id, '_policy_insurer', true );
            $insurer_name = $insurer_id ? get_post_meta( $insurer_id, '_insurer_name', true ) : '';
        }

        return new WP_REST_Response( [
            'valid'          => true,
            'policyNumber'   => $sale->policy_number ?: 'Pending insurer issuance',
            'insuredName'    => $sale->insured_names,
            'passportNumber' => $sale->passport_number,
            'departure'      => $sale->departure,
            'return'         => $sale->return,
            'region'         => $sale->region,
            'policyTitle'    => get_the_title( intval( $sale->policy_id ) ) ?: 'Travel Insurance Policy',
            'insurer'        => $insurer_name ?: 'Authorized Insurer',
            'policyStatus'   => $sale->policy_status,
            'verifiedAt'     => gmdate( 'c' ),
        ], 200 );
    }

    /**
     * Handle Pesapal IPN (Instant Payment Notification)
     */
    public function handle_pesapal_ipn($request) {
        $tracking_id = $request->get_param('OrderTrackingId');
        $merchant_ref = $request->get_param('OrderMerchantReference'); // Our internal ID

        if (!$tracking_id || !$merchant_ref) {
            return new WP_REST_Response(['status' => 'error', 'message' => 'Missing parameters'], 400);
        }

        require_once plugin_dir_path(__FILE__) . 'class-maljani-pesapal-gateway.php';
        $pesapal = new Maljani_Pesapal_Gateway();
        $status_data = $pesapal->get_transaction_status($tracking_id);

        if (is_wp_error($status_data)) {
            return new WP_REST_Response(['status' => 'error', 'message' => $status_data->get_error_message()], 500);
        }

        // Logic to update DB
        // Format of $merchant_ref should be "{sale_id}-{timestamp}"
        $ref_parts = explode('-', $merchant_ref);
        $sale_id = (int)$ref_parts[0];

        if ($sale_id > 0) {
            global $wpdb;
            $stored_reference = (string) $wpdb->get_var($wpdb->prepare(
                "SELECT payment_reference FROM {$wpdb->prefix}policy_sale WHERE id = %d LIMIT 1",
                $sale_id
            ));
            if ($stored_reference === '' || !hash_equals($stored_reference, (string) $tracking_id)) {
                return new WP_REST_Response(['status' => 'error', 'message' => 'Payment reference mismatch'], 409);
            }

            $status_code = (int)($status_data->status_code ?? -1);
            if ($status_code === 1) { // 1 = Completed
                $this->confirm_pesapal_payment($sale_id, $tracking_id, $status_data);
            } elseif (in_array($status_code, [2, 3], true)) { // Failed / reversed
                $this->mark_pesapal_payment_failed($sale_id, $tracking_id);
            }
        }

        return new WP_REST_Response(['status' => 'success', 'pesapal_status' => $status_data->payment_status_description], 200);
    }

    /**
     * Serve invoice or receipt HTML for a sale.
     * GET /wp-json/maljani/v1/invoice/{sale_id}?doc_type=invoice|receipt
     */
    public function serve_invoice(WP_REST_Request $request) {
        $sale_id  = (int) $request->get_param('sale_id');
        $doc_type = $request->get_param('doc_type') ?: 'invoice';
        $user_id  = get_current_user_id();

        if (!class_exists('Maljani_Invoice')) {
            require_once plugin_dir_path(dirname(__FILE__)) . 'class-maljani-invoice.php';
        }

        $sale = Maljani_Invoice::get_sale($sale_id);
        if (!$sale) {
            return new WP_REST_Response(['error' => 'Sale not found'], 404);
        }

        // Ownership check: user must own the sale or be admin
        if ((int) $sale->agent_id !== $user_id && !current_user_can('manage_options')) {
            return new WP_REST_Response(['error' => 'Unauthorized'], 403);
        }

        // Agent-generated documents must identify the authenticated selling agent.
        if ((int) $sale->agent_id === $user_id) {
            $sale = Maljani_Invoice::get_sale($sale_id, $user_id);
        }

        if ($doc_type === 'receipt' && $sale->payment_status !== 'confirmed') {
            return new WP_REST_Response(['error' => 'Receipt available after payment confirmation'], 409);
        }

        $html = ($doc_type === 'receipt')
            ? Maljani_Invoice::build_receipt_html($sale)
            : Maljani_Invoice::build_invoice_html($sale);

        return new WP_REST_Response(['html' => $html], 200);
    }

    public function serve_certificate(WP_REST_Request $request) {
        $sale_id = (int) $request->get_param('sale_id');

        require_once plugin_dir_path( dirname( __FILE__ ) ) . '../admin/class-maljani-verification-certificate.php';

        $sale = Maljani_Verification_Certificate::get_sale( $sale_id );
        if ( ! $sale ) {
            return new WP_REST_Response( [ 'error' => 'Sale not found' ], 404 );
        }

        if ( ! Maljani_Verification_Certificate::user_can_view_sale( $sale ) ) {
            return new WP_REST_Response( [ 'error' => 'Unauthorized' ], 403 );
        }

        if ( $sale->payment_status !== 'confirmed' ) {
            return new WP_REST_Response( [ 'error' => 'Certificate available after payment confirmation' ], 409 );
        }

        $html = Maljani_Verification_Certificate::build_certificate_html( $sale );
        if ( is_wp_error( $html ) ) {
            return new WP_REST_Response(
                [
                    'error' => $html->get_error_message(),
                    'code'  => $html->get_error_code(),
                ],
                $html->get_error_data()['status']
            );
        }

        return new WP_REST_Response( [ 'html' => $html ], 200 );
    }

    public function serve_policy_document(WP_REST_Request $request) {
        $sale_id = (int) $request->get_param('sale_id');
        $user_id = get_current_user_id();
        $current_user = wp_get_current_user();

        global $wpdb;
        $sale = $wpdb->get_row($wpdb->prepare(
            "SELECT id, agent_id, insured_email, payment_status, policy_status FROM {$wpdb->prefix}policy_sale WHERE id = %d LIMIT 1",
            $sale_id
        ));

        if (!$sale) {
            return new WP_REST_Response(['error' => 'Sale not found'], 404);
        }
        $is_owner = ((int) $sale->agent_id === $user_id) ||
                    (!empty($sale->insured_email) && !empty($current_user->user_email) && strtolower($sale->insured_email) === strtolower($current_user->user_email));

        if (!$is_owner && !current_user_can('manage_options') && !current_user_can('edit_maljani_policies')) {
            return new WP_REST_Response(['error' => 'Unauthorized'], 403);
        }
        if ($sale->payment_status !== 'confirmed' || !in_array($sale->policy_status, ['active', 'verification_ready', 'approved'], true)) {
            return new WP_REST_Response(['error' => 'Insurer document is still being prepared'], 409);
        }

        $document_url = $wpdb->get_var($wpdb->prepare(
            "SELECT file_path FROM {$wpdb->prefix}maljani_documents WHERE policy_id = %d AND type = %s ORDER BY id DESC LIMIT 1",
            $sale_id,
            'policy_doc'
        ));

        if (!$document_url) {
            return new WP_REST_Response(['error' => 'Insurer document is not available yet'], 404);
        }

        return new WP_REST_Response(['url' => esc_url_raw($document_url)], 200);
    }

    /**
     * Upload an insurer-issued PDF certificate for a policy sale.
     * POST /wp-json/maljani/v1/policy-document/upload (multipart/form-data: saleId, file)
     */
    public function upload_policy_document(WP_REST_Request $request) {
        $sale_id = absint($request->get_param('saleId'));
        $user_id = get_current_user_id();

        if ($sale_id <= 0) {
            return new WP_REST_Response(['error' => 'Valid saleId is required'], 400);
        }

        global $wpdb;
        $table = $wpdb->prefix . 'policy_sale';
        $sale = $wpdb->get_row($wpdb->prepare(
            "SELECT id, agent_id FROM {$table} WHERE id = %d LIMIT 1",
            $sale_id
        ));

        if (!$sale) {
            return new WP_REST_Response(['error' => 'Sale not found'], 404);
        }

        $is_staff = current_user_can('manage_options') || current_user_can('edit_maljani_policies');
        if (!$is_staff && (int) $sale->agent_id !== $user_id) {
            return new WP_REST_Response(['error' => 'Unauthorized'], 403);
        }

        $files = $request->get_file_params();
        if (empty($files['file']) || empty($files['file']['tmp_name'])) {
            return new WP_REST_Response(['error' => 'Please select a PDF certificate file to upload'], 400);
        }

        $file = $files['file'];
        if (!empty($file['size']) && (int) $file['size'] > 10 * 1024 * 1024) {
            return new WP_REST_Response(['error' => 'File exceeds maximum allowed size of 10MB'], 400);
        }

        $filetype = wp_check_filetype_and_ext($file['tmp_name'], $file['name'], ['pdf' => 'application/pdf']);
        if (empty($filetype['ext']) || strtolower($filetype['ext']) !== 'pdf') {
            return new WP_REST_Response(['error' => 'Only PDF files are accepted for insurer certificates'], 400);
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        $uploaded = wp_handle_upload($file, [
            'test_form' => false,
            'mimes'     => ['pdf' => 'application/pdf'],
        ]);

        if (isset($uploaded['error'])) {
            return new WP_REST_Response(['error' => $uploaded['error']], 500);
        }

        $doc_url = esc_url_raw($uploaded['url']);
        $docs_table = $wpdb->prefix . 'maljani_documents';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $docs_table)) === $docs_table) {
            $existing_doc_id = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$docs_table} WHERE policy_id = %d AND type = 'policy_doc' LIMIT 1",
                $sale_id
            ));
            if ($existing_doc_id) {
                $wpdb->update($docs_table, ['file_path' => $doc_url, 'uploaded_by' => $user_id], ['id' => $existing_doc_id]);
            } else {
                $wpdb->insert($docs_table, [
                    'policy_id'   => $sale_id,
                    'type'        => 'policy_doc',
                    'file_path'   => $doc_url,
                    'uploaded_by' => $user_id,
                ]);
            }
        }

        return new WP_REST_Response([
            'success' => true,
            'saleId'  => $sale_id,
            'url'     => $doc_url,
        ], 200);
    }

    /**
     * Initiate Pesapal payment for a pending sale.
     * POST /wp-json/maljani/v1/initiate-payment  { saleId: 123, policyNumber?: "...", referenceNumber?: "..." }
     */
    public function initiate_payment(WP_REST_Request $request) {
        $sale_id = (int) $request->get_param('saleId');
        $user_id = get_current_user_id();

        global $wpdb;
        $table = $wpdb->prefix . 'policy_sale';
        $sale  = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $sale_id
        ));

        if (!$sale) {
            return new WP_REST_Response(['error' => 'Sale not found'], 404);
        }

        // Ownership check
        $is_staff = current_user_can('manage_options') || current_user_can('edit_maljani_policies');
        if ((int) $sale->agent_id !== $user_id && !$is_staff) {
            return new WP_REST_Response(['error' => 'Unauthorized'], 403);
        }

        // Only pending sales can initiate payment
        if ($sale->payment_status === 'confirmed') {
            return new WP_REST_Response(['error' => 'Payment already confirmed'], 400);
        }

        // Link official Insurer Policy Number if supplied with the settlement action
        $submitted_policy_number = sanitize_text_field((string) $request->get_param('policyNumber'));
        $effective_policy_number = $submitted_policy_number !== '' ? $submitted_policy_number : (string) ($sale->policy_number ?? '');
        if ($submitted_policy_number !== '' && $submitted_policy_number !== (string) ($sale->policy_number ?? '')) {
            $wpdb->update($table, ['policy_number' => $submitted_policy_number], ['id' => $sale_id]);
        }

        $reference_number = sanitize_text_field((string) $request->get_param('referenceNumber'));
        if ($reference_number === '') {
            $reference_number = sprintf('REF-%06d', $sale_id);
        }

        require_once plugin_dir_path(__FILE__) . 'class-maljani-pesapal-gateway.php';
        $pesapal = new Maljani_Pesapal_Gateway();

        $raw_callback = (string) $request->get_param('callbackUrl');
        $callback_url = $raw_callback !== '' ? esc_url_raw($raw_callback) : esc_url_raw(home_url('/payment/return'));
        $callback_parts = wp_parse_url($callback_url);
        if (
            !$callback_url ||
            empty($callback_parts['host']) ||
            empty($callback_parts['scheme']) ||
            !in_array(strtolower($callback_parts['scheme']), ['http', 'https'], true)
        ) {
            return new WP_REST_Response(['error' => 'Invalid payment return URL'], 400);
        }

        $description = 'Travel Insurance - ' . $reference_number;
        if ($effective_policy_number !== '') {
            $description .= ' | Policy: ' . $effective_policy_number;
        }
        $description = substr($description, 0, 100);

        $name_parts = explode(' ', $sale->insured_names, 2);
        $order = $pesapal->create_order(
            $sale_id,
            (float) $sale->amount_paid,
            $description,
            [
                'email_address' => $sale->insured_email,
                'phone_number'  => $sale->insured_phone ?: '',
                'first_name'    => $name_parts[0] ?? '',
                'last_name'     => $name_parts[1] ?? '',
                'country_code'  => 'KE',
            ],
            $callback_url
        );

        if (is_wp_error($order)) {
            error_log('Maljani Pesapal initiate-payment failed for Sale ID ' . $sale_id . ': ' . $order->get_error_message());
            $error_data = $order->get_error_data();
            $status = is_array($error_data) && isset($error_data['status'])
                ? (int) $error_data['status']
                : 502;

            return new WP_REST_Response([
                'error' => $order->get_error_message(),
                'code'  => $order->get_error_code(),
            ], $status);
        }

        $wpdb->update($table,
            [
                'payment_reference' => $order['order_tracking_id'] ?: $order['merchant_reference'],
                'payment_status'    => 'pending',
            ],
            ['id' => $sale_id]
        );

        return new WP_REST_Response([
            'paymentUrl'        => $order['redirect_url'],
            'orderTrackingId'   => $order['order_tracking_id'],
            'merchantReference' => $order['merchant_reference'],
            'referenceNumber'   => $reference_number,
            'policyNumber'      => $effective_policy_number,
        ], 200);
    }

    public function get_payment_status(WP_REST_Request $request) {
        $tracking_id = sanitize_text_field((string) $request->get_param('OrderTrackingId'));
        $merchant_ref = sanitize_text_field((string) $request->get_param('OrderMerchantReference'));
        $reference_parts = explode('-', $merchant_ref);
        $sale_id = (int) ($reference_parts[0] ?? 0);

        if ($sale_id <= 0) {
            return new WP_REST_Response(['error' => 'Invalid payment reference'], 400);
        }

        global $wpdb;
        $table = $wpdb->prefix . 'policy_sale';
        $sale = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table} WHERE id = %d LIMIT 1",
            $sale_id
        ));

        if (!$sale) {
            return new WP_REST_Response(['error' => 'Sale not found'], 404);
        }

        if ((int) $sale->agent_id !== get_current_user_id() && !current_user_can('manage_options')) {
            return new WP_REST_Response(['error' => 'Unauthorized'], 403);
        }

        $stored_reference = (string) ($sale->payment_reference ?? '');
        if ($stored_reference === '' || !hash_equals($stored_reference, $tracking_id)) {
            return new WP_REST_Response(['error' => 'Payment reference mismatch'], 409);
        }

        require_once plugin_dir_path(__FILE__) . 'class-maljani-pesapal-gateway.php';
        $pesapal = new Maljani_Pesapal_Gateway();
        $status_data = $pesapal->get_transaction_status($tracking_id);

        if (is_wp_error($status_data)) {
            return new WP_REST_Response(['error' => $status_data->get_error_message()], 502);
        }

        $status_code = (int) ($status_data->status_code ?? -1);
        $provider_reference = (string) ($status_data->merchant_reference ?? '');
        if ($provider_reference !== '' && !hash_equals($merchant_ref, $provider_reference)) {
            return new WP_REST_Response(['error' => 'Merchant reference mismatch'], 409);
        }
        if ($status_code === 1) {
            $this->confirm_pesapal_payment($sale_id, $tracking_id, $status_data);
        } elseif (in_array($status_code, [2, 3], true)) {
            $this->mark_pesapal_payment_failed($sale_id, $tracking_id);
        }

        return new WP_REST_Response([
            'saleId'        => $sale_id,
            'confirmed'     => $status_code === 1,
            'failed'        => in_array($status_code, [2, 3], true),
            'paymentStatus' => sanitize_text_field((string) ($status_data->payment_status_description ?? 'Pending')),
        ], 200);
    }

    private function confirm_pesapal_payment($sale_id, $tracking_id, $status_data) {
        global $wpdb;
        $table = $wpdb->prefix . 'policy_sale';

        $existing_row = $wpdb->get_row($wpdb->prepare(
            "SELECT payment_status, policy_number FROM {$table} WHERE id = %d LIMIT 1",
            $sale_id
        ));
        $current_status = $existing_row ? $existing_row->payment_status : '';
        $has_official_policy_number = $existing_row && trim((string) $existing_row->policy_number) !== '';

        $payment_date = null;
        if (!empty($status_data->created_date)) {
            $timestamp = strtotime((string) $status_data->created_date);
            if ($timestamp !== false) {
                $payment_date = gmdate('Y-m-d H:i:s', $timestamp);
            }
        }

        $payment_data = [
            'payment_status'            => 'confirmed',
            'payment_reference'         => sanitize_text_field((string) $tracking_id),
            'payment_method'            => sanitize_text_field((string) ($status_data->payment_method ?? '')),
            'payment_account'           => sanitize_text_field((string) ($status_data->payment_account ?? '')),
            'payment_confirmation_code' => sanitize_text_field((string) ($status_data->confirmation_code ?? '')),
            'payment_currency'          => sanitize_text_field((string) ($status_data->currency ?? '')),
            'payment_received_amount'   => isset($status_data->amount) ? (float) $status_data->amount : null,
            'payment_confirmed_at'       => $payment_date ?: current_time('mysql', true),
        ];

        if ($current_status !== 'confirmed') {
            $payment_data['insurer_payment_status'] = 'due';
            $payment_data['policy_status'] = $has_official_policy_number ? 'active' : 'pending_review';
            $payment_data['workflow_status'] = $has_official_policy_number ? 'active' : 'pending_review';
        }

        $wpdb->update($table, $payment_data, ['id' => $sale_id]);

        if ($current_status !== 'confirmed') {
            do_action('maljani_payment_confirmed', $sale_id);
        }
    }

    private function mark_pesapal_payment_failed($sale_id, $tracking_id) {
        global $wpdb;
        $table = $wpdb->prefix . 'policy_sale';

        $wpdb->update($table,
            [
                'payment_status'    => 'failed',
                'payment_reference' => $tracking_id,
            ],
            ['id' => $sale_id]
        );

        do_action('maljani_payment_failed', $sale_id);
    }
}
new Maljani_API_Endpoints();
