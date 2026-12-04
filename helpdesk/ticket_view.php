<?php
require_once 'functions.php';
$u = require_login();
$staff = is_staff($u);
$id = (int)($_GET['id'] ?? 0);

$st = db()->prepare('SELECT t.*, r.name AS requester, r.email AS requester_email, a.name AS assignee
                     FROM tickets t JOIN users r ON r.id = t.user_id
                     LEFT JOIN users a ON a.id = t.assigned_to WHERE t.id = ?');
$st->execute([$id]);
$t = $st->fetch();
if (!$t || (!$staff && (int)$t['user_id'] !== (int)$u['id'])) {
    http_response_code(404);
    exit('Ticket not found.');
}
$isOwner = (int)$t['user_id'] === (int)$u['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $oldStatus = (string)$t['status'];

    if ($action === 'comment') {
        $body = trim($_POST['body'] ?? '');
        if ($body !== '') {
            db()->prepare('INSERT INTO comments (ticket_id, user_id, body) VALUES (?,?,?)')->execute([$id, $u['id'], $body]);
            // Staff reply on an open ticket moves it to In Progress
            if ($staff && $oldStatus === 'open') {
                db()->prepare("UPDATE tickets SET status = 'in_progress' WHERE id = ?")->execute([$id]);
                $t['status'] = 'in_progress';
                notify_ticket_status_change($t, $oldStatus, 'in_progress', $u['name']);
            }
            flash('Reply added.');
        }
    } elseif ($action === 'update' && $staff) {
        $status = $_POST['status'] ?? '';
        $pri    = $_POST['priority'] ?? '';
        $assign = $_POST['assigned_to'] !== '' ? (int)$_POST['assigned_to'] : null;
        if (isset(STATUSES[$status]) && isset(PRIORITIES[$pri])) {
            db()->prepare('UPDATE tickets SET status = ?, priority = ?, assigned_to = ? WHERE id = ?')
                ->execute([$status, $pri, $assign, $id]);
            $t['status'] = $status;
            if ($status !== $oldStatus) {
                notify_ticket_status_change($t, $oldStatus, $status, $u['name']);
            }
            flash('Ticket updated.');
        }
    } elseif ($action === 'close' && $isOwner) {
        db()->prepare("UPDATE tickets SET status = 'closed' WHERE id = ?")->execute([$id]);
        $t['status'] = 'closed';
        if ($oldStatus !== 'closed') {
            notify_ticket_status_change($t, $oldStatus, 'closed', $u['name']);
        }
        flash('Ticket closed.');
    } elseif ($action === 'reopen' && $isOwner) {
        db()->prepare("UPDATE tickets SET status = 'open' WHERE id = ?")->execute([$id]);
        $t['status'] = 'open';
        if ($oldStatus !== 'open') {
            notify_ticket_status_change($t, $oldStatus, 'open', $u['name']);
        }
        flash('Ticket reopened.');
    }
    redirect('ticket_view.php?id=' . $id);
}

$cs = db()->prepare('SELECT c.*, u.name, u.role FROM comments c JOIN users u ON u.id = c.user_id WHERE c.ticket_id = ? ORDER BY c.created_at');
$cs->execute([$id]);
$comments = $cs->fetchAll();

$agents = $staff ? db()->query("SELECT id, name FROM users WHERE role IN ('agent','admin') ORDER BY name")->fetchAll() : [];

$pageTitle = 'Ticket #' . $id;
include 'header.php';
?>
<p><a href="index.php">&larr; Back to tickets</a></p>
<div class="card">
  <div class="ticket-head">
    <h1>#<?= (int)$t['id'] ?> · <?= e($t['title']) ?></h1>
    <div><?= badge('p', $t['priority'], PRIORITIES) ?> <?= badge('s', $t['status'], STATUSES) ?></div>
  </div>
  <p class="muted">
    <?= e($t['category']) ?> · Requested by <?= e($t['requester']) ?> on <?= e(date('Y-m-d H:i', strtotime($t['created_at']))) ?>
    · Assigned to <?= e($t['assignee'] ?? 'nobody yet') ?>
  </p>
  <p class="body"><?= nl2br(e($t['description'])) ?></p>

  <?php if ($isOwner): ?>
    <form method="post" class="inline">
      <?= csrf_field() ?>
      <?php if ($t['status'] === 'closed'): ?>
        <input type="hidden" name="action" value="reopen"><button class="btn secondary">Reopen ticket</button>
      <?php else: ?>
        <input type="hidden" name="action" value="close"><button class="btn secondary">Close ticket</button>
      <?php endif; ?>
    </form>
  <?php endif; ?>
</div>

<?php if ($staff): ?>
<div class="card">
  <h2>Manage ticket</h2>
  <form method="post" class="row">
    <?= csrf_field() ?><input type="hidden" name="action" value="update">
    <label>Status
      <select name="status"><?php foreach (STATUSES as $k => $l): ?><option value="<?= e($k) ?>" <?= $t['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
    </label>
    <label>Priority
      <select name="priority"><?php foreach (PRIORITIES as $k => $l): ?><option value="<?= e($k) ?>" <?= $t['priority'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
    </label>
    <label>Assign to
      <select name="assigned_to">
        <option value="">Unassigned</option>
        <?php foreach ($agents as $a): ?><option value="<?= (int)$a['id'] ?>" <?= (int)$t['assigned_to'] === (int)$a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?>
      </select>
    </label>
    <button class="btn">Save</button>
  </form>
</div>
<?php endif; ?>

<h2>Conversation</h2>
<?php if (!$comments): ?><p class="muted">No replies yet.</p><?php endif; ?>
<?php foreach ($comments as $c): ?>
  <div class="comment <?= in_array($c['role'], ['agent','admin']) ? 'staff' : '' ?>">
    <div class="meta"><strong><?= e($c['name']) ?></strong> <?= in_array($c['role'], ['agent','admin']) ? '<span class="tag">Support</span>' : '' ?>
      · <?= e(date('Y-m-d H:i', strtotime($c['created_at']))) ?></div>
    <div><?= nl2br(e($c['body'])) ?></div>
  </div>
<?php endforeach; ?>

<?php if ($t['status'] !== 'closed'): ?>
<div class="card">
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="comment">
    <label>Add a reply <textarea name="body" rows="4" required></textarea></label>
    <button class="btn">Post reply</button>
  </form>
</div>
<?php endif; ?>
<?php include 'footer.php'; ?>