<?php
/**
 * Tick Insurer Requirements & Pricing Rules API
 *
 * Manages the `{$wpdb->prefix}tick_insurer_requirements` table (exact 5 data types:
 * text, long_text, number, address [street/city/postal_code/country], file_upload [private GCS])
 * with conditional plan scoping, and exposes frontend REST endpoints under `tick/v1`:
 *   - GET /wp-json/tick/v1/insurers/{id}/requirements
 *   - GET /wp-json/tick/v1/insurers/{id}/pricing-rules
 */

if (!defined('ABSPATH')) {
    exit;
}

class Tick_Insurer_Requirements {

    const TABLE_SUFFIX = 'tick_insurer_requirements';
    const DATA_TYPES   = ['text', 'long_text', 'number', 'address', 'file_upload'];

    public static function init() {
        static $instance = null;
        if ($instance === null) {
            $instance = new self();
        }
        return $instance;
    }

    public function __construct() {
        add_action('rest_api_init', [$this, 'register_rest_routes']);
    }

    public static function table_name(): string {
        global $wpdb;
        return $wpdb->prefix . self::TABLE_SUFFIX;
    }

    /**
     * Create or update the wp_tick_insurer_requirements table.
     */
    public static function create_table(): void {
        global $wpdb;
        $table = self::table_name();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            insurer_id BIGINT UNSIGNED NOT NULL,
            field_key VARCHAR(100) NOT NULL,
            label VARCHAR(191) NOT NULL,
            data_type ENUM('text','long_text','number','address','file_upload') NOT NULL DEFAULT 'text',
            is_required TINYINT(1) NOT NULL DEFAULT 1,
            config_json LONGTEXT DEFAULT NULL,
            scoped_plan_ids LONGTEXT DEFAULT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_insurer_sort (insurer_id, is_active, sort_order),
            KEY idx_insurer_key (insurer_id, field_key)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    public static function table_exists(): bool {
        global $wpdb;
        $table = self::table_name();
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
    }

    /**
     * Default config_json payload for each of the 5 exact data types.
     */
    public static function default_config_for_type(string $data_type): array {
        switch ($data_type) {
            case 'long_text':
                return [
                    'placeholder' => '',
                    'rows'        => 4,
                    'max_length'  => 2000,
                ];
            case 'number':
                return [
                    'placeholder' => '',
                    'min'         => null,
                    'max'         => null,
                    'step'        => 'any',
                    'unit'        => '',
                ];
            case 'address':
                return [
                    'schema'             => ['street', 'city', 'postal_code', 'country'],
                    'required_subfields' => ['street', 'city', 'country'],
                    'default_country'    => 'Kenya',
                ];
            case 'file_upload':
                return [
                    'storage'            => 'private_gcs',
                    'allowed_mime_types' => ['application/pdf', 'image/jpeg', 'image/png'],
                    'max_size_mb'        => 10,
                    'gcs_prefix'         => 'insurer-requirements/',
                ];
            case 'text':
            default:
                return [
                    'placeholder' => '',
                    'max_length'  => 255,
                    'pattern'     => '',
                ];
        }
    }

    /**
     * Normalize and validate config_json for a specific data_type.
     */
    public static function sanitize_config_json(string $data_type, $raw_config): string {
        $defaults = self::default_config_for_type($data_type);
        $decoded = [];

        if (is_array($raw_config)) {
            $decoded = $raw_config;
        } elseif (is_string($raw_config) && trim($raw_config) !== '') {
            $parsed = json_decode(trim($raw_config), true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($parsed)) {
                $decoded = $parsed;
            }
        }

        $merged = array_merge($defaults, $decoded);

        // Enforce structured address schema & private GCS storage invariants
        if ($data_type === 'address') {
            $merged['schema'] = ['street', 'city', 'postal_code', 'country'];
            if (!isset($merged['required_subfields']) || !is_array($merged['required_subfields'])) {
                $merged['required_subfields'] = ['street', 'city', 'country'];
            } else {
                $merged['required_subfields'] = array_values(array_intersect(
                    ['street', 'city', 'postal_code', 'country'],
                    array_map('strval', $merged['required_subfields'])
                ));
            }
        } elseif ($data_type === 'file_upload') {
            $merged['storage'] = 'private_gcs';
            if (empty($merged['allowed_mime_types']) || !is_array($merged['allowed_mime_types'])) {
                $merged['allowed_mime_types'] = ['application/pdf', 'image/jpeg', 'image/png'];
            }
            $merged['max_size_mb'] = max(1, min(50, intval($merged['max_size_mb'] ?? 10)));
        }

        return wp_json_encode($merged);
    }

    /**
     * Fetch requirements for an insurer, optionally filtered by active state & conditional plan scope.
     */
    public static function get_requirements(int $insurer_id, bool $active_only = false, ?int $plan_id = null): array {
        if ($insurer_id <= 0 || !self::table_exists()) {
            return [];
        }

        global $wpdb;
        $table = self::table_name();

        if ($active_only) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$table} WHERE insurer_id = %d AND is_active = 1 ORDER BY sort_order ASC, id ASC",
                $insurer_id
            ));
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$table} WHERE insurer_id = %d ORDER BY sort_order ASC, id ASC",
                $insurer_id
            ));
        }

        $items = [];
        foreach ((array) $rows as $row) {
            $scoped = json_decode((string) $row->scoped_plan_ids, true);
            $scoped_ids = is_array($scoped)
                ? array_values(array_unique(array_filter(array_map('intval', $scoped))))
                : [];

            // Conditional plan scoping filter
            if ($plan_id !== null && $plan_id > 0 && !empty($scoped_ids) && !in_array($plan_id, $scoped_ids, true)) {
                continue;
            }

            $data_type = in_array($row->data_type, self::DATA_TYPES, true) ? $row->data_type : 'text';
            $config_str = (string) ($row->config_json ?: self::sanitize_config_json($data_type, []));
            $config_arr = json_decode($config_str, true);
            if (!is_array($config_arr)) {
                $config_arr = self::default_config_for_type($data_type);
                $config_str = wp_json_encode($config_arr);
            }

            $items[] = [
                'id'                   => (int) $row->id,
                'insurer_id'           => (int) $row->insurer_id,
                'field_key'            => (string) $row->field_key,
                'label'                => (string) $row->label,
                'data_type'            => $data_type,
                'is_required'          => (bool) $row->is_required,
                'config'               => $config_arr,
                'config_json'          => $config_str,
                'scoped_plan_ids'      => $scoped_ids,
                'applies_to_all_plans' => empty($scoped_ids),
                'sort_order'           => (int) $row->sort_order,
                'is_active'            => (bool) $row->is_active,
            ];
        }

        return $items;
    }

    /**
     * Save/sync repeater rows for an insurer into wp_tick_insurer_requirements.
     */
    public static function save_for_insurer(int $insurer_id, array $raw_rows): void {
        if ($insurer_id <= 0) {
            return;
        }
        if (!self::table_exists()) {
            self::create_table();
        }

        global $wpdb;
        $table = self::table_name();

        $existing_ids = array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM {$table} WHERE insurer_id = %d",
            $insurer_id
        )));

        $kept_ids = [];
        $used_keys = [];
        $fallback_order = 10;

        foreach ($raw_rows as $row) {
            if (!is_array($row)) continue;

            $label = sanitize_text_field((string) ($row['label'] ?? ''));
            if ($label === '') continue;

            $raw_key = sanitize_key((string) ($row['field_key'] ?? ''));
            if ($raw_key === '') {
                $raw_key = sanitize_key(str_replace([' ', '-'], '_', strtolower($label)));
            }
            if ($raw_key === '') {
                $raw_key = 'field_' . $fallback_order;
            }
            // Ensure unique field_key within the same insurer
            $base_key = substr($raw_key, 0, 90);
            $field_key = $base_key;
            $suffix = 2;
            while (isset($used_keys[$field_key])) {
                $field_key = $base_key . '_' . $suffix++;
            }
            $used_keys[$field_key] = true;

            $data_type = in_array($row['data_type'] ?? '', self::DATA_TYPES, true)
                ? (string) $row['data_type']
                : 'text';

            $is_required = !empty($row['is_required']) ? 1 : 0;
            $is_active   = !empty($row['is_active']) ? 1 : 0;
            $sort_order  = isset($row['sort_order']) && $row['sort_order'] !== ''
                ? intval($row['sort_order'])
                : $fallback_order;
            $fallback_order += 10;

            $config_json = self::sanitize_config_json($data_type, $row['config_json'] ?? '');

            $scoped_raw = isset($row['scoped_plan_ids']) ? (array) $row['scoped_plan_ids'] : [];
            $scoped_ids = array_values(array_unique(array_filter(array_map('intval', $scoped_raw))));
            $scoped_json = !empty($scoped_ids) ? wp_json_encode($scoped_ids) : null;

            $payload = [
                'insurer_id'      => $insurer_id,
                'field_key'       => $field_key,
                'label'           => $label,
                'data_type'       => $data_type,
                'is_required'     => $is_required,
                'config_json'     => $config_json,
                'scoped_plan_ids' => $scoped_json,
                'sort_order'      => $sort_order,
                'is_active'       => $is_active,
            ];

            $row_id = isset($row['id']) ? absint($row['id']) : 0;
            if ($row_id > 0 && in_array($row_id, $existing_ids, true)) {
                $wpdb->update($table, $payload, ['id' => $row_id, 'insurer_id' => $insurer_id]);
                $kept_ids[] = $row_id;
            } else {
                $wpdb->insert($table, $payload);
                if ($wpdb->insert_id) {
                    $kept_ids[] = (int) $wpdb->insert_id;
                }
            }
        }

        // Delete rows removed in the repeater
        $to_delete = array_diff($existing_ids, $kept_ids);
        if (!empty($to_delete)) {
            $placeholders = implode(',', array_fill(0, count($to_delete), '%d'));
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$table} WHERE insurer_id = %d AND id IN ({$placeholders})",
                array_merge([$insurer_id], array_values($to_delete))
            ));
        }
    }

    /**
     * Register frontend REST API endpoints under `tick/v1`.
     */
    public function register_rest_routes(): void {
        register_rest_route('tick/v1', '/insurers/(?P<id>\d+)/requirements', [
            'methods'             => 'GET',
            'callback'            => [$this, 'rest_get_requirements'],
            'permission_callback' => '__return_true',
            'args' => [
                'id' => [
                    'required'          => true,
                    'validate_callback' => function ($v) { return is_numeric($v) && (int) $v > 0; },
                    'sanitize_callback' => 'absint',
                ],
                'plan_id' => [
                    'required'          => false,
                    'sanitize_callback' => 'absint',
                ],
                'policy_id' => [
                    'required'          => false,
                    'sanitize_callback' => 'absint',
                ],
            ],
        ]);

        register_rest_route('tick/v1', '/insurers/(?P<id>\d+)/pricing-rules', [
            'methods'             => 'GET',
            'callback'            => [$this, 'rest_get_pricing_rules'],
            'permission_callback' => '__return_true',
            'args' => [
                'id' => [
                    'required'          => true,
                    'validate_callback' => function ($v) { return is_numeric($v) && (int) $v > 0; },
                    'sanitize_callback' => 'absint',
                ],
                'plan_id' => [
                    'required'          => false,
                    'sanitize_callback' => 'absint',
                ],
                'region_id' => [
                    'required'          => false,
                    'sanitize_callback' => 'absint',
                ],
            ],
        ]);
    }

    /**
     * GET /wp-json/tick/v1/insurers/{id}/requirements
     */
    public function rest_get_requirements(WP_REST_Request $request): WP_REST_Response {
        $insurer_id = (int) $request->get_param('id');
        $post = get_post($insurer_id);
        if (!$post || $post->post_type !== 'insurer_profile') {
            return new WP_REST_Response(['error' => 'Insurer not found'], 404);
        }

        $plan_id = (int) ($request->get_param('plan_id') ?: $request->get_param('policy_id') ?: 0);
        $is_staff = current_user_can('manage_options') || current_user_can('edit_maljani_policies');
        $include_inactive = $is_staff && !empty($request->get_param('include_inactive'));

        $requirements = self::get_requirements(
            $insurer_id,
            !$include_inactive,
            $plan_id > 0 ? $plan_id : null
        );

        $insurer_name = (string) get_post_meta($insurer_id, '_insurer_name', true) ?: $post->post_title;

        return new WP_REST_Response([
            'insurer_id'   => $insurer_id,
            'insurer_name' => $insurer_name,
            'plan_id'      => $plan_id > 0 ? $plan_id : null,
            'data_types'   => self::DATA_TYPES,
            'requirements' => $requirements,
        ], 200);
    }

    /**
     * GET /wp-json/tick/v1/insurers/{id}/pricing-rules
     */
    public function rest_get_pricing_rules(WP_REST_Request $request): WP_REST_Response {
        $insurer_id = (int) $request->get_param('id');
        $post = get_post($insurer_id);
        if (!$post || $post->post_type !== 'insurer_profile') {
            return new WP_REST_Response(['error' => 'Insurer not found'], 404);
        }

        $plan_id   = (int) ($request->get_param('plan_id') ?: 0);
        $region_id = (int) ($request->get_param('region_id') ?: 0);
        $is_staff  = current_user_can('manage_options') || current_user_can('edit_maljani_policies');

        $insurer_name = (string) get_post_meta($insurer_id, '_insurer_name', true) ?: $post->post_title;
        $usd_rate     = floatval(get_post_meta($insurer_id, '_insurer_usd_to_ksh_rate', true));
        if ($usd_rate <= 0) {
            $usd_rate = floatval(get_option('maljani_default_usd_to_ksh_rate', 0));
        }

        // 1. Active Age Bands
        $raw_bands = class_exists('Maljani_Age_Bands') ? Maljani_Age_Bands::get_bands($insurer_id) : [];
        $age_bands = [];
        foreach ($raw_bands as $band) {
            if (empty($band['active']) && !$is_staff) {
                continue;
            }
            if ($region_id > 0 && !empty($band['regions']) && !in_array($region_id, $band['regions'], true)) {
                continue;
            }
            $age_bands[] = [
                'min_age'    => (int) $band['min'],
                'max_age'    => (int) $band['max'],
                'type'       => (string) $band['type'],
                'value'      => (float) $band['value'],
                'applies_to' => (string) $band['applies_to'],
                'regions'    => array_map('intval', (array) ($band['regions'] ?? [])),
                'covered'    => (bool) $band['covered'],
                'active'     => (bool) $band['active'],
            ];
        }

        // 2. Linked Plans & Rate Cards
        $plan_query_args = [
            'post_type'   => 'policy',
            'post_status' => $is_staff ? ['publish', 'draft', 'pending', 'private'] : ['publish'],
            'numberposts' => -1,
            'orderby'     => 'title',
            'order'       => 'ASC',
            'meta_query'  => [[
                'key'     => '_policy_insurer',
                'value'   => (string) $insurer_id,
                'compare' => '=',
            ]],
        ];
        if ($plan_id > 0) {
            $plan_query_args['post__in'] = [$plan_id];
        }
        $plan_posts = get_posts($plan_query_args);

        $plans = [];
        foreach ($plan_posts as $plan) {
            $region_terms = wp_get_post_terms($plan->ID, 'policy_region');
            $region_list = [];
            $region_ids = [];
            if (!is_wp_error($region_terms)) {
                foreach ($region_terms as $rt) {
                    $region_ids[] = (int) $rt->term_id;
                    $region_list[] = [
                        'id'   => (int) $rt->term_id,
                        'name' => $rt->name,
                        'slug' => $rt->slug,
                    ];
                }
            }
            if ($region_id > 0 && !in_array($region_id, $region_ids, true)) {
                continue;
            }

            $type_terms = wp_get_post_terms($plan->ID, 'policy_type');
            $type_list = [];
            if (!is_wp_error($type_terms)) {
                foreach ($type_terms as $tt) {
                    $type_list[] = [
                        'id'   => (int) $tt->term_id,
                        'name' => $tt->name,
                        'slug' => $tt->slug,
                    ];
                }
            }

            $currency = strtoupper((string) get_post_meta($plan->ID, '_policy_currency', true)) ?: 'KES';
            $raw_brackets = get_post_meta($plan->ID, '_policy_day_premiums', true);
            $day_premiums = [];
            if (is_array($raw_brackets)) {
                foreach ($raw_brackets as $b) {
                    if (!is_array($b)) continue;
                    $day_premiums[] = [
                        'from'    => intval($b['from'] ?? 0),
                        'to'      => intval($b['to'] ?? 0),
                        'premium' => round(floatval($b['premium'] ?? 0), 2),
                    ];
                }
            }

            $plan_item = [
                'plan_id'      => (int) $plan->ID,
                'title'        => get_the_title($plan->ID),
                'status'       => $plan->post_status,
                'currency'     => $currency,
                'regions'      => $region_list,
                'types'        => $type_list,
                'day_premiums' => $day_premiums,
            ];

            // Include commission configuration for staff/admin callers only
            if ($is_staff) {
                $agg_val = get_post_meta($plan->ID, '_policy_aggregator_comm_value', true);
                if ($agg_val === '') $agg_val = get_post_meta($plan->ID, '_policy_aggregator_comm_pct', true);
                $ag_val = get_post_meta($plan->ID, '_policy_agency_comm_value', true);
                if ($ag_val === '') $ag_val = get_post_meta($plan->ID, '_policy_agency_comm_pct', true);

                $plan_item['aggregator_commission'] = [
                    'type'  => get_post_meta($plan->ID, '_policy_aggregator_comm_type', true) ?: 'percent',
                    'value' => round(floatval($agg_val), 2),
                ];
                $plan_item['agency_commission'] = [
                    'type'  => get_post_meta($plan->ID, '_policy_agency_comm_type', true) ?: 'percent',
                    'value' => round(floatval($ag_val), 2),
                ];
            }

            $plans[] = $plan_item;
        }

        return new WP_REST_Response([
            'insurer_id'          => $insurer_id,
            'insurer_name'        => $insurer_name,
            'currency_conversion' => [
                'usd_to_ksh_rate' => round($usd_rate, 4),
            ],
            'age_bands'           => $age_bands,
            'plans'               => $plans,
        ], 200);
    }
}

Tick_Insurer_Requirements::init();
