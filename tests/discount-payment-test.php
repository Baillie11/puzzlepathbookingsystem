<?php
// Reuse the payment fixture that executes the production create_payment_intent method.
require __DIR__ . '/repeat-hunter-test.php';
class DiscountDatabase extends RepeatDatabase {
    public $available = true;
    public $fixed_cents = 0;
    public function get_row($query) {
        if (strpos($query[0], 'pp_coupons') !== false && !$this->available) return null;
        $row = parent::get_row($query);
        if (strpos($query[0], 'pp_coupons') !== false && $this->fixed_cents > 0) {
            $row->discount_percent = 0;
            $row->discount_amount_cents = $this->fixed_cents;
        }
        return $row;
    }
}
$wpdb = new DiscountDatabase;
$params = ['event_id'=>23, 'tickets'=>2, 'name'=>'Fixture', 'email'=>'fixture@example.test', 'coupon_code'=>'BROADBEACHCOLLECTIVE'];
$result = (new RepeatPaymentFixture)->create_payment_intent(new RepeatRequest($params));
rhCheck($result instanceof WP_REST_Response && $wpdb->booking['coupon_id'] === 9 && \Stripe\PaymentIntent::$amount === 2993, 'QR coupon not applied to actual payment amount');
$wpdb->available = false;
$wpdb->booking = null;
\Stripe\PaymentIntent::$amount = null;
$result = (new RepeatPaymentFixture)->create_payment_intent(new RepeatRequest($params));
rhCheck(is_wp_error($result) && $result->code === 'invalid_coupon', 'Unavailable voucher silently accepted');
rhCheck($wpdb->booking === null && \Stripe\PaymentIntent::$amount === null, 'Invalid voucher created a booking or payment');
echo "PASS: ordinary QR discount reaches payment; unavailable voucher cannot fall back to full price.\n";
$wpdb->available = true;
$wpdb->fixed_cents = 550;
$result = (new RepeatPaymentFixture)->create_payment_intent(new RepeatRequest($params));
rhCheck($result instanceof WP_REST_Response && \Stripe\PaymentIntent::$amount === 3440 && $wpdb->booking['total_price'] === 34.40, 'Fixed voucher must apply once to the booking total');
$wpdb->fixed_cents = 5000;
\Stripe\PaymentIntent::$amount = null;
$result = (new RepeatPaymentFixture)->create_payment_intent(new RepeatRequest($params));
rhCheck($result->data === ['free_booking' => true, 'coupon_id' => 9] && \Stripe\PaymentIntent::$amount === null, 'Voucher covering the total must use free checkout');
echo "PASS: fixed-dollar voucher charged once per booking and capped at the subtotal.\n";
