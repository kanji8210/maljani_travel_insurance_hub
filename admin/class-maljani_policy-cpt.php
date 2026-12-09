<?php
class Policy_CPT {

    public function register_Insurance_Policy() {
        $labels = [
            'name'               => 'Policies',
            'singular_name'      => 'Policy',
            'menu_name'          => 'Policies',
            'name_admin_bar'     => 'Policy',
            'add_new'            => 'Add New',
            'add_new_item'       => 'Add New Policy',
            'new_item'           => 'New Policy',
            'edit_item'          => 'Edit Policy',
            'view_item'          => 'View Policy',
            'all_items'          => 'All Policies',
            'search_items'       => 'Search Policies',
            'not_found'          => 'No policies found.',
            'not_found_in_trash' => 'No policies found in Trash.',
        ];
        $args = [
            'labels'              => $labels,
            'public'              => true,
            'has_archive'         => true,
            'rewrite'             => ['slug' => 'policy'],
            'supports'            => ['title', 'editor', 'thumbnail', 'custom-fields', 'excerpt'],
            'show_in_rest'        => true,
            'show_in_menu'        => 'maljani_travel',
            'show_in_graphql'     => true,
            'graphql_single_name' => 'Policy',
            'graphql_plural_name' => 'Policies',
        ];
        register_post_type('policy', $args);

        register_taxonomy('policy_region', 'policy', [
            'label'               => 'Regions',
            'rewrite'             => ['slug' => 'policy-region'],
            'hierarchical'        => true,
            'show_in_rest'        => true,
            'show_admin_column'   => true,
            'show_in_graphql'     => true,
            'graphql_single_name' => 'Region',
            'graphql_plural_name' => 'Regions',
        ]);

        register_taxonomy('policy_type', 'policy', [
            'label'               => 'Insurance Types',
            'rewrite'             => ['slug' => 'policy-type'],
            'hierarchical'        => true,
            'show_in_rest'        => true,
            'show_admin_column'   => true,
            'show_in_graphql'     => true,
            'graphql_single_name' => 'PolicyType',
            'graphql_plural_name' => 'PolicyTypes',
        ]);

        add_action('add_meta_boxes',       [$this, 'add_meta_boxes']);
        add_action('save_post',            [$this, 'save_meta_boxes']);
        add_action('admin_enqueue_scripts',[$this, 'enqueue_admin_scripts']);
        if (is_admin()) {
            add_action('wp_ajax_add_policy_region', [$this, 'ajax_add_policy_region']);
            add_action('wp_ajax_add_policy_type', [$this, 'ajax_add_policy_type']);
        }

        // ── Section 15.1: Register custom post meta as WPGraphQL fields ──────
        add_action('graphql_register_types', [$this, 'register_graphql_fields']);
    }

