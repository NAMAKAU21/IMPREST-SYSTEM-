<?php
// ---- DATABASE SETTINGS (XAMPP defaults) ----
const DB_HOST = 'localhost';
const DB_NAME = 'u851415326_imprest';
const DB_USER = 'u851415326_imprest';
const DB_PASS = '284753Nt';
// --------------------------------------------
session_start();
date_default_timezone_set('Africa/Lusaka');

const OFFICES = ['accounts'=>'Accounts','supervisor'=>'Supervisor','hod'=>'Head of Department','approver'=>'Approver','finance'=>'Finance'];
const FLOW = ['accounts','supervisor','hod','approver','finance'];
const DONE = ['accounts'=>'Verified','supervisor'=>'Recommended','hod'=>'Authenticated','approver'=>'Approved','finance'=>'Disbursed'];
const BTN = ['accounts'=>'Verify','supervisor'=>'Recommend','hod'=>'Authenticate','approver'=>'Approve','finance'=>'Record disbursement'];
const STATUS = ['accounts'=>'With Accounts','supervisor'=>'With Supervisor','hod'=>'With HOD','approver'=>'With Approver','finance'=>'Awaiting disbursement','disbursed'=>'Disbursed - retirement due','retire_pending'=>'Retirement under review','closed'=>'Closed','returned'=>'Returned to applicant','rejected'=>'Rejected'];
const LINES = ['per_diem'=>'Per diem / subsistence','lunch'=>'Lunch allowance','hotel'=>'Hotel expenses','fuel'=>'Fuel / Air ticket','toll'=>'Toll fees','incidental'=>'Incidental','communication'=>'Communication','other'=>'Other'];
const EXPENSE_TYPES = ['Accommodation','Meals','Local transport','Fuel','Other travel-related'];
const DOC_TYPES = ['authorisation'=>'Travel authorisation','invitation'=>'Invitation letter','itinerary'=>'Itinerary / travel details','fuel'=>'Fuel-related documents','other'=>'Other documents'];
const BASIS = ['unconfirmed'=>'basis not yet confirmed','per_day'=>'per day','per_night'=>'per night','per_trip'=>'per trip'];
const SQLR = "SELECT i.*, u.name, u.job_title, u.department FROM imprests i JOIN users u ON u.id=i.user_id";

try {
  $db = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
  $db->exec("SET time_zone='+02:00'");
} catch (PDOException $e) { die('Cannot connect to the database. Make sure MySQL is running in XAMPP and check the settings in config.php.'); }

function q($sql, $p = []) { global $db; $s = $db->prepare($sql); $s->execute($p); return $s; }
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function money($n) { return 'K'.number_format((float)$n, 2); }
function fdate($d) { return $d ? date('d M Y', strtotime($d)) : '-'; }

