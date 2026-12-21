<?php
require 'config.php';
need_office();
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
  check_csrf();
  $id = (int)$_POST['id']; $act = $_POST['act'] ?? ''; $note = trim($_POST['note'] ?? '');
  $r = q("SELECT * FROM imprests WHERE id=?", [$id])->fetch();
  if (!$r || $r['user_id'] == $me['id']) flash('You cannot act on this application.', 0);
  else {
    $st = $r['status']; $mine = $me['offices'];
    try {
      $db->beginTransaction();
      if ($st == 'retire_pending' && in_array('accounts', $mine)) {
        if ($act == 'close') { q("UPDATE imprests SET status='closed', closed_at=NOW() WHERE id=?", [$id]); log_it($id, 'accounts', 'Retirement confirmed', $note); $m = 'Retirement confirmed and imprest closed.'; }
        elseif ($act == 'return' && $note !== '') { q("UPDATE imprests SET status='disbursed' WHERE id=?", [$id]); log_it($id, 'accounts', 'Retirement returned', $note); $m = 'Retirement sent back to the applicant.'; }
        else throw new Exception('A comment is required to return a retirement.');
      } elseif (in_array($st, FLOW) && in_array($st, $mine)) {
        if ($act == 'return') {
          if ($note === '') throw new Exception('A reason is required to return an application.');
          q("UPDATE imprests SET status='returned' WHERE id=?", [$id]); log_it($id, $st, 'Returned', $note); $m = 'Application returned to the applicant for correction.';
        } elseif ($act == 'reject') {
          if ($st == 'finance') throw new Exception('Finance cannot reject. Return the application with a reason instead.');
          if ($note === '') throw new Exception('A reason is required to reject an application.');
          q("UPDATE imprests SET status='rejected' WHERE id=?", [$id]); log_it($id, $st, 'Rejected', $note); $m = 'Application rejected.';
        } elseif ($act == 'approve') {
          if ($st == 'finance') {
            $base = (float)($r['approved_total'] ?? $r['total']); $amt = $_POST['disbursed'] ?? '';
            if (!is_numeric($amt) || $amt < 0) throw new Exception('Enter the amount actually disbursed.');
            if ($amt > $base + 0.004) throw new Exception('The disbursed amount cannot exceed the approved amount of '.money($base).'.');
            if (abs($amt - $base) > 0.004 && $note === '') throw new Exception('Explain in the comment why the disbursed amount differs from the approved amount.');
            q("UPDATE imprests SET status='disbursed', disbursed_at=NOW(), disbursed_amount=? WHERE id=?", [round($amt, 2), $id]);
            log_it($id, $st, 'Disbursed', trim('Amount disbursed '.money($amt).'. '.$note)); $m = 'Disbursement recorded.';
          } else {
            $items = items_of($id); $ch = [];
            if ($items && isset($_POST['appr'])) {
              if (!can_reduce($st)) throw new Exception('Your office is not authorised to change approved amounts.');
              foreach ($items as $it) {
                $nv = round((float)($_POST['appr'][$it['id']] ?? eff($it)), 2);
                if ($nv < 0 || $nv > $it['amount_requested'] + 0.004) throw new Exception('Approved amounts must be between 0 and the amount requested.');
                if (abs($nv - eff($it)) > 0.004) $ch[] = [$it, $nv];
              }
            }
            if ($ch) {
              if ($note === '') throw new Exception('A reason is required when you change an approved amount.');
              $d = [];
              foreach ($ch as [$it, $nv]) { q("UPDATE imprest_items SET amount_approved=? WHERE id=?", [$nv, $it['id']]); $d[] = $it['category'].' '.money(eff($it)).' to '.money($nv); }
              log_it($id, $st, 'Amounts adjusted', implode('; ', $d).'. Reason: '.$note);
            }
            if ($ch || $st == 'approver') {
              $items = items_of($id); $tot = $items ? array_sum(array_map('eff', $items)) : $r['total'];
              q("UPDATE imprests SET approved_total=? WHERE id=?", [$tot, $id]);
            }
            q("UPDATE imprests SET status=? WHERE id=?", [FLOW[array_search($st, FLOW) + 1], $id]);
            log_it($id, $st, DONE[$st], $ch ? '' : $note); $m = DONE[$st].' - application moved on.';
          }
        } else throw new Exception('Unknown action.');
      } else throw new Exception('This application is no longer with your office.');
      $db->commit(); flash($m);
    } catch (Exception $x) { if ($db->inTransaction()) $db->rollBack(); flash($x->getMessage(), 0); }
  }
  go('inbox.php');
}
page_head('Inbox'); echo '<h2>Inbox</h2>';
[$w, $p] = inbox_where();
$rows = q(SQLR." WHERE $w ORDER BY i.id", $p)->fetchAll();
foreach ($rows as $r) {
  $st = $r['status'];
  $x = '<form method="post" data-reviewform>'.csrf().'<input type="hidden" name="id" value="'.$r['id'].'">';
  if ($st != 'retire_pending') {
    $items = items_of($r['id']);
    $x .= reference_note($r, $items);
    if ($st == 'accounts') {
      $o = q("SELECT COUNT(*) c, COALESCE(SUM(COALESCE(disbursed_amount,total)),0) s FROM imprests WHERE user_id=? AND id<>? AND status IN ('disbursed','retire_pending')", [$r['user_id'], $r['id']])->fetch();
      $x .= '<div class="alert '.($o['c'] ? '' : 'info').'">Outstanding imprest for '.e($r['name']).': <b>'.($o['c'] ? money($o['s']).' ('.$o['c'].' unretired)' : 'none').'</b></div>';
    }
    if ($items && $st != 'finance') {
      $ed = can_reduce($st);
      $x .= '<div class="tw"><table><tr><th>Type</th><th>Description</th><th>Justification</th><th class="r">Requested</th><th class="r">Approved (K)</th></tr>';
      foreach ($items as $it) $x .= '<tr><td>'.e($it['category']).'</td><td>'.e($it['description']).'</td><td class="m">'.e($it['justification']).'</td><td class="r">'.money($it['amount_requested']).'</td><td class="r"><input class="amt" type="number" data-appr name="appr['.$it['id'].']" min="0" max="'.$it['amount_requested'].'" step="0.01" value="'.number_format(eff($it), 2, '.', '').'" '.($ed ? '' : 'readonly').'></td></tr>';
      $x .= '<tr class="tot"><td colspan="3">TOTAL</td><td class="r">'.money($r['total']).'</td><td class="r" data-apprtotal>'.money(array_sum(array_map('eff', $items))).'</td></tr></table></div>';
      if (!$ed) $x .= '<p class="m small">Your office is not set up to change amounts. Return the application if a correction is needed.</p>';
    }
    if ($st == 'finance') {
      $base = $r['approved_total'] ?? $r['total'];
      $x .= '<div class="row"><div><label>Amount approved</label><input readonly value="'.money($base).'"></div><div><label>Amount actually disbursed (K)</label><input type="number" name="disbursed" min="0" step="0.01" value="'.number_format($base, 2, '.', '').'"></div></div>';
    }
  }
  $x .= '<label>Comment'.($st == 'retire_pending' ? '' : ' / reason (required when reducing an amount, returning, rejecting, or if disbursed differs)').'</label><input name="note"><div class="acts">';
  if ($st == 'retire_pending') $x .= '<button class="g" name="act" value="close">Confirm retirement &amp; close</button><button class="d" name="act" value="return">Return retirement</button>';
  else {
    $x .= '<button class="g" name="act" value="approve">'.BTN[$st].'</button><button class="d" name="act" value="return">'.($st == 'supervisor' ? 'Not Recommended - return for correction' : 'Return for correction').'</button>';
    if ($st != 'finance') $x .= '<button class="d" name="act" value="reject">Reject</button>';
  }
  echo imprest_card($r, $x.'</div></form>');
}
if (!$rows) echo '<p class="m">Nothing is waiting for your office.</p>';
page_foot();