    /**
     * Register policy post meta fields in WPGraphQL so the headless Next.js
     * frontend can query them. Called on the graphql_register_types hook.
     */
    public function register_graphql_fields() {
        if ( ! function_exists( 'register_graphql_field' ) ) {
            return; // WPGraphQL not active — skip silently.
        }

        try {
            $this->_do_register_graphql_fields();
        } catch ( \Throwable $e ) {
            error_log( '[Maljani CPT] FATAL in register_graphql_fields: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() );
        }
    }

    private function get_policy_currency_context( $policy_id ) {
        $policy_id = intval( $policy_id );
        $currency = strtoupper( (string) get_post_meta( $policy_id, '_policy_currency', true ) );
        if ( $currency === '' || $currency === 'KES' ) {
            $currency = 'KSH';
        }

        $rate = 0.0;
        $convert_to_ksh = false;
        if ( $currency === 'USD' ) {
            $rate = floatval( get_option( 'maljani_default_usd_to_ksh_rate', 0 ) );
            if ( $rate <= 0 ) {
                $insurer_id = intval( get_post_meta( $policy_id, '_policy_insurer', true ) );
                if ( $insurer_id > 0 ) {
                    $rate = floatval( get_post_meta( $insurer_id, '_insurer_usd_to_ksh_rate', true ) );
                }
            }
            if ( $rate > 0 ) {
                $convert_to_ksh = true;
                $currency = 'KSH';
            }
        }

        return [
            'display_currency' => $currency,
            'convert_to_ksh'   => $convert_to_ksh,
            'rate'             => $rate,
        ];
    }

    private function normalize_premium_amount( $amount, array $currency_context ) {
        $value = floatval( $amount );
        if ( ! empty( $currency_context['convert_to_ksh'] ) && ! empty( $currency_context['rate'] ) ) {
            $value *= floatval( $currency_context['rate'] );
        }
        return round( $value, 2 );
    }

    private function _do_register_graphql_fields() {

        // Simple string fields
        $simple_fields = [
            'policyDescription'   => '_policy_description',
            'policyCoverDetails'  => '_policy_cover_details',
            'policyBenefits'      => '_policy_benefits',
            'policyNotCovered'    => '_policy_not_covered',
            'policyCurrency'      => '_policy_currency',
            'policyPaymentDetails'=> '_policy_payment_details',
            'policyFeatureTags'   => '_policy_feature_tags',
        ];

        foreach ( $simple_fields as $gql_key => $meta_key ) {
            register_graphql_field( 'Policy', $gql_key, [
                'type'        => 'String',
                'description' => 'Policy meta: ' . $meta_key,
                'resolve'     => function ( $post ) use ( $gql_key, $meta_key ) {
                    $val = get_post_meta( $post->databaseId, $meta_key, true );
                    if ( $gql_key === 'policyCurrency' ) {
                        $currency_context = $this->get_policy_currency_context( $post->databaseId );
                        return $currency_context['display_currency'];
                    }
                    return $val ?: '';
                },
            ] );
        }

        register_graphql_field( 'Policy', 'defaultExchangeRateSet', [
            'type'        => 'Boolean',
            'description' => 'True when the global default USD to KSH exchange rate is configured (> 0).',
            'resolve'     => function () {
                return floatval( get_option( 'maljani_default_usd_to_ksh_rate', 0 ) ) > 0;
            },
        ] );

        register_graphql_field( 'Policy', 'defaultExchangeRateValue', [
            'type'        => 'Float',
            'description' => 'Global default USD to KSH exchange rate value. Zero means not configured.',
            'resolve'     => function () {
                return floatval( get_option( 'maljani_default_usd_to_ksh_rate', 0 ) );
            },
        ] );

        // Premium brackets — list of {from, to, premium} objects
        // Guard against double-registration (can happen if init fires more than once)
        static $bracket_type_registered = false;
        if ( ! $bracket_type_registered ) {
            register_graphql_object_type( 'PolicyPremiumBracket', [
                'description' => 'A day-range premium bracket for a travel insurance policy.',
                'fields'      => [
                    'from'         => [ 'type' => 'Int',   'description' => 'Start day (inclusive).' ],
                    'to'           => [ 'type' => 'Int',   'description' => 'End day (inclusive).' ],
                    'premium'      => [ 'type' => 'Float', 'description' => 'Display premium amount (KSH when USD conversion is active).' ],
                    'usdPremium'   => [ 'type' => 'Float', 'description' => 'Original USD premium before conversion. Null for non-USD policies.' ],
                    'exchangeRate' => [ 'type' => 'Float', 'description' => 'USD to KSH exchange rate used for this bracket. Zero when not converted.' ],
                ],
            ] );
            $bracket_type_registered = true;
        }

        register_graphql_field( 'Policy', 'policyDayPremiums', [
            'type'        => [ 'list_of' => 'PolicyPremiumBracket' ],
            'description' => 'Premium schedule by trip duration in days.',
            'resolve'     => function ( $post ) {
                $brackets = get_post_meta( $post->databaseId, '_policy_day_premiums', true );
                if ( ! is_array( $brackets ) ) {
                    return [];
                }
                $currency_context = $this->get_policy_currency_context( $post->databaseId );
                return array_map( function ( $b ) use ( $currency_context ) {
                    $raw_premium = floatval( $b['premium'] ?? 0 );
                    return [
                        'from'         => intval( $b['from'] ?? 0 ),
                        'to'           => intval( $b['to'] ?? 0 ),
                        'premium'      => $this->normalize_premium_amount( $raw_premium, $currency_context ),
                        'usdPremium'   => ! empty( $currency_context['convert_to_ksh'] ) ? round( $raw_premium, 2 ) : null,
                        'exchangeRate' => ! empty( $currency_context['convert_to_ksh'] ) ? floatval( $currency_context['rate'] ) : 0.0,
                    ];
                }, array_values( $brackets ) );
            },
        ] );

        // Age bands of the plan's insurer (TICK-07), already filtered to this plan's region.
        static $age_band_type_registered = false;
        if ( ! $age_band_type_registered ) {
            register_graphql_object_type( 'PolicyAgeBand', [
                'description' => 'An insurer age band: price modifier for travellers in an age range.',
                'fields'      => [
                    'minAge'    => [ 'type' => 'Int',     'description' => 'Youngest age in the band (inclusive).' ],
                    'maxAge'    => [ 'type' => 'Int',     'description' => 'Oldest age in the band (inclusive).' ],
                    'type'      => [ 'type' => 'String',  'description' => 'loading (percent up), discount (percent down) or flat (amount added).' ],
                    'value'     => [ 'type' => 'Float',   'description' => 'Percent for loading/discount, amount for flat.' ],
                    'appliesTo' => [ 'type' => 'String',  'description' => 'all, individual (one traveller) or family (with dependants).' ],
                    'covered'   => [ 'type' => 'Boolean', 'description' => 'False means travellers in this band cannot buy this plan.' ],
                ],
            ] );
            $age_band_type_registered = true;
        }

        register_graphql_field( 'Policy', 'policyAgeBands', [
            'type'        => [ 'list_of' => 'PolicyAgeBand' ],
            'description' => 'Active age bands from the plan\'s insurer, in matching order (first match wins).',
            'resolve'     => function ( $post ) {
                return class_exists( 'Maljani_Age_Bands' )
                    ? Maljani_Age_Bands::public_bands_for_policy( (int) $post->databaseId )
                    : [];
            },
        ] );

        // Insurer name resolved from linked insurer_profile post
        register_graphql_field( 'Policy', 'policyInsurerName', [
            'type'        => 'String',
            'description' => 'Display name of the underwriting insurer.',
            'resolve'     => function ( $post ) {
                $insurer_id = get_post_meta( $post->databaseId, '_policy_insurer', true );
                if ( ! $insurer_id ) return '';
                $name = get_post_meta( $insurer_id, '_insurer_name', true );
                return $name ?: get_the_title( $insurer_id );
            },
        ] );

        // Insurer logo URL resolved from linked insurer_profile post
        register_graphql_field( 'Policy', 'policyInsurerLogo', [
            'type'        => 'String',
            'description' => 'Logo URL of the underwriting insurer.',
            'resolve'     => function ( $post ) {
                $insurer_id = get_post_meta( $post->databaseId, '_policy_insurer', true );
                if ( ! $insurer_id ) return '';
                $logo_id = get_post_meta( $insurer_id, '_insurer_logo_id', true );
                if ( $logo_id ) return wp_get_attachment_url( $logo_id );
                return get_post_meta( $insurer_id, '_insurer_logo', true ) ?: '';
            },
        ] );

        // Insurer post ID (so frontend can deep-link to admin/profile pages)
        register_graphql_field( 'Policy', 'policyInsurerDatabaseId', [
            'type'        => 'Int',
            'description' => 'Linked insurer_profile post ID.',
            'resolve'     => function ( $post ) {
                $insurer_id = get_post_meta( $post->databaseId, '_policy_insurer', true );
                return $insurer_id ? intval( $insurer_id ) : 0;
            },
        ] );

        register_graphql_field( 'Policy', 'agentHasInsurerAgreement', [
            'type'        => 'Boolean',
            'description' => 'Whether the authenticated agent has a recorded working agreement with this policy insurer.',
            'resolve'     => function ( $post ) {
                $user = wp_get_current_user();
                if ( ! $user || ! in_array( 'agent', (array) $user->roles, true ) ) return true;

                global $wpdb;
                $agency = $wpdb->get_row( $wpdb->prepare(
                    "SELECT id, insurer_agreement_ids FROM {$wpdb->prefix}maljani_agencies WHERE user_id = %d LIMIT 1",
                    $user->ID
                ) );
                if ( ! $agency ) {
                    $agency_id = intval( get_user_meta( $user->ID, 'agency_id', true ) );
                    if ( $agency_id > 0 ) {
                        $agency = $wpdb->get_row( $wpdb->prepare(
                            "SELECT id, insurer_agreement_ids FROM {$wpdb->prefix}maljani_agencies WHERE id = %d LIMIT 1",
                            $agency_id
                        ) );
                    }
                }
                $stored = $agency ? $agency->insurer_agreement_ids : '';
                $agreement_ids = maybe_unserialize( $stored );
                if ( ! is_array( $agreement_ids ) ) return false;

                $insurer_id = intval( get_post_meta( $post->databaseId, '_policy_insurer', true ) );
                return in_array( $insurer_id, array_map( 'intval', $agreement_ids ), true );
            },
        ] );

        // Insurer bio / profile description
        register_graphql_field( 'Policy', 'policyInsurerBio', [
            'type'        => 'String',
            'description' => 'Brief profile description of the underwriting insurer.',
            'resolve'     => function ( $post ) {
                $insurer_id = get_post_meta( $post->databaseId, '_policy_insurer', true );
                if ( ! $insurer_id ) return '';
                return (string) get_post_meta( $insurer_id, '_insurer_profile', true );
            },
        ] );

        // Insurer website URL
        register_graphql_field( 'Policy', 'policyInsurerWebsite', [
            'type'        => 'String',
            'description' => 'Official website URL of the underwriting insurer.',
            'resolve'     => function ( $post ) {
                $insurer_id = get_post_meta( $post->databaseId, '_policy_insurer', true );
                if ( ! $insurer_id ) return '';
                return (string) get_post_meta( $insurer_id, '_insurer_website', true );
            },
        ] );

        // Insurer LinkedIn URL
        register_graphql_field( 'Policy', 'policyInsurerLinkedin', [
            'type'        => 'String',
            'description' => 'LinkedIn page URL of the underwriting insurer.',
            'resolve'     => function ( $post ) {
                $insurer_id = get_post_meta( $post->databaseId, '_policy_insurer', true );
                if ( ! $insurer_id ) return '';
                return (string) get_post_meta( $insurer_id, '_insurer_linkedin', true );
            },
        ] );

        // Insurer feature image URL
        register_graphql_field( 'Policy', 'policyInsurerFeatureImage', [
            'type'        => 'String',
            'description' => 'Feature image URL of the underwriting insurer.',
            'resolve'     => function ( $post ) {
                $insurer_id = get_post_meta( $post->databaseId, '_policy_insurer', true );
                if ( ! $insurer_id ) return '';
                $img_id = get_post_meta( $insurer_id, '_insurer_feature_img', true );
                if ( $img_id ) return wp_get_attachment_url( $img_id );
                return '';
            },
        ] );

        // ── SUPPLEMENTAL FIELDS MOVING HERE ──────────────────────────────────
        
        // Countries covered — falls back to region defaults
        register_graphql_field( 'Policy', 'policyCountries', [
            'type'        => [ 'list_of' => 'String' ],
            'description' => 'Countries covered by this policy. Falls back to region default when empty.',
            'resolve'     => function ( $post ) {
                $countries = get_post_meta( $post->databaseId, '_policy_countries', true );
                if ( is_array( $countries ) && ! empty( $countries ) ) {
                    return $countries;
                }

                // Fallback: derive country list from the policy_region taxonomy terms
                $terms = wp_get_post_terms( $post->databaseId, 'policy_region', [ 'fields' => 'names' ] );
                if ( is_wp_error( $terms ) || empty( $terms ) ) {
                    return [];
                }

                $result = [];
                foreach ( $terms as $region_name ) {
                    $result = array_merge( $result, $this->countries_for_region( $region_name ) );
                }
                return array_values( array_unique( $result ) );
            },
        ] );

        // User.phone — exposes the phone user-meta via GraphQL
        // Guard: only register if not already registered in this request
        static $phone_field_registered = false;
        if ( ! $phone_field_registered ) {
            register_graphql_field( 'User', 'phone', [
            'type'        => 'String',
            'description' => 'User phone number stored in user meta.',
            'resolve'     => function ( $user ) {
                return get_user_meta( $user->databaseId, 'phone', true ) ?: '';
            },
        ] );
            $phone_field_registered = true;
        } // end if ( ! $phone_field_registered )
    } // end _do_register_graphql_fields

    /**
     * Returns a default country list for a given region slug/name.
     * Used as a fallback when no countries are manually saved on the policy.
     */
    private function countries_for_region( string $region ): array {
        $region = strtolower( trim( $region ) );
        $map = [
            'schengen' => [
                'Austria', 'Belgium', 'Croatia', 'Czech Republic', 'Denmark',
                'Estonia', 'Finland', 'France', 'Germany', 'Greece', 'Hungary',
                'Iceland', 'Italy', 'Latvia', 'Liechtenstein', 'Lithuania',
                'Luxembourg', 'Malta', 'Netherlands', 'Norway', 'Poland',
                'Portugal', 'Slovakia', 'Slovenia', 'Spain', 'Sweden', 'Switzerland',
            ],
            'europe' => [
                'Austria', 'Belgium', 'Croatia', 'Czech Republic', 'Denmark',
                'Estonia', 'Finland', 'France', 'Germany', 'Greece', 'Hungary',
                'Iceland', 'Ireland', 'Italy', 'Latvia', 'Liechtenstein',
                'Lithuania', 'Luxembourg', 'Malta', 'Netherlands', 'Norway',
                'Poland', 'Portugal', 'Romania', 'Slovakia', 'Slovenia',
                'Spain', 'Sweden', 'Switzerland', 'United Kingdom',
            ],
            'africa' => [
                'Kenya', 'Uganda', 'Tanzania', 'Rwanda', 'Ethiopia', 'Ghana',
                'Nigeria', 'South Africa', 'Egypt', 'Morocco', 'Senegal',
                'Côte d\'Ivoire', 'Cameroon', 'Zimbabwe', 'Zambia', 'Mozambique',
                'Angola', 'Namibia', 'Botswana', 'Malawi', 'Madagascar',
            ],
            'east africa' => [
                'Kenya', 'Uganda', 'Tanzania', 'Rwanda', 'Burundi',
                'South Sudan', 'Ethiopia', 'Somalia', 'Eritrea',
            ],
            'worldwide' => [ 'Worldwide' ],
            'global'    => [ 'Worldwide' ],
            'asia'      => [
                'China', 'Japan', 'India', 'South Korea', 'Thailand',
                'Vietnam', 'Indonesia', 'Malaysia', 'Philippines', 'Singapore',
                'UAE', 'Saudi Arabia', 'Qatar', 'Turkey', 'Israel',
            ],
            'americas'  => [
                'United States', 'Canada', 'Mexico', 'Brazil', 'Argentina',
                'Colombia', 'Chile', 'Peru',
            ],
        ];

        $region_normalised = str_replace( '-', ' ', $region );
        foreach ( $map as $key => $countries ) {
            if ( strpos( $region_normalised, $key ) !== false || strpos( $key, $region_normalised ) !== false ) {
                return $countries;
            }
        }
        return [];
    }

    public function add_meta_boxes() {
        add_meta_box('policy_details', 'Policy Details', [$this, 'render_meta_box'], 'policy', 'normal', 'default');
    }

    // ── Meta box render ──────────────────────────────────────────────────────
    public function render_meta_box($post) {
        wp_nonce_field('policy_meta_box', 'policy_meta_box_nonce');

        $insurer_id      = get_post_meta($post->ID, '_policy_insurer',        true);
        $description     = get_post_meta($post->ID, '_policy_description',    true);
        $cover_details   = get_post_meta($post->ID, '_policy_cover_details',  true);
        $benefits        = get_post_meta($post->ID, '_policy_benefits',       true);
        $not_covered     = get_post_meta($post->ID, '_policy_not_covered',    true);
        $day_premiums    = get_post_meta($post->ID, '_policy_day_premiums',   true);
        $feature_img_id  = get_post_meta($post->ID, '_policy_feature_img',   true);
        $feature_img_url = $feature_img_id ? wp_get_attachment_url($feature_img_id) : '';
        $feature_tags    = get_post_meta($post->ID, '_policy_feature_tags',   true);
        $currency        = get_post_meta($post->ID, '_policy_currency',       true) ?: 'KES';
        $payment_details = get_post_meta($post->ID, '_policy_payment_details',true);
        $saved_countries = get_post_meta($post->ID, '_policy_countries',      true);
        $countries_json  = is_array($saved_countries) ? json_encode($saved_countries) : '[]';

        // Flexible fee fields (aggregator comm + agency comm only — service fee is global)
        $agg_type = get_post_meta($post->ID, '_policy_aggregator_comm_type',  true) ?: 'percent';
        $agg_val  = get_post_meta($post->ID, '_policy_aggregator_comm_value', true);
        if ($agg_val === '') $agg_val = get_post_meta($post->ID, '_policy_aggregator_comm_pct', true) ?: '0';

        $agn_type = get_post_meta($post->ID, '_policy_agency_comm_type',  true) ?: 'percent';
        $agn_val  = get_post_meta($post->ID, '_policy_agency_comm_value', true);
        if ($agn_val === '') $agn_val = get_post_meta($post->ID, '_policy_agency_comm_pct', true) ?: '0';

        $insurers = get_posts(['post_type' => 'insurer_profile', 'numberposts' => -1]);
        $regions  = get_terms(['taxonomy' => 'policy_region', 'hide_empty' => false]);
        $types    = get_terms(['taxonomy' => 'policy_type', 'hide_empty' => false]);
        $current_regions = wp_get_post_terms($post->ID, 'policy_region', ['fields' => 'ids']);
        $current_types   = wp_get_post_terms($post->ID, 'policy_type', ['fields' => 'ids']);

        ob_start();
        ?>
<style>
/* ── Policy CPT — modern minimalist metabox ─────────────────── */
#policy_details { padding: 0; }
#policy_details .inside { padding: 0; margin: 0; }

.mj-cpt-shell {
    display: flex;
    min-height: 520px;
    font-family: -apple-system, BlinkMacSystemFont, 'Inter', 'Segoe UI', sans-serif;
    font-size: 13px;
    color: #1e293b;
}

/* ── Sidebar ── */
.mj-cpt-nav {
    width: 180px;
    flex-shrink: 0;
    background: #f8fafc;
    border-right: 1px solid #e2e8f0;
    padding: 16px 0;
    display: flex;
    flex-direction: column;
    gap: 2px;
}
.mj-cpt-nav-btn {
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 10px 18px;
    cursor: pointer;
    border: none;
    background: none;
    width: 100%;
    text-align: left;
    font-size: 13px;
    font-weight: 500;
    color: #475569;
    border-left: 3px solid transparent;
    transition: background 0.15s, color 0.15s, border-color 0.15s;
    border-radius: 0;
    line-height: 1.4;
}
.mj-cpt-nav-btn:hover {
    background: rgba(79,70,229,.06);
    color: #4f46e5;
}
.mj-cpt-nav-btn.active {
    background: rgba(79,70,229,.08);
    color: #4f46e5;
    font-weight: 700;
    border-left-color: #4f46e5;
}
.mj-cpt-nav-btn .nav-icon {
    font-size: 16px;
    line-height: 1;
    opacity: .75;
}
.mj-cpt-nav-btn.active .nav-icon { opacity: 1; }

/* ── Content panels ── */
.mj-cpt-panels {
    flex: 1;
    padding: 24px 28px;
    overflow: auto;
}
.mj-panel { display: none; }
.mj-panel.active {
    display: block;
    animation: mjSlide .2s ease;
}
@keyframes mjSlide {
    from { opacity: 0; transform: translateY(6px); }
    to   { opacity: 1; transform: translateY(0); }
}

/* ── Panel header ── */
.mj-panel-title {
    font-size: 15px;
    font-weight: 700;
    color: #0f172a;
    margin: 0 0 20px;
    padding-bottom: 12px;
    border-bottom: 1px solid #e2e8f0;
    display: flex;
    align-items: center;
    gap: 8px;
}
.mj-panel-title::before {
    content: attr(data-icon);
    font-size: 18px;
    line-height: 1;
}

/* ── Field groups ── */
.mj-field { margin-bottom: 20px; }
.mj-field label {
    display: block;
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .5px;
    color: #64748b;
    margin-bottom: 7px;
}
.mj-field .hint {
    display: block;
    font-size: 11px;
    color: #94a3b8;
    margin-top: 5px;
    font-weight: 400;
    text-transform: none;
    letter-spacing: 0;
}

.mj-in {
    width: 100%;
    padding: 9px 13px;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #fff;
    font-size: 13px;
    color: #1e293b;
    transition: border-color .15s, box-shadow .15s;
    box-sizing: border-box;
}
.mj-in:focus {
    border-color: #4f46e5;
    outline: none;
    box-shadow: 0 0 0 3px rgba(79,70,229,.1);
}
select.mj-in { padding-right: 30px; }
textarea.mj-in { resize: vertical; }

/* ── 2-col grid ── */
.mj-row-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; }
.mj-row-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 14px; }

/* ── Region inline add ── */
.mj-region-wrap { display: flex; gap: 8px; }
.mj-region-wrap .mj-in { flex: 1; }
.mj-region-wrap button { flex-shrink: 0; }

/* ── Fee toggle ── */
.mj-fee-card {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 16px 18px;
}
.mj-fee-card h4 {
    margin: 0 0 12px;
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .5px;
    color: #475569;
}
.mj-toggle {
    display: inline-flex;
    border: 1px solid #e2e8f0;
    border-radius: 6px;
    overflow: hidden;
    margin-bottom: 10px;
}
.mj-toggle input[type=radio] {
    position: absolute;
    opacity: 0;
    width: 0;
    height: 0;
}
.mj-toggle label {
    padding: 6px 14px;
    cursor: pointer;
    font-size: 12px;
    font-weight: 600;
    color: #64748b;
    background: #f8fafc;
    transition: background .12s, color .12s;
    margin: 0;
    text-transform: none;
    letter-spacing: 0;
    display: flex;
    align-items: center;
    gap: 4px;
}
.mj-toggle input[type=radio]:checked + label {
    background: #4f46e5;
    color: #fff;
}
.mj-toggle label:not(:last-child) { border-right: 1px solid #e2e8f0; }

/* ── Premium bracket table ── */
.mj-bracket-tbl {
    width: 100%;
    border-collapse: collapse;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    overflow: hidden;
    background: #fff;
}
.mj-bracket-tbl thead { background: #f8fafc; }
.mj-bracket-tbl th {
    padding: 10px 12px;
    text-align: left;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .5px;
    color: #64748b;
    border-bottom: 1px solid #e2e8f0;
}
.mj-bracket-tbl td {
    padding: 8px 10px;
    border-top: 1px solid #f1f5f9;
}
.mj-bracket-tbl td input.mj-in { padding: 7px 10px; font-size: 13px; }
.mj-bracket-tbl tr:first-child td { border-top: none; }

/* ── Buttons ── */
.mj-btn {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 8px 16px;
    border-radius: 7px;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    border: 1px solid;
    transition: background .15s, transform .1s;
    text-decoration: none;
}
.mj-btn:active { transform: translateY(1px); }
.mj-btn-primary { background: #4f46e5; color: #fff; border-color: #4f46e5; }
.mj-btn-primary:hover { background: #4338ca; color: #fff; border-color: #4338ca; }
.mj-btn-ghost { background: #f1f5f9; color: #475569; border-color: #e2e8f0; }
.mj-btn-ghost:hover { background: #e2e8f0; }
.mj-btn-icon { padding: 6px 10px; font-size: 14px; }

/* ── Image uploader ── */
.mj-img-box {
    width: 110px;
    height: 150px;
    border: 2px dashed #cbd5e1;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f8fafc;
    overflow: hidden;
    margin-bottom: 10px;
    cursor: pointer;
    transition: border-color .15s;
}
.mj-img-box:hover { border-color: #4f46e5; }
.mj-img-box img { width: 100%; height: 100%; object-fit: cover; }
.mj-img-box .placeholder { font-size: 32px; color: #cbd5e1; }

/* ── Accessibility focus ── */
.mj-cpt-nav-btn:focus-visible,
.mj-btn:focus-visible,
.mj-in:focus-visible {
    outline: 2px solid #4f46e5;
    outline-offset: 2px;
}
</style>

<div class="mj-cpt-shell" role="main">

    <!-- Sidebar navigation -->
    <nav class="mj-cpt-nav" aria-label="Policy sections">
        <?php
        $tabs = [
            ['id' => 'basic',      'icon' => '🗂️',  'label' => 'Basic Info'],
            ['id' => 'countries',  'icon' => '🌍',  'label' => 'Countries'],
            ['id' => 'coverage',   'icon' => '🛡️',  'label' => 'Coverage'],
            ['id' => 'pricing',    'icon' => '💲',  'label' => 'Pricing'],
            ['id' => 'media',      'icon' => '🖼️',  'label' => 'Media & Notes'],
        ];
        foreach ($tabs as $i => $t):
        ?>
        <button type="button"
                class="mj-cpt-nav-btn<?php echo $i === 0 ? ' active' : ''; ?>"
                data-panel="<?php echo esc_attr($t['id']); ?>"
                aria-selected="<?php echo $i === 0 ? 'true' : 'false'; ?>"
                aria-controls="mjp-<?php echo esc_attr($t['id']); ?>"
                role="tab">
            <span class="nav-icon" aria-hidden="true"><?php echo $t['icon']; ?></span>
            <?php echo esc_html($t['label']); ?>
        </button>
        <?php endforeach; ?>
    </nav>

    <!-- Panels -->
    <div class="mj-cpt-panels">

        <!-- ── Basic Info ────────────────────────────────────── -->
        <div id="mjp-basic" class="mj-panel active" role="tabpanel" aria-labelledby="tab-basic">
            <h2 class="mj-panel-title" data-icon="🗂️">Basic Information</h2>

            <div class="mj-field">
                <label for="policy_insurer">Assigned Insurer</label>
                <select id="policy_insurer" name="policy_insurer" class="mj-in" aria-required="true">
                    <option value="">— Select Insurer —</option>
                    <?php foreach ($insurers as $ins):?>
                        <option value="<?php echo $ins->ID;?>" <?php selected($insurer_id, $ins->ID);?>><?php echo esc_html($ins->post_title);?></option>
                    <?php endforeach;?>
                </select>
            </div>

            <div class="mj-field">
                <label for="policy_description">Marketing Hook</label>
                <input id="policy_description" type="text" name="policy_description"
                       value="<?php echo esc_attr($description);?>"
                       class="mj-in"
                       placeholder="e.g. Best coverage for European travel"
                       aria-describedby="desc-hint">
                <span id="desc-hint" class="hint">Short tagline shown on the policy card.</span>
            </div>

            <div class="mj-field">
                <label for="policy_feature_tags">Thumbnail Feature Tags</label>
                <input id="policy_feature_tags" type="text" name="policy_feature_tags"
                       value="<?php echo esc_attr($feature_tags);?>"
                       class="mj-in"
                       placeholder="e.g. Medical $100K, Baggage $2K, Flight Delay"
                       aria-describedby="tags-hint">
                <span id="tags-hint" class="hint">Comma-separated tags shown on the policy card thumbnail.</span>
            </div>

            <div class="mj-field">
                <label for="policy_region_select">Primary Region</label>
                <div class="mj-region-wrap">
                    <select id="policy_region_select" name="policy_region" class="mj-in">
                        <option value="">— Select Region —</option>
                        <?php foreach ($regions as $reg):?>
                            <option value="<?php echo $reg->term_id;?>" <?php echo in_array($reg->term_id, $current_regions) ? 'selected' : '';?>>
                                <?php echo esc_html($reg->name);?>
                            </option>
                        <?php endforeach;?>
                    </select>
                    <input type="text" id="new_policy_region"
                           placeholder="Quick-add region…"
                           class="mj-in"
                           aria-label="New region name"
                           style="max-width:180px">
                    <button type="button" id="add_policy_region" class="mj-btn mj-btn-primary">Add</button>
                </div>
            </div>

            <div class="mj-field">
                <label for="policy_type_select">Insurance Type (Category)</label>
                <div class="mj-region-wrap">
                    <select id="policy_type_select" name="policy_type" class="mj-in">
                        <option value="">— Select Type —</option>
                        <?php foreach ($types as $type):?>
                            <option value="<?php echo $type->term_id;?>" <?php echo in_array($type->term_id, $current_types) ? 'selected' : '';?>>
                                <?php echo esc_html($type->name);?>
                            </option>
                        <?php endforeach;?>
                    </select>
                    <input type="text" id="new_policy_type"
                           placeholder="Quick-add type…"
                           class="mj-in"
                           aria-label="New insurance type name"
                           style="max-width:180px">
                    <button type="button" id="add_policy_type" class="mj-btn mj-btn-primary">Add</button>
                </div>
            </div>
        </div>

        <!-- ── Countries ─────────────────────────────────────── -->
        <div id="mjp-countries" class="mj-panel" role="tabpanel" aria-labelledby="tab-countries">
            <h2 class="mj-panel-title" data-icon="🌍">Countries Covered</h2>

            <!-- Preset buttons -->
            <div class="mj-field">
                <label>Quick Fill Presets</label>
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <button type="button" class="mj-btn mj-btn-primary" id="preset-schengen">🇪🇺 Schengen Zone</button>
                    <button type="button" class="mj-btn mj-btn-ghost"   id="preset-worldwide">🌐 Worldwide</button>
                    <button type="button" class="mj-btn mj-btn-ghost"   id="preset-africa">🌍 Africa</button>
                    <button type="button" class="mj-btn mj-btn-ghost"   id="preset-clear">✕ Clear All</button>
                </div>
            </div>

            <!-- Manual add -->
            <div class="mj-field">
                <label for="country-add-input">Add Country</label>
                <div style="display:flex;gap:8px">
                    <input type="text" id="country-add-input" class="mj-in" placeholder="e.g. France, Germany…" list="country-datalist" autocomplete="off">
                    <datalist id="country-datalist"></datalist>
                    <button type="button" class="mj-btn mj-btn-primary" id="country-add-btn">+ Add</button>
                </div>
                <span class="hint">Type a country name or use a preset above. Countries appear as tags below.</span>
            </div>

            <!-- Tags display -->
            <div class="mj-field">
                <label>Selected Countries <span id="country-count" style="font-weight:400;color:#94a3b8">(0)</span></label>
                <div id="country-tags" style="display:flex;flex-wrap:wrap;gap:8px;min-height:44px;padding:10px;border:1px solid #e2e8f0;border-radius:8px;background:#f8fafc"></div>
            </div>

            <!-- Hidden serialised field -->
            <input type="hidden" name="policy_countries" id="policy-countries-hidden" value="<?php echo esc_attr($countries_json); ?>">

            <p style="font-size:11px;color:#94a3b8;background:#fff;border:1px solid #e2e8f0;border-radius:6px;padding:8px 10px;margin-top:4px">
                ℹ️ Countries are shown in the quote flow so clients can verify their destination is covered. For <strong>Schengen</strong> policies, use the preset to auto-fill all 27 member states.
            </p>
        </div>

        <!-- ── Coverage ──────────────────────────────────────── -->
        <div id="mjp-coverage" class="mj-panel" role="tabpanel" aria-labelledby="tab-coverage">
            <h2 class="mj-panel-title" data-icon="🛡️">Coverage &amp; Benefits</h2>

            <div class="mj-field">
                <label>Coverage Details</label>
                <?php wp_editor($cover_details, 'policy_cover_details', ['textarea_rows' => 8, 'media_buttons' => false]);?>
            </div>
            <div class="mj-field" style="margin-top:24px">
                <label>Included Benefits</label>
                <?php wp_editor($benefits, 'policy_benefits', ['textarea_rows' => 8, 'media_buttons' => false]);?>
            </div>
            <div class="mj-field" style="margin-top:24px">
                <label>What is NOT Covered</label>
                <?php wp_editor($not_covered, 'policy_not_covered', ['textarea_rows' => 5, 'media_buttons' => false]);?>
            </div>
        </div>

        <!-- ── Pricing ───────────────────────────────────────── -->
        <div id="mjp-pricing" class="mj-panel" role="tabpanel" aria-labelledby="tab-pricing">
            <h2 class="mj-panel-title" data-icon="💲">Pricing Structure</h2>

            <div class="mj-field">
                <label for="policy_currency">Display Currency</label>
                <select id="policy_currency" name="policy_currency" class="mj-in" style="max-width:200px">
                    <option value="KES" <?php selected($currency,'KES');?>>KES — Kenyan Shilling</option>
                    <option value="KSH" <?php selected($currency,'KSH');?>>KSH — KSH (legacy)</option>
                    <option value="USD" <?php selected($currency,'USD');?>>USD — US Dollar</option>
                    <option value="EUR" <?php selected($currency,'EUR');?>>EUR — Euro</option>
                </select>
            </div>

            <!-- Commission settings — only aggregator and agency, NO service fee -->
            <div class="mj-row-2" style="margin-bottom:22px">
                <?php
                $fees = [
                    ['id'=>'agg', 'type_name'=>'aggregator_comm_type', 'val_name'=>'aggregator_comm_value',
                     'type'=>$agg_type, 'val'=>$agg_val, 'label'=>'Aggregator Commission',
                     'hint'=>'What the insurer pays Maljani.'],
                    ['id'=>'agn', 'type_name'=>'agency_comm_type',      'val_name'=>'agency_comm_value',
                     'type'=>$agn_type, 'val'=>$agn_val, 'label'=>'Agency Commission',
                     'hint'=>'Paid to agency by insurer (tracked only).'],
                ];
                foreach ($fees as $f):
                    $pct_id = $f['id'].'_pct';
                    $fix_id = $f['id'].'_fix';
                ?>
                <div class="mj-fee-card">
                    <h4><?php echo esc_html($f['label']);?></h4>
                    <div role="group" aria-label="<?php echo esc_attr($f['label'].' type');?>">
                        <div class="mj-toggle">
                            <input type="radio" id="<?php echo $pct_id;?>"
                                   name="<?php echo $f['type_name'];?>"
                                   value="percent"
                                   <?php checked($f['type'],'percent');?>>
                            <label for="<?php echo $pct_id;?>">% Percent</label>
                            <input type="radio" id="<?php echo $fix_id;?>"
                                   name="<?php echo $f['type_name'];?>"
                                   value="fixed"
                                   <?php checked($f['type'],'fixed');?>>
                            <label for="<?php echo $fix_id;?>">Fixed $</label>
                        </div>
                    </div>
                    <input type="number"
                           name="<?php echo $f['val_name'];?>"
                           value="<?php echo esc_attr($f['val']);?>"
                           step="0.01" min="0"
                           class="mj-in"
                           placeholder="0.00"
                           aria-label="<?php echo esc_attr($f['label'].' value');?>">
                    <span class="hint" style="display:block;margin-top:6px"><?php echo esc_html($f['hint']);?></span>
                    <p style="font-size:11px;color:#94a3b8;margin:8px 0 0;background:#fff;border-radius:6px;padding:6px 8px;border:1px solid #e2e8f0">
                        ℹ️ <em>Client service fee is configured globally in <a href="<?php echo esc_url(admin_url('admin.php?page=maljani_settings'));?>">Settings → Global Fees</a>.</em>
                    </p>
                </div>
                <?php endforeach;?>
            </div>

            <!-- Day-premium brackets -->
            <div class="mj-field">
                <label>Pricing Rules <span style="font-weight:400;color:#94a3b8">(by trip duration)</span></label>
                <table class="mj-bracket-tbl" id="day-premium-table">
                    <thead>
                        <tr>
                            <th scope="col">Min Days</th>
                            <th scope="col">Max Days</th>
                            <th scope="col">Premium Amount</th>
                            <th scope="col"><span class="screen-reader-text">Remove</span></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!empty($day_premiums)): foreach ($day_premiums as $row):?>
                        <tr>
                            <td><input type="number" name="day_premium_from[]"   value="<?php echo esc_attr($row['from']);?>"    class="mj-in" aria-label="Min days"></td>
                            <td><input type="number" name="day_premium_to[]"     value="<?php echo esc_attr($row['to']);?>"      class="mj-in" aria-label="Max days"></td>
                            <td><input type="number" name="day_premium_amount[]" value="<?php echo esc_attr($row['premium']);?>" class="mj-in" step="0.01" aria-label="Premium amount"></td>
                            <td><button type="button" class="remove-row mj-btn mj-btn-ghost mj-btn-icon" aria-label="Remove row">×</button></td>
                        </tr>
                    <?php endforeach; else:?>
                        <tr>
                            <td><input type="number" name="day_premium_from[]"   value="1"    class="mj-in" aria-label="Min days"></td>
                            <td><input type="number" name="day_premium_to[]"     value="30"   class="mj-in" aria-label="Max days"></td>
                            <td><input type="number" name="day_premium_amount[]" value="0.00" class="mj-in" step="0.01" aria-label="Premium amount"></td>
                            <td><button type="button" class="remove-row mj-btn mj-btn-ghost mj-btn-icon" aria-label="Remove row">×</button></td>
                        </tr>
                    <?php endif;?>
                    </tbody>
                </table>
                <button type="button" id="add-day-premium-row" class="mj-btn mj-btn-primary" style="margin-top:12px;width:100%;justify-content:center">
                    + Add Duration Bracket
                </button>
            </div>
        </div>

        <!-- ── Media & Notes ─────────────────────────────────── -->
        <div id="mjp-media" class="mj-panel" role="tabpanel" aria-labelledby="tab-media">
            <h2 class="mj-panel-title" data-icon="🖼️">Media &amp; Notes</h2>

            <div class="mj-field">
                <label>Policy Feature Image</label>
                <div class="mj-img-box" id="policy_feature_img_preview_container"
                     role="button" aria-label="Upload feature image" tabindex="0">
                    <?php if ($feature_img_url):?>
                        <img src="<?php echo esc_url($feature_img_url);?>"
                             id="policy_feature_img_preview"
                             alt="Policy feature image">
                    <?php else:?>
                        <span class="placeholder" aria-hidden="true">🖼️</span>
                    <?php endif;?>
                </div>
                <input type="hidden" name="policy_feature_img" id="policy_feature_img" value="<?php echo esc_attr($feature_img_id);?>">
                <div style="display:flex;gap:8px">
                    <button type="button" class="mj-btn mj-btn-primary" id="upload_policy_feature_img">Select Image</button>
                    <button type="button" class="mj-btn mj-btn-ghost" id="remove_policy_feature_img">Remove</button>
                </div>
            </div>

            <div class="mj-field" style="margin-top:20px">
                <label for="policy_payment_details">Internal Notes <span style="font-weight:400;color:#94a3b8">(private)</span></label>
                <textarea id="policy_payment_details"
                          name="policy_payment_details"
                          class="mj-in"
                          rows="5"
                          placeholder="Underwriting notes, payment instructions…"><?php echo esc_textarea($payment_details);?></textarea>
            </div>
        </div>

    </div><!-- /panels -->
</div><!-- /shell -->

<script>
(function() {
    // Tab navigation
    document.querySelectorAll('.mj-cpt-nav-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var id = this.dataset.panel;
            document.querySelectorAll('.mj-cpt-nav-btn').forEach(function(b) {
                b.classList.remove('active');
                b.setAttribute('aria-selected','false');
            });
            document.querySelectorAll('.mj-panel').forEach(function(p) {
                p.classList.remove('active');
            });
            this.classList.add('active');
            this.setAttribute('aria-selected','true');
            var panel = document.getElementById('mjp-' + id);
            if (panel) panel.classList.add('active');
        });
        // Keyboard: arrow keys
        btn.addEventListener('keydown', function(e) {
            var btns = Array.from(document.querySelectorAll('.mj-cpt-nav-btn'));
            var idx  = btns.indexOf(this);
            if (e.key === 'ArrowDown' && idx < btns.length - 1) { e.preventDefault(); btns[idx+1].focus(); btns[idx+1].click(); }
            if (e.key === 'ArrowUp'   && idx > 0)               { e.preventDefault(); btns[idx-1].focus(); btns[idx-1].click(); }
        });
    });
    // Click on image preview box opens uploader
    var imgBox = document.getElementById('policy_feature_img_preview_container');
    if (imgBox) {
        imgBox.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                document.getElementById('upload_policy_feature_img').click();
            }
        });
    }
})();
</script>
        <?php
        echo ob_get_clean();
    }