$me = null;
if (!empty($_SESSION['uid'])) {
  $me = q("SELECT u.*, g.name grade, g.subsistence, g.lunch, rr.name rate_name, rr.amount rate_amount, rr.basis rate_basis FROM users u LEFT JOIN grades g ON g.id=u.grade_id LEFT JOIN reference_rates rr ON rr.id=u.rate_category_id AND rr.active=1 WHERE u.id=? AND u.active=1", [$_SESSION['uid']])->fetch() ?: null;
  if ($me) $me['offices'] = q("SELECT office FROM user_offices WHERE user_id=?", [$me['id']])->fetchAll(PDO::FETCH_COLUMN);
  else unset($_SESSION['uid']);
}
function need_login() { global $me; if (!$me) { header('Location: login.php'); exit; } }
function need_office() { global $me; need_login(); if (!$me['offices']) { http_response_code(403); die('Access denied.'); } }
function need_admin() { global $me; need_login(); if (!$me['is_admin']) { http_response_code(403); die('Access denied.'); } }
function csrf() { if (empty($_SESSION['t'])) $_SESSION['t'] = bin2hex(random_bytes(16)); return '<input type="hidden" name="t" value="'.$_SESSION['t'].'">'; }
function check_csrf() { if (!hash_equals($_SESSION['t'] ?? '', $_POST['t'] ?? '')) die('Invalid request. Please go back and try again.'); }
function flash($m, $ok = 1) { $_SESSION['f'] = [$m, $ok]; }
function go($u) { header("Location: $u"); exit; }
function log_it($id, $office, $act, $note = '') { global $me; q("INSERT INTO imprest_log(imprest_id,user_id,office,action,note) VALUES(?,?,?,?,?)", [$id, $me['id'], $office, $act, $note]); }
function overdue_for($uid) { return q("SELECT COUNT(*) FROM imprests WHERE user_id=? AND status='disbursed' AND disbursed_at < NOW() - INTERVAL 7 DAY", [$uid])->fetchColumn() > 0; }
function inbox_where() {
  global $me; $o = $me['offices']; $in = implode(',', array_fill(0, count($o), '?')); $p = $o;
  $w = "(i.status IN ($in)"; if (in_array('accounts', $o)) $w .= " OR i.status='retire_pending'"; $w .= ") AND i.user_id<>?"; $p[] = $me['id'];
  return [$w, $p];
}
function setting($k, $d = '') { static $c = null; if ($c === null) $c = q("SELECT skey, svalue FROM settings")->fetchAll(PDO::FETCH_KEY_PAIR); return $c[$k] ?? $d; }
function cut($s, $n) { return function_exists('mb_substr') ? mb_substr($s, 0, $n) : substr($s, 0, $n); }
function items_of($id) { return q("SELECT * FROM imprest_items WHERE imprest_id=? ORDER BY id", [$id])->fetchAll(); }
function eff($it) { return $it['amount_approved'] !== null ? $it['amount_approved'] : $it['amount_requested']; }
function paid_amt($r) { return $r['disbursed_amount'] !== null ? $r['disbursed_amount'] : $r['total']; }
function can_reduce($office) { return in_array($office, explode(',', setting('reduce_offices', 'accounts,supervisor,hod,approver'))); }
function save_files($id) {
  $dir = __DIR__.'/uploads';
  foreach (DOC_TYPES as $key => $label) {
    $f = $_FILES['docs_'.$key] ?? null; if (!$f || empty($f['name'][0])) continue;
    if (!is_dir($dir)) { mkdir($dir); file_put_contents($dir.'/.htaccess', "Options -Indexes\n<FilesMatch \"\\.(php|phtml|phar|html?)$\">\nRequire all denied\n</FilesMatch>\n"); }
    foreach ($f['name'] as $i => $n) {
      if ($f['error'][$i] !== 0) continue;
      $ext = strtolower(pathinfo($n, PATHINFO_EXTENSION));
      if (!in_array($ext, ['pdf','jpg','jpeg','png','doc','docx']) || $f['size'][$i] > 5242880) continue;
      $s = bin2hex(random_bytes(12)).'.'.$ext;
      if (move_uploaded_file($f['tmp_name'][$i], "$dir/$s")) q("INSERT INTO attachments(imprest_id,original_name,stored_name,doc_type) VALUES(?,?,?,?)", [$id, basename($n), $s, $key]);
    }
  }
}
// Guidance lines for reviewers: reference rates are guidelines, never limits.
function span_days($r) { return max(1, (int)round((strtotime($r['return_date']) - strtotime($r['depart_date'])) / 86400) + 1); }
function eligible_days_of($r) { return (int)($r['eligible_days'] ?: span_days($r)); }
function reference_total($r) { return ($r['ref_amount'] !== null && ($r['ref_basis'] ?? '') == 'per_day') ? $r['ref_amount'] * eligible_days_of($r) : null; }
function reference_note($r, $items) {
  $o = [];
  $days = span_days($r);
  if ($r['ref_amount'] !== null) {
    $b = $r['ref_basis'] ?: 'unconfirmed';
    if ($b == 'per_day') {
      $ed = eligible_days_of($r); $rt = $r['ref_amount'] * $ed;
      $o[] = '<b>Reference ('.e($r['ref_name']).'):</b> '.money($r['ref_amount']).' per day &times; '.$ed.' eligible day(s) = <b>'.money($rt).'</b> for the trip. Requested '.money($r['total']).'. '.($r['total'] > $rt + 0.004 ? '<span class="tag wa">Above reference by '.money($r['total'] - $rt).' - review</span>' : 'Within reference.').' <span class="m">Guideline only, not a limit.</span>';
      if ($r['eligible_days'] === null) $o[] = '<span class="m">Eligible days were not recorded on this application; the '.$days.' calendar day(s) between the dates were used.</span>';
      elseif ((int)$r['eligible_days'] != $days) $o[] = '<span class="m">Applicant claims '.(int)$r['eligible_days'].' eligible day(s); the dates span '.$days.' calendar day(s).</span>';
    } else {
      $avg = $r['total'] / $days; $flag = '';
      if ($b == 'per_night' && $r['total'] / max(1, $r['nights']) > $r['ref_amount']) $flag = true;
      if ($b == 'per_trip' && $r['total'] > $r['ref_amount']) $flag = true;
      $o[] = '<b>Reference ('.e($r['ref_name']).'):</b> '.money($r['ref_amount']).' ('.BASIS[$b].'). Requested '.money($r['total']).' over '.$days.' day(s), about '.money($avg).' per day. '.($flag ? '<span class="tag wa">Above reference - review</span>' : ($b == 'unconfirmed' ? 'Compare manually.' : 'Within reference.')).' <span class="m">Guideline only, not a limit.</span>';
    }
  } else $o[] = '<span class="m">No reference rate was set for this applicant. Assess the amounts manually.</span>';
  if ($r['travel_type'] == 'international') $o[] = '<b>International travel to '.e($r['intl_destination']).':</b> reference '.e($r['intl_ref_currency']).' '.number_format((float)$r['intl_ref_amount'], 2).' ('.BASIS[$r['intl_ref_basis'] ?: 'unconfirmed'].'). Not added automatically.';
  if ($r['personal_vehicle']) {
    $fuel = 0; foreach ($items as $it) if ($it['category'] == 'Fuel') $fuel += $it['amount_requested'];
    $km = (float)$r['journey_km']; $pk = setting('fuel_per_km');
    $o[] = '<b>Personal vehicle:</b> '.e($r['vehicle_reg']).($km ? ', '.$km.' km' : '').'. Fuel requested '.money($fuel).'. '.(is_numeric($pk) && $km ? 'Guideline at '.money($pk).'/km: '.money($pk * $km).'.' : 'No fuel rate configured - assess manually.').' '.e(setting('fuel_note')).($r['vehicle_notes'] ? ' <i>Applicant note: '.e($r['vehicle_notes']).'</i>' : '');
  }
  return '<div class="refbox"><p>'.implode('</p><p>', $o).'</p></div>';
}

