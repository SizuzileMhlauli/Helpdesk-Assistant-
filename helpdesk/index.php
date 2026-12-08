<?php
require_once 'functions.php';
$u = require_login();
$staff = is_staff($u);

$status   = $_GET['status'] ?? '';
$priority = $_GET['priority'] ?? '';
$q        = trim($_GET['q'] ?? '');
$onlyOverdue = $staff && ($_GET['overdue'] ?? '') === '1';

$where = []; $params = [];
if (!$staff) { $where[] = 't.user_id = :uid'; $params[':uid'] = $u['id']; }
if (isset(STATUSES[$status]))     { $where[] = 't.status = :status';     $params[':status'] = $status; }
if (isset(PRIORITIES[$priority])) { $where[] = 't.priority = :priority'; $params[':priority'] = $priority; }
if ($onlyOverdue) $where[] = overdue_sql('t');
if ($q !== '') {
    $where[] = '(t.title LIKE :q1 OR t.description LIKE :q2)';
    $params[':q1'] = $params[':q2'] = "%$q%";
}
$sql = 'SELECT t.*, r.name AS requester, a.name AS assignee
        FROM tickets t
        JOIN users r ON r.id = t.user_id
        LEFT JOIN users a ON a.id = t.assigned_to'
     . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
     . ' ORDER BY FIELD(t.priority,"urgent","high","medium","low"), t.created_at DESC';
$st = db()->prepare($sql);
$st->execute($params);
$tickets = $st->fetchAll();

// Dashboard counts (scoped to what this user can see)
$cSql = 'SELECT status, COUNT(*) c FROM tickets' . ($staff ? '' : ' WHERE user_id = ?') . ' GROUP BY status';
$cSt = db()->prepare($cSql);
$cSt->execute($staff ? [] : [$u['id']]);
$counts = array_fill_keys(array_keys(STATUSES), 0);
foreach ($cSt->fetchAll() as $r) $counts[$r['status']] = (int)$r['c'];
$overdueCount = $staff ? (int)db()->query('SELECT COUNT(*) FROM tickets t WHERE ' . overdue_sql('t'))->fetchColumn() : 0;

$pageTitle = 'Tickets';
include 'header.php';
?>
<h1><?= $staff ? 'All tickets' : 'My tickets' ?><?= $onlyOverdue ? ' <small class="muted">· overdue only</small>' : '' ?></h1>

<div class="stats">
  <?php foreach (STATUSES as $k => $label): ?>
    <a class="stat" href="?status=<?= e($k) ?>"><strong><?= $counts[$k] ?></strong><span><?= e($label) ?></span></a>
  <?php endforeach; ?>
  <?php if ($staff): ?>
    <a class="stat overdue <?= $overdueCount ? 'has' : '' ?>" href="?overdue=1"><strong><?= $overdueCount ?></strong><span>Overdue</span></a>
  <?php endif; ?>
</div>

<form class="filters" method="get">
  <input name="q" placeholder="Search tickets..." value="<?= e($q) ?>">
  <select name="status">
    <option value="">All statuses</option>
    <?php foreach (STATUSES as $k => $l): ?><option value="<?= e($k) ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
  </select>
  <select name="priority">
    <option value="">All priorities</option>
    <?php foreach (PRIORITIES as $k => $l): ?><option value="<?= e($k) ?>" <?= $priority === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
  </select>
  <?php if ($onlyOverdue): ?><input type="hidden" name="overdue" value="1"><?php endif; ?>
  <button class="btn">Filter</button>
  <a class="btn secondary" href="index.php">Reset</a>
</form>

<?php if (!$tickets): ?>
  <p class="muted">No tickets found. <a href="ticket_new.php">Create one</a>.</p>
<?php else: ?>
<div class="table-wrap">
<table>
  <thead><tr><th>#</th><th>Title</th><th>Category</th><th>Priority</th><th>Status</th><?php if ($staff): ?><th>Requester</th><?php endif; ?><th>Assigned</th><?php if ($staff): ?><th>Due</th><?php endif; ?><th>Created</th></tr></thead>
  <tbody>
  <?php foreach ($tickets as $t): $ov = ticket_overdue($t); ?>
    <tr class="<?= $ov['response'] || $ov['resolve'] ? 'row-overdue' : '' ?>">
      <td><?= (int)$t['id'] ?></td>
      <td><a href="ticket_view.php?id=<?= (int)$t['id'] ?>"><?= e($t['title']) ?></a></td>
      <td><?= e($t['category']) ?></td>
      <td><?= badge('p', $t['priority'], PRIORITIES) ?></td>
      <td><?= badge('s', $t['status'], STATUSES) ?></td>
      <?php if ($staff): ?><td><?= e($t['requester']) ?></td><?php endif; ?>
      <td><?= e($t['assignee'] ?? '—') ?></td>
      <?php if ($staff): ?>
      <td class="due">
        <?php if ($ov['response']): ?><span class="flag">Response overdue</span><?php endif; ?>
        <?php if ($ov['resolve']): ?><span class="flag">Overdue</span><?php endif; ?>
        <?php if (!$ov['response'] && !$ov['resolve']): ?><?= in_array($t['status'], ['open', 'in_progress'], true) ? e(fmt_dt($t['due_at'])) : '—' ?><?php else: ?><small><?= e(fmt_dt($t['due_at'])) ?></small><?php endif; ?>
      </td>
      <?php endif; ?>
      <td><?= e(date('Y-m-d H:i', strtotime($t['created_at']))) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
<?php include 'footer.php'; ?>
