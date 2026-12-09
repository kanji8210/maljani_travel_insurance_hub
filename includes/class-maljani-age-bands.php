<?php
/**
 * Insurer age bands (TICK-07, Tab "Age Bands").
 *
 * Pricing chain for one traveller:
 *   1. base  = plan's day-bracket price (plan already fixes region; brackets fix days)
 *   2. age   = first active band that matches the traveller's age on departure,
 *              the sale type (individual = 1 traveller, family = with dependants)
 *              and the plan's region. Loading %, discount % or flat KES.
 *              A matching band marked "not covered" refuses the sale.
 *   (3. add-ons and 4. statutory levy come in a later step.)
 *
 * No bands, or no matching band, means the base price is used unchanged.
 *
 * Stored as post meta _insurer_age_bands on the insurer_profile post.
 */
if (!defined('ABSPATH')) exit;

class Maljani_Age_Bands {

    const META_KEY = '_insurer_age_bands';
    const TYPES    = ['loading', 'discount', 'flat'];
    const APPLIES  = ['all', 'individual', 'family'];

    /** Clean and sort bands from raw input (form post or stored meta). */
    public static function sanitize($raw): array {
        $bands = [];
        if (!is_array($raw)) return $bands;
        foreach ($raw as $row) {
            if (!is_array($row)) continue;
            $min = (isset($row['min']) && $row['min'] !== '') ? max(0, intval($row['min'])) : null;
            $max = (isset($row['max']) && $row['max'] !== '') ? max(0, intval($row['max'])) : null;
            if ($min === null && $max === null) continue;
            if ($min === null) $min = 0;
            if ($max === null) $max = 150;
            if ($max < $min) { $t = $min; $min = $max; $max = $t; }

            $type = in_array($row['type'] ?? '', self::TYPES, true) ? $row['type'] : 'loading';
            $value = max(0, floatval($row['value'] ?? 0));
            if ($type === 'discount') $value = min(100, $value);

            $applies = in_array($row['applies_to'] ?? '', self::APPLIES, true) ? $row['applies_to'] : 'all';
            $regions = array_values(array_unique(array_filter(array_map('intval', (array) ($row['regions'] ?? [])))));

            $bands[] = [
                'min'        => $min,
                'max'        => $max,
                'type'       => $type,
                'value'      => round($value, 2),
                'applies_to' => $applies,
                'regions'    => $regions,
                'active'     => !empty($row['active']),
                'covered'    => !empty($row['covered']),
            ];
        }
        usort($bands, function ($a, $b) {
            return [$a['min'], $a['max']] <=> [$b['min'], $b['max']];
        });
        return $bands;
    }

    public static function get_bands(int $insurer_id): array {
        if ($insurer_id <= 0) return [];
        return self::sanitize(get_post_meta($insurer_id, self::META_KEY, true));
    }

    public static function get_bands_for_policy(int $policy_id): array {
        return self::get_bands(intval(get_post_meta($policy_id, '_policy_insurer', true)));
    }

    /** policy_region term IDs of a plan. */
    public static function policy_region_ids(int $policy_id): array {
        $ids = wp_get_post_terms($policy_id, 'policy_region', ['fields' => 'ids']);
        return is_wp_error($ids) ? [] : array_map('intval', $ids);
    }

    /** Age in whole years on $on_date (defaults to today). Null if the DOB can't be read. */
    public static function age_on($dob, $on_date = null): ?int {
        if (empty($dob)) return null;
        try {
            $birth = new DateTime((string) $dob);
            $on    = new DateTime($on_date ? (string) $on_date : 'today');
        } catch (\Exception $e) {
            return null;
        }
        if ($birth > $on) return null;
        return (int) $birth->diff($on)->y;
    }

    /** First active band matching age, sale type and region; null if none. */
    public static function match_band(array $bands, ?int $age, string $sale_type, array $region_ids): ?array {
        if ($age === null) return null;
        foreach ($bands as $band) {
            if (empty($band['active'])) continue;
            if ($age < $band['min'] || $age > $band['max']) continue;
            if ($band['applies_to'] !== 'all' && $band['applies_to'] !== $sale_type) continue;
            if (!empty($band['regions']) && !array_intersect($band['regions'], $region_ids)) continue;
            return $band;
        }
        return null;
    }

    /** Apply a band's modifier to a base per-traveller price. */
    public static function apply(float $base, ?array $band): float {
        if (!$band) return $base;
        switch ($band['type']) {
            case 'discount': $price = $base * (1 - $band['value'] / 100); break;
            case 'flat':     $price = $base + $band['value'];             break;
            default:         $price = $base * (1 + $band['value'] / 100); break;
        }
        return max(0.0, round($price, 2));
    }

    /**
     * Price a sale's travellers.
     *
     * $dobs: [insured DOB, dependant DOBs...]. Missing DOBs pay the base price.
     *
     * Returns:
     *   'per_person'  => average adjusted price (2dp). per_person x passengers is the
     *                    sale's premium, so all existing "premium x passengers" maths
     *                    (fees, commission, net to insurer) keeps working unchanged.
     *   'travellers'  => [['age' => int|null, 'price' => float, 'band' => array|null], ...]
     *   'not_covered' => ages refused by a "not covered" band (sale must be refused).
     */
    public static function price_travellers(int $policy_id, float $base, array $dobs, int $passengers, $on_date = null): array {
        $passengers = max(1, $passengers);
        $bands      = self::get_bands_for_policy($policy_id);
        $out = ['per_person' => round($base, 2), 'travellers' => [], 'not_covered' => []];
        if (!$bands) return $out;

        $sale_type  = $passengers > 1 ? 'family' : 'individual';
        $region_ids = self::policy_region_ids($policy_id);
        $total = 0.0;
        for ($i = 0; $i < $passengers; $i++) {
            $age  = self::age_on($dobs[$i] ?? null, $on_date);
            $band = self::match_band($bands, $age, $sale_type, $region_ids);
            if ($band && empty($band['covered'])) {
                $out['not_covered'][] = $age;
            }
            $price  = ($band && !empty($band['covered'])) ? self::apply($base, $band) : $base;
            $total += $price;
            $out['travellers'][] = ['age' => $age, 'price' => $price, 'band' => $band];
        }
        $out['per_person'] = round($total / $passengers, 2);
        return $out;
    }

    /** Bands in the shape the website needs (GraphQL). */
    public static function public_bands_for_policy(int $policy_id): array {
        $region_ids = self::policy_region_ids($policy_id);
        $rows = [];
        foreach (self::get_bands_for_policy($policy_id) as $band) {
            if (empty($band['active'])) continue;
            if (!empty($band['regions']) && !array_intersect($band['regions'], $region_ids)) continue;
            $rows[] = [
                'minAge'    => $band['min'],
                'maxAge'    => $band['max'],
                'type'      => $band['type'],
                'value'     => (float) $band['value'],
                'appliesTo' => $band['applies_to'],
                'covered'   => (bool) $band['covered'],
            ];
        }
        return $rows;
    }
}
