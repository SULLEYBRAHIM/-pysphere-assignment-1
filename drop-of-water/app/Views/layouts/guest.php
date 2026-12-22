<?php
// Works even when the database is down, so settings are read defensively.
try { $org = App\Core\Settings::get('org_name', 'DROP OF WATER'); $motto = App\Core\Settings::get('org_motto', 'Every Drop Counts, Every Saving Matters.'); }
catch (Throwable $x) { $org = 'DROP OF WATER'; $motto = 'Every Drop Counts, Every Saving Matters.'; }
require __DIR__ . '/head.php' ?>
<body>
<div class="progress"></div>
<div class="guest">
  <aside class="tank">
    <div class="water" aria-hidden="true"></div>
    <a class="brand" href="<?= url('/') ?>"><img src="<?= asset('img/logo.svg') ?>" alt=""><span><?= e($org) ?></span></a>
    <h1><?= e($motto) ?></h1>
    <small class="extra">Daily susu savings management</small>
  </aside>
  <main><div class="box <?= !empty($wide) ? 'wide' : '' ?>"><?php require __DIR__ . '/flash.php' ?><?= $content ?></div></main>
</div>
<script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>
