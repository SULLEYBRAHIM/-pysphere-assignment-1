<div class="page-head">
    <div><h1>Journal entry #<?= (int) $entry['id'] ?></h1><p><?= fmt_date($entry['entry_date']) ?> · <?= e($entry['memo']) ?></p></div>
    <div class="page-actions"><a class="btn btn-ghost" href="<?= e(url('ledger')) ?>">Back to ledger</a></div>
</div>
<section class="card">
    <dl class="details"><dt>Source</dt><dd><?= e($entry['source_type']) ?> #<?= (int) $entry['source_id'] ?></dd><dt>Posted by</dt><dd><?= e($entry['full_name']) ?>, <?= fmt_datetime($entry['created_at']) ?></dd></dl>
</section>
<div class="table-wrap"><table>
    <thead><tr><th>Account</th><th>Fund</th><th class="num">Debit</th><th class="num">Credit</th></tr></thead>
    <tbody><?php foreach ($lines as $l): ?>
        <tr><td><?= e($l['account_code'] . ' ' . $l['name']) ?></td><td><?= e($l['fund'] ?? '—') ?></td>
            <td class="num"><?= (float) $l['debit'] ? e(money($l['debit'], false)) : '' ?></td><td class="num"><?= (float) $l['credit'] ? e(money($l['credit'], false)) : '' ?></td></tr>
    <?php endforeach; ?></tbody>
</table></div>
