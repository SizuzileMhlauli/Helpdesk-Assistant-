<?php
require_once 'functions.php';
$u = require_login();
$staff = is_staff($u);
$id = (int)($_GET['id'] ?? 0);

$t = ticket_with_people($id);
if (!$t || (!$staff && (int)$t['user_id'] !== (int)$u['id'])) {
    http_response_code(404);
    exit('Ticket not found.');
}
$isOwner = (int)$t['user_id'] === (int)$u['id'];
$agents = $staff ? db()->query("SELECT id, name, email FROM users WHERE role IN ('agent','admin') ORDER BY name")->fetchAll() : [];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $pdo = db();

    if ($action === 'comment') {
        $body = trim($_POST['body'] ?? '');
        // Only staff may write internal notes; anyone else's "internal" flag is ignored.
        $internal = $staff && (($_POST['visibility'] ?? 'public') === 'internal');
        [$files, $uploadErrors] = collect_uploads();
        $errors = $uploadErrors;
        if ($body === '') $errors[] = 'Please write a message.';
        if (!$internal && $t['status'] === 'closed') $errors[] = 'This ticket is closed. Reopen it to reply.';

        if (!$errors) {
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO comments (ticket_id, user_id, body, is_internal) VALUES (?,?,?,?)')
                ->execute([$id, $u['id'], $body, $internal ? 1 : 0]);
            $commentId = (int)$pdo->lastInsertId();
            if (!$internal) {
                // A public reply from someone other than the requester counts as the first response.
                if ($staff && !$isOwner && empty($t['first_response_at'])) {
                    $pdo->prepare('UPDATE tickets SET first_response_at = NOW() WHERE id = ?')->execute([$id]);
                }
                // Staff reply on an open ticket moves it to In Progress
                if ($staff && $t['status'] === 'open') {
                    $pdo->prepare("UPDATE tickets SET status = 'in_progress' WHERE id = ?")->execute([$id]);
                    log_activity($id, (int)$u['id'], 'status', STATUSES['open'], STATUSES['in_progress'], 'automatic on first staff reply');
                }
            }
            $pdo->commit();

            $saved = save_uploads($files, $id, $commentId, (int)$u['id']);
            $fresh = ticket_with_people($id);
            if (!$internal) {                                   // internal notes never trigger emails
                if ($isOwner) {
                    if ($fresh['assigned_to'] && (int)$fresh['assigned_to'] !== (int)$u['id']) notify_assignee_of_reply($fresh, $u['name'], $body, $saved);
                } else {
                    notify_requester_of_reply($fresh, $u['name'], $body, $saved);
                }
            }
            flash(($internal ? 'Internal note added.' : 'Reply added.') . ($saved < count($files) ? ' Some attachments could not be saved.' : ''));
            redirect('ticket_view.php?id=' . $id);
        }
    } elseif ($action === 'update' && $staff) {
        $status = $_POST['status'] ?? '';
        $pri    = $_POST['priority'] ?? '';
        $assign = ($_POST['assigned_to'] ?? '') !== '' ? (int)$_POST['assigned_to'] : null;
        $dueIn  = trim($_POST['due_at'] ?? '');
        $manualDue = null;

        if (!isset(STATUSES[$status]) || !isset(PRIORITIES[$pri])) $errors[] = 'Invalid status or priority.';
        $agentNames = array_column($agents, 'name', 'id');
        if ($assign !== null && !isset($agentNames[$assign])) $errors[] = 'You can only assign tickets to agents or admins.';
        if ($dueIn !== '') {
            $ts = strtotime($dueIn);
            if ($ts === false) $errors[] = 'Due date is not a valid date/time.';
            elseif (date('Y-m-d H:i', $ts) !== fmt_dt($t['due_at'])) $manualDue = date('Y-m-d H:i:s', $ts);   // staff typed a new one
        }

        if (!$errors) {
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE tickets SET status = ?, priority = ?, assigned_to = ? WHERE id = ?')
                ->execute([$status, $pri, $assign, $id]);
            $me = (int)$u['id'];
            if ($status !== $t['status'])   log_activity($id, $me, 'status', STATUSES[$t['status']], STATUSES[$status]);
            if ($pri !== $t['priority'])    log_activity($id, $me, 'priority', PRIORITIES[$t['priority']], PRIORITIES[$pri]);
            if ($assign !== ($t['assigned_to'] === null ? null : (int)$t['assigned_to'])) {
                log_activity($id, $me, 'assignee', $t['assignee'] ?? 'Unassigned', $assign === null ? 'Unassigned' : $agentNames[$assign]);
            }
            // Deadlines: follow the priority unless staff typed a specific due date.
            if ($pri !== $t['priority'] || $dueIn === '') apply_sla($id, $pri);
            if ($manualDue !== null) $pdo->prepare('UPDATE tickets SET due_at = ? WHERE id = ?')->execute([$manualDue, $id]);
            $newDue = $pdo->prepare('SELECT due_at FROM tickets WHERE id = ?');
            $newDue->execute([$id]);
            $newDueAt = $newDue->fetchColumn();
            if (fmt_dt($newDueAt) !== fmt_dt($t['due_at'])) {
                log_activity($id, $me, 'due', fmt_dt($t['due_at']), fmt_dt($newDueAt), $manualDue !== null ? 'set manually' : 'from priority');
            }
            $pdo->commit();

            $fresh = ticket_with_people($id);
            if ($status !== $t['status'] && !$isOwner) {
                notify_requester_of_status($fresh, STATUSES[$t['status']], STATUSES[$status], $u['name']);
            }
            if ($assign !== null && $assign !== ($t['assigned_to'] === null ? null : (int)$t['assigned_to']) && $assign !== $me) {
                notify_assignee_of_assignment($fresh, $u['name']);
            }
            flash('Ticket updated.');
            redirect('ticket_view.php?id=' . $id);
        }
    } elseif (($action === 'close' && $isOwner && $t['status'] !== 'closed') || ($action === 'reopen' && $isOwner && $t['status'] === 'closed')) {
        $new = $action === 'close' ? 'closed' : 'open';
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE tickets SET status = ? WHERE id = ?')->execute([$new, $id]);
        log_activity($id, (int)$u['id'], 'status', STATUSES[$t['status']], STATUSES[$new]);
        $pdo->commit();
        flash($action === 'close' ? 'Ticket closed.' : 'Ticket reopened.');
        redirect('ticket_view.php?id=' . $id);
    } else {
        redirect('ticket_view.php?id=' . $id);
    }
}

