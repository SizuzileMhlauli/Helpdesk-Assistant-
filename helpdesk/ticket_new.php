<?php
require_once 'functions.php';
$u = require_login();
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $title = trim($_POST['title'] ?? '');
    $desc  = trim($_POST['description'] ?? '');
    $cat   = $_POST['category'] ?? '';
    $pri   = $_POST['priority'] ?? 'medium';

    if ($title === '' || strlen($title) > 200) $errors[] = 'Title is required (max 200 characters).';
    if ($desc === '') $errors[] = 'Please describe the issue.';
    if (!in_array($cat, CATEGORIES, true)) $errors[] = 'Choose a category.';
    if (!isset(PRIORITIES[$pri])) $errors[] = 'Choose a priority.';
    [$files, $uploadErrors] = collect_uploads();
    $errors = array_merge($errors, $uploadErrors);

    if (!$errors) {
        db()->prepare('INSERT INTO tickets (user_id, title, description, category, priority) VALUES (?,?,?,?,?)')
            ->execute([$u['id'], $title, $desc, $cat, $pri]);
        $id = (int)db()->lastInsertId();
        apply_sla($id, $pri);
        log_activity($id, (int)$u['id'], 'created');
        $saved = save_uploads($files, $id, null, (int)$u['id']);
        flash('Ticket #' . $id . ' submitted.' . ($saved < count($files) ? ' Some attachments could not be saved.' : ''));
        redirect('ticket_view.php?id=' . $id);
    }
}
$pageTitle = 'New ticket';
include 'header.php';
?>
<div class="card">
  <h1>Submit a ticket</h1>
  <?php foreach ($errors as $err): ?><div class="error"><?= e($err) ?></div><?php endforeach; ?>
  <form method="post" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <label>Title <input name="title" maxlength="200" value="<?= e($_POST['title'] ?? '') ?>" required></label>
    <div class="row">
      <label>Category
        <select name="category">
          <?php foreach (CATEGORIES as $c): ?><option <?= ($_POST['category'] ?? '') === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label>Priority
        <select name="priority">
          <?php foreach (PRIORITIES as $k => $l): ?><option value="<?= e($k) ?>" <?= ($_POST['priority'] ?? 'medium') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
        </select>
      </label>
    </div>
    <label>Description <textarea name="description" rows="7" required><?= e($_POST['description'] ?? '') ?></textarea></label>
    <?= upload_field() ?>
    <button class="btn">Submit ticket</button>
  </form>
</div>
<?php include 'footer.php'; ?>
