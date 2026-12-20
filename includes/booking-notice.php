<?php
defined('ABSPATH') || exit;

// Read saved rows after checkout and any batch transaction have finished.
function puzzlepath_queue_booking_notice($id) {
    static $queued = [];
    $id = (int) $id;
    if ($id <= 0 || isset($queued[$id])) {
        return;
    }
    $queued[$id] = true;
    add_action('shutdown', static function () use ($id) {
        global $wpdb;
        try {
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT b.customer_name, b.booking_code, b.booking_date, b.created_at,
                        e.location, e.title, e.event_date
                 FROM {$wpdb->prefix}pp_bookings b
                 LEFT JOIN {$wpdb->prefix}pp_events e ON e.id = b.event_id
                 WHERE b.id = %d", $id
            ));
            if (!$row) {
                error_log("PuzzlePath booking notice #$id skipped because the row was unavailable.");
                return;
            }
            $date = static function ($value) {
                $day = substr((string) $value, 0, 10);
                $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $day);
                return $parsed && $parsed->format('Y-m-d') === $day && $day !== '0000-00-00'
                    ? $parsed->format('j F Y') : 'Not set';
            };
            $message = implode("\n", [
                'Booking name: ' . sanitize_text_field($row->customer_name),
                'Booking location: ' . sanitize_text_field($row->location ?: $row->title ?: 'Not set'),
                'Booking date: ' . $date($row->booking_date ?: $row->created_at),
                'Booking number: #' . $id,
                'Booking code: ' . sanitize_text_field($row->booking_code),
                'Hunt date: ' . $date($row->event_date),
            ]);
            if (!wp_mail('andrewgbaillie@hotmail.com', "New Puzzle Path booking #$id", $message,
                ['Content-Type: text/plain; charset=UTF-8'])) {
                error_log("PuzzlePath booking notice #$id failed.");
            }
        } catch (Throwable $error) {
            error_log("PuzzlePath booking notice #$id failed with " . get_class($error));
        }
    });
}