    // ── Save ─────────────────────────────────────────────────────────────────
    public function save_meta_boxes($post_id) {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (!isset($_POST['policy_meta_box_nonce']) || !wp_verify_nonce($_POST['policy_meta_box_nonce'], 'policy_meta_box')) return;
        if (!current_user_can('edit_post', $post_id)) return;

        // Countries covered
        if (isset($_POST['policy_countries'])) {
            $raw_countries = $_POST['policy_countries'];
            if (is_array($raw_countries)) {
                $countries = array_map('sanitize_text_field', $raw_countries);
            } else {
                // comma-separated string fallback
                $countries = array_filter(array_map('trim', explode(',', sanitize_textarea_field($raw_countries))));
            }
            update_post_meta($post_id, '_policy_countries', array_values($countries));
        }

        $text_fields = [
            'policy_insurer'      => ['meta' => '_policy_insurer',       'fn' => 'intval'],
            'policy_description'  => ['meta' => '_policy_description',   'fn' => 'sanitize_text_field'],
            'policy_feature_tags' => ['meta' => '_policy_feature_tags',  'fn' => 'sanitize_text_field'],
            'policy_currency'     => ['meta' => '_policy_currency',      'fn' => 'sanitize_text_field'],
        ];
        foreach ($text_fields as $post_key => $cfg) {
            if (isset($_POST[$post_key])) {
                $val = $cfg['fn'] === 'intval' ? intval($_POST[$post_key]) : sanitize_text_field($_POST[$post_key]);
                update_post_meta($post_id, $cfg['meta'], $val);
            }
        }
        foreach (['policy_cover_details','policy_benefits','policy_not_covered','policy_payment_details'] as $key) {
            if (isset($_POST[$key])) update_post_meta($post_id, '_'.$key, wp_kses_post($_POST[$key]));
        }

        // Day premium brackets
        $premiums = [];
        if (isset($_POST['day_premium_from'], $_POST['day_premium_to'], $_POST['day_premium_amount'])) {
            foreach ($_POST['day_premium_from'] as $i => $from) {
                $to  = $_POST['day_premium_to'][$i]     ?? '';
                $amt = $_POST['day_premium_amount'][$i] ?? '';
                if ($from !== '' && $to !== '' && $amt !== '') {
                    $premiums[] = ['from' => intval($from), 'to' => intval($to), 'premium' => floatval($amt)];
                }
            }
        }
        update_post_meta($post_id, '_policy_day_premiums', $premiums);

        // Flexible fee fields (aggregator + agency only)
        $fee_fields = [
            ['type_key'=>'_policy_aggregator_comm_type','val_key'=>'_policy_aggregator_comm_value','type_post'=>'aggregator_comm_type','val_post'=>'aggregator_comm_value'],
            ['type_key'=>'_policy_agency_comm_type',    'val_key'=>'_policy_agency_comm_value',    'type_post'=>'agency_comm_type',    'val_post'=>'agency_comm_value'],
        ];
        foreach ($fee_fields as $f) {
            if (isset($_POST[$f['type_post']])) {
                $type = in_array($_POST[$f['type_post']], ['percent','fixed']) ? $_POST[$f['type_post']] : 'percent';
                update_post_meta($post_id, $f['type_key'], $type);
            }
            if (isset($_POST[$f['val_post']])) {
                update_post_meta($post_id, $f['val_key'], floatval($_POST[$f['val_post']]));
            }
        }

        if (isset($_POST['policy_feature_img'])) {
            update_post_meta($post_id, '_policy_feature_img', intval($_POST['policy_feature_img']));
        }
        if (isset($_POST['policy_region'])) {
            wp_set_post_terms($post_id, [intval($_POST['policy_region'])], 'policy_region');
            update_post_meta($post_id, '_policy_region', intval($_POST['policy_region']));
        }
        if (isset($_POST['policy_type'])) {
            wp_set_post_terms($post_id, [intval($_POST['policy_type'])], 'policy_type');
            update_post_meta($post_id, '_policy_type', intval($_POST['policy_type']));
        }
    }

