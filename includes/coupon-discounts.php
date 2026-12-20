<?php
defined('ABSPATH') or exit;

/** Upgrade active installations without rerunning the plugin activation hook. */
function puzzlepath_upgrade_coupon_amounts() {
    global $wpdb;
    if (get_option('puzzlepath_coupon_amount_schema') === '1') {
        return;
    }

    $table = $wpdb->prefix . 'pp_coupons';
    $column = "SHOW COLUMNS FROM $table WHERE Field = 'discount_amount_cents'";
    if (!$wpdb->get_var($column)) {
        $wpdb->query("ALTER TABLE $table ADD COLUMN discount_amount_cents int unsigned NOT NULL DEFAULT 0");
    }
    if ($wpdb->get_var($column)) {
        update_option('puzzlepath_coupon_amount_schema', '1');
    }
}
add_action('admin_init', 'puzzlepath_upgrade_coupon_amounts');

function puzzlepath_coupon_price($price, $tickets, $coupon) {
    $subtotal_cents = (int) round($price * 100) * $tickets;
    $amount_cents = (int) ($coupon->discount_amount_cents ?? 0);
    if ($amount_cents > 0) {
        return max(0, $subtotal_cents - $amount_cents) / 100;
    }

    return round($subtotal_cents * (100 - (int) $coupon->discount_percent) / 100) / 100;
}

function puzzlepath_coupon_discount_label($coupon) {
    $amount_cents = (int) ($coupon->discount_amount_cents ?? 0);
    return $amount_cents > 0 ? '$' . number_format($amount_cents / 100, 2) : (int) $coupon->discount_percent . '%';
}
