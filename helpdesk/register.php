<?php
require_once 'functions.php';
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name  = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $pass  = $_POST['password'] ?? '';

    if ($name === '') $errors[] = 'Name is required.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email.';
    if (strlen($pass) < 8) $errors[] = 'Password must be at least 8 characters.';

    if (!$errors) {
        $pdo = db();
        $st = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        $st->execute([$email]);
        if ($st->fetch()) {
            $errors[] = 'That email is already registered.';
        } else {
            // The very first account becomes the admin
            $count = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
            $role = $count === 0 ? 'admin' : 'user';
            $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?,?,?,?)')
                ->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT), $role]);
            session_regenerate_id(true);
            $_SESSION['uid'] = (int)$pdo->lastInsertId();
            flash('Welcome! Your account has been created.');
            redirect('index.php');
        }
    }
}
$pageTitle = 'Register';
include 'header.php';
?>
<div class="card narrow">
  <h1>Create an account</h1>
  <?php foreach ($errors as $err): ?><div class="error"><?= e($err) ?></div><?php endforeach; ?>
  <form method="post">
    <?= csrf_field() ?>
    <label>Name <input name="name" value="<?= e($_POST['name'] ?? '') ?>" required></label>
    <label>Email <input type="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" required></label>
    <label>Password <input type="password" name="password" minlength="8" required></label>
    <button class="btn">Register</button>
  </form>
  <p class="muted">Already have an account? <a href="login.php">Log in</a></p>
</div>
<?php include 'footer.php'; ?>
