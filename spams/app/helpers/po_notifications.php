<?php

function po_notification_recipients(mysqli $db): array
{
    $configured = get_system_setting($db, 'po_notification_recipients', 'supply@antiquespride.edu.ph');
    $emails = preg_split('/[\s,;]+/', $configured) ?: [];
    $valid = [];
    foreach ($emails as $email) {
        $email = strtolower(trim($email));
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) $valid[$email] = true;
    }
    return array_keys($valid);
}

function po_notification_mobile_number(string $number): string
{
    $number = preg_replace('/\D+/', '', $number) ?? '';
    if (str_starts_with($number, '09') && strlen($number) === 11) $number = '63' . substr($number, 1);
    return preg_match('/^639\d{9}$/', $number) ? $number : '';
}

function po_notification_sms_recipients(mysqli $db): array
{
    $configured = get_system_setting($db, 'po_sms_recipients', '');
    $numbers = preg_split('/[\s,;]+/', $configured) ?: [];
    $valid = [];
    foreach ($numbers as $number) {
        $number = po_notification_mobile_number((string) $number);
        if ($number !== '') $valid[$number] = true;
    }
    return array_keys($valid);
}

function po_notification_send_sms(string $number, string $message): bool
{
    $number = po_notification_mobile_number($number);
    $provider = strtolower(trim((string) spams_env('SMS_PROVIDER', 'unisms')));
    if ($provider === 'unisms') {
        $secret = trim((string) spams_env('UNISMS_API_SECRET', ''));
        $senderId = trim((string) spams_env('UNISMS_SENDER_ID', 'UniSMS'));
        $endpoint = trim((string) spams_env('UNISMS_API_URL', 'https://unismsapi.com/api/sms'));
        if ($number === '' || $secret === '' || $senderId === '' || $endpoint === '') return false;
        $payload = json_encode(['recipient' => '+' . $number, 'content' => $message, 'sender_id' => $senderId]);
        if ($payload === false) return false;
        $context = stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/json\r\nAuthorization: Basic " . base64_encode($secret . ':') . "\r\n", 'content' => $payload, 'timeout' => 20, 'ignore_errors' => true]]);
        $response = @file_get_contents($endpoint, false, $context);
        $statusLine = $http_response_header[0] ?? '';
        if (preg_match('/\s2\d\d\s/', $statusLine)) return true;
        error_log('PO notification UniSMS error: ' . trim((string) $response));
        return false;
    }

    $apiCode = trim((string) spams_env('ITEXMO_API_CODE', ''));
    $password = (string) spams_env('ITEXMO_API_PASSWORD', '');
    $endpoint = trim((string) spams_env('ITEXMO_API_URL', 'https://www.itexmo.com/php_api/api.php'));
    if ($number === '' || $apiCode === '' || $password === '' || $endpoint === '') return false;
    $payload = http_build_query(['1' => $number, '2' => $message, '3' => $apiCode, 'passwd' => $password]);
    $context = stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/x-www-form-urlencoded\r\n", 'content' => $payload, 'timeout' => 20, 'ignore_errors' => true]]);
    $response = @file_get_contents($endpoint, false, $context);
    if (trim((string) $response) === '0') return true;
    error_log('PO notification iTexMo SMS error: ' . trim((string) $response));
    return false;
}

function po_notification_send_sms_to_recipients(mysqli $db, int $poId, string $type, string $period, array $recipients, string $message, array &$result, bool $forceResend = false): void
{
    foreach (array_unique($recipients) as $number) {
        try {
            $queued = po_notification_outbox_enqueue($db, $type, 'purchase_order', $poId, $period, 'sms', $number, '', $message, $forceResend);
            if ($queued['created']) {
                $result['queued']++;
            } else {
                $result['skipped']++;
            }
        } catch (Throwable $e) {
            $result['errors'][] = 'Could not queue SMS to ' . $number . ': ' . $e->getMessage();
        }
    }
}

