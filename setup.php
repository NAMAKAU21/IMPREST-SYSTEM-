<?php
require 'config.php';
if (q("SELECT COUNT(*) FROM users")->fetchColumn()) go('login.php');
$err = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
  check_csrf();
  $n = trim($_POST['name']); $em = strtolower(trim($_POST['email'])); $pw = $_POST['password'];
  if (!$n || !filter_var($em, FILTER_VALIDATE_EMAIL) || strlen($pw) < 8) $err = 'Enter a name, a valid email and a password of at least 8 characters.';
  else { q("INSERT INTO users(name,email,password_hash,job_title,is_admin) VALUES(?,?,?,?,1)", [$n, $em, password_hash($pw, PASSWORD_DEFAULT), 'System Administrator']); go('login.php'); }
}
?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Setup - NHRTI Imprest</title><link rel="stylesheet" href="styles.css?v=2"></head>
<body><div class="authwrap"><div class="authside"><img src="logo.jpg" alt=""><h1>NHRTI</h1><p>Electronic Imprest System</p></div>
<div class="authform card"><h2>First-time setup</h2><p class="m">Create the administrator account. This page disappears once an account exists.</p>
<?php if ($err) echo '<div class="alert">'.e($err).'</div>'; ?>
<form method="post"><?= csrf() ?><label>Full name</label><input name="name" required><label>Email</label><input type="email" name="email" required><label>Password (min 8 characters)</label><input type="password" name="password" required minlength="8">
<div class="acts"><button class="p">Create administrator</button></div></form></div></div></body></html>
