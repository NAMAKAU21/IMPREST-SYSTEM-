<?php
require 'config.php';
need_login();
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
  check_csrf();
  $u = q("SELECT password_hash FROM users WHERE id=?", [$me['id']])->fetch();
  if (!password_verify($_POST['current'] ?? '', $u['password_hash'])) flash('Current password is incorrect.', 0);
  elseif (strlen($_POST['new'] ?? '') < 8) flash('New password must be at least 8 characters.', 0);
  elseif ($_POST['new'] !== $_POST['confirm']) flash('New passwords do not match.', 0);
  else { q("UPDATE users SET password_hash=? WHERE id=?", [password_hash($_POST['new'], PASSWORD_DEFAULT), $me['id']]); flash('Password changed.'); }
  go('profile.php');
}
page_head('Password'); ?>
<h2>Change Password</h2>
<div class="card narrow"><form method="post"><?= csrf() ?>
<label>Current password</label><input type="password" name="current" required>
<label>New password (min 8 characters)</label><input type="password" name="new" required minlength="8">
<label>Confirm new password</label><input type="password" name="confirm" required>
<div class="acts"><button class="p">Change password</button></div></form></div>
<?php page_foot();