function po_notification_send(string $to, string $subject, string $html): bool
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
    $host = trim((string) spams_env('MAIL_HOST', ''));
    $username = trim((string) spams_env('MAIL_USERNAME', ''));
    $password = (string) spams_env('MAIL_PASSWORD', '');
    $from = trim((string) spams_env('MAIL_FROM', $username));
    $fromName = trim((string) spams_env('MAIL_FROM_NAME', 'SPAMS'));
    $port = max(1, (int) spams_env('MAIL_PORT', '587'));
    $encryption = strtolower(trim((string) spams_env('MAIL_ENCRYPTION', 'tls')));
    if ($host === '' || $username === '' || $password === '' || !filter_var($from, FILTER_VALIDATE_EMAIL)
        || !in_array($encryption, ['tls', 'ssl'], true)) {
        error_log('PO notification SMTP configuration is incomplete or uses an unsupported encryption mode.');
        return false;
    }

    $sslContext = stream_context_create(['ssl' => [
        'verify_peer' => true,
        'verify_peer_name' => true,
        'peer_name' => $host,
        'SNI_enabled' => true,
    ]]);
    $socketScheme = $encryption === 'ssl' ? 'ssl://' : 'tcp://';
    $socket = @stream_socket_client($socketScheme . $host . ':' . $port, $errno, $error, 20, STREAM_CLIENT_CONNECT, $sslContext);
    if (!$socket) {
        $message = 'PO notification SMTP connection failed: ' . $error;
        error_log($message);
        if (PHP_SAPI === 'cli') fwrite(STDERR, $message . PHP_EOL);
        return false;
    }
    stream_set_timeout($socket, 20);
    $read = static function () use ($socket): string { $response = ''; do { $line = fgets($socket, 515); if ($line === false) break; $response .= $line; } while (isset($line[3]) && $line[3] === '-'); return $response; };
    $command = static function (string $line) use ($socket, $read): string { fwrite($socket, $line . "\r\n"); return $read(); };
    $ok = static function (string $response): bool { return preg_match('/^(2|3)\\d{2}/m', $response) === 1; };
    try {
        if (!$ok($read()) || !$ok($command('EHLO localhost'))) throw new RuntimeException('SMTP greeting failed.');
        if ($encryption === 'tls') {
            if (!$ok($command('STARTTLS'))) throw new RuntimeException('SMTP STARTTLS failed.');
            if (!@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('SMTP TLS negotiation failed.');
            if (!$ok($command('EHLO localhost'))) throw new RuntimeException('SMTP TLS greeting failed.');
        }
        $authResponse = $command('AUTH LOGIN');
        if (!$ok($authResponse)) throw new RuntimeException('SMTP authentication failed: ' . trim($authResponse));
        $userResponse = $command(base64_encode($username));
        if (!$ok($userResponse)) throw new RuntimeException('SMTP username rejected: ' . trim($userResponse));
        $passwordResponse = $command(base64_encode($password));
        if (!$ok($passwordResponse)) throw new RuntimeException('SMTP password rejected: ' . trim($passwordResponse));
        if (!$ok($command('MAIL FROM:<' . $from . '>')) || !$ok($command('RCPT TO:<' . $to . '>')) || !$ok($command('DATA'))) throw new RuntimeException('SMTP envelope failed.');
        $safeSubject = str_replace(["\r", "\n"], '', $subject);
        $safeName = str_replace(["\r", "\n", '"'], '', $fromName);
        $message = 'From: "' . $safeName . '" <' . $from . ">\r\n" . 'To: <' . $to . ">\r\n" . 'Subject: ' . $safeSubject . "\r\nMIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\n\r\n" . str_replace("\n.", "\n..", $html) . "\r\n.";
        if (!$ok($command($message))) throw new RuntimeException('SMTP message delivery failed.');
        $command('QUIT'); fclose($socket); return true;
    } catch (Throwable $e) {
        error_log('PO notification SMTP error: ' . $e->getMessage());
        if (PHP_SAPI === 'cli') fwrite(STDERR, 'PO notification SMTP error: ' . $e->getMessage() . PHP_EOL);
        @fclose($socket); return false;
    }
}

