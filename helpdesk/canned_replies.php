<?php
// Staff manage the saved replies that show up in the "Canned reply" menu on tickets.
require_once 'functions.php';
$u = require_staff();
$errors = [];
$editing = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $cid = (int)($_POST['id'] ?? 0);
    if ($action === 'delete' && $cid) {
        db()->prepare('DELETE FROM canned_replies WHERE id = ?')->execute([$cid]);
        flash('Canned reply deleted.');
        redirect('canned_replies.php');
    }
    if ($action === 'save') {
        $title = trim($_POST['title'] ?? '');
        $body  = trim($_POST['body'] ?? '');
        if ($title === '' || mb_strlen($title) > 100) $errors[] = 'Title is required (max 100 characters).';
        if ($body === '') $errors[] = 'The reply text is required.';
        if (!$errors) {
            if ($cid) {
                db()->prepare('UPDATE canned_replies SET title = ?, body = ? WHERE id = ?')->execute([$title, $body, $cid]);
                flash('Canned reply updated.');
            } else {
                db()->prepare('INSERT INTO canned_replies (title, body, created_by) VALUES (?,?,?)')->execute([$title, $body, $u['id']]);
                flash('Canned reply added.');
            }
            redirect('canned_replies.php');
        }
        $editing = ['id' => $cid, 'title' => $title, 'body' => $body];   // redisplay what was typed
    }
}
if (!$editing && isset($_GET['edit'])) {
    $st = db()->prepare('SELECT id, title, body FROM canned_replies WHERE id = ?');
    $st->execute([(int)$_GET['edit']]);
    $editing = $st->fetch() ?: null;
}
$replies = db()->query('SELECT r.*, u.name AS author FROM canned_replies r LEFT JOIN users u ON u.id = r.created_by ORDER BY r.title')->fetchAll();

$pageTitle = 'Canned replies';
include 'header.php';
?>
<h1>Canned replies</h1>
<p class="muted">Saved answers agents can insert into a reply with one click. Placeholders are filled in per ticket:
  <code>{{requester_name}}</code>, <code>{{agent_name}}</code>, <code>{{ticket_id}}</code>.</p>

<div class="card">
  <h2><?= $editing && $editing['id'] ? 'Edit reply' : 'New reply' ?></h2>
  <?php foreach ($errors as $err): ?><div class="error"><?= e($err) ?></div><?php endforeach; ?>
  <form method="post" class="stack-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($editing['id'] ?? 0) ?>">
    <label>Title <input name="title" maxlength="100" value="<?= e($editing['title'] ?? '') ?>" required></label>
    <label>Reply text <textarea name="body" rows="7" required><?= e($editing['body'] ?? '') ?></textarea></label>
    <button class="btn"><?= $editing && $editing['id'] ? 'Save changes' : 'Add reply' ?></button>
    <?php if ($editing && $editing['id']): ?><a class="btn secondary" href="canned_replies.php">Cancel</a><?php endif; ?>
  </form>
</div>

<?php if (!$replies): ?><p class="muted">No canned replies yet.</p><?php else: ?>
<div class="table-wrap">
<table>
  <thead><tr><th>Title</th><th>Preview</th><th>Added by</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($replies as $r): ?>
    <tr>
      <td><strong><?= e($r['title']) ?></strong></td>
      <td class="muted"><?= e(mb_strimwidth(preg_replace('/\s+/', ' ', $r['body']), 0, 110, '…')) ?></td>
      <td><?= e($r['author'] ?? '—') ?></td>
      <td class="actions">
        <a class="btn secondary small" href="?edit=<?= (int)$r['id'] ?>">Edit</a>
        <form method="post" class="inline" onsubmit="return confirm('Delete this canned reply?')">
          <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
          <button class="btn danger small">Delete</button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
<?php include 'footer.php'; ?>
