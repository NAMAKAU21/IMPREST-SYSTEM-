<?php
require 'config.php';
need_login();
// Officers and admins see organisation-wide figures; other staff see their own.
$org = $me['offices'] || $me['is_admin'];
$w = $org ? '1=1' : 'i.user_id=?'; $p = $org ? [] : [$me['id']];
$cnt = fn($extra) => (int)q("SELECT COUNT(*) FROM imprests i WHERE $w $extra", $p)->fetchColumn();

$total = $cnt('');
$pending = $cnt("AND i.status IN ('accounts','supervisor','hod','approver','finance')");
$returned = $cnt("AND i.status='returned'");
$overdue = $cnt("AND i.status='disbursed' AND i.disbursed_at < NOW() - INTERVAL 7 DAY");
$out = q("SELECT COUNT(*) c, COALESCE(SUM(COALESCE(disbursed_amount,total)),0) s FROM imprests i WHERE $w AND i.status IN ('disbursed','retire_pending')", $p)->fetch();
$paid = (float)q("SELECT COALESCE(SUM(COALESCE(disbursed_amount,total)),0) FROM imprests i WHERE $w AND i.disbursed_at >= DATE_FORMAT(NOW(),'%Y-%m-01')", $p)->fetchColumn();
$await = 0;
if ($me['offices']) { [$iw, $ip] = inbox_where(); $await = (int)q("SELECT COUNT(*) FROM imprests i WHERE $iw", $ip)->fetchColumn(); }

$st = q("SELECT status, COUNT(*) c FROM imprests i WHERE $w GROUP BY status", $p)->fetchAll(PDO::FETCH_KEY_PAIR);
$segs = ['Pending approval' => array_sum(array_intersect_key($st, array_flip(FLOW))), 'Returned / rejected' => ($st['returned'] ?? 0) + ($st['rejected'] ?? 0),
         'Outstanding (to retire)' => ($st['disbursed'] ?? 0) + ($st['retire_pending'] ?? 0), 'Closed' => $st['closed'] ?? 0];

$mm = q("SELECT DATE_FORMAT(created_at,'%Y-%m') m, SUM(total) s FROM imprests i WHERE $w AND created_at >= DATE_FORMAT(NOW() - INTERVAL 5 MONTH,'%Y-%m-01') GROUP BY m", $p)->fetchAll(PDO::FETCH_KEY_PAIR);
$months = [];
for ($i = 5; $i >= 0; $i--) { $k = date('Y-m', strtotime("first day of -$i month")); $months[date('M', strtotime($k.'-01'))] = (float)($mm[$k] ?? 0); }
$recent = q(SQLR." WHERE $w ORDER BY i.id DESC LIMIT 6", $p)->fetchAll();

function stat_card($ic, $cls, $label, $val, $sub = '') { return '<div class="stat"><div class="ico '.$cls.'">'.icon($ic).'</div><div><b>'.$val.'</b><span>'.$label.'</span>'.($sub ? '<small>'.$sub.'</small>' : '').'</div></div>'; }
function kshort($v) { return $v >= 1000 ? round($v / 1000, 1).'k' : (string)round($v); }

page_head('Dashboard');
echo '<p class="hello">Welcome back, <b>'.e(explode(' ', $me['name'])[0]).'</b>. '.($org ? 'Showing figures for the whole institute.' : 'Showing your own imprest activity.').'</p>';
if (overdue_for($me['id'])) echo '<div class="alert">You have an imprest overdue for retirement. New applications are blocked until you retire it. <a href="index.php">Retire now</a></div>';
if ($await) echo '<div class="alert info">'.$await.' application'.($await > 1 ? 's are' : ' is').' waiting for your office. <a href="inbox.php">Open inbox</a></div>';

echo '<div class="stats">';
if ($me['offices']) echo stat_card('inbox', 'b', 'Awaiting my action', $await);
echo stat_card('file', 'b', $org ? 'Total applications' : 'My applications', $total, $pending.' in approval');
echo stat_card('cash', 'w', 'Outstanding imprest', money($out['s']), $out['c'].' not yet retired');
echo stat_card('alert', 'r', 'Overdue (over 7 days)', $overdue);
echo stat_card('check', 'g', 'Disbursed this month', money($paid));
if (!$me['offices']) echo stat_card('clock', 'w', 'Returned to me', $returned);
echo '</div>';

// Donut chart
$sum = array_sum($segs); $acc = 0; $circles = '';
foreach (array_values($segs) as $i => $v) { if ($sum && $v) { $pc = $v / $sum * 100; $circles .= '<circle class="s'.$i.'" cx="21" cy="21" r="15.9155" stroke-dasharray="'.round($pc, 2).' '.round(100 - $pc, 2).'" stroke-dashoffset="'.(-round($acc, 2)).'"/>'; $acc += $pc; } }
// Bar chart
$max = max(1, max($months)); $bars = ''; $i = 0;
foreach ($months as $lab => $v) { $h = round($v / $max * 100); $x = 12 + $i * 58; $y = 118 - $h;
  $bars .= '<rect x="'.$x.'" y="'.$y.'" width="38" height="'.max($h, 2).'" rx="5"/><text x="'.($x + 19).'" y="'.($y - 5).'">'.($v ? kshort($v) : '').'</text><text x="'.($x + 19).'" y="136">'.$lab.'</text>'; $i++; }
?>
<div class="grid2">
  <div class="card"><h3>Applications by status</h3>
    <div class="donutbox"><svg class="donut" viewBox="0 0 42 42"><circle class="bg" cx="21" cy="21" r="15.9155"/><g transform="rotate(-90 21 21)"><?= $circles ?></g><text x="21" y="21.5" text-anchor="middle" class="dn"><?= $sum ?></text><text x="21" y="26" text-anchor="middle" class="dl">total</text></svg>
    <ul class="legend"><?php $i = 0; foreach ($segs as $lab => $v): ?><li><i class="dot d<?= $i++ ?>"></i><?= e($lab) ?> <b><?= $v ?></b></li><?php endforeach; ?></ul></div></div>
  <div class="card"><h3>Amount applied for, last 6 months (K)</h3><svg class="bars" viewBox="0 0 360 142" preserveAspectRatio="xMidYMid meet"><line x1="0" y1="118.5" x2="360" y2="118.5"/><?= $bars ?></svg></div>
</div>
<div class="card"><div class="top"><h3>Recent applications</h3><div class="sp"></div><a class="btn" href="index.php">View all</a></div>
<div class="tw"><table><tr><th>Ref</th><th>Staff</th><th>Destination</th><th class="r">Amount</th><th>Status</th></tr>
<?php foreach ($recent as $r): $c = $r['status'] == 'closed' ? 'ok' : ($r['status'] == 'returned' ? 'bad' : ''); ?>
<tr><td>IMP-<?= str_pad($r['id'], 4, '0', STR_PAD_LEFT) ?></td><td><?= e($r['name']) ?></td><td><?= e($r['destination']) ?></td><td class="r"><?= money($r['total']) ?></td><td><span class="tag <?= $c ?>"><?= STATUS[$r['status']] ?></span></td></tr>
<?php endforeach; if (!$recent) echo '<tr><td colspan="5" class="m">No applications yet. Use New Application to create the first one.</td></tr>'; ?></table></div></div>
<?php page_foot();
