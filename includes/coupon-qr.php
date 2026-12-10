<?php
defined('ABSPATH') or exit;

function puzzlepath_coupon_qr_assets() {
    if (!isset($_GET['page']) || $_GET['page'] !== 'puzzlepath-coupons' || !current_user_can('manage_options')) {
        return;
    }

    wp_enqueue_script('puzzlepath-qr-generator', plugins_url('js/qrcode-generator.js', dirname(__DIR__) . '/puzzlepath-booking.php'), [], '1.4.4', true);
    wp_enqueue_script('puzzlepath-coupon-qr', plugins_url('js/coupon-qr.js', dirname(__DIR__) . '/puzzlepath-booking.php'), ['puzzlepath-qr-generator'], '2.9.4', true);
}
add_action('admin_enqueue_scripts', 'puzzlepath_coupon_qr_assets');

function puzzlepath_coupon_qr_control($code) {
    $url = 'https://www.puzzlepath.com.au/landingpage/?discount=' . rawurlencode($code);
    ?>
    <details class="puzzlepath-coupon-qr">
        <summary>Coupon QR code</summary>
        <button type="button" class="button" data-qr-url="<?php echo esc_url($url); ?>">Generate QR code</button>
        <div class="puzzlepath-qr-output"></div>
        <a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer">Open coupon landing page</a>
    </details>
    <?php
}

function puzzlepath_landing_coupon(WP_REST_Request $request) {
    global $wpdb;

    $code = $request->get_param('code');
    $offer = null;
    if (is_string($code) && $code !== '' && strlen($code) <= 200 && !preg_match('/^RH-/i', $code)) {
        $table = $wpdb->prefix . 'pp_coupons';
        $coupon = $wpdb->get_row($wpdb->prepare(
            "SELECT code, discount_percent, discount_amount_cents, expires_at, max_uses, times_used FROM $table WHERE code = %s",
            $code
        ));
        if ($wpdb->last_error) {
            return new WP_REST_Response(null, 503, ['Cache-Control' => 'no-store']);
        }
        if ($coupon && (!$coupon->expires_at || strtotime($coupon->expires_at) >= time())
            && ($coupon->max_uses <= 0 || $coupon->times_used < $coupon->max_uses)) {
            $percent = (int) $coupon->discount_percent;
            $amount_cents = (int) $coupon->discount_amount_cents;
            if ($amount_cents > 0) {
                $offer = ['code' => $coupon->code, 'amount_cents' => $amount_cents];
            } elseif ($percent > 0 && $percent <= 100) {
                $offer = ['code' => $coupon->code, 'percent' => $percent];
            }
        }
    }

    return new WP_REST_Response(['offer' => $offer], 200, ['Cache-Control' => 'no-store']);
}
add_action('rest_api_init', function () {
    register_rest_route('puzzlepath/v1', '/landing-coupon', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => 'puzzlepath_landing_coupon',
        'permission_callback' => '__return_true',
    ]);
});
