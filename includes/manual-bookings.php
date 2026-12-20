<?php
defined('ABSPATH') || exit;

function puzzlepath_manual_booking_code($event, $bookings_table) {
    global $wpdb;
    $prefix = !empty($event->hunt_code)
        ? strtoupper($event->hunt_code) . '-' . current_time('Ymd') . '-'
        : 'PP-';

    for ($attempt = 0; $attempt < 20; $attempt++) {
        $suffix = $prefix === 'PP-'
            ? strtoupper(wp_generate_password(6, false))
            : str_pad((string) wp_rand(1, 9999), 4, '0', STR_PAD_LEFT);
        $code = $prefix . $suffix;
        $count = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $bookings_table WHERE booking_code = %s", $code));
        if ($count === null) {
            break;
        }
        if ((int) $count === 0) {
            return $code;
        }
    }

    return new WP_Error('booking_code', 'Could not generate a booking code. Please try again.');
}

function puzzlepath_create_manual_booking($fields, $rezdy_reference = null) {
    global $wpdb;
    $events_table = $wpdb->prefix . 'pp_events';
    $bookings_table = $wpdb->prefix . 'pp_bookings';
    $imports_table = $wpdb->prefix . 'pp_rezdy_imports';
    $tables = [$events_table, $bookings_table];
    if ($rezdy_reference !== null) {
        $tables[] = $imports_table;
    }
    $event_id = filter_var($fields['event_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $tickets = filter_var($fields['tickets'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
    $name = sanitize_text_field($fields['customer_name'] ?? '');
    $email = sanitize_text_field($fields['customer_email'] ?? '');
    $total = sanitize_text_field($fields['total_price'] ?? '');
    if (!$event_id || !$tickets || $name === '' || strlen($name) > 255 || strlen($email) > 255 ||
        !is_email($email) || !preg_match('/^\d{1,7}(?:\.\d{1,2})?$/D', $total)) {
        return new WP_Error('invalid_booking', 'Enter a quest, customer name, valid email, ticket count and total amount.');
    }

    foreach ($tables as $table) {
        $engine = $wpdb->get_var($wpdb->prepare(
            'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
            $table
        ));
        if (strtoupper((string) $engine) !== 'INNODB') {
            return new WP_Error('booking_storage', 'Booking creation requires InnoDB for all participating tables.');
        }
    }

    if ($wpdb->query('START TRANSACTION') === false) {
        return new WP_Error('booking_save_failed', 'Could not start saving the booking.');
    }

    $committed = false;
    try {
        if ($rezdy_reference !== null) {
            // Claim the order before touching capacity. The primary key serializes simultaneous deliveries.
            $claim = $wpdb->query($wpdb->prepare(
                "INSERT INTO $imports_table (order_number, booking_id) VALUES (%s, NULL)
                 ON DUPLICATE KEY UPDATE order_number = order_number",
                $rezdy_reference
            ));
            if ($claim === false) {
                return new WP_Error('booking_save_failed', 'Could not claim the Rezdy order.');
            }
            $import = $wpdb->get_row($wpdb->prepare(
                "SELECT booking_id FROM $imports_table WHERE order_number = %s FOR UPDATE",
                $rezdy_reference
            ));
            if (!$import) {
                return new WP_Error('booking_save_failed', 'Could not read the Rezdy order claim.');
            }
            if ($import->booking_id !== null) {
                return ['id' => (int) $import->booking_id, 'duplicate' => true];
            }
        }
        $event = $wpdb->get_row($wpdb->prepare("SELECT * FROM $events_table WHERE id = %d FOR UPDATE", $event_id));
        if ($event && $rezdy_reference !== null) {
            $existing = $wpdb->get_var($wpdb->prepare(
                "SELECT b.id FROM $bookings_table b
                 LEFT JOIN $imports_table i ON i.booking_id = b.id
                 WHERE b.event_id = %d AND b.customer_email = %s AND i.booking_id IS NULL LIMIT 1",
                $event_id,
                $email
            ));
            if ($wpdb->last_error) {
                return new WP_Error('booking_save_failed', 'Could not check for an existing booking.');
            }
            if ($existing !== null) {
                return new WP_Error('rezdy_manual_review', 'An unlinked booking already exists for this quest and customer.');
            }
        }
        if (!$event || $tickets > $event->seats) {
            return new WP_Error('booking_capacity', 'The selected quest is unavailable or has too few seats.');
        }

        $booking_data = [
            'event_id' => $event_id,
            'hunt_id' => $event->hunt_code,
            'customer_name' => $name,
            'customer_email' => $email,
            'participant_names' => sanitize_textarea_field($fields['participant_names'] ?? ''),
            'tickets' => $tickets,
            'total_price' => $total,
            'payment_status' => $rezdy_reference === null ? 'paid' : $fields['payment_status'],
            'booking_code' => puzzlepath_manual_booking_code($event, $bookings_table),
            'booking_date' => current_time('Y-m-d'),
        ];
        if (is_wp_error($booking_data['booking_code'])) {
            return $booking_data['booking_code'];
        }
        if ($rezdy_reference !== null) {
            $booking_data += puzzlepath_source_fields([], true);
        }
        if ($wpdb->insert($bookings_table, $booking_data, ['%d', '%s', '%s', '%s', '%s', '%d', '%f', '%s', '%s', '%s', '%s', '%s']) !== 1) {
            return new WP_Error('booking_save_failed', 'Could not save the booking.');
        }
        $booking_id = $wpdb->insert_id;
        if ($rezdy_reference !== null && $wpdb->update(
            $imports_table, ['booking_id' => $booking_id], ['order_number' => $rezdy_reference], ['%d'], ['%s']
        ) !== 1) {
            return new WP_Error('booking_save_failed', 'Could not link the Rezdy order to the booking.');
        }
        if ($wpdb->query($wpdb->prepare("UPDATE $events_table SET seats = seats - %d WHERE id = %d AND seats >= %d", $tickets, $event_id, $tickets)) !== 1 ||
            $wpdb->query('COMMIT') === false) {
            return new WP_Error('booking_save_failed', 'Could not save the booking and reserve its seats.');
        }
        $committed = true;
    } finally {
        if (!$committed) {
            $wpdb->query('ROLLBACK');
        }
    }

    $note = $rezdy_reference === null ? 'Manual booking created by an administrator.' : "Imported from Rezdy order $rezdy_reference.";
    PuzzlePath_Audit_Logger::log_booking_created($booking_id, $booking_data, $note);
    return ['id' => $booking_id, 'code' => $booking_data['booking_code']];
}

function puzzlepath_handle_manual_booking() {
    if (!current_user_can('manage_options')) {
        wp_die('Insufficient permissions.', '', ['response' => 403]);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        wp_die('This action requires a form submission.', '', ['response' => 405]);
    }
    check_admin_referer('puzzlepath_create_manual_booking');
    $fields = array_filter(wp_unslash($_POST), 'is_string');
    $result = puzzlepath_create_manual_booking($fields);
    $args = ['page' => 'puzzlepath-bookings'];
    if (is_wp_error($result)) {
        $args['error'] = $result->get_error_message();
        $args['add_manual'] = '1';
    } else {
        $args['s'] = $result['code'];
        $args['message'] = 'manual_created';
        if (($fields['send_confirmation'] ?? '') === '1') {
            $email = puzzlepath_resend_confirmation_email($result['id']);
            if (!$email['success']) {
                $args['error'] = $email['error'];
            }
        }
    }
    wp_safe_redirect(add_query_arg(array_map('rawurlencode', $args), admin_url('admin.php')));
    exit;
}
add_action('admin_post_puzzlepath_create_manual_booking', 'puzzlepath_handle_manual_booking');

function puzzlepath_render_manual_booking_form($events) {
    ?>
    <details style="margin: 1em 0;" <?php if (isset($_GET['add_manual'])) echo 'open'; ?>>
        <summary class="button">Add Manual Booking</summary>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="puzzlepath_create_manual_booking">
            <?php wp_nonce_field('puzzlepath_create_manual_booking'); ?>
            <p>Manual bookings are confirmed immediately. Enter the total collected offline, or leave it at zero for a complimentary booking.</p>
            <table class="form-table">
                <tr><th scope="row"><label for="pp-manual-event">Quest</label></th><td>
                    <select id="pp-manual-event" name="event_id" required>
                        <option value="">Select a quest</option>
                        <?php foreach ($events as $event): ?>
                            <option value="<?php echo esc_attr($event->id); ?>"><?php echo esc_html(sprintf(
                                '%s (%s, %d seats left)',
                                $event->title,
                                $event->event_date ?: ($event->hunt_code ?: 'Any date'),
                                $event->seats
                            )); ?></option>
                        <?php endforeach; ?>
                    </select>
                </td></tr>
                <tr><th scope="row"><label for="pp-manual-name">Customer name</label></th><td><input id="pp-manual-name" name="customer_name" class="regular-text" maxlength="255" required></td></tr>
                <tr><th scope="row"><label for="pp-manual-email">Customer email</label></th><td><input id="pp-manual-email" name="customer_email" type="email" class="regular-text" maxlength="255" required></td></tr>
                <tr><th scope="row"><label for="pp-manual-participants">Participant names</label></th><td><textarea id="pp-manual-participants" name="participant_names" class="regular-text" rows="2"></textarea></td></tr>
                <tr><th scope="row"><label for="pp-manual-tickets">Tickets</label></th><td><input id="pp-manual-tickets" name="tickets" type="number" min="1" max="2147483647" value="1" required></td></tr>
                <tr><th scope="row"><label for="pp-manual-total">Total collected ($)</label></th><td><input id="pp-manual-total" name="total_price" type="number" min="0" max="9999999.99" step="0.01" value="0.00" required></td></tr>
                <tr><th scope="row">Confirmation</th><td><label><input type="checkbox" name="send_confirmation" value="1"> Email the confirmation to the customer</label></td></tr>
            </table>
            <?php submit_button('Create Booking'); ?>
        </form>
    </details>
    <?php
}