function po_notification_outbox_enqueue(
    mysqli $db,
    string $type,
    ?string $sourceType,
    ?int $sourceId,
    string $period,
    string $channel,
    string $recipient,
    string $subject,
    string $body,
    bool $forceResend = false
): array {
    if (!schema_has_table($db, 'notification_outbox')) {
        throw new RuntimeException('Notification outbox is missing. Apply migration 141.');
    }
    if (!in_array($channel, ['email', 'sms'], true)) {
        throw new InvalidArgumentException('Unsupported notification channel.');
    }
    if ($channel === 'email') {
        $recipient = strtolower(trim($recipient));
        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Invalid notification email recipient.');
        }
    } else {
        $recipient = po_notification_mobile_number($recipient);
        if ($recipient === '') {
            throw new InvalidArgumentException('Invalid notification SMS recipient.');
        }
    }

    if (!$forceResend && $sourceType === 'purchase_order' && $sourceId !== null
        && po_notification_was_sent($db, $sourceId, $type, $period, $recipient)) {
        return ['id' => 0, 'created' => false, 'legacy_sent' => true];
    }

    $eventParts = [$type, $sourceType ?? '', (string) ($sourceId ?? ''), $period, $channel, $recipient];
    if ($forceResend) {
        $eventParts[] = 'resend:' . bin2hex(random_bytes(16));
    }
    $eventKey = hash('sha256', implode("\0", $eventParts));
    $stmt = $db->prepare('INSERT IGNORE INTO notification_outbox (event_key, notification_type, source_type, source_id, period_key, channel, recipient, subject, message_body) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    if (!$stmt) {
        throw new RuntimeException('Unable to prepare notification outbox insert.');
    }
    $stmt->bind_param('sssisssss', $eventKey, $type, $sourceType, $sourceId, $period, $channel, $recipient, $subject, $body);
    if (!$stmt->execute()) {
        $stmt->close();
        throw new RuntimeException('Unable to queue notification.');
    }
    $created = $stmt->affected_rows === 1;
    $jobId = $created ? (int) $stmt->insert_id : 0;
    $stmt->close();

    if (!$created) {
        $existingStmt = $db->prepare('SELECT id FROM notification_outbox WHERE event_key = ? LIMIT 1');
        if (!$existingStmt) {
            throw new RuntimeException('Unable to read queued notification.');
        }
        $existingStmt->bind_param('s', $eventKey);
        if (!$existingStmt->execute()) {
            $existingStmt->close();
            throw new RuntimeException('Unable to read queued notification.');
        }
        $jobId = (int) (($existingStmt->get_result()->fetch_assoc()['id'] ?? 0));
        $existingStmt->close();
        if ($jobId <= 0) {
            throw new RuntimeException('Queued notification could not be found after insertion.');
        }
    }

    return ['id' => $jobId, 'created' => $created, 'legacy_sent' => false];
}

