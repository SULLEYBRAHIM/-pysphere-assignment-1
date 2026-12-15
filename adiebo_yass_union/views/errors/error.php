<?php $title = 'Error ' . $status; ?>
<section class="card narrow center">
    <p class="error-code"><?= e((string) $status) ?></p>
    <h2><?= e($message) ?></h2>
    <p><a class="btn" href="<?= e(url('dashboard')) ?>">Go to the start page</a></p>
    <?php if (!empty($detail)): ?><pre class="debug"><?= e($detail) ?></pre><?php endif; ?>
</section>
