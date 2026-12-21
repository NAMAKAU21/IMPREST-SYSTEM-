<?php
require 'config.php';
need_admin();
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
  check_csrf(); $a = $_POST['a'] ?? '';
  try {
    if ($a == 'grade') {
      $n = trim($_POST['name']); $s = max(0, (float)$_POST['subsistence']); $l = max(0, (float)$_POST['lunch']); $gid = (int)($_POST['gid'] ?? 0);
      if (!$n) throw new Exception('Grade name is required.');
      if ($gid) q("UPDATE grades SET name=?, subsistence=?, lunch=? WHERE id=?", [$n, $s, $l, $gid]);
      else q("INSERT INTO grades(name,subsistence,lunch) VALUES(?,?,?)", [$n, $s, $l]);
      flash('Grade saved.');
    } elseif ($a == 'refrate') {
      $n = trim($_POST['name'] ?? ''); $rid = (int)($_POST['rid'] ?? 0); $am = max(0, (float)($_POST['amount'] ?? 0));
      $bs = array_key_exists($_POST['basis'] ?? '', BASIS) ? $_POST['basis'] : 'unconfirmed'; $nt = trim($_POST['notes'] ?? '');
      if (!$n) throw new Exception('Category name is required.');
      if ($rid) q("UPDATE reference_rates SET name=?, amount=?, basis=?, notes=?, active=? WHERE id=?", [$n, $am, $bs, $nt, isset($_POST['active']) ? 1 : 0, $rid]);
      else q("INSERT INTO reference_rates(name,amount,basis,notes) VALUES(?,?,?,?)", [$n, $am, $bs, $nt]);
      flash('Reference rate saved.');
    } elseif ($a == 'settings') {
      $ia = trim($_POST['intl_amount'] ?? ''); $fk = trim($_POST['fuel_per_km'] ?? '');
      if (($ia !== '' && !is_numeric($ia)) || ($fk !== '' && !is_numeric($fk))) throw new Exception('Amounts must be numbers (or left blank).');
      $set = ['intl_amount'=>$ia, 'intl_currency'=>strtoupper(substr(trim($_POST['intl_currency'] ?? ''), 0, 10)), 'intl_basis'=>array_key_exists($_POST['intl_basis'] ?? '', BASIS) ? $_POST['intl_basis'] : 'unconfirmed',
        'fuel_per_km'=>$fk, 'fuel_note'=>cut(trim($_POST['fuel_note'] ?? ''), 255), 'reduce_offices'=>implode(',', array_intersect(['accounts','supervisor','hod','approver'], $_POST['reduce'] ?? []))];
      foreach ($set as $k => $v) q("INSERT INTO settings(skey,svalue) VALUES(?,?) ON DUPLICATE KEY UPDATE svalue=VALUES(svalue)", [$k, $v]);
      flash('Policy settings saved.');
    } elseif ($a == 'add_user') {
      $em = strtolower(trim($_POST['email']));
      if (!trim($_POST['name']) || !filter_var($em, FILTER_VALIDATE_EMAIL) || strlen($_POST['password']) < 8) throw new Exception('Name, a valid email and a password of at least 8 characters are required.');
      q("INSERT INTO users(name,email,password_hash,job_title,department,grade_id,is_admin,rate_category_id) VALUES(?,?,?,?,?,?,?,?)",
        [trim($_POST['name']), $em, password_hash($_POST['password'], PASSWORD_DEFAULT), trim($_POST['job_title']), trim($_POST['department']), (int)$_POST['grade_id'] ?: null, isset($_POST['is_admin']) ? 1 : 0, (int)($_POST['rate_category_id'] ?? 0) ?: null]);
      flash('User added.');
    } elseif ($a == 'save_user') {
      $uid = (int)$_POST['uid']; $self = $uid == $me['id'];
      q("UPDATE users SET job_title=?, department=?, grade_id=?, rate_category_id=?, active=?, is_admin=? WHERE id=?",
        [trim($_POST['job_title']), trim($_POST['department']), (int)$_POST['grade_id'] ?: null, (int)($_POST['rate_category_id'] ?? 0) ?: null, $self ? 1 : (isset($_POST['active']) ? 1 : 0), $self ? 1 : (isset($_POST['is_admin']) ? 1 : 0), $uid]);
      q("DELETE FROM user_offices WHERE user_id=?", [$uid]);
      foreach ($_POST['offices'] ?? [] as $o) if (isset(OFFICES[$o])) q("INSERT INTO user_offices(user_id,office) VALUES(?,?)", [$uid, $o]);
      if (strlen($_POST['password'] ?? '') >= 8) q("UPDATE users SET password_hash=? WHERE id=?", [password_hash($_POST['password'], PASSWORD_DEFAULT), $uid]);
      elseif (($_POST['password'] ?? '') !== '') throw new Exception('Other changes saved, but the new password must be at least 8 characters.');
      flash('User updated.');
    }
  } catch (PDOException $x) { flash($x->getCode() == 23000 ? 'That email or grade name already exists.' : 'Database error.', 0); }
  catch (Exception $x) { flash($x->getMessage(), 0); }
  go('admin.php');
}
page_head('Administration');
$grades = q("SELECT * FROM grades ORDER BY name")->fetchAll();
$users = q("SELECT * FROM users ORDER BY name")->fetchAll();
$uo = []; foreach (q("SELECT * FROM user_offices")->fetchAll() as $r) $uo[$r['user_id']][] = $r['office'];
$rates = q("SELECT * FROM reference_rates ORDER BY name")->fetchAll();
$ropts = fn($sel) => '<option value="">- none -</option>'.implode('', array_map(fn($g) => '<option value="'.$g['id'].'"'.($g['id'] == $sel ? ' selected' : '').'>'.e($g['name']).($g['active'] ? '' : ' (inactive)').'</option>', $rates));
$bopts = fn($sel) => implode('', array_map(fn($k, $l) => '<option value="'.$k.'"'.($k == $sel ? ' selected' : '').'>'.ucfirst($l).'</option>', array_keys(BASIS), BASIS));
$gopts = fn($sel) => '<option value="">- none -</option>'.implode('', array_map(fn($g) => '<option value="'.$g['id'].'"'.($g['id'] == $sel ? ' selected' : '').'>'.e($g['name']).'</option>', $grades));
?>
<h2>Administration</h2>
<div class="card"><h3>1. Grades and rates</h3><p class="m">Legacy: grades are no longer used to calculate imprest amounts. The reference rates below are used instead. Existing applications keep their original grade data.</p>
<?php foreach ($grades as $g): ?><form method="post" class="row grow"><?= csrf() ?><input type="hidden" name="a" value="grade"><input type="hidden" name="gid" value="<?= $g['id'] ?>">
<div><label>Grade</label><input name="name" value="<?= e($g['name']) ?>" required></div><div><label>Subsistence / night (K)</label><input type="number" step="0.01" min="0" name="subsistence" value="<?= $g['subsistence'] ?>"></div><div><label>Lunch / day (K)</label><input type="number" step="0.01" min="0" name="lunch" value="<?= $g['lunch'] ?>"></div><div class="bt"><button>Save</button></div></form><?php endforeach; ?>
<form method="post" class="row grow"><?= csrf() ?><input type="hidden" name="a" value="grade">
<div><label>New grade</label><input name="name" placeholder="Grade name" required></div><div><label>Subsistence / night (K)</label><input type="number" step="0.01" min="0" name="subsistence" placeholder="0.00"></div><div><label>Lunch / day (K)</label><input type="number" step="0.01" min="0" name="lunch" placeholder="0.00"></div><div class="bt"><button class="p">Add grade</button></div></form></div>

