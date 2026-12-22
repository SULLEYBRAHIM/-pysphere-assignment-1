<?php use App\Models\Transaction; ?>
<div class="head"><div><h1>Transactions</h1><p>Approved entries are never deleted; mistakes are reversed.</p></div></div>
<section class="card"><form class="filters" data-auto method="get" action="<?= url('/transactions') ?>">
  <div class="field search"><label for="q">Search</label><input id="q" type="search" name="q" data-focus value="<?= e($filters['q']) ?>" placeholder="Reference, member or MoMo ID"></div>
  <?= field('type', 'Type', ['type' => 'select', 'quiet' => true, 'value' => $filters['type'], 'options' => ['' => 'All types'] + Transaction::TYPES]) ?><?= field('status', 'Status', ['type' => 'select', 'quiet' => true, 'value' => $filters['status'], 'options' => ['' => 'All'] + Transaction::STATUSES]) ?><?= field('method', 'Method', ['type' => 'select', 'quiet' => true, 'value' => $filters['method'] ?: '', 'options' => ['' => 'All methods'] + $methods]) ?>
  <?= field('from', 'From', ['type' => 'date', 'quiet' => true, 'value' => $filters['from']]) ?><?= field('to', 'To', ['type' => 'date', 'quiet' => true, 'value' => $filters['to']]) ?><a class="btn" href="<?= url('/transactions') ?>">Clear</a>
</form><?= App\Core\View::partial('partials/transactions', ['rows' => $result['rows'], 'member' => true, 'staff' => true]) ?><?= pager($result) ?></section>
