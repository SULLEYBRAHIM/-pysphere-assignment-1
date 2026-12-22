<?php /** Month and year navigation. @var string $month  @var string $path  @var array $query */
use App\Core\Clock;
$shift = static fn (int $by) => date('Y-m', strtotime("$month-01 " . ($by > 0 ? '+' : '') . $by . ' month')); ?>
<div class="actions">
  <a class="btn small" href="<?= e(url($path, ['month' => $shift(-1)] + $query)) ?>" aria-label="Previous month"><?= icon('chevron-left') ?></a>
  <form data-auto method="get" action="<?= url($path) ?>"><?php foreach ($query as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach ?><input type="month" name="month" value="<?= e($month) ?>" aria-label="Month and year" style="width:190px"></form>
  <a class="btn small" href="<?= e(url($path, ['month' => $shift(1)] + $query)) ?>" aria-label="Next month"><?= icon('chevron-right') ?></a>
  <a class="btn small" href="<?= e(url($path, ['month' => substr(Clock::today(), 0, 7)] + $query)) ?>">This month</a>
</div>