<div class="card"><h3>Reference rates (position categories)</h3><p class="m">Guidelines that reviewers compare requests against. They are not entitlements or limits, and applications above them are never rejected automatically. Confirm the basis (per day, per night, per trip) once NHRTI has decided.</p>
<?php foreach ($rates as $g): ?><form method="post" class="row grow"><?= csrf() ?><input type="hidden" name="a" value="refrate"><input type="hidden" name="rid" value="<?= $g['id'] ?>">
<div><label>Category</label><input name="name" value="<?= e($g['name']) ?>" required></div><div><label>Reference amount (K)</label><input type="number" step="0.01" min="0" name="amount" value="<?= $g['amount'] ?>"></div><div><label>Basis</label><select name="basis"><?= $bopts($g['basis']) ?></select></div><div><label>Notes</label><input name="notes" value="<?= e($g['notes']) ?>"></div>
<div class="bt"><label class="chk"><input type="checkbox" name="active" <?= $g['active'] ? 'checked' : '' ?>> Active</label> <button>Save</button></div></form><?php endforeach; ?>
<form method="post" class="row grow"><?= csrf() ?><input type="hidden" name="a" value="refrate"><div><label>New category</label><input name="name" placeholder="Category name" required></div><div><label>Reference amount (K)</label><input type="number" step="0.01" min="0" name="amount"></div><div><label>Basis</label><select name="basis"><?= $bopts('unconfirmed') ?></select></div><div><label>Notes</label><input name="notes"></div><div class="bt"><button class="p">Add category</button></div></form></div>