function icon($n) {
  static $p = [
    'home'=>'M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z M9 22V12h6v10',
    'file'=>'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z M14 2v6h6 M8 13h8 M8 17h8',
    'plus'=>'M12 5v14 M5 12h14',
    'inbox'=>'M22 12h-6l-2 3h-4l-2-3H2 M5.45 5.11L2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z',
    'chart'=>'M18 20V10 M12 20V4 M6 20v-6',
    'users'=>'M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2 M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8 M23 21v-2a4 4 0 0 0-3-3.87 M16 3.13a4 4 0 0 1 0 7.75',
    'key'=>'M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.78 7.78 5.5 5.5 0 0 1 7.78-7.78zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4',
    'logout'=>'M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4 M16 17l5-5-5-5 M21 12H9',
    'clock'=>'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20 M12 6v6l4 2',
    'alert'=>'M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z M12 9v4 M12 17h.01',
    'cash'=>'M12 1v22 M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6',
    'check'=>'M22 11.08V12a10 10 0 1 1-5.93-9.14 M22 4L12 14.01l-3-3',
    'menu'=>'M3 12h18 M3 6h18 M3 18h18'];
  return '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="'.($p[$n] ?? '').'"/></svg>';
}

function page_head($title) {
  global $me; $cur = basename($_SERVER['SCRIPT_NAME']);
  $n = 0; if ($me && $me['offices']) { [$w, $p] = inbox_where(); $n = q("SELECT COUNT(*) FROM imprests i WHERE $w", $p)->fetchColumn(); }
  $tabs = ['dashboard.php'=>['Dashboard','home'], 'index.php'=>['My Imprests','file'], 'apply.php'=>['New Application','plus']];
  if ($me['offices']) { $tabs['inbox.php'] = ['Inbox','inbox']; $tabs['report.php'] = ['Outstanding Imprest','chart']; }
  if ($me['is_admin']) $tabs['admin.php'] = ['Administration','users'];
  $tabs['profile.php'] = ['Password','key'];
  $roles = $me['offices'] ? implode(', ', array_map(fn($o) => OFFICES[$o], $me['offices'])) : 'Applicant';
  echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'.e($title).' - NHRTI Imprest</title><link rel="stylesheet" href="styles.css?v=2"></head><body>';
  echo '<div class="shell"><aside class="side" id="side"><div class="brand"><img src="logo.jpg" alt=""><div><b>NHRTI</b><small>Imprest System</small></div></div><nav>';
  foreach ($tabs as $f => $t) echo '<a class="nl '.($cur == $f ? 'on' : '').'" href="'.$f.'">'.icon($t[1]).'<span>'.e($t[0]).'</span>'.($f == 'inbox.php' && $n ? '<i class="badge">'.$n.'</i>' : '').'</a>';
  echo '</nav><div class="sidefoot"><div class="av">'.e(strtoupper(substr($me['name'], 0, 1))).'</div><div><b>'.e($me['name']).'</b><small>'.e($roles).'</small></div></div><a class="nl" href="logout.php">'.icon('logout').'<span>Log out</span></a></aside>';
  echo '<div class="content"><div class="topbar"><button type="button" class="menu" id="menu" aria-label="Menu">'.icon('menu').'</button><h1>'.e($title).'</h1><div class="sp"></div><span class="date">'.date('l, d M Y').'</span></div><main>';
  if (!empty($_SESSION['f'])) { echo '<div class="alert '.($_SESSION['f'][1] ? 'info' : '').'">'.e($_SESSION['f'][0]).'</div>'; unset($_SESSION['f']); }
}
function page_foot() { echo '</main></div></div><script src="app.js"></script></body></html>'; }

