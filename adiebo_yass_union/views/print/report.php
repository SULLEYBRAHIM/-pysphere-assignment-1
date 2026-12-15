<div class="meta"><div><?= e($report['period'] ?? '') ?></div><div><?= count($report['rows']) ?> rows<?php if (!empty($csvUrl)): ?> · <a href="<?= e($csvUrl) ?>">CSV</a><?php endif; ?></div></div>
<table>
    <thead><tr><?php foreach ($report['columns'] as $i => $c): $isNum = isset($report['rows'][0][$i]) && is_array($report['rows'][0][$i]); ?><th<?= $isNum || in_array($c, ['Debit', 'Credit', 'Present', 'Excused', 'Absent', 'Rate'], true) ? ' class="num"' : '' ?>><?= e($c) ?></th><?php endforeach; ?></tr></thead>
    <tbody>
    <?php foreach ($report['rows'] as $r): ?><tr><?php foreach ($r as $v): ?>
        <?php if (is_array($v)): ?><td class="num"><?= e(money($v[0], false)) ?></td><?php elseif (is_int($v) || (is_string($v) && str_ends_with($v, '%'))): ?><td class="num"><?= e((string) $v) ?></td><?php else: ?><td><?= e((string) $v) ?></td><?php endif; ?>
    <?php endforeach; ?></tr><?php endforeach; ?>
    <?php if (!$report['rows']): ?><tr><td colspan="<?= count($report['columns']) ?>">No records for this period.</td></tr><?php endif; ?>
    </tbody>
    <?php if (!empty($report['footer'])): ?><tfoot><tr><?php foreach ($report['footer'] as $v): ?><td<?= is_array($v) ? ' class="num"' : '' ?>><?= is_array($v) ? e(money($v[0], false)) : e((string) $v) ?></td><?php endforeach; ?></tr></tfoot><?php endif; ?>
</table>
<p class="note">Amounts in Ghana cedis (GH₵). <?= e($report['note'] ?? 'Figures come from records in the management system; bank balances are confirmed only through reconciliation.') ?></p>
