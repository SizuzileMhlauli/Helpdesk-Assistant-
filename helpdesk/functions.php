<?php
require_once __DIR__ . '/config.php';
session_start();

const STATUSES   = ['open' => 'Open', 'in_progress' => 'In Progress', 'resolved' => 'Resolved', 'closed' => 'Closed'];
const PRIORITIES = ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'urgent' => 'Urgent'];
const CATEGORIES = ['Hardware', 'Software', 'Network', 'Account', 'Other'];

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function redirect(string $url): never { header("Location: $url"); exit; }

function current_user(): ?array {
    if (empty($_SESSION['uid'])) return null;
    static $user = null;
    if ($user === null) {
        $st = db()->prepare('SELECT id, name, email, role FROM users WHERE id = ?');
        $st->execute([$_SESSION['uid']]);
        $user = $st->fetch() ?: null;
    }
    return $user;
}
function require_login(): array {
    $u = current_user();
    if (!$u) redirect('login.php');
    return $u;
}
function is_staff(?array $u): bool { return $u && in_array($u['role'], ['agent', 'admin'], true); }
function require_admin(): array {
    $u = require_login();
    if ($u['role'] !== 'admin') { http_response_code(403); exit('Forbidden'); }
    return $u;
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(400);
        exit('Invalid form token. Go back and try again.');
    }
}

function flash(?string $msg = null): ?string {
    if ($msg !== null) { $_SESSION['flash'] = $msg; return null; }
    $m = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $m;
}
function badge(string $type, string $value, array $labels): string {
    return '<span class="badge ' . e($type) . '-' . e($value) . '">' . e($labels[$value] ?? $value) . '</span>';
}

function notify_ticket_status_change(array $ticket, string $oldStatus, string $newStatus, string $actorName): bool {
    if (!MAIL_ENABLED || $oldStatus === $newStatus) {
        return false;
    }

    $toEmail = trim((string)($ticket['requester_email'] ?? ''));
    if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $requesterName = trim((string)($ticket['requester_name'] ?? 'there'));
    $title         = str_replace(["\r", "\n"], ' ', (string)($ticket['title'] ?? ''));
    $fromLabel     = STATUSES[$oldStatus] ?? $oldStatus;
    $toLabel       = STATUSES[$newStatus] ?? $newStatus;
    $ticketUrl     = rtrim(APP_BASE_URL, '/') . '/ticket_view.php?id=' . (int)($ticket['id'] ?? 0);

    $subject = 'Ticket #' . (int)($ticket['id'] ?? 0) . " status updated to {$toLabel}";
    $body    = "Hi {$requesterName},\n\n"
             . "The status of your ticket \"{$title}\" has changed:\n"
             . "- From: {$fromLabel}\n"
             . "- To: {$toLabel}\n"
             . "- Updated by: {$actorName}\n\n"
             . "View ticket: {$ticketUrl}\n";

    $safeFromEmail = str_replace(["\r", "\n"], '', MAIL_FROM_EMAIL);
    $safeFromName  = str_replace(["\r", "\n"], ' ', MAIL_FROM_NAME);
    $headers       = "From: {$safeFromName} <{$safeFromEmail}>\r\n"
                   . "Reply-To: {$safeFromEmail}\r\n"
                   . "Content-Type: text/plain; charset=UTF-8\r\n";

    try {
        $sent = @mail($toEmail, $subject, $body, $headers);
        if (!$sent) {
            error_log('Status email failed for ticket #' . (int)($ticket['id'] ?? 0) . " to {$toEmail}");
        }
        return (bool)$sent;
    } catch (Throwable $e) {
        error_log('Status email exception: ' . $e->getMessage());
        return false;
    }
}