function po_notification_outbox_process(mysqli $db, int $limit = 50, ?int $onlyJobId = null): array
{
    $result = ['sent' => 0, 'retrying' => 0, 'failed' => 0, 'errors' => []];
    if (!schema_has_table($db, 'notification_outbox')) {
        $result['errors'][] = 'Notification outbox is missing. Apply migration 141.';
        return $result;
    }
    $limit = max(1, min(200, $limit));

    for ($processed = 0; $processed < $limit; $processed++) {
        $job = null;
        $leaseToken = '';
        try {
            $db->begin_transaction();
            $db->query("UPDATE notification_outbox SET status = 'failed', last_error = 'Delivery was not confirmed after three attempts.', lease_token_hash = NULL, lease_expires_at = NULL WHERE status = 'sending' AND lease_expires_at < NOW() AND attempts >= 3");
            $sql = "SELECT id, channel, recipient, subject, message_body, attempts FROM notification_outbox WHERE attempts < 3 AND ((status = 'pending' AND available_at <= NOW()) OR (status = 'sending' AND lease_expires_at < NOW()))";
            if ($onlyJobId !== null) {
                $sql .= ' AND id = ?';
            }
            $sql .= ' ORDER BY id ASC LIMIT 1 FOR UPDATE';
            $stmt = $db->prepare($sql);
            if (!$stmt) {
                throw new RuntimeException('Unable to prepare notification outbox claim.');
            }
            if ($onlyJobId !== null) {
                $stmt->bind_param('i', $onlyJobId);
            }
            if (!$stmt->execute()) {
                $stmt->close();
                throw new RuntimeException('Unable to claim a notification.');
            }
            $job = $stmt->get_result()->fetch_assoc() ?: null;
            $stmt->close();
            if (!$job) {
                $db->commit();
                break;
            }

            $jobId = (int) $job['id'];
            $leaseToken = bin2hex(random_bytes(32));
            $leaseHash = hash('sha256', $leaseToken);
            $claimStmt = $db->prepare("UPDATE notification_outbox SET status = 'sending', attempts = attempts + 1, lease_token_hash = ?, lease_expires_at = DATE_ADD(NOW(), INTERVAL 5 MINUTE), last_error = NULL WHERE id = ?");
            if (!$claimStmt) {
                throw new RuntimeException('Unable to prepare notification claim update.');
            }
            $claimStmt->bind_param('si', $leaseHash, $jobId);
            if (!$claimStmt->execute()) {
                $claimStmt->close();
                throw new RuntimeException('Unable to claim notification.');
            }
            $claimStmt->close();
            $db->commit();
        } catch (Throwable $e) {
            $db->rollback();
            $result['errors'][] = $e->getMessage();
            break;
        }

        $sent = ($job['channel'] ?? '') === 'email'
            ? po_notification_send((string) $job['recipient'], (string) $job['subject'], (string) $job['message_body'])
            : po_notification_send_sms((string) $job['recipient'], (string) $job['message_body']);
        $attempts = (int) $job['attempts'] + 1;
        $status = $sent ? 'sent' : ($attempts >= 3 ? 'failed' : 'pending');
        $error = $sent ? null : 'Provider did not confirm delivery.';
        $sentAt = $sent ? date('Y-m-d H:i:s') : null;
        $jobId = (int) $job['id'];
        $leaseHash = hash('sha256', $leaseToken);
        $ackStmt = $db->prepare("UPDATE notification_outbox SET status = ?, sent_at = ?, last_error = ?, available_at = CASE WHEN ? = 'pending' THEN DATE_ADD(NOW(), INTERVAL 5 MINUTE) ELSE available_at END, lease_token_hash = NULL, lease_expires_at = NULL WHERE id = ? AND status = 'sending' AND lease_token_hash = ?");
        if (!$ackStmt) {
            $result['errors'][] = 'Unable to prepare notification delivery receipt for job ' . $jobId . '.';
            continue;
        }
        $ackStmt->bind_param('ssssis', $status, $sentAt, $error, $status, $jobId, $leaseHash);
        $ok = $ackStmt->execute() && $ackStmt->affected_rows === 1;
        $ackStmt->close();
        if (!$ok) {
            $result['errors'][] = 'Unable to record notification delivery for job ' . $jobId . '.';
            continue;
        }
        if ($sent) {
            $result['sent']++;
        } elseif ($status === 'pending') {
            $result['retrying']++;
            $result['errors'][] = 'Notification delivery failed and was queued for retry (job ' . $jobId . ').';
        } else {
            $result['failed']++;
            $result['errors'][] = 'Notification delivery failed after three attempts (job ' . $jobId . ').';
        }
        if ($onlyJobId !== null) {
            break;
        }
    }

    return $result;
}

function po_notification_was_sent(mysqli $db, ?int $poId, string $type, string $period, string $email): bool
{
    $stmt = $db->prepare('SELECT id FROM purchase_order_email_notifications WHERE purchase_order_id <=> ? AND notification_type = ? AND period_key = ? AND recipient_email = ? LIMIT 1');
    if (!$stmt) throw new RuntimeException('Unable to check legacy notification history.');
    $stmt->bind_param('isss', $poId, $type, $period, $email);
    if (!$stmt->execute()) {
        $stmt->close();
        throw new RuntimeException('Unable to check legacy notification history.');
    }
    $sent = (bool) $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $sent;
}

