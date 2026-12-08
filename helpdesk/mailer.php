<?php
// Email sending + the notification messages. Included by functions.php.
// A failure to send an email must never break the page, so everything here swallows errors
// (and writes them to storage/mail.log).

function mail_clean(string $s): string { return trim(preg_replace('/[\r\n]+/', ' ', $s)); }   // stop header injection

/** The reason the last send_mail() call failed (shown on the Setup check page). */
function mail_last_error(?string $set = null): string {
    static $err = '';
    if ($set !== null) $err = $set;
    return $err;
}

function mail_log(string $line): void {
    if (!is_dir(STORAGE_DIR)) @mkdir(STORAGE_DIR, 0775, true);
    @file_put_contents(STORAGE_DIR . '/mail.log', '[' . date('Y-m-d H:i:s') . "] $line\n", FILE_APPEND | LOCK_EX);
}

/** Send one plain-text email. Returns true on success. Never throws. */
function send_mail(string $to, string $subject, string $body): bool {
    mail_last_error('');
    $to = mail_clean($to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { mail_last_error('Not a valid email address.'); return false; }
    $subject = mail_clean($subject);
    $body = str_replace(["\r\n", "\r"], "\n", $body);
    try {
        switch (MAIL_TRANSPORT) {
            case 'smtp': smtp_send($to, $subject, $body); return true;
            case 'mail':
                $ok = mail_via_php($to, $subject, $body);
                if (!$ok) mail_last_error('PHP mail() returned false (it is usually disabled on shared hosts).');
                return $ok;
            case 'brevo': brevo_send($to, $subject, $body); return true;
            default:
                mail_log("TO: $to | SUBJECT: $subject\n" . $body . "\n" . str_repeat('-', 60));
                return true;
        }
    } catch (Throwable $ex) {
        mail_last_error($ex->getMessage());
        mail_log("FAILED sending to $to ($subject): " . $ex->getMessage());
        return false;
    }
}

function mail_headers(string $to, string $subject): array {
    $fromName = mail_clean(MAIL_FROM_NAME);
    return [
        'Date: ' . date('r'),
        'From: =?UTF-8?B?' . base64_encode($fromName) . '?= <' . mail_clean(MAIL_FROM_EMAIL) . '>',
        'To: <' . $to . '>',
        'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . (parse_url(APP_URL, PHP_URL_HOST) ?: 'localhost') . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
        'Auto-Submitted: auto-generated',
    ];
}

function mail_via_php(string $to, string $subject, string $body): bool {
    $h = mail_headers($to, $subject);
    // mail() adds To: and Subject: itself, so drop them from the extra headers.
    $h = array_values(array_filter($h, fn($x) => !str_starts_with($x, 'To:') && !str_starts_with($x, 'Subject:')));
    return mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', chunk_split(base64_encode($body)), implode("\r\n", $h));
}

/** Send through Brevo's HTTPS API (works where SMTP ports are blocked). Throws on failure. */
function brevo_send(string $to, string $subject, string $body): void {
    if (BREVO_API_KEY === '') throw new RuntimeException('BREVO_API_KEY is empty in config.php');
    $payload = json_encode([
        'sender'      => ['name' => mail_clean(MAIL_FROM_NAME), 'email' => mail_clean(MAIL_FROM_EMAIL)],
        'to'          => [['email' => $to]],
        'subject'     => $subject,
        'textContent' => $body,
    ], JSON_UNESCAPED_UNICODE);
    $headers = ['api-key: ' . BREVO_API_KEY, 'Content-Type: application/json', 'Accept: application/json'];
    if (function_exists('curl_init')) {
        $ch = curl_init(BREVO_API_URL);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $payload, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 6]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($resp === false) throw new RuntimeException("Brevo request failed: $err");
    } else {
        $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $headers), 'content' => $payload,
            'timeout' => 10, 'ignore_errors' => true]]);
        $resp = @file_get_contents(BREVO_API_URL, false, $ctx);
        if ($resp === false) throw new RuntimeException('Brevo request failed (no response)');
        preg_match('#HTTP/\S+ (\d{3})#', $http_response_header[0] ?? '', $m);
        $code = (int)($m[1] ?? 0);
    }
    if ($code < 200 || $code >= 300) throw new RuntimeException("Brevo rejected the email (HTTP $code): " . mb_substr((string)$resp, 0, 300));
}