function imprest_card($r, $extra = '') {
  $L = q("SELECT l.*, u.name uname FROM imprest_log l JOIN users u ON u.id=l.user_id WHERE imprest_id=? ORDER BY l.id", [$r['id']])->fetchAll();
  $A = q("SELECT * FROM attachments WHERE imprest_id=?", [$r['id']])->fetchAll();
  $I = items_of($r['id']);
  $od = $r['status'] == 'disbursed' && strtotime($r['disbursed_at']) + 7*86400 < time();
  $cls = $r['status'] == 'closed' ? 'ok' : (in_array($r['status'], ['returned','rejected']) || $od ? 'bad' : '');
  $last = 0; foreach ($L as $l) if (in_array($l['action'], ['Submitted','Resubmitted'])) $last = $l['id'];
  $done = []; foreach ($L as $l) if ($l['id'] > $last && $l['office'] && $l['action'] == (DONE[$l['office']] ?? '')) $done[] = $l['office'];
  $adj = false; foreach ($I as $it) if ($it['amount_approved'] !== null) $adj = true;
  ob_start(); ?>
  <div class="card imp s-<?= $r['status'] ?>">
    <div class="top"><h3>IMP-<?= str_pad($r['id'], 4, '0', STR_PAD_LEFT) ?> &middot; <?= e($r['destination']) ?></h3><span class="tag <?= $cls ?>"><?= STATUS[$r['status']] ?><?= $od ? ' - OVERDUE' : '' ?></span><?php if ($r['travel_type'] == 'international'): ?><span class="tag wa">International</span><?php endif; ?><div class="sp"></div><b><?= money($r['total']) ?></b></div>
    <div class="m"><?= e($r['name']) ?> &middot; <?= e($r['job_title']) ?> &middot; <?= e($r['department']) ?> &middot; <?= e($r['grade_name']) ?> &middot; <?= fdate($r['depart_date']) ?> to <?= fdate($r['return_date']) ?> by <?= $r['travel_mode'] ?></div>
    <p><b>Purpose:</b> <?= nl2br(e($r['purpose'])) ?></p>
    <p class="amts">Requested <b><?= money($r['total']) ?></b><?php if ($r['approved_total'] !== null): ?> &middot; Approved <b><?= money($r['approved_total']) ?></b><?php endif; ?><?php if ($r['disbursed_amount'] !== null): ?> &middot; Disbursed <b><?= money($r['disbursed_amount']) ?></b><?php endif; ?></p>
    <?php if (in_array($r['status'], FLOW)): ?><div class="chain"><?php foreach (FLOW as $o): ?><span class="<?= in_array($o, $done) ? 'done' : ($r['status'] == $o ? 'cur' : '') ?>"><?= DONE[$o] ?> &middot; <?= OFFICES[$o] ?></span><?php endforeach; ?></div><?php endif; ?>
    <details><summary class="m">Expenses, attachments &amp; history</summary>
      <div class="tw"><table>
      <?php if ($I): ?><tr><th>Type</th><th>Description</th><th>Justification</th><th class="r">Requested</th><?php if ($adj): ?><th class="r">Approved</th><?php endif; ?></tr>
        <?php foreach ($I as $it): ?><tr><td><?= e($it['category']) ?></td><td><?= e($it['description']) ?></td><td class="m"><?= e($it['justification']) ?></td><td class="r"><?= money($it['amount_requested']) ?></td><?php if ($adj): ?><td class="r"><?= money(eff($it)) ?></td><?php endif; ?></tr><?php endforeach; ?>
        <tr class="tot"><td colspan="3">TOTAL</td><td class="r"><?= money($r['total']) ?></td><?php if ($adj): ?><td class="r"><?= money(array_sum(array_map('eff', $I))) ?></td><?php endif; ?></tr>
      <?php else: foreach (LINES as $k => $lab): ?><tr><td><?= $lab ?></td><td class="r"><?= money($r[$k]) ?></td></tr><?php endforeach; ?><tr class="tot"><td>TOTAL</td><td class="r"><?= money($r['total']) ?></td></tr><?php endif; ?></table></div>
      <?php if ($r['ref_amount'] !== null && $r['ref_basis'] == 'per_day'): ?><p class="m">Reference (<?= e($r['ref_name']) ?>): <?= money($r['ref_amount']) ?> per day &times; <?= eligible_days_of($r) ?> eligible day(s) = <b><?= money(reference_total($r)) ?></b> &middot; Requested <?= money($r['total']) ?></p><?php endif; ?>
      <?php if ($r['personal_vehicle'] || $r['travel_type'] == 'international'): ?><p class="m"><?= $r['travel_type'] == 'international' ? 'International destination: <b>'.e($r['intl_destination']).'</b>. ' : '' ?><?= $r['personal_vehicle'] ? 'Personal vehicle: <b>'.e($r['vehicle_reg']).'</b>'.($r['journey_km'] ? ', '.(float)$r['journey_km'].' km' : '').($r['vehicle_notes'] ? ' - '.e($r['vehicle_notes']) : '') : '' ?></p><?php endif; ?>
      <p class="m">Attachments: <?php if ($A) foreach ($A as $a) echo '<a href="download.php?id='.$a['id'].'">'.e($a['original_name']).'</a>'.($a['doc_type'] && isset(DOC_TYPES[$a['doc_type']]) ? ' <small>('.e(DOC_TYPES[$a['doc_type']]).')</small>' : '').' &nbsp; '; else echo 'none'; ?></p>
      <?php if ($r['disbursed_at']): ?><p class="m">Date imprest obtained: <b><?= fdate($r['disbursed_at']) ?></b> &middot; Retirement due: <b><?= fdate(date('Y-m-d', strtotime($r['disbursed_at']) + 7*86400)) ?></b></p><?php endif; ?>
      <ul class="log"><?php foreach ($L as $l): ?><li><?= date('d M Y H:i', strtotime($l['created_at'])) ?> - <?= e($l['action']) ?> by <?= e($l['uname']) ?><?= $l['office'] ? ' ('.OFFICES[$l['office']].')' : '' ?><?= $l['note'] ? ': "'.e($l['note']).'"' : '' ?></li><?php endforeach; ?></ul>
    </details>
    <?php if ($r['spent'] !== null): ?><p class="m"><b>Retirement:</b> spent <?= money($r['spent']) ?>, balance to return <?= money(paid_amt($r) - $r['spent']) ?>. <?= e($r['retire_notes']) ?></p><?php endif; ?>
    <?= $extra ?>
  </div>
  <?php return ob_get_clean();
}