function po_notification_overdue_rows(mysqli $db): array
{
    $sql = "SELECT po.id, po.po_number, po.system_reference, po.expected_delivery_date, po.total_amount, COALESCE(remaining.undelivered_amount, 0) AS undelivered_amount, s.supplier_name, s.email AS supplier_email, s.contact_no
            FROM purchase_orders po INNER JOIN suppliers s ON s.id = po.supplier_id
            LEFT JOIN (
                SELECT poi.purchase_order_id,
                       SUM(GREATEST(poi.quantity - COALESCE(received.quantities_received, 0), 0) * poi.unit_cost) AS undelivered_amount
                FROM purchase_order_items poi
                LEFT JOIN (
                    SELECT ri.purchase_order_item_id, SUM(COALESCE(ri.quantity_accepted, 0)) AS quantities_received
                    FROM receiving_items ri
                    INNER JOIN receivings r ON r.id = ri.receiving_id
                    WHERE r.status != 'cancelled'
                    GROUP BY ri.purchase_order_item_id
                ) received ON received.purchase_order_item_id = poi.id
                GROUP BY poi.purchase_order_id
            ) remaining ON remaining.purchase_order_id = po.id
            WHERE po.status IN ('encoded', 'partial') AND po.expected_delivery_date < CURDATE()
            ORDER BY po.expected_delivery_date ASC";
    $result = $db->query($sql);
    return $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
}

function po_notification_due_soon_rows(mysqli $db): array
{
    $sql = "SELECT po.id, po.po_number, po.system_reference, po.expected_delivery_date, po.total_amount, s.supplier_name, s.email AS supplier_email, s.contact_no
            FROM purchase_orders po INNER JOIN suppliers s ON s.id = po.supplier_id
            WHERE po.status IN ('encoded', 'partial') AND po.expected_delivery_date = DATE_ADD(CURDATE(), INTERVAL 3 DAY)
            ORDER BY po.expected_delivery_date ASC";
    $result = $db->query($sql);
    return $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
}