    // ── Scripts ───────────────────────────────────────────────────────────────
    public function enqueue_admin_scripts($hook) {
        if ($hook !== 'post.php' && $hook !== 'post-new.php') return;
        wp_enqueue_media();
        wp_enqueue_script(
            'policy-admin-js',
            plugin_dir_url(__FILE__) . 'js/policy-admin.js',
            ['jquery'],
            null,
            true
        );
        wp_localize_script('policy-admin-js', 'policyAdmin', [
            'nonce'    => wp_create_nonce('add_policy_region_nonce'),
            'security' => wp_create_nonce('add_policy_region_nonce'),
            'regionNonce' => wp_create_nonce('add_policy_region_nonce'),
            'typeNonce' => wp_create_nonce('add_policy_type_nonce'),
            'ajaxurl'  => admin_url('admin-ajax.php'),
            'ajax_url' => admin_url('admin-ajax.php'),
        ]);
    }

    // ── AJAX: add region ──────────────────────────────────────────────────────
    public function ajax_add_policy_region() {
        if (!current_user_can('edit_posts')) wp_send_json_error('Insufficient permissions');
        if (!wp_verify_nonce($_POST['security'], 'add_policy_region_nonce')) wp_send_json_error('Invalid nonce');
        $region = sanitize_text_field($_POST['region'] ?? '');
        if (!$region) wp_send_json_error('Region name is required');
        $term = wp_insert_term($region, 'policy_region');
        if (!is_wp_error($term)) {
            wp_send_json_success(['term_id' => $term['term_id'], 'name' => $region]);
        } else {
            wp_send_json_error('Error: ' . $term->get_error_message());
        }
    }

    public function ajax_add_policy_type() {
        if (!current_user_can('edit_posts')) wp_send_json_error('Insufficient permissions');
        if (!wp_verify_nonce($_POST['security'], 'add_policy_type_nonce')) wp_send_json_error('Invalid nonce');
        $type = sanitize_text_field($_POST['type'] ?? '');
        if (!$type) wp_send_json_error('Insurance type name is required');
        $term = wp_insert_term($type, 'policy_type');
        if (!is_wp_error($term)) {
            wp_send_json_success(['term_id' => $term['term_id'], 'name' => $type]);
        } else {
            wp_send_json_error('Error: ' . $term->get_error_message());
        }
    }
}
