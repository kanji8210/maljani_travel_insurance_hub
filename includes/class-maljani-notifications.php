<?php

class Maljani_Notifications {

    public static function init() {
        return new self();
    }

    public function __construct() {
        add_action('maljani_workflow_transition', [$this, 'handle_transition_notification'], 10, 5);
        add_action('maljani_new_sale',            [$this, 'handle_new_sale'],                10, 2);
    }

    /** Returns HTML email headers */
    private function html_headers(): array {
        return ['Content-Type: text/html; charset=UTF-8'];
    }

    /**
     * Fired immediately after a new sale is created via the QuoteWizard (GraphQL).
     * Sends a confirmation email to the insured and an alert to site admins.
     */
    public function handle_new_sale(int $sale_id, array $data): void {
        $site_name    = get_bloginfo('name');
        $admin_email  = get_option('admin_email');
        $request_ref  = '#' . $sale_id;
        $insured_name = esc_html($data['insured_names'] ?? 'Customer');
        $insured_email= sanitize_email($data['insured_email'] ?? '');
        $amount       = 'KES ' . number_format(floatval($data['amount_paid'] ?? 0), 2);
        $passengers   = intval($data['passengers'] ?? 1);
        $dashboard    = admin_url('admin.php?page=policy_sales');

        // ── Admin notification ────────────────────────────────────────────
        $admin_subject = "[{$site_name}] New Policy Request {$request_ref}";
        $admin_message = "<html><body style='font-family:sans-serif;color:#222;'>
            <h2 style='color:#1a3c5e;'>New Policy Sale Recorded</h2>
            <table style='border-collapse:collapse;width:100%;max-width:500px;'>
                <tr><td style='padding:6px 12px;font-weight:bold;'>Request Reference</td><td style='padding:6px 12px;'>{$request_ref}</td></tr>
                <tr style='background:#f5f5f5;'><td style='padding:6px 12px;font-weight:bold;'>Insured</td><td style='padding:6px 12px;'>{$insured_name}</td></tr>
                <tr><td style='padding:6px 12px;font-weight:bold;'>Email</td><td style='padding:6px 12px;'>{$insured_email}</td></tr>
                <tr style='background:#f5f5f5;'><td style='padding:6px 12px;font-weight:bold;'>Passengers</td><td style='padding:6px 12px;'>{$passengers}</td></tr>
                <tr><td style='padding:6px 12px;font-weight:bold;'>Amount</td><td style='padding:6px 12px;color:#1a7a4a;font-weight:bold;'>{$amount}</td></tr>
            </table>
            <p style='margin-top:20px;'><a href='{$dashboard}' style='background:#1a3c5e;color:#fff;padding:10px 18px;text-decoration:none;border-radius:4px;'>View in CRM &rarr;</a></p>
        </body></html>";
        wp_mail($admin_email, $admin_subject, $admin_message, $this->html_headers());

        // ── Client confirmation ───────────────────────────────────────────
        if (empty($insured_email)) return;

        $client_subject = "Your {$site_name} Policy Request — {$request_ref}";
        $client_message = "<html><body style='font-family:sans-serif;color:#222;'>
            <h2 style='color:#1a3c5e;'>Thank You for Your Purchase!</h2>
            <p>Hi {$insured_name},</p>
            <p>Your travel insurance request has been recorded. Here are your details:</p>
            <table style='border-collapse:collapse;width:100%;max-width:500px;'>
                <tr><td style='padding:6px 12px;font-weight:bold;'>Request Reference</td><td style='padding:6px 12px;color:#1a7a4a;font-weight:bold;'>{$request_ref}</td></tr>
                <tr style='background:#f5f5f5;'><td style='padding:6px 12px;font-weight:bold;'>Passengers</td><td style='padding:6px 12px;'>{$passengers}</td></tr>
                <tr><td style='padding:6px 12px;font-weight:bold;'>Amount Paid</td><td style='padding:6px 12px;'>{$amount}</td></tr>
            </table>
            <p style='margin-top:16px;'>Our team will enter your details on the insurer website. Your insurer-issued policy number and documents will be sent once processing is complete. If you have a Maljani account, you can track the request from your dashboard.</p>
            <p style='color:#888;font-size:12px;margin-top:24px;'>This is an automated confirmation. Please do not reply to this email.</p>
        </body></html>";
        wp_mail($insured_email, $client_subject, $client_message, $this->html_headers());
    }

