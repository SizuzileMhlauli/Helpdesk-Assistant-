<?php
require_once 'functions.php';
$admin = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $uid  = (int)($_POST['user_id'] ?? 0);
    $role = $_POST['role'] ?? '';
    if (in_array($role, ['user', 'agent', 'admin'], true) && $uid !== (int)$admin['id']) {
        db()->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$role, $uid]);
        flash('Role updated.');
    }
    redirect('admin_users.php');
}
$users = db()->query('SELECT id, name, email, role, created_at FROM users ORDER BY created_at')->fetchAll();
$pageTitle = 'Users';
include 'header.php';
?>
<h1>Users</h1>
<div class="table-wrap">
<table>
  <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Joined</th></tr></thead>
  <tbody>
  <?php foreach ($users as $x): ?>
    <tr>
      <td><?= e($x['name']) ?></td>
      <td><?= e($x['email']) ?></td>
      <td>
        <?php if ((int)$x['id'] === (int)$admin['id']): ?>
          <?= e($x['role']) ?> (you)
        <?php else: ?>
          <form method="post" class="inline">
            <?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int)$x['id'] ?>">
            <select name="role" onchange="this.form.submit()">
              <?php foreach (['user','agent','admin'] as $r): ?><option <?= $x['role'] === $r ? 'selected' : '' ?>><?= $r ?></option><?php endforeach; ?>
            </select>
          </form>
        <?php endif; ?>
      </td>
      <td><?= e(date('Y-m-d', strtotime($x['created_at']))) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php include 'footer.php'; ?>