$cs = db()->prepare('SELECT c.*, u.name, u.role FROM comments c JOIN users u ON u.id = c.user_id
                     WHERE c.ticket_id = ?' . ($staff ? '' : ' AND c.is_internal = 0') . ' ORDER BY c.created_at, c.id');
$cs->execute([$id]);
$comments = $cs->fetchAll();
$attachments = ticket_attachments($id, $staff);

$activity = [];
$canned = [];
if ($staff) {
    $as = db()->prepare('SELECT a.*, u.name AS actor FROM ticket_activity a LEFT JOIN users u ON u.id = a.user_id
                         WHERE a.ticket_id = ? ORDER BY a.created_at DESC, a.id DESC');
    $as->execute([$id]);
    $activity = $as->fetchAll();
    // Canned replies with the placeholders filled in for this ticket.
    $swap = ['{{requester_name}}' => $t['requester'], '{{agent_name}}' => $u['name'], '{{ticket_id}}' => (string)$t['id']];
    foreach (db()->query('SELECT id, title, body FROM canned_replies ORDER BY title')->fetchAll() as $c) {
        $c['body'] = strtr($c['body'], $swap);
        $canned[] = $c;
    }
}
$over = ticket_overdue($t);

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
  <?= render_attachments($attachments[0] ?? []) ?>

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
  <?php foreach ($errors as $err) if (($_POST['action'] ?? '') === 'update'): ?><div class="error"><?= e($err) ?></div><?php endif; ?>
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
    <label>Due date
      <input type="datetime-local" name="due_at" value="<?= $t['due_at'] ? e(date('Y-m-d\TH:i', strtotime($t['due_at']))) : '' ?>">
    </label>
    <button class="btn">Save</button>
  </form>
  <p class="muted small">Changing the priority resets both deadlines to that priority's SLA. Clear the due date to reset it too; type a new one to set it yourself.</p>

  <div class="sla">
    <div class="<?= $over['response'] ? 'sla-bad' : '' ?>">
      <span>First response due</span>
      <strong><?= e(fmt_dt($t['response_due'])) ?></strong>
      <em><?php
        if ($t['first_response_at']) echo 'met ' . e(fmt_dt($t['first_response_at']));
        elseif ($over['response']) echo 'OVERDUE';
        elseif (in_array($t['status'], ['open', 'in_progress'], true)) echo 'awaiting reply';
        else echo '—';
      ?></em>
    </div>
    <div class="<?= $over['resolve'] ? 'sla-bad' : '' ?>">
      <span>Resolution due</span>
      <strong><?= e(fmt_dt($t['due_at'])) ?></strong>
      <em><?= $over['resolve'] ? 'OVERDUE' : (in_array($t['status'], ['open', 'in_progress'], true) ? 'on track' : e(STATUSES[$t['status']])) ?></em>
    </div>
  </div>
</div>
<?php endif; ?>

<h2>Conversation</h2>
<?php if (!$comments): ?><p class="muted">No replies yet.</p><?php endif; ?>
<?php foreach ($comments as $c): $isStaffAuthor = in_array($c['role'], ['agent', 'admin'], true); ?>
  <div class="comment <?= $isStaffAuthor ? 'staff' : '' ?> <?= $c['is_internal'] ? 'internal' : '' ?>">
    <div class="meta"><strong><?= e($c['name']) ?></strong>
      <?= $c['is_internal'] ? '<span class="tag note">🔒 Internal note · staff only</span>' : ($isStaffAuthor ? '<span class="tag">Support</span>' : '') ?>
      · <?= e(date('Y-m-d H:i', strtotime($c['created_at']))) ?></div>
    <div><?= nl2br(e($c['body'])) ?></div>
    <?= render_attachments($attachments[(int)$c['id']] ?? []) ?>
  </div>
<?php endforeach; ?>

<?php $closed = $t['status'] === 'closed'; if (!$closed || $staff): ?>
<div class="card">
  <?php foreach ($errors as $err) if (($_POST['action'] ?? '') === 'comment'): ?><div class="error"><?= e($err) ?></div><?php endif; ?>
  <form method="post" enctype="multipart/form-data" id="replyForm">
    <?= csrf_field() ?><input type="hidden" name="action" value="comment">
    <?php if ($staff): $vis = $_POST['visibility'] ?? ($closed ? 'internal' : 'public'); ?>
      <div class="visibility">
        <label class="radio"><input type="radio" name="visibility" value="public" <?= $vis === 'public' ? 'checked' : '' ?> <?= $closed ? 'disabled' : '' ?>> Public reply <small class="muted">(emailed to <?= e($t['requester']) ?>)</small></label>
        <label class="radio"><input type="radio" name="visibility" value="internal" <?= $vis === 'internal' ? 'checked' : '' ?>> 🔒 Internal note <small class="muted">(staff only, no email)</small></label>
      </div>
      <?php if ($canned): ?>
      <label>Canned reply
        <select id="canned">
          <option value="">Insert a saved reply…</option>
          <?php foreach ($canned as $c): ?><option value="<?= (int)$c['id'] ?>" data-body="<?= e($c['body']) ?>"><?= e($c['title']) ?></option><?php endforeach; ?>
        </select>
      </label>
      <?php endif; ?>
    <?php endif; ?>
    <label><span id="replyLabel"><?= $staff && ($vis ?? '') === 'internal' ? 'Add an internal note' : 'Add a reply' ?></span>
      <textarea name="body" id="replyBody" rows="5" required><?= e($_POST['body'] ?? '') ?></textarea></label>
    <?= upload_field() ?>
    <button class="btn" id="replyBtn"><?= $staff && ($vis ?? '') === 'internal' ? 'Save note' : 'Post reply' ?></button>
  </form>
</div>
<?php if ($staff): ?>
<script>
(function () {
  var form = document.getElementById('replyForm');
  var body = document.getElementById('replyBody');
  var canned = document.getElementById('canned');
  function sync() {
    var internal = form.querySelector('input[name=visibility]:checked').value === 'internal';
    form.classList.toggle('is-internal', internal);
    document.getElementById('replyLabel').textContent = internal ? 'Add an internal note' : 'Add a reply';
    document.getElementById('replyBtn').textContent = internal ? 'Save note' : 'Post reply';
  }
  form.querySelectorAll('input[name=visibility]').forEach(function (r) { r.addEventListener('change', sync); });
  sync();
  if (canned) canned.addEventListener('change', function () {
    var opt = canned.options[canned.selectedIndex];
    if (opt && opt.dataset.body) {
      body.value = body.value.trim() ? body.value.replace(/\s+$/, '') + '\n\n' + opt.dataset.body : opt.dataset.body;
      body.focus();
    }
    canned.selectedIndex = 0;
  });
})();
</script>
<?php endif; ?>
<?php endif; ?>

<?php if ($staff): ?>
<h2>Activity log</h2>
<div class="card activity">
  <?php if (!$activity): ?><p class="muted">No activity recorded yet.</p><?php endif; ?>
  <ul>
    <?php foreach ($activity as $a): ?>
      <li><span class="when"><?= e(date('Y-m-d H:i', strtotime($a['created_at']))) ?></span>
          <strong><?= e($a['actor'] ?? 'Deleted user') ?></strong> <?= e(activity_text($a)) ?></li>
    <?php endforeach; ?>
  </ul>
</div>
<?php endif; ?>
<?php include 'footer.php'; ?>
