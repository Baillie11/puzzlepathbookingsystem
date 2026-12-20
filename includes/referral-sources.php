<?php
defined('ABSPATH') or exit;

function puzzlepath_sources() {
    return [
        'website_google' => 'Website / Google Search',
        'facebook_ads' => 'Facebook Advertising',
        'social_media' => 'Social Media',
        'rezdy' => 'Rezdy',
        'business_partner' => 'Business Partner',
        'brochure_card' => 'Brochure / Business Card',
        'word_of_mouth' => 'Word of Mouth',
        'other' => 'Other',
    ];
}

function puzzlepath_upgrade_sources() {
    global $wpdb;
    if (get_option('pp_sources_v1')) return;
    $table = $wpdb->prefix . 'pp_bookings';
    $columns = $wpdb->get_col("SHOW COLUMNS FROM $table");
    if (!$columns) return;
    $add = [];
    foreach (['referral_source'=>'varchar(32)', 'attribution'=>'text'] as $name => $type) {
        if (!in_array($name, $columns, true)) $add[] = "ADD COLUMN $name $type NULL DEFAULT NULL";
    }
    if (!$add || $wpdb->query("ALTER TABLE $table " . implode(', ', $add)) !== false) {
        update_option('pp_sources_v1', 1);
    }
}
add_action('init', 'puzzlepath_upgrade_sources');

function puzzlepath_source_fields($params, $rezdy = false) {
    if (!get_option('pp_sources_v1')) return [];
    $source = $params['referral_source'] ?? '';
    $data = [];
    foreach (['utm_source','utm_medium','utm_campaign','utm_content','utm_term','utm_id',
              'qr_id','partner_id','ref','platform','discount'] as $key) {
        $value = $params['attribution'][$key] ?? null;
        if (is_string($value) && strlen($value) <= 150) {
            $value = sanitize_text_field($value);
            if ($value !== '') $data[$key] = $value;
        }
    }
    if ($rezdy) $data['origin'] = 'Rezdy';
    return [
        'referral_source' => is_string($source) && isset(puzzlepath_sources()[$source]) ? $source : null,
        'attribution' => $data ? wp_json_encode($data) : null,
    ];
}

function puzzlepath_source_details($booking) {
    echo '<p><strong>Referral source</strong> ' . esc_html(puzzlepath_sources()[$booking->referral_source ?? ''] ?? 'Unknown / Not provided') . '</p>';
    foreach ((array) json_decode($booking->attribution ?? '{}', true) as $key => $value) {
        echo '<div>Automatic · ' . esc_html($key . ' — ' . $value) . '</div>';
    }
}

function puzzlepath_source_report() {
    global $wpdb;
    if (!current_user_can('manage_options')) return;
    if (!get_option('pp_sources_v1')) {
        echo '<p>Referral columns unavailable. Check database upgrade permissions.</p>';
        return;
    }
    $where = '1=1';
    $dates = [];
    foreach (['date_from'=>'>=', 'date_to'=>'<='] as $field => $operator) {
        $date = $_GET[$field] ?? '';
        if (is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) && date('Y-m-d', strtotime($date)) === $date) {
            $dates[$field] = $date;
            $where .= $wpdb->prepare(" AND DATE(created_at) $operator %s", $date);
        }
    }
    $rows = $wpdb->get_results("SELECT referral_source, COUNT(*) AS bookings,
        SUM(CASE WHEN payment_status='paid' AND total_price>0 THEN 1 ELSE 0 END) AS paid,
        SUM(CASE WHEN payment_status='paid' AND total_price=0 THEN 1 ELSE 0 END) AS complimentary,
        SUM(CASE WHEN payment_status='paid' THEN total_price ELSE 0 END) AS revenue
        FROM {$wpdb->prefix}pp_bookings WHERE $where GROUP BY referral_source");
    if ($wpdb->last_error) {
        echo '<p>Could not load referral totals.</p>';
        return;
    }
    $labels = puzzlepath_sources() + [''=>'Unknown / Not provided'];
    $stats = array_fill_keys(array_keys($labels), array_fill_keys(['bookings','paid','complimentary','revenue'], 0));
    $total = reset($stats);
    foreach ($rows as $row) {
        $key = $row->referral_source ?? '';
        if (!isset($labels[$key])) $key = '';
        foreach ($total as $metric => $unused) {
            $stats[$key][$metric] += $row->$metric;
            $total[$metric] += $row->$metric;
        }
    }
    $stats['total'] = $total;
    $labels['total'] = 'Total';
    ?>
    <div class="wrap">
        <h1>Referral Sources</h1>
        <p>Customer answers by booking creation date. Percentages include all statuses. Confirmed zero-dollar bookings count as complimentary.</p>
        <form method="get">
            <input type="hidden" name="page" value="puzzlepath-sources">
            <label>From Date <input type="date" name="date_from" value="<?= esc_attr($dates['date_from'] ?? '') ?>"></label>
            <label>To Date <input type="date" name="date_to" value="<?= esc_attr($dates['date_to'] ?? '') ?>"></label>
            <button class="button button-primary">Filter</button>
            <a class="button" href="?page=puzzlepath-sources">Clear Filters</a>
        </form>
        <div style="overflow:auto;margin-top:16px">
        <table class="widefat striped">
            <thead><tr><th>Referral source</th><th>Total bookings</th><th>Paid bookings</th><th>Complimentary bookings</th><th>Total revenue</th><th>% of bookings</th></tr></thead>
            <tbody>
            <?php foreach ($stats as $key => $row): ?>
                <tr><th><?= esc_html($labels[$key]) ?></th>
                    <td><?= (int)$row['bookings'] ?></td><td><?= (int)$row['paid'] ?></td>
                    <td><?= (int)$row['complimentary'] ?></td><td>$<?= number_format($row['revenue'], 2) ?></td>
                    <td><?= number_format(100 * $row['bookings'] / max(1, $total['bookings']), 2) ?>%</td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
    <?php
}