    public function handle_transition_notification($sale_id, $old_status, $new_status, $policy, $notes = '') {
        $admin_email = get_option('admin_email');
        
        switch ($new_status) {
            case 'pending_review':
                // Notify TIC-Kenya Operations Agents & Super Admins that an Agency submitted a policy
                $ops_users = get_users(['role__in' => ['tick_ops_agent', 'maljani_super_admin', 'administrator']]);
                foreach ($ops_users as $ops_user) {
                    $subject = "New Policy Submission: #" . $policy->id;
                    $message = "Agency ID {$policy->agency_id} has submitted a new policy for review. Please check the CRM Dashboard.";
                    wp_mail($ops_user->user_email, $subject, $message);
                }
                break;
                
            case 'submitted_to_insurer':
                // Notify Operations / Super Admins for manual entry on the insurer's external portal
                $admins = get_users(['role__in' => ['tick_ops_agent', 'maljani_super_admin', 'administrator']]);
                $notified = [];
                foreach ($admins as $admin_user) {
                    if (empty($admin_user->user_email) || isset($notified[$admin_user->user_email])) {
                        continue;
                    }
                    $notified[$admin_user->user_email] = true;
                    $subject = "Ready for Insurer Portal Entry: #" . $policy->id;
                    $message = "Policy request #{$policy->id} is queued for manual entry in the insurer portal. Log into the CRM to complete fulfillment and record the official policy number.";
                    wp_mail($admin_user->user_email, $subject, $message);
                }
                break;
                
            case 'approved':
                // Notify TIC-Kenya Operations & Finance that policy is issued and ready for settlement/activation
                $admins = get_users(['role__in' => ['tick_ops_agent', 'tick_finance', 'maljani_super_admin', 'administrator']]);
                foreach ($admins as $admin) {
                    $subject = "Insurer Approved Policy: #" . $policy->id;
                    $message = "Policy #{$policy->id} has been issued by the insurer. Please complete PesaPal settlement and generate final verification documents.";
                    wp_mail($admin->user_email, $subject, $message);
                }
                break;
                
            case 'active':
            case 'verification_ready':
                // Notify Agency & Client
                global $wpdb;
                $client_table = $wpdb->prefix . 'maljani_clients';
                $client = $wpdb->get_row($wpdb->prepare("SELECT email FROM $client_table WHERE id = %d", $policy->client_id));
                
                $agency_table = $wpdb->prefix . 'maljani_agencies';
                $agency = $wpdb->get_row($wpdb->prepare("SELECT contact_email FROM $agency_table WHERE id = %d", $policy->agency_id));
                
                $subject = "Your Policy is Active: #" . $policy->id;
                $message_client = "Good news! Your travel insurance policy (#{$policy->id}) has been activated. Please check your dashboard or contact your agency for documents.";
                $message_agency = "The policy for your client (#{$policy->id}) is now active. You can download the embassy verification letters from the dashboard.";
                
                if ($client && !empty($client->email)) wp_mail($client->email, $subject, $message_client);
                if ($agency && !empty($agency->contact_email)) wp_mail($agency->contact_email, $subject, $message_agency);
                break;
                
            case 'draft':
                // Typically when an admin rejects a pending review
                if ($old_status === 'pending_review') {
                    global $wpdb;
                    $agency_table = $wpdb->prefix . 'maljani_agencies';
                    $agency = $wpdb->get_row($wpdb->prepare("SELECT contact_email FROM $agency_table WHERE id = %d", $policy->agency_id));
                    
                    if ($agency && !empty($agency->contact_email)) {
                        $subject = "Policy Application Returned: #" . $policy->id;
                        $message = "Your policy application has been returned to drafts. Notes: " . wp_strip_all_tags($notes);
                        wp_mail($agency->contact_email, $subject, $message);
                    }
                }
                break;
        }
    }
}

if (defined('ABSPATH')) {
    Maljani_Notifications::init();
}
