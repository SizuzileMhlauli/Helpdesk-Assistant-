<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/mailer.php';
session_start();

const STATUSES   = ['open' => 'Open', 'in_progress' => 'In Progress', 'resolved' => 'Resolved', 'closed' => 'Closed'];
const PRIORITIES = ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'urgent' => 'Urgent'];
const CATEGORIES = ['Hardware', 'Software', 'Network', 'Account', 'Other'];

/** Details a canned reply can fill in automatically. tag => button label. */
const CANNED_FIELDS = ['requester name' => 'Requester name', 'your name' => 'Your name', 'ticket number' => 'Ticket number'];

/** Turn the old {{requester_name}} style into the [requester name] style. */
function canned_normalize(string $body): string {
    return strtr($body, ['{{requester_name}}' => '[requester name]', '{{agent_name}}' => '[your name]', '{{ticket_id}}' => '[ticket number]']);
}
/** Fill a canned reply's [tags]. $values is tag => text. Unknown [bracketed text] is left alone. */
function canned_fill(string $body, array $values): string {
    return preg_replace_callback('/\[\s*([A-Za-z ]+?)\s*\]/', fn($m) => $values[strtolower($m[1])] ?? $m[0], canned_normalize($body));
}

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
function require_staff(): array {
    $u = require_login();
    if (!is_staff($u)) { http_response_code(403); exit('Forbidden'); }
    return $u;
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check(): void {
    // When an upload is bigger than php.ini's post_max_size, PHP drops the whole POST body,
    // which would otherwise look like a bad CSRF token.
    if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        http_response_code(413);
        exit('That upload is too large for the server (post_max_size is ' . e(ini_get('post_max_size')) . '). Go back and attach smaller files.');
    }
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

// ====================================================================== Activity log
/** Record who did what to a ticket. Values are stored as readable text snapshots. */
function log_activity(int $ticketId, ?int $userId, string $action, ?string $old = null, ?string $new = null, ?string $note = null): void {
    db()->prepare('INSERT INTO ticket_activity (ticket_id, user_id, action, old_value, new_value, note) VALUES (?,?,?,?,?,?)')
        ->execute([$ticketId, $userId, $action, $old, $new, $note]);
}
function activity_text(array $a): string {
    $old = $a['old_value'] ?? ''; $new = $a['new_value'] ?? '';
    $txt = match ($a['action']) {
        'created'  => 'created the ticket',
        'status'   => "changed status from $old to $new",
        'assignee' => "changed assignee from $old to $new",
        'priority' => "changed priority from $old to $new",
        'due'      => "changed due date from $old to $new",
        default    => $a['action'],
    };
    return $a['note'] ? "$txt ({$a['note']})" : $txt;
}

// ====================================================================== SLA / due dates
/** Compact SQL fragment: is this ticket (alias $a) past its response deadline or due date? */
function overdue_sql(string $a = 't'): string {
    return "($a.status IN ('open','in_progress') AND (($a.first_response_at IS NULL AND $a.response_due < NOW()) OR $a.due_at < NOW()))";
}
/** Returns ['response' => bool, 'resolve' => bool] for a fetched ticket row. */
function ticket_overdue(array $t): array {
    $now = time();
    $active = in_array($t['status'], ['open', 'in_progress'], true);
    return [
        'response' => $active && empty($t['first_response_at']) && !empty($t['response_due']) && strtotime($t['response_due']) < $now,
        'resolve'  => $active && !empty($t['due_at']) && strtotime($t['due_at']) < $now,
    ];
}
/** Set SLA deadlines from the ticket's created_at for its current priority. */
function apply_sla(int $ticketId, string $priority): void {
    $h = SLA_HOURS[$priority] ?? SLA_HOURS['medium'];
    db()->prepare('UPDATE tickets SET response_due = DATE_ADD(created_at, INTERVAL ? HOUR),
                                      due_at       = DATE_ADD(created_at, INTERVAL ? HOUR) WHERE id = ?')
        ->execute([$h['response'], $h['resolve'], $ticketId]);
}
function fmt_dt(?string $s): string { return $s ? date('Y-m-d H:i', strtotime($s)) : '—'; }

// ====================================================================== Attachments
function upload_dir(): string {
    $d = STORAGE_DIR . '/uploads';
    if (!is_dir($d)) mkdir($d, 0775, true);
    return $d;
}
function human_size(int $b): string {
    return $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : ($b >= 1024 ? round($b / 1024) . ' KB' : $b . ' B');
}
function safe_filename(string $name): string {
    $name = basename(str_replace('\\', '/', $name));
    $name = preg_replace('/[\x00-\x1f\x7f"<>|:*?]/u', '_', $name) ?? 'file';
    $name = mb_substr($name, 0, 150);
    return $name === '' ? 'file' : $name;
}
/**
 * Validate the files posted in $_FILES[$field]. Returns [validFiles, errors].
 * Each valid file: ['tmp','name','ext','mime','size'].
 */
function collect_uploads(string $field = 'attachments'): array {
    $files = []; $errors = [];
    if (empty($_FILES[$field]) || !is_array($_FILES[$field]['name'])) return [[], []];
    $f = $_FILES[$field];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $count = 0;
    foreach ($f['name'] as $i => $origName) {
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        $label = safe_filename((string)$origName);
        if (++$count > UPLOAD_MAX_FILES) { $errors[] = 'You can attach at most ' . UPLOAD_MAX_FILES . ' files at a time.'; break; }
        if ($f['error'][$i] === UPLOAD_ERR_INI_SIZE || $f['error'][$i] === UPLOAD_ERR_FORM_SIZE) {
            $errors[] = "$label is larger than the server allows."; continue;
        }
        if ($f['error'][$i] !== UPLOAD_ERR_OK) { $errors[] = "$label could not be uploaded (error {$f['error'][$i]})."; continue; }
        $size = (int)$f['size'][$i];
        if ($size > UPLOAD_MAX_BYTES) { $errors[] = "$label is larger than " . human_size(UPLOAD_MAX_BYTES) . '.'; continue; }
        if ($size === 0) { $errors[] = "$label is empty."; continue; }
        $ext = strtolower(pathinfo($label, PATHINFO_EXTENSION));
        if (!isset(UPLOAD_ALLOWED[$ext])) { $errors[] = "$label: .$ext files are not allowed."; continue; }
        if (!is_uploaded_file($f['tmp_name'][$i])) { $errors[] = "$label was not a valid upload."; continue; }
        // Content must match the extension for images and PDFs.
        $real = $finfo->file($f['tmp_name'][$i]);
        $expected = UPLOAD_ALLOWED[$ext];
        if ((str_starts_with($expected, 'image/') || $ext === 'pdf') && $real !== $expected) {
            $errors[] = "$label does not look like a real ." . $ext . ' file.'; continue;
        }
        $files[] = ['tmp' => $f['tmp_name'][$i], 'name' => $label, 'ext' => $ext, 'mime' => $expected, 'size' => $size];
    }
    return [$files, $errors];
}
/** Move validated files into storage and record them. Returns number saved. */
function save_uploads(array $files, int $ticketId, ?int $commentId, int $userId): int {
    $saved = 0; $dir = upload_dir();
    foreach ($files as $file) {
        $stored = bin2hex(random_bytes(16));
        if (!move_uploaded_file($file['tmp'], "$dir/$stored")) continue;
        db()->prepare('INSERT INTO attachments (ticket_id, comment_id, user_id, original_name, stored_name, mime, size) VALUES (?,?,?,?,?,?,?)')
            ->execute([$ticketId, $commentId, $userId, $file['name'], $stored, $file['mime'], $file['size']]);
        $saved++;
    }
    return $saved;
}
/** Attachments for a ticket, grouped by comment id (0 = the ticket itself). Hides internal-note files from non-staff. */
function ticket_attachments(int $ticketId, bool $staff): array {
    $sql = 'SELECT a.*, COALESCE(c.is_internal, 0) AS internal FROM attachments a
            LEFT JOIN comments c ON c.id = a.comment_id WHERE a.ticket_id = ?'
         . ($staff ? '' : ' AND COALESCE(c.is_internal, 0) = 0') . ' ORDER BY a.id';
    $st = db()->prepare($sql); $st->execute([$ticketId]);
    $by = [];
    foreach ($st->fetchAll() as $a) $by[(int)$a['comment_id']][] = $a;
    return $by;
}
function render_attachments(array $list): string {
    if (!$list) return '';
    $h = '<div class="attachments">';
    foreach ($list as $a) {
        $url = 'download.php?id=' . (int)$a['id'];
        if (str_starts_with($a['mime'], 'image/')) {
            $h .= '<a class="thumb" href="' . $url . '" target="_blank" rel="noopener"><img src="' . $url . '" alt="' . e($a['original_name']) . '" loading="lazy"><span>' . e($a['original_name']) . '</span></a>';
        } else {
            $h .= '<a class="file" href="' . $url . '">📎 ' . e($a['original_name']) . ' <small>(' . e(human_size((int)$a['size'])) . ')</small></a>';
        }
    }
    return $h . '</div>';
}
/** Reusable <input type=file> with the limits spelled out. */
function upload_field(): string {
    return '<label>Attachments <small class="muted">(screenshots, logs, documents; up to ' . UPLOAD_MAX_FILES . ' files, ' . human_size(UPLOAD_MAX_BYTES) . ' each)</small>'
         . '<input type="file" name="attachments[]" multiple accept="' . e('.' . implode(',.', array_keys(UPLOAD_ALLOWED))) . '"></label>';
}

/** Fetch a ticket with requester + assignee names and emails. */
function ticket_with_people(int $id): ?array {
    $st = db()->prepare('SELECT t.*, r.name AS requester, r.email AS requester_email, a.name AS assignee, a.email AS assignee_email
                         FROM tickets t JOIN users r ON r.id = t.user_id
                         LEFT JOIN users a ON a.id = t.assigned_to WHERE t.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}