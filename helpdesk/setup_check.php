<?php
// Admin-only health page: confirms the database, storage, uploads and email are set up correctly.
require_once 'functions.php';
$admin = require_admin();
$result = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $to = trim($_POST['to'] ?? '');
    $ok = send_mail($to, 'Help Desk test email', "This is a test email from your Help Desk.\n\nIf you can read this, email notifications are working.\nSent: " . date('Y-m-d H:i:s') . "\n");
    $result = ['ok' => $ok, 'to' => $to, 'err' => mail_last_error()];
}

$checks = [];
$add = function (string $name, bool $ok, string $detail) use (&$checks) { $checks[] = [$name, $ok, $detail]; };

try {
    $tables = db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $need = ['users', 'tickets', 'comments', 'attachments', 'ticket_activity', 'canned_replies'];
    $missing = array_diff($need, $tables);
    $add('Database connection', true, 'Connected to "' . DB_NAME . '".');
    $add('Database tables', !$missing, $missing ? 'Missing: ' . implode(', ', $missing) . '. Import schema_hosted.sql (new) or migrate_v2.sql (upgrade).' : 'All 6 tables present.');
    if (!$missing) {
        $cols = db()->query("SHOW COLUMNS FROM tickets LIKE 'response_due'")->fetchAll();
        $add('SLA columns', (bool)$cols, $cols ? 'Present.' : 'tickets.response_due is missing: run migrate_v2.sql.');
    }
} catch (Throwable $e) {
    $add('Database connection', false, $e->getMessage());
}

$up = upload_dir();
$add('Uploads folder writable', is_writable($up), $up . (is_writable($up) ? '' : ' (set the storage/uploads folder permissions to 755 or 775)'));
$add('Storage is web-protected', is_file(STORAGE_DIR . '/.htaccess'), is_file(STORAGE_DIR . '/.htaccess') ? 'storage/.htaccess is in place (blocks direct downloads on Apache).' : 'storage/.htaccess is missing: re-upload it (it is a hidden file).');
$to_bytes = function (string $v): int { $n = (int)$v; return match (strtolower(substr(trim($v), -1))) { 'g' => $n << 30, 'm' => $n << 20, 'k' => $n << 10, default => $n }; };
$maxUp = min($to_bytes(ini_get('upload_max_filesize')), $to_bytes(ini_get('post_max_size')));
$add('PHP upload limit', $maxUp >= UPLOAD_MAX_BYTES, 'upload_max_filesize=' . ini_get('upload_max_filesize') . ', post_max_size=' . ini_get('post_max_size') . ($maxUp >= UPLOAD_MAX_BYTES ? '' : ' (smaller than the ' . human_size(UPLOAD_MAX_BYTES) . ' attachment limit; larger files will be refused)'));
$add('PHP fileinfo extension', class_exists('finfo'), class_exists('finfo') ? 'Available.' : 'Missing: image uploads cannot be verified.');
$add('Time zone', true, APP_TIMEZONE . ' (server time now ' . date('Y-m-d H:i') . ').');
$add('APP_URL', !str_contains(APP_URL, 'localhost') || str_contains($_SERVER['HTTP_HOST'] ?? '', 'localhost'), APP_URL . (str_contains(APP_URL, 'localhost') && !str_contains($_SERVER['HTTP_HOST'] ?? '', 'localhost') ? ' : still "localhost"! Emails will contain broken links. Set APP_URL in config.php to your real address.' : ''));
$mailDetail = 'Transport: ' . MAIL_TRANSPORT;
$mailOk = true;
if (MAIL_TRANSPORT === 'log') { $mailOk = false; $mailDetail .= ' : emails are only written to storage/mail.log, none are sent.'; }
if (MAIL_TRANSPORT !== 'log') {
    $mailDetail = 'Sending through Brevo.';
    if (trim(BREVO_API_KEY) === '') { $mailOk = false; $mailDetail .= ' BREVO_API_KEY is empty.'; }
    if (mail_sender_is_unset()) { $mailOk = false; $mailDetail .= ' Set MAIL_FROM_EMAIL to a sender you verified in Brevo.'; }
}
if (MAIL_TRANSPORT !== 'log' && !function_exists('curl_init')) $mailDetail .= ' (cURL missing, using the slower fallback).';
$add('Email configuration', $mailOk, $mailDetail);

$pageTitle = 'Setup check';
include 'header.php';
?>
<h1>Setup check</h1>
<p class="muted">Quick health check for this install. Delete or ignore this page once everything is green; only admins can open it.</p>

<div class="table-wrap"><table>
  <thead><tr><th>Check</th><th>Result</th></tr></thead>
  <tbody>
  <?php foreach ($checks as [$name, $ok, $detail]): ?>
    <tr><td><strong><?= e($name) ?></strong></td><td><?= $ok ? '✅' : '❌' ?> <?= e($detail) ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table></div>

<div class="card" style="margin-top:20px">
  <h2>Send a test email</h2>
  <?php if ($result): ?>
    <?php if ($result['ok'] && MAIL_TRANSPORT !== 'log'): ?>
      <div class="flash">Brevo accepted the message for <?= e($result['to']) ?>. Check that inbox (and spam). If nothing arrives, look at the Transactional logs in Brevo.</div>
    <?php elseif ($result['ok']): ?>
      <div class="flash">Transport is "log": the message was written to storage/mail.log, not sent.</div>
    <?php else: ?>
      <div class="error">Sending failed: <?= e($result['err']) ?></div>
    <?php endif; ?>
  <?php endif; ?>
  <form method="post" class="row">
    <?= csrf_field() ?>
    <label>Send to <input type="email" name="to" value="<?= e($_POST['to'] ?? $admin['email']) ?>" required></label>
    <button class="btn">Send test email</button>
  </form>
</div>
<?php include 'footer.php'; ?>
