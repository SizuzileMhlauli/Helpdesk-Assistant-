<?php
// Serves an attachment after checking the viewer is allowed to see its ticket.
require_once 'functions.php';
$u = require_login();
$staff = is_staff($u);

$st = db()->prepare('SELECT a.*, t.user_id AS ticket_owner, COALESCE(c.is_internal, 0) AS internal
                     FROM attachments a
                     JOIN tickets t ON t.id = a.ticket_id
                     LEFT JOIN comments c ON c.id = a.comment_id
                     WHERE a.id = ?');
$st->execute([(int)($_GET['id'] ?? 0)]);
$a = $st->fetch();

// Same 404 for "doesn't exist" and "not yours" so IDs can't be probed.
if (!$a || (!$staff && ((int)$a['ticket_owner'] !== (int)$u['id'] || (int)$a['internal'] === 1))) {
    http_response_code(404);
    exit('File not found.');
}
$path = upload_dir() . '/' . $a['stored_name'];
if (!preg_match('/^[a-f0-9]{32}$/', $a['stored_name']) || !is_file($path)) {
    http_response_code(404);
    exit('File not found.');
}

$isImage = str_starts_with($a['mime'], 'image/');
$ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $a['original_name']);
header('Content-Type: ' . $a['mime']);
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
header('Content-Disposition: ' . ($isImage ? 'inline' : 'attachment') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($a['original_name']));
header('Cache-Control: private, max-age=3600');
readfile($path);
