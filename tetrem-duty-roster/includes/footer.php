</main>
<footer class="sitefoot no-print"><?= e(setting('facility_location', 'Tetrem, Ashanti Region, Ghana')) ?> · <?= date('Y') ?></footer>
<script src="assets/js/app.js"></script>
<?php foreach ($scripts ?? [] as $s): ?><script src="<?= e($s) ?>"></script><?php endforeach; ?>
</body>
</html>