<?php $ro = explode(',', setting('reduce_offices')); ?>
<div class="card"><h3>Policy settings</h3><p class="m">Values here are used as guidance for reviewers. Nothing is calculated or enforced from them automatically.</p>
<form method="post"><?= csrf() ?><input type="hidden" name="a" value="settings"><div class="row">
<div><label>International travel amount</label><input type="number" step="0.01" min="0" name="intl_amount" value="<?= e(setting('intl_amount')) ?>"></div><div><label>Currency</label><input name="intl_currency" value="<?= e(setting('intl_currency')) ?>"></div>
<div><label>International amount basis</label><select name="intl_basis"><?= $bopts(setting('intl_basis', 'unconfirmed')) ?></select></div>
<div><label>Fuel guideline per km (K) - optional</label><input type="number" step="0.01" min="0" name="fuel_per_km" value="<?= e(setting('fuel_per_km')) ?>" placeholder="Blank = assess manually"></div></div>
<label>Fuel policy note shown to reviewers (optional)</label><input name="fuel_note" value="<?= e(setting('fuel_note')) ?>">
<label>Offices allowed to reduce approved amounts (with a recorded reason)</label><div class="offs"><?php foreach (['accounts','supervisor','hod','approver'] as $o): ?><label class="chk"><input type="checkbox" name="reduce[]" value="<?= $o ?>" <?= in_array($o, $ro) ? 'checked' : '' ?>> <?= OFFICES[$o] ?></label><?php endforeach; ?></div>
<div class="acts"><button class="p">Save settings</button></div></form></div>

<div class="card"><h3>2. Add a user</h3><form method="post"><?= csrf() ?><input type="hidden" name="a" value="add_user"><div class="row">
<div><label>Full name</label><input name="name" required></div><div><label>Email (used to log in)</label><input type="email" name="email" required></div><div><label>Initial password (min 8)</label><input name="password" required minlength="8"></div>
<div><label>Job title</label><input name="job_title"></div><div><label>Department</label><input name="department"></div><div><label>Grade (legacy)</label><select name="grade_id"><?= $gopts(0) ?></select></div><div><label>Position category</label><select name="rate_category_id"><?= $ropts(0) ?></select></div></div>
<label class="chk"><input type="checkbox" name="is_admin"> Administrator</label><div class="acts"><button class="p">Add user</button></div></form></div>

<div class="card"><h3>3. Users and offices</h3><p class="m">Offices belong to the role, not the person. Tick the offices a user currently holds. Reassign them whenever staff change.</p>
<?php foreach ($users as $u): $own = $uo[$u['id']] ?? []; ?>
<form method="post" class="urow"><?= csrf() ?><input type="hidden" name="a" value="save_user"><input type="hidden" name="uid" value="<?= $u['id'] ?>">
<b><?= e($u['name']) ?></b> <span class="m"><?= e($u['email']) ?></span> <?= $u['is_admin'] ? '<span class="tag">Admin</span>' : '' ?> <?= $u['active'] ? '' : '<span class="tag bad">Inactive</span>' ?>
<div class="row"><div><label>Job title</label><input name="job_title" value="<?= e($u['job_title']) ?>"></div><div><label>Department</label><input name="department" value="<?= e($u['department']) ?>"></div><div><label>Grade (legacy)</label><select name="grade_id"><?= $gopts($u['grade_id']) ?></select></div><div><label>Position category</label><select name="rate_category_id"><?= $ropts($u['rate_category_id']) ?></select></div><div><label>New password (optional)</label><input name="password" placeholder="Leave blank to keep"></div></div>
<div class="offs"><?php foreach (OFFICES as $k => $lab): ?><label class="chk"><input type="checkbox" name="offices[]" value="<?= $k ?>" <?= in_array($k, $own) ? 'checked' : '' ?>> <?= $lab ?></label><?php endforeach; ?>
<?php if ($u['id'] != $me['id']): ?><label class="chk"><input type="checkbox" name="active" <?= $u['active'] ? 'checked' : '' ?>> Active</label><label class="chk"><input type="checkbox" name="is_admin" <?= $u['is_admin'] ? 'checked' : '' ?>> Admin</label><?php endif; ?>
<button class="p">Save</button></div></form>
<?php endforeach; ?></div>
<?php page_foot();
