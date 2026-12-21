<?php
require 'config.php';
need_login();
$edit = null;
$eid = (int)($_GET['id'] ?? $_POST['edit'] ?? 0);
// Only an application formally returned for correction can be edited, and only by its owner.
if ($eid) { $edit = q("SELECT * FROM imprests WHERE id=? AND user_id=? AND status='returned'", [$eid, $me['id']])->fetch(); if (!$edit) go('index.php'); }
$blocked = overdue_for($me['id']);
$back = 'apply.php'.($eid ? "?id=$eid" : '');

if ($_SERVER['REQUEST_METHOD'] == 'POST' && !$blocked) {
  check_csrf();
  $dest = trim($_POST['destination'] ?? ''); $pur = trim($_POST['purpose'] ?? ''); $dep = $_POST['depart_date'] ?? ''; $ret = $_POST['return_date'] ?? '';
  $mode = ($_POST['travel_mode'] ?? '') == 'air' ? 'air' : 'road';
  $intl = ($_POST['travel_type'] ?? '') == 'international'; $idest = trim($_POST['intl_destination'] ?? '');
  $pv = isset($_POST['personal_vehicle']); $reg = trim($_POST['vehicle_reg'] ?? ''); $km = trim($_POST['journey_km'] ?? ''); $vn = trim($_POST['vehicle_notes'] ?? '');
  if (!$dest || !$pur || !$dep || !$ret || $ret < $dep) { flash('Fill in destination, purpose and valid dates.', 0); go($back); }
  if ($intl && !$idest) { flash('Enter the international destination.', 0); go($back); }
  if ($pv && !$reg) { flash('Enter the vehicle registration number for personal vehicle use.', 0); go($back); }
  $items = [];
  foreach (($_POST['cat'] ?? []) as $i => $c) {
    $amt = round((float)($_POST['amt'][$i] ?? 0), 2); $d = trim($_POST['desc'][$i] ?? ''); $j = trim($_POST['just'][$i] ?? '');
    if ($amt <= 0 && $d === '') continue;
    if ($amt <= 0 || $d === '') { flash('Each expense item needs a description and an amount above zero.', 0); go($back); }
    $items[] = [in_array($c, EXPENSE_TYPES) ? $c : 'Other travel-related', cut($d, 255), cut($j, 500), $amt];
  }
  if (!$items) { flash('Add at least one expense item.', 0); go($back); }
  $total = array_sum(array_column($items, 3));
  $n = (int)round((strtotime($ret) - strtotime($dep)) / 86400);
  $ed = trim($_POST['eligible_days'] ?? '');
  if ($ed === '') $ed = $n + 1;
  elseif (!ctype_digit($ed) || (int)$ed < 1) { flash('Eligible travel days must be a whole number of at least 1.', 0); go($back); }
  $ed = (int)$ed;
  $b = ['grade_name'=>$me['rate_name'] ?? $me['grade'] ?? '', 'destination'=>$dest, 'purpose'=>$pur, 'depart_date'=>$dep, 'return_date'=>$ret, 'travel_mode'=>$mode, 'nights'=>$n, 'eligible_days'=>$ed,
    'per_diem'=>0, 'lunch'=>0, 'hotel'=>0, 'fuel'=>0, 'toll'=>0, 'incidental'=>0, 'communication'=>0, 'other'=>0, 'total'=>$total,
    'travel_type'=>$intl ? 'international' : 'local', 'intl_destination'=>$intl ? $idest : null,
    'ref_name'=>$me['rate_name'], 'ref_amount'=>$me['rate_amount'], 'ref_basis'=>$me['rate_basis'],
    'intl_ref_amount'=>$intl ? (is_numeric(setting('intl_amount')) ? setting('intl_amount') : null) : null, 'intl_ref_currency'=>$intl ? setting('intl_currency') : null, 'intl_ref_basis'=>$intl ? setting('intl_basis', 'unconfirmed') : null,
    'personal_vehicle'=>$pv ? 1 : 0, 'vehicle_reg'=>$pv ? $reg : null, 'journey_km'=>$pv && is_numeric($km) ? $km : null, 'vehicle_notes'=>$pv ? $vn : null,
    'approved_total'=>null, 'status'=>'accounts'];
  $db->beginTransaction();
  try {
    if ($edit) {
      $oldN = (int)q("SELECT COUNT(*) FROM imprest_items WHERE imprest_id=?", [$eid])->fetchColumn();
      q("UPDATE imprests SET ".implode('=?,', array_keys($b))."=? WHERE id=?", array_merge(array_values($b), [$eid]));
      q("DELETE FROM imprest_items WHERE imprest_id=?", [$eid]);
      $id = $eid; $note = 'Requested total changed from '.money($edit['total']).' to '.money($total).' ('.count($items).' item'.(count($items) == 1 ? '' : 's').', previously '.($oldN ?: 'legacy breakdown').')';
      log_it($id, null, 'Resubmitted', $note);
    } else {
      $b['user_id'] = $me['id'];
      q("INSERT INTO imprests(".implode(',', array_keys($b)).") VALUES(".implode(',', array_fill(0, count($b), '?')).")", array_values($b));
      $id = $db->lastInsertId(); log_it($id, null, 'Submitted', count($items).' expense item(s), total '.money($total).', '.$ed.' eligible day(s)');
    }
    foreach ($items as $it) q("INSERT INTO imprest_items(imprest_id,category,description,justification,amount_requested) VALUES(?,?,?,?,?)", [$id, $it[0], $it[1], $it[2], $it[3]]);
    $db->commit();
  } catch (Exception $x) { $db->rollBack(); flash('Could not save the application. Please try again.', 0); go($back); }
  save_files($id); flash('Application submitted to Accounts.'); go('index.php');
}
page_head('Apply');
$v = fn($k) => e($edit[$k] ?? '');
echo '<h2>'.($edit ? 'Edit &amp; resubmit IMP-'.str_pad($eid, 4, '0', STR_PAD_LEFT) : 'Imprest Application').'</h2>';
if ($blocked) { echo '<div class="alert">You cannot apply: you have an imprest overdue for retirement. Retire it first.</div>'; page_foot(); exit; }
if ($edit) { $rn = q("SELECT note FROM imprest_log WHERE imprest_id=? AND action='Returned' ORDER BY id DESC LIMIT 1", [$eid])->fetchColumn(); if ($rn) echo '<div class="alert">Returned with comment: '.e($rn).'</div>'; }
$rows = $edit ? items_of($eid) : [];
if (!$rows) $rows = [['category'=>'Accommodation','description'=>'','justification'=>'','amount_requested'=>'']];
function item_row($c, $d, $j, $a) {
  $o = ''; foreach (EXPENSE_TYPES as $t) $o .= '<option'.($t == $c ? ' selected' : '').'>'.e($t).'</option>';
  return '<div class="item"><div><label>Expense type</label><select name="cat[]">'.$o.'</select></div><div><label>Description</label><input name="desc[]" value="'.e($d).'" placeholder="e.g. 2 nights guesthouse"></div><div><label>Amount requested (K)</label><input type="number" name="amt[]" min="0" step="0.01" value="'.e($a).'"></div><div class="wide"><label>Justification / explanation (where needed)</label><input name="just[]" maxlength="500" value="'.e($j).'"></div><button type="button" class="d rm">Remove</button></div>';
}
$ptype = $edit['travel_type'] ?? 'local'; $pvon = !empty($edit['personal_vehicle']);
?>
<form method="post" enctype="multipart/form-data" id="imprest-form" class="card">
<?= csrf() ?><input type="hidden" name="edit" value="<?= $eid ?>">
<div class="row"><div><label>From</label><input readonly value="<?= e($me['name']) ?>"></div><div><label>Job title</label><input readonly value="<?= e($me['job_title']) ?>"></div>
<div><label>Position category (reference)</label><input readonly value="<?= $me['rate_name'] ? e($me['rate_name']).' - '.money($me['rate_amount']).' ('.BASIS[$me['rate_basis']].')' : 'Not assigned' ?>"></div></div>
<p class="m small">The reference rate is a guideline used by reviewers. Enter the actual expenses you need below. You will not be stopped from requesting more than the reference.</p>
<label>I am proceeding to</label><input name="destination" required value="<?= $v('destination') ?>">
<label>Purpose of journey</label><textarea name="purpose" rows="2" required><?= $v('purpose') ?></textarea>
<div class="row"><div><label>Departing on</label><input type="date" name="depart_date" required value="<?= $v('depart_date') ?>"></div><div><label>Returning on</label><input type="date" name="return_date" required value="<?= $v('return_date') ?>"></div>
<div><label>Travelling by</label><select name="travel_mode"><option value="road">Road</option><option value="air" <?= ($edit['travel_mode'] ?? '') == 'air' ? 'selected' : '' ?>>Air</option></select></div>
<div><label>Type of travel</label><select name="travel_type" id="travel_type"><option value="local">Local</option><option value="international" <?= $ptype == 'international' ? 'selected' : '' ?>>International</option></select></div></div>
<div class="row"><div><label>Eligible travel days</label><input type="number" name="eligible_days" min="1" step="1" value="<?= e($edit['eligible_days'] ?? '') ?>" <?= !empty($edit['eligible_days']) ? 'data-touched="1"' : '' ?>><small class="m">Calendar days from your dates: <b id="span">0</b>. Change this if fewer days are eligible.</small></div></div>
<div class="refbox" id="refcalc" data-rate="<?= e($me['rate_amount'] ?? '') ?>" data-basis="<?= e($me['rate_basis'] ?? '') ?>">
<?php if (!$me['rate_name']): ?><span class="m">No position category is assigned to your account, so there is no reference rate.</span>
<?php elseif ($me['rate_basis'] == 'per_day'): ?><b>Reference (<?= e($me['rate_name']) ?>):</b> <?= money($me['rate_amount']) ?> per day &times; <b id="rd">0</b> eligible day(s) = <b id="rt">K0.00</b> reference amount for this trip. <span class="m">A guideline only. Your requested total below may differ.</span>
<?php else: ?><b>Reference (<?= e($me['rate_name']) ?>):</b> <?= money($me['rate_amount']) ?> (<?= BASIS[$me['rate_basis']] ?>). <span class="m">A guideline only.</span><?php endif; ?></div>
<div id="intl" class="sub" <?= $ptype == 'international' ? '' : 'hidden' ?>><label>International destination (country / city)</label><input name="intl_destination" value="<?= $v('intl_destination') ?>">
<p class="m small">Reference for international travel: <?= e(setting('intl_currency')) ?> <?= e(setting('intl_amount')) ?> (<?= BASIS[setting('intl_basis', 'unconfirmed')] ?>). It is not added automatically. Enter the amounts you need as expense items.</p></div>
<label class="chk"><input type="checkbox" name="personal_vehicle" id="pv" <?= $pvon ? 'checked' : '' ?>> I am using my personal vehicle (organisation transport unavailable)</label>
<div id="veh" class="sub" <?= $pvon ? '' : 'hidden' ?>><div class="row"><div><label>Vehicle registration</label><input name="vehicle_reg" value="<?= $v('vehicle_reg') ?>"></div><div><label>Journey distance (km)</label><input type="number" name="journey_km" min="0" step="0.1" value="<?= $v('journey_km') ?>"></div></div>
<label>Explanation / supporting notes</label><textarea name="vehicle_notes" rows="2"><?= $v('vehicle_notes') ?></textarea><p class="m small">Add the fuel amount you need as a Fuel expense item below. Attach any fuel evidence under documents.</p></div>
<h3 class="gap">Expense items</h3>
<div id="items"><?php foreach ($rows as $r) echo item_row($r['category'], $r['description'], $r['justification'], $r['amount_requested']); ?></div>
<template id="item-tpl"><?= item_row('', '', '', '') ?></template>
<div class="acts"><button type="button" id="add-item">+ Add expense item</button></div>
<h3 class="gap">TOTAL REQUESTED: <span id="total">K0.00</span></h3>
<h3 class="gap">Supporting documents (all optional - PDF, JPG, PNG, DOC, DOCX; max 5 MB each)</h3>
<div class="row"><?php foreach (DOC_TYPES as $k => $lab): ?><div><label><?= $lab ?></label><input type="file" name="docs_<?= $k ?>[]" multiple></div><?php endforeach; ?></div>
<?php if ($edit): ?><p class="m small">Documents already attached stay on the application. Files you add now are added to them.</p><?php endif; ?>
<p class="m small">I undertake to account for the advance within seven days of my return or last working day of the month, whichever is earlier, failing which I authorize the Accounts Department to deduct the amount from my salary payment.</p>
<div class="acts"><button class="g">Submit application</button></div></form>
<?php page_foot();
