<?php $u = current_user(); ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle ?? 'Help Desk') ?> ·Mlambo IT Help Desk</title>
<link rel="stylesheet" href="style.css">
<link rel="icon" href=""/>
</head>
<body>
<nav class="nav">
  <a class="brand" href="index.php">Mlambo IT Help Desk</a>
  <div class="nav-links">
    <?php if ($u): ?>
      <a href="index.php">Tickets</a>
      <a href="ticket_new.php">New ticket</a>
      <?php if (is_staff($u)): ?><a href="canned_replies.php">Canned replies</a><?php endif; ?>
      <?php if ($u['role'] === 'admin'): ?><a href="admin_users.php">Users</a><?php endif; ?>
      <span class="who"><?= e($u['name']) ?> (<?= e($u['role']) ?>)</span>
      <a href="logout.php">Log out</a>
    <?php else: ?>
      <a href="login.php">Log in</a>
      <a href="register.php">Register</a>
    <?php endif; ?>
  </div>
</nav>
<main class="container">
<?php if ($m = flash()): ?><div class="flash"><?= e($m) ?></div><?php endif; ?>
