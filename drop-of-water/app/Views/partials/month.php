<?php /** @var array $days date => status  @var array $member */
use App\Services\CalendarService;
use App\Core\Clock;
$words = CalendarService::LEGEND; ?>
<div class="cal"><?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $d): ?><span class="dow"><?= $d ?></span><?php endforeach ?>
<?php foreach ($days as $date => $status): ?><button type="button" class="day s-<?= $status ?><?= $date === Clock::today() ? ' today' : '' ?>"<?= substr($date, 8) === '01' ? ' style="grid-column-start:' . date('N', strtotime($date)) . '"' : '' ?> data-day="<?= $date ?>" data-member="<?= (int) $member['id'] ?>" aria-label="<?= e(fdate($date, 'j F') . ', ' . $words[$status]) ?>"><?= (int) substr($date, 8) ?><?php if ($status !== 'none'): ?><small><?= ['paid' => 'Paid', 'advance' => 'Advance', 'expires' => 'Expires', 'overdue' => 'Overdue', 'due' => 'Due'][$status] ?></small><?php endif ?></button><?php endforeach ?></div>
<p class="legend" style="margin-top:16px"><?php foreach ($words as $key => $word): ?><span><i class="s-<?= $key ?>"></i><?= e($word) ?></span><?php endforeach ?></p>
