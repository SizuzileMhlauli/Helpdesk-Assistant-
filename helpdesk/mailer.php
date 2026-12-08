<?php
// Email sending + the notification messages. Included by functions.php.
// A failure to send an email must never break the page, so everything here swallows errors
// (and writes them to storage/mail.log).

function mail_clean(string $s): string { return trim(preg_replace('/[\r\n]+/', ' ', $s)); }   // one line only (subjects, names)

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

/**
 * Send one email through Brevo. Returns true when Brevo accepts it. Never throws.
 * MAIL_TRANSPORT 'log' writes to storage/mail.log instead; any other value sends through Brevo
 * (so an older config.local.php that still says 'smtp' keeps working).
 */
function send_mail(string $to, string $subject, string $body): bool {
    mail_last_error('');
    $to = mail_clean($to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { mail_last_error('Not a valid email address.'); return false; }
    $subject = mail_clean($subject);
    $body = str_replace(["\r\n", "\r"], "\n", $body);
    try {
        if (MAIL_TRANSPORT === 'log') {
            mail_log("TO: $to | SUBJECT: $subject\n" . $body . "\n" . str_repeat('-', 60));
        } else {
            brevo_send($to, $subject, $body);
        }
        return true;
    } catch (Throwable $ex) {
        mail_last_error($ex->getMessage());
        mail_log("FAILED sending to $to ($subject): " . $ex->getMessage());
        return false;
    }
}

/** True while MAIL_FROM_EMAIL is still a placeholder or not an email address. */
function mail_sender_is_unset(): bool {
    $from = mail_clean(MAIL_FROM_EMAIL);
    return !filter_var($from, FILTER_VALIDATE_EMAIL) || str_ends_with(strtolower($from), '@example.com');
}

/** HTML version of a plain-text message: everything escaped, links made clickable. */
function mail_html(string $text): string {
    $html = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $html = preg_replace('~https?://[^\s<>"\']+~', '<a href="$0">$0</a>', $html);
    return '<!DOCTYPE html><html><body style="font-family:Arial,sans-serif;font-size:14px;line-height:1.5">'
         . nl2br($html) . '</body></html>';
}

/** Send through Brevo's HTTPS API (POST /v3/smtp/email). Throws on failure. */
function brevo_send(string $to, string $subject, string $body): void {
    $key = trim(BREVO_API_KEY);
    if ($key === '') throw new RuntimeException('BREVO_API_KEY is empty. Add it to config.local.php.');
    if (mail_sender_is_unset()) throw new RuntimeException('Set MAIL_FROM_EMAIL in config.local.php to a sender you verified in Brevo.');

    $payload = json_encode([
        'sender'      => ['name' => mail_clean(MAIL_FROM_NAME), 'email' => mail_clean(MAIL_FROM_EMAIL)],
        'to'          => [['email' => $to]],
        'subject'     => $subject,
        'htmlContent' => mail_html($body),
        'textContent' => $body,
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    $headers = ['api-key: ' . $key, 'Content-Type: application/json', 'Accept: application/json'];

    if (function_exists('curl_init')) {
        $ch = curl_init(BREVO_API_URL);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $payload, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 6]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($resp === false) throw new RuntimeException('Could not reach Brevo: ' . curl_error($ch));
    } else {
        $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $headers), 'content' => $payload,
            'timeout' => 10, 'ignore_errors' => true]]);
        $resp = @file_get_contents(BREVO_API_URL, false, $ctx);
        if ($resp === false) throw new RuntimeException('Could not reach Brevo (no response).');
        preg_match('#HTTP/\S+ (\d{3})#', $http_response_header[0] ?? '', $m);
        $code = (int)($m[1] ?? 0);
    }

    if ($code < 200 || $code >= 300) {
        $json = json_decode((string)$resp, true);
        $why  = is_array($json) && isset($json['message']) ? (string)$json['message'] : substr((string)$resp, 0, 300);
        $hint = $code === 401 ? ' Check the API key, and that this server\'s IP is allowed under Brevo > Security > Authorized IPs.' : '';
        throw new RuntimeException("Brevo rejected the email (HTTP $code): $why$hint");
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
