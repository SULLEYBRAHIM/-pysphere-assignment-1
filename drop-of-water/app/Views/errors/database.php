<h1>The database is not available</h1>
<p>The system could not reach MySQL, or its tables are not installed yet.</p>
<ol class="form" style="padding-left:20px">
  <li>Start <b>Apache</b> and <b>MySQL</b> in the XAMPP Control Panel.</li>
  <li>In phpMyAdmin choose <b>Import</b> and load <b>database/drop_of_water_db.sql</b>.</li>
  <li>If MySQL has a password, put it in <b>config/config.local.php</b> (copy config.local.example.php).</li>
</ol>
<?php if ($detail !== ''): ?><pre style="white-space:pre-wrap"><?= e($detail) ?></pre><?php endif ?>
<a class="btn primary" href="<?= url('/') ?>">Try again</a>
