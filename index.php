<?php
require 'config.php';
need_login();
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
  check_csrf();
  $id = (int)$_POST['id']; $s = $_POST['spent'] ?? '';
  $r = q("SELECT * FROM imprests WHERE id=? AND user_id=? AND status='disbursed'", [$id, $me['id']])->fetch();
  if ($r && is_numeric($s) && $s >= 0) {
    q("UPDATE imprests SET spent=?, retire_notes=?, status='retire_pending' WHERE id=?", [$s, trim($_POST['notes'] ?? ''), $id]);
    log_it($id, null, 'Retirement submitted'); flash('Retirement submitted to Accounts.');
  } else flash('Enter a valid amount spent.', 0);
  go('index.php');
}
page_head('My Imprests');
echo '<h2>My Imprests</h2>';
if (overdue_for($me['id'])) echo '<div class="alert">You have an imprest that is more than 7 days past disbursement and not yet retired. New applications are blocked until you retire it.</div>';
$rows = q(SQLR." WHERE i.user_id=? ORDER BY i.id DESC", [$me['id']])->fetchAll();
foreach ($rows as $r) {
  $x = '';
  if ($r['status'] == 'returned') $x = '<div class="acts"><a class="btn p" href="apply.php?id='.$r['id'].'">Edit &amp; resubmit</a></div>';
  if ($r['status'] == 'disbursed') {
    $x = '<hr><h3>Retire this imprest (due '.fdate(date('Y-m-d', strtotime($r['disbursed_at']) + 7*86400)).')</h3><form method="post">'.csrf().'<input type="hidden" name="id" value="'.$r['id'].'">
    <div class="row"><div><label>Actual amount spent (K)</label><input type="number" name="spent" min="0" step="0.01" required data-total="'.paid_amt($r).'" data-id="'.$r['id'].'"></div>
    <div><label>Balance to return (auto)</label><input id="bal'.$r['id'].'" readonly value="'.number_format(paid_amt($r), 2, '.', '').'"></div></div>
    <label>Notes / receipts reference</label><textarea name="notes" rows="2"></textarea><div class="acts"><button class="g">Submit retirement</button></div></form>';
  }
  echo imprest_card($r, $x);
}
if (!$rows) echo '<p class="m">You have not made any applications yet.</p>';
page_foot();