/** Minimal SMTP client (AUTH LOGIN, STARTTLS or implicit TLS). Throws on any problem. */
function smtp_send(string $to, string $subject, string $body): void {
    $secure = SMTP_SECURE;
    $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . SMTP_HOST . ':' . SMTP_PORT;
    $fp = @stream_socket_client($remote, $errno, $errstr, 10);
    if (!$fp) throw new RuntimeException("SMTP connect failed: $errstr ($errno)");
    stream_set_timeout($fp, 10);

    $read = function () use ($fp): array {
        $text = '';
        while (($line = fgets($fp, 515)) !== false) {
            $text .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') break;   // "250-..." continues, "250 ..." ends
        }
        if ($text === '') throw new RuntimeException('SMTP server closed the connection');
        return [(int)substr($text, 0, 3), trim($text)];
    };
    $cmd = function (string $line, array $okCodes) use ($fp, $read): string {
        fwrite($fp, $line . "\r\n");
        [$code, $text] = $read();
        if (!in_array($code, $okCodes, true)) throw new RuntimeException("SMTP: unexpected reply to '" . (str_starts_with($line, 'AUTH') || strlen($line) > 60 ? substr($line, 0, 10) . '...' : $line) . "': $text");
        return $text;
    };

    try {
        [$code, $text] = $read();
        if ($code !== 220) throw new RuntimeException("SMTP greeting failed: $text");
        $ehlo = 'EHLO ' . (parse_url(APP_URL, PHP_URL_HOST) ?: 'localhost');
        $cmd($ehlo, [250]);
        if ($secure === 'tls') {
            $cmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('SMTP: STARTTLS handshake failed');
            $cmd($ehlo, [250]);
        }
        if (SMTP_USER !== '') {
            $cmd('AUTH LOGIN', [334]);
            $cmd(base64_encode(SMTP_USER), [334]);
            $cmd(base64_encode(SMTP_PASS), [235]);
        }
        $cmd('MAIL FROM:<' . mail_clean(MAIL_FROM_EMAIL) . '>', [250]);
        $cmd('RCPT TO:<' . $to . '>', [250, 251]);
        $cmd('DATA', [354]);
        $msg = implode("\r\n", mail_headers($to, $subject)) . "\r\n\r\n" . chunk_split(base64_encode($body));
        $msg = preg_replace('/^\./m', '..', $msg);               // dot-stuffing
        fwrite($fp, $msg . "\r\n.\r\n");
        [$code, $text] = $read();
        if ($code !== 250) throw new RuntimeException("SMTP: message rejected: $text");
        @fwrite($fp, "QUIT\r\n");
    } finally {
        fclose($fp);
    }
}

// ====================================================================== Notifications
function ticket_url(int $id): string { return rtrim(APP_URL, '/') . '/ticket_view.php?id=' . $id; }
function mail_excerpt(string $s, int $max = 1500): string {
    $s = trim($s);
    return mb_strlen($s) > $max ? mb_substr($s, 0, $max) . "\n[...]" : $s;
}

/** Staff posted a PUBLIC reply -> tell the requester. */
function notify_requester_of_reply(array $t, string $agentName, string $body, int $attachCount = 0): void {
    $msg = "Hi {$t['requester']},\n\n$agentName replied to your ticket #{$t['id']} \"{$t['title']}\":\n\n"
         . mail_excerpt($body) . "\n\n"
         . ($attachCount ? "($attachCount file(s) attached - see the ticket)\n\n" : '')
         . 'View the ticket or reply: ' . ticket_url((int)$t['id']) . "\n";
    send_mail($t['requester_email'], "[Ticket #{$t['id']}] New reply: {$t['title']}", $msg);
}
/** Requester replied -> tell the assigned agent (if any, and not the same person). */
function notify_assignee_of_reply(array $t, string $fromName, string $body, int $attachCount = 0): void {
    if (empty($t['assignee_email'])) return;
    $msg = "Hi {$t['assignee']},\n\n$fromName replied on ticket #{$t['id']} \"{$t['title']}\", which is assigned to you:\n\n"
         . mail_excerpt($body) . "\n\n"
         . ($attachCount ? "($attachCount file(s) attached - see the ticket)\n\n" : '')
         . 'Open the ticket: ' . ticket_url((int)$t['id']) . "\n";
    send_mail($t['assignee_email'], "[Ticket #{$t['id']}] Reply from requester: {$t['title']}", $msg);
}
/** Status changed -> tell the requester. */
function notify_requester_of_status(array $t, string $oldLabel, string $newLabel, string $byName): void {
    $msg = "Hi {$t['requester']},\n\nThe status of your ticket #{$t['id']} \"{$t['title']}\" changed from $oldLabel to $newLabel (updated by $byName).\n\n"
         . 'View the ticket: ' . ticket_url((int)$t['id']) . "\n";
    send_mail($t['requester_email'], "[Ticket #{$t['id']}] Status: $newLabel", $msg);
}
/** Ticket assigned -> tell the new assignee. */
function notify_assignee_of_assignment(array $t, string $byName): void {
    if (empty($t['assignee_email'])) return;
    $due = !empty($t['due_at']) ? 'Due: ' . fmt_dt($t['due_at']) . "\n" : '';
    $msg = "Hi {$t['assignee']},\n\n$byName assigned ticket #{$t['id']} to you.\n\n"
         . "Title: {$t['title']}\nRequester: {$t['requester']}\nPriority: " . (PRIORITIES[$t['priority']] ?? $t['priority']) . "\n$due\n"
         . 'Open the ticket: ' . ticket_url((int)$t['id']) . "\n";
    send_mail($t['assignee_email'], "[Ticket #{$t['id']}] Assigned to you: {$t['title']}", $msg);
}