function po_notification_run(mysqli $db, bool $forceWeekly = false, bool $forceResend = false): array
{
    $result = ['sent' => 0, 'queued' => 0, 'skipped' => 0, 'errors' => []];
    if (!schema_has_table($db, 'purchase_order_email_notifications')) {
        $result['errors'][] = 'Notification table is missing. Apply migration 112.';
        return $result;
    }
    if (!schema_has_table($db, 'notification_outbox')) {
        $result['errors'][] = 'Notification outbox is missing. Apply migration 141.';
        return $result;
    }
    $enabled = get_system_setting($db, 'po_notifications_enabled', '1') === '1';
    $today = date('Y-m-d');
    $weekKey = date('o-\\WW');
    $weeklyDay = (int) get_system_setting($db, 'po_notification_weekday', '1');
    $isWeeklyDay = $forceWeekly || (int) date('N') === $weeklyDay;
    $internal = po_notification_recipients($db);

    foreach ($enabled ? po_notification_due_soon_rows($db) : [] as $po) {
        $poId = (int) $po['id'];
        $recipients = $internal;
        if (get_system_setting($db, 'po_notify_supplier', '1') === '1' && filter_var($po['supplier_email'] ?? '', FILTER_VALIDATE_EMAIL)) $recipients[] = strtolower($po['supplier_email']);
        $recipients = array_unique($recipients);
        $period = (string) $po['expected_delivery_date'];
        $subject = '[SPAMS] Delivery due in 3 days: ' . ($po['po_number'] ?: $po['system_reference']);
        $body = '<p>The following purchase order is due for delivery in <strong>3 days</strong>.</p><table border="1" cellpadding="7" cellspacing="0"><tr><th>PO Number</th><th>Supplier</th><th>Expected Delivery</th><th>Total Amount</th></tr><tr><td>' . h($po['po_number'] ?: $po['system_reference']) . '</td><td>' . h($po['supplier_name']) . '</td><td>' . h($po['expected_delivery_date']) . '</td><td>₱' . number_format((float) $po['total_amount'], 2) . '</td></tr></table>';
        foreach ($recipients as $email) {
            if (!$forceResend && po_notification_was_sent($db, $poId, 'due_soon_3_days', $period, $email)) { $result['skipped']++; continue; }
            try {
                $queued = po_notification_outbox_enqueue($db, 'due_soon_3_days', 'purchase_order', $poId, $period, 'email', $email, $subject, $body, $forceResend);
                $result[$queued['created'] ? 'queued' : 'skipped']++;
            } catch (Throwable $e) { $result['errors'][] = 'Could not queue email to ' . $email . ': ' . $e->getMessage(); }
        }
        if (get_system_setting($db, 'po_sms_notifications_enabled', '0') === '1') {
            $smsRecipients = po_notification_sms_recipients($db);
            if (get_system_setting($db, 'po_sms_notify_supplier', '1') === '1') {
                $supplierNumber = po_notification_mobile_number((string) ($po['contact_no'] ?? ''));
                if ($supplierNumber !== '') $smsRecipients[] = $supplierNumber;
            }
            $sms = 'SPAMS: PO ' . ($po['po_number'] ?: $po['system_reference']) . ' from ' . $po['supplier_name'] . ' is due on ' . $po['expected_delivery_date'] . ' (3 days).';
            po_notification_send_sms_to_recipients($db, $poId, 'due_soon_3_days_sms', $period, $smsRecipients, $sms, $result, $forceResend);
        }
    }

    $overdueRows = $enabled ? po_notification_overdue_rows($db) : [];
    foreach ($overdueRows as $po) {
        $poId = (int) $po['id'];
        $days = max(1, (int) floor((strtotime($today) - strtotime((string) $po['expected_delivery_date'])) / 86400));
        $recipients = $internal;
        if (get_system_setting($db, 'po_notify_supplier', '1') === '1' && filter_var($po['supplier_email'] ?? '', FILTER_VALIDATE_EMAIL)) $recipients[] = strtolower($po['supplier_email']);
        $recipients = array_unique($recipients);
        $type = $days === 3 ? 'overdue_3_days' : 'overdue_weekly';
        if ($type === 'overdue_weekly' && !$isWeeklyDay) continue;
        $period = $type === 'overdue_3_days' ? $today : $weekKey;
        $subject = '[UASPMS] Overdue delivery: ' . ($po['po_number'] ?: $po['system_reference']);
        $body = '<p>Delivery for the following purchase order is overdue by <strong>' . $days . ' day(s)</strong>.</p><table border="1" cellpadding="7" cellspacing="0"><tr><th>PO Number</th><th>Supplier</th><th>Expected Delivery</th><th>PO Total</th><th>Undelivered Amount</th></tr><tr><td>' . h($po['po_number'] ?: $po['system_reference']) . '</td><td>' . h($po['supplier_name']) . '</td><td>' . h($po['expected_delivery_date']) . '</td><td>₱' . number_format((float) $po['total_amount'], 2) . '</td><td>₱' . number_format((float) $po['undelivered_amount'], 2) . '</td></tr></table><p>Please coordinate delivery or update the PO.</p>';
        foreach ($recipients as $email) {
            if (!$forceResend && po_notification_was_sent($db, $poId, $type, $period, $email)) { $result['skipped']++; continue; }
            try {
                $queued = po_notification_outbox_enqueue($db, $type, 'purchase_order', $poId, $period, 'email', $email, $subject, $body, $forceResend);
                $result[$queued['created'] ? 'queued' : 'skipped']++;
            } catch (Throwable $e) { $result['errors'][] = 'Could not queue email to ' . $email . ': ' . $e->getMessage(); }
        }
        if (get_system_setting($db, 'po_sms_notifications_enabled', '0') === '1') {
            $smsRecipients = po_notification_sms_recipients($db);
            if (get_system_setting($db, 'po_sms_notify_supplier', '1') === '1') {
                $supplierNumber = po_notification_mobile_number((string) ($po['contact_no'] ?? ''));
                if ($supplierNumber !== '') $smsRecipients[] = $supplierNumber;
            }
            $sms = 'SPAMS: PO ' . ($po['po_number'] ?: $po['system_reference']) . ' from ' . $po['supplier_name'] . ' is overdue by ' . $days . ' day(s). Check email for details.';
            po_notification_send_sms_to_recipients($db, $poId, $type . '_sms', $period, $smsRecipients, $sms, $result, $forceResend);
        }
    }
    if ($enabled && $isWeeklyDay && get_system_setting($db, 'po_delivery_summary_enabled', '1') === '1') {
        $poTotalSelect = schema_has_column($db, 'purchase_orders', 'document_total_amount')
            ? 'COALESCE(NULLIF(po.document_total_amount, 0), po.total_amount)'
            : 'po.total_amount';
        $sql = "SELECT po.po_number, po.system_reference, s.supplier_name, {$poTotalSelect} AS po_total_amount, MAX(r.received_date) AS completed_date
                FROM purchase_orders po
                INNER JOIN suppliers s ON s.id = po.supplier_id
                LEFT JOIN receivings r ON r.purchase_order_id = po.id AND r.status IN ('completed', 'partial')
                WHERE po.status = 'completed'
                GROUP BY po.id, po.po_number, po.system_reference, s.supplier_name, po.total_amount" . (schema_has_column($db, 'purchase_orders', 'document_total_amount') ? ', po.document_total_amount' : '') . "
                ORDER BY completed_date DESC, po.id DESC";
        $rows = ($query = $db->query($sql)) ? $query->fetch_all(MYSQLI_ASSOC) : [];
        if ($rows || $overdueRows) {
            $body = '';
            if ($overdueRows) {
                $body .= '<p><strong>Overdue purchase orders requiring follow-up:</strong></p><table border="1" cellpadding="7" cellspacing="0"><tr><th>PO Number</th><th>Supplier</th><th>Expected Delivery</th><th>PO Total</th><th>Undelivered Amount</th></tr>';
                foreach ($overdueRows as $row) $body .= '<tr><td>' . h($row['po_number'] ?: $row['system_reference']) . '</td><td>' . h($row['supplier_name']) . '</td><td>' . h($row['expected_delivery_date']) . '</td><td>₱' . number_format((float) $row['total_amount'], 2) . '</td><td>₱' . number_format((float) $row['undelivered_amount'], 2) . '</td></tr>';
                $body .= '</table>';
            }
            if ($rows) {
                $body .= '<p><strong>Completed purchase orders:</strong></p><table border="1" cellpadding="7" cellspacing="0"><tr><th>PO Number</th><th>Supplier</th><th>Date Completed / Last Delivery</th><th>PO Total</th></tr>';
                foreach ($rows as $row) $body .= '<tr><td>' . h($row['po_number'] ?: $row['system_reference']) . '</td><td>' . h($row['supplier_name']) . '</td><td>' . h($row['completed_date'] ?: '—') . '</td><td>₱' . number_format((float) $row['po_total_amount'], 2) . '</td></tr>';
                $body .= '</table>';
            }
            foreach ($internal as $email) {
                if (!$forceResend && po_notification_was_sent($db, null, 'delivery_summary', $weekKey, $email)) { $result['skipped']++; continue; }
                try {
                    $queued = po_notification_outbox_enqueue($db, 'delivery_summary', null, null, $weekKey, 'email', $email, '[SPAMS] Weekly purchase order delivery status', $body, $forceResend);
                    $result[$queued['created'] ? 'queued' : 'skipped']++;
                } catch (Throwable $e) { $result['errors'][] = 'Could not queue weekly summary to ' . $email . ': ' . $e->getMessage(); }
            }
        }
    }
    $delivery = po_notification_outbox_process($db, 100);
    $result['sent'] += $delivery['sent'];
    $result['errors'] = array_merge($result['errors'], $delivery['errors']);
    return $result;
}
