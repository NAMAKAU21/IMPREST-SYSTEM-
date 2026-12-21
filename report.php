<?php
require 'config.php';
need_office();
page_head('Outstanding Imprest');
$rows = q(SQLR." WHERE i.status IN ('disbursed','retire_pending') ORDER BY i.disbursed_at")->fetchAll();
$sum = 0; ?>
<h2>Outstanding Imprest Report</h2>
<p class="m">Generated <?= date('d M Y H:i') ?></p>
<div class="card"><div class="tw"><table>
<tr><th>Ref</th><th>Staff</th><th>Department</th><th>Destination</th><th class="r">Amount</th><th>Obtained</th><th>Due</th><th>Status</th></tr>
<?php foreach ($rows as $r): $due = strtotime($r['disbursed_at']) + 7*86400; $sum += paid_amt($r); ?>
<tr><td>IMP-<?= str_pad($r['id'], 4, '0', STR_PAD_LEFT) ?></td><td><?= e($r['name']) ?></td><td><?= e($r['department']) ?></td><td><?= e($r['destination']) ?></td><td class="r"><?= money(paid_amt($r)) ?></td><td><?= fdate($r['disbursed_at']) ?></td><td><?= date('d M Y', $due) ?></td>
<td><?php if ($r['status'] == 'retire_pending') echo '<span class="tag wa">Under review</span>'; elseif ($due < time()) echo '<span class="tag bad">'.ceil((time() - $due) / 86400).' day(s) overdue</span>'; else echo '<span class="tag">Within 7 days</span>'; ?></td></tr>
<?php endforeach; if (!$rows) echo '<tr><td colspan="8" class="m">No outstanding imprests.</td></tr>'; ?>
<tr class="tot"><td colspan="4">Total outstanding</td><td class="r"><?= money($sum) ?></td><td colspan="3"></td></tr>
</table></div><div class="acts noprint"><button onclick="window.print()">Print report</button></div></div>
<?php page_foot();
