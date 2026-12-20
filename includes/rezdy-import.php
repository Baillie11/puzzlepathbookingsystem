<?php

defined('ABSPATH') or exit;

function puzzlepath_rezdy_parse($subject, $html) {
    if (!preg_match('/^New Confirmed order (R[A-Z0-9]{6,24})\b/i', $subject, $subject_match)) {
        return null;
    }

    $document = new DOMDocument();
    if (!$document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
        return new WP_Error('rezdy_format', 'Could not read the order HTML.');
    }

    $xpath = new DOMXPath($document);
    $normalize = static function ($value) {
        return trim(preg_replace('/[\s\x{00a0}]+/u', ' ', $value));
    };
    $reference = strtoupper($subject_match[1]);
    $confirmed = false;
    foreach ($xpath->query('//p[strong]') as $paragraph) {
        $order = $normalize(str_replace('Status:', ' Status:', $paragraph->textContent));
        if (preg_match('/You have received a new order, number ' . $reference . ' Status: Confirmed$/i', $order)) {
            $confirmed = true;
            break;
        }
    }
    if (!$confirmed) {
        return new WP_Error('rezdy_status', 'The order reference and confirmed status could not be verified.');
    }

    $items = [];
    $total = $paid = $customer = $email = null;
    foreach ($xpath->query('//td[not(.//table)]') as $cell) {
        $value = $normalize($cell->textContent);
        if (preg_match('/^([1-9]\d*)\s+x\s+(.+)$/u', $value, $match)) {
            $items[] = ['tickets' => $match[1], 'product' => $match[2]];
        }
        if (preg_match('/^(Order Total|Total Paid) (?:AUD\s*)?\$([\d,]+\.\d{2})$/i', $value, $match)) {
            $amount = str_replace(',', '', $match[2]);
            if (strcasecmp($match[1], 'Order Total') === 0) {
                $total = $amount;
            } else {
                $paid = $amount;
            }
        }
        if (preg_match('/^Customer Details Name (.+?) Email (\S+)/iu', $value, $match)) {
            $customer = $match[1];
            $email = $match[2];
        }
    }
    $products = $xpath->query('//h2[strong and span]');
    if (count($items) !== 1 || $products->length !== 1 ||
        !preg_match('/^(.+) \(([A-Z0-9_-]+)\)$/iu', $normalize($products->item(0)->textContent), $product) ||
        $product[1] !== $items[0]['product'] || $total === null || $paid === null || !$customer || !is_email($email)) {
        return new WP_Error('rezdy_format', 'The order needs review. Expected one quest and complete customer and payment fields.');
    }

    return $items[0] + [
        'product_code' => strtoupper($product[2]),
        'reference' => $reference,
        'customer_name' => $customer,
        'customer_email' => $email,
        'total_price' => $total,
        'payment_status' => $paid === $total ? 'paid' : 'unpaid',
    ];
}

function puzzlepath_rezdy_import($order, $product_map, $dry_run = false) {
    global $wpdb;
    $hunt_code = $product_map[$order['product_code']] ?? '';
    if (!is_string($hunt_code) || $hunt_code === '') {
        return new WP_Error('rezdy_mapping', 'No Puzzle Path hunt is configured for this Rezdy product.');
    }
    $event = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$wpdb->prefix}pp_events WHERE hunt_code = %s",
        $hunt_code
    ));
    if (!$event) {
        return new WP_Error('rezdy_mapping', 'The configured Puzzle Path hunt was not found.');
    }
    if ($dry_run) {
        return ['event_id' => (int) $event];
    }
    $order['event_id'] = $event;
    return puzzlepath_create_manual_booking($order, $order['reference']);
}

function puzzlepath_rezdy_authenticated($headers, $authserv) {
    // Only trust the receiving server's top Authentication-Results field.
    $unfolded = preg_replace('/\r?\n[ \t]+/', ' ', $headers);
    if (!preg_match('/^Authentication-Results:[ \t]*([^\r\n]+)/im', $unfolded, $match)) {
        return false;
    }
    $results = explode(';', $match[1]);
    $server = preg_split('/\s+/', trim(array_shift($results)))[0];
    if (strcasecmp($server, $authserv) !== 0) {
        return false;
    }
    foreach ($results as $result) {
        if (preg_match('/^\s*dkim\s*=\s*pass\b/i', $result) &&
            preg_match('/\bheader\.(?:d\s*=\s*rezdy\.com|i\s*=\s*[^@\s]*@rezdy\.com)(?:\s|$)/i', $result)) {
            return true;
        }
    }
    return false;
}

