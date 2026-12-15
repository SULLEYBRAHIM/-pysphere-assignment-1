<?php use Ayu\Core\Money; use Ayu\Services\CampaignService; ?>
<div class="page-head">
    <div><h1>Contribution campaigns</h1><p>Each campaign charges members or households according to the union's contribution policy.</p></div>
</div>
<?php if ($auth->can('campaigns.manage')): ?>
<details class="panel" id="new"<?= old('category') !== '' ? ' open' : '' ?>>
    <summary>Start a new campaign</summary>
    <div>
    <div class="callout">
        Project levy: <strong><?= e(money($settings->get('project_household_amount'))) ?></strong> per active household.
        Wedding, naming and funeral: <strong><?= e(money($settings->get('welfare_member_amount'))) ?></strong> per active eligible member.
        Monthly savings this month: <strong><?= $rate !== null ? e(money(Money::toDecimal($rate))) : 'no rate set' ?></strong><?php if ($nextRate !== $rate && $nextRate !== null): ?>, next month <?= e(money(Money::toDecimal($nextRate))) ?><?php endif; ?>.
    </div>
    <form method="post" action="<?= e(url('campaigns/store')) ?>">
        <?= csrf_field() ?>
        <div class="form-grid">
            <label>Contribution type<select name="category" required>
                <?php foreach (CampaignService::CATEGORIES as $k => $label): ?><option value="<?= $k ?>"<?= selected(old('category', 'monthly'), $k) ?>><?= e($label) ?></option><?php endforeach; ?>
            </select></label>
            <label>Title<input name="title" maxlength="180" value="<?= e(old('title')) ?>"><span class="hint">Optional for monthly savings; a title is generated.</span></label>
            <div data-show-when="category=monthly"><label>Savings month<input type="month" name="period_month" value="<?= e(old('period_month', date('Y-m'))) ?>"></label></div>
            <div data-show-when="category=other"><label>Amount per payer (GH₵)<input name="amount" inputmode="decimal" value="<?= e(old('amount')) ?>"></label></div>
            <div data-show-when="category=other"><label>Charge<select name="basis"><option value="member">Each eligible member</option><option value="household"<?= selected(old('basis'), 'household') ?>>Each household</option></select></label></div>
            <div data-show-when="category=wedding|naming|funeral"><label>Welfare event<select name="welfare_event_id"><option value="">Not linked</option>
                <?php foreach ($welfareEvents as $id => $label): ?><option value="<?= $id ?>"<?= selected(old('welfare_event_id'), $id) ?>><?= e($label) ?></option><?php endforeach; ?></select></label></div>
            <label>Due date<input type="date" name="due_date" value="<?= e(old('due_date')) ?>"></label>
            <label class="full">Notes<textarea name="notes"><?= e(old('notes')) ?></textarea></label>
        </div>
        <div class="form-actions"><button type="submit">Create campaign and charge payers</button></div>
    </form>
    </div>
</details>
<?php endif; ?>
<nav class="tabs">
    <?php foreach (['active' => 'Active', 'closed' => 'Closed', 'all' => 'All'] as $k => $l): ?>
        <a href="<?= e(url('campaigns', ['status' => $k])) ?>" class="<?= $status === $k ? 'active' : '' ?>"><?= $l ?></a>
    <?php endforeach; ?>
</nav>
<div class="table-wrap"><table>
    <thead><tr><th>Campaign</th><th>Type</th><th>Fund</th><th class="num">Rate</th><th class="num">Payers</th><th class="num">Assessed</th><th class="num">Collected</th><th>Progress</th><th>Due</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($campaigns as $c): $due = Money::toPesewas($c['due']); $paid = Money::toPesewas($c['paid']); ?>
        <tr>
            <td><a href="<?= e(url('campaigns/show', ['id' => $c['id']])) ?>"><?= e($c['title']) ?></a></td>
            <td><?= e(ucfirst($c['category'])) ?> <small class="muted">per <?= e($c['basis']) ?></small></td>
            <td><?= e($c['fund']) ?></td>
            <td class="num"><?= e(money($c['amount'], false)) ?></td>
            <td class="num"><?= (int) $c['obligation_count'] ?></td>
            <td class="num"><?= e(money($c['due'], false)) ?></td>
            <td class="num"><?= e(money($c['paid'], false)) ?></td>
            <td><progress max="<?= max(1, $due) ?>" value="<?= $paid ?>" title="<?= $due ? round($paid * 100 / $due) : 0 ?>%"></progress></td>
            <td class="nowrap"><?= fmt_date($c['due_date']) ?></td>
            <td><?= status_badge($c['status']) ?></td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$campaigns): ?><tr><td colspan="10"><?= $view->partial('partials/empty', ['message' => 'No campaigns.']) ?></td></tr><?php endif; ?>
    </tbody>
</table></div>
