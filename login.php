<?php
require 'config.php';
if (!q("SELECT COUNT(*) FROM users")->fetchColumn()) go('setup.php');
if ($me) go('dashboard.php');
$err = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
  check_csrf();
  $u = q("SELECT * FROM users WHERE email=?", [strtolower(trim($_POST['email'] ?? ''))])->fetch();
  if ($u && $u['active'] && password_verify($_POST['password'] ?? '', $u['password_hash'])) {
    session_regenerate_id(true); $_SESSION['uid'] = $u['id']; go('dashboard.php');
  }
  $err = 'Invalid email or password, or the account is inactive.';
}
?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Log in - NHRTI Imprest</title><link rel="stylesheet" href="styles.css?v=2"></head>
<body><div class="authwrap"><div class="authside"><img src="logo.jpg" alt=""><h1>NHRTI</h1><p>Electronic Imprest System</p>
<ul><li>Apply for imprest online</li><li>Automatic approval routing</li><li>Track retirement within 7 days</li></ul></div>
<div class="authform card"><h2>Welcome back</h2><p class="m">Log in with your email address.</p>
<?php if ($err) echo '<div class="alert">'.e($err).'</div>'; ?>
<form method="post"><?= csrf() ?><label>Email</label><input type="email" name="email" required autofocus><label>Password</label><input type="password" name="password" required>
<div class="acts"><button class="p">Log in</button></div></form></div></div></body></html>