function puzzlepath_rezdy_html_parts($mailbox, $uid, $part, $section = '') {
    if (isset($part->disposition) && strcasecmp($part->disposition, 'attachment') === 0) {
        return [];
    }
    if ($part->type === TYPEMULTIPART) {
        $html = [];
        foreach ($part->parts as $index => $child) {
            $child_section = ($section === '' ? '' : "$section.") . ($index + 1);
            $html = array_merge($html, puzzlepath_rezdy_html_parts($mailbox, $uid, $child, $child_section));
        }
        return $html;
    }
    if ($part->type !== TYPETEXT || strcasecmp($part->subtype ?? '', 'HTML') !== 0) {
        return [];
    }
    $body = $section === ''
        ? imap_body($mailbox, $uid, FT_UID | FT_PEEK)
        : imap_fetchbody($mailbox, $uid, $section, FT_UID | FT_PEEK);
    if ($body === false) {
        return [];
    }
    if ($part->encoding === ENCBASE64) {
        $body = base64_decode($body, true);
    } elseif ($part->encoding === ENCQUOTEDPRINTABLE) {
        $body = quoted_printable_decode($body);
    }
    foreach ($part->parameters ?? [] as $parameter) {
        if (strcasecmp($parameter->attribute, 'charset') === 0 &&
            strcasecmp($parameter->value, 'UTF-8') !== 0 && is_string($body)) {
            $body = @iconv($parameter->value, 'UTF-8', $body);
            break;
        }
    }
    return is_string($body) ? [$body] : [];
}

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('puzzlepath rezdy install', static function () {
        global $wpdb;
        $table = $wpdb->prefix . 'pp_rezdy_imports';
        $collation = $wpdb->get_charset_collate();
        if ($wpdb->query("CREATE TABLE IF NOT EXISTS $table (
            order_number varchar(25) NOT NULL PRIMARY KEY,
            booking_id mediumint(9) NULL,
            UNIQUE KEY booking_id (booking_id)
        ) ENGINE=InnoDB $collation") === false) {
            WP_CLI::error('Could not install the Rezdy order ledger.');
        }
        WP_CLI::success('Rezdy order ledger installed.');
    });

    WP_CLI::add_command('puzzlepath rezdy poll', static function ($args, $options) {
        $dry_run = isset($options['dry-run']);
        if (!function_exists('imap_open') || !class_exists('DOMDocument') || !function_exists('iconv')) {
            WP_CLI::error('PHP IMAP, DOM and iconv are required.');
        }
        $host = getenv('PUZZLEPATH_REZDY_IMAP_HOST');
        $password = getenv('PUZZLEPATH_REZDY_IMAP_PASSWORD');
        $authserv = getenv('PUZZLEPATH_REZDY_AUTHSERV');
        $since = getenv('PUZZLEPATH_REZDY_SINCE');
        $product_map = json_decode((string) getenv('PUZZLEPATH_REZDY_PRODUCT_MAP'), true);
        $start_date = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $since);
        if (!preg_match('/^[a-z0-9.-]+$/iD', (string) $host) || !$password ||
            !preg_match('/^[a-z0-9.-]+$/iD', (string) $authserv) ||
            !$start_date || $start_date->format('Y-m-d') !== $since || !is_array($product_map) || !$product_map) {
            WP_CLI::error('Configure the Rezdy mailbox host, password, authentication server, start date and product map.');
        }

        $mailbox = @imap_open('{' . $host . ':993/imap/ssl/validate-cert}INBOX', 'bookings@puzzlepath.com.au', $password, OP_READONLY, 1);
        if (!$mailbox) {
            WP_CLI::error('Could not open the bookings inbox.');
        }

        $review = 0;
        try {
            imap_errors();
            $uids = imap_search($mailbox, 'SINCE ' . $start_date->format('d-M-Y') . ' FROM "noreply@rezdy.com"', SE_UID);
            if ($uids === false && imap_errors()) {
                WP_CLI::error('Could not search the bookings inbox.');
            }
            foreach ($uids ?: [] as $uid) {
                $overview = imap_fetch_overview($mailbox, (string) $uid, FT_UID)[0] ?? null;
                $subject = $overview ? iconv_mime_decode($overview->subject ?? '', ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8') : '';
                if (!$overview || !is_string($subject)) {
                    WP_CLI::warning("Rezdy message UID $uid needs review (message could not be read).");
                    $review++;
                    continue;
                }
                if (!preg_match('/^New Confirmed order (R[A-Z0-9]{6,24})\b/i', $subject, $match)) {
                    continue;
                }
                $reference = strtoupper($match[1]);
                $headers = imap_fetchheader($mailbox, $uid, FT_UID);
                $addresses = imap_rfc822_parse_adrlist($overview->from ?? '', 'invalid');
                if (count($addresses) !== 1 || strcasecmp($addresses[0]->mailbox . '@' . $addresses[0]->host, 'noreply@rezdy.com') !== 0 ||
                    !$headers || !puzzlepath_rezdy_authenticated($headers, $authserv)) {
                    WP_CLI::warning("Rezdy order $reference needs review (sender authentication).");
                    $review++;
                    continue;
                }
                $structure = imap_fetchstructure($mailbox, $uid, FT_UID);
                $parts = $structure ? puzzlepath_rezdy_html_parts($mailbox, $uid, $structure) : [];
                $order = count($parts) === 1 ? puzzlepath_rezdy_parse($subject, $parts[0]) : null;
                $result = is_array($order) ? puzzlepath_rezdy_import($order, $product_map, $dry_run) : $order;
                if (!is_array($result)) {
                    $reason = is_wp_error($result) ? $result->get_error_message() : 'Expected one HTML body.';
                    WP_CLI::warning("Rezdy order $reference needs review. $reason");
                    $review++;
                    continue;
                }
                if ($dry_run) {
                    WP_CLI::log("Rezdy order $reference is confirmed and maps to a Puzzle Path quest.");
                } else {
                    WP_CLI::log("Rezdy order $reference " . (!empty($result['duplicate']) ? 'already imported.' : 'imported.'));
                }
            }
        } finally {
            imap_close($mailbox);
        }
        if ($review) {
            WP_CLI::error("$review Rezdy message(s) need review.");
        }
    }, ['synopsis' => '[--dry-run]']);
}
