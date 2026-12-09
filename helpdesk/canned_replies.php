<?php
// Staff manage the saved replies that show up in the "Canned reply" menu on tickets.
require_once 'functions.php';
$u = require_staff();
$errors = [];
$editing = null;
// Older replies were saved with {{curly}} tags; convert them once so they read normally when edited.
db()->exec("UPDATE canned_replies SET body = REPLACE(REPLACE(REPLACE(body, '{{requester_name}}', '[requester name]'), '{{agent_name}}', '[your name]'), '{{ticket_id}}', '[ticket number]') WHERE body LIKE '%{{%'");
// Previews use real details: your name, plus the requester and number of the newest ticket (if there is one).
$latest = db()->query('SELECT t.id, r.name AS requester FROM tickets t JOIN users r ON r.id = t.user_id ORDER BY t.id DESC LIMIT 1')->fetch() ?: null;
$sample = ['your name' => $u['name']];
if ($latest) { $sample['requester name'] = $latest['requester']; $sample['ticket number'] = (string)$latest['id']; }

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
<p class="muted">Saved answers agents can insert into a reply with one click. Use the buttons under the text box to add the
  requester's name, your name or the ticket number. They are filled in for each ticket.</p>

<div class="card">
  <h2><?= $editing && $editing['id'] ? 'Edit reply' : 'New reply' ?></h2>
  <?php foreach ($errors as $err): ?><div class="error"><?= e($err) ?></div><?php endforeach; ?>
  <form method="post" class="stack-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($editing['id'] ?? 0) ?>">
    <label>Title <input name="title" maxlength="100" value="<?= e($editing['title'] ?? '') ?>" required></label>
    <label>Reply text <textarea name="body" id="cannedBody" rows="7" required><?= e($editing['body'] ?? '') ?></textarea></label>
    <div class="insert-bar">
      <span class="muted small">Add:</span>
      <?php foreach (CANNED_FIELDS as $tag => $label): ?>
        <button type="button" class="btn secondary small" data-tag="[<?= e($tag) ?>]"><?= e($label) ?></button>
      <?php endforeach; ?>
    </div>
    <div class="preview-box">
        <span class="muted small"><?= $latest ? 'Preview using ticket #' . (int)$latest['id'] . ' from ' . e($latest['requester']) : 'Preview (no tickets yet, so [requester name] and [ticket number] stay as they are)' ?></span>
      <div id="cannedPreview" class="preview" data-sample="<?= e(json_encode($sample)) ?>"></div>
    </div>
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
      <td class="muted"><?= e(mb_strimwidth(preg_replace('/\s+/', ' ', canned_fill($r['body'], $sample)), 0, 110, '…')) ?></td>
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
<script>
(function () {
  var body = document.getElementById('cannedBody');
  var preview = document.getElementById('cannedPreview');
  var sample = JSON.parse(preview.dataset.sample);
  function render() {
    preview.textContent = body.value.replace(/\[\s*([A-Za-z ]+?)\s*\]/g, function (all, tag) {
      var v = sample[tag.toLowerCase()];
      return v === undefined ? all : v;
    });
  }
  document.querySelectorAll('.insert-bar button').forEach(function (b) {
    b.addEventListener('click', function () {
      var start = body.selectionStart, end = body.selectionEnd;
      body.value = body.value.slice(0, start) + b.dataset.tag + body.value.slice(end);
      body.selectionStart = body.selectionEnd = start + b.dataset.tag.length;
      body.focus();
      render();
    });
  });
  body.addEventListener('input', render);
  render();
})();
</script>
<?php include 'footer.php'; ?>