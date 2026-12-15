<div class="page-head"><div><h1>Reports</h1><p>Reports open as printable pages; use the browser's print button to save them as PDF. Each tabular report can also be downloaded as CSV for Excel.</p></div></div>
<div class="grid grid-3">
<?php foreach ($reports as $key => [$name, $desc]):
    if (in_array($key, ['trial', 'funds'], true) && !$auth->can('ledger.view')) continue; ?>
    <section class="card">
        <h2><?= e($name) ?></h2>
        <p class="muted"><?= e($desc) ?></p>
        <form method="get" action="index.php" class="stack">
            <input type="hidden" name="r" value="reports/view"><input type="hidden" name="type" value="<?= e($key) ?>">
            <?php if ($key !== 'arrears'): ?>
            <div class="form-grid"><label>From<input type="date" name="from"></label><label>To<input type="date" name="to"></label></div>
            <?php endif; ?>
            <div class="form-actions"><button type="submit">Open</button><button type="submit" name="format" value="csv" class="btn-ghost">CSV</button></div>
        </form>
    </section>
<?php endforeach; ?>
    <section class="card">
        <h2>Member statement</h2>
        <p class="muted">All obligations and payments for one member, including household levies.</p>
        <form method="get" action="index.php" class="stack">
            <input type="hidden" name="r" value="reports/view"><input type="hidden" name="type" value="statement">
            <label>Member<select name="member_id" required><?php foreach ($members as $id => $n): ?><option value="<?= $id ?>"><?= e($n) ?></option><?php endforeach; ?></select></label>
            <div class="form-actions"><button type="submit">Open</button></div>
        </form>
    </section>
</div>